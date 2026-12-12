<?php
/**
 * Tests for scripts/coverage-gate.php (R-13.1.3, R-13.4.1).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Infra;

use PHPUnit\Framework\TestCase;
use SebastianBergmann\CodeCoverage\CodeCoverage;
use SebastianBergmann\CodeCoverage\Data\RawCodeCoverageData;
use SebastianBergmann\CodeCoverage\Filter;
use SebastianBergmann\CodeCoverage\Report\PHP as PhpReport;
use SnippetAppKit\Tests\Support\FakeCoverageDriver;
use SnippetAppKit\Tests\Support\Process;
use SnippetAppKit\Tests\Support\TempDir;

use function SnippetAppKit\Scripts\CoverageGate\evaluate;
use function SnippetAppKit\Scripts\CoverageGate\lacks_path_data;

require_once dirname( __DIR__, 2 ) . '/scripts/coverage-gate.php';

/**
 * The coverage gate passes only at the minimum of each metric, 100 % unless
 * --min lowers it, and never on a report that lacks data (ADR-0017).
 */
final class CoverageGateTest extends TestCase {

	/**
	 * Full counts for one file.
	 *
	 * @param int $covered Covered count for every metric.
	 * @param int $total   Total count for every metric.
	 * @return array<string, array{0: int, 1: int}> Counts by metric.
	 */
	private static function counts( int $covered, int $total ): array {
		return array_fill_keys( array( 'lines', 'methods', 'branches', 'paths' ), array( $covered, $total ) );
	}

	/**
	 * Every metric at 100 % passes.
	 */
	public function test_full_counts_pass(): void {
		$this->assertSame( array(), evaluate( array( 'src/A.php' => self::counts( 4, 4 ) ), array( 'src/A.php' ), array( 'lines', 'methods' ) ) );
	}

	/**
	 * One line short of 100 % fails and says which file and metric.
	 */
	public function test_one_missing_line_fails(): void {
		$counts                       = array( 'src/A.php' => self::counts( 4, 4 ) );
		$counts['src/A.php']['lines'] = array( 999, 1000 );
		$this->assertSame( array( 'src/A.php: lines 999/1000' ), evaluate( $counts, array( 'src/A.php' ), array( 'lines', 'methods' ) ) );
	}

	/**
	 * R-13.4.1: a total one unit below its minimum fails, with the total and
	 * the files that miss it; at the minimum it passes; a minimum of 0 only
	 * reports.
	 */
	public function test_minimums(): void {
		$counts                       = array(
			'src/A.php' => self::counts( 4, 4 ),
			'src/B.php' => self::counts( 4, 4 ),
		);
		$counts['src/A.php']['lines'] = array( 47, 50 );
		$counts['src/B.php']['lines'] = array( 50, 50 );
		$this->assertSame(
			array( 'lines: 97/100, por debajo del mínimo del 98 %', 'src/A.php: lines 47/50' ),
			evaluate( $counts, array( 'src/A.php', 'src/B.php' ), array( 'lines', 'methods' ), array( 'lines' => 98 ) )
		);
		$counts['src/A.php']['lines'] = array( 48, 50 );
		$this->assertSame( array(), evaluate( $counts, array( 'src/A.php', 'src/B.php' ), array( 'lines', 'methods' ), array( 'lines' => 98 ) ) );
		$this->assertSame( array( 'src/A.php: lines 48/50' ), evaluate( $counts, array( 'src/A.php', 'src/B.php' ), array( 'lines' ), array( 'lines' => 100 ) ) );
		$this->assertSame( array(), evaluate( $counts, array( 'src/A.php', 'src/B.php' ), array( 'lines' ), array( 'lines' => 0 ) ) );
		$this->assertSame( array( 'src/A.php: lines 48/50' ), evaluate( $counts, array( 'src/A.php', 'src/B.php' ), array( 'lines' ) ), 'a metric without a minimum is at 100 %' );
	}

