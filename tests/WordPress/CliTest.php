<?php
/**
 * Tests of the WordPress subcommands of the CLI against Code Snippets.
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\WordPress;

use PHPUnit\Framework\TestCase;
use SnippetAppKit\Build\Packer;
use SnippetAppKit\Cli\Application;
use SnippetAppKit\Cli\Skills;
use SnippetAppKit\Tests\Support\Process;
use SnippetAppKit\Tests\Support\TempDir;

/**
 * `sync-snippets` and `check-snippets` with the plugin that wp-env
 * installed: under `wp eval-file`, each in its own request, and in the
 * request of this test, which shows why they are two (R-6.9, R-7.4).
 */
final class CliTest extends TestCase {

	/**
	 * The kit.
	 */
	private const KIT = __DIR__ . '/../..';

	/**
	 * Starts without snippets of the test, even if a run was cut short.
	 */
	protected function setUp(): void {
		self::clean();
	}

	/**
	 * Leaves no snippet of the test behind.
	 */
	protected function tearDown(): void {
		self::clean();
	}

	/**
	 * Deletes the snippets of the test, also those that `wp eval-file` saved
	 * in another process, which the object cache of this one does not know.
	 */
	private static function clean(): void {
		wp_cache_flush();
		foreach ( \Code_Snippets\get_snippets() as $snippet ) {
			if ( str_starts_with( $snippet->name, 'KIT ' ) ) {
				\Code_Snippets\delete_snippet( $snippet->id );
			}
		}
	}

	/**
	 * An app whose snippet defines a function and registers a shortcode.
	 * The manifest asks for both in a separate request.
	 *
	 * @return string Its root.
	 */
	private static function project(): string {
		$manifest = (array) json_decode( (string) file_get_contents( self::KIT . '/tests/fixtures/apps/eje/snippet-app.json' ), true );
		$snippets = array(
			'dir' => 'snippets',
			'tag' => 'kit-cli',
		);
		return TempDir::project(
			array(
				'snippet-app.json'     => (string) json_encode(
					array(
						'prefix'   => 'kit',
						'snippets' => $snippets,
						'check'    => array(
							'functions'  => array( 'kit_cli_loaded' ),
							'shortcodes' => array( 'kit_cli_page' ),
						),
					) + $manifest
				),
				'snippets/kit-cli.php' => "<?php\n/**\n * Snippet Name: KIT CLI\n * Description: Una función.\n * Scope: global\n * Priority: 10\n */\n\nif ( ! function_exists( 'kit_cli_loaded' ) ) {\n\tfunction kit_cli_loaded(): bool {\n\t\treturn true;\n\t}\n}\nadd_shortcode( 'kit_cli_page', 'kit_cli_loaded' );\n",
			)
		);
	}

	/**
	 * Runs a subcommand as R-7.4 says, in the project.
	 *
	 * @param string $root    The project.
	 * @param string $command The subcommand.
	 * @return array{int, string, string} Exit code, STDOUT and STDERR.
	 */
	private static function eval_file( string $root, string $command ): array {
		$run = Process::run( array( 'wp', '--allow-root', '--path=' . ABSPATH, 'eval-file', (string) realpath( self::KIT . '/bin/snippet-app' ), $command ), $root );
		return array( $run['code'], $run['stdout'], $run['stderr'] );
	}

	/**
	 * R-7.4, R-6.9: `sync-snippets` saves the snippet, and `check-snippets`,
	 * in a new request, finds what it defines and that it survives being
	 * saved again.
	 */
	public function test_eval_file(): void {
		$root           = self::project();
		[ $code, $out ] = self::eval_file( $root, 'sync-snippets' );
		$this->assertSame( 0, $code, $out );
		$this->assertMatchesRegularExpression( '/^- kit-cli\.php → «KIT CLI» \(ID \d+\): creado, activo\nResumen: 1 creado\(s\), 0 actualizado\(s\), 0 sin cambios, 0 error\(es\)\.\n$/', $out );
		$this->assertSame( array( 0, "✓ Primera pasada: función kit_cli_loaded\n✓ Primera pasada: shortcode kit_cli_page\n✓ KIT CLI\n", '' ), self::eval_file( $root, 'check-snippets' ) );
	}

	/**
	 * R-6.9: in the request that synced, the snippet has not run, so the
	 * first pass fails there; LOADER gives the CLI Code Snippets.
	 */
	public function test_same_request(): void {
		$root = self::project();
		$run  = static fn ( string $command ): array => Application::run( array( $command ), true, $root, Application::LOADER, Packer::pack( ... ), Skills::KIT );
		$this->assertFalse( function_exists( 'kit_cli_loaded' ) );
		$this->assertSame( 0, $run( 'sync-snippets' )[0] );
		$this->assertSame( array( 1, "✗ Primera pasada: función kit_cli_loaded\n✗ Primera pasada: shortcode kit_cli_page\n✓ KIT CLI\nFallan 2 comprobación(es) de las de arriba.\n", '' ), $run( 'check-snippets' ) );
		$this->assertMatchesRegularExpression( '/^- kit-cli\.php → «KIT CLI» \(ID \d+\): sin cambios, activo\n/', $run( 'sync-snippets' )[1] );
	}
}
