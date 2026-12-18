<?php
/**
 * Tests of templates/consumer/ (R-12).
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Tests\Templates;

use PHPUnit\Framework\TestCase;
use SnippetAppKit\Cli\Init;
use SnippetAppKit\Manifest\ManifestValidator;
use SnippetAppKit\Tests\Support\Pinned;
use SnippetAppKit\Tests\Support\Process;
use SnippetAppKit\Tests\Support\TempDir;

/**
 * What an app gets from the kit: the composer.json fragment, and what `init`
 * writes. The job `workflows` of ci.yml passes actionlint and zizmor over the
 * workflows `init` writes.
 */
final class ConsumerTemplatesTest extends TestCase {

	/**
	 * The kit.
	 */
	private const KIT = __DIR__ . '/../..';

	/**
	 * An app made by `init`.
	 *
	 * @return string Its root.
	 */
	private static function app(): string {
		$root = TempDir::create();
		$done = Init::run(
			$root,
			array(
				'name'      => 'Plantilla',
				'namespace' => 'Pla',
				'prefix'    => 'pla',
				'slug'      => 'plantilla',
			)
		);
		self::assertSame( array(), $done );
		return $root;
	}

	/**
	 * A JSON file, decoded.
	 *
	 * @param string $path The file.
	 * @return array<mixed> What it holds.
	 */
	private static function json( string $path ): array {
		$json = json_decode( (string) file_get_contents( $path ), true, 512, JSON_THROW_ON_ERROR );
		self::assertIsArray( $json );
		return $json;
	}

	/**
	 * R-12.1: the templates are the fragment and what `init` writes; the
	 * manifest is valid against the schema and the Makefile passes `make -n`
	 * with the kit's common.mk, reading the mount from the manifest.
	 */
	public function test_templates_are_valid(): void {
		$templates = TempDir::files( Init::TEMPLATES );
		$this->assertSame( array( '.github', '.github/dependabot.yml', '.github/workflows', '.github/workflows/ci.yml', '.github/workflows/dependabot-auto-merge.yml', '.github/zizmor.yml', 'Makefile', 'composer.json', 'snippet-app.json' ), array_keys( $templates ) );
		$this->assertSame( array( 'composer.json' ), array_values( array_diff( array_keys( $templates ), Init::FILES, array( '.github', '.github/workflows' ) ) ) );
		self::json( Init::TEMPLATES . '/composer.json' );

		$root = self::app();
		$this->assertSame( array(), ( new ManifestValidator( (string) file_get_contents( ManifestValidator::SCHEMA ) ) )->validate( 'snippet-app.json', (string) file_get_contents( $root . '/snippet-app.json' ) ) );
		$this->assertDoesNotMatchRegularExpression( '/\{\{[A-Za-z_]+\}\}/', implode( '', TempDir::files( $root ) ), 'init sustituye cada marcador' );

		TempDir::write( $root . '/vendor/ateeducacion/wp-snippet-app-kit/make/common.mk', (string) file_get_contents( self::KIT . '/make/common.mk' ) );
		$run = Process::run( array( 'make', '--no-print-directory', '-n', 'test' ), $root );
		$this->assertSame( array( 0, '' ), array( $run['code'], $run['stderr'] ) );
		$this->assertStringContainsString( 'npx @wordpress/env@' . Pinned::version( 'WP_ENV_VERSION' ) . ' run tests-cli --env-cwd="wp-content/pla-dev" ', $run['stdout'] );
	}

	/**
	 * R-15.1: the fragment installs the kit from its GitHub repository, as a
	 * `vcs` repository, at `^1.0`, with the tools app-ci.yml runs: those of
	 * the app it tests in the kit's CI.
	 */
	public function test_composer_fragment(): void {
		$fragment = self::json( Init::TEMPLATES . '/composer.json' );
		$this->assertSame(
			array(
				array(
					'type' => 'vcs',
					'url'  => 'https://github.com/ateeducacion/wp-snippet-app-kit',
				),
			),
			$fragment['repositories']
		);
		$this->assertIsArray( $fragment['require-dev'] );
		$this->assertSame( '^1.0', $fragment['require-dev']['ateeducacion/wp-snippet-app-kit'] );
		$this->assertArrayNotHasKey( 'require', $fragment, 'el kit es de desarrollo: no llega a producción' );

		$fixture = self::json( self::KIT . '/tests/fixtures/apps/ci/composer.json' );
		$this->assertIsArray( $fixture['require-dev'] );
		$this->assertSame( array_diff_key( $fixture['require-dev'], array( 'ateeducacion/wp-snippet-app-kit' => 1 ) ), array_diff_key( $fragment['require-dev'], array( 'ateeducacion/wp-snippet-app-kit' => 1 ) ) );
		$plugins = array( 'dealerdirect/phpcodesniffer-composer-installer' => true );
		$this->assertSame( array( 'allow-plugins' => $plugins ), $fixture['config'] );
		$this->assertSame(
			array(
				'platform'      => array( 'php' => '8.3.0' ),
				'allow-plugins' => $plugins,
			),
			$fragment['config'],
			'la plataforma, en 8.3 (ADR-0006)'
		);
	}

