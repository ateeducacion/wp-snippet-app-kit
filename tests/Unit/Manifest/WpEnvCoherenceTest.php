<?php
/**
 * Tests for the comparison with .wp-env.json (R-3.7).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Unit\Manifest;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SnippetAppKit\Manifest\Diagnostic;
use SnippetAppKit\Manifest\WpEnvCoherence;

/**
 * Every value wp-env uses that disagrees with the manifest is named where wp-env reads it.
 */
final class WpEnvCoherenceTest extends TestCase {

	private const MOUNT = '.wp-env.json:/mappings/wp-content~1eje-dev: debe ser "./", como wp_env.mount en snippet-app.json';

	private const PORT = '.wp-env.json:/port: debe ser 8888, como wp_env.port en snippet-app.json';

	private const TESTS_PORT = '.wp-env.json:/testsPort: debe ser 8889, como wp_env.tests_port en snippet-app.json';

	/**
	 * Compares a .wp-env.json with mount wp-content/eje-dev and ports 8888 and 8889.
	 *
	 * @param string    $json .wp-env.json.
	 * @param int|float $port The manifest's port.
	 * @return list<string> Formatted diagnostics.
	 */
	private static function check( string $json, int|float $port = 8888 ): array {
		return array_map(
			static fn ( Diagnostic $diagnostic ): string => $diagnostic->format(),
			WpEnvCoherence::check( 'wp-content/eje-dev', $port, 8889, '.wp-env.json', $json )
		);
	}

	/**
	 * Files that wp-env reads as the manifest says.
	 *
	 * @return array<string, array{string}> Name => .wp-env.json.
	 */
	public static function agreeing(): array {
		return array(
			'same values'                    => array( '{"port": 8888, "testsPort": 8889, "mappings": {"wp-content/mu-plugins": "./mu", "wp-content/eje-dev": "./"}}' ),
			'wp-env defaults and "."'        => array( '{"mappings": {"wp-content/eje-dev": "."}}' ),
			'a port written as 8888.0'       => array( '{"port": 8888.0, "mappings": {"wp-content/eje-dev": "./"}}' ),
			'environments override the root' => array( '{"port": 1, "testsPort": 2, "env": {"development": {"port": 8888}, "tests": {"port": 8889}}, "mappings": {"wp-content/eje-dev": "./"}}' ),
			'each environment its mount'     => array( '{"env": {"development": {"mappings": {"wp-content/eje-dev": "./"}}, "tests": {"mappings": {"wp-content/eje-dev": "./"}}}}' ),
		);
	}

	/**
	 * Agreement gives nothing.
	 *
	 * @param string $json .wp-env.json.
	 */
	#[DataProvider( 'agreeing' )]
	public function test_agreement( string $json ): void {
		$this->assertSame( array(), self::check( $json ) );
	}

	/**
	 * Files that disagree, and what each gives.
	 *
	 * @return array<string, array{string, list<string>}> Name => .wp-env.json and diagnostics.
	 */
	public static function disagreeing(): array {
		return array(
			'every root value'                 => array( '{"testsPort": 8890, "port": "8888", "mappings": {"wp-content/eje-dev": "./src"}}', array( self::MOUNT, self::PORT, self::TESTS_PORT ) ),
			'another mount'                    => array( '{"mappings": {"wp-content/otro": "./"}}', array( self::MOUNT ) ),
			'not an object'                    => array( '[]', array( self::MOUNT ) ),
			'mappings not an object'           => array( '{"mappings": "./"}', array( self::MOUNT ) ),
			'the tests override wins'          => array( '{"testsPort": 8889, "env": {"tests": {"port": 9999}}, "mappings": {"wp-content/eje-dev": "./"}}', array( '.wp-env.json:/env/tests/port: debe ser 8889, como wp_env.tests_port en snippet-app.json' ) ),
			'mount only in development'        => array( '{"env": {"development": {"mappings": {"wp-content/eje-dev": "./"}}}}', array( self::MOUNT ) ),
			'tests mount overridden elsewhere' => array( '{"mappings": {"wp-content/eje-dev": "./"}, "env": {"tests": {"mappings": {"wp-content/eje-dev": "./tests"}}}}', array( '.wp-env.json:/env/tests/mappings/wp-content~1eje-dev: debe ser "./", como wp_env.mount en snippet-app.json' ) ),
		);
	}

	/**
	 * Each key to change is one diagnostic, sorted, with the value the manifest says.
	 *
	 * @param string       $json     .wp-env.json.
	 * @param list<string> $expected Diagnostics.
	 */
	#[DataProvider( 'disagreeing' )]
	public function test_differences( string $json, array $expected ): void {
		$this->assertSame( $expected, self::check( $json ) );
	}

	/**
	 * A manifest that writes its port as `8888.0` compares as a number.
	 */
	public function test_manifest_port_written_with_decimals(): void {
		$this->assertSame( array(), self::check( '{"port": 8888, "mappings": {"wp-content/eje-dev": "./"}}', 8888.0 ) );
	}

	/**
	 * A .wp-env.json that is not JSON is one diagnostic on line 1.
	 */
	public function test_not_json(): void {
		$this->assertSame( array( '.wp-env.json:1: no es JSON válido' ), self::check( '{' ) );
	}
}
