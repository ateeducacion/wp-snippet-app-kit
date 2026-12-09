<?php
/**
 * Tests for scripts/mutation.php (R-13.2.2, R-13.4.1).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Infra;

use PHPUnit\Framework\TestCase;
use SnippetAppKit\Tests\Support\Process;
use SnippetAppKit\Tests\Support\TempDir;

use function SnippetAppKit\Scripts\Mutation\definition_problems;
use function SnippetAppKit\Scripts\Mutation\mutants;
use function SnippetAppKit\Scripts\Mutation\run_gate;

use const SnippetAppKit\Scripts\Mutation\SUITES;

require_once dirname( __DIR__, 2 ) . '/scripts/mutation.php';

/**
 * The gate kills what the tests catch, fails on survivors and stops on bad definitions.
 */
final class MutationGateTest extends TestCase {

	private const ADD = 'SnippetAppKit\\Fixture\\CalcTest::test_add';

	/**
	 * Fixture project root.
	 *
	 * @var string
	 */
	private string $root;

	/**
	 * Creates a project with one function and its tests.
	 */
	protected function setUp(): void {
		$this->root = TempDir::create();
		TempDir::write( $this->root . '/src/Calc.php', "<?php\nnamespace SnippetAppKit\\Fixture;\nfunction add( int \$a, int \$b ): int {\n\treturn \$a + \$b;\n}\n" );
		TempDir::write(
			$this->root . '/tests/CalcTest.php',
			"<?php\nnamespace SnippetAppKit\\Fixture;\nrequire_once __DIR__ . '/../src/Calc.php';\nfinal class CalcTest extends \\PHPUnit\\Framework\\TestCase {\n" .
			"\tpublic function test_add(): void { \$this->assertSame( 5, add( 2, 3 ) ); }\n" .
			"\tpublic function test_unrelated(): void { \$this->assertTrue( true ); }\n}\n"
		);
		$autoload = htmlspecialchars( dirname( __DIR__, 2 ) . '/vendor/autoload.php', ENT_XML1 | ENT_QUOTES );
		TempDir::write( $this->root . '/phpunit.xml', '<phpunit bootstrap="' . $autoload . '" cacheResult="false"><testsuites><testsuite name="t"><directory>tests</directory></testsuite></testsuites></phpunit>' );
	}

	/**
	 * A mutant on the addition.
	 *
	 * @param string       $to    Replacement for `$a + $b`.
	 * @param list<string> $tests Tests that must fail.
	 * @return array{name: string, breaks: string, file: string, from: string, to: string, tests: list<string>} Mutant.
	 */
	private static function mutant( string $to, array $tests = array( self::ADD ) ): array {
		return array(
			'name'   => 'suma que resta',
			'breaks' => 'R-0',
			'file'   => 'src/Calc.php',
			'from'   => '$a + $b',
			'to'     => $to,
			'tests'  => $tests,
		);
	}

	/**
	 * Runs the gate on the fixture.
	 *
	 * @param list<array{name: string, breaks: string, file: string, from: string, to: string, tests: list<string>, suite?: string}> $mutants Mutants.
	 * @param int                                                                                                                    $timeout Seconds.
	 * @param string                                                                                                                 $suite   The suite to run.
	 * @return array{code: int, out: string, err: string} Exit code and output.
	 */
	private function gate( array $mutants, int $timeout = 60, string $suite = '' ): array {
		$out = fopen( 'php://memory', 'w+' );
		$err = fopen( 'php://memory', 'w+' );
		$this->assertIsResource( $out );
		$this->assertIsResource( $err );
		$code = run_gate( $mutants, array(), $this->root, array( PHP_BINARY, dirname( __DIR__, 2 ) . '/vendor/bin/phpunit' ), $timeout, $out, $err, $suite );
		rewind( $out );
		rewind( $err );
		return array(
			'code' => $code,
			'out'  => (string) stream_get_contents( $out ),
			'err'  => (string) stream_get_contents( $err ),
		);
	}

	/**
	 * A mutant its test catches is killed, and the file is restored.
	 */
	public function test_killed_mutant_passes(): void {
		$original = (string) file_get_contents( $this->root . '/src/Calc.php' );
		$result   = $this->gate( array( self::mutant( '$a - $b' ) ) );
		$this->assertSame( 0, $result['code'], $result['err'] );
		$this->assertStringContainsString( 'muerto', $result['out'] );
		$this->assertSame( $original, file_get_contents( $this->root . '/src/Calc.php' ) );
	}

	/**
	 * A mutant whose tests still pass fails the gate.
	 */
	public function test_surviving_mutant_fails(): void {
		$result = $this->gate( array( self::mutant( '$a - $b', array( 'SnippetAppKit\\Fixture\\CalcTest::test_unrelated' ) ) ) );
		$this->assertSame( 1, $result['code'] );
		$this->assertStringContainsString( 'SOBREVIVE  suma que resta', $result['out'] );
	}

	/**
	 * A run that exceeds the time limit counts as killed.
	 */
	public function test_timeout_counts_as_killed(): void {
		$result = $this->gate( array( self::mutant( '(function () { while ( true ) {} })()' ) ), 2 );
		$this->assertSame( 0, $result['code'], $result['err'] );
	}

	/**
	 * A mutant that leaves a file that does not parse stops the gate, and the file is restored.
	 */
	public function test_unloadable_mutant_stops(): void {
		$original = (string) file_get_contents( $this->root . '/src/Calc.php' );
		$result   = $this->gate( array( self::mutant( '$a +' ) ) );
		$this->assertSame( 2, $result['code'] );
		$this->assertStringContainsString( 'no carga', $result['err'] );
		$this->assertSame( $original, file_get_contents( $this->root . '/src/Calc.php' ) );
	}

