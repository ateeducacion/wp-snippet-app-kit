<?php
/**
 * The kit's skills in an app: `skills:sync` and `skills:check` (R-11.3).
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Cli;

use SnippetAppKit\Build\Files;
use SnippetAppKit\Manifest\Diagnostic;

/**
 * Copies each skill of the kit into the two folders where an app keeps its
 * skills, and checks the copies.
 *
 * The app's canonical skills live in .agents/skills/, and .claude/skills/
 * holds a copy, not a link: links do not work on Windows without enabling
 * them. A skill of the app's own is not the kit's business, beyond the two
 * copies agreeing.
 */
final class Skills {

	/**
	 * The kit's skills.
	 */
	public const KIT = __DIR__ . '/../../skills';

	/**
	 * The canonical folder of an app.
	 */
	private const AGENTS = '.agents/skills';

	/**
	 * The folders of an app, the canonical one first.
	 */
	private const FOLDERS = array( self::AGENTS, '.claude/skills' );

	/**
	 * `skills:sync`: each skill of the kit, into both folders, in place of the
	 * one there was, all or none (R-2.5.4). Each is written in a unique
	 * temporary directory beside its place and moved over it once every one is
	 * written. If one cannot be written, what was written goes, and so do the
	 * folders that this run made and are still empty.
	 *
	 * @param string $root The app.
	 * @param string $kit  The kit's skills.
	 * @return list<Diagnostic> Why nothing was written, if so.
	 */
	public static function sync( string $root, string $kit ): array {
		$fresh   = self::fresh( $root );
		$targets = array();
		$unsafe  = array();
		$places  = self::places( $kit );
		$linked  = array_filter( $places, static fn ( string $place ): bool => self::linked( $root, $place ) );
		if ( array() !== $linked ) {
			return array_values( array_map( static fn ( string $place ): Diagnostic => new Diagnostic( $place, 1, 'pasa por un enlace, y no se escribe a través de uno; quítelo' ), $linked ) );
		}
		$count = count( $places );
		for ( $i = 0; $i < $count; $i++ ) {
			$base = Files::confined( $root, $places[ $i ] );
			if ( '' === $base ) {
				$unsafe[] = $places[ $i ];
				continue;
			}
			$targets[ $base ] = $targets[ $base ] ?? $places[ $i ];
		}
		if ( array() !== $unsafe ) {
			return array_map( static fn ( string $place ): Diagnostic => new Diagnostic( $place, 1, 'sale del proyecto, o no es una ruta relativa' ), $unsafe );
		}
		// Every skill is read before anything is written: one that cannot be
		// read throws while there is nothing to remove.
		$trees    = array_map( static fn ( string $place ): array => self::tree( "{$kit}/" . basename( $place ) ), $targets );
		$stages   = array_map( self::stage( ... ), array_keys( $targets ), $trees );
		$staged   = array_combine( array_keys( $targets ), array_column( $stages, 0 ) );
		$written  = array_combine( array_keys( $targets ), array_column( $stages, 1 ) );
		$problems = array_map( static fn ( string $base ): Diagnostic => new Diagnostic( $targets[ $base ], 1, 'no se pudo escribir' ), array_keys( array_filter( $written, static fn ( bool $done ): bool => ! $done ) ) );
		return array() === $problems ? self::place( $root, $staged, $fresh ) : self::discard( $root, $staged, $fresh, $problems );
	}

	/**
	 * Where each skill of the kit goes, in both folders.
	 *
	 * @param string $kit The kit's skills.
	 * @return list<string> Their places, relative to the app.
	 */
	private static function places( string $kit ): array {
		return array_merge( ...array_map( static fn ( string $skill ): array => array_map( static fn ( string $folder ): string => "{$folder}/{$skill}", self::FOLDERS ), self::skills( $kit ) ) );
	}

	/**
	 * Writes a skill beside its place, in a temporary directory of its own.
	 *
	 * @param string                $base Its place, confined to the app.
	 * @param array<string, string> $tree Its files, already read.
	 * @return array{string, bool} The temporary directory, and whether all of it was written.
	 */
	private static function stage( string $base, array $tree ): array {
		$temp = Disk::temporary( $base, '.tmp' );
		if ( ! Disk::make( $temp ) ) {
			return array( '', false );
		}
		$failures = array_filter( array_map( static fn ( string $file, string $text ): string => Disk::put( "{$temp}/{$file}", $text ), array_keys( $tree ), $tree ) );
		return array( $temp, array() === $failures );
	}

	/**
	 * Puts each written skill in its place.
	 *
	 * @param string                $root   The app.
	 * @param array<string, string> $staged Their places, confined, and where each is written.
	 * @param list<string>          $fresh  The folders that were not there, the deepest first.
	 * @return list<Diagnostic> The ones that could not be put.
	 */
	private static function place( string $root, array $staged, array $fresh ): array {
		$problems = array_map( static fn ( array $problem ): Diagnostic => new Diagnostic( substr( $problem[0], strlen( $root ) + 1 ), 1, $problem[1] ), Disk::commit( $staged ) );
		if ( array() !== $problems ) {
			self::prune( $root, $fresh );
		}
		return $problems;
	}

	/**
	 * Removes what was made, and says why.
	 *
	 * @param string                $root     The app.
	 * @param array<string, string> $staged   Their places, and where each was written.
	 * @param list<string>          $fresh    The folders that were not there, the deepest first.
	 * @param list<Diagnostic>      $problems Why.
	 * @return list<Diagnostic> The same problems, and what could not be removed.
	 */
	private static function discard( string $root, array $staged, array $fresh, array $problems ): array {
		$left = Disk::discard( $staged );
		self::prune( $root, $fresh );
		return array_merge( $problems, array_map( static fn ( string $temp ): Diagnostic => new Diagnostic( substr( $temp, strlen( $root ) + 1 ), 1, 'no se pudo borrar el temporal' ), $left ) );
	}

