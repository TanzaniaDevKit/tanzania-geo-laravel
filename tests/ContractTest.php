<?php

declare(strict_types=1);

namespace TanzaniaDevKit\LaravelGeo\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use TanzaniaDevKit\LaravelGeo\GeoService;
use TanzaniaDevKit\TanzaniaGeo\DatasetInfo;
use TanzaniaDevKit\TanzaniaGeo\Exception\AmbiguousNameException;
use TanzaniaDevKit\TanzaniaGeo\Location;
use TanzaniaDevKit\TanzaniaGeo\TanzaniaGeo;

/**
 * Runs the shared cross-SDK fixtures through the Laravel service, with the
 * result cache off and on, and compares every answer with the PHP SDK's.
 *
 * @phpstan-type ContractCase array{op: string, args: array<string, mixed>, expect: array<string, mixed>}
 */
final class ContractTest extends TestCase
{
    /** Contract operation => [method of GeoService, method of the PHP SDK]. */
    public const OPERATIONS = [
        'get_regions' => ['regions', 'getRegions'],
        'get_districts' => ['districts', 'getDistricts'],
        'get_wards' => ['wards', 'getWards'],
        'get_all_locations' => ['allLocations', 'getAllLocations'],
        'get_region_by_id' => ['regionById', 'getRegionById'],
        'get_district_by_id' => ['districtById', 'getDistrictById'],
        'get_ward_by_id' => ['wardById', 'getWardById'],
        'get_location_by_id' => ['locationById', 'getLocationById'],
        'get_region_by_name' => ['regionByName', 'getRegionByName'],
        'get_district_by_name' => ['districtByName', 'getDistrictByName'],
        'get_ward_by_name' => ['wardByName', 'getWardByName'],
        'get_districts_by_region' => ['districtsByRegion', 'getDistrictsByRegion'],
        'get_wards_by_district' => ['wardsByDistrict', 'getWardsByDistrict'],
        'get_wards_by_region' => ['wardsByRegion', 'getWardsByRegion'],
        'get_parent' => ['parent', 'getParent'],
        'get_children' => ['children', 'getChildren'],
        'get_location_hierarchy' => ['locationHierarchy', 'getLocationHierarchy'],
        'search_regions' => ['searchRegions', 'searchRegions'],
        'search_districts' => ['searchDistricts', 'searchDistricts'],
        'search_wards' => ['searchWards', 'searchWards'],
        'search_locations' => ['searchLocations', 'searchLocations'],
        'search_key' => ['searchKey', 'searchKey'],
        'get_dataset_info' => ['datasetInfo', 'getDatasetInfo'],
    ];

    /** Contract argument => parameter name. */
    private const ARGUMENTS = [
        'id' => 'id',
        'name' => 'name',
        'query' => 'query',
        'value' => 'value',
        'region_id' => 'regionId',
        'district_id' => 'districtId',
        'within' => 'within',
        'limit' => 'limit',
        'fuzzy' => 'fuzzy',
    ];

    /** @return iterable<string, array{ContractCase}> */
    public static function contractCases(): iterable
    {
        foreach (self::contract()['cases'] as $index => $case) {
            yield sprintf('#%d %s %s', $index, $case['op'], json_encode($case['args'], JSON_THROW_ON_ERROR)) => [$case];
        }
    }

    public function testFixturesAreForTheInstalledPhpPackage(): void
    {
        $contract = self::contract();
        $info = app(GeoService::class)->datasetInfo();

        self::assertSame($contract['contract_version'], $info->contractVersion);
        self::assertSame($contract['dataset_version'], $info->datasetVersion);
        self::assertSame(433, $contract['case_count']);
        self::assertCount(433, $contract['cases']);

        $used = array_values(array_unique(array_column($contract['cases'], 'op')));
        sort($used);
        $known = array_keys(self::OPERATIONS);
        sort($known);
        self::assertSame($known, $used);
    }

