<?php
/**
 * What the subcommands that write in the host need of the disk.
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Cli;

/**
 * Files and directories written all or none (R-2.5.4).
 *
 * A regular file is replaced with one rename, which the file system does
 * atomically: the destination is never missing, and its old contents are kept
 * in a hard link until the whole commit is done. A directory or a link cannot
 * be replaced that way: it is moved aside first, so there is a moment when it
 * is not there, and it comes back if the commit fails.
 *
 * This is not a transaction of the file system. What commit() guarantees: no
 * destination is changed until every one is checked; a failure puts back what
 * was already changed, as far as the disk allows, and names any backup it
 * could not put back; a directory is never deleted to make room for a regular
 * file. A process killed in the middle can leave a hidden `.old` file beside
 * its destination, which another run never deletes.
 */
final class Disk {

	/**
	 * The entries of a directory.
	 *
	 * @param string $dir The directory.
	 * @return array<string> Their paths, none if it is not there.
	 */
	public static function entries( string $dir ): array {
		/**
		 * With CURRENT_AS_PATHNAME, each entry is its path.
		 *
		 * @var array<string> $paths
		 */
		$paths = is_dir( $dir ) ? iterator_to_array( new \FilesystemIterator( $dir, \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::CURRENT_AS_PATHNAME ) ) : array();
		return $paths;
	}

	/**
	 * Makes a directory, and its parents, if it is not there.
	 *
	 * @param string $dir The directory.
	 * @return bool Whether it is there afterwards.
	 */
	public static function make( string $dir ): bool {
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- It may be there already, or something that is not a directory may be in the way.
		return is_dir( $dir ) || @mkdir( $dir, 0777, true );
	}

	/**
	 * Writes a file, and its directory if it is not there, all or none: a
	 * unique temporary file beside it, then over it (R-2.5.4).
	 *
	 * @param string $path The file.
	 * @param string $text Its contents.
	 * @return bool Whether all of it was written.
	 */
	public static function put( string $path, string $text ): bool {
		$temp = self::temporary( $path, '.tmp' );
		return self::make( dirname( $path ) ) && self::raw( $temp, $text ) && self::move( $temp, $path );
	}

	/**
	 * A path for a temporary file or directory beside another one: in its
	 * directory, hidden, with a token no other process has.
	 *
	 * @param string $path   The destination.
	 * @param string $suffix What it ends with, such as `.tmp` or `.old`.
	 * @return string The temporary path.
	 */
	public static function temporary( string $path, string $suffix ): string {
		return dirname( $path ) . '/.' . basename( $path ) . '.' . bin2hex( random_bytes( 8 ) ) . $suffix;
	}

	/**
	 * Writes a text into a temporary file beside its destination.
	 *
	 * @param string $path The destination.
	 * @param string $text The contents.
	 * @return string The temporary file, or nothing if it could not be written.
	 */
	public static function stage( string $path, string $text ): string {
		$temp = self::temporary( $path, '.tmp' );
		return self::make( dirname( $path ) ) && self::raw( $temp, $text ) ? $temp : '';
	}

	/**
	 * Puts each staged file or directory in its place, all or none.
	 *
	 * Every destination is checked first, so an incompatible one changes
	 * nothing. Then each is put, and the first failure stops the rest and
	 * undoes what was done.
	 *
	 * @param array<string, string> $staged Destination => temporary path.
	 * @return list<array{string, string}> The destination and what happened, for each failure: the first is the one that stopped the commit, the rest are rollbacks or removals that also failed; empty when all were put. The staged temporaries are consumed: renamed, or removed and named if they could not be.
	 */
	public static function commit( array $staged ): array {
		$problems = self::preflight( $staged );
		return array() === $problems ? self::apply( $staged ) : array_merge( $problems, self::left( $staged ) );
	}

	/**
	 * Removes the temporary files or directories of a staging that will not
	 * be put in place. Only those it is given: another process has its own.
	 *
	 * @param array<int|string, string> $staged Temporary paths, by anything.
	 * @return list<string> The ones that are still there.
	 */
	public static function discard( array $staged ): array {
		return array_values( array_filter( $staged, self::leftover( ... ) ) );
	}

