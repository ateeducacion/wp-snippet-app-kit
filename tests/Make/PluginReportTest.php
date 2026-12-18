<?php
/**
 * Plugin Check 2.2.0 verdicts (R-8.5).
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Tests\Make;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SnippetAppKit\Tests\Support\Process;
use SnippetAppKit\Tests\Support\TempDir;

/**
 * Run the script as wp-env does, with the exit status and just stdout.
 */
final class PluginReportTest extends TestCase {

	private const SCRIPT = __DIR__ . '/../../scripts/check-plugin-report.php';

	private const WARNING = '{"name":"example","status":"failed","duration":0,"message":"aviso","line":3,"rawStatus":"WARNING","filePath":"a.php","type":"static-analysis"}';

	/**
	 * A nonempty report from the Plugin Check CTRF reporter.
	 *
	 * @param string ...$tests Findings, one JSON object each.
	 * @return string The JSON report.
	 */
	private static function report( string ...$tests ): string {
		$count = count( $tests );
		return '{"reportFormat":"CTRF","specVersion":"1.0.0","generatedBy":"plugin-check","results":{"tool":{"name":"plugin-check"},"summary":{"tests":' . $count . ',"passed":0,"failed":' . $count . ',"skipped":0,"pending":0,"other":0,"start":1,"stop":2},"tests":[' . implode( ',', $tests ) . ']}}';
	}

	/**
	 * The success line, real findings and things that must never go green.
	 *
	 * @return array<string, array{string, int, string}> Report, verdict and command status.
	 */
	public static function reports(): array {
		$warning = self::report( self::WARNING );
		$error   = str_replace( 'WARNING', 'ERROR', $warning );
		$cases   = array(
			'success'           => array( "Success: Checks complete. No errors found.\n", 0, '0' ),
			'translated'        => array( "Success: Comprobación terminada.\r\n", 0, '0' ),
			'color'             => array( "\x1b[32mSuccess:\x1b[0m Checks complete.", 0, '0' ),
			'command failed'    => array( 'Success: done', 1, '12' ),
			'out of memory'     => array( 'Fatal error: Allowed memory size exhausted', 1, '255' ),
			'nonnumeric status' => array( 'Success: done', 1, 'x' ),
			'no status'         => array( 'Success: done', 1, '' ),
			'warning'           => array( $warning, 1, '0' ),
			'error'             => array( $error, 1, '0' ),
			'text'              => array( 'unexpected output', 2, '0' ),
			'success prefix'    => array( 'Success', 2, '0' ),
			'no message'        => array( "Success:  \n", 2, '0' ),
			'several lines'     => array( "Success: done\nERROR", 2, '0' ),
			'CR within line'    => array( "Success: done\rERROR", 2, '0' ),
			'line separator'    => array( "Success: done\u{2028}ERROR", 2, '0' ),
			'next line'         => array( "Success: done\u{0085}ERROR", 2, '0' ),
			'nonbreaking space' => array( "Success: \u{00a0}", 2, '0' ),
			'zero width space'  => array( "Success: \u{200b}", 2, '0' ),
			'empty'             => array( '', 2, '0' ),
			'whitespace'        => array( "  \t\n", 2, '0' ),
			'binary'            => array( "Success: done\0", 2, '0' ),
			'bad UTF-8'         => array( "Success: \xff", 2, '0' ),
			'truncated'         => array( '{"results":', 2, '0' ),
			'list'              => array( '[]', 2, '0' ),
			'scalar'            => array( 'true', 2, '0' ),
			'wrong format'      => array( '{}', 2, '0' ),
			'empty CTRF'        => array( self::report(), 2, '0' ),
			'bad row'           => array( self::report( 'false' ), 2, '0' ),
			'numeric object'    => array( str_replace( '[' . self::WARNING . ']', '{"0":' . self::WARNING . '}', $warning ), 2, '0' ),
		);
		foreach ( array(
			'"reportFormat":"CTRF"'        => '"reportFormat":"other"',
			'"generatedBy":"plugin-check"' => '"generatedBy":"other"',
			'"name":"plugin-check"'        => '"name":"other"',
			'"summary"'                    => '"missing"',
			'"tests":1'                    => '"tests":"1"',
			'"failed":1'                   => '"failed":0',
			'"passed":0'                   => '"passed":1',
			'"other":0'                    => '"other":false',
			'"skipped":0'                  => '"skipped":1',
			'"pending":0'                  => '"pending":1',
			'"start":1'                    => '"start":3',
			'"stop":2'                     => '"stop":1e999',
			'"filePath":"a.php"'           => '"missing":"a.php"',
			'"line":3'                     => '"line":"3"',
			'"message":"aviso"'            => '"message":null',
			'"status":"failed"'            => '"status":"passed"',
			'"rawStatus":"WARNING"'        => '"rawStatus":"NOTICE"',
		) as $from => $to ) {
			$cases[ $to ] = array( str_replace( $from, $to, $warning ), 2, '0' );
		}
		return $cases;
	}

	/**
	 * R-8.5: only the WP-CLI success line and a successful command pass.
	 *
	 * @param string $report Report.
	 * @param int    $expected   Expected exit code.
	 * @param string $status Exit status of the command.
	 */
	#[DataProvider( 'reports' )]
	public function test_report( string $report, int $expected, string $status ): void {
		$root = TempDir::project( array( 'report' => $report ) );
		$run  = Process::run( array( PHP_BINARY, self::SCRIPT, $status, 'report' ), $root );
		$this->assertSame( $expected, $run['code'], $run['stdout'] . $run['stderr'] );
		if ( 0 === $expected ) {
			// A consumer may have asked WP-CLI to omit warnings.
			$this->assertSame( "Plugin Check: el informe no contiene hallazgos.\n", $run['stdout'] );
		}
	}

	/**
	 * R-8.5: a missing, unreadable or non-regular file is a failed run.
	 */
	public function test_missing(): void {
		$root  = TempDir::project( array( 'report' => 'Success: done' ) );
		$files = array( 'missing', '.', '' );
		chmod( $root . '/report', 0000 );
		if ( ! is_readable( $root . '/report' ) ) {
			$files[] = 'report';
		}
		foreach ( $files as $file ) {
			$this->assertSame( 1, Process::run( array( PHP_BINARY, self::SCRIPT, '0', $file ), $root )['code'] );
		}
	}

	/**
	 * R-8.5: count findings of each severity and show them.
	 */
	public function test_counts(): void {
		$root = TempDir::project( array( 'report' => self::report( self::WARNING, str_replace( 'WARNING', 'ERROR', self::WARNING ) ) ) );
		$run  = Process::run( array( PHP_BINARY, self::SCRIPT, '0', 'report' ), $root );
		$this->assertSame( 1, $run['code'] );
		$this->assertSame( "WARNING | a.php:3 | aviso\nERROR | a.php:3 | aviso\nPlugin Check: 1 error(es) y 1 aviso(s).\n", $run['stdout'] );
	}
}
