<?php
/**
 * Tests for the packer (R-4.2.7, R-4.5.3).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Unit\Build;

use PHPUnit\Framework\TestCase;
use SnippetAppKit\Build\Packer;
use SnippetAppKit\Manifest\Diagnostic;
use SnippetAppKit\Manifest\ManifestValidator;
use SnippetAppKit\Tests\Support\TempDir;

/**
 * The packer builds every bundle of a manifest, in the order of ADR-0004.
 */
final class PackerTest extends TestCase {

	private const EJE = __DIR__ . '/../../fixtures/apps/eje';

	/**
	 * A manifest with one `src` bundle.
	 *
	 * @param array<string, mixed> $bundle Keys to add to or replace in the bundle.
	 * @return array<string, mixed> The manifest, decoded to arrays.
	 */
	public static function manifest( array $bundle = array() ): array {
		return array(
			'namespace' => 'Evt',
			'prefix'    => 'evt',
			'source'    => 'src/Evt',
			'changelog' => 'CHANGELOG.md',
			'bundles'   => array(
				array_merge(
					array(
						'type'   => 'src',
						'output' => 'snippets/evt.php',
						'header' => array(
							'name'        => 'EVT',
							'description' => 'Eventos.',
							'scope'       => 'global',
							'priority'    => 15,
						),
						'boot'   => 'Evt\\App::boot',
					),
					$bundle
				),
			),
		);
	}

	/**
	 * R-4.2.7: the example app gives the bundles it versions, which show
	 * every step in its place: guards inside, comments gone, the bundle's
	 * guard after the first `namespace`, assets before the footer.
	 */
	public function test_example_app(): void {
		$json = (string) file_get_contents( self::EJE . '/snippet-app.json' );
		$this->assertSame( array(), ( new ManifestValidator( (string) file_get_contents( __DIR__ . '/../../../schema/snippet-app.schema.json' ) ) )->validate( 'snippet-app.json', $json ) );
		$manifest = json_decode( $json, true, flags: JSON_THROW_ON_ERROR );
		$this->assertIsArray( $manifest );
		$this->assertSame(
			array(
				array(
					'snippets/eje-app.php'   => file_get_contents( self::EJE . '/snippets/eje-app.php' ),
					'snippets/eje-ayuda.php' => file_get_contents( self::EJE . '/snippets/eje-ayuda.php' ),
				),
				array(),
			),
			Packer::pack( (string) realpath( self::EJE ), $manifest )
		);
	}

	/**
	 * R-4.5.5: the manifest, not the selection, determines output order.
	 */
	public function test_only(): void {
		$root     = (string) realpath( self::EJE );
		$manifest = json_decode( (string) file_get_contents( $root . '/snippet-app.json' ), true, flags: JSON_THROW_ON_ERROR );
		$this->assertIsArray( $manifest );
		$app  = 'snippets/eje-app.php';
		$help = 'snippets/eje-ayuda.php';
		$this->assertSame( Packer::pack( $root, $manifest ), Packer::pack( $root, $manifest, array( $help, $app, $help ) ) );
		$this->assertSame( array( array( $help => file_get_contents( $root . '/' . $help ) ), array() ), Packer::pack( $root, $manifest, array( $help ) ) );
		[ $bundles, $problems ] = Packer::pack( $root, $manifest, array( 'z.php', 'a.php', 'z.php' ) );
		$this->assertSame( array(), $bundles );
		$this->assertSame(
			array(
				'snippet-app.json:/bundles: no hay un bundle con salida «z.php»',
				'snippet-app.json:/bundles: no hay un bundle con salida «a.php»',
			),
			array_map( static fn ( Diagnostic $problem ): string => $problem->format(), $problems )
		);
	}

	/**
	 * R-4.5.5: even an unselected output must be safe and distinct.
	 */
	public function test_unselected_outputs(): void {
		$root = (string) realpath( self::EJE );
		$json = (string) file_get_contents( $root . '/snippet-app.json' );
		foreach ( array( 'snippets/./eje-app.php', 'snippets/eje-app.php/other', '../other.php', 'src/Eje/App.php' ) as $output ) {
			$manifest = json_decode( str_replace( 'snippets/eje-ayuda.php', $output, $json ), true, flags: JSON_THROW_ON_ERROR );
			$this->assertIsArray( $manifest );
			[ , $problems ] = Packer::pack( $root, $manifest, array( 'snippets/eje-app.php' ) );
			$this->assertCount( 1, $problems, $output );
			$this->assertSame( '/bundles/1/output', $problems[0]->location );
		}
	}

