<?php
/**
 * Loads the units in development.
 *
 * @package Aci
 */

foreach ( require __DIR__ . '/load-order.php' as $aci_unit ) {
	require_once __DIR__ . '/' . $aci_unit;
}
Aci\App::boot();
