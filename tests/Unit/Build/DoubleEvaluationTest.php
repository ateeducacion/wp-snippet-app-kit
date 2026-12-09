<?php
/**
 * Tests that a bundle can be evaluated twice (R-4.4.2).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Unit\Build;

use PHPUnit\Framework\TestCase;
use SnippetAppKit\Tests\Support\Process;

/**
 * Code Snippets evaluates an active snippet again when it is saved.
 */
final class DoubleEvaluationTest extends TestCase {

	/**
	 * R-4.4.2: no error or notice, the first evaluation declares the app and
	 * the second one declares nothing.
	 */
	public function test_twice(): void {
		$run = Process::run( array( PHP_BINARY, '-d', 'error_reporting=-1', __DIR__ . '/../../Support/bin/evaluate-twice.php', __DIR__ . '/../../fixtures/apps/eje/snippets/eje-app.php' ) );
		$this->assertSame( 0, $run['code'], $run['stderr'] );
		$result = json_decode( $run['stdout'], true, flags: JSON_THROW_ON_ERROR );
		$this->assertIsArray( $result );
		$this->assertSame( array(), $result['errors'] );
		$this->assertSame( array(), $result['declared'] );
		$this->assertIsArray( $result['first'] );
		$this->assertContains( 'Eje\\App', $result['first'] );
	}

	/**
	 * Without its guard the same bundle dies on the second evaluation: the test can fail.
	 */
	public function test_without_guard(): void {
		$bundle = (string) file_get_contents( __DIR__ . '/../../fixtures/apps/eje/snippets/eje-app.php' );
		$path   = \SnippetAppKit\Tests\Support\TempDir::create() . '/bundle.php';
		file_put_contents( $path, str_replace( "\treturn;\n", "\n", $bundle ) );
		$run = Process::run( array( PHP_BINARY, __DIR__ . '/../../Support/bin/evaluate-twice.php', $path ) );
		$this->assertNotSame( 0, $run['code'] );
		$this->assertMatchesRegularExpression( '/Cannot (re)?declare interface Eje\\\\Shape/', $run['stdout'] . $run['stderr'] );
	}
}
