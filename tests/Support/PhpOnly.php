<?php
/**
 * What code of src/Dev takes from outside PHP.
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Support;

/**
 * Finds the ways out of a namespaced file to WP-CLI and to global names
 * that PHP does not bring (R-6.1, R-6.11).
 */
final class PhpOnly {

	/**
	 * What some namespaced code takes that PHP does not bring: WP-CLI, named
	 * anywhere but in a comment, and, if asked, every other way out to a
	 * global name, which are calls to functions, fully qualified classes and
	 * constants, and `use` of a name outside the kit.
	 *
	 * @param string $code  PHP code.
	 * @param bool   $names Whether to look at the names too.
	 * @return list<string> Each, as `line: name`.
	 */
	public static function uses( string $code, bool $names ): array {
		$tokens = \PhpToken::tokenize( $code, TOKEN_PARSE );
		$uses   = array();
		foreach ( $tokens as $i => $token ) {
			$uses = array_merge( $uses, self::wp_cli( $token ) );
			if ( $names && self::global_name( $tokens, $i ) && ! self::php_name( ltrim( $token->text, '\\' ) ) ) {
				$uses[] = "{$token->line}: {$token->text}";
			}
		}
		foreach ( $names ? Tokens::calls( $code ) : array() as $call ) {
			if ( ! function_exists( $call['name'] ) || ! ( new \ReflectionFunction( $call['name'] ) )->isInternal() ) {
				$uses[] = "{$call['line']}: {$call['name']}()";
			}
		}
		return $uses;
	}

	/**
	 * Whether a token is a global name that is not a function call, which
	 * calls() sees: a fully qualified name, or the name of a `use` that is
	 * not of the kit.
	 *
	 * @param list<\PhpToken> $tokens Tokens.
	 * @param int             $index  The token.
	 * @return bool Whether it is.
	 */
	private static function global_name( array $tokens, int $index ): bool {
		$next = Tokens::meaningful( $tokens, $index, 1 );
		$prev = Tokens::meaningful( $tokens, $index, -1 );
		$call = null !== $next && '(' === $tokens[ $next ]->text && ( null === $prev || ! $tokens[ $prev ]->is( T_NEW ) );
		$used = null !== $prev && $tokens[ $prev ]->is( T_USE ) && $tokens[ $index ]->is( array( T_STRING, T_NAME_QUALIFIED ) ) && ! str_starts_with( $tokens[ $index ]->text, 'SnippetAppKit\\' );
		return ( $tokens[ $index ]->is( T_NAME_FULLY_QUALIFIED ) && ! $call ) || $used;
	}

	/**
	 * Whether a global name is a class, an interface or a constant of PHP.
	 *
	 * @param string $name The name, without the leading `\`.
	 * @return bool Whether it is.
	 */
	private static function php_name( string $name ): bool {
		return ( ( class_exists( $name ) || interface_exists( $name ) ) && ( new \ReflectionClass( $name ) )->isInternal() )
			|| ( defined( $name ) && ! array_key_exists( $name, get_defined_constants( true )['user'] ?? array() ) );
	}

	/**
	 * WP-CLI, if a token that is not a comment names it.
	 *
	 * @param \PhpToken $token The token.
	 * @return list<string> Its line, as `line: WP_CLI`, or nothing.
	 */
	private static function wp_cli( \PhpToken $token ): array {
		return ! $token->is( array( T_COMMENT, T_DOC_COMMENT ) ) && str_contains( strtoupper( $token->text ), 'WP_CLI' ) ? array( "{$token->line}: WP_CLI" ) : array();
	}
}
