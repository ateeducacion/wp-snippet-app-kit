<?php
/**
 * Tests of bin/snippet-app as a process.
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Tests\Cli;

use PHPUnit\Framework\TestCase;
use SnippetAppKit\Cli\Application;
use SnippetAppKit\Cli\Init;
use SnippetAppKit\Cli\Lock;
use SnippetAppKit\Tests\Support\Process;
use SnippetAppKit\Tests\Support\TempDir;

/**
 * The CLI as a process in a temporary directory: exit code, STDOUT, STDERR
 * and the files it leaves (R-7.6).
 */
final class CliProcessTest extends TestCase {

	/**
	 * The CLI.
	 */
	private const BIN = __DIR__ . '/../../bin/snippet-app';

	/**
	 * The example app, whose versioned bundles are the ones it generates.
	 */
	private const EJE = __DIR__ . '/../fixtures/apps/eje';

	/**
	 * Runs the CLI in a directory.
	 *
	 * @param string $cwd     The directory.
	 * @param string ...$args The arguments.
	 * @return array{int, string, string} Exit code, STDOUT and STDERR.
	 */
	private static function cli( string $cwd, string ...$args ): array {
		$run = Process::run( array( PHP_BINARY, (string) realpath( self::BIN ), ...array_values( $args ) ), $cwd );
		return array( $run['code'], $run['stdout'], $run['stderr'] );
	}

