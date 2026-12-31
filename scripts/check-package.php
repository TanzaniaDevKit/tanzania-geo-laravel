<?php

/**
 * Check the package as it would be distributed, then install it into a brand
 * new Laravel application and use it there.
 *
 *     php scripts/check-package.php         with the newest Laravel this PHP can run
 *     php scripts/check-package.php 12      with Laravel 12 (or 13)
 *
 * Both this package and the tanzania-geo PHP package are installed from local
 * Composer path repositories; nothing is fetched from Packagist except Laravel
 * itself. The PHP package is ../tanzania-geo-php, or $TANZANIA_GEO_PHP_DIR.
 *
 * Needs network access (to download Laravel) and takes about a minute.
 */

declare(strict_types=1);

const ROOT = __DIR__ . '/..';
const PACKAGE = 'tanzaniadevkit/laravel-geo';
const SDK = 'tanzaniadevkit/tanzania-geo';

/** The whole distribution. Anything else in the archive is a mistake. */
const EXPECTED_FILES = [
    'CHANGELOG.md',
    'LICENSE',
    'README.md',
    'composer.json',
    'config/tanzania-geo.php',
    'lang/en/validation.php',
    'src/Facades/Geo.php',
    'src/GeoService.php',
    'src/GeoServiceProvider.php',
    'src/Rules/LocationId.php',
    'src/Support/ResultCache.php',
];

function fail(string $message): never
{
    fwrite(STDERR, "package: {$message}\n");
    exit(1);
}

function ok(string $message): void
{
    echo "  ok  {$message}\n";
}

/**
 * Run a command and return its output; stop if it fails.
 *
 * @param list<string>          $command
 * @param array<string, string> $environment added to the current environment
 */
function run(array $command, string $directory, array $environment = []): string
{
    // Standard error goes to a file, not a second pipe. Reading one pipe to
    // its end while the program fills the other leaves both waiting for ever.
    $errors = tempnam(sys_get_temp_dir(), 'laravel-geo-stderr-');
    if ($errors === false) {
        fail('cannot create a temporary file');
    }
    $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['file', $errors, 'w']], $pipes, $directory, $environment + getenv());
    if (!is_resource($process)) {
        fail('cannot start ' . $command[0]);
    }
    $output = (string) stream_get_contents($pipes[1]);
    $status = proc_close($process);
    $output .= (string) file_get_contents($errors);
    unlink($errors);
    if ($status !== 0) {
        fail(implode(' ', $command) . " failed:\n{$output}");
    }

    return $output;
}

/**
 * Run an artisan command in the application.
 *
 * @param list<string>          $command
 * @param array<string, string> $environment
 */
function artisan(string $app, array $command, array $environment): string
{
    return run([PHP_BINARY, 'artisan', ...$command], $app, $environment);
}

/**
 * Send the test requests through the application and compare the answers.
 *
 * @param array<string, mixed>  $expected
 * @param array<string, string> $environment
 */
function smoke(string $app, array $expected, string $description, array $environment): void
{
    $output = run([PHP_BINARY, 'smoke.php'], $app, $environment);
    if (decodeJson($output, 'the smoke test output') !== $expected) {
        fail("unexpected answers {$description}:\n{$output}");
    }
    ok("routes, the facade, injection and validation answer correctly {$description}");
}

function removeTree(string $directory): void
{
    if (!is_dir($directory)) {
        return;
    }
    $entries = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    );
    foreach ($entries as $entry) {
        if (!$entry instanceof SplFileInfo) {
            continue;
        }
        $entry->isDir() && !$entry->isLink() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
    }
    rmdir($directory);
}

