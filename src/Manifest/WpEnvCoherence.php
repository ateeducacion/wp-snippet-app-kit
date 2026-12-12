<?php
/**
 * Agreement between snippet-app.json and .wp-env.json.
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Manifest;

/**
 * Compares the configuration wp-env uses with the manifest's `wp_env` (R-3.7).
 *
 * The tool gives each environment the root options and lets `env.development`
 * and `env.tests` override them: the development site runs on
 * `env.development.port`, else `port`, else 8888; the tests site on
 * `env.tests.port`, else `testsPort`, else 8889; and each environment's
 * `mappings` are the root ones with its own on top
 * (packages/env/lib/config/post-process-config.js and merge-configs.js in
 * WordPress/gutenberg). The check follows those rules and names the key that
 * wp-env actually reads. A local `.wp-env.override.json` is not versioned and
 * is not read.
 */
final class WpEnvCoherence {

	/**
	 * Names each value that wp-env uses and that disagrees with the manifest.
	 *
	 * @param string    $mount      `wp_env.mount` of the manifest.
	 * @param int|float $port       `wp_env.port`, which JSON may write as `8888.0`.
	 * @param int|float $tests_port `wp_env.tests_port`.
	 * @param string    $path       Path of `.wp-env.json`, for the diagnostics.
	 * @param string    $json       Its contents.
	 * @return list<Diagnostic> One diagnostic per key to change, sorted.
	 */
	public static function check( string $mount, int|float $port, int|float $tests_port, string $path, string $json ): array {
		try {
			$wp_env = json_decode( $json, true, flags: JSON_THROW_ON_ERROR );
		} catch ( \JsonException ) {
			return array( new Diagnostic( $path, 1, 'no es JSON válido' ) );
		}
		$mapping = array( 'mappings', $mount );
		$checks  = array(
			array( self::source( $wp_env, 'development', array( 'port' ), array( 'port' ) ), 8888, $port, 'wp_env.port' ),
			array( self::source( $wp_env, 'tests', array( 'port' ), array( 'testsPort' ) ), 8889, $tests_port, 'wp_env.tests_port' ),
			array( self::source( $wp_env, 'development', $mapping, $mapping ), null, './', 'wp_env.mount' ),
			array( self::source( $wp_env, 'tests', $mapping, $mapping ), null, './', 'wp_env.mount' ),
		);
		$wrong   = array_filter( $checks, static fn ( array $check ): bool => self::wrong( $wp_env, $check ) );
		return Diagnostic::sort(
			array_combine(
				array_map( static fn ( array $check ): string => Diagnostic::pointer( '', ...$check[0] ), $wrong ),
				array_map(
					static fn ( array $check ): Diagnostic => new Diagnostic(
						$path,
						Diagnostic::pointer( '', ...$check[0] ),
						'debe ser ' . json_encode( $check[2], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES ) . ', como ' . $check[3] . ' en snippet-app.json'
					),
					$wrong
				)
			)
		);
	}

	/**
	 * Whether one value that wp-env uses disagrees with the manifest.
	 *
	 * @param mixed                                                                $wp_env Decoded `.wp-env.json`.
	 * @param array{list<string>, int|float|string|null, int|float|string, string} $check Keys to follow, the default, the expected value and the manifest's key.
	 * @return bool True if it disagrees.
	 */
	private static function wrong( mixed $wp_env, array $check ): bool {
		return ! self::agrees( self::at( $wp_env, $check[0] ) ?? $check[1], $check[2] );
	}

	/**
	 * Where wp-env reads an option of one environment: its own key if it has
	 * it, else the root one.
	 *
	 * @param mixed        $wp_env      Decoded `.wp-env.json`.
	 * @param string       $environment `development` or `tests`.
	 * @param list<string> $own         Keys of the option inside the environment.
	 * @param list<string> $root        Keys of the option at the root.
	 * @return list<string> Keys to follow from the root of `.wp-env.json`.
	 */
	private static function source( mixed $wp_env, string $environment, array $own, array $root ): array {
		$keys = array( 'env', $environment, ...$own );
		return null === self::at( $wp_env, $keys ) ? $root : $keys;
	}

	/**
	 * Whether wp-env's value means what the manifest says.
	 *
	 * Ports compare as numbers, so `8888.0` is 8888, and anything else, such
	 * as the text `"8888"`, falls to `default`. A mapping to `.` is the same
	 * directory as one to `./`.
	 *
	 * @param mixed            $value    Value wp-env uses, default included.
	 * @param int|float|string $expected The manifest's port, or `./` for the mount.
	 * @return bool True if they agree.
	 */
	private static function agrees( mixed $value, int|float|string $expected ): bool {
		return match ( true ) {
			is_string( $expected ) => is_string( $value ) && '.' === rtrim( $value, '/' ),
			is_int( $value ), is_float( $value ) => $value == $expected, // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- 8888 and 8888.0 are the same port.
			default => false,
		};
	}

	/**
	 * Follows keys into decoded JSON.
	 *
	 * @param mixed        $value Decoded JSON.
	 * @param list<string> $keys  Keys to follow.
	 * @return mixed What is there, or null if there is nothing.
	 */
	private static function at( mixed $value, array $keys ): mixed {
		return array_reduce( $keys, static fn ( mixed $found, string $key ): mixed => self::key( $found, $key ), $value );
	}

	/**
	 * One key of a decoded JSON value.
	 *
	 * @param mixed  $found The value so far.
	 * @param string $key   The key to follow.
	 * @return mixed What is there, or null if it is not an array or has no such key.
	 */
	private static function key( mixed $found, string $key ): mixed {
		return is_array( $found ) ? ( $found[ $key ] ?? null ) : null;
	}
}
