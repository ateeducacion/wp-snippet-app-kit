<?php
/**
 * Tests for the guards around declarations (R-4.2.5).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Unit\Build;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SnippetAppKit\Build\DeclarationGuard;

/**
 * Each named class and each function that is not a method ends up inside its guard.
 */
final class DeclarationGuardTest extends TestCase {

	/**
	 * Units and what they become.
	 *
	 * @return array<string, array{string, string}> Name => unit and guarded unit.
	 */
	public static function units(): array {
		return array(
			'a final class, docblock outside' => array(
				"namespace Evt\\Meta;\n\n/**\n * Doc.\n */\nfinal class Types {\n\tpublic function a(): int { return 1; }\n}",
				"namespace Evt\\Meta;\n\n/**\n * Doc.\n */\nif ( ! class_exists( 'Evt\\Meta\\Types', false ) ) {\nfinal class Types {\n\tpublic function a(): int { return 1; }\n}\n}",
			),
			'G-05 attributes and modifiers'   => array(
				"namespace Evt;\n#[\\Attribute]\n#[Other( array( 1 ) )] readonly abstract class Base {}",
				"namespace Evt;\nif ( ! class_exists( 'Evt\\Base', false ) ) {\n#[\\Attribute]\n#[Other( array( 1 ) )] readonly abstract class Base {}\n}",
			),
			'a use closed with ?>'            => array(
				"namespace Evt;\nuse Foo\\Bar ?>\n<?php\nfunction helper() { return 1; }",
				"namespace Evt;\nuse Foo\\Bar ?>\n<?php\nif ( ! function_exists( 'Evt\\helper' ) ) {\nfunction helper() { return 1; }\n}",
			),
			'a function first, no namespace'  => array(
				"function f() {}\nclass C {}",
				"if ( ! function_exists( 'f' ) ) {\nfunction f() {}\n}\nif ( ! class_exists( 'C', false ) ) {\nclass C {}\n}",
			),
			'an attribute right before class' => array(
				"namespace Evt;\n#[A]class C {}",
				"namespace Evt;\nif ( ! class_exists( 'Evt\\C', false ) ) {\n#[A]class C {}\n}",
			),
			'an interface with an attribute'  => array(
				"namespace Evt;\n#[A]\ninterface I {}\n#[A] enum E {}",
				"namespace Evt;\n#[A]\ninterface I {}\n#[A] enum E {}",
			),
			'G-06 a class inside an if'       => array(
				"namespace Evt;\nif ( PHP_VERSION_ID > 80300 ) {\n\tclass Polyfill {}\n}",
				"namespace Evt;\nif ( PHP_VERSION_ID > 80300 ) {\n\tif ( ! class_exists( 'Evt\\Polyfill', false ) ) {\nclass Polyfill {}\n}\n}",
			),
			'G-07 functions, not methods'     => array(
				"namespace Evt;\nfunction &helper( array \$a = array() ): array {\n\treturn \$a;\n}\ninterface Shape {\n\tpublic function area(): int;\n}",
				"namespace Evt;\nif ( ! function_exists( 'Evt\\helper' ) ) {\nfunction &helper( array \$a = array() ): array {\n\treturn \$a;\n}\n}\ninterface Shape {\n\tpublic function area(): int;\n}",
			),
			'a function with attributes'      => array(
				"namespace Evt;\n#[Pure] function f() {}",
				"namespace Evt;\nif ( ! function_exists( 'Evt\\f' ) ) {\n#[Pure] function f() {}\n}",
			),
			'a function inside a function'    => array(
				"namespace Evt;\nfunction outer() {\n\tfunction inner() {}\n}",
				"namespace Evt;\nif ( ! function_exists( 'Evt\\outer' ) ) {\nfunction outer() {\n\tif ( ! function_exists( 'Evt\\inner' ) ) {\nfunction inner() {}\n}\n}\n}",
			),
			'a class inside a method'         => array(
				"namespace Evt;\nfinal class A {\n\tpublic function m() {\n\t\tfunction g() {}\n\t\tclass B {}\n\t}\n}",
				"namespace Evt;\nif ( ! class_exists( 'Evt\\A', false ) ) {\nfinal class A {\n\tpublic function m() {\n\t\tfunction g() {}\n\t\tif ( ! class_exists( 'Evt\\B', false ) ) {\nclass B {}\n}\n\t}\n}\n}",
			),
			'two namespaces in one unit'      => array(
				"namespace Evt\\A;\nclass X {}\nnamespace Evt\\B;\nclass Y {}",
				"namespace Evt\\A;\nif ( ! class_exists( 'Evt\\A\\X', false ) ) {\nclass X {}\n}\nnamespace Evt\\B;\nif ( ! class_exists( 'Evt\\B\\Y', false ) ) {\nclass Y {}\n}",
			),
			'no namespace'                    => array(
				"class X {}\nfunction y() {}",
				"if ( ! class_exists( 'X', false ) ) {\nclass X {}\n}\nif ( ! function_exists( 'y' ) ) {\nfunction y() {}\n}",
			),
			'nothing to guard'                => array(
				"namespace Evt;\nuse function strlen;\nuse Evt\\Helpers\\{Shape, function bold};\n\$a = Foo::class;\n\$b = new #[Y] class( function () {} ) {\n\tpublic function m() {}\n};\n\$c = #[Z] static fn () => 1;\n\$d = #[Z] function () {};\n\$e = new class {};\n\$f = function &() {};\nenum E: string {\n\tcase A = 'a';\n\tpublic function label(): string { return 'a'; }\n}\ntrait T {\n\tabstract public function t(): void;\n\tfinal protected function u(): void {}\n}\nfinal class C {\n\tpublic function __construct( private readonly int \$x, #[Sensitive] string \$y ) {}\n}",
				"namespace Evt;\nuse function strlen;\nuse Evt\\Helpers\\{Shape, function bold};\n\$a = Foo::class;\n\$b = new #[Y] class( function () {} ) {\n\tpublic function m() {}\n};\n\$c = #[Z] static fn () => 1;\n\$d = #[Z] function () {};\n\$e = new class {};\n\$f = function &() {};\nenum E: string {\n\tcase A = 'a';\n\tpublic function label(): string { return 'a'; }\n}\ntrait T {\n\tabstract public function t(): void;\n\tfinal protected function u(): void {}\n}\nif ( ! class_exists( 'Evt\\C', false ) ) {\nfinal class C {\n\tpublic function __construct( private readonly int \$x, #[Sensitive] string \$y ) {}\n}\n}",
			),
		);
	}

	/**
	 * R-4.2.5: the guard names the class or function with its namespace.
	 *
	 * @param string $unit    Unit.
	 * @param string $guarded Expected code.
	 */
	#[DataProvider( 'units' )]
	public function test_guards( string $unit, string $guarded ): void {
		$this->assertSame( $guarded, DeclarationGuard::guard( $unit ) );
		$this->assertTrue( self::is_valid( $guarded ), 'el resultado es PHP válido' );
	}

	/**
	 * Whether some code, after `<?php`, parses.
	 *
	 * @param string $code Code.
	 * @return bool True if it parses.
	 */
	private static function is_valid( string $code ): bool {
		try {
			\PhpToken::tokenize( '<?php ' . $code, TOKEN_PARSE );
			return true;
		} catch ( \ParseError ) {
			return false;
		}
	}
}
