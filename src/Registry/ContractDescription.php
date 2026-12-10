<?php

declare(strict_types=1);

namespace JOOservices\Core\Registry;

use JOOservices\Core\Capability\Contract\CapabilityContract;
use JOOservices\Core\Capability\Schema\SchemaLoader;

/**
 * One registered contract, written out as the answer a caller reads.
 *
 * It exists apart from the handler because describing a contract and paging a list are
 * two jobs: this one knows the contract, and it is the only place that decides what of
 * a contract is public. The schemas are read through the loader the validation stage
 * uses, so the document a caller is shown is the document its input will be judged by
 * rather than a copy kept in step by hand.
 */
final readonly class ContractDescription
{
    public function __construct(private SchemaLoader $schemas)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function describe(CapabilityContract $contract): array
    {
        return [
            'key' => $contract->key->toString(),
            'version' => $contract->key->version,
            'policy' => $contract->requiredPolicy->name,
            'side_effect' => $contract->sideEffectClass->value,
            'exposure' => [
                'rest' => $contract->exposure->rest,
                'abilities' => [
                    'enabled' => $contract->exposure->abilities->enabled,
                    'show_in_rest' => $contract->exposure->abilities->showInRest,
                ],
                'wp_cli' => $contract->exposure->wpCli,
            ],
            // Whether each cross-cutting rule applies, not how it is configured: a
            // caller needs to know that a page carries a cursor and that a write needs
            // If-Match, and the numbers behind them are Core's to change.
            'paginated' => $contract->pagination !== null,
            'conditional_write' => $contract->conditionalWrite !== null,
            'rate_limited' => $contract->rateLimit !== null,
            'input_schema' => $this->schemas->document($contract->inputSchema->fileName),
            'output_schema' => $this->schemas->document($contract->outputSchema->fileName),
        ];
    }
}