	/**
	 * R-4.5.5: an output cannot take the place of a directory needed
	 * later, even when the input does not exist yet.
	 */
	public function test_conflicts_with_declared_inputs(): void {
		$root = (string) realpath( self::EJE );
		$json = (string) file_get_contents( $root . '/snippet-app.json' );
		$app  = 'snippets/eje-app.php';
		$help = 'snippets/eje-ayuda.php';
		foreach ( array(
			array( 'assets/help/index.html', $app . '/missing.html', $app ),
			array( 'assets/help/img', $app . '/screens', $app ),
			array( 'assets/help/index.html', 'snippets', $app ),
			array( 'src/Eje', $help . '/src', $help ),
			array( 'scripts/provision.php', $app, $app ),
			array( 'scripts/provision.php', $app . '/script.php', $app ),
			array( 'scripts/provision.php', 'snippets', $app ),
			array( '"dir": "snippets"', '"dir": "' . $app . '/snippets"', $app ),
		) as [ $input, $replacement, $selected ] ) {
			$manifest = json_decode( str_replace( $input, $replacement, $json ), true, flags: JSON_THROW_ON_ERROR );
			$this->assertIsArray( $manifest );
			[ , $problems ] = Packer::pack( $root, $manifest, array( $selected ) );
			$this->assertContains( $app === $selected ? '/bundles/0/output' : '/bundles/1/output', array_column( $problems, 'location' ), $input );
		}
	}

	/**
	 * R-4.5.3: with diagnostics the bundle still comes back whole, and the
	 * diagnostics of every step come together, sorted.
	 */
	public function test_bundle_and_diagnostics(): void {
		$root                      = TempDir::project(
			array(
				'CHANGELOG.md'           => "## [Unreleased]\n",
				'src/Evt/load-order.php' => "<?php\nreturn array( 'A.php', 'Missing.php' );\n",
				'src/Evt/A.php'          => "<?php\nnamespace Evt;\n\$a = \"{\$b}\";\n",
				'src/Evt/B.php'          => '<?php',
			)
		);
		[ $bundles, $diagnostics ] = Packer::pack( $root, self::manifest() );
		$this->assertStringContainsString( "\$a = \"{\$b}\";\n", $bundles['snippets/evt.php'] );
		$this->assertSame(
			array(
				'CHANGELOG.md:1: no tiene ningún encabezado `## [X.Y.Z]` del que sacar la versión del bundle; `## [Unreleased]` no cuenta',
				'src/Evt/A.php:3: interpolación con llaves («{$…}» o «${…}»): Code Snippets cuenta mal las llaves y no dejaría guardar el bundle; escríbala sin llaves o concatenando',
				'src/Evt/B.php:1: no está en load-order.php ni en ignore del manifiesto, y no llegaría al bundle',
				'src/Evt/load-order.php:2: `Missing.php` no existe o no se puede leer',
			),
			array_map( static fn ( Diagnostic $diagnostic ): string => $diagnostic->format(), $diagnostics )
		);
	}

	/**
	 * R-2.4.3: an asset with CRLF would carry it into the bundle; a directory
	 * named like an asset is not one.
	 */
	public function test_assets_with_crlf(): void {
		$root = TempDir::project(
			array(
				'CHANGELOG.md'           => "## [1.0.0]\n",
				'src/Evt/load-order.php' => "<?php\nreturn array( 'A.php' );\n",
				'src/Evt/A.php'          => "<?php\nnamespace Evt;\n",
				'assets/css/a.css'       => "a {}\n",
				'assets/js/a.js'         => "a();\r\nb();\r\n",
				'assets/css/old.css/a'   => 'a',
			)
		);
		$this->assertStringNotContainsString( 'old.css', Packer::pack( $root, self::manifest( array( 'assets' => array( 'setter' => 'Evt\\Front::set' ) ) ) )[0]['snippets/evt.php'] );
		$this->assertSame(
			array( 'assets/js/a.js:1: tiene finales de línea CRLF o CR, y el bundle solo lleva LF; guárdelo con LF' ),
			array_map( static fn ( Diagnostic $diagnostic ): string => $diagnostic->format(), Packer::pack( $root, self::manifest( array( 'assets' => array( 'setter' => 'Evt\\Front::set' ) ) ) )[1] )
		);
	}

