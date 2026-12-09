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
 * Finds the classes and functions of a bundle that share a short name, or a
 * full name but for case.
 *
 * The validator of Code Snippets 3.9.6 keeps the short name of each named
 * class and of each function outside a class body, and rejects the snippet
 * when one comes back. A `class_exists()` only excuses the full name it
 * quotes, so `Evt\Admin\Page` and `Evt\PublicFront\Page` cannot share a
 * bundle, even on its first activation (inventory, "El validador de Code
 * Snippets").
 *
 * PHP does not tell `Evt\helper` from `Evt\Helper`, and neither do the guards:
 * without them the second would stop PHP, and with them it is skipped.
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
	 * One diagnostic for each declaration of one kind whose name came before:
	 * the same short name, or the same full name but for case.
	 *
	 * @param array<int, array{string, string, string, int, string}> $declared Declarations of one kind, in order.
	 * @return list<Diagnostic> The problems.
	 */
	private static function later( array $declared ): array {
		$names       = array_map( static fn ( array $declaration ): string => $declaration[1], $declared );
		$fulls       = array_map( static fn ( array $declaration ): string => $declaration[4], $declared );
		$firsts      = array_flip( array_reverse( $names, true ) );
		$full_firsts = array_flip( array_reverse( $fulls, true ) );
		$short       = array_diff_key( $names, array_flip( $firsts ) );
		return array_merge(
			array_map(
				static fn ( int $i ): Diagnostic => self::problem( $declared[ $i ], $declared[ $firsts[ $names[ $i ] ] ], 'tiene el mismo nombre corto que la de %s, y Code Snippets 3.9.6, que compara nombres cortos, no dejaría guardar el bundle; cambie uno de los dos' ),
				array_keys( $short )
			),
			array_map(
				static fn ( int $i ): Diagnostic => self::problem( $declared[ $i ], $declared[ $full_firsts[ $fulls[ $i ] ] ], 'se llama como la de %s salvo por las mayúsculas, y como PHP no las distingue, la guarda del bundle se saltaría la segunda; cambie uno de los dos' ),
				array_keys( array_diff_key( $fulls, array_flip( $full_firsts ), $short ) )
			)
		);
	}

	/**
	 * The problem of a declaration whose name came before.
	 *
	 * @param array{string, string, string, int, string} $later   The declaration.
	 * @param array{string, string, string, int, string} $earlier The one it repeats.
	 * @param string                                     $message What is wrong, with `%s` for where the earlier one is.
	 * @return Diagnostic The problem, where the later one is.
	 */
	private static function problem( array $later, array $earlier, string $message ): Diagnostic {
		return new Diagnostic( $later[2], $later[3], $later[0] . ' `' . $later[1] . '` ' . sprintf( $message, $earlier[2] . ':' . $earlier[3] ) );
	}

	/**
	 * The named classes and the functions outside class bodies of a unit.
	 *
	 * @param string $path Path of the unit.
	 * @param string $code Its contents, which parse.
	 * @return list<array{string, string, string, int, string}> Kind, short name, path, line and full name in lower case of each.
	 */
	private static function declared( string $path, string $code ): array {
		$tokens = Tokens::parse( $code );
		// array_diff() keeps the keys, and each key is its token's index.
		$outside = array_diff( array_keys( $tokens ), Scopes::bodies( $tokens ), Scopes::imports( $tokens ) );
		$kinds   = array_filter( array_map( static fn ( int $i ): ?string => self::kind( $tokens[ $i ], isset( $outside[ $i ] ) ), array_keys( $tokens ) ) );
		$at      = array_keys( $kinds );
		$names   = array_filter( array_map( static fn ( int $i ): ?string => Tokens::function_name( $tokens, $i ), array_combine( $at, $at ) ) );
		return array_map( static fn ( int $i, string $name ): array => array( $kinds[ $i ], $name, $path, $tokens[ $i ]->line, strtolower( self::space( $tokens, $i ) . '\\' . $name ) ), array_keys( $names ), $names );
	}

	/**
	 * The namespace a declaration is in: that of the last `namespace` before it.
	 *
	 * @param list<\PhpToken> $tokens Tokens of the unit.
	 * @param int             $i      Index of the declaration.
	 * @return string Its name, or nothing before the first one.
	 */
	private static function space( array $tokens, int $i ): string {
		$before = Tokens::indices( array_slice( $tokens, 0, $i ), T_NAMESPACE );
		return array() === $before ? '' : $tokens[ Tokens::next( $tokens, max( $before ) ) ]->text;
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
