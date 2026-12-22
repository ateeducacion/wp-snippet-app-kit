<?php
/**
 * Input paths declared by the manifest.
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Build;

use SnippetAppKit\Manifest\Diagnostic;
use SnippetAppKit\Manifest\Field;

/**
 * Paths needed even when only some bundles are built (R-4.5.5).
 */
final class BundleInputs {

	/**
	 * The directories and files a manifest declares, which no output may
	 * touch.
	 *
	 * @param array<mixed>       $manifest The manifest.
	 * @param list<array<mixed>> $bundles  Its bundles.
	 * @return array{list<string>, list<string>, string} Protected directories, files and the writable snippets directory.
	 */
	public static function protected_paths( array $manifest, array $bundles ): array {
		$dirs  = array( Field::text( $manifest, 'source' ), 'assets' );
		$files = array( Field::text( $manifest, 'changelog' ), 'snippet-app.json', '.wp-env.json', ...Field::texts( $manifest, 'provision', array() ) );
		$count = count( $bundles );
		for ( $i = 0; $i < $count; $i++ ) {
			if ( 'html' !== Field::text( $bundles[ $i ], 'type' ) ) {
				continue;
			}
			$files[] = Field::text( $bundles[ $i ], 'html' );
			$dirs[]  = Field::text( $bundles[ $i ], 'images' );
		}
		$snippets = Field::optional( $manifest, 'snippets' );
		return array( $dirs, $files, null === $snippets ? '.' : Field::text( $snippets, 'dir' ) );
	}

	/**
	 * Whether the paths a bundle declares leave the project, without opening
	 * its files.
	 *
	 * @param string       $root     Absolute path of the project.
	 * @param array<mixed> $manifest The manifest.
	 * @param array<mixed> $bundle   One of its `bundles`.
	 * @param int          $i        Its index in `bundles`.
	 * @return list<Diagnostic> The problems.
	 */
	public static function outside( string $root, array $manifest, array $bundle, int $i ): array {
		$paths = array( Field::text( $manifest, 'source' ) );
		if ( 'html' === Field::text( $bundle, 'type' ) ) {
			$paths = array( Field::text( $bundle, 'html' ), Field::text( $bundle, 'images' ) );
		} elseif ( isset( $bundle['assets'] ) ) {
			foreach ( Field::texts( Field::object( $bundle, 'assets' ), 'dirs', array( 'css', 'js' ) ) as $dir ) {
				$paths[] = 'assets/' . $dir;
			}
		}
		$problems = array();
		if ( array() !== array_filter( $paths, static fn ( string $path ): bool => '' === Files::confined( $root, $path ) ) ) {
			$problems[] = new Diagnostic( 'snippet-app.json', Diagnostic::pointer( '', 'bundles', $i ), 'nombra un fichero que sale del proyecto' );
		}
		return $problems;
	}
}
