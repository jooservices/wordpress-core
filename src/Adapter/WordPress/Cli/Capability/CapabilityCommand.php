<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Cli\Capability;

use JOOservices\Core\Capability\Contract\CapabilityKey;
use JOOservices\Core\Capability\Pipeline\CapabilityDispatcher;
use JOOservices\Core\Error\FieldError;
use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Http\Problem\ProblemRenderer;

/**
 * One wp joos core command for one capability version.
 *
 * Positional arguments are ignored: the payload is the flags. --format selects table
 * (the default) or json and is not part of the payload. A refusal is a problem document
 * whose status, which is the process status, comes from the catalogue through the
 * problem renderer. The adapter does not map a code to a number.
 */
final class CapabilityCommand
{
    public function __construct(
        private readonly CapabilityKey $key,
        private readonly CapabilityDispatcher $dispatcher,
        private readonly InputFlagMap $flags,
    ) {
    }

    public function key(): CapabilityKey
    {
        return $this->key;
    }

    /**
     * @param list<mixed> $args
     * @param array<string, mixed> $assocArgs
     */
    public function __invoke(array $args, array $assocArgs): CapabilityInvocation
    {
        // WP-CLI passes positionals. A capability has no positional input, so they are
        // not part of the payload and are not validated as flags.
        unset($args);

        $format = $assocArgs['format'] ?? 'table';
        unset($assocArgs['format']);

        if ($format !== 'table' && $format !== 'json') {
            return $this->refuse('joos.validation_failed', [
                new FieldError('/format', 'invalid', 'Use table or json.'),
            ]);
        }

        $payload = $this->flags->payload($assocArgs);
        $response = $this->dispatcher->dispatch($this->key, $payload);

        if ($response->problemCode !== null) {
            return $this->refuse($response->problemCode, $response->fieldErrors, $response->retryAfter);
        }

        $output = $format === 'json' ? self::json($response->body) : $this->table($response->body);

        if ($output !== '') {
            WpCliGateway::call('line', $output);
        }

        return new CapabilityInvocation(0, null, $response->body, $output);
    }

    /**
     * A refusal as the problem document the caller sees. The retry hint travels in that
     * document rather than in a header, which is the only way a transport with no headers
     * can pass it on, so a refusal that knows when to retry says so here too.
     *
     * @param list<FieldError> $fieldErrors
     */
    private function refuse(string $code, array $fieldErrors, ?int $retryAfter = null): CapabilityInvocation
    {
        $problem = (new ProblemRenderer())->render(
            new ProblemException($code, $fieldErrors, null, $retryAfter),
            'wp joos core ' . $this->key->toString(),
        );
        $output = $problem->toJson();
        WpCliGateway::call('line', $output);
        WpCliGateway::call('halt', $problem->status());

        return new CapabilityInvocation($problem->status(), $code, null, $output);
    }

    private static function json(mixed $body): string
    {
        return json_encode(
            $body,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        );
    }

    private function table(mixed $body): string
    {
        $rows = $this->rows($body);

        if ($rows === []) {
            return '';
        }

        $columns = [];

        foreach ($rows as $row) {
            foreach ($row as $column => $value) {
                $columns[$column] = true;
            }
        }

        if ($columns === []) {
            return '';
        }

        $headers = array_keys($columns);
        $widths = [];

        foreach ($headers as $header) {
            $widths[$header] = strlen($header);
        }

        $rendered = [];

        foreach ($rows as $row) {
            $line = [];

            foreach ($headers as $header) {
                $cell = array_key_exists($header, $row) ? $this->cell($row[$header]) : '';
                $line[$header] = $cell;
                $widths[$header] = max($widths[$header], strlen($cell));
            }

            $rendered[] = $line;
        }

        $headerCells = [];

        foreach ($headers as $header) {
            $headerCells[$header] = $header;
        }

        $lines = [$this->formatRow($headers, $widths, $headerCells)];

        foreach ($rendered as $line) {
            $lines[] = $this->formatRow($headers, $widths, $line);
        }

        return implode("\n", $lines);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(mixed $body): array
    {
        if (is_array($body) && array_is_list($body)) {
            $rows = [];

            foreach ($body as $item) {
                $rows[] = $this->row($item);
            }

            return $rows;
        }

        return [$this->row($body)];
    }

    /**
     * @return array<string, mixed>
     */
    private function row(mixed $value): array
    {
        if (is_object($value)) {
            $row = [];

            foreach (get_object_vars($value) as $key => $item) {
                $row[(string) $key] = $item;
            }

            return $row;
        }

        if (is_array($value) && !array_is_list($value)) {
            $row = [];

            foreach ($value as $key => $item) {
                $row[(string) $key] = $item;
            }

            return $row;
        }

        return ['value' => $value];
    }

    private function cell(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (is_string($value) || is_int($value) || is_float($value)) {
            return (string) $value;
        }

        return json_encode(
            $value,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        );
    }

    /**
     * @param list<string> $headers
     * @param array<string, int> $widths
     * @param array<string, string> $cells
     */
    private function formatRow(array $headers, array $widths, array $cells): string
    {
        $parts = [];

        foreach ($headers as $header) {
            $parts[] = str_pad($cells[$header], $widths[$header]);
        }

        return rtrim(implode('  ', $parts));
    }
}
