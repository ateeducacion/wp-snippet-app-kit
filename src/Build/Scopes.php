<?php
/**
 * Parts of a unit where a `function` declares nothing global (R-4.2.5).
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Build;

/**
 * Finds the class-like bodies and the imports of a unit, where a `function`
 * is a method or an imported name.
 */
final class Scopes {

	/**
	 * Indices of the tokens inside the body of a class, interface, trait or enum.
	 *
	 * @param list<\PhpToken> $tokens Tokens.
	 * @return list<int> The indices, braces included.
	 */
	public static function bodies( array $tokens ): array {
		return array_merge(
			array(),
			...array_map(
				static fn ( int $i ): array => range( Tokens::body( $tokens, $i ), Tokens::close( $tokens, Tokens::body( $tokens, $i ) ) ),
				Tokens::indices( $tokens, array( T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM ) )
			)
		);
	}

	/**
	 * Indices of the tokens of each `use` that imports names, `use` to `;`.
	 *
	 * The `use` of a closure is followed by `(`, and imports nothing.
	 *
	 * @param list<\PhpToken> $tokens Tokens.
	 * @return list<int> The indices.
	 */
	public static function imports( array $tokens ): array {
		return array_merge(
			array(),
			...array_map(
				static fn ( int $i ): array => range( $i, Tokens::find( $tokens, $i, ';' ) ),
				array_filter( Tokens::indices( $tokens, T_USE ), static fn ( int $i ): bool => ! $tokens[ Tokens::next( $tokens, $i ) ]->is( '(' ) )
			)
		);
	}
}
