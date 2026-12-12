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
 * Every write and rename is checked, a failed one undoes the rest, a
 * directory is never deleted to make room for a file, and a removal never
 * follows a link.
 *
 * The tests that need a failure of the disk make a directory read-only: as
 * root that does not stop a write, so they check what root does instead.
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
		mkdir( $root . '/readonly' );
		chmod( $root . '/readonly', 0555 );
		try {
			if ( ! is_writable( $root . '/readonly' ) ) {
				$this->assertFalse( Disk::put( $root . '/readonly/a.txt', 'a' ) );
			}
		} finally {
			chmod( $root . '/readonly', 0755 );
		}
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
	 * directory cannot be made or written.
	 */
	public function test_stage(): void {
		$root = TempDir::create();
		$temp = Disk::stage( $root . '/snippets/app.php', 'bundle' );
		$this->assertSame( 'bundle', (string) file_get_contents( $temp ) );
		$this->assertSame( $root . '/snippets', dirname( $temp ) );
		file_put_contents( $root . '/snippets/other.php', 'x' );
		file_put_contents( $root . '/blocked', 'x' );
		$this->assertSame( '', Disk::stage( $root . '/blocked/app.php', 'bundle' ) );

		mkdir( $root . '/readonly' );
		chmod( $root . '/readonly', 0555 );
		try {
			if ( is_writable( $root . '/readonly' ) ) {
				$this->assertNotSame( '', Disk::stage( $root . '/readonly/app.php', 'bundle' ) );
			} else {
				$this->assertSame( '', Disk::stage( $root . '/readonly/app.php', 'bundle' ) );
				$this->assertSame( array(), self::names( $root . '/readonly' ), 'the temporary of a failed write is removed' );
			}
		} finally {
			chmod( $root . '/readonly', 0755 );
		}
	}

	/**
	 * A commit replaces every destination and removes its temporary and old
	 * files.
	 */
	public function test_commit(): void {
		$root   = TempDir::project(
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
	 * A link is replaced, not followed: what it points to is kept.
	 */
	public function test_a_link_is_replaced(): void {
		$root = TempDir::project( array( 'target.txt' => 'target' ) );
		symlink( $root . '/target.txt', $root . '/link.txt' );
		$temp = Disk::stage( $root . '/link.txt', 'new' );
		$this->assertSame( array(), Disk::commit( array( $root . '/link.txt' => $temp ) ) );
		$this->assertFalse( is_link( $root . '/link.txt' ) );
		$this->assertSame( 'new', (string) file_get_contents( $root . '/link.txt' ) );
		$this->assertSame( 'target', (string) file_get_contents( $root . '/target.txt' ) );
	}

	/**
	 * A directory that was put is put back when a later destination fails.
	 */
	public function test_a_put_directory_is_put_back(): void {
		$root = TempDir::project(
			array(
				'x/SKILL.md' => 'old x',
				'y/y.txt'    => 'old y',
			)
		);
		$temp = $root . '/staged';
		mkdir( $temp );
		file_put_contents( $temp . '/new.txt', 'new' );
		$staged = array(
			$root . '/x'       => $temp,
			$root . '/y/y.txt' => Disk::stage( $root . '/y/y.txt', 'new y' ),
		);
		chmod( $root . '/y', 0555 );
		try {
			$problems = Disk::commit( $staged );
			if ( is_writable( $root . '/y' ) ) {
				$this->assertSame( array(), $problems );
				return;
			}
			$this->assertSame( $root . '/y/y.txt', $problems[0][0] );
			$this->assertSame( 'old x', (string) file_get_contents( $root . '/x/SKILL.md' ) );
			$this->assertSame( array( 'SKILL.md' ), self::names( $root . '/x' ) );
			$this->assertSame( 'old y', (string) file_get_contents( $root . '/y/y.txt' ) );
		} finally {
			chmod( $root . '/y', 0755 );
			array_map( 'unlink', self::entries( $root . '/y', '.', '.tmp' ) );
		}
	}

	/**
	 * R-2.5.4: a bundle is a regular file, so an existing directory is never
	 * moved aside and deleted for it: nothing changes, every file is kept,
	 * and no temporary is left.
	 */
	public function test_a_directory_is_not_replaced_by_a_file(): void {
		$root = TempDir::project( array( 'snippets/keep.txt' => 'keep' ) );
		mkdir( $root . '/snippets/app.php' );
		file_put_contents( $root . '/snippets/app.php/inside.txt', 'inside' );
		$temp = Disk::stage( $root . '/snippets/other.php', 'bundle' );
		$this->assertSame(
			array( array( $root . '/snippets/app.php', 'es un directorio, y no se sustituye por un fichero' ) ),
			Disk::commit( array( $root . '/snippets/app.php' => $temp ) )
		);
		$this->assertSame( 'inside', (string) file_get_contents( $root . '/snippets/app.php/inside.txt' ) );
		Disk::discard( array( $temp ) );
		$this->assertSame( array( 'app.php', 'app.php/inside.txt', 'keep.txt' ), self::names( $root . '/snippets' ) );
	}

	/**
	 * A directory is not put over a file either: the file is kept.
	 */
	public function test_a_file_is_not_replaced_by_a_directory(): void {
		$root = TempDir::project( array( 'skill.txt' => 'old' ) );
		mkdir( $root . '/stage' );
		file_put_contents( $root . '/stage/x', 'x' );
		$this->assertSame(
			array( array( $root . '/skill.txt', 'es un fichero, y no se sustituye por un directorio' ) ),
			Disk::commit( array( $root . '/skill.txt' => $root . '/stage' ) )
		);
		$this->assertSame( 'old', (string) file_get_contents( $root . '/skill.txt' ) );
	}

	/**
	 * Neither a fifo nor a destination that contains the temporary is a place
	 * for a write.
	 */
	public function test_other_kinds_are_rejected(): void {
		$root = TempDir::create();
		posix_mkfifo( $root . '/fifo', 0600 );
		$temp = Disk::stage( $root . '/a.txt', 'a' );
		$this->assertSame( array( array( $root, 'el destino contiene al temporal' ) ), Disk::commit( array( $root => $temp ) ) );
		$temp = Disk::stage( $root . '/a.txt', 'a' );
		$this->assertSame( array( array( $root . '/fifo', 'no es un fichero, un directorio ni un enlace' ) ), Disk::commit( array( $root . '/fifo' => $temp ) ) );
		$temp = Disk::stage( $root . '/a.txt', 'a' );
		$this->assertSame( array( array( '', 'no hay nada que poner' ) ), Disk::commit( array( '' => $temp ) ) );
	}

	/**
	 * A temporary that is gone is no thing to put, and it stops the commit
	 * before any destination changes.
	 */
	public function test_a_missing_temporary_is_rejected_before_writing(): void {
		$root = TempDir::project(
			array(
				'a.txt' => 'old a',
				'b.txt' => 'old b',
			)
		);
		$temp = Disk::stage( $root . '/a.txt', 'new a' );
		$gone = Disk::stage( $root . '/b.txt', 'new b' );
		unlink( $gone );
		$this->assertSame(
			array( array( $root . '/b.txt', 'no hay nada que poner' ) ),
			Disk::commit(
				array(
					$root . '/a.txt' => $temp,
					$root . '/b.txt' => $gone,
				)
			)
		);
		$this->assertSame( 'old a', (string) file_get_contents( $root . '/a.txt' ) );
		$this->assertSame( 'old b', (string) file_get_contents( $root . '/b.txt' ) );
		Disk::discard( array( $temp ) );
	}

	/**
	 * If one destination cannot be put, the ones already put are undone: the
	 * old contents come back.
	 */
	public function test_commit_undoes_the_rest(): void {
		$root   = TempDir::project(
			array(
				'a/a.txt' => 'old a',
				'b/b.txt' => 'old b',
			)
		);
		$staged = array(
			$root . '/a/a.txt' => Disk::stage( $root . '/a/a.txt', 'new a' ),
			$root . '/b/b.txt' => Disk::stage( $root . '/b/b.txt', 'new b' ),
		);
		chmod( $root . '/b', 0555 );
		try {
			$problems = Disk::commit( $staged );
			$this->assertSame( array( $root . '/b/b.txt', 'no se pudo guardar una copia de lo anterior' ), $problems[0] );
			$this->assertSame( 'old a', (string) file_get_contents( $root . '/a/a.txt' ) );
			$this->assertSame( 'old b', (string) file_get_contents( $root . '/b/b.txt' ) );
			$this->assertSame( array( 'a.txt' ), self::names( $root . '/a' ), 'no backup is left' );
		} finally {
			chmod( $root . '/b', 0755 );
			array_map( 'unlink', self::entries( $root . '/b', '.', '.tmp' ) );
		}
	}

	/**
	 * If a new file was put and a later one fails, the new one goes too: there
	 * was nothing to put back.
	 */
	public function test_commit_removes_a_new_file(): void {
		$root   = TempDir::create();
		$staged = array(
			$root . '/nuevo.txt'  => Disk::stage( $root . '/nuevo.txt', 'nuevo' ),
			$root . '/b/otro.txt' => Disk::stage( $root . '/b/otro.txt', 'otro' ),
		);
		chmod( $root . '/b', 0555 );
		try {
			$problems = Disk::commit( $staged );
			$this->assertSame( $root . '/b/otro.txt', $problems[0][0] );
			$this->assertFileDoesNotExist( $root . '/nuevo.txt' );
		} finally {
			chmod( $root . '/b', 0755 );
			array_map( 'unlink', self::entries( $root . '/b', '.', '.tmp' ) );
		}
	}

	/**
	 * A backup that cannot be put back is kept, and named: it is what is left
	 * to recover the old contents by hand.
	 */
	public function test_a_failed_restore_keeps_the_backup(): void {
		$root = TempDir::project(
			array(
				'x/SKILL.md' => 'old x',
				'y/y.txt'    => 'old y',
			)
		);
		$temp = $root . '/staged';
		mkdir( $temp . '/locked', 0777, true );
		file_put_contents( $temp . '/new.txt', 'new' );
		file_put_contents( $temp . '/locked/inside.txt', 'inside' );
		$staged = array(
			$root . '/x'       => $temp,
			$root . '/y/y.txt' => Disk::stage( $root . '/y/y.txt', 'new y' ),
		);
		chmod( $root . '/y', 0555 );
		chmod( $temp . '/locked', 0555 );
		try {
			$problems = Disk::commit( $staged );
			$restore  = array_values( array_filter( $problems, static fn ( array $problem ): bool => str_contains( $problem[1], 'no se pudo restaurar' ) ) );
			$this->assertCount( 1, $restore );
			$this->assertSame( $root . '/x', $restore[0][0] );
			$this->assertSame( 1, preg_match( '/lo anterior, que sigue en (.+)$/', $restore[0][1], $matches ) );
			$backup = $matches[1] ?? '';
			$this->assertNotSame( '', $backup );
			$this->assertDirectoryExists( $backup );
			$this->assertSame( 'old x', (string) file_get_contents( $backup . '/SKILL.md' ) );
		} finally {
			chmod( $root . '/y', 0755 );
			chmod( $root . '/x/locked', 0755 );
			array_map( 'unlink', self::entries( $root . '/y', '.', '.tmp' ) );
		}
	}

	/**
	 * A backup that cannot be removed after a good commit is named, not
	 * silently forgotten.
	 */
	public function test_a_failed_cleanup_is_reported(): void {
		$root = TempDir::project( array( 'x/SKILL.md' => 'old x' ) );
		chmod( $root . '/x', 0555 );
		$temp = $root . '/staged';
		mkdir( $temp );
		file_put_contents( $temp . '/new.txt', 'new' );
		try {
			$problems = Disk::commit( array( $root . '/x' => $temp ) );
			$this->assertCount( 1, $problems );
			$this->assertSame( $root . '/x', $problems[0][0] );
			$this->assertStringContainsString( 'no se pudo borrar el respaldo', $problems[0][1] );
			$this->assertSame( 'new', (string) file_get_contents( $root . '/x/new.txt' ) );
			$backups = self::entries( $root, '.x.', '.old' );
			$this->assertCount( 1, $backups );
			$this->assertSame( 'old x', (string) file_get_contents( $backups[0] . '/SKILL.md' ) );
		} finally {
			array_map(
				static function ( string $path ): bool {
					chmod( $path, 0755 );
					return Disk::remove( $path );
				},
				self::entries( $root, '.x.', '.old' )
			);
		}
	}

	/**
	 * Discarding removes only the temporary paths it is given, and names the
	 * ones it cannot remove.
	 */
	public function test_discard(): void {
		$root   = TempDir::create();
		$staged = array(
			$root . '/a.txt' => Disk::stage( $root . '/a.txt', 'a' ),
			$root . '/b.txt' => '',
		);
		file_put_contents( $root . '/otro.tmp', 'another process' );
		chmod( $root, 0555 );
		try {
			$left = is_writable( $root ) ? array() : $staged;
			$this->assertSame( array_values( array_filter( $left ) ), Disk::discard( $staged ) );
		} finally {
			chmod( $root, 0755 );
		}
		Disk::discard( $staged );
		$this->assertSame( array( 'otro.tmp' ), self::names( $root ) );
	}

	/**
	 * An empty directory is removed too.
	 */
	public function test_remove_an_empty_directory(): void {
		$root = TempDir::create();
		mkdir( $root . '/empty' );
		$this->assertTrue( Disk::remove( $root . '/empty' ) );
		$this->assertDirectoryDoesNotExist( $root . '/empty' );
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
	 * The paths under a directory whose name starts and ends as given.
	 *
	 * @param string $dir   The directory.
	 * @param string $start The start of the name.
	 * @param string $end   The end of it.
	 * @return list<string> Their paths.
	 */
	private static function entries( string $dir, string $start, string $end ): array {
		$names = array_filter( is_dir( $dir ) ? (array) scandir( $dir ) : array(), 'is_string' );
		return array_values(
			array_map(
				static fn ( string $name ): string => $dir . '/' . $name,
				array_filter(
					$names,
					static fn ( string $name ): bool => str_starts_with( $name, $start ) && str_ends_with( $name, $end )
				)
			)
		);
	}

	/**
	 * The names under a directory, sorted.
	 *
	 * @param string $root The directory.
	 * @return list<string> Their paths relative to it.
	 */
	private static function names( string $root ): array {
		if ( ! is_dir( $root ) ) {
			return array();
		}
		$names = array_keys( TempDir::files( $root ) );
		sort( $names, SORT_STRING );
		return $names;
	}
}
