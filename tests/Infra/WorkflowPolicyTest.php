<?php
/**
 * Policy of the kit's GitHub Actions configuration (R-4.7.3, R-14.1 to R-14.4).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Infra;

use PHPUnit\Framework\TestCase;
use SnippetAppKit\Tests\Support\Process;
use SnippetAppKit\Tests\Support\TempDir;

/**
 * Workflows pin their actions, limit their permissions and time, and run the gates.
 */
final class WorkflowPolicyTest extends TestCase {

	private const DIR = __DIR__ . '/../../.github';

	/**
	 * Workflows without workflow-level concurrency: release.yml must not be
	 * cancelled and app-ci.yml gets it from its caller (R-14.1).
	 */
	private const NO_CONCURRENCY = array( 'release.yml', 'app-ci.yml' );

	/**
	 * The workflow files.
	 *
	 * @return array<string, string> File name => content.
	 */
	private static function workflows(): array {
		$workflows = array();
		foreach ( (array) glob( self::DIR . '/workflows/*.yml' ) as $path ) {
			$workflows[ basename( (string) $path ) ] = (string) file_get_contents( (string) $path );
		}
		return $workflows;
	}

	/**
	 * The jobs of a workflow.
	 *
	 * @param string $yaml Workflow content.
	 * @return array<string, string> Job id => its block of text.
	 */
	public static function jobs( string $yaml ): array {
		$parts  = explode( "\njobs:\n", $yaml, 2 );
		$blocks = preg_split( '/^  (?=[A-Za-z0-9_-]+:)/m', $parts[1] ?? '' );
		$jobs   = array();
		foreach ( false === $blocks ? array() : $blocks as $block ) {
			if ( 1 === preg_match( '/^([A-Za-z0-9_-]+):/', $block, $m ) ) {
				$jobs[ $m[1] ] = $block;
			}
		}
		return $jobs;
	}

	/**
	 * The job splitter sees every job id, with capitals or a comment after it.
	 */
	public function test_job_splitter(): void {
		$this->assertSame( array( 'lint', 'Build' ), array_keys( self::jobs( "on: push\njobs:\n  lint: # PHPCS\n    runs-on: x\n  Build:\n    runs-on: y\n" ) ) );
	}

	/**
	 * `uses:` references that are not pinned to a full SHA or digest with the version in a comment.
	 *
	 * @param string $yaml Workflow content.
	 * @return list<string> Offending references.
	 */
	public static function unpinned( string $yaml ): array {
		preg_match_all( '/^\s*(?:-\s+)?uses:\s*(\S+)(.*)$/m', $yaml, $matches, PREG_SET_ORDER );
		$bad = array();
		foreach ( $matches as $match ) {
			$pinned = 1 === preg_match( '~^(\./|[\w.-]+/[\w./-]+@[0-9a-f]{40}$|docker://[\w./:-]+@sha256:[0-9a-f]{64}$)~', $match[1] );
			$local  = str_starts_with( $match[1], './' );
			if ( ! $pinned || ( ! $local && 1 !== preg_match( '/^\s+#\s*\S+/', $match[2] ) ) ) {
				$bad[] = $match[1];
			}
		}
		return $bad;
	}

	/**
	 * The pin checker rejects tags, short SHAs and pins without a version comment.
	 */
	public function test_pin_checker(): void {
		$sha  = str_repeat( 'a', 40 );
		$yaml = "steps:\n      - uses: actions/checkout@v7\n      - uses: actions/checkout@abc123 # v7\n      - uses: actions/checkout@{$sha}\n"
			. "      - uses: actions/checkout@{$sha} # v7.0.1\n      - uses: ./local\n        uses: docker://img:1@sha256:" . str_repeat( 'b', 64 ) . " # 1\n";
		$this->assertSame( array( 'actions/checkout@v7', 'actions/checkout@abc123', "actions/checkout@{$sha}" ), self::unpinned( $yaml ) );
	}

