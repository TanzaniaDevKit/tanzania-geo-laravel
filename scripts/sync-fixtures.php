<?php

/**
 * Vendor the shared cross-SDK contract fixtures into ./data and verify them.
 *
 *     php scripts/sync-fixtures.php            copy from the data repository, then verify
 *     php scripts/sync-fixtures.php --verify   verify the vendored copy only (used in CI)
 *
 * This package holds no geographical data: regions, districts and wards come
 * from the tanzania-geo PHP package it depends on. The only thing vendored here
 * is the test fixture file every TanzaniaGeo SDK must pass, so that the tests
 * can show the Laravel layer answers exactly as the contract says. It is not
 * part of the installed package.
 *
 * The data repository is ../tanzania-geo-data, or $TANZANIA_GEO_DATA_DIR.
 */

declare(strict_types=1);

use TanzaniaDevKit\TanzaniaGeo\TanzaniaGeo;

require __DIR__ . '/../vendor/autoload.php';

const ROOT = __DIR__ . '/..';
const DATA = ROOT . '/data';

function fail(string $message): never
{
    fwrite(STDERR, "fixtures: {$message}\n");
    exit(1);
}

/** @return array<array-key, mixed> */
function readJson(string $path): array
{
    $text = @file_get_contents($path);
    if ($text === false) {
        fail("cannot read {$path}; run `composer fixtures:sync`");
    }
    $value = json_decode($text, true, flags: JSON_THROW_ON_ERROR);

    return is_array($value) ? $value : fail("{$path} is not a JSON object");
}

$arguments = $_SERVER['argv'] ?? [];
if (!is_array($arguments) || !in_array('--verify', $arguments, true)) {
    $configured = getenv('TANZANIA_GEO_DATA_DIR');
    $source = is_string($configured) && $configured !== '' ? $configured : ROOT . '/../tanzania-geo-data';
    if (!is_file("{$source}/fixtures/contract.json")) {
        fail("no fixtures found at {$source}; set TANZANIA_GEO_DATA_DIR");
    }
    if (!is_dir(DATA) && !mkdir(DATA)) {
        fail('cannot create data/');
    }
    if (!copy("{$source}/fixtures/contract.json", DATA . '/contract.json')) {
        fail('cannot copy contract.json');
    }
    $contract = readJson(DATA . '/contract.json');
    $lock = json_encode([
        'datasetVersion' => $contract['dataset_version'] ?? null,
        'contractVersion' => $contract['contract_version'] ?? null,
        'files' => ['contract.json' => hash_file('sha256', DATA . '/contract.json')],
    ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
    file_put_contents(DATA . '/lock.json', $lock . "\n");
}

$contract = readJson(DATA . '/contract.json');
$lock = readJson(DATA . '/lock.json');
$locked = is_array($lock['files'] ?? null) ? ($lock['files']['contract.json'] ?? null) : null;
if (hash_file('sha256', DATA . '/contract.json') !== $locked) {
    fail('contract.json does not match data/lock.json; run `composer fixtures:sync`');
}

// The fixtures must be the ones written for the dataset and contract that the
// installed PHP package actually embeds.
$info = TanzaniaGeo::getDatasetInfo();
if (($contract['dataset_version'] ?? null) !== $info->datasetVersion) {
    fail("the fixtures are for another dataset version than the {$info->datasetVersion} that tanzania-geo embeds");
}
if (($contract['contract_version'] ?? null) !== $info->contractVersion) {
    fail("the fixtures are for another contract version than the {$info->contractVersion} that tanzania-geo implements");
}
$count = is_int($contract['case_count'] ?? null) ? $contract['case_count'] : 0;
echo "fixtures: contract {$info->contractVersion} for dataset {$info->datasetVersion} ({$count} cases), checksum verified, matches tanzania-geo " . TanzaniaGeo::VERSION . "\n";
