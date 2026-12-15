<?php
/**
 * Tests for reading files and listing directories.
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Unit\Build;

use PHPUnit\Framework\TestCase;
use SnippetAppKit\Build\Files;
use SnippetAppKit\Tests\Support\TempDir;

/**
 * What is missing reads as empty; the caller reports it.
 */
final class FilesTest extends TestCase {

	/**
	 * A file, an empty file, a file that is `0`, a missing one, a directory
	 * and one that cannot be read: contents() tells them apart, and read()
	 * gives '' for all but the files.
	 */
	public function test_read(): void {
		$root = TempDir::project(
			array(
				'a.txt' => 'a',
				'e.txt' => '',
				'z.txt' => '0',
				'u.txt' => 'u',
			)
		);
		$this->assertSame( 'a', Files::contents( $root . '/a.txt' ) );
		$this->assertSame( '', Files::contents( $root . '/e.txt' ) );
		$this->assertSame( '0', Files::read( $root . '/z.txt' ) );
		$this->assertFalse( Files::contents( $root . '/missing.txt' ) );
		$this->assertFalse( Files::contents( $root ) );
		chmod( $root . '/u.txt', 0000 );
		try {
			// A stream wrapper cannot take the read permission away, so as
			// root the failure is not exercised: the file is read instead.
			$readable = is_readable( $root . '/u.txt' );
			$this->assertSame( $readable ? 'u' : false, Files::contents( $root . '/u.txt' ), $readable ? 'root reads anyway: the permission does not exercise the failure' : 'a file that cannot be read has no contents' );
			$this->assertSame( $readable ? 'u' : '', Files::read( $root . '/u.txt' ) );
		} finally {
			chmod( $root . '/u.txt', 0644 );
		}
		$this->assertSame( 'a', Files::read( $root . '/a.txt' ) );
		$this->assertSame( '', Files::read( $root . '/e.txt' ) );
		$this->assertSame( '', Files::read( $root . '/missing.txt' ) );
		$this->assertSame( '', Files::read( $root ) );
	}

	/**
	 * The names in a directory but the hidden ones, sorted by bytes whatever
	 * order the file system lists them in (R-2.4.1), and none for a missing one.
	 */
	public function test_names(): void {
		$files = array(
			'd/.h'     => 'h',
			'd/s/b.tx' => 'b',
		);
		foreach ( str_split( 'qwertyuiopASDFGHJKL' ) as $name ) {
			$files[ 'd/' . $name . '.txt' ] = $name;
		}
		$root  = TempDir::project( $files );
		$names = array_map( static fn ( string $name ): string => $name . '.txt', str_split( 'qwertyuiopASDFGHJKL' ) );
		sort( $names, SORT_STRING );
		$this->assertSame( $names, Files::names( $root . '/d' ) );
		$this->assertSame( array(), Files::names( $root . '/missing' ) );
	}

	/**
	 * Every entry of a directory, hidden ones and directories included,
	 * sorted by bytes; none for a missing one.
	 */
	public function test_entries(): void {
		$root = TempDir::project(
			array(
				'd/.h'    => 'h',
				'd/b.txt' => 'b',
				'd/a.txt' => 'a',
				'd/sub/x' => 'x',
			)
		);
		$this->assertSame( array( '.h', 'a.txt', 'b.txt', 'sub' ), Files::entries( $root . '/d' ) );
		$this->assertSame( array(), Files::entries( $root . '/missing' ) );
	}

	/**
	 * Every file under a directory, relative to it and sorted, hidden ones
	 * included, and a link to a directory is not followed.
	 */
	public function test_walk(): void {
		$root    = TempDir::project(
			array(
				'd/a.txt'       => 'a',
				'd/.h/b.txt'    => 'b',
				'd/sub/.hidden' => 'h',
				'd/sub/c.txt'   => 'c',
			)
		);
		$outside = TempDir::project( array( 'x.txt' => 'x' ) );
		symlink( $outside, $root . '/d/link' );
		$this->assertSame( array( '.h/b.txt', 'a.txt', 'link', 'sub/.hidden', 'sub/c.txt' ), Files::walk( $root . '/d' ) );
		$this->assertSame( array(), Files::walk( $root . '/missing' ) );
	}

	/**
	 * One way of writing a relative path; a `..` above the start stays.
	 */
	public function test_normal(): void {
		$this->assertSame(
			array( 'img', 'img', 'img', 'a/c', 'a/b', '../b', '../../a', '../../../a', '' ),
			array_map( Files::normal( ... ), array( './img/', 'img', 'x/../img', 'a/b/../c', 'a//b/.', 'a/../../b', '../../a', '../../../a', '' ) )
		);
	}

	/**
	 * A path of a project is relative, with `/`, without control characters,
	 * and does not go above where it starts.
	 */
	public function test_inside(): void {
		foreach ( array( 'a', 'a/b.php', './a', 'a/../b', '.github/x', 'a/./b', '.' ) as $path ) {
			$this->assertTrue( Files::inside( $path ), $path );
		}
		foreach ( array( '', '/a', 'C:/a', 'a\\b', "a\nb", '../a', 'a/../../b', '..' ) as $path ) {
			$this->assertFalse( Files::inside( $path ), $path );
		}
	}

	/**
	 * A path is confined when neither `..` nor a link of any part of it that
	 * is there takes it out of the project.
	 */
	public function test_confined(): void {
		$root    = TempDir::project( array( 'a/b.txt' => 'b' ) );
		$outside = TempDir::project( array( 'x.txt' => 'x' ) );
		symlink( $outside, $root . '/escape' );
		symlink( $root . '/a', $root . '/inside' );
		symlink( $root, $root . '/self' );
		symlink( $root . '/missing', $root . '/broken' );
		$base = (string) realpath( $root );
		$this->assertSame( $base . '/a/b.txt', Files::confined( $root, 'a/b.txt' ) );
		$this->assertSame( $base, Files::confined( $root, '.' ) );
		$this->assertSame( $base . '/a/b.txt', Files::confined( $root, './a/b.txt' ) );
		$this->assertSame( $base . '/a/b.txt', Files::confined( $root, 'a/../a/b.txt' ) );
		$this->assertSame( $base . '/missing/x', Files::confined( $root, 'missing/x' ) );
		$this->assertSame( $base . '/a/b.txt', Files::confined( $root, 'inside/b.txt' ) );
		$this->assertSame( $base . '/a/b.txt', Files::confined( $root, 'inside/../a/b.txt' ) );
		$this->assertSame( '', Files::confined( $root, 'escape/x.txt' ) );
		$this->assertSame( '', Files::confined( $root, 'escape/../a/b.txt' ), 'the link is resolved before the `..`' );
		$this->assertSame( '', Files::confined( $root, 'self/missing/../../x' ) );
		$this->assertSame( '', Files::confined( $root, 'broken/x.txt' ) );
		$this->assertSame( '', Files::confined( $root, '../x' ) );
		$this->assertSame( '', Files::confined( $root . '/missing', 'a' ) );
		$this->assertSame( '', Files::confined( $root . '/a/b.txt', 'a' ) );
	}
}
