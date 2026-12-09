<?php
/**
 * Tests comment removal on random PHP (R-4.3.2, R-4.3.4, R-4.3.5, R-13.3.2).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Property;

use PHPUnit\Framework\TestCase;
use SnippetAppKit\Build\CommentStripper;
use SnippetAppKit\Tests\Support\Properties;

/**
 * Every property of Properties::strip() holds for each generated unit.
 */
final class CommentStripperPropertyTest extends TestCase {

	/**
	 * R-13.3.2, R-13.3.3: on a failure the unit goes to tests/fixtures/fuzz/.
	 */
	public function test_properties(): void {
		$this->assertSame( array(), Properties::failures( Properties::strip( ... ), CommentStripper::strip( ... ) ) );
	}
}
