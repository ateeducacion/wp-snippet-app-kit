<?php
/**
 * The PHPUnit bootstrap the apps share (R-9.3).
 *
 * An app is not a plugin: its source and its loose snippets are loaded at
 * muplugins_loaded, but not its bundles, which hold the same classes as the
 * source. PHPUnit runs from the app's root, as `make test` does, and the
 * snippet-app.json there says where each thing is. PHPUnit has loaded the
 * app's Composer autoloader, and the kit with it, before this file.
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

use SnippetAppKit\Manifest\Field;
use Yoast\WPTestUtils\WPIntegration;

( static function ( string $root ): void {
	require_once $root . '/vendor/yoast/wp-test-utils/src/WPIntegration/bootstrap-functions.php';
	$tests = WPIntegration\get_path_to_wp_test_dir();
	if ( false === $tests ) {
		fwrite( STDERR, "No se encuentran los tests de WordPress: defina WP_TESTS_DIR o WP_DEVELOP_DIR.\n" );
		exit( 1 );
	}
	require_once $tests . 'includes/functions.php';

	// `make check` has validated the manifest; Field fails if nobody did.
	$manifest = Field::object( array( 'snippet-app.json' => json_decode( (string) file_get_contents( $root . '/snippet-app.json' ), true ) ), 'snippet-app.json' );
	$source   = $root . '/' . Field::text( $manifest, 'source' ) . '/bootstrap.php';
	$bundles  = array_map( static fn ( array $bundle ): string => $root . '/' . Field::text( $bundle, 'output' ), Field::objects( $manifest, 'bundles' ) );
	$snippets = glob( $root . '/' . Field::text( Field::object( $manifest, 'snippets' ), 'dir' ) . '/*.php' );
	$snippets = array_diff( false === $snippets ? array() : $snippets, $bundles );

	tests_add_filter(
		'muplugins_loaded',
		static function () use ( $source, $snippets ): void {
			if ( is_readable( $source ) ) {
				require_once $source;
			}
			foreach ( $snippets as $snippet ) {
				require $snippet;
			}
		}
	);

	WPIntegration\bootstrap_it();
} )( (string) getcwd() );
