<?php
/**
 * Loads WordPress for the WordPress suite, inside the tests-cli container of
 * wp-env, where the kit is wp-content/snippet-app-kit (ADR-0005).
 *
 * @package SnippetAppKit
 */

$snippet_app_root = dirname( __DIR__, 2 );
require $snippet_app_root . '/vendor/autoload.php';
require_once dirname( $snippet_app_root, 2 ) . '/wp-load.php';
