<?php
/**
 * Tests for the bundle of a web page (R-4.6.2).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Unit\Build;

use PHPUnit\Framework\TestCase;
use SnippetAppKit\Build\HtmlBundle;
use SnippetAppKit\Manifest\Diagnostic;
use SnippetAppKit\Tests\Support\TempDir;

/**
 * The page goes into a function, with its images as data: URIs.
 */
final class HtmlBundleTest extends TestCase {

	/**
	 * Builds the bundle of a page under `help/`.
	 *
	 * @param array<string, string> $files Files of the project.
	 * @return array{string, list<string>} Bundle and formatted diagnostics.
	 */
	private static function build( array $files ): array {
		[ $bundle, $diagnostics ] = HtmlBundle::build( TempDir::project( $files ), "HEADER\n", 'help/index.html', 'help/img', 'eje_help', 'Eje' );
		return array( $bundle, array_map( static fn ( Diagnostic $diagnostic ): string => $diagnostic->format(), $diagnostics ) );
	}

	/**
	 * R-4.6.2: each image of the directory, inlined by its type; a `data:`
	 * already there stays. As in formación, the space before `src` becomes
	 * one blank.
	 */
	public function test_page(): void {
		$this->assertSame(
			array(
				"HEADER\n\ndefined( 'ABSPATH' ) || exit;\n\nif ( ! function_exists( 'eje_help' ) ) {\n\tfunction eje_help(): string {\n\t\treturn '<p>It\\'s</p>\n<img src=\"data:image/png;base64,cA==\">\n<img\tsrc=\"data:image/jpeg;base64,ag==\"><img src=\"data:image/webp;base64,dw==\">\n<img src=\"data:x\">';\n\t}\n}\n\n// phpcs:enable\n",
				array(),
			),
			self::build(
				array(
					'help/index.html' => "\n<p>It's</p>\n<img src=\"img/a.png\">\n<img\tsrc=\"img/b.jpg\"><img src=\"img/c.webp\">\n<img src=\"data:x\">\n\n",
					'help/img/a.png'  => 'p',
					'help/img/b.jpg'  => 'j',
					'help/img/c.webp' => 'w',
				)
			)
		);
	}

	/**
	 * R-4.6.2: an image that leaves the project is named and not read into
	 * the bundle.
	 */
	public function test_an_image_outside_the_project(): void {
		$root    = TempDir::project( array( 'help/index.html' => "<img src=\"../../fuera.png\">\n" ) );
		$outside = dirname( $root ) . '/fuera.png';
		file_put_contents( $outside, 'secreto' );
		try {
			[ $bundle, $diagnostics ] = HtmlBundle::build( $root, "H\n", 'help/index.html', 'help/img', 'eje_help', 'Eje' );
			$this->assertStringNotContainsString( 'secreto', $bundle );
			$this->assertContains(
				'help/index.html:1: usa `../../fuera.png`, que sale del proyecto',
				array_map( static fn ( Diagnostic $diagnostic ): string => $diagnostic->format(), $diagnostics )
			);
		} finally {
			unlink( $outside );
		}
	}

	/**
	 * R-2.5.4: a page or an images directory that leaves the project is a
	 * diagnostic at the first line of the path, one for each.
	 */
	public function test_paths_outside(): void {
		$root = TempDir::project( array( 'page.html' => "<p>x</p>\n" ) );
		$says = array_map( static fn ( Diagnostic $diagnostic ): string => $diagnostic->format(), HtmlBundle::build( $root, "H\n", '../fuera.html', '../img', 'eje_help', 'Eje' )[1] );
		$this->assertContains( '../fuera.html:1: sale del proyecto, o no es una ruta relativa', $says );
		$this->assertContains( '../img:1: sale del proyecto, o no es una ruta relativa', $says );
	}

	/**
	 * R-4.6.2: the images may sit next to the page, also at the root of the
	 * project; only images, with their extension in any case, count as
	 * unused, and a name is only an image's at the start of a path or a word.
	 */
	public function test_images_next_to_the_page(): void {
		$root = TempDir::project(
			array(
				'page.html'       => "<img src=\"a.png\">\n<img src=\"./mia.png\"> mia.png\n<p>a_png</p>\n<img src=\"C.PNG\">\n",
				'C.PNG'           => 'c',
				'D.JPG'           => 'd',
				'a.png'           => 'a',
				'mia.png'         => 'm',
				'b.webp'          => 'b',
				'notes.md'        => 'n',
				'help/index.html' => "<img src=\"c.jpg\">\n",
				'help/c.jpg'      => 'c',
			)
		);
		$this->assertSame(
			array(
				'D.JPG:1: ninguna imagen de page.html la usa',
				'b.webp:1: ninguna imagen de page.html la usa',
				'page.html:2: nombra `mia.png` fuera de un `src`, y esa ruta no existiría en producción; el bundle solo incrusta los `src`',
			),
			array_map( static fn ( Diagnostic $diagnostic ): string => $diagnostic->format(), HtmlBundle::build( $root, "H\n", 'page.html', '.', 'eje_help', 'Eje' )[1] )
		);
		$this->assertSame( array(), HtmlBundle::build( $root, "H\n", 'help/index.html', 'help/', 'eje_help', 'Eje' )[1] );
	}

