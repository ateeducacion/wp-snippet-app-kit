<?php
/**
 * Tests of the project lock (R-2.5.4).
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Tests\Unit\Cli;

use PHPUnit\Framework\TestCase;
use SnippetAppKit\Cli\Disk;
use SnippetAppKit\Tests\Support\TempDir;

/**
 * The commands that write in a project wait for each other.
 */
final class LockTest extends TestCase {

	/**
	 * The example app, whose versioned bundles are the ones it generates.
	 */
	private const EJE = __DIR__ . '/../../fixtures/apps/eje';

	/**
	 * The CLI.
	 */
	private const BIN = __DIR__ . '/../../../bin/snippet-app';

	/**
	 * R-2.5.4: while one process holds the lock, another command of the same
	 * project does not write, and it writes once the lock is released.
	 */
	public function test_two_commands_do_not_write_at_once(): void {
		$root = TempDir::copy( (string) realpath( self::EJE ) );
		file_put_contents( $root . '/snippets/eje-app.php', 'viejo' );
		$lock    = Disk::lock( $root );
		$process = proc_open(
			array( PHP_BINARY, (string) realpath( self::BIN ), 'bundle' ),
			array(
				1 => array( 'file', '/dev/null', 'w' ),
				2 => array( 'file', '/dev/null', 'w' ),
			),
			$pipes,
			$root
		);
		$this->assertIsResource( $process );
		usleep( 400000 );
		$this->assertSame( 'viejo', (string) file_get_contents( $root . '/snippets/eje-app.php' ), 'while the lock is held nothing is written' );
		Disk::unlock( $lock );
		$this->assertSame( 0, proc_close( $process ) );
		$this->assertNotSame( 'viejo', (string) file_get_contents( $root . '/snippets/eje-app.php' ) );
	}

	/**
	 * A lock that cannot be opened is an error, not a run without a lock.
	 */
	public function test_lock_failure_is_reported(): void {
		$this->assertStringContainsString( 'snippet-app-', Disk::lock_path( '/no/existe' ) );
		$root = TempDir::create();
		$path = Disk::lock_path( $root );
		mkdir( $path );
		try {
			$this->expectException( \RuntimeException::class );
			$this->expectExceptionMessage( 'no se puede abrir el bloqueo' );
			Disk::lock( $root );
		} finally {
			rmdir( $path );
		}
	}
}
