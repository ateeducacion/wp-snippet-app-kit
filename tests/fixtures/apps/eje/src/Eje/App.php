<?php
/**
 * The app.
 *
 * @package Eje
 */

namespace Eje;

/**
 * Boots the app.
 */
final class App {

	/**
	 * How many times it booted.
	 *
	 * @var int
	 */
	public static int $boots = 0;

	/**
	 * Boots it.
	 */
	public static function boot(): void {
		++self::$boots;
	}
}
