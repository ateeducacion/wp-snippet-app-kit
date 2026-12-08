<?php
/**
 * The version of a bundle, from the app's CHANGELOG.
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Build;

use SnippetAppKit\Manifest\Diagnostic;

/**
 * Reads the first `## [X.Y.Z]` heading (R-4.2.2).
 */
final class ChangelogVersion {

	/**
	 * The version of the bundle.
	 *
	 * @param string $path      Path of the CHANGELOG, for the diagnostic.
	 * @param string $changelog Its contents.
	 * @return array{string, list<Diagnostic>} The version, or an empty string
	 *                                         and the diagnostic.
	 */
	public static function read( string $path, string $changelog ): array {
		return 1 === preg_match( '/^## \[(\d+\.\d+\.\d+)\]/m', $changelog, $match )
			? array( $match[1], array() )
			: array( '', array( new Diagnostic( $path, 1, 'no tiene ningún encabezado `## [X.Y.Z]` del que sacar la versión del bundle; `## [Unreleased]` no cuenta' ) ) );
	}
}