	/**
	 * Takes the lock of a project, waiting for another process to release it.
	 *
	 * The lock is a file in the temporary directory, named after the real path
	 * of the project: every command of the project finds it and nothing is
	 * added to the project. It is never removed: a lock file that disappears
	 * while another process waits on it would let two in. This serializes the
	 * kit's own commands; a process with unrestricted access to the disk can
	 * still ignore the lock, and that is not what it protects from.
	 *
	 * @param string $root The project.
	 * @return resource The lock, to give to unlock().
	 * @throws \RuntimeException If it cannot be taken.
	 */
	public static function lock( string $root ) {
		$path = self::lock_path( $root );
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A lock that cannot be opened is a diagnostic.
		$handle = @fopen( $path, 'c' );
		if ( false === $handle ) {
			throw new \RuntimeException( 'no se puede abrir el bloqueo ' . $path );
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
	public static function lock_path( string $root ): string {
		$real = realpath( $root );
		return sys_get_temp_dir() . '/snippet-app-' . hash( 'sha256', false === $real ? $root : $real ) . '.lock';
	}

	/**
	 * Releases a lock.
	 *
	 * @param resource $handle The lock.
	 */
	public static function unlock( $handle ): void {
		flock( $handle, LOCK_UN );
		fclose( $handle );
	}

	/**
	 * Removes a file, a link or a directory and what it holds, if it is
	 * there, without following links.
	 *
	 * @param string $path What.
	 * @return bool Whether it was there and is gone.
	 */
	public static function remove( string $path ): bool {
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Nothing there is nothing to remove.
		return self::is_tree( $path ) ? self::rmdir( $path ) : @unlink( $path );
	}

	/**
	 * Writes a file without a temporary one: the caller has a unique path.
	 *
	 * @param string $path The file.
	 * @param string $text Its contents.
	 * @return bool Whether all of it was written.
	 */
	private static function raw( string $path, string $text ): bool {
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A file that cannot be made is a diagnostic, and `x` never reuses another process's.
		$handle = @fopen( $path, 'xb' );
		if ( false === $handle ) {
			return false;
		}
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A write that fails is a diagnostic.
		$written = @fwrite( $handle, $text );
		fclose( $handle );
		if ( strlen( $text ) === $written ) {
			return true;
		}
		self::remove( $path );
		return false;
	}

	/**
	 * Puts a written temporary file over its destination, and removes it if
	 * it cannot.
	 *
	 * @param string $temp The temporary file.
	 * @param string $path The destination.
	 * @return bool Whether it was put.
	 */
	private static function move( string $temp, string $path ): bool {
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A name that cannot be put is a diagnostic.
		if ( @rename( $temp, $path ) ) {
			return true;
		}
		self::remove( $temp );
		return false;
	}

	/**
	 * What is at a path.
	 *
	 * @param string $path The path.
	 * @return 'none'|'file'|'dir'|'link'|'other' Its kind; `other` is a fifo, a socket or a device.
	 */
	private static function kind( string $path ): string {
		return match ( true ) {
			is_link( $path ) => 'link',
			is_dir( $path ) => 'dir',
			is_file( $path ) => 'file',
			file_exists( $path ) => 'other',
			default => 'none',
		};
	}

	/**
	 * Checks every destination before anything is changed.
	 *
	 * @param array<string, string> $staged Destination => temporary path.
	 * @return list<array{string, string}> The destination and what is wrong, if anything.
	 */
	private static function preflight( array $staged ): array {
		$paths    = array_keys( $staged );
		$count    = count( $paths );
		$problems = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$problems = array_merge( $problems, self::compatible( $paths[ $i ], $staged[ $paths[ $i ] ] ) );
		}
		return $problems;
	}

	/**
	 * Whether a temporary file or directory can take the place of a
	 * destination, and the problem if it cannot.
	 *
	 * A regular file only goes where there is a regular file or nothing, a
	 * directory only where there is a directory or nothing, and a link may be
	 * replaced by either: it is the link that goes, not what it points to.
	 *
	 * @param string $path The destination.
	 * @param string $temp The temporary path.
	 * @return list<array{string, string}> The problem, if there is one.
	 */
	private static function compatible( string $path, string $temp ): array {
		$wanted = self::kind( $temp );
		$there  = self::kind( $path );
		return match ( true ) {
			'' === $path, ! in_array( $wanted, array( 'file', 'dir' ), true ) => array( array( $path, 'no hay nada que poner' ) ),
			str_starts_with( $temp, rtrim( $path, '/' ) . '/' ) => array( array( $path, 'el destino contiene al temporal' ) ),
			'other' === $there => array( array( $path, 'no es un fichero, un directorio ni un enlace' ) ),
			'dir' === $there && 'dir' !== $wanted => array( array( $path, 'es un directorio, y no se sustituye por un fichero' ) ),
			'file' === $there && 'file' !== $wanted => array( array( $path, 'es un fichero, y no se sustituye por un directorio' ) ),
			default => array(),
		};
	}

	/**
	 * Puts every staged path, and undoes what was done if one fails.
	 *
	 * @param array<string, string> $staged Destination => temporary path, already checked.
	 * @return list<array{string, string}> The failures, empty when all were put.
	 */
	private static function apply( array $staged ): array {
		$paths   = array_keys( $staged );
		$count   = count( $paths );
		$backups = array();
		$placed  = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$path                      = $paths[ $i ];
			[ $ok, $backup, $problem ] = self::place( $path, $staged[ $path ] );
			$backups[ $path ]          = $backup;
			$placed[ $path ]           = $ok;
			if ( ! $ok ) {
				return array_merge( array( array( $path, $problem ) ), self::rollback( $backups, $placed ), self::left( $staged ) );
			}
		}
		return self::settled( $backups );
	}

