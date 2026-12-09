<?php
/**
 * Tests for the checks on a finished bundle (R-4.5.4, R-5.7).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Unit\Build;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SnippetAppKit\Build\Assembler;
use SnippetAppKit\Build\Postconditions;

/**
 * Each postcondition fails on the bundle that breaks it, and only on that one.
 */
final class PostconditionTest extends TestCase {

	/**
	 * A header.
	 *
	 * @return string Header.
	 */
	private static function header(): string {
		return Assembler::header( 'EVT', 'Eventos.', 'global', 15, 'Evt', '1.0.0' );
	}

	/**
	 * A good `src` bundle.
	 *
	 * @return string Bundle.
	 */
	private static function bundle(): string {
		return Assembler::src( self::header(), 'evt', array( "namespace Evt;\n\$a = 1; // Note." ), '', array(), 'Evt\\App::boot' );
	}

	/**
	 * Good bundles pass.
	 */
	public function test_good_bundles(): void {
		$this->assertSame( array(), Postconditions::check( self::bundle(), self::header(), 'evt', 'Evt' ) );
		$this->assertSame( array(), Postconditions::check( self::header() . "\n// phpcs:enable\n", self::header(), null, 'Evt' ) );
		$tab = Assembler::src( self::header(), 'evt', array( "namespace\tEvt;\n\$a = 1;" ), '', array(), 'Evt\\App::boot' );
		$this->assertSame( array(), Postconditions::check( $tab, self::header(), 'evt', 'Evt' ) );
	}

	/**
	 * Bundles that break one postcondition each.
	 *
	 * @return array<string, array{callable(string): string, string|null, string}> Name => how to break it, prefix and what fails.
	 */
	public static function broken(): array {
		return array(
			'another header'               => array( static fn ( string $bundle ): string => str_replace( 'Priority: 15', 'Priority: 16', $bundle ), 'evt', 'no empieza por su cabecera' ),
			'no ABSPATH'                   => array( static fn ( string $bundle ): string => str_replace( "defined( 'ABSPATH' ) || exit;", '', $bundle ), 'evt', 'falta la guarda de ABSPATH y de doble evaluación tras el primer namespace' ),
			'ABSPATH before the namespace' => array( static fn ( string $bundle ): string => str_replace( "namespace Evt;\n\n\n\n\n\ndefined( 'ABSPATH' ) || exit;", "defined( 'ABSPATH' ) || exit;\nnamespace Evt;", $bundle ), 'evt', 'falta la guarda de ABSPATH y de doble evaluación tras el primer namespace' ),
			'another prefix'               => array( static fn ( string $bundle ): string => $bundle, 'pse', 'falta la guarda de ABSPATH y de doble evaluación tras el primer namespace' ),
			'no return in the guard'       => array( static fn ( string $bundle ): string => str_replace( "\treturn;\n", "\n", $bundle ), 'evt', 'falta la guarda de ABSPATH y de doble evaluación tras el primer namespace' ),
			'a comment'                    => array( static fn ( string $bundle ): string => str_replace( '$a = 1;', '$a = 1; /* x */', $bundle ), 'evt', 'quedan comentarios' ),
			'a docblock'                   => array( static fn ( string $bundle ): string => str_replace( '$a = 1;', "/** x */\n\$a = 1;", $bundle ), 'evt', 'quedan comentarios' ),
			'a comment right after it'     => array( static fn ( string $bundle ): string => str_replace( "// phpcs:disable\n", "// phpcs:disable\n/* x */", $bundle ), null, 'quedan comentarios' ),
			'another phpcs comment'        => array( static fn ( string $bundle ): string => str_replace( '$a = 1;', "\$a = 1;\n// phpcs:ignore", $bundle ), 'evt', 'quedan comentarios' ),
			'not PHP'                      => array( static fn ( string $bundle ): string => str_replace( '$a = 1;', '$a = ;', $bundle ), 'evt', 'no es PHP válido: syntax error, unexpected token ";"' ),
			'a name of the kit'            => array( static fn ( string $bundle ): string => str_replace( '$a = 1;', '$a = \\SnippetAppKit\\Runtime\\X::y();', $bundle ), 'evt', 'queda un nombre del kit sin reescribir (R-5.7)' ),
			'a string of the kit'          => array( static fn ( string $bundle ): string => str_replace( '$a = 1;', "\$a = 'SnippetAppKit\\Runtime\\X';", $bundle ), 'evt', 'queda un nombre del kit sin reescribir (R-5.7)' ),
			'a compile error'              => array( static fn ( string $bundle ): string => str_replace( '$a = 1;', 'final final class A {}', $bundle ), 'evt', 'no es PHP válido: Multiple final modifiers are not allowed' ),
		);
	}

	/**
	 * R-4.5.4: each broken bundle names what is wrong.
	 *
	 * @param callable(string): string $damage    How to break the bundle.
	 * @param string|null              $prefix   Prefix to check against.
	 * @param string                   $expected What fails.
	 */
	#[DataProvider( 'broken' )]
	public function test_broken( callable $damage, ?string $prefix, string $expected ): void {
		$this->assertSame( array( $expected ), Postconditions::check( $damage( self::bundle() ), self::header(), $prefix, 'Evt' ) );
	}
}
