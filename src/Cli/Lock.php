<?php
/**
 * The lock of a project, so its commands do not write at once.
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Cli;

/**
 * An exclusive lock of a project, by a file in the temporary directory.
 *
 * It serializes the kit's own commands. A process with unrestricted access to
 * the disk can still ignore it, and that is not what it protects from.
 */
final class Lock {

	/**
	 * Serializes every command that can write project files (R-2.5.4).
	 *
	 * @param string       $root The project.
	 * @param list<string> $args The command and its options.
	 * @return resource|null The lock, or null for a read-only command.
	 */
	public static function for_command( string $root, array $args ) {
		return in_array( $args[0] ?? '', array( 'bundle', 'init', 'skills:sync' ), true ) ? self::acquire( $root ) : null;
	}

	/**
	 * Takes the lock of a project, waiting for another process to release it.
	 *
	 * The lock is a file in the temporary directory, named after the real path
	 * of the project: every command of the project finds it and nothing is
	 * added to the project. It is never removed: a lock file that disappears
	 * while another process waits on it would let two in.
	 *
	 * It waits without a limit, because the kernel releases the lock when the
	 * process that holds it ends: a file left behind does not keep it, and the
	 * only wait is another command of this kit, which ends. A bounded wait
	 * would fail a long bundle or sync for no reason. This is not a security
	 * boundary: in a shared machine, a lock file of another user cannot be
	 * opened, and the message says which file it is.
	 *
	 * @param string $root The project.
	 * @return resource The lock, to give to release().
	 * @throws \RuntimeException If it cannot be taken.
	 */
	public static function acquire( string $root ) {
		$path = self::path( $root );
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A lock that cannot be opened is a diagnostic.
		$handle = @fopen( $path, 'c' );
		if ( false === $handle ) {
			throw new \RuntimeException( 'no se puede abrir el bloqueo ' . $path . '; si no hay otro comando en marcha, borre ese fichero' );
		}
		if ( ! flock( $handle, LOCK_EX ) ) {
			fclose( $handle );
			throw new \RuntimeException( 'no se puede bloquear ' . $path );
		}
		return $handle;
	}

	/**
	 * The lock file of a project.
	 *
	 * @param string $root The project.
	 * @return string Its path.
	 */
	public static function path( string $root ): string {
		$real = realpath( $root );
		return sys_get_temp_dir() . '/snippet-app-' . hash( 'sha256', false === $real ? $root : $real ) . '.lock';
	}

	/**
	 * Releases a lock.
	 *
	 * @param resource $handle The lock.
	 */
	public static function release( $handle ): void {
		flock( $handle, LOCK_UN );
		fclose( $handle );
	}
}
