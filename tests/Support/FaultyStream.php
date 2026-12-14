<?php
/**
 * A stream wrapper over the real disk that fails on demand.
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Support;

/**
 * `faulty:///abs/path` is `/abs/path` on the disk, except for the failures a
 * test turns on: a write that stops halfway, as on a full disk, and an
 * unlink or a rename that fails. It reaches the failures that a test cannot
 * make with permissions, without a seam in src/. link() never goes through a
 * wrapper, so it always fails here, as on a disk without hard links.
 *
 * Register it with on(), and remove it with
 * `stream_wrapper_unregister( 'faulty' )` in a `finally`.
 */
final class FaultyStream {

	/**
	 * Whether a write keeps only half of what it is given.
	 *
	 * @var bool
	 */
	public static bool $short_write = false;

	/**
	 * Whether unlink() fails.
	 *
	 * @var bool
	 */
	public static bool $fail_unlink = false;

	/**
	 * Whether rename() fails.
	 *
	 * @var bool
	 */
	public static bool $fail_rename = false;

	/**
	 * Set by PHP.
	 *
	 * @var resource|null
	 */
	public $context;

	/**
	 * The real file.
	 *
	 * @var resource|null
	 */
	private $handle;

	/**
	 * Registers the wrapper with no failure turned on.
	 */
	public static function on(): void {
		self::$short_write = false;
		self::$fail_unlink = false;
		self::$fail_rename = false;
		stream_wrapper_register( 'faulty', self::class );
	}

	/**
	 * The real path of a `faulty://` one.
	 *
	 * @param string $path The wrapped path.
	 * @return string The real one.
	 */
	private static function real( string $path ): string {
		return substr( $path, strlen( 'faulty://' ) );
	}

	/**
	 * Opens the real file.
	 *
	 * @param string $path The path.
	 * @param string $mode The mode.
	 * @return bool Whether it opened.
	 */
	public function stream_open( string $path, string $mode ): bool {
		$handle       = @fopen( self::real( $path ), $mode ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- As fopen() itself.
		$this->handle = false === $handle ? null : $handle;
		return null !== $this->handle;
	}

	/**
	 * Writes all of it, or half when a short write is on.
	 *
	 * @param string $data What.
	 * @return int How many bytes.
	 */
	public function stream_write( string $data ): int {
		$data = self::$short_write ? substr( $data, 0, intdiv( strlen( $data ), 2 ) ) : $data;
		return null === $this->handle ? 0 : (int) fwrite( $this->handle, $data );
	}

	/**
	 * Reads from the real file.
	 *
	 * @param int $count How many bytes at most.
	 * @return string|false What it read.
	 */
	public function stream_read( int $count ): string|false {
		return null === $this->handle ? false : fread( $this->handle, max( 1, $count ) );
	}

	/**
	 * Whether the real file is at its end.
	 *
	 * @return bool Whether it is.
	 */
	public function stream_eof(): bool {
		return null === $this->handle || feof( $this->handle );
	}

	/**
	 * Closes the real file.
	 */
	public function stream_close(): void {
		if ( null !== $this->handle ) {
			fclose( $this->handle );
		}
	}

	/**
	 * The stat of the open file, which copy() asks for.
	 *
	 * @return array<int|string, int>|false Its stat.
	 */
	public function stream_stat(): array|false {
		return null === $this->handle ? false : fstat( $this->handle );
	}

	/**
	 * The stat of a path, not following a link when asked.
	 *
	 * @param string $path  The path.
	 * @param int    $flags STREAM_URL_STAT_* flags.
	 * @return array<int|string, int>|false Its stat, or false if it is not there.
	 */
	public function url_stat( string $path, int $flags ): array|false {
		$real = self::real( $path );
		if ( ! file_exists( $real ) && ! is_link( $real ) ) {
			return false;
		}
		return 0 !== ( $flags & STREAM_URL_STAT_LINK ) ? lstat( $real ) : stat( $real );
	}

	/**
	 * Removes a file, unless that is set to fail.
	 *
	 * @param string $path The path.
	 * @return bool Whether it was removed.
	 */
	public function unlink( string $path ): bool {
		return ! self::$fail_unlink && @unlink( self::real( $path ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- As unlink() itself.
	}

	/**
	 * Renames, unless that is set to fail.
	 *
	 * @param string $from The old path.
	 * @param string $to   The new path.
	 * @return bool Whether it was renamed.
	 */
	public function rename( string $from, string $to ): bool {
		return ! self::$fail_rename && @rename( self::real( $from ), self::real( $to ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- As rename() itself.
	}
}
