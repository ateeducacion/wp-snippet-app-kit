<?php
/**
 * Checks on a finished bundle.
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Build;

/**
 * What every bundle must be before it is written (R-4.5.4, R-2.3.2).
 *
 * The packer builds the bundle so that all of this holds. A failure here is
 * a bug in the kit, not in the app, so it is an error and not a diagnostic.
 */
final class Postconditions {

	/**
	 * A name of the kit's development code, which never reaches a bundle
	 * (R-2.3.2), with one `\` or two, as in a string.
	 */
	public const DEVELOPMENT = '/snippetappkit\\\\{1,2}(build|dev|manifest|cli)\b/i';

	private const FOOTER_COMMENT = '// phpcs:enable';

	/**
	 * Checks a bundle.
	 *
	 * @param string      $bundle The bundle.
	 * @param string      $header The header it must start with.
	 * @param string|null $prefix `prefix` of the manifest for a `src` bundle,
	 *                            whose guards are checked; null for `html`.
	 * @return list<string> What is wrong, or nothing.
	 */
	public static function check( string $bundle, string $header, ?string $prefix ): array {
		try {
			$tokens = Tokens::parse( $bundle );
		} catch ( \CompileError $error ) {
			return array( 'no es PHP válido: ' . $error->getMessage() );
		}
		$comments = array_filter(
			$tokens,
			static fn ( \PhpToken $token ): bool => $token->pos >= strlen( $header ) && self::is_comment( $token )
		);
		return array_keys(
			array_filter(
				array(
					'no empieza por su cabecera' => ! str_starts_with( $bundle, $header ),
					'falta la guarda de ABSPATH y de doble evaluación tras el primer namespace' => null !== $prefix && ! self::guarded( substr( $bundle, strlen( $header ) ), $prefix ),
					'quedan comentarios'         => array() !== $comments,
					'nombra código de desarrollo del kit (R-2.3.2)' => 1 === preg_match( self::DEVELOPMENT, $bundle ),
				)
			)
		);
	}

	/**
	 * Whether a token of the body is a comment other than the footer's.
	 *
	 * @param \PhpToken $token A token after the header.
	 * @return bool True if it is.
	 */
	private static function is_comment( \PhpToken $token ): bool {
		return $token->is( array( T_COMMENT, T_DOC_COMMENT ) ) && self::FOOTER_COMMENT !== $token->text;
	}

	/**
	 * Whether the body opens with its namespace, then `ABSPATH`, then the guard (R-4.2.4).
	 *
	 * Comments are gone by now, so only whitespace can come before the first
	 * `namespace`.
	 *
	 * @param string $body   The bundle after its header.
	 * @param string $prefix `prefix` of the manifest.
	 * @return bool True if the guard is where it must be.
	 */
	private static function guarded( string $body, string $prefix ): bool {
		$constant = strtoupper( $prefix ) . '_BUNDLE_LOADED';
		return 1 === preg_match( '/\A\s*namespace\s[^;]+;\s*defined\( \'ABSPATH\' \) \|\| exit;\s*if \( \\\\defined\( \'' . $constant . '\' \) \) \{\n\treturn;\n\}\n\\\\define\( \'' . $constant . '\', true \);/', $body );
	}
}
