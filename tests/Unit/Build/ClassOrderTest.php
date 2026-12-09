<?php
/**
 * Tests ClassOrder (R-4.2.5).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Unit\Build;

use PHPUnit\Framework\TestCase;
use SnippetAppKit\Build\ClassOrder;
use SnippetAppKit\Manifest\Diagnostic;

/**
 * Classes whose parent the bundle declares further down.
 */
final class ClassOrderTest extends TestCase {

	/**
	 * Each way of writing the parent resolves as PHP does; a parent declared
	 * before, even if again later, outside the bundle or by an anonymous
	 * class is no problem, and neither is a class declared inside a
	 * function, a method or a closure, which exists only once it runs.
	 * An import with `AS` or in a group with a trailing comma resolves too.
	 */
	public function test_late(): void {
		$units = array(
			'src/Evt/Done.php'       => "<?php\nnamespace Evt;\nclass Done {}\n",
			'src/Evt/Child.php'      => "<?php\nnamespace Evt;\nuse Evt\\Core\\{Base as CoreBase, function f};\nuse Evt\\Admin;\n\n"
				. "class Child extends Base {}\nclass Kid extends CoreBase {}\nclass Page extends Admin\\Page {}\nclass Fq extends \\Evt\\Late {}\n"
				. "class Rel extends namespace\\Late {}\nclass Wp extends \\WP_List_Table {}\nclass Early extends Done {}\nclass Upper extends BASE {}\n"
				. "\$x = new class extends Base {};\n",
			'src/Evt/Alias.php'      => "<?php\nnamespace Evt;\nuse Evt\\Core\\Base AS P;\nuse Evt\\Admin\\{Page,};\nclass X extends P {}\nclass Y extends Page {}\n",
			'src/Evt/Base.php'       => "<?php\nnamespace Evt;\nclass Base {}\nclass Late {}\nclass Done {}\n",
			'src/Evt/Core/Base.php'  => "<?php\nnamespace Evt\\Core;\nclass Base {}\n",
			'src/Evt/Admin/Page.php' => "<?php\nnamespace Evt\\Admin;\nclass Page {}\n",
			'src/Evt/Global.php'     => "<?php\nclass G extends H {}\nclass H {}\n",
			'src/Evt/Inner.php'      => "<?php\nnamespace Evt;\nfunction make() { class In extends Later {} }\nabstract class M { abstract function f(); function g() { class Im extends Later {} } }\n"
				. "\$f = function () use ( \$x ) { class Ic extends Later {} };\nif ( true ) { class Top extends Later {} }\nclass Later {}\n",
		);
		$this->assertSame(
			array(
				'src/Evt/Child.php:6: la clase `Child` extiende `Base`, que el bundle declara más abajo, en src/Evt/Base.php:3; dentro de su guarda PHP ya no adelanta esa declaración y el snippet pararía el sitio con «Class not found», así que `Base` tiene que ir antes, en load-order.php o en su unidad',
				'src/Evt/Child.php:7: la clase `Kid` extiende `CoreBase`, que el bundle declara más abajo, en src/Evt/Core/Base.php:3; dentro de su guarda PHP ya no adelanta esa declaración y el snippet pararía el sitio con «Class not found», así que `CoreBase` tiene que ir antes, en load-order.php o en su unidad',
				'src/Evt/Child.php:8: la clase `Page` extiende `Admin\\Page`, que el bundle declara más abajo, en src/Evt/Admin/Page.php:3; dentro de su guarda PHP ya no adelanta esa declaración y el snippet pararía el sitio con «Class not found», así que `Admin\\Page` tiene que ir antes, en load-order.php o en su unidad',
				'src/Evt/Child.php:9: la clase `Fq` extiende `\\Evt\\Late`, que el bundle declara más abajo, en src/Evt/Base.php:4; dentro de su guarda PHP ya no adelanta esa declaración y el snippet pararía el sitio con «Class not found», así que `\\Evt\\Late` tiene que ir antes, en load-order.php o en su unidad',
				'src/Evt/Child.php:10: la clase `Rel` extiende `namespace\\Late`, que el bundle declara más abajo, en src/Evt/Base.php:4; dentro de su guarda PHP ya no adelanta esa declaración y el snippet pararía el sitio con «Class not found», así que `namespace\\Late` tiene que ir antes, en load-order.php o en su unidad',
				'src/Evt/Child.php:13: la clase `Upper` extiende `BASE`, que el bundle declara más abajo, en src/Evt/Base.php:3; dentro de su guarda PHP ya no adelanta esa declaración y el snippet pararía el sitio con «Class not found», así que `BASE` tiene que ir antes, en load-order.php o en su unidad',
				'src/Evt/Alias.php:5: la clase `X` extiende `P`, que el bundle declara más abajo, en src/Evt/Core/Base.php:3; dentro de su guarda PHP ya no adelanta esa declaración y el snippet pararía el sitio con «Class not found», así que `P` tiene que ir antes, en load-order.php o en su unidad',
				'src/Evt/Alias.php:6: la clase `Y` extiende `Page`, que el bundle declara más abajo, en src/Evt/Admin/Page.php:3; dentro de su guarda PHP ya no adelanta esa declaración y el snippet pararía el sitio con «Class not found», así que `Page` tiene que ir antes, en load-order.php o en su unidad',
				'src/Evt/Global.php:2: la clase `G` extiende `H`, que el bundle declara más abajo, en src/Evt/Global.php:3; dentro de su guarda PHP ya no adelanta esa declaración y el snippet pararía el sitio con «Class not found», así que `H` tiene que ir antes, en load-order.php o en su unidad',
				'src/Evt/Inner.php:6: la clase `Top` extiende `Later`, que el bundle declara más abajo, en src/Evt/Inner.php:7; dentro de su guarda PHP ya no adelanta esa declaración y el snippet pararía el sitio con «Class not found», así que `Later` tiene que ir antes, en load-order.php o en su unidad',
			),
			array_map( static fn ( Diagnostic $diagnostic ): string => $diagnostic->format(), ClassOrder::late( $units ) )
		);
		$this->assertSame( array(), ClassOrder::late( array() ) );
	}
}
