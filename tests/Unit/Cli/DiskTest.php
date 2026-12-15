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
use SnippetAppKit\Cli\Place;
use SnippetAppKit\Tests\Support\FaultyStream;
use SnippetAppKit\Tests\Support\TempDir;

/**
 * Every write and rename is checked, a failed one undoes the rest, a
 * directory is never deleted to make room for a file, and a removal never
 * follows a link.
 *
 * A failure of a write, a rename or an unlink is forced with FaultyStream.
 * The ones that go through rmdir() or readdir(), which a stream wrapper
 * cannot intercept, make a directory read-only instead: as root that stops
 * nothing, so they say so and check what root does.
 */
final class DiskTest extends TestCase {

	/**
	 * Writes a file into a directory that is not there, and fails when
	 * something that is not a directory is in the way.
	 */
	public function test_put(): void {
		$root = TempDir::create();
		$this->assertSame( '', Disk::put( $root . '/a/b/c.txt', 'c' ) );
		$this->assertSame( 'c', (string) file_get_contents( $root . '/a/b/c.txt' ) );
		$this->assertSame( '', Disk::put( $root . '/a/b/c.txt', 'otra' ) );
		$this->assertSame( 'otra', (string) file_get_contents( $root . '/a/b/c.txt' ) );
		file_put_contents( $root . '/a/b/d.txt', 'not a directory' );
		$this->assertSame( 'no se pudo escribir', Disk::put( $root . '/a/b/d.txt/e.txt', 'e' ) );
		mkdir( $root . '/dir' );
		file_put_contents( $root . '/dir/x', 'x' );
		$this->assertSame( 'no se pudo escribir', Disk::put( $root . '/dir', 'a file cannot go over a directory' ) );
		$this->assertSame( array( 'x' ), self::names( $root . '/dir' ) );
		FaultyStream::on();
		try {
			FaultyStream::$short_write = true;
			$this->assertSame( 'no se pudo escribir', Disk::put( "faulty://{$root}/a.txt", 'a' ), 'a write that stops halfway is a diagnostic' );
			$this->assertSame( array(), self::entries( $root, '.', '.tmp' ), 'the temporary of a failed write is removed' );
		} finally {
			FaultyStream::$short_write = false;
			stream_wrapper_unregister( 'faulty' );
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
		$temp = Disk::stage( $root . '/snippets/app.php', 'bundle' )[0];
		$this->assertSame( 'bundle', (string) file_get_contents( $temp ) );
		$this->assertSame( $root . '/snippets', dirname( $temp ) );
		file_put_contents( $root . '/snippets/other.php', 'x' );
		file_put_contents( $root . '/blocked', 'x' );
		$this->assertSame( '', Disk::stage( $root . '/blocked/app.php', 'bundle' )[0] );

		$before = self::names( $root . '/snippets' );
		FaultyStream::on();
		try {
			FaultyStream::$short_write = true;
			$this->assertSame( '', Disk::stage( "faulty://{$root}/snippets/app.php", 'bundle' )[0] );
			$this->assertSame( $before, self::names( $root . '/snippets' ), 'the temporary of a failed write is removed' );
		} finally {
			FaultyStream::$short_write = false;
			stream_wrapper_unregister( 'faulty' );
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
			$root . '/a.txt' => Disk::stage( $root . '/a.txt', 'new a' )[0],
			$root . '/b.txt' => Disk::stage( $root . '/b.txt', 'new b' )[0],
		);
		$this->assertSame( array(), Place::all( $staged ) );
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
		$temp = Disk::stage( $root . '/link.txt', 'new' )[0];
		$this->assertSame( array(), Place::all( array( $root . '/link.txt' => $temp ) ) );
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
		FaultyStream::on();
		try {
			$staged = array(
				$root . '/x'               => $temp,
				"faulty://{$root}/y/y.txt" => Disk::stage( "faulty://{$root}/y/y.txt", 'new y' )[0],
			);
			// The backup of y is a copy, which stops halfway.
			FaultyStream::$short_write = true;
			$problems                  = Place::all( $staged );
			$this->assertSame( "faulty://{$root}/y/y.txt", $problems[0][0] );
			$this->assertSame( 'no se pudo guardar una copia de lo anterior', $problems[0][1] );
			$this->assertSame( 'old x', (string) file_get_contents( $root . '/x/SKILL.md' ) );
			$this->assertSame( array( 'SKILL.md' ), self::names( $root . '/x' ) );
			$this->assertSame( 'old y', (string) file_get_contents( $root . '/y/y.txt' ) );
		} finally {
			FaultyStream::$short_write = false;
			stream_wrapper_unregister( 'faulty' );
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
		$temp = Disk::stage( $root . '/snippets/other.php', 'bundle' )[0];
		$this->assertSame(
			array( array( $root . '/snippets/app.php', 'no se puede poner un fichero sobre un directorio' ) ),
			Place::all( array( $root . '/snippets/app.php' => $temp ) )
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
			array( array( $root . '/skill.txt', 'no se puede poner un directorio sobre un fichero' ) ),
			Place::all( array( $root . '/skill.txt' => $root . '/stage' ) )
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
		$temp = Disk::stage( $root . '/a.txt', 'a' )[0];
		$this->assertSame( array( array( $root, 'el destino contiene al temporal' ) ), Place::all( array( $root => $temp ) ) );
		$temp = Disk::stage( $root . '/a.txt', 'a' )[0];
		$this->assertSame( array( array( $root . '/fifo', 'no se puede poner un fichero sobre otra cosa' ) ), Place::all( array( $root . '/fifo' => $temp ) ) );
		$temp = Disk::stage( $root . '/a.txt', 'a' )[0];
		$this->assertSame( array( array( '', 'no hay nada que poner' ) ), Place::all( array( '' => $temp ) ) );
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
		$temp = Disk::stage( $root . '/a.txt', 'new a' )[0];
		$gone = Disk::stage( $root . '/b.txt', 'new b' )[0];
		unlink( $gone );
		$this->assertSame(
			array( array( $root . '/b.txt', 'no hay nada que poner' ) ),
			Place::all(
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
		$root = TempDir::project(
			array(
				'a/a.txt' => 'old a',
				'b/b.txt' => 'old b',
			)
		);
		FaultyStream::on();
		try {
			$staged                    = array(
				$root . '/a/a.txt'         => Disk::stage( $root . '/a/a.txt', 'new a' )[0],
				"faulty://{$root}/b/b.txt" => Disk::stage( "faulty://{$root}/b/b.txt", 'new b' )[0],
			);
			FaultyStream::$short_write = true;
			$problems                  = Place::all( $staged );
			$this->assertSame( array( "faulty://{$root}/b/b.txt", 'no se pudo guardar una copia de lo anterior' ), $problems[0] );
			$this->assertSame( 'old a', (string) file_get_contents( $root . '/a/a.txt' ) );
			$this->assertSame( 'old b', (string) file_get_contents( $root . '/b/b.txt' ) );
			$this->assertSame( array( 'a.txt' ), self::names( $root . '/a' ), 'no backup is left' );
		} finally {
			FaultyStream::$short_write = false;
			stream_wrapper_unregister( 'faulty' );
			array_map( 'unlink', self::entries( $root . '/b', '.', '.tmp' ) );
		}
	}

	/**
	 * If a new file was put and a later one fails, the new one goes too: there
	 * was nothing to put back.
	 */
	public function test_commit_removes_a_new_file(): void {
		$root = TempDir::create();
		mkdir( $root . '/b' );
		FaultyStream::on();
		try {
			$staged                    = array(
				$root . '/nuevo.txt'          => Disk::stage( $root . '/nuevo.txt', 'nuevo' )[0],
				"faulty://{$root}/b/otro.txt" => Disk::stage( "faulty://{$root}/b/otro.txt", 'otro' )[0],
			);
			FaultyStream::$fail_rename = true;
			$problems                  = Place::all( $staged );
			$this->assertSame( "faulty://{$root}/b/otro.txt", $problems[0][0] );
			$this->assertSame( 'no se pudo poner', $problems[0][1] );
			$this->assertFileDoesNotExist( $root . '/nuevo.txt' );
		} finally {
			FaultyStream::$fail_rename = false;
			stream_wrapper_unregister( 'faulty' );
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
		mkdir( $temp );
		file_put_contents( $temp . '/new.txt', 'new' );
		FaultyStream::on();
		try {
			$staged = array(
				"faulty://{$root}/x"       => "faulty://{$root}/staged",
				"faulty://{$root}/y/y.txt" => Disk::stage( "faulty://{$root}/y/y.txt", 'new y' )[0],
			);
			// The copy of y stops halfway, and then the new x cannot be
			// removed through the wrapper: its backup cannot be put back.
			FaultyStream::$short_write = true;
			$problems                  = Place::all( $staged );
			$restore                   = array_values( array_filter( $problems, static fn ( array $problem ): bool => str_contains( $problem[1], 'que sigue en' ) ) );
			$this->assertCount( 1, $restore );
			$this->assertSame( "faulty://{$root}/x", $restore[0][0] );
			$this->assertSame( 1, preg_match( '/^no se pudo quitar lo nuevo para restaurar lo anterior, que sigue en (.+)$/', $restore[0][1], $matches ) );
			$backup = $matches[1] ?? '';
			$this->assertNotSame( '', $backup );
			$this->assertDirectoryExists( $backup );
			$this->assertSame( 'old x', (string) file_get_contents( $backup . '/SKILL.md' ) );
		} finally {
			FaultyStream::$short_write = false;
			stream_wrapper_unregister( 'faulty' );
		}
	}

	/**
	 * A backup that cannot be removed after a good commit is named, not
	 * silently forgotten.
	 */
	public function test_a_failed_cleanup_is_reported(): void {
		$root = TempDir::project( array( 'x/SKILL.md' => 'old x' ) );
		$temp = $root . '/staged';
		mkdir( $temp );
		file_put_contents( $temp . '/new.txt', 'new' );
		FaultyStream::on();
		try {
			$problems = Place::all( array( "faulty://{$root}/x" => "faulty://{$root}/staged" ) );
			$this->assertCount( 1, $problems );
			$this->assertSame( "faulty://{$root}/x", $problems[0][0] );
			$this->assertStringContainsString( 'no se pudo borrar el respaldo', $problems[0][1] );
			$this->assertSame( 'new', (string) file_get_contents( $root . '/x/new.txt' ) );
			$backups = self::entries( $root, '.x.', '.old' );
			$this->assertCount( 1, $backups );
			$this->assertSame( 'old x', (string) file_get_contents( $backups[0] . '/SKILL.md' ) );
		} finally {
			stream_wrapper_unregister( 'faulty' );
			array_map( array( Disk::class, 'remove' ), self::entries( $root, '.x.', '.old' ) );
		}
	}

	/**
	 * A write that stops halfway, as on a full disk, removes its temporary
	 * file, and names it when that cannot be removed either; a rename that
	 * fails removes it too. Nothing is ever put in place.
	 */
	public function test_a_failed_write_removes_its_temporary(): void {
		$root = TempDir::create();
		FaultyStream::on();
		try {
			FaultyStream::$short_write = true;
			$this->assertSame( 'no se pudo escribir', Disk::put( "faulty://{$root}/a.txt", 'abcdef' ) );
			$this->assertSame( array( '', 'no se pudo escribir' ), Disk::stage( "faulty://{$root}/b.txt", 'abcdef' ) );
			$this->assertSame( array(), self::names( $root ) );

			FaultyStream::$fail_unlink = true;
			$problem                   = Disk::put( "faulty://{$root}/a.txt", 'abcdef' );
			$this->assertSame( 1, preg_match( '/^no se pudo escribir, y quedó el temporal faulty:\/\/(.+) sin borrar$/', $problem, $matches ) );
			$this->assertNotSame( 'abcdef', (string) file_get_contents( $matches[1] ?? '' ), 'the temporary that is left is the partial one' );
			unlink( $matches[1] ?? '' );

			FaultyStream::$short_write = false;
			FaultyStream::$fail_unlink = false;
			FaultyStream::$fail_rename = true;
			$this->assertSame( 'no se pudo escribir', Disk::put( "faulty://{$root}/a.txt", 'abcdef' ) );
			$this->assertSame( array(), self::names( $root ) );
		} finally {
			stream_wrapper_unregister( 'faulty' );
		}
	}

	/**
	 * A file whose replacement fails before it changes keeps no backup: the
	 * backup is another name of the same file, which a rename of one over
	 * the other would keep, so it is removed instead.
	 */
	public function test_a_failed_replacement_leaves_no_backup(): void {
		$root = TempDir::project(
			array(
				'a.txt' => 'old a',
				'b.txt' => 'old b',
			)
		);
		$temp = Disk::stage( $root . '/a.txt', 'new' )[0];
		// The second rename finds the temporary gone, after the destination
		// has its backup.
		$problems = Place::all(
			array(
				$root . '/a.txt' => $temp,
				$root . '/b.txt' => $temp,
			)
		);
		$this->assertSame( array( array( $root . '/b.txt', 'no se pudo poner' ) ), $problems );
		$this->assertSame( 'old a', (string) file_get_contents( $root . '/a.txt' ) );
		$this->assertSame( 'old b', (string) file_get_contents( $root . '/b.txt' ) );
		$this->assertSame( array( 'a.txt', 'b.txt' ), self::names( $root ), 'no backup or temporary is left' );
	}

	/**
	 * A directory that cannot be moved aside is not replaced, and nothing
	 * else changes.
	 */
	public function test_a_directory_that_cannot_be_moved_aside(): void {
		$root = TempDir::project( array( 'ro/x/SKILL.md' => 'old x' ) );
		$temp = $root . '/staged';
		mkdir( $temp );
		file_put_contents( $temp . '/new.txt', 'new' );
		FaultyStream::on();
		try {
			FaultyStream::$fail_rename = true;
			$this->assertSame( array( array( "faulty://{$root}/ro/x", 'no se pudo apartar lo anterior' ) ), Place::all( array( "faulty://{$root}/ro/x" => $temp ) ) );
			$this->assertSame( array( 'ro', 'ro/x', 'ro/x/SKILL.md' ), self::names( $root ) );
		} finally {
			FaultyStream::$fail_rename = false;
			stream_wrapper_unregister( 'faulty' );
		}
	}

	/**
	 * A new directory that a rollback cannot remove is named, not left
	 * silently.
	 */
	public function test_a_new_directory_that_stays_is_reported(): void {
		$root = TempDir::create();
		$temp = $root . '/staged';
		mkdir( $temp . '/locked', 0777, true );
		file_put_contents( $temp . '/locked/inside.txt', 'inside' );
		mkdir( $root . '/b' );
		$staged = array(
			$root . '/nuevo'      => $temp,
			$root . '/b/otro.txt' => Disk::stage( $root . '/b/otro.txt', 'otro' )[0],
		);
		chmod( $root . '/b', 0555 );
		chmod( $temp . '/locked', 0555 );
		try {
			if ( is_writable( $root . '/b' ) ) {
				// Root removes anyway, and rmdir() has no stream wrapper: the
				// permission does not exercise the failure, only the happy path.
				$this->assertSame( array(), Place::all( $staged ) );
				return;
			}
			$problems = Place::all( $staged );
			$this->assertSame( $root . '/b/otro.txt', $problems[0][0] );
			$this->assertContains( array( $root . '/nuevo', 'no se pudo quitar lo nuevo' ), $problems );
		} finally {
			chmod( $root . '/b', 0755 );
			if ( is_dir( $root . '/nuevo/locked' ) ) {
				chmod( $root . '/nuevo/locked', 0755 );
			}
			array_map( 'unlink', self::entries( $root . '/b', '.', '.tmp' ) );
		}
	}

	/**
	 * Discarding removes only the temporary paths it is given, and names the
	 * ones it cannot remove.
	 */
	public function test_discard(): void {
		$root = TempDir::create();
		file_put_contents( $root . '/otro.tmp', 'another process' );
		FaultyStream::on();
		try {
			$staged                    = array(
				$root . '/a.txt' => Disk::stage( "faulty://{$root}/a.txt", 'a' )[0],
				$root . '/b.txt' => '',
			);
			FaultyStream::$fail_unlink = true;
			$this->assertSame( array_values( array_filter( $staged ) ), Disk::discard( $staged ) );
			FaultyStream::$fail_unlink = false;
			Disk::discard( $staged );
			$this->assertSame( array( 'otro.tmp' ), self::names( $root ) );
		} finally {
			FaultyStream::$fail_unlink = false;
			stream_wrapper_unregister( 'faulty' );
		}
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
	 * A directory that cannot be read is not removed, and says so instead of
	 * throwing: the caller names what is left.
	 */
	public function test_remove_fails_on_an_unreadable_directory(): void {
		$root = TempDir::project( array( 'd/priv/a.txt' => 'a' ) );
		chmod( $root . '/d/priv', 0000 );
		try {
			if ( is_readable( $root . '/d/priv' ) ) {
				// Root reads anyway, and readdir() has no stream wrapper: the
				// permission does not exercise the failure, only the happy path.
				$this->assertTrue( Disk::remove( $root . '/d' ) );
				return;
			}
			$this->assertFalse( Disk::remove( $root . '/d' ) );
			$this->assertDirectoryExists( $root . '/d/priv' );
		} finally {
			if ( is_dir( $root . '/d/priv' ) ) {
				chmod( $root . '/d/priv', 0755 );
			}
		}
	}

	/**
	 * Where a hard link is refused, the backup is a copy: the commit still
	 * puts the new file, and a rollback still puts the old one back. Where
	 * the copy is refused too, nothing changes, and it says so.
	 */
	public function test_a_backup_is_a_copy_without_hard_links(): void {
		$root = TempDir::project(
			array(
				'a.txt' => 'old a',
				'b.txt' => 'old b',
			)
		);
		FaultyStream::on();
		try {
			// link() never goes through a stream wrapper. copy() does up to PHP
			// 8.5; PHP 8.6 opens both paths as local files, and fails.
			$copies = @copy( "faulty://{$root}/b.txt", "faulty://{$root}/c.txt" ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A probe of what this PHP does.
			if ( is_file( $root . '/c.txt' ) ) {
				unlink( $root . '/c.txt' );
			}
			$temp = Disk::stage( "faulty://{$root}/a.txt", 'new a' )[0];
			if ( ! $copies ) {
				$this->assertSame( array( array( "faulty://{$root}/a.txt", 'no se pudo guardar una copia de lo anterior' ) ), Place::all( array( "faulty://{$root}/a.txt" => $temp ) ) );
				$this->assertSame( 'old a', (string) file_get_contents( $root . '/a.txt' ) );
				$this->assertSame( array( 'a.txt', 'b.txt' ), self::names( $root ) );
				return;
			}
			$this->assertSame( array(), Place::all( array( "faulty://{$root}/a.txt" => $temp ) ) );
			$this->assertSame( 'new a', (string) file_get_contents( $root . '/a.txt' ) );
			$this->assertSame( array( 'a.txt', 'b.txt' ), self::names( $root ) );

			$temp     = Disk::stage( "faulty://{$root}/a.txt", 'newer a' )[0];
			$problems = Place::all(
				array(
					"faulty://{$root}/a.txt" => $temp,
					"faulty://{$root}/b.txt" => $temp,
				)
			);
			$this->assertSame( array( array( "faulty://{$root}/b.txt", 'no se pudo poner' ) ), $problems );
			$this->assertSame( 'new a', (string) file_get_contents( $root . '/a.txt' ) );
			$this->assertSame( array( 'a.txt', 'b.txt' ), self::names( $root ) );
		} finally {
			stream_wrapper_unregister( 'faulty' );
		}
	}

	/**
	 * A directory that cannot be emptied is not removed, and says so.
	 */
	public function test_remove_fails_when_a_child_stays(): void {
		$root = TempDir::project( array( 'd/a.txt' => 'a' ) );
		chmod( $root . '/d', 0555 );
		try {
			if ( is_writable( $root . '/d' ) ) {
				// Root removes anyway, and rmdir() has no stream wrapper: the
				// permission does not exercise the failure, only the happy path.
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