	/**
	 * Puts a staged file or directory in its place.
	 *
	 * @param string $path The destination.
	 * @param string $temp The temporary path.
	 * @return array{bool, string, string} Whether it was put, where the old one is, and why not.
	 */
	private static function place( string $path, string $temp ): array {
		return in_array( self::kind( $path ), array( 'dir', 'link' ), true ) ? self::swap( $path, $temp ) : self::over( $path, $temp );
	}

	/**
	 * Puts a file over a file, or where there is none, with one rename: the
	 * destination is never missing.
	 *
	 * @param string $path The destination.
	 * @param string $temp The temporary file.
	 * @return array{bool, string, string} Whether it was put, where the old one is, and why not.
	 */
	private static function over( string $path, string $temp ): array {
		$backup = 'file' === self::kind( $path ) ? self::copy( $path ) : '';
		if ( null === $backup ) {
			return array( false, '', 'no se pudo guardar una copia de lo anterior' );
		}
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A name that cannot be put is a diagnostic.
		if ( @rename( $temp, $path ) ) {
			return array( true, $backup, '' );
		}
		// The destination is intact: the backup goes back with a rename of the
		// rollback, which reports it if that fails.
		return array( false, $backup, 'no se pudo poner' );
	}

	/**
	 * Keeps the contents of a file, beside it, in another name of the same
	 * inode: its permissions and its dates come with it.
	 *
	 * @param string $path The file.
	 * @return string|null The backup, or null if it could not be made.
	 */
	private static function copy( string $path ): ?string {
		$backup = self::temporary( $path, '.old' );
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A backup that cannot be made is a diagnostic.
		return @link( $path, $backup ) ? $backup : null;
	}

	/**
	 * Puts a directory, or a link, in its place: the old one is moved aside,
	 * the new one is moved in, and the old one is removed only when all is
	 * done. There is a moment when the destination is not there.
	 *
	 * @param string $path The destination.
	 * @param string $temp The temporary directory or link.
	 * @return array{bool, string, string} Whether it was put, where the old one is, and why not.
	 */
	private static function swap( string $path, string $temp ): array {
		$backup = self::temporary( $path, '.old' );
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A name that cannot be moved is a diagnostic.
		if ( ! @rename( $path, $backup ) ) {
			return array( false, '', 'no se pudo apartar lo anterior' );
		}
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A name that cannot be put is a diagnostic.
		return @rename( $temp, $path ) ? array( true, $backup, '' ) : array( false, $backup, 'no se pudo poner lo nuevo' );
	}

