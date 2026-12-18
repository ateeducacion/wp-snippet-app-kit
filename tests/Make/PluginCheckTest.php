<?php
/**
 * Plugin Check inside the CLI container (R-8.5).
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Tests\Make;

use PHPUnit\Framework\TestCase;
use SnippetAppKit\Tests\Support\Process;
use SnippetAppKit\Tests\Support\TempDir;

/**
 * A WordPress root and a stand-in for WP-CLI. No Docker or network.
 */
final class PluginCheckTest extends TestCase {

	private const WP = <<<'SH'
	#!/bin/sh
	set -eu
	echo "$*" >> calls
	echo "WP-CLI diagnostic" >&2
	case "$*" in
		*"plugin list "*) echo "${STATE:-}" ;;
		*"plugin install "*|*"plugin activate "*) echo "Success: activated" ;;
		*"plugin check "*)
			dir=wp-content/plugins/eje
			grep -q 'Plugin [N]ame: Snippets - eje$' "$dir/eje.php" || exit 6
			cmp "$dir/code.php" "my app/my snippets/code.php" || exit 7
			cmp "$dir/roles.php" "my app/my snippets/roles.php" || exit 8
			echo "${RESULT:-}"
			;;
		*) exit 9 ;;
	esac
	case "$*" in *"$FAIL"*) exit 10 ;; esac
	SH;

	/**
	 * A project with spaces in the mount and snippets paths.
	 *
	 * @return string The WordPress root.
	 */
	private static function project(): string {
		$root = TempDir::project(
			array(
				'bin/wp'                       => self::WP,
				'wp-content/plugins/keep.php'  => 'keep',
				'my app/snippet-app.json'      => '{"snippets":{"dir":"my snippets"}}',
				'my app/my snippets/code.php'  => '<?php // app',
				'my app/my snippets/roles.php' => '<?php // roles',
			)
		);
		chmod( $root . '/bin/wp', 0755 );
		return $root;
	}

	/**
	 * Run in the disposable WordPress root.
	 *
	 * @param string                $root   WordPress root.
	 * @param array<string, string> $env    Behavior of the stand-in.
	 * @param string                $slug   Wrapper name.
	 * @param string                $ignore Whether WP-CLI should omit warnings.
	 * @return int Exit status.
	 */
	private static function check( string $root, array $env, string $slug = 'eje', string $ignore = '0' ): int {
		$run = Process::run(
			array( 'sh', __DIR__ . '/../../make/check-plugin.sh', 'my app', $slug, $ignore, 'https://example.test/a' ),
			$root,
			$env + array(
				'PATH'   => $root . '/bin:' . (string) getenv( 'PATH' ),
				'TMPDIR' => $root,
				'STATE'  => 'active',
				'RESULT' => 'Success: terminado',
				'FAIL'   => 'none',
			)
		);
		return $run['code'];
	}

	/**
	 * R-8.5: install or activate if necessary. Only one check, only stdout.
	 */
	public function test_run(): void {
		$root = self::project();
		$this->assertSame( 0, self::check( $root, array( 'STATE' => '' ) ) );
		$calls = (string) file_get_contents( $root . '/calls' );
		$this->assertStringContainsString( '--url=https://example.test/a plugin install plugin-check --activate', $calls );
		$this->assertSame( 1, substr_count( $calls, '--exec=' ) );
		$this->assertSame( 1, substr_count( $calls, '--exec=ini_set( "memory_limit", "1024M" ); plugin check eje --exclude-checks=plugin_readme,offloading_files --format=ctrf' ) );
		$this->assertStringNotContainsString( '--ignore-warnings', $calls );
		$this->assertDirectoryDoesNotExist( $root . '/wp-content/plugins/eje' );
		$this->assertSame( 0, self::check( $root, array( 'STATE' => 'inactive' ), 'eje', '1' ) );
		$calls = (string) file_get_contents( $root . '/calls' );
		$this->assertStringContainsString( 'plugin activate plugin-check', $calls );
		$this->assertSame( 1, substr_count( $calls, '--ignore-warnings' ) );
	}

	/**
	 * R-8.5: failures in preparation or analysis never leave a wrapper or report.
	 */
	public function test_failures(): void {
		foreach ( array(
			array( 'FAIL' => 'plugin list' ),
			array( 'STATE' => 'unknown' ),
			array(
				'STATE' => '',
				'FAIL'  => 'plugin install',
			),
			array(
				'STATE' => 'inactive',
				'FAIL'  => 'plugin activate',
			),
			array( 'FAIL' => 'plugin check' ),
			array( 'RESULT' => 'unexpected' ),
			array( 'RESULT' => '' ),
		) as $env ) {
			$root   = self::project();
			$before = TempDir::files( $root );
			$this->assertNotSame( 0, self::check( $root, $env ) );
			unlink( $root . '/calls' );
			$this->assertSame( $before, TempDir::files( $root ) );
			$this->assertDirectoryDoesNotExist( $root . '/wp-content/plugins/eje' );
		}
	}

	/**
	 * R-8.5: do not touch an existing plugin or overwrite a snippet.
	 */
	public function test_collisions(): void {
		$root = self::project();
		TempDir::write( $root . '/wp-content/plugins/eje/old.php', 'existing' );
		foreach ( array( 'eje', 'keep', 'plugin-check', '../other', '' ) as $slug ) {
			$this->assertNotSame( 0, self::check( $root, array(), $slug ) );
		}
		$this->assertNotSame( 0, self::check( $root, array(), 'other', 'yes' ) );
		$this->assertFileDoesNotExist( $root . '/calls' );
		$this->assertSame( 'existing', file_get_contents( $root . '/wp-content/plugins/eje/old.php' ) );
		$this->assertSame( 'keep', file_get_contents( $root . '/wp-content/plugins/keep.php' ) );
		$this->assertNotSame( 0, self::check( $root, array(), 'code' ) );
		$this->assertDirectoryDoesNotExist( $root . '/wp-content/plugins/code' );
	}
}
