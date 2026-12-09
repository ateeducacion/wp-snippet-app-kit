<?php
/**
 * Tests for scripts/check-public.php (R-16.6).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Infra;

use PHPUnit\Framework\TestCase;
use SnippetAppKit\Tests\Support\Process;
use SnippetAppKit\Tests\Support\TempDir;

/**
 * The check finds generic and private matches in what git would publish, and never prints them.
 */
final class CheckPublicTest extends TestCase {

	/**
	 * Repository root of the fixture.
	 *
	 * @var string
	 */
	private string $root;

	/**
	 * Creates a git repository with clean, dirty, ignored, vendored, locked and binary files.
	 *
	 * The dirty strings are built by concatenation so that this file does not
	 * match the rules it tests.
	 */
	protected function setUp(): void {
		$this->root = TempDir::create();
		Process::run( array( 'git', 'init', '-q' ), $this->root );
		TempDir::write( $this->root . '/README.md', "Nada que ver aquí.\nEscribe a x@example.org o a ana.perez@ejemplo.org.\n" );
		TempDir::write(
			$this->root . '/docs/notas.md',
			"Primera línea.\nEn /Us" . "ers/alguien/proyecto.\nCorreo: persona@" . "dominio.es\nEl cliente ACME.\n" .
			'En /ho' . "me/Ana/x.\nEn C:\\Us" . "ers\\ana\\x.\nLA CONSEJ" . "ERÍA.\nY a xana.perez@" . "ejemplo.org.\n"
		);
		TempDir::write( $this->root . '/.gitignore', "ignorado.md\nvendor/\n" );
		TempDir::write( $this->root . '/ignorado.md', '/ho' . "me/alguien\n" );
		TempDir::write( $this->root . '/vendor/lib/a.php', '/ho' . "me/alguien\n" );
		TempDir::write( $this->root . '/composer.lock', 'autor@' . "dominio.es\ngit@" . "github.com:org/acme.git\n" );
		TempDir::write( $this->root . '/imagen.bin', "\0/ho" . "me/alguien\n" );
	}

	/**
	 * Runs the check in the fixture.
	 *
	 * @param string|null $rules Private rules JSON, or null for none.
	 * @param string      $dir   Directory to run in, relative to the fixture root.
	 * @return array{code: int, stdout: string, stderr: string} Result.
	 */
	private function check( ?string $rules, string $dir = '' ): array {
		$env = getenv();
		unset( $env['SNIPPET_APP_PUBLIC_RULES'] );
		if ( null !== $rules ) {
			$env['SNIPPET_APP_PUBLIC_RULES'] = $rules;
		}
		return Process::run( array( PHP_BINARY, dirname( __DIR__, 2 ) . '/scripts/check-public.php' ), $this->root . '/' . $dir, $env );
	}

	/**
	 * A private rule in the apps' JavaScript shape.
	 *
	 * @param string $pattern JavaScript pattern.
	 * @param string $flags   JavaScript flags.
	 * @return string JSON list with the rule.
	 */
	private static function rule( string $pattern, string $flags = 'gi' ): string {
		return (string) json_encode(
			array(
				array(
					'name'    => 'cliente privado',
					'pattern' => $pattern,
					'flags'   => $flags,
					'advice'  => 'No se nombra al cliente.',
				),
			)
		);
	}

	/**
	 * Generic rules find laptop paths and personal e-mail addresses, giving only
	 * `file:line: rule — advice` on STDERR, never the text.
	 */
	public function test_generic_rules(): void {
		$result = $this->check( null );
		$this->assertSame( 1, $result['code'] );
		$path = 'ruta local de quien desarrolla — Una ruta absoluta de un portátil no le sirve a nadie y dice quién eres: usa una relativa a la raíz.';
		$this->assertSame(
			"docs/notas.md:2: {$path}\ndocs/notas.md:5: {$path}\ndocs/notas.md:6: {$path}\n" .
			"docs/notas.md:3: dirección de correo — Un correo personal no se versiona. En ejemplos, usa example.org.\n" .
			"docs/notas.md:8: dirección de correo — Un correo personal no se versiona. En ejemplos, usa example.org.\n",
			$result['stderr']
		);
		$this->assertStringNotContainsString( 'alguien', $result['stdout'] . $result['stderr'] );
	}

	/**
	 * Private rules from the environment are not echoed either; they fold accented
	 * letters as JavaScript does and also read composer.lock.
	 */
	public function test_private_rules_from_environment(): void {
		$result = $this->check( self::rule( '\\bacme\\b|consej' . 'ería' ) );
		$this->assertSame( 1, $result['code'] );
		$this->assertStringContainsString(
			"composer.lock:2: cliente privado — No se nombra al cliente.\ndocs/notas.md:4: cliente privado — No se nombra al cliente.\ndocs/notas.md:7: cliente privado — No se nombra al cliente.\n",
			$result['stderr']
		);
		$this->assertStringNotContainsString( 'ACME', $result['stdout'] . $result['stderr'] );
	}

	/**
	 * Private rules can also come from .local/, which git ignores; a .local/ file that git would publish is a hit.
	 */
	public function test_private_rules_from_local_file(): void {
		TempDir::write( $this->root . '/docs/notas.md', "Limpio.\nEl cliente ACME.\n" );
		TempDir::write( $this->root . '/composer.lock', "{}\n" );
		TempDir::write( $this->root . '/.local/check-public.rules.json', '[{"name":"cliente privado","pattern":"acme","flags":"i","advice":""}]' );
		TempDir::write( $this->root . '/.gitignore', "ignorado.md\nvendor/\n.local/\n" );
		$result = $this->check( null );
		$this->assertSame( 1, $result['code'] );
		$this->assertSame( "docs/notas.md:2: cliente privado — \n", $result['stderr'] );
		TempDir::write( $this->root . '/.gitignore', "ignorado.md\nvendor/\n" );
		$this->assertStringContainsString( '.local/check-public.rules.json:1: fichero de .local — ', $this->check( null )['stderr'] );
	}

	/**
	 * Run from a subdirectory, the check still reads the whole repository.
	 */
	public function test_runs_from_a_subdirectory(): void {
		$this->assertStringContainsString( 'docs/notas.md:2: ruta local', $this->check( null, 'docs' )['stderr'] );
	}

	/**
	 * A clean repository passes.
	 */
	public function test_clean_repository_passes(): void {
		TempDir::write( $this->root . '/docs/notas.md', "Limpio.\n" );
		$result = $this->check( '[]' );
		$this->assertSame( 0, $result['code'], $result['stderr'] );
		$this->assertStringContainsString( 'nada que no pueda salir', $result['stdout'] );
	}

	/**
	 * Unusable rules, a pattern that cannot be evaluated and a directory without git stop the check.
	 */
	public function test_cannot_run(): void {
		foreach ( array( '{', '[{"name":"x"}]', '[{"name":"x","pattern":"("}]', '"x"' ) as $rules ) {
			$this->assertSame( 2, $this->check( $rules )['code'], $rules );
		}
		TempDir::write( $this->root . '/docs/notas.md', str_repeat( 'a', 40 ) . "b\n" );
		$result = $this->check( self::rule( '(a+)+$', 'g' ) );
		$this->assertSame( 2, $result['code'] );
		$this->assertStringStartsWith( 'docs/notas.md:1: la regla «cliente privado» no se puede evaluar: ', $result['stderr'] );
		$this->root = TempDir::create();
		$result     = $this->check( '[]' );
		$this->assertSame( 2, $result['code'] );
		$this->assertStringContainsString( 'git', $result['stderr'] );
	}
}