	/**
	 * Every file of a tree, with its contents.
	 *
	 * @param string $root The tree.
	 * @return array<string, string> Contents by relative path, sorted.
	 */
	private static function files( string $root ): array {
		$files = array();
		foreach ( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root, \FilesystemIterator::SKIP_DOTS ) ) as $item ) {
			if ( $item instanceof \SplFileInfo ) {
				$files[ substr( $item->getPathname(), strlen( $root ) + 1 ) ] = (string) file_get_contents( $item->getPathname() );
			}
		}
		ksort( $files );
		return $files;
	}

	/**
	 * R-7.3, R-2.5.2: `help` exits with 0; a wrong use, with 2, the problem and
	 * the usage on STDERR.
	 */
	public function test_usage(): void {
		$cwd = TempDir::create();
		$this->assertSame( array( 0, Application::USAGE, '' ), self::cli( $cwd, 'help' ) );
		$this->assertSame( array( 2, '', "snippet-app: falta el subcomando.\n\n" . Application::USAGE ), self::cli( $cwd ) );
		$this->assertSame( array( 2, '', "snippet-app: no se entiende «bundle --chek».\n\n" . Application::USAGE ), self::cli( $cwd, 'bundle', '--chek' ) );
		$this->assertSame( array(), self::files( $cwd ) );
	}

	/**
	 * R-7.4: outside WordPress, `sync-snippets` and `check-snippets` exit
	 * with 2 and say how to run them.
	 */
	public function test_outside_wordpress(): void {
		foreach ( array( 'sync-snippets', 'check-snippets' ) as $command ) {
			$this->assertSame(
				array( 2, '', "snippet-app: {$command} corre dentro de WordPress; ejecútelo con wp eval-file vendor/bin/snippet-app {$command}.\n" ),
				self::cli( (string) realpath( self::EJE ), $command )
			);
		}
	}

	/**
	 * R-2.5.2: a lock that cannot be opened is an operational failure (1) with
	 * an actionable message, not an internal error, and nothing is written. A
	 * directory where the lock file goes fails for every user, root included.
	 */
	public function test_a_lock_that_cannot_be_opened(): void {
		$root = TempDir::copy( (string) realpath( self::EJE ) );
		$path = Lock::path( $root );
		mkdir( $path );
		try {
			$before               = self::files( $root );
			[ $code, $out, $err ] = self::cli( $root, 'bundle' );
			$this->assertSame( array( 1, '' ), array( $code, $out ) );
			$this->assertStringContainsString( 'no se puede abrir el bloqueo ' . $path, $err );
			$this->assertStringNotContainsString( 'error interno', $err );
			$this->assertSame( $before, self::files( $root ) );
		} finally {
			rmdir( $path );
		}
	}

	/**
	 * R-2.5.1, R-2.5.2, R-2.5.4: an invalid manifest exits with 1, its
	 * problems on STDERR as `ruta:puntero: mensaje`, and writes nothing.
	 */
	public function test_invalid_manifest(): void {
		$root = TempDir::copy( (string) realpath( self::EJE ) );
		file_put_contents( $root . '/snippet-app.json', str_replace( '"priority": 15', '"priority": 0', (string) file_get_contents( $root . '/snippet-app.json' ) ) );
		unlink( $root . '/snippets/eje-app.php' );
		$before               = self::files( $root );
		[ $code, $out, $err ] = self::cli( $root, 'bundle' );
		$this->assertSame( array( 1, '' ), array( $code, $out ) );
		$this->assertMatchesRegularExpression( '#^snippet-app\.json:/bundles/0/header/priority: .+\n$#', $err );
		$this->assertSame( $before, self::files( $root ) );
	}

	/**
	 * R-4.5.3, R-4.5.2, R-2.5.4: `bundle` writes the bundles, without temporary
	 * files, and `bundle --check` then finds them up to date; a stale one
	 * exits with 1, is named on STDERR and is left as it was.
	 */
	public function test_bundle(): void {
		$root = TempDir::copy( (string) realpath( self::EJE ) );
		unlink( $root . '/snippets/eje-app.php' );
		$this->assertSame( array( 0, "Bundle generado: snippets/eje-app.php\nBundle generado: snippets/eje-ayuda.php\n", '' ), self::cli( $root, 'bundle' ) );
		$this->assertSame( self::files( (string) realpath( self::EJE ) ), self::files( $root ) );
		$this->assertSame( array( 0, "Los bundles están al día.\n", '' ), self::cli( $root, 'bundle', '--check' ) );
		file_put_contents( $root . '/snippets/eje-ayuda.php', "<?php\n" );
		$before = self::files( $root );
		$this->assertSame(
			array( 1, '', "snippets/eje-ayuda.php:2: no es el bundle que generan las fuentes; ejecute snippet-app bundle\n" ),
			self::cli( $root, 'bundle', '--check' )
		);
		$this->assertSame( $before, self::files( $root ) );
	}

	/**
	 * R-4.5.5: build the app before the help screenshots exist.
	 */
	public function test_only(): void {
		$root = TempDir::copy( (string) realpath( self::EJE ) );
		$only = '--only=snippets/eje-app.php';
		unlink( $root . '/assets/help/img/portada.png' );
		file_put_contents( $root . '/snippets/eje-ayuda.php', 'old help' );
		$expected = self::files( $root );
		unlink( $root . '/snippets/eje-app.php' );
		$this->assertSame( 1, self::cli( $root, 'bundle' )[0] );
		$this->assertFileDoesNotExist( $root . '/snippets/eje-app.php' );
		$this->assertSame( array( 0, "Bundle generado: snippets/eje-app.php\n", '' ), self::cli( $root, 'bundle', $only ) );
		$this->assertSame( array( 0, "Los bundles están al día.\n", '' ), self::cli( $root, 'bundle', '--check', $only ) );
		$this->assertSame( $expected, self::files( $root ) );
	}

	/**
	 * R-4.5.1, R-2.5.4: a bundle that does not pass `php -l` exits with 1,
	 * names its line, and nothing is written.
	 */
	public function test_lint(): void {
		$root = TempDir::copy( (string) realpath( self::EJE ) );
		file_put_contents( $root . '/src/Eje/Broken.php', "<?php\nnamespace Eje;\n\nfunction eje_broken(): void {\n\tbreak;\n}\n" );
		file_put_contents( $root . '/src/Eje/load-order.php', "<?php\nreturn array( 'Meta/Types.php', 'Helpers.php', 'Shape.php', 'PublicFront/Assets.php', 'App.php', 'Broken.php' );\n" );
		$before               = self::files( $root );
		[ $code, $out, $err ] = self::cli( $root, 'bundle' );
		$this->assertSame( array( 1, '' ), array( $code, $out ) );
		$this->assertMatchesRegularExpression( "#^snippets/eje-app\\.php:\\d+: no pasa php -l: 'break' not in the 'loop' or 'switch' context\n$#", $err );
		$this->assertSame( array( $code, $out, $err ), self::cli( $root, 'bundle', '--only=snippets/eje-app.php' ) );
		$this->assertSame( $before, self::files( $root ) );
	}

	/**
	 * R-2.5.4: `skills:sync` writes nothing if it cannot write every skill.
	 */
	public function test_skills_sync(): void {
		$root = TempDir::copy( (string) realpath( self::EJE ) );
		TempDir::write( $root . '/.agents/skills/blueprint/SKILL.md', "vieja\n" );
		TempDir::write( $root . '/.claude/skills', "un fichero\n" );
		$before               = self::files( $root );
		[ $code, $out, $err ] = self::cli( $root, 'skills:sync' );
		$this->assertSame( array( 1, '' ), array( $code, $out ) );
		$this->assertStringStartsWith( ".claude/skills/blueprint:1: no se pudo escribir\n", $err );
		$this->assertSame( $before, self::files( $root ) );
	}

	/**
	 * R-3.7, R-2.5.2, R-7.2: `check` exits with 0 when all is well, the kit's
	 * skills too, and with 1 and the key of .wp-env.json to change when it
	 * is not.
	 */
	public function test_check(): void {
		$root = TempDir::copy( (string) realpath( self::EJE ) );
		file_put_contents( $root . '/.wp-env.json', '{"mappings":{"wp-content/eje-dev":"./"}}' );
		$this->assertSame( array( 0, "Skills del kit copiadas en .agents/skills/ y .claude/skills/.\n", '' ), self::cli( $root, 'skills:sync' ) );
		$this->assertSame( array( 0, "Todo en orden: el manifiesto, los bundles, .wp-env.json y las skills.\n", '' ), self::cli( $root, 'check' ) );
		file_put_contents( $root . '/.wp-env.json', '{"mappings":{"wp-content/eje-dev":"./"},"testsPort":8890}' );
		$this->assertSame(
			array( 1, '', ".wp-env.json:/testsPort: debe ser 8889, como wp_env.tests_port en snippet-app.json\n" ),
			self::cli( $root, 'check' )
		);
	}

	/**
	 * R-7.5, R-10.4: `init` writes ci.yml with the kit's workflow by the tag
	 * of this version. With .wp-env.json and the
	 * skills, what `check` still asks is the app's own: its sources and its
	 * CHANGELOG.
	 */
	public function test_init(): void {
		$root           = TempDir::create();
		[ $code, $out ] = self::cli( $root, 'init', '--name=Mi aplicativo', '--slug=mi-aplicativo', '--prefix=mia', '--namespace=Mia' );
		$this->assertSame( array( 0, "Creado: snippet-app.json\n" ), array( $code, strstr( $out, 'Creado: Makefile', true ) ) );
		$this->assertStringContainsString( '/app-ci.yml@v' . Init::VERSION . "\n", (string) file_get_contents( $root . '/.github/workflows/ci.yml' ) );
		file_put_contents( $root . '/.wp-env.json', '{"mappings":{"wp-content/mia-dev":"./"}}' );
		$this->assertSame( 0, self::cli( $root, 'skills:sync' )[0] );
		$this->assertSame( array( 1, '', "CHANGELOG.md:1: no existe, y el bundle no tendría versión\nsrc/Mia/load-order.php:1: no existe\n" ), self::cli( $root, 'check' ) );
	}
}