	/**
	 * R-14.1: pinned actions, least privilege, time limits and cancellable concurrency.
	 */
	public function test_every_workflow_follows_the_policy(): void {
		$workflows = self::workflows();
		$this->assertArrayHasKey( 'ci.yml', $workflows );
		foreach ( $workflows as $name => $yaml ) {
			$this->assertSame( array(), self::unpinned( $yaml ), "{$name}: acciones sin fijar por SHA" );
			$this->assertMatchesRegularExpression( '/^permissions: \{\}$/m', $yaml, "{$name}: permisos del workflow" );
			if ( in_array( $name, self::NO_CONCURRENCY, true ) ) {
				$this->assertDoesNotMatchRegularExpression( '/^concurrency:/m', $yaml, $name );
			} else {
				$this->assertMatchesRegularExpression( '/^concurrency:\n(?:  .*\n)*  cancel-in-progress: true$/m', $yaml, "{$name}: concurrencia" );
			}
			foreach ( self::jobs( $yaml ) as $job => $block ) {
				$this->assertMatchesRegularExpression( '/^    permissions:/m', $block, "{$name}: {$job} sin permissions" );
				if ( 1 === preg_match( '/^    uses: /m', $block ) ) {
					// GitHub takes no timeout-minutes on a job that calls a
					// reusable workflow: the called jobs have theirs.
					$this->assertDoesNotMatchRegularExpression( '/^    timeout-minutes:/m', $block, "{$name}: {$job}" );
				} else {
					$this->assertMatchesRegularExpression( '/^    timeout-minutes: \d+$/m', $block, "{$name}: {$job} sin timeout-minutes" );
				}
				$this->assertSame( substr_count( $block, 'uses: actions/checkout@' ), substr_count( $block, 'persist-credentials: false' ), "{$name}: {$job}: cada checkout lleva persist-credentials: false" );
			}
		}
	}

	/**
	 * R-15.2, R-15.3: a tag v* is checked, on the commit it was pushed with,
	 * against the CHANGELOG and, for a patch, against the golden fixtures;
	 * then the gate of ci.yml runs on it,
	 * with each secret ci.yml reads passed by name, and only then does the
	 * one job that writes create the Release.
	 */
	public function test_release(): void {
		$workflows = self::workflows();
		$yaml      = $workflows['release.yml'];
		$jobs      = self::jobs( $yaml );
		$this->assertStringContainsString( "\non:\n  push:\n    tags: ['v*']\n\npermissions: {}\n", $yaml );
		$this->assertSame( array( 'check', 'gate', 'publish' ), array_keys( $jobs ) );
		$this->assertStringContainsString( "      - run: php scripts/release.php \"\$TAG\" > /dev/null\n        env:\n          TAG: \${{ github.ref_name }}\n", $jobs['check'] );
		foreach ( array( 'check', 'publish' ) as $job ) {
			$this->assertStringContainsString( "          ref: \${{ github.sha }}\n", $jobs[ $job ], "{$job}: el commit de la etiqueta, no lo que apunte ahora" );
		}
		$this->assertStringContainsString( "    needs: [check]\n", $jobs['gate'] );
		$this->assertStringContainsString( '    uses: ./.github/workflows/ci.yml', $jobs['gate'] );
		$this->assertStringContainsString( "    needs: [gate]\n", $jobs['publish'] );
		$this->assertStringContainsString( "php scripts/release.php \"\$TAG\" > \"\$RUNNER_TEMP/notes.md\"\n          gh release create \"\$TAG\" --repo \"\$GITHUB_REPOSITORY\" --verify-tag --title \"\$TAG\" --notes-file \"\$RUNNER_TEMP/notes.md\"\n", $jobs['publish'] );
		$this->assertSame( array( 'publish' ), array_keys( array_filter( $jobs, static fn ( string $job ): bool => str_contains( $job, 'write' ) ) ) );
		$this->assertStringNotContainsString( 'inherit', $yaml );

		$ci = $workflows['ci.yml'];
		$this->assertSame( 4, preg_match_all( '/secrets\.([A-Z_]+)/', $ci, $read ) > 0 ? count( array_unique( $read[1] ) ) : 0 );
		foreach ( array_unique( $read[1] ) as $secret ) {
			$this->assertStringContainsString( "      {$secret}:\n        required: false\n", $ci );
			$this->assertStringContainsString( "      {$secret}: \${{ secrets.{$secret} }}\n", $jobs['gate'] );
		}
	}

