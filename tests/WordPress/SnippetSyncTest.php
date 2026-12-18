<?php
/**
 * Tests of the sync against WordPress and Code Snippets (§6).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\WordPress;

use PHPUnit\Framework\TestCase;
use SnippetAppKit\Dev\Check;
use SnippetAppKit\Dev\CodeSnippets;
use SnippetAppKit\Dev\Report;
use SnippetAppKit\Dev\Sync;
use SnippetAppKit\Tests\Support\Process;
use SnippetAppKit\Tests\Support\TempDir;

/**
 * The sync, its report and the check, with the plugin that wp-env installed:
 * Code Snippets 3.9.6 or 4.2.0 (R-6.7). Every snippet of these tests is
 * named `KIT …`, and each test starts and ends without any.
 */
final class SnippetSyncTest extends TestCase {

	/**
	 * The hooks of Code Snippets that say what it was asked to do.
	 */
	private const HOOKS = array( 'create_snippet', 'update_snippet', 'activate_snippet' );

	/**
	 * What Code Snippets was asked to do, in order.
	 *
	 * @var list<string>
	 */
	private array $calls = array();

	/**
	 * The listener of each hook.
	 *
	 * @var array<string, \Closure(): void>
	 */
	private array $listeners = array();

	/**
	 * Starts without snippets of the tests, and listens to the plugin.
	 */
	protected function setUp(): void {
		self::clean();
		foreach ( self::HOOKS as $hook ) {
			$this->listeners[ $hook ] = function () use ( $hook ): void {
				$this->calls[] = $hook;
			};
			add_action( 'code_snippets/' . $hook, $this->listeners[ $hook ] );
		}
	}

	/**
	 * Stops listening, and leaves no snippet of the tests behind.
	 */
	protected function tearDown(): void {
		foreach ( $this->listeners as $hook => $listener ) {
			remove_action( 'code_snippets/' . $hook, $listener );
		}
		self::clean();
	}

	/**
	 * R-6.4, R-6.10: a new snippet is saved and activated; a second sync
	 * without changes asks nothing and touches neither `modified` nor
	 * `revision`; a real change saves it without activating it again, and an
	 * inactive one is only activated.
	 */
	public function test_states(): void {
		$dir = TempDir::project( array( 'a.php' => self::snippet( 'KIT A', 'Uno.', '$kit_a = 1;' ) ) );
		$this->assertSame( array( array( 'a.php', 'created', true, '', false ) ), self::outcomes( self::sync( $dir ) ) );
		$this->assertSame( array( 'create_snippet', 'activate_snippet' ), $this->calls );
		$this->assertSame( array( 'Uno.', "/**\n * Snippet Name: KIT A\n * Description: Uno.\n */\n\n\$kit_a = 1;\n", 'kit-test', '1' ), self::columns( 'KIT A', 'description', 'code', 'tags', 'active' ) );

		self::change(
			'KIT A',
			array(
				'modified' => '2000-01-01 00:00:00',
				'revision' => 3,
			)
		);
		$this->calls = array();
		$this->assertSame( array( array( 'a.php', 'unchanged', true, '', false ) ), self::outcomes( self::sync( $dir ) ) );
		$this->assertSame( array(), $this->calls );
		$this->assertSame( array( '2000-01-01 00:00:00', '3' ), self::columns( 'KIT A', 'modified', 'revision' ) );

		file_put_contents( $dir . '/a.php', self::snippet( 'KIT A', 'Dos.', '$kit_a = 1;' ) );
		$this->assertSame( array( array( 'a.php', 'updated', true, '', false ) ), self::outcomes( self::sync( $dir ) ) );
		$this->assertSame( array( 'update_snippet' ), $this->calls );
		$this->assertSame( 'Dos.', self::columns( 'KIT A', 'description' )[0] );
		$this->assertNotSame( '2000-01-01 00:00:00', self::columns( 'KIT A', 'modified' )[0] );

		self::change( 'KIT A', array( 'active' => 0 ) );
		$this->calls = array();
		$this->assertSame( array( array( 'a.php', 'unchanged', true, '', true ) ), self::outcomes( self::sync( $dir ) ) );
		$this->assertSame( array( 'activate_snippet' ), $this->calls );
		$this->assertSame( '1', self::columns( 'KIT A', 'active' )[0] );
	}

