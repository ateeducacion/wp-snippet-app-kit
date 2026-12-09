<?php
/**
 * Runs a copy of the Code Snippets validator on a bundle (R-4.4.1).
 *
 * Usage: php validate-snippet.php <validator.inc> <class> <bundle> <declared>.
 * With <declared> = 1 the bundle is evaluated first, as when an active
 * snippet is saved again. Prints the validator's result as JSON: false when
 * it accepts the code.
 *
 * @package SnippetAppKit
 */

$snippet_app_args = $argv ?? array();
$snippet_app_code = (string) file_get_contents( $snippet_app_args[3] );
require dirname( __DIR__, 2 ) . '/fixtures/code-snippets/i18n.inc';
require $snippet_app_args[1];

if ( '1' === $snippet_app_args[4] ) {
	define( 'ABSPATH', '/' );
	eval( '?>' . $snippet_app_code ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- Code Snippets evaluates the bundle; so does this test.
}
$snippet_app_validator = new $snippet_app_args[2]( (string) preg_replace( '/^<\?php\s*/', '', $snippet_app_code ) );
echo json_encode( method_exists( $snippet_app_validator, 'validate' ) ? $snippet_app_validator->validate() : 'no validate()' );
