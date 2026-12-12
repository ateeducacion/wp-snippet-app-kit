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
 * Every write, rename and removal is checked: a caller never hears that
 * something was written when it was not. A temporary path is unique and
 * beside its destination, so two processes never share one, and a file that
 * was already there is kept until its replacement is in place, with a
 * rollback if a later one fails. A removal never follows a link.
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
		return is_dir( $dir ) || @mkdir( $dir, 0777, true ) || is_dir( $dir );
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
	 * Each destination is moved aside first, so the old one is kept until the
	 * new one is there; if any fails, those already put are undone. This is
	 * not a transaction of the file system: a failure while undoing leaves
	 * the destination named as failed.
	 *
	 * @param array<string, string> $staged Destination => temporary path.
	 * @return list<string> The destinations that could not be put, after undoing the rest; none if all were.
	 */
	public static function commit( array $staged ): array {
		$paths   = array_keys( $staged );
		$count   = count( $paths );
		$backups = array();
		$placed  = array();
		$failed  = array();
		for ( $i = 0; $i < $count; $i++ ) {
			[ $ok, $backup ]         = self::place( $paths[ $i ], $staged[ $paths[ $i ] ] );
			$backups[ $paths[ $i ] ] = $backup;
			$placed[ $paths[ $i ] ]  = $ok;
			$failed                  = $ok ? $failed : array( ...$failed, $paths[ $i ] );
		}
		return array() === $failed ? self::settled( $backups ) : self::undo( $backups, $placed, $failed );
	}

	/**
	 * Removes the temporary files or directories of a staging that will not
	 * be put in place. Only those it is given: another process has its own.
	 *
	 * @param array<int|string, string> $staged Temporary paths, by anything.
	 */
	public static function discard( array $staged ): void {
		array_map( static fn ( string $temp ): bool => self::remove( $temp ), array_filter( $staged, static fn ( string $temp ): bool => '' !== $temp ) );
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
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A file that cannot be written is a diagnostic, not a warning.
		if ( strlen( $text ) === @file_put_contents( $path, $text, LOCK_EX ) ) {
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
	 * Moves the old destination aside and the temporary one into it.
	 *
	 * @param string $path The destination.
	 * @param string $temp The temporary one.
	 * @return array{bool, string} Whether it was put there, and where the old one is (nothing if there was none or it could not be moved).
	 */
	private static function place( string $path, string $temp ): array {
		$backup = self::backup( $path );
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A name that cannot be put is a diagnostic.
		return array( null !== $backup && @rename( $temp, $path ), $backup ?? '' );
	}

	/**
	 * Moves the destination aside, if it is there.
	 *
	 * @param string $path The destination.
	 * @return string|null Where it is, nothing if there was nothing, or null if it could not be moved.
	 */
	private static function backup( string $path ): ?string {
		if ( ! file_exists( $path ) && ! is_link( $path ) ) {
			return '';
		}
		$backup = self::temporary( $path, '.old' );
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A name that cannot be moved is a diagnostic.
		return @rename( $path, $backup ) ? $backup : null;
	}

	/**
	 * Removes the old files of a commit that went well.
	 *
	 * @param array<string, string> $backups Where the old one of each destination is, nothing if there was none.
	 * @return list<string> None.
	 */
	private static function settled( array $backups ): array {
		array_map( static fn ( string $backup ): bool => self::remove( $backup ), array_filter( $backups, static fn ( string $backup ): bool => '' !== $backup ) );
		return array();
	}

	/**
	 * Puts back what was there and removes what was put.
	 *
	 * @param array<string, string> $backups Where the old one of each destination is, nothing if there was none.
	 * @param array<string, bool>   $placed  Whether each destination was put.
	 * @param list<string>          $failed  The destinations that were not.
	 * @return list<string> The same failures.
	 */
	private static function undo( array $backups, array $placed, array $failed ): array {
		$paths = array_keys( $backups );
		for ( $i = count( $paths ) - 1; $i >= 0; $i-- ) {
			self::restore( $paths[ $i ], $backups[ $paths[ $i ] ], $placed[ $paths[ $i ] ] );
		}
		return $failed;
	}

	/**
	 * Undoes one destination of a commit.
	 *
	 * @param string $path   The destination.
	 * @param string $backup Where its old one is, nothing if there was none.
	 * @param bool   $placed Whether it was put.
	 */
	private static function restore( string $path, string $backup, bool $placed ): void {
		if ( $placed ) {
			self::remove( $path );
		}
		if ( '' !== $backup ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A backup that cannot be put back is the failure already reported.
			@rename( $backup, $path );
		}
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