	/**
	 * R-6.5, R-6.4: an update keeps what the repository does not manage. The
	 * description edited in the admin is the managed field that can change
	 * alone, without the code, which holds the header: the lock of 4.2.0
	 * stays. 3.9.6 has no lock.
	 */
	public function test_kept_fields(): void {
		self::sync( TempDir::project( array( 'b.php' => self::snippet( 'KIT B', 'Uno.', '$kit_b = 1;' ) ) ) );
		self::change(
			'KIT B',
			array(
				'description'  => 'Cambiada en el escritorio.',
				'condition_id' => 7,
				'revision'     => 3,
				'cloud_id'     => '123_0',
			)
		);
		$locks = function_exists( 'Code_Snippets\set_snippet_locked' );
		if ( $locks ) {
			self::lock( 'KIT B' );
		}
		$this->calls = array();
		$dir         = TempDir::project( array( 'b.php' => self::snippet( 'KIT B', 'Uno.', '$kit_b = 1;' ) ) );
		$this->assertSame( array( array( 'b.php', 'updated', true, '', false ) ), self::outcomes( self::sync( $dir ) ) );
		$this->assertSame( array( 'update_snippet' ), $this->calls );
		$this->assertSame( array( 'Uno.', '7', '123_0', '1' ), self::columns( 'KIT B', 'description', 'condition_id', 'cloud_id', 'active' ) );
		$this->assertGreaterThanOrEqual( 3, (int) self::columns( 'KIT B', 'revision' )[0] );
		$this->assertSame( $locks, self::stored( 'KIT B' )['locked'] );
	}

	/**
	 * R-6.4: a locked snippet whose code differs is an error, and nothing is
	 * asked of the plugin.
	 */
	public function test_locked(): void {
		$dir = TempDir::project( array( 'c.php' => self::snippet( 'KIT C', 'Uno.', '$kit_c = 1;' ) ) );
		self::sync( $dir );
		if ( ! function_exists( 'Code_Snippets\set_snippet_locked' ) ) {
			$this->assertFalse( self::stored( 'KIT C' )['locked'], 'Code Snippets 3.9.6 has no lock.' );
			return;
		}
		self::lock( 'KIT C' );
		$this->calls = array();
		file_put_contents( $dir . '/c.php', self::snippet( 'KIT C', 'Uno.', '$kit_c = 2;' ) );
		$this->assertSame( array( array( 'c.php', 'error', true, Sync::LOCKED, false ) ), self::outcomes( self::sync( $dir ) ) );
		$this->assertSame( array(), $this->calls );
		$this->assertStringEndsWith( "\n\$kit_c = 1;\n", self::columns( 'KIT C', 'code' )[0] );
		$this->assertTrue( self::stored( 'KIT C' )['locked'] );
	}

	/**
	 * R-6.6: what PHP accepts and the validator of the plugin does not is
	 * activated in the table, with a warning.
	 */
	public function test_forced(): void {
		$dir = TempDir::project( array( 'f.php' => self::snippet( 'KIT F', 'Forzado.', "if ( false ) {\n\tfunction strlen() {\n\t\treturn 0;\n\t}\n}" ) ) );
		$this->assertSame(
			array( array( 'f.php', 'created', true, 'activado saltando el validador de Code Snippets: Could not activate snippet: code did not pass validation.', false ) ),
			self::outcomes( self::sync( $dir ) )
		);
		$this->assertSame( '1', self::columns( 'KIT F', 'active' )[0] );
		$this->assertSame( array( 'create_snippet', 'activate_snippet' ), $this->calls, 'la activación forzada avisa como activate_snippet(), para los ficheros planos' );

		$this->calls = array();
		$this->assertFalse( ( new CodeSnippets() )->force( 0 ), 'sin fila no hay nada activo' );
		$this->assertSame( array(), $this->calls );
	}

