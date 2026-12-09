<?php
/**
 * Evaluates a bundle twice in one process, as Code Snippets does when an
 * active snippet is saved again (R-4.4.2).
 *
 * Usage: php evaluate-twice.php <bundle>. Prints, as JSON, every error or
 * notice PHP raised, what the first evaluation declared and what the second
 * one did.
 *
 * @package SnippetAppKit
 */

define( 'ABSPATH', '/' );

$snippet_app_errors = array();
set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- The test collects what PHP raises.
	static function ( int $level, string $message ) use ( &$snippet_app_errors ): bool {
		$snippet_app_errors[] = $level . ': ' . $message;
		return true;
	}
);

/**
 * Everything user code has declared so far.
 *
 * @return list<string> Classes, interfaces, traits and functions.
 */
function snippet_app_declared(): array {
	return array_merge( get_declared_classes(), get_declared_interfaces(), get_declared_traits(), get_defined_functions()['user'] );
}

$snippet_app_args = $argv ?? array();
$snippet_app_code = (string) file_get_contents( $snippet_app_args[1] );
$snippet_app_none = snippet_app_declared();
eval( '?>' . $snippet_app_code ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- Code Snippets evaluates the bundle; so does this test.
$snippet_app_first = snippet_app_declared();
eval( '?>' . $snippet_app_code ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- The second evaluation is what is tested.

echo json_encode(
	array(
		'errors'   => $snippet_app_errors,
		'first'    => array_values( array_diff( $snippet_app_first, $snippet_app_none ) ),
		'declared' => array_values( array_diff( snippet_app_declared(), $snippet_app_first ) ),
	)
);
