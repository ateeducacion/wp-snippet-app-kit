<?php
/**
 * Loads the units in development.
 *
 * @package Eje
 */

foreach ( require __DIR__ . '/load-order.php' as $eje_unit ) {
	require __DIR__ . '/' . $eje_unit;
}
