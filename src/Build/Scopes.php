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
	 * What ends a statement: `;`, or `?>`, which ends one too.
	 */
	public const END = array( ';', T_CLOSE_TAG );

	/**
	 * The start of a `use` or of an item of a group that imports no class.
	 */
	private const NOT_CLASSES = '/^(?:function|const) /';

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
	 * The `use` of a closure is followed by `(`, and that of a trait is inside
	 * a class body, which can end it with `{}` and no `;`: neither imports.
	 *
	 * @param list<\PhpToken> $tokens Tokens.
	 * @return list<int> The indices.
	 */
	public static function imports( array $tokens ): array {
		return array_merge( array(), ...array_map( static fn ( int $i ): array => range( $i, Tokens::find( $tokens, $i, self::END ) ), self::uses( $tokens ) ) );
	}

	/**
	 * The names each `use` of a unit imports as classes, by alias.
	 *
	 * `use function` and `use const` import no class, alone or in a group.
	 * All the `use` of the unit count, whatever namespace they are in.
	 *
	 * @param list<\PhpToken> $tokens Tokens.
	 * @return array<string, string> Full name of each, by its alias, both in lower case.
	 */
	public static function aliases( array $tokens ): array {
		return array_column( array_merge( array(), ...self::statements( $tokens ) ), 1, 0 );
	}

	/**
	 * What each `use` of a unit imports as classes, by where it is.
	 *
	 * @param list<\PhpToken> $tokens Tokens.
	 * @return array<int, array<int, array{string, string}>> Alias in lower case and
	 *                                                 full name of each, by
	 *                                                 the index of its `use`.
	 */
	public static function statements( array $tokens ): array {
		$uses = self::uses( $tokens );
		return array_combine( $uses, array_map( static fn ( int $i ): array => self::imported( self::text( $tokens, Tokens::next( $tokens, $i ), Tokens::find( $tokens, $i, self::END ) ) ), $uses ) );
	}

	/**
	 * The full name a class name stands for, as PHP resolves it.
	 *
	 * @param string                $name    The name as written; empty for none, which
	 *                                       gives a name no class has.
	 * @param string                $space   The namespace it is written in.
	 * @param array<string, string> $aliases What the unit imports, by alias.
	 * @return string The full name in lower case, without the leading `\`; empty for none.
	 */
	public static function resolve( string $name, string $space, array $aliases ): string {
		$first = strtolower( explode( '\\', $name )[0] );
		return strtolower(
			ltrim(
				match ( true ) {
					str_starts_with( $name, '\\' ) => $name,
					'namespace' === $first => $space . substr( $name, 9 ),
					isset( $aliases[ $first ] ) => $aliases[ $first ] . substr( $name, strlen( $first ) ),
					default => $space . '\\' . $name,
				},
				'\\'
			)
		);
	}

	/**
	 * The namespace a token is in: that of the last `namespace` before it.
	 *
	 * @param list<\PhpToken> $tokens Tokens of the unit.
	 * @param int             $i      Index of the token.
	 * @return string Its name, or nothing before the first one.
	 */
	public static function space( array $tokens, int $i ): string {
		return self::in( self::spaces( $tokens ), $i );
	}

	/**
	 * Each `namespace` of a unit, to look up many tokens in one pass.
	 *
	 * @param list<\PhpToken> $tokens Tokens of the unit.
	 * @return array<int, string> Name of each, by the index of its `namespace`.
	 */
	public static function spaces( array $tokens ): array {
		$at = Tokens::indices( $tokens, T_NAMESPACE );
		return array_combine( $at, array_map( static fn ( int $i ): string => $tokens[ Tokens::next( $tokens, $i ) ]->text, $at ) );
	}

	/**
	 * The namespace a token is in, from spaces().
	 *
	 * @param array<int, string> $spaces The namespaces of its unit.
	 * @param int                $i      Index of the token.
	 * @return string Its name, or nothing before the first one.
	 */
	public static function in( array $spaces, int $i ): string {
		$before = array_filter( array_keys( $spaces ), static fn ( int $at ): bool => $at < $i );
		return array() === $before ? '' : $spaces[ max( $before ) ];
	}

	/**
	 * The `use` statements that import names: outside class bodies, where
	 * `use` takes a trait, and not followed by `(`, as that of a closure.
	 *
	 * @param list<\PhpToken> $tokens Tokens.
	 * @return array<int, int> Index of each `use`.
	 */
	private static function uses( array $tokens ): array {
		return array_filter( array_diff( Tokens::indices( $tokens, T_USE ), self::bodies( $tokens ) ), static fn ( int $i ): bool => ! $tokens[ Tokens::next( $tokens, $i ) ]->is( '(' ) );
	}

	/**
	 * The tokens of a range that are not whitespace or comments.
	 *
	 * @param list<\PhpToken> $tokens Tokens.
	 * @param int             $from   Index of the first.
	 * @param int             $to     Index after the last.
	 * @return string Their text, joined by spaces.
	 */
	private static function text( array $tokens, int $from, int $to ): string {
		return implode( ' ', array_filter( array_slice( $tokens, $from, $to - $from ), static fn ( \PhpToken $token ): bool => ! $token->isIgnorable() ) );
	}

	/**
	 * The classes one `use` imports.
	 *
	 * @param string $text Its tokens between `use` and `;`, joined by spaces:
	 *                     `A\B as C , D` or `A \ { B , function f }`.
	 * @return array<int, array{string, string}> Alias and full name of each, in lower case.
	 */
	private static function imported( string $text ): array {
		$text   = strtolower( $text );
		$halves = explode( ' \\ { ', rtrim( $text, ' },' ) );
		$prefix = implode( '', array_slice( $halves, 0, -1 ) );
		// `use function` and `use const` import no class, alone or in a group.
		$items = 1 === preg_match( self::NOT_CLASSES, $text ) ? array() : explode( ' , ', array_reverse( $halves )[0] );
		return array_map(
			static function ( string $item ) use ( $prefix ): array {
				$parts = explode( ' as ', $item );
				return array( array_reverse( explode( '\\', array_reverse( $parts )[0] ) )[0], ltrim( $prefix . '\\' . $parts[0], '\\' ) );
			},
			array_filter( $items, static fn ( string $item ): bool => 1 !== preg_match( self::NOT_CLASSES, $item ) )
		);
	}

	/**
	 * The tokens inside the body of a function, a method or a closure, which
	 * run only when it is called.
	 *
	 * @param list<\PhpToken> $tokens Tokens.
	 * @return list<int> Their indices.
	 */
	public static function functions( array $tokens ): array {
		return array_merge(
			array(),
			...array_map(
				static fn ( int $i ): array => self::inside( $tokens, Tokens::find( $tokens, Tokens::close( $tokens, Tokens::find( $tokens, $i, '(' ) ), array( '{', ';' ) ) ),
				array_diff( Tokens::indices( $tokens, T_FUNCTION ), self::imports( $tokens ) )
			)
		);
	}

	/**
	 * The tokens of a body, or none for an abstract or interface method.
	 *
	 * @param list<\PhpToken> $tokens Tokens.
	 * @param int             $brace  Index of its `{`, or of the `;` of a method without one.
	 * @return list<int> Their indices.
	 */
	private static function inside( array $tokens, int $brace ): array {
		return $tokens[ $brace ]->is( '{' ) ? range( $brace, Tokens::close( $tokens, $brace ) ) : array();
	}
}
