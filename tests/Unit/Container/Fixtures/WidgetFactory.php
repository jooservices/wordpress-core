<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Container\Fixtures;

final class WidgetFactory
{
    public function create(string $label): Widget
    {
        return new Widget($label);
    }

    public static function make(string $label): Widget
    {
        return new Widget($label);
    }
}
