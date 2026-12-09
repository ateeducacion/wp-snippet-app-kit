<?php
/**
 * Tests of `snippet-app init` (R-7.5).
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Tests\Unit\Cli;

use PHPUnit\Framework\TestCase;
use SnippetAppKit\Build\Packer;
use SnippetAppKit\Cli\Application;
use SnippetAppKit\Cli\Init;
use SnippetAppKit\Manifest\ManifestValidator;
use SnippetAppKit\Tests\Support\TempDir;

/**
 * `init` writes the manifest, the Makefile and the workflows of
 * templates/consumer/ with the options and the kit Composer installed, all or
 * none, and never over a file.
 */
final class InitTest extends TestCase {

	/**
	 * The commit of the kit the tests install.
	 */
	private const COMMIT = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

	/**
	 * The options of a valid run.
	 */
	private const OPTIONS = array( '--name=Aplicativo "de" prueba — ñ', '--slug=mi-app', '--prefix=mia', '--namespace=Mia' );

	/**
	 * Runs `init`.
	 *
	 * @param string       $root    The app.
	 * @param list<string> $options Its options.
	 * @return array{int, string, string} Exit code, STDOUT and STDERR.
	 */
	private static function init( string $root, array $options = self::OPTIONS ): array {
		return Application::run( array( 'init', ...$options ), false, $root, Application::LOADER, Packer::pack( ... ), __DIR__, static fn (): array => array( 'v1.2.3', self::COMMIT ) );
	}

	/**
	 * R-7.5, R-10.4: a run writes each template with the options, the prefix
	 * in capitals in the header and the kit by its full commit in ci.yml, and
	 * the manifest is valid.
	 */
	public function test_init(): void {
		$root = TempDir::create();
		$this->assertSame(
			array(
				0,
				"Creado: snippet-app.json\nCreado: Makefile\nCreado: .github/dependabot.yml\nCreado: .github/workflows/ci.yml\nCreado: .github/workflows/dependabot-auto-merge.yml\n"
				. "Falta .wp-env.json, que monte el repositorio en wp_env.mount de snippet-app.json con sus puertos. Después, ejecute snippet-app skills:sync.\n",
				'',
			),
			self::init( $root )
		);
		$files = TempDir::files( $root );
		$this->assertSame( array( '.github', '.github/dependabot.yml', '.github/workflows', '.github/workflows/ci.yml', '.github/workflows/dependabot-auto-merge.yml', 'Makefile', 'snippet-app.json' ), array_keys( $files ) );
		foreach ( array( 'Makefile', '.github/dependabot.yml', '.github/workflows/dependabot-auto-merge.yml' ) as $file ) {
			$this->assertStringEqualsFile( Init::TEMPLATES . "/{$file}", $files[ $file ], "{$file}: sin nada que sustituir" );
		}
		$this->assertStringContainsString( '/app-ci.yml@' . self::COMMIT . ' # v1.2.3 # zizmor: ignore[unpinned-uses]' . "\n", $files['.github/workflows/ci.yml'] );
		$this->assertSame( str_replace( array( '{{kit_reference}}', '{{kit_version}}' ), array( self::COMMIT, 'v1.2.3' ), (string) file_get_contents( Init::TEMPLATES . '/.github/workflows/ci.yml' ) ), $files['.github/workflows/ci.yml'] );

		$this->assertSame( array(), ( new ManifestValidator( (string) file_get_contents( ManifestValidator::SCHEMA ) ) )->validate( 'snippet-app.json', $files['snippet-app.json'] ) );
		$this->assertSame(
			array(
				'$schema'   => 'vendor/ateeducacion/wp-snippet-app-kit/schema/snippet-app.schema.json',
				'name'      => 'Aplicativo "de" prueba — ñ',
				'slug'      => 'mi-app',
				'prefix'    => 'mia',
				'namespace' => 'Mia',
				'php'       => '8.3',
				'source'    => 'src/Mia',
				'changelog' => 'CHANGELOG.md',
				'snippets'  => array(
					'dir' => 'snippets',
					'tag' => 'mia',
				),
				'bundles'   => array(
					array(
						'type'   => 'src',
						'output' => 'snippets/mia-app.bundle.php',
						'header' => array(
							'name'        => 'MIA — Aplicativo "de" prueba — ñ',
							'description' => 'Código generado desde src/Mia; no se edita a mano.',
							'scope'       => 'global',
							'priority'    => 10,
						),
						'boot'   => 'Mia\\App::boot',
					),
				),
				'wp_env'    => array(
					'mount'      => 'wp-content/mia-dev',
					'port'       => 8888,
					'tests_port' => 8889,
				),
				'provision' => array(),
				'check'     => array( 'classes' => array( 'Mia\\App' ) ),
			),
			json_decode( $files['snippet-app.json'], true )
		);
		$this->assertStringContainsString( "\t\"name\": \"Aplicativo \\\"de\\\" prueba — ñ\",\n", $files['snippet-app.json'], 'escapado como JSON, con tabuladores y sin \\u' );
	}