	/**
	 * R-14.2, R-2.1.2, R-6.7, R-13.1.3, R-12.1: the CI jobs of this milestone,
	 * the PHP and Code Snippets matrices, the coverage union, actionlint and
	 * zizmor over the repository and over what `init` writes, and the summary.
	 */
	public function test_ci_runs_the_gates(): void {
		$ci   = self::workflows()['ci.yml'] ?? '';
		$jobs = self::jobs( $ci );
		foreach ( array( 'matrix', 'golden', 'wordpress', 'verify', 'consumers', 'app-ci', 'workflows', 'summary' ) as $job ) {
			$this->assertArrayHasKey( $job, $jobs );
		}
		$this->assertStringContainsString( "    uses: ./.github/workflows/app-ci.yml # zizmor: ignore[self-repository]\n    with:\n      path: tests/fixtures/apps/ci\n", $jobs['app-ci'] );
		$this->assertStringContainsString( "php: ['8.3', '8.4', '8.5', '8.6']", $jobs['matrix'] );
		$this->assertStringContainsString( 'php -l bin/snippet-app', $jobs['matrix'] );
		$this->assertStringContainsString( 'vendor/bin/phpunit --testsuite=unit,cli', $jobs['matrix'] );
		$this->assertStringContainsString( "php: ['8.3', '8.4', '8.5', '8.6']", $jobs['golden'] );
		$this->assertStringContainsString( 'vendor/bin/phpunit --testsuite=golden', $jobs['golden'] );
		foreach ( array( "code-snippets: ['3.9.6', '4.2.0']", '--xdebug=coverage', 'wp plugin get code-snippets --field=version)" = "$CODE_SNIPPETS"', 'wp core version)" = "$(jq -r \'.core', '-c phpunit.wordpress.xml.dist --coverage-php', '-c phpunit.wordpress.xml.dist --path-coverage', 'scripts/mutation.php --wordpress', 'actions/upload-artifact' ) as $step ) {
			$this->assertStringContainsString( $step, $jobs['wordpress'], "job de WordPress: {$step}" );
		}
		preg_match( '/^    needs: \[(.*)\]$/m', $jobs['verify'], $needs );
		$this->assertSame( array( 'wordpress' ), explode( ', ', $needs[1] ?? '' ) );
		foreach ( array( 'actions/download-artifact', 'scripts/coverage-rebase.php', 'phpcov merge --php build/coverage/lines.cov', 'phpcov merge --php build/coverage/paths.cov', 'coverage-gate.php build/coverage/unit.cov --only=src/Build,src/Manifest,src/Cli --min=lines:98,methods:98 || status=1', 'coverage-gate.php build/coverage/paths/unit.cov --only=src/Build,src/Manifest --metrics=lines,methods,branches || status=1', 'coverage-gate.php build/coverage/lines.cov --min=lines:98,methods:98 || status=1', 'coverage-gate.php build/coverage/paths.cov --metrics=lines,branches,paths --min=lines:98,branches:95,paths:0 || status=1', 'exit "$status"' ) as $step ) {
			$this->assertStringContainsString( $step, $jobs['verify'], "verify: {$step}" );
		}
		foreach ( array( 'phpcs', 'phpmd', 'phpstan', 'coverage: pcov', 'zend_extension=xdebug', 'xdebug.mode=coverage', '--path-coverage', '-c phpunit.xdebug.xml.dist', 'scripts/coverage-gate.php', 'infection', 'scripts/mutation.php', 'check-public' ) as $gate ) {
			$this->assertStringContainsString( $gate, $jobs['verify'], "verify: {$gate}" );
		}
		// The baseline of the named mutants runs every suite on the checkout,
		// and Infection mutates src/ in place, which can leave files behind.
		$this->assertLessThan( (int) strpos( $jobs['verify'], 'vendor/bin/infection' ), (int) strpos( $jobs['verify'], 'php scripts/mutation.php' ), 'los mutantes con nombre van antes que Infection' );
		$this->assertStringContainsString( 'rhysd/actionlint', $jobs['workflows'] );
		$this->assertStringContainsString( 'zizmorcore/zizmor-action', $jobs['workflows'] );
		foreach ( array( 'cd build/consumer', '../../bin/snippet-app init ', 'args: -color build/consumer/.github/workflows/ci.yml build/consumer/.github/workflows/dependabot-auto-merge.yml', "online-audits: false\n          inputs: build/consumer\n          config: build/consumer/.github/zizmor.yml\n" ) as $step ) {
			$this->assertStringContainsString( $step, $jobs['workflows'], "workflows: lo que escribe init (R-12.1): {$step}" );
		}
		$this->assertStringContainsString( 'if: always()', $jobs['summary'] );
		$this->assertStringContainsString( 'GITHUB_STEP_SUMMARY', $jobs['summary'] );
		foreach ( array_keys( $jobs ) as $job ) {
			if ( 'summary' !== $job ) {
				$this->assertMatchesRegularExpression( '/^    needs: \[.*\b' . $job . '\b.*\]$/m', $jobs['summary'], "summary no espera a {$job}" );
			}
		}
		$this->assertStringContainsString( 'actions/dependency-review-action', self::workflows()['dependency-review.yml'] ?? '' );
		$this->assertMatchesRegularExpression( '/^on:\n  pull_request:/m', self::workflows()['dependency-review.yml'] ?? '' );
	}

