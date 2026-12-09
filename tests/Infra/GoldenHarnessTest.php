<?php
/**
 * Tests the golden comparison and the script that refreshes its fixtures.
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Infra;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SnippetAppKit\Tests\Support\Golden;
use SnippetAppKit\Tests\Support\Process;
use SnippetAppKit\Tests\Support\TempDir;

/**
 * R-4.7.1, R-4.7.2, R-13.4.1.
 */
final class GoldenHarnessTest extends TestCase {

	private const EJE = __DIR__ . '/../fixtures/apps/eje';

	private const APP = 'snippets/eje-app.php';

	/**
	 * Copies the example app, whose versioned bundles are the kit's.
	 *
	 * @return string The copy.
	 */
	private static function eje(): string {
		$root  = (string) realpath( self::EJE );
		$paths = array_keys( iterator_to_array( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root, \FilesystemIterator::SKIP_DOTS ) ) ) );
		$files = array_map( static fn ( string $path ): string => (string) file_get_contents( $path ), $paths );
		return TempDir::project( array_combine( array_map( static fn ( string $path ): string => substr( $path, strlen( $root ) + 1 ), $paths ), $files ) );
	}

	/**
	 * Changes a file of a directory.
	 *
	 * @param string $path File.
	 * @param string $from Text that occurs in it.
	 * @param string $to   Replacement.
	 */
	private static function edit( string $path, string $from, string $to ): void {
		file_put_contents( $path, str_replace( $from, $to, (string) file_get_contents( $path ) ) );
	}

	/**
	 * R-13.4.1: the comparison passes on equal bundles and fails on an
	 * altered one, at the line where it differs.
	 */
	public function test_altered_bundle(): void {
		$dir = self::eje();
		$this->assertSame( array(), Golden::problems( $dir ) );
		self::edit( $dir . '/' . self::APP, 'Priority: 15', 'Priority: 16' );
		$this->assertSame( array( self::APP . ': diferencia sin declarar en la línea 6' ), Golden::problems( $dir ) );
	}

	/**
	 * R-4.7.1: a declared block of its class explains the difference; one
	 * that is not there, one of another class, one of a bundle that does not
	 * exist and a diagnostic that differs, or comes fewer times, fail.
	 */
	public function test_declared_blocks(): void {
		$dir = self::eje();
		self::edit( $dir . '/' . self::APP, "Priority: 15\n", "Priority: 15 \n" );
		$declared = "--- x\n+++ " . self::APP . "\n@@ -6 +6 @@ D-03\n- * Priority: 15 \n+ * Priority: 15\n";
		file_put_contents( $dir . '/expected.diff', $declared );
		$this->assertSame( array(), Golden::problems( $dir ) );

		// The headers of `diff -U0` and of `git diff` name the same bundle.
		file_put_contents( $dir . '/expected.diff', str_replace( '+++ ' . self::APP, '+++ b/' . self::APP . "\t2026-12-09 10:00:00", $declared ) );
		$this->assertSame( array(), Golden::problems( $dir ) );

		file_put_contents( $dir . '/expected.diff', str_replace( 'D-03', 'D-04', $declared ) );
		$this->assertSame( array( self::APP . ': @@ -6 +6 @@ D-04: el bloque no es de la clase que declara' ), Golden::problems( $dir ) );

		file_put_contents( $dir . '/expected.diff', str_replace( '@@ -6 +6 @@', '@@ -7 +7 @@', $declared ) . "+++ snippets/otro.php\n" );
		file_put_contents( $dir . '/expected-diagnostics.txt', "src/Eje/App.php:1: nada\n" );
		$this->assertSame(
			array(
				'diagnóstico esperado que no sale: src/Eje/App.php:1: nada',
				'expected.diff habla de snippets/otro.php, que no es un bundle del manifiesto',
				self::APP . ': @@ -7 +7 @@ D-03: el bloque declarado ya no está en el bundle versionado',
			),
			Golden::problems( $dir )
		);

		self::edit( $dir . '/src/Eje/App.php', 'final class App {', "final class App {\n\tconst X = \"{\$x}\";" );
		file_put_contents( $dir . '/expected.diff', $declared );
		$unexpected = explode( "\n", implode( "\n", Golden::problems( $dir ) ) )[0];
		$this->assertStringStartsWith( 'diagnóstico que no se espera: src/Eje/App.php:', $unexpected );

		$line = substr( $unexpected, strlen( 'diagnóstico que no se espera: ' ) );
		file_put_contents( $dir . '/expected-diagnostics.txt', $line . "\n" . $line . "\n" );
		$this->assertContains( 'diagnóstico esperado que no sale: ' . $line, Golden::problems( $dir ) );
		$this->assertNotContains( 'diagnóstico que no se espera: ' . $line, Golden::problems( $dir ) );
	}

	/**
	 * A lone `}` is a guard line only if a D-01 block on the same side opens
	 * the guard it closes.
	 */
	public function test_unpaired_guards(): void {
		$blocks = Golden::blocks( "+++ x.php\n@@ -2 +1,0 @@ D-01\n-}\n@@ -4 +3,2 @@ D-01\n-\n+if ( ! function_exists( 'f' ) ) {\n+}\n" )['x.php'];
		$this->assertSame(
			array( 'x.php: los bloques D-01 quitan 0 guardas y 1 llaves que las cierran' ),
			Golden::compare( 'x.php', "a\n}\nb\n\nc", "a\nb\nif ( ! function_exists( 'f' ) ) {\n}\nc", $blocks )
		);
	}

	/**
	 * Blocks that come one after another apply in order; one that goes back
	 * fails, and so does an undeclared change after the last block.
	 */
	public function test_order(): void {
		$dir = self::eje();
		self::edit( $dir . '/' . self::APP, "Priority: 15\n", "Priority: 15 \n\n" );
		$declared = '+++ ' . self::APP . "\n@@ -6 +6 @@ D-03\n- * Priority: 15 \n+ * Priority: 15\n@@ -7 +6,0 @@ D-04\n-\n";
		file_put_contents( $dir . '/expected.diff', $declared );
		$this->assertSame( array(), Golden::problems( $dir ) );

		file_put_contents( $dir . '/expected.diff', $declared . "@@ -6 +6 @@ D-03\n- * Priority: 15 \n+ * Priority: 15\n" );
		$this->assertSame( array( self::APP . ': @@ -6 +6 @@ D-03: el bloque declarado ya no está en el bundle versionado' ), Golden::problems( $dir ) );

		file_put_contents( $dir . '/expected.diff', $declared );
		self::edit( $dir . '/' . self::APP, "defined( 'ABSPATH' ) || exit;", "defined( 'ABSPATH' ) or exit;" );
		$this->assertMatchesRegularExpression( '/^' . preg_quote( self::APP, '/' ) . ': diferencia sin declarar en la línea \d+$/', implode( "\n", Golden::problems( $dir ) ) );
	}

	/**
	 * What a block of each class may change.
	 *
	 * @return array<string, array{string, list<string>, list<string>, bool}> Class, removed, added, expected.
	 */
	public static function classes(): array {
		$guard = "if ( ! class_exists( 'Evt\\Meta\\Keys', false ) ) {";
		return array(
			'D-01 a class guard'         => array( 'D-01', array(), array( $guard ), true ),
			'D-01 a function guard'      => array( 'D-01', array(), array( "\tif ( ! function_exists( 'Ns\\f' ) ) {", '}', '' ), true ),
			'D-01 not code'              => array( 'D-01', array(), array( $guard, 'return;' ), false ),
			'D-03 before a line end'     => array( 'D-03', array( "\t\$a = 1; \t" ), array( "\t\$a = 1;" ), true ),
			'D-03 before ?>'             => array( 'D-03', array( '<?php echo 1; ?><?php echo 2; ?>' ), array( '<?php echo 1;?><?php echo 2; ?>' ), true ),
			'D-03 adds a space'          => array( 'D-03', array( "\t\$a = 1;" ), array( "\t\$a = 1; " ), false ),
			'D-03 changes the code'      => array( 'D-03', array( '$a = 1; ' ), array( '$a = 2;' ), false ),
			'D-03 a line more'           => array( 'D-03', array( '$a = 1; ' ), array( '$a = 1;', '' ), false ),
			'D-04 blank lines'           => array( 'D-04', array( '', "\t" ), array(), true ),
			'D-04 not blank'             => array( 'D-04', array( '' ), array( '}' ), false ),
			'an inventory class unknown' => array( 'G-01', array(), array( '' ), false ),
		);
	}

	/**
	 * R-4.7.1: the test checks that a block is of the class it declares.
	 *
	 * @param string       $kind     Class.
	 * @param list<string> $removed  Lines of the versioned bundle.
	 * @param list<string> $added    Lines of the kit's bundle.
	 * @param bool         $expected Whether the block is of that class.
	 */
	#[DataProvider( 'classes' )]
	public function test_belongs( string $kind, array $removed, array $added, bool $expected ): void {
		$this->assertSame( $expected, Golden::belongs( $kind, $removed, $added ) );
	}

	/**
	 * R-4.7.2: a copy that changes, goes missing or is not recorded fails.
	 */
	public function test_tampered(): void {
		$dir = TempDir::project(
			array(
				'snippet-app.json' => '{}',
				'src/A.php'        => 'a',
				'source.json'      => (string) json_encode( array( 'files' => array( 'src/A.php' => hash( 'sha256', 'a' ) ) ) ),
			)
		);
		$this->assertSame( array(), Golden::tampered( $dir ) );
		file_put_contents( $dir . '/src/A.php', 'b' );
		TempDir::write( $dir . '/src/B.php', 'b' );
		$this->assertSame( array( 'src/A.php no es la copia que registra source.json', 'src/B.php no está en source.json' ), Golden::tampered( $dir ) );
		unlink( $dir . '/src/A.php' );
		unlink( $dir . '/src/B.php' );
		$this->assertSame( array( 'src/A.php no es la copia que registra source.json' ), Golden::tampered( $dir ) );
		file_put_contents( $dir . '/source.json', '{}' );
		$this->assertSame( array( 'source.json no lista ningún fichero' ), Golden::tampered( $dir ) );
	}

	/**
	 * Builds a kit with the update script, an app in a git repository and an
	 * answer of GitHub for it.
	 *
	 * @param bool $hidden Whether GitHub says the repository is private.
	 * @return array{kit: string, repo: string, env: array<string, string>} Paths and environment of the script.
	 */
	private static function sandbox( bool $hidden ): array {
		$kit  = TempDir::create();
		$repo = self::eje();
		TempDir::write( $kit . '/fixtures/update-consumers.php', (string) file_get_contents( __DIR__ . '/../fixtures/update-consumers.php' ) );
		TempDir::write( $kit . '/fixtures/consumers/demo/snippet-app.json', (string) file_get_contents( self::EJE . '/snippet-app.json' ) );
		TempDir::write(
			$kit . '/api/repos/ateeducacion/wp-demo',
			(string) json_encode(
				array(
					'private'   => $hidden,
					'clone_url' => $repo,
				)
			)
		);
		$git = array( 'git', '-C', $repo, '-c', 'user.name=kit', '-c', 'user.email=kit@example.org' );
		Process::run( array( 'git', 'init', '--quiet', $repo ) );
		Process::run( array_merge( $git, array( 'add', '.' ) ) );
		Process::run( array_merge( $git, array( 'commit', '--quiet', '-m', 'one' ) ) );
		mkdir( $kit . '/tmp' );
		$env = array(
			'PATH'                   => (string) getenv( 'PATH' ),
			'HOME'                   => $kit,
			'TMPDIR'                 => $kit . '/tmp',
			'SNIPPET_APP_GITHUB_API' => 'file://' . $kit . '/api',
		);
		return array(
			'kit'  => $kit,
			'repo' => $repo,
			'env'  => $env,
		);
	}

	/**
	 * Runs the update script of a sandbox.
	 *
	 * @param array{kit: string, repo: string, env: array<string, string>} $box  Sandbox.
	 * @param list<string>                                                 $args Arguments.
	 * @return array{code: int, stdout: string, stderr: string} Its result.
	 */
	private static function update( array $box, array $args ): array {
		return Process::run( array_merge( array( PHP_BINARY, $box['kit'] . '/fixtures/update-consumers.php' ), $args ), null, $box['env'] );
	}

	/**
	 * The commit at the head of a repository.
	 *
	 * @param string $repo Repository.
	 * @return string Its id.
	 */
	private static function head( string $repo ): string {
		return trim( Process::run( array( 'git', '-C', $repo, 'rev-parse', 'HEAD' ) )['stdout'] );
	}

	/**
	 * R-4.7.2: the script copies what the manifest names at that commit,
	 * records each SHA-256 and drops what a later commit removed.
	 */
	public function test_update(): void {
		$box    = self::sandbox( false );
		$commit = self::head( $box['repo'] );
		$run    = self::update( $box, array( 'demo', $commit ) );
		$this->assertSame( 0, $run['code'], $run['stderr'] );
		$fixture = $box['kit'] . '/fixtures/consumers/demo';
		$source  = json_decode( (string) file_get_contents( $fixture . '/source.json' ), true );
		$this->assertIsArray( $source );
		$this->assertSame( 'https://github.com/ateeducacion/wp-demo', $source['repository'] );
		$this->assertSame( $commit, $source['commit'] );
		$files = $source['files'];
		$this->assertIsArray( $files );
		$this->assertSame( hash_file( 'sha256', self::EJE . '/src/Eje/App.php' ), $files['src/Eje/App.php'] );
		$this->assertArrayHasKey( 'assets/help/img/portada.png', $files );
		$this->assertArrayNotHasKey( 'snippet-app.json', $files );
		$this->assertSame( array(), Golden::tampered( $fixture ) );
		$this->assertSame( array(), Golden::problems( $fixture ) );

		// A later commit drops a unit and the js directory, which the packer
		// takes as empty.
		self::commit( $box['repo'], array( 'src/Eje/bootstrap.php', 'assets/js' ) );
		$this->assertSame( 0, self::update( $box, array( 'demo', self::head( $box['repo'] ) ) )['code'] );
		$this->assertFileDoesNotExist( $fixture . '/src/Eje/bootstrap.php' );
		$this->assertDirectoryDoesNotExist( $fixture . '/assets/js' );
		$this->assertSame( array(), Golden::tampered( $fixture ) );
		$this->assertSame( array(), (array) glob( $box['kit'] . '/tmp/*' ) );
	}

	/**
	 * A refresh that fails half way, here on a commit without the changelog,
	 * leaves the fixture as it was and removes its clone.
	 */
	public function test_update_fails_whole(): void {
		$box     = self::sandbox( false );
		$fixture = $box['kit'] . '/fixtures/consumers/demo';
		$first   = self::head( $box['repo'] );
		$this->assertSame( 0, self::update( $box, array( 'demo', $first ) )['code'] );
		self::commit( $box['repo'], array( 'CHANGELOG.md' ) );
		$run = self::update( $box, array( 'demo', self::head( $box['repo'] ) ) );
		$this->assertSame( 1, $run['code'] );
		$this->assertStringContainsString( 'CHANGELOG.md no existe en ateeducacion/wp-demo@', $run['stderr'] );
		$this->assertSame( array(), Golden::tampered( $fixture ) );
		$this->assertStringContainsString( $first, (string) file_get_contents( $fixture . '/source.json' ) );
		$this->assertSame( array(), (array) glob( $box['kit'] . '/tmp/*' ) );
	}

	/**
	 * Removes paths from a repository in a new commit.
	 *
	 * @param string       $repo  Repository.
	 * @param list<string> $paths Files or directories.
	 */
	private static function commit( string $repo, array $paths ): void {
		Process::run( array_merge( array( 'git', '-C', $repo, 'rm', '-r', '--quiet' ), $paths ) );
		Process::run( array( 'git', '-C', $repo, '-c', 'user.name=kit', '-c', 'user.email=kit@example.org', 'commit', '--quiet', '-m', 'next' ) );
	}

	/**
	 * R-4.7.2, R-4.7.3: a private repository, one GitHub does not know, a
	 * fixture without manifest and wrong arguments copy nothing.
	 */
	public function test_update_refuses(): void {
		$box    = self::sandbox( true );
		$commit = self::head( $box['repo'] );
		$run    = self::update( $box, array( 'demo', $commit ) );
		$this->assertSame( array( 1, "ateeducacion/wp-demo no es un repositorio público, o no existe: su código no se copia a este repositorio (R-4.7.3).\n" ), array( $run['code'], $run['stderr'] ) );
		$this->assertFileDoesNotExist( $box['kit'] . '/fixtures/consumers/demo/source.json' );

		TempDir::write( $box['kit'] . '/fixtures/consumers/otro/snippet-app.json', '{}' );
		$this->assertStringContainsString( 'ateeducacion/wp-otro no es un repositorio público', self::update( $box, array( 'otro', $commit ) )['stderr'] );
		$this->assertSame( "Falta tests/fixtures/consumers/nada/snippet-app.json: escríbelo antes de copiar nada.\n", self::update( $box, array( 'nada', $commit ) )['stderr'] );
		$this->assertSame( 2, self::update( $box, array( 'demo', 'main' ) )['code'] );
		$this->assertSame( 2, self::update( $box, array( 'Demo', $commit ) )['code'] );
	}
}
