<?php
/**
 * Named-mutant gate (R-13.2.2, R-13.2.3).
 *
 * Infection mutates operators; it does not know which lines carry a contract.
 * Each mutant here breaks one requirement on purpose and names the tests that
 * must catch it. The gate fails if any of them survives.
 *
 * Usage: php scripts/mutation.php
 *
 * Exit codes: 0 every mutant killed, 1 a mutant survived, 2 the gate cannot
 * run (bad definition, failing suites, a mutant that does not load, a test
 * list that runs nothing).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Scripts\Mutation;

/**
 * Files of src/ without logic to mutate, with the reason.
 */
const EXEMPT = array();

/**
 * Seconds a mutant's tests may run; a run that takes longer counts as killed.
 */
const TIMEOUT = 120;

/**
 * The named mutants.
 *
 * Each one is an exact replacement that occurs once in its file, is named
 * after the property it breaks, and lists the tests that must fail.
 *
 * @return list<array{name: string, breaks: string, file: string, from: string, to: string, tests: list<string>}> Mutants.
 */
function mutants(): array {
	return array(
		array(
			'name'   => 'líneas de los diagnósticos ordenadas como texto',
			'breaks' => 'R-2.5.3',
			'file'   => 'src/Manifest/Diagnostic.php',
			'from'   => "sprintf( '%020d', \$location )",
			'to'     => '(string) $location',
			'tests'  => array( 'SnippetAppKit\\Tests\\Unit\\Manifest\\DiagnosticTest::test_sort_by_path_then_line' ),
		),
	);
}

/**
 * Checks the definitions before anything runs.
 *
 * @param list<array{name: string, breaks: string, file: string, from: string, to: string, tests: list<string>}> $mutants   Mutants.
 * @param string                                                                                                 $root      Project root.
 * @param list<string>                                                                                           $src_files Relative paths of the PHP files of src/.
 * @param array<string, string>                                                                                  $exempt    Relative path => reason.
 * @return list<string> Problems, empty when the definitions are usable.
 */
function definition_problems( array $mutants, string $root, array $src_files, array $exempt ): array {
	$problems = array();
	$names    = array();
	foreach ( $mutants as $mutant ) {
		$problems                 = array_merge( $problems, mutant_problems( $mutant, $root, isset( $names[ $mutant['name'] ] ) ) );
		$names[ $mutant['name'] ] = true;
	}
	$covered = array_flip( array_column( $mutants, 'file' ) );
	foreach ( array_diff( $src_files, array_keys( $covered ), array_keys( $exempt ) ) as $file ) {
		$problems[] = "{$file}: no tiene ningún mutante con nombre ni está en EXEMPT";
	}
	foreach ( array_diff( array_keys( $exempt ), $src_files ) as $file ) {
		$problems[] = "{$file}: está en EXEMPT pero no existe";
	}
	return $problems;
}

/**
 * Checks one mutant.
 *
 * @param array{name: string, breaks: string, file: string, from: string, to: string, tests: list<string>} $mutant    Mutant.
 * @param string                                                                                           $root      Project root.
 * @param bool                                                                                             $repeated  Whether an earlier mutant has the same name.
 * @return list<string> Problems.
 */
function mutant_problems( array $mutant, string $root, bool $repeated ): array {
	$label    = "mutante «{$mutant['name']}»";
	$path     = $root . '/' . $mutant['file'];
	$count    = substr_count( is_file( $path ) ? (string) file_get_contents( $path ) : '', $mutant['from'] );
	$problems = $repeated ? array( "{$label}: nombre repetido" ) : array();
	if ( 1 !== $count ) {
		$problems[] = "{$label}: `from` aparece {$count} veces en {$mutant['file']}, y debe aparecer una";
	}
	if ( array() === $mutant['tests'] ) {
		$problems[] = "{$label}: no lista ningún test";
	}
	return $problems;
}

/**
 * Builds a PHPUnit --filter that matches exactly the given tests.
 *
 * @param list<string> $tests `Class::method` names.
 * @return string Regular expression.
 */
