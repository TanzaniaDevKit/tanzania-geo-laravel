<?php

declare(strict_types=1);

namespace TanzaniaDevKit\LaravelGeo;

use TanzaniaDevKit\LaravelGeo\Support\ResultCache;
use TanzaniaDevKit\TanzaniaGeo\DatasetInfo;
use TanzaniaDevKit\TanzaniaGeo\District;
use TanzaniaDevKit\TanzaniaGeo\Exception\AmbiguousNameException;
use TanzaniaDevKit\TanzaniaGeo\Location;
use TanzaniaDevKit\TanzaniaGeo\Region;
use TanzaniaDevKit\TanzaniaGeo\TanzaniaGeo;
use TanzaniaDevKit\TanzaniaGeo\Ward;

/**
 * Tanzania's regions, districts and wards, as a Laravel service.
 *
 * Inject it, resolve it from the container, or use the `Geo` facade:
 *
 *     public function index(GeoService $geo) { return $geo->regions(); }
 *     Geo::districtsByRegion('TZ-REG-ARUSHA');
 *
 * Every method hands its arguments to the tanzania-geo PHP package
 * ({@see TanzaniaGeo}) and returns what that returns; `regionById()` here is
 * `TanzaniaGeo::getRegionById()` there. This class holds no data and no lookup
 * or search logic of its own. All it adds is the optional result cache, which
 * by default covers the search methods only (see config/tanzania-geo.php).
 *
 * Lists are in name order. A record that does not exist is not an error:
 * lookups return null and listings return an empty array.
 *
 * The search methods take the same options, best passed by name:
 * `within` (only records inside this region or district), `limit` (at most this
 * many, 1 or more) and `fuzzy` (also return near-misses).
 */
class GeoService
{
    /**
     * A query whose search key is longer than this is answered but not cached.
     * No place name is nearly this long, so such a query cannot be a repeat
     * visitor's; it would only fill the store.
     */
    private const LONGEST_CACHED_QUERY = 64;

    public function __construct(private readonly ?ResultCache $cache = null) {}

    // --- regions ---------------------------------------------------------------------

    /**
     * All regions, in name order.
     *
     * @return list<Region>
     */
    public function regions(): array
    {
        return TanzaniaGeo::getRegions();
    }

    /**
     * The region with this identifier, or null.
     */
    public function regionById(string $id): ?Region
    {
        return $this->record(Region::class, 'regionById', [$id], static fn(): ?Region => TanzaniaGeo::getRegionById($id));
    }

    /**
     * The region with this name, ignoring case, accents and apostrophes; or null.
     */
    public function regionByName(string $name): ?Region
    {
        return $this->named(Region::class, 'regionByName', $name, null, static fn(): ?Region => TanzaniaGeo::getRegionByName($name));
    }

    /**
     * Regions matching the query, best match first.
     *
     * @return list<Region>
     *
     * @throws \InvalidArgumentException if `$limit` is less than 1
     */
    public function searchRegions(string $query, ?string $within = null, ?int $limit = null, bool $fuzzy = false): array
    {
        return $this->searched(
            Region::class,
            'searchRegions',
            [$query, $within, $limit, $fuzzy],
            static fn(): array => TanzaniaGeo::searchRegions($query, $within, $limit, $fuzzy),
        );
    }

    // --- districts -------------------------------------------------------------------

    /**
     * All districts, in name order.
     *
     * @return list<District>
     */
    public function districts(): array
    {
        return TanzaniaGeo::getDistricts();
    }

    /**
     * The district with this identifier, or null.
     */
    public function districtById(string $id): ?District
    {
        return $this->record(District::class, 'districtById', [$id], static fn(): ?District => TanzaniaGeo::getDistrictById($id));
    }

    /**
     * The district with this name, ignoring case, accents and apostrophes; or null.
     *
     * @param string|null $within only consider districts of this region (its identifier)
     *
     * @throws AmbiguousNameException if several districts share the name
     */
    public function districtByName(string $name, ?string $within = null): ?District
    {
        return $this->named(
            District::class,
            'districtByName',
            $name,
            $within,
            static fn(): ?District => TanzaniaGeo::getDistrictByName($name, $within),
        );
    }

    /**
     * The districts of a region, in name order. Empty if the region is unknown.
     *
     * @return list<District>
     */
    public function districtsByRegion(string $regionId): array
    {
        return $this->records(
            District::class,
            'districtsByRegion',
            [$regionId],
            static fn(): array => TanzaniaGeo::getDistrictsByRegion($regionId),
        );
    }

