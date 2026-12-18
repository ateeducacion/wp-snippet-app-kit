<?php
/**
 * Judge stdout from wp plugin check --format=ctrf (R-8.5).
 *
 * Usage: php check-plugin-report.php <command status> <report>
 * Exit codes: 0 clean, 1 command/file failure or findings, 2 unknown report.
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Scripts\PluginCheck;

/**
 * Stop on the first failure to read or interpret the report.
 *
 * @param string $message Explanation.
 * @param int    $code    Exit code.
 */
function fail( string $message, int $code = 2 ): never {
	fwrite( STDERR, 'Plugin Check: ' . $message . "\n" );
	exit( $code );
}

/**
 * Preserve the JSON distinction between lists and objects with numeric keys.
 *
 * @param mixed $value A decoded field.
 * @return array<mixed> Its properties.
 */
function fields( mixed $value ): array {
	if ( ! $value instanceof \stdClass ) {
		fail( 'falta un objeto del informe CTRF.' );
	}
	return get_object_vars( $value );
}

/**
 * Plugin Check 2.2.0 reports every finding as a failed test.
 *
 * @param array<mixed> $summary Counters and timestamps in milliseconds.
 * @param int          $count   Number of findings.
 */
function check_summary( array $summary, int $count ): void {
	$expected = array(
		'tests'   => $count,
		'failed'  => $count,
		'passed'  => 0,
		'skipped' => 0,
		'pending' => 0,
		'other'   => 0,
	);
	foreach ( $expected as $counter => $number ) {
		if ( ( $summary[ $counter ] ?? null ) !== $number ) {
			fail( "el contador {$counter} no cuadra con los hallazgos." );
		}
	}
	foreach ( array( 'start', 'stop' ) as $stamp ) {
		$value = $summary[ $stamp ] ?? null;
		if ( ( ! is_int( $value ) && ! is_float( $value ) ) || ! is_finite( $value ) || $value < 0 ) {
			fail( "la marca {$stamp} del resumen no es válida." );
		}
	}
	if ( $summary['stop'] < $summary['start'] ) {
		fail( 'el final del informe precede al inicio.' );
	}
}

/**
 * Print a finding.
 *
 * @param array<mixed> $test One CTRF test.
 * @return 'ERROR'|'WARNING' Severity.
 */
function finding( array $test ): string {
	if ( 'failed' !== ( $test['status'] ?? null ) || ! is_string( $test['filePath'] ?? null ) || '' === trim( $test['filePath'] )
		|| ! is_int( $test['line'] ?? null ) || ! is_string( $test['message'] ?? null ) ) {
		fail( 'un hallazgo del CTRF no tiene la forma esperada.' );
	}
	$type = $test['rawStatus'] ?? null;
	if ( 'ERROR' !== $type && 'WARNING' !== $type ) {
		fail( 'un hallazgo tiene una severidad desconocida.' );
	}
	printf( "%s | %s:%d | %s\n", $type, $test['filePath'], $test['line'], $test['message'] );
	return $type;
}

/**
 * Validate the report and count both severities.
 *
 * @param string $text The CTRF document.
 */
function findings( string $text ): void {
	$data    = fields( json_decode( $text ) );
	$results = fields( $data['results'] ?? null );
	$tool    = fields( $results['tool'] ?? null );
	if ( 'CTRF' !== ( $data['reportFormat'] ?? null ) || 'plugin-check' !== ( $data['generatedBy'] ?? null ) || 'plugin-check' !== ( $tool['name'] ?? null ) ) {
		fail( 'el informe no es un CTRF de plugin-check.' );
	}
	$tests = $results['tests'] ?? null;
	if ( ! is_array( $tests ) || array() === $tests ) {
		fail( 'falta la lista de hallazgos del CTRF.' );
	}
	check_summary( fields( $results['summary'] ?? null ), count( $tests ) );
	$counts = array(
		'ERROR'   => 0,
		'WARNING' => 0,
	);
	foreach ( $tests as $test ) {
		++$counts[ finding( fields( $test ) ) ];
	}
	printf( "Plugin Check: %d error(es) y %d aviso(s).\n", $counts['ERROR'], $counts['WARNING'] );
}

$command_status = $argv[1] ?? '';
$report         = $argv[2] ?? '';
if ( 1 !== preg_match( '/^[0-9]+$/D', $command_status ) || 0 !== (int) $command_status ) {
	fail( "wp-env o WP-CLI fallaron (estado «{$command_status}»).", 1 );
}
$text = is_file( $report ) && is_readable( $report ) ? file_get_contents( $report ) : false;
if ( false === $text ) {
	fail( "no se puede leer el informe ({$report}).", 1 );
}
if ( str_contains( $text, "\0" ) || 1 !== preg_match( '//u', $text ) || '' === trim( $text ) ) {
	fail( 'el informe está vacío o no es texto UTF-8.' );
}
// Only the prefix of WP_CLI::success() is fixed. The message is translated.
$line = (string) preg_replace( '/\x1b\[[0-9;]*[mK]/', '', $text );
if ( 1 === preg_match( '/\ASuccess: [^\s\p{C}][^\p{C}\x{2028}\x{2029}]*(?:\r?\n)?\z/u', $line ) ) {
	echo "Plugin Check: el informe no contiene hallazgos.\n";
	exit( 0 );
}
findings( $text );
exit( 1 );
