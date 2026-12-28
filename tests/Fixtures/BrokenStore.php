<?php

declare(strict_types=1);

namespace TanzaniaDevKit\LaravelGeo\Tests\Fixtures;

use Illuminate\Cache\ArrayStore;

/**
 * A cache store that is down: every read and write throws.
 */
final class BrokenStore extends ArrayStore
{
    public int $attempts = 0;

    public function get($key)
    {
        $this->attempts++;

        throw new \RuntimeException('the cache store is down');
    }

    public function put($key, $value, $seconds)
    {
        $this->attempts++;

        throw new \RuntimeException('the cache store is down');
    }

    public function forever($key, $value)
    {
        $this->attempts++;

        throw new \RuntimeException('the cache store is down');
    }
}