    /**
     * Districts matching the query, best match first.
     *
     * @return list<District>
     *
     * @throws \InvalidArgumentException if `$limit` is less than 1
     */
    public function searchDistricts(string $query, ?string $within = null, ?int $limit = null, bool $fuzzy = false): array
    {
        return $this->searched(
            District::class,
            'searchDistricts',
            [$query, $within, $limit, $fuzzy],
            static fn(): array => TanzaniaGeo::searchDistricts($query, $within, $limit, $fuzzy),
        );
    }

    // --- wards -----------------------------------------------------------------------

    /**
     * All wards, in name order.
     *
     * @return list<Ward>
     */
    public function wards(): array
    {
        return TanzaniaGeo::getWards();
    }

    /**
     * The ward with this identifier, or null.
     */
    public function wardById(string $id): ?Ward
    {
        return $this->record(Ward::class, 'wardById', [$id], static fn(): ?Ward => TanzaniaGeo::getWardById($id));
    }

    /**
     * The ward with this name, ignoring case, accents and apostrophes; or null.
     *
     * Many ward names are shared between districts, so pass `within` with a
     * district or region identifier.
     *
     * @param string|null $within only consider wards inside this district or region (its identifier)
     *
     * @throws AmbiguousNameException if several wards share the name
     */
    public function wardByName(string $name, ?string $within = null): ?Ward
    {
        return $this->named(Ward::class, 'wardByName', $name, $within, static fn(): ?Ward => TanzaniaGeo::getWardByName($name, $within));
    }

    /**
     * The wards of a district, in name order. Empty if the district is unknown.
     *
     * @return list<Ward>
     */
    public function wardsByDistrict(string $districtId): array
    {
        return $this->records(
            Ward::class,
            'wardsByDistrict',
            [$districtId],
            static fn(): array => TanzaniaGeo::getWardsByDistrict($districtId),
        );
    }

    /**
     * The wards of every district of a region, in name order. Empty if the region is unknown.
     *
     * @return list<Ward>
     */
    public function wardsByRegion(string $regionId): array
    {
        return $this->records(Ward::class, 'wardsByRegion', [$regionId], static fn(): array => TanzaniaGeo::getWardsByRegion($regionId));
    }

    /**
     * Wards matching the query, best match first.
     *
     * @return list<Ward>
     *
     * @throws \InvalidArgumentException if `$limit` is less than 1
     */
    public function searchWards(string $query, ?string $within = null, ?int $limit = null, bool $fuzzy = false): array
    {
        return $this->searched(
            Ward::class,
            'searchWards',
            [$query, $within, $limit, $fuzzy],
            static fn(): array => TanzaniaGeo::searchWards($query, $within, $limit, $fuzzy),
        );
    }

    // --- any level -------------------------------------------------------------------

    /**
     * Every record: regions, then districts, then wards, each in name order.
     *
     * @return list<Location>
     */
    public function allLocations(): array
    {
        return TanzaniaGeo::getAllLocations();
    }

    /**
     * The record of any level with this identifier, or null.
     */
    public function locationById(string $id): ?Location
    {
        return $this->record(Location::class, 'locationById', [$id], static fn(): ?Location => TanzaniaGeo::getLocationById($id));
    }

    /**
     * The record one level up. Null for a region or an unknown identifier.
     */
    public function parent(string $id): ?Location
    {
        return $this->record(Location::class, 'parent', [$id], static fn(): ?Location => TanzaniaGeo::getParent($id));
    }

    /**
     * The records directly below this one, in name order: the districts of a
     * region, or the wards of a district. Empty for a ward or an unknown identifier.
     *
     * @return list<Location>
     */
    public function children(string $id): array
    {
        return $this->records(Location::class, 'children', [$id], static fn(): array => TanzaniaGeo::getChildren($id));
    }

    /**
     * The path from the region down to this record, top first. The record
     * itself is last. Null for an unknown identifier.
     *
     * @return list<Location>|null
     */
    public function locationHierarchy(string $id): ?array
    {
        // A path always holds at least the record itself, so "empty" can stand
        // for "unknown" inside the cache helper.
        $path = $this->records(
            Location::class,
            'locationHierarchy',
            [$id],
            static fn(): array => TanzaniaGeo::getLocationHierarchy($id) ?? [],
        );

        return $path === [] ? null : $path;
    }

