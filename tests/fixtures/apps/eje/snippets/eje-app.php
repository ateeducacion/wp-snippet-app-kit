<?php
/**
 * Snippet Name: EJE — Aplicativo de ejemplo
 * Description: Código generado desde src/Eje; no se edita a mano.
 * Scope: global
 * Priority: 15
 *
 * @package Eje
 * @version 1.2.0
 */

// phpcs:disable








namespace Eje\Meta;





defined( 'ABSPATH' ) || exit;




if ( \defined( 'EJE_BUNDLE_LOADED' ) ) {
	return;
}
\define( 'EJE_BUNDLE_LOADED', true );




if ( ! class_exists( 'Eje\Meta\Types', false ) ) {
final class Types {




	public const ITEM = 'eje_item';






	public static function all(): array {
		return array( self::ITEM );
	}
}
}

if ( PHP_VERSION_ID >= 80300 ) {



	if ( ! class_exists( 'Eje\Meta\Compat', false ) ) {
final class Compat {
	}
}
}








namespace Eje;







if ( ! function_exists( 'Eje\eje_bold' ) ) {
function eje_bold( string $text ): string {
	return '<b>' . $text . '</b>';
}
}

if ( ! class_exists( 'Eje\Marker', false ) ) {
#[\Attribute]
final class Marker {
}
}








namespace Eje;

interface Shape {
	const SIDES = 0;
}

enum Suit: string {
	case Hearts = 'h';
}








namespace Eje\PublicFront;




if ( ! class_exists( 'Eje\PublicFront\Assets', false ) ) {
final class Assets {






	private static array $inline = array();






	public static function set_inline( array $inline ): void {
		self::$inline = $inline;
	}
}
}








namespace Eje;




if ( ! class_exists( 'Eje\App', false ) ) {
final class App {






	public static int $boots = 0;




	public static function boot(): void {
		++self::$boots;
	}
}
}


\Eje\PublicFront\Assets::set_inline( array (
  'css/app.css' => '.eje-item {
	color: #333;
}
',
  'js/app.js' => 'document.body.classList.add( \'eje\' );
',
) );

if ( \class_exists( \Eje\App::class ) ) {
	\Eje\App::boot();
}

// phpcs:enable
