<?php
/**
 * Tests for the comparison with .wp-env.json (R-3.7).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Unit\Manifest;

use PHPUnit\Framework\TestCase;
use SnippetAppKit\Manifest\Diagnostic;
use SnippetAppKit\Manifest\WpEnvCoherence;

/**
 * Every value of .wp-env.json that disagrees with the manifest is named.
 */
final class WpEnvCoherenceTest extends TestCase {

	private const MOUNT = '.wp-env.json:/mappings/wp-content~1eje-dev: debe ser "./", como wp_env.mount en snippet-app.json';

	private const PORT = '.wp-env.json:/port: debe ser 8888, como wp_env.port en snippet-app.json';

	private const TESTS_PORT = '.wp-env.json:/testsPort: debe ser 8889, como wp_env.tests_port en snippet-app.json';

	/**
	 * Compares a .wp-env.json with mount wp-content/eje-dev and ports 8888 and 8889.
	 *
	 * @param string $json .wp-env.json.
	 * @return list<string> Formatted diagnostics.
	 */
	private static function check( string $json ): array {
		return array_map(
			static fn ( Diagnostic $diagnostic ): string => $diagnostic->format(),
			WpEnvCoherence::check( 'wp-content/eje-dev', 8888, 8889, '.wp-env.json', $json )
		);
	}

	/**
	 * The same values give nothing.
	 */
	public function test_agreement(): void {
		$this->assertSame( array(), self::check( '{"port": 8888, "testsPort": 8889, "mappings": {"wp-content/mu-plugins": "./mu", "wp-content/eje-dev": "./"}}' ) );
	}

	/**
	 * Each difference is one diagnostic, sorted, with the value the manifest says.
	 */
	public function test_differences(): void {
		$this->assertSame(
			array( self::MOUNT, self::PORT, self::TESTS_PORT ),
			self::check( '{"testsPort": 8890, "port": "8888", "mappings": {"wp-content/eje-dev": "./src"}}' )
		);
		$this->assertSame( array( self::MOUNT ), self::check( '{"port": 8888, "testsPort": 8889, "mappings": {"wp-content/otro": "./"}}' ) );
	}

	/**
	 * Something that is not the expected shape counts as missing values.
	 */
	public function test_wrong_shapes(): void {
		$this->assertSame( array( self::MOUNT, self::PORT, self::TESTS_PORT ), self::check( '[]' ) );
		$this->assertSame( array( self::MOUNT ), self::check( '{"port": 8888, "testsPort": 8889, "mappings": "./"}' ) );
	}

	/**
	 * A .wp-env.json that is not JSON is one diagnostic on line 1.
	 */
	public function test_not_json(): void {
		$this->assertSame( array( '.wp-env.json:1: no es JSON válido' ), self::check( '{' ) );
	}
}
