<?php
/**
 * Packs a project and prints the SHA-256 of each bundle (R-2.4.1).
 *
 * Usage: php pack.php <project>.
 *
 * @package SnippetAppKit
 */

$snippet_app_args = $argv ?? array();
require dirname( __DIR__, 3 ) . '/vendor/autoload.php';

$snippet_app_manifest    = json_decode( (string) file_get_contents( $snippet_app_args[1] . '/snippet-app.json' ), true, flags: JSON_THROW_ON_ERROR );
[ $snippet_app_bundles ] = SnippetAppKit\Build\Packer::pack( $snippet_app_args[1], is_array( $snippet_app_manifest ) ? $snippet_app_manifest : array() );
echo json_encode( array_map( static fn ( string $bundle ): string => hash( 'sha256', $bundle ), $snippet_app_bundles ) );
