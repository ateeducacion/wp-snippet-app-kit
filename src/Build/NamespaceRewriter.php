<?php
/**
 * Rewriting of the kit's namespace in a bundle (§5, ADR-0003).
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Build;

/**
 * Moves every name of the kit, `SnippetAppKit\…`, to `<Ns>\Kit\…`, so that
 * each app carries its own copy of the kit (R-5.1).
 *
 * It rewrites qualified and fully qualified names whose first segment is
 * `SnippetAppKit`, whatever the case; the bare `SnippetAppKit` of a
 * `namespace` or of an import, the prefix of a group included; and the
 * strings whose whole content is such a name, with an optional `::method`
 * (R-5.3). The names inside the braces of a group import are relative to its
 * prefix and stay. Nothing else changes: relative names (R-5.2), comments,
 * look-alike names, members, array keys, heredocs and nowdocs (R-5.4).
 */
final class NamespaceRewriter {

	private const KIT = 'snippetappkit';

	/**
	 * A segment of a name.
	 */
	private const SEGMENT = '[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*';

	/**
	 * What separates two segments in a string literal, by its quote. In
	 * single quotes it is `\` or `\\`. In double quotes it is `\\`, or a `\`
	 * that starts no escape: `\e`, `\f`, `\n`, `\r`, `\t`, `\v`, and `\x` or `\X`
	 * before a hex digit (R-5.3). These are case-sensitive, as `\N` is no
	 * escape; `\u{` cannot come before a segment.
	 */
	private const SEPARATORS = array(
		"'" => '\\\\{1,2}',
		'"' => '(?:\\\\\\\\|\\\\(?-i:(?![efnrtv]|[xX][0-9A-Fa-f])))',
	);

	/**
	 * What joins the segments of the new name, and goes before it, in double
	 * quotes, where a single `\` could start an escape with the app's
	 * namespace. In single quotes it is the first separator of the string.
	 */
	private const JOINS = array( '"' => '\\\\' );

	/**
	 * Rewrites the names of the kit in code.
	 *
	 * @param string $code  Code in PHP mode, without `<?php`, that parses.
	 * @param string $space The app's namespace, `<Ns>`.
	 * @return string The same code with `<Ns>\Kit` for `SnippetAppKit`.
	 */
	public static function rewrite( string $code, string $space ): string {
		$tokens  = Tokens::parse( '<?php ' . $code );
		$changes = self::changes( $tokens, $space . '\\Kit' );
		return implode( '', array_map( static fn ( int $i ): string => self::text( $tokens, $changes, $i ), array_slice( array_keys( $tokens ), 1 ) ) );
	}

	/**
	 * Rewrites a callable of the manifest, `Class::method`, as the bundle
	 * calls it in its footer.
	 *
	 * @param string $method The callable, without a leading `\`.
	 * @param string $space  The app's namespace, `<Ns>`.
	 * @return string The same callable, moved if its class is of the kit.
	 */
	public static function callable( string $method, string $space ): string {
		$class = explode( '::', $method )[0];
		return ( self::name( $class, $space . '\\Kit' ) ?? $class ) . substr( $method, strlen( $class ) );
	}

	/**
	 * The tokens that name the kit where rewriting changes them.
	 *
	 * @param list<\PhpToken> $tokens Tokens of a file.
	 * @return list<int> Their indices.
	 */
	public static function names( array $tokens ): array {
		return array_keys( self::changes( $tokens, 'Kit' ) );
	}

	/**
	 * Whether a file still names the kit where rewriting would (R-5.7).
	 *
	 * @param list<\PhpToken> $tokens Tokens of the file.
	 * @return bool True if a name or string of the kit is left.
	 */
	public static function remains( array $tokens ): bool {
		return array() !== self::names( $tokens );
	}

	/**
	 * The new text of each token that names the kit.
	 *
	 * @param list<\PhpToken> $tokens Tokens.
	 * @param string          $target What replaces `SnippetAppKit`.
	 * @return array<int, string> New text, by index of the token.
	 */
	private static function changes( array $tokens, string $target ): array {
		$imports = Scopes::imports( $tokens );
		$grouped = array_flip( self::grouped( $tokens, $imports ) );
		$bare    = array_flip( self::bare( $tokens, $imports ) );
		$changes = array_map(
			static fn ( int $i ): ?string => self::new_text( $tokens, $grouped, $bare, $target, $i ),
			array_keys( $tokens )
		);
		return array_filter( $changes, static fn ( ?string $text ): bool => null !== $text );
	}

	/**
	 * The text of a token: its new one, or the same.
	 *
	 * @param list<\PhpToken>    $tokens  Tokens.
	 * @param array<int, string> $changes New text, by index of the token.
	 * @param int                $i       Index of the token.
	 * @return string Its text.
	 */
	private static function text( array $tokens, array $changes, int $i ): string {
		return $changes[ $i ] ?? $tokens[ $i ]->text;
	}

