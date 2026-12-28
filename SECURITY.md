# Security

## Scope

`tanzaniadevkit/laravel-geo` connects the tanzania-geo PHP package to Laravel.
It makes no network requests, uses no database, registers no routes, and reads
no files other than its own classes, configuration and translations. It writes
only to a Laravel cache store, and only when the result cache has been turned
on.

Worth reporting:

- Input to any public method or to the validation rule that causes excessive
  CPU, memory or cache-store use.
- A way to make the result cache return a wrong answer, or to read or write
  cache entries outside the package's prefix.
- A weakness in the build or release workflow.
- Any credential committed by mistake.

A wrong place name is a data issue. Report it to the
[data repository](https://github.com/TanzaniaDevKit/tanzania-geo-data/issues/new/choose).

## Using it safely

- Names in the dataset are plain text. Blade's `{{ }}` escapes them; `{!! !!}`
  does not.
- Identifiers submitted by a browser are untrusted input. Validate them with
  `Rules\LocationId`, and use `withinField()` so that a ward, district and
  region agree with each other.
- Give search endpoints a `limit` and a maximum query length, and rate-limit
  them as you would any public endpoint. A fuzzy search across every level
  takes about a millisecond.
- If you turn the result cache on with a store shared between applications,
  give each application its own cache prefix, as Laravel recommends. Values
  are read back with PHP's `unserialize()` by Laravel's cache, so the store
  must be one that only your application can write to.

## Reporting

Please do not open a public issue. Use **Security → Report a vulnerability** in
this repository (GitHub private vulnerability reporting). The report is visible
only to the maintainers.

## Supply chain

- Runtime dependencies are `illuminate/contracts`, `illuminate/support` and the
  tanzania-geo PHP package, which has none of its own.
- Laravel versions that Composer blocks for unpatched security advisories are
  not supported.
- All dependencies are audited in CI (`composer audit`).
- Releases are Git tags; no publishing token exists in the repository or its
  workflows.
