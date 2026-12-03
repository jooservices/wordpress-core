<?php

namespace JoosSpikeBoot;

final class Kernel
{
    public static function boot(): void
    {
        // Intentionally empty. The spike measures only the cost of loading an
        // autoloader and invoking one static method on every request.
    }
}
