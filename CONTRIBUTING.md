# Contributing

Thank you for helping to improve TanzaniaGeo. It is a free, community-driven
project, and contributions of every kind are welcome: bug fixes, improvements,
tests, documentation, and integrations built on this package.

## Ways to contribute

| You want to | Do this |
|---|---|
| Report a bug in this package | Open an issue with the *Bug report* template |
| Suggest an improvement or a new feature | Open an issue with the *Feature request* template |
| Report a wrong, missing or misplaced place name | Open a _Data correction_ issue in [tanzania-geo-data](https://github.com/TanzaniaDevKit/tanzania-geo-data/issues/new/choose) |
| Fix or add something yourself | Open a pull request; the sections below say what it needs |
| Report a security problem | Follow [SECURITY.md](SECURITY.md); do not open a public issue |

## Where a change belongs

| You want to change | Where |
|---|---|
| A place name, a missing or misplaced ward | The data repository, `tanzania-geo-data`. Never here. |
| What a lookup returns, how search ranks, how names match | The API contract in the data repository first (`docs/api-contract.md`), then every SDK. |
| Lookup, search or identifier code in PHP | The PHP package, `tanzania-geo-php`. |
| Laravel features: facade, service provider, validation rule, configuration, caching | Here. |

This package must stay a thin layer. It holds no geographical data and no
lookup, search or identifier logic; `tests/ApiParityTest.php` fails if a public
method of the PHP package has no counterpart here with the same parameters, or
if the source starts to contain data.

## Working on the code

The PHP package must be checked out beside this one, as `../tanzania-geo-php`.
`composer.json` installs it from there through a path repository.

```bash
composer install
composer check        # everything CI runs
```

Or one step at a time: `composer fixtures:check`, `composer lint`,
`composer analyse`, `composer test`, `composer test:package`.
`composer test:package` downloads Laravel and takes about a minute;
`php scripts/check-package.php 12` runs it against Laravel 12.

To run the tests against the other supported Laravel version:

```bash
composer update --with orchestra/testbench:^10.0    # Laravel 12
composer update --with orchestra/testbench:^11.0    # Laravel 13
```

Requirements for a change:

- `composer check` passes.
- New behaviour has a test. Behaviour shared with other SDKs is tested by the
  contract cases (`tests/ContractTest.php`), which run with the cache off and
  on. A new method on `GeoService` also needs its line in the facade's
  docblock; the parity test checks both.
- No database, no migrations, no network. `tests/ServiceProviderTest.php` and
  `scripts/check-package.php` run with an unreachable database connection.
- The cache stays optional and may never change an answer. Anything cached
  must give a result equal to the uncached one for every contract case.
- No dependencies beyond `illuminate/contracts`, `illuminate/support` and the
  PHP package; `composer test:package` fails otherwise.
- The code must run on PHP 8.2 and on every supported Laravel version.
- `Support\ResultCache` is private. Public API is `GeoService`, the `Geo`
  facade, `Rules\LocationId`, the configuration keys and the translation keys.

## Updating the PHP package or the dataset

The dataset arrives through the PHP package. When that package releases a new
version:

1. Raise the `tanzaniadevkit/tanzania-geo` constraint in `composer.json`.
2. `composer update`, then `composer fixtures:sync` to copy the contract cases
   for that dataset. The script refuses cases whose versions differ from the
   installed PHP package's.
3. Add any new public method to `GeoService` and to the facade's docblock.
4. Update the version table in `README.md` and `CHANGELOG.md`.
5. `composer check`.

## Supported Laravel versions

A Laravel version is supported while Composer installs it without overriding
its security-advisory policy, and it is dropped in a minor release once it
cannot be. Laravel 11 was left out of 0.1.0 for that reason. Adding a version
means widening the `illuminate/*` and `orchestra/testbench` constraints, adding
it to the CI matrix, and updating the table in `README.md`.

## Versioning

| Change | Version |
|---|---|
| A method, rule, configuration key or translation key removed or renamed | major |
| A result changes for the same data; a major version of the PHP package | major |
| New method, rule or setting; a Laravel version added or dropped | minor |
| Fixes, documentation, performance | patch |

Composer takes the package version from the Git tag, so `composer.json` has no
`version` field. `GeoServiceProvider::VERSION` must match the tag; the release
check enforces it.

## Releasing

A release is a deliberate step taken by a maintainer. Nothing publishes on its own.

Packagist has no upload step. Once a repository is registered on
packagist.org, **every Git tag pushed to it is published immediately**. So the
safeguards come before the tag:

1. The data license is resolved in the data repository.
2. `tanzaniadevkit/tanzania-geo` is released on Packagist.
3. In `composer.json`, remove the `repositories` entry, replace
   `"license": "proprietary"` with the chosen license, and add the `LICENSE`
   file.
4. Set the version in `GeoServiceProvider::VERSION`, date its section in
   `CHANGELOG.md`, and remove the "not published" notice from `README.md`.
5. `composer check`, then `composer release:check v<version>`. It must print
   "is ready". Today it refuses.
6. Commit, tag `v<version>`, push the tag.
7. First release only: register the repository at
   <https://packagist.org/packages/submit> and enable its GitHub hook.

Pushing a tag runs `.github/workflows/release.yml`, which repeats every check
and drafts a GitHub release. It does not upload anything and holds no
Packagist credentials.

## Conduct and security

See [CODE_OF_CONDUCT.md](CODE_OF_CONDUCT.md) and [SECURITY.md](SECURITY.md).
