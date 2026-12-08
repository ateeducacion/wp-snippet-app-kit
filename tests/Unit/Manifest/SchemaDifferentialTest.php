<?php
/**
 * Differential test of the manifest validator (R-3.4).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Unit\Manifest;

use JsonSchema\Constraints\Constraint;
use JsonSchema\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SnippetAppKit\Manifest\ManifestValidator;

/**
 * The kit's validator and justinrainbow/json-schema give the same verdict on the corpus.
 */
final class SchemaDifferentialTest extends TestCase {

	/**
	 * Every manifest of the corpus.
	 *
	 * @return array<string, array{string}> Name => file.
	 */
	public static function corpus(): array {
		$cases = array();
		foreach ( (array) glob( __DIR__ . '/../../fixtures/manifests/*/*.json' ) as $file ) {
			$cases[ basename( dirname( (string) $file ) ) . '/' . basename( (string) $file ) ] = array( (string) $file );
		}
		return $cases;
	}

	/**
	 * R-3.4: same verdict as json-schema, and the one the corpus directory says.
	 *
	 * Version 6 of json-schema does not know draft 2020-12, so it reads the
	 * schema as 2019-09 in strict mode. SchemaKeywordsTest keeps the schema to keywords
	 * that mean the same in both.
	 *
	 * @param string $file Manifest.
	 */
	#[DataProvider( 'corpus' )]
	public function test_same_verdict( string $file ): void {
		$json = (string) file_get_contents( $file );
		/**
		 * The schema is an object.
		 *
		 * @var \stdClass $schema
		 */
		$schema              = json_decode( (string) file_get_contents( ManifestValidator::SCHEMA ) );
		$schema->{'$schema'} = 'https://json-schema.org/draft/2019-09/schema';
		$document            = json_decode( $json );
		$other               = new Validator();
		$other->validate( $document, $schema, Constraint::CHECK_MODE_STRICT );
		$ours = array() === ( new ManifestValidator( (string) file_get_contents( ManifestValidator::SCHEMA ) ) )->validate( 'snippet-app.json', $json );
		$this->assertSame( $other->isValid(), $ours, (string) json_encode( $other->getErrors() ) );
		$this->assertSame( 'valid' === basename( dirname( $file ) ), $ours );
	}
}