	/**
	 * R-14.3, R-4.7.3: `consumers` generates, with the kit of the checkout,
	 * the bundles of each app's main; it fails only for an app that has
	 * migrated; the private app comes from secrets, which forks do not get,
	 * and prints no content.
	 */
	public function test_consumers(): void {
		$ci  = self::workflows()['ci.yml'] ?? '';
		$job = self::jobs( $ci )['consumers'] ?? '';
		$this->assertStringContainsString( 'app: [dotaciones, eventos, formacion, procedimientos, psicologia-educativa, privado]', $job );
		foreach ( array( 'dotaciones', 'eventos', 'formacion', 'procedimientos', 'psicologia-educativa' ) as $app ) {
			$this->assertFileExists( __DIR__ . "/../fixtures/consumers/{$app}/snippet-app.json", "consumers: {$app} sin manifiesto de reserva" );
		}
		foreach ( array( "format('ateeducacion/wp-{0}', matrix.app)", 'ref: main', 'composer config platform.php 8.3.0', '\'{"type": "path", "url": "../kit"', 'cmp -s', '[ "$migrated" = no ] || [ "$code" = 0 ]', 'GITHUB_STEP_SUMMARY' ) as $step ) {
			$this->assertStringContainsString( $step, $job, "consumers: {$step}" );
		}
		foreach ( array( "HAS_PRIVATE_TOKEN: \${{ secrets.CONSUMERS_TOKEN != '' }}", "if: matrix.app != 'privado' || env.HAS_PRIVATE_TOKEN == 'true'", "token: \${{ matrix.app == 'privado' && secrets.CONSUMERS_TOKEN || github.token }}", "matrix.app == 'privado' && secrets.CONSUMERS_PRIVATE_REPO", "if [ \"\$APP\" = privado ]; then\n            log=/dev/null", "composer require --dev --no-interaction --no-progress 'ateeducacion/wp-snippet-app-kit:*@dev' > \"\$log\" 2>&1", 'vendor/bin/snippet-app bundle > "$log" 2> "$RUNNER_TEMP/diagnostics"', "if [ \"\$APP\" != privado ]; then\n            cat \"\$RUNNER_TEMP/diagnostics\"" ) as $private ) {
			$this->assertStringContainsString( $private, $job, "consumers, aplicativo privado: {$private}" );
		}
		$this->assertSame( 2, substr_count( $job, 'secrets.CONSUMERS_TOKEN' ), 'el token solo llega al paso que clona' );
		$this->assertDoesNotMatchRegularExpression( '/^ +[A-Z_]+: \$\{\{ secrets\.[A-Z_]+ \}\}$/m', $job, 'ningún secreto entra entero en el entorno' );
		$this->assertDoesNotMatchRegularExpression( '/\bdiff\b/', $job, 'consumers no imprime diferencias (R-4.7.3)' );
		$this->assertStringNotContainsString( 'pull_request_target', $ci, 'los PR desde forks no reciben secretos' );
	}

