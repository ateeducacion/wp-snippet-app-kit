<?php
/**
 * Where the Xdebug coverage gate runs (ADR-0020).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Infra;

use PHPUnit\Framework\TestCase;

/**
 * Branches only come with path coverage, which costs minutes: the pull
 * request keeps the cheap gates and the full verification gets the Xdebug one.
 */
final class CoveragePolicyTest extends TestCase {

	/**
	 * The workflows.
	 */
	private const DIR = __DIR__ . '/../../.github';

	/**
	 * A workflow file.
	 *
	 * @param string $name Its name.
	 * @return string Its content.
	 */
	private static function workflow( string $name ): string {
		return (string) file_get_contents( self::DIR . '/workflows/' . $name );
	}

	/**
	 * One step of a job, from its name to the next one.
	 *
	 * @param string $job  Block of the job.
	 * @param string $name Name of the step.
	 * @return string Its block of text, or '' if there is no such step.
	 */
	private static function step( string $job, string $name ): string {
		$start = strpos( $job, '- name: ' . $name . "\n" );
		if ( false === $start ) {
			return '';
		}
		$rest = substr( $job, $start + 1 );
		$end  = strpos( $rest, "\n      - " );
		return false === $end ? $rest : substr( $rest, 0, $end );
	}

	/**
	 * ADR-0020: Xdebug measures branches and paths, and that run is the whole
	 * cost of verify, so it runs in the full verification (main, a manual run
	 * and a release) and not in every pull request. The thresholds do not move.
	 */
	public function test_xdebug_runs_in_the_full_verification(): void {
		$ci        = self::workflow( 'ci.yml' );
		$jobs      = WorkflowPolicyTest::jobs( $ci );
		$condition = "if: \${{ github.event_name != 'pull_request' }}\n";
		$verify    = $jobs['verify'] ?? '';
		$wordpress = $jobs['wordpress'] ?? '';
		$this->assertStringContainsString( "\n  workflow_dispatch:\n", $ci, 'se puede lanzar a mano' );
		$this->assertStringContainsString( $condition, self::step( $verify, 'Cobertura de ramas y caminos' ) );
		$this->assertStringContainsString( $condition, self::step( $verify, 'Unión de ramas y caminos (phpcov merge)' ) );
		$this->assertStringContainsString( $condition, self::step( $verify, 'Suites con Xdebug (cobertura de ramas y caminos, y qué cuenta Xdebug)' ) );
		$this->assertStringNotContainsString( $condition, self::step( $verify, 'Cobertura de líneas y métodos' ), 'las puertas del PR no esperan a Xdebug' );
		$this->assertStringContainsString( 'unit.cov --only=src/Build,src/Manifest,src/Cli --min=lines:98,methods:98', self::step( $verify, 'Cobertura de líneas y métodos' ) );
		$this->assertStringContainsString( 'unit.cov --only=src/Build,src/Manifest --min=lines:100,methods:100', self::step( $verify, 'Cobertura de líneas y métodos' ) );
		$this->assertStringContainsString( 'lines.cov --min=lines:98,methods:98', self::step( $verify, 'Cobertura de líneas y métodos' ) );
		$this->assertStringContainsString( 'paths/unit.cov --only=src/Build,src/Manifest --metrics=lines,methods,branches', self::step( $verify, 'Cobertura de ramas y caminos' ) );
		$this->assertStringContainsString( 'paths.cov --metrics=lines,branches,paths --min=lines:98,branches:95,paths:0', self::step( $verify, 'Cobertura de ramas y caminos' ) );
		$this->assertStringContainsString( $condition, self::step( $wordpress, 'Suite WordPress con cobertura de caminos (Xdebug)' ) );
		$this->assertStringNotContainsString( $condition, self::step( $wordpress, 'Suite WordPress con cobertura de líneas (Xdebug)' ) );
		// release.yml calls ci.yml on a tag, which is not a pull request, so a
		// release still gets the full gate (R-15.2).
		$this->assertStringContainsString( '    uses: ./.github/workflows/ci.yml', WorkflowPolicyTest::jobs( self::workflow( 'release.yml' ) )['gate'] ?? '' );
	}
}