	/**
	 * R-13.4.1, end to end: the script fails one line below the minimum,
	 * passes at it and names what is missing, and rejects a bad minimum.
	 */
	public function test_script_minimums(): void {
		$root = TempDir::create();
		$body = '';
		for ( $i = 0; $i < 99; $i++ ) {
			$body .= "\t\$a = {$i};\n";
		}
		$file = $root . '/src/Small.php';
		TempDir::write( $file, "<?php\nfunction small() {\n{$body}\treturn 1;\n}\n" );
		$lines = array();
		for ( $line = 3; $line <= 102; $line++ ) {
			$lines[ $line ] = $line <= 4 ? -1 : 1;
		}
		$report = self::report( $root, $file, $lines );
		$result = Process::run( array( PHP_BINARY, self::script(), $report, '--root=' . $root, '--metrics=lines', '--min=lines:99' ) );
		$this->assertSame( 1, $result['code'] );
		$this->assertSame( "lines: 98/100, por debajo del mínimo del 99 %\nsrc/Small.php: lines 98/100\n", $result['stderr'] );
		$result = Process::run( array( PHP_BINARY, self::script(), $report, '--root=' . $root, '--metrics=lines', '--min=lines:98' ) );
		$this->assertSame( 0, $result['code'], $result['stderr'] );
		$this->assertSame( "sin cubrir: src/Small.php: lines 98/100\nCobertura por encima del mínimo (lines 98/100, mínimos lines 98 %) en src: 1 ficheros.\n", $result['stdout'] );
		foreach ( array( '--min=lines:101', '--min=lines', '--min=paths:0', '--min=lines:9x' ) as $bad ) {
			$result = Process::run( array( PHP_BINARY, self::script(), $report, '--root=' . $root, '--metrics=lines', $bad ) );
			$this->assertSame( 2, $result['code'], $bad );
		}
	}

	/**
	 * A metric that was not requested is not checked.
	 */
	public function test_unrequested_metric_is_ignored(): void {
		$counts                       = array( 'src/A.php' => self::counts( 4, 4 ) );
		$counts['src/A.php']['paths'] = array( 1, 2 );
		$this->assertSame( array(), evaluate( $counts, array( 'src/A.php' ), array( 'lines' ) ) );
		$this->assertSame( array( 'src/A.php: paths 1/2' ), evaluate( $counts, array( 'src/A.php' ), array( 'paths' ) ) );
	}

	/**
	 * A source file missing from the report fails, even if the rest is covered.
	 */
	public function test_file_missing_from_report_fails(): void {
		$this->assertSame(
			array( 'src/B.php: no está en el informe de cobertura' ),
			evaluate( array( 'src/A.php' => self::counts( 1, 1 ) ), array( 'src/A.php', 'src/B.php' ), array( 'lines' ) )
		);
	}

	/**
	 * Problems come sorted by path, whatever the report order.
	 */
	public function test_problems_are_sorted_by_path(): void {
		$problems = evaluate(
			array(
				'src/B.php' => self::counts( 0, 1 ),
				'src/A.php' => self::counts( 0, 1 ),
			),
			array(),
			array( 'lines' )
		);
		$this->assertSame( array( 'src/A.php: lines 0/1', 'src/B.php: lines 0/1' ), $problems );
	}

	/**
	 * Asking for paths on a report without path data is detected.
	 */
	public function test_report_without_path_data_is_detected(): void {
		$no_paths                          = array( 'src/A.php' => self::counts( 3, 3 ) );
		$no_paths['src/A.php']['paths']    = array( 0, 0 );
		$no_paths['src/A.php']['branches'] = array( 0, 0 );
		$this->assertTrue( lacks_path_data( $no_paths, array( 'branches' ) ) );
		$this->assertTrue( lacks_path_data( $no_paths, array( 'lines', 'paths' ) ) );
		$this->assertFalse( lacks_path_data( $no_paths, array( 'lines', 'methods' ) ) );
		$this->assertFalse( lacks_path_data( array( 'src/A.php' => self::counts( 2, 3 ) ), array( 'paths' ) ) );
		$this->assertFalse( lacks_path_data( array( 'src/A.php' => self::counts( 0, 0 ) ), array( 'paths' ) ) );
		$top_level                         = array( 'src/A.php' => self::counts( 2, 2 ) );
		$top_level['src/A.php']['methods'] = array( 0, 0 );
		$top_level['src/A.php']['paths']   = array( 0, 0 );
		$this->assertFalse( lacks_path_data( $top_level, array( 'paths' ) ) );
	}