	/**
	 * The run script of a step, without its indentation.
	 *
	 * @param string $job  Block of the job.
	 * @param string $step Name of the step.
	 * @return string The script, or '' if the step has none.
	 */
	private static function script( string $job, string $step ): string {
		preg_match( '/^      - name: ' . preg_quote( $step, '/' ) . '\n        run: \|\n((?:          .*\n)+)/m', $job, $match );
		return (string) preg_replace( '/^ {10}/m', '', $match[1] ?? '' );
	}

	/**
	 * R-10.1 to R-10.4 and R-10.6: app-ci.yml is called with typed inputs documented in
	 * the README, has the jobs lint and test, runs every gate of an app with
	 * the make targets and needs no secrets.
	 */
	public function test_app_ci(): void {
		$yaml   = self::workflows()['app-ci.yml'] ?? '';
		$readme = (string) file_get_contents( __DIR__ . '/../../README.md' );
		$this->assertMatchesRegularExpression( '/^on:\n  workflow_call:\n    inputs:\n/m', $yaml );
		foreach ( array(
			'php-version' => array( "'8.3'", '8.3' ),
			'runner'      => array( 'ubuntu-latest', 'ubuntu-latest' ),
			'path'        => array( "'.'", '.' ),
		) as $input => list( $yaml_default, $readme_default ) ) {
			$this->assertMatchesRegularExpression( '/^      ' . $input . ':\n        description: .+\n        type: string\n        default: ' . preg_quote( $yaml_default, '/' ) . '$/m', $yaml, "entrada {$input}" );
			$this->assertStringContainsString( "| `{$input}` | `string` | `{$readme_default}` |", $readme, "README: entrada {$input}" );
		}
		$jobs = self::jobs( $yaml );
		$this->assertSame( array( 'lint', 'test' ), array_keys( $jobs ), 'los nombres de los jobs son contrato (R-10.3)' );
		foreach ( $jobs as $job => $block ) {
			$this->assertStringContainsString( "    name: {$job}\n", $block );
			$this->assertStringContainsString( "        working-directory: \${{ inputs.path }}\n", $block );
			$this->assertStringContainsString( "if: runner.environment != 'github-hosted'", $block, "{$job}: Composer en un runner propio" );
			$this->assertStringContainsString( '= "$(curl -fsS https://composer.github.io/installer.sig)" ] || {', $block, "{$job}: el instalador de Composer se comprueba con su firma" );
		}
		foreach ( array( 'composer validate --no-check-publish', 'make lint', 'make phpmd', "-name '*.php' -print0 | xargs -0 -n1 php -d display_errors=stderr -l", 'vendor/bin/snippet-app bundle --check', 'php-version: ${{ steps.manifest.outputs.php }}', '"bundles"], "output"', 'php -d display_errors=stderr -l "$bundle"' ) as $step ) {
			$this->assertStringContainsString( $step, $jobs['lint'], "lint: {$step}" );
		}
		foreach ( array( "node-version: '22'", 'run: make up', 'run: make coverage && test -s coverage.xml', 'path: ${{ inputs.path }}/coverage.xml', 'if-no-files-found: error' ) as $step ) {
			$this->assertStringContainsString( $step, $jobs['test'], "test: {$step}" );
		}
		$this->assertDoesNotMatchRegularExpression( '/- if: .*\n        uses: actions\/setup-node@/', $jobs['test'], 'Node 22 también en un runner propio (ADR-0008)' );
		$this->assertStringNotContainsString( 'secrets.', $yaml, 'app-ci.yml no necesita secretos (R-10.4)' );
		$this->assertSame( 2, substr_count( $yaml, "runs-on: \${{ github.event_name == 'pull_request' && github.event.pull_request.head.repo.full_name != github.repository && 'ubuntu-latest' || inputs.runner }}" ), 'Los dos jobs usan runners de GitHub en forks.' );
		$this->assertSame( 2, substr_count( $yaml, "COMPOSER_AUTH: '{\"github-oauth\": {\"github.com\": \"\${{ github.token }}\"}}'" ), 'Composer lee el kit de la API de GitHub con el token del job (ADR-0002)' );

		// R-10.6: one opt-in target in the provisioned environment.
		$test     = $jobs['test'];
		$template = (string) file_get_contents( __DIR__ . '/../../templates/consumer/Makefile' );
		$this->assertMatchesRegularExpression( '/^      wp-env-checks:\n        description: .+\n        type: boolean\n        default: false$/m', $yaml );
		$this->assertStringContainsString( '| `wp-env-checks` | `boolean` | `false` |', $readme );
		$this->assertSame( 1, substr_count( $test, 'run: make up' ) );
		$this->assertSame( 1, substr_count( $test, '          make check-wp-env' ) );
		$this->assertMatchesRegularExpression( '/id: up\n        run: make up\n      - name: make check-wp-env\n        if: inputs.wp-env-checks\n        run: \|\n          test ! -e check-wp-env [^\n]+\n          make check-wp-env\n.*run: make coverage && test -s coverage\.xml\n.*- name: make down\n/s', $test );
		$this->assertStringContainsString( "if: always() && (steps.up.outcome == 'success' || steps.up.outcome == 'failure' || steps.up.outcome == 'cancelled')\n        run: make down", $test );
		$this->assertStringNotContainsString( 'continue-on-error', $test );
		$this->assertStringContainsString( "path: tests/fixtures/apps/ci\n      wp-env-checks: true\n", self::workflows()['ci.yml'] );
		$this->assertSame( "PLUGIN_CHECK_SLUG = aci-test\n\n" . $template . "\n.PHONY: check-wp-env\ncheck-wp-env: check-plugin check-snippets\n", file_get_contents( __DIR__ . '/../fixtures/apps/ci/Makefile' ) );
	}

