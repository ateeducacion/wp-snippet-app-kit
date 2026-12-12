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
		$loaded   = array_merge(
			array(),
			...array_map(
				static fn ( string $kind ): array => array_map( static fn ( string $name ): array => array( self::KINDS[ $kind ] . ' ' . $name, self::exists( $plugin, $kind, $name ) ), self::names( $check, $kind ) ),
				array_keys( self::KINDS )
			)
		);
		$verdicts = $plugin->verdicts( strtoupper( $prefix ) );
		$failed   = count( array_filter( array_column( $loaded, 1 ), static fn ( bool $exists ): bool => ! $exists ) ) + count( array_filter( array_column( $verdicts, 1 ), static fn ( string $problem ): bool => '' !== $problem ) );
		$lines    = array_merge(
			array_map( static fn ( array $item ): string => self::first_pass( $item ), $loaded ),
			array_map( static fn ( array $verdict ): string => self::verdict( $verdict ), $verdicts )
		);
		return 0 === $failed ? array( $lines, false ) : array( array( ...$lines, sprintf( 'Fallan %d comprobación(es) de las de arriba.', $failed ) ), true );
	}

	/**
	 * The names asked for one kind of `check`, or none.
	 *
	 * @param array<string, list<string>> $check `check` of the manifest.
	 * @param string                      $kind  Its key.
	 * @return list<string> The names.
	 */
	private static function names( array $check, string $kind ): array {
		return $check[ $kind ] ?? array();
	}

	/**
	 * One line of the first pass.
	 *
	 * @param array{string, bool} $item What was checked: name, and whether it exists.
	 * @return string The line.
	 */
	private static function first_pass( array $item ): string {
		return ( $item[1] ? '✓' : '✗' ) . ' Primera pasada: ' . $item[0];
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
