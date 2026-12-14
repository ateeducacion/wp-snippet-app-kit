<?php
/**
 * Tests for what the sync decides (R-6.4, R-6.5, R-6.6, R-6.8, R-6.11).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Unit\Dev;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SnippetAppKit\Dev\Plugin;
use SnippetAppKit\Dev\Sync;
use SnippetAppKit\Tests\Support\FakePlugin;
use SnippetAppKit\Tests\Support\TempDir;

/**
 * Each row of the table of R-6.4, with only its calls, against a double of
 * Code Snippets (R-6.11).
 *
 * @phpstan-import-type Stored from Plugin
 */
final class SyncDecisionTest extends TestCase {

	/**
	 * The file of the snippet `EVT A`.
	 */
	private const FILE = "<?php\n/**\n * Snippet Name: EVT A\n */\necho 1;\n";

	/**
	 * `EVT A` as Code Snippets stores it, the same as the file.
	 *
	 * @param array<string, mixed> $changes What differs.
	 * @return Stored The stored snippet.
	 */
	private static function stored( array $changes = array() ): array {
		/**
		 * The stored snippet, with the changes.
		 *
		 * @var Stored $stored
		 */
		$stored = $changes + array(
			'id'       => 3,
			'name'     => 'EVT A',
			'code'     => "/**\n * Snippet Name: EVT A\n */\necho 1;\n",
			'desc'     => '',
			'scope'    => 'global',
			'priority' => 10,
			'tags'     => array( 'evt' ),
			'active'   => true,
			'locked'   => false,
		);
		return $stored;
	}

	/**
	 * One result.
	 *
	 * @param int    $id          Its id.
	 * @param string $status      Its status.
	 * @param bool   $active      Whether it ends active.
	 * @param string $error       The warning or the error.
	 * @param bool   $reactivated Whether it was activated unchanged.
	 * @return array<string, mixed> The result of `a.php`.
	 */
	private static function outcome( int $id, string $status, bool $active = true, string $error = '', bool $reactivated = false ): array {
		return array(
			'file'        => 'a.php',
			'name'        => 'EVT A',
			'id'          => $id,
			'status'      => $status,
			'active'      => $active,
			'error'       => $error,
			'reactivated' => $reactivated,
		);
	}

