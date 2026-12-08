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
 * The files an app reads from the kit reach the archive that Composer downloads.
 */
final class PackageContentsTest extends TestCase {

	/**
	 * R-3.1: the schema is in the archive git builds for a version.
	 *
	 * `git check-attr` on the file would miss an `export-ignore` set on its
	 * directory, so the test builds the archive, with the attributes of the
	 * working tree, and looks for the file's name in it.
	 */
	public function test_schema_ships_in_the_package(): void {
		$archive = Process::run( array( 'git', 'archive', '--worktree-attributes', '--format=tar', 'HEAD' ), dirname( __DIR__, 2 ) )['stdout'];
		$this->assertStringContainsString( "schema/snippet-app.schema.json\0", $archive );
	}
}
