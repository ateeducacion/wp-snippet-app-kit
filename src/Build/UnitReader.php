<?php
/**
 * Reading and checking one unit of an app's source (R-4.1).
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Build;

use SnippetAppKit\Manifest\Diagnostic;

/**
 * Turns a unit into the code that goes into the bundle, or says why it cannot.
 *
 * The constructions it rejects are those of R-4.1.3, each with the reason the
 * inventory found: they would break the concatenated bundle or the validator
 * that Code Snippets runs when a snippet is saved.
 */
final class UnitReader {

	private const NOT_CODE = array( T_OPEN_TAG, T_CLOSE_TAG, T_WHITESPACE, T_COMMENT, T_DOC_COMMENT );

	private const CLASS_LIKES = array(
		T_INTERFACE => 'la interfaz',
		T_TRAIT     => 'el trait',
		T_ENUM      => 'el enum',
	);

	/**
	 * Reads a unit.
	 *
	 * @param string $path          Path of the unit, relative to the project.
	 * @param string $code          Its contents.
	 * @param string $app_namespace The app's root namespace, from the manifest.
	 * @return array{string, list<Diagnostic>} The code without `<?php`, a final
	 *                                         `?>` or the space around them, and
	 *                                         its problems, sorted.
	 */
	public static function read( string $path, string $code, string $app_namespace ): array {
		try {
			$tokens = Tokens::parse( $code );
		} catch ( \ParseError $error ) {
			return array( '', array( new Diagnostic( $path, $error->getLine(), 'no es PHP válido: ' . $error->getMessage() ) ) );
		}
		$start    = ( Tokens::indices( $tokens, T_OPEN_TAG )[0] ?? count( $tokens ) ) + 1;
		$body     = trim( Tokens::text( array_slice( $tokens, $start, self::tail( $tokens )[0] - $start ) ) );
		$broken   = self::broken( $body, $tokens );
		$problems = array_merge(
			self::opening( $code, $tokens ),
			self::ending( $tokens ),
			$broken,
			self::forbidden( $tokens ),
			self::namespaces( $tokens, $app_namespace ),
			self::class_likes( $tokens )
		);
		return array(
			array() === $broken ? $body : '',
			Diagnostic::sort( array_map( static fn ( array $problem ): Diagnostic => new Diagnostic( $path, $problem[0], $problem[1] ), $problems ) ),
		);
	}

	/**
	 * Whether the code stops being PHP once its final `?>` is gone.
	 *
	 * A `?>` also ends a statement, so `$a = 1 ?>` loses its `;` with it.
	 *
	 * @param string          $body   Code of the unit, without `<?php` or a final `?>`.
	 * @param list<\PhpToken> $tokens Tokens of the unit.
	 * @return list<array{int, string}> Line and message of the problem, if any.
	 */
	private static function broken( string $body, array $tokens ): array {
		try {
			Tokens::parse( '<?php ' . $body );
			return array();
		} catch ( \ParseError ) {
			return array( array( $tokens[ self::tail( $tokens )[0] ]->line, 'el `?>` final cierra una sentencia sin `;`, y sin él la unidad deja de ser PHP válido; escriba el `;`' ) );
		}
	}

	/**
	 * Problems before the opening tag: a BOM (G-04) or anything else, `<?=` included.
	 *
	 * @param string          $code   Contents of the unit.
	 * @param list<\PhpToken> $tokens Its tokens.
	 * @return list<array{int, string}> Line and message of each problem.
	 */
	private static function opening( string $code, array $tokens ): array {
		return match ( true ) {
			str_starts_with( $code, "\u{FEFF}" ) => array( array( 1, 'empieza por una marca de orden de bytes (BOM), que dejaría un `<?php` en medio del bundle' ) ),
			array() === $tokens, $tokens[0]->is( T_OPEN_TAG ) => array(),
			default => array( array( 1, 'no empieza por `<?php`: lo que vaya delante, también `<?=`, saldría como HTML al cargar el snippet' ) ),
		};
	}

	/**
	 * A final `?>` followed by something other than whitespace (G-03).
	 *
	 * @param list<\PhpToken> $tokens Tokens of the unit.
	 * @return list<array{int, string}> Line and message of the problem, if any.
	 */
	private static function ending( array $tokens ): array {
		[ $close, $html ] = self::tail( $tokens );
		return '' === trim( $html ) ? array() : array( array( $tokens[ $close ]->line, 'acaba en `?>` seguido de HTML, y la unidad siguiente quedaría en modo HTML' ) );
	}

