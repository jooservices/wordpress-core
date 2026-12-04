<?php
/**
 * Plugin Name: JOOS Spike Boot Cost
 * Description: Measurement harness, not production code. Requires an autoloader and calls one static method, to represent the minimum per-request boot cost of the joos Core plugin.
 * Version: 0.1.0
 */

require __DIR__ . '/autoload.php';

\JoosSpikeBoot\Kernel::boot();