	/**
	 * R-6.6: a snippet with a condition is activated as any other. Code
	 * Snippets 4.2.0's model calls it inactive because the condition may be
	 * false now; the row says whether it is active. 3.9.6 has no conditions.
	 */
	public function test_a_condition_is_activated(): void {
		$code = "<?php\n/**\n * Snippet Name: KIT C\n * Description: Condición.\n * Scope: condition\n */\n\n\$kit_c = 1;\n";
		$dir  = TempDir::project( array( 'c.php' => $code ) );
		$this->assertSame( array( array( 'c.php', 'created', true, '', false ) ), self::outcomes( self::sync( $dir ) ) );
		$this->assertSame( '1', self::columns( 'KIT C', 'active' )[0] );
	}

	/**
	 * R-6.8, R-6.9: code that throws when it runs. Code Snippets 3.9.6 lets
	 * the error out of save_snippet() and test_snippet_code(), with an output
	 * buffer open: the sync reports that snippet and goes on with the next
	 * one, and the check says what 4.2.0 says.
	 */
	public function test_thrown(): void {
		$level = ob_get_level();
		$ok    = self::snippet( 'KIT V', 'Lanza al ejecutarse.', 'kit_missing();' );
		self::sync(
			TempDir::project(
				array(
					't.php' => self::snippet( 'KIT T', 'Lanzará.', '$kit_t = 1;' ),
					'v.php' => $ok,
				)
			)
		);
		$this->calls = array();
		$outcomes    = self::outcomes(
			self::sync(
				TempDir::project(
					array(
						't.php' => self::snippet( 'KIT T', 'Lanzará.', 'kit_missing();' ),
						'u.php' => self::snippet( 'KIT U', 'Después.', '$kit_u = 1;' ),
						'v.php' => $ok,
					)
				)
			)
		);
		$this->assertSame(
			class_exists( \Code_Snippets\Model\Snippet::class )
				? array( array( 't.php', 'updated', true, '', false ), array( 'u.php', 'created', true, '', false ), array( 'v.php', 'unchanged', true, '', false ) )
				: array( array( 't.php', 'error', false, 'No se pudo guardar el snippet en la base de datos.', false ), array( 'u.php', 'created', true, '', false ), array( 'v.php', 'unchanged', true, '', false ) ),
			$outcomes
		);
		$this->assertSame( $level, ob_get_level() );

		[ $lines ] = Check::run( new CodeSnippets(), array(), 'kit' );
		$this->assertCount( 1, (array) preg_grep( '/^✗ KIT V: \["Call to undefined function kit_missing\(\)\.",\d+\]$/', $lines ) );
		$this->assertSame( $level, ob_get_level() );
	}

	/**
	 * A `code_snippets/get_snippet` filter that returns nothing: the plugin
	 * hands out nothing, so nothing is saved, but the row keeps its state,
	 * because the filter hides the model and not the table.
	 */
	public function test_filtered_out(): void {
		self::sync( TempDir::project( array( 'a.php' => self::snippet( 'KIT A', 'Uno.', '$kit_a = 1;' ) ) ) );
		$plugin = new CodeSnippets();
		$id     = self::id( 'KIT A' );
		add_filter( 'code_snippets/get_snippet', '__return_null' );
		try {
			if ( ! class_exists( \Code_Snippets\Model\Snippet::class ) ) {
				// 3.9.6 declares get_snippet(): Snippet, so a null is a TypeError.
				$this->expectException( \TypeError::class );
			}
			$this->assertTrue( $plugin->active( $id ) );
			$this->assertSame(
				0,
				$plugin->save(
					array(
						'name'     => 'KIT A',
						'desc'     => '',
						'code'     => '$kit_a = 1;',
						'tags'     => array(),
						'scope'    => 'global',
						'priority' => 10,
					),
					$id
				)
			);
		} finally {
			remove_filter( 'code_snippets/get_snippet', '__return_null' );
		}
	}

