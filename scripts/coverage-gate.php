<?php
/**
 * Coverage gate (R-13.1.3): fails unless the files under the given
 * directories reach the minimum of each requested metric.
 *
 * Usage:
 *   php scripts/coverage-gate.php <report.cov> [--metrics=lines,methods]
 *       [--min=lines:98,methods:98] [--only=src]
 *       [--except=src/Dev/CodeSnippets.php] [--root=.]
 *
 * --min sets the minimum percentage of a metric, added over all the files;
 * a metric it does not name must be at 100 %, in every file. A minimum of 0
 * only reports the metric (ADR-0017).
 *
 * --except leaves out files or directories under --only, for a report of one
 * suite that is not meant to cover them (ADR-0008).
 *
 * Metrics: lines, methods, branches, paths. Branches and paths need a report
 * produced with Xdebug and --path-coverage; a report without path data is a
 * usage error, never a pass.
 *
 * Exit codes: 0 all covered, 1 something is not covered, 2 usage error.
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Scripts\CoverageGate;

use SebastianBergmann\CodeCoverage\CodeCoverage;
use SebastianBergmann\CodeCoverage\Node\File;

const METRICS = array( 'lines', 'methods', 'branches', 'paths' );

/**
 * Decides whether the counts reach the minimum of every metric.
 *
 * A metric below its minimum is one problem for each file that misses some of
 * it, and, when the minimum is under 100 %, one for the total too.
 *
 * @param array<string, array<string, array{0: int, 1: int}>> $counts   Per relative path, per metric: [covered, total].
 * @param list<string>                                        $expected Relative paths that must appear in the report.
 * @param list<string>                                        $metrics  Metrics to check.
 * @param array<string, int>                                  $minimums Minimum percentage by metric; 100 when missing.
 * @return list<string> One message per problem, empty when the gate passes.
 */
function evaluate( array $counts, array $expected, array $metrics, array $minimums = array() ): array {
	$problems = array();
	foreach ( $expected as $path ) {
		if ( ! isset( $counts[ $path ] ) ) {
			$problems[] = "{$path}: no está en el informe de cobertura";
		}
	}
	ksort( $counts, SORT_STRING );
	foreach ( $metrics as $metric ) {
		$minimum             = $minimums[ $metric ] ?? 100;
		[ $covered, $total ] = total( $counts, $metric );
		if ( $covered * 100 >= $minimum * $total ) {
			continue;
		}
		if ( $minimum < 100 ) {
			$problems[] = "{$metric}: {$covered}/{$total}, por debajo del mínimo del {$minimum} %";
		}
		$problems = array_merge( $problems, missed( $counts, $metric ) );
	}
	return $problems;
}

/**
 * The files that miss some of a metric.
 *
 * @param array<string, array<string, array{0: int, 1: int}>> $counts Per-file counts, sorted by path.
 * @param string                                              $metric The metric.
 * @return list<string> `path: metric covered/total` for each.
 */
function missed( array $counts, string $metric ): array {
	$missed = array();
	foreach ( $counts as $path => $by_metric ) {
		[ $covered, $total ] = $by_metric[ $metric ];
		if ( $covered !== $total ) {
			$missed[] = "{$path}: {$metric} {$covered}/{$total}";
		}
	}
	return $missed;
}

/**
 * Covered and total count of a metric, added over the report's files.
 *
 * @param array<string, array<string, array{0: int, 1: int}>> $counts Per-file counts.
 * @param string                                              $metric The metric.
 * @return array{0: int, 1: int} Covered and total.
 */
function total( array $counts, string $metric ): array {
	$covered = 0;
	$total   = 0;
	foreach ( $counts as $by_metric ) {
		$covered += $by_metric[ $metric ][0];
		$total   += $by_metric[ $metric ][1];
	}
	return array( $covered, $total );
}

/**
 * Covered and total count of each metric, added over the report's files.
 *
 * @param array<string, array<string, array{0: int, 1: int}>> $counts  Per-file counts.
 * @param list<string>                                        $metrics Metrics to add.
 * @return string `lines 10/10, methods 2/2`, in the order of the metrics.
 */
function totals( array $counts, array $metrics ): string {
	$parts = array();
	foreach ( $metrics as $metric ) {
		[ $covered, $total ] = total( $counts, $metric );
		$parts[]             = $metric . ' ' . $covered . '/' . $total;
	}
	return implode( ', ', $parts );
}