	/**
	 * The table of R-6.4, and what goes wrong in it.
	 *
	 * @return array<string, array{FakePlugin, array<string, mixed>, list<string>}> Row => plugin, result and calls.
	 */
	public static function table(): array {
		return array(
			'new, active once saved'              => array( new FakePlugin(), self::outcome( 7, 'created' ), array( 'save(new)', 'active(7)' ) ),
			'new, inactive once saved'            => array( new FakePlugin( row_active: false ), self::outcome( 7, 'created' ), array( 'save(new)', 'active(7)', 'activate(7)', 'active(7)' ) ),
			'changed'                             => array( new FakePlugin( array( self::stored( array( 'desc' => 'Otra' ) ) ), 3 ), self::outcome( 3, 'updated' ), array( 'save(3)', 'active(3)' ) ),
			'changed, inactive once saved'        => array( new FakePlugin( array( self::stored( array( 'priority' => 5 ) ) ), 3, false ), self::outcome( 3, 'updated' ), array( 'save(3)', 'active(3)', 'activate(3)', 'active(3)' ) ),
			'same, active'                        => array( new FakePlugin( array( self::stored() ) ), self::outcome( 3, 'unchanged' ), array() ),
			'same, written another way'           => array(
				new FakePlugin(
					array(
						self::stored(
							array(
								'code' => "<?php\n/**\n * Snippet Name: EVT A\n */\necho 1;\n\n?>\n",
								'tags' => array( 'evt', 'evt' ),
							)
						),
					)
				),
				self::outcome( 3, 'unchanged' ),
				array(),
			),
			'same, inactive'                      => array( new FakePlugin( array( self::stored( array( 'active' => false ) ) ) ), self::outcome( 3, 'unchanged', true, '', true ), array( 'activate(3)', 'active(3)' ) ),
			'same, inactive, not verified'        => array( new FakePlugin( array( self::stored( array( 'active' => false ) ) ), active_after: false ), self::outcome( 3, 'unchanged', false, 'No se pudo activar el snippet.' ), array( 'activate(3)', 'active(3)' ) ),
			'same, inactive, forced'              => array(
				new FakePlugin( array( self::stored( array( 'active' => false ) ) ), activation: 'Cannot redeclare', rejections: array( 'Cannot redeclare' ) ),
				self::outcome( 3, 'unchanged', true, 'activado saltando el validador de Code Snippets: Cannot redeclare', true ),
				array( 'activate(3)', 'rejected()', 'force(3)', 'active(3)' ),
			),
			'same, inactive, not activated'       => array(
				new FakePlugin( array( self::stored( array( 'active' => false ) ) ), activation: 'Cannot redeclare', forced: false, rejections: array( 'Cannot redeclare' ) ),
				self::outcome( 3, 'unchanged', false, 'Cannot redeclare' ),
				array( 'activate(3)', 'rejected()', 'force(3)' ),
			),
			'same, inactive, force throws'        => array(
				new FakePlugin( array( self::stored( array( 'active' => false ) ) ), activation: 'Cannot redeclare', rejections: array( 'Cannot redeclare' ), throws: 'force' ),
				self::outcome( 3, 'unchanged', false, 'Cannot redeclare' ),
				array( 'activate(3)', 'rejected()', 'force(3)' ),
			),
			'same, inactive, forced but inactive' => array(
				new FakePlugin( array( self::stored( array( 'active' => false ) ) ), activation: 'Cannot redeclare', rejections: array( 'Cannot redeclare' ), active_after: false ),
				self::outcome( 3, 'unchanged', false, 'Cannot redeclare' ),
				array( 'activate(3)', 'rejected()', 'force(3)', 'active(3)' ),
			),
			'same, inactive, not the validator'   => array(
				new FakePlugin( array( self::stored( array( 'active' => false ) ) ), activation: 'Cannot redeclare' ),
				self::outcome( 3, 'unchanged', false, 'Cannot redeclare' ),
				array( 'activate(3)', 'rejected()' ),
			),
			'same, inactive, activate throws'     => array(
				new FakePlugin( array( self::stored( array( 'active' => false ) ) ), throws: 'activate' ),
				self::outcome( 3, 'unchanged', false, 'no se pudo activar' ),
				array( 'activate(3)', 'rejected()' ),
			),

			'locked, its code changed'            => array(
				new FakePlugin(
					array(
						self::stored(
							array(
								'locked' => true,
								'code'   => "echo 2;\n",
								'active' => false,
							)
						),
					)
				),
				self::outcome( 3, 'error', false, Sync::LOCKED ),
				array(),
			),
			'locked, only its metadata changed'   => array(
				new FakePlugin(
					array(
						self::stored(
							array(
								'locked' => true,
								'scope'  => 'admin',
							)
						),
					),
					3
				),
				self::outcome( 3, 'updated' ),
				array( 'save(3)', 'active(3)' ),
			),
			'not saved'                           => array( new FakePlugin( save_id: 0 ), self::outcome( 0, 'error', false, 'No se pudo guardar el snippet en la base de datos.' ), array( 'save(new)' ) ),
			'new, rejected and forced'            => array(
				new FakePlugin( row_active: false, activation: 'Cannot redeclare', rejections: array( 'Cannot redeclare' ) ),
				self::outcome( 7, 'created', true, 'activado saltando el validador de Code Snippets: Cannot redeclare' ),
				array( 'save(new)', 'active(7)', 'activate(7)', 'rejected()', 'force(7)', 'active(7)' ),
			),
			'new, rejected and not forced'        => array(
				new FakePlugin( row_active: false, activation: 'Cannot redeclare', forced: false, rejections: array( 'Cannot redeclare' ) ),
				self::outcome( 7, 'created', false, 'Cannot redeclare' ),
				array( 'save(new)', 'active(7)', 'activate(7)', 'rejected()', 'force(7)' ),
			),
		);
	}

