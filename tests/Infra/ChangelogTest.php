<?php
/**
 * The shape of CHANGELOG.md (R-15.4).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Infra;

use PHPUnit\Framework\TestCase;
use SnippetAppKit\Cli\Init;

/**
 * CHANGELOG.md follows Keep a Changelog, with its types in Spanish.
 */
final class ChangelogTest extends TestCase {

	/**
	 * The six types of Keep a Changelog in Spanish, and the known
	 * limitations, which its preamble explains.
	 */
	private const TYPES = array( 'Añadido', 'Cambiado', 'Obsoleto', 'Eliminado', 'Corregido', 'Seguridad', 'Limitaciones conocidas' );

	/**
	 * R-15.4: the title, Unreleased first, then each version with its date,
	 * newest first, the first one being this version of the kit, and in each,
	 * sections of the known types, once and with entries.
	 */
	public function test_keep_a_changelog(): void {
		$text = (string) file_get_contents( dirname( __DIR__, 2 ) . '/CHANGELOG.md' );
		$this->assertStringStartsWith( "# Changelog\n", $text );
		$this->assertStringContainsString( 'Limitaciones conocidas', explode( "\n## ", $text, 2 )[0] );
		$this->assertDoesNotMatchRegularExpression( '/^### /m', explode( "\n## ", $text, 2 )[0] );

		$sections = array_slice( (array) preg_split( '/^## /m', $text ), 1 );
		$this->assertStringStartsWith( "[Unreleased]\n", (string) $sections[0] );
		$previous = array( '99999.0.0', '9999-12-31' );
		$versions = array();
		foreach ( array_slice( $sections, 1 ) as $section ) {
			if ( 1 !== preg_match( '/^\[(\d+\.\d+\.\d+)\] - (\d{4}-\d{2}-\d{2})\n/', (string) $section, $heading ) ) {
				$this->fail( 'Encabezado de versión sin [X.Y.Z] - AAAA-MM-DD: ' . strtok( (string) $section, "\n" ) );
			}
			$this->assertTrue( version_compare( $heading[1], $previous[0], '<' ) && $heading[2] <= $previous[1], $heading[0] );
			$previous   = array( $heading[1], $heading[2] );
			$versions[] = $heading[1];
		}
		$this->assertSame( Init::VERSION, $versions[0] ?? Init::VERSION );

		foreach ( $sections as $section ) {
			$title = (string) strtok( (string) $section, "\n" );
			$types = array_slice( (array) preg_split( '/^### /m', (string) $section ), 1 );
			$names = array_map( static fn ( $type ): string => (string) strtok( (string) $type, "\n" ), $types );
			$this->assertSame( array(), array_diff( $names, self::TYPES ), $title );
			$this->assertSame( array_unique( $names ), $names, $title );
			foreach ( $types as $type ) {
				$this->assertMatchesRegularExpression( '/^- /m', (string) $type, $title );
			}
		}
	}
}
