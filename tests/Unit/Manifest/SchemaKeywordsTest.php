<?php
/**
 * Tests that the schema stays within what the validator understands (R-3.4).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Unit\Manifest;

use PHPUnit\Framework\TestCase;
use SnippetAppKit\Manifest\ManifestValidator;

/**
 * The validator interprets only some keywords; the schema must not use any other.
 */
final class SchemaKeywordsTest extends TestCase {

	/**
	 * The kit's schema, decoded into arrays.
	 *
	 * @return array<mixed> Schema.
	 */
	public static function schema(): array {
		return (array) json_decode( (string) file_get_contents( ManifestValidator::SCHEMA ), true );
	}

	/**
	 * Every schema node, with where it is.
	 *
	 * @param array<mixed> $node  Schema node.
	 * @param string       $where Its JSON pointer in the schema, with `#`.
	 * @return array<string, array<mixed>> Pointer => node.
	 */
	public static function nodes( array $node, string $where = '#' ): array {
		$nodes = array( $where => $node );
		foreach ( array( 'properties', '$defs' ) as $map ) {
			foreach ( (array) ( $node[ $map ] ?? array() ) as $name => $child ) {
				$nodes += self::nodes( (array) $child, "{$where}/{$map}/{$name}" );
			}
		}
		foreach ( array( 'items', 'if', 'then', 'else' ) as $keyword ) {
			if ( isset( $node[ $keyword ] ) ) {
				$nodes += self::nodes( (array) $node[ $keyword ], "{$where}/{$keyword}" );
			}
		}
		return $nodes;
	}

	/**
	 * R-3.4: the schema uses exactly the keywords the validator knows, so a new one fails here.
	 */
	public function test_schema_uses_the_known_keywords(): void {
		$used = array();
		foreach ( self::nodes( self::schema() ) as $node ) {
			$used = array_merge( $used, array_map( 'strval', array_keys( $node ) ) );
		}
		$used  = array_values( array_unique( $used, SORT_STRING ) );
		$known = ManifestValidator::keywords();
		sort( $used, SORT_STRING );
		sort( $known, SORT_STRING );
		$this->assertSame( $known, $used );
	}

	/**
	 * R-3.4: each keyword keeps to the form the validator assumes (its Node type).
	 */
	public function test_schema_keeps_to_the_validator_limits(): void {
		$schema = self::schema();
		$defs   = array_keys( (array) $schema['$defs'] );
		foreach ( self::nodes( $schema ) as $where => $node ) {
			$this->assertSame( isset( $node['minimum'] ), isset( $node['maximum'] ), "{$where}: minimum y maximum van juntos" );
			$this->assertContains( $node['minLength'] ?? 1, array( 1 ), "{$where}: minLength es 1" );
			$this->assertContains( $node['minItems'] ?? 1, array( 1 ), "{$where}: minItems es 1" );
			$this->assertContains( $node['uniqueItems'] ?? true, array( true ), "{$where}: uniqueItems es true" );
			$this->assertContains( $node['type'] ?? 'object', array( 'object', 'array', 'string', 'integer' ), "{$where}: type" );
			$this->assertFalse( ( isset( $node['enum'] ) || isset( $node['const'] ) ) && isset( $node['type'] ), "{$where}: enum y const sin type" );
			$this->assertSame( isset( $node['if'] ), isset( $node['then'], $node['else'] ), "{$where}: if con then y else" );
			$this->assertContainsOnlyString( (array) ( $node['enum'] ?? array() ), "{$where}: enum de cadenas" );
			$this->assertIsString( $node['const'] ?? '', "{$where}: const es una cadena" );
			if ( isset( $node['additionalProperties'] ) ) {
				$this->assertFalse( $node['additionalProperties'], $where );
				$this->assertArrayHasKey( 'properties', $node, "{$where}: additionalProperties sin properties" );
			}
			if ( isset( $node['$ref'] ) ) {
				$this->assertIsString( $node['$ref'], $where );
				$this->assertMatchesRegularExpression( '~^#/\$defs/(' . implode( '|', $defs ) . ')$~', $node['$ref'], $where );
			}
			if ( isset( $node['pattern'] ) ) {
				$this->assertIsString( $node['pattern'], $where );
				$this->assertStringNotContainsString( '~', $node['pattern'], "{$where}: ~ es el delimitador" );
				$this->assertNotFalse( @preg_match( '~' . $node['pattern'] . '~uD', '' ), "{$where}: patrón válido" ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- the assertion reports an invalid pattern.
			}
			foreach ( (array) ( $node['required'] ?? array() ) as $name ) {
				$this->assertIsString( $name, $where );
				$this->assertArrayHasKey( $name, (array) ( $node['properties'] ?? array() ), "{$where}: {$name} es obligatoria pero no está en properties" );
			}
		}
	}
}