	/**
	 * R-4.2.6: only `<dir>/*.<dir>` of the directories of `assets.dirs`,
	 * sorted by path whatever their order, and without `assets` no call at all.
	 */
	public function test_assets(): void {
		$root   = TempDir::project(
			array(
				'CHANGELOG.md'           => "## [1.0.0]\n",
				'src/Evt/load-order.php' => "<?php\nreturn array( 'A.php' );\n",
				'src/Evt/A.php'          => "<?php\nnamespace Evt;\n",
				'assets/css/b.css'       => 'b',
				'assets/css/a.css'       => 'a',
				'assets/css/print-css'   => 'p',
				'assets/js/a.js'         => 'j',
				'assets/svg/a.svg'       => 's',
			)
		);
		$setter = array( 'assets' => array( 'setter' => 'Evt\\Front::set' ) );
		$this->assertStringContainsString( "\\Evt\\Front::set( array (\n  'css/a.css' => 'a',\n  'css/b.css' => 'b',\n  'js/a.js' => 'j',\n) );", Packer::pack( $root, self::manifest( $setter ) )[0]['snippets/evt.php'] );
		$this->assertStringContainsString(
			"\\Evt\\Front::set( array (\n  'svg/a.svg' => 's',\n) );",
			Packer::pack(
				$root,
				self::manifest(
					array(
						'assets' => array(
							'setter' => 'Evt\\Front::set',
							'dirs'   => array( 'svg', 'fonts' ),
						),
					)
				)
			)[0]['snippets/evt.php']
		);
		$this->assertStringContainsString(
			"\\Evt\\Front::set( array (\n  'css/a.css' => 'a',\n  'css/b.css' => 'b',\n  'js/a.js' => 'j',\n) );",
			Packer::pack(
				$root,
				self::manifest(
					array(
						'assets' => array(
							'setter' => 'Evt\\Front::set',
							'dirs'   => array( 'js', 'css' ),
						),
					)
				)
			)[0]['snippets/evt.php']
		);
		$this->assertStringNotContainsString( 'Front::set', Packer::pack( $root, self::manifest() )[0]['snippets/evt.php'] );
	}

	/**
	 * R-4.2.6: an asset that cannot be read is a diagnostic, not an empty
	 * file in the bundle.
	 */
	public function test_an_unreadable_asset(): void {
		$root = TempDir::project(
			array(
				'CHANGELOG.md'           => "## [1.0.0]\n",
				'src/Evt/load-order.php' => "<?php\nreturn array( 'A.php' );\n",
				'src/Evt/A.php'          => "<?php\nnamespace Evt;\n",
				'assets/css/a.css'       => 'a',
			)
		);
		chmod( $root . '/assets/css/a.css', 0000 );
		try {
			// A stream wrapper cannot take the read permission away, so as
			// root the failure is not exercised: the asset is packed instead.
			$readable               = is_readable( $root . '/assets/css/a.css' );
			[ $bundles, $problems ] = Packer::pack( $root, self::manifest( array( 'assets' => array( 'setter' => 'Evt\\Front::set' ) ) ) );
			$this->assertSame(
				$readable ? array() : array( 'assets/css/a.css:1: no se puede leer' ),
				array_map( static fn ( Diagnostic $problem ): string => $problem->format(), $problems ),
				$readable ? 'root reads anyway: the permission does not exercise the failure' : 'an asset that cannot be read is a diagnostic'
			);
			$this->assertSame( $readable ? 1 : 0, substr_count( $bundles['snippets/evt.php'], "'css/a.css' => 'a'" ) );
		} finally {
			chmod( $root . '/assets/css/a.css', 0644 );
		}
	}

	/**
	 * R-4.1.1: `ignore` replaces the default list.
	 */
	public function test_ignore(): void {
		$root = TempDir::project(
			array(
				'CHANGELOG.md'           => "## [1.0.0]\n",
				'src/Evt/load-order.php' => "<?php\nreturn array( 'A.php' );\n",
				'src/Evt/A.php'          => "<?php\nnamespace Evt;\n",
				'src/Evt/bootstrap.php'  => '<?php',
				'src/Evt/Seed.php'       => '<?php',
			)
		);
		$this->assertSame( array(), Packer::pack( $root, self::manifest( array( 'ignore' => array( 'load-order.php', 'bootstrap.php', 'Seed.php' ) ) ) )[1] );
		$this->assertSame( array( 'src/Evt/Seed.php:1: no está en load-order.php ni en ignore del manifiesto, y no llegaría al bundle' ), array_map( static fn ( Diagnostic $diagnostic ): string => $diagnostic->format(), Packer::pack( $root, self::manifest() )[1] ) );
	}

