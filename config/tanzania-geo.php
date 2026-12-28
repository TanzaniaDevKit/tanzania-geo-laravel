<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Result cache
    |--------------------------------------------------------------------------
    |
    | Off by default. The data is embedded in the tanzania-geo PHP package as
    | constant arrays that OPcache keeps in shared memory, so a lookup by
    | identifier takes microseconds: faster than a round trip to any cache
    | store. Only a search scans every name, and only a search gains from a
    | cache.
    |
    | Nothing needs invalidating: cache keys include the package and dataset
    | versions, and the data for a given version never changes.
    |
    */

    'cache' => [

        'enabled' => env('TANZANIA_GEO_CACHE', false),

        // A store from config/cache.php. Null uses the application's default store.
        'store' => env('TANZANIA_GEO_CACHE_STORE'),

        // Seconds an entry is kept. Null keeps it until the store evicts it.
        'ttl' => 86400,

        // First part of every cache key.
        'prefix' => 'tanzania-geo',

        // What is cached when the cache is enabled:
        //   'search'  the four search methods. The right choice with OPcache.
        //   'all'     also every lookup and listing that takes an argument.
        //             Worth it only where OPcache is unavailable; with OPcache
        //             it makes those lookups slower, not faster.
        'scope' => env('TANZANIA_GEO_CACHE_SCOPE', 'search'),

    ],

];
