<?php
/**
 * Guards around the classes and functions of a unit.
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Build;

/**
 * Wraps each named class in `class_exists()` and each named function that is
 * not a method in `function_exists()` (R-4.2.5).
 *
 * Code Snippets validates a snippet when it is saved by reading it, and from
 * version 4 it treats a class or function that already exists as a
 * redeclaration, which is the case when an active snippet is saved again. It
 * accepts the declaration when a `class_exists()` or `function_exists()` with
 * the name as a literal comes before it (inventory, "El validador de Code
 * Snippets"). The guard starts at the declaration's first attribute or
 * modifier, so they stay inside it (G-05), and covers declarations at any
 * depth (G-06). A docblock before the declaration stays outside, as in the
 * guards the apps write today.
 */
final class DeclarationGuard {

	private const CONTINUES = array( T_FINAL, T_ABSTRACT, T_READONLY );

	private const HEADER = array( T_ATTRIBUTE, T_FINAL, T_ABSTRACT, T_READONLY, T_WHITESPACE, T_COMMENT, T_DOC_COMMENT );

	private const STARTS = array( T_ATTRIBUTE, T_FINAL, T_ABSTRACT, T_READONLY, T_CLASS, T_FUNCTION );

	/**
	 * Puts the guards into a unit.
	 *
	 * @param string $code A unit without its `<?php`, valid PHP once it has one.
	 * @return string The same code, each declaration inside its guard.
	 */
	public static function guard( string $code ): string {
		$tokens     = Tokens::parse( '<?php ' . $code );
		$attributes = array_map( static fn ( int $i ): int => Tokens::close( $tokens, $i ), Tokens::indices( $tokens, T_ATTRIBUTE ) );
		$inside     = array_flip( array_merge( Scopes::bodies( $tokens ), Scopes::imports( $tokens ) ) );
		$spaces     = Scopes::spaces( $tokens );
		$guards     = array_map(
			static fn ( int $i ): ?array => self::guard_at( $tokens, $i, $attributes, $inside, Scopes::in( $spaces, $i ) . '\\' ),
			Tokens::indices( $tokens, self::STARTS )
		);
		$before     = array_column( $guards, 1, 0 );
		$after      = array_column( $guards, 3, 2 );
		return implode(
			'',
			array_map(
				static fn ( int $i ): string => self::guarded_token( $tokens, $before, $after, $i ),
				array_slice( array_keys( $tokens ), 1 )
			)
		);
	}

	/**
	 * The text of a token with the guard that opens before it and the one
	 * that closes after it.
	 *
	 * @param list<\PhpToken>    $tokens Tokens of the unit.
	 * @param array<int, string> $before What opens before each token, by index.
	 * @param array<int, string> $after  What closes after each token, by index.
	 * @param int                $i      Index of the token.
	 * @return string Its text, guarded.
	 */
	private static function guarded_token( array $tokens, array $before, array $after, int $i ): string {
		return ( $before[ $i ] ?? '' ) . $tokens[ $i ]->text . ( $after[ $i ] ?? '' );
	}

	/**
	 * The guard of the declaration that starts at a token, if one does.
	 *
	 * A token right after a modifier or an attribute is not where a
	 * declaration starts, and the `function` of `use function` declares
	 * nothing.
	 *
	 * @param list<\PhpToken> $tokens     Tokens of the unit.
	 * @param int             $i          Index of an attribute, a modifier, `class` or `function`.
	 * @param list<int>       $attributes Index of the `]` that closes each attribute.
	 * @param array<int, int> $inside     Each token in a class, interface, trait or enum body, or in a `use` that imports, as keys.
	 * @param string          $prefix     The namespace it is in, followed by `\`.
	 * @return array{int, string, int, string}|null Where the guard opens and
	 *                                              with what, and where it
	 *                                              closes and with what.
	 */
	private static function guard_at( array $tokens, int $i, array $attributes, array $inside, string $prefix ): ?array {
		$keyword  = self::keyword( $tokens, $i );
		$function = self::global_function( $tokens, $keyword, $inside );
		return match ( true ) {
			self::continues( $tokens, Tokens::previous( $tokens, $i ), $attributes ) => null,
			self::is_named_class( $tokens, $keyword ) => self::wrap( $i, Tokens::close( $tokens, Tokens::body( $tokens, $keyword ) ), "class_exists( '" . ltrim( $prefix . $tokens[ Tokens::next( $tokens, $keyword ) ]->text, '\\' ) . "', false )" ),
			null !== $function => self::wrap( $i, self::function_end( $tokens, $keyword ), "function_exists( '" . ltrim( $prefix . $function, '\\' ) . "' )" ),
			default => null,
		};
	}