	/**
	 * R-10.4, R-10.5: ci.yml calls app-ci.yml by the tag of this version of
	 * the kit (ReleaseTest keeps it equal to KIT_WORKFLOW_VERSION of
	 * app-ci.yml), without secrets, with
	 * read-only permissions and with its job named `ci`; zizmor lets a tag
	 * through for the kit's workflow and nothing else.
	 */
	public function test_ci(): void {
		$yaml = (string) file_get_contents( self::app() . '/.github/workflows/ci.yml' );
		$this->assertSame( 1, substr_count( $yaml, 'uses:' ) );
		$this->assertStringContainsString( "\n  ci:\n    uses: ateeducacion/wp-snippet-app-kit/.github/workflows/app-ci.yml@v" . Init::VERSION . "\n    permissions:\n      contents: read\n", $yaml );
		$this->assertStringContainsString( "\n  summary:\n    name: summary\n    if: always()\n    needs: [ci]\n", $yaml, 'la regla de la rama exige el resumen, y agregar no puede dar verde si un job falla' );
		$this->assertStringContainsString( "\npermissions: {}\n", $yaml );
		$this->assertStringNotContainsString( 'secrets', $yaml );

		$zizmor = (string) file_get_contents( Init::TEMPLATES . '/.github/zizmor.yml' );
		$this->assertStringEndsWith( "\nrules:\n  unpinned-uses:\n    config:\n      policies:\n        ateeducacion/wp-snippet-app-kit/.github/workflows/app-ci.yml: ref-pin\n", $zizmor );
	}

	/**
	 * R-12.3: run the generated gate for every possible result of the called workflow.
	 */
	public function test_summary_requires_success(): void {
		$root = self::app();
		$yaml = (string) file_get_contents( $root . '/.github/workflows/ci.yml' );
		$this->assertStringContainsString( 'CI: ${{ needs.ci.result }}', $yaml );
		$this->assertSame( 1, preg_match( '/^        run: \|\n((?:          [^\n]+\n)+)/m', $yaml, $script ) );
		foreach ( array( 'success', 'failure', 'cancelled', 'skipped', '' ) as $result ) {
			$run = Process::run(
				array( 'bash', '-e', '-c', $script[1] ?? '' ),
				$root,
				array(
					'CI'                  => $result,
					'GITHUB_STEP_SUMMARY' => $root . '/summary.md',
				)
			);
			$this->assertSame( 'success' === $result ? 0 : 1, $run['code'], $result . $run['stderr'] );
		}
	}

	/**
	 * R-12.2: Dependabot looks at Composer and the actions every day, and the
	 * kit does not wait the cooldown of the rest.
	 */
	public function test_dependabot(): void {
		$yaml = (string) file_get_contents( Init::TEMPLATES . '/.github/dependabot.yml' );
		foreach ( array( 'composer', 'github-actions' ) as $ecosystem ) {
			$this->assertStringContainsString( "  - package-ecosystem: {$ecosystem}\n    directory: /\n    schedule:\n      interval: daily\n    cooldown:\n      default-days: 7\n      exclude:\n        - ateeducacion/wp-snippet-app-kit*\n", $yaml );
		}
		$this->assertSame( 2, substr_count( $yaml, 'package-ecosystem:' ) );
	}

	/**
	 * R-12.2: only a Dependabot PR is looked at, with fetch-metadata pinned
	 * by commit, and only a patch version of the kit, under either of its two
	 * names and alone, is queued with `gh pr merge --auto --squash`, which
	 * still waits for what the branch rule asks.
	 */
	public function test_auto_merge(): void {
		$yaml = (string) file_get_contents( Init::TEMPLATES . '/.github/workflows/dependabot-auto-merge.yml' );
		$this->assertStringContainsString( "\non: pull_request\n", $yaml, 'pull_request_target daría escritura al código del PR' );
		$this->assertStringContainsString( "\npermissions: {}\n", $yaml );
		$this->assertStringContainsString( "    if: github.event.pull_request.user.login == 'dependabot[bot]'\n", $yaml );
		$this->assertStringContainsString( "    permissions:\n      contents: write\n      pull-requests: write\n", $yaml );
		$this->assertMatchesRegularExpression( '/\n      - id: metadata\n        uses: dependabot\/fetch-metadata@[0-9a-f]{40} # v\d+\.\d+\.\d+\n/', $yaml );
		$this->assertStringContainsString(
			"        if: >-\n          contains(fromJSON('[\"ateeducacion/wp-snippet-app-kit\", \"ateeducacion/wp-snippet-app-kit/.github/workflows/app-ci.yml\"]'), steps.metadata.outputs.dependency-names)\n          && steps.metadata.outputs.update-type == 'version-update:semver-patch'\n        run: gh pr merge --auto --squash \"\$PR\"\n",
			$yaml
		);
		$this->assertSame( 1, substr_count( $yaml, 'run: ' ) );
		$this->assertStringNotContainsString( 'secrets', $yaml );
	}
}