	/**
	 * R-6.4, R-6.6: each situation ends in its result, with only its calls.
	 *
	 * @param FakePlugin           $plugin Code Snippets.
	 * @param array<string, mixed> $result The result of `a.php`.
	 * @param list<string>         $calls  The calls after reading the table.
	 */
	#[DataProvider( 'table' )]
	public function test_table( FakePlugin $plugin, array $result, array $calls ): void {
		$this->assertSame( array( $result ), Sync::run( $plugin, TempDir::project( array( 'a.php' => self::FILE ) ), 'evt' ) );
		$this->assertSame( array( 'snippets()', ...$calls ), $plugin->calls );
	}

	/**
	 * Code that PHP does not compile, though the validator rejects it.
	 *
	 * @return array<string, array{string}> Cause => body of the snippet.
	 */
	public static function uncompilable(): array {
		return array(
			'parse error'   => array( 'echo ;' ),
			'compile error' => array( "if ( false ) {\n\tbreak;\n}" ),
		);
	}

	/**
	 * R-6.6: a snippet that the validator rejects but PHP does not compile is
	 * not forced: activating it would stop the site. Tokenizing alone would
	 * pass the compile error.
	 *
	 * @param string $body Code that PHP does not compile.
	 */
	#[DataProvider( 'uncompilable' )]
	public function test_invalid_php_is_not_forced( string $body ): void {
		$code   = "/**\n * Snippet Name: EVT A\n */\n" . $body . "\n";
		$plugin = new FakePlugin(
			array(
				self::stored(
					array(
						'active' => false,
						'code'   => $code,
					)
				),
			),
			activation: 'Cannot redeclare',
			rejections: array( 'Cannot redeclare' )
		);
		$this->assertSame( array( self::outcome( 3, 'unchanged', false, 'Cannot redeclare' ) ), Sync::run( $plugin, TempDir::project( array( 'a.php' => "<?php\n" . $code ) ), 'evt' ) );
		$this->assertSame( array( 'snippets()', 'activate(3)', 'rejected()' ), $plugin->calls );
	}

	/**
	 * R-6.6: a database failure is not bypassed, even when the validator
	 * would also reject the code and PHP compiles it. The code redefines
	 * strlen, which the validator rejects.
	 */
	public function test_a_database_failure_is_not_forced(): void {
		$body   = "if ( false ) {\n\tfunction strlen() {\n\t\treturn 0;\n\t}\n}";
		$code   = "/**\n * Snippet Name: EVT A\n */\n" . $body . "\n";
		$plugin = new FakePlugin(
			array(
				self::stored(
					array(
						'active' => false,
						'code'   => $code,
					)
				),
			),
			activation: 'No se pudo guardar el snippet en la base de datos.'
		);
		$this->assertSame(
			array( self::outcome( 3, 'unchanged', false, 'No se pudo guardar el snippet en la base de datos.' ) ),
			Sync::run( $plugin, TempDir::project( array( 'a.php' => "<?php\n" . $code ) ), 'evt' )
		);
		$this->assertSame( array( 'snippets()', 'activate(3)', 'rejected()' ), $plugin->calls );
	}

	/**
	 * R-6.8: an activation that throws is one snippet's error, and the next
	 * file goes on.
	 */
	public function test_an_error_does_not_stop_the_others(): void {
		$results = Sync::run(
			new FakePlugin( row_active: false, throws: 'activate' ),
			TempDir::project(
				array(
					'a.php' => self::FILE,
					'b.php' => "<?php\n/**\n * Snippet Name: EVT B\n */\necho 2;\n",
				)
			),
			'evt'
		);
		$this->assertSame( array( 'a.php', 'b.php' ), array_column( $results, 'file' ) );
		$this->assertSame( array( false, false ), array_column( $results, 'active' ) );
		$this->assertSame( array( 'no se pudo activar', 'no se pudo activar' ), array_column( $results, 'error' ) );
	}