/** @return array<array-key, mixed> */
function decodeJson(string $text, string $what): array
{
    try {
        $value = json_decode($text, true, flags: JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        fail("{$what} is not JSON:\n{$text}");
    }

    return is_array($value) ? $value : fail("{$what} is not a JSON object");
}

$arguments = $_SERVER['argv'] ?? [];
$laravel = is_array($arguments) && is_string($arguments[1] ?? null) ? $arguments[1] : '';
if ($laravel !== '' && preg_match('/^\d+$/', $laravel) !== 1) {
    fail('usage: php scripts/check-package.php [laravel major version, such as 12]');
}
$composer = getenv('COMPOSER_BINARY') ?: 'composer';
$sdk = realpath(getenv('TANZANIA_GEO_PHP_DIR') ?: ROOT . '/../tanzania-geo-php');
if ($sdk === false || !is_file("{$sdk}/composer.json")) {
    fail('the tanzania-geo PHP package was not found; set TANZANIA_GEO_PHP_DIR');
}
$work = sys_get_temp_dir() . '/laravel-geo-' . bin2hex(random_bytes(6));
if (!mkdir($work) || !mkdir("{$work}/package")) {
    fail("cannot create {$work}");
}
register_shutdown_function(static fn() => removeTree($work));

echo "package: checking the distribution\n";

// 1. composer.json ------------------------------------------------------------
run([$composer, 'validate', '--strict', '--no-check-publish', '--no-check-lock', '--no-interaction'], ROOT);
$manifest = decodeJson((string) file_get_contents(ROOT . '/composer.json'), 'composer.json');
$requirements = is_array($manifest['require'] ?? null) ? array_keys($manifest['require']) : [];
sort($requirements);
if ($requirements !== ['illuminate/contracts', 'illuminate/support', 'php', SDK]) {
    fail('unexpected requirements: ' . implode(', ', $requirements));
}
ok('composer.json is valid; requires only php, illuminate/contracts, illuminate/support and the PHP package');

// 2. The distribution archive --------------------------------------------------
// Packagist serves what `git archive` produces: tracked files, minus those
// marked export-ignore. `composer archive` applies export-ignore but also packs
// untracked local files (vendor/, caches), so leave out what .gitignore names.
run([$composer, 'archive', '--format=zip', "--dir={$work}", '--file=package', '--no-interaction'], ROOT);
$zip = new ZipArchive();
if ($zip->open("{$work}/package.zip") !== true) {
    fail('cannot open the archive');
}
$ignored = array_values(array_filter(array_map(trim(...), file(ROOT . '/.gitignore') ?: [])));
$isIgnored = static function (string $path) use ($ignored): bool {
    foreach ($ignored as $pattern) {
        $anchored = ltrim($pattern, '/');
        if (str_starts_with($pattern, '/') ? str_starts_with($path, $anchored) : basename($path) === $pattern) {
            return true;
        }
    }

    return false;
};
$files = [];
for ($index = 0; $index < $zip->numFiles; $index++) {
    $name = (string) $zip->getNameIndex($index);
    if (!str_ends_with($name, '/') && !$isIgnored($name)) {
        $files[] = $name;
    }
}
sort($files, SORT_STRING);
if ($files !== EXPECTED_FILES) {
    fail(
        "the archive does not hold the expected files.\n  unexpected: "
        . (implode(', ', array_slice(array_diff($files, EXPECTED_FILES), 0, 20)) ?: '-') . "\n  missing: "
        . (implode(', ', array_diff(EXPECTED_FILES, $files)) ?: '-'),
    );
}
$zip->extractTo("{$work}/package", $files);
$zip->close();
$bytes = 0;
foreach ($files as $file) {
    $bytes += (int) filesize("{$work}/package/{$file}");
    if (str_ends_with($file, '.php')) {
        run([PHP_BINARY, '-l', "{$work}/package/{$file}"], $work);
    }
}
ok(sprintf('the distribution is exactly %d files, %.1f kB, and holds no dataset', count($files), $bytes / 1000));

// 3. A new Laravel application --------------------------------------------------
$skeleton = $laravel === '' ? 'laravel/laravel' : "laravel/laravel:^{$laravel}.0";
echo "package: creating a new Laravel application ({$skeleton}); this downloads Laravel\n";
run([$composer, 'create-project', $skeleton, 'app', '--no-interaction', '--no-progress', '--prefer-dist'], $work);
$app = "{$work}/app";

$pathRepository = static fn(string $url, string $name, bool $symlink): string => (string) json_encode([
    'type' => 'path',
    'url' => $url,
    'options' => ['symlink' => $symlink, 'versions' => [$name => '0.1.0']],
], JSON_UNESCAPED_SLASHES);
run([$composer, 'config', 'repositories.tanzania-geo', $pathRepository($sdk, SDK, true)], $app);
run([$composer, 'config', 'repositories.laravel-geo', $pathRepository("{$work}/package", PACKAGE, false)], $app);
$install = run([$composer, 'require', PACKAGE . ':^0.1.0', '--no-interaction', '--no-progress'], $app);
if (!str_contains($install, PACKAGE) || !str_contains($install, SDK)) {
    fail("composer require did not install both packages:\n{$install}");
}
$installed = decodeJson((string) file_get_contents("{$app}/vendor/composer/installed.json"), 'installed.json');
$versions = [];
foreach (is_array($installed['packages'] ?? null) ? $installed['packages'] : [] as $package) {
    if (is_array($package) && is_string($package['name'] ?? null) && is_string($package['version'] ?? null)) {
        $versions[$package['name']] = $package['version'];
    }
}
$framework = $versions['laravel/framework'] ?? '?';
if (($versions[PACKAGE] ?? null) !== '0.1.0' || ($versions[SDK] ?? null) !== '0.1.0') {
    fail('the packages were not installed from the path repositories at 0.1.0');
}
ok("composer require installs both packages from path repositories into Laravel {$framework} on PHP " . PHP_VERSION);

// Any use of a database from here on would fail.
$environment = ['DB_CONNECTION' => 'nowhere', 'SESSION_DRIVER' => 'array', 'CACHE_STORE' => 'file', 'APP_DEBUG' => 'true'];
$discovered = decodeJson((string) json_encode(require "{$app}/bootstrap/cache/packages.php"), 'packages.php');
$entry = $discovered[PACKAGE] ?? null;
if (!is_array($entry)
    || ($entry['providers'] ?? null) !== ['TanzaniaDevKit\\LaravelGeo\\GeoServiceProvider']
    || ($entry['aliases'] ?? null) !== ['Geo' => 'TanzaniaDevKit\\LaravelGeo\\Facades\\Geo']) {
    fail('package discovery did not register the provider and the Geo alias');
}
ok('package discovery registered the service provider and the Geo alias; nothing was added by hand');

$about = decodeJson(artisan($app, ['about', '--json'], $environment), 'artisan about');
$section = is_array($about['tanzania_geo'] ?? null) ? $about['tanzania_geo'] : [];
if (($section['records'] ?? null) !== '31 regions, 154 districts, 4080 wards' || ($section['result_cache'] ?? null) !== 'off') {
    fail('artisan about did not report the package: ' . json_encode($section));
}
ok('artisan about reports the package, dataset ' . (is_string($section['dataset'] ?? null) ? $section['dataset'] : '?') . ', cache off');

artisan($app, ['vendor:publish', '--tag=tanzania-geo-config'], $environment);
artisan($app, ['vendor:publish', '--tag=tanzania-geo-lang'], $environment);
if (!is_file("{$app}/config/tanzania-geo.php") || !is_file("{$app}/lang/vendor/tanzania-geo/en/validation.php")) {
    fail('vendor:publish did not publish the config file and the translations');
}
ok('vendor:publish publishes the config file and the translations');

// Routes that use the facade alias, dependency injection and the validation rule.
file_put_contents("{$app}/routes/web.php", <<<'PHP'
    <?php

    use Illuminate\Http\Request;
    use Illuminate\Support\Facades\Route;
    use TanzaniaDevKit\LaravelGeo\GeoService;
    use TanzaniaDevKit\LaravelGeo\Rules\LocationId;

    Route::get('/geo/regions/{region}/districts', fn (string $region) => Geo::districtsByRegion($region));
    Route::get('/geo/districts/{district}/wards', fn (GeoService $geo, string $district) => $geo->wardsByDistrict($district));
    Route::get('/geo/search', fn (Request $request) => Geo::searchLocations((string) $request->query('q'), limit: 5, fuzzy: true));
    Route::get('/geo/check', fn (Request $request) => [
        'valid' => validator($request->query(), [
            'region_id' => ['required', LocationId::region()],
            'district_id' => ['required', LocationId::district()->withinField('region_id')],
            'ward_id' => ['required', LocationId::ward()->withinField('district_id')],
        ])->passes(),
    ]);
    PHP);
file_put_contents("{$app}/smoke.php", <<<'PHP'
    <?php

    // Handles requests through the application's real HTTP kernel, without a web server.
    use Illuminate\Contracts\Http\Kernel;
    use Illuminate\Http\Request;

    require __DIR__ . '/vendor/autoload.php';
    $app = require __DIR__ . '/bootstrap/app.php';
    $kernel = $app->make(Kernel::class);

    $address = 'region_id=TZ-REG-ARUSHA&district_id=TZ-DIS-ARUSHA-ARUMERU&ward_id=';
    $out = [];
    foreach ([
        'districts' => '/geo/regions/TZ-REG-ARUSHA/districts',
        'wards' => '/geo/districts/TZ-DIS-ARUSHA-ARUMERU/wards',
        'search' => '/geo/search?q=morogro',
        'valid' => "/geo/check?{$address}TZ-WRD-ARUSHA-ARUMERU-AKHERI",
        'invalid' => "/geo/check?{$address}TZ-WRD-TANGA-TANGA-MAJENGO",
    ] as $name => $uri) {
        $response = $kernel->handle(Request::create($uri));
        if ($response->getStatusCode() !== 200) {
            fwrite(STDERR, "{$uri} answered {$response->getStatusCode()}:\n" . substr((string) $response->getContent(), 0, 2000) . "\n");
            exit(1);
        }
        $out[$name] = json_decode((string) $response->getContent(), true);
    }
    echo json_encode([
        'districts' => array_column($out['districts'], 'name'),
        'wards' => count($out['wards']),
        'first_ward' => $out['wards'][0],
        'search' => $out['search'][0]['id'] ?? null,
        'valid' => $out['valid'],
        'invalid' => $out['invalid'],
        'database_used' => $app->resolved('db.connection'),
    ]);
    PHP);
$expected = [
    'districts' => ['Arumeru', 'Arusha', 'Karatu', 'Longido', 'Monduli', 'Ngorongoro'],
    'wards' => 53,
    'first_ward' => [
        'id' => 'TZ-WRD-ARUSHA-ARUMERU-AKHERI',
        'name' => 'Akheri',
        'level' => 'ward',
        'country_code' => 'TZ',
        'parent_id' => 'TZ-DIS-ARUSHA-ARUMERU',
        'district_id' => 'TZ-DIS-ARUSHA-ARUMERU',
        'region_id' => 'TZ-REG-ARUSHA',
    ],
    'search' => 'TZ-REG-MOROGORO',
    'valid' => ['valid' => true],
    'invalid' => ['valid' => false],
    'database_used' => false,
];
smoke($app, $expected, 'with the database unreachable', $environment);

artisan($app, ['optimize'], $environment);
smoke($app, $expected, 'with config, routes and events cached (artisan optimize)', $environment);
artisan($app, ['optimize:clear'], $environment);

$cached = ['TANZANIA_GEO_CACHE' => 'true', 'TANZANIA_GEO_CACHE_STORE' => 'file', 'TANZANIA_GEO_CACHE_SCOPE' => 'all'] + $environment;
$cacheDirectory = "{$app}/storage/framework/cache/data";
$countEntries = static fn(): int => iterator_count(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($cacheDirectory, FilesystemIterator::SKIP_DOTS)));
$before = $countEntries();
smoke($app, $expected, 'with the result cache on, first run (file store)', $cached);
$stored = $countEntries() - $before;
if ($stored < 4) {
    fail("expected the result cache to write entries to the file store; found {$stored}");
}
smoke($app, $expected, 'with the result cache on, second run served from the store', $cached);
if ($countEntries() - $before !== $stored) {
    fail('the second run wrote new cache entries; it should have been served from the store');
}
ok("the result cache stored {$stored} entries in Laravel's file store and reused them");

echo "Package checks passed.\n";
