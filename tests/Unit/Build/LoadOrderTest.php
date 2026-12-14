<?php
/**
 * Tests for load-order.php (R-4.1.1).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Unit\Build;

use PHPUnit\Framework\TestCase;
use SnippetAppKit\Build\LoadOrder;
use SnippetAppKit\Manifest\Diagnostic;
use SnippetAppKit\Tests\Support\TempDir;

/**
 * The load order lists every unit once, relative to `source`.
 */
final class LoadOrderTest extends TestCase {

	private const IGNORE = array( 'bootstrap.php', 'load-order.php' );

	/**
	 * Reads the load order of a project.
	 *
	 * @param array<string, string> $files  Files under src/Evt.
	 * @param list<string>          $ignore `ignore` of the bundle.
	 * @return array{list<string>, list<string>} Units and formatted diagnostics.
	 */
	private static function read( array $files, array $ignore = self::IGNORE ): array {
		$root                    = TempDir::project( array_combine( array_map( static fn ( string $path ): string => 'src/Evt/' . $path, array_keys( $files ) ), $files ) );
		[ $order, $diagnostics ] = LoadOrder::read( $root, 'src/Evt', $ignore );
		return array( $order, array_map( static fn ( Diagnostic $diagnostic ): string => $diagnostic->format(), $diagnostics ) );
	}

	/**
	 * Every unit listed, in its order; the ignored files, other extensions and
	 * hidden files or directories are not units.
	 */
	public function test_order(): void {
		$this->assertSame(
			array( array( 'B.php', 'Sub/A.php' ), array() ),
			self::read(
				array(
					'load-order.php' => "<?php\nreturn array( 'B.php', 'Sub/A.php' );\n",
					'bootstrap.php'  => '<?php',
					'Sub/A.php'      => '<?php',
					'B.php'          => '<?php',
					'notes.md'       => '',
					'.B.php'         => '<?php',
					'Sub/.x/C.php'   => '<?php',
				)
			)
		);
	}

	/**
	 * R-4.1.1: each bad entry is a diagnostic on its line; only the good ones
	 * are units, as a list. A drive letter only counts at the start.
	 */
	public function test_bad_entries(): void {
		$this->assertSame(
			array(
				array( 'A.php', 'B.php' ),
				array(
					'src/Evt/load-order.php:4: `Sub\A.php` separa con `\`; las rutas van con `/`',
					'src/Evt/load-order.php:5: `/abs/A.php` es una ruta absoluta; tiene que ser relativa a src/Evt',
					'src/Evt/load-order.php:6: `C:/A.php` es una ruta absoluta; tiene que ser relativa a src/Evt',
					'src/Evt/load-order.php:7: `../A.php` sale de src/Evt con `..`',
					'src/Evt/load-order.php:8: `Missing.php` no existe o no se puede leer',
					'src/Evt/load-order.php:9: `Sub` no existe o no se puede leer',
					'src/Evt/load-order.php:10: `A.php` está repetida',
					'src/Evt/load-order.php:11: `Sub/c:x.php` no existe o no se puede leer',
					'src/Evt/load-order.php:12: `./B.php` tiene `.` o `/` de más; escríbala como `B.php`',
					'src/Evt/load-order.php:13: `Sub//A.php` tiene `.` o `/` de más; escríbala como `Sub/A.php`',
				),
			),
			self::read(
				array(
					'load-order.php' => "<?php\nreturn array(\n\t'A.php',\n\t'Sub\\\\A.php',\n\t'/abs/A.php',\n\t'C:/A.php',\n\t'../A.php',\n\t'Missing.php',\n\t\"Sub\",\n\t'A.php',\n\t'Sub/c:x.php',\n\t'./B.php',\n\t'Sub//A.php',\n\t'B.php',\n);\n",
					'A.php'          => '<?php',
					'B.php'          => '<?php',
					'Sub/A.php'      => '<?php',
				)
			)
		);
	}

	/**
	 * A repeated entry is a diagnostic; a string that is not on a line of its own lands on line 1.
	 */
	public function test_repeated(): void {
		$this->assertSame(
			array( array( 'A.php' ), array( 'src/Evt/load-order.php:3: `A.php` está repetida' ) ),
			self::read(
				array(
					'load-order.php' => "<?php\nreturn array( 'A.php',\n'A.php' );\n",
					'A.php'          => '<?php',
				)
			)
		);
	}

	/**
	 * An entry built at run time has no line of its own: line 1.
	 */
	public function test_entry_without_literal(): void {
		$this->assertSame(
			array( array(), array( 'src/Evt/load-order.php:1: `B.php` no existe o no se puede leer' ) ),
			self::read( array( 'load-order.php' => "<?php\nreturn array( 'B' . '.php' );\n" ) )
		);
	}