	/**
	 * R-6.8, R-6.4: a line per snippet and the summary; a snippet that the
	 * table refuses fails the sync, and does not undo the others.
	 */
	public function test_report(): void {
		$long    = 'KIT ' . str_repeat( 'x', 300 );
		$dir     = TempDir::project(
			array(
				'a.php' => self::snippet( 'KIT A', 'Uno.', '$kit_a = 1;' ),
				'b.php' => self::snippet( $long, 'Demasiado largo para la columna.', '$kit_b = 1;' ),
				'c.php' => self::snippet( 'KIT C', 'Tres.', '$kit_c = 1;' ),
			)
		);
		$results = self::sync( $dir );
		$this->assertSame(
			array(
				array(
					sprintf( '- a.php → «KIT A» (ID %d): creado, activo', self::id( 'KIT A' ) ),
					'- b.php: ERROR — No se pudo guardar el snippet en la base de datos.',
					sprintf( '- c.php → «KIT C» (ID %d): creado, activo', self::id( 'KIT C' ) ),
					'Resumen: 2 creado(s), 0 actualizado(s), 0 sin cambios, 1 error(es).',
				),
				true,
			),
			Report::of( $results )
		);
		$this->assertSame( array(), array_filter( array_column( ( new CodeSnippets() )->snippets(), 'name' ), static fn ( string $name ): bool => $long === $name ) );
	}

	/**
	 * R-6.9: first what `check` asks for, then what Code Snippets says when
	 * it saves each snippet of the app again; the forced one does not pass.
	 */
	public function test_check(): void {
		self::sync(
			TempDir::project(
				array(
					'a.php' => self::snippet( 'KIT A', 'Uno.', '$kit_a = 1;' ),
					'f.php' => self::snippet( 'KIT F', 'Forzado.', 'if ( false ) { function strlen() { return 0; } }' ),
				)
			)
		);
		$check              = array(
			'post_types' => array( 'post', 'kit_none' ),
			'taxonomies' => array( 'category', 'kit_none' ),
			'functions'  => array( 'add_action' ),
			'constants'  => array( 'ABSPATH' ),
			'classes'    => array( 'WP_Post' ),
		);
		[ $lines, $failed ] = Check::run( new CodeSnippets(), $check, 'kit' );
		$this->assertTrue( $failed );
		$this->assertSame(
			array(
				'✓ Primera pasada: tipo de contenido post',
				'✗ Primera pasada: tipo de contenido kit_none',
				'✓ Primera pasada: taxonomía category',
				'✗ Primera pasada: taxonomía kit_none',
				'✓ Primera pasada: función add_action',
				'✓ Primera pasada: constante ABSPATH',
				'✓ Primera pasada: clase WP_Post',
				'✓ KIT A',
			),
			array_slice( $lines, 0, 8 )
		);
		$this->assertMatchesRegularExpression( '/^✗ KIT F: \["Cannot redeclare function strlen\.",\d+\]$/', $lines[8] );
		$this->assertSame( array( 'Fallan 3 comprobación(es) de las de arriba.' ), array_slice( $lines, 9 ) );
	}

	/**
	 * R-6.1: after the autoload, src/Dev/load.php declares nothing twice,
	 * and returns the adapter. It runs here, under WordPress, because the
	 * adapter is compiled only here (ADR-0008).
	 */
	public function test_load(): void {
		// require, not require_once: another test may have loaded it already,
		// and require_once would return true instead of the adapter. Its own
		// requires are require_once, so nothing is declared twice.
		$adapter = require __DIR__ . '/../../src/Dev/load.php';
		$this->assertInstanceOf( CodeSnippets::class, $adapter );
		$this->assertFalse( $adapter->registered( 'unknown', 'category' ) );
		$this->assertTrue( class_exists( Sync::class, false ) );
	}

	/**
	 * R-6.1: src/Dev/load.php is enough under WordPress, without Composer's
	 * autoload and without WP-CLI.
	 */
	public function test_without_autoload(): void {
		$dir = TempDir::project( array( 'l.php' => self::snippet( 'KIT L', 'Sin autoload.', '$kit_l = 1;' ) ) );
		$run = Process::run( array( PHP_BINARY, __DIR__ . '/../Support/bin/sync-in-wordpress.php', dirname( __DIR__, 4 ) . '/wp-load.php', $dir ) );
		$this->assertSame( '', $run['stderr'] );
		\Code_Snippets\clean_snippets_cache( self::db()->prefix . 'snippets' );
		$this->assertSame(
			sprintf( "- l.php → «KIT L» (ID %d): creado, activo\nResumen: 1 creado(s), 0 actualizado(s), 0 sin cambios, 0 error(es).\nsin autoload del kit ni WP-CLI\n", self::id( 'KIT L' ) ),
			$run['stdout']
		);
	}