	/**
	 * R-6.4, R-6.5: a save carries only the fields that the repository
	 * manages; the plugin keeps the rest of the stored snippet.
	 */
	public function test_managed_fields(): void {
		$plugin = new FakePlugin( array( self::stored( array( 'desc' => 'Otra' ) ) ), 3 );
		Sync::run( $plugin, TempDir::project( array( 'a.php' => "<?php\n/**\n * Snippet Name: EVT A\n * Scope: admin\n * Priority: 5\n */\necho 1;\n" ) ), 'evt' );
		$this->assertSame(
			array(
				array(
					'name'     => 'EVT A',
					'desc'     => '',
					'code'     => "/**\n * Snippet Name: EVT A\n * Scope: admin\n * Priority: 5\n */\necho 1;\n",
					'tags'     => array( 'evt' ),
					'scope'    => 'admin',
					'priority' => 5,
				),
			),
			$plugin->saved
		);
	}

	/**
	 * R-6.2, R-6.8: a snippet file that is a link out of the directory is not
	 * read, and the others go on.
	 */
	public function test_a_snippet_outside_the_directory_is_not_read(): void {
		$root = TempDir::project( array( 'snippets/a.php' => "<?php\n// Snippet Name: A\necho 1;\n" ) );
		$out  = TempDir::project( array( 'b.php' => "<?php\n// Snippet Name: B\necho 2;\n" ) );
		symlink( $out . '/b.php', $root . '/snippets/b.php' );
		$results = Sync::run( new FakePlugin(), $root . '/snippets', 'evt' );
		$this->assertSame( array( 'a.php', 'b.php' ), array_column( $results, 'file' ) );
		$this->assertSame( array( 'created', 'error' ), array_column( $results, 'status' ) );
		$this->assertSame( 'No se pudo leer el fichero, o sale de snippets.dir con un enlace.', $results[1]['error'] );
	}

	/**
	 * R-6.2, R-6.8: every `*.php` of the directory, by bytes, each on its
	 * own; one without a header or that cannot be read is an error, and the
	 * others go on.
	 */
	public function test_files(): void {
		$dir = TempDir::project(
			array(
				'b.php'     => "<?php\n/**\n * Snippet Name: EVT B\n */\n",
				'a.php'     => self::FILE,
				'n.php'     => "<?php\necho 1;\n",
				'.h.php'    => self::FILE,
				'x.txt'     => self::FILE,
				'c.php.bak' => self::FILE,
				'C.php'     => "<?php\n// Snippet Name: EVT C\n",
				'l.php'     => "<?php\n// Snippet Name: EVT L\necho '\xe9';\n",
				'sub/s.php' => self::FILE,
				'y.php/a'   => self::FILE,
			)
		);
		symlink( $dir . '/missing', $dir . '/z.php' );
		$results = Sync::run( new FakePlugin(), $dir, 'evt' );
		$this->assertSame( array( 'C.php', 'a.php', 'b.php', 'l.php', 'n.php', 'y.php', 'z.php' ), array_column( $results, 'file' ) );
		$this->assertSame( array( 'EVT C', 'EVT A', 'EVT B' ), array_column( array_slice( $results, 0, 3 ), 'name' ) );
		$this->assertSame( array( 'created', 'created', 'created' ), array_column( array_slice( $results, 0, 3 ), 'status' ) );
		$this->assertSame(
			array(
				array(
					'file'        => 'l.php',
					'name'        => '',
					'id'          => 0,
					'status'      => 'error',
					'active'      => false,
					'error'       => 'El fichero no está en UTF-8, y WordPress no lo guardaría en la base de datos.',
					'reactivated' => false,
				),
				array(
					'file'        => 'n.php',
					'name'        => '',
					'id'          => 0,
					'status'      => 'error',
					'active'      => false,
					'error'       => 'Falta la cabecera "Snippet Name:" en el fichero.',
					'reactivated' => false,
				),
				array(
					'file'        => 'y.php',
					'name'        => '',
					'id'          => 0,
					'status'      => 'error',
					'active'      => false,
					'error'       => 'No se pudo leer el fichero, o sale de snippets.dir con un enlace.',
					'reactivated' => false,
				),
				array(
					'file'        => 'z.php',
					'name'        => '',
					'id'          => 0,
					'status'      => 'error',
					'active'      => false,
					'error'       => 'No se pudo leer el fichero, o sale de snippets.dir con un enlace.',
					'reactivated' => false,
				),
			),
			array_slice( $results, 3 )
		);
	}

