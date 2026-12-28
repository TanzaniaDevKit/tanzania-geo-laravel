<?php

declare(strict_types=1);

namespace TanzaniaDevKit\LaravelGeo\Tests;

use TanzaniaDevKit\LaravelGeo\Facades\Geo;
use TanzaniaDevKit\TanzaniaGeo\District;
use TanzaniaDevKit\TanzaniaGeo\Exception\AmbiguousNameException;
use TanzaniaDevKit\TanzaniaGeo\Location;
use TanzaniaDevKit\TanzaniaGeo\Region;
use TanzaniaDevKit\TanzaniaGeo\TanzaniaGeo;
use TanzaniaDevKit\TanzaniaGeo\Ward;

/**
 * Every method through the facade, checked against the PHP SDK.
 */
final class FacadeTest extends TestCase
{
    private const REGION = 'TZ-REG-ARUSHA';
    private const DISTRICT = 'TZ-DIS-ARUSHA-ARUMERU';
    private const WARD = 'TZ-WRD-ARUSHA-ARUMERU-AKHERI';

    public function testTheGlobalAliasIsTheFacade(): void
    {
        self::assertTrue(class_exists('Geo'));
        self::assertSame(Geo::regions(), \Geo::regions());
    }

    public function testListings(): void
    {
        self::assertSame(TanzaniaGeo::getRegions(), Geo::regions());
        self::assertSame(TanzaniaGeo::getDistricts(), Geo::districts());
        self::assertSame(TanzaniaGeo::getWards(), Geo::wards());
        self::assertSame(TanzaniaGeo::getAllLocations(), Geo::allLocations());
        self::assertSame(TanzaniaGeo::getDistrictsByRegion(self::REGION), Geo::districtsByRegion(self::REGION));
        self::assertSame(TanzaniaGeo::getWardsByDistrict(self::DISTRICT), Geo::wardsByDistrict(self::DISTRICT));
        self::assertSame(TanzaniaGeo::getWardsByRegion(self::REGION), Geo::wardsByRegion(self::REGION));
        self::assertSame(TanzaniaGeo::getChildren(self::REGION), Geo::children(self::REGION));
        self::assertSame(TanzaniaGeo::getChildren(self::DISTRICT), Geo::children(self::DISTRICT));

        self::assertCount(31, Geo::regions());
        self::assertCount(6, Geo::districtsByRegion(self::REGION));
        self::assertCount(53, Geo::wardsByDistrict(self::DISTRICT));
    }

    public function testLookups(): void
    {
        self::assertSame(TanzaniaGeo::getRegionById(self::REGION), Geo::regionById(self::REGION));
        self::assertSame(TanzaniaGeo::getDistrictById(self::DISTRICT), Geo::districtById(self::DISTRICT));
        self::assertSame(TanzaniaGeo::getWardById(self::WARD), Geo::wardById(self::WARD));
        self::assertSame(TanzaniaGeo::getLocationById(self::WARD), Geo::locationById(self::WARD));
        self::assertSame(TanzaniaGeo::getParent(self::WARD), Geo::parent(self::WARD));
        self::assertSame(TanzaniaGeo::getLocationHierarchy(self::WARD), Geo::locationHierarchy(self::WARD));

        self::assertInstanceOf(Region::class, Geo::regionById(self::REGION));
        self::assertInstanceOf(District::class, Geo::parent(self::WARD));
        self::assertInstanceOf(Ward::class, Geo::locationById(self::WARD));
        self::assertSame(
            ['Arusha', 'Arumeru', 'Akheri'],
            array_map(static fn(Location $location): string => $location->name, Geo::locationHierarchy(self::WARD) ?? []),
        );
    }

    public function testLookupsByNameAndNamedArguments(): void
    {
        self::assertSame('Dar es Salaam', Geo::regionByName('DAR-ES-SALAAM')?->name);
        self::assertSame("Hanang'", Geo::districtByName('hanang')?->name);
        self::assertSame('TZ-WRD-TANGA-TANGA-MAJENGO', Geo::wardByName('Majengo', within: 'TZ-DIS-TANGA-TANGA')?->id);
        self::assertSame('TZ-WRD-TANGA-TANGA-MAJENGO', Geo::wardByName('Majengo', 'TZ-DIS-TANGA-TANGA')?->id);
        self::assertSame(self::DISTRICT, Geo::districtByName('Arumeru', within: self::REGION)?->id);
    }

