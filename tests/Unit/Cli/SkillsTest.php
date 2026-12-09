<?php
/**
 * Tests of the shared skills (R-11).
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Tests\Unit\Cli;

use PHPUnit\Framework\TestCase;
use SnippetAppKit\Cli\Skills;
use SnippetAppKit\Manifest\Diagnostic;
use SnippetAppKit\Tests\Support\TempDir;

/**
 * Every skill of skills/ says where it comes from and under which license,
 * and an app gets them with `skills:sync` and checks them with
 * `skills:check`.
 */
final class SkillsTest extends TestCase {

	/**
	 * The kit's skills.
	 */
	private const SKILLS = __DIR__ . '/../../../skills';

	/**
	 * Licenses the kit, GPL-3.0-or-later, can redistribute.
	 */
	private const COMPATIBLE = array( 'Apache-2.0', 'GPL-2.0-or-later', 'GPL-3.0-or-later', 'MIT' );

	/**
	 * The skills, sorted by bytes.
	 *
	 * @return list<string> Their names.
	 */
	private static function skills(): array {
		$dirs   = glob( self::SKILLS . '/*', GLOB_ONLYDIR );
		$skills = array_map( 'basename', false === $dirs ? array() : $dirs );
		sort( $skills, SORT_STRING );
		return $skills;
	}

	/**
	 * The frontmatter of a skill.
	 *
	 * @param string $skill Its name.
	 * @return string The text between the two `---`.
	 */
	private static function frontmatter( string $skill ): string {
		preg_match( '/\A---\n(.*?)\n---\n/s', (string) file_get_contents( self::SKILLS . "/{$skill}/SKILL.md" ), $match );
		return $match[1] ?? '';
	}

	/**
	 * A kit with two skills, one with a file in a directory, and a README
	 * that is not a skill.
	 *
	 * @return string Its skills.
	 */
	private static function kit(): string {
		return TempDir::project(
			array(
				'README.md'           => "No es una skill.\n",
				'uno/SKILL.md'        => "uno\n",
				'uno/references/z.md' => "z\n",
				'dos/SKILL.md'        => "dos\n",
			)
		);
	}