	/**
	 * R-10.5: each job starts by comparing the kit Composer installed with the
	 * workflow's version, fails with what to update when it is older, and lets
	 * a branch or a path repository through with a notice.
	 */
	public function test_app_ci_checks_the_kit_version(): void {
		$yaml = self::workflows()['app-ci.yml'] ?? '';
		$jobs = self::jobs( $yaml );
		$this->assertSame( 1, preg_match( "/^  KIT_WORKFLOW_VERSION: '(\\d+\\.\\d+\\.\\d+)'$/m", $yaml, $version ) );
		$script = self::script( $jobs['lint'] ?? '', 'Versión del kit' );
		$this->assertStringContainsString( 'composer show ateeducacion/wp-snippet-app-kit --format=json', $script );
		$this->assertSame( $script, self::script( $jobs['test'] ?? '', 'Versión del kit' ), 'los dos jobs comprueban lo mismo' );
		foreach ( $jobs as $job => $block ) {
			$start = (int) strpos( $block, '- name: Versión del kit' );
			$this->assertSame( array(), array_filter( array( 'make ', 'snippet-app', 'composer validate' ), static fn ( string $step ): bool => false !== strpos( substr( $block, 0, $start ), $step ) ), "{$job}: la versión se comprueba antes que nada" );
		}
		$bin = TempDir::project( array( 'composer' => "#!/bin/sh\nprintf '{\"versions\": [\"%s\"]}' \"\$INSTALLED_KIT\"\n" ) );
		chmod( $bin . '/composer', 0755 );
		symlink( PHP_BINARY, $bin . '/php' );
		$workflow              = $version[1] ?? '';
		list( $major, $minor ) = array_map( 'intval', explode( '.', $workflow ) );
		$older                 = 0 === $minor ? ( $major - 1 ) . '.99.0' : "{$major}." . ( $minor - 1 ) . '.0';
		foreach ( array(
			$workflow               => '',
			"v{$workflow}"          => '',
			( $major + 1 ) . '.0.0' => '',
			'dev-main'              => '::notice::',
			'1.0.x-dev'             => '::notice::',
			"v{$older}"             => '::error::',
		) as $installed => $annotation ) {
			$run = Process::run(
				array( 'bash', '-e', '-c', $script ),
				null,
				array(
					'PATH'                 => $bin . ':/usr/bin:/bin',
					'KIT_WORKFLOW_VERSION' => $workflow,
					'INSTALLED_KIT'        => (string) $installed,
				)
			);
			$this->assertSame( '::error::' === $annotation ? 1 : 0, $run['code'], "{$installed}: {$run['stdout']}{$run['stderr']}" );
			$this->assertSame( $annotation, substr( $run['stdout'], 0, strlen( $annotation ) ), (string) $installed );
			if ( '' === $annotation ) {
				$this->assertSame( '', $run['stdout'], (string) $installed );
			}
		}
		$this->assertStringContainsString( "Composer ha instalado la v{$older}. Actualice el kit con composer update ateeducacion/wp-snippet-app-kit", $run['stdout'] );
	}

