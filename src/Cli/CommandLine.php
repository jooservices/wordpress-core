<?php

declare(strict_types=1);

namespace JOOservices\Core\Cli;

/**
 * One line of command output and how it should be spoken.
 *
 * The level is success or warning. The WordPress adapter maps it onto the
 * WP-CLI method of the same name.
 */
final class CommandLine
{
    public const SUCCESS = 'success';

    public const WARNING = 'warning';

    private string $level;

    private string $text;

    public function __construct(string $level, string $text)
    {
        $this->level = $level;
        $this->text = $text;
    }

    public function level(): string
    {
        return $this->level;
    }

    public function text(): string
    {
        return $this->text;
    }
}
