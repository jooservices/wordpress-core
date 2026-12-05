<?php

declare(strict_types=1);

use JOOservices\Core\Capability\Contract\CapabilityContract;
use JOOservices\Core\Capability\Registry\CapabilityRegistry;
use JOOservices\Core\Capability\Schema\SchemaLoader;
use JOOservices\Core\OpenApi\Contracts;

/**
 * Shared helpers for the OpenAPI tool chain: the registry bootstrap, the error
 * catalogue and the schema loader. This file is required by the three tools, not
 * autoloaded, so it lives beside them and defines only global helper functions.
 */

const OPENAPI_SCHEMA_BASE_URI = 'https://schemas.jooservices.com/core/';

function openapi_root(): string
{
    return dirname(__DIR__);
}

function openapi_autoload(): string
{
    return openapi_root() . '/vendor/autoload.php';
}

/**
 * Reads the bootstrap and returns the contracts it declares. The bootstrap may
 * return a populated registry (the usual case) or a list of contracts; a list
 * keeps build-time fixtures free of the handler container a registry needs.
 *
 * @return list<CapabilityContract>
 */
function openapi_contracts(string $file): array
{
    if (!is_file($file)) {
        throw new RuntimeException(sprintf('Registry bootstrap "%s" does not exist.', $file));
    }

    $value = require $file;

    if ($value instanceof CapabilityRegistry) {
        return Contracts::fromRegistry($value);
    }

    if (is_array($value)) {
        $contracts = [];

        foreach ($value as $contract) {
            if (!$contract instanceof CapabilityContract) {
                throw new RuntimeException(sprintf('Registry bootstrap "%s" must return contracts only.', $file));
            }

            $contracts[] = $contract;
        }

        return $contracts;
    }

    throw new RuntimeException(
        sprintf('Registry bootstrap "%s" must return a CapabilityRegistry or a list of contracts.', $file),
    );
}

function openapi_schema_loader(string $directory): SchemaLoader
{
    return new SchemaLoader(OPENAPI_SCHEMA_BASE_URI, $directory);
}

/**
 * The error catalogue as the list of entries the generator renders. The shape is
 * validated so a malformed catalogue fails the tool instead of emitting a broken
 * contract; the one declaration itself stays src/Error/catalogue.json.
 *
 * @return list<array{code: string, title: string, status: int, detail: string}>
 */
function openapi_catalogue(string $file): array
{
    $json = is_file($file) ? file_get_contents($file) : false;

    if ($json === false) {
        throw new RuntimeException(sprintf('Error catalogue "%s" cannot be read.', $file));
    }

    try {
        $declared = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $exception) {
        throw new RuntimeException(sprintf('Error catalogue "%s" is not valid JSON.', $file), 0, $exception);
    }

    if (!is_array($declared) || !array_is_list($declared) || $declared === []) {
        throw new RuntimeException(sprintf('Error catalogue "%s" must be a non-empty list.', $file));
    }

    $entries = [];

    foreach ($declared as $index => $entry) {
        if (!is_array($entry)) {
            throw new RuntimeException(sprintf('Error catalogue "%s" entry %d is not an object.', $file, $index));
        }

        $code = $entry['code'] ?? null;
        $title = $entry['title'] ?? null;
        $status = $entry['status'] ?? null;
        $detail = $entry['detail'] ?? null;

        if (!is_string($code) || !is_string($title) || !is_int($status) || !is_string($detail)) {
            throw new RuntimeException(sprintf('Error catalogue "%s" entry %d is malformed.', $file, $index));
        }

        $entries[] = ['code' => $code, 'title' => $title, 'status' => $status, 'detail' => $detail];
    }

    return $entries;
}

/**
 * The versioned keys an abilities adapter has registered, read from a PHP file
 * that returns a list of strings. JOOWP-98 owns the adapter and populates this.
 *
 * @return list<string>
 */
function openapi_registered_abilities(string $file): array
{
    if (!is_file($file)) {
        throw new RuntimeException(sprintf('Registered abilities file "%s" does not exist.', $file));
    }

    $value = require $file;

    if (!is_array($value)) {
        throw new RuntimeException(sprintf('Registered abilities file "%s" must return a list of keys.', $file));
    }

    $keys = [];

    foreach ($value as $key) {
        if (!is_string($key)) {
            throw new RuntimeException(sprintf('Registered abilities file "%s" must return strings only.', $file));
        }

        $keys[] = $key;
    }

    return $keys;
}
