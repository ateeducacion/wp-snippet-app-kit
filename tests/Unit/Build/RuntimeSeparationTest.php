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
	 * R-2.3.2: the postconditions reject each of them.
	 *
	 * @param string $code Code that names development code.
	 */
	#[DataProvider( 'names' )]
	public function test_rejected( string $code ): void {
		$header = Assembler::header( 'EVT', 'Eventos.', 'global', 15, 'Evt', '1.0.0' );
		$bundle = Assembler::src( $header, 'evt', array( "namespace Evt;\n" . $code ), '', array(), 'Evt\\App::boot' );
		$this->assertSame( array( 'nombra código de desarrollo del kit (R-2.3.2)' ), Postconditions::check( $bundle, $header, 'evt' ) );
	}

	/**
	 * A name that only looks like them is fine.
	 */
	public function test_similar_names(): void {
		$header = Assembler::header( 'EVT', 'Eventos.', 'global', 15, 'Evt', '1.0.0' );
		$bundle = Assembler::src( $header, 'evt', array( "namespace Evt;\n\\SnippetAppKit\\Builder\\X::y();\n\\Evt\\Build\\X::y();" ), '', array(), 'Evt\\App::boot' );
		$this->assertSame( array(), Postconditions::check( $bundle, $header, 'evt' ) );
	}

	/**
	 * R-2.3.2, R-4.5.4: a unit that names the kit's development code is a
	 * problem on its line, in code or in a string, and not in a comment;
	 * anything else that brings it into the bundle stops the packer.
	 */
	public function test_packer_stops(): void {
		$root = TempDir::project(
			array(
				'CHANGELOG.md'           => "## [1.0.0]\n",
				'src/Evt/load-order.php' => "<?php\nreturn array( 'A.php' );\n",
				'src/Evt/A.php'          => "<?php\nnamespace Evt;\n// SnippetAppKit\\Cli\n\\SnippetAppKit\\Build\\Packer::pack( '', array() );\nconst X = 'SnippetAppKit\\\\Dev';\n",
				'assets/js/a.js'         => 'SnippetAppKit.Cli',
			)
		);
		$this->assertSame(
			array(
				'src/Evt/A.php:4: nombra el código de desarrollo del kit (`SnippetAppKit\\Build`, `Dev`, `Manifest` o `Cli`), que no llega a producción',
				'src/Evt/A.php:5: nombra el código de desarrollo del kit (`SnippetAppKit\\Build`, `Dev`, `Manifest` o `Cli`), que no llega a producción',
			),
			array_map( static fn ( Diagnostic $diagnostic ): string => $diagnostic->format(), Packer::pack( $root, PackerTest::manifest() )[1] )
		);
		file_put_contents( $root . '/src/Evt/A.php', "<?php\nnamespace Evt;\n" );
		file_put_contents( $root . '/assets/js/a.js', 'SnippetAppKit\\Cli' );
		$this->expectException( \RuntimeException::class );
		$this->expectExceptionMessage( 'snippets/evt.php: nombra código de desarrollo del kit (R-2.3.2)' );
		Packer::pack( $root, PackerTest::manifest( array( 'assets' => array( 'setter' => 'Evt\\Front::set' ) ) ) );
	}
}