/**
 * Reads per-file counts from a php-code-coverage report.
 *
 * A file outside the root is not this checkout's, even if its path has the
 * same length: it does not count.
 *
 * @param CodeCoverage $coverage The loaded report.
 * @param string       $root     Absolute project root, without trailing slash.
 * @param list<string> $only     Relative directories to keep.
 * @param list<string> $except   Relative files or directories to leave out.
 * @return array<string, array<string, array{0: int, 1: int}>> Per relative path, per metric: [covered, total].
 */
function counts( CodeCoverage $coverage, string $root, array $only, array $except = array() ): array {
	$counts = array();
	foreach ( $coverage->getReport() as $node ) {
		if ( ! $node instanceof File || ! str_starts_with( $node->pathAsString(), $root . '/' ) ) {
			continue;
		}
		$path = substr( $node->pathAsString(), strlen( $root ) + 1 );
		if ( ! in_dirs( $path, $only ) || in_dirs( $path, $except ) ) {
			continue;
		}
		$counts[ $path ] = array(
			'lines'    => array( $node->numberOfExecutedLines(), $node->numberOfExecutableLines() ),
			'methods'  => array( $node->numberOfTestedFunctionsAndMethods(), $node->numberOfFunctionsAndMethods() ),
			'branches' => array( $node->numberOfExecutedBranches(), $node->numberOfExecutableBranches() ),
			'paths'    => array( $node->numberOfExecutedPaths(), $node->numberOfExecutablePaths() ),
		);
	}
	return $counts;
}

/**
 * Whether a relative path is one of the entries or lies under one.
 *
 * @param string       $path Relative path with forward slashes.
 * @param list<string> $dirs Relative directories or files.
 * @return bool True when it does.
 */
