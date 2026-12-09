<?php
/**
 * Tests for putting a bundle together (R-2.4.3, R-4.2.1, R-4.2.3, R-4.2.4, R-4.2.6).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Unit\Build;

use PHPUnit\Framework\TestCase;
use SnippetAppKit\Build\Assembler;

/**
 * The bytes of a bundle, from header to footer.
 */
final class AssemblerTest extends TestCase {

	/**
	 * The header of the bundles in these tests.
	 *
	 * @return string Header.
	 */
	private static function header(): string {
		return Assembler::header( 'EVT — Eventos', 'Generado; no se edita.', 'global', 15.0, 'Evt', '1.2.3' );
	}

	/**
	 * R-4.2.1: the header, with a priority written as `15.0` printed as `15`.
	 */
	public function test_header(): void {
		$this->assertSame(
			"<?php\n/**\n * Snippet Name: EVT — Eventos\n * Description: Generado; no se edita.\n * Scope: global\n * Priority: 15\n *\n * @package Evt\n * @version 1.2.3\n */\n\n// phpcs:disable\n",
			self::header()
		);
	}

	/**
	 * R-4.2.3, R-4.2.4, R-4.2.6, R-4.3.1: units in order without comments, the
	 * guard after the first `namespace` even behind a docblock, the assets, and
	 * the footer.
	 */
	public function test_src_bundle(): void {
		$bundle = Assembler::src(
			self::header(),
			'evt',
			array(
				"/**\n * File.\n */\n\nnamespace Evt;\n\nfinal class App {\n\tpublic static function boot(): void {} // Boot.\n}",
				"namespace Evt;\n\n\$x = 1;",
			),
			'Evt\\Front\\Assets::set_inline',
			array(
				'css/a.css' => "a{}\n",
				'js/b.js'   => "b();\n",
			),
			'Evt\\App::boot'
		);
		$this->assertSame(
			self::header() . implode(
				"\n",
				array(
					'',
					'',
					'',
					'',
					'',
					'',
					'namespace Evt;',
					'',
					'',
					'',
					'',
					'',
					"defined( 'ABSPATH' ) || exit;",
					'',
					'',
					'',
					'',
					"if ( \\defined( 'EVT_BUNDLE_LOADED' ) ) {",
					"\treturn;",
					'}',
					"\\define( 'EVT_BUNDLE_LOADED', true );",
					'',
					'final class App {',
					"\tpublic static function boot(): void {}",
					'}',
					'',
					'',
					'namespace Evt;',
					'',
					'$x = 1;',
					'',
					'',
					'\\Evt\\Front\\Assets::set_inline( array (',
					"  'css/a.css' => 'a{}",
					"',",
					"  'js/b.js' => 'b();",
					"',",
					') );',
					'',
					'if ( \\class_exists( \\Evt\\App::class ) ) {',
					"\t\\Evt\\App::boot();",
					'}',
					'',
					'// phpcs:enable',
					'',
				)
			),
			$bundle
		);
	}

	/**
	 * R-4.2.6: without assets there is no call to the setter.
	 */
	public function test_without_assets(): void {
		$bundle = Assembler::src( self::header(), 'evt', array( 'namespace Evt;' ), 'Evt\\Front\\Assets::set_inline', array(), 'Evt\\App::boot' );
		$this->assertStringNotContainsString( 'set_inline', $bundle );
		$this->assertStringEndsWith( "true );\n\nif ( \\class_exists( \\Evt\\App::class ) ) {\n\t\\Evt\\App::boot();\n}\n\n// phpcs:enable\n", $bundle );
	}

	/**
	 * A braced `namespace` (a diagnostic of its unit) still gets the guard after its brace.
	 */
	public function test_braced_namespace(): void {
		$this->assertStringContainsString(
			"namespace Evt {\n\n\n\n\n\ndefined( 'ABSPATH' ) || exit;",
			Assembler::src( self::header(), 'evt', array( "namespace Evt {\n}" ), '', array(), 'Evt\\App::boot' )
		);
	}

	/**
	 * Without any `namespace` there is nowhere to put the guard, and the
	 * postconditions say so (R-4.5.4).
	 */
	public function test_without_namespace(): void {
		$bundle = Assembler::src( self::header(), 'evt', array( '$x = 1;' ), '', array(), 'Evt\\App::boot' );
		$this->assertSame( self::header() . "\n\n\$x = 1;\n\nif ( \\class_exists( \\Evt\\App::class ) ) {\n\t\\Evt\\App::boot();\n}\n\n// phpcs:enable\n", $bundle );
	}

	/**
	 * R-2.4.3: the kit writes LF only and ends the file with a newline.
	 */
	public function test_line_endings(): void {
		$bundle = Assembler::src( self::header(), 'evt', array( 'namespace Evt;' ), '', array(), 'Evt\\App::boot' );
		$this->assertStringNotContainsString( "\r", $bundle );
		$this->assertStringEndsWith( "\n", $bundle );
		$this->assertStringNotContainsString( "\n\n\n// phpcs:enable", $bundle );
	}
}
