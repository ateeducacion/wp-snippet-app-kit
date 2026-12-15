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
	 * `skills:sync`: each skill of the kit and each canonical skill of the app,
	 * into both folders, in place of the one there was, all or none (R-2.5.4).
	 * Each is written in a unique temporary directory beside its place and
	 * moved over it once every one is written. If one cannot be written, what
	 * was written goes, and so do the folders that this run made and are still
	 * empty. Nothing is deleted that this run did not write: a skill that is
	 * only in `.claude/skills/` stays.
	 *
	 * @param string $root The app.
	 * @param string $kit  The kit's skills.
	 * @return list<Diagnostic> Why nothing was written, if so.
	 */
	public static function sync( string $root, string $kit ): array {
		// The diagnostics cut the root off the confined, real paths.
		$real    = realpath( $root );
		$root    = false === $real ? $root : $real;
		$fresh   = Disk::missing( $root, array_map( static fn ( string $folder ): string => "{$root}/{$folder}", self::FOLDERS ) );
		$targets = array();
		$sources = array();
		$unsafe  = array();
		$places  = self::places( $root, $kit );
		$linked  = array_filter( array_keys( $places ), static fn ( string $place ): bool => self::linked( $root, $place ) );
		if ( array() !== $linked ) {
			return array_values( array_map( static fn ( string $place ): Diagnostic => new Diagnostic( $place, 1, 'pasa por un enlace, y no se escribe a través de uno; quítelo' ), $linked ) );
		}
		foreach ( $places as $place => $source ) {
			$base = Files::confined( $root, $place );
			if ( '' === $base ) {
				$unsafe[] = $place;
				continue;
			}
			$targets[ $base ] = $targets[ $base ] ?? $place;
			$sources[ $base ] = $sources[ $base ] ?? $source;
		}
		if ( array() !== $unsafe ) {
			return array_map( static fn ( string $place ): Diagnostic => new Diagnostic( $place, 1, 'sale del proyecto, o no es una ruta relativa' ), $unsafe );
		}
		// Every skill is read before anything is written: one that cannot be
		// read is a diagnostic, as in `skills:check`, while there is nothing
		// to remove.
		$trees    = array();
		$problems = array();
		foreach ( $sources as $base => $source ) {
			[ $trees[ $base ], $said ] = self::tree( $source, $targets[ $base ] );
			$problems                  = array_merge( $problems, $said );
		}
		if ( array() !== $problems ) {
			return $problems;
		}
		$stages   = array_map( self::stage( ... ), array_keys( $targets ), $trees );
		$staged   = array_combine( array_keys( $targets ), array_column( $stages, 0 ) );
		$written  = array_combine( array_keys( $targets ), array_column( $stages, 1 ) );
		$problems = array_map( static fn ( string $base ): Diagnostic => new Diagnostic( $targets[ $base ], 1, 'no se pudo escribir' ), array_keys( array_filter( $written, static fn ( bool $done ): bool => ! $done ) ) );
		return array() === $problems ? self::place( $root, $staged, $fresh ) : self::discard( $root, $staged, $fresh, $problems );
	}

	/**
	 * Where each skill goes and where it is read from.
	 *
	 * The kit's skills go to both folders. The app's own are canonical in
	 * `.agents/skills/`, and only the copy in `.claude/skills/` is made equal
	 * to them, as `make skills-sync` did, without deleting anything.
	 *
	 * @param string $root The app.
	 * @param string $kit  The kit's skills.
	 * @return array<string, string> Place relative to the app => directory of the skill.
	 */
	private static function places( string $root, string $kit ): array {
		$places = array();
		foreach ( self::skills( $kit ) as $skill ) {
			foreach ( self::FOLDERS as $folder ) {
				$places[ "{$folder}/{$skill}" ] = "{$kit}/{$skill}";
			}
		}
		foreach ( self::skills( $root . '/' . self::AGENTS ) as $skill ) {
			$places[ self::FOLDERS[1] . "/{$skill}" ] = $places[ self::FOLDERS[1] . "/{$skill}" ] ?? $root . '/' . self::AGENTS . "/{$skill}";
		}
		return $places;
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
		$written = true;
		foreach ( $tree as $file => $text ) {
			$written = '' === Disk::put( "{$temp}/{$file}", $text ) && $written;
		}
		return array( $temp, $written );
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
		$problems = array();
		foreach ( Place::all( $staged ) as [ $path, $message ] ) {
			$problems[] = new Diagnostic( substr( $path, strlen( $root ) + 1 ), 1, $message );
		}
		if ( array() !== $problems ) {
			Disk::prune( $fresh );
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
		$temp_left = Disk::discard( $staged );
		Disk::prune( $fresh );
		foreach ( $temp_left as $temp ) {
			$problems[] = new Diagnostic( substr( $temp, strlen( $root ) + 1 ), 1, 'no se pudo borrar el temporal' );
		}
		return $problems;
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
	 * `skills:check`: a skill of the kit that is not the same in either
	 * folder, and one of the app's own whose two copies differ.
	 *
	 * @param string $root The app.
	 * @param string $kit  The kit's skills.
	 * @return list<Diagnostic> One for each copy that differs, at its first file that does.
	 */
	public static function check( string $root, string $kit ): array {
		$skills   = self::skills( $kit );
		$problems = array();
		foreach ( $skills as $skill ) {
			foreach ( self::FOLDERS as $folder ) {
				$problems = array_merge( $problems, self::differs( "{$kit}/{$skill}", "{$root}/{$folder}/{$skill}", "{$folder}/{$skill}", "no coincide con la skill {$skill} del kit; ejecute snippet-app skills:sync" ) );
			}
		}
		$own = array();
		foreach ( self::FOLDERS as $folder ) {
			foreach ( self::skills( "{$root}/{$folder}" ) as $skill ) {
				if ( ! in_array( $skill, $skills, true ) ) {
					$own[ $skill ] = true;
				}
			}
		}
		foreach ( array_keys( $own ) as $skill ) {
			if ( ! is_dir( "{$root}/" . self::AGENTS . "/{$skill}" ) ) {
				// A copy without its canonical skill: sync copies the canonical
				// one into .claude, but it never creates one in .agents.
				$problems[] = new Diagnostic( self::FOLDERS[1] . "/{$skill}", 1, 'solo está en ' . self::FOLDERS[1] . ', que no es la carpeta canónica: muévala a ' . self::AGENTS . ' o bórrela; skills:sync no la crea' );
				continue;
			}
			$problems = array_merge( $problems, self::differs( "{$root}/" . self::AGENTS . "/{$skill}", "{$root}/" . self::FOLDERS[1] . "/{$skill}", self::FOLDERS[1] . "/{$skill}", 'no coincide con ' . self::AGENTS . "/{$skill}; ejecute snippet-app skills:sync" ) );
		}
		return $problems;
	}

	/**
	 * Where a copy of a skill is not the one it should be, or that it cannot
	 * be read: check goes on with the rest instead of stopping.
	 *
	 * @param string $expected The skill it should be.
	 * @param string $actual   The copy.
	 * @param string $place    Where the copy is, relative to the app.
	 * @param string $message  What to say if they differ.
	 * @return list<Diagnostic> The problem, if there is one.
	 */
	private static function differs( string $expected, string $actual, string $place, string $message ): array {
		[ $expected_files, $problems ] = self::tree( $expected, $place );
		if ( array() !== $problems ) {
			return $problems;
		}
		[ $actual_files, $problems ] = self::tree( $actual, $place );
		if ( array() !== $problems ) {
			return $problems;
		}
		return self::compare( $expected_files, $actual_files, $place, $message );
	}

	/**
	 * The skills of a folder: its directories that are not hidden.
	 *
	 * @param string $dir The folder.
	 * @return list<string> Their names, sorted by bytes, or none if it does not exist.
	 */
	private static function skills( string $dir ): array {
		$skills = array();
		foreach ( Disk::entries( $dir ) as $path ) {
			if ( self::is_skill( $path ) ) {
				$skills[] = basename( $path );
			}
		}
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
	 * @param string $dir   The skill.
	 * @param string $place Where it goes, relative to the app, for the diagnostics.
	 * @return array{array<string, string>, list<Diagnostic>} Path relative to it => contents (none if it does not exist), and what cannot be read.
	 */
	private static function tree( string $dir, string $place ): array {
		$files    = array();
		$problems = array();
		foreach ( Files::walk( $dir ) as $relative ) {
			$path     = $dir . '/' . $relative;
			$contents = '' === Files::confined( $dir, $relative ) ? false : Files::contents( $path );
			if ( false === $contents ) {
				$problems[] = new Diagnostic( $place, 1, "no se puede leer {$path}, o un enlace sale de la skill" );
				continue;
			}
			$files[ $relative ] = $contents;
		}
		return array( $files, $problems );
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
