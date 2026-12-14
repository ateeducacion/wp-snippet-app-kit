<?php
/**
 * Tests that no development code reaches a bundle (R-2.3.2).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Unit\Build;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SnippetAppKit\Build\Assembler;
use SnippetAppKit\Build\Packer;
use SnippetAppKit\Build\Postconditions;
use SnippetAppKit\Manifest\Diagnostic;
use SnippetAppKit\Tests\Support\TempDir;

/**
 * A bundle that names Build, Dev, Manifest or Cli of the kit is not written.
 */
final class RuntimeSeparationTest extends TestCase {

	/**
	 * Ways to name development code.
	 *
	 * @return array<string, array{string}> Name => code.
	 */
	public static function names(): array {
		return array(
			'a use'        => array( 'use SnippetAppKit\\Build\\Packer;' ),
			'a call'       => array( '\\SnippetAppKit\\Dev\\Sync::run();' ),
			'a string'     => array( "class_exists( 'SnippetAppKit\\\\Manifest\\\\Field' );" ),
			'another case' => array( '\\snippetappkit\\CLI\\App::main();' ),
		);
	}

	/**
	 * R-2.3.2: the postconditions reject each of them; R-5.7 too, as the
	 * kit's names are left as written.
	 *
	 * @param string $code Code that names development code.
	 */
	#[DataProvider( 'names' )]
	public function test_rejected( string $code ): void {
		$header = Assembler::header( 'EVT', 'Eventos.', 'global', 15, 'Evt', '1.0.0' );
		$bundle = Assembler::src( $header, 'evt', array( "namespace Evt;\n" . $code ), '', array(), 'Evt\\App::boot' );
		$this->assertSame( array( 'nombra código de desarrollo del kit (R-2.3.2)', 'queda un nombre del kit sin reescribir (R-5.7)' ), Postconditions::check( $bundle, $header, 'evt', 'Evt' ) );
	}

	/**
	 * R-2.3.2: rewriting moves them to `<Ns>\Kit`, and the bundle is checked
	 * under that name too.
	 */
	public function test_rejected_once_rewritten(): void {
		$header = Assembler::header( 'EVT', 'Eventos.', 'global', 15, 'Evt', '1.0.0' );
		$bundle = Assembler::src( $header, 'evt', array( "namespace Evt;\n\\Evt\\Kit\\Cli\\Main::run( 'Evt\\\\Kit\\\\Dev' );" ), '', array(), 'Evt\\App::boot' );
		$this->assertSame( array( 'nombra código de desarrollo del kit (R-2.3.2)' ), Postconditions::check( $bundle, $header, 'evt', 'Evt' ) );
	}

	/**
	 * R-2.3.2: a bundle that carries one of their names is rejected for it,
	 * also where rewriting moves it for a namespace of two segments; not
	 * either at the end of another namespace (R-5.4) or in a name that only
	 * looks like theirs.
	 */
	public function test_development_names(): void {
		$header = Assembler::header( 'EVT', 'Eventos.', 'global', 15, 'Acme\\Evt', '1.0.0' );
		$names  = array(
			'\\SnippetAppKit\\Cli\\X'               => true,
			'Acme\\Evt\\Kit\\Build\\X'              => true,
			'\\Acme\\Evt\\Kit\\Dev'                 => true,
			"'Acme\\\\Evt\\\\Kit\\\\Manifest'"      => true,
			'Vendor\\Acme\\Evt\\Kit\\Cli'           => false,
			"'Vendor\\\\Acme\\\\Evt\\\\Kit\\\\Cli'" => false,
			'namespace\\Acme\\Evt\\Kit\\Cli'        => false,
			'AcmeEvt\\Kit\\Cli'                     => false,
			'\\Acme\\Evt\\Kit\\Builder'             => false,
			'\\Acme\\Evt\\Kit\\Runtime'             => false,
			'Vendor\\SnippetAppKit\\Cli'            => false,
			"'Vendor\\\\SnippetAppKit\\\\Cli'"      => false,
		);
		foreach ( $names as $name => $named ) {
			$bundle   = Assembler::src( $header, 'evt', array( "namespace Acme\\Evt;\n" . $name . ';' ), '', array(), 'Acme\\Evt\\App::boot' );
			$problems = Postconditions::check( $bundle, $header, 'evt', 'Acme\\Evt' );
			$named_in = array() !== array_filter( $problems, static fn ( string $problem ): bool => str_starts_with( $problem, 'nombra código de desarrollo del kit' ) );
			$this->assertSame( $named, $named_in, $name );
		}
	}