	/**
	 * Something that is not a list of strings.
	 */
	public function test_not_a_list(): void {
		$this->assertSame(
			array( array( 'A.php' ), array( 'src/Evt/load-order.php:1: tiene que devolver una lista de rutas' ) ),
			self::read(
				array(
					'load-order.php' => "<?php\nreturn array( 'A.php', 2 );\n",
					'A.php'          => '<?php',
				)
			)
		);
		$this->assertSame(
			array( array( 'A.php' ), array( 'src/Evt/load-order.php:1: tiene que devolver una lista de rutas' ) ),
			self::read(
				array(
					'load-order.php' => "<?php\nreturn array( 'x' => 'A.php' );\n",
					'A.php'          => '<?php',
				)
			)
		);
	}

	/**
	 * A load order that cannot be loaded is one diagnostic, with the line PHP gives.
	 */
	public function test_cannot_load(): void {
		$this->assertSame( array( array(), array( 'src/Evt/load-order.php:1: no se puede cargar: no existe' ) ), self::read( array() ) );
		$this->assertSame(
			array( array(), array( 'src/Evt/load-order.php:1: no se puede cargar: no devuelve un array' ) ),
			self::read( array( 'load-order.php' => "<?php\nreturn 'A.php';\n" ) )
		);
		$this->assertSame(
			array( array(), array( 'src/Evt/load-order.php:3: no se puede cargar: roto' ) ),
			self::read( array( 'load-order.php' => "<?php\n\nthrow new \\RuntimeException( 'roto' );\n" ) )
		);
	}

	/**
	 * The line of an error is the same whatever path leads to the project:
	 * `require` reports the real path (R-2.4.1).
	 */
	public function test_cannot_load_through_a_link(): void {
		$root = TempDir::project( array( 'src/Evt/load-order.php' => "<?php\n\nthrow new \\RuntimeException( 'roto' );\n" ) );
		$link = TempDir::create() . '/enlace';
		symlink( $root, $link );
		foreach ( array( $link, $root . '/src/../' ) as $path ) {
			$this->assertSame( 'src/Evt/load-order.php:3: no se puede cargar: roto', LoadOrder::read( $path, 'src/Evt', self::IGNORE )[1][0]->format() );
		}
	}

	/**
	 * Files listed in `ignore` are not units, whatever their name and however
	 * the entry is written, and `load-order.php` never is one, even when
	 * `ignore` leaves it out. A `.PHP` file is a unit too.
	 */
	public function test_ignore(): void {
		$this->assertSame(
			array(
				array(),
				array(
					'src/Evt/Upper.PHP:1: no está en load-order.php ni en ignore del manifiesto, y no llegaría al bundle',
					'src/Evt/bootstrap.php:1: no está en load-order.php ni en ignore del manifiesto, y no llegaría al bundle',
				),
			),
			self::read(
				array(
					'load-order.php' => "<?php\nreturn array();\n",
					'bootstrap.php'  => '<?php',
					'dev/Seed.php'   => '<?php',
					'Upper.PHP'      => '<?php',
				),
				array( './dev//Seed.php' )
			)
		);
	}

	/**
	 * R-4.1.1: `source` and each unit have to stay in the project, a link
	 * included.
	 */
	public function test_outside_the_project(): void {
		$root    = TempDir::project( array( 'src/Evt/load-order.php' => "<?php\nreturn array( 'Enlace/x.php' );\n" ) );
		$outside = TempDir::project( array( 'x.php' => '<?php' ) );
		symlink( $outside, $root . '/src/Evt/Enlace' );
		$this->assertSame(
			array(
				array(),
				array( 'src/Evt/load-order.php:2: `Enlace/x.php` sale del proyecto con un enlace; tiene que ser un fichero de src/Evt' ),
			),
			self::format( LoadOrder::read( $root, 'src/Evt', self::IGNORE ) )
		);
		$this->assertSame(
			array(
				array(),
				array( '../fuera:1: sale del proyecto, o no es una ruta relativa' ),
			),
			self::format( LoadOrder::read( $root, '../fuera', array() ) )
		);
	}

	/**
	 * R-4.1.1: `load-order.php` itself has to be a file of the project: a link
	 * out of it is not loaded.
	 */
	public function test_load_order_outside_the_project(): void {
		$root    = TempDir::project( array( 'src/Evt/A.php' => '<?php' ) );
		$outside = TempDir::project( array( 'load-order.php' => "<?php\nreturn array( 'A.php' );\n" ) );
		symlink( $outside . '/load-order.php', $root . '/src/Evt/load-order.php' );
		$this->assertSame(
			array( array(), array( 'src/Evt/load-order.php:1: sale del proyecto con un enlace; tiene que ser un fichero de src/Evt' ) ),
			self::format( LoadOrder::read( $root, 'src/Evt', self::IGNORE ) )
		);
	}

	/**
	 * A result as the two lists the tests compare.
	 *
	 * @param array{list<string>, list<Diagnostic>} $read Units and diagnostics.
	 * @return array{list<string>, list<string>} Units and formatted diagnostics.
	 */
	private static function format( array $read ): array {
		return array( $read[0], array_map( static fn ( Diagnostic $diagnostic ): string => $diagnostic->format(), $read[1] ) );
	}
}
