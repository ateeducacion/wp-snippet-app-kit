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
 * Reads `load-order.php` and checks it against `source` (R-4.1.1).
 */
final class LoadOrder {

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
			$order = self::load( $path );
		} catch ( \Throwable $error ) {
			return array( array(), array( new Diagnostic( $file, realpath( $path ) === $error->getFile() ? $error->getLine() : 1, 'no se puede cargar: ' . $error->getMessage() ) ) );
		}
		$paths    = array_values( array_filter( $order, 'is_string' ) );
		$tokens   = Tokens::parse( Files::read( $path ) );
		$messages = array_map( static fn ( int $i ): ?string => self::message( $root, $source, $paths, $i ), array_keys( $paths ) );
		return array(
			array_values( array_filter( $paths, static fn ( int $i ): bool => null === $messages[ $i ], ARRAY_FILTER_USE_KEY ) ),
			Diagnostic::sort(
				array_merge(
					self::is_list_of_paths( $order, $paths ) ? array() : array( new Diagnostic( $file, 1, 'tiene que devolver una lista de rutas' ) ),
					array_map(
						static fn ( int $i ): Diagnostic => new Diagnostic( $file, self::line( $tokens, $paths, $i ), '`' . $paths[ $i ] . '` ' . $messages[ $i ] ),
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
	 * Whether `load-order.php` returned a list of strings only.
	 *
	 * @param array<mixed> $order What it returned.
	 * @param list<string> $paths The strings in it.
	 * @return bool True if that is all it returned, as a list.
	 */
	private static function is_list_of_paths( array $order, array $paths ): bool {
		return array_is_list( $order ) && count( $paths ) === count( $order );
	}

	/**
	 * Runs `load-order.php`.
	 *
	 * @param string $path Its absolute path.
	 * @return array<mixed> What it returns.
	 * @throws \RuntimeException If it is missing or does not return an array.
	 */
	private static function load( string $path ): array {
		$order = is_file( $path ) ? ( static fn (): mixed => require $path )() : throw new \RuntimeException( 'no existe' );
		return is_array( $order ) ? $order : throw new \RuntimeException( 'no devuelve un array' );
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
	 * Line of an entry: that of its own string literal.
	 *
	 * @param list<\PhpToken> $tokens Tokens of `load-order.php`.
	 * @param list<string>    $paths  The entries.
	 * @param int             $i      Index of the entry.
	 * @return int The line of the string that is this entry, counting repeated
	 *             values in order, or 1 if the entry was built at run time.
	 */
	private static function line( array $tokens, array $paths, int $i ): int {
		$same = array_values( array_filter( $tokens, static fn ( \PhpToken $token ): bool => self::is_string( $token, $paths[ $i ] ) ) );
		return $same[ count( array_keys( array_slice( $paths, 0, $i ), $paths[ $i ], true ) ) ]->line ?? 1;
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

	/**
	 * Whether a token is the string literal of a path.
	 *
	 * @param \PhpToken $token The token.
	 * @param string    $path  The path.
	 * @return bool True if it is.
	 */
	private static function is_string( \PhpToken $token, string $path ): bool {
		return $token->is( T_CONSTANT_ENCAPSED_STRING ) && stripslashes( substr( $token->text, 1, -1 ) ) === $path;
	}
}