	/**
	 * R-2.3.2, R-5.4: `SnippetAppKit` inside the app's namespace is another
	 * name, and its `Build` packs as any class, guard included.
	 */
	public function test_look_alike_namespace(): void {
		$root                   = TempDir::project(
			array(
				'CHANGELOG.md'           => "## [1.0.0]\n",
				'src/Evt/load-order.php' => "<?php\nreturn array( 'A.php' );\n",
				'src/Evt/A.php'          => "<?php\nnamespace Evt\\SnippetAppKit;\n\nclass Build {}\nfunction cli() {}\n",
			)
		);
		[ $bundles, $problems ] = Packer::pack( $root, PackerTest::manifest() );
		$this->assertSame( array(), $problems );
		$this->assertStringContainsString( "class_exists( 'Evt\\SnippetAppKit\\Build', false )", $bundles['snippets/evt.php'] );
	}

	/**
	 * A name that only looks like them is fine, in a text that is not a name.
	 */
	public function test_similar_names(): void {
		$header = Assembler::header( 'EVT', 'Eventos.', 'global', 15, 'Evt', '1.0.0' );
		$bundle = Assembler::src( $header, 'evt', array( "namespace Evt;\n\$a = 'Usa SnippetAppKit\\Builder y SnippetAppKitX\\Build';\n\\Evt\\Build\\X::y();\n\\Other\\Kit\\Build\\X::y();" ), '', array(), 'Evt\\App::boot' );
		$this->assertSame( array(), Postconditions::check( $bundle, $header, 'evt', 'Evt' ) );
	}

