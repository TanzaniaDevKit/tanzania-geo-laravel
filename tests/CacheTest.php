<?php

declare(strict_types=1);

namespace TanzaniaDevKit\LaravelGeo\Tests;

use Illuminate\Cache\Events\CacheHit;
use Illuminate\Cache\Events\CacheMissed;
use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use TanzaniaDevKit\LaravelGeo\GeoService;
use TanzaniaDevKit\LaravelGeo\Tests\Fixtures\BrokenStore;
use TanzaniaDevKit\LaravelGeo\Tests\Fixtures\RecordingHandler;
use TanzaniaDevKit\TanzaniaGeo\District;
use TanzaniaDevKit\TanzaniaGeo\Exception\AmbiguousNameException;
use TanzaniaDevKit\TanzaniaGeo\TanzaniaGeo;
use TanzaniaDevKit\TanzaniaGeo\Ward;

/**
 * The optional result cache: off unless asked for, never able to change an
 * answer, and never able to break a lookup.
 */
final class CacheTest extends TestCase
{
    private const DISTRICT = 'TZ-DIS-ARUSHA-ARUMERU';
    private const WARD = 'TZ-WRD-ARUSHA-ARUMERU-AKHERI';

    /** @var list<string> */
    private array $hits = [];

    /** @var list<string> */
    private array $misses = [];

    /** @var array<string, int|null> key => seconds */
    private array $writes = [];

    protected function setUp(): void
    {
        parent::setUp();
        Event::listen(CacheHit::class, function (CacheHit $event): void {
            $this->hits[] = $event->key;
        });
        Event::listen(CacheMissed::class, function (CacheMissed $event): void {
            $this->misses[] = $event->key;
        });
        Event::listen(KeyWritten::class, function (KeyWritten $event): void {
            $this->writes[$event->key] = $event->seconds;
        });
    }

    /** @return list<int|null> */
    private function lifetimesWritten(): array
    {
        return array_values($this->writes);
    }

    private function forgetEvents(): void
    {
        $this->hits = $this->misses = $this->writes = [];
    }

    public function testTheCacheIsOffByDefaultAndNoStoreIsEverOpened(): void
    {
        $opened = 0;
        Cache::extend('watched', function () use (&$opened) {
            $opened++;

            return Cache::repository(new \Illuminate\Cache\ArrayStore());
        });
        config(['cache.default' => 'watched', 'cache.stores.watched' => ['driver' => 'watched']]);

        $geo = app(GeoService::class);
        $geo->wardsByDistrict(self::DISTRICT);
        $geo->searchLocations('moro', fuzzy: true);
        $geo->wardById(self::WARD);
        $geo->regionByName('Arusha');

        self::assertSame(0, $opened);
        self::assertSame([], $this->writes);
        self::assertSame([], $this->misses);
    }

    public function testEnablingTheCacheOpensTheStoreOnlyWhenALookupNeedsIt(): void
    {
        $opened = 0;
        Cache::extend('watched', function () use (&$opened) {
            $opened++;

            return Cache::repository(new \Illuminate\Cache\ArrayStore());
        });
        config(['cache.stores.watched' => ['driver' => 'watched']]);
        $geo = $this->enableCache(['store' => 'watched']);

        $geo->regions();
        $geo->datasetInfo();
        $geo->searchKey('Arusha');
        self::assertSame(0, $opened, 'methods that are never cached must not open the store');

        $geo->wardsByDistrict(self::DISTRICT);
        $geo->wardsByDistrict(self::DISTRICT);
        self::assertSame(1, $opened);
    }

    public function testByDefaultAnEnabledCacheCoversSearchesOnly(): void
    {
        config(['cache.stores.geo-test' => ['driver' => 'array', 'serialize' => true]]);
        config(['tanzania-geo.cache.enabled' => true, 'tanzania-geo.cache.store' => 'geo-test']);
        self::assertSame('search', config('tanzania-geo.cache.scope'));
        $geo = app(GeoService::class);

        // Lookups and listings go straight to the PHP SDK and return its own objects.
        self::assertSame(TanzaniaGeo::getWardById(self::WARD), $geo->wardById(self::WARD));
        self::assertSame(TanzaniaGeo::getWardsByDistrict(self::DISTRICT), $geo->wardsByDistrict(self::DISTRICT));
        self::assertSame(TanzaniaGeo::getLocationHierarchy(self::WARD), $geo->locationHierarchy(self::WARD));
        self::assertSame(TanzaniaGeo::getChildren(self::DISTRICT), $geo->children(self::DISTRICT));
        self::assertSame(TanzaniaGeo::getParent(self::WARD), $geo->parent(self::WARD));
        self::assertSame(TanzaniaGeo::getWardByName('Akheri', within: self::DISTRICT), $geo->wardByName('Akheri', within: self::DISTRICT));
        self::assertSame(TanzaniaGeo::getRegionByName('Arusha'), $geo->regionByName('Arusha'));
        self::assertSame([[], [], []], [$this->writes, $this->hits, $this->misses]);

        // Each of the four searches is stored, then served from the store.
        $searches = [
            'searchRegions' => static fn() => $geo->searchRegions('aru'),
            'searchDistricts' => static fn() => $geo->searchDistricts('aru'),
            'searchWards' => static fn() => $geo->searchWards('akh', fuzzy: true),
            'searchLocations' => static fn() => $geo->searchLocations('morogro', fuzzy: true),
        ];
        foreach ($searches as $operation => $search) {
            $this->forgetEvents();
            $first = $search();
            self::assertCount(1, $this->writes, $operation);
            self::assertStringContainsString(":{$operation}:", (string) array_key_first($this->writes));
            self::assertEquals($first, $search());
            self::assertCount(1, $this->hits, $operation);
        }
    }

