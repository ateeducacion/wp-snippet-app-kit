<?php
/**
 * A web page turned into a snippet.
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Build;

use SnippetAppKit\Manifest\Diagnostic;

/**
 * Builds a bundle of type `html`, as `build/pack-help.php` of formación does
 * today (R-4.6.2, D-06).
 *
 * The page goes into a function that returns it, with its images inlined as
 * `data:` URIs, because in production there are no files to serve.
 */
final class HtmlBundle {

	/**
	 * A `src` attribute that is not a `data:` URI, with double, single or no
	 * quotes and in any case; its value is group 1.
	 */
	private const SOURCE = '/(?<=\s)src\s*=\s*(?|"(?!data:)([^"]*)"|\'(?!data:)([^\']*)\'|(?!["\']|data:)([^\s>]+))/i';

	private const TYPES = array(
		'webp' => 'image/webp',
		'png'  => 'image/png',
		'jpg'  => 'image/jpeg',
	);

	/**
	 * Builds the bundle.
	 *
	 * @param string $root     Absolute path of the project.
	 * @param string $header   Header of the bundle.
	 * @param string $html     `html` of the bundle: path of the page.
	 * @param string $images   `images`: path of the directory of its images.
	 * @param string $getter `function`: name of the function that returns it.
	 * @param string $space  `namespace` of the manifest, `<Ns>`.
	 * @return array{string, list<Diagnostic>} The bundle, and the problems.
	 */
	public static function build( string $root, string $header, string $html, string $images, string $getter, string $space ): array {
		$declared = $images;
		$folder   = Files::confined( $root, $images );
		$images   = Files::normal( $images );
		$page     = Files::read( Files::confined( $root, $html ) );
		// Only its images: the directory may be the page's own, or the root.
		$files = array_filter( '' === $folder ? array() : Files::names( $folder ), static fn ( string $file ): bool => '' !== self::type( $file ) );
		preg_match_all( self::SOURCE, $page, $sources, PREG_OFFSET_CAPTURE | PREG_SET_ORDER );
		$used     = array_map( static fn ( array $source ): string => self::resolve( $html, $source[1][0] ), $sources );
		$inlined  = preg_replace_callback(
			self::SOURCE,
			static fn ( array $source ): string => self::inline( $root, $html, $source ),
			$page
		);
		$problems = array_merge(
			self::outside(
				$root,
				array(
					'html'   => $html,
					'images' => $declared,
				)
			),
			self::emptiness( $html, $page ),
			array_map( static fn ( int $line ): Diagnostic => new Diagnostic( $html, $line, Files::LINE_ENDS ), Files::line_ends( $page ) ),
			self::braces( $html, $page ),
			Postconditions::lines( $html, $page, $space ),
			// The bundle carries the page trimmed, from its first line with text.
			Postconditions::literal( $html, 1 + substr_count( $page, "\n" ) - substr_count( ltrim( $page ), "\n" ), trim( $page ) ),
			array_filter( array_map( static fn ( array $source, string $path ): ?Diagnostic => self::image( $root, $html, $images, $page, $source, $path ), $sources, $used ) ),
			self::elsewhere( $html, explode( "\n", (string) preg_replace_callback( self::SOURCE, static fn ( array $source ): string => str_repeat( "\n", substr_count( $source[0], "\n" ) ), $page ) ), $files ),
			array_map(
				static fn ( string $file ): Diagnostic => new Diagnostic( Files::normal( $images . '/' . $file ), 1, 'ninguna imagen de ' . $html . ' la usa' ),
				array_diff( $files, array_map( 'basename', $used ) )
			)
		);
		return array(
			$header . "\ndefined( 'ABSPATH' ) || exit;\n\nif ( ! function_exists( '" . $getter . "' ) ) {\n\tfunction " . $getter . "(): string {\n\t\treturn "
				. var_export( trim( (string) $inlined ), true ) . ";\n\t}\n}\n\n// phpcs:enable\n", // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- It writes the page as a PHP literal.
			Diagnostic::sort( $problems ),
		);
	}

	/**
	 * The lines that still name an image outside the `src`: a `srcset`, a
	 * link or a style keep a relative path that does not exist where the
	 * bundle runs.
	 *
	 * @param string             $html  Path of the page.
	 * @param list<string>       $lines Lines of the page without its `src`, which keep their line breaks.
	 * @param array<int, string> $files Names of the files of its images.
	 * @return list<Diagnostic> One problem for each line and image.
	 */
	private static function elsewhere( string $html, array $lines, array $files ): array {
		return array_merge(
			array(),
			...array_map(
				static fn ( string $file ): array => array_map(
					static fn ( int $i ): Diagnostic => new Diagnostic( $html, $i + 1, 'nombra `' . $file . '` fuera de un `src`, y esa ruta no existiría en producción; el bundle solo incrusta los `src`' ),
					array_keys( array_filter( $lines, static fn ( string $line ): bool => 1 === preg_match( '/(?<![\w.-])' . preg_quote( $file, '/' ) . '/', $line ) ) )
				),
				$files
			)
		);
	}

