<?php
/**
 * Tests for tests/Support/Closures.php (R-13.1.2, ADR-0016).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Unit\Support;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SnippetAppKit\Tests\Support\Closures;

/**
 * The closure finder sees the branches Xdebug counts, and only those.
 */
final class ClosuresTest extends TestCase {

	/**
	 * Code and the type of each branch it holds, in traversal order.
	 *
	 * @return array<string, array{string, list<string>}> Code and expected node types.
	 */
	public static function cases(): array {
		return array(
			'closure sin ramas'                        => array( 'static fn (): int => 1;', array() ),
			'closure clásica sin ramas'                => array( 'static function (): int { return 1; };', array() ),
			'tipos nullable'                           => array( 'static fn ( ?int $x ): ?int => $x;', array() ),
			'función nombrada con if'                  => array( 'function f( bool $v ): int { if ( $v ) { return 1; } return 0; }', array() ),
			'importación de función'                   => array( 'use function Vendor\Package\helper; function f( bool $v ): void { if ( $v ) { helper(); } }', array() ),
			'ternario fuera de la closure'             => array( '$x = $enabled ? static fn () => 1 : ( $value ?? 2 );', array() ),
			'ternario abreviado, que Xdebug no cuenta' => array( 'static fn ( $x ) => $x ?: 1;', array() ),
			'coalescencia, que Xdebug no cuenta'       => array( 'static fn ( $x ) => $x ?? 1;', array() ),
			'coalescencia con asignación'              => array( 'static fn ( $x ) => $x ??= 1;', array() ),
			'nullsafe, que Xdebug no cuenta'           => array( 'static fn ( $x ) => $x?->name;', array() ),
			'xor, que Xdebug no cuenta'                => array( 'static fn ( $a, $b ) => $a xor $b;', array() ),
			'ternario completo'                        => array( 'static fn ( $x ) => $x ? 1 : 2;', array( 'Expr_Ternary' ) ),
			'dos ramas iguales en la misma línea'      => array( 'static fn ( $a, $b ) => ( $a ? 1 : 2 ) + ( $b ? 3 : 4 );', array( 'Expr_Ternary', 'Expr_Ternary' ) ),
			'if y elseif'                              => array( 'static function ( $x ): int { if ( $x ) { return 1; } elseif ( $x > 1 ) { return 2; } return 0; };', array( 'Stmt_If', 'Stmt_ElseIf' ) ),
			'&& y ||'                                  => array( 'static fn ( $a, $b ) => $a && $b || $a;', array( 'Expr_BinaryOp_BooleanOr', 'Expr_BinaryOp_BooleanAnd' ) ),
			'and y or'                                 => array( 'static fn ( $a, $b ) => $a and $b or $a;', array( 'Expr_BinaryOp_LogicalOr', 'Expr_BinaryOp_LogicalAnd' ) ),
			'match'                                    => array( 'static fn ( $x ) => match ( $x ) { 1 => 1, default => 2 };', array( 'Expr_Match' ) ),
			'switch'                                   => array( 'static function ( $x ): int { switch ( $x ) { case 1: return 1; default: return 2; } };', array( 'Stmt_Switch' ) ),
			'bucles'                                   => array( 'static function ( $l ): void { foreach ( $l as $v ) {} for ( ;; ) {} while ( true ) {} do {} while ( true ); };', array( 'Stmt_Foreach', 'Stmt_For', 'Stmt_While', 'Stmt_Do' ) ),
			'try/catch'                                => array( 'static function ( callable $f ): void { try { $f(); } catch ( \RuntimeException $e ) {} };', array( 'Stmt_TryCatch' ) ),
			'función nombrada dentro de la closure'    => array( 'static function (): void { function inner( bool $v ): int { return $v ? 1 : 0; } };', array() ),
			'closure anidada'                          => array( 'static function () { return static fn ( $x ) => $x ? 1 : 2; };', array( 'Expr_Ternary' ) ),
			'callback como argumento'                  => array( 'array_map( static fn ( $x ) => $x ? 1 : 2, $a );', array( 'Expr_Ternary' ) ),
		);
	}

	/**
	 * Each branch of a closure, once, and the nested scopes on their own.
	 *
	 * @param string       $code     PHP code without its opening tag.
	 * @param list<string> $expected Type of each branch expected.
	 */
	#[DataProvider( 'cases' )]
	public function test_branches( string $code, array $expected ): void {
		$this->assertSame( $expected, array_column( Closures::branches( '<?php ' . $code ), 'node' ) );
	}
}