	/**
	 * Whether a path of the app, or a parent of it under the app, is a link.
	 * It is read lexically: a link is refused, not followed.
	 *
	 * @param string $root  The app.
	 * @param string $place The path, relative to the app.
	 * @return bool Whether it is.
	 */
	private static function linked( string $root, string $place ): bool {
		$parts  = explode( '/', $place );
		$count  = count( $parts );
		$prefix = $root;
		for ( $i = 0; $i < $count; $i++ ) {
			$prefix .= '/' . $parts[ $i ];
			if ( is_link( $prefix ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The folders of the two skill trees that are not there, with their
	 * parents, the deepest first.
	 *
	 * @param string $root The app.
	 * @return list<string> Paths relative to the app.
	 */
	private static function fresh( string $root ): array {
		$folders = array_unique( array_merge( self::FOLDERS, array_map( dirname( ... ), self::FOLDERS ) ) );
		$missing = array_filter( $folders, static fn ( string $folder ): bool => ! file_exists( $root . '/' . $folder ) );
		usort( $missing, static fn ( string $a, string $b ): int => substr_count( $b, '/' ) <=> substr_count( $a, '/' ) );
		return $missing;
	}

	/**
	 * Removes the folders that this run made, if they are empty.
	 *
	 * @param string       $root  The app.
	 * @param list<string> $fresh The folders, the deepest first.
	 */
	private static function prune( string $root, array $fresh ): void {
		array_map( static fn ( string $folder ): bool => @rmdir( $root . '/' . $folder ), $fresh ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A folder that is not empty is not this run's to remove.
	}

	/**
	 * `skills:check`: a skill of the kit that is not the same in either
	 * folder, and one of the app's own whose two copies differ.
	 *
	 * @param string $root The app.
	 * @param string $kit  The kit's skills.
	 * @return list<Diagnostic> One for each copy that differs, at its first file that does.
	 */
	public static function check( string $root, string $kit ): array {
		$skills = self::skills( $kit );
		$own    = array_diff( array_unique( array_merge( ...array_map( static fn ( string $folder ): array => self::skills( "{$root}/{$folder}" ), self::FOLDERS ) ) ), $skills );
		return array_merge(
			...array_map(
				static fn ( string $skill ): array => array_merge(
					...array_map( static fn ( string $folder ): array => self::compare( self::tree( "{$kit}/{$skill}" ), self::tree( "{$root}/{$folder}/{$skill}" ), "{$folder}/{$skill}", "no coincide con la skill {$skill} del kit; ejecute snippet-app skills:sync" ), self::FOLDERS )
				),
				$skills
			),
			...array_map( static fn ( string $skill ): array => self::compare( self::tree( "{$root}/" . self::AGENTS . "/{$skill}" ), self::tree( "{$root}/" . self::FOLDERS[1] . "/{$skill}" ), self::FOLDERS[1] . "/{$skill}", 'no coincide con ' . self::AGENTS . "/{$skill}; ejecute make skills-sync" ), $own )
		);
	}

	/**
	 * The skills of a folder: its directories that are not hidden.
	 *
	 * @param string $dir The folder.
	 * @return list<string> Their names, sorted by bytes, or none if it does not exist.
	 */
	private static function skills( string $dir ): array {
		$skills = array_map( basename( ... ), array_filter( Disk::entries( $dir ), static fn ( string $path ): bool => self::is_skill( $path ) ) );
		sort( $skills, SORT_STRING );
		return $skills;
	}

	/**
	 * Whether an entry of a folder is a skill: a directory, not hidden.
	 *
	 * @param string $path The entry.
	 * @return bool Whether it is.
	 */
	private static function is_skill( string $path ): bool {
		return ! str_starts_with( basename( $path ), '.' ) && is_dir( $path );
	}

	/**
	 * The files of a skill, which must be readable and inside.
	 *
	 * @param string $dir The skill.
	 * @return array<string, string> Path relative to it => contents, none if it does not exist.
	 * @throws \RuntimeException If a file cannot be read or leaves the skill.
	 */
	private static function tree( string $dir ): array {
		/**
		 * With CURRENT_AS_PATHNAME, each file is its path.
		 *
		 * @var array<string> $paths
		 */
		$paths = is_dir( $dir ) ? array_values( iterator_to_array( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::CURRENT_AS_PATHNAME ) ) ) ) : array();
		$count = count( $paths );
		$files = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$relative = substr( $paths[ $i ], strlen( $dir ) + 1 );
			$contents = '' === Files::confined( $dir, $relative ) ? false : Files::contents( $paths[ $i ] );
			if ( false === $contents ) {
				throw new \RuntimeException( "no se puede leer {$paths[ $i ]}" );
			}
			$files[ $relative ] = $contents;
		}
		return $files;
	}

	/**
	 * The first file where a copy of a skill is not the one it should be.
	 *
	 * @param array<string, string> $expected What it should be.
	 * @param array<string, string> $actual   What it is.
	 * @param string                $place    Where it is.
	 * @param string                $message  What to say.
	 * @return list<Diagnostic> The problem, if there is one.
	 */
	private static function compare( array $expected, array $actual, string $place, string $message ): array {
		$differ = array_keys( array_diff_assoc( $expected, $actual ) + array_diff_assoc( $actual, $expected ) );
		sort( $differ, SORT_STRING );
		return array() === $differ ? array() : array( new Diagnostic( "{$place}/{$differ[0]}", 1, $message ) );
	}
}
