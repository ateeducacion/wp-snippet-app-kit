<?php
/**
 * Tests for the manifest validator (R-3.1, R-3.3, R-3.5, R-3.6, R-4.6.1).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Unit\Manifest;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SnippetAppKit\Manifest\Diagnostic;
use SnippetAppKit\Manifest\ManifestValidator;

/**
 * Each manifest of tests/fixtures/manifests/ gets exactly the diagnostics it expects.
 */
final class ManifestValidatorTest extends TestCase {

	private const CORPUS = __DIR__ . '/../../fixtures/manifests';

	/**
	 * Validates a manifest with the kit's schema.
	 *
	 * @param string $json Manifest.
	 * @return list<string> Formatted diagnostics.
	 */
	private static function validate( string $json ): array {
		$validator = new ManifestValidator( (string) file_get_contents( ManifestValidator::SCHEMA ) );
		return array_map( static fn ( Diagnostic $diagnostic ): string => $diagnostic->format(), $validator->validate( 'snippet-app.json', $json ) );
	}

	/**
	 * The manifests of the corpus: the valid ones expect nothing, each invalid one
	 * expects the lines of the .txt file next to it.
	 *
	 * @return array<string, array{string, list<string>}> Name => file and expected diagnostics.
	 */
	public static function corpus(): array {
		$cases = array();
		foreach ( (array) glob( self::CORPUS . '/*/*.json' ) as $file ) {
			$expected = (string) @file_get_contents( substr( (string) $file, 0, -5 ) . '.txt' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a valid manifest has no .txt.
			$cases[ basename( dirname( (string) $file ) ) . '/' . basename( (string) $file ) ] = array( (string) $file, array_values( array_filter( explode( "\n", $expected ) ) ) );
		}
		return $cases;
	}

	/**
	 * R-3.3, R-3.5, R-3.6, R-4.6.1: the corpus, rule by rule, with every problem at once.
	 *
	 * @param string       $file     Manifest.
	 * @param list<string> $expected Diagnostics, in order.
	 */
	#[DataProvider( 'corpus' )]
	public function test_corpus( string $file, array $expected ): void {
		$this->assertSame( 'invalid' === basename( dirname( $file ) ), array() !== $expected, 'un manifiesto inválido dice qué espera' );
		$this->assertSame( $expected, self::validate( (string) file_get_contents( $file ) ) );
	}

	/**
	 * A pattern is anchored as in ECMA-262: `$` does not match before a trailing newline.
	 *
	 * This case stays out of the corpus of SchemaDifferentialTest: json-schema
	 * builds `~pattern~u`, where `$` does match there.
	 */
	public function test_trailing_newline_breaks_a_pattern(): void {
		$manifest = (string) file_get_contents( self::CORPUS . '/valid/completo.json' );
		$this->assertSame(
			array( 'snippet-app.json:/prefix: debe ser una cadena que cumpla ^[a-z]{2,5}$' ),
			self::validate( str_replace( '"prefix": "eje"', '"prefix": "eje\\n"', $manifest ) )
		);
	}

	/**
	 * R-3.6: every object of the schema rejects keys it does not declare.
	 */
	public function test_every_object_closes_its_keys(): void {
		$objects = 0;
		foreach ( SchemaKeywordsTest::nodes( SchemaKeywordsTest::schema() ) as $where => $node ) {
			if ( 'object' === ( $node['type'] ?? null ) ) {
				$this->assertSame( false, $node['additionalProperties'] ?? null, $where );
				++$objects;
			}
		}
		$this->assertGreaterThan( 5, $objects );
	}

	/**
	 * A schema that is not JSON cannot build a validator.
	 */
	public function test_schema_must_be_json(): void {
		$this->expectException( \JsonException::class );
		new ManifestValidator( '{' );
	}
}