    public function testSearchAndNamedArguments(): void
    {
        self::assertSame(TanzaniaGeo::searchRegions('ar'), Geo::searchRegions('ar'));
        self::assertSame(TanzaniaGeo::searchDistricts('ar', within: self::REGION), Geo::searchDistricts('ar', within: self::REGION));
        self::assertSame(
            TanzaniaGeo::searchWards('ma', within: 'TZ-REG-TANGA', limit: 10),
            Geo::searchWards('ma', within: 'TZ-REG-TANGA', limit: 10),
        );
        self::assertSame(TanzaniaGeo::searchLocations('morogro', fuzzy: true), Geo::searchLocations('morogro', fuzzy: true));
        self::assertSame(TanzaniaGeo::searchLocations('ma', null, 5, true), Geo::searchLocations('ma', null, 5, true));
        self::assertSame('Morogoro', Geo::searchLocations('morogro', fuzzy: true)[0]->name);
        self::assertCount(10, Geo::searchWards('ma', within: 'TZ-REG-TANGA', limit: 10));
    }

    public function testOther(): void
    {
        self::assertEquals(TanzaniaGeo::getDatasetInfo(), Geo::datasetInfo());
        self::assertSame('0.1.0', Geo::datasetInfo()->datasetVersion);
        self::assertSame('dar es salaam', Geo::searchKey('Dar-es-Salaam'));
    }

    public function testNotFoundIsNullOrAnEmptyArray(): void
    {
        self::assertNull(Geo::regionById('TZ-REG-NOWHERE'));
        self::assertNull(Geo::regionById(self::DISTRICT));
        self::assertNull(Geo::wardByName('Atlantis'));
        self::assertNull(Geo::parent(self::REGION));
        self::assertNull(Geo::locationHierarchy('nope'));
        self::assertSame([], Geo::districtsByRegion(''));
        self::assertSame([], Geo::wardsByDistrict(self::REGION));
        self::assertSame([], Geo::children(self::WARD));
        self::assertSame([], Geo::searchLocations(''));
        self::assertSame([], Geo::searchLocations('zzzzzz'));
    }

    public function testAnAmbiguousNameIsThePhpSdksException(): void
    {
        $this->expectException(AmbiguousNameException::class);
        $this->expectExceptionMessage('20 wards are named "Majengo". Pass within: to choose one, or read $exception->matches.');

        Geo::wardByName('Majengo');
    }

    public function testAnInvalidLimitIsThePhpSdksException(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('limit must be 1 or more, got 0');

        Geo::searchWards('ma', limit: 0);
    }

    public function testAWrongTypeIsATypeError(): void
    {
        $this->expectException(\TypeError::class);

        Geo::regionById([]);  // @phpstan-ignore argument.type
    }

    public function testArgumentsPassedThroughTheFacadeAreConvertedByPhp(): void
    {
        // A facade forwards the call from framework code, which does not use
        // strict types. So even from a strict file, PHP converts a numeric
        // string for an int parameter. Documented under "Limitations".
        self::assertCount(3, Geo::searchWards('ma', limit: '3'));  // @phpstan-ignore argument.type
    }

    public function testRecordsWorkWithCollectionsAndJson(): void
    {
        $options = collect(Geo::districtsByRegion(self::REGION))->pluck('name', 'id');

        self::assertSame('Arumeru', $options[self::DISTRICT]);
        self::assertCount(6, $options);
        self::assertSame(
            ['id' => self::REGION, 'name' => 'Arusha', 'level' => 'region', 'country_code' => 'TZ', 'parent_id' => null],
            json_decode(response()->json(Geo::regionById(self::REGION))->getContent() ?: '', true),
        );
        self::assertSame(53, collect(Geo::wards())->where('districtId', self::DISTRICT)->count());
    }
}