	/**
	 * A snippet file.
	 *
	 * @param string $name Its name.
	 * @param string $desc Its description.
	 * @param string $code Its code.
	 * @return string The file.
	 */
	private static function snippet( string $name, string $desc, string $code ): string {
		return "<?php\n/**\n * Snippet Name: {$name}\n * Description: {$desc}\n */\n\n{$code}\n";
	}

	/**
	 * Syncs a directory with the tag of these tests.
	 *
	 * @param string $dir The directory.
	 * @return list<array{file: string, name: string, id: int, status: string, active: bool, error: string, reactivated: bool}> The results.
	 */
	private static function sync( string $dir ): array {
		return Sync::run( new CodeSnippets(), $dir, 'kit-test' );
	}

	/**
	 * What a result says, without the id.
	 *
	 * @param list<array{file: string, name: string, id: int, status: string, active: bool, error: string, reactivated: bool}> $results The results.
	 * @return list<array{string, string, bool, string, bool}> File, status, active, error and reactivated.
	 */
	private static function outcomes( array $results ): array {
		return array_map( static fn ( array $result ): array => array( $result['file'], $result['status'], $result['active'], $result['error'], $result['reactivated'] ), $results );
	}

	/**
	 * A snippet as the adapter reads it.
	 *
	 * @param string $name Its name.
	 * @return array{id: int, name: string, code: string, desc: string, scope: string, priority: int, tags: list<string>, active: bool, locked: bool} The snippet.
	 */
	private static function stored( string $name ): array {
		$found = array_values( array_filter( ( new CodeSnippets() )->snippets(), static fn ( array $snippet ): bool => $name === $snippet['name'] ) );
		self::assertCount( 1, $found );
		return $found[0];
	}

	/**
	 * The id of a snippet.
	 *
	 * @param string $name Its name.
	 * @return int The id.
	 */
	private static function id( string $name ): int {
		return self::stored( $name )['id'];
	}

	/**
	 * Columns of a snippet's row, as the table has them.
	 *
	 * @param string $name       Its name.
	 * @param string ...$columns The columns.
	 * @return list<string> Their values.
	 */
	private static function columns( string $name, string ...$columns ): array {
		$db  = self::db();
		$row = $db->get_row( $db->prepare( "SELECT * FROM {$db->prefix}snippets WHERE name = %s", $name ), 'ARRAY_A' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The plugin's own table, read as it is.
		self::assertIsArray( $row );
		return array_values( array_map( static fn ( string $column ): string => (string) ( $row[ $column ] ?? '' ), $columns ) );
	}

	/**
	 * Changes a snippet's row behind the plugin, and empties its cache.
	 *
	 * @param string               $name Its name.
	 * @param array<string, mixed> $data The columns.
	 */
	private static function change( string $name, array $data ): void {
		$db = self::db();
		$db->update( $db->prefix . 'snippets', $data, array( 'name' => $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The plugin's own table, changed as a person could.
		\Code_Snippets\clean_snippets_cache( $db->prefix . 'snippets' );
	}

	/**
	 * Locks a snippet, as another request would: the list that the plugin
	 * caches in this one still has it unlocked.
	 *
	 * @param string $name Its name.
	 */
	private static function lock( string $name ): void {
		\Code_Snippets\set_snippet_locked( self::id( $name ), true );
		\Code_Snippets\clean_snippets_cache( self::db()->prefix . 'snippets' );
	}

	/**
	 * Deletes the snippets of these tests from the table, locked or not:
	 * 4.2.0 does not delete a locked one, and reads the lock from its cache.
	 */
	private static function clean(): void {
		$db = self::db();
		$db->query( "DELETE FROM {$db->prefix}snippets WHERE name LIKE 'KIT %'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The plugin's own table; nothing comes from outside.
		\Code_Snippets\clean_snippets_cache( $db->prefix . 'snippets' );
	}

	/**
	 * WordPress's database object.
	 *
	 * @return \wpdb The object.
	 */
	private static function db(): \wpdb {
		/**
		 * WordPress's database object.
		 *
		 * @var \wpdb $wpdb
		 */
		global $wpdb;
		return $wpdb;
	}
}
