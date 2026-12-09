<?php
/**
 * A shape and a suit.
 *
 * @package Eje
 */

namespace Eje;

interface Shape {
	const SIDES = 0;
}

enum Suit: string {
	case Hearts = 'h';
}
