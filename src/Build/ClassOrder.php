<?php
/**
 * Classes whose parent the bundle declares later (R-4.2.5).
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Build;

use SnippetAppKit\Manifest\Diagnostic;

/**
 * Finds the classes that extend one the bundle declares further down.
 *
 * PHP declares an unconditional class before running the file, so a class
 * may extend one written below it. Inside the `if` of its guard, a class is
 * declared when the `if` runs, and its parent must already exist: the
 * snippet would stop the site with «Class not found».
 */
final class ClassOrder {

	/**
	 * One diagnostic for each class whose parent comes later in the bundle.
	 *
	 * @param array<string, string> $units Contents of each unit that parses, by its path, in load order.
	 * @return list<Diagnostic> The problems.
	 */
	public static function late( array $units ): array {
		$classes = array_merge( array(), ...array_map( static fn ( string $path, string $code ): array => self::declared( $path, $code ), array_keys( $units ), $units ) );
		$firsts  = array_flip( array_reverse( array_map( static fn ( array $declared ): string => $declared[0], $classes ), true ) );
		return array_values(
			array_map(
				static fn ( array $declared ): Diagnostic => new Diagnostic( $declared[2], $declared[3], 'la clase `' . $declared[4] . '` extiende `' . $declared[1][1] . '`, que el bundle declara más abajo, en ' . $classes[ $firsts[ $declared[1][0] ] ][2] . ':' . $classes[ $firsts[ $declared[1][0] ] ][3] . '; dentro de su guarda PHP ya no adelanta esa declaración y el snippet pararía el sitio con «Class not found», así que `' . $declared[1][1] . '` tiene que ir antes, en load-order.php o en su unidad' ),
				array_filter( $classes, static fn ( array $declared, int $i ): bool => ( $firsts[ $declared[1][0] ] ?? $i ) > $i, ARRAY_FILTER_USE_BOTH )
			)
		);
	}

	/**
	 * The named classes of a unit, with their parent.
	 *
	 * @param string $path Path of the unit.
	 * @param string $code Its contents, which parse.
	 * @return list<array{string, array{string, string}, string, int, string}> Full name in lower case, parent (full name in
	 *                                                                          lower case and as written, both empty without
	 *                                                                          one), path, line and short name of each.
	 */
	private static function declared( string $path, string $code ): array {
		$tokens  = Tokens::parse( $code );
		$aliases = Scopes::aliases( $tokens );
		$at      = array_diff( Tokens::indices( $tokens, T_CLASS ), self::functions( $tokens ) );
		$names   = array_filter( array_map( static fn ( int $i ): ?string => Tokens::function_name( $tokens, $i ), array_combine( $at, $at ) ) );
		return array_map(
			static fn ( int $i, string $name ): array => array(
				strtolower( ltrim( Scopes::space( $tokens, $i ) . '\\' . $name, '\\' ) ),
				self::parent( $tokens, $i, $aliases ),
				$path,
				$tokens[ $i ]->line,
				$name,
			),
			array_keys( $names ),
			$names
		);
	}

	/**
	 * The parent of a class.
	 *
	 * @param list<\PhpToken>       $tokens  Tokens of the unit.
	 * @param int                   $i       Index of its `class`.
	 * @param array<string, string> $aliases What the unit imports, by alias.
	 * @return array{string, string} Its full name in lower case and as written, or two empty strings without one.
	 */
	private static function parent( array $tokens, int $i, array $aliases ): array {
		$extends = array_filter( range( $i, Tokens::body( $tokens, $i ) ), static fn ( int $j ): bool => $tokens[ $j ]->is( T_EXTENDS ) );
		$written = implode( '', array_map( static fn ( int $j ): string => $tokens[ Tokens::next( $tokens, $j ) ]->text, $extends ) );
		return array( Scopes::resolve( $written, Scopes::space( $tokens, $i ), $aliases ), $written );
	}

	/**
	 * The tokens inside the body of a function, a method or a closure: a
	 * class declared there exists only once that body runs.
	 *
	 * @param list<\PhpToken> $tokens Tokens.
	 * @return list<int> Their indices.
	 */
	private static function functions( array $tokens ): array {
		return array_merge(
			array(),
			...array_map(
				static fn ( int $i ): array => self::inside( $tokens, Tokens::find( $tokens, Tokens::close( $tokens, Tokens::find( $tokens, $i, '(' ) ), array( '{', ';' ) ) ),
				array_diff( Tokens::indices( $tokens, T_FUNCTION ), Scopes::imports( $tokens ) )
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
