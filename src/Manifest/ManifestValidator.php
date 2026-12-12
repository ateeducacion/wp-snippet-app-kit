<?php
/**
 * Validation of snippet-app.json against the kit's schema.
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Manifest;

/**
 * Validates a manifest by interpreting a JSON Schema (R-3.1 to R-3.6).
 *
 * The schema is decoded into arrays and the manifest into objects, so that `{}`
 * and `[]` stay apart in the manifest. Only the keywords of keywords() are
 * understood, with their JSON Schema 2020-12 meaning, and SchemaKeywordsTest
 * fails if the kit's schema starts using another or breaks one of the limits
 * written in Node. A pattern is anchored as in ECMA-262: `$` does not match
 * before a trailing newline.
 *
 * Node declares every keyword as present because a keyword's value is only
 * read after check() has found the keyword in the node.
 *
 * There is no `foreach` and every `match` ends in `default`: it was written
 * when src/ was held to 100 % of paths, which Xdebug cannot reach through
 * them (ADR-0005). Paths are only reported now (ADR-0017), and a `foreach`
 * is fine where it reads better.
 *
 * @phpstan-type Node array{
 *     type: 'object'|'array'|'string'|'integer',
 *     enum: list<string>,
 *     const: string,
 *     minLength: int,
 *     minimum: int,
 *     maximum: int,
 *     pattern: string,
 *     minItems: int,
 *     uniqueItems: true,
 *     properties: array<string, array<mixed>>,
 *     required: list<string>,
 *     additionalProperties: false,
 *     items: array<mixed>,
 *     '$ref': string,
 *     if: array<mixed>,
 *     then: array<mixed>,
 *     else: array<mixed>,
 *     '$defs': array<string, array<mixed>>
 * }
 */
final class ManifestValidator {

	/**
	 * The kit's schema, the only source of the rules (R-3.4).
	 */
	public const SCHEMA = __DIR__ . '/../../schema/snippet-app.schema.json';

	/**
	 * Keywords that test the value itself, with the words that describe them.
	 *
	 * A value that breaks any of them gets one diagnostic that names them all,
	 * in this order: `debe ser un entero entre 1 y 100`. `minLength` and
	 * `minItems` are always 1, and `minimum` comes with `maximum`.
	 */
	private const PHRASES = array(
		'type'        => ' %type%',
		'enum'        => ' uno de: %enum%',
		'const'       => ' %const%',
		'minLength'   => ' no vacía',
		'minimum'     => ' entre %minimum% y %maximum%',
		'maximum'     => '',
		'pattern'     => ' que cumpla %pattern%',
		'minItems'    => ' no vacía',
		'uniqueItems' => ' sin repetidos',
	);

	/**
	 * Keywords that look inside an object or a list, or at another schema.
	 */
	private const STRUCTURE = array(
		'properties'           => true,
		'required'             => true,
		'additionalProperties' => true,
		'items'                => true,
		'$ref'                 => true,
		'if'                   => true,
	);

	/**
	 * Keywords read by another keyword, or that only document.
	 */
	private const PASSIVE = array( 'then', 'else', '$defs', '$schema', 'title', 'description', 'default' );

	/**
	 * How a message names each type.
	 */
	private const TYPES = array(
		'object'  => 'un objeto',
		'array'   => 'una lista',
		'string'  => 'una cadena',
		'integer' => 'un entero',
	);

	/**
	 * The schema, decoded into arrays.
	 *
	 * @var array<mixed>
	 */
	private readonly array $root;

	/**
	 * Creates a validator.
	 *
	 * @param string $schema The schema, as JSON; normally the contents of SCHEMA.
	 * @throws \JsonException If the schema is not JSON.
	 */
	public function __construct( string $schema ) {
		/**
		 * The schema is an object, so it decodes into an array.
		 *
		 * @var array<mixed> $root
		 */
		$root       = json_decode( $schema, true, flags: JSON_THROW_ON_ERROR );
		$this->root = $root;
	}

	/**
	 * The keywords this validator understands.
	 *
	 * @return list<string>
	 */
	public static function keywords(): array {
		return array( ...array_keys( self::PHRASES ), ...array_keys( self::STRUCTURE ), ...self::PASSIVE );
	}

	/**
	 * Validates a manifest.
	 *
	 * @param string $path Path of the manifest, for the diagnostics.
	 * @param string $json Its contents.
	 * @return list<Diagnostic> Every problem at once, sorted; empty if it is valid.
	 */
	public function validate( string $path, string $json ): array {
		try {
			$manifest = json_decode( $json, flags: JSON_THROW_ON_ERROR );
		} catch ( \JsonException ) {
			return array( new Diagnostic( $path, 1, 'no es JSON válido' ) );
		}
		return Diagnostic::sort(
			array_map(
				static fn ( array $error ): Diagnostic => new Diagnostic( $path, $error[0], $error[1] ),
				$this->check( $this->root, $manifest, '' )
			)
		);
	}

