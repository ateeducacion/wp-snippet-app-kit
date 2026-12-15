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
				'.claude/skills/dos/SKILL.md'    => "vieja dos\n",
				'.claude/skills/uno/SKILL.md'    => "vieja uno\n",
				'fuera/a.md'                     => "a\n",
			)
		);
		mkdir( $root . '/.agents/skills/.dos.tmp' );
		symlink( '../../../fuera', $root . '/.agents/skills/uno/enlace' );
		$this->assertSame( array(), Skills::sync( $root, self::kit() ) );
		$skill     = array(
			'dos'                 => '(dir)',
			'dos/SKILL.md'        => "dos\n",
			'propia'              => '(dir)',
			'propia/SKILL.md'     => "propia\n",
			'uno'                 => '(dir)',
			'uno/SKILL.md'        => "uno\n",
			'uno/references'      => '(dir)',
			'uno/references/z.md' => "z\n",
		);
		$leftovers = array(
			'.dos.tmp'      => '(dir)',
			'.uno.old'      => '(dir)',
			'.uno.old/a.md' => "de una vez anterior\n",
			'.uno.tmp'      => '(dir)',
			'.uno.tmp/a.md' => "de una vez anterior\n",
			'README.md'     => "Las del aplicativo.\n",
		);
		$this->assertSame( $leftovers + $skill, TempDir::files( $root . '/.agents/skills' ), 'lo que dejó otra ejecución no es de esta' );
		$this->assertSame( $skill, TempDir::files( $root . '/.claude/skills' ) );
		$this->assertSame( array( 'a.md' => "a\n" ), TempDir::files( $root . '/fuera' ) );
		$this->assertSame( array(), Skills::check( $root, self::kit() ) );
		$this->assertSame( array(), Skills::sync( $root, TempDir::create() ) );
		$this->assertSame( $skill, TempDir::files( $root . '/.claude/skills' ) );
	}

	/**
	 * R-11.3, R-2.5.4: a file where a skill goes is not deleted to make room
	 * for its directory: nothing is written and it is named.
	 */
	public function test_sync_does_not_replace_a_file_with_a_directory(): void {
		$root   = TempDir::project( array( '.claude/skills/dos' => "un fichero\n" ) );
		$before = TempDir::files( $root );
		$this->assertSame(
			array( '.claude/skills/dos:1: no se puede poner un directorio sobre un fichero' ),
			array_map( static fn ( Diagnostic $problem ): string => $problem->format(), Skills::sync( $root, self::kit() ) )
		);
		$this->assertSame( $before, TempDir::files( $root ) );
	}

	/**
	 * R-11.3: a skill folder that is a link out of the app is not written,
	 * and what is outside is untouched.
	 */
	public function test_sync_does_not_leave_the_app(): void {
		$root    = TempDir::project( array( '.claude/keep.txt' => 'k' ) );
		$outside = TempDir::project( array( 'fuera/SKILL.md' => "fuera\n" ) );
		symlink( $outside, $root . '/.claude/skills' );
		$before = TempDir::files( $outside );
		$this->assertSame(
			array(
				'.claude/skills/dos:1: pasa por un enlace, y no se escribe a través de uno; quítelo',
				'.claude/skills/uno:1: pasa por un enlace, y no se escribe a través de uno; quítelo',
			),
			array_map( static fn ( Diagnostic $problem ): string => $problem->format(), Skills::sync( $root, self::kit() ) )
		);
		$this->assertSame( $before, TempDir::files( $outside ) );
	}

	/**
	 * R-11.3: a link at the skill itself, even to a folder of the app, is not
	 * written through: the folder it points to is not an unrelated skill
	 * overwritten by another.
	 */
	public function test_sync_does_not_write_through_a_link(): void {
		$root = TempDir::project( array( '.agents/skills/otra/SKILL.md' => "otra\n" ) );
		mkdir( $root . '/.claude/skills', 0777, true );
		symlink( $root . '/.agents/skills/otra', $root . '/.claude/skills/uno' );
		$before = TempDir::files( $root );
		$this->assertSame(
			array( '.claude/skills/uno:1: pasa por un enlace, y no se escribe a través de uno; quítelo' ),
			array_map( static fn ( Diagnostic $problem ): string => $problem->format(), Skills::sync( $root, self::kit() ) )
		);
		$this->assertSame( $before, TempDir::files( $root ) );
	}

	/**
	 * R-11.3: an empty skill is still a skill, in both folders.
	 */
	public function test_sync_an_empty_skill(): void {
		$kit = TempDir::create();
		mkdir( $kit . '/vacia' );
		$root = TempDir::create();
		$this->assertSame( array(), Skills::sync( $root, $kit ) );
		$this->assertSame( array( 'vacia' => '(dir)' ), TempDir::files( $root . '/.agents/skills' ) );
		$this->assertSame( array( 'vacia' => '(dir)' ), TempDir::files( $root . '/.claude/skills' ) );
	}

	/**
	 * R-11.3: a skill file that cannot be read, or a link that leaves its
	 * skill, is a diagnostic of that copy, not an empty file, and check goes
	 * on with the rest.
	 */
	public function test_check_rejects_an_unreadable_skill(): void {
		$root = TempDir::project(
			array(
				'.agents/skills/uno/SKILL.md' => "uno\n",
				'.agents/skills/mia/SKILL.md' => "mia\n",
				'.claude/skills/mia/SKILL.md' => "mia\n",
				'docs/x.md'                   => "x\n",
			)
		);
		$kit  = self::kit();
		symlink( '../../../docs/x.md', $root . '/.claude/skills/mia/x.md' );
		$this->assertContains( '.claude/skills/mia:1: no se puede leer ' . $root . '/.claude/skills/mia/x.md, o un enlace sale de la skill', array_map( static fn ( Diagnostic $problem ): string => $problem->format(), Skills::check( $root, $kit ) ) );
		chmod( $root . '/.agents/skills/uno/SKILL.md', 0000 );
		try {
			if ( is_readable( $root . '/.agents/skills/uno/SKILL.md' ) ) {
				// Root reads anyway: there is no failure to check.
				return;
			}
			$this->assertContains( '.agents/skills/uno:1: no se puede leer ' . $root . '/.agents/skills/uno/SKILL.md, o un enlace sale de la skill', array_map( static fn ( Diagnostic $problem ): string => $problem->format(), Skills::check( $root, $kit ) ) );
		} finally {
			chmod( $root . '/.agents/skills/uno/SKILL.md', 0644 );
		}
		chmod( $kit . '/uno/references/z.md', 0000 );
		try {
			if ( is_readable( $kit . '/uno/references/z.md' ) ) {
				// Root reads anyway: there is no failure to check.
				return;
			}
			$this->assertContains( '.agents/skills/uno:1: no se puede leer ' . $kit . '/uno/references/z.md, o un enlace sale de la skill', array_map( static fn ( Diagnostic $problem ): string => $problem->format(), Skills::check( $root, $kit ) ) );
		} finally {
			chmod( $kit . '/uno/references/z.md', 0644 );
		}
	}

	/**
	 * R-11.3: an app that is not there is refused, and nothing is written.
	 */
	public function test_sync_refuses_a_missing_app(): void {
		$root = TempDir::create() . '/no-existe';
		$this->assertSame(
			array( '.agents/skills/dos:1: sale del proyecto, o no es una ruta relativa', '.claude/skills/dos:1: sale del proyecto, o no es una ruta relativa', '.agents/skills/uno:1: sale del proyecto, o no es una ruta relativa', '.claude/skills/uno:1: sale del proyecto, o no es una ruta relativa' ),
			array_map( static fn ( Diagnostic $problem ): string => $problem->format(), Skills::sync( $root, self::kit() ) )
		);
		$this->assertFileDoesNotExist( $root );
	}

	/**
	 * R-2.5: with the app given as `.`, as the CLI does, a diagnostic names
	 * the place relative to the app.
	 */
	public function test_sync_names_places_relative_to_a_relative_root(): void {
		$root = TempDir::project( array( '.claude/skills/uno' => "un fichero\n" ) );
		$cwd  = (string) getcwd();
		chdir( $root );
		try {
			$this->assertSame(
				array( '.claude/skills/uno:1: no se puede poner un directorio sobre un fichero' ),
				array_map( static fn ( Diagnostic $problem ): string => $problem->format(), Skills::sync( '.', self::kit() ) )
			);
		} finally {
			chdir( $cwd );
		}
	}

	/**
	 * R-11.3, R-2.5.2, R-2.5.4: a skill of the kit that cannot be read is a
	 * diagnostic, as in `skills:check`, and stops the sync before anything is
	 * written: no temporary directory is left, and the skills and files that
	 * were there stay as they were.
	 */
	public function test_sync_reads_every_skill_before_writing(): void {
		$root   = TempDir::project(
			array(
				'.agents/skills/uno/SKILL.md' => "vieja\n",
				'.claude/notas.md'            => "notas\n",
			)
		);
		$kit    = self::kit();
		$before = TempDir::files( $root );
		chmod( $kit . '/uno/references/z.md', 0000 );
		try {
			if ( is_readable( $kit . '/uno/references/z.md' ) ) {
				// Root reads anyway: there is no failure to check.
				$this->assertSame( array(), Skills::sync( $root, $kit ) );
				return;
			}
			$problems = Skills::sync( $root, $kit );
			$this->assertCount( 2, $problems, 'uno en cada carpeta' );
			foreach ( $problems as $problem ) {
				$this->assertStringContainsString( 'no se puede leer', $problem->format() );
			}
			$this->assertSame( $before, TempDir::files( $root ) );
		} finally {
			chmod( $kit . '/uno/references/z.md', 0644 );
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
		$before = TempDir::files( $root );
		$this->assertSame(
			array( '.claude/skills/dos:1: no se pudo escribir', '.claude/skills/uno:1: no se pudo escribir' ),
			array_map( static fn ( Diagnostic $problem ): string => $problem->format(), Skills::sync( $root, self::kit() ) )
		);
		$this->assertSame( $before, TempDir::files( $root ) );
		foreach ( array( '.claude/skills', '.agents/skills' ) as $file ) {
			$root   = TempDir::project(
				array(
					$file              => "un fichero\n",
					'.claude/notas.md' => "notas\n",
				)
			);
			$before = TempDir::files( $root );
			$this->assertCount( 2, Skills::sync( $root, self::kit() ), $file );
			$this->assertSame( $before, TempDir::files( $root ), $file );
		}
	}

	/**
	 * R-11.3, R-2.5.4: `skills:sync` makes the .claude copy of the app's own
	 * skills equal to the canonical .agents one, and deletes neither a skill
	 * that is only in .claude nor anything else of the app.
	 */
	public function test_sync_keeps_the_apps_own_skills(): void {
		$root = TempDir::project(
			array(
				'.agents/skills/propia/SKILL.md' => "propia\n",
				'.claude/skills/propia/SKILL.md' => "vieja\n",
				'.claude/skills/solo/SKILL.md'   => "solo\n",
				'.claude/skills/README.md'       => "nota\n",
			)
		);
		$this->assertSame( array(), Skills::sync( $root, TempDir::create() ) );
		$this->assertSame( "propia\n", (string) file_get_contents( $root . '/.claude/skills/propia/SKILL.md' ) );
		$this->assertSame( "solo\n", (string) file_get_contents( $root . '/.claude/skills/solo/SKILL.md' ) );
		$this->assertSame( "nota\n", (string) file_get_contents( $root . '/.claude/skills/README.md' ) );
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
				'.claude/skills/propia/SKILL.md:1: no coincide con .agents/skills/propia; ejecute snippet-app skills:sync',
				'.claude/skills/sola:1: solo está en .claude/skills, que no es la carpeta canónica: muévala a .agents/skills o bórrela; skills:sync no la crea',
			),
			array_map( static fn ( Diagnostic $problem ): string => $problem->format(), Skills::check( $root, self::kit() ) )
		);
		$this->assertSame( array(), Skills::check( TempDir::create(), TempDir::create() ) );
	}

	/**
	 * R-11.3: a skill that is only in .claude/skills is not fixed by
	 * skills:sync, so its diagnostic says to move it; moving it and syncing
	 * does leave the check clean.
	 */
	public function test_a_skill_only_in_claude_says_how_to_fix_it(): void {
		$root = TempDir::project( array( '.claude/skills/sola/SKILL.md' => "sola\n" ) );
		$kit  = self::kit();
		$said = static fn (): array => array_map( static fn ( Diagnostic $problem ): string => $problem->format(), Skills::check( $root, $kit ) );
		$sola = '.claude/skills/sola:1: solo está en .claude/skills, que no es la carpeta canónica: muévala a .agents/skills o bórrela; skills:sync no la crea';
		$this->assertContains( $sola, $said() );
		// Syncing alone does not fix it, which is what the old message promised.
		$this->assertSame( array(), Skills::sync( $root, $kit ) );
		$this->assertContains( $sola, $said() );
		// The documented resolution: move it to the canonical folder and sync.
		rename( $root . '/.claude/skills/sola', $root . '/.agents/skills/sola' );
		$this->assertSame( array(), Skills::sync( $root, $kit ) );
		$this->assertSame( array(), $said() );
	}

	/**
	 * R-11.1: each skill is a third party's, with its name and its origin in
	 * the frontmatter.
	 */
	public function test_every_skill_says_where_it_comes_from(): void {
		$this->assertNotEmpty( self::skills(), 'skills/ tiene skills que comprobar' );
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
			// The skill travels alone, outside this repository and its LICENSE:
			// it carries its own notice and the text of its license.
			$notice = self::SKILLS . "/{$skill}/LICENSE";
			$this->assertFileExists( $notice, "{$skill}: LICENSE" );
			$this->assertMatchesRegularExpression(
				match ( $license ) {
					'MIT' => '/MIT License/',
					'Apache-2.0' => '/Apache License/',
					default => '/GNU General Public License/',
				},
				(string) file_get_contents( $notice ),
				"{$skill}: el texto de {$license}"
			);
		}
	}
}
