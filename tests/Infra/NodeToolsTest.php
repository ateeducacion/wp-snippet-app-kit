<?php
/**
 * The Node tools of the kit have one pinned version (R-8.1, R-14.1).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Infra;

use PHPUnit\Framework\TestCase;

/**
 * The common Makefile pins wp-env and the Playground CLI, and the workflows agree.
 */
final class NodeToolsTest extends TestCase {

	/**
	 * The workflow files.
	 *
	 * @return array<string, string> File name => content.
	 */
	private static function workflows(): array {
		$workflows = array();
		foreach ( (array) glob( __DIR__ . '/../../.github/workflows/*.yml' ) as $path ) {
			$workflows[ basename( (string) $path ) ] = (string) file_get_contents( (string) $path );
		}
		return $workflows;
	}

	/**
	 * R-8.1, R-14.1: wp-env and the Playground CLI have one version, in
	 * common.mk, and no workflow or recipe asks npx for @latest; ci.yml runs
	 * the same wp-env as `make` in an app, on Node 22 (ADR-0008).
	 */
	public function test_node_tools_are_pinned_once(): void {
		$mk = (string) file_get_contents( __DIR__ . '/../../make/common.mk' );
		$this->assertSame( 1, preg_match( '/^WP_ENV_VERSION := (\d+\.\d+\.\d+)$/m', $mk, $wp_env ), 'common.mk fija wp-env' );
		$version = $wp_env[1] ?? '';
		$this->assertMatchesRegularExpression( '/^PLAYGROUND_CLI_VERSION := \d+\.\d+\.\d+$/m', $mk, 'common.mk fija la CLI de Playground' );
		$this->assertStringContainsString( "\nWP_ENV ?= npx @wordpress/env@\$(WP_ENV_VERSION)\n", $mk );
		$this->assertStringContainsString( "\tnpx @wp-playground/cli@\$(PLAYGROUND_CLI_VERSION) server", $mk );
		$this->assertStringNotContainsString( '@latest', $mk );
		$yaml = self::workflows();
		foreach ( $yaml as $file => $content ) {
			$this->assertStringNotContainsString( '@latest', $content, $file );
			$this->assertStringNotContainsString( '@wp-playground/cli', $content, "{$file}: Playground solo desde make" );
			preg_match_all( '/@wordpress\/env\b(\S*)/', $content, $pins );
			$expected = 'ci.yml' === $file ? array( '@' . $version ) : array();
			$this->assertSame( $expected, $pins[1], "{$file}: wp-env solo con la versión de common.mk, una vez" );
		}
		$job = WorkflowPolicyTest::jobs( $yaml['ci.yml'] ?? '' )['wordpress'] ?? '';
		$this->assertStringContainsString( "\n      WP_ENV: npx --yes @wordpress/env@{$version}\n", $job );
		$this->assertStringContainsString( "node-version: '22'", $job );
	}
}
