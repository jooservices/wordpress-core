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
use stdClass;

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

        $schema = $this->compile($this->decode($path, $file), $file, $this->retrievalUri($path));

        if ($schema instanceof ExceptionSchema) {
            throw new InvalidSchemaException(sprintf('Schema file "%s" is not a valid JSON Schema.', $file));
        }

        return $this->compiled[$path] = $schema;
    }

    public function validator(): Validator
    {
        return $this->validator;
    }

    /**
     * The schema document itself, as it is on disk.
     *
     * A caller that describes a capability rather than validating against it needs the
     * document, not a compiled schema: the registry read answers it and the generated
     * contract embeds it. It is read through the same name resolution and the same
     * decoding as load(), so what is described is what the validation stage judges by.
     * A document that is a boolean schema is refused here, because what reads this
     * describes an object's shape and `true` describes nothing a caller can fill in.
     */
    public function document(string $file): stdClass
    {
        $data = $this->decode($this->path($file), $file);

        if (!$data instanceof stdClass) {
            throw new InvalidSchemaException(sprintf('Schema file "%s" is not a JSON Schema object.', $file));
        }

        return $data;
    }

    /**
     * The bytes of one schema file, read and decoded the one way.
     */
    private function decode(string $path, string $file): bool|stdClass
    {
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

        if (!$data instanceof stdClass && !is_bool($data)) {
            throw new InvalidSchemaException(sprintf('Schema file "%s" is not a JSON Schema document.', $file));
        }

        return $data;
    }

    /**
     * Compiles a JSON Schema held in memory, as a declared meta value schema is, into a
     * Schema the validator can judge. The name is a synthetic location used only for error
     * messages and as the base a relative $ref inside the document resolves against, so a
     * declared schema may still reference a file beside the schema directory.
     */
    public function compileInline(bool|stdClass $schema, string $name): Schema
    {
        return $this->compile($schema, $name, $this->baseUri . $name);
    }

    private function compile(bool|stdClass $data, string $file, string $uri): Schema
    {
        try {
            if (is_bool($data)) {
                return $this->validator->loader()->loadBooleanSchema($data);
            }

            // A document that does not name itself is given the URI it was retrieved
            // from, which is what a relative reference inside it resolves against.
            if (!isset($data->{'$id'})) {
                $data->{'$id'} = $uri;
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

    /**
     * The URI a relative reference inside the document resolves against.
     *
     * The prefix registered in the constructor maps it back to this directory, so a
     * "$ref" of "address.json" finds the file beside the document. Without it Opis
     * invents an identifier of its own, "schema:///address.json", which no prefix
     * covers and which leaves the reference unresolved; a document would then have
     * to repeat its own location in an absolute "$id" to be usable at all.
     */
    private function retrievalUri(string $path): string
    {
        return $this->baseUri . ltrim(substr($path, strlen($this->base())), '/');
    }

    /**
     * The schema directory as an existing absolute path.
     */
    private function base(): string
    {
        $base = realpath($this->directory);

        if ($base === false) {
            throw new SchemaNotFoundException(
                sprintf('Schema directory "%s" does not exist.', $this->directory),
            );
        }

        return $base;
    }

    /**
     * Resolve "." and ".." in a path that may not exist on disk.
     */
    private static function normalise(string $path): string
    {
        $segments = [];

        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment === '..') {
                array_pop($segments);
                continue;
            }

            $segments[] = $segment;
        }

        return '/' . implode('/', $segments);
    }

    /**
     * Resolve a schema name inside the loader's directory.
     *
     * Concatenation alone would let "../../secret.json" leave the directory, so the
     * resolved path is required to stay inside it. A name that escapes, or one that
     * names a file outside, is refused rather than read.
     */
    private function path(string $file): string
    {
        $base = $this->base();
        $candidate = $base . '/' . $file;
        $resolved = realpath($candidate);
        // realpath returns false for a name that does not exist yet, and the raw
        // candidate still begins with the directory even when it contains "..", so
        // the segments are resolved here before the containment check.
        $path = $resolved === false ? self::normalise($candidate) : $resolved;

        if ($path !== $base && !str_starts_with($path, $base . '/')) {
            throw new SchemaNotFoundException(
                sprintf('Schema file "%s" is outside the schema directory.', $file),
            );
        }

        return $path;
    }
}
