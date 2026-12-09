<?php
/**
 * Tests ShortNames (R-4.4.1).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Unit\Build;

use PHPUnit\Framework\TestCase;
use SnippetAppKit\Build\ShortNames;
use SnippetAppKit\Manifest\Diagnostic;

/**
 * Classes and functions that Code Snippets 3.9.6 would take for redeclarations.
 */
final class ShortNamesTest extends TestCase {

	/**
	 * A repeated short name is a problem where it comes back; methods,
	 * imports, closures, anonymous classes and other kinds are not names.
	 */
	public function test_repeated(): void {
		$units = array(
			'src/Evt/Admin/Page.php'       => "<?php\nnamespace Evt\\Admin;\nfinal class Page {\n\tpublic function bold() { class Item {} }\n}\n",
			'src/Evt/Other/Item.php'       => "<?php\nnamespace Evt\\Other;\nfinal class Item {}\n",
			'src/Evt/PublicFront/Page.php' => "<?php\nnamespace Evt\\PublicFront;\n\nfinal class Page {}\nfunction bold() {}\n",
			'src/Evt/Helpers.php'          => "<?php\nnamespace Evt;\nuse Evt\\Sub\\{function bold};\n\$f = function () {};\n\$c = new class {};\ninterface Page {}\nfunction bold() {}\nfunction &italic() {}\nfunction Page() {}\n",
		);
		$this->assertSame(
			array(
				'src/Evt/PublicFront/Page.php:4: la clase `Page` tiene el mismo nombre corto que la de src/Evt/Admin/Page.php:3, y Code Snippets 3.9.6, que compara nombres cortos, no dejaría guardar el bundle; cambie uno de los dos',
				'src/Evt/Helpers.php:7: la función `bold` tiene el mismo nombre corto que la de src/Evt/PublicFront/Page.php:5, y Code Snippets 3.9.6, que compara nombres cortos, no dejaría guardar el bundle; cambie uno de los dos',
			),
			array_map( static fn ( Diagnostic $diagnostic ): string => $diagnostic->format(), ShortNames::repeated( $units ) )
		);
		$this->assertSame( array(), ShortNames::repeated( array() ) );
	}

	/**
	 * PHP and the guards do not tell names apart by case, in one namespace;
	 * in two, or before any, they are different names, even when the
	 * namespace and the name together spell the same letters.
	 */
	public function test_case(): void {
		$units = array(
			'src/Evt/A.php' => "<?php\nnamespace Evt;\nfunction helper() {}\nfinal class Page {}\n",
			'src/Evt/B.php' => "<?php\nnamespace Evt\\Sub;\nfunction Helper() {}\nnamespace Evt;\n\nfunction HELPER() {}\nfinal class page {}\n",
			'src/Evt/C.php' => "<?php\nfunction HeLper() {}\n",
			'src/Evt/D.php' => "<?php\nnamespace EvtHel;\nfunction per() {}\n",
		);
		$this->assertSame(
			array(
				'src/Evt/B.php:7: la clase `page` se llama como la de src/Evt/A.php:4 salvo por las mayúsculas, y como PHP no las distingue, la guarda del bundle se saltaría la segunda; cambie uno de los dos',
				'src/Evt/B.php:6: la función `HELPER` se llama como la de src/Evt/A.php:3 salvo por las mayúsculas, y como PHP no las distingue, la guarda del bundle se saltaría la segunda; cambie uno de los dos',
			),
			array_map( static fn ( Diagnostic $diagnostic ): string => $diagnostic->format(), ShortNames::repeated( $units ) )
		);
	}
}
