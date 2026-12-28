# Changelog

This package follows [semantic versioning](https://semver.org). Each release
states the version of the tanzania-geo PHP package it requires; the dataset and
API contract versions come from that package.

## [0.1.0] - unreleased draft

Requires `tanzaniadevkit/tanzania-geo` ^0.1.0 (dataset 0.1.0, API contract
1.0.0). Laravel 12 and 13. Not published.

### Added

- `GeoService`, a container singleton that forwards to the PHP package:
  `regions`, `regionById`, `regionByName`, `searchRegions`, `districts`,
  `districtById`, `districtByName`, `districtsByRegion`, `searchDistricts`,
  `wards`, `wardById`, `wardByName`, `wardsByDistrict`, `wardsByRegion`,
  `searchWards`, `allLocations`, `locationById`, `locationHierarchy`,
  `children`, `parent`, `searchLocations`, `datasetInfo`, `searchKey`.
- The `Geo` facade and the `tanzania-geo` container alias, registered through
  package discovery.
- `Rules\LocationId`, a validation rule for region, district and ward
  identifiers, with `within()` and `withinField()`; translatable messages.
- Optional result cache in any Laravel cache store, off by default.
- Publishable configuration (`tanzania-geo-config`) and translations
  (`tanzania-geo-lang`).
- A "Tanzania Geo" section in `php artisan about`.
