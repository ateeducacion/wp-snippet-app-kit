<?php
/**
 * Temporary directories for tests.
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Support;

/**
 * Creates directories under the system temp dir and removes them at shutdown.
 */
final class TempDir {

	/**
	 * Creates an empty directory.
	 *
	 * @return string Its absolute path, without symlinks.
	 */
	public static function create(): string {
		$path = sys_get_temp_dir() . '/snippet-app-kit-' . bin2hex( random_bytes( 6 ) );
		mkdir( $path, 0777, true );
		$real = (string) realpath( $path );
		register_shutdown_function( array( self::class, 'remove' ), $real );
		return $real;
	}

	/**
	 * Writes a file, creating its parent directories.
	 *
	 * @param string $path    Absolute path.
	 * @param string $content File content.
	 */
	public static function write( string $path, string $content ): void {
		if ( ! is_dir( dirname( $path ) ) ) {
			mkdir( dirname( $path ), 0777, true );
		}
		file_put_contents( $path, $content );
	}

	/**
	 * Removes a directory tree.
	 *
	 * @param string $path Absolute path.
	 */
	public static function remove( string $path ): void {
		if ( ! is_dir( $path ) ) {
			return;
		}
		$items = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $path, \FilesystemIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $items as $item ) {
			if ( $item instanceof \SplFileInfo ) {
				$item->isDir() && ! $item->isLink() ? rmdir( $item->getPathname() ) : unlink( $item->getPathname() );
			}
		}
		rmdir( $path );
	}
}
