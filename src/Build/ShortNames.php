<?php
/**
 * Short names that Code Snippets 3.9.6 takes for redeclarations (R-4.4.1).
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Build;

use SnippetAppKit\Manifest\Diagnostic;

/**
 * Finds the classes and functions of a bundle that share a short name.
 *
 * The validator of Code Snippets 3.9.6 keeps the short name of each named
 * class and of each function outside a class body, and rejects the snippet
 * when one comes back. A `class_exists()` only excuses the full name it
 * quotes, so `Evt\Admin\Page` and `Evt\PublicFront\Page` cannot share a
 * bundle, even on its first activation (inventory, "El validador de Code
 * Snippets").
 */
final class ShortNames {

	/**
	 * One diagnostic for each declaration whose short name came before.
	 *
	 * @param array<string, string> $units Contents of each unit that parses, by its path.
	 * @return list<Diagnostic> The problems, in the order of the units.
	 */
	public static function repeated( array $units ): array {
		$declared = array_merge( array(), ...array_map( static fn ( string $path, string $code ): array => self::declared( $path, $code ), array_keys( $units ), $units ) );
		// The validator keeps classes and functions in two lists.
		return array_merge(
			self::later( array_filter( $declared, static fn ( array $declaration ): bool => 'la clase' === $declaration[0] ) ),
			self::later( array_filter( $declared, static fn ( array $declaration ): bool => 'la función' === $declaration[0] ) )
		);
	}

	/**
	 * One diagnostic for each declaration of one kind whose name came before.
	 *
	 * @param array<int, array{string, string, string, int}> $declared Declarations of one kind, in order.
	 * @return list<Diagnostic> The problems.
	 */
	private static function later( array $declared ): array {
		$names  = array_map( static fn ( array $declaration ): string => $declaration[1], $declared );
		$firsts = array_flip( array_reverse( $names, true ) );
		return array_map(
			static fn ( int $i ): Diagnostic => new Diagnostic(
				$declared[ $i ][2],
				$declared[ $i ][3],
				$declared[ $i ][0] . ' `' . $declared[ $i ][1] . '` tiene el mismo nombre corto que la de ' . $declared[ $firsts[ $names[ $i ] ] ][2] . ':' . $declared[ $firsts[ $names[ $i ] ] ][3] . ', y Code Snippets 3.9.6, que compara nombres cortos, no dejaría guardar el bundle; cambie uno de los dos'
			),
			array_keys( array_diff_key( $names, array_flip( $firsts ) ) )
		);
	}

	/**
	 * The named classes and the functions outside class bodies of a unit.
	 *
	 * @param string $path Path of the unit.
	 * @param string $code Its contents, which parse.
	 * @return list<array{string, string, string, int}> Kind, short name, path and line of each.
	 */
	private static function declared( string $path, string $code ): array {
		$tokens = Tokens::parse( $code );
		// array_diff() keeps the keys, and each key is its token's index.
		$outside = array_diff( array_keys( $tokens ), Scopes::bodies( $tokens ), Scopes::imports( $tokens ) );
		$kinds   = array_filter( array_map( static fn ( int $i ): ?string => self::kind( $tokens[ $i ], isset( $outside[ $i ] ) ), array_keys( $tokens ) ) );
		$at      = array_keys( $kinds );
		$names   = array_filter( array_map( static fn ( int $i ): ?string => Tokens::function_name( $tokens, $i ), array_combine( $at, $at ) ) );
		return array_map( static fn ( int $i, string $name ): array => array( $kinds[ $i ], $name, $path, $tokens[ $i ]->line ), array_keys( $names ), $names );
	}

	/**
	 * What a token may declare.
	 *
	 * @param \PhpToken $token   A token of the unit.
	 * @param bool      $outside Whether it is outside class bodies and imports.
	 * @return string|null `la clase` for any `class`, `la función` for a
	 *                     `function` outside them, null for anything else.
	 *                     Anonymous classes and closures have no name.
	 */
	private static function kind( \PhpToken $token, bool $outside ): ?string {
		return match ( true ) {
			$token->is( T_CLASS ) => 'la clase',
			! $outside, ! $token->is( T_FUNCTION ) => null,
			default => 'la función',
		};
	}
}
