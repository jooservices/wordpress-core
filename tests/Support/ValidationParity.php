<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Support;

use JOOservices\Core\Capability\Contract\CapabilityContract;
use JOOservices\Core\Capability\Pipeline\PipelineContext;
use JOOservices\Core\Capability\Pipeline\SchemaValidation;
use JOOservices\Core\Capability\Schema\SchemaLoader;
use JOOservices\Core\Capability\Schema\SchemaValidator;
use JOOservices\Core\Error\FieldError;
use JsonException;
use RuntimeException;
use stdClass;

/**
 * The payloads the browser validator and the server are both asked to judge, and what the
 * server says about each.
 *
 * The browser refuses a payload before it is sent, so it must refuse exactly what the
 * server would and report it at the pointer the server reports. Nothing proves that but
 * asking the real server stage the same questions, so this builds a corpus from each
 * capability's own input schema (a valid payload, then every member and the root replaced
 * by each kind of wrong value, by each edge of its own bounds, removed, or accompanied by
 * a member nobody declared) and records the answer of the production SchemaValidation
 * stage to each. The fixture is committed; one test proves it still says what the server
 * says, the other proves the browser agrees with it.
 */
final class ValidationParity
{
    /** Bounds the corpus of one capability, so a schema with many members stays reviewable. */
    private const MAX_CASES = 400;

    private SchemaLoader $loader;

    private SchemaValidation $stage;

    private int $inline = 0;

    public function __construct(private readonly string $schemaDirectory, string $baseUri)
    {
        $this->loader = new SchemaLoader($baseUri, $schemaDirectory);
        $this->stage = new SchemaValidation($this->loader, new SchemaValidator($this->loader));
    }

    /**
     * @param list<CapabilityContract> $contracts
     *
     * @return array<string, array{schema: string, paginated: bool, cases: list<array<string, mixed>>}>
     */
    public function build(array $contracts): array
    {
        $fixture = [];

        foreach ($contracts as $contract) {
            $key = $contract->key->name . '@v' . $contract->key->version;
            $paginated = $contract->pagination !== null;
            $cases = [];

            foreach ($this->payloads($contract, $paginated) as $payload) {
                $cases[] = ['payload' => $payload, 'pointers' => $this->answer($contract, $payload)];
            }

            $fixture[$key] = [
                'schema' => $contract->inputSchema->fileName,
                'paginated' => $paginated,
                'cases' => $cases,
            ];
        }

        ksort($fixture);

        return $fixture;
    }

