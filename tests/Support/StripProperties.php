<?php
/**
 * The properties of comment removal, on any input (R-13.3.2).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Support;

use SnippetAppKit\Build\CommentStripper;

/**
 * Checks what CommentStripper::strip() must keep for a unit.
 */
final class StripProperties {

	/**
	 * Lists the properties that fail for a unit.
	 *
	 * The result parses (R-13.3.2), has no comments (R-4.3.1), keeps every
	 * other token with its text and line (R-4.3.2, R-4.3.4, R-4.3.5: a glued
	 * token would change the list) and does not change if stripped again.
	 *
	 * @param string $code Unit in PHP mode, without `<?php`.
	 * @return list<string> Problems, empty when every property holds.
	 */
	public static function problems( string $code ): array {
		$out = CommentStripper::strip( $code );
		try {
			$after = \PhpToken::tokenize( '<?php ' . $out, TOKEN_PARSE );
		} catch ( \ParseError $error ) {
			return array( 'el resultado no es PHP válido: ' . $error->getMessage() . ' en la línea ' . $error->getLine() );
		}
		$problems = array();
		if ( self::significant( \PhpToken::tokenize( '<?php ' . $code, TOKEN_PARSE ) ) !== self::significant( $after ) ) {
			$problems[] = 'cambia un token que no es comentario, o su línea';
		}
		if ( array() !== array_filter( $after, static fn ( \PhpToken $token ): bool => $token->is( array( T_COMMENT, T_DOC_COMMENT ) ) ) ) {
			$problems[] = 'queda un comentario';
		}
		if ( CommentStripper::strip( $out ) !== $out ) {
			$problems[] = 'quitar los comentarios otra vez cambia algo';
		}
		return $problems;
	}

	/**
	 * The units whose result does not pass `php -l` (R-13.3.2), which also
	 * compiles: a namespace that is not the first statement, for one, parses
	 * but does not compile. One `php -l` checks them all.
	 *
	 * @param list<string> $units Units in PHP mode, without `<?php`.
	 * @return list<int> Index of each that fails.
	 */
	public static function unlinted( array $units ): array {
		$dir   = TempDir::create();
		$files = array();
		foreach ( $units as $i => $unit ) {
			$files[ $i ] = "{$dir}/{$i}.php";
			file_put_contents( $files[ $i ], '<?php ' . CommentStripper::strip( $unit ) );
		}
		$run = Process::run( array_merge( array( PHP_BINARY, '-d', 'display_errors=stderr', '-l' ), $files ) );
		return array_keys( array_filter( $files, static fn ( string $file ): bool => str_contains( $run['stdout'] . $run['stderr'], 'Errors parsing ' . $file . "\n" ) ) );
	}

	/**
	 * The tokens that are neither whitespace nor comments.
	 *
	 * @param array<\PhpToken> $tokens Tokens.
	 * @return list<array{int, string, int}> Id, text and line of each.
	 */
	private static function significant( array $tokens ): array {
		$kept = array_filter( $tokens, static fn ( \PhpToken $token ): bool => ! $token->is( array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ) ) );
		return array_values( array_map( static fn ( \PhpToken $token ): array => array( $token->id, $token->text, $token->line ), $kept ) );
	}
}
