<?php
/**
 * Token walks for the source policy tests.
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Support;

/**
 * Finds calls and names in PHP code without running it.
 */
final class Tokens {

	/**
	 * Calls to global functions, with the text of their arguments.
	 *
	 * @param string $code PHP code.
	 * @return list<array{name: string, line: int, args: string}> Calls.
	 */
	public static function calls( string $code ): array {
		$tokens = array_values( \PhpToken::tokenize( $code, TOKEN_PARSE ) );
		$calls  = array();
		foreach ( $tokens as $i => $token ) {
			$next = self::meaningful( $tokens, $i, 1 );
			$prev = self::meaningful( $tokens, $i, -1 );
			if ( ! $token->is( array( T_STRING, T_NAME_FULLY_QUALIFIED ) ) || null === $next || '(' !== $tokens[ $next ]->text
				|| ( null !== $prev && $tokens[ $prev ]->is( array( T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW ) ) ) ) {
				continue;
			}
			$depth = 0;
			$args  = '';
			for ( $j = $next; isset( $tokens[ $j ] ); $j++ ) {
				$depth += ( '(' === $tokens[ $j ]->text ) - ( ')' === $tokens[ $j ]->text );
				$args  .= $tokens[ $j ]->text;
				if ( 0 === $depth ) {
					break;
				}
			}
			$calls[] = array(
				'name' => ltrim( $token->text, '\\' ),
				'line' => $token->line,
				'args' => $args,
			);
		}
		return $calls;
	}

	/**
	 * The nearest token in one direction that is not whitespace or a comment.
	 *
	 * @param list<\PhpToken> $tokens    Tokens.
	 * @param int             $index     Current index.
	 * @param int             $direction 1 forwards, -1 backwards.
	 * @return int|null Its index, or null past either end.
	 */
	public static function meaningful( array $tokens, int $index, int $direction ): ?int {
		for ( $j = $index + $direction; isset( $tokens[ $j ] ); $j += $direction ) {
			if ( ! $tokens[ $j ]->isIgnorable() ) {
				return $j;
			}
		}
		return null;
	}

	/**
	 * Classes instantiated with `new`, and variables, whose name matches a pattern.
	 *
	 * @param string $code    PHP code.
	 * @param string $pattern Regular expression for the class or variable name.
	 * @return list<array{text: string, line: int}> Each use.
	 */
	public static function names( string $code, string $pattern ): array {
		$tokens = array_values( \PhpToken::tokenize( $code, TOKEN_PARSE ) );
		$names  = array();
		foreach ( $tokens as $i => $token ) {
			$next = self::meaningful( $tokens, $i, 1 );
			$text = $token->is( T_NEW ) && null !== $next ? $tokens[ $next ]->text : $token->text;
			if ( ( $token->is( T_NEW ) || $token->is( T_VARIABLE ) ) && 1 === preg_match( $pattern, $text ) ) {
				$names[] = array(
					'text' => $text,
					'line' => $token->line,
				);
			}
		}
		return $names;
	}
}
