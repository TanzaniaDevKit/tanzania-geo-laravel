<?php

declare(strict_types=1);

namespace TanzaniaDevKit\LaravelGeo\Support;

use Illuminate\Contracts\Cache\Repository;
use TanzaniaDevKit\TanzaniaGeo\TanzaniaGeo;

/**
 * Stores results of the PHP SDK in a Laravel cache store.
 *
 * Caching is an optimisation and never a dependency: if the store fails, the
 * failure is reported once and the caller computes the result as if caching
 * were off.
 *
 * @internal
 */
final class ResultCache
{
    /** After a store failure, do not try it again for this many seconds. */
    private const BACK_OFF = 30;

    private ?Repository $store = null;

    private int $suspendedUntil = 0;

    private readonly string $namespace;

    /**
     * @param \Closure(): Repository        $resolveStore called on first use, so an unused cache is never opened
     * @param int|null                      $ttl          seconds; null keeps entries until the store evicts them
     * @param \Closure(\Throwable): void    $report       told about a store failure
     * @param bool                          $lookups      also cache lookups and listings, not only searches
     */
    public function __construct(
        private readonly \Closure $resolveStore,
        private readonly ?int $ttl,
        string $prefix,
        private readonly \Closure $report,
        public readonly bool $lookups = false,
    ) {
        // The data for one package version and one dataset version never
        // changes, so entries never go stale and nothing needs invalidating:
        // an upgrade simply starts using new keys.
        $this->namespace = sprintf('%s:%s-%s:', $prefix, TanzaniaGeo::VERSION, TanzaniaGeo::getDatasetInfo()->datasetVersion);
    }

    /**
     * The key for one call. Hashed: arguments come from users, and stores
     * limit the length and characters of a key.
     *
     * @param list<scalar|null> $arguments
     */
    public function key(string $operation, array $arguments): string
    {
        return $this->namespace . $operation . ':' . hash('xxh128', json_encode($arguments, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    /**
     * The stored value, or null if there is none or the store failed.
     */
    public function get(string $key): mixed
    {
        return $this->attempt(fn(Repository $store): mixed => $store->get($key));
    }

    public function put(string $key, mixed $value): void
    {
        $this->attempt(fn(Repository $store): bool => $this->ttl === null
            ? $store->forever($key, $value)
            : $store->put($key, $value, $this->ttl));
    }

    /**
     * @param \Closure(Repository): mixed $use
     */
    private function attempt(\Closure $use): mixed
    {
        if ($this->suspendedUntil > time()) {
            return null;
        }

        try {
            return $use($this->store ??= ($this->resolveStore)());
        } catch (\Throwable $failure) {
            $this->suspendedUntil = time() + self::BACK_OFF;
            ($this->report)($failure);

            return null;
        }
    }
}
