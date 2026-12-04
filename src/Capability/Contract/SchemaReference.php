<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Contract;

use InvalidArgumentException;

final readonly class SchemaReference
{
    public string $fileName;

    public function __construct(string $fileName)
    {
        if (
            $fileName === ''
            || str_starts_with($fileName, '/')
            || str_contains($fileName, '\\')
            || preg_match('/\A[A-Za-z]:\//', $fileName) === 1
        ) {
            throw new InvalidArgumentException(
                'Schema references must be relative file names inside the schema directory.',
            );
        }

        foreach (explode('/', $fileName) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                throw new InvalidArgumentException(
                    'Schema references cannot contain empty or traversal path segments.',
                );
            }
        }

        $this->fileName = $fileName;
    }
}
