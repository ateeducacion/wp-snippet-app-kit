<?php
/**
 * Traceability from REQUIREMENTS.md to its proofs (R-16.4).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Infra;

use PHPUnit\Framework\TestCase;
use SnippetAppKit\Tests\Support\Process;

/**
 * Every requirement cites a proof, and what it cites exists unless the
 * requirement is listed as pending.
 */
final class RequirementsTraceTest extends TestCase {

	private const ROOT = __DIR__ . '/../..';

	/**
	 * Requirements and the text of their proof line.
	 *
	 * @return array<string, string> Requirement id => text after `*Prueba:*`, or '' without one.
	 */
	private static function requirements(): array {
		preg_match_all( '/^\*\*(R-[\d.]+)\*\*(.*?)(?=\n\*\*R-\d|\n#{2,3} |\n---|\z)/ms', (string) file_get_contents( self::ROOT . '/REQUIREMENTS.md' ), $matches, PREG_SET_ORDER );
		$requirements = array();
		foreach ( $matches as $match ) {
			$parts                     = explode( '*Prueba:*', $match[2], 2 );
			$requirements[ $match[1] ] = $parts[1] ?? '';
		}
		return $requirements;
	}

	/**
	 * Pending requirements.
	 *
	 * @return array<string, int> Requirement id => milestone.
	 */
	private static function pending(): array {
		preg_match_all( '/^(R-[\d.]+)\s+hito (\d+)\b/m', (string) file_get_contents( self::ROOT . '/tests/pending-requirements.list' ), $matches, PREG_SET_ORDER );
		$pending = array();
		foreach ( $matches as $match ) {
			$pending[ $match[1] ] = (int) $match[2];
		}
		return $pending;
	}

	/**
	 * Jobs of ci.yml.
	 *
	 * @return list<string> Job ids.
	 */
	private static function ci_jobs(): array {
		return array_map( 'strval', array_keys( WorkflowPolicyTest::jobs( (string) file_get_contents( self::ROOT . '/.github/workflows/ci.yml' ) ) ) );
	}

	/**
	 * What a proof line cites that does not exist yet.
	 *
	 * @param string       $proof Text of the proof line.
	 * @param list<string> $jobs  Jobs of ci.yml.
	 * @return list<string> Missing test paths and jobs.
	 */
	public static function missing( string $proof, array $jobs ): array {
		preg_match_all( '/`(tests\/[^`*]+)`/', $proof, $tests );
		preg_match_all( '/job `([a-z0-9_-]+)`/', $proof, $cited_jobs );
		$missing = array_filter( $tests[1], static fn ( string $path ): bool => ! file_exists( self::ROOT . '/' . $path ) );
		foreach ( array_diff( $cited_jobs[1], $jobs ) as $job ) {
			$missing[] = "job {$job}";
		}
		return array_values( $missing );
	}

	/**
	 * Every requirement has a proof line with a test, a job, a file or «revisión».
	 */
	public function test_every_requirement_cites_a_proof(): void {
		$requirements = self::requirements();
		$this->assertGreaterThan( 100, count( $requirements ) );
		foreach ( $requirements as $id => $proof ) {
			$this->assertMatchesRegularExpression( '/`tests\/|job `|`[^`]+\.[a-z0-9]+`|revisión/', $proof, $id );
		}
	}

	/**
	 * What a requirement cites exists, unless the requirement is pending.
	 */
	public function test_cited_proofs_exist(): void {
		$pending  = self::pending();
		$jobs     = self::ci_jobs();
		$problems = array();
		foreach ( self::requirements() as $id => $proof ) {
			if ( ! isset( $pending[ $id ] ) ) {
				foreach ( self::missing( $proof, $jobs ) as $what ) {
					$problems[] = "{$id}: {$what}";
				}
			}
		}
		$this->assertSame( array(), $problems );
	}

	/**
	 * The pending list names real requirements once each, with a future milestone.
	 */
	public function test_pending_list_is_clean(): void {
		$lines        = preg_grep( '/^R-/', (array) file( self::ROOT . '/tests/pending-requirements.list', FILE_IGNORE_NEW_LINES ) );
		$pending      = self::pending();
		$requirements = self::requirements();
		$this->assertCount( count( (array) $lines ), $pending, 'cada requisito una vez, con su hito' );
		foreach ( $pending as $id => $milestone ) {
			$this->assertArrayHasKey( $id, $requirements, "{$id} no existe" );
			$this->assertGreaterThanOrEqual( 3, $milestone, $id );
			$this->assertLessThanOrEqual( 11, $milestone, $id );
		}
	}

	/**
	 * No tracked file looks like a pip requirements file to Dependabot.
	 *
	 * Dependabot reads any .txt or .in file with "requirements" in its path
	 * as pip requirements (dependabot-core,
	 * python/lib/dependabot/python/shared_file_fetcher.rb), and its graph job
	 * on main failed on the first line of the pending list while it was a .txt.
	 */
	public function test_nothing_looks_like_pip(): void {
		$files = explode( "\n", Process::run( array( 'git', 'ls-files' ), self::ROOT )['stdout'] );
		$this->assertContains( 'tests/pending-requirements.list', $files );
		$this->assertSame( array(), array_values( (array) preg_grep( '/requirements.*\.(txt|in)$/i', $files ) ) );
	}

	/**
	 * The finder of missing proofs sees tests and jobs.
	 */
	public function test_missing_finder(): void {
		$this->assertSame(
			array( 'tests/Nope.php', 'job nope' ),
			self::missing( '`tests/Infra/RequirementsTraceTest.php`, `tests/Nope.php`, job `verify` y job `nope`.', array( 'verify' ) )
		);
	}
}
