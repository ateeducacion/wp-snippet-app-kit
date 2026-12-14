<?php
/**
 * The units of a bundle and their order.
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Build;

use SnippetAppKit\Manifest\Diagnostic;

/**
 * Reads `load-order.php` as a literal list, without running it, and checks it
 * against `source` (R-4.1.1, ADR-0018).
 */
final class LoadOrder {

	/**
	 * What a token that is not part of the literal list is told.
	 */
	private const LITERAL = 'tiene que ser una lista literal; aquí hay';

	/**
	 * The units, in order.
	 *
	 * @param string       $root   Absolute path of the project.
	 * @param string       $source `source` of the manifest.
	 * @param list<string> $ignore `bundles[].ignore`: files of `source` that are not units.
	 * @return array{list<string>, list<Diagnostic>} The paths, relative to
	 *                                               `source`, that can be
	 *                                               read, and the problems.
	 */
	public static function read( string $root, string $source, array $ignore ): array {
		$base = Files::confined( $root, $source );
		if ( '' === $base ) {
			return array( array(), array( new Diagnostic( $source, 1, 'sale del proyecto, o no es una ruta relativa' ) ) );
		}
		$file = $source . '/load-order.php';
		$path = Files::confined( $root, $file );
		if ( '' === $path ) {
			return array( array(), array( new Diagnostic( $file, 1, 'sale del proyecto con un enlace; tiene que ser un fichero de ' . $source ) ) );
		}
		try {
			[ $paths, $lines, $problem ] = self::load( $file, $path );
		} catch ( \ParseError $error ) {
			return array( array(), array( new Diagnostic( $file, $error->getLine(), 'no es PHP válido: ' . $error->getMessage() ) ) );
		}
		if ( null !== $problem ) {
			return array( array(), array( $problem ) );
		}
		$messages = array_map( static fn ( int $i ): ?string => self::message( $root, $source, $paths, $i ), array_keys( $paths ) );
		return array(
			array_values( array_filter( $paths, static fn ( int $i ): bool => null === $messages[ $i ], ARRAY_FILTER_USE_KEY ) ),
			Diagnostic::sort(
				array_merge(
					array_map(
						static fn ( int $i ): Diagnostic => new Diagnostic( $file, $lines[ $i ], '`' . $paths[ $i ] . '` ' . $messages[ $i ] ),
						array_keys( array_filter( $messages ) )
					),
					array_map(
						static fn ( string $unit ): Diagnostic => new Diagnostic( $source . '/' . $unit, 1, 'no está en load-order.php ni en ignore del manifiesto, y no llegaría al bundle' ),
						array_diff( self::units( $root . '/' . $source ), array_map( static fn ( string $path ): string => Files::normal( $path ), $paths ), array_map( static fn ( string $path ): string => Files::normal( $path ), $ignore ), array( 'load-order.php' ) )
					)
				)
			),
		);
	}

	/**
	 * The paths and lines of `load-order.php`, read as a literal, or the
	 * problem.
	 *
	 * Only `return array( 'a', 'b' );` and `return [ 'a', 'b' ];`, with a
	 * final comma allowed, and the strings in single quotes or in double
	 * quotes without a backslash (ADR-0018).
	 *
	 * @param string $file Its path relative to the project, for diagnostics.
	 * @param string $path Its absolute path.
	 * @return array{list<string>, list<int>, Diagnostic|null} The paths, their
	 *                                                         lines, and the
	 *                                                         problem if it is
	 *                                                         not that list.
	 * @throws \ParseError If it is not valid PHP.
	 */
	private static function load( string $file, string $path ): array {
		if ( ! is_file( $path ) ) {
			return array( array(), array(), new Diagnostic( $file, 1, 'no existe' ) );
		}
		$tokens = self::code( Files::read( $path ) );
		$start  = self::start( $file, $tokens );
		if ( $start instanceof Diagnostic ) {
			return array( array(), array(), $start );
		}
		[ $paths, $lines, $i, $problem ] = self::entries( $file, $tokens, $start );
		return null === $problem ? self::end( $file, $tokens, $i, $paths, $lines ) : array( array(), array(), $problem );
	}

