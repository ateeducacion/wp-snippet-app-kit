<?php
/**
 * Tests for what the package ships (R-3.1, R-15.5).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Infra;

use PHPUnit\Framework\TestCase;
use SnippetAppKit\Tests\Support\Process;
use SnippetAppKit\Tests\Support\TempDir;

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

	/**
	 * R-15.5: the archive has everything an app uses, the templates' .github
	 * included, and none of tests/, docs/, .github/ or the instructions for
	 * agents that change the kit.
	 */
	public function test_archive_contents(): void {
		$root    = dirname( __DIR__, 2 );
		$archive = TempDir::create() . '/kit.tar';
		$this->assertSame( 0, Process::run( array( 'git', 'archive', '--worktree-attributes', '--format=tar', '--output=' . $archive, 'HEAD' ), $root )['code'] );
		$paths = explode( "\n", trim( Process::run( array( 'tar', '-tf', $archive ) )['stdout'] ) );
		TempDir::remove( dirname( $archive ) );

		$top = array_values( array_unique( array_map( static fn ( string $path ): string => explode( '/', $path )[0], $paths ) ) );
		$this->assertSame( array(), array_diff( array( 'src', 'bin', 'schema', 'make', 'config', 'skills', 'templates', 'LICENSE', 'composer.json' ), $top ) );
		$this->assertSame( array(), array_intersect( array( 'tests', 'docs', '.github', 'AGENTS.md', 'CLAUDE.md' ), $top ) );
		$this->assertContains( 'templates/consumer/.github/workflows/ci.yml', $paths );
		$this->assertContains( 'bin/snippet-app', $paths );
	}
}
