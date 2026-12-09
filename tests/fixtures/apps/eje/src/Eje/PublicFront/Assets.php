<?php
/**
 * The assets inlined in the bundle.
 *
 * @package Eje
 */

namespace Eje\PublicFront;

/**
 * Keeps the inlined assets.
 */
final class Assets {

	/**
	 * Contents by path.
	 *
	 * @var array<string, string>
	 */
	private static array $inline = array();

	/**
	 * Receives the assets.
	 *
	 * @param array<string, string> $inline Contents by path.
	 */
	public static function set_inline( array $inline ): void {
		self::$inline = $inline;
	}
}
