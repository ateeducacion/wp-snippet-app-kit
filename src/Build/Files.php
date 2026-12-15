<?php
/**
 * Reading the files of a project.
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Build;

/**
 * Reads files without a warning when one is missing.
 */
final class Files {

	/**
	 * What a file with a carriage return is told (R-2.4.3).
	 */
	public const LINE_ENDS = 'tiene finales de línea CRLF o CR, y el bundle solo lleva LF; guárdelo con LF';

	/**
	 * Contents of a file, or false if it is not one or cannot be read.
	 *
	 * @param string $path Absolute path.
	 * @return string|false Its contents, `''` for an empty file, or false.
	 */
	public static function contents( string $path ): string|false {
		if ( ! is_file( $path ) || ! is_readable( $path ) ) {
			return false;
		}
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A file that cannot be read is a diagnostic of the caller.
		return @file_get_contents( $path );
	}

	/**
	 * Contents of a file, or nothing if it is not there or cannot be read:
	 * for the optional ones. Whoever needs to tell those apart uses
	 * contents().
	 *
	 * @param string $path Absolute path.
	 * @return string Its contents, or nothing.
	 */
	public static function read( string $path ): string {
		$contents = self::contents( $path );
		return false === $contents ? '' : $contents;
	}

	/**
	 * The line of the first carriage return of a text, which would leave
	 * CRLF lines in a bundle of LF lines (R-2.4.3).
	 *
	 * @param string $text Contents of a file.
	 * @return list<int> That line, or none without one.
	 */
	public static function line_ends( string $text ): array {
		$before = strstr( $text, "\r", true );
		return false === $before ? array() : array( substr_count( $before, "\n" ) + 1 );
	}

	/**
	 * A relative path without `.` segments, repeated slashes, a final one or
	 * a `..` after a name, so that `./img/`, `img/`, `x/../img` and `img` are
	 * the same. A `..` that goes above the start stays.
	 *
	 * @param string $path A relative path.
	 * @return string The same path, written one way.
	 */
	public static function normal( string $path ): string {
		$kept = array();
		foreach ( explode( '/', $path ) as $part ) {
			if ( '' === $part || '.' === $part ) {
				continue;
			}
			if ( '..' === $part && array() !== $kept && '..' !== $kept[ count( $kept ) - 1 ] ) {
				array_pop( $kept );
				continue;
			}
			$kept[] = $part;
		}
		return implode( '/', $kept );
	}

	/**
	 * Whether a path is a relative path of a project: not empty, with `/`,
	 * no control characters, and no `..` above where it starts.
	 *
	 * @param string $path The path.
	 * @return bool True if it is.
	 */
	public static function inside( string $path ): bool {
		$normal = self::normal( $path );
		return match ( true ) {
			'' === $path => false,
			str_starts_with( $path, '/' ), 1 === preg_match( '/^[A-Za-z]:/', $path ) => false,
			str_contains( $path, '\\' ) => false,
			1 === preg_match( '/[\x00-\x1F\x7F]/', $path ) => false,
			default => ! str_starts_with( $normal . '/', '../' ),
		};
	}

	/**
	 * The path of a file of a project, or nothing if it would leave it,
	 * through `..` or a link.
	 *
	 * The boundary is the directory given as root, not the project: a link
	 * that leaves it is rejected even if it stays in the project, because
	 * what is read is what that directory holds.
	 *
	 * @param string $root Absolute path of the project or of one of its directories.
	 * @param string $path A relative path.
	 * @return string The path under the root, or '' if it is not one.
	 */
	public static function confined( string $root, string $path ): string {
		$base = realpath( $root );
		return self::inside( $path ) && false !== $base && is_dir( $base ) ? self::beneath( $base, $path ) : '';
	}