	/**
	 * R-7.5, R-2.5.1: with a file there, or a value the manifest does not
	 * allow, it names every one, exits with 1 and writes nothing.
	 */
	public function test_writes_nothing_over(): void {
		$root   = TempDir::project(
			array(
				'Makefile'                 => "propio\n",
				'.github/workflows/ci.yml' => "propio\n",
			)
		);
		$before = TempDir::files( $root );
		$this->assertSame(
			array( 1, '', ".github/workflows/ci.yml:1: ya existe; init no sobrescribe nada\nMakefile:1: ya existe; init no sobrescribe nada\n" ),
			self::init( $root )
		);
		$this->assertSame(
			array(
				1,
				'',
				".github/workflows/ci.yml:1: ya existe; init no sobrescribe nada\nMakefile:1: ya existe; init no sobrescribe nada\n"
				. "snippet-app.json:/name: debe ser una cadena no vacía\nsnippet-app.json:/prefix: debe ser una cadena que cumpla ^[a-z]{2,5}\$\n",
			),
			self::init( $root, array( '--prefix=MIA', '--name=', '--slug=mi-app', '--namespace=Mia' ) )
		);
		$this->assertSame( $before, TempDir::files( $root ) );
	}

	/**
	 * R-10.4: without the version and the full commit of the kit, which
	 * Composer does not know for a kit it did not install from a repository,
	 * it writes nothing.
	 */
	public function test_needs_the_commit(): void {
		$root  = TempDir::create();
		$kits  = array( array( null, null ), array( 'v1.2.3', null ), array( null, self::COMMIT ), array( 'dev-main', 'main' ), array( 'v1.2.3', substr( self::COMMIT, 1 ) ), array( 'v1.2.3', strtoupper( self::COMMIT ) ), array( 'v1.2.3', self::COMMIT . 'a' ), array( 'v1.2.3', self::COMMIT . "\n" ) );
		$wrong = ".github/workflows/ci.yml:1: no se puede fijar app-ci.yml: Composer no da la versión y el commit completo del kit instalado; instálelo desde su repositorio de GitHub\n";
		foreach ( $kits as $kit ) {
			$this->assertSame( array( 1, '', $wrong ), Application::run( array( 'init', ...self::OPTIONS ), false, $root, Application::LOADER, Packer::pack( ... ), __DIR__, static fn (): array => $kit ), (string) json_encode( $kit ) );
		}
		$this->assertSame( array(), TempDir::files( $root ) );
		$this->assertSame( 0, Application::run( array( 'init', ...self::OPTIONS ), false, $root, Application::LOADER, Packer::pack( ... ), __DIR__, static fn (): array => array( 'v1.2.3', substr( self::COMMIT, 24 ) ) )[0], 'un commit SHA-1' );
	}

	/**
	 * R-2.5.4: when a file cannot be written, it removes what it wrote and
	 * names each one.
	 */
	public function test_all_or_nothing(): void {
		$root   = TempDir::project( array( '.github' => "no es un directorio\n" ) );
		$before = TempDir::files( $root );
		$this->assertSame(
			array( 1, '', ".github/dependabot.yml:1: no se pudo escribir\n.github/workflows/ci.yml:1: no se pudo escribir\n.github/workflows/dependabot-auto-merge.yml:1: no se pudo escribir\n" ),
			self::init( $root )
		);
		$this->assertSame( $before, TempDir::files( $root ) );
	}

	/**
	 * R-7.5, R-7.3: it asks each of its four options once, as `--option=value`
	 * in any order, and nothing else; a wrong use exits with 2.
	 */
	public function test_options(): void {
		$usage = "snippet-app: init necesita --name=, --slug=, --prefix= y --namespace=, cada una una vez.\n\n" . Application::USAGE;
		$cases = array(
			'sin opciones'      => array(),
			'falta una'         => array( '--name=A', '--slug=a', '--prefix=abc' ),
			'repetida'          => array( '--name=A', '--slug=a', '--prefix=abc', '--prefix=abc' ),
			'desconocida'       => array( '--name=A', '--slug=a', '--prefix=abc', '--namespace=A', '--php=8.3' ),
			'sin igual'         => array( '--name', 'A', '--slug=a', '--prefix=abc', '--namespace=A' ),
			'de más'            => array( '--name=A', '--slug=a', '--prefix=abc', '--namespace=A', 'otra' ),
			'sin los dos guion' => array( '-name=A', '--slug=a', '--prefix=abc', '--namespace=A' ),
			'con tres guiones'  => array( '---name=A', '--slug=a', '--prefix=abc', '--namespace=A' ),
		);
		$root  = TempDir::create();
		foreach ( $cases as $case => $options ) {
			$this->assertSame( array( 2, '', $usage ), self::init( $root, $options ), $case );
		}
		$this->assertSame( array(), TempDir::files( $root ) );
		$this->assertSame(
			array(
				'name'      => "Con\nsaltos = y --",
				'namespace' => 'A',
				'prefix'    => 'abc',
				'slug'      => 'a',
			),
			Init::options( array( '--slug=a', '--namespace=A', "--name=Con\nsaltos = y --", '--prefix=abc' ) )
		);
	}
}