    public function testAResultIsStoredOnceThenServedFromTheStore(): void
    {
        $geo = $this->enableCache();

        $first = $geo->wardsByDistrict(self::DISTRICT);
        self::assertCount(1, $this->writes);
        self::assertCount(1, $this->misses);
        self::assertSame([], $this->hits);

        $second = $geo->wardsByDistrict(self::DISTRICT);
        self::assertCount(1, $this->writes, 'the second call must not write again');
        self::assertCount(1, $this->hits);

        self::assertSame($first, TanzaniaGeo::getWardsByDistrict(self::DISTRICT));
        self::assertEquals($first, $second);
        self::assertNotSame($first[0], $second[0], 'a cached record is a copy that went through the store');
        self::assertContainsOnlyInstancesOf(Ward::class, $second);
        self::assertCount(53, $second);
    }

    public function testWhatIsServedReallyComesFromTheStore(): void
    {
        $geo = $this->enableCache();
        $geo->wardsByDistrict(self::DISTRICT);
        $key = array_key_first($this->writes);
        self::assertIsString($key);

        // Replace the stored list with a recognisably different one.
        $one = [TanzaniaGeo::getWardById(self::WARD)];
        Cache::store('geo-test')->put($key, $one, 600);

        self::assertEquals($one, $geo->wardsByDistrict(self::DISTRICT));
    }

    public function testKeysAreNamespacedByPackageAndDatasetVersionAndAreSafeForAnyStore(): void
    {
        $geo = $this->enableCache(['prefix' => 'my-app-geo']);
        $geo->wardsByDistrict(self::DISTRICT);
        $geo->searchLocations("a query with spaces, 'quotes' and \u{00e9}", fuzzy: true);
        $geo->searchLocations('ma', within: 'TZ-REG-TANGA', limit: 3);

        self::assertNotSame([], $this->writes);
        foreach (array_keys($this->writes) as $key) {
            self::assertMatchesRegularExpression(
                '/^my-app-geo:' . preg_quote(TanzaniaGeo::VERSION, '/') . '-0\.1\.0:[A-Za-z]+:[0-9a-f]{32}$/',
                $key,
            );
            self::assertLessThan(100, strlen($key));
        }
    }

    public function testEntriesAreWrittenWithTheConfiguredLifetime(): void
    {
        $this->enableCache(['ttl' => 123])->wardsByDistrict(self::DISTRICT);
        self::assertSame([123], $this->lifetimesWritten());

        $this->forgetEvents();
        Cache::store('geo-test')->flush();
        $this->enableCache(['ttl' => null])->wardsByDistrict(self::DISTRICT);
        self::assertSame([null], $this->lifetimesWritten(), 'a null lifetime keeps the entry until the store evicts it');
    }

    public function testTheConfiguredStoreIsUsedAndNoOther(): void
    {
        config(['cache.stores.other' => ['driver' => 'array', 'serialize' => true]]);
        $geo = $this->enableCache(['store' => 'other']);
        $geo->wardsByDistrict(self::DISTRICT);
        $key = (string) array_key_first($this->writes);

        self::assertTrue(Cache::store('other')->has($key));
        self::assertFalse(Cache::store('geo-test')->has($key));
        self::assertFalse(Cache::store()->has($key));
    }

    public function testANullStoreMeansTheDefaultStore(): void
    {
        config(['cache.default' => 'geo-default', 'cache.stores.geo-default' => ['driver' => 'array', 'serialize' => true]]);
        $geo = $this->enableCache(['store' => null]);
        $geo->wardsByDistrict(self::DISTRICT);

        self::assertTrue(Cache::store('geo-default')->has((string) array_key_first($this->writes)));
    }