	/**
	 * A mutant that makes PHPUnit die without a report, as a fatal error does, counts as killed.
	 */
	public function test_crashing_mutant_counts_as_killed(): void {
		$result = $this->gate( array( self::mutant( 'exit( 3 )' ) ) );
		$this->assertSame( 0, $result['code'], $result['err'] );
		$this->assertStringContainsString( 'muerto', $result['out'] );
	}

	/**
	 * A listed test that does not exist stops the gate before any mutant is applied,
	 * even when another listed test runs.
	 */
	public function test_missing_test_stops(): void {
		$result = $this->gate( array( self::mutant( '$a - $b', array( self::ADD, 'SnippetAppKit\\Fixture\\CalcTest::test_ad' ) ) ) );
		$this->assertSame( 2, $result['code'] );
		$this->assertSame( "mutante «suma que resta»: el test SnippetAppKit\\Fixture\\CalcTest::test_ad no existe\n", $result['err'] );
	}

	/**
	 * Failing suites stop the gate before any mutant is applied.
	 */
	public function test_failing_suites_stop(): void {
		TempDir::write( $this->root . '/tests/BrokenTest.php', "<?php\nnamespace SnippetAppKit\\Fixture;\nfinal class BrokenTest extends \\PHPUnit\\Framework\\TestCase {\n\tpublic function test_broken(): void { \$this->fail( 'x' ); }\n}\n" );
		$result = $this->gate( array( self::mutant( '$a - $b' ) ) );
		$this->assertSame( 2, $result['code'] );
		$this->assertStringContainsString( 'Las suites no pasan', $result['err'] );
	}

	/**
	 * Bad definitions are reported together and stop the gate before running anything.
	 */
	public function test_definition_problems(): void {
		TempDir::write( $this->root . '/src/Other.php', "<?php\n" );
		$twice    = self::mutant( '$a - $b' );
		$problems = definition_problems(
			array(
				$twice,
				$twice,
				array_merge(
					self::mutant( 'x', array() ),
					array(
						'name' => 'otro',
						'from' => 'nowhere',
					)
				),
				array_merge(
					self::mutant( '$a - $b' ),
					array(
						'name'  => 'de otra suite',
						'suite' => 'WordPress',
					)
				),
			),
			$this->root,
			array( 'src/Calc.php', 'src/Other.php' ),
			array( 'src/Gone.php' => 'sin lógica' )
		);
		$this->assertSame(
			array(
				'mutante «suma que resta»: nombre repetido',
				'mutante «otro»: `from` aparece 0 veces en src/Calc.php, y debe aparecer una',
				'mutante «otro»: no lista ningún test',
				'mutante «de otra suite»: la suite «WordPress» no tiene opción en SUITES',
				'src/Other.php: no tiene ningún mutante con nombre ni está en EXEMPT',
				'src/Gone.php: está en EXEMPT pero no existe',
			),
			$problems
		);
		$this->assertSame( 2, $this->gate( array( $twice, $twice ) )['code'] );
	}

	/**
	 * A run takes only the mutants of its suite, and a suite without any
	 * stops the gate instead of passing with nothing measured.
	 */
	public function test_suite(): void {
		$suite  = SUITES[ (string) array_key_first( SUITES ) ][0];
		$own    = array_merge(
			self::mutant( '$a * $b' ),
			array(
				'name'  => 'suma que multiplica',
				'suite' => $suite,
			)
		);
		$result = $this->gate( array( self::mutant( '$a - $b' ), $own ) );
		$this->assertSame( 0, $result['code'], $result['err'] );
		$this->assertStringContainsString( "suma que resta (R-0)\n1 de 1 mutantes", $result['out'] );
		$result = $this->gate( array( self::mutant( '$a - $b' ), $own ), 60, $suite );
		$this->assertSame( 0, $result['code'], $result['err'] );
		$this->assertStringContainsString( "suma que multiplica (R-0)\n1 de 1 mutantes", $result['out'] );
		$result = $this->gate( array( self::mutant( '$a - $b' ) ), 60, $suite );
		$this->assertSame( 2, $result['code'] );
		$this->assertSame( "Ningún mutante con nombre es de esta suite: la puerta no mediría nada.\n", $result['err'] );
	}

	/**
	 * An argument that is not an option of a suite is a usage error, before
	 * anything runs.
	 */
	public function test_unknown_option(): void {
		$option = (string) array_key_first( SUITES );
		foreach ( array( array( substr( $option, 0, -1 ) ), array( $option, $option ) ) as $args ) {
			$run = Process::run( array( PHP_BINARY, dirname( __DIR__, 2 ) . '/scripts/mutation.php', ...$args ) );
			$this->assertSame( 2, $run['code'] );
			$this->assertSame( "Uso: php scripts/mutation.php [{$option}]\n", $run['stderr'] );
		}
	}

	/**
	 * The kit's own mutants name a requirement that exists.
	 */
	public function test_kit_mutants_break_real_requirements(): void {
		$requirements = (string) file_get_contents( dirname( __DIR__, 2 ) . '/REQUIREMENTS.md' );
		foreach ( mutants() as $mutant ) {
			$this->assertStringContainsString( '**' . $mutant['breaks'] . '**', $requirements, $mutant['name'] );
		}
	}
}