	/**
	 * The problem of a page that is missing or empty.
	 *
	 * @param string $html Path of the page.
	 * @param string $page Its contents, or '' if it is missing.
	 * @return list<Diagnostic> The problem, if it has it.
	 */
	private static function emptiness( string $html, string $page ): array {
		return '' === trim( $page ) ? array( new Diagnostic( $html, 1, 'no existe o está vacío' ) ) : array();
	}

	/**
	 * One problem for each line of the page with a brace.
	 *
	 * @param string $html Path of the page.
	 * @param string $page Its contents.
	 * @return array<int, Diagnostic> The problems.
	 */
	private static function braces( string $html, string $page ): array {
		preg_match_all( '/[{}]/', $page, $braces, PREG_OFFSET_CAPTURE );
		return array_map(
			static fn ( int $line ): Diagnostic => new Diagnostic( $html, $line, 'lleva una llave, `{` o `}`, y Code Snippets no dejaría guardar el snippet' ),
			array_unique( array_map( static fn ( array $brace ): int => self::line( $page, $brace[1] ), $braces[0] ), SORT_STRING )
		);
	}

	/**
	 * The problem with one image the page uses, if it has one.
	 *
	 * @param string                    $root   Absolute path of the project.
	 * @param string                    $html   Path of the page.
	 * @param string                    $images Path of the directory of images.
	 * @param string                    $page   Contents of the page.
	 * @param array<array{string, int}> $source The `src` attribute and where it is.
	 * @param string                    $path   Path of the image in the project.
	 * @return Diagnostic|null The problem.
	 */
	private static function image( string $root, string $html, string $images, string $page, array $source, string $path ): ?Diagnostic {
		$line = self::line( $page, $source[0][1] );
		return match ( true ) {
			'' === Files::confined( $root, $path ) => new Diagnostic( $html, $line, 'usa `' . $source[1][0] . '`, que sale del proyecto' ),
			str_starts_with( $source[1][0], '/' ), Files::normal( dirname( $path ) ) !== $images => new Diagnostic( $html, $line, 'usa `' . $source[1][0] . '`, que no está en ' . $images ),
			'' === self::type( $path ) => new Diagnostic( $html, $line, 'usa `' . $source[1][0] . '`, que no termina en .webp, .png ni .jpg' ),
			! is_file( $root . '/' . $path ) => new Diagnostic( $html, $line, 'usa `' . $source[1][0] . '`, que no existe' ),
			default => null,
		};
	}

	/**
	 * A `src` attribute as the bundle carries it: inlined if the image is in
	 * the project, and as it was if it is not.
	 *
	 * @param string               $root   Absolute path of the project.
	 * @param string               $html   Path of the page.
	 * @param array{string,string} $source The `src` attribute and the value of the image.
	 * @return string The attribute.
	 */
	private static function inline( string $root, string $html, array $source ): string {
		$path = Files::confined( $root, self::resolve( $html, $source[1] ) );
		$text = Files::contents( $path );
		return '' === $path || false === $text
			? $source[0]
			: 'src="data:' . self::type( $source[1] ) . ';base64,' . base64_encode( $text ) . '"'; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- The data: URI of an image, not code.
	}

	/**
	 * The problem of each path of the bundle that leaves the project.
	 *
	 * @param string                $root  Absolute path of the project.
	 * @param array<string, string> $paths Its paths, by their manifest key.
	 * @return list<Diagnostic> One for each.
	 */
	private static function outside( string $root, array $paths ): array {
		return array_map(
			static fn ( string $key ): Diagnostic => new Diagnostic( $paths[ $key ], 1, 'sale del proyecto, o no es una ruta relativa' ),
			array_keys( array_filter( $paths, static fn ( string $path ): bool => '' === Files::confined( $root, $path ) ) )
		);
	}

	/**
	 * Path in the project of an image the page names.
	 *
	 * @param string $html   Path of the page.
	 * @param string $source Value of the `src` attribute.
	 * @return string The path.
	 */
	private static function resolve( string $html, string $source ): string {
		return Files::normal( dirname( $html ) . '/' . $source );
	}

	/**
	 * Media type of an image, by its extension.
	 *
	 * @param string $path Path of the image.
	 * @return string The type, or an empty string if it is not webp, png or jpg.
	 */
	private static function type( string $path ): string {
		return self::TYPES[ strtolower( pathinfo( $path, PATHINFO_EXTENSION ) ) ] ?? '';
	}

	/**
	 * Line of a byte of the page.
	 *
	 * @param string $page   Contents of the page.
	 * @param int    $offset Offset of the byte.
	 * @return int Its line, from 1.
	 */
	private static function line( string $page, int $offset ): int {
		return substr_count( $page, "\n", 0, $offset ) + 1;
	}
}
