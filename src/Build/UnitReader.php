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
		} catch ( \CompileError $error ) {
			// ParseError is a CompileError; `final final class` throws the parent.
			return array( '', array( new Diagnostic( $path, $error->getLine(), 'no es PHP válido: ' . $error->getMessage() ) ) );
		}
		$start    = ( Tokens::indices( $tokens, T_OPEN_TAG )[0] ?? count( $tokens ) ) + 1;
		$body     = trim( Tokens::text( array_slice( $tokens, $start, self::tail( $tokens )[0] - $start ) ) );
		$parses   = self::parses( $body );
		$problems = array_merge(
			array_map( static fn ( int $line ): array => array( $line, Files::LINE_ENDS ), Files::line_ends( $code ) ),
			self::opening( $code, $tokens ),
			self::ending( $tokens ),
			self::broken( $parses, $start, $tokens ),
			self::kit( $tokens, $app_namespace ),
			self::rewritten( $tokens, $app_namespace ),
			self::forbidden( $tokens ),
			self::top_level( $tokens ),
			self::bare_exists( $tokens ),
			self::namespaces( $tokens, $start, $app_namespace ),
			self::class_likes( $tokens )
		);
		return array(
			$parses ? $body : '',
			Diagnostic::sort( array_map( static fn ( array $problem ): Diagnostic => new Diagnostic( $path, $problem[0], $problem[1] ), $problems ) ),
		);
	}

	/**
	 * Whether the code of a unit, without `<?php` or a final `?>`, is PHP.
	 *
	 * @param string $body That code.
	 * @return bool True if it parses.
	 */
	private static function parses( string $body ): bool {
		try {
			Tokens::parse( '<?php ' . $body );
			return true;
		} catch ( \CompileError ) {
			return false;
		}
	}

	/**
	 * The problem of a unit whose code stops being PHP once its final `?>`
	 * is gone: a `?>` also ends a statement, so `$a = 1 ?>` loses its `;`.
	 *
	 * The whole unit parses, so if it starts with `<?php` and its body does
	 * not, the body lost a final `?>`. If it does not start with `<?php`, what
	 * comes before is opening()'s problem.
	 *
	 * @param bool            $parses Whether its body parses.
	 * @param int             $start  Index of the first token after `<?php`.
	 * @param list<\PhpToken> $tokens Tokens of the unit.
	 * @return list<array{int, string}> Line and message of the problem, if any.
	 */
	private static function broken( bool $parses, int $start, array $tokens ): array {
		return match ( true ) {
			$parses, 1 !== $start => array(),
			default => array( array( $tokens[ self::tail( $tokens )[0] ]->line, 'el `?>` final cierra una sentencia sin `;`, y sin él la unidad deja de ser PHP válido; escriba el `;`' ) ),
		};
	}

	/**
	 * Names of the kit's development code, which the postcondition of
	 * R-2.3.2 would reject in the bundle, also as `<Ns>\Kit\…`.
	 *
	 * @param list<\PhpToken> $tokens        Tokens of the unit.
	 * @param string          $app_namespace The app's root namespace.
	 * @return array<int, array{int, string}> Line and message of each.
	 */
	private static function kit( array $tokens, string $app_namespace ): array {
		$pattern = Postconditions::development( $app_namespace );
		$imports = Scopes::statements( $tokens );
		$aliases = Scopes::aliases( $tokens );
		$spaces  = Scopes::spaces( $tokens );
		// A namespace declared in the kit's, and what it declares, is declaration()'s (R-5.8).
		$lines = array_merge(
			array_map( static fn ( int $i ): int => $tokens[ $i ]->line, array_keys( array_filter( $imports, static fn ( array $names ): bool => 1 === preg_match( $pattern, implode( ' ', array_column( $names, 1 ) ) ) ) ) ),
			array_map( static fn ( \PhpToken $token ): int => $token->line, array_filter( array_diff_key( $tokens, array_flip( self::declared( $tokens ) ) ), static fn ( \PhpToken $token, int $i ): bool => self::names_kit( $token, Scopes::in( $spaces, $i ), $aliases, $pattern ), ARRAY_FILTER_USE_BOTH ) )
		);
		return array_map( static fn ( int $line ): array => array( $line, Postconditions::NAMES ), array_unique( $lines, SORT_STRING ) );
	}

	/**
	 * What runs as the unit loads and would do more in the bundle: a
	 * `return`, which would end every unit after it too, and HTML between
	 * `?>` and `<?php`, which would be printed on every request.
	 *
	 * @param list<\PhpToken> $tokens Tokens.
	 * @return array<int, array{int, string}> Line and message of each.
	 */
	private static function top_level( array $tokens ): array {
		$html = array_filter( Tokens::indices( $tokens, T_INLINE_HTML ), static fn ( int $i ): bool => self::html_ends( $tokens, $i ) );
		return array_map(
			static fn ( int $i ): array => self::top_level_message( $tokens[ $i ] ),
			array_diff( array_merge( Tokens::indices( $tokens, T_RETURN ), $html ), Scopes::functions( $tokens ) )
		);
	}

	/**
	 * Whether a token names the kit's development code: as written, or for a
	 * qualified or relative name also as PHP resolves it, through what the
	 * unit imports or its namespace.
	 *
	 * @param \PhpToken             $token   The token.
	 * @param string                $space   The namespace it is in.
	 * @param array<string, string> $aliases What the unit imports, by alias.
	 * @param string                $pattern Postconditions::development().
	 * @return bool Whether it does, outside a comment.
	 */
	private static function names_kit( \PhpToken $token, string $space, array $aliases, string $pattern ): bool {
		return match ( true ) {
			$token->is( array( T_COMMENT, T_DOC_COMMENT ) ) => false,
			$token->is( array( T_NAME_QUALIFIED, T_NAME_RELATIVE ) ) => 1 === preg_match( $pattern, $token->text . ' ' . Scopes::resolve( $token->text, $space, $aliases ) ),
			default => 1 === preg_match( $pattern, $token->text ),
		};
	}

	/**
	 * Each `class_exists` or `function_exists` without a quoted name next,
	 * outside class-like bodies, which both validators skip whole: Code
	 * Snippets takes the next quoted string of the bundle for the name, which
	 * may be the guard of another declaration.
	 *
	 * @param list<\PhpToken> $tokens Tokens of the unit.
	 * @return array<int, array{int, string}> Line and message of each.
	 */
	private static function bare_exists( array $tokens ): array {
		return array_map(
			static fn ( int $i ): array => array( $tokens[ $i ]->line, 'llama a `' . $tokens[ $i ]->text . '` sin un nombre entre comillas, y Code Snippets tomaría por nombre la siguiente cadena del bundle, que puede ser la guarda de otra declaración, y no dejaría guardarlo; escriba `\\' . $tokens[ $i ]->text . '`, que no interpreta' ),
			array_filter( array_diff( array_keys( $tokens ), Scopes::bodies( $tokens ) ), static fn ( int $i ): bool => self::is_bare_exists( $tokens, $i ) )
		);
	}

	/**
	 * Whether a token is `class_exists` or `function_exists` without a quoted
	 * name next.
	 *
	 * @param list<\PhpToken> $tokens Tokens.
	 * @param int             $i      Index of the token.
	 * @return bool Whether it is.
	 */
	private static function is_bare_exists( array $tokens, int $i ): bool {
		return $tokens[ $i ]->is( array( 'class_exists', 'function_exists' ) ) && true !== ( $tokens[ Tokens::next( $tokens, Tokens::next( $tokens, $i ) ) ] ?? null )?->is( T_CONSTANT_ENCAPSED_STRING );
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
	 * The name each `namespace` declaration of a unit declares.
	 *
	 * @param list<\PhpToken> $tokens Tokens of the unit.
	 * @return list<int> Index of the token after each `namespace`.
	 */
	private static function declared( array $tokens ): array {
		return array_map( static fn ( int $i ): int => Tokens::next( $tokens, $i ), Tokens::indices( $tokens, T_NAMESPACE ) );
	}

	/**
	 * The names of the kit that rewriting would point elsewhere, as it reads
	 * their text and not what they resolve to (R-4.1.3, R-5.1): a
	 * `use SnippetAppKit` without `as`, which would import `Kit`, and a
	 * qualified name without a leading `\` outside a `use` and the
	 * `namespace`, which PHP resolves against the unit's namespace.
	 *
	 * @param list<\PhpToken> $tokens        Tokens of the unit.
	 * @param string          $app_namespace The app's root namespace.
	 * @return list<array{int, string}> Line and message of each problem.
	 */
	private static function rewritten( array $tokens, string $app_namespace ): array {
		$pattern  = Postconditions::development( $app_namespace );
		$names    = NamespaceRewriter::names( $tokens );
		$imports  = Scopes::imports( $tokens );
		$declared = self::declared( $tokens );
		$bare     = array_filter( array_intersect( $names, $imports ), static fn ( int $i ): bool => self::is_bare_import( $tokens, $i ) );
		// A name of the development code is kit()'s, which rejects it with or without `\`.
		$relative = array_filter( array_diff( $names, $imports, $declared ), static fn ( int $i ): bool => self::is_relative( $tokens[ $i ], $pattern ) );
		// With an alias called like the kit for something else, a leading `\` would point at the kit.
		$aliased = 'snippetappkit' !== ( Scopes::aliases( $tokens )['snippetappkit'] ?? 'snippetappkit' );
		return array_merge(
			array_map( static fn ( int $i ): array => array( $tokens[ $i ]->line, 'importa `' . ltrim( $tokens[ $i ]->text, '\\' ) . '` sin `as`, y en el bundle importaría `Kit` en su lugar; póngale un alias o importe el namespace que use' ), $bare ),
			array_map( static fn ( int $i ): array => self::relative_message( $tokens[ $i ], $aliased ), $relative )
		);
	}

	/**
	 * Constructions that are wrong wherever they appear.
	 *
	 * @param list<\PhpToken> $tokens Tokens of the unit.
	 * @return array<int, array{int, string}> Line and message of each problem.
	 */
	private static function forbidden( array $tokens ): array {
		$imports = array_flip( Scopes::imports( $tokens ) );
		return array_filter( array_map( static fn ( int $i ): ?array => self::forbidden_at( $tokens, $i, $imports ), array_keys( $tokens ) ) );
	}

	/**
	 * Whether one token is a construction that is wrong wherever it appears.
	 *
	 * @param list<\PhpToken> $tokens  Tokens of the unit.
	 * @param int             $i       Index of the token.
	 * @param array<int, int> $imports The tokens of its `use`, as keys.
	 * @return array{int, string}|null Line and message, or null.
	 */
	private static function forbidden_at( array $tokens, int $i, array $imports ): ?array {
		$line = $tokens[ $i ]->line;
		return match ( true ) {
			$tokens[ $i ]->is( T_DECLARE ) => array( $line, 'usa `declare(...)`, que no puede ir en medio de un fichero concatenado' ),
			$tokens[ $i ]->is( T_HALT_COMPILER ) => array( $line, 'usa `__halt_compiler()`, que no puede ir en medio de un fichero concatenado' ),
			$tokens[ $i ]->is( array( T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES ) ) => array( $line, 'interpolación con llaves («{$…}» o «${…}»): Code Snippets cuenta mal las llaves y no dejaría guardar el bundle; escríbala sin llaves o concatenando' ),
			self::is_use_function( $tokens[ $i ], isset( $imports[ $i ] ) ) => array( $line, 'usa `use function`, también dentro de un `use` agrupado, que el validador de Code Snippets toma por una declaración; llame a la función por su nombre completo' ),
			default => null,
		};
	}

	/**
	 * Whether a token is the `function` of `use function` or of a group
	 * `use X\{function y}`.
	 *
	 * @param \PhpToken $token  The token.
	 * @param bool      $import Whether it is inside a `use`.
	 * @return bool True if it is.
	 */
	private static function is_use_function( \PhpToken $token, bool $import ): bool {
		return $token->is( T_FUNCTION ) && $import;
	}

	/**
	 * Problems with the `namespace` declarations (G-11, R-5.8).
	 *
	 * @param list<\PhpToken> $tokens        Tokens of the unit.
	 * @param int             $start         Index of the first token after `<?php`.
	 * @param string          $app_namespace The app's root namespace.
	 * @return list<array{int, string}> Line and message of each problem.
	 */
	private static function namespaces( array $tokens, int $start, string $app_namespace ): array {
		$declarations = Tokens::indices( $tokens, T_NAMESPACE );
		return array_merge(
			self::first( $tokens, $start, $declarations[0] ?? null ),
			...array_map( static fn ( int $i ): array => self::declaration( $tokens, $i, $app_namespace ), $declarations )
		);
	}

	/**
	 * A unit whose code does not start with its `namespace`: it declares none
	 * (G-11), or has code before it, which PHP only accepts as the very first
	 * statement.
	 *
	 * What comes before `<?php` is opening()'s.
	 *
	 * @param list<\PhpToken> $tokens    Tokens of the unit.
	 * @param int             $start     Index of the first token after `<?php`.
	 * @param int|null        $declared  Index of its first `namespace`, if any.
	 * @return list<array{int, string}> Line and message of the problem, if it has code.
	 */
	private static function first( array $tokens, int $start, ?int $declared ): array {
		$code = array_filter( array_slice( $tokens, $start, null, true ), static fn ( \PhpToken $token ): bool => ! $token->is( self::NOT_CODE ) );
		// Nothing is wrong when the first code is the namespace, or there is no code.
		return array_map(
			static fn ( \PhpToken $token ): array => self::first_message( $token, $declared ),
			array_key_first( $code ) === $declared ? array() : array_slice( $code, 0, 1 )
		);
	}

	/**
	 * Problems with one `namespace` declaration: braces, or the kit's reserved
	 * namespace, also as `SnippetAppKit\…`, which rewriting moves there (R-5.8).
	 *
	 * @param list<\PhpToken> $tokens        Tokens of the unit.
	 * @param int             $i             Index of the `namespace` token.
	 * @param string          $app_namespace The app's root namespace.
	 * @return array<int, array{int, string}> Line and message of each problem.
	 */
	private static function declaration( array $tokens, int $i, string $app_namespace ): array {
		$name     = $tokens[ Tokens::next( $tokens, $i ) ];
		$end      = $tokens[ Tokens::next( $tokens, Tokens::next( $tokens, $i ) ) ];
		$moved    = NamespaceRewriter::callable( $name->text, $app_namespace );
		$reserved = str_starts_with( strtolower( $moved . '\\' ), strtolower( $app_namespace . '\\Kit\\' ) );
		$line     = $tokens[ $i ]->line;
		return array_filter(
			array(
				self::shape( $name, $end, $line ),
				$reserved ? array( $line, 'declara `' . $name->text . '`' . ( $moved === $name->text ? '' : ', que en el bundle es `' . $moved . '`' ) . ', y `' . $app_namespace . '\\Kit` y lo que cuelga de él están reservados para el kit' ) : null,
			)
		);
	}

	/**
	 * The problem with how a `namespace` declaration ends, if any.
	 *
	 * @param \PhpToken $name The token after `namespace`: its name, or `{`.
	 * @param \PhpToken $end  The token after the name.
	 * @param int       $line Line of the `namespace`.
	 * @return array{int, string}|null Line and message.
	 */
	private static function shape( \PhpToken $name, \PhpToken $end, int $line ): ?array {
		return match ( true ) {
			$name->is( '{' ), $end->is( '{' ) => array( $line, 'declara el `namespace` con llaves; el bundle solo admite `namespace X;`, porque su pie tiene que quedar dentro del último' ),
			$end->is( T_CLOSE_TAG ) => array( $line, 'cierra el `namespace` con `?>` en lugar de `;`, y el bundle no sabría dónde poner su guarda' ),
			default => null,
		};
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
			static fn ( int $j ): bool => Tokens::declares_method( $tokens, $j )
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
	 * Unqualified names between the `class` of an anonymous class and its
	 * body: in its arguments, or what it extends or implements (G-09).
	 *
	 * The validator of Code Snippets takes the first one as the name of a new
	 * class. With TOKEN_PARSE the `class` of `X::class` is a T_STRING too,
	 * and the validator skips it.
	 *
	 * @param list<\PhpToken> $tokens Tokens of the unit.
	 * @param int             $i      Index of its `class` keyword.
	 * @return array<int, array{int, string}> Line and message of each problem.
	 */
	private static function anonymous( array $tokens, int $i ): array {
		$body    = Tokens::body( $tokens, $i );
		$between = array_diff( range( Tokens::next( $tokens, $i ), $body ), array( $body ) );
		return array_merge(
			array_map(
				static fn ( int $j ): array => array( $tokens[ $j ]->line, 'la clase anónima lleva `' . $tokens[ $j ]->text . '` sin cualificar entre `class` y `{`, y el validador de Code Snippets lo tomaría por una clase nueva; escriba el nombre completo o pase los argumentos en variables' ),
				array_filter( $between, static fn ( int $j ): bool => self::is_unqualified( $tokens[ $j ] ) )
			),
			// The validator skips to the first `{` after `class`: one in the
			// arguments, as a closure's, leaves the body as loose code.
			array_map(
				static fn ( int $j ): array => array( $tokens[ $j ]->line, 'la clase anónima lleva una llave entre `class` y su cuerpo, y el validador de Code Snippets tomaría ese cuerpo por código suelto y sus métodos por funciones; pase los argumentos en variables' ),
				array_filter( $between, static fn ( int $j ): bool => $tokens[ $j ]->is( ord( '{' ) ) )
			)
		);
	}

	/**
	 * What is wrong with a top-level `return` or HTML, by its token.
	 *
	 * @param \PhpToken $token The token.
	 * @return array{int, string} Its line and the problem.
	 */
	private static function top_level_message( \PhpToken $token ): array {
		return array( $token->line, $token->is( T_RETURN ) ? 'tiene un `return` fuera de una función: sola, la unidad acaba ahí, pero en el bundle acabaría el snippet entero y lo que va detrás no cargaría; meta lo que sigue en un `if`' : 'tiene HTML entre `?>` y `<?php` fuera de una función, que saldría en cada petición al cargar el snippet' );
	}

	/**
	 * Whether a token imports the bare namespace of the kit without `as`.
	 *
	 * @param list<\PhpToken> $tokens Tokens of the unit.
	 * @param int             $i      Index of the token.
	 * @return bool True if it does.
	 */
	private static function is_bare_import( array $tokens, int $i ): bool {
		return 'snippetappkit' === strtolower( ltrim( $tokens[ $i ]->text, '\\' ) ) && ! $tokens[ Tokens::next( $tokens, $i ) ]->is( array( T_AS, T_NS_SEPARATOR ) );
	}

	/**
	 * Whether a name is qualified without a leading `\` and is not the
	 * development code, so PHP resolves it against the unit's namespace.
	 *
	 * @param \PhpToken $token   The token.
	 * @param string    $pattern Postconditions::development().
	 * @return bool True if it is.
	 */
	private static function is_relative( \PhpToken $token, string $pattern ): bool {
		return $token->is( T_NAME_QUALIFIED ) && 1 !== preg_match( $pattern, $token->text );
	}

	/**
	 * What is wrong with a relative name.
	 *
	 * @param \PhpToken $token   The token.
	 * @param bool      $aliased Whether an alias called like the kit names something else.
	 * @return array{int, string} Its line and the problem.
	 */
	private static function relative_message( \PhpToken $token, bool $aliased ): array {
		return array( $token->line, $aliased ? 'escribe `' . $token->text . '` con un alias que se llama como el kit, y en el bundle apuntaría a otro nombre; cambie el alias' : 'escribe `' . $token->text . '` sin `\\` delante, y PHP lo resuelve contra el namespace de la unidad, así que en el bundle apuntaría a otro nombre; escriba `\\' . $token->text . '`' );
	}

	/**
	 * What is wrong with the first code of a unit before its namespace.
	 *
	 * @param \PhpToken $token    The token.
	 * @param int|null  $declared Index of its first `namespace`, if any.
	 * @return array{int, string} Its line and the problem.
	 */
	private static function first_message( \PhpToken $token, ?int $declared ): array {
		return array( $token->line, null === $declared ? 'no declara `namespace` y heredaría el de la unidad anterior' : 'tiene código antes de su `namespace`, y PHP solo lo acepta como primera sentencia' );
	}

	/**
	 * Whether an inline HTML token is followed by an opening tag: HTML between
	 * `?>` and `<?php`, which would be printed.
	 *
	 * @param list<\PhpToken> $tokens Tokens.
	 * @param int             $i      Index of the HTML token.
	 * @return bool True if it is.
	 */
	private static function html_ends( array $tokens, int $i ): bool {
		return 0 < $i && true === ( $tokens[ $i + 1 ] ?? null )?->is( array( T_OPEN_TAG, T_OPEN_TAG_WITH_ECHO ) );
	}

	/**
	 * Whether a token is an unqualified name that is not `class`, which the
	 * validator of Code Snippets would take for a new class.
	 *
	 * @param \PhpToken $token The token.
	 * @return bool True if it is.
	 */
	private static function is_unqualified( \PhpToken $token ): bool {
		return $token->is( T_STRING ) && 'class' !== strtolower( $token->text );
	}
}