	/**
	 * R-4.6.2: `src` in any quotes and case is inlined; `./img/` and `img`
	 * are one directory, also for a page at the root; an absolute path or a
	 * URL is outside it; an image named anywhere else is reported on each
	 * line that names it, counted with every line break around each `src`
	 * kept; a `src` is reported where it starts; a line that names the
	 * kit's development code is reported too.
	 */
	public function test_quotes_and_paths(): void {
		$root                     = TempDir::project(
			array(
				'help.html'     => "<img src='img/a.png'><IMG SRC=img/a.png alt=x><img src = \"./img/a.png\"><img src=\"x/../img/a.png\">",
				'img/old/a.png' => 'o',
				'img/a.png'     => 'p',
				'page.html'     => "<img\nsrc=\n\"/img/a.png\">\n<img src=\"https://example.org/a.png\">\r\n<img srcset=\"img/a.png 2x\" src=\"img/b.webp\"><a href=\"img/a.png\">a</a>\n<p>a.png</p>\n<p>SnippetAppKit\\Build</p>\n",
				'img/b.webp'    => 'w',
			)
		);
		[ $bundle, $diagnostics ] = HtmlBundle::build( $root, "H\n", 'help.html', './img/', 'eje_help', 'Eje' );
		$this->assertStringContainsString( "return '<img src=\"data:image/png;base64,cA==\"><IMG src=\"data:image/png;base64,cA==\" alt=x><img src=\"data:image/png;base64,cA==\"><img src=\"data:image/png;base64,cA==\">';", $bundle );
		$this->assertSame( array( 'img/b.webp:1: ninguna imagen de help.html la usa' ), array_map( static fn ( Diagnostic $diagnostic ): string => $diagnostic->format(), $diagnostics ) );
		$this->assertSame(
			array(
				'page.html:2: usa `/img/a.png`, que no está en img',
				'page.html:4: tiene finales de línea CRLF o CR, y el bundle solo lleva LF; guárdelo con LF',
				'page.html:4: usa `https://example.org/a.png`, que no está en img',
				'page.html:5: nombra `a.png` fuera de un `src`, y esa ruta no existiría en producción; el bundle solo incrusta los `src`',
				'page.html:6: nombra `a.png` fuera de un `src`, y esa ruta no existiría en producción; el bundle solo incrusta los `src`',
				'page.html:7: nombra el código de desarrollo del kit (`SnippetAppKit\\Build`, `Dev`, `Manifest` o `Cli`, también bajo `<Ns>\\Kit`), que no llega a producción',
			),
			array_map( static fn ( Diagnostic $diagnostic ): string => $diagnostic->format(), HtmlBundle::build( $root, "H\n", 'page.html', 'img', 'eje_help', 'Eje' )[1] )
		);
	}

	/**
	 * R-4.6.2: every problem at once, on its line: that of the brace, or of
	 * the path even when `src` starts a line of its own.
	 */
	public function test_problems(): void {
		$this->assertSame(
			array(
				'help/img/unused.png:1: ninguna imagen de help/index.html la usa',
				'help/index.html:2: lleva una llave, `{` o `}`, y Code Snippets no dejaría guardar el snippet',
				'help/index.html:3: usa `../a.png`, que no está en help/img',
				'help/index.html:4: usa `img/a.gif`, que no termina en .webp, .png ni .jpg',
				'help/index.html:6: usa `img/missing.png`, que no existe',
				'help/index.html:7: lleva una llave, `{` o `}`, y Code Snippets no dejaría guardar el snippet',
			),
			self::build(
				array(
					'help/index.html'     => "\n<p>{x}</p>\n<img src=\"../a.png\">\n<img src=\"img/a.gif\">\n<img\nsrc=\"img/missing.png\">\n}",
					'help/img/a.gif'      => 'g',
					'help/img/unused.png' => 'u',
					'help/img/.DS_Store'  => 'd',
				)
			)[1]
		);
	}

	/**
	 * R-5.7, R-4.5.4: a page that is only a name of the kit would stay in the
	 * bundle as written, so it is a problem of the page, on the line where
	 * the name is, and not exit 3.
	 */
	public function test_kit_name(): void {
		$this->assertSame( array( 'help/index.html:3: solo contiene un nombre del kit, que el bundle llevaría como una cadena sin reescribir (R-5.7)' ), self::build( array( 'help/index.html' => "\n \t\nSnippetAppKit\\Runtime\\Clock\n" ) )[1] );
		$this->assertSame( array(), self::build( array( 'help/index.html' => "<p>SnippetAppKit\\Runtime\\Clock</p>\n" ) )[1] );
	}

	/**
	 * A missing or empty page.
	 */
	public function test_missing_page(): void {
		$this->assertSame( array( 'help/index.html:1: no existe o está vacío' ), self::build( array() )[1] );
		$this->assertSame( array( 'help/index.html:1: no existe o está vacío' ), self::build( array( 'help/index.html' => " \n" ) )[1] );
	}

	/**
	 * R-4.6.2: an image that is not there keeps its `src` attribute as it was
	 * written, quotes included, and is named as a problem.
	 */
	public function test_a_missing_image_keeps_its_attribute(): void {
		[ $bundle, $diagnostics ] = self::build( array( 'help/index.html' => "<img src=\"img/missing.png\">\n" ) );
		$this->assertStringContainsString( '<img src="img/missing.png">', $bundle );
		$this->assertSame( array( 'help/index.html:1: usa `img/missing.png`, que no existe' ), $diagnostics );
	}
}
