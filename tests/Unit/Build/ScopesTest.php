<?php
/**
 * Tests Scopes (R-4.2.5).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Unit\Build;

use PHPUnit\Framework\TestCase;
use SnippetAppKit\Build\Scopes;
use SnippetAppKit\Build\Tokens;

/**
 * The parts of a unit where names are imported.
 */
final class ScopesTest extends TestCase {

	/**
	 * Every form of `use` gives its classes by alias; functions, constants,
	 * traits and closures import none.
	 */
	public function test_aliases(): void {
		$tokens = Tokens::parse(
			"<?php\nnamespace Evt;\nuse Evt\\Core\\{Base, Other as O, function f, const C};\nuse \\Evt\\X;\nuse Y as Z, W\\V;\nuse function g;\nuse Far\\Myfunction as F;\n"
			. "use \\Grp\\{Last};\nclass K {\n\tuse T {}\n}\n\$c = function () use ( \$a ) {};\n"
		);
		$this->assertSame(
			array(
				'base' => 'Evt\\Core\\Base',
				'o'    => 'Evt\\Core\\Other',
				'x'    => 'Evt\\X',
				'z'    => 'Y',
				'v'    => 'W\\V',
				'f'    => 'Far\\Myfunction',
				'last' => 'Grp\\Last',
			),
			Scopes::aliases( $tokens )
		);
	}
}