	/**
	 * An `html` bundle with problems comes back with them, unchecked.
	 */
	public function test_html_with_problems(): void {
		$root     = TempDir::project( array( 'CHANGELOG.md' => "## [1.0.0]\n" ) );
		$manifest = array(
			'bundles' => array(
				array(
					'type'     => 'html',
					'output'   => 'snippets/help.php',
					'html'     => 'help/index.html',
					'images'   => 'help/img',
					'function' => 'evt_help',
					'header'   => array(
						'name'        => 'Ayuda',
						'description' => 'Ayuda.',
						'scope'       => 'global',
						'priority'    => 10,
					),
				),
			),
		) + self::manifest();
		$this->assertSame(
			array( 'help/index.html:1: no existe o está vacío' ),
			array_map( static fn ( Diagnostic $diagnostic ): string => $diagnostic->format(), Packer::pack( $root, $manifest )[1] )
		);
	}

	/**
	 * Two bundles with one output, however written, and two classes with one
	 * short name, are diagnostics, each once although both bundles read the
	 * units; `source` may end in `/`.
	 */
	public function test_repeated_names_and_outputs(): void {
		$root                      = TempDir::project(
			array(
				'CHANGELOG.md'           => "## [1.0.0]\n",
				'src/Evt/load-order.php' => "<?php\nreturn array( 'A.php', 'Sub/A.php', 'Bad.php', 'Late.php' );\n",
				'src/Evt/Late.php'       => "<?php\nnamespace Evt;\nclass Late {}\n",
				'src/Evt/A.php'          => "<?php\nnamespace Evt;\nfinal class A {}\n",
				'src/Evt/Sub/A.php'      => "<?php\nnamespace Evt\\Sub;\nfinal class A extends \\Evt\\Late {}\n",
				'src/Evt/Bad.php'        => "<?php\nnamespace Evt\\Bad;\n\$a = ;\n",
			)
		);
		$one                       = self::manifest();
		$manifest                  = array_merge(
			$one,
			array(
				'source'  => 'src/Evt/',
				'bundles' => array_merge(
					(array) $one['bundles'],
					(array) self::manifest(
						array(
							'boot'   => 'Evt\\Other::boot',
							'output' => './snippets/evt.php',
						)
					)['bundles']
				),
			)
		);
		[ $bundles, $diagnostics ] = Packer::pack( $root, $manifest );
		$this->assertSame( array( 'snippets/evt.php', './snippets/evt.php' ), array_keys( $bundles ) );
		$this->assertSame(
			array(
				'snippet-app.json:/bundles/1/output: repite la salida de /bundles/0/output, y un bundle taparía al otro',
				'snippet-app.json:/bundles/1/type: es otro bundle `src`, con las mismas unidades y la misma guarda, `EVT_BUNDLE_LOADED`, que /bundles/0, y el que cargue después no haría nada; deje uno',
				'src/Evt/Bad.php:3: no es PHP válido: syntax error, unexpected token ";"',
				'src/Evt/Sub/A.php:3: la clase `A` tiene el mismo nombre corto que la de src/Evt/A.php:3, y Code Snippets 3.9.6, que compara nombres cortos, no dejaría guardar el bundle; cambie uno de los dos',
				'src/Evt/Sub/A.php:3: la clase `A` extiende `\\Evt\\Late`, que el bundle declara más abajo, en src/Evt/Late.php:3; dentro de su guarda PHP ya no adelanta esa declaración y el snippet pararía el sitio con «Class not found», así que `\\Evt\\Late` tiene que ir antes, en load-order.php o en su unidad',
			),
			array_map( static fn ( Diagnostic $diagnostic ): string => $diagnostic->format(), $diagnostics )
		);
	}

	/**
	 * A bundle whose units declare no `namespace` has nowhere to put its
	 * guard: a diagnostic, not a broken postcondition. Without a load order,
	 * or with a unit that does not parse, that is not news; a missing
	 * CHANGELOG says so.
	 */
	public function test_without_namespace(): void {
		$root = TempDir::project(
			array(
				'CHANGELOG.md'           => "## [1.0.0]\n",
				'src/Evt/load-order.php' => "<?php\nreturn array( 'A.php' );\n",
				'src/Evt/A.php'          => "<?php\n// Nothing yet.\n",
			)
		);
		$this->assertSame(
			array( 'src/Evt/load-order.php:1: ninguna unidad declara un namespace, y el bundle no tendría dónde poner su guarda' ),
			array_map( static fn ( Diagnostic $diagnostic ): string => $diagnostic->format(), Packer::pack( $root, self::manifest() )[1] )
		);
		file_put_contents( $root . '/src/Evt/A.php', "<?php\nnamespace Evt;\n\$a = ;\n" );
		$this->assertSame(
			array( 'src/Evt/A.php:3: no es PHP válido: syntax error, unexpected token ";"' ),
			array_map( static fn ( Diagnostic $diagnostic ): string => $diagnostic->format(), Packer::pack( $root, self::manifest() )[1] )
		);
		unlink( $root . '/CHANGELOG.md' );
		unlink( $root . '/src/Evt/load-order.php' );
		$this->assertSame(
			array(
				'CHANGELOG.md:1: no existe, y el bundle no tendría versión',
				'src/Evt/load-order.php:1: no existe',
			),
			array_map( static fn ( Diagnostic $diagnostic ): string => $diagnostic->format(), Packer::pack( $root, self::manifest() )[1] )
		);
	}