    /**
     * Records of every level matching the query, best match first.
     *
     * @return list<Location>
     *
     * @throws \InvalidArgumentException if `$limit` is less than 1
     */
    public function searchLocations(string $query, ?string $within = null, ?int $limit = null, bool $fuzzy = false): array
    {
        return $this->searched(
            Location::class,
            'searchLocations',
            [$query, $within, $limit, $fuzzy],
            static fn(): array => TanzaniaGeo::searchLocations($query, $within, $limit, $fuzzy),
        );
    }

    // --- other -----------------------------------------------------------------------

    /**
     * The versions and record counts of the dataset embedded in the PHP package.
     */
    public function datasetInfo(): DatasetInfo
    {
        return TanzaniaGeo::getDatasetInfo();
    }

    /**
     * The normalised form used to match and sort names: case-insensitive,
     * accent-insensitive and apostrophe-insensitive.
     */
    public function searchKey(string $value): string
    {
        return TanzaniaGeo::searchKey($value);
    }

    // --- the optional cache ----------------------------------------------------------
    //
    // Only what was found is stored. "Not found" is never cached, so the number
    // of entries is bounded by the dataset, not by what visitors type. An
    // exception (an ambiguous name, an invalid limit) passes straight through.
    // A stored value of the wrong shape is ignored and computed again.

    /**
     * @template T of Location
     *
     * @param class-string<T>       $type
     * @param list<scalar|null>     $arguments
     * @param \Closure(): (T|null)  $resolve
     *
     * @return T|null
     */
    private function record(string $type, string $operation, array $arguments, \Closure $resolve): ?Location
    {
        if ($this->cache === null || !$this->cache->lookups) {
            return $resolve();
        }
        $key = $this->cache->key($operation, $arguments);
        $cached = $this->cache->get($key);
        if ($cached instanceof $type) {
            return $cached;
        }
        $record = $resolve();
        if ($record !== null) {
            $this->cache->put($key, $record);
        }

        return $record;
    }

    /**
     * @template T of Location
     *
     * @param class-string<T>     $type
     * @param list<scalar|null>   $arguments
     * @param \Closure(): list<T> $resolve
     *
     * @return list<T>
     */
    private function records(string $type, string $operation, array $arguments, \Closure $resolve): array
    {
        if ($this->cache === null || !$this->cache->lookups) {
            return $resolve();
        }

        return $this->storedList($this->cache, $type, $operation, $arguments, $resolve);
    }

    /**
     * @template T of Location
     *
     * @param class-string<T>     $type
     * @param list<scalar|null>   $arguments
     * @param \Closure(): list<T> $resolve
     *
     * @return list<T>
     */
    private function storedList(ResultCache $cache, string $type, string $operation, array $arguments, \Closure $resolve): array
    {
        $key = $cache->key($operation, $arguments);
        $cached = $cache->get($key);
        if (is_array($cached) && $cached !== [] && array_is_list($cached)) {
            $records = [];
            foreach ($cached as $record) {
                if ($record instanceof $type) {
                    $records[] = $record;
                }
            }
            if (count($records) === count($cached)) {
                return $records;
            }
        }
        $records = $resolve();
        if ($records !== []) {
            $cache->put($key, $records);
        }

        return $records;
    }

    /**
     * A lookup by name. Names that differ only in case, accents or punctuation
     * share one entry, because the result depends only on the search key.
     *
     * @template T of Location
     *
     * @param class-string<T>      $type
     * @param \Closure(): (T|null) $resolve
     *
     * @return T|null
     */
    private function named(string $type, string $operation, string $name, ?string $within, \Closure $resolve): ?Location
    {
        $key = $this->cache === null || !$this->cache->lookups ? '' : TanzaniaGeo::searchKey($name);
        if ($key === '' || strlen($key) > self::LONGEST_CACHED_QUERY) {
            return $resolve();
        }

        return $this->record($type, $operation, [$key, $within], $resolve);
    }

    /**
     * A search. Queries that differ only in case, accents or punctuation share
     * one entry, because the result depends only on the search key.
     *
     * @template T of Location
     *
     * @param class-string<T>                           $type
     * @param array{string, string|null, int|null, bool} $arguments query, within, limit, fuzzy
     * @param \Closure(): list<T>                       $resolve
     *
     * @return list<T>
     */
    private function searched(string $type, string $operation, array $arguments, \Closure $resolve): array
    {
        $key = $this->cache === null ? '' : TanzaniaGeo::searchKey($arguments[0]);
        if ($this->cache === null || $key === '' || strlen($key) > self::LONGEST_CACHED_QUERY) {
            return $resolve();
        }
        $arguments[0] = $key;

        return $this->storedList($this->cache, $type, $operation, $arguments, $resolve);
    }
}
