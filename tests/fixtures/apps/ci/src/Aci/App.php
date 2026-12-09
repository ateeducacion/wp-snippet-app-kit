<?php
/**
 * The app.
 *
 * @package Aci
 */

namespace Aci;

/**
 * Boots the app.
 */
final class App {

	/**
	 * Boots it.
	 */
	public static function boot(): void {
		add_shortcode( 'aci_saludo', array( self::class, 'greeting' ) );
	}

	/**
	 * What the shortcode prints.
	 *
	 * @return string The greeting.
	 */
	public static function greeting(): string {
		return 'Hola';
	}
}
