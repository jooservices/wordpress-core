<?php
/**
 * Plugin Name: JOOS Bindings Probe
 * Description: Throwaway spike harness. Registers one Block Bindings source. Owned by JOOWP-80.
 * Version: 0.0.0
 *
 * Spike harness for ticket JOOWP-80. Not production code.
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Records PHP notices for the whole request. Returning false keeps PHP's own handler.
 *
 * @param int    $severity Severity code.
 * @param string $message  Message.
 * @param string $file     File.
 * @param int    $line     Line.
 */
function joos_bindings_probe_collect_notice( int $severity, string $message, string $file, int $line ): bool {
	if ( ! isset( $GLOBALS['joos_bindings_probe_notices'] ) || ! is_array( $GLOBALS['joos_bindings_probe_notices'] ) ) {
		$GLOBALS['joos_bindings_probe_notices'] = array();
	}
	$GLOBALS['joos_bindings_probe_notices'][] = array(
		'severity' => $severity,
		'message'  => $message,
		'file'     => $file,
		'line'     => $line,
	);
	return false;
}
add_action(
	'plugins_loaded',
	static function (): void {
		set_error_handler( 'joos_bindings_probe_collect_notice' );
	}
);

/**
 * Returns the marker, null, or throws, depending on the binding args mode.
 *
 * @param array<string, mixed> $source_args    Binding arguments from the block.
 * @param WP_Block             $block_instance Block being rendered.
 * @param string               $attribute_name Attribute the binding targets.
 * @return string|null
 */
function joos_bindings_probe_get_value( array $source_args, $block_instance, string $attribute_name ) {
	unset( $block_instance, $attribute_name );

	$mode = isset( $source_args['mode'] ) ? (string) $source_args['mode'] : 'marker';
	if ( 'throw' === $mode ) {
		throw new RuntimeException( 'JOOS_BINDING_THROW' );
	}
	if ( 'null' === $mode ) {
		return null;
	}

	return 'JOOS_BINDING_MARKER';
}

/**
 * Registers the single binding source used by this spike.
 */
function joos_bindings_probe_register_source(): void {
	$started = hrtime( true );
	$source  = register_block_bindings_source(
		'joos/spike-marker',
		array(
			'label'              => 'JOOS spike marker',
			'get_value_callback' => 'joos_bindings_probe_get_value',
		)
	);

	$GLOBALS['joos_bindings_probe_result'] = array(
		'php_version'       => PHP_VERSION,
		'php_sapi'          => PHP_SAPI,
		'wordpress_version' => get_bloginfo( 'version' ),
		'wp_debug'          => defined( 'WP_DEBUG' ) && WP_DEBUG,
		'wp_debug_log'      => defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG,
		'source'            => 'joos/spike-marker',
		'registered'        => $source instanceof WP_Block_Bindings_Source,
		'registration_ns'   => hrtime( true ) - $started,
	);
}
add_action(
	'shutdown',
	static function (): void {
		if ( ! isset( $GLOBALS['joos_bindings_probe_result'] ) || ! is_array( $GLOBALS['joos_bindings_probe_result'] ) ) {
			return;
		}
		$report            = $GLOBALS['joos_bindings_probe_result'];
		$report['notices'] = $GLOBALS['joos_bindings_probe_notices'] ?? array();
		file_put_contents(
			WP_CONTENT_DIR . '/joos-bindings-probe-report.json',
			(string) wp_json_encode( $report, JSON_PRETTY_PRINT )
		);
	}
);
add_action( 'init', 'joos_bindings_probe_register_source' );