	/**
	 * Where the code of a unit ends: before a final `?>`, if it has one.
	 *
	 * @param list<\PhpToken> $tokens Tokens of the unit.
	 * @return array{int, string} Index where the code ends, and the HTML after
	 *                            the final `?>`.
	 */
	private static function tail( array $tokens ): array {
		$last  = count( $tokens ) - 1;
		$close = true === ( $tokens[ $last ] ?? null )?->is( T_INLINE_HTML ) ? $last - 1 : $last;
		return true === ( $tokens[ $close ] ?? null )?->is( T_CLOSE_TAG )
			? array( $close, Tokens::text( array_slice( $tokens, $close + 1 ) ) )
			: array( count( $tokens ), '' );
	}

	/**
	 * Constructions that are wrong wherever they appear.
	 *
	 * @param list<\PhpToken> $tokens Tokens of the unit.
	 * @return array<int, array{int, string}> Line and message of each problem.
	 */
	private static function forbidden( array $tokens ): array {
		return array_filter( array_map( static fn ( int $i ): ?array => self::forbidden_at( $tokens, $i ), array_keys( $tokens ) ) );
	}

	/**
	 * Whether one token is a construction that is wrong wherever it appears.
	 *
	 * @param list<\PhpToken> $tokens Tokens of the unit.
	 * @param int             $i      Index of the token.
	 * @return array{int, string}|null Line and message, or null.
	 */
	private static function forbidden_at( array $tokens, int $i ): ?array {
		$line = $tokens[ $i ]->line;
		return match ( true ) {
			$tokens[ $i ]->is( T_DECLARE ) => array( $line, 'usa `declare(...)`, que no puede ir en medio de un fichero concatenado' ),
			$tokens[ $i ]->is( T_HALT_COMPILER ) => array( $line, 'usa `__halt_compiler()`, que no puede ir en medio de un fichero concatenado' ),
			$tokens[ $i ]->is( array( T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES ) ) => array( $line, 'interpolación con llaves («{$…}» o «${…}»): Code Snippets cuenta mal las llaves y no dejaría guardar el bundle; escríbala sin llaves o concatenando' ),
			self::is_use_function( $tokens, $i ) => array( $line, 'usa `use function`, que el validador de Code Snippets toma por una declaración; llame a la función por su nombre completo' ),
			default => null,
		};
	}

	/**
	 * Whether a token is the `function` of `use function`.
	 *
	 * @param list<\PhpToken> $tokens Tokens of the unit.
	 * @param int             $i      Index of the token.
	 * @return bool True if it is.
	 */
	private static function is_use_function( array $tokens, int $i ): bool {
		return $tokens[ $i ]->is( T_FUNCTION ) && $tokens[ Tokens::previous( $tokens, $i ) ]->is( T_USE );
	}

	/**
	 * Problems with the `namespace` declarations (G-11, R-5.8).
	 *
	 * @param list<\PhpToken> $tokens        Tokens of the unit.
	 * @param string          $app_namespace The app's root namespace.
	 * @return list<array{int, string}> Line and message of each problem.
	 */
	private static function namespaces( array $tokens, string $app_namespace ): array {
		$declarations = Tokens::indices( $tokens, T_NAMESPACE );
		return array_merge(
			array() === $declarations ? self::missing( $tokens ) : array(),
			...array_map( static fn ( int $i ): array => self::declaration( $tokens, $i, $app_namespace ), $declarations )
		);
	}

	/**
	 * A unit with code and without `namespace` (G-11).
	 *
	 * @param list<\PhpToken> $tokens Tokens of a unit that declares no namespace.
	 * @return list<array{int, string}> Line and message of the problem, if it has code.
	 */
	private static function missing( array $tokens ): array {
		$code = array_values( array_filter( $tokens, static fn ( \PhpToken $token ): bool => ! $token->is( self::NOT_CODE ) ) );
		return array() === $code ? array() : array( array( $code[0]->line, 'no declara `namespace` y heredaría el de la unidad anterior' ) );
	}