	/**
	 * The tokens of `load-order.php` that are not spaces or comments.
	 *
	 * @param string $php Its contents.
	 * @return list<\PhpToken> Its tokens.
	 * @throws \ParseError If it is not valid PHP.
	 */
	private static function code( string $php ): array {
		return array_values( array_filter( Tokens::parse( $php ), static fn ( \PhpToken $token ): bool => ! $token->is( Tokens::IGNORABLE ) ) );
	}

	/**
	 * Where the entries of the list start, or the problem with its opening.
	 *
	 * `TOKEN_PARSE` has already checked that it is valid PHP, so `array` is
	 * followed by `(`.
	 *
	 * @param string          $file   Its path relative to the project.
	 * @param list<\PhpToken> $tokens Its tokens.
	 * @return int|Diagnostic Index of the first entry, or the problem.
	 */
	private static function start( string $file, array $tokens ): int|Diagnostic {
		if ( ! self::at( $tokens, 0, T_OPEN_TAG ) ) {
			return self::problem( $file, $tokens[0] ?? null );
		}
		if ( ! self::at( $tokens, 1, T_RETURN ) ) {
			return self::problem( $file, $tokens[1] ?? null );
		}
		$array = self::at( $tokens, 2, T_ARRAY );
		if ( ! $array && ! self::at( $tokens, 2, '[' ) ) {
			return self::problem( $file, $tokens[2] ?? null );
		}
		return $array ? 4 : 3;
	}

	/**
	 * The entries of the list and their lines, and where it goes on.
	 *
	 * @param string          $file   Its path relative to the project.
	 * @param list<\PhpToken> $tokens Its tokens.
	 * @param int             $i      Index of the first entry.
	 * @return array{list<string>, list<int>, int, Diagnostic|null} The paths,
	 *                                                              their lines, the index after
	 *                                                              them, and the problem if
	 *                                                              there is one.
	 */
	private static function entries( string $file, array $tokens, int $i ): array {
		$paths = array();
		$lines = array();
		while ( self::at( $tokens, $i, T_CONSTANT_ENCAPSED_STRING ) ) {
			[ $value, $literal ] = self::literal( $tokens[ $i ] );
			if ( ! $literal ) {
				return array( array(), array(), $i, new Diagnostic( $file, $tokens[ $i ]->line, 'tiene comillas dobles con `\`; use comillas simples' ) );
			}
			$paths[] = $value;
			$lines[] = $tokens[ $i ]->line;
			++$i;
			$comma = self::at( $tokens, $i, ',' );
			$i    += $comma ? 1 : 0;
			if ( ! $comma ) {
				break;
			}
		}
		return array( $paths, $lines, $i, null );
	}

	/**
	 * Checks the close of the list, its semicolon and that nothing follows.
	 *
	 * @param string          $file   Its path relative to the project.
	 * @param list<\PhpToken> $tokens Its tokens.
	 * @param int             $i      Index after the entries.
	 * @param list<string>    $paths  The entries.
	 * @param list<int>       $lines  Their lines.
	 * @return array{list<string>, list<int>, Diagnostic|null} The paths and
	 *                                                         lines, or the problem.
	 */
	private static function end( string $file, array $tokens, int $i, array $paths, array $lines ): array {
		$close = self::at( $tokens, 2, T_ARRAY ) ? ')' : ']';
		if ( ! self::at( $tokens, $i, $close ) ) {
			return array( array(), array(), self::problem( $file, $tokens[ $i ] ?? null ) );
		}
		++$i;
		if ( ! self::at( $tokens, $i, ';' ) ) {
			return array( array(), array(), self::problem( $file, $tokens[ $i ] ?? null ) );
		}
		++$i;
		return count( $tokens ) === $i ? array( $paths, $lines, null ) : array( array(), array(), self::problem( $file, $tokens[ $i ] ) );
	}