function in_dirs( string $path, array $dirs ): bool {
	foreach ( $dirs as $dir ) {
		if ( $path === $dir || str_starts_with( $path, rtrim( $dir, '/' ) . '/' ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Lists the PHP files under the directories, relative to the root.
 *
 * @param string       $root Absolute project root.
 * @param list<string> $dirs Relative directories; missing ones count as empty.
 * @return list<string> Sorted relative paths.
 */
function php_files( string $root, array $dirs ): array {
	$files = array();
	foreach ( $dirs as $dir ) {
		$base = $root . '/' . rtrim( $dir, '/' );
		if ( ! is_dir( $base ) ) {
			continue;
		}
		$iterator = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $base, \FilesystemIterator::SKIP_DOTS ) );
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
 * Whether a path-metric check would pass only because the report has no path data.
 *
 * @param array<string, array<string, array{0: int, 1: int}>> $counts  Per-file counts.
 * @param list<string>                                        $metrics Requested metrics.
 * @return bool True when branches or paths were requested and the report lacks them:
 *              a file with functions or methods and no paths. A file with only
 *              top-level code has no paths in any report.
 */
function lacks_path_data( array $counts, array $metrics ): bool {
	if ( array() === array_intersect( $metrics, array( 'branches', 'paths' ) ) ) {
		return false;
	}
	foreach ( $counts as $by_metric ) {
		if ( $by_metric['methods'][1] > 0 && 0 === $by_metric['paths'][1] ) {
			return true;
		}
	}
	return false;
}

/**
 * Parses the command line.
 *
 * @param list<string> $argv Command-line arguments, script name first.
 * @return array{report: string, metrics: list<string>, minimums: array<string, int>, only: list<string>, except: list<string>, root: string}|null Options, or null on a usage error.
 */
function parse_args( array $argv ): ?array {
	$options = array(
		'metrics' => 'lines,methods',
		'min'     => '',
		'only'    => 'src',
		'except'  => '',
		'root'    => (string) getcwd(),
	);
	$reports = array();
	foreach ( array_slice( $argv, 1 ) as $arg ) {
		if ( 1 === preg_match( '/^--(metrics|min|only|except|root)=(.*)$/', $arg, $m ) ) {
			$options[ $m[1] ] = $m[2];
			continue;
		}
		$reports[] = $arg;
	}
	$metrics  = explode( ',', $options['metrics'] );
	$minimums = parse_minimums( $options['min'] );
	$root     = rtrim( (string) realpath( $options['root'] ), '/' );
	if ( 1 !== count( $reports ) || ! is_file( $reports[0] ) || array() !== array_diff( $metrics, METRICS ) || null === $minimums || array() !== array_diff( array_keys( $minimums ), $metrics ) || '' === $root ) {
		return null;
	}
	return array(
		'report'   => $reports[0],
		'metrics'  => $metrics,
		'minimums' => $minimums,
		'only'     => explode( ',', $options['only'] ),
		'except'   => array_values( array_filter( explode( ',', $options['except'] ) ) ),
		'root'     => $root,
	);
}

/**
 * Parses `lines:98,branches:95`.
 *
 * @param string $text The value of --min, maybe empty.
 * @return array<string, int>|null Minimum by metric, or null if a part is not `metric:0..100`.
 */
function parse_minimums( string $text ): ?array {
	$minimums = array();
	foreach ( array_filter( explode( ',', $text ) ) as $part ) {
		if ( 1 !== preg_match( '/^(\w+):(\d{1,3})$/', $part, $m ) || (int) $m[2] > 100 ) {
			return null;
		}
		$minimums[ $m[1] ] = (int) $m[2];
	}
	return $minimums;
}

/**
 * Prints the problems, what is missing above the minimums, and the verdict.
 *
 * @param list<string>                                                                                                                       $problems What evaluate() said.
 * @param array<string, array<string, array{0: int, 1: int}>>                                                                                $counts   Per-file counts.
 * @param array{report: string, metrics: list<string>, minimums: array<string, int>, only: list<string>, except: list<string>, root: string} $args     The options.
 */
function report( array $problems, array $counts, array $args ): void {
	foreach ( $problems as $problem ) {
		fwrite( STDERR, $problem . "\n" );
	}
	// Below 100 % but above the minimum, what is missing is still said.
	$missing = array() === $problems ? array_merge( ...array_map( static fn ( string $metric ): array => missed( $counts, $metric ), $args['metrics'] ) ) : array();
	foreach ( $missing as $line ) {
		fwrite( STDOUT, 'sin cubrir: ' . $line . "\n" );
	}
	$verdict = match ( true ) {
		array() !== $problems => 'Cobertura incompleta',
		array() !== $missing => 'Cobertura por encima del mínimo',
		default => 'Cobertura al 100 %',
	};
	$except = array() === $args['except'] ? '' : ', salvo ' . implode( ', ', $args['except'] );
	$floor  = array() === $args['minimums'] ? '' : ', mínimos ' . implode( ', ', array_map( static fn ( string $metric, int $min ): string => "{$metric} {$min} %", array_keys( $args['minimums'] ), $args['minimums'] ) );
	fwrite( STDOUT, $verdict . ' (' . totals( $counts, $args['metrics'] ) . $floor . ') en ' . implode( ', ', $args['only'] ) . $except . ': ' . count( $counts ) . " ficheros.\n" );
}

/**
 * Runs the gate from the command line.
 *
 * @param list<string> $argv Command-line arguments, script name first.
 * @return int Exit code.
 */
function main( array $argv ): int {
	$args = parse_args( $argv );
	if ( null === $args ) {
		fwrite( STDERR, "uso: php scripts/coverage-gate.php <informe.cov> [--metrics=lines,methods,branches,paths] [--min=lines:98] [--only=src] [--except=fichero] [--root=.]\n" );
		return 2;
	}
	$coverage = require $args['report'];
	if ( ! $coverage instanceof CodeCoverage ) {
		fwrite( STDERR, "coverage-gate: {$args['report']} no es un informe de php-code-coverage\n" );
		return 2;
	}
	$counts = counts( $coverage, $args['root'], $args['only'], $args['except'] );
	if ( lacks_path_data( $counts, $args['metrics'] ) ) {
		fwrite( STDERR, "coverage-gate: {$args['report']} no tiene ramas ni caminos; genéralo con Xdebug y --path-coverage\n" );
		return 2;
	}
	$expected = array_values( array_filter( php_files( $args['root'], $args['only'] ), static fn ( string $file ): bool => ! in_dirs( $file, $args['except'] ) ) );
	$problems = evaluate( $counts, $expected, $args['metrics'], $args['minimums'] );
	report( $problems, $counts, $args );
	return array() === $problems ? 0 : 1;
}

if ( isset( $argv ) && realpath( $argv[0] ) === __FILE__ ) {
	require_once dirname( __DIR__ ) . '/vendor/autoload.php';
	exit( main( $argv ) );
}
