<?php
/**
 * Token helpers shared by the packer.
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Build;

/**
 * Tokenizes with TOKEN_PARSE and walks token lists (R-4.1.2).
 *
 * TOKEN_PARSE makes the lexer read the code as the parser does: without it,
 * `const NAMESPACE` or `self::NAMESPACE` come out as T_NAMESPACE (G-10).
 */
final class Tokens {

	/**
	 * Tokens that never change what the code means.
	 */
	public const IGNORABLE = array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT );

	/**
	 * `{`, `(`, `[` and the tokens that open like them.
	 *
	 * A token of one character has that character's byte as its id. Matching
	 * by id and not by text keeps a T_INLINE_HTML that is just `[` out.
	 */
	private const OPENERS = array( 123, 40, 91, T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES, T_ATTRIBUTE );

	/**
	 * `}`, `)` and `]`, by id.
	 */
	private const CLOSERS = array( 125, 41, 93 );

	/**
	 * Tokenizes PHP code as the parser reads it.
	 *
	 * @param string $code Code, with its opening tag.
	 * @return list<\PhpToken> Tokens.
	 * @throws \ParseError If the code is not valid PHP.
	 */
	public static function parse( string $code ): array {
		return \PhpToken::tokenize( $code, TOKEN_PARSE );
	}

	/**
	 * The text of some tokens, joined.
	 *
	 * @param list<\PhpToken> $tokens Tokens.
	 * @return string Their text.
	 */
	public static function text( array $tokens ): string {
		return implode( '', $tokens );
	}

	/**
	 * Index of the next token that is not whitespace or a comment.
	 *
	 * @param list<\PhpToken> $tokens Tokens.
	 * @param int             $i      Index to start after.
	 * @return int Its index, or the number of tokens if there is none.
	 */
	public static function next( array $tokens, int $i ): int {
		$j = $i + 1;
		while ( true === ( $tokens[ $j ] ?? null )?->is( self::IGNORABLE ) ) {
			++$j;
		}
		return $j;
	}

	/**
	 * Index of the previous token that is not whitespace or a comment.
	 *
	 * @param list<\PhpToken> $tokens Tokens.
	 * @param int             $i      Index to start before.
	 * @return int Its index, or -1 if there is none.
	 */
	public static function previous( array $tokens, int $i ): int {
		$j = $i - 1;
		while ( true === ( $tokens[ $j ] ?? null )?->is( self::IGNORABLE ) ) {
			--$j;
		}
		return $j;
	}

	/**
	 * Index of the first token with some text, or of some kind, at or after an index.
	 *
	 * @param list<\PhpToken>         $tokens Tokens.
	 * @param int                     $i      Index to start at.
	 * @param string|list<string|int> $text   Character to find, such as `{`, or any of
	 *                                        several, or the kind of a token, such as T_CLOSE_TAG.
	 * @return int Its index, or the number of tokens if there is none: a
	 *             `namespace X ?>` ends without `;` or `{`.
	 */
	public static function find( array $tokens, int $i, string|array $text ): int {
		$ids = array_map( static fn ( string|int $kind ): int => self::id( $kind ), (array) $text );
		$j   = $i;
		while ( false === ( $tokens[ $j ] ?? null )?->is( $ids ) ) {
			++$j;
		}
		return $j;
	}

	/**
	 * Index of the bracket that closes the one opened at an index.
	 *
	 * Braces, parentheses and square brackets count together, as do the
	 * braces of `{$x}` and `${x}` and the `#[` of an attribute: in valid PHP
	 * they nest.
	 *
	 * @param list<\PhpToken> $tokens Tokens.
	 * @param int             $i      Index of an opening bracket.
	 * @return int Index of its closing bracket.
	 */
	public static function close( array $tokens, int $i ): int {
		$j     = $i;
		$depth = 1;
		do {
			++$j;
			$depth += self::step( $tokens[ $j ] );
		} while ( $depth > 0 );
		return $j;
	}

	/**
	 * Index of the `{` that opens the body of a class, interface, trait or enum.
	 *
	 * @param list<\PhpToken> $tokens Tokens.
	 * @param int             $i      Index of its keyword.
	 * @return int Index of the brace, past the arguments of a `new class(...)`.
	 */
	public static function body( array $tokens, int $i ): int {
		$j = self::next( $tokens, $i );
		return self::find( $tokens, $tokens[ $j ]->is( '(' ) ? self::close( $tokens, $j ) : $j, '{' );
	}

	/**
	 * Indices of the tokens of some kinds.
	 *
	 * @param list<\PhpToken> $tokens Tokens.
	 * @param int|list<int>   $kinds  Token kinds.
	 * @return list<int> Their indices, in order.
	 */
	public static function indices( array $tokens, int|array $kinds ): array {
		return array_keys( array_filter( $tokens, static fn ( \PhpToken $token ): bool => $token->is( $kinds ) ) );
	}

	/**
	 * The name a `function` or `class` keyword declares.
	 *
	 * @param list<\PhpToken> $tokens Tokens.
	 * @param int             $i      Index of a T_FUNCTION or T_CLASS token.
	 * @return string|null The name, or null for a closure or an anonymous class.
	 */
	public static function function_name( array $tokens, int $i ): ?string {
		$j = self::next( $tokens, $i );
		$j = $tokens[ $j ]->is( T_AMPERSAND_NOT_FOLLOWED_BY_VAR_OR_VARARG ) ? self::next( $tokens, $j ) : $j;
		return $tokens[ $j ]->is( T_STRING ) ? $tokens[ $j ]->text : null;
	}

	/**
	 * Whether a `function` token declares a named function or method.
	 *
	 * @param list<\PhpToken> $tokens Tokens.
	 * @param int             $i      Index of the `function` token.
	 * @return bool True if it has a name.
	 */
	public static function declares_method( array $tokens, int $i ): bool {
		return $tokens[ $i ]->is( T_FUNCTION ) && null !== self::function_name( $tokens, $i );
	}

	/**
	 * The id of a token kind: the id itself, or the byte of a one-character
	 * token such as `{`.
	 *
	 * @param string|int $kind Kind of a token, or a character.
	 * @return int Its id.
	 */
	private static function id( string|int $kind ): int {
		return is_int( $kind ) ? $kind : ord( $kind );
	}

	/**
	 * How a token moves the bracket depth.
	 *
	 * @param \PhpToken $token Token.
	 * @return int 1, -1 or 0.
	 */
	private static function step( \PhpToken $token ): int {
		return match ( true ) {
			$token->is( self::OPENERS ) => 1,
			$token->is( self::CLOSERS ) => -1,
			default => 0,
		};
	}
}
