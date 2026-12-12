<?php
/**
 * What Xdebug counts as a branch, against what the policy assumes (R-13.1.2, ADR-0016).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Xdebug;

use PHPUnit\Framework\TestCase;
use SebastianBergmann\CodeCoverage\CodeCoverage;
use SebastianBergmann\CodeCoverage\Data\RawCodeCoverageData;
use SebastianBergmann\CodeCoverage\Filter;
use SebastianBergmann\CodeCoverage\Node\File;
use SnippetAppKit\Tests\Support\Closures;
use SnippetAppKit\Tests\Support\FakeCoverageDriver;
use SnippetAppKit\Tests\Support\TempDir;

/**
 * Runs real Xdebug coverage: only where Xdebug is loaded, in its own PHPUnit
 * configuration (phpunit.xdebug.xml.dist).
 */
final class BranchCheckTest extends TestCase {

	/**
	 * Body of a named function, and whether Xdebug counts a branch in it.
	 *
	 * The policy (tests/Support/BranchVisitor.php) rejects exactly the forms
	 * marked as a branch here. Xdebug names every closure of a file under one
	 * key, which php-code-coverage collapses, so a branch there is never
	 * counted and goes to a named method (ADR-0016).
	 */
	private const CONSTRUCTS = array(
		'full_ternary'    => array( 'return $x ? 1 : 2;', true ),
		'short_ternary'   => array( 'return $x ?: 2;', false ),
		'coalesce'        => array( 'return $x ?? 2;', false ),
		'coalesce_assign' => array( '$x ??= 2; return $x;', false ),
		'nullsafe'        => array( '$o = null; return $o?->name;', false ),
		'xor_op'          => array( 'return $x xor true;', false ),
		'spaceship'       => array( 'return $x <=> 1;', false ),
		'instanceof_op'   => array( 'return $x instanceof \stdClass;', false ),
		'boolean_and'     => array( 'return $x && true;', true ),
		'boolean_or'      => array( 'return $x || true;', true ),
		'logical_and'     => array( 'return $x and true;', true ),
		'logical_or'      => array( 'return $x or true;', true ),
		'if_stmt'         => array( 'if ( $x ) { return 1; } return 2;', true ),
		'elseif_stmt'     => array( 'if ( ! $x ) { return 1; } elseif ( $x ) { return 2; } return 3;', true ),
		'match_expr'      => array( 'return match ( $x ) { 1 => 1, default => 2 };', true ),
		'switch_stmt'     => array( 'switch ( $x ) { case 1: return 1; default: return 2; }', true ),
		'for_loop'        => array( 'for ( $i = 0; $i < $x; $i++ ) {} return $x;', true ),
		'foreach_loop'    => array( 'foreach ( array( $x ) as $v ) {} return $x;', true ),
		'while_loop'      => array( 'while ( $x > 0 ) { $x--; } return $x;', true ),
		'do_loop'         => array( 'do { $x--; } while ( $x > 0 ); return $x;', true ),
		'try_catch'       => array( 'try { return 1 / $x; } catch ( \DivisionByZeroError $e ) { return 0; }', true ),
	);

	/**
	 * Xdebug and the AST policy agree on every construct.
	 */
	public function test_the_policy_matches_xdebug(): void {
		$code = '';
		foreach ( self::CONSTRUCTS as $name => $construct ) {
			$code .= "function {$name}( int \$x = 1 ): mixed { {$construct[0]} }\n{$name}();\n";
		}
		$run = self::covered( 'KitCheck', $code );
		foreach ( self::CONSTRUCTS as $name => $construct ) {
			$edges = 0;
			foreach ( $run['coverage'][ $run['file'] ]['functions'][ 'KitCheck\\' . $name ]['branches'] ?? array() as $branch ) {
				$edges += count( $branch['out'] );
			}
			$this->assertSame( $construct[1], $edges > 0, "Xdebug, {$name}: {$construct[0]}" );
			$this->assertSame( $construct[1], array() !== Closures::branches( "<?php \$f = static function ( int \$x = 1 ): mixed { {$construct[0]} };" ), "La regla, {$name}: {$construct[0]}" );
		}
	}

	/**
	 * A branch of a named method is counted, and a branch of a closure is not,
	 * because the closure key collapses: the workaround of ADR-0016, end to end.
	 */
	public function test_a_named_method_is_counted_and_a_closure_is_lost(): void {
		$code   = "final class Sample {\n\tpublic static function named( int \$x ): int {\n\t\treturn \$x > 0 ? 1 : 0;\n\t}\n}\n\$closure = static function ( int \$x ): int {\n\treturn \$x > 0 ? 1 : 0;\n};\n\$closure( 1 );\n\$closure( -1 );\nSample::named( 1 );\nSample::named( -1 );\n";
		$run    = self::covered( 'KitCheck', $code );
		$raw    = RawCodeCoverageData::fromXdebugWithPathCoverage( array( $run['file'] => $run['coverage'][ $run['file'] ] ) );
		$filter = new Filter();
		$filter->includeFile( $run['file'] );
		$coverage = new CodeCoverage( new FakeCoverageDriver(), $filter );
		$coverage->append( $raw, 'test' );
		$method = count( $raw->functionCoverage()[ $run['file'] ]['KitCheck\\Sample->named']['branches'] ?? array() );
		$this->assertGreaterThan( 0, $method );
		$this->assertSame( $method, self::node( $coverage, $run['file'] )->numberOfExecutableBranches(), 'Una rama de closure ya se cuenta: retira la regla de ADR-0016 y sustitúyela.' );
	}

	/**
	 * Runs code with Xdebug coverage.
	 *
	 * @param string $space     Namespace of the code.
	 * @param string $body      Code after the namespace.
	 * @return array{file: string, coverage: array<string, array{lines: array<int, int>, functions: array<string, array{branches: array<int, array{op_start: int, op_end: int, line_start: int, line_end: int, hit: int, out: array<int, int>, out_hit: array<int, int>}>, paths: array<int, array{path: array<int, int>, hit: int}>}>}>} The file and what Xdebug collected.
	 */
	private static function covered( string $space, string $body ): array {
		$file = TempDir::create() . '/fixture.php';
		TempDir::write( $file, "<?php\nnamespace {$space};\n{$body}" );
		$file = (string) realpath( $file );
		xdebug_start_code_coverage( XDEBUG_CC_UNUSED | XDEBUG_CC_DEAD_CODE | XDEBUG_CC_BRANCH_CHECK );
		try {
			require $file;
		} finally {
			$coverage = xdebug_get_code_coverage();
			xdebug_stop_code_coverage();
		}
		return array(
			'file'     => $file,
			'coverage' => $coverage,
		);
	}

	/**
	 * The report node of a file.
	 *
	 * @param CodeCoverage $coverage The report.
	 * @param string       $file     Absolute path.
	 * @return File Its node.
	 * @throws \RuntimeException If the report does not have it.
	 */
	private static function node( CodeCoverage $coverage, string $file ): File {
		foreach ( $coverage->getReport() as $item ) {
			if ( $item instanceof File && $item->pathAsString() === $file ) {
				return $item;
			}
		}
		throw new \RuntimeException( 'no está en el informe: ' . $file );
	}
}
