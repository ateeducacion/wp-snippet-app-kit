<?php
/**
 * Snippet Name: ACI — Aplicativo de prueba del workflow
 * Description: Código generado desde src/Aci; no se edita a mano.
 * Scope: global
 * Priority: 10
 *
 * @package Aci
 * @version 1.0.0
 */

// phpcs:disable








namespace Aci;





defined( 'ABSPATH' ) || exit;




if ( \defined( 'ACI_BUNDLE_LOADED' ) ) {
	return;
}
\define( 'ACI_BUNDLE_LOADED', true );




if ( ! class_exists( 'Aci\App', false ) ) {
final class App {




	public static function boot(): void {
		add_shortcode( 'aci_saludo', array( self::class, 'greeting' ) );
	}






	public static function greeting(): string {
		return 'Hola';
	}
}
}

if ( \class_exists( \Aci\App::class ) ) {
	\Aci\App::boot();
}

// phpcs:enable
