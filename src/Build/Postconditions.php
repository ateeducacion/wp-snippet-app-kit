<?php
/**
 * Checks on a finished bundle.
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Build;

use SnippetAppKit\Manifest\Diagnostic;

/**
 * What every bundle must be before it is written (R-4.5.4, R-2.3.2).
 *
 * The packer builds the bundle so that all of this holds. A failure here is
 * a bug in the kit, not in the app, so it is an error and not a diagnostic.
 */
final class Postconditions {

	/**
	 * The problem of something the app writes that names the kit's
	 * development code.
	 */
	public const NAMES = 'nombra el código de desarrollo del kit (`SnippetAppKit\\Build`, `Dev`, `Manifest` o `Cli`, también bajo `<Ns>\\Kit`), que no llega a producción';

	private const FOOTER_COMMENT = '// phpcs:enable';

	/**
	 * The pattern of a name of the kit's development code, which never
	 * reaches a bundle (R-2.3.2): under `SnippetAppKit`, or under `<Ns>\Kit`,
	 * where rewriting moves it (R-5.1). With one `\` or two, as in a string;
	 * `MySnippetAppKit` is another name, and so is either at the end of
	 * another namespace, as `Vendor\SnippetAppKit` or `Vendor\<Ns>\Kit` (R-5.4).
	 *
	 * @param string $space The app's namespace, `<Ns>`: PHP names joined by
	 *                      `\`, with nothing to quote.
	 * @return string A regular expression.
	 */
	public static function development( string $space ): string {
		$moved = str_replace( '\\', '\\\\{1,2}', $space ) . '\\\\{1,2}kit';
		return '/(?<![\w\x80-\xff]\\\\)(?<![\w\x80-\xff]\\\\\\\\)\b(?:snippetappkit|' . $moved . ')\\\\{1,2}(build|dev|manifest|cli)\b/i';
	}

	/**
	 * The problem of a text that the bundle carries as a string and that is
	 * only a name of the kit (R-5.7): an asset, or the page of an `html`
	 * bundle, which are not rewritten.
	 *
	 * @param string $path Its path.
	 * @param int    $line The line where that text starts.
	 * @param string $text What the bundle carries of it.
	 * @return list<Diagnostic> The problem, if it has it.
	 */
	public static function literal( string $path, int $line, string $text ): array {
		return NamespaceRewriter::remains( Tokens::parse( '<?php ' . var_export( $text, true ) . ';' ) ) // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- As the bundle writes it.
			? array( new Diagnostic( $path, $line, 'solo contiene un nombre del kit, que el bundle llevaría como una cadena sin reescribir (R-5.7)' ) )
			: array();
	}

	/**
	 * A bundle that passes every postcondition (R-4.5.4).
	 *
	 * Every input already has its diagnostic, so a failure here is a bug of
	 * the kit, and nothing is written.
	 *
	 * @param string      $output `output` of the bundle.
	 * @param string      $bundle The bundle.
	 * @param string      $header Its header.
	 * @param string|null $prefix As for check().
	 * @param string      $space  As for check().
	 * @return string The bundle.
	 * @throws \RuntimeException If a postcondition fails.
	 */
	public static function enforce( string $output, string $bundle, string $header, ?string $prefix, string $space ): string {
		$failures = self::check( $bundle, $header, $prefix, $space );
		return array() === $failures ? $bundle : throw new \RuntimeException( $output . ': ' . implode( '; ', $failures ) );
	}

	/**
	 * One problem for each line of a text that names the kit's development
	 * code (R-2.3.2).
	 *
	 * @param string $path  Its path.
	 * @param string $text  The text.
	 * @param string $space The app's namespace, `<Ns>`.
	 * @return list<Diagnostic> The problems.
	 */
	public static function lines( string $path, string $text, string $space ): array {
		$pattern = self::development( $space );
		return array_map(
			static fn ( int $i ): Diagnostic => new Diagnostic( $path, $i + 1, self::NAMES ),
			array_keys( array_filter( explode( "\n", $text ), static fn ( string $line ): bool => 1 === preg_match( $pattern, $line ) ) )
		);
	}

	/**
	 * Checks a bundle.
	 *
	 * @param string      $bundle The bundle.
	 * @param string      $header The header it must start with.
	 * @param string|null $prefix `prefix` of the manifest for a `src` bundle,
	 *                            whose guards are checked; null for `html`.
	 * @param string      $space  `namespace` of the manifest, `<Ns>`.
	 * @return list<string> What is wrong, or nothing.
	 */
	public static function check( string $bundle, string $header, ?string $prefix, string $space ): array {
		try {
			$tokens = Tokens::parse( $bundle );
		} catch ( \CompileError $error ) {
			return array( 'no es PHP válido: ' . $error->getMessage() );
		}
		$comments = array_filter(
			$tokens,
			static fn ( \PhpToken $token ): bool => self::after_header( $token, $header )
		);
		return array_keys(
			array_filter(
				array(
					'no empieza por su cabecera' => ! str_starts_with( $bundle, $header ),
					'falta la guarda de ABSPATH y de doble evaluación tras el primer namespace' => null !== $prefix && ! self::guarded( substr( $bundle, strlen( $header ) ), $prefix ),
					'quedan comentarios'         => array() !== $comments,
					'nombra código de desarrollo del kit (R-2.3.2)' => 1 === preg_match( self::development( $space ), $bundle ),
					'queda un nombre del kit sin reescribir (R-5.7)' => NamespaceRewriter::remains( $tokens ),
				)
			)
		);
	}

	/**
	 * Whether a token is a comment of the body, after the header.
	 *
	 * @param \PhpToken $token  A token of the bundle.
	 * @param string    $header The header it must come after.
	 * @return bool True if it is.
	 */
	private static function after_header( \PhpToken $token, string $header ): bool {
		return $token->pos >= strlen( $header ) && self::is_comment( $token );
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