	/**
	 * R-2.3.2, R-4.5.4: whatever the app writes that names the kit's
	 * development code is a problem where it is written: in a unit, as code,
	 * a string, a group `use` or through an alias, and not in a comment; in
	 * an asset; in the manifest, also with two `\`. A bundle that still names it is a bug of
	 * the kit, which stops the packer without writing.
	 */
	public function test_packer_stops(): void {
		$root = TempDir::project(
			array(
				'CHANGELOG.md'                      => "## [1.0.0]\n",
				'src/Evt/load-order.php'            => "<?php\nreturn array( 'A.php', 'B.php', 'C.php' );\n",
				'src/Evt/A.php'                     => "<?php\nnamespace Evt;\nuse SnippetAppKit\\{Manifest\\Field};\nuse SnippetAppKit as K;\n// SnippetAppKit\\Cli\n\\SnippetAppKit\\Build\\Packer::pack( '', array() );\nconst X = 'SnippetAppKit\\\\Dev';\nK\\Cli\\Main::run();\n",
				'src/Evt/B.php'                     => "<?php\nnamespace SnippetAppKit;\nclass Build {}\n",
				'assets/js/a.js'                    => "SnippetAppKit.Cli\nSnippetAppKit\\Cli\nEvt\\Kit\\Dev",
				'src/Evt/C.php'                     => "<?php\nnamespace Evt;\n\n\\Evt\\Kit\\Manifest\\Field::text();\n",
				'assets/css/SnippetAppKit\\Cli.css' => 'a{}',
			)
		);
		$this->assertSame(
			array(
				'assets/css/SnippetAppKit\\Cli.css:1: nombra el código de desarrollo del kit (`SnippetAppKit\\Build`, `Dev`, `Manifest` o `Cli`, también bajo `<Ns>\\Kit`), que no llega a producción',
				'assets/js/a.js:2: nombra el código de desarrollo del kit (`SnippetAppKit\\Build`, `Dev`, `Manifest` o `Cli`, también bajo `<Ns>\\Kit`), que no llega a producción',
				'assets/js/a.js:3: nombra el código de desarrollo del kit (`SnippetAppKit\\Build`, `Dev`, `Manifest` o `Cli`, también bajo `<Ns>\\Kit`), que no llega a producción',
				'snippet-app.json:/bundles/0: nombra el código de desarrollo del kit (`SnippetAppKit\\Build`, `Dev`, `Manifest` o `Cli`, también bajo `<Ns>\\Kit`), que no llega a producción',
				'src/Evt/A.php:3: nombra el código de desarrollo del kit (`SnippetAppKit\\Build`, `Dev`, `Manifest` o `Cli`, también bajo `<Ns>\\Kit`), que no llega a producción',
				'src/Evt/A.php:6: nombra el código de desarrollo del kit (`SnippetAppKit\\Build`, `Dev`, `Manifest` o `Cli`, también bajo `<Ns>\\Kit`), que no llega a producción',
				'src/Evt/A.php:7: nombra el código de desarrollo del kit (`SnippetAppKit\\Build`, `Dev`, `Manifest` o `Cli`, también bajo `<Ns>\\Kit`), que no llega a producción',
				'src/Evt/A.php:8: nombra el código de desarrollo del kit (`SnippetAppKit\\Build`, `Dev`, `Manifest` o `Cli`, también bajo `<Ns>\\Kit`), que no llega a producción',
				'src/Evt/B.php:2: declara `SnippetAppKit`, que en el bundle es `Evt\\Kit`, y `Evt\\Kit` y lo que cuelga de él están reservados para el kit',
				'src/Evt/C.php:4: nombra el código de desarrollo del kit (`SnippetAppKit\\Build`, `Dev`, `Manifest` o `Cli`, también bajo `<Ns>\\Kit`), que no llega a producción',
			),
			array_map(
				static fn ( Diagnostic $diagnostic ): string => $diagnostic->format(),
				Packer::pack(
					$root,
					PackerTest::manifest(
						array(
							'assets' => array( 'setter' => 'Evt\\Front::set' ),
							'header' => array(
								'name'        => 'EVT',
								'description' => 'Usa SnippetAppKit\\\\Build.',
								'scope'       => 'global',
								'priority'    => 15,
							),
						)
					)
				)[1]
			)
		);
		$this->expectExceptionObject( new \RuntimeException( 'snippets/evt.php: nombra código de desarrollo del kit (R-2.3.2)' ) );
		Postconditions::enforce( 'snippets/evt.php', "<?php\n\\SnippetAppKit\\Cli\\Main::run();\n", "<?php\n", null, 'Evt' );
	}

	/**
	 * R-2.3.2: a name of the kit in a list of a bundle of the manifest counts
	 * too, also before another list.
	 */
	public function test_manifest_lists(): void {
		$root   = TempDir::project(
			array(
				'CHANGELOG.md'           => "## [1.0.0]\n",
				'src/Evt/load-order.php' => "<?php\nreturn array( 'A.php' );\n",
				'src/Evt/A.php'          => "<?php\nnamespace Evt;\n",
			)
		);
		$bundle = array(
			'assets' => array(
				'setter' => 'Evt\\Front::set',
				'dirs'   => array( 'SnippetAppKit\\Cli' ),
			),
			'ignore' => array( 'load-order.php' ),
		);
		$this->assertSame(
			array( 'snippet-app.json:/bundles/0: nombra el código de desarrollo del kit (`SnippetAppKit\\Build`, `Dev`, `Manifest` o `Cli`, también bajo `<Ns>\\Kit`), que no llega a producción' ),
			array_map( static fn ( Diagnostic $diagnostic ): string => $diagnostic->format(), Packer::pack( $root, PackerTest::manifest( $bundle ) )[1] )
		);
	}
}
