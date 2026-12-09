<?php
/**
 * Tests that every bundle passes the Code Snippets validator (R-4.4.1).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Unit\Build;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SnippetAppKit\Tests\Support\Process;
use SnippetAppKit\Tests\Support\TempDir;

/**
 * The validator of 3.9.6 and of 4.2.0 accept the bundles, the first time and when they are saved again.
 */
final class CodeSnippetsValidatorTest extends TestCase {

	private const FIXTURES = __DIR__ . '/../../fixtures';

	private const VALIDATORS = array(
		'3.9.6' => 'Code_Snippets\\Validator',
		'4.2.0' => 'Code_Snippets\\Utils\\Validator',
	);

	/**
	 * Runs a validator.
	 *
	 * @param string $version  Version of Code Snippets.
	 * @param string $bundle   Path of the bundle.
	 * @param bool   $declared Whether the bundle is already loaded.
	 * @return mixed What the validator returns: false if it accepts.
	 */
	private static function validate( string $version, string $bundle, bool $declared ): mixed {
		$run = Process::run(
			array(
				PHP_BINARY,
				__DIR__ . '/../../Support/bin/validate-snippet.php',
				self::FIXTURES . '/code-snippets/validator-' . $version . '.inc',
				self::VALIDATORS[ $version ],
				$bundle,
				$declared ? '1' : '0',
			)
		);
		return json_decode( $run['stdout'], true );
	}

	/**
	 * Each bundle of the example app, each version, each situation.
	 *
	 * @return array<string, array{string, string, bool}> Name => version, bundle and whether it is loaded.
	 */
	public static function cases(): array {
		$cases = array();
		foreach ( array_keys( self::VALIDATORS ) as $version ) {
			foreach ( array( 'eje-app.php', 'eje-ayuda.php' ) as $bundle ) {
				foreach ( array(
					'first activation' => false,
					'saved again'      => true,
				) as $situation => $declared ) {
					$cases[ $version . ' ' . $bundle . ' ' . $situation ] = array( $version, self::FIXTURES . '/apps/eje/snippets/' . $bundle, $declared );
				}
			}
		}
		return $cases;
	}

	/**
	 * R-4.1.3: `class_exists` without a quoted name makes Code Snippets
	 * take the next guard for its name, and refuse to save the bundle
	 * again; `\class_exists` it does not read.
	 */
	public function test_exists_without_name(): void {
		$path   = TempDir::create() . '/bundle.php';
		$bundle = "<?php\nnamespace Eje;\nif ( ! function_exists( 'Eje\\boot' ) ) {\nfunction boot() { if ( class_exists( Foo::class ) ) { return; } }\n}\nif ( ! function_exists( 'Eje\\other' ) ) {\nfunction other() { return 1; }\n}\n";
		file_put_contents( $path, $bundle );
		$this->assertSame( array( 'message' => 'Cannot redeclare function other.' ), array_intersect_key( (array) self::validate( '4.2.0', $path, true ), array( 'message' => true ) ) );
		file_put_contents( $path, str_replace( ' class_exists(', ' \\class_exists(', $bundle ) );
		$this->assertFalse( self::validate( '4.2.0', $path, true ) );
	}

	/**
	 * R-4.4.1: the validator accepts the bundle.
	 *
	 * @param string $version  Version of Code Snippets.
	 * @param string $bundle   Path of the bundle.
	 * @param bool   $declared Whether the bundle is already loaded.
	 */
	#[DataProvider( 'cases' )]
	public function test_accepted( string $version, string $bundle, bool $declared ): void {
		$this->assertFalse( self::validate( $version, $bundle, $declared ) );
	}

	/**
	 * Without the guard of its class, a bundle saved again fails in 4.2.0,
	 * which qualifies names, and not in 3.9.6 (inventory): the test can fail.
	 */
	public function test_without_guard(): void {
		$path = TempDir::create() . '/bundle.php';
		file_put_contents( $path, (string) preg_replace( '/if \( ! class_exists\( \'Eje\\\\App\', false \) \) \{\n(final class App \{.*?\n\})\n\}/s', '$1', (string) file_get_contents( self::FIXTURES . '/apps/eje/snippets/eje-app.php' ) ) );
		$this->assertStringNotContainsString( "class_exists( 'Eje\\App'", (string) file_get_contents( $path ) );
		$this->assertSame( array( 'message' => 'Cannot redeclare class App.' ), array_intersect_key( (array) self::validate( '4.2.0', $path, true ), array( 'message' => true ) ) );
		$this->assertFalse( self::validate( '3.9.6', $path, true ) );
	}

	/**
	 * Why ShortNames exists: 3.9.6 compares short names, and two guarded
	 * classes `Page` in different namespaces fail on a first activation;
	 * 4.2.0 qualifies them and accepts the bundle.
	 */
	public function test_short_names(): void {
		$path = TempDir::create() . '/bundle.php';
		file_put_contents( $path, "<?php\nnamespace Evt\\Admin;\nif ( ! class_exists( 'Evt\\Admin\\Page', false ) ) {\nfinal class Page {}\n}\nnamespace Evt\\PublicFront;\nif ( ! class_exists( 'Evt\\PublicFront\\Page', false ) ) {\nfinal class Page {}\n}\n" );
		$this->assertSame( array( 'message' => 'Cannot redeclare class Page.' ), array_intersect_key( (array) self::validate( '3.9.6', $path, false ), array( 'message' => true ) ) );
		$this->assertFalse( self::validate( '4.2.0', $path, false ) );
	}
}
