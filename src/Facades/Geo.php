<?php

declare(strict_types=1);

namespace TanzaniaDevKit\LaravelGeo\Facades;

use Illuminate\Support\Facades\Facade;
use TanzaniaDevKit\LaravelGeo\GeoService;

/**
 * Tanzania's regions, districts and wards.
 *
 * @method static list<\TanzaniaDevKit\TanzaniaGeo\Region> regions()
 * @method static \TanzaniaDevKit\TanzaniaGeo\Region|null regionById(string $id)
 * @method static \TanzaniaDevKit\TanzaniaGeo\Region|null regionByName(string $name)
 * @method static list<\TanzaniaDevKit\TanzaniaGeo\Region> searchRegions(string $query, ?string $within = null, ?int $limit = null, bool $fuzzy = false)
 * @method static list<\TanzaniaDevKit\TanzaniaGeo\District> districts()
 * @method static \TanzaniaDevKit\TanzaniaGeo\District|null districtById(string $id)
 * @method static \TanzaniaDevKit\TanzaniaGeo\District|null districtByName(string $name, ?string $within = null)
 * @method static list<\TanzaniaDevKit\TanzaniaGeo\District> districtsByRegion(string $regionId)
 * @method static list<\TanzaniaDevKit\TanzaniaGeo\District> searchDistricts(string $query, ?string $within = null, ?int $limit = null, bool $fuzzy = false)
 * @method static list<\TanzaniaDevKit\TanzaniaGeo\Ward> wards()
 * @method static \TanzaniaDevKit\TanzaniaGeo\Ward|null wardById(string $id)
 * @method static \TanzaniaDevKit\TanzaniaGeo\Ward|null wardByName(string $name, ?string $within = null)
 * @method static list<\TanzaniaDevKit\TanzaniaGeo\Ward> wardsByDistrict(string $districtId)
 * @method static list<\TanzaniaDevKit\TanzaniaGeo\Ward> wardsByRegion(string $regionId)
 * @method static list<\TanzaniaDevKit\TanzaniaGeo\Ward> searchWards(string $query, ?string $within = null, ?int $limit = null, bool $fuzzy = false)
 * @method static list<\TanzaniaDevKit\TanzaniaGeo\Location> allLocations()
 * @method static \TanzaniaDevKit\TanzaniaGeo\Location|null locationById(string $id)
 * @method static \TanzaniaDevKit\TanzaniaGeo\Location|null parent(string $id)
 * @method static list<\TanzaniaDevKit\TanzaniaGeo\District>|list<\TanzaniaDevKit\TanzaniaGeo\Ward> children(string $id)
 * @method static list<\TanzaniaDevKit\TanzaniaGeo\Location>|null locationHierarchy(string $id)
 * @method static list<\TanzaniaDevKit\TanzaniaGeo\Location> searchLocations(string $query, ?string $within = null, ?int $limit = null, bool $fuzzy = false)
 * @method static \TanzaniaDevKit\TanzaniaGeo\DatasetInfo datasetInfo()
 * @method static string searchKey(string $value)
 *
 * @see GeoService
 */
class Geo extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return GeoService::class;
    }
}
