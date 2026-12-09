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
	 * one there was, all or none (R-2.5.4). Each is written beside its place
	 * and renamed over it once every one is written. If one cannot be written,
	 * what was written goes, and so do the folders that were not there.
	 *
	 * @param string $root The app.
	 * @param string $kit  The kit's skills.
	 * @return list<Diagnostic> Why nothing was written, if so.
	 */
	public static function sync( string $root, string $kit ): array {
		$fresh    = array_filter( array_map( static fn ( string $folder ): string => self::fresh( $root, $folder ), self::FOLDERS ) );
		$places   = array_merge( ...array_map( static fn ( string $skill ): array => array_map( static fn ( string $folder ): string => "{$folder}/{$skill}", self::FOLDERS ), self::skills( $kit ) ) );
		$written  = array_map( static fn ( string $place ): bool => self::write( $root . '/' . self::staged( $place ), self::tree( $kit . '/' . basename( $place ) ) ), $places );
		$problems = array_values( array_map( static fn ( string $place ): Diagnostic => new Diagnostic( $place, 1, 'no se pudo escribir' ), array_diff_key( $places, array_filter( $written ) ) ) );
		$made     = array_merge( array_map( static fn ( string $place ): string => self::staged( $place ), $places ), $fresh );
		return array() === $problems ? self::place( $root, $places ) : self::discard( $root, $made, $problems );
	}

	/**
	 * What writing into a folder makes that was not there: the folder, or its
	 * parent if that is not there either.
	 *
	 * @param string $root   The app.
	 * @param string $folder The folder, relative to the app.
	 * @return string What, relative to the app, or nothing if the folder is there.
	 */
	private static function fresh( string $root, string $folder ): string {
		return file_exists( "{$root}/{$folder}" ) ? '' : ( file_exists( $root . '/' . dirname( $folder ) ) ? $folder : dirname( $folder ) );
	}

	/**
	 * Puts each written skill in its place.
	 *
	 * @param string       $root   The app.
	 * @param list<string> $places Their places, relative to the app.
	 * @return list<Diagnostic> None.
	 */
	private static function place( string $root, array $places ): array {
		array_walk(
			$places,
			static function ( string $place ) use ( $root ): void {
				self::swap( $root, $place );
			}
		);
		return array();
	}

	/**
	 * Removes what was made, and says why.
	 *
	 * @param string           $root     The app.
	 * @param list<string>     $made     What was made, relative to the app.
	 * @param list<Diagnostic> $problems Why.
	 * @return list<Diagnostic> The same problems.
	 */
	private static function discard( string $root, array $made, array $problems ): array {
		array_map( static fn ( string $path ): bool => self::remove( "{$root}/{$path}" ), $made );
		return $problems;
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
		$skills = array_map( basename( ... ), array_filter( self::entries( $dir ), static fn ( string $path ): bool => self::is_skill( $path ) ) );
		sort( $skills, SORT_STRING );
		return $skills;
	}

	/**
	 * The entries of a directory.
	 *
	 * @param string $dir The directory.
	 * @return array<string> Their paths, none if it is not there.
	 */
	private static function entries( string $dir ): array {
		/**
		 * With CURRENT_AS_PATHNAME, each entry is its path.
		 *
		 * @var array<string> $paths
		 */
		$paths = is_dir( $dir ) ? iterator_to_array( new \FilesystemIterator( $dir, \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::CURRENT_AS_PATHNAME ) ) : array();
		return $paths;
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
	 * The files of a skill.
	 *
	 * @param string $dir The skill.
	 * @return array<string, string> Path relative to it => contents, none if it does not exist.
	 */
	private static function tree( string $dir ): array {
		/**
		 * With CURRENT_AS_PATHNAME, each file is its path.
		 *
		 * @var array<string> $paths
		 */
		$paths = is_dir( $dir ) ? iterator_to_array( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::CURRENT_AS_PATHNAME ) ) ) : array();
		return array_combine( array_map( static fn ( string $path ): string => substr( $path, strlen( $dir ) + 1 ), $paths ), array_map( static fn ( string $path ): string => Files::read( $path ), $paths ) );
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

	/**
	 * Where a skill is written before it takes its place: beside it, hidden.
	 *
	 * @param string $place Its place, relative to the app.
	 * @return string The other, relative to the app.
	 */
	private static function staged( string $place ): string {
		return dirname( $place ) . '/.' . basename( $place ) . '.tmp';
	}

	/**
	 * Writes the files of a skill into a directory, empty first.
	 *
	 * @param string                $dir  The directory.
	 * @param array<string, string> $tree The files, by their path relative to it.
	 * @return bool Whether every one was written.
	 */
	private static function write( string $dir, array $tree ): bool {
		self::remove( $dir );
		$written = array_map( static fn ( string $file, string $text ): bool => self::put( "{$dir}/{$file}", $text ), array_keys( $tree ), $tree );
		return array() === array_filter( $written, static fn ( bool $done ): bool => ! $done );
	}

	/**
	 * Writes a file, and its directory if it is not there.
	 *
	 * @param string $path The file.
	 * @param string $text Its contents.
	 * @return bool Whether all of it was written.
	 */
	private static function put( string $path, string $text ): bool {
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- The directory may be there already.
		@mkdir( dirname( $path ), recursive: true );
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A file that cannot be written is a diagnostic, not a warning.
		return strlen( $text ) === @file_put_contents( $path, $text );
	}

	/**
	 * Puts a written skill in its place, unless it is there already: when
	 * one folder is the other through a link, both places are one, and the
	 * first swap took the written skill.
	 *
	 * @param string $root  The app.
	 * @param string $place Its place, relative to the app.
	 */
	private static function swap( string $root, string $place ): void {
		if ( is_dir( $root . '/' . self::staged( $place ) ) ) {
			self::replace( $root, $place );
		}
	}

	/**
	 * Puts a written skill in its place, and removes the one that was there.
	 *
	 * @param string $root  The app.
	 * @param string $place Its place, relative to the app.
	 */
	private static function replace( string $root, string $place ): void {
		$old = $root . '/' . dirname( $place ) . '/.' . basename( $place ) . '.old';
		self::remove( $old );
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A place with nothing in it has nothing to move away.
		@rename( "{$root}/{$place}", $old );
		rename( $root . '/' . self::staged( $place ), "{$root}/{$place}" );
		self::remove( $old );
	}

	/**
	 * Removes a file, a link or a directory and what it holds, if it is
	 * there, without following links.
	 *
	 * @param string $path What.
	 * @return bool Whether it was there and is gone.
	 */
	private static function remove( string $path ): bool {
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Nothing there is nothing to remove.
		return self::is_tree( $path ) ? self::rmdir( $path ) : @unlink( $path );
	}

	/**
	 * Whether a path is a directory, not a link to one.
	 *
	 * @param string $path The path.
	 * @return bool Whether it is.
	 */
	private static function is_tree( string $path ): bool {
		return is_dir( $path ) && ! is_link( $path );
	}

	/**
	 * Removes a directory and what it holds.
	 *
	 * @param string $dir The directory.
	 * @return bool Whether it is gone.
	 */
	private static function rmdir( string $dir ): bool {
		array_map( static fn ( string $path ): bool => self::remove( $path ), self::entries( $dir ) );
		return rmdir( $dir );
	}
}