    /** @param ContractCase $case */
    #[DataProvider('contractCases')]
    public function testContractWithTheCacheOff(array $case): void
    {
        $geo = app(GeoService::class);

        $result = self::invoke($geo, $case);
        $fromSdk = self::invoke(null, $case);

        self::assertSame($case['expect'], self::reduce($case, $result));
        if ($result instanceof \Throwable || $result instanceof DatasetInfo) {
            self::assertEquals(self::describe($fromSdk), self::describe($result));
        } else {
            // Without the cache the service returns the PHP SDK's own objects.
            self::assertSame($fromSdk, $result);
        }
    }

    /** @param ContractCase $case */
    #[DataProvider('contractCases')]
    public function testContractWithTheCacheOn(array $case): void
    {
        $geo = $this->enableCache();

        $first = self::invoke($geo, $case);   // computed, and stored if anything was found
        $second = self::invoke($geo, $case);  // served from the cache where it was stored

        self::assertSame($case['expect'], self::reduce($case, $first));
        self::assertSame($case['expect'], self::reduce($case, $second));
        // Cached records are copies, so compare by value with the PHP SDK's answer.
        self::assertEquals(self::describe(self::invoke(null, $case)), self::describe($second));
    }

    /**
     * Call the operation on the Laravel service, or on the PHP SDK when
     * `$geo` is null. An exception is returned, not thrown.
     *
     * @param ContractCase $case
     */
    private static function invoke(?GeoService $geo, array $case): mixed
    {
        $arguments = [];
        foreach ($case['args'] as $name => $value) {
            $arguments[self::parameterFor($name)] = $value;
        }
        [$laravel, $sdk] = self::methodsFor($case['op']);
        $method = $geo === null ? [TanzaniaGeo::class, $sdk] : [$geo, $laravel];
        self::assertIsCallable($method);

        try {
            // Called from here, not through call_user_func or reflection, so
            // that this file's strict_types applies to the arguments.
            return $method(...$arguments);
        } catch (AmbiguousNameException|\InvalidArgumentException|\TypeError $exception) {
            return $exception;
        }
    }

    /**
     * Reduce a result to the form the fixtures record.
     *
     * @param ContractCase $case
     *
     * @return array<string, mixed>
     */
    private static function reduce(array $case, mixed $result): array
    {
        if ($result instanceof AmbiguousNameException) {
            return ['error' => 'ambiguous_name', 'ids' => self::ids($result->matches)];
        }
        if ($result instanceof \Throwable) {
            return ['error' => 'invalid_argument'];
        }
        if (array_key_exists('value', $case['expect'])) {
            if ($result instanceof DatasetInfo) {
                $result = $result->toArray();
                unset($result['contract_version']);  // not part of contract 1.0.0's get_dataset_info
            }

            return ['value' => $result];
        }
        if (array_key_exists('id', $case['expect'])) {
            self::assertTrue($result === null || $result instanceof Location);

            return ['id' => $result?->id];
        }
        self::assertTrue($result === null || is_array($result));

        return ['ids' => $result === null ? null : self::ids($result)];
    }

    /**
     * A result in a form that can be compared between two calls: an exception
     * becomes its class and what it carries, anything else stays as it is.
     */
    private static function describe(mixed $result): mixed
    {
        if ($result instanceof AmbiguousNameException) {
            return [$result::class, $result->query, $result->matches];
        }

        return $result instanceof \Throwable ? $result::class : $result;
    }

    private static function parameterFor(string $argument): string
    {
        return self::ARGUMENTS[$argument] ?? self::fail("no parameter for {$argument}");
    }

    /** @return array{string, string} */
    private static function methodsFor(string $operation): array
    {
        return self::OPERATIONS[$operation] ?? self::fail("no method for {$operation}");
    }

    /**
     * @param array<array-key, mixed> $records
     *
     * @return list<string>
     */
    private static function ids(array $records): array
    {
        self::assertTrue(array_is_list($records));
        $ids = [];
        foreach ($records as $record) {
            self::assertInstanceOf(Location::class, $record);
            $ids[] = $record->id;
        }

        return $ids;
    }
}
