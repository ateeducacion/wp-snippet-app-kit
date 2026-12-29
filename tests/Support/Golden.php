<?php
/**
 * The golden comparison of a public app (R-4.7.1).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Support;

use SnippetAppKit\Build\Packer;
use SnippetAppKit\Manifest\Diagnostic;

/**
 * Compares what the kit makes of a fixture with the app's versioned bundles.
 *
 * A fixture directory holds the copied files of the app, its snippet-app.json,
 * source.json with the SHA-256 of each copied file, expected.diff with the
 * declared differences and expected-diagnostics.txt.
 *
 * expected.diff is a unified diff without context (`diff -U0`) from each
 * versioned bundle to the kit's. After the second `@@` each block names the
 * difference of the inventory that explains it, such as `@@ -52,0 +53 @@ D-01`.
 */
final class Golden {

	/**
	 * Files of the fixture that are not copies of the app.
	 */
	public const OWN = array( 'expected-diagnostics.txt', 'expected.diff', 'snippet-app.json', 'source.json' );

	/**
	 * What a block of each class may change, as a test on its lines.
	 *
	 * D-01: only guard lines and blank lines. D-03: the same lines without the
	 * spaces and tabs before a line end or a `?>`. D-04: only blank lines.
	 */
	private const GUARD = '/^\s*(?:if \( ! (?:class|function)_exists\( \'[^\']+\'(?:, false)? \) \) \{|\})?\s*$/';

	/**
	 * Packs the fixture and lists how it differs from what it declares.
	 *
	 * Impure: it reads the fixture, which the tests change between two calls.
	 *
	 * @phpstan-impure
	 *
	 * @param string $dir Fixture directory.
	 * @return list<string> Problems; empty when the kit gives what is declared.
	 */
	public static function problems( string $dir ): array {
		$manifest                  = json_decode( self::read( $dir . '/snippet-app.json' ), true );
		[ $bundles, $diagnostics ] = Packer::pack( $dir, is_array( $manifest ) ? $manifest : array() );
		$blocks                    = self::blocks( self::read( $dir . '/expected.diff' ) );
		$problems                  = self::diagnostics( $diagnostics, self::read( $dir . '/expected-diagnostics.txt' ) );
		foreach ( array_diff( array_keys( $blocks ), array_keys( $bundles ) ) as $output ) {
			$problems[] = "expected.diff habla de {$output}, que no es un bundle del manifiesto";
		}
		foreach ( $bundles as $output => $bundle ) {
			$problems = array_merge( $problems, self::compare( $output, self::read( $dir . '/' . $output ), $bundle, $blocks[ $output ] ?? array() ) );
		}
		return $problems;
	}