	/**
	 * Problems with one `namespace` declaration: braces, or the kit's reserved namespace.
	 *
	 * @param list<\PhpToken> $tokens        Tokens of the unit.
	 * @param int             $i             Index of the `namespace` token.
	 * @param string          $app_namespace The app's root namespace.
	 * @return array<int, array{int, string}> Line and message of each problem.
	 */
	private static function declaration( array $tokens, int $i, string $app_namespace ): array {
		$name     = $tokens[ Tokens::next( $tokens, $i ) ];
		$braced   = $tokens[ Tokens::find( $tokens, $i, array( ';', '{' ) ) ]->is( '{' );
		$reserved = str_starts_with( strtolower( $name->text . '\\' ), strtolower( $app_namespace . '\\Kit\\' ) );
		$line     = $tokens[ $i ]->line;
		return array_filter(
			array(
				$braced ? array( $line, 'declara el `namespace` con llaves; el bundle solo admite `namespace X;`, porque su pie tiene que quedar dentro del último' ) : null,
				$reserved ? array( $line, 'declara `' . $name->text . '`, y `' . $app_namespace . '\\Kit` y lo que cuelga de él están reservados para el kit' ) : null,
			)
		);
	}

	/**
	 * Problems with interfaces, traits, enums and anonymous classes (G-08, G-09).
	 *
	 * @param list<\PhpToken> $tokens Tokens of the unit.
	 * @return list<array{int, string}> Line and message of each problem.
	 */
	private static function class_likes( array $tokens ): array {
		return array_merge(
			...array_map( static fn ( int $i ): array => self::methods( $tokens, $i ), Tokens::indices( $tokens, array_keys( self::CLASS_LIKES ) ) ),
			...array_map( static fn ( int $i ): array => self::anonymous( $tokens, $i ), array_filter( Tokens::indices( $tokens, T_CLASS ), static fn ( int $i ): bool => self::is_anonymous( $tokens, $i ) ) )
		);
	}

	/**
	 * Whether an interface, trait or enum declares methods (G-08).
	 *
	 * @param list<\PhpToken> $tokens Tokens of the unit.
	 * @param int             $i      Index of its keyword.
	 * @return list<array{int, string}> Line and message of the problem, if any.
	 */
	private static function methods( array $tokens, int $i ): array {
		$open    = Tokens::body( $tokens, $i );
		$methods = array_filter(
			range( $open, Tokens::close( $tokens, $open ) ),
			static fn ( int $j ): bool => $tokens[ $j ]->is( T_FUNCTION ) && null !== Tokens::function_name( $tokens, $j )
		);
		return array() === $methods ? array() : array(
			array(
				$tokens[ $i ]->line,
				self::CLASS_LIKES[ $tokens[ $i ]->id ] . ' `' . $tokens[ Tokens::next( $tokens, $i ) ]->text . '` declara métodos, y el validador de Code Snippets los vería como funciones sueltas',
			),
		);
	}

	/**
	 * Whether a `class` keyword starts an anonymous class.
	 *
	 * @param list<\PhpToken> $tokens Tokens of the unit.
	 * @param int             $i      Index of a `class` token.
	 * @return bool True for the `class` of `new class`. With TOKEN_PARSE the
	 *              `class` of `Foo::class` is a T_STRING, so a `class` token
	 *              either names a class or starts an anonymous one.
	 */
	private static function is_anonymous( array $tokens, int $i ): bool {
		return ! $tokens[ Tokens::next( $tokens, $i ) ]->is( T_STRING );
	}

	/**
	 * Unqualified names that an anonymous class extends or implements (G-09).
	 *
	 * @param list<\PhpToken> $tokens Tokens of the unit.
	 * @param int             $i      Index of its `class` keyword.
	 * @return array<int, array{int, string}> Line and message of each problem.
	 */
	private static function anonymous( array $tokens, int $i ): array {
		$open  = Tokens::body( $tokens, $i );
		$args  = Tokens::next( $tokens, $i );
		$start = $tokens[ $args ]->is( '(' ) ? Tokens::close( $tokens, $args ) : $args;
		$names = array_filter( range( $start, $open ), static fn ( int $j ): bool => $tokens[ $j ]->is( T_STRING ) );
		return array_map(
			static fn ( int $j ): array => array( $tokens[ $j ]->line, 'la clase anónima extiende o implementa `' . $tokens[ $j ]->text . '` sin cualificar, y el validador de Code Snippets lo tomaría por una clase nueva; escriba su nombre completo' ),
			$names
		);
	}
}
