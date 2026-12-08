<?php
/**
 * Agreement between snippet-app.json and .wp-env.json.
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Manifest;

/**
 * Compares `.wp-env.json` with the manifest's `wp_env` (R-3.7).
 */
final class WpEnvCoherence {

	/**
	 * Names each value of `.wp-env.json` that disagrees with the manifest.
	 *
	 * @param string $mount      `wp_env.mount` of the manifest.
	 * @param int    $port       `wp_env.port`.
	 * @param int    $tests_port `wp_env.tests_port`.
	 * @param string $path       Path of `.wp-env.json`, for the diagnostics.
	 * @param string $json       Its contents.
	 * @return list<Diagnostic> One diagnostic per difference, sorted.
	 */
	public static function check( string $mount, int $port, int $tests_port, string $path, string $json ): array {
		try {
			$wp_env = json_decode( $json, true, flags: JSON_THROW_ON_ERROR );
		} catch ( \JsonException ) {
			return array( new Diagnostic( $path, 1, 'no es JSON válido' ) );
		}
		$expected = array(
			array( array( 'mappings', $mount ), './', 'wp_env.mount' ),
			array( array( 'port' ), $port, 'wp_env.port' ),
			array( array( 'testsPort' ), $tests_port, 'wp_env.tests_port' ),
		);
		return Diagnostic::sort(
			array_map(
				static fn ( array $item ): Diagnostic => new Diagnostic(
					$path,
					Diagnostic::pointer( '', ...$item[0] ),
					'debe ser ' . json_encode( $item[1], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES ) . ', como ' . $item[2] . ' en snippet-app.json'
				),
				array_filter( $expected, static fn ( array $item ): bool => self::at( $wp_env, $item[0] ) !== $item[1] )
			)
		);
	}

	/**
	 * Follows keys into decoded JSON.
	 *
	 * @param mixed        $value Decoded JSON.
	 * @param list<string> $keys  Keys to follow.
	 * @return mixed What is there, or null if there is nothing.
	 */
	private static function at( mixed $value, array $keys ): mixed {
		return array_reduce( $keys, static fn ( mixed $found, string $key ): mixed => is_array( $found ) ? ( $found[ $key ] ?? null ) : null, $value );
	}
}