	/**
	 * End to end: a real .cov at 999 of 1000 lines makes the script exit 1, and at 1000 of 1000, 0.
	 */
	public function test_script_on_real_reports(): void {
		$root = TempDir::create();
		$body = '';
		for ( $i = 0; $i < 1000; $i++ ) {
			$body .= "\t\$a = {$i};\n";
		}
		$file = $root . '/src/Big.php';
		TempDir::write( $file, "<?php\nfunction big() {\n{$body}\treturn 1;\n}\n" );

		$lines = array();
		for ( $line = 3; $line <= 1003; $line++ ) {
			$lines[ $line ] = 1;
		}
		$full   = self::report( $root, $file, $lines );
		$result = Process::run( array( PHP_BINARY, self::script(), $full, '--root=' . $root ) );
		$this->assertSame( 0, $result['code'], $result['stderr'] );
		$this->assertStringContainsString( 'Cobertura al 100 %', $result['stdout'] );

		$lines[500] = -1;
		$partial    = self::report( $root, $file, $lines );
		$result     = Process::run( array( PHP_BINARY, self::script(), $partial, '--root=' . $root ) );
		$this->assertSame( 1, $result['code'] );
		$this->assertStringContainsString( 'src/Big.php: lines 1000/1001', $result['stderr'] );

		$result = Process::run( array( PHP_BINARY, self::script(), $full, '--root=' . $root, '--metrics=paths' ) );
		$this->assertSame( 2, $result['code'] );
		$this->assertStringContainsString( 'no tiene ramas ni caminos', $result['stderr'] );
	}

	/**
	 * A branch of a named method that no test took fails the gate: what a
	 * closure used to hide from it (R-13.1.2, ADR-0016).
	 */
	public function test_script_fails_on_uncovered_branch_of_a_method(): void {
		$root = TempDir::create();
		$file = $root . '/src/A.php';
		TempDir::write( $file, "<?php\nnamespace Ns;\nfinal class A {\n\tpublic function b( int \$x ): int {\n\t\treturn \$x > 0 ? 1 : 0;\n\t}\n}\n" );
		$report = self::path_report(
			$root,
			$file,
			array( 5 => 1 ),
			array(
				'Ns\\A->b' => array(
					'branches' => array(
						array(
							'op_start'   => 0,
							'op_end'     => 3,
							'line_start' => 5,
							'line_end'   => 5,
							'hit'        => 1,
							'out'        => array( 4, 8 ),
							'out_hit'    => array( 1, 0 ),
						),
						array(
							'op_start'   => 4,
							'op_end'     => 7,
							'line_start' => 5,
							'line_end'   => 5,
							'hit'        => 0,
							'out'        => array( 9 ),
							'out_hit'    => array( 0 ),
						),
					),
					'paths'    => array(
						array(
							'path' => array( 0, 4 ),
							'hit'  => 1,
						),
						array(
							'path' => array( 0, 8 ),
							'hit'  => 0,
						),
					),
				),
			)
		);
		$result = Process::run( array( PHP_BINARY, self::script(), $report, '--root=' . $root, '--metrics=branches,paths' ) );
		$this->assertSame( 1, $result['code'], $result['stderr'] );
		$this->assertStringContainsString( 'src/A.php: branches 1/2', $result['stderr'] );
		$this->assertStringContainsString( 'src/A.php: paths 1/2', $result['stderr'] );
		$this->assertStringContainsString( 'Cobertura incompleta (branches 1/2, paths 1/2)', $result['stdout'] );
	}

	/**
	 * --except leaves a file out of the report and of the files expected,
	 * and says so; a file named as --except is not a directory prefix.
	 */
	public function test_script_except(): void {
		$root = TempDir::create();
		TempDir::write( $root . '/src/A.php', "<?php\nfunction a() {\n\treturn 1;\n}\n" );
		TempDir::write( $root . '/src/B.php', "<?php\nfunction b() {\n\treturn 2;\n}\n" );
		TempDir::write( $root . '/src/B.php.d/C.php', "<?php\nfunction c() {\n\treturn 3;\n}\n" );
		$report = self::report( $root, $root . '/src/A.php', array( 3 => 1 ) );
		$result = Process::run( array( PHP_BINARY, self::script(), $report, '--root=' . $root, '--except=src/B.php' ) );
		$this->assertSame( 1, $result['code'] );
		$this->assertSame( "src/B.php.d/C.php: no está en el informe de cobertura\n", $result['stderr'] );
		$result = Process::run( array( PHP_BINARY, self::script(), $report, '--root=' . $root, '--except=src/B.php,src/B.php.d' ) );
		$this->assertSame( 0, $result['code'], $result['stderr'] );
		$this->assertSame( "Cobertura al 100 % (lines 1/1, methods 1/1) en src, salvo src/B.php, src/B.php.d: 1 ficheros.\n", $result['stdout'] );
	}

