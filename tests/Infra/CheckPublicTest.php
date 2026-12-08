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
	 * Creates a git repository with clean, dirty, ignored, vendored and binary files.
	 *
	 * The dirty strings are built by concatenation so that this file does not
	 * match the rules it tests.
	 */
	protected function setUp(): void {
		$this->root = TempDir::create();
		Process::run( array( 'git', 'init', '-q' ), $this->root );
		TempDir::write( $this->root . '/README.md', "Nada que ver aquí.\nEscribe a x@example.org.\n" );
		TempDir::write( $this->root . '/docs/notas.md', "Primera línea.\nEn /Us" . "ers/alguien/proyecto.\nCorreo: persona@" . "dominio.es\nEl cliente ACME.\n" );
		TempDir::write( $this->root . '/.gitignore', "ignorado.md\n" );
		TempDir::write( $this->root . '/ignorado.md', '/ho' . "me/alguien\n" );
		TempDir::write( $this->root . '/vendor/lib/a.php', '/ho' . "me/alguien\n" );
		TempDir::write( $this->root . '/composer.lock', 'autor@' . "dominio.es\n" );
		TempDir::write( $this->root . '/imagen.bin', "\0/ho" . "me/alguien\n" );
	}

	/**
	 * Runs the check in the fixture.
	 *
	 * @param string|null $rules Private rules JSON, or null for none.
	 * @return array{code: int, stdout: string, stderr: string} Result.
	 */
	private function check( ?string $rules ): array {
		$env = getenv();
		unset( $env['SNIPPET_APP_PUBLIC_RULES'] );
		if ( null !== $rules ) {
			$env['SNIPPET_APP_PUBLIC_RULES'] = $rules;
		}
		return Process::run( array( PHP_BINARY, dirname( __DIR__, 2 ) . '/scripts/check-public.php' ), $this->root, $env );
	}

	/**
	 * Generic rules find laptop paths and personal e-mail addresses, giving only file:line.
	 */
	public function test_generic_rules(): void {
		$result = $this->check( null );
		$this->assertSame( 1, $result['code'] );
		$this->assertStringContainsString( 'ruta local de quien desarrolla: ', $result['stdout'] );
		$this->assertStringContainsString( "  docs/notas.md:2\n", $result['stdout'] );
		$this->assertStringContainsString( "  docs/notas.md:3\n", $result['stdout'] );
		$this->assertStringNotContainsString( 'alguien', $result['stdout'] );
		$this->assertStringNotContainsString( 'dominio', $result['stdout'] );
		$this->assertStringNotContainsString( 'README.md', $result['stdout'] );
		$this->assertStringNotContainsString( 'ignorado.md', $result['stdout'] );
		$this->assertStringNotContainsString( 'vendor/', $result['stdout'] );
		$this->assertStringNotContainsString( 'composer.lock', $result['stdout'] );
		$this->assertStringNotContainsString( 'imagen.bin', $result['stdout'] );
	}

	/**
	 * Private rules from the environment use the apps' JavaScript shape and are not echoed either.
	 */
	public function test_private_rules_from_environment(): void {
		$rules  = (string) json_encode(
			array(
				array(
					'name'    => 'cliente privado',
					'pattern' => '\\bacme\\b',
					'flags'   => 'gi',
					'advice'  => 'No se nombra al cliente.',
				),
			)
		);
		$result = $this->check( $rules );
		$this->assertSame( 1, $result['code'] );
		$this->assertStringContainsString( "cliente privado: No se nombra al cliente.\n  docs/notas.md:4\n", $result['stdout'] );
		$this->assertStringNotContainsString( 'ACME', $result['stdout'] );
	}

	/**
	 * Private rules can also come from .local/, which git ignores.
	 */
	public function test_private_rules_from_local_file(): void {
		TempDir::write( $this->root . '/docs/notas.md', "Limpio.\nEl cliente ACME.\n" );
		TempDir::write( $this->root . '/.local/check-public.rules.json', '[{"name":"cliente privado","pattern":"acme","flags":"i","advice":""}]' );
		TempDir::write( $this->root . '/.gitignore', "ignorado.md\n.local/\n" );
		$result = $this->check( null );
		$this->assertSame( 1, $result['code'] );
		$this->assertStringContainsString( '  docs/notas.md:2', $result['stdout'] );
	}

	/**
	 * A clean repository passes.
	 */
	public function test_clean_repository_passes(): void {
		TempDir::write( $this->root . '/docs/notas.md', "Limpio.\n" );
		$result = $this->check( '[]' );
		$this->assertSame( 0, $result['code'], $result['stdout'] );
		$this->assertStringContainsString( 'nada que no pueda salir', $result['stdout'] );
	}

	/**
	 * Unusable rules and a directory without git stop the check.
	 */
	public function test_cannot_run(): void {
		foreach ( array( '{', '[{"name":"x"}]', '[{"name":"x","pattern":"("}]', '"x"' ) as $rules ) {
			$this->assertSame( 2, $this->check( $rules )['code'], $rules );
		}
		$this->root = TempDir::create();
		$result     = $this->check( '[]' );
		$this->assertSame( 2, $result['code'] );
		$this->assertStringContainsString( 'git', $result['stdout'] );
	}
}
