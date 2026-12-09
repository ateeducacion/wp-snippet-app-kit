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
			'src/Evt/Admin/Page.php'       => "<?php\nnamespace Evt\\Admin;\nfinal class Page {\n\tpublic function bold() {}\n}\n",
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
}
