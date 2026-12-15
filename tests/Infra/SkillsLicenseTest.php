<?php
/**
 * Tests for scripts/skills-license.sh (R-11.1, R-11.2).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Infra;

use PHPUnit\Framework\TestCase;
use SnippetAppKit\Tests\Support\Process;
use SnippetAppKit\Tests\Support\TempDir;

/**
 * After update-skills.yml has updated the skills from their origin, the
 * LICENSE each one already had comes back, a LICENSE upstream brought is
 * never overwritten, and a skill without any license fails the run.
 */
final class SkillsLicenseTest extends TestCase {

	/**
	 * The script.
	 */
	private const SCRIPT = __DIR__ . '/../../scripts/skills-license.sh';

	/**
	 * The repository of the test.
	 *
	 * @var string
	 */
	private string $root;

	/**
	 * A repository with two skills, each with its LICENSE committed.
	 */
	protected function setUp(): void {
		$this->root = TempDir::create();
		$this->git( 'init', '-q' );
		TempDir::write( $this->root . '/skills/uno/SKILL.md', "uno\n" );
		TempDir::write( $this->root . '/skills/uno/LICENSE', "Apache License\n" );
		TempDir::write( $this->root . '/skills/dos/SKILL.md', "dos\n" );
		TempDir::write( $this->root . '/skills/dos/LICENSE', "MIT License\n" );
		$this->git( 'add', '-A' );
		$this->git( 'commit', '-q', '-m', 'skills' );
	}

	/**
	 * Runs git in the repository, as someone.
	 *
	 * @param string ...$args Its arguments.
	 */
	private function git( string ...$args ): void {
		$result = Process::run( array_merge( array( 'git', '-c', 'user.name=Prueba', '-c', 'user.email=prueba@example.invalid', '-c', 'commit.gpgsign=false' ), array_values( $args ) ), $this->root );
		$this->assertSame( 0, $result['code'], $result['stderr'] );
	}

	/**
	 * Runs the script from the repository root.
	 *
	 * @return array{code: int, stdout: string, stderr: string} Result.
	 */
	private function run_script(): array {
		return Process::run( array( 'bash', self::SCRIPT ), $this->root );
	}

	/**
	 * R-11.1: a LICENSE that the updater deleted comes back from HEAD, with a
	 * warning to review whether upstream changed its license.
	 */
	public function test_restores_a_missing_license(): void {
		unlink( $this->root . '/skills/uno/LICENSE' );
		$result = $this->run_script();
		$this->assertSame( 0, $result['code'], $result['stderr'] );
		$this->assertSame( "Apache License\n", (string) file_get_contents( $this->root . '/skills/uno/LICENSE' ) );
		$this->assertSame( "::warning file=skills/uno/LICENSE::uno no trae LICENSE de su origen; se conserva el que ya tenía el kit. Revise si el origen cambió de licencia.\n", $result['stdout'] );
	}

	/**
	 * R-11.1: a LICENSE that upstream brought is never overwritten, so a
	 * license change reaches the kit instead of an obsolete one being
	 * resurrected.
	 */
	public function test_does_not_overwrite_an_existing_license(): void {
		TempDir::write( $this->root . '/skills/dos/LICENSE', "MIT License, revised\n" );
		$result = $this->run_script();
		$this->assertSame(
			array(
				'code'   => 0,
				'stdout' => '',
				'stderr' => '',
			),
			$result
		);
		$this->assertSame( "MIT License, revised\n", (string) file_get_contents( $this->root . '/skills/dos/LICENSE' ) );
	}

	/**
	 * R-11.1: a skill with no LICENSE and none before fails the run, so no
	 * pull request goes out without a license.
	 */
	public function test_a_new_skill_without_license_fails(): void {
		TempDir::write( $this->root . '/skills/tres/SKILL.md', "tres\n" );
		$result = $this->run_script();
		$this->assertSame( 1, $result['code'] );
		$this->assertSame( "::error file=skills/tres/LICENSE::tres no tiene LICENSE y no había una antes; no se abre un PR sin licencia.\n", $result['stdout'] );
		$this->assertFileDoesNotExist( $this->root . '/skills/tres/LICENSE' );
	}

	/**
	 * R-11.1: a new skill that upstream ships with its LICENSE passes, and is
	 * left as it came.
	 */
	public function test_a_new_skill_with_license_passes(): void {
		TempDir::write( $this->root . '/skills/tres/SKILL.md', "tres\n" );
		TempDir::write( $this->root . '/skills/tres/LICENSE', "BSD 3-Clause\n" );
		$this->assertSame(
			array(
				'code'   => 0,
				'stdout' => '',
				'stderr' => '',
			),
			$this->run_script()
		);
		$this->assertSame( "BSD 3-Clause\n", (string) file_get_contents( $this->root . '/skills/tres/LICENSE' ) );
	}
}