function filter_for( array $tests ): string {
	$quoted = array_map( static fn ( string $test ): string => preg_quote( $test, '/' ), $tests );
	return '/^(?:' . implode( '|', $quoted ) . ')(?: with data set .*)?$/';
}

/**
 * Reads the totals of a JUnit report.
 *
 * @param string $junit Path of the report.
 * @return array{tests: int, failed: int} Tests run and tests that failed or errored.
 */
function junit_totals( string $junit ): array {
	$xml = is_file( $junit ) ? simplexml_load_file( $junit ) : false;
	if ( false === $xml || ! isset( $xml->testsuite ) ) {
		return array(
			'tests'  => 0,
			'failed' => 0,
		);
	}
	$suite = $xml->testsuite->attributes();
	return array(
		'tests'  => (int) ( $suite['tests'] ?? 0 ),
		'failed' => (int) ( $suite['failures'] ?? 0 ) + (int) ( $suite['errors'] ?? 0 ),
	);
}

/**
 * Runs a command with a time limit.
 *
 * @param list<string> $command Program and arguments.
 * @param string       $cwd     Working directory.
 * @param int          $timeout Seconds.
 * @return bool False when the time limit was reached and the process was killed.
 */
function run_with_timeout( array $command, string $cwd, int $timeout ): bool {
	$pipes   = array();
	$process = proc_open(
		$command,
		array(
			1 => array( 'file', '/dev/null', 'w' ),
			2 => array( 'file', '/dev/null', 'w' ),
		),
		$pipes,
		$cwd
	);
	if ( ! is_resource( $process ) ) {
		return true;
	}
	$deadline = microtime( true ) + $timeout;
	while ( proc_get_status( $process )['running'] ) {
		if ( microtime( true ) > $deadline ) {
			proc_terminate( $process, 9 );
			proc_close( $process );
			return false;
		}
		usleep( 20000 );
	}
	proc_close( $process );
	return true;
}

/**
 * Runs tests and says what happened.
 *
 * @param list<string> $phpunit PHPUnit command.
 * @param string       $root    Project root.
 * @param list<string> $tests   Tests to run, or an empty list for all suites.
 * @param int          $timeout Seconds.
 * @return string One of passed, failed, timeout, empty.
 */
function run_tests( array $phpunit, string $root, array $tests, int $timeout ): string {
	$junit   = tempnam( sys_get_temp_dir(), 'snippet-app-mutation-' );
	$command = array_merge( $phpunit, array( '--log-junit', (string) $junit, '--do-not-cache-result' ) );
	if ( array() !== $tests ) {
		$command = array_merge( $command, array( '--filter', filter_for( $tests ) ) );
	}
	$finished = run_with_timeout( $command, $root, $timeout );
	$totals   = $finished ? junit_totals( (string) $junit ) : null;
	unlink( (string) $junit );
	if ( null === $totals ) {
		return 'timeout';
	}
	if ( 0 === $totals['tests'] ) {
		return 'empty';
	}
	return $totals['failed'] > 0 ? 'failed' : 'passed';
}

/**
 * Applies one mutant, runs its tests and restores the file.
 *
 * @param array{name: string, breaks: string, file: string, from: string, to: string, tests: list<string>} $mutant  Mutant.
 * @param string                                                                                           $root    Project root.
 * @param list<string>                                                                                     $phpunit PHPUnit command.
 * @param int                                                                                              $timeout Seconds.
 * @return string One of killed, survived, unloadable, empty.
 */
function try_mutant( array $mutant, string $root, array $phpunit, int $timeout ): string {
	$path     = $root . '/' . $mutant['file'];
	$original = (string) file_get_contents( $path );
	file_put_contents( $path, str_replace( $mutant['from'], $mutant['to'], $original ) );
	try {
		if ( ! lints( $path ) ) {
			return 'unloadable';
		}
		$result = run_tests( $phpunit, $root, $mutant['tests'], $timeout );
	} finally {
		file_put_contents( $path, $original );
	}
	$verdicts = array(
		'failed'  => 'killed',
		'timeout' => 'killed',
		'passed'  => 'survived',
	);
	return $verdicts[ $result ] ?? 'empty';
}

/**
 * Whether a file passes `php -l`.
 *
 * @param string $path File.
 * @return bool True when it parses.
 */
