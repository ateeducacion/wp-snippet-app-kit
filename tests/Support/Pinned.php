<?php
/**
 * The Node tools the Makefile pins.
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Tests\Support;

/**
 * Reads the versions of `make/common.mk`, which is where they are pinned, so
 * that a test that compares a recipe does not repeat the number: the expected
 * side comes from here, and the actual one from `make -n`, which resolves it.
 */
final class Pinned {

	/**
	 * The common Makefile.
	 */
	private const MAKEFILE = __DIR__ . '/../../make/common.mk';

	/**
	 * The version of a tool pinned there.
	 *
	 * @param string $name The Makefile variable, such as `WP_ENV_VERSION`.
	 * @return string Its value, `X.Y.Z`.
	 * @throws \RuntimeException If common.mk does not pin it.
	 */
	public static function version( string $name ): string {
		$mk = (string) file_get_contents( self::MAKEFILE );
		if ( 1 !== preg_match( '/^' . preg_quote( $name, '/' ) . ' := (\d+\.\d+\.\d+)$/m', $mk, $found ) ) {
			throw new \RuntimeException( "common.mk does not pin {$name}" );
		}
		return $found[1];
	}
}
