<?php
/**
 * Tests of the command line, run in-process.
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Tests\Unit\Cli;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SnippetAppKit\Build\InternalFailure;
use SnippetAppKit\Build\Packer;
use SnippetAppKit\Cli\Application;
use SnippetAppKit\Cli\Disk;
use SnippetAppKit\Manifest\Diagnostic;
use SnippetAppKit\Manifest\ManifestValidator;
use SnippetAppKit\Tests\Support\FakePlugin;
use SnippetAppKit\Tests\Support\TempDir;

/**
 * Each subcommand, its exit code and what it prints (R-2.5, R-3.2, R-7.2).
 */
final class CliTest extends TestCase {

	/**
	 * The example app, whose versioned bundles are the ones it generates.
	 */
	private const EJE = __DIR__ . '/../../fixtures/apps/eje';

	/**
	 * What the CLI requires for Code Snippets: the double of the global.
	 */
	private const LOADER = __DIR__ . '/../../Support/plugin-loader.php';

	/**
	 * What `check` says when all is well.
	 */
	private const ALL_WELL = "Todo en orden: el manifiesto, los bundles, .wp-env.json y las skills.\n";

	/**
	 * A kit without skills, for the subcommands that check them.
	 */
	private const NO_SKILLS = __DIR__ . '/no-skills';

	/**
	 * What a versioned bundle that is not the generated one is told.
	 */
	private const STALE = ': no es el bundle que generan las fuentes; ejecute snippet-app bundle';

	/**
	 * Runs the CLI.
	 *
	 * @param list<string>  $args      The arguments.
	 * @param string        $root      The project.
	 * @param bool          $wordpress Whether it runs inside WordPress.
	 * @param callable|null $pack      The packer, if not Packer::pack().
	 * @param string        $skills    The kit's skills.
	 * @return array{int, string, string} Exit code, STDOUT and STDERR.
	 */
	private static function cli( array $args, string $root, bool $wordpress = false, ?callable $pack = null, string $skills = self::NO_SKILLS ): array {
		return Application::run( $args, $wordpress, $root, self::LOADER, $pack ?? Packer::pack( ... ), $skills );
	}

	/**
	 * A copy of the example app, with a .wp-env.json that agrees with it.
	 *
	 * @return string Its root.
	 */
	private static function eje(): string {
		$root = TempDir::copy( (string) realpath( self::EJE ) );
		file_put_contents( $root . '/.wp-env.json', '{"mappings":{"wp-content/eje-dev":"./"}}' );
		return $root;
	}