	/**
	 * Checks a value against a schema node.
	 *
	 * @param array<mixed> $schema  Schema node.
	 * @param mixed        $value   Value.
	 * @param string       $pointer Where the value is.
	 * @return list<array{string, string}> Pointer and message of each problem.
	 */
	private function check( array $schema, mixed $value, string $pointer ): array {
		/**
		 * The node, with the shape SchemaKeywordsTest guarantees.
		 *
		 * @var Node $node
		 */
		$node   = $schema;
		$rules  = array_intersect_key( self::PHRASES, $node );
		$broken = array_filter(
			array_keys( $rules ),
			/**
			 * Whether the value breaks a keyword.
			 *
			 * @param key-of<self::PHRASES> $keyword Keyword.
			 */
			static fn ( string $keyword ): bool => ! self::holds( $keyword, $node, $value )
		);
		$errors = array() === $broken ? array() : array( array( $pointer, 'debe ser' . self::describe( $rules, $node ) ) );
		return array_merge(
			$errors,
			...array_map(
				fn ( string $keyword ): array => $this->inside( $keyword, $node, $value, $pointer ),
				array_keys( array_intersect_key( self::STRUCTURE, $node ) )
			)
		);
	}

	/**
	 * Whether a value meets a keyword that tests the value itself.
	 *
	 * @param key-of<self::PHRASES> $keyword Keyword.
	 * @param Node                  $node    Schema node that has it.
	 * @param mixed                 $value   Value.
	 * @return bool True if the value meets it. The last arm is `uniqueItems`.
	 */
	private static function holds( string $keyword, array $node, mixed $value ): bool {
		return match ( $keyword ) {
			'type'        => self::is_type( $node['type'], $value ),
			'enum'        => in_array( $value, $node['enum'], true ),
			'const'       => $value === $node['const'],
			'minLength'   => ! is_string( $value ) || preg_match_all( '/./su', $value ) >= $node['minLength'],
			'minimum'     => ! self::is_number( $value ) || $value >= $node['minimum'],
			'maximum'     => ! self::is_number( $value ) || $value <= $node['maximum'],
			'pattern'     => ! is_string( $value ) || 1 === preg_match( '~' . $node['pattern'] . '~uD', $value ),
			'minItems'    => ! is_array( $value ) || count( $value ) >= $node['minItems'],
			default       => ! is_array( $value ) || count( $value ) === count( array_unique( array_map( 'json_encode', $value ), SORT_STRING ) ),
		};
	}

	/**
	 * Whether a value has a JSON type.
	 *
	 * @param 'object'|'array'|'string'|'integer' $type  Type name.
	 * @param mixed                               $value Value.
	 * @return bool True if it has it. The last arm is `integer`, which may be
	 *              written as `15.0`.
	 */
	private static function is_type( string $type, mixed $value ): bool {
		return match ( $type ) {
			'object'  => $value instanceof \stdClass,
			'array'   => is_array( $value ),
			'string'  => is_string( $value ),
			default   => self::is_number( $value ) && 0.0 === fmod( $value, 1.0 ),
		};
	}

	/**
	 * Whether a value is a JSON number.
	 *
	 * @param mixed $value Value.
	 * @return bool True for integers and floats.
	 *
	 * @phpstan-assert-if-true int|float $value
	 */
	private static function is_number( mixed $value ): bool {
		return is_int( $value ) || is_float( $value );
	}

	/**
	 * Describes what a value must be to meet the keywords that test it.
	 *
	 * @param array<key-of<self::PHRASES>, string> $rules Phrases of those keywords.
	 * @param Node                                 $node  Schema node that has them.
	 * @return string The phrases, filled in.
	 */
	private static function describe( array $rules, array $node ): string {
		$keywords = array_keys( $rules );
		return strtr(
			implode( '', $rules ),
			array_combine(
				array_map( static fn ( string $keyword ): string => '%' . $keyword . '%', $keywords ),
				array_map( static fn ( string $keyword ): string => self::show( $keyword, $node ), $keywords )
			)
		);
	}

	/**
	 * Writes a keyword's value for a message.
	 *
	 * @param key-of<self::PHRASES> $keyword Keyword.
	 * @param Node                  $node    Schema node that has it.
	 * @return string The type's name, the pattern as it is, or JSON.
	 */
	private static function show( string $keyword, array $node ): string {
		return match ( $keyword ) {
			'type'    => self::TYPES[ $node['type'] ],
			'pattern' => $node['pattern'],
			'enum'    => implode( ', ', array_map( self::json( ... ), $node['enum'] ) ),
			default   => self::json( $node[ $keyword ] ),
		};
	}

