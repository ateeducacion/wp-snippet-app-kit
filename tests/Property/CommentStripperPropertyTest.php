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
		$units     = array();
		for ( $i = 0; $i < 300; $i++ ) {
			$units[] = $generator->unit();
			$this->keep( $seed, $i, $units[ $i ], StripProperties::problems( $units[ $i ] ) );
		}
		foreach ( StripProperties::unlinted( $units ) as $i ) {
			$this->keep( $seed, $i, $units[ $i ], array( 'el resultado no pasa `php -l`' ) );
		}
		$this->assertCount( 300, $units );
	}

	/**
	 * Saves a unit that breaks a property and fails.
	 *
	 * @param int          $seed     Seed of the run.
	 * @param int          $i        Number of the unit.
	 * @param string       $unit     The unit.
	 * @param list<string> $problems What it breaks; nothing to do when empty.
	 */
	private function keep( int $seed, int $i, string $unit, array $problems ): void {
		if ( array() === $problems ) {
			return;
		}
		$fixture = self::FUZZ . "/seed-{$seed}-{$i}.php";
		file_put_contents( $fixture, '<?php ' . $unit );
		$this->fail( implode( "\n", $problems ) . "\nLa entrada está en tests/fixtures/fuzz/" . basename( $fixture ) );
	}
}