    /**
     * What the production validation stage answers for a payload, as the sorted pointers
     * it refuses at. The payload is first sent through JSON text and decoded the way a
     * transport decodes a request body, so the server sees what a real request carries.
     *
     * @return list<string>
     */
    public function answer(CapabilityContract $contract, mixed $payload): array
    {
        $text = json_encode($payload, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
        $input = json_decode($text, true, 512, JSON_THROW_ON_ERROR);
        $response = $this->stage->process(new PipelineContext($contract, $input, 'parity'));

        if ($response === null) {
            return [];
        }

        $pointers = array_values(array_unique(array_map(
            static fn (FieldError $error): string => $error->path(),
            $response->fieldErrors,
        )));
        sort($pointers);

        return $pointers;
    }

    /**
     * @return list<mixed>
     */
    private function payloads(CapabilityContract $contract, bool $paginated): array
    {
        $schema = $this->decode($contract->inputSchema->fileName);
        $found = [];

        foreach ([false, true] as $full) {
            $base = $this->sample($schema, $full);
            $this->remember($found, $base);

            foreach ($this->mutations($base, $schema) as $mutated) {
                $this->remember($found, $mutated);
            }
        }

        if ($paginated) {
            // The paging members are read by the paging layer after validation, so the
            // server must accept them beside any input and the browser must not refuse them.
            $base = $this->sample($schema, false);

            if ($base instanceof stdClass) {
                $base->cursor = 'next';
                $base->pageSize = 10;
                $this->remember($found, $base);
            }
        }

        return array_values(array_slice($found, 0, self::MAX_CASES));
    }

    /**
     * @param array<string, mixed> $found
     */
    private function remember(array &$found, mixed $payload): void
    {
        $text = json_encode($payload, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);

        if (!isset($found[$text])) {
            $found[$text] = $payload;
        }
    }

    private function decode(string $file): bool|stdClass
    {
        $text = file_get_contents($this->schemaDirectory . '/' . $file);

        if ($text === false) {
            throw new RuntimeException(sprintf('Schema "%s" cannot be read.', $file));
        }

        try {
            $schema = json_decode($text, false, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException(sprintf('Schema "%s" is not JSON.', $file), 0, $exception);
        }

        if (!is_bool($schema) && !$schema instanceof stdClass) {
            throw new RuntimeException(sprintf('Schema "%s" is not an object or a boolean.', $file));
        }

        return $schema;
    }

    /**
     * Whether a schema node accepts a value, asked of the same library the server uses.
     */
    private function accepts(bool|stdClass $node, mixed $value): bool
    {
        $schema = $this->loader->compileInline($this->standalone($node), 'parity/node-' . ++$this->inline . '.json');
        $result = $this->loader->validator()->validate(
            \Opis\JsonSchema\Helper::toJSON($value),
            $schema,
        );

        return $result->isValid();
    }

    private function standalone(bool|stdClass $node): bool|stdClass
    {
        if (is_bool($node)) {
            return $node;
        }

        $copy = clone $node;
        unset($copy->{'$id'});

        return $copy;
    }

    /**
     * A valid value for a schema node: the smallest one, or with every member present and
     * one item in every list when $full is set. A candidate is kept only when the server's
     * own library accepts it, so the base is valid whatever the keywords say.
     */
    private function sample(bool|stdClass $node, bool $full): mixed
    {
        if (is_bool($node)) {
            return 'x';
        }

        $branches = self::listOf($node, 'anyOf');

        if ($branches !== []) {
            $branch = self::node($branches[0]);

            if (is_bool($branch) || $this->declaresShape($branch)) {
                return $this->sample($branch, $full);
            }
        }

        $options = self::listOf($node, 'enum');

        if ($options !== []) {
            return $this->firstAccepted($node, $options);
        }

        if (isset($node->const)) {
            return $node->const;
        }

        $type = $node->type ?? null;
        $type = is_array($type) ? ($type[0] ?? null) : $type;

        return match ($type) {
            'object' => $this->sampleObject($node, $full),
            'array' => $this->sampleArray($node, $full),
            'string' => $this->firstAccepted($node, [
                'a', 'abc', 'a.b@v1', '1', '12', 'a-b', 'editor', 'post', 'subscriber',
            ]),
            'integer' => $this->firstAccepted($node, [1, 0, 2, 10, 100, 1000, 2000000000]),
            'number' => $this->firstAccepted($node, [1.5, 1, 0, 10]),
            'boolean' => true,
            'null' => null,
            default => $this->firstAccepted($node, ['x', 1, true, new stdClass()]),
        };
    }

    private function declaresShape(stdClass $node): bool
    {
        return isset($node->type) || isset($node->enum) || isset($node->properties) || isset($node->const);
    }

    /**
     * @param list<mixed> $candidates
     */
    private function firstAccepted(stdClass $node, array $candidates): mixed
    {
        foreach ($candidates as $candidate) {
            if ($this->accepts($node, $candidate)) {
                return $candidate;
            }
        }

        return $candidates[0];
    }

    private function sampleObject(stdClass $node, bool $full): stdClass
    {
        $object = new stdClass();
        $required = self::listOf($node, 'required');

        foreach (self::members($node) as $name => $member) {
            if ($full || in_array($name, $required, true)) {
                $object->{$name} = $this->sample(self::node($member), $full);
            }
        }

        return $object;
    }

    /**
     * @return list<mixed>
     */
    private function sampleArray(stdClass $node, bool $full): array
    {
        $count = max(self::integer($node, 'minItems') ?? 0, $full ? 1 : 0);
        $items = self::node($node->items ?? true);
        $list = [];

        for ($index = 0; $index < $count; ++$index) {
            $list[] = $index === 0
                ? $this->sample($items, $full)
                : $this->differentFrom($items, $list);
        }

        return $list;
    }

    /**
     * A further valid item that is not equal to one already in the list, so a list that
     * must hold unique items stays valid.
     *
     * @param list<mixed> $held
     */
    private function differentFrom(bool|stdClass $node, array $held): mixed
    {
        $candidates = ['b', 'c', 'd', 'e', 2, 3, 4, 'a.c@v1', 'a.d@v1'];

        foreach ($candidates as $candidate) {
            if (!in_array($candidate, $held, true) && (is_bool($node) || $this->accepts($node, $candidate))) {
                return $candidate;
            }
        }

        return $this->sample($node, false);
    }

    /**
     * Every wrong version of a valid value: at each node, each probe in place of it, its
     * own bound edges, it removed from its object, and an undeclared member beside it.
     *
     * @return list<mixed>
     */
    private function mutations(mixed $base, bool|stdClass $schema): array
    {
        return $this->replacementsAt($base, $schema);
    }

    /**
     * @return list<mixed> the whole value, once for each change made somewhere inside it
     */
    private function replacementsAt(mixed $value, bool|stdClass $node): array
    {
        $out = [];

        foreach ($this->variantsOf($value, $node) as $variant) {
            $out[] = $variant;
        }

        if ($value instanceof stdClass && $node instanceof stdClass) {
            $properties = self::members($node);

            foreach (get_object_vars($value) as $name => $member) {
                $memberNode = self::node($properties[$name] ?? true);

                foreach ($this->replacementsAt($member, $memberNode) as $inner) {
                    $copy = clone $value;
                    $copy->{$name} = $inner;
                    $out[] = $copy;
                }

                $removed = clone $value;
                unset($removed->{$name});
                $out[] = $removed;
            }

            $extra = clone $value;
            $extra->zz_undeclared = 1;
            $out[] = $extra;
        }

        if (is_array($value) && $node instanceof stdClass) {
            $items = self::node($node->items ?? true);

            foreach ($value as $position => $item) {
                foreach ($this->replacementsAt($item, $items) as $inner) {
                    $copy = $value;
                    $copy[$position] = $inner;
                    $out[] = $copy;
                }
            }

            $out[] = [...$value, ...$value];
            $out[] = array_slice($value, 0, max(0, count($value) - 1));
        }

        return $out;
    }

    /**
     * What to put in place of a value: the kinds of wrong value that apply everywhere,
     * and the edges of whatever bounds its own schema states.
     *
     * @return list<mixed>
     */
    private function variantsOf(mixed $value, bool|stdClass $node): array
    {
        $variants = [
            null, true, false, '', ' ', 'a', "a\n", "\n", 0, 1, -1, 1.5, 1.0, [], new stdClass(), ['x'],
            (object) ['x' => 1], (object) ['0' => 'a'], (object) ['0' => 'a', '1' => 'b'],
            str_repeat('a', 300),
        ];

        if (!$node instanceof stdClass) {
            return $variants;
        }

        foreach (self::listOf($node, 'enum') as $option) {
            $variants[] = $option;
        }

        if (isset($node->enum)) {
            $variants[] = '__not_an_option__';
        }

        foreach (['minLength', 'maxLength'] as $bound) {
            $limit = self::integer($node, $bound);

            if ($limit !== null) {
                array_push(
                    $variants,
                    str_repeat('a', max(0, $limit - 1)),
                    str_repeat('a', $limit),
                    str_repeat('a', $limit + 1),
                    str_repeat("\u{1F600}", $limit),
                );
            }
        }

        foreach (['minimum', 'maximum', 'exclusiveMinimum', 'exclusiveMaximum'] as $bound) {
            $limit = self::number($node, $bound);

            if ($limit !== null) {
                array_push($variants, $limit - 1, $limit, $limit + 1);
            }
        }

        foreach (['minItems', 'maxItems'] as $bound) {
            $limit = self::integer($node, $bound);

            if ($limit !== null) {
                foreach ([$limit - 1, $limit, $limit + 1] as $count) {
                    $variants[] = $count < 0 ? [] : array_fill(0, $count, 'a');
                }
            }
        }

        return $variants;
    }

    /**
     * A node of a schema as the corpus reads it: a schema that is not an object or a
     * boolean is read as one that allows anything.
     */
    private static function node(mixed $value): bool|stdClass
    {
        return is_bool($value) || $value instanceof stdClass ? $value : true;
    }

    /**
     * The members a schema names under properties.
     *
     * @return array<string, mixed>
     */
    private static function members(stdClass $node): array
    {
        $properties = $node->properties ?? null;

        $members = [];

        foreach ($properties instanceof stdClass ? get_object_vars($properties) : [] as $name => $member) {
            $members[(string) $name] = $member;
        }

        return $members;
    }

    /**
     * What a keyword holds when it is a list, and nothing otherwise.
     *
     * @return list<mixed>
     */
    private static function listOf(stdClass $node, string $keyword): array
    {
        $value = $node->{$keyword} ?? null;

        return is_array($value) ? array_values($value) : [];
    }

    private static function integer(stdClass $node, string $keyword): ?int
    {
        $value = $node->{$keyword} ?? null;

        return is_int($value) ? $value : null;
    }

    private static function number(stdClass $node, string $keyword): int|float|null
    {
        $value = $node->{$keyword} ?? null;

        return is_int($value) || is_float($value) ? $value : null;
    }
}
