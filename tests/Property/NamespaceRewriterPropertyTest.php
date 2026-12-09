<?php
/**
 * Tests namespace rewriting on random PHP (R-5.6, R-13.3.2).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Property;

use PHPUnit\Framework\TestCase;
use SnippetAppKit\Tests\Support\Properties;

/**
 * Every property of Properties::rewrite() holds for each generated unit.
 */
final class NamespaceRewriterPropertyTest extends TestCase {

	/**
	 * R-5.6, R-13.3.2, R-13.3.3: on a failure the unit goes to
	 * tests/fixtures/fuzz/.
	 */
	public function test_properties(): void {
		$this->assertSame( array(), Properties::failures( Properties::rewrite( ... ), Properties::rewritten( ... ) ) );
	}
}