	/**
	 * Whether the token at an index is of a kind.
	 *
	 * @param list<\PhpToken> $tokens Tokens.
	 * @param int             $i      Index.
	 * @param int|string      $kind   Token id or text.
	 * @return bool True if it is.
	 */
	private static function at( array $tokens, int $i, int|string $kind ): bool {
		return isset( $tokens[ $i ] ) && $tokens[ $i ]->is( $kind );
	}

	/**
	 * The problem of a token that is not part of the literal list.
	 *
	 * @param string         $file  Its path relative to the project.
	 * @param \PhpToken|null $token The token, or null at the end.
	 * @return Diagnostic The problem.
	 */
	private static function problem( string $file, ?\PhpToken $token ): Diagnostic {
		$message = null === $token ? 'tiene que ser una lista literal' : self::LITERAL . ' `' . trim( $token->text ) . '`';
		return new Diagnostic( $file, null === $token ? 1 : $token->line, $message );
	}

	/**
	 * The value of a string literal, and whether the rule admits it.
	 *
	 * A single-quoted string has only `\\` and `\'`; a double-quoted one is
	 * taken as written, and refused if it has a backslash, because PHP reads
	 * escapes in it that this does not.
	 *
	 * @param \PhpToken $token The token, T_CONSTANT_ENCAPSED_STRING.
	 * @return array{string, bool} Its value, and whether it is admitted.
	 */
	private static function literal( \PhpToken $token ): array {
		$inner = substr( $token->text, 1, -1 );
		if ( "'" !== $token->text[0] ) {
			return str_contains( $inner, '\\' ) ? array( '', false ) : array( $inner, true );
		}
		return array( (string) preg_replace( '/\\\\([\\\\\'])/', '$1', $inner ), true );
	}

	/**
	 * What is wrong with one entry of the list, if anything.
	 *
	 * @param string       $root   Absolute path of the project.
	 * @param string       $source `source` of the manifest.
	 * @param list<string> $paths  The entries.
	 * @param int          $i      Index of the entry.
	 * @return string|null The problem.
	 */
	private static function message( string $root, string $source, array $paths, int $i ): ?string {
		$path = $paths[ $i ];
		$file = Files::confined( $root, $source . '/' . $path );
		return match ( true ) {
			str_contains( $path, '\\' ) => 'separa con `\\`; las rutas van con `/`',
			str_starts_with( $path, '/' ), 1 === preg_match( '/^[A-Za-z]:/', $path ) => 'es una ruta absoluta; tiene que ser relativa a ' . $source,
			in_array( '..', explode( '/', $path ), true ) => 'sale de ' . $source . ' con `..`',
			Files::normal( $path ) !== $path => 'tiene `.` o `/` de más; escríbala como `' . Files::normal( $path ) . '`',
			in_array( $path, array_slice( $paths, 0, $i ), true ) => 'está repetida',
			'' === $file => 'sale del proyecto con un enlace; tiene que ser un fichero de ' . $source,
			! self::readable( $file ) => 'no existe o no se puede leer',
			default => null,
		};
	}

	/**
	 * Whether a path is a file that can be read.
	 *
	 * @param string $path Absolute path.
	 * @return bool True if it is.
	 */
	private static function readable( string $path ): bool {
		return is_file( $path ) && is_readable( $path );
	}

	/**
	 * Every `.php` file under a directory.
	 *
	 * @param string $dir Absolute path of the directory, which exists: `load-order.php` is in it.
	 * @return array<string> Paths relative to it, in no order: the problems
	 *                       they give are sorted.
	 */
	private static function units( string $dir ): array {
		$files = array_map(
			static fn ( string $file ): string => substr( $file, strlen( $dir ) + 1 ),
			array_keys( iterator_to_array( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ) ) ) )
		);
		// Hidden files and directories are left out, as Files::names() leaves them out.
		return array_filter( $files, static fn ( string $file ): bool => self::is_unit( $file ) );
	}

	/**
	 * Whether a relative path is a PHP file that is not hidden.
	 *
	 * @param string $file The path.
	 * @return bool True if it is.
	 */
	private static function is_unit( string $file ): bool {
		return str_ends_with( strtolower( $file ), '.php' ) && ! str_contains( '/' . $file, '/.' );
	}
}
