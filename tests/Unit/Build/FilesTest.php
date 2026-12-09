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
	 * A file, an empty file and a missing one.
	 */
	public function test_read(): void {
		$root = TempDir::project(
			array(
				'a.txt' => 'a',
				'e.txt' => '',
			)
		);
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
	 * One way of writing a relative path; a `..` above the start stays.
	 */
	public function test_normal(): void {
		$this->assertSame(
			array( 'img', 'img', 'img', 'a/c', 'a/b', '../b', '../../a', '../../../a', '' ),
			array_map( Files::normal( ... ), array( './img/', 'img', 'x/../img', 'a/b/../c', 'a//b/.', 'a/../../b', '../../a', '../../../a', '' ) )
		);
	}
}