	/**
	 * R-6.4: a name finds one snippet. Two files with the same name, even if
	 * one is not UTF-8, or a name that two stored snippets share, are errors
	 * and touch nothing; the other files go on.
	 */
	public function test_repeated_names(): void {
		$plugin  = new FakePlugin(
			array(
				self::stored(),
				self::stored( array( 'id' => 4 ) ),
				self::stored(
					array(
						'id'     => 5,
						'name'   => 'EVT B',
						'active' => false,
					)
				),
			)
		);
		$results = Sync::run(
			$plugin,
			TempDir::project(
				array(
					'a.php' => self::FILE,
					'b.php' => "<?php\n// Snippet Name: EVT B\n",
					'c.php' => "<?php\n// Snippet Name: EVT B\necho 2;\n",
					'd.php' => "<?php\n// Snippet Name: EVT D\n",
					'e.php' => "<?php\n// Snippet Name: EVT E\necho '\xe9';\n",
					'f.php' => "<?php\n// Snippet Name: EVT E\n",
				)
			),
			'evt'
		);
		$this->assertSame(
			array(
				array( 'a.php', 'EVT A', 0, 'error', false, 'Code Snippets tiene más de un snippet con este nombre, contando los de la papelera, y no se sabe cuál es el del repositorio; deje uno solo.' ),
				array( 'b.php', 'EVT B', 0, 'error', false, 'Otro fichero tiene el mismo "Snippet Name:"; cada snippet necesita un nombre propio.' ),
				array( 'c.php', 'EVT B', 0, 'error', false, 'Otro fichero tiene el mismo "Snippet Name:"; cada snippet necesita un nombre propio.' ),
				array( 'd.php', 'EVT D', 7, 'created', true, '' ),
				array( 'e.php', '', 0, 'error', false, 'El fichero no está en UTF-8, y WordPress no lo guardaría en la base de datos.' ),
				array( 'f.php', 'EVT E', 0, 'error', false, 'Otro fichero tiene el mismo "Snippet Name:"; cada snippet necesita un nombre propio.' ),
			),
			array_map( static fn ( array $result ): array => array( $result['file'], $result['name'], $result['id'], $result['status'], $result['active'], $result['error'] ), $results )
		);
		$this->assertSame( array( 'snippets()', 'save(new)', 'active(7)' ), $plugin->calls );
	}

	/**
	 * A directory whose path has a character that `glob()` reads as a
	 * pattern is that directory, and not another that the pattern matches.
	 */
	public function test_glob_characters(): void {
		$root = TempDir::project(
			array(
				'a[b]/a.php' => self::FILE,
				'ab/b.php'   => "<?php\n// Snippet Name: EVT B\n",
			)
		);
		$this->assertSame( array( 'a.php' ), array_column( Sync::run( new FakePlugin(), $root . '/a[b]', 'evt' ), 'file' ) );
	}

	/**
	 * A directory that does not exist has no snippets.
	 */
	public function test_missing_directory(): void {
		$this->assertSame( array(), Sync::run( new FakePlugin(), TempDir::create() . '/missing', 'evt' ) );
	}
}
