<?php
/**
 * Branches inside closures, which the path gate cannot count (R-13.1.2).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Support;

/**
 * Finds the branches inside closures of some PHP code.
 *
 * Xdebug names each closure `{closure:/path/File.php:start-end}`, and
 * php-code-coverage strips what is between the last braces, so all the
 * closures of a file end up under one key and only the last one survives. A
 * branch there is never measured, so src/ keeps its branches in named
 * methods.
 */
final class Closures {

	/**
	 * Tokens that open a branch: `if`, a loop, a `switch` or a `match`, and
	 * the operators that choose between two ways.
	 */
	private const BRANCHES = array( T_IF, T_ELSEIF, T_SWITCH, T_MATCH, T_WHILE, T_DO, T_FOR, T_FOREACH, T_BOOLEAN_AND, T_BOOLEAN_OR, T_LOGICAL_AND, T_LOGICAL_OR, T_LOGICAL_XOR, T_COALESCE, T_COALESCE_EQUAL );

	/**
	 * Tokens that can come before the `?` of a nullable type, which is no
	 * branch: `?int`, `A|?B` or `private ?Foo $x`.
	 */
	private const BEFORE_TYPE = array( '(', ',', ':', '|', '&', T_PUBLIC, T_PRIVATE, T_PROTECTED, T_STATIC, T_READONLY, T_VAR, T_FINAL, T_ABSTRACT );

	/**
	 * One line per branch inside a closure of each file.
	 *
	 * @param array<string, string> $files Code, by path.
	 * @return list<string> The problems.
	 */
	public static function problems( array $files ): array {
		$problems = array();
		foreach ( $files as $path => $code ) {
			foreach ( self::branches( $code ) as $branch ) {
				$problems[] = "{$path}:{$branch['line']}: `{$branch['token']}` en una closure";
			}
		}
		return $problems;
	}

	/**
	 * The branches inside closures, each once.
	 *
	 * @param string $code PHP code.
	 * @return list<array{line: int, token: string}> Line of each branch and its text.
	 */
	public static function branches( string $code ): array {
		$tokens = \PhpToken::tokenize( $code, TOKEN_PARSE );
		$found  = array();
		foreach ( $tokens as $i => $token ) {
			if ( ! $token->is( array( T_FN, T_FUNCTION ) ) || ! self::is_closure( $tokens, $i ) ) {
				continue;
			}
			$start = self::body_start( $tokens, $i );
			$end   = self::body_end( $tokens, $i, $start );
			for ( $j = $start + 1; $j < $end; $j++ ) {
				if ( self::is_branch( $tokens, $j ) ) {
					$found[ $tokens[ $j ]->line . ':' . $tokens[ $j ]->text ] = array(
						'line'  => $tokens[ $j ]->line,
						'token' => $tokens[ $j ]->text,
					);
				}
			}
		}
		return array_values( $found );
	}

	/**
	 * Whether a `function` or `fn` token starts a closure.
	 *
	 * @param list<\PhpToken> $tokens Tokens.
	 * @param int             $i      Index of the keyword.
	 * @return bool True for a closure, false for a named function or method.
	 */
	private static function is_closure( array $tokens, int $i ): bool {
		$next = Tokens::meaningful( $tokens, $i, 1 );
		if ( null !== $next && $tokens[ $next ]->is( T_AMPERSAND_NOT_FOLLOWED_BY_VAR_OR_VARARG ) ) {
			$next = Tokens::meaningful( $tokens, $next, 1 );
		}
		return null !== $next && ! $tokens[ $next ]->is( T_STRING );
	}

	/**
	 * Index of the token that opens the body of a closure: its `{`, or the
	 * `=>` of an arrow function.
	 *
	 * @param list<\PhpToken> $tokens Tokens.
	 * @param int             $i      Index of its `function` or `fn`.
	 * @return int Index of that token, or the number of tokens if there is none.
	 */
	private static function body_start( array $tokens, int $i ): int {
		$depth = 0;
		for ( $j = $i + 1; isset( $tokens[ $j ] ); $j++ ) {
			$token = $tokens[ $j ];
			if ( $token->is( array( '(', '[', T_ATTRIBUTE ) ) ) {
				++$depth;
			} elseif ( $token->is( array( ')', ']' ) ) ) {
				--$depth;
			} elseif ( 0 === $depth && ( $tokens[ $i ]->is( T_FN ) ? $token->is( T_DOUBLE_ARROW ) : $token->is( '{' ) ) ) {
				return $j;
			}
		}
		return count( $tokens );
	}

	/**
	 * Index where the body of a closure ends: the brace that closes it, or
	 * the end of the expression of an arrow function.
	 *
	 * @param list<\PhpToken> $tokens Tokens.
	 * @param int             $i      Index of its `function` or `fn`.
	 * @param int             $start  Index of its `{` or `=>`.
	 * @return int Index of the first token after the body.
	 */
	private static function body_end( array $tokens, int $i, int $start ): int {
		$arrow = $tokens[ $i ]->is( T_FN );
		$depth = 0;
		for ( $j = $start; isset( $tokens[ $j ] ); $j++ ) {
			$token = $tokens[ $j ];
			if ( $token->is( array( '{', '(', '[', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES, T_ATTRIBUTE ) ) ) {
				++$depth;
				continue;
			}
			if ( ! $token->is( array( '}', ')', ']' ) ) ) {
				if ( $arrow && 0 === $depth && $token->is( array( ',', ';' ) ) ) {
					return $j;
				}
				continue;
			}
			if ( $depth > 0 ) {
				--$depth;
				if ( ! $arrow && 0 === $depth ) {
					return $j + 1;
				}
				continue;
			}
			// A closer with nothing opened in the body closes the context around it.
			return $j;
		}
		return count( $tokens );
	}

	/**
	 * Whether a token starts a branch.
	 *
	 * @param list<\PhpToken> $tokens Tokens.
	 * @param int             $i      Index of the token.
	 * @return bool True if it is one.
	 */
	private static function is_branch( array $tokens, int $i ): bool {
		if ( $tokens[ $i ]->is( self::BRANCHES ) ) {
			return true;
		}
		if ( ! $tokens[ $i ]->is( '?' ) ) {
			return false;
		}
		$previous = Tokens::meaningful( $tokens, $i, -1 );
		return null !== $previous && ! $tokens[ $previous ]->is( self::BEFORE_TYPE );
	}
}
