<?php
/**
 * Snippet Name: EJE — Ayuda
 * Description: La pestaña de ayuda, con capturas.
 * Scope: front-end
 * Priority: 10
 *
 * @package Eje
 * @version 1.2.0
 */

// phpcs:disable

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'eje_help_html' ) ) {
	function eje_help_html(): string {
		return '<main>
	<h1>Ayuda</h1>
	<img alt="Portada" src="data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP4//8/AAX+Av6n1qSoAAAAAElFTkSuQmCC">
	<img alt="Ya incrustada" src="data:image/gif;base64,R0lGODlhAQABAAAAACw=">
</main>';
	}
}

// phpcs:enable