	/**
	 * A file of src/ that the report does not include makes the script exit 1.
	 */
	public function test_script_fails_on_unreported_file(): void {
		$root = TempDir::create();
		TempDir::write( $root . '/src/A.php', "<?php\nfunction a() {\n\treturn 1;\n}\n" );
		TempDir::write( $root . '/src/B.php', "<?php\nfunction b() {\n\treturn 2;\n}\n" );
		$report = self::report( $root, $root . '/src/A.php', array( 3 => 1 ) );
		$result = Process::run( array( PHP_BINARY, self::script(), $report, '--root=' . $root ) );
		$this->assertSame( 1, $result['code'] );
		$this->assertStringContainsString( 'src/B.php: no está en el informe de cobertura', $result['stderr'] );
	}

	/**
	 * Bad arguments and files that are not reports are usage errors.
	 */
	public function test_script_usage_errors(): void {
		$root = TempDir::create();
		TempDir::write( $root . '/not-a-report.php', "<?php\nreturn 42;\n" );
		foreach ( array(
			array(),
			array( $root . '/missing.cov' ),
			array( $root . '/not-a-report.php', '--metrics=lines,bogus' ),
			array( $root . '/not-a-report.php', '--frobnicate' ),
			array( $root . '/not-a-report.php', $root . '/second.cov' ),
		) as $args ) {
			$result = Process::run( array_merge( array( PHP_BINARY, self::script() ), $args ) );
			$this->assertSame( 2, $result['code'], implode( ' ', $args ) );
		}
		$result = Process::run( array( PHP_BINARY, self::script(), $root . '/not-a-report.php', '--root=' . $root ) );
		$this->assertSame( 2, $result['code'] );
		$this->assertStringContainsString( 'no es un informe de php-code-coverage', $result['stderr'] );
	}

	/**
	 * Path of the gate script.
	 *
	 * @return string Absolute path.
	 */
	private static function script(): string {
		return dirname( __DIR__, 2 ) . '/scripts/coverage-gate.php';
	}

	/**
	 * Writes a .cov report for one file with the given raw line coverage, without a real driver.
	 *
	 * @param string          $root  Directory where the report is written.
	 * @param string          $file  Absolute path of the covered file.
	 * @param array<int, int> $lines Line => 1 (executed) or -1 (not executed).
	 * @return string Path of the written report.
	 */
	private static function report( string $root, string $file, array $lines ): string {
		$filter = new Filter();
		$filter->includeFile( $file );
		$coverage = new CodeCoverage( new FakeCoverageDriver(), $filter );
		$coverage->append( RawCodeCoverageData::fromXdebugWithoutPathCoverage( array( $file => $lines ) ), 'test' );
		$path = $root . '/coverage-' . md5( (string) json_encode( $lines ) ) . '.cov';
		( new PhpReport() )->process( $coverage, $path );
		return $path;
	}

	/**
	 * Writes a .cov report for one file with path data, as Xdebug gives it:
	 * lines, and branches and paths by function name.
	 *
	 * @param string                                                                                                                                                                                                                             $root      Directory where the report is written.
	 * @param string                                                                                                                                                                                                                             $file      Absolute path of the covered file.
	 * @param array<int, int>                                                                                                                                                                                                                    $lines     Line => 1 (executed) or -1 (not executed).
	 * @param array<string, array{branches: array<int, array{op_start: int, op_end: int, line_start: int, line_end: int, hit: int, out: array<int, int>, out_hit: array<int, int>}>, paths: array<int, array{path: array<int, int>, hit: int}>}> $functions Function coverage.
	 * @return string Path of the written report.
	 */
	private static function path_report( string $root, string $file, array $lines, array $functions ): string {
		$filter = new Filter();
		$filter->includeFile( $file );
		$coverage = new CodeCoverage( new FakeCoverageDriver(), $filter );
		$coverage->append(
			RawCodeCoverageData::fromXdebugWithPathCoverage(
				array(
					$file => array(
						'lines'     => $lines,
						'functions' => $functions,
					),
				)
			),
			'test'
		);
		$path = $root . '/coverage-paths-' . md5( (string) json_encode( array( $lines, $functions ) ) ) . '.cov';
		( new PhpReport() )->process( $coverage, $path );
		return $path;
	}
}
