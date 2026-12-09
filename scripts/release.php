<?php
/**
 * Release check (R-15.2, R-15.3).
 *
 * Before release.yml publishes a tag, it asks this script whether the tag is
 * the first version of CHANGELOG.md and, for a patch version, whether every
 * tests/fixtures/consumers/<app>/expected.diff is byte for byte the one of
 * the previous patch: a patch version must not change a golden bundle. If
 * all is right, it prints the CHANGELOG section of the version, which
 * becomes the notes of the GitHub Release.
 *
 * Usage: php scripts/release.php vX.Y.Z   (at the root of a clone with its tags)
 *
 * Exit codes: 0 the notes are on STDOUT, 1 `file:line: message` on STDERR
 * for each thing that does not match, 2 the check cannot run.
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Scripts\Release;

/**
 * The golden files a patch version must leave as they were.
 */
const GOLDEN = 'tests/fixtures/consumers/*/expected.diff';

/**
 * The versions of a changelog, newest first, each with the line of its
 * heading and its text without the heading.
 *
 * @param string $changelog The text of CHANGELOG.md.
 * @return list<array{version: string, line: int, notes: string}> The versions.
 */
function versions( string $changelog ): array {
	$sections = preg_split( '/^(?=## )/m', $changelog );
	$versions = array();
	$line     = 1;
	foreach ( false === $sections ? array() : $sections as $section ) {
		if ( 1 === preg_match( '/^## \[(\d+\.\d+\.\d+)\][^\n]*\n(.*)$/s', $section, $match ) ) {
			$versions[] = array(
				'version' => $match[1],
				'line'    => $line,
				'notes'   => trim( $match[2] ) . "\n",
			);
		}
		$line += substr_count( $section, "\n" );
	}
	return $versions;
}

/**
 * Runs git in the repository.
 *
 * @param string       $root The repository.
 * @param list<string> $args Its arguments.
 * @return array{int, list<string>} Its exit code and its lines.
 */
function git( string $root, array $args ): array {
	$output = array();
	exec( 'git -C ' . escapeshellarg( $root ) . ' ' . implode( ' ', array_map( 'escapeshellarg', $args ) ) . ' 2>/dev/null', $output, $code );
	return array( $code, $output );
}

/**
 * What a patch version changes in the golden files since the previous one.
 *
 * @param string $root  The repository.
 * @param string $tag   The tag, vX.Y.Z with Z above 0.
 * @param string $minor X.Y.
 * @param int    $patch Z.
 * @return list<string> One diagnostic for each file, or for a missing tag.
 */
function golden_changes( string $root, string $tag, string $minor, int $patch ): array {
	$previous = 'v' . $minor . '.' . ( $patch - 1 );
	if ( 0 !== git( $root, array( 'rev-parse', '--verify', '--quiet', "refs/tags/{$previous}" ) )[0] ) {
		return array( "{$tag}:1: es una versión de parche, pero no existe {$previous}, con la que comparar los bundles golden" );
	}
	$diff = git( $root, array( 'diff', '--name-only', $previous, $tag, '--', GOLDEN ) );
	return 0 === $diff[0]
		? array_map( static fn ( string $file ): string => "{$file}:1: cambia desde {$previous}, y una versión de parche no puede cambiar un bundle golden (R-15.3): esta es menor o mayor", $diff[1] )
		: array( "{$tag}:1: no se pueden comparar los bundles golden con {$previous}: falta la etiqueta {$tag}" );
}

/**
 * Runs the check.
 *
 * @param string   $root The repository.
 * @param string   $tag  The tag.
 * @param resource $out  Stream for the notes.
 * @param resource $err  Stream for what does not match.
 * @return int Exit code.
 */
function main( string $root, string $tag, $out, $err ): int {
	$changelog = is_file( $root . '/CHANGELOG.md' ) ? (string) file_get_contents( $root . '/CHANGELOG.md' ) : null;
	if ( 1 !== preg_match( '/^v((\d+\.\d+)\.(\d+))$/D', $tag, $match ) || null === $changelog ) {
		fwrite( $err, "Uso: php scripts/release.php vX.Y.Z, en la raíz de un clon con CHANGELOG.md y sus etiquetas.\n" );
		return 2;
	}
	$first    = versions( $changelog )[0] ?? array(
		'version' => '',
		'line'    => 1,
		'notes'   => '',
	);
	$problems = $first['version'] === $match[1] ? array() : array( "CHANGELOG.md:{$first['line']}: la primera versión es «{$first['version']}», y la etiqueta, {$tag}: tienen que coincidir (R-15.2)" );
	$problems = array_merge( $problems, '0' === $match[3] ? array() : golden_changes( $root, $tag, $match[2], (int) $match[3] ) );
	fwrite( $err, implode( '', array_map( static fn ( string $problem ): string => $problem . "\n", $problems ) ) );
	fwrite( $out, array() === $problems ? $first['notes'] : '' );
	return array() === $problems ? 0 : 1;
}

if ( isset( $argv ) && realpath( $argv[0] ) === __FILE__ ) {
	exit( main( (string) getcwd(), $argv[1] ?? '', STDOUT, STDERR ) );
}