	/**
	 * Whether a token only continues a declaration that starts before it:
	 * it follows a modifier or an attribute.
	 *
	 * @param list<\PhpToken> $tokens     Tokens of the unit.
	 * @param int             $previous   Index of the code before the token: the opening tag at least.
	 * @param list<int>       $attributes Index of the `]` that closes each attribute.
	 * @return bool True if it does.
	 */
	private static function continues( array $tokens, int $previous, array $attributes ): bool {
		return $tokens[ $previous ]->is( self::CONTINUES ) || in_array( $previous, $attributes, true );
	}

	/**
	 * Whether a keyword is the `class` of a named class.
	 *
	 * @param list<\PhpToken> $tokens  Tokens of the unit.
	 * @param int             $keyword Index of the keyword.
	 * @return bool True if it is; false for an anonymous class and for anything else.
	 */
	private static function is_named_class( array $tokens, int $keyword ): bool {
		return $tokens[ $keyword ]->is( T_CLASS ) && $tokens[ Tokens::next( $tokens, $keyword ) ]->is( T_STRING );
	}

	/**
	 * The name of a function declared outside any class-like body.
	 *
	 * @param list<\PhpToken> $tokens  Tokens of the unit.
	 * @param int             $keyword Index of the keyword.
	 * @param array<int, int> $inside  Each token in a class, interface, trait or enum body, or in a `use` that imports, as keys.
	 * @return string|null Its name, or null for a method, an imported function, a closure or anything else.
	 */
	private static function global_function( array $tokens, int $keyword, array $inside ): ?string {
		return match ( true ) {
			! $tokens[ $keyword ]->is( T_FUNCTION ), isset( $inside[ $keyword ] ) => null,
			default => Tokens::function_name( $tokens, $keyword ),
		};
	}

	/**
	 * Index of the keyword that follows the attributes and modifiers of a declaration.
	 *
	 * @param list<\PhpToken> $tokens Tokens of the unit.
	 * @param int             $i      Index where the declaration may start.
	 * @return int Index of the first token that is not part of its header.
	 */
	private static function keyword( array $tokens, int $i ): int {
		return match ( true ) {
			$tokens[ $i ]->is( T_ATTRIBUTE ) => self::keyword( $tokens, Tokens::close( $tokens, $i ) + 1 ),
			$tokens[ $i ]->is( self::HEADER ) => self::keyword( $tokens, $i + 1 ),
			default => $i,
		};
	}

	/**
	 * Index of the brace that closes a function's body.
	 *
	 * @param list<\PhpToken> $tokens Tokens of the unit.
	 * @param int             $i      Index of its `function` keyword.
	 * @return int Index of the closing brace.
	 */
	private static function function_end( array $tokens, int $i ): int {
		return Tokens::close( $tokens, Tokens::find( $tokens, Tokens::close( $tokens, Tokens::find( $tokens, $i, '(' ) ), '{' ) );
	}

	/**
	 * A guard.
	 *
	 * @param int    $start     Index of the declaration's first token.
	 * @param int    $end       Index of its last token.
	 * @param string $condition Call that says whether it is declared.
	 * @return array{int, string, int, string} The guard, as `guard_at()` gives it.
	 */
	private static function wrap( int $start, int $end, string $condition ): array {
		return array( $start, 'if ( ! ' . $condition . " ) {\n", $end, "\n}" );
	}
}
