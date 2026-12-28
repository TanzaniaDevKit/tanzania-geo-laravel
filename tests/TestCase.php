<?php

declare(strict_types=1);

namespace TanzaniaDevKit\LaravelGeo\Tests;

use Orchestra\Testbench\TestCase as Testbench;
use TanzaniaDevKit\LaravelGeo\Facades\Geo;
use TanzaniaDevKit\LaravelGeo\GeoService;
use TanzaniaDevKit\LaravelGeo\GeoServiceProvider;

/**
 * A minimal Laravel application with this package's provider loaded.
 */
abstract class TestCase extends Testbench
{
    public const ROOT = __DIR__ . '/..';

    protected function getPackageProviders($app): array
    {
        return [GeoServiceProvider::class];
    }

    protected function getPackageAliases($app): array
    {
        return ['Geo' => Geo::class];
    }

    /**
     * Turn the result cache on for the rest of this test, using an in-memory
     * store, and return the service that uses it. The scope is `all` unless
     * overridden, so that every cacheable operation goes through the store.
     *
     * @param array<string, mixed> $settings overrides for tanzania-geo.cache
     */
    protected function enableCache(array $settings = []): GeoService
    {
        // `serialize` makes the in-memory store behave like a real one: what
        // comes back is a copy that went through serialize() and unserialize().
        config(['cache.stores.geo-test' => ['driver' => 'array', 'serialize' => true]]);
        config(['tanzania-geo.cache' => $settings + ['enabled' => true, 'store' => 'geo-test', 'ttl' => 600, 'prefix' => 'tanzania-geo', 'scope' => 'all']]);
        $this->app?->forgetInstance(GeoService::class);
        Geo::clearResolvedInstance(GeoService::class);

        return app(GeoService::class);
    }

    /**
     * The shared cross-SDK fixtures.
     *
     * @return array{contract_version: string, dataset_version: string, case_count: int, cases: list<array{op: string, args: array<string, mixed>, expect: array<string, mixed>}>}
     */
    protected static function contract(): array
    {
        /** @var array{contract_version: string, dataset_version: string, case_count: int, cases: list<array{op: string, args: array<string, mixed>, expect: array<string, mixed>}>} $contract */
        $contract = json_decode((string) file_get_contents(self::ROOT . '/data/contract.json'), true, flags: JSON_THROW_ON_ERROR);

        return $contract;
    }
}