function lints( string $path ): bool {
	$output = array();
	$code   = 0;
	exec( escapeshellarg( PHP_BINARY ) . ' -l ' . escapeshellarg( $path ) . ' 2>&1', $output, $code );
	return 0 === $code;
}

/**
 * Lists the PHP files of src/, relative to the root.
 *
 * @param string $root Project root.
 * @return list<string> Sorted paths.
 */
function src_files( string $root ): array {
	$files = array();
	if ( is_dir( $root . '/src' ) ) {
		$iterator = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root . '/src', \FilesystemIterator::SKIP_DOTS ) );
		foreach ( $iterator as $file ) {
			if ( $file instanceof \SplFileInfo && 'php' === $file->getExtension() ) {
				$files[] = substr( $file->getPathname(), strlen( $root ) + 1 );
			}
		}
	}
	sort( $files, SORT_STRING );
	return $files;
}

/**
 * Checks everything that must hold before a mutant is applied.
 *
 * @param list<array{name: string, breaks: string, file: string, from: string, to: string, tests: list<string>}> $mutants Mutants.
 * @param array<string, string>                                                                                  $exempt  Relative path => reason.
 * @param string                                                                                                 $root    Project root.
 * @param list<string>                                                                                           $phpunit PHPUnit command.
 * @param int                                                                                                    $timeout Seconds per run.
 * @return list<string> Problems, empty when the gate can run.
 */
function preflight_problems( array $mutants, array $exempt, string $root, array $phpunit, int $timeout ): array {
	$problems = definition_problems( $mutants, $root, src_files( $root ), $exempt );
	if ( array() === $problems && 'passed' !== run_tests( $phpunit, $root, array(), $timeout ) ) {
		$problems[] = 'Las suites no pasan sin mutantes: arréglalas antes de medir nada.';
	}
	return $problems;
}

/**
 * Runs the gate.
 *
 * @param list<array{name: string, breaks: string, file: string, from: string, to: string, tests: list<string>}> $mutants Mutants.
 * @param array<string, string>                                                                                  $exempt  Relative path => reason.
 * @param string                                                                                                 $root    Project root.
 * @param list<string>                                                                                           $phpunit PHPUnit command.
 * @param int                                                                                                    $timeout Seconds per run.
 * @param resource                                                                                               $out     Stream for the results.
 * @param resource                                                                                               $err     Stream for the problems.
 * @return int Exit code.
 */
function run_gate( array $mutants, array $exempt, string $root, array $phpunit, int $timeout, $out = STDOUT, $err = STDERR ): int {
	$problems = preflight_problems( $mutants, $exempt, $root, $phpunit, $timeout );
	fwrite( $err, implode( '', array_map( static fn ( string $problem ): string => $problem . "\n", $problems ) ) );
	if ( array() !== $problems ) {
		return 2;
	}
	$why      = array(
		'unloadable' => 'deja un fichero que no carga',
		'empty'      => 'no ejecuta ningún test',
	);
	$survived = 0;
	foreach ( $mutants as $mutant ) {
		$verdict = try_mutant( $mutant, $root, $phpunit, $timeout );
		if ( isset( $why[ $verdict ] ) ) {
			fwrite( $err, "Mutante «{$mutant['name']}»: {$why[ $verdict ]}. Corrige su definición.\n" );
			return 2;
		}
		fwrite( $out, ( 'killed' === $verdict ? 'muerto     ' : 'SOBREVIVE  ' ) . "{$mutant['name']} ({$mutant['breaks']})\n" );
		$survived += 'survived' === $verdict ? 1 : 0;
	}
	fwrite( $out, count( $mutants ) - $survived . ' de ' . count( $mutants ) . " mutantes con nombre muertos.\n" );
	return 0 === $survived ? 0 : 1;
}

if ( isset( $argv ) && realpath( $argv[0] ) === __FILE__ ) {
	$kit_root = dirname( __DIR__ );
	exit( run_gate( mutants(), EXEMPT, $kit_root, array( PHP_BINARY, $kit_root . '/vendor/bin/phpunit' ), TIMEOUT ) );
}
