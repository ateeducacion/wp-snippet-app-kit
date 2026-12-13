<?php
/**
 * Tests for the Composer manifests (R-2.1.1, R-2.2.1, R-2.2.2) and its scripts.
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Infra;

use PHPUnit\Framework\TestCase;

/**
 * The kit runs on PHP 8.3, has no runtime dependencies and explains each dev one.
 */
final class ComposerPolicyTest extends TestCase {

	/**
	 * Reads a JSON file of the kit.
	 *
	 * @param string $path Path relative to the kit root.
	 * @return array<mixed> Decoded JSON.
	 */
	private static function json( string $path ): array {
		$decoded = json_decode( (string) file_get_contents( dirname( __DIR__, 2 ) . '/' . $path ), true );
		self::assertIsArray( $decoded, $path );
		return $decoded;
	}

	/**
	 * Reads a nested value.
	 *
	 * @param array<mixed> $data Decoded JSON.
	 * @param string       ...$keys Keys from the outside in.
	 * @return mixed The value, or null when a key is missing.
	 */
	private static function at( array $data, string ...$keys ): mixed {
		$value = $data;
		foreach ( $keys as $key ) {
			$value = is_array( $value ) ? ( $value[ $key ] ?? null ) : null;
		}
		return $value;
	}

	/**
	 * Keys of a nested object, or none.
	 *
	 * @param array<mixed> $data Decoded JSON.
	 * @param string       $key  Top-level key.
	 * @return list<string> Keys.
	 */
	private static function keys( array $data, string $key ): array {
		$value = self::at( $data, $key );
		return is_array( $value ) ? array_map( 'strval', array_keys( $value ) ) : array();
	}

	/**
	 * R-2.1.1: PHP 8.3 is the floor, also for dependency resolution.
	 */
	public function test_php_floor(): void {
		$composer = self::json( 'composer.json' );
		$this->assertSame( '>=8.3', self::at( $composer, 'require', 'php' ) );
		$this->assertSame( '8.3.0', self::at( $composer, 'config', 'platform', 'php' ) );
	}

	/**
	 * R-2.2.1: `require` holds only PHP and extensions.
	 */
	public function test_no_runtime_dependencies(): void {
		$require = self::keys( self::json( 'composer.json' ), 'require' );
		$this->assertContains( 'php', $require );
		foreach ( $require as $package ) {
			$this->assertMatchesRegularExpression( '/^(php|ext-[a-z0-9_]+)$/', $package );
		}
	}

	/**
	 * R-2.2.2: every dev package has its reason, and no reason is left over.
	 */
	public function test_each_dev_dependency_is_explained(): void {
		$packages = self::keys( self::json( 'composer.json' ), 'require-dev' );
		preg_match_all( '/^\| `([^`]+)` \|/m', (string) file_get_contents( dirname( __DIR__, 2 ) . '/docs/dependencias.md' ), $documented );
		$expected = $packages;
		sort( $expected );
		$actual = $documented[1];
		sort( $actual );
		$this->assertSame( $expected, $actual );
	}

	/**
	 * The lint and the publication check are written once, as Composer
	 * scripts: verify runs those scripts, so `composer lint` and
	 * `composer check-public` are what CI runs. PHPMD runs in one process,
	 * because its parallel workers read their frames from STDOUT, where PHP
	 * 8.6 prints the deprecations and notices of PDepend 3.1, and the workers
	 * do not inherit `-d` (issue #38).
	 */
	public function test_verify_runs_the_composer_scripts(): void {
		$composer = self::json( 'composer.json' );
		$verify   = WorkflowPolicyTest::jobs( (string) file_get_contents( dirname( __DIR__, 2 ) . '/.github/workflows/ci.yml' ) )['verify'] ?? '';
		$this->assertSame( array( '@lint:phpcs', '@lint:phpmd', '@lint:phpstan' ), self::at( $composer, 'scripts', 'lint' ) );
		foreach ( array( 'lint:phpcs', 'lint:phpmd', 'lint:phpstan', 'check-public' ) as $script ) {
			$this->assertContains( $script, self::keys( $composer, 'scripts' ) );
			$this->assertStringContainsString( "        run: composer {$script}\n", $verify, "verify: composer {$script}" );
		}
		foreach ( array( 'vendor/bin/phpcs', 'vendor/bin/phpmd', 'vendor/bin/phpstan', 'scripts/check-public.php' ) as $command ) {
			$this->assertStringNotContainsString( $command, $verify, "verify repite lo que ya dice composer.json: {$command}" );
		}
		$phpmd = self::at( $composer, 'scripts', 'lint:phpmd' );
		$this->assertIsString( $phpmd );
		$this->assertStringContainsString( '--threads 1', $phpmd );
	}
}