	/**
	 * A relative path under a base, unless a part of it that is there
	 * resolves outside. Links and `..` are resolved in the order of the file
	 * system, not after a lexical normalization, which could hide one.
	 *
	 * @param string $base A real absolute path of a directory.
	 * @param string $path A relative path that inside() accepts.
	 * @return string The path under the base, or '' if a link leaves it.
	 */
	private static function beneath( string $base, string $path ): string {
		$prefix = $base;
		foreach ( explode( '/', $path ) as $part ) {
			$prefix = self::resolve( $base, $prefix, $part );
			if ( '' === $prefix ) {
				return '';
			}
		}
		return $prefix;
	}

	/**
	 * One part of a path, under a base: the part itself, the parent for
	 * `..`, or the link's target.
	 *
	 * @param string $base   A real absolute path of a directory.
	 * @param string $prefix What the earlier parts resolved to.
	 * @param string $part   The next part.
	 * @return string What it resolves to, or '' if it leaves the base.
	 */
	private static function resolve( string $base, string $prefix, string $part ): string {
		if ( '' === $part || '.' === $part ) {
			return $prefix;
		}
		if ( '..' === $part ) {
			return self::up( $base, $prefix );
		}
		$next = $prefix . '/' . $part;
		return ! file_exists( $next ) && ! is_link( $next ) ? $next : self::target( $base, $next );
	}

	/**
	 * The parent of a resolved path, if it is still under the base.
	 *
	 * @param string $base   A real absolute path of a directory.
	 * @param string $prefix A path under it.
	 * @return string The parent, or '' if it leaves the base.
	 */
	private static function up( string $base, string $prefix ): string {
		$up = dirname( $prefix );
		return $base === $up || str_starts_with( $up, $base . '/' ) ? $up : '';
	}

	/**
	 * What a path that is there resolves to, if it is still under the base.
	 *
	 * @param string $base A real absolute path of a directory.
	 * @param string $next The path.
	 * @return string Its target, or '' if it leaves the base or cannot be resolved.
	 */
	private static function target( string $base, string $next ): string {
		$real = realpath( $next );
		return false === $real || ( $base !== $real && ! str_starts_with( $real, $base . '/' ) ) ? '' : $real;
	}

	/**
	 * The names of the files of a directory that are not hidden, as
	 * `glob( '<dir>/*' )` gives them to the apps' packers, without its
	 * directories.
	 *
	 * @param string $dir Its path.
	 * @return array<int, string> Their names, in no order, or none if it does not exist.
	 */
	public static function names( string $dir ): array {
		return array_values( array_filter( self::entries( $dir ), static fn ( string $name ): bool => self::visible( $dir, $name ) ) );
	}

	/**
	 * The names of every entry of a directory, hidden ones included, sorted
	 * by bytes: the listing each caller filters its own way.
	 *
	 * @param string $dir Its path.
	 * @return list<string> Their names, or none if it does not exist.
	 */
	public static function entries( string $dir ): array {
		if ( ! is_dir( $dir ) ) {
			return array();
		}
		$names = array_keys( iterator_to_array( new \FilesystemIterator( $dir, \FilesystemIterator::KEY_AS_FILENAME | \FilesystemIterator::SKIP_DOTS ) ) );
		sort( $names, SORT_STRING );
		return $names;
	}

	/**
	 * Every file under a directory, recursively, relative to it. It does not
	 * follow a directory link, and hidden files and directories are entries
	 * like the rest: each caller decides what to leave out.
	 *
	 * @param string $dir Its path.
	 * @return list<string> Their paths relative to it, sorted by bytes, or
	 *                      none if it does not exist.
	 */
	public static function walk( string $dir ): array {
		if ( ! is_dir( $dir ) ) {
			return array();
		}
		$paths = array_map(
			static fn ( string $path ): string => substr( $path, strlen( $dir ) + 1 ),
			array_keys( iterator_to_array( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ) ) ) )
		);
		sort( $paths, SORT_STRING );
		return $paths;
	}

	/**
	 * Whether an entry of a directory is a file that is not hidden.
	 *
	 * @param string $dir  The directory.
	 * @param string $name The entry's name.
	 * @return bool True if it is.
	 */
	private static function visible( string $dir, string $name ): bool {
		return ! str_starts_with( $name, '.' ) && is_file( $dir . '/' . $name );
	}
}
