<?php
/**
 * Putting a staging in its place, all or none.
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Cli;

/**
 * Replaces files and directories with their staged versions, keeping the old
 * ones until the whole set is in place, and undoing it if one fails.
 *
 * A regular file is replaced with one rename, which the file system does
 * atomically: the destination is never missing, and its old contents are kept
 * in a hard link until the whole commit is done. A directory or a link cannot
 * be replaced that way: it is moved aside first, so there is a moment when it
 * is not there, and it comes back if the commit fails.
 *
 * This is not a transaction of the file system. What all() guarantees: no
 * destination is changed until every one is checked; a failure puts back what
 * was already changed, as far as the disk allows, and names any backup it
 * could not put back; a directory is never deleted to make room for a regular
 * file. A process killed in the middle can leave a hidden `.old` file beside
 * its destination, which another run never deletes.
 */
final class Place {

	/**
	 * What a temporary may be put over, by the kind of the destination.
	 */
	private const OVER = array(
		'none' => array( 'file', 'dir' ),
		'file' => array( 'file' ),
		'dir'  => array( 'dir' ),
		'link' => array( 'file', 'dir' ),
	);

	/**
	 * How a message names each kind.
	 */
	private const NAME = array(
		'none'  => 'nada',
		'file'  => 'un fichero',
		'dir'   => 'un directorio',
		'link'  => 'un enlace',
		'other' => 'otra cosa',
	);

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
	public static function all( array $staged ): array {
		$problems = self::preflight( $staged );
		return array() === $problems ? self::apply( $staged ) : array_merge( $problems, self::left( $staged ) );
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
			'' === $path || ! in_array( $wanted, array( 'file', 'dir' ), true ) => array( array( $path, 'no hay nada que poner' ) ),
			str_starts_with( $temp, rtrim( $path, '/' ) . '/' ) => array( array( $path, 'el destino contiene al temporal' ) ),
			! in_array( $wanted, self::OVER[ $there ] ?? array(), true ) => array( array( $path, 'no se puede poner ' . self::NAME[ $wanted ] . ' sobre ' . self::NAME[ $there ] ) ),
			default => array(),
		};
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
		[ $backup, $problem ] = 'file' === self::kind( $path ) ? self::copy( $path ) : array( '', '' );
		if ( '' !== $problem ) {
			return array( false, '', $problem );
		}
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A name that cannot be put is a diagnostic.
		if ( @rename( $temp, $path ) ) {
			return array( true, $backup, '' );
		}
		// The destination is intact, and the backup is another name of the same
		// inode: renaming it over the destination would succeed and keep both,
		// so it is removed here, and the rollback has nothing to put back.
		return array( false, '', '' === $backup || Disk::remove( $backup ) ? 'no se pudo poner' : "no se pudo poner, y quedó el respaldo {$backup} sin borrar" );
	}

	/**
	 * Keeps the contents of a file, beside it, in another name of the same
	 * inode: its permissions and its dates come with it. Where there are no
	 * hard links, or the system refuses one to a file of another user, it is
	 * a copy, which keeps the contents only.
	 *
	 * @param string $path The file.
	 * @return array{string, string} The backup, and why it could not be made; a copy that stopped halfway is removed, or named.
	 */
	private static function copy( string $path ): array {
		$backup = Disk::temporary( $path, '.old' );
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A backup that cannot be made is a diagnostic.
		if ( @link( $path, $backup ) || @copy( $path, $backup ) ) {
			return array( $backup, '' );
		}
		$gone = ! file_exists( $backup ) || Disk::remove( $backup );
		return array( '', $gone ? 'no se pudo guardar una copia de lo anterior' : "no se pudo guardar una copia de lo anterior, y quedó {$backup} sin borrar" );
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
		$backup = Disk::temporary( $path, '.old' );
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
			return ! $placed || Disk::remove( $path ) ? array() : array( array( $path, 'no se pudo quitar lo nuevo' ) );
		}
		if ( is_dir( $path ) && ! Disk::remove( $path ) ) {
			return array( array( $path, "no se pudo quitar lo nuevo para restaurar lo anterior, que sigue en {$backup}" ) );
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
		return '' === $backup || Disk::remove( $backup ) ? array() : array( array( $path, "se escribió, pero no se pudo borrar el respaldo {$backup}" ) );
	}

	/**
	 * Removes the temporary paths of a staging, and says which are left.
	 *
	 * @param array<string, string> $staged Destination => temporary path.
	 * @return list<array{string, string}> The destination and the temporary that is left.
	 */
	private static function left( array $staged ): array {
		return array_map( static fn ( string $temp ): array => array( array_flip( $staged )[ $temp ] ?? $temp, "quedó el temporal {$temp} sin borrar" ), Disk::discard( $staged ) );
	}
}
