<?php

declare(strict_types=1);

namespace TanzaniaDevKit\LaravelGeo;

use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Console\AboutCommand;
use Illuminate\Support\ServiceProvider;
use TanzaniaDevKit\LaravelGeo\Support\ResultCache;
use TanzaniaDevKit\TanzaniaGeo\TanzaniaGeo;

/**
 * Registered automatically through package discovery.
 */
class GeoServiceProvider extends ServiceProvider
{
    /** Version of this package. */
    public const VERSION = '0.1.0';

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/tanzania-geo.php', 'tanzania-geo');

        $this->app->singleton(
            GeoService::class,
            static fn(Container $app): GeoService => new GeoService(self::resultCache($app)),
        );
        $this->app->alias(GeoService::class, 'tanzania-geo');
    }

    public function boot(): void
    {
        $this->loadTranslationsFrom(__DIR__ . '/../lang', 'tanzania-geo');

        if ($this->app->runningInConsole()) {
            $this->publishes(
                [__DIR__ . '/../config/tanzania-geo.php' => $this->app->configPath('tanzania-geo.php')],
                'tanzania-geo-config',
            );
            $this->publishes(
                [__DIR__ . '/../lang' => $this->app->langPath('vendor/tanzania-geo')],
                'tanzania-geo-lang',
            );
        }

        if (class_exists(AboutCommand::class)) {
            // Shown by `php artisan about`.
            AboutCommand::add('Tanzania Geo', static function (): array {
                $info = TanzaniaGeo::getDatasetInfo();
                $counts = $info->recordCounts;

                return [
                    'Laravel package' => self::VERSION,
                    'PHP package' => TanzaniaGeo::VERSION,
                    'Dataset' => $info->datasetVersion,
                    'API contract' => $info->contractVersion,
                    'Records' => sprintf('%d regions, %d districts, %d wards', $counts['regions'], $counts['districts'], $counts['wards']),
                    'Result cache' => self::describeCache(self::cacheSettings(app())),
                ];
            });
        }
    }

    /**
     * The cache described by config/tanzania-geo.php, or null when it is off.
     */
    private static function resultCache(Container $app): ?ResultCache
    {
        $settings = self::cacheSettings($app);
        if (!$settings['enabled']) {
            return null;
        }

        return new ResultCache(
            // Resolved on first use: enabling the cache does not open a store
            // for a request that never looks anything up.
            static fn() => $app->make(CacheFactory::class)->store($settings['store']),
            $settings['ttl'],
            $settings['prefix'],
            static function (\Throwable $failure) use ($app): void {
                if ($app->bound(ExceptionHandler::class)) {
                    $app->make(ExceptionHandler::class)->report($failure);
                }
            },
            $settings['scope'] === 'all',
        );
    }

    /**
     * The `cache` settings, checked. A mistake in the configuration is
     * reported when the service is first used, not silently ignored.
     *
     * @return array{enabled: bool, store: string|null, ttl: int|null, prefix: string, scope: 'search'|'all'}
     */
    private static function cacheSettings(Container $app): array
    {
        $settings = $app->make(Config::class)->get('tanzania-geo.cache');
        $settings = is_array($settings) ? $settings : [];

        $enabled = filter_var($settings['enabled'] ?? false, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);
        if ($enabled === null) {
            throw new \InvalidArgumentException('tanzania-geo.cache.enabled must be true or false.');
        }

        $store = $settings['store'] ?? null;
        if ($store !== null && (!is_string($store) || $store === '')) {
            throw new \InvalidArgumentException('tanzania-geo.cache.store must be the name of a cache store, or null for the default store.');
        }

        $ttl = $settings['ttl'] ?? null;
        if ($ttl !== null) {
            $ttl = filter_var($ttl, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1], 'flags' => FILTER_NULL_ON_FAILURE]);
            if ($ttl === null) {
                throw new \InvalidArgumentException('tanzania-geo.cache.ttl must be a whole number of seconds, 1 or more, or null to keep entries.');
            }
        }

        $prefix = $settings['prefix'] ?? 'tanzania-geo';
        if (!is_string($prefix) || $prefix === '') {
            throw new \InvalidArgumentException('tanzania-geo.cache.prefix must be a non-empty string.');
        }

        $scope = $settings['scope'] ?? 'search';
        if ($scope !== 'search' && $scope !== 'all') {
            throw new \InvalidArgumentException("tanzania-geo.cache.scope must be 'search' or 'all'.");
        }

        return ['enabled' => $enabled, 'store' => $store, 'ttl' => $ttl, 'prefix' => $prefix, 'scope' => $scope];
    }

    /**
     * @param array{enabled: bool, scope: 'search'|'all', ...} $settings
     */
    private static function describeCache(array $settings): string
    {
        if (!$settings['enabled']) {
            return 'off';
        }

        return $settings['scope'] === 'all' ? 'on, for searches and lookups' : 'on, for searches';
    }
}
