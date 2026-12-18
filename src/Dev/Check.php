<?php
/**
 * Whether the snippets survive Code Snippets.
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Dev;

/**
 * After syncing (R-6.9): first what `check` of the manifest asks to exist
 * once the snippets ran, then what Code Snippets says when it saves again
 * each snippet of the app, which runs its code a second time.
 */
final class Check {

	/**
	 * What each key of `check` is called.
	 */
	private const KINDS = array(
		'post_types' => 'tipo de contenido',
		'taxonomies' => 'taxonomía',
		'functions'  => 'función',
		'constants'  => 'constante',
		'classes'    => 'clase',
		'shortcodes' => 'shortcode',
	);

	/**
	 * The lines of the check, and whether it failed.
	 *
	 * @param Plugin                      $plugin Code Snippets.
	 * @param array<string, list<string>> $check  `check` of the manifest.
	 * @param string                      $prefix `prefix` of the manifest: the
	 *                                            snippets whose name starts with
	 *                                            it in capitals are checked.
	 * @return array{list<string>, bool} The lines, and whether it failed.
	 */
	public static function run( Plugin $plugin, array $check, string $prefix ): array {
		$lines  = array();
		$failed = 0;
		foreach ( self::KINDS as $kind => $label ) {
			foreach ( $check[ $kind ] ?? array() as $name ) {
				$exists  = self::exists( $plugin, $kind, $name );
				$lines[] = ( $exists ? '✓' : '✗' ) . ' Primera pasada: ' . $label . ' ' . $name;
				$failed += $exists ? 0 : 1;
			}
		}
		foreach ( $plugin->verdicts( strtoupper( $prefix ) ) as $verdict ) {
			$lines[] = self::verdict( $verdict );
			$failed += '' === $verdict[1] ? 0 : 1;
		}
		return 0 === $failed ? array( $lines, false ) : array( array( ...$lines, sprintf( 'Fallan %d comprobación(es) de las de arriba.', $failed ) ), true );
	}

	/**
	 * One line of what Code Snippets says.
	 *
	 * @param array{string, string} $verdict What was saved and the problem, if any.
	 * @return string The line.
	 */
	private static function verdict( array $verdict ): string {
		return '' === $verdict[1] ? '✓ ' . $verdict[0] : '✗ ' . $verdict[0] . ': ' . $verdict[1];
	}

	/**
	 * Whether one thing of `check` exists.
	 *
	 * @param Plugin $plugin Code Snippets.
	 * @param string $kind   Its key in `check`.
	 * @param string $name   Its name.
	 * @return bool Whether it exists.
	 */
	private static function exists( Plugin $plugin, string $kind, string $name ): bool {
		return match ( $kind ) {
			'functions' => function_exists( $name ),
			'constants' => defined( $name ),
			'classes' => class_exists( $name ) || interface_exists( $name ),
			default => $plugin->registered( $kind, $name ),
		};
	}
}