	/**
	 * Puts back what was changed, the last one first.
	 *
	 * @param array<string, string> $backups Destination => its backup, nothing if it had none.
	 * @param array<string, bool>   $placed  Whether each destination was put.
	 * @return list<array{string, string}> The failures, each with the backup that is left.
	 */
	private static function rollback( array $backups, array $placed ): array {
		$paths    = array_keys( $backups );
		$problems = array();
		for ( $i = count( $paths ) - 1; $i >= 0; $i-- ) {
			$problems = array_merge( $problems, self::restore( $paths[ $i ], $backups[ $paths[ $i ] ], $placed[ $paths[ $i ] ] ?? false ) );
		}
		return $problems;
	}

	/**
	 * Puts a backup back, or removes what was put when there was none. For a
	 * file it is one rename over the new one; for a directory, the new one
	 * goes first.
	 *
	 * @param string $path   The destination.
	 * @param string $backup Its backup, nothing if it had none.
	 * @param bool   $placed Whether the new one was put.
	 * @return list<array{string, string}> The failure, with the backup that is left, if it cannot.
	 */
	private static function restore( string $path, string $backup, bool $placed ): array {
		if ( '' === $backup ) {
			if ( $placed ) {
				self::remove( $path );
			}
			return array();
		}
		if ( is_dir( $path ) ) {
			self::remove( $path );
		}
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A backup that cannot be put back is reported.
		return @rename( $backup, $path ) ? array() : array( array( $path, "no se pudo restaurar lo anterior, que sigue en {$backup}" ) );
	}

	/**
	 * Removes the backups of a commit that went well.
	 *
	 * @param array<string, string> $backups Destination => its backup, nothing if it had none.
	 * @return list<array{string, string}> The failure of each backup that could not be removed.
	 */
	private static function settled( array $backups ): array {
		return array_merge( ...array_map( static fn ( string $path, string $backup ): array => self::forget( $path, $backup ), array_keys( $backups ), $backups ) );
	}

	/**
	 * Removes one backup.
	 *
	 * @param string $path   The destination, for the message.
	 * @param string $backup Its backup, nothing if it had none.
	 * @return list<array{string, string}> The failure, if it cannot be removed.
	 */
	private static function forget( string $path, string $backup ): array {
		return '' === $backup || self::remove( $backup ) ? array() : array( array( $path, "se escribió, pero no se pudo borrar el respaldo {$backup}" ) );
	}

	/**
	 * Removes the temporary paths of a staging, and says which are left.
	 *
	 * @param array<string, string> $staged Destination => temporary path.
	 * @return list<array{string, string}> The destination and the temporary that is left.
	 */
	private static function left( array $staged ): array {
		return array_map( static fn ( string $temp ): array => array( self::destination( $staged, $temp ), "quedó el temporal {$temp} sin borrar" ), self::discard( $staged ) );
	}

	/**
	 * The destination of a temporary path.
	 *
	 * @param array<string, string> $staged Destination => temporary path.
	 * @param string                $temp   One of them.
	 * @return string Its destination, or itself if it is not one.
	 */
	private static function destination( array $staged, string $temp ): string {
		return array_flip( $staged )[ $temp ] ?? $temp;
	}

	/**
	 * Whether a temporary path could not be removed and is still there.
	 *
	 * @param string $temp The path.
	 * @return bool Whether it is.
	 */
	private static function leftover( string $temp ): bool {
		return ! self::remove( $temp ) && ( file_exists( $temp ) || is_link( $temp ) );
	}

	/**
	 * Whether a path is a directory, not a link to one.
	 *
	 * @param string $path The path.
	 * @return bool Whether it is.
	 */
	private static function is_tree( string $path ): bool {
		return is_dir( $path ) && ! is_link( $path );
	}

	/**
	 * Removes a directory and what it holds, and only if all of it goes.
	 *
	 * @param string $dir The directory.
	 * @return bool Whether it is gone.
	 */
	private static function rmdir( string $dir ): bool {
		$removed = array_map( static fn ( string $path ): bool => self::remove( $path ), self::entries( $dir ) );
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A directory that cannot be removed is a diagnostic.
		return array() === array_filter( $removed, static fn ( bool $ok ): bool => ! $ok ) && @rmdir( $dir );
	}
}
