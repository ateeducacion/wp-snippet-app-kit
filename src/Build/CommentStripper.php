<?php
/**
 * Comment removal for bundles (R-4.3).
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Build;

/**
 * Removes every comment from PHP code and keeps its line numbers.
 *
 * Each comment becomes the newlines it held, and the spaces and tabs of the
 * whitespace token right before it go with it (R-4.3.2, R-4.3.3). Nothing
 * else changes: strings, heredocs, inline HTML and the whitespace inside an
 * opening tag come out byte for byte (R-4.3.4). A comment without newlines
 * that would glue two tokens together leaves one space, as in `new/**\/Foo`,
 * except before `?>` (R-4.3.5).
 */
final class CommentStripper {

	private const COMMENTS = array( T_COMMENT, T_DOC_COMMENT );

	/**
	 * Removes the comments of PHP code that has no opening tag.
	 *
	 * @param string $code Code in PHP mode, without `<?php`.
	 * @return string The same code without comments.
	 * @throws \ParseError If the code is not valid PHP.
	 */
	public static function strip( string $code ): string {
		$tokens = array_slice( Tokens::parse( '<?php ' . $code ), 1 );
		$out    = '';
		$last   = '';
		for ( $i = 0, $count = count( $tokens ); $i < $count; $i++ ) {
			$part = self::render( $tokens, $i, $last );
			$out .= $part;
			$last = substr( $last . $part, -1 );
		}
		return $out;
	}

	/**
	 * What a token becomes.
	 *
	 * @param list<\PhpToken> $tokens Tokens.
	 * @param int             $i      Index of the token.
	 * @param string          $last   Last character written so far, or ''.
	 * @return string Its text, its replacement if it is a comment, or its
	 *                text without trailing spaces if a comment follows.
	 */
	private static function render( array $tokens, int $i, string $last ): string {
		$token = $tokens[ $i ];
		return match ( true ) {
			$token->is( self::COMMENTS ) => self::replacement( $tokens, $i, $last ),
			self::before_comment( $tokens, $i ) => rtrim( $token->text, " \t" ),
			default => $token->text,
		};
	}

	/**
	 * Whether a token is whitespace right before a comment.
	 *
	 * @param list<\PhpToken> $tokens Tokens.
	 * @param int             $i      Index of the token.
	 * @return bool True if it is.
	 */
	private static function before_comment( array $tokens, int $i ): bool {
		return $tokens[ $i ]->is( T_WHITESPACE ) && true === ( $tokens[ $i + 1 ] ?? null )?->is( self::COMMENTS );
	}

	/**
	 * What a comment becomes: its newlines, or one space if it held none and
	 * removing it would glue two tokens together.
	 *
	 * @param list<\PhpToken> $tokens Tokens.
	 * @param int             $i      Index of the comment.
	 * @param string          $last   Last character written so far, or ''.
	 * @return string Newlines, one space or nothing.
	 */
	private static function replacement( array $tokens, int $i, string $last ): string {
		$lines = substr_count( $tokens[ $i ]->text, "\n" );
		return self::glues( $lines, $last, self::next_code( $tokens, $i ) ) ? ' ' : str_repeat( "\n", $lines );
	}

	/**
	 * Whether removing a comment would glue two tokens together.
	 *
	 * @param int            $lines Newlines in the comment.
	 * @param string         $last  Last character written before it, or ''.
	 * @param \PhpToken|null $next  First token after it that is not a comment.
	 * @return bool True if a word or a sign is on each side, with nothing between.
	 */
	private static function glues( int $lines, string $last, ?\PhpToken $next ): bool {
		return match ( true ) {
			'' === trim( $last ), 0 !== $lines, null === $next, $next->is( T_CLOSE_TAG ) => false,
			default => '' !== trim( $next->text[0] ),
		};
	}

	/**
	 * The first token after a comment that is not a comment.
	 *
	 * @param list<\PhpToken> $tokens Tokens.
	 * @param int             $i      Index of the comment.
	 * @return \PhpToken|null The token, or null at the end of the code.
	 */
	private static function next_code( array $tokens, int $i ): ?\PhpToken {
		$j = $i;
		do {
			++$j;
		} while ( true === ( $tokens[ $j ] ?? null )?->is( self::COMMENTS ) );
		return $tokens[ $j ] ?? null;
	}
}
