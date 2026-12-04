<?php
/**
 * Plugin Name: JOOS Abilities Probe
 * Description: Throwaway spike harness. Registers thirty abilities and records the registration. Owned by JOOWP-80.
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
function joos_abilities_probe_collect_notice( int $severity, string $message, string $file, int $line ): bool {
	if ( ! isset( $GLOBALS['joos_abilities_probe_notices'] ) || ! is_array( $GLOBALS['joos_abilities_probe_notices'] ) ) {
		$GLOBALS['joos_abilities_probe_notices'] = array();
	}
	$GLOBALS['joos_abilities_probe_notices'][] = array(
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
		set_error_handler( 'joos_abilities_probe_collect_notice' );
	}
);

/**
 * Registers the single category the thirty abilities share.
 */
function joos_abilities_probe_register_category(): void {
	$started  = hrtime( true );
	$category = wp_register_ability_category(
		'joos-spike',
		array(
			'label'       => 'JOOS spike',
			'description' => 'Throwaway category for the JOOWP-80 bulk registration measurement.',
		)
	);
	$GLOBALS['joos_abilities_probe_category'] = array(
		'registered' => $category instanceof WP_Ability_Category,
		'ns'         => hrtime( true ) - $started,
	);
}
add_action( 'wp_abilities_api_categories_init', 'joos_abilities_probe_register_category' );

/**
 * Permission callback for every probe ability. Allows the call.
 */
function joos_abilities_probe_permission(): bool {
	return true;
}

/**
 * Execute callback for every probe ability.
 */
function joos_abilities_probe_execute(): string {
	return 'joos-probe-ok';
}

/**
 * Registers thirty abilities and writes the measurement next to WordPress.
 */
function joos_abilities_probe_register_abilities(): void {
	$show_in_rest = '1' === (string) get_option( 'joos_abilities_probe_show_in_rest', '1' );

	$started    = hrtime( true );
	$registered = 0;
	$nulls      = 0;
	$names      = array();

	for ( $index = 1; $index <= 30; $index++ ) {
		$name  = sprintf( 'joos/probe-%02d', $index );
		$args  = array(
			'label'               => 'JOOS probe ' . $index,
			'description'         => 'Throwaway ability ' . $index . ' for the JOOWP-80 measurement.',
			'category'            => 'joos-spike',
			'permission_callback' => 'joos_abilities_probe_permission',
			'execute_callback'    => 'joos_abilities_probe_execute',
		);
		if ( $show_in_rest ) {
			$args['meta'] = array(
				'show_in_rest' => true,
			);
		}

		$ability = wp_register_ability( $name, $args );
		$names[] = $name;
		if ( $ability instanceof WP_Ability ) {
			++$registered;
		} else {
			++$nulls;
		}
	}

	$GLOBALS['joos_abilities_probe_registration_ns'] = hrtime( true ) - $started;
	$GLOBALS['joos_abilities_probe_result']        = array(
		'php_version'         => PHP_VERSION,
		'php_sapi'            => PHP_SAPI,
		'wordpress_version'   => get_bloginfo( 'version' ),
		'show_in_rest'        => $show_in_rest,
		'wp_debug'            => defined( 'WP_DEBUG' ) && WP_DEBUG,
		'wp_debug_log'        => defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG,
		'category'            => $GLOBALS['joos_abilities_probe_category'] ?? null,
		'attempted'           => 30,
		'registered_non_null' => $registered,
		'null_returns'        => $nulls,
		'names'               => $names,
	);
}
add_action(
	'shutdown',
	static function (): void {
		if ( ! isset( $GLOBALS['joos_abilities_probe_result'] ) || ! is_array( $GLOBALS['joos_abilities_probe_result'] ) ) {
			return;
		}
		$report                   = $GLOBALS['joos_abilities_probe_result'];
		$report['registration_ns'] = $GLOBALS['joos_abilities_probe_registration_ns'] ?? null;
		$report['notices']         = $GLOBALS['joos_abilities_probe_notices'] ?? array();
		file_put_contents(
			WP_CONTENT_DIR . '/joos-abilities-probe-report.json',
			(string) wp_json_encode( $report, JSON_PRETTY_PRINT )
		);
	}
);
add_action( 'wp_abilities_api_init', 'joos_abilities_probe_register_abilities' );
