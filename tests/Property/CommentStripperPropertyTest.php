<?php
/**
 * Tests comment removal on random PHP (R-4.3.2, R-4.3.4, R-4.3.5, R-13.3.2).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Property;

use PHPUnit\Framework\TestCase;
use SnippetAppKit\Tests\Support\PhpGenerator;
use SnippetAppKit\Tests\Support\StripProperties;

/**
 * Every property of StripProperties holds for each generated unit.
 */
final class CommentStripperPropertyTest extends TestCase {

	private const FUZZ = __DIR__ . '/../fixtures/fuzz';

	/**
	 * R-13.3.2, R-13.3.3: on a failure the unit goes to tests/fixtures/fuzz/,
	 * where FuzzFixturesTest keeps running it once fixed.
	 */
	public function test_properties(): void {
		$seed      = PhpGenerator::seed();
		$generator = new PhpGenerator( $seed );
		for ( $i = 0; $i < 300; $i++ ) {
			$unit     = $generator->unit();
			$problems = StripProperties::problems( $unit );
			if ( array() !== $problems ) {
				$fixture = self::FUZZ . "/seed-{$seed}-{$i}.php";
				file_put_contents( $fixture, '<?php ' . $unit );
				$this->fail( implode( "\n", $problems ) . "\nLa entrada está en tests/fixtures/fuzz/" . basename( $fixture ) );
			}
		}
		$this->assertSame( 300, $i );
	}
}
