<?php

declare(strict_types=1);

namespace TanzaniaDevKit\LaravelGeo\Tests;

use TanzaniaDevKit\LaravelGeo\Facades\Geo;
use TanzaniaDevKit\LaravelGeo\GeoService;
use TanzaniaDevKit\TanzaniaGeo\TanzaniaGeo;

/**
 * The Laravel service offers exactly what the PHP SDK offers, under the same
 * signatures. If the SDK gains, loses or changes a method, these tests fail
 * until this package follows.
 */
final class ApiParityTest extends TestCase
{
    public function testEveryMethodOfThePhpSdkHasACounterpartWithTheSameSignature(): void
    {
        $sdk = self::signatures(TanzaniaGeo::class, static: true);
        $service = self::signatures(GeoService::class, static: false);

        $expected = [];
        foreach ($sdk as $method => $signature) {
            $expected[self::laravelName($method)] = $signature;
        }
        ksort($expected);

        // children() returns `array` in both; only its documented element type
        // is wider here (list<Location>), which the signature does not show.
        self::assertSame($expected, $service);
        self::assertCount(23, $service);
    }

    public function testTheNamesFollowOneRule(): void
    {
        self::assertSame('regions', self::laravelName('getRegions'));
        self::assertSame('regionById', self::laravelName('getRegionById'));
        self::assertSame('districtsByRegion', self::laravelName('getDistrictsByRegion'));
        self::assertSame('wardsByDistrict', self::laravelName('getWardsByDistrict'));
        self::assertSame('allLocations', self::laravelName('getAllLocations'));
        self::assertSame('searchWards', self::laravelName('searchWards'));
        self::assertSame('searchKey', self::laravelName('searchKey'));

        $fromContractTest = array_column(ContractTest::OPERATIONS, 0, 1);
        foreach ($fromContractTest as $sdk => $laravel) {
            self::assertSame($laravel, self::laravelName($sdk));
        }
    }

    public function testTheFacadeDocumentsEveryMethodWithTheSameParameters(): void
    {
        $docblock = (string) (new \ReflectionClass(Geo::class))->getDocComment();
        preg_match_all('/@method static (\S+) (\w+)\(([^)]*)\)/', $docblock, $matches, PREG_SET_ORDER);

        $documented = [];
        foreach ($matches as [, , $method, $parameters]) {
            $documented[$method] = $parameters;
        }
        ksort($documented);

        $actual = [];
        foreach ((new \ReflectionClass(GeoService::class))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->isConstructor()) {
                continue;
            }
            $actual[$method->getName()] = implode(', ', array_map(
                static fn(\ReflectionParameter $parameter): string => $parameter->getType() . ' $' . $parameter->getName()
                    . ($parameter->isDefaultValueAvailable() ? ' = ' . strtolower(var_export($parameter->getDefaultValue(), true)) : ''),
                $method->getParameters(),
            ));
        }
        ksort($actual);

        self::assertSame($actual, $documented);
    }

    public function testTheServiceHoldsNoDataOfItsOwn(): void
    {
        // Every public method must reach the PHP SDK; none may answer from
        // anything stored in this package.
        $source = (string) file_get_contents(self::ROOT . '/src/GeoService.php');
        foreach ((new \ReflectionClass(GeoService::class))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->isConstructor()) {
                continue;
            }
            $lines = array_slice(explode("\n", $source), (int) $method->getStartLine() - 1, (int) $method->getEndLine() - (int) $method->getStartLine() + 1);
            self::assertStringContainsString('TanzaniaGeo::', implode("\n", $lines), $method->getName());
        }

        // And the package ships no dataset: nothing but source, config and translations.
        $bytes = $identifiers = 0;
        foreach (['src', 'config', 'lang'] as $directory) {
            $tree = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::ROOT . "/{$directory}", \FilesystemIterator::SKIP_DOTS));
            foreach ($tree as $file) {
                if ($file instanceof \SplFileInfo) {
                    $bytes += $file->getSize();
                    $identifiers += (int) preg_match_all('/TZ-(REG|DIS|WRD)-/', (string) file_get_contents($file->getPathname()));
                }
            }
        }
        self::assertLessThan(60_000, $bytes, 'the package should be a few small files');
        self::assertLessThan(10, $identifiers, 'identifiers may appear in documentation examples only');
    }

    /**
     * The Laravel name of a PHP SDK method: drop a leading "get".
     */
    private static function laravelName(string $sdkMethod): string
    {
        return str_starts_with($sdkMethod, 'get') ? lcfirst(substr($sdkMethod, 3)) : $sdkMethod;
    }

    /**
     * @param class-string $class
     *
     * @return array<string, string> method => "(parameters): return type"
     */
    private static function signatures(string $class, bool $static): array
    {
        $signatures = [];
        foreach ((new \ReflectionClass($class))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->isConstructor()) {
                continue;
            }
            self::assertSame($static, $method->isStatic(), $method->getName());
            $parameters = array_map(
                static fn(\ReflectionParameter $parameter): string => $parameter->getType() . ' $' . $parameter->getName()
                    . ($parameter->isDefaultValueAvailable() ? ' = ' . strtolower(var_export($parameter->getDefaultValue(), true)) : ''),
                $method->getParameters(),
            );
            $signatures[$method->getName()] = '(' . implode(', ', $parameters) . '): ' . $method->getReturnType();
        }
        ksort($signatures);

        return $signatures;
    }
}
