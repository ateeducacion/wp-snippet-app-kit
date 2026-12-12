<?php
/**
 * Tests of the disk writes (R-2.5.4).
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Tests\Unit\Cli;

use PHPUnit\Framework\TestCase;
use SnippetAppKit\Cli\Disk;
use SnippetAppKit\Tests\Support\TempDir;

/**
 * Every write and rename is checked, a failed one undoes the rest, and a
 * removal never follows a link.
 */
final class DiskTest extends TestCase {

	/**
	 * Writes a file into a directory that is not there, and fails when
	 * something that is not a directory is in the way.
	 */
	public function test_put(): void {
		$root = TempDir::create();
		$this->assertTrue( Disk::put( $root . '/a/b/c.txt', 'c' ) );
		$this->assertSame( 'c', (string) file_get_contents( $root . '/a/b/c.txt' ) );
		$this->assertTrue( Disk::put( $root . '/a/b/c.txt', 'otra' ) );
		$this->assertSame( 'otra', (string) file_get_contents( $root . '/a/b/c.txt' ) );
		file_put_contents( $root . '/a/b/d.txt', 'not a directory' );
		$this->assertFalse( Disk::put( $root . '/a/b/d.txt/e.txt', 'e' ) );
		mkdir( $root . '/dir' );
		file_put_contents( $root . '/dir/x', 'x' );
		$this->assertFalse( Disk::put( $root . '/dir', 'a file cannot go over a directory' ) );
		$this->assertSame( array( 'x' ), self::names( $root . '/dir' ) );
	}

	/**
	 * A temporary path is beside its destination, hidden, and different each
	 * time: two processes never share one.
	 */
	public function test_temporary_is_unique(): void {
		$one = Disk::temporary( '/app/snippets/app.php', '.tmp' );
		$two = Disk::temporary( '/app/snippets/app.php', '.tmp' );
		$this->assertNotSame( $one, $two );
		foreach ( array( $one, $two ) as $path ) {
			$this->assertSame( '/app/snippets', dirname( $path ) );
			$this->assertStringStartsWith( '.app.php.', basename( $path ) );
			$this->assertStringEndsWith( '.tmp', $path );
		}
	}

	/**
	 * A staged bundle is written beside it, and nothing is staged where the
	 * directory cannot be made.
	 */
	public function test_stage(): void {
		$root = TempDir::create();
		$temp = Disk::stage( $root . '/snippets/app.php', 'bundle' );
		$this->assertSame( 'bundle', (string) file_get_contents( $temp ) );
		$this->assertSame( $root . '/snippets', dirname( $temp ) );
		file_put_contents( $root . '/snippets/other.php', 'x' );
		file_put_contents( $root . '/blocked', 'x' );
		$this->assertSame( '', Disk::stage( $root . '/blocked/app.php', 'bundle' ) );
	}

	/**
	 * A commit replaces every destination and removes its temporary and old
	 * files.
	 */
	public function test_commit(): void {
		$root = TempDir::project(
			array(
				'a.txt' => 'old a',
				'b.txt' => 'old b',
			)
		);
		$staged = array(
			$root . '/a.txt' => Disk::stage( $root . '/a.txt', 'new a' ),
			$root . '/b.txt' => Disk::stage( $root . '/b.txt', 'new b' ),
		);
		$this->assertSame( array(), Disk::commit( $staged ) );
		$this->assertSame( 'new a', (string) file_get_contents( $root . '/a.txt' ) );
		$this->assertSame( 'new b', (string) file_get_contents( $root . '/b.txt' ) );
		$this->assertSame( array( 'a.txt', 'b.txt' ), self::names( $root ) );
	}

	/**
	 * If one destination cannot be put, the ones already put are undone: the
	 * old contents come back and nothing new is left.
	 */
	public function test_commit_undoes_the_rest(): void {
		$root = TempDir::project(
			array(
				'a.txt' => 'old a',
				'b.txt' => 'old b',
			)
		);
		$staged = array(
			$root . '/a.txt' => Disk::stage( $root . '/a.txt', 'new a' ),
			$root . '/b.txt' => Disk::stage( $root . '/b.txt', 'new b' ),
		);
		unlink( $staged[ $root . '/b.txt' ] );
		$this->assertSame( array( $root . '/b.txt' ), Disk::commit( $staged ) );
		$this->assertSame( 'old a', (string) file_get_contents( $root . '/a.txt' ) );
		$this->assertSame( 'old b', (string) file_get_contents( $root . '/b.txt' ) );
		$this->assertSame( array( 'a.txt', 'b.txt' ), self::names( $root ) );
	}

