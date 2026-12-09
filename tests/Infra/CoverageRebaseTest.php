<?php
/**
 * Tests for scripts/coverage-rebase.php (R-13.1.3).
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

use function SnippetAppKit\Scripts\CoverageRebase\rebase;

require_once __DIR__ . '/../../scripts/coverage-rebase.php';

/**
 * The report of the suite `wordpress` names the files where wp-env mounts the
 * kit; once moved, the gate reads it in this checkout.
 */
final class CoverageRebaseTest extends TestCase {

	/**
	 * <from> changes where it is the string or a directory of a path, also
	 * inside the name of a closure; each string gets its new length, and a
	 * string with quotes and `s:1:"` inside is read whole.
	 */
	public function test_rebase(): void {
		$strings = array(
			'/w/kit'                             => '/checkout/kit',
			'/w/kit/src/A.php'                   => '/checkout/kit/src/A.php',
			'Ns\\{closure:/w/kit/src/A.php:3-5}' => 'Ns\\{closure:/checkout/kit/src/A.php:3-5}',
			'/w/kit-other/src/A.php'             => '/w/kit-other/src/A.php',
			'test with data set "s:6:"/w/kit";"' => 'test with data set "s:6:"/w/kit";"',
			'é /w/kit/src/Ñ.php'                 => 'é /checkout/kit/src/Ñ.php',
		);
		$data    = array(
			'files' => array_keys( $strings ),
			'n'     => 3,
		);
		$report  = serialize( $data ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- A report is PHP's serialization.
		$this->assertSame(
			array(
				'files' => array_values( $strings ),
				'n'     => 3,
			),
			unserialize( rebase( $report, '/w/kit', '/checkout/kit' ) ) // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- The string was serialized above.
		);
	}

	/**
	 * End to end: the gate does not find the file of a report measured
	 * elsewhere, and finds it once the report is moved.
	 */
	public function test_script(): void {
		$there  = TempDir::create();
		$here   = TempDir::create();
		$source = "<?php\nfunction a() {\n\treturn 1;\n}\n";
		TempDir::write( $there . '/src/A.php', $source );
		TempDir::write( $here . '/src/A.php', $source );
		$filter = new Filter();
		$filter->includeFile( $there . '/src/A.php' );
		$coverage = new CodeCoverage( new FakeCoverageDriver(), $filter );
		$coverage->append( RawCodeCoverageData::fromXdebugWithoutPathCoverage( array( $there . '/src/A.php' => array( 3 => 1 ) ) ), 'test' );
		$report = $here . '/wordpress.cov';
		( new PhpReport() )->process( $coverage, $report );

		$gate = array( PHP_BINARY, dirname( __DIR__, 2 ) . '/scripts/coverage-gate.php', $report, '--root=' . $here );
		$this->assertStringContainsString( 'src/A.php: no está en el informe de cobertura', Process::run( $gate )['stderr'] );
		$this->assertSame( 0, Process::run( array( PHP_BINARY, self::script(), $report, $there . '/', $here ) )['code'] );
		$result = Process::run( $gate );
		$this->assertSame( 0, $result['code'], $result['stderr'] );

		$again = Process::run( array( PHP_BINARY, self::script(), $report, $there, $here ) );
		$this->assertSame( 2, $again['code'] );
		$this->assertStringContainsString( 'no tiene ninguna ruta bajo', $again['stderr'] );
		$this->assertSame( 2, Process::run( array( PHP_BINARY, self::script(), $here . '/missing.cov', $there, $here ) )['code'] );
		$this->assertSame( 2, Process::run( array( PHP_BINARY, self::script(), $report ) )['code'] );
	}

	/**
	 * Path of the script.
	 *
	 * @return string Absolute path.
	 */
	private static function script(): string {
		return dirname( __DIR__, 2 ) . '/scripts/coverage-rebase.php';
	}
}