	/**
	 * Lists the copied files that no longer match source.json (R-4.7.2).
	 *
	 * @param string $dir Fixture directory.
	 * @return list<string> Problems; empty when every copy is intact.
	 */
	public static function tampered( string $dir ): array {
		$source   = json_decode( self::read( $dir . '/source.json' ), true );
		$hashes   = is_array( $source ) && is_array( $source['files'] ?? null ) ? $source['files'] : array();
		$problems = array();
		foreach ( $hashes as $path => $hash ) {
			if ( ! is_file( $dir . '/' . $path ) || hash_file( 'sha256', $dir . '/' . $path ) !== $hash ) {
				$problems[] = "{$path} no es la copia que registra source.json";
			}
		}
		$found = array_keys( iterator_to_array( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ) ) ) );
		foreach ( $found as $file ) {
			$path = substr( $file, strlen( $dir ) + 1 );
			if ( ! isset( $hashes[ $path ] ) && ! in_array( $path, self::OWN, true ) ) {
				$problems[] = "{$path} no está en source.json";
			}
		}
		sort( $problems, SORT_STRING );
		return array() === $hashes ? array( 'source.json no lista ningún fichero' ) : $problems;
	}

	/**
	 * Compares the diagnostics with the expected ones.
	 *
	 * @param array<Diagnostic> $diagnostics Diagnostics of the packer.
	 * @param string            $expected    One formatted diagnostic per line.
	 * @return list<string> Problems.
	 */
	private static function diagnostics( array $diagnostics, string $expected ): array {
		$got      = array_count_values( array_map( static fn ( Diagnostic $diagnostic ): string => $diagnostic->format(), $diagnostics ) );
		$want     = array_count_values( array_filter( explode( "\n", $expected ), static fn ( string $line ): bool => '' !== $line ) );
		$problems = array();
		// Each line counts as many times as it comes: one more or one fewer is a difference.
		foreach ( $got as $line => $times ) {
			for ( $extra = $want[ $line ] ?? 0; $extra < $times; $extra++ ) {
				$problems[] = "diagnóstico que no se espera: {$line}";
			}
		}
		foreach ( $want as $line => $times ) {
			for ( $missing = $got[ $line ] ?? 0; $missing < $times; $missing++ ) {
				$problems[] = "diagnóstico esperado que no sale: {$line}";
			}
		}
		return $problems;
	}

	/**
	 * Reads expected.diff.
	 *
	 * @param string $diff The file.
	 * @return array<string, list<array{header: string, class: string, at: int, removed: list<string>, added: list<string>}>> Blocks by bundle, in order.
	 */
	public static function blocks( string $diff ): array {
		$lines  = explode( "\n", $diff );
		$total  = count( $lines );
		$blocks = array();
		$output = '';
		for ( $i = 0; $i < $total; ++$i ) {
			if ( str_starts_with( $lines[ $i ], '+++ ' ) ) {
				// `diff -U0` adds a tab and a date, and `git diff` a `b/`.
				$output            = (string) preg_replace( '~^b/~', '', explode( "\t", substr( $lines[ $i ], 4 ) )[0] );
				$blocks[ $output ] = array();
			}
			if ( 1 !== preg_match( '/^@@ -(\d+)(?:,(\d+))? \+\d+(?:,(\d+))? @@ ?(.*)$/', $lines[ $i ], $m ) ) {
				continue;
			}
			// The header gives the number of lines of each side; without one, it is 1.
			$removed             = '' === $m[2] ? 1 : (int) $m[2];
			$added               = '' === $m[3] ? 1 : (int) $m[3];
			$strip               = static fn ( string $line ): string => substr( $line, 1 );
			$blocks[ $output ][] = array(
				'header'  => $lines[ $i ],
				'class'   => $m[4],
				// Without lines to remove, -N,0 means "after line N".
				'at'      => 0 === $removed ? (int) $m[1] : (int) $m[1] - 1,
				'removed' => array_map( $strip, array_slice( $lines, $i + 1, $removed ) ),
				'added'   => array_map( $strip, array_slice( $lines, $i + 1 + $removed, $added ) ),
			);
			$i                  += $removed + $added;
		}
		return $blocks;
	}

	/**
	 * Applies the declared blocks to the versioned bundle and compares.
	 *
	 * @param string                                                                                          $output    Path of the bundle.
	 * @param string                                                                                          $versioned The app's bundle.
	 * @param string                                                                                          $bundle    The kit's bundle.
	 * @param list<array{header: string, class: string, at: int, removed: list<string>, added: list<string>}> $blocks Declared blocks, in order.
	 * @return list<string> Problems.
	 */
	public static function compare( string $output, string $versioned, string $bundle, array $blocks ): array {
		$lines    = explode( "\n", $versioned );
		$patched  = array();
		$next     = 0;
		$problems = array();
		foreach ( $blocks as $block ) {
			$where = "{$output}: {$block['header']}";
			if ( ! self::belongs( $block['class'], $block['removed'], $block['added'] ) ) {
				$problems[] = "{$where}: el bloque no es de la clase que declara";
			}
			if ( $block['at'] < $next || array_slice( $lines, $block['at'], count( $block['removed'] ) ) !== $block['removed'] ) {
				$problems[] = "{$where}: el bloque declarado ya no está en el bundle versionado";
				continue;
			}
			$patched = array_merge( $patched, array_slice( $lines, $next, $block['at'] - $next ), $block['added'] );
			$next    = $block['at'] + count( $block['removed'] );
		}
		$patched  = implode( "\n", array_merge( $patched, array_slice( $lines, $next ) ) );
		$problems = array_merge( $problems, self::unpaired( $output, $blocks ) );
		return array() === $problems && $patched !== $bundle ? array( "{$output}: diferencia sin declarar en la línea " . self::first_difference( $patched, $bundle ) ) : $problems;
	}

	/**
	 * Each side of the D-01 blocks of a bundle closes as many guards as it
	 * opens: a lone `}` of real code is not a guard line.
	 *
	 * @param string                                                                                          $output Path of the bundle.
	 * @param list<array{header: string, class: string, at: int, removed: list<string>, added: list<string>}> $blocks Declared blocks.
	 * @return list<string> Problems.
	 */
	private static function unpaired( string $output, array $blocks ): array {
		$guards   = array_filter( $blocks, static fn ( array $block ): bool => 'D-01' === $block['class'] );
		$problems = array();
		foreach ( array(
			'removed' => 'quitan',
			'added'   => 'añaden',
		) as $side => $verb ) {
			$lines  = array_merge( array(), ...array_column( $guards, $side ) );
			$opens  = count( (array) preg_grep( '/_exists\(/', $lines ) );
			$closes = count( (array) preg_grep( '/^\s*\}\s*$/', $lines ) );
			if ( $opens !== $closes ) {
				$problems[] = "{$output}: los bloques D-01 {$verb} {$opens} guardas y {$closes} llaves que las cierran";
			}
		}
		return $problems;
	}

	/**
	 * Whether a block only changes what its class allows.
	 *
	 * @param string       $kind    `D-01`, `D-03` or `D-04`.
	 * @param list<string> $removed Lines of the versioned bundle.
	 * @param list<string> $added   Lines of the kit's bundle.
	 * @return bool True when the block is of that class.
	 */
	public static function belongs( string $kind, array $removed, array $added ): bool {
		$lines = array_merge( $removed, $added );
		$strip = static fn ( string $line ): string => (string) preg_replace( '/[ \t]+(?=\?>|$)/', '', $line );
		return match ( $kind ) {
			'D-01'  => array() === array_filter( $lines, static fn ( string $line ): bool => 1 !== preg_match( self::GUARD, $line ) ),
			'D-03'  => count( $removed ) === count( $added ) && array_map( $strip, $removed ) === array_map( $strip, $added ) && strlen( implode( '', $added ) ) < strlen( implode( '', $removed ) ),
			'D-04'  => array() === array_filter( $lines, static fn ( string $line ): bool => '' !== trim( $line ) ),
			default => false,
		};
	}

	/**
	 * Finds the first line where two texts differ.
	 *
	 * @param string $a One text.
	 * @param string $b The other.
	 * @return int Line number, from 1.
	 */
	private static function first_difference( string $a, string $b ): int {
		$a = explode( "\n", $a );
		$b = explode( "\n", $b );
		for ( $i = 0; ( $a[ $i ] ?? null ) === ( $b[ $i ] ?? null ); ++$i ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedFor -- The condition does the work.
		}
		return $i + 1;
	}

	/**
	 * Reads a file of the fixture.
	 *
	 * @param string $path File.
	 * @return string Its content, or '' if it does not exist.
	 */
	private static function read( string $path ): string {
		return is_file( $path ) ? (string) file_get_contents( $path ) : '';
	}
}
