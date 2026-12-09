<?php
/**
 * Runs the inputs that once broke a property (R-13.3.3).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Infra;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SnippetAppKit\Build\CommentStripper;
use SnippetAppKit\Tests\Support\Properties;

/**
 * Each file of tests/fixtures/fuzz/ is a unit, after `<?php `, for which every
 * property of comment removal and of rewriting holds.
 */
final class FuzzFixturesTest extends TestCase {

	/**
	 * The fixtures.
	 *
	 * @return array<string, array{string}> Name => content.
	 */
	public static function fixtures(): array {
		$files = glob( __DIR__ . '/../fixtures/fuzz/*.php' );
		$files = false === $files ? array() : $files;
		return array_combine( array_map( 'basename', $files ), array_map( static fn ( string $file ): array => array( (string) file_get_contents( $file ) ), $files ) );
	}

	/**
	 * R-13.3.3: the normal suite runs every fixture.
	 *
	 * @param string $content The fixture.
	 */
	#[DataProvider( 'fixtures' )]
	public function test_fixture( string $content ): void {
		$this->assertStringStartsWith( '<?php ', $content );
		$this->assertSame( array(), Properties::strip( substr( $content, 6 ) ) );
		$this->assertSame( array(), Properties::rewrite( substr( $content, 6 ) ) );
		$this->assertSame( array(), Properties::unlinted( array( substr( $content, 6 ) ), static fn ( string $unit ): string => CommentStripper::strip( Properties::rewritten( $unit ) ) ) );
	}

	/**
	 * R-13.3.2: `php -l` catches what parses but does not compile, here a
	 * namespace after another statement, and names only that unit.
	 */
	public function test_lint(): void {
		$this->assertSame( array( 1 ), Properties::unlinted( array( "namespace A;\n", "echo 1;\nnamespace B;\n", "namespace C;\n" ), CommentStripper::strip( ... ) ) );
	}
}