    public function testEveryCachedOperationIsStoredAndTheOthersNeverAre(): void
    {
        $geo = $this->enableCache();
        $cached = [
            'regionById' => static fn() => $geo->regionById('TZ-REG-ARUSHA'),
            'regionByName' => static fn() => $geo->regionByName('Arusha'),
            'searchRegions' => static fn() => $geo->searchRegions('aru'),
            'districtById' => static fn() => $geo->districtById(self::DISTRICT),
            'districtByName' => static fn() => $geo->districtByName('Arumeru'),
            'districtsByRegion' => static fn() => $geo->districtsByRegion('TZ-REG-ARUSHA'),
            'searchDistricts' => static fn() => $geo->searchDistricts('aru'),
            'wardById' => static fn() => $geo->wardById(self::WARD),
            'wardByName' => static fn() => $geo->wardByName('Akheri', within: self::DISTRICT),
            'wardsByDistrict' => static fn() => $geo->wardsByDistrict(self::DISTRICT),
            'wardsByRegion' => static fn() => $geo->wardsByRegion('TZ-REG-ARUSHA'),
            'searchWards' => static fn() => $geo->searchWards('akh'),
            'locationById' => static fn() => $geo->locationById(self::WARD),
            'parent' => static fn() => $geo->parent(self::WARD),
            'children' => static fn() => $geo->children(self::DISTRICT),
            'locationHierarchy' => static fn() => $geo->locationHierarchy(self::WARD),
            'searchLocations' => static fn() => $geo->searchLocations('akh'),
        ];
        foreach ($cached as $operation => $call) {
            $this->writes = $this->hits = [];
            $first = $call();
            self::assertCount(1, $this->writes, "{$operation} was not stored");
            self::assertStringContainsString(":{$operation}:", (string) array_key_first($this->writes));
            $second = $call();
            self::assertCount(1, $this->hits, "{$operation} was not served from the store");
            self::assertEquals($first, $second, $operation);
        }

        $this->writes = $this->hits = $this->misses = [];
        $geo->regions();
        $geo->districts();
        $geo->wards();
        $geo->allLocations();
        $geo->datasetInfo();
        $geo->searchKey('Arusha');
        self::assertSame([[], [], []], [$this->writes, $this->hits, $this->misses], 'whole-dataset listings are never cached');

        // Together the two lists are every public method.
        self::assertCount(23, [...array_keys($cached), 'regions', 'districts', 'wards', 'allLocations', 'datasetInfo', 'searchKey']);
    }

    public function testNotFoundIsNeverStored(): void
    {
        $geo = $this->enableCache();

        for ($attempt = 0; $attempt < 2; $attempt++) {
            self::assertNull($geo->wardById('TZ-WRD-NOWHERE'));
            self::assertNull($geo->locationById('nope'));
            self::assertNull($geo->parent('TZ-REG-ARUSHA'));
            self::assertNull($geo->regionByName('Atlantis'));
            self::assertNull($geo->locationHierarchy('nope'));
            self::assertSame([], $geo->wardsByDistrict('TZ-DIS-NOWHERE'));
            self::assertSame([], $geo->children(self::WARD));
            self::assertSame([], $geo->searchLocations('zzzzzz', fuzzy: true));
            self::assertSame([], $geo->searchWards('ma', within: 'TZ-REG-NOWHERE'));
        }
        self::assertSame([], $this->writes, 'unknown identifiers must not be able to fill the store');
        self::assertSame([], $this->hits);
    }

    public function testEmptyAndOverlongQueriesBypassTheStore(): void
    {
        $geo = $this->enableCache();

        self::assertSame([], $geo->searchLocations(''));
        self::assertSame([], $geo->searchLocations('!!!'));
        self::assertNull($geo->wardByName(''));
        self::assertSame([], $geo->searchLocations(str_repeat('ma', 33)));
        self::assertNull($geo->wardByName(str_repeat('ma', 33)));
        self::assertSame([[], []], [$this->writes, $this->misses]);

        // 64 characters is still cached when it matches; nothing is that long, so prove the boundary with a miss.
        $geo->searchLocations(str_repeat('m', 64));
        self::assertCount(1, $this->misses);
    }

    public function testQueriesThatDifferOnlyInCaseOrPunctuationShareAnEntry(): void
    {
        $geo = $this->enableCache();

        $first = $geo->searchWards('Kino');
        $second = $geo->searchWards("  KI'NO ");
        self::assertNotSame([], $first);
        self::assertEquals($first, $second);
        self::assertCount(1, $this->writes);
        self::assertCount(1, $this->hits);

        self::assertEquals($geo->districtByName('hanang'), $geo->districtByName("HANANG'"));
        self::assertCount(2, $this->writes);
        self::assertCount(2, $this->hits);
    }

