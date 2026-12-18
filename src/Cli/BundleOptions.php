<?php
/**
 * Options of the bundle command.
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Cli;

/**
 * One optional --check and any number of literal outputs (R-4.5.5).
 */
final class BundleOptions {

	/**
	 * Parses the command and its options.
	 *
	 * @param list<string> $args The command line.
	 * @return array{bool, list<string>}|null Check mode and outputs, or null unless this is a valid bundle command.
	 */
	public static function parse( array $args ): ?array {
		if ( 'bundle' !== ( $args[0] ?? '' ) ) {
			return null;
		}
		$only  = array();
		$check = false;
		foreach ( array_slice( $args, 1 ) as $arg ) {
			if ( '--check' === $arg && ! $check ) {
				$check = true;
			} elseif ( str_starts_with( $arg, '--only=' ) && '--only=' !== $arg ) {
				$only[] = substr( $arg, 7 );
			} else {
				return null;
			}
		}
		return array( $check, $only );
	}
}
