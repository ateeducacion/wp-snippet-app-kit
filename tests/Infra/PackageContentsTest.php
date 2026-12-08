<?php
/**
 * Tests for what the package ships (R-3.1).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Infra;

use PHPUnit\Framework\TestCase;
use SnippetAppKit\Tests\Support\Process;

/**
 * The files an app reads from the kit reach the package that Composer downloads.
 */
final class PackageContentsTest extends TestCase {

	/**
	 * R-3.1: the schema is in the package, so git must not leave it out of the archive.
	 */
	public function test_schema_ships_in_the_package(): void {
		$root = dirname( __DIR__, 2 );
		$this->assertFileExists( $root . '/schema/snippet-app.schema.json' );
		$result = Process::run( array( 'git', 'check-attr', 'export-ignore', '--', 'schema/snippet-app.schema.json' ), $root );
		$this->assertSame( "schema/snippet-app.schema.json: export-ignore: unspecified\n", $result['stdout'] );
	}
}
