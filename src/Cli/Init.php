<?php
/**
 * `snippet-app init`.
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Cli;

use SnippetAppKit\Build\Files;
use SnippetAppKit\Manifest\Diagnostic;
use SnippetAppKit\Manifest\ManifestValidator;

/**
 * Starts an app from templates/consumer/ (R-7.5): its manifest, its Makefile
 * and its workflows, with the kit Composer installed pinned in ci.yml
 * (R-10.4). It writes all of them or none, and never over a file.
 */
final class Init {

	/**
	 * The templates.
	 */
	public const TEMPLATES = __DIR__ . '/../../templates/consumer';

	/**
	 * What it writes, relative to the app and to the templates. The
	 * composer.json of the templates is a fragment to merge by hand: the app
	 * has one already, or it could not have installed the kit.
	 */
	public const FILES = array( 'snippet-app.json', 'Makefile', '.github/dependabot.yml', '.github/workflows/ci.yml', '.github/workflows/dependabot-auto-merge.yml' );

	/**
	 * Its options, sorted by bytes.
	 */
	private const OPTIONS = array( 'name', 'namespace', 'prefix', 'slug' );

	/**
	 * The options of `init`: each of the four once, and nothing else.
	 *
	 * @param list<string> $args The arguments after `init`.
	 * @return array<string, string>|null Each value by its option, or null if they are not those.
	 */
	public static function options( array $args ): ?array {
		$pairs   = array_map( static fn ( string $arg ): array => self::option( $arg ), $args );
		$options = array_combine( array_column( $pairs, 0 ), array_column( $pairs, 1 ) );
		ksort( $options, SORT_STRING );
		return array( array_keys( $options ), count( $args ) ) === array( self::OPTIONS, count( self::OPTIONS ) ) ? $options : null;
	}

	/**
	 * An argument as `--option=value`.
	 *
	 * @param string $arg The argument.
	 * @return array{}|array{string, string} The option and its value, or nothing, which array_column() skips and so options() counts as missing.
	 */
	private static function option( string $arg ): array {
		return 1 === preg_match( '/^--(name|namespace|prefix|slug)=(.*)/s', $arg, $match ) ? array( $match[1], $match[2] ) : array();
	}

	/**
	 * Writes the app's files, unless one is there or the manifest would not
	 * be valid.
	 *
	 * @param string                  $root    The app.
	 * @param array<string, string>   $options What options() gave.
	 * @param array{?string, ?string} $kit   The version and the commit of the kit Composer installed, if it knows them.
	 * @return list<Diagnostic> Why nothing was written, if so.
	 */
	public static function run( string $root, array $options, array $kit ): array {
		$values   = array(
			'{{name}}'          => $options['name'],
			'{{slug}}'          => $options['slug'],
			'{{prefix}}'        => $options['prefix'],
			'{{PREFIX}}'        => strtoupper( $options['prefix'] ),
			'{{namespace}}'     => $options['namespace'],
			'{{kit_version}}'   => (string) $kit[0],
			'{{kit_reference}}' => (string) $kit[1],
		);
		$escaped  = array_map( static fn ( string $value ): string => substr( (string) json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE ), 1, -1 ), $values );
		$texts    = array_map( static fn ( string $file ): string => strtr( Files::read( self::TEMPLATES . "/{$file}" ), $escaped ), self::FILES );
		$problems = array_merge(
			array_map( static fn ( string $file ): Diagnostic => new Diagnostic( $file, 1, 'ya existe; init no sobrescribe nada' ), array_filter( self::FILES, static fn ( string $file ): bool => file_exists( "{$root}/{$file}" ) ) ),
			( new ManifestValidator( Files::read( ManifestValidator::SCHEMA ) ) )->validate( self::FILES[0], $texts[0] ),
			self::pinned( $kit )
		);
		return array() === $problems ? self::write( $root, $texts ) : $problems;
	}

	/**
	 * Whether ci.yml can call app-ci.yml by the full commit of the kit, with
	 * its version beside it (R-10.4): Composer knows neither for a kit it did
	 * not install from a repository.
	 *
	 * @param array{?string, ?string} $kit The version and the commit.
	 * @return list<Diagnostic> The problem, if there is one.
	 */
	private static function pinned( array $kit ): array {
		$no_version = null === $kit[0];
		$no_commit  = 1 !== preg_match( '/^(?:[0-9a-f]{40}|[0-9a-f]{64})$/D', (string) $kit[1] );
		return array() === array_filter( array( $no_version, $no_commit ) ) ? array() : array( new Diagnostic( self::FILES[3], 1, 'no se puede fijar app-ci.yml: Composer no da la versión y el commit completo del kit instalado; instálelo desde su repositorio de GitHub' ) );
	}

	/**
	 * Writes the files, all or none (R-2.5.4).
	 *
	 * Only a full disk leaves a directory it made: with the app writable,
	 * a write fails only where something that was there is in the way.
	 *
	 * @param string       $root  The app.
	 * @param list<string> $texts The text of each of FILES.
	 * @return list<Diagnostic> Each file it could not write.
	 */
	private static function write( string $root, array $texts ): array {
		$written  = array_map( static fn ( string $file, string $text ): bool => Disk::put( "{$root}/{$file}", $text ), self::FILES, $texts );
		$problems = array_map( static fn ( int $index ): Diagnostic => new Diagnostic( self::FILES[ $index ], 1, 'no se pudo escribir' ), array_keys( $written, false, true ) );
		return array() === $problems ? array() : self::undo( $root, $problems );
	}

	/**
	 * Removes what was written, none of which was there before.
	 *
	 * @param string           $root     The app.
	 * @param list<Diagnostic> $problems Why.
	 * @return list<Diagnostic> The same problems.
	 */
	private static function undo( string $root, array $problems ): array {
		array_map( static fn ( string $file ): bool => Disk::remove( "{$root}/{$file}" ), self::FILES );
		return $problems;
	}
}
