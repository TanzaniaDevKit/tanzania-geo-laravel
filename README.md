# laravel-geo

**Geographical data made simple.** Tanzania's regions, districts and wards in
Laravel: a facade, a container service and a validation rule, on top of the
[`tanzania-geo`](https://github.com/TanzaniaDevKit/tanzania-geo-php) PHP package.

Part of [**TanzaniaGeo**](https://github.com/TanzaniaDevKit), a free,
community-driven developer project that provides consistent, developer-friendly
geographical data for Tanzania. Created by Fikiri SM.

**Documentation:** <https://tanzaniadevkit.github.io/tanzania-geo-docs/sdk/laravel> ·
[Data explorer](https://tanzaniadevkit.github.io/tanzania-geo-docs/explorer)

- 31 regions, 154 districts, 4,080 wards, with no database and no network
- `Geo::regions()`, `Geo::districtsByRegion()`, `Geo::wardsByDistrict()`, search
- A validation rule that checks an identifier exists and sits inside the right
  region or district
- Optional result cache in any Laravel cache store; off by default
- Laravel 12 and 13

> **Status: 0.1.0 draft — not published to Packagist.** Until the first release,
> install it from GitHub; see [Install](#install).
>
> This package provides **offline lookup**. It is not government verification or
> an official register of administrative areas; see
> [About the data](#about-the-data).

## Install

`tanzaniadevkit/laravel-geo` is not on Packagist yet, and neither is the PHP
package it needs, `tanzaniadevkit/tanzania-geo`. Until their first releases,
install both from GitHub. Tell Composer where the repositories are, in your
application's `composer.json`:

```json
"repositories": [
    { "type": "vcs", "url": "https://github.com/TanzaniaDevKit/tanzania-geo-php" },
    { "type": "vcs", "url": "https://github.com/TanzaniaDevKit/tanzania-geo-laravel" }
]
```

```bash
composer require "tanzaniadevkit/tanzania-geo:dev-main as 0.1.0" tanzaniadevkit/laravel-geo:dev-main
```

`dev-main` is the current `main` branch, because no release has been tagged;
`as 0.1.0` lets it satisfy this package's `^0.1.0` requirement. After the first
releases the `repositories` entries are not needed and the command will be
`composer require tanzaniadevkit/laravel-geo` alone.

Nothing else to do. Laravel discovers the service provider and the `Geo` alias,
there are no migrations, and the configuration file is optional.

## Quick start

```php
use TanzaniaDevKit\LaravelGeo\Facades\Geo;

Geo::regions();
// [Region(id: 'TZ-REG-ARUSHA', name: 'Arusha', ...), ...]   31, in name order

Geo::districtsByRegion('TZ-REG-ARUSHA');
// Arumeru, Arusha, Karatu, Longido, Monduli, Ngorongoro

Geo::wardsByDistrict('TZ-DIS-ARUSHA-ARUMERU');
// 53 wards, in name order

Geo::searchLocations('Morogoro');
// the region Morogoro, then the district Morogoro
```

The same service, injected:

```php
use TanzaniaDevKit\LaravelGeo\GeoService;

class RegionController
{
    public function index(GeoService $geo)
    {
        return response()->json($geo->regions());
    }
}
```

`app(GeoService::class)` and `app('tanzania-geo')` return the same instance the
facade uses.

## Three rules

1. **Store `id`, not `name`.** Names can be corrected in a later release;
   identifiers do not change.
2. **Never parse an `id`.** It is opaque, and it is not a government code. Use
   `regionId`, `districtId` and `parentId`.
3. **Never identify a ward by name alone.** 244 ward names occur in more than
   one district; `Majengo` occurs in 20. A lookup by name finds 246 ambiguous,
   because it ignores apostrophes: `Kimanga` and `Kimang'a`, and `Ngapa` and
   `Ng'apa`, are different wards that it cannot tell apart.

## Methods

Every method forwards to the PHP package and returns what it returns. The name
here is the name there without the leading `get`.

| `Geo::` / `GeoService` | PHP package | Returns |
|---|---|---|
| `regions()` | `getRegions()` | `list<Region>` |
| `regionById($id)` | `getRegionById()` | `?Region` |
| `regionByName($name)` | `getRegionByName()` | `?Region` |
| `searchRegions($query, ...)` | `searchRegions()` | `list<Region>` |
| `districts()` | `getDistricts()` | `list<District>` |
| `districtById($id)` | `getDistrictById()` | `?District` |
| `districtByName($name, within:)` | `getDistrictByName()` | `?District` |
| `districtsByRegion($regionId)` | `getDistrictsByRegion()` | `list<District>` |
| `searchDistricts($query, ...)` | `searchDistricts()` | `list<District>` |
| `wards()` | `getWards()` | `list<Ward>` |
| `wardById($id)` | `getWardById()` | `?Ward` |
| `wardByName($name, within:)` | `getWardByName()` | `?Ward` |
| `wardsByDistrict($districtId)` | `getWardsByDistrict()` | `list<Ward>` |
| `wardsByRegion($regionId)` | `getWardsByRegion()` | `list<Ward>` |
| `searchWards($query, ...)` | `searchWards()` | `list<Ward>` |
| `allLocations()` | `getAllLocations()` | `list<Location>` |
| `locationById($id)` | `getLocationById()` | `?Location` |
| `locationHierarchy($id)` | `getLocationHierarchy()` | `?list<Location>`, region first |
| `children($id)` | `getChildren()` | `list<Location>` |
| `parent($id)` | `getParent()` | `?Location` |
| `searchLocations($query, ...)` | `searchLocations()` | `list<Location>` |
| `datasetInfo()` | `getDatasetInfo()` | `DatasetInfo` |
| `searchKey($value)` | `searchKey()` | `string` |

The search methods take `within:` (a region or district identifier), `limit:`
(1 or more) and `fuzzy:` (also return near-misses), best passed by name:

```php
Geo::searchWards('kariako', within: 'TZ-REG-DAR-ES-SALAAM', limit: 5, fuzzy: true);
```

Behaviour is the PHP package's, unchanged; its README is the full reference. In
short:

- **Not found is not an error.** Lookups return `null`; listings return `[]`,
  also for a parent that does not exist.
- **Lists are plain PHP arrays in name order**, not collections. Wrap one with
  `collect()` when you want collection methods.
- **Names match loosely, identifiers exactly.** `Geo::regionByName('dar-es-salaam')`
  finds Dar es Salaam; `Geo::regionById('tz-reg-arusha')` is `null`.
- **A name shared by several records throws.**
  `Geo::wardByName('Majengo')` throws
  `TanzaniaDevKit\TanzaniaGeo\Exception\AmbiguousNameException`, whose `matches`
  property holds the 20 wards. Pass `within:` to choose one.
- **A `limit` below 1 throws** `InvalidArgumentException`.

Records (`Region`, `District`, `Ward`, all extending `Location`) are the PHP
package's read-only objects, in the namespace `TanzaniaDevKit\TanzaniaGeo`.
They are JSON-serialisable, so a list of them can be returned from a route:

```php
Route::get('/regions', fn () => response()->json(Geo::regions()));
// [{"id":"TZ-REG-ARUSHA","name":"Arusha","level":"region","country_code":"TZ","parent_id":null}, ...]
```

## Validation

`LocationId` checks that a submitted value is an identifier in the dataset.

```php
use TanzaniaDevKit\LaravelGeo\Rules\LocationId;

$request->validate([
    'region_id'   => ['required', LocationId::region()],
    'district_id' => ['required', LocationId::district()->withinField('region_id')],
    'ward_id'     => ['required', LocationId::ward()->withinField('district_id')],
]);
```

| | |
|---|---|
| `LocationId::region()` | The identifier of a region |
| `LocationId::district()` | The identifier of a district |
| `LocationId::ward()` | The identifier of a ward |
| `LocationId::any()` | The identifier of a record of any level |
| `->within($id)` | The record lies inside this region or district |
| `->withinField($field)` | The record lies inside the region or district submitted in another field |

A ward is inside its district and its region; a district is inside its region.
A region is inside nothing, so `LocationId::region()->within(...)` always fails.
With `withinField()`, validation fails when the other field is missing or is not
a string. In an array of items, write the other field with `*` and it is read
from the same item:

```php
'addresses.*.ward_id' => ['required', LocationId::ward()->withinField('addresses.*.district_id')],
```

The rule answers one question: is this identifier in the embedded dataset, in
the right place. It does not verify anything with a government register.

Messages are in English. To change or translate them:

```bash
php artisan vendor:publish --tag=tanzania-geo-lang
```

which copies them to `lang/vendor/tanzania-geo/en/validation.php`.

## Recipes

### Dependent dropdowns (registration, delivery or address forms)

```php
use TanzaniaDevKit\LaravelGeo\Facades\Geo;

Route::get('/geo/regions', fn () => response()->json(Geo::regions()));

Route::get('/geo/regions/{region}/districts', fn (string $region) =>
    response()->json(Geo::districtsByRegion($region)));

Route::get('/geo/districts/{district}/wards', fn (string $district) =>
    response()->json(Geo::wardsByDistrict($district)));
```

An unknown region or district gives `[]`, not a 404. To send only what a
dropdown needs:

```php
array_map(fn ($ward) => ['id' => $ward->id, 'name' => $ward->name], Geo::wardsByDistrict($district));
```

### Autocomplete

```php
Route::get('/geo/search', function (Request $request) {
    $validated = $request->validate(['q' => ['required', 'string', 'max:50']]);

    return response()->json(Geo::searchLocations($validated['q'], limit: 8, fuzzy: true));
});
```

`/geo/search?q=morogro` returns the region Morogoro first. Always pass a
`limit`: a short query such as `ma` matches hundreds of records.

### Showing a stored location

```php
$names = array_map(fn ($location) => $location->name, Geo::locationHierarchy($order->ward_id) ?? []);

echo implode(', ', array_reverse($names));   // "Akheri, Arumeru, Arusha"
```

`locationHierarchy()` returns `null` for an identifier that is not in the
dataset, which can happen to a stored value after a dataset upgrade.

### Filtering your own records by region

Store the ward identifier on your model, and when you also need to filter by
region or district, store those too. All three are on the ward record:

```php
$ward = Geo::wardById($validated['ward_id']);

$school->fill([
    'ward_id' => $ward->id,
    'district_id' => $ward->districtId,
    'region_id' => $ward->regionId,
]);

School::where('region_id', 'TZ-REG-ARUSHA')->get();
```

These are ordinary string columns in your own tables; the longest identifier
in this dataset is 48 characters. The package itself adds no tables.

## Configuration

The package works without a configuration file. To change a setting:

```bash
php artisan vendor:publish --tag=tanzania-geo-config
```

which creates `config/tanzania-geo.php`. Every setting concerns the result cache.

| Setting | Environment variable | Default | |
|---|---|---|---|
| `cache.enabled` | `TANZANIA_GEO_CACHE` | `false` | Turn the result cache on |
| `cache.store` | `TANZANIA_GEO_CACHE_STORE` | `null` | A store from `config/cache.php`; `null` is the application's default store |
| `cache.ttl` | | `86400` | Seconds an entry is kept; `null` keeps it until the store evicts it |
| `cache.prefix` | | `'tanzania-geo'` | First part of every cache key |
| `cache.scope` | `TANZANIA_GEO_CACHE_SCOPE` | `'search'` | `'search'`: the four search methods. `'all'`: also every lookup and listing that takes an argument |

A setting with an impossible value (a `ttl` of 0, an unknown `scope`) throws
`InvalidArgumentException` the first time the service is used, naming the
setting.

### Should you turn the cache on?

Usually not. The data is compiled into PHP classes that OPcache keeps in shared
memory, so a lookup is faster than a round trip to any cache store. Measured on
PHP 8.6 with OPcache and Laravel's `file` cache store:

| | Cache off | Cache on |
|---|---|---|
| Lookup by `id` | 0.004 ms | 0.07 ms (with `scope` `'all'`) |
| Search across every level | 0.46 ms | 0.12 ms |
| The same with `fuzzy` | 1.26 ms | 0.07 ms |

So the cache helps a busy search or autocomplete endpoint, and with the default
`scope` that is all it touches. `'all'` is for servers that run without
OPcache, where the cost being avoided is compiling the data classes on every
request. Network stores such as Redis were not measured; expect a search to
gain less there and a lookup to lose more.

What the cache does and does not do:

- Keys contain the package and dataset versions, so an upgrade never serves old
  answers and nothing needs clearing. Old entries expire by `ttl`.
- Only results that were found are stored. A search with no matches, an empty
  query, and a query longer than 64 characters after normalising are answered
  without the cache, so junk input cannot fill the store.
- Queries are cached by their normalised form: `Dar-es-Salaam` and
  `dar es salaam` share one entry.
- Exceptions are never cached.
- If the store fails, the failure is reported once through Laravel's exception
  handler, the cache is skipped for 30 seconds, and every call is still
  answered from the data. A cached value of the wrong shape is ignored and
  replaced.
- `regions()`, `districts()`, `wards()`, `allLocations()`, `datasetInfo()` and
  `searchKey()` are never cached.
- A record read from the cache is equal to (`==`) but not the same object as
  (`===`) one read without it. Compare records by `id`.

### `php artisan about`

```
Tanzania Geo
Laravel package ........ 0.1.0
PHP package ............ 0.1.0
Dataset ................ 0.1.0
API contract ........... 1.0.0
Records ................ 31 regions, 154 districts, 4080 wards
Result cache ........... off
```

## Supported versions

| Laravel | PHP | Tested with |
|---|---|---|
| 13 | 8.3, 8.4, 8.5, 8.6 | Orchestra Testbench 11 |
| 12 | 8.2, 8.3, 8.4, 8.5 | Orchestra Testbench 10 |

PHP extensions: none beyond what Laravel itself needs.

**Laravel 11 is not supported.** Composer currently refuses to install any
Laravel 11 release (11.31 to 11.57) because of published security advisories,
unless it is told to ignore them. A package that could only be installed by
switching that protection off should not claim to support it. For the same
reason the oldest Laravel 12 that Composer will install today is 12.77.

Laravel 12 on PHP 8.6 is left out because Laravel 12 itself emits PHP 8.6
deprecation notices; the package's own tests pass there apart from those.

## Limitations

- **Offline lookup only.** No coordinates, postcodes, populations, boundaries,
  streets or villages; the dataset has none. Nothing is verified against a
  government system.
- **Lists are arrays, not collections**, and there are no Eloquent casts, Blade
  components, routes or migrations. The recipes above are a few lines each, and
  routes in particular are your application's decision.
- **Wrong argument types are handled by PHP, and the facade is more lenient
  than the service.** On an injected `GeoService`, PHP's rules for your file
  apply: with `declare(strict_types=1)`, `limit: '3'` and `limit: 1.5` throw
  `TypeError`; without it, `'3'` is accepted as 3 and `1.5` is truncated to 1
  with a deprecation notice. Through the `Geo` facade the second, lenient
  behaviour applies whatever your file declares, because Laravel's facade
  forwards the call from its own file. A `limit` below 1 throws
  `InvalidArgumentException` in every case. The shared API contract asks for an
  error on a non-integer `limit`; use the service with strict types where that
  matters.
- **`children()` is typed `list<Location>`.** The PHP package narrows it to
  districts or wards for static analysis; here, narrow with `instanceof`.
- **Validation messages ship in English only.** Publish and translate them.
- **The `Geo` alias is global.** If another package or your own code already
  defines a `Geo` class alias, import
  `TanzaniaDevKit\LaravelGeo\Facades\Geo` explicitly.
- **Long-running servers (Octane, queue workers)** are fine: the service keeps
  no request state. The PHP package holds at most one object per record, about
  1 MB if every ward has been returned.
- **Not on Packagist yet**; see [Install](#install).

## Data and versions

This package contains no geographical data. It requires
[`tanzaniadevkit/tanzania-geo`](https://github.com/TanzaniaDevKit/tanzania-geo-php), which embeds one release of the canonical
TanzaniaGeo dataset.

| laravel-geo | tanzania-geo | Dataset | API contract |
|---|---|---|---|
| 0.1.0 | ^0.1.0 | 0.1.0 | 1.0.0 |

```php
$info = Geo::datasetInfo();

$info->datasetVersion;    // '0.1.0'
$info->contractVersion;   // '1.0.0'
$info->recordCounts;      // ['regions' => 31, 'districts' => 154, 'wards' => 4080]
```

The 433 shared test cases that every TanzaniaGeo SDK must pass are run here
through the service, with the cache off and with it on, so a query gives the
same answer through `Geo` as through the PHP, JavaScript and Python packages.

Data problems (a misspelled, missing or misplaced ward) are fixed in the
dataset, not here. Please report them to the
[tanzania-geo-data](https://github.com/TanzaniaDevKit/tanzania-geo-data/issues/new/choose) repository with its
_Data correction_ issue template.

## About the data

The TanzaniaGeo geographical dataset was compiled by consulting geographical
information published in National Bureau of Statistics (NBS) books and
publications. The project structures this information into developer-friendly
formats to make Tanzanian geographical data easier to access and integrate into
software applications.

TanzaniaGeo is an independent community project. NBS does not endorse, own,
maintain or sponsor it, and the records have not been checked one by one against
a current official list. Open data-quality questions are listed in
[`docs/data-quality.md`](https://github.com/TanzaniaDevKit/tanzania-geo-data/blob/main/docs/data-quality.md) in the
`tanzania-geo-data` repository.

## Development

```bash
composer install      # needs ../tanzania-geo-php beside this folder
```

| Command | Does |
|---|---|
| `composer fixtures:sync` | Copy the shared contract cases from `../tanzania-geo-data` into `data/`, verifying the checksum |
| `composer fixtures:check` | Verify they are current and match the installed PHP package |
| `composer lint` | Code style check (PHP-CS-Fixer, PER-CS); `composer format` fixes |
| `composer analyse` | PHPStan with Larastan at level `max` |
| `composer test` | Unit and integration tests and the contract cases |
| `composer test:package` | Check the distribution, then install it into a new Laravel application and use it there |
| `composer check` | All of the above |

`Support\ResultCache` is private to the package and may change in any release.

## TanzaniaGeo repositories

| Repository | What it is |
|---|---|
| [tanzania-geo-data](https://github.com/TanzaniaDevKit/tanzania-geo-data) | The canonical dataset, the API contract and the cross-SDK checks |
| [tanzania-geo-js](https://github.com/TanzaniaDevKit/tanzania-geo-js) | JavaScript and TypeScript SDK |
| [tanzania-geo-python](https://github.com/TanzaniaDevKit/tanzania-geo-python) | Python SDK |
| [tanzania-geo-php](https://github.com/TanzaniaDevKit/tanzania-geo-php) | PHP SDK |
| [tanzania-geo-laravel](https://github.com/TanzaniaDevKit/tanzania-geo-laravel) | Laravel integration |
| [tanzania-geo-dart](https://github.com/TanzaniaDevKit/tanzania-geo-dart) | Dart and Flutter SDK |
| [tanzania-geo-docs](https://github.com/TanzaniaDevKit/tanzania-geo-docs) | Documentation and data explorer |

## Contributing

TanzaniaGeo is a community project: corrections, improvements, tests,
documentation and integrations are welcome. Report a bug or suggest a feature
with this repository's issue templates, and see
[CONTRIBUTING.md](CONTRIBUTING.md) for how to set up, what a change needs and
where each kind of change belongs.

## Releasing

Nothing is published automatically, and nothing has been published yet.
Packagist reads releases from Git tags of a public repository, and this package
is not registered there. The first release needs the PHP package, which embeds the
dataset, to be released first;
`composer release:check` refuses until then. See
[CONTRIBUTING.md](CONTRIBUTING.md#releasing).

## License

The software in this repository is released under the [MIT License](LICENSE).
Copyright (c) 2026 Fikiri SM.

This package contains no geographical data. The PHP package it requires embeds
the TanzaniaGeo dataset, and **the MIT License does not cover the geographical
dataset**. No license has been assigned to the dataset: see
[DATA-NOTICE.md](https://github.com/TanzaniaDevKit/tanzania-geo-php/blob/main/DATA-NOTICE.md) in the
`tanzania-geo-php` repository, and [`LICENSING.md`](https://github.com/TanzaniaDevKit/tanzania-geo-data/blob/main/LICENSING.md) in
the `tanzania-geo-data` repository for what is still to be settled.
