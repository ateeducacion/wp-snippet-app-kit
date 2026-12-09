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
	 * A token is in the namespace of the last `namespace` before it; the
	 * keyword itself is still in the one before.
	 */
	public function test_in(): void {
		$tokens = Tokens::parse( "<?php\nnamespace Evt\\A;\nnamespace Evt\\B;\n" );
		$second = Tokens::indices( $tokens, T_NAMESPACE )[1];
		$spaces = Scopes::spaces( $tokens );
		$this->assertSame(
			array( '', 'Evt\\A', 'Evt\\A', 'Evt\\B' ),
			array( Scopes::in( $spaces, 1 ), Scopes::in( $spaces, $second - 1 ), Scopes::in( $spaces, $second ), Scopes::in( $spaces, $second + 1 ) )
		);
	}

	/**
	 * Every form of `use` gives its classes by alias; functions, constants,
	 * traits and closures import none.
	 */
	public function test_aliases(): void {
		$tokens = Tokens::parse(
			"<?php\nnamespace Evt;\nuse Evt\\Core\\{Base, Other as O, function f, const C};\nuse \\Evt\\X;\nuse Y as Z, W\\V;\nuse function g;\nuse Far\\Myfunction as F;\n"
			. "use \\Grp\\{Last};\nuse Up\\Base AS P;\nuse Tr\\{Comma,};\nuse Kw\\{FUNCTION h, CONST D};\nuse const Kc\\X1, Kc\\Base2;\nuse FUNCTION Kf\\{f1, Base3};\nclass K {\n\tuse T {}\n}\n\$c = function () use ( \$a ) {};\n"
		);
		$this->assertSame(
			array(
				'base'  => 'evt\\core\\base',
				'o'     => 'evt\\core\\other',
				'x'     => 'evt\\x',
				'z'     => 'y',
				'v'     => 'w\\v',
				'f'     => 'far\\myfunction',
				'last'  => 'grp\\last',
				'p'     => 'up\\base',
				'comma' => 'tr\\comma',
			),
			Scopes::aliases( $tokens )
		);
	}
}