	/**
	 * Every file of a tree, with its contents.
	 *
	 * @param string $root The tree.
	 * @return array<string, string> Contents by relative path, sorted.
	 */
	private static function files( string $root ): array {
		$files = array();
		$items = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root, \FilesystemIterator::SKIP_DOTS ), \RecursiveIteratorIterator::SELF_FIRST );
		foreach ( $items as $item ) {
			if ( $item instanceof \SplFileInfo ) {
				$files[ substr( $item->getPathname(), strlen( $root ) + 1 ) ] = $item->isDir() ? '(dir)' : (string) file_get_contents( $item->getPathname() );
			}
		}
		ksort( $files );
		return $files;
	}

	/**
	 * A packer that must not run: the manifest is invalid.
	 *
	 * @throws \LogicException Always.
	 */
	private static function unexpected(): never {
		throw new \LogicException( 'no se valida el manifiesto antes de empaquetar' );
	}

	/**
	 * A packer whose bundle breaks a postcondition, which no input reaches
	 * (R-4.5.4).
	 *
	 * @throws InternalFailure Always, as Postconditions::enforce() does.
	 */
	private static function broken(): never {
		throw new InternalFailure( 'snippets/eje-app.php: nombra código de desarrollo del kit (R-2.3.2)' );
	}

	/**
	 * The diagnostics of the packer on a project, as the CLI prints them.
	 *
	 * @param string $root The project.
	 * @return string The lines.
	 */
	private static function packer_says( string $root ): string {
		$manifest = (array) json_decode( (string) file_get_contents( $root . '/snippet-app.json' ), true );
		return implode( '', array_map( static fn ( Diagnostic $problem ): string => $problem->format() . "\n", Packer::pack( $root, $manifest )[1] ) );
	}

	/**
	 * Writes the manifest with one bundle like the first for each output, and
	 * says what the packer says.
	 *
	 * @param string       $root    The app.
	 * @param list<string> $outputs The outputs.
	 * @return string The diagnostics, one per line.
	 */
	private static function with_outputs( string $root, array $outputs ): string {
		$manifest            = (array) json_decode( (string) file_get_contents( $root . '/snippet-app.json' ), true );
		$first               = (array) ( (array) $manifest['bundles'] )[0];
		$manifest['bundles'] = array_map( static fn ( string $output ): array => array( 'output' => $output ) + $first, $outputs );
		file_put_contents( $root . '/snippet-app.json', (string) json_encode( $manifest ) );
		return self::packer_says( $root );
	}

	/**
	 * R-7.3: `help` prints the usage and exits with 0.
	 */
	public function test_help(): void {
		$this->assertSame( array( 0, Application::USAGE, '' ), self::cli( array( 'help' ), TempDir::create() ) );
	}

	/**
	 * Wrong uses.
	 *
	 * @return array<string, array{list<string>, string}> Arguments and what is wrong.
	 */
	public static function misuses(): array {
		return array(
			'nothing'             => array( array(), 'falta el subcomando.' ),
			'unknown subcommand'  => array( array( 'bundel' ), 'no se entiende «bundel».' ),
			'unknown option'      => array( array( 'bundle', '--chek' ), 'no se entiende «bundle --chek».' ),
			'option twice'        => array( array( 'bundle', '--check', '--check' ), 'no se entiende «bundle --check --check».' ),
			'empty selection'     => array( array( 'bundle', '--only=' ), 'no se entiende «bundle --only=».' ),
			'wrong subcommand'    => array( array( 'check', '--only=x' ), 'no se entiende «check --only=x».' ),
			'option of another'   => array( array( 'check', '--check' ), 'no se entiende «check --check».' ),
			'help with more'      => array( array( 'help', 'bundle' ), 'no se entiende «help bundle».' ),
			'help as an option'   => array( array( '--help' ), 'no se entiende «--help».' ),
			'sync with an option' => array( array( 'sync-snippets', '--dry-run' ), 'no se entiende «sync-snippets --dry-run».' ),
			'check of snippets'   => array( array( 'check-snippets', 'EJE' ), 'no se entiende «check-snippets EJE».' ),
		);
	}

	/**
	 * R-7.3: without a subcommand, or with one or an option that does not
	 * exist, it says what is wrong, prints the usage and exits with 2, inside
	 * WordPress too and before reading anything.
	 *
	 * @param list<string> $args  The arguments.
	 * @param string       $wrong What is wrong.
	 */
	#[DataProvider( 'misuses' )]
	public function test_misuse( array $args, string $wrong ): void {
		$expected = array( 2, '', "snippet-app: {$wrong}\n\n" . Application::USAGE );
		$this->assertSame( $expected, self::cli( $args, TempDir::create() ) );
		$this->assertSame( $expected, self::cli( $args, TempDir::create(), true ) );
	}

	/**
	 * R-7.4: outside WordPress, `sync-snippets` and `check-snippets` exit
	 * with 2 and say how to run them, before looking for the manifest.
	 */
	public function test_outside_wordpress(): void {
		foreach ( array( 'sync-snippets', 'check-snippets' ) as $command ) {
			$this->assertSame(
				array( 2, '', "snippet-app: {$command} corre dentro de WordPress; ejecútelo con wp eval-file vendor/bin/snippet-app {$command}.\n" ),
				self::cli( array( $command ), TempDir::create() )
			);
		}
	}

	/**
	 * The subcommands that read the manifest.
	 *
	 * @return array<string, array{list<string>, bool}> Arguments, and whether they run inside WordPress.
	 */
	public static function subcommands(): array {
		return array(
			'bundle'         => array( array( 'bundle' ), false ),
			'bundle --check' => array( array( 'bundle', '--check' ), false ),
			'bundle --only'  => array( array( 'bundle', '--only=x' ), false ),
			'check'          => array( array( 'check' ), false ),
			'sync-snippets'  => array( array( 'sync-snippets' ), true ),
			'check-snippets' => array( array( 'check-snippets' ), true ),
			'skills:sync'    => array( array( 'skills:sync' ), false ),
			'skills:check'   => array( array( 'skills:check' ), false ),
		);
	}

	/**
	 * R-3.2: with an invalid manifest, or none, each subcommand exits with 1
	 * and its problems, without packing, loading Code Snippets or writing.
	 *
	 * @param list<string> $args      The subcommand.
	 * @param bool         $wordpress Whether it runs inside WordPress.
	 */
	#[DataProvider( 'subcommands' )]
	public function test_manifest_first( array $args, bool $wordpress ): void {
		$json     = '{"name": 1, "bundles": []}';
		$root     = TempDir::project(
			array(
				'snippet-app.json' => $json,
				'snippets/a.php'   => "<?php\n",
			)
		);
		$problems = ( new ManifestValidator( (string) file_get_contents( ManifestValidator::SCHEMA ) ) )->validate( 'snippet-app.json', $json );
		unset( $GLOBALS['snippet_app_kit_plugin'] );
		$this->assertGreaterThan( 1, count( $problems ) );
		$this->assertSame(
			array( 1, '', implode( '', array_map( static fn ( Diagnostic $problem ): string => $problem->format() . "\n", $problems ) ) ),
			self::cli( $args, $root, $wordpress, self::unexpected( ... ) )
		);
		$this->assertSame(
			array(
				'snippet-app.json' => $json,
				'snippets'         => '(dir)',
				'snippets/a.php'   => "<?php\n",
			),
			self::files( $root )
		);
		$this->assertSame(
			array( 1, '', "snippet-app.json:1: no existe: cada aplicativo describe su proyecto en este fichero, en su raíz\n" ),
			self::cli( $args, TempDir::create(), $wordpress, self::unexpected( ... ) )
		);
	}

	/**
	 * R-4.5.3, R-2.5.4: `bundle` writes every bundle of the manifest, and
	 * leaves no temporary file.
	 */
	public function test_bundle(): void {
		$root = self::eje();
		unlink( $root . '/snippets/eje-app.php' );
		file_put_contents( $root . '/snippets/eje-ayuda.php', 'viejo' );
		$this->assertSame(
			array( 0, "Bundle generado: snippets/eje-app.php\nBundle generado: snippets/eje-ayuda.php\n", '' ),
			self::cli( array( 'bundle' ), $root )
		);
		$this->assertSame( self::files( (string) realpath( self::EJE . '/snippets' ) ), self::files( $root . '/snippets' ) );
	}

	/**
	 * R-4.5.5: only exact, declared outputs are selectable. Nothing is
	 * written on a mixed selection or while comparing.
	 */
	public function test_only(): void {
		$root = self::eje();
		$only = '--only=snippets/eje-app.php';
		unlink( $root . '/snippets/eje-app.php' );
		unlink( $root . '/assets/help/img/portada.png' );
		$before = self::files( $root );
		$this->assertSame( array( 1, '', "snippet-app.json:/bundles: no hay un bundle con salida «./snippets/eje-app.php»\n" ), self::cli( array( 'bundle', $only, '--only=./snippets/eje-app.php' ), $root ) );
		$this->assertSame( array( 1, '', 'snippets/eje-app.php:1' . self::STALE . "\n" ), self::cli( array( 'bundle', $only, '--check' ), $root ) );
		$this->assertSame( $before, self::files( $root ) );
		$this->assertSame( array( 0, "Bundle generado: snippets/eje-app.php\n", '' ), self::cli( array( 'bundle', $only, $only ), $root ) );
		$this->assertSame( array( 0, "Los bundles están al día.\n", '' ), self::cli( array( 'bundle', '--check', $only ), $root ) );
		$this->assertSame( 1, self::cli( array( 'bundle', '--check' ), $root )[0] );
	}

	/**
	 * R-4.5.2: `bundle --check` names each versioned bundle that is not the
	 * generated one, at the first line where they part, and writes nothing.
	 */
	public function test_check_option(): void {
		$root = self::eje();
		$this->assertSame( array( 0, "Los bundles están al día.\n", '' ), self::cli( array( 'bundle', '--check' ), $root ) );
		$app   = (string) file_get_contents( $root . '/snippets/eje-app.php' );
		$help  = (string) file_get_contents( $root . '/snippets/eje-ayuda.php' );
		$lines = explode( "\n", $app );
		// The line to change is found by its content, so regenerating the
		// fixture does not break the test with a missing index.
		$boot = substr_count( substr( $app, 0, (int) strpos( $app, 'function boot()' ) ), "\n" );
		$this->assertStringContainsString( 'function boot()', $lines[ $boot ], 'la fixture tiene la línea que se cambia' );
		$cases = array(
			'a changed line'          => array( implode( "\n", array_replace( $lines, array( $boot => $lines[ $boot ] . ' ' ) ) ), $help, 'snippets/eje-app.php:' . ( $boot + 1 ) ),
			'a line changed at first' => array( implode( "\n", array_replace( $lines, array( 1 => 'x' . $lines[1] ) ) ), $help, 'snippets/eje-app.php:2' ),
			'a shorter one'           => array( implode( "\n", array_slice( $lines, 0, 10 ) ) . "\n", $help, 'snippets/eje-app.php:11' ),
			'a longer one'            => array( $app, $help . "más\n", 'snippets/eje-ayuda.php:' . ( substr_count( $help, "\n" ) + 1 ) ),
			'none'                    => array( $app, '', 'snippets/eje-ayuda.php:1' ),
		);
		foreach ( $cases as $case => [ $versioned_app, $versioned_help, $where ] ) {
			file_put_contents( $root . '/snippets/eje-app.php', $versioned_app );
			file_put_contents( $root . '/snippets/eje-ayuda.php', $versioned_help );
			$before = self::files( $root );
			$this->assertSame( array( 1, '', $where . self::STALE . "\n" ), self::cli( array( 'bundle', '--check' ), $root ), $case );
			$this->assertSame( $before, self::files( $root ), $case );
		}
		unlink( $root . '/snippets/eje-app.php' );
		$this->assertSame(
			array( 1, '', 'snippets/eje-app.php:1' . self::STALE . "\nsnippets/eje-ayuda.php:1" . self::STALE . "\n" ),
			self::cli( array( 'bundle', '--check' ), $root )
		);
	}

	/**
	 * R-2.5.4: an output that leaves the project, or that would overwrite a
	 * source, is a diagnostic and nothing is written; so is a snippets
	 * directory outside the project.
	 */
	public function test_paths_confined(): void {
		$root     = self::eje();
		$manifest = (string) file_get_contents( $root . '/snippet-app.json' );
		file_put_contents( $root . '/snippet-app.json', str_replace( '"output": "snippets/eje-app.php"', '"output": "../fuera.php"', $manifest ) );
		$before = self::files( $root );
		$this->assertSame( array( 1, '', "snippet-app.json:/bundles/0/output: sale del proyecto, o no es una ruta relativa\n" ), self::cli( array( 'bundle' ), $root ) );
		$this->assertSame( $before, self::files( $root ) );
		$this->assertFileDoesNotExist( dirname( $root ) . '/fuera.php' );

		file_put_contents( $root . '/snippet-app.json', str_replace( '"output": "snippets/eje-app.php"', '"output": "src/Eje/App.php"', $manifest ) );
		$before = self::files( $root );
		$this->assertSame( array( 1, '', "snippet-app.json:/bundles/0/output: está dentro de source, y sobrescribiría una fuente\n" ), self::cli( array( 'bundle' ), $root ) );
		$this->assertSame( $before, self::files( $root ) );

		file_put_contents( $root . '/snippet-app.json', str_replace( '"output": "snippets/eje-app.php"', '"output": "."', $manifest ) );
		$this->assertSame( array( 1, '', "snippet-app.json:/bundles/0/output: no es un fichero, sino el directorio del proyecto\n" ), self::cli( array( 'bundle' ), $root ) );

		file_put_contents( $root . '/snippet-app.json', str_replace( '"output": "snippets/eje-app.php"', '"output": "assets/css/app.css"', $manifest ) );
		$this->assertSame( array( 1, '', "snippet-app.json:/bundles/0/output: está dentro de un directorio del proyecto que no es el de los bundles\n" ), self::cli( array( 'bundle' ), $root ) );

		file_put_contents( $root . '/snippet-app.json', str_replace( '"output": "snippets/eje-app.php"', '"output": "CHANGELOG.md"', $manifest ) );
		$this->assertSame( array( 1, '', "snippet-app.json:/bundles/0/output: sobrescribe un fichero del proyecto que no es un bundle\n" ), self::cli( array( 'bundle' ), $root ) );

		symlink( $root . '/snippets', $root . '/alias' );
		file_put_contents( $root . '/snippet-app.json', str_replace( '"output": "snippets/eje-ayuda.php"', '"output": "alias/eje-app.php"', $manifest ) );
		$this->assertSame( array( 1, '', "snippet-app.json:/bundles/1/output: repite la salida de /bundles/0/output, y un bundle taparía al otro\n" ), self::cli( array( 'bundle' ), $root ) );

		file_put_contents( $root . '/snippet-app.json', str_replace( '"output": "snippets/eje-ayuda.php"', '"output": "snippets/eje-app.php/otro.php"', $manifest ) );
		$this->assertSame( array( 1, '', "snippet-app.json:/bundles/1/output: está dentro de la salida de /bundles/0/output, y no son dos ficheros\n" ), self::cli( array( 'bundle' ), $root ) );

		// The other order: the child is declared first.
		file_put_contents( $root . '/snippet-app.json', str_replace( array( '"output": "snippets/eje-app.php"', '"output": "snippets/eje-ayuda.php"' ), array( '"output": "snippets/eje-app.php/otro.php"', '"output": "snippets/eje-app.php"' ), $manifest ) );
		$this->assertSame( array( 1, '', "snippet-app.json:/bundles/1/output: contiene la salida de /bundles/0/output, y no son dos ficheros\n" ), self::cli( array( 'bundle' ), $root ) );

		file_put_contents( $root . '/snippet-app.json', str_replace( '"dir": "snippets"', '"dir": "../fuera"', $manifest ) );
		$this->assertSame( array( 1, '', "snippet-app.json:/snippets/dir: sale del proyecto, o no es una ruta relativa\n" ), self::cli( array( 'sync-snippets' ), $root, true ) );
	}

	/**
	 * R-2.5.4: the manifest itself has to be a file of the project.
	 */
	public function test_manifest_confined(): void {
		$root    = TempDir::create();
		$outside = TempDir::project( array( 'snippet-app.json' => '{}' ) );
		symlink( $outside . '/snippet-app.json', $root . '/snippet-app.json' );
		$this->assertSame(
			array( 1, '', "snippet-app.json:1: sale del proyecto con un enlace; tiene que ser un fichero del proyecto\n" ),
			self::cli( array( 'bundle' ), $root )
		);
	}

	/**
	 * R-2.5.4, R-4.2.6: an asset folder that is a link out of the project is a
	 * diagnostic, and its files are not embedded.
	 */
	public function test_assets_confined(): void {
		$root    = self::eje();
		$outside = TempDir::project( array( 'x.css' => 'body{}' ) );
		Disk::remove( $root . '/assets/css' );
		symlink( $outside, $root . '/assets/css' );
		$before = self::files( $root );
		$this->assertSame( array( 1, '', "assets/css:1: sale del proyecto con un enlace\n" ), self::cli( array( 'bundle' ), $root ) );
		$this->assertSame( array( 1, '', "snippet-app.json:/bundles/0: nombra un fichero que sale del proyecto\n" ), self::cli( array( 'bundle', '--only=snippets/eje-ayuda.php' ), $root ) );
		$this->assertSame( $before, self::files( $root ) );

		$root = self::eje();
		unlink( $root . '/assets/css/app.css' );
		file_put_contents( $outside . '/x.css', 'body{secreto}' );
		symlink( $outside . '/x.css', $root . '/assets/css/app.css' );
		$manifest           = (array) json_decode( (string) file_get_contents( $root . '/snippet-app.json' ), true );
		[ $bundles, $said ] = Packer::pack( $root, $manifest );
		$this->assertStringContainsString( 'assets/css/app.css:1: sale de assets/css con un enlace', implode( "\n", array_map( static fn ( Diagnostic $problem ): string => $problem->format(), $said ) ) );
		$this->assertStringNotContainsString( 'secreto', $bundles['snippets/eje-app.php'] );

		// A link to another place of the same project also leaves the assets
		// folder, which is the boundary, and the message says that.
		$root = self::eje();
		unlink( $root . '/assets/css/app.css' );
		file_put_contents( $root . '/otro.css', 'body{otro}' );
		symlink( $root . '/otro.css', $root . '/assets/css/app.css' );
		$manifest           = (array) json_decode( (string) file_get_contents( $root . '/snippet-app.json' ), true );
		[ $bundles, $said ] = Packer::pack( $root, $manifest );
		$this->assertStringContainsString( 'assets/css/app.css:1: sale de assets/css con un enlace', implode( "\n", array_map( static fn ( Diagnostic $problem ): string => $problem->format(), $said ) ) );
		$this->assertStringNotContainsString( 'otro', $bundles['snippets/eje-app.php'] );
	}

	/**
	 * R-2.5.4: an html bundle whose page leaves the project is a diagnostic,
	 * and the file outside is not read into a bundle.
	 */
	public function test_html_paths_confined(): void {
		$root    = self::eje();
		$outside = $root . '-fuera.html';
		file_put_contents( $outside, '<p>secreto</p>' );
		$manifest = (string) file_get_contents( $root . '/snippet-app.json' );
		file_put_contents( $root . '/snippet-app.json', str_replace( '"html": "assets/help/index.html"', '"html": "../' . basename( $outside ) . '"', $manifest ) );
		$before = self::files( $root );
		$this->assertSame( array( 1, '', "snippet-app.json:/bundles/1: nombra un fichero que sale del proyecto\n" ), self::cli( array( 'bundle' ), $root ) );
		$this->assertSame( array( 1, '', "snippet-app.json:/bundles/1: nombra un fichero que sale del proyecto\n" ), self::cli( array( 'bundle', '--only=snippets/eje-app.php' ), $root ) );
		$this->assertSame( $before, self::files( $root ) );
		foreach ( self::files( $root ) as $content ) {
			$this->assertStringNotContainsString( 'secreto', $content );
		}
		unlink( $outside );
	}

	/**
	 * R-2.5.4: an output of the packer that leaves the project is not written,
	 * even if the packer says nothing of it.
	 */
	public function test_an_unsafe_output_is_not_written(): void {
		$root   = self::eje();
		$pack   = static fn (): array => array( array( '../fuera.php' => "<?php\n" ), array() );
		$before = self::files( $root );
		$this->assertSame( array( 1, '', "../fuera.php:1: sale del proyecto, o no es una ruta relativa\n" ), self::cli( array( 'bundle' ), $root, false, $pack ) );
		$this->assertSame( $before, self::files( $root ) );
		$this->assertFileDoesNotExist( dirname( $root ) . '/fuera.php' );
	}

	/**
	 * R-2.5.4: an output that is an existing directory is a diagnostic, and
	 * nothing is written, deleted or left as a temporary.
	 */
	public function test_output_that_is_a_directory(): void {
		$root = self::eje();
		Disk::remove( $root . '/snippets/eje-app.php' );
		mkdir( $root . '/snippets/eje-app.php' );
		file_put_contents( $root . '/snippets/eje-app.php/keep.txt', 'keep' );
		$before = self::files( $root );
		$this->assertSame( array( 1, '', "snippets/eje-app.php:1: no se puede poner un fichero sobre un directorio\n" ), self::cli( array( 'bundle' ), $root ) );
		$this->assertSame( $before, self::files( $root ) );
	}

	/**
	 * R-2.5.3, R-2.5.4: with problems in the sources, `bundle` and `bundle
	 * --check` print them all and write nothing.
	 */
	public function test_problems(): void {
		$root = self::eje();
		file_put_contents( $root . '/src/Eje/Shape.php', "<?php\nnamespace Eje;\n\nfunction eje_x() {\n\treturn 1 +;\n}\n" );
		file_put_contents( $root . '/src/Eje/Helpers.php', "<?php\nnamespace Eje;\n\n\$x = ;\n" );
		$says   = self::packer_says( $root );
		$before = self::files( $root );
		$this->assertGreaterThan( 1, substr_count( $says, "\n" ) );
		$this->assertSame( array( 1, '', $says ), self::cli( array( 'bundle' ), $root ) );
		$this->assertSame( array( 1, '', $says ), self::cli( array( 'bundle', '--check' ), $root ) );
		$this->assertSame( $before, self::files( $root ) );
	}

	/**
	 * R-2.5.4: outputs are checked against each other and against what the
	 * manifest reads, whatever their order: a repeated output names the first
	 * one, an output inside another names it, and every problem is said.
	 */
	public function test_outputs_against_each_other(): void {
		$root = self::eje();
		$says = self::with_outputs( $root, array( 'snippets/a.php', 'snippets/a.php', 'snippets/a.php' ) );
		$this->assertStringContainsString( 'snippet-app.json:/bundles/1/output: repite la salida de /bundles/0/output, y un bundle taparía al otro', $says );
		$this->assertStringContainsString( 'snippet-app.json:/bundles/2/output: repite la salida de /bundles/0/output, y un bundle taparía al otro', $says );
		$this->assertSame( array( 1, '', self::with_outputs( $root, array( 'snippets/a.php', 'snippets/b.php' ) ) ), self::cli( array( 'bundle', '--only=snippets/a.php' ), $root ) );
		$this->assertStringContainsString( 'snippet-app.json:/bundles/2/output: está dentro de la salida de /bundles/1/output, y no son dos ficheros', self::with_outputs( $root, array( 'snippets/a.php', 'snippets/d', 'snippets/d/x.php' ) ) );
		$this->assertStringContainsString( 'snippet-app.json:/bundles/2/output: contiene la salida de /bundles/1/output, y no son dos ficheros', self::with_outputs( $root, array( 'snippets/a.php', 'snippets/d/x.php', 'snippets/d' ) ) );
		$this->assertStringNotContainsString( 'que no es el de los bundles', self::with_outputs( $root, array( 'assets2/a.php' ) ), 'a name that only starts like a directory is not in it' );
	}

	/**
	 * R-2.5.4, R-4.6.2: the images of an html bundle that is not the first
	 * one protect their directory from every output.
	 */
	public function test_images_protect_their_directory(): void {
		$root     = self::eje();
		$manifest = (string) file_get_contents( $root . '/snippet-app.json' );
		$manifest = str_replace( '"images": "assets/help/img"', '"images": "docs/img"', $manifest );
		file_put_contents( $root . '/snippet-app.json', str_replace( '"output": "snippets/eje-app.php"', '"output": "docs/img/x.php"', $manifest ) );
		$this->assertStringContainsString( "snippet-app.json:/bundles/0/output: está dentro de un directorio del proyecto que no es el de los bundles\n", self::packer_says( $root ) );
		$this->assertSame( array( 1, '', "snippet-app.json:/bundles/0/output: está dentro de un directorio del proyecto que no es el de los bundles\n" ), self::cli( array( 'bundle', '--only=docs/img/x.php' ), $root ) );
	}

	/**
	 * R-2.5.4: a changelog outside the project is a diagnostic at its first
	 * line, and the bundle has no version.
	 */
	public function test_changelog_outside(): void {
		$root     = self::eje();
		$manifest = (string) file_get_contents( $root . '/snippet-app.json' );
		file_put_contents( $root . '/snippet-app.json', str_replace( '"changelog": "CHANGELOG.md"', '"changelog": "../CHANGELOG.md"', $manifest ) );
		$this->assertStringContainsString( "../CHANGELOG.md:1: sale del proyecto, o no es una ruta relativa\n", self::packer_says( $root ) );
	}

	/**
	 * R-4.2.6: every asset of a folder is read, past a file of another type
	 * and past one that cannot be: each one that leaves is named.
	 */
	public function test_assets_past_other_files(): void {
		$root = self::eje();
		file_put_contents( $root . '/assets/css/0-notas.txt', 'no es css' );
		$outside = TempDir::project(
			array(
				'a.css' => 'a',
				'b.css' => 'b',
			)
		);
		symlink( $outside . '/a.css', $root . '/assets/css/1-a.css' );
		symlink( $outside . '/b.css', $root . '/assets/css/1-b.css' );
		$says = self::packer_says( $root );
		$this->assertStringContainsString( "assets/css/1-a.css:1: sale de assets/css con un enlace\nassets/css/1-b.css:1: sale de assets/css con un enlace\n", $says );
	}

	/**
	 * R-4.6.2: images next to the page, at the project root, protect no
	 * output: the root holds every output.
	 */
	public function test_images_at_the_root_protect_nothing(): void {
		$root     = self::eje();
		$manifest = (string) file_get_contents( $root . '/snippet-app.json' );
		file_put_contents( $root . '/snippet-app.json', str_replace( '"images": "assets/help/img"', '"images": "."', $manifest ) );
		$this->assertStringNotContainsString( 'que no es el de los bundles', self::packer_says( $root ) );
	}

	/**
	 * R-2.5.4: a bundle that fails leaves no directory that staging made.
	 */
	public function test_a_failed_bundle_leaves_no_new_directory(): void {
		$root = self::eje();
		$pack = static fn (): array => array( array( 'nuevo/dir/x.php' => "<?php\nfunction (\n" ), array() );
		$this->assertSame( 1, self::cli( array( 'bundle' ), $root, pack: $pack )[0] );
		$this->assertFileDoesNotExist( $root . '/nuevo' );
	}

	/**
	 * R-4.5.1: a bundle that does not pass `php -l` is a diagnostic at its
	 * line, and no bundle is written.
	 */
	public function test_lint(): void {
		$root = self::eje();
		file_put_contents( $root . '/src/Eje/Broken.php', "<?php\nnamespace Eje;\n\nfunction eje_broken(): void {\n\tbreak;\n}\n" );
		file_put_contents( $root . '/src/Eje/load-order.php', "<?php\nreturn array( 'Meta/Types.php', 'Helpers.php', 'Shape.php', 'PublicFront/Assets.php', 'App.php', 'Broken.php' );\n" );
		file_put_contents( $root . '/snippets/eje-app.php', 'viejo' );
		$this->assertSame( '', self::packer_says( $root ) );
		$before   = self::files( $root );
		$manifest = (array) json_decode( (string) file_get_contents( $root . '/snippet-app.json' ), true );
		$line     = (int) array_key_first( (array) preg_grep( '/^\s*break;$/', explode( "\n", Packer::pack( $root, $manifest )[0]['snippets/eje-app.php'] ) ) ) + 1;
		$this->assertGreaterThan( 100, $line );
		$this->assertSame(
			array( 1, '', "snippets/eje-app.php:{$line}: no pasa php -l: 'break' not in the 'loop' or 'switch' context\n" ),
			self::cli( array( 'bundle' ), $root )
		);
		$this->assertSame( $before, self::files( $root ) );
	}

	/**
	 * R-2.5.4: a folder that cannot be written is a diagnostic for each bundle,
	 * and the files that were there are left as they were.
	 */
	public function test_unwritable(): void {
		$root = self::eje();
		file_put_contents( $root . '/snippets/eje-app.php', 'viejo' );
		$before = self::files( $root );
		chmod( $root . '/snippets', 0555 );
		try {
			$this->assertSame( array( 1, '', "snippets/eje-app.php:1: no se pudo escribir\nsnippets/eje-ayuda.php:1: no se pudo escribir\n" ), self::cli( array( 'bundle' ), $root ) );
			$this->assertSame( $before, self::files( $root ) );
		} finally {
			chmod( $root . '/snippets', 0755 );
		}
	}

	/**
	 * R-2.5.2, R-4.5.4: a bundle that breaks a postcondition is a bug of the
	 * kit, and exits with 3 without writing.
	 */
	public function test_internal_error(): void {
		$root   = self::eje();
		$before = self::files( $root );
		foreach ( array( array( 'bundle' ), array( 'bundle', '--check' ), array( 'check' ) ) as $args ) {
			$this->assertSame(
				array( 3, '', "snippet-app: error interno del kit: snippets/eje-app.php: nombra código de desarrollo del kit (R-2.3.2)\n" ),
				self::cli( $args, $root, false, self::broken( ... ) )
			);
		}
		$this->assertSame( $before, self::files( $root ) );
	}

	/**
	 * R-7.2, R-11.3: `skills:sync` copies the kit's skills, or says why it
	 * did not, and `skills:check` checks them, as `check` does, with its
	 * other problems, sorted.
	 */
	public function test_skills(): void {
		$kit   = TempDir::project( array( 'uno/SKILL.md' => "uno\n" ) );
		$root  = self::eje();
		$stale = static fn ( string $folder ): string => "{$folder}/uno/SKILL.md:1: no coincide con la skill uno del kit; ejecute snippet-app skills:sync\n";
		$this->assertSame( array( 1, '', $stale( '.agents/skills' ) . $stale( '.claude/skills' ) ), self::cli( array( 'skills:check' ), $root, false, null, $kit ) );
		$this->assertSame( array( 0, "Skills del kit copiadas en .agents/skills/ y .claude/skills/.\n", '' ), self::cli( array( 'skills:sync' ), $root, false, null, $kit ) );
		$this->assertSame( array( 0, "Skills: las del kit están al día y las dos carpetas coinciden.\n", '' ), self::cli( array( 'skills:check' ), $root, false, null, $kit ) );
		$this->assertSame( array( 0, self::ALL_WELL, '' ), self::cli( array( 'check' ), $root, false, null, $kit ) );
		file_put_contents( $root . '/.claude/skills/uno/SKILL.md', "otra\n" );
		file_put_contents( $root . '/.wp-env.json', '{"mappings":{"wp-content/eje-dev":"./"},"port":9999}' );
		$this->assertSame( array( 1, '', $stale( '.claude/skills' ) . ".wp-env.json:/port: debe ser 8888, como wp_env.port en snippet-app.json\n" ), self::cli( array( 'check' ), $root, false, null, $kit ) );
		unlink( $root . '/snippet-app.json' );
		$this->assertSame( array( 1, '', $stale( '.claude/skills' ) . "snippet-app.json:1: no existe: cada aplicativo describe su proyecto en este fichero, en su raíz\n" ), self::cli( array( 'check' ), $root, false, null, $kit ) );
		$broken = self::eje();
		TempDir::write( $broken . '/.claude/skills', "un fichero\n" );
		$this->assertSame( array( 1, '', ".claude/skills/uno:1: no se pudo escribir\n" ), self::cli( array( 'skills:sync' ), $broken, false, null, $kit ) );
	}

	/**
	 * R-7.2, R-3.7: `check` says all is well, or every problem of the
	 * bundles and of .wp-env.json at once, sorted, and writes nothing.
	 */
	public function test_check(): void {
		$root = self::eje();
		$this->assertSame( array( 0, self::ALL_WELL, '' ), self::cli( array( 'check' ), $root ) );
		$app = (string) file_get_contents( $root . '/snippets/eje-app.php' );
		file_put_contents( $root . '/snippets/eje-app.php', implode( "\n", array_slice( explode( "\n", $app ), 0, 10 ) ) . "\n" );
		file_put_contents( $root . '/.wp-env.json', '{"mappings":{"wp-content/eje-dev":"./"},"port":9999}' );
		$before = self::files( $root );
		$this->assertSame(
			array( 1, '', ".wp-env.json:/port: debe ser 8888, como wp_env.port en snippet-app.json\nsnippets/eje-app.php:11" . self::STALE . "\n" ),
			self::cli( array( 'check' ), $root )
		);
		$this->assertSame( $before, self::files( $root ) );
		unlink( $root . '/.wp-env.json' );
		$mount = ".wp-env.json:/mappings/wp-content~1eje-dev: debe ser \"./\", como wp_env.mount en snippet-app.json\n";
		$this->assertSame( array( 1, '', $mount . 'snippets/eje-app.php:11' . self::STALE . "\n" ), self::cli( array( 'check' ), $root ) );
		file_put_contents( $root . '/src/Eje/Helpers.php', "<?php\nnamespace Eje;\n\$x = ;\n" );
		// The expected bundle problem is written here, not computed with the
		// packer the subcommand runs: the parser's wording is PHP's.
		[ $code, $out, $err ] = self::cli( array( 'check' ), $root );
		$this->assertSame( array( 1, '' ), array( $code, $out ) );
		$this->assertStringStartsWith( $mount, $err );
		$this->assertStringContainsString( 'src/Eje/Helpers.php:3: no es PHP válido: ', $err );
	}

	/**
	 * A project whose snippets are those of the example app, and whose check
	 * asks for a post type.
	 *
	 * @return string Its root.
	 */
	private static function synced(): string {
		$root     = self::eje();
		$manifest = (array) json_decode( (string) file_get_contents( $root . '/snippet-app.json' ), true );
		file_put_contents( $root . '/snippet-app.json', (string) json_encode( array( 'check' => array( 'post_types' => array( 'eje_item' ) ) ) + $manifest ) );
		return $root;
	}

	/**
	 * R-7.2: inside WordPress, `sync-snippets` syncs and says how each
	 * snippet went, without checking, and exits with 1 if one failed.
	 */
	public function test_sync(): void {
		$root  = self::synced();
		$cases = array(
			'all well'   => array( new FakePlugin(), 0, "- eje-app.php → «EJE — Aplicativo de ejemplo» (ID 7): creado, activo\n- eje-ayuda.php → «EJE — Ayuda» (ID 7): creado, activo\nResumen: 2 creado(s), 0 actualizado(s), 0 sin cambios, 0 error(es).\n" ),
			'sync fails' => array( new FakePlugin( save_id: 0 ), 1, "- eje-app.php: ERROR — No se pudo guardar el snippet en la base de datos.\n- eje-ayuda.php: ERROR — No se pudo guardar el snippet en la base de datos.\nResumen: 0 creado(s), 0 actualizado(s), 0 sin cambios, 2 error(es).\n" ),
		);
		foreach ( $cases as $case => [ $plugin, $code, $out ] ) {
			$GLOBALS['snippet_app_kit_plugin'] = $plugin;
			$this->assertSame( array( $code, $out, '' ), self::cli( array( 'sync-snippets' ), $root, true ), $case );
			$this->assertContains( 'save(new)', $plugin->calls, $case );
			$this->assertSame( array(), preg_grep( '/^(registered|verdicts)\(/', $plugin->calls ), $case );
		}
		unset( $GLOBALS['snippet_app_kit_plugin'] );
	}

	/**
	 * R-6.9, R-7.2: inside WordPress, `check-snippets` checks what the
	 * manifest asks and each snippet of the app, without saving, and exits
	 * with 1 if anything fails.
	 */
	public function test_check_snippets(): void {
		$root  = self::synced();
		$cases = array(
			'all well'       => array( new FakePlugin( registered: array( 'post_types:eje_item' ), verdicts: array( array( 'EJE — Ayuda', '' ) ) ), 0, "✓ Primera pasada: tipo de contenido eje_item\n✓ EJE — Ayuda\n" ),
			'not registered' => array( new FakePlugin( verdicts: array( array( 'EJE — Ayuda', '' ) ) ), 1, "✗ Primera pasada: tipo de contenido eje_item\n✓ EJE — Ayuda\nFallan 1 comprobación(es) de las de arriba.\n" ),
		);
		foreach ( $cases as $case => [ $plugin, $code, $out ] ) {
			$GLOBALS['snippet_app_kit_plugin'] = $plugin;
			$this->assertSame( array( $code, $out, '' ), self::cli( array( 'check-snippets' ), $root, true ), $case );
			$this->assertSame( array( 'registered(post_types:eje_item)', 'verdicts(EJE)' ), $plugin->calls, $case );
		}
		unset( $GLOBALS['snippet_app_kit_plugin'] );
	}

	/**
	 * R-7.4, R-2.5.1: main() takes the arguments from `$args` inside
	 * WordPress and from `$argv` outside, runs on the current directory and
	 * prints STDOUT and STDERR apart; `init` asks Composer for the kit.
	 */
	public function test_main(): void {
		$saved  = array( $GLOBALS['args'] ?? null, $GLOBALS['argv'] ?? null, (string) getcwd() );
		$stderr = TempDir::create() . '/stderr';
		$cases  = array(
			'inside WordPress'  => array( array( 'args' => array( 'sync-snippets' ) ), 1, "snippet-app.json:1: no existe: cada aplicativo describe su proyecto en este fichero, en su raíz\n" ),
			'outside WordPress' => array( array( 'argv' => array( 'snippet-app', 'sync-snippets' ) ), 2, "snippet-app: sync-snippets corre dentro de WordPress; ejecútelo con wp eval-file vendor/bin/snippet-app sync-snippets.\n" ),
			'without $argv'     => array( array(), 2, "snippet-app: falta el subcomando.\n\n" . Application::USAGE ),
			'help'              => array( array( 'argv' => array( 'snippet-app', 'help' ) ), 0, '' ),
			'init'              => array( array( 'argv' => array( 'snippet-app', 'init', '--name=A', '--slug=a', '--prefix=A', '--namespace=A' ) ), 1, "snippet-app.json:/prefix: debe ser una cadena que cumpla ^[a-z]{2,5}\$\n" ),
		);
		$this->expectOutputString( Application::USAGE );
		try {
			chdir( TempDir::create() );
			foreach ( $cases as $case => [ $globals, $code, $err ] ) {
				unset( $GLOBALS['args'], $GLOBALS['argv'] );
				foreach ( $globals as $name => $value ) {
					$GLOBALS[ $name ] = $value; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- What WP-CLI and PHP set.
				}
				$this->assertSame( $code, Application::main( $stderr ), $case );
				$this->assertSame( $err, file_get_contents( $stderr ), $case );
			}
		} finally {
			unset( $GLOBALS['args'], $GLOBALS['argv'] );
			$globals = array(
				'args' => $saved[0],
				'argv' => $saved[1],
			);
			foreach ( array_filter( $globals, static fn ( mixed $value ): bool => null !== $value ) as $name => $value ) {
				$GLOBALS[ $name ] = $value; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Put back as they were.
			}
			chdir( $saved[2] );
		}
	}
}
