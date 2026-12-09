<?php
/**
 * Policy of the kit's GitHub Actions configuration (R-4.7.3, R-14.1 to R-14.4).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Infra;

use PHPUnit\Framework\TestCase;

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
				$this->assertMatchesRegularExpression( '/^    timeout-minutes: \d+$/m', $block, "{$name}: {$job} sin timeout-minutes" );
				$this->assertSame( substr_count( $block, 'uses: actions/checkout@' ), substr_count( $block, 'persist-credentials: false' ), "{$name}: {$job}: cada checkout lleva persist-credentials: false" );
			}
		}
	}

	/**
	 * R-14.2, R-2.1.2, R-6.7, R-13.1.3: the CI jobs of this milestone, the PHP
	 * and Code Snippets matrices, the coverage union and the summary.
	 */
	public function test_ci_runs_the_gates(): void {
		$ci   = self::workflows()['ci.yml'] ?? '';
		$jobs = self::jobs( $ci );
		foreach ( array( 'matrix', 'golden', 'wordpress', 'verify', 'consumers', 'workflows', 'summary' ) as $job ) {
			$this->assertArrayHasKey( $job, $jobs );
		}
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
		foreach ( array( 'actions/download-artifact', 'scripts/coverage-rebase.php', 'phpcov merge --php build/coverage/lines.cov', 'phpcov merge --php build/coverage/paths.cov', 'coverage-gate.php build/coverage/lines.cov', 'coverage-gate.php build/coverage/paths/unit.cov --metrics=lines,methods,branches,paths --except=src/Dev/CodeSnippets.php,src/Dev/load.php', 'coverage-gate.php build/coverage/paths.cov' ) as $step ) {
			$this->assertStringContainsString( $step, $jobs['verify'], "verify: {$step}" );
		}
		foreach ( array( 'phpcs', 'phpmd', 'phpstan', 'coverage: pcov', 'zend_extension=xdebug', 'xdebug.mode=coverage', '--path-coverage', 'scripts/coverage-gate.php', '--only=src/Build,src/Manifest,src/Cli', 'infection', 'scripts/mutation.php', 'scripts/check-public.php' ) as $gate ) {
			$this->assertStringContainsString( $gate, $jobs['verify'], "verify: {$gate}" );
		}
		$this->assertStringContainsString( 'rhysd/actionlint', $jobs['workflows'] );
		$this->assertStringContainsString( 'zizmorcore/zizmor-action', $jobs['workflows'] );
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
		$this->assertStringContainsString( 'app: [eventos, formacion, procedimientos, psicologia-educativa, privado]', $job );
		foreach ( array( 'eventos', 'formacion', 'procedimientos', 'psicologia-educativa' ) as $app ) {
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
	 * R-14.4: Dependabot checks Composer and the actions every week, in groups.
	 */
	public function test_dependabot(): void {
		$config = (string) file_get_contents( self::DIR . '/dependabot.yml' );
		foreach ( array( 'composer', 'github-actions' ) as $ecosystem ) {
			$this->assertMatchesRegularExpression( "/- package-ecosystem: {$ecosystem}\n(?:    .*\n)*?      interval: weekly\n(?:    .*\n)*?    groups:/", $config, $ecosystem );
		}
	}
}
