<?php
/**
 * Syncs a directory under WordPress with only src/Dev/load.php: neither the
 * kit's autoload nor WP-CLI (R-6.1).
 *
 * Usage: php sync-in-wordpress.php <wp-load.php> <directory>
 *
 * @package SnippetAppKit
 */

$snippet_app_args = $argv ?? array();
require $snippet_app_args[1];
require dirname( __DIR__, 3 ) . '/src/Dev/load.php';

[ $snippet_app_lines ] = SnippetAppKit\Dev\Report::of( SnippetAppKit\Dev\Sync::run( new SnippetAppKit\Dev\CodeSnippets(), $snippet_app_args[2], 'kit-test' ) );
echo implode( "\n", $snippet_app_lines ), "\n";
echo class_exists( 'SnippetAppKit\Tests\Support\TempDir' ) || defined( 'WP_CLI' ) ? 'con autoload del kit o WP-CLI' : 'sin autoload del kit ni WP-CLI', "\n";
