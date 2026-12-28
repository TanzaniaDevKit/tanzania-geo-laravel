<?php

declare(strict_types=1);

namespace TanzaniaDevKit\LaravelGeo\Tests;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use TanzaniaDevKit\LaravelGeo\Facades\Geo;
use TanzaniaDevKit\LaravelGeo\GeoService;
use TanzaniaDevKit\LaravelGeo\GeoServiceProvider;
use TanzaniaDevKit\LaravelGeo\Rules\LocationId;
use TanzaniaDevKit\TanzaniaGeo\Region;
use TanzaniaDevKit\TanzaniaGeo\TanzaniaGeo;

final class ServiceProviderTest extends TestCase
{
    public function testTheServiceIsASingletonReachableThreeWays(): void
    {
        $service = app(GeoService::class);

        self::assertInstanceOf(GeoService::class, $service);
        self::assertSame($service, app(GeoService::class));
        self::assertSame($service, app('tanzania-geo'));
        self::assertSame($service, Geo::getFacadeRoot());
        self::assertTrue(app()->isShared(GeoService::class));
    }

    public function testPackageDiscoveryIsDeclaredInComposerJson(): void
    {
        $composer = json_decode((string) file_get_contents(self::ROOT . '/composer.json'), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($composer);

        self::assertSame(
            ['providers' => [GeoServiceProvider::class], 'aliases' => ['Geo' => Geo::class]],
            data_get($composer, 'extra.laravel'),
        );
        self::assertSame('^0.1.0', data_get($composer, ['require', 'tanzaniadevkit/tanzania-geo']));
    }

    public function testDependencyInjectionIntoARouteAndAClass(): void
    {
        Route::get('/_injected', static fn(GeoService $geo) => ['count' => count($geo->regions())]);

        $this->get('/_injected')->assertOk()->assertExactJson(['count' => 31]);

        $consumer = app(Fixtures\LocationController::class);
        self::assertCount(31, (array) $consumer->regions()->getData(true));
    }

    public function testTheServiceCanBeReplacedInTheContainer(): void
    {
        $fake = new class extends GeoService {
            public function regions(): array
            {
                return [];
            }
        };
        $this->app?->instance(GeoService::class, $fake);
        Geo::clearResolvedInstance(GeoService::class);

        self::assertSame([], Geo::regions());
        self::assertSame($fake, app('tanzania-geo'));
    }

    public function testTheFacadeCanBeMocked(): void
    {
        $region = TanzaniaGeo::getRegionById('TZ-REG-ARUSHA');
        Geo::shouldReceive('regionById')->once()->with('anything')->andReturn($region);

        self::assertSame($region, Geo::regionById('anything'));
    }

    public function testConfigurationDefaults(): void
    {
        self::assertSame(
            ['enabled' => false, 'store' => null, 'ttl' => 86400, 'prefix' => 'tanzania-geo', 'scope' => 'search'],
            config('tanzania-geo.cache'),
        );
        self::assertSame(['cache'], array_keys((array) config('tanzania-geo')));
    }

    public function testApplicationConfigurationOverridesTheDefaults(): void
    {
        config(['tanzania-geo.cache.ttl' => 60]);

        self::assertSame(60, config('tanzania-geo.cache.ttl'));
        self::assertSame('tanzania-geo', config('tanzania-geo.cache.prefix'));
    }

    public function testTheConfigurationFileCanBePublished(): void
    {
        $target = config_path('tanzania-geo.php');
        File::delete($target);

        try {
            self::assertSame(0, Artisan::call('vendor:publish', ['--tag' => 'tanzania-geo-config']));
            self::assertFileEquals(self::ROOT . '/config/tanzania-geo.php', $target);
        } finally {
            File::delete($target);
        }
    }

    public function testTheTranslationsCanBePublishedAndAreLoaded(): void
    {
        self::assertSame('The selected :attribute is not a known region.', trans('tanzania-geo::validation.region'));

        $target = lang_path('vendor/tanzania-geo');
        File::deleteDirectory($target);

        try {
            self::assertSame(0, Artisan::call('vendor:publish', ['--tag' => 'tanzania-geo-lang']));
            self::assertFileEquals(self::ROOT . '/lang/en/validation.php', "{$target}/en/validation.php");
        } finally {
            File::deleteDirectory($target);
        }
    }

    public function testTheAboutCommandReportsVersions(): void
    {
        self::assertSame(0, Artisan::call('about', ['--json' => true]));
        $about = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($about);

        self::assertSame(
            [
                'laravel_package' => GeoServiceProvider::VERSION,
                'php_package' => TanzaniaGeo::VERSION,
                'dataset' => '0.1.0',
                'api_contract' => '1.0.0',
                'records' => '31 regions, 154 districts, 4080 wards',
                'result_cache' => 'off',
            ],
            $about['tanzania_geo'] ?? null,
        );
    }

    public function testTheAboutCommandReportsTheCacheScope(): void
    {
        foreach (['search' => 'on, for searches', 'all' => 'on, for searches and lookups'] as $scope => $expected) {
            config(['tanzania-geo.cache.enabled' => true, 'tanzania-geo.cache.scope' => $scope]);
            Artisan::call('about', ['--json' => true]);

            self::assertSame($expected, data_get(json_decode(Artisan::output(), true), 'tanzania_geo.result_cache'));
        }
    }

    public function testNothingNeedsADatabase(): void
    {
        // Point the application at a database that cannot exist.
        config(['database.default' => 'nowhere', 'database.connections' => []]);

        self::assertInstanceOf(Region::class, Geo::regionByName('arusha'));
        self::assertCount(53, Geo::wardsByDistrict('TZ-DIS-ARUSHA-ARUMERU'));
        self::assertNotSame([], Geo::searchLocations('moro', fuzzy: true));
        self::assertCount(4265, Geo::allLocations());
        self::assertTrue(validator(['ward' => 'TZ-WRD-ARUSHA-ARUMERU-AKHERI'], ['ward' => LocationId::ward()])->passes());

        // And this is what any use of the database would have done.
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/nowhere/');
        DB::connection()->getPdo();
    }

    public function testAMistakeInTheCacheConfigurationIsReportedClearly(): void
    {
        $mistakes = [
            'enabled' => ['perhaps', 'tanzania-geo.cache.enabled must be true or false.'],
            'store' => ['', 'tanzania-geo.cache.store must be the name of a cache store, or null for the default store.'],
            'ttl' => [0, 'tanzania-geo.cache.ttl must be a whole number of seconds, 1 or more, or null to keep entries.'],
            'prefix' => ['', 'tanzania-geo.cache.prefix must be a non-empty string.'],
            'scope' => ['everything', "tanzania-geo.cache.scope must be 'search' or 'all'."],
        ];
        foreach ($mistakes as $setting => [$value, $message]) {
            config(['tanzania-geo.cache' => [$setting => $value] + ['enabled' => true, 'store' => 'array', 'ttl' => 60, 'prefix' => 'x', 'scope' => 'all']]);
            $this->app?->forgetInstance(GeoService::class);

            try {
                app(GeoService::class);
                self::fail("a bad {$setting} was accepted");
            } catch (\InvalidArgumentException $exception) {
                self::assertSame($message, $exception->getMessage());
            }
        }
    }

    public function testEnvironmentStyleValuesAreAccepted(): void
    {
        // Values read with env() arrive as strings.
        config(['tanzania-geo.cache' => ['enabled' => 'true', 'store' => null, 'ttl' => '3600', 'prefix' => 'geo']]);
        $this->app?->forgetInstance(GeoService::class);
        self::assertCount(31, app(GeoService::class)->regions());

        config(['tanzania-geo.cache' => ['enabled' => '0']]);
        $this->app?->forgetInstance(GeoService::class);
        self::assertCount(31, app(GeoService::class)->regions());
    }
}
