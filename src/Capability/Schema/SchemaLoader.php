<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Schema;

use JOOservices\Core\Capability\Schema\Exception\InvalidSchemaException;
use JOOservices\Core\Capability\Schema\Exception\SchemaNotFoundException;
use Opis\JsonSchema\Exceptions\SchemaException;
use Opis\JsonSchema\Resolvers\SchemaResolver;
use Opis\JsonSchema\Schema;
use Opis\JsonSchema\SchemaLoader as OpisSchemaLoader;
use Opis\JsonSchema\Schemas\ExceptionSchema;
use Opis\JsonSchema\Validator;

final class SchemaLoader
{
    private string $baseUri;

    private string $directory;

    private Validator $validator;

    /** @var array<string, Schema> */
    private array $compiled = [];

    public function __construct(string $baseUri, string $directory)
    {
        $this->baseUri = rtrim($baseUri, '/') . '/';
        $this->directory = rtrim($directory, '/');

        $resolver = new SchemaResolver();
        $resolver->registerPrefix($this->baseUri, $this->directory);

        $this->validator = new Validator(new OpisSchemaLoader(null, $resolver, true), -1, false);
    }

    public function load(string $file): Schema
    {
        $path = $this->path($file);

        if (isset($this->compiled[$path])) {
            return $this->compiled[$path];
        }

        $contents = @file_get_contents($path);

        if ($contents === false) {
            throw new SchemaNotFoundException(sprintf('Schema file "%s" could not be read.', $file));
        }

        $data = json_decode($contents, false);

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new InvalidSchemaException(
                sprintf('Schema file "%s" is not valid JSON: %s', $file, json_last_error_msg()),
            );
        }

        if (!is_object($data) && !is_bool($data)) {
            throw new InvalidSchemaException(sprintf('Schema file "%s" is not a JSON Schema document.', $file));
        }

        $schema = $this->compile($data, $file);

        if ($schema instanceof ExceptionSchema) {
            throw new InvalidSchemaException(sprintf('Schema file "%s" is not a valid JSON Schema.', $file));
        }

        return $this->compiled[$path] = $schema;
    }

    public function validator(): Validator
    {
        return $this->validator;
    }

    private function compile(bool|object $data, string $file): Schema
    {
        try {
            if (is_bool($data)) {
                return $this->validator->loader()->loadBooleanSchema($data);
            }

            return $this->validator->loader()->loadObjectSchema($data);
        } catch (SchemaException $exception) {
            throw new InvalidSchemaException(
                sprintf('Schema file "%s" is not valid: %s', $file, $exception->getMessage()),
                0,
                $exception,
            );
        }
    }

    private function path(string $file): string
    {
        return $this->directory . '/' . $file;
    }
}
