<?php
/**
 * What the subcommands that write in the host need of the disk.
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Cli;

/**
 * Files and directories written all or none (R-2.5.4): what a write makes
 * that was not there, writing a file, and removing what was made without
 * following links.
 */
final class Disk {

	/**
	 * What writing into a folder makes that was not there: the folder, or its
	 * parent if that is not there either.
	 *
	 * @param string $root   The project.
	 * @param string $folder The folder, two levels deep at most, relative to the project.
	 * @return string What, relative to the project, or nothing if the folder is there.
	 */
	public static function fresh( string $root, string $folder ): string {
		return file_exists( "{$root}/{$folder}" ) ? '' : ( file_exists( $root . '/' . dirname( $folder ) ) ? $folder : dirname( $folder ) );
	}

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
	 * Writes a file, and its directory if it is not there.
	 *
	 * @param string $path The file.
	 * @param string $text Its contents.
	 * @return bool Whether all of it was written.
	 */
	public static function put( string $path, string $text ): bool {
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- The directory may be there already.
		@mkdir( dirname( $path ), recursive: true );
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A file that cannot be written is a diagnostic, not a warning.
		return strlen( $text ) === @file_put_contents( $path, $text );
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
	 * Whether a path is a directory, not a link to one.
	 *
	 * @param string $path The path.
	 * @return bool Whether it is.
	 */
	private static function is_tree( string $path ): bool {
		return is_dir( $path ) && ! is_link( $path );
	}

	/**
	 * Removes a directory and what it holds.
	 *
	 * @param string $dir The directory.
	 * @return bool Whether it is gone.
	 */
	private static function rmdir( string $dir ): bool {
		array_map( static fn ( string $path ): bool => self::remove( $path ), self::entries( $dir ) );
		return rmdir( $dir );
	}
}
