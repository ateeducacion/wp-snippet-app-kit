<?php
/**
 * Helpers.
 *
 * @package Eje
 */

namespace Eje;

/**
 * Wraps a text in bold.
 *
 * @param string $text Text.
 * @return string HTML.
 */
function eje_bold( string $text ): string {
	return '<b>' . $text . '</b>';
}

#[\Attribute]
final class Marker {
}
?>