	/**
	 * Every file, directory and link under a directory.
	 *
	 * @param string $root The directory.
	 * @return array<string, string> Path => contents, `(dir)` or `-> target`.
	 */
	private static function files( string $root ): array {
		$files = array();
		foreach ( array_keys( iterator_to_array( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root, \FilesystemIterator::SKIP_DOTS ), \RecursiveIteratorIterator::SELF_FIRST ) ) ) as $path ) {
			$path = (string) $path;
			$files[ substr( $path, strlen( $root ) + 1 ) ] = match ( true ) {
				is_link( $path ) => '-> ' . readlink( $path ),
				is_dir( $path ) => '(dir)',
				default => (string) file_get_contents( $path ),
			};
		}
		ksort( $files, SORT_STRING );
		return $files;
	}

	/**
	 * R-11.3, R-2.5.4: `skills:sync` puts each skill of the kit in both
	 * folders in place of what was there, a file, a link or a stale copy,
	 * without following links, and leaves the app's own skills and nothing
	 * else behind.
	 */
	public function test_sync(): void {
		$root = TempDir::project(
			array(
				'.agents/skills/README.md'       => "Las del aplicativo.\n",
				'.agents/skills/propia/SKILL.md' => "propia\n",
				'.claude/skills/propia/SKILL.md' => "propia\n",
				'.agents/skills/uno/SKILL.md'    => "vieja\n",
				'.agents/skills/uno/sobra/x.md'  => "x\n",
				'.agents/skills/.uno.tmp/a.md'   => "de una vez anterior\n",
				'.agents/skills/.uno.old/a.md'   => "de una vez anterior\n",
				'.claude/skills/dos'             => "un fichero\n",
				'fuera/a.md'                     => "a\n",
			)
		);
		mkdir( $root . '/.agents/skills/.dos.tmp' );
		symlink( '../../.agents/skills/uno', $root . '/.claude/skills/uno' );
		symlink( '../../../fuera', $root . '/.agents/skills/uno/enlace' );
		$this->assertSame( array(), Skills::sync( $root, self::kit() ) );
		$skill = array(
			'dos'                 => '(dir)',
			'dos/SKILL.md'        => "dos\n",
			'propia'              => '(dir)',
			'propia/SKILL.md'     => "propia\n",
			'uno'                 => '(dir)',
			'uno/SKILL.md'        => "uno\n",
			'uno/references'      => '(dir)',
			'uno/references/z.md' => "z\n",
		);
		$this->assertSame( array( 'README.md' => "Las del aplicativo.\n" ) + $skill, self::files( $root . '/.agents/skills' ) );
		$this->assertSame( $skill, self::files( $root . '/.claude/skills' ) );
		$this->assertSame( array( 'a.md' => "a\n" ), self::files( $root . '/fuera' ) );
		$this->assertSame( array(), Skills::check( $root, self::kit() ) );
		$this->assertSame( array(), Skills::sync( $root, TempDir::create() ) );
		$this->assertSame( $skill, self::files( $root . '/.claude/skills' ) );
	}

	/**
	 * R-11.3: when .claude/skills is .agents/skills through a link, each
	 * skill is written once, and the link stays.
	 */
	public function test_sync_linked(): void {
		foreach ( array(
			'.claude/skills' => '../.agents/skills',
			'.claude'        => '.agents',
		) as $link => $target ) {
			$root = TempDir::project( array( '.agents/skills/uno/SKILL.md' => "vieja\n" ) );
			if ( ! is_dir( dirname( $root . '/' . $link ) ) ) {
				mkdir( dirname( $root . '/' . $link ) );
			}
			symlink( $target, $root . '/' . $link );
			$this->assertSame( array(), Skills::sync( $root, self::kit() ), $link );
			$this->assertSame( self::files( self::kit() ), array( 'README.md' => "No es una skill.\n" ) + self::files( $root . '/.agents/skills' ), $link );
			$this->assertTrue( is_link( $root . '/' . $link ), $link );
			$this->assertSame( array(), Skills::check( $root, self::kit() ), $link );
		}
	}

	/**
	 * R-11.3, R-2.5.4: a folder that cannot be written is one problem for
	 * each skill, and nothing is written, not even the folders that were not
	 * there.
	 */
	public function test_sync_all_or_nothing(): void {
		$root   = TempDir::project(
			array(
				'.agents/skills/uno/SKILL.md' => "vieja\n",
				'.claude/skills'              => "un fichero\n",
			)
		);
		$before = self::files( $root );
		$this->assertSame(
			array( '.claude/skills/dos:1: no se pudo escribir', '.claude/skills/uno:1: no se pudo escribir' ),
			array_map( static fn ( Diagnostic $problem ): string => $problem->format(), Skills::sync( $root, self::kit() ) )
		);
		$this->assertSame( $before, self::files( $root ) );
		foreach ( array( '.claude/skills', '.agents/skills' ) as $file ) {
			$root   = TempDir::project(
				array(
					$file              => "un fichero\n",
					'.claude/notas.md' => "notas\n",
				)
			);
			$before = self::files( $root );
			$this->assertCount( 2, Skills::sync( $root, self::kit() ), $file );
			$this->assertSame( $before, self::files( $root ), $file );
		}
	}

	/**
	 * R-11.3: `skills:check` names, at its first file that differs, each copy
	 * of a skill of the kit that is not the kit's, and each skill of the
	 * app's own whose two copies differ, once; hidden directories and files
	 * are no skills.
	 */
	public function test_check(): void {
		$root = TempDir::project(
			array(
				'.agents/skills/README.md'           => "Las del aplicativo.\n",
				'.agents/skills/.oculta/SKILL.md'    => "oculta\n",
				'.agents/skills/uno/SKILL.md'        => "uno\n",
				'.agents/skills/uno/a.md'            => "sobra\n",
				'.agents/skills/uno/references/z.md' => "otra\n",
				'.claude/skills/uno/SKILL.md'        => "uno\n",
				'.claude/skills/uno/references/z.md' => "z\n",
				'.agents/skills/dos/SKILL.md'        => "dos\n",
				'.agents/skills/propia/SKILL.md'     => "propia\n",
				'.claude/skills/propia/SKILL.md'     => "otra\n",
				'.claude/skills/sola/SKILL.md'       => "sola\n",
				'.agents/skills/igual/SKILL.md'      => "igual\n",
				'.claude/skills/igual/SKILL.md'      => "igual\n",
			)
		);
		$this->assertSame(
			array(
				'.claude/skills/dos/SKILL.md:1: no coincide con la skill dos del kit; ejecute snippet-app skills:sync',
				'.agents/skills/uno/a.md:1: no coincide con la skill uno del kit; ejecute snippet-app skills:sync',
				'.claude/skills/propia/SKILL.md:1: no coincide con .agents/skills/propia; ejecute make skills-sync',
				'.claude/skills/sola/SKILL.md:1: no coincide con .agents/skills/sola; ejecute make skills-sync',
			),
			array_map( static fn ( Diagnostic $problem ): string => $problem->format(), Skills::check( $root, self::kit() ) )
		);
		$this->assertSame( array(), Skills::check( TempDir::create(), TempDir::create() ) );
	}

	/**
	 * R-11.1: each skill is a third party's, with its name and its origin in
	 * the frontmatter.
	 */
	public function test_every_skill_says_where_it_comes_from(): void {
		$this->assertCount( 10, self::skills() );
		foreach ( self::skills() as $skill ) {
			$front = self::frontmatter( $skill );
			$this->assertMatchesRegularExpression( '/^name: ' . preg_quote( $skill, '/' ) . '$/m', $front, $skill );
			$this->assertMatchesRegularExpression( '~^    github-repo: https://github\.com/[\w.-]+/[\w.-]+$~m', $front, "{$skill}: github-repo" );
			$this->assertMatchesRegularExpression( '~^    github-path: \S+$~m', $front, "{$skill}: github-path" );
			$this->assertMatchesRegularExpression( '/^    github-tree-sha: [0-9a-f]{40}$/m', $front, "{$skill}: github-tree-sha" );
		}
	}

	/**
	 * R-11.1: skills/README.md has a row for each skill, with its origin and
	 * an SPDX license the kit can redistribute, the skill's own when it
	 * declares one.
	 */
	public function test_every_skill_has_a_license(): void {
		preg_match_all( '~^\| `([a-z0-9-]+)` \| \[`([\w.-]+/[\w.-]+)`\]\(https://github\.com/\2\) \| `([^`]+)` \|$~m', (string) file_get_contents( self::SKILLS . '/README.md' ), $rows, PREG_SET_ORDER );
		$this->assertSame( self::skills(), array_column( $rows, 1 ), 'una fila por skill, en orden' );
		foreach ( $rows as list( , $skill, $origin, $license ) ) {
			$front = self::frontmatter( $skill );
			$this->assertStringContainsString( "    github-repo: https://github.com/{$origin}\n", $front, $skill );
			$this->assertContains( $license, self::COMPATIBLE, "{$skill}: {$license}" );
			if ( 1 === preg_match( '/^license: (\S+)$/m', $front, $declared ) ) {
				$this->assertSame( $declared[1], $license, "{$skill}: la licencia que declara" );
			}
		}
	}
}
