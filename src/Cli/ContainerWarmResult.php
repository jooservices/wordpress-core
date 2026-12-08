<?php

declare(strict_types=1);

namespace JOOservices\Core\Cli;

/**
 * What one run of container:warm did, and the line that says so.
 *
 * The hash is present only when an artifact was written. A refusal is a warning
 * and does not invent a hash the next request would look for.
 */
final class ContainerWarmResult
{
    private function __construct(private readonly ?string $hash, private readonly string $refusal)
    {
    }

    /**
     * The artifact was written, so the next request can look for this hash.
     */
    public static function compiled(string $hash): self
    {
        return new self($hash, '');
    }

    /**
     * Nothing was written. The reason is the warning the command prints.
     */
    public static function refused(string $reason): self
    {
        return new self(null, $reason);
    }

    /**
     * Null when the command refused, so a caller cannot treat a refusal as a hash.
     */
    public function hash(): ?string
    {
        return $this->hash;
    }

    /**
     * One success line carrying the hash, or one warning carrying the refusal.
     *
     * @return list<CommandLine>
     */
    public function lines(): array
    {
        if ($this->hash === null) {
            return [new CommandLine(CommandLine::WARNING, $this->refusal)];
        }

        return [new CommandLine(CommandLine::SUCCESS, 'hash ' . $this->hash)];
    }
}