	/**
	 * R-11.2, R-11.1: every week, a workflow updates the skills of skills/
	 * from their origin, keeps a license with each one, checks the license and
	 * the provenance with the unit test, opens a pull request when something
	 * changed and dispatches its CI, which GITHUB_TOKEN can trigger only as
	 * workflow_dispatch.
	 */
	public function test_skills_update(): void {
		$workflows = self::workflows();
		$yaml      = $workflows['update-skills.yml'] ?? '';
		$this->assertMatchesRegularExpression( "/^on:\n  schedule:\n    - cron: '\\d+ \\d+ \\* \\* [0-6]'\n/m", $yaml, 'una vez por semana' );
		$this->assertStringContainsString( 'uses: erseco/update-agent-skills@', $yaml );
		$this->assertStringContainsString( "        with:\n          dir: skills\n", $yaml );
		$this->assertStringContainsString( "- id: pr\n        if: steps.update.outputs.changed == 'true'\n        uses: peter-evans/create-pull-request@", $yaml );
		$this->assertMatchesRegularExpression( '/^    permissions:\n      actions: write\n      contents: write\n      pull-requests: write\n/m', $yaml, 'el CI se dispara con el token del job: sin PAT ni GitHub App' );
		$this->assertStringNotContainsString( 'secrets.', $yaml );
		// In this order: update, license, the test, the pull request, its CI.
		$steps    = array(
			'uses: erseco/update-agent-skills@',
			'name: Licencias de las skills',
			'uses: shivammathur/setup-php@',
			'vendor/bin/phpunit --testsuite=unit --filter=SkillsTest',
			'uses: peter-evans/create-pull-request@',
			'name: Disparar el CI del PR',
		);
		$previous = 0;
		foreach ( $steps as $step ) {
			$position = strpos( $yaml, $step );
			$this->assertNotFalse( $position, $step );
			$this->assertGreaterThan( $previous, (int) $position, "{$step} va después del paso anterior" );
			$previous = (int) $position;
		}
		$this->assertStringContainsString( "run: bash scripts/skills-license.sh\n", $yaml );
		$this->assertStringContainsString( "          php-version: '8.3'\n          coverage: none\n          tools: composer:v2\n", $yaml );
		$this->assertMatchesRegularExpression( "/- if: steps\\.pr\\.outputs\\.pull-request-number != ''\n        name: Disparar el CI del PR\n        env:\n          GH_TOKEN: \\\$\\{\\{ github\\.token \\}\\}\n        run: gh workflow run ci\\.yml --ref deps\/skills-update\n/", $yaml );
		$this->assertMatchesRegularExpression( '/^  workflow_dispatch:$/m', $workflows['ci.yml'] ?? '', 'ci.yml se puede disparar a mano (ADR-0020)' );
	}

	/**
	 * R-14.4: Dependabot checks Composer and the actions every week, in groups.
	 */
	public function test_dependabot(): void {
		$config = (string) file_get_contents( self::DIR . '/dependabot.yml' );
		foreach ( array( 'composer', 'github-actions' ) as $ecosystem ) {
			$this->assertMatchesRegularExpression( "/- package-ecosystem: {$ecosystem}\n(?:    .*\n)*?      interval: weekly\n(?:    .*\n)*?    groups:/", $config, $ecosystem );
		}
	}
}
