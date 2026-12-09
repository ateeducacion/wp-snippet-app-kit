<?php
/**
 * Moves a coverage report to this checkout (R-13.1.3).
 *
 * The suite `wordpress` runs inside wp-env, where the kit is mounted at
 * /var/www/html/wp-content/snippet-app-kit, and php-code-coverage writes
 * absolute paths, as keys and inside the names that Xdebug gives closures
 * (`{closure:/path/File.php:12-14}`). phpcov merge joins reports by those
 * names, so the report of that suite has to use the ones of the other reports.
 * The report is a serialized object: each string is read by its length and
 * written again with the new one.
 *
 * Usage: php scripts/coverage-rebase.php <report.cov> <from> <to>
 *
 * Exit codes: 0 rewritten, 2 usage error (a missing report, or no path
 * under <from>).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Scripts\CoverageRebase;

/**
 * Rewrites <from> in every serialized string that is <from> or holds a path
 * under it.
 *
 * Between two strings a serialization holds only its own tokens, so the next
 * `s:<length>:"` is always the start of a string, and its bytes are skipped
 * by length, quotes and all.
 *
 * @param string $report The report.
 * @param string $from   The directory where it was measured.
 * @param string $to     The directory of this checkout.
 * @return string The report.
 */
function rebase( string $report, string $from, string $to ): string {
	$moved = '';
	$at    = 0;
	while ( 1 === preg_match( '/s:(\d+):"/', $report, $found, PREG_OFFSET_CAPTURE, $at ) ) {
		$body   = $found[0][1] + strlen( $found[0][0] );
		$text   = substr( $report, $body, (int) $found[1][0] );
		$text   = $from === $text ? $to : str_replace( $from . '/', $to . '/', $text );
		$moved .= substr( $report, $at, $found[0][1] - $at ) . serialize( $text ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- The report is PHP's serialization; this writes one string of it.
		$at     = $body + (int) $found[1][0] + 2;
	}
	return $moved . substr( $report, $at );
}

/**
 * Runs the script from the command line.
 *
 * @param list<string> $argv Command-line arguments, script name first.
 * @return int Exit code.
 */
function main( array $argv ): int {
	if ( 4 !== count( $argv ) || ! is_file( $argv[1] ) ) {
		fwrite( STDERR, "uso: php scripts/coverage-rebase.php <informe.cov> <desde> <hasta>\n" );
		return 2;
	}
	$report = (string) file_get_contents( $argv[1] );
	$moved  = rebase( $report, rtrim( $argv[2], '/' ), rtrim( $argv[3], '/' ) );
	if ( $moved === $report ) {
		fwrite( STDERR, "coverage-rebase: {$argv[1]} no tiene ninguna ruta bajo {$argv[2]}\n" );
		return 2;
	}
	file_put_contents( $argv[1], $moved );
	return 0;
}

if ( isset( $argv ) && realpath( $argv[0] ) === __FILE__ ) {
	exit( main( $argv ) );
}
