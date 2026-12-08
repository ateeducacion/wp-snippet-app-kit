<?php
/**
 * Content types.
 *
 * @package Eje
 */

namespace Eje\Meta;

/**
 * The types the app registers.
 */
final class Types {

	/**
	 * Slug of the item type.
	 */
	public const ITEM = 'eje_item'; // Used by check.

	/**
	 * Every type.
	 *
	 * @return list<string> Slugs.
	 */
	public static function all(): array {
		return array( self::ITEM ); /* Only one for now. */
	}
}

if ( PHP_VERSION_ID >= 80300 ) {
	/**
	 * Declared only where it can be.
	 */
	final class Compat {
	}
}
