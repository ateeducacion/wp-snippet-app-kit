<?php
/**
 * Tests for scripts/release.php (R-15.2, R-15.3).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Infra;

use PHPUnit\Framework\TestCase;
use SnippetAppKit\Tests\Support\Process;
use SnippetAppKit\Tests\Support\TempDir;

/**
 * A tag is published only if it is the first version of the CHANGELOG and,
 * for a patch, leaves the golden files as they were.
 */
final class ReleaseTest extends TestCase {

	/**
	 * A changelog with two versions.
	 */
	private const CHANGELOG = "# Changelog\n\n## [Unreleased]\n\n## [1.1.0] - 2027-01-02\n\n### Añadido\n\n- Algo nuevo.\n\n## [1.0.0] - 2027-01-01\n\n### Añadido\n\n- Todo.\n";

	/**
	 * The repository of the test.
	 *
	 * @var string
	 */
	private string $root;

	/**
	 * A repository with v1.0.0 and v1.1.0 tagged, each with its golden file.
	 */
	protected function setUp(): void {
		$this->root = TempDir::create();
		$this->git( 'init', '-q' );
		$this->commit( array( 'tests/fixtures/consumers/a/expected.diff' => "uno\n" ), 'v1.0.0' );
		$this->commit( array( 'CHANGELOG.md' => self::CHANGELOG ), 'v1.1.0' );
	}

	/**
	 * Removes the repository.
	 */
	protected function tearDown(): void {
		TempDir::remove( $this->root );
	}

	/**
	 * Runs git in the repository, as someone.
	 *
	 * @param string ...$args Its arguments.
	 */
	private function git( string ...$args ): void {
		$result = Process::run( array_merge( array( 'git', '-c', 'user.name=Prueba', '-c', 'user.email=prueba@example.invalid', '-c', 'commit.gpgsign=false', '-c', 'tag.gpgsign=false' ), array_values( $args ) ), $this->root );
		$this->assertSame( 0, $result['code'], $result['stderr'] );
	}

	/**
	 * Writes files, commits them and tags the commit.
	 *
	 * @param array<string, string> $files Path => contents.
	 * @param string                $tag   The tag.
	 */
	private function commit( array $files, string $tag ): void {
		foreach ( $files as $path => $contents ) {
			TempDir::write( "{$this->root}/{$path}", $contents );
		}
		$this->git( 'add', '-A' );
		$this->git( 'commit', '-q', '-m', $tag );
		$this->git( 'tag', $tag );
	}

	/**
	 * Runs the script.
	 *
	 * @param string ...$args Its arguments.
	 * @return array{code: int, stdout: string, stderr: string} Result.
	 */
	private function release( string ...$args ): array {
		return Process::run( array_merge( array( PHP_BINARY, dirname( __DIR__, 2 ) . '/scripts/release.php' ), array_values( $args ) ), $this->root );
	}

	/**
	 * R-15.2: the tag of the first version gets its section as notes; any
	 * other tag, or a changelog without versions, does not.
	 */
	public function test_tag_is_the_first_version(): void {
		$this->assertSame(
			array(
				'code'   => 0,
				'stdout' => "### Añadido\n\n- Algo nuevo.\n",
				'stderr' => '',
			),
			$this->release( 'v1.1.0' )
		);
		$this->assertSame(
			array(
				'code'   => 1,
				'stdout' => '',
				'stderr' => "CHANGELOG.md:5: la primera versión es «1.1.0», y la etiqueta, v1.2.0: tienen que coincidir (R-15.2)\n",
			),
			$this->release( 'v1.2.0' )
		);
		file_put_contents( $this->root . '/CHANGELOG.md', "# Changelog\n\n## [Unreleased]\n" );
		$this->assertSame( "CHANGELOG.md:1: la primera versión es «», y la etiqueta, v1.1.0: tienen que coincidir (R-15.2)\n", $this->release( 'v1.1.0' )['stderr'] );
	}

	/**
	 * R-15.3: a patch passes if the golden files are as in the previous
	 * patch, and fails, naming each one, if one changed, or if its own tag or
	 * the previous one is missing.
	 */
	public function test_patch_keeps_the_golden_files(): void {
		$changelog = str_replace( '## [1.1.0] - 2027-01-02', "## [1.1.1] - 2027-01-03\n\n### Corregido\n\n- Un fallo.\n\n## [1.1.0] - 2027-01-02", self::CHANGELOG );
		$this->commit( array( 'CHANGELOG.md' => $changelog ), 'v1.1.1' );
		$this->assertSame( array( 0, '' ), array_values( array_diff_key( $this->release( 'v1.1.1' ), array( 'stdout' => 1 ) ) ) );

		$this->commit(
			array(
				'CHANGELOG.md'                             => str_replace( '## [1.1.1] - 2027-01-03', '## [1.1.2] - 2027-01-04', $changelog ),
				'tests/fixtures/consumers/a/expected.diff' => "dos\n",
				'tests/fixtures/consumers/b/expected.diff' => "tres\n",
				'tests/fixtures/consumers/b/otro.txt'      => "cuatro\n",
			),
			'v1.1.2'
		);
		$this->assertSame(
			array(
				'code'   => 1,
				'stdout' => '',
				'stderr' => "tests/fixtures/consumers/a/expected.diff:1: cambia desde v1.1.1, y una versión de parche no puede cambiar un bundle golden (R-15.3): esta es menor o mayor\n"
					. "tests/fixtures/consumers/b/expected.diff:1: cambia desde v1.1.1, y una versión de parche no puede cambiar un bundle golden (R-15.3): esta es menor o mayor\n",
			),
			$this->release( 'v1.1.2' )
		);

		file_put_contents( $this->root . '/CHANGELOG.md', str_replace( '## [1.1.1] - 2027-01-03', '## [1.1.3] - 2027-01-05', $changelog ) );
		$this->assertSame( "v1.1.3:1: no se pueden comparar los bundles golden con v1.1.2: falta la etiqueta v1.1.3\n", $this->release( 'v1.1.3' )['stderr'] );
		$this->git( 'checkout', '--', 'CHANGELOG.md' );

		$this->git( 'tag', '-d', 'v1.1.1' );
		$this->assertSame( "v1.1.2:1: es una versión de parche, pero no existe v1.1.1, con la que comparar los bundles golden\n", $this->release( 'v1.1.2' )['stderr'] );
	}

	/**
	 * Without a tag like vX.Y.Z, or without a changelog, it cannot run.
	 */
	public function test_usage(): void {
		foreach ( array( array(), array( '1.1.0' ), array( 'v1.1' ), array( "v1.1.0\n" ) ) as $args ) {
			$this->assertSame( 2, $this->release( ...$args )['code'], implode( ' ', $args ) );
		}
		unlink( $this->root . '/CHANGELOG.md' );
		$this->assertSame(
			array(
				'code'   => 2,
				'stdout' => '',
				'stderr' => "Uso: php scripts/release.php vX.Y.Z, en la raíz de un clon con CHANGELOG.md y sus etiquetas.\n",
			),
			$this->release( 'v1.1.0' )
		);
	}
}
