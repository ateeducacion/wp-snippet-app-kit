<?php
/**
 * Tests that Code Snippets saves the bundles (R-4.4.1).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\WordPress;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SnippetAppKit\Dev\CodeSnippets;
use SnippetAppKit\Dev\ManagedState;

/**
 * The bundles of the example app, saved with the plugin that wp-env
 * installed: activated with nothing declared, run as on each request, and
 * saved again while active, with everything declared.
 */
final class BundleSaveTest extends TestCase {

	/**
	 * Starts without snippets of the test, even if a run was cut short.
	 */
	protected function setUp(): void {
		self::clean();
	}

	/**
	 * Leaves no snippet of the test behind.
	 */
	protected function tearDown(): void {
		self::clean();
	}

	/**
	 * Deletes the snippets of the test.
	 */
	private static function clean(): void {
		foreach ( \Code_Snippets\get_snippets() as $snippet ) {
			if ( str_starts_with( $snippet->name, 'KIT ' ) ) {
				\Code_Snippets\delete_snippet( $snippet->id );
			}
		}
	}

	/**
	 * The bundles of the example app.
	 *
	 * @return array<string, array{string}> Name => bundle.
	 */
	public static function bundles(): array {
		return array(
			'eje-app.php'   => array( 'eje-app.php' ),
			'eje-ayuda.php' => array( 'eje-ayuda.php' ),
		);
	}

	/**
	 * R-4.4.1: the validator lets the bundle in the first time and when it is
	 * saved again, and the saved bundle stays active.
	 *
	 * @param string $bundle The bundle.
	 */
	#[DataProvider( 'bundles' )]
	public function test_saved_again( string $bundle ): void {
		$plugin = new CodeSnippets();
		$name   = 'KIT ' . $bundle;
		$fields = array(
			'name'     => $name,
			'desc'     => '',
			'code'     => ManagedState::code( (string) file_get_contents( __DIR__ . '/../fixtures/apps/eje/snippets/' . $bundle ) ),
			'tags'     => array( 'kit-test' ),
			'scope'    => 'global',
			'priority' => 10,
		);
		$id     = $plugin->save( $fields, null );
		$this->assertGreaterThan( 0, $id );
		$this->assertSame( '', $plugin->activate( $id ) );
		$this->assertSame( array( array( $name, '' ) ), $plugin->verdicts( $name ) );
		$this->assertSame( $id, $plugin->save( $fields, $id ) );
		$this->assertTrue( $plugin->active( $id ) );
		$this->assertSame( array( array( $name, '' ) ), $plugin->verdicts( $name ) );
	}
}