	/**
	 * Encodes a value as JSON.
	 *
	 * @param mixed $value Value.
	 * @return string JSON.
	 */
	private static function json( mixed $value ): string {
		return json_encode( $value, JSON_THROW_ON_ERROR );
	}

	/**
	 * Checks a keyword that looks inside the value or at another schema.
	 *
	 * @param key-of<self::STRUCTURE> $keyword Keyword.
	 * @param Node                    $node    Schema node that has it.
	 * @param mixed                   $value   Value.
	 * @param string                  $pointer Where the value is.
	 * @return list<array{string, string}> Pointer and message of each problem. The
	 *                                     last arm is `if`.
	 */
	private function inside( string $keyword, array $node, mixed $value, string $pointer ): array {
		/**
		 * The root, with the shape SchemaKeywordsTest guarantees.
		 *
		 * @var Node $root
		 */
		$root = $this->root;
		return match ( $keyword ) {
			'properties'           => $this->properties( $node['properties'], $value, $pointer ),
			'required'             => self::required( $node['required'], $value, $pointer ),
			'additionalProperties' => self::additional( $node['properties'], $value, $pointer ),
			'items'                => $this->items( $node['items'], $value, $pointer ),
			'$ref'                 => $this->check( $root['$defs'][ substr( $node['$ref'], strlen( '#/$defs/' ) ) ], $value, $pointer ),
			default                => $this->check( array() === $this->check( $node['if'], $value, $pointer ) ? $node['then'] : $node['else'], $value, $pointer ),
		};
	}

	/**
	 * The members of an object.
	 *
	 * @param mixed $value Value.
	 * @return array<mixed> Its properties, or nothing if it is not an object.
	 */
	private static function members( mixed $value ): array {
		return $value instanceof \stdClass ? get_object_vars( $value ) : array();
	}

	/**
	 * Checks the properties an object has against their schemas.
	 *
	 * @param array<string, array<mixed>> $properties Property name => schema.
	 * @param mixed                       $value      Value.
	 * @param string                      $pointer    Where the value is.
	 * @return list<array{string, string}> Pointer and message of each problem.
	 */
	private function properties( array $properties, mixed $value, string $pointer ): array {
		$members = self::members( $value );
		return array_merge(
			...array_map(
				fn ( int|string $name ): array => $this->check( $properties[ $name ], $members[ $name ], Diagnostic::pointer( $pointer, $name ) ),
				array_keys( array_intersect_key( $properties, $members ) )
			)
		);
	}

	/**
	 * Names the required properties an object lacks.
	 *
	 * @param list<string> $required Required property names.
	 * @param mixed        $value    Value.
	 * @param string       $pointer  Where the value is.
	 * @return list<array{string, string}> Pointer and message of each problem.
	 */
	private static function required( array $required, mixed $value, string $pointer ): array {
		$missing = $value instanceof \stdClass ? array_diff_key( array_flip( $required ), get_object_vars( $value ) ) : array();
		return array_map(
			static fn ( int|string $name ): array => array( Diagnostic::pointer( $pointer, $name ), 'es obligatoria' ),
			array_keys( $missing )
		);
	}

	/**
	 * Names the properties of an object that its schema does not declare.
	 *
	 * @param array<string, array<mixed>> $properties Declared property name => schema.
	 * @param mixed                       $value      Value.
	 * @param string                      $pointer    Where the value is.
	 * @return list<array{string, string}> Pointer and message of each problem.
	 */
	private static function additional( array $properties, mixed $value, string $pointer ): array {
		return array_map(
			static fn ( int|string $name ): array => array( Diagnostic::pointer( $pointer, $name ), 'no se admite' ),
			array_keys( array_diff_key( self::members( $value ), $properties ) )
		);
	}

	/**
	 * Checks each item of a list against a schema.
	 *
	 * @param array<mixed> $schema  Schema of the items.
	 * @param mixed        $value   Value.
	 * @param string       $pointer Where the value is.
	 * @return list<array{string, string}> Pointer and message of each problem.
	 */
	private function items( array $schema, mixed $value, string $pointer ): array {
		$list = is_array( $value ) ? $value : array();
		return array_merge(
			...array_map(
				fn ( int|string $index, mixed $item ): array => $this->check( $schema, $item, Diagnostic::pointer( $pointer, $index ) ),
				array_keys( $list ),
				$list
			)
		);
	}
}
