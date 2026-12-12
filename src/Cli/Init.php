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
 * Starts an app from templates/consumer/ (R-7.5): its manifest, its Makefile,
 * Dependabot, zizmor and its workflows, with ci.yml calling the kit's workflow
 * by the tag of this version (R-10.4). It writes all of them or none, and
 * never over a file.
 */
final class Init {

	/**
	 * The version of the kit. app-ci.yml repeats it as KIT_WORKFLOW_VERSION,
	 * and a test keeps the two equal.
	 */
	public const VERSION = '1.0.0';

	/**
	 * The templates.
	 */
	public const TEMPLATES = __DIR__ . '/../../templates/consumer';

	/**
	 * What it writes, relative to the app and to the templates. The
	 * composer.json of the templates is a fragment to merge by hand: the app
	 * has one already, or it could not have installed the kit.
	 */
	public const FILES = array( 'snippet-app.json', 'Makefile', '.github/dependabot.yml', '.github/zizmor.yml', '.github/workflows/ci.yml', '.github/workflows/dependabot-auto-merge.yml' );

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
	 * @param string                $root    The app.
	 * @param array<string, string> $options What options() gave.
	 * @return list<Diagnostic> Why nothing was written, if so.
	 */
	public static function run( string $root, array $options ): array {
		$values   = array(
			'{{name}}'        => $options['name'],
			'{{slug}}'        => $options['slug'],
			'{{prefix}}'      => $options['prefix'],
			'{{PREFIX}}'      => strtoupper( $options['prefix'] ),
			'{{namespace}}'   => $options['namespace'],
			'{{kit_version}}' => 'v' . self::VERSION,
		);
		$escaped  = array_map( static fn ( string $value ): string => substr( (string) json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE ), 1, -1 ), $values );
		$texts    = array_map( static fn ( string $file ): string => strtr( Files::read( self::TEMPLATES . "/{$file}" ), $escaped ), self::FILES );
		$problems = array_merge(
			array_map( static fn ( string $file ): Diagnostic => new Diagnostic( $file, 1, 'ya existe; init no sobrescribe nada' ), array_filter( self::FILES, static fn ( string $file ): bool => self::taken( "{$root}/{$file}" ) ) ),
			( new ManifestValidator( Files::read( ManifestValidator::SCHEMA ) ) )->validate( self::FILES[0], $texts[0] )
		);
		return array() === $problems ? self::write( $root, $texts ) : $problems;
	}

	/**
	 * Whether a path is there: a file, a directory or a link, even one to
	 * nothing, which file_exists() does not see and a write would follow.
	 *
	 * @param string $path The path.
	 * @return bool Whether it is.
	 */
	private static function taken( string $path ): bool {
		return file_exists( $path ) || is_link( $path );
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
		return array() === $problems ? array() : self::undo( $root, $written, $problems );
	}

	/**
	 * Removes what this run wrote, none of which was there before: a file
	 * that was in the way is not its to remove.
	 *
	 * @param string           $root     The app.
	 * @param array<int, bool> $written  Whether each of FILES was written.
	 * @param list<Diagnostic> $problems Why.
	 * @return list<Diagnostic> The same problems.
	 */
	private static function undo( string $root, array $written, array $problems ): array {
		array_map( static fn ( string $file ): bool => Disk::remove( "{$root}/{$file}" ), array_intersect_key( self::FILES, array_filter( $written ) ) );
		return $problems;
	}
}
