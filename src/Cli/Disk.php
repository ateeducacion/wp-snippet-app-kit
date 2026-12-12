<?php
/**
 * What the subcommands that write in the host need of the disk.
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Cli;

/**
 * The primitive file operations of the CLI: reading a directory, writing a
 * file atomically, staging, discarding and removing without following links.
 *
 * Putting a staging in place, with its rollback, is Place's.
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
	 * @param array<string, string> $staged Destination => temporary path.
	 * @return list<array{string, string}> The destination and what happened, for each failure; empty when all were put.
	 */
	public static function commit( array $staged ): array {
		return Place::all( $staged );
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
		// A partial write leaves the temporary: nothing uses it, and its name says so.
		return strlen( $text ) === $written;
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
