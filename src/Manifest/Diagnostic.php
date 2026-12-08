<?php
/**
 * A problem found in the project's input.
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Manifest;

/**
 * One diagnostic, printed as `path:location: message` (R-2.5.1).
 *
 * The location is a line number for source files and a JSON pointer for the
 * manifest. The path is relative to the project root and uses `/`.
 */
final class Diagnostic {

	/**
	 * Creates a diagnostic.
	 *
	 * @param string     $path     Path relative to the project root.
	 * @param int|string $location Line number, or JSON pointer in the manifest.
	 * @param string     $message  Message in Spanish, for a person.
	 */
	public function __construct(
		public readonly string $path,
		public readonly int|string $location,
		public readonly string $message
	) {
	}

	/**
	 * Formats the diagnostic for STDERR.
	 *
	 * @return string `path:location: message`, without a trailing newline.
	 */
	public function format(): string {
		return $this->path . ':' . $this->location . ': ' . $this->message;
	}

	/**
	 * Sorts diagnostics by path and then location, comparing bytes (R-2.5.3).
	 *
	 * Lines compare as numbers, so line 9 comes before line 10. Diagnostics at
	 * the same place keep the order in which they were found.
	 *
	 * @param list<self> $diagnostics Diagnostics in any order.
	 * @return list<self> The same diagnostics, sorted.
	 */
	public static function sort( array $diagnostics ): array {
		usort(
			$diagnostics,
			static fn ( self $a, self $b ): int => strcmp( self::sort_key( $a ), self::sort_key( $b ) )
		);
		return $diagnostics;
	}

	/**
	 * Key whose byte order is the diagnostic order.
	 *
	 * The NUL byte keeps `a` before `a/b`, and padding makes lines compare as
	 * numbers.
	 *
	 * @param self $diagnostic The diagnostic.
	 * @return string Path, NUL and padded line or JSON pointer.
	 */
	private static function sort_key( self $diagnostic ): string {
		$location = $diagnostic->location;
		return $diagnostic->path . "\0" . ( is_int( $location ) ? sprintf( '%020d', $location ) : $location );
	}
}