	/**
	 * If a new file was put and a later one fails, the new one goes too: there
	 * was nothing to put back.
	 */
	public function test_commit_removes_a_new_file(): void {
		$root   = TempDir::create();
		$staged = array(
			$root . '/nuevo.txt' => Disk::stage( $root . '/nuevo.txt', 'nuevo' ),
			$root . '/otro.txt'  => Disk::stage( $root . '/otro.txt', 'otro' ),
		);
		unlink( $staged[ $root . '/otro.txt' ] );
		$this->assertSame( array( $root . '/otro.txt' ), Disk::commit( $staged ) );
		$this->assertSame( array(), self::names( $root ) );
	}

	/**
	 * If the old file cannot be moved aside, the destination is reported and
	 * left as it was.
	 */
	public function test_commit_without_a_backup(): void {
		$root = TempDir::project( array( 'a.txt' => 'old' ) );
		$temp = Disk::stage( $root . '/a.txt', 'new' );
		chmod( $root, 0555 );
		try {
			if ( is_writable( $root ) ) {
				// Root writes anyway: there is no failure to check.
				$this->assertSame( array(), Disk::commit( array( $root . '/a.txt' => $temp ) ) );
				$this->assertSame( 'new', (string) file_get_contents( $root . '/a.txt' ) );
				return;
			}
			$this->assertSame( array( $root . '/a.txt' ), Disk::commit( array( $root . '/a.txt' => $temp ) ) );
			$this->assertSame( 'old', (string) file_get_contents( $root . '/a.txt' ) );
		} finally {
			chmod( $root, 0755 );
		}
	}

	/**
	 * Discarding removes only the temporary paths it is given.
	 */
	public function test_discard(): void {
		$root   = TempDir::create();
		$staged = array(
			$root . '/a.txt' => Disk::stage( $root . '/a.txt', 'a' ),
			$root . '/b.txt' => '',
		);
		file_put_contents( $root . '/otro.tmp', 'another process' );
		Disk::discard( $staged );
		$this->assertSame( array( 'otro.tmp' ), self::names( $root ) );
	}

	/**
	 * A removal does not follow a link: the directory it points to is left
	 * whole.
	 */
	public function test_remove_does_not_follow_a_link(): void {
		$root = TempDir::project( array( 'fuera/a.txt' => 'a' ) );
		mkdir( $root . '/dentro' );
		symlink( $root . '/fuera', $root . '/dentro/enlace' );
		$this->assertTrue( Disk::remove( $root . '/dentro' ) );
		$this->assertFalse( file_exists( $root . '/dentro' ) && ! is_link( $root . '/dentro' ) );
		$this->assertSame( array( 'fuera', 'fuera/a.txt' ), self::names( $root ) );
	}

	/**
	 * A directory that cannot be emptied is not removed, and says so.
	 */
	public function test_remove_fails_when_a_child_stays(): void {
		$root = TempDir::project( array( 'd/a.txt' => 'a' ) );
		chmod( $root . '/d', 0555 );
		try {
			if ( is_writable( $root . '/d' ) ) {
				// Root removes anyway: there is no failure to check.
				$this->assertTrue( Disk::remove( $root . '/d' ) );
				return;
			}
			$this->assertFalse( Disk::remove( $root . '/d' ) );
			$this->assertFileExists( $root . '/d/a.txt' );
		} finally {
			chmod( $root . '/d', 0755 );
		}
		$this->assertTrue( Disk::remove( $root . '/d' ) );
	}

	/**
	 * The names under a directory, sorted.
	 *
	 * @param string $root The directory.
	 * @return list<string> Their paths relative to it.
	 */
	private static function names( string $root ): array {
		$names = array_keys( TempDir::files( $root ) );
		sort( $names, SORT_STRING );
		return $names;
	}
}