    public function testDifferentOptionsAreDifferentEntries(): void
    {
        $geo = $this->enableCache();

        $all = $geo->searchWards('ma');
        $limited = $geo->searchWards('ma', limit: 3);
        $within = $geo->searchWards('ma', within: 'TZ-REG-TANGA');
        $fuzzy = $geo->searchWards('majeng', fuzzy: true);
        $exact = $geo->searchWards('majeng');

        self::assertCount(5, $this->writes);
        self::assertCount(3, $limited);
        self::assertGreaterThan(count($within), count($all));
        self::assertGreaterThanOrEqual(count($exact), count($fuzzy));
        self::assertEquals(TanzaniaGeo::searchWards('ma', limit: 3), $geo->searchWards('ma', limit: 3));
        self::assertEquals(TanzaniaGeo::searchWards('ma', within: 'TZ-REG-TANGA'), $geo->searchWards('ma', within: 'TZ-REG-TANGA'));
    }

    public function testExceptionsPassThroughAndAreNotStored(): void
    {
        $geo = $this->enableCache();

        for ($attempt = 0; $attempt < 2; $attempt++) {
            try {
                $geo->wardByName('Majengo');
                self::fail('expected an AmbiguousNameException');
            } catch (AmbiguousNameException $exception) {
                self::assertCount(20, $exception->matches);
                self::assertSame('Majengo', $exception->query);
            }

            foreach (['ma', ''] as $query) {
                try {
                    $geo->searchLocations($query, limit: 0);
                    self::fail('expected an InvalidArgumentException');
                } catch (\InvalidArgumentException $exception) {
                    self::assertSame('limit must be 1 or more, got 0', $exception->getMessage());
                }
            }
        }
        self::assertSame([], $this->writes);
    }

    public function testAStoredValueOfTheWrongShapeIsIgnoredAndReplaced(): void
    {
        $geo = $this->enableCache();
        $expected = TanzaniaGeo::getWardsByDistrict(self::DISTRICT);
        $geo->wardsByDistrict(self::DISTRICT);
        $listKey = (string) array_key_first($this->writes);
        $this->writes = [];
        $geo->wardById(self::WARD);
        $recordKey = (string) array_key_first($this->writes);
        $store = Cache::store('geo-test');

        $district = TanzaniaGeo::getDistrictById(self::DISTRICT);
        $corruptLists = ['a string', 42, [], ['x' => $expected[0]], [$expected[0], 'not a ward'], [$district], new \stdClass()];
        foreach ($corruptLists as $index => $corrupt) {
            $store->put($listKey, $corrupt, 600);
            self::assertEquals($expected, $geo->wardsByDistrict(self::DISTRICT), "corrupt list #{$index}");
            self::assertEquals($expected, $store->get($listKey), "corrupt list #{$index} was not replaced");
        }

        foreach (['a string', [$expected[0]], $district, new \stdClass()] as $index => $corrupt) {
            $store->put($recordKey, $corrupt, 600);
            self::assertEquals(TanzaniaGeo::getWardById(self::WARD), $geo->wardById(self::WARD), "corrupt record #{$index}");
            self::assertInstanceOf(Ward::class, $store->get($recordKey));
        }
        self::assertInstanceOf(District::class, $district);
    }

    public function testAFailingStoreNeverBreaksALookupAndIsReportedOnce(): void
    {
        $broken = new BrokenStore();
        Cache::extend('broken', fn() => Cache::repository($broken));
        config(['cache.stores.broken' => ['driver' => 'broken']]);
        $handler = new RecordingHandler();
        $this->app?->instance(ExceptionHandler::class, $handler);
        $geo = $this->enableCache(['store' => 'broken']);

        self::assertEquals(TanzaniaGeo::getWardsByDistrict(self::DISTRICT), $geo->wardsByDistrict(self::DISTRICT));
        self::assertEquals(TanzaniaGeo::getWardById(self::WARD), $geo->wardById(self::WARD));
        self::assertEquals(TanzaniaGeo::searchLocations('moro', fuzzy: true), $geo->searchLocations('moro', fuzzy: true));

        self::assertCount(1, $handler->reported, 'one report, not one per lookup');
        self::assertSame('the cache store is down', $handler->reported[0]->getMessage());
        self::assertSame(1, $broken->attempts, 'after a failure the store is left alone for a while');
    }

    public function testAStoreThatCannotBeResolvedNeverBreaksALookup(): void
    {
        $handler = new RecordingHandler();
        $this->app?->instance(ExceptionHandler::class, $handler);
        $geo = $this->enableCache(['store' => 'no-such-store']);

        self::assertCount(53, $geo->wardsByDistrict(self::DISTRICT));
        self::assertCount(1, $handler->reported);
    }
}