	/**
	 * R-5.7, R-4.5.4: an asset that is only a name of the kit would stay in
	 * the bundle as written, so it is a problem of the asset, and not exit 3;
	 * with something more, it is text.
	 */
	public function test_kit_name_asset(): void {
		$root = TempDir::project(
			array(
				'CHANGELOG.md'           => "## [1.0.0]\n",
				'src/Evt/load-order.php' => "<?php\nreturn array( 'App.php' );\n",
				'src/Evt/App.php'        => "<?php\nnamespace Evt;\nfinal class App {}\n",
				'assets/js/a.js'         => 'SnippetAppKit\\Runtime\\Clock',
				'assets/js/b.js'         => "SnippetAppKit\\Runtime\\Clock\n",
			)
		);
		$this->assertSame(
			array( 'assets/js/a.js:1: solo contiene un nombre del kit, que el bundle llevaría como una cadena sin reescribir (R-5.7)' ),
			array_map( static fn ( Diagnostic $diagnostic ): string => $diagnostic->format(), Packer::pack( $root, self::manifest( array( 'assets' => array( 'setter' => 'Evt\\App::set' ) ) ) )[1] )
		);
	}

	/**
	 * R-5.1: the kit's names move in the code, in a string and in `boot`,
	 * which the footer calls, and nothing of the kit is left. An app does not
	 * declare the kit's classes (R-5.8).
	 */
	public function test_kit_names(): void {
		$root                   = TempDir::project(
			array(
				'CHANGELOG.md'           => "## [1.0.0]\n",
				'src/Evt/load-order.php' => "<?php\nreturn array( 'App.php' );\n",
				'src/Evt/App.php'        => "<?php\nnamespace Evt;\nuse SnippetAppKit\\Runtime\\Clock;\nfinal class App {\n\tpublic static function now() {\n\t\treturn \\class_exists( 'SnippetAppKit\\Runtime\\Clock' ) ? Clock::class : '';\n\t}\n}\n",
			)
		);
		[ $bundles, $problems ] = Packer::pack( $root, self::manifest( array( 'boot' => 'SnippetAppKit\\Runtime\\Clock::boot' ) ) );
		$this->assertSame( array(), $problems );
		$bundle = $bundles['snippets/evt.php'];
		foreach ( array( 'use Evt\\Kit\\Runtime\\Clock;', "\\class_exists( 'Evt\\Kit\\Runtime\\Clock' )", "if ( \\class_exists( \\Evt\\Kit\\Runtime\\Clock::class ) ) {\n\t\\Evt\\Kit\\Runtime\\Clock::boot();" ) as $expected ) {
			$this->assertStringContainsString( $expected, $bundle );
		}
		$this->assertStringNotContainsStringIgnoringCase( 'SnippetAppKit', $bundle );
	}

	/**
	 * R-4.5.3: a first unit that closes its `namespace` with `?>` gives its
	 * diagnostic, and the guard does not land inside the code after it.
	 */
	public function test_namespace_closed_with_tag(): void {
		$root = TempDir::project(
			array(
				'CHANGELOG.md'           => "## [1.0.0]\n",
				'src/Evt/load-order.php' => "<?php\nreturn array( 'App.php' );\n",
				'src/Evt/App.php'        => "<?php\nnamespace Evt ?>\n<?php\n\$a = match ( 1 ) { default => 2 };\nfinal class App {}\n",
			)
		);
		$this->assertSame(
			array( 'src/Evt/App.php:2: cierra el `namespace` con `?>` en lugar de `;`, y el bundle no sabría dónde poner su guarda' ),
			array_map( static fn ( Diagnostic $diagnostic ): string => $diagnostic->format(), Packer::pack( $root, self::manifest() )[1] )
		);
	}
}