	/**
	 * The new text of a token, or null if it is inside a group import or does
	 * not change.
	 *
	 * @param list<\PhpToken> $tokens  Tokens.
	 * @param array<int, int> $grouped Tokens inside a group import, as keys.
	 * @param array<int, int> $bare    Tokens where a bare name names a namespace, as keys.
	 * @param string          $target  What replaces `SnippetAppKit`.
	 * @param int             $i       Index of the token.
	 * @return string|null Its new text, or null.
	 */
	private static function new_text( array $tokens, array $grouped, array $bare, string $target, int $i ): ?string {
		return isset( $grouped[ $i ] ) ? null : self::change( $tokens[ $i ], isset( $bare[ $i ] ), $target );
	}

	/**
	 * The new text of a token outside the braces of a group import.
	 *
	 * @param \PhpToken $token  The token.
	 * @param bool      $bare   Whether a bare name there names a namespace.
	 * @param string    $target What replaces `SnippetAppKit`.
	 * @return string|null The new text, or null if it does not change.
	 */
	private static function change( \PhpToken $token, bool $bare, string $target ): ?string {
		return match ( true ) {
			$token->is( array( T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED ) ) => self::name( $token->text, $target ),
			$bare => self::name( $token->text, $target ),
			$token->is( T_CONSTANT_ENCAPSED_STRING ) => self::literal( $token->text, $target ),
			default => null,
		};
	}

	/**
	 * A name with the kit as its first segment, moved; `SnippetAppKit` alone
	 * is one too.
	 *
	 * @param string $name   The name, as written.
	 * @param string $target What replaces `SnippetAppKit`.
	 * @return string|null The new name, or null for any other.
	 */
	private static function name( string $name, string $target ): ?string {
		$lead  = str_starts_with( $name, '\\' ) ? '\\' : '';
		$rest  = substr( $name, strlen( $lead ) );
		$first = explode( '\\', $rest )[0];
		return self::KIT === strtolower( $first ) ? $lead . $target . substr( $rest, strlen( $first ) ) : null;
	}

	/**
	 * Where a bare `SnippetAppKit` names a namespace: after `namespace`, and in
	 * an import after `use`, `,`, `function` or `const`. Elsewhere an
	 * unqualified name is relative to the namespace it is in.
	 *
	 * @param list<\PhpToken> $tokens  Tokens.
	 * @param list<int>       $imports Indices of the tokens of the imports.
	 * @return list<int> Indices of the tokens there.
	 */
	private static function bare( array $tokens, array $imports ): array {
		return array_merge(
			array_map( static fn ( int $i ): int => Tokens::next( $tokens, $i ), Tokens::indices( $tokens, T_NAMESPACE ) ),
			array_filter( $imports, static fn ( int $i ): bool => $tokens[ Tokens::previous( $tokens, $i ) ]->is( array( T_USE, ',', T_FUNCTION, T_CONST ) ) )
		);
	}

	/**
	 * A string literal whose whole content is a name of the kit, moved with
	 * the same separator.
	 *
	 * @param string $text   The literal, quotes included.
	 * @param string $target What replaces `SnippetAppKit`.
	 * @return string|null The new literal, or null for any other.
	 * @throws \RuntimeException If PCRE fails on it, which must not pass for
	 *                           a string that does not name the kit.
	 */
	private static function literal( string $text, string $target ): ?string {
		$quote     = ltrim( $text, 'bB' )[0];
		$separator = self::SEPARATORS[ $quote ];
		$pattern   = '/^([bB]?' . $quote . ')(' . $separator . ')?snippetappkit(?=(' . $separator . ')' . self::SEGMENT
			. '(?:' . $separator . self::SEGMENT . ')*(?:::' . self::SEGMENT . ')?' . $quote . '$)/i';
		$moved     = preg_replace_callback(
			$pattern,
			static fn ( array $found ): string => self::moved( $found, $quote, $target ),
			$text
		) ?? throw new \RuntimeException( 'no se pudo comprobar si una cadena nombra el kit: ' . preg_last_error_msg() );
		return $moved === $text ? null : $moved;
	}

	/**
	 * A matched literal with its name moved, keeping the separator of the
	 * string and adding one before the name if it had it.
	 *
	 * @param array<int|string, string> $found The match: quote, separator or nothing, separator.
	 * @param string                    $quote  The quote of the literal.
	 * @param string                    $target What replaces `SnippetAppKit`.
	 * @return string The new literal.
	 */
	private static function moved( array $found, string $quote, string $target ): string {
		return $found[1] . str_replace( '\\', self::JOINS[ $quote ] ?? $found[3], ( '' === $found[2] ? '' : '\\' ) . $target );
	}

	/**
	 * The tokens inside the braces of each group import.
	 *
	 * @param list<\PhpToken> $tokens  Tokens.
	 * @param list<int>       $imports Indices of the tokens of the imports.
	 * @return list<int> Their indices.
	 */
	private static function grouped( array $tokens, array $imports ): array {
		$open = array_filter( $imports, static fn ( int $i ): bool => $tokens[ $i ]->is( ord( '{' ) ) );
		return array_merge( array(), ...array_map( static fn ( int $i ): array => range( $i, Tokens::close( $tokens, $i ) ), $open ) );
	}
}
