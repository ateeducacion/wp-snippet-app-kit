<?php
/**
 * The properties of comment removal and of namespace rewriting, on any input
 * (R-5.6, R-13.3.2).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Support;

use SnippetAppKit\Build\CommentStripper;
use SnippetAppKit\Build\NamespaceRewriter;

/**
 * Checks what CommentStripper::strip() and NamespaceRewriter::rewrite() must
 * keep for a unit, and saves the units that break it.
 */
final class Properties {

	private const FUZZ = __DIR__ . '/../fixtures/fuzz';

	/**
	 * The app's namespace in the rewriting.
	 */
	private const SPACE = 'Eje';

	/**
	 * The tokens that may name the kit and change: names and strings, never
	 * comments, heredocs or nowdocs (R-5.3, R-5.4).
	 */
	private const NAMES = array( T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_CONSTANT_ENCAPSED_STRING );

	/**
	 * Lists the properties of comment removal that fail for a unit.
	 *
	 * The result parses (R-13.3.2), has no comments (R-4.3.1), keeps every
	 * other token with its text and line (R-4.3.2, R-4.3.4, R-4.3.5: a glued
	 * token would change the list) and does not change if stripped again.
	 *
	 * @param string $code Unit in PHP mode, without `<?php`.
	 * @return list<string> Problems, empty when every property holds.
	 */
	public static function strip( string $code ): array {
		$out   = CommentStripper::strip( $code );
		$after = self::parse( $out );
		if ( is_string( $after ) ) {
			return array( $after );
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
	 * Lists the properties of rewriting that fail for a unit.
	 *
	 * The result parses and keeps the same tokens, each with its type and
	 * line; only the text of a name or string that names the kit changes, and
	 * a bare `SnippetAppKit` becomes a qualified name (R-5.6). No qualified
	 * name of the kit is left, as the generator writes none inside the braces
	 * of a group import (R-5.1), and rewriting again changes nothing
	 * (R-13.3.2).
	 *
	 * @param string $code Unit in PHP mode, without `<?php`.
	 * @return list<string> Problems, empty when every property holds.
	 */
	public static function rewrite( string $code ): array {
		$out   = NamespaceRewriter::rewrite( $code, self::SPACE );
		$after = self::parse( $out );
		if ( is_string( $after ) ) {
			return array( $after );
		}
		$before   = \PhpToken::tokenize( '<?php ' . $code, TOKEN_PARSE );
		$problems = array();
		if ( count( $before ) !== count( $after ) || array() !== array_filter( array_map( self::moved( ... ), $before, $after ), static fn ( bool $moved ): bool => ! $moved ) ) {
			$problems[] = 'cambia un token que no nombra el kit, o el número de tokens, su tipo o su línea';
		}
		if ( array() !== array_filter( $after, self::left( ... ) ) ) {
			$problems[] = 'queda un nombre del kit sin reescribir';
		}
		if ( NamespaceRewriter::rewrite( $out, self::SPACE ) !== $out ) {
			$problems[] = 'reescribir otra vez cambia algo';
		}
		return $problems;
	}

	/**
	 * The units whose result does not pass `php -l` (R-13.3.2). `php -l` also
	 * compiles, and a namespace that is not the first statement, for one,
	 * parses but does not compile. One `php -l` checks them all.
	 *
	 * @param list<string>             $units     Units in PHP mode, without `<?php`.
	 * @param callable(string): string $operation What to lint of each unit.
	 * @return list<int> Index of each that fails.
	 */
	public static function unlinted( array $units, callable $operation ): array {
		$dir   = TempDir::create();
		$files = array();
		foreach ( $units as $i => $unit ) {
			$files[ $i ] = "{$dir}/{$i}.php";
			file_put_contents( $files[ $i ], '<?php ' . $operation( $unit ) );
		}
		$run = Process::run( array_merge( array( PHP_BINARY, '-d', 'display_errors=stderr', '-l' ), $files ) );
		return array_keys( array_filter( $files, static fn ( string $file ): bool => str_contains( $run['stdout'] . $run['stderr'], 'Errors parsing ' . $file . "\n" ) ) );
	}

	/**
	 * A unit rewritten for the app of the property suite.
	 *
	 * @param string $unit Unit in PHP mode, without `<?php`.
	 * @return string The unit with `Eje\Kit` for the kit.
	 */
	public static function rewritten( string $unit ): string {
		return NamespaceRewriter::rewrite( $unit, self::SPACE );
	}

	/**
	 * Generates 300 units and checks them: the first that breaks a property
	 * goes to tests/fixtures/fuzz/, where FuzzFixturesTest keeps running it
	 * once fixed (R-13.3.3).
	 *
	 * @param callable(string): list<string> $properties The properties of one unit.
	 * @param callable(string): string       $operation  What `php -l` checks of each unit.
	 * @return list<string> What the first unit breaks and where it is; empty if none.
	 */
	public static function failures( callable $properties, callable $operation ): array {
		$seed      = PhpGenerator::seed();
		$generator = new PhpGenerator( $seed );
		$units     = array();
		for ( $i = 0; $i < 300; $i++ ) {
			$units[] = $generator->unit();
		}
		$found = array_filter( array_map( $properties, $units ) );
		foreach ( self::unlinted( $units, $operation ) as $i ) {
			$found[ $i ] = array_merge( $found[ $i ] ?? array(), array( 'el resultado no pasa `php -l`' ) );
		}
		if ( array() === $found ) {
			return array();
		}
		$i = min( array_keys( $found ) );
		file_put_contents( self::FUZZ . "/seed-{$seed}-{$i}.php", '<?php ' . $units[ $i ] );
		return array_merge( $found[ $i ], array( count( $found ) . " de 300 entradas fallan; la primera está en tests/fixtures/fuzz/seed-{$seed}-{$i}.php" ) );
	}

	/**
	 * Tokens of code in PHP mode.
	 *
	 * @param string $code Code without `<?php`.
	 * @return list<\PhpToken>|string Its tokens, or why it does not parse.
	 */
	private static function parse( string $code ): array|string {
		try {
			return \PhpToken::tokenize( '<?php ' . $code, TOKEN_PARSE );
		} catch ( \ParseError $error ) {
			return 'el resultado no es PHP válido: ' . $error->getMessage() . ' en la línea ' . $error->getLine();
		}
	}

	/**
	 * Whether a token kept what rewriting must keep.
	 *
	 * @param \PhpToken $before The token before rewriting.
	 * @param \PhpToken $after  The same token after it.
	 * @return bool True if only a name or string that starts with the kit
	 *              changed, and only to `Eje\Kit` and the rest as it was:
	 *              not `Foo\SnippetAppKit\Bar`, `SnippetAppKitX` or a text
	 *              that names the kit.
	 */
	private static function moved( \PhpToken $before, \PhpToken $after ): bool {
		$kit   = 1 === preg_match( '/^(?:[bB]?[\'"])?\\\\{0,2}snippetappkit(?![A-Za-z0-9_\x80-\xff])/i', $before->text ) && $before->is( self::NAMES );
		$type  = $before->id === $after->id || ( $kit && $before->is( T_STRING ) && $after->is( T_NAME_QUALIFIED ) );
		$moved = (string) preg_replace_callback( '/snippetappkit(\\\\{0,2})/i', static fn ( array $found ): string => self::SPACE . ( '' === $found[1] ? '\\' : $found[1] ) . 'Kit' . $found[1], $before->text, 1 );
		return $type && $before->line === $after->line && in_array( $after->text, $kit ? array( $before->text, $moved ) : array( $before->text ), true );
	}

	/**
	 * Whether a token is still a name of the kit (R-5.7): a name whose first
	 * segment is the kit, or a string that is only a full name of it.
	 *
	 * @param \PhpToken $token A token of the rewritten unit.
	 * @return bool True if it is.
	 */
	private static function left( \PhpToken $token ): bool {
		$segment = '[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*';
		return match ( true ) {
			$token->is( array( T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED ) ) => 1 === preg_match( '/^\\\\?snippetappkit(?:\\\\|$)/i', $token->text ),
			$token->is( T_CONSTANT_ENCAPSED_STRING ) => 1 === preg_match( '/^[bB]?([\'"])\\\\{0,2}snippetappkit(?:\\\\{1,2}' . $segment . ')+(?:::' . $segment . ')?\1$/i', $token->text ),
			default => false,
		};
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
