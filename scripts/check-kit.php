<?php
/**
 * Check the references a consumer upgrades together (R-8.6).
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Scripts\CheckKit;

const KIT       = 'ateeducacion/wp-snippet-app-kit';
const WORKFLOW  = '.github/workflows/ci.yml';
const BLUEPRINT = 'blueprint.json';

/**
 * Point to the file that needs updating.
 *
 * @param string $file    Consumer file.
 * @param string $message Explanation.
 */
function fail( string $file, string $message ): never {
	fwrite( STDERR, "{$file}:1: {$message}\n" );
	exit( 1 );
}

/**
 * Read a JSON field without loading the consumer's autoloader.
 *
 * @param string $file  File in the consumer.
 * @param string $field Required object or list.
 * @return array<mixed> Field contents.
 */
function field( string $file, string $field ): array {
	$data = json_decode( is_readable( $file ) ? (string) file_get_contents( $file ) : '', true );
	return is_array( $data ) && is_array( $data[ $field ] ?? null ) ? $data[ $field ] : fail( $file, "No se puede leer {$field}." );
}

/**
 * Composer writes the same version and commit in the lock and installation.
 *
 * @param string $file  Composer file.
 * @param string $field List of packages in that file.
 * @return array{string,string} Version and commit.
 */
function package( string $file, string $field ): array {
	foreach ( field( $file, $field ) as $item ) {
		if ( ! is_array( $item ) || KIT !== ( $item['name'] ?? null ) ) {
			continue;
		}
		$version = $item['version'] ?? null;
		$source  = is_array( $item['source'] ?? null ) ? $item['source'] : array();
		$dist    = is_array( $item['dist'] ?? null ) ? $item['dist'] : array();
		$commit  = $source['reference'] ?? null;
		if ( is_string( $version ) && is_string( $commit ) && 1 === preg_match( '/^[0-9a-f]{64}$/D', $commit ) && ( $dist['reference'] ?? null ) === $commit ) {
			return array( $version, $commit );
		}
	}
	fail( $file, 'Falta el kit de desarrollo con su versión y referencia. Revise composer.json y el lock.' );
}

/**
 * Count literal job-level calls in the two-space consumer template.
 * Lines in steps (including shell scripts) are nested more deeply.
 *
 * @return string The tag or full commit.
 */
function workflow(): string {
	$path = preg_quote( KIT . '/.github/workflows/app-ci.yml@', '~' );
	$yaml = is_readable( WORKFLOW ) ? (string) file_get_contents( WORKFLOW ) : '';
	if ( 1 !== preg_match_all( '~^    uses:[ \t]+(["\']?)' . $path . '([^"\'\s]+)\1(?:[ \t]+#.*)?[ \t]*\r?$~m', $yaml, $matches ) ) {
		fail( WORKFLOW, 'Se espera una llamada a app-ci.yml con una referencia literal.' );
	}
	return $matches[2][0];
}

/**
 * Only the remote blueprint downloads the kit.
 *
 * @param string $ref Archive reference.
 */
function blueprint( string $ref ): void {
	if ( ! file_exists( BLUEPRINT ) ) {
		return;
	}
	$urls = array();
	foreach ( field( BLUEPRINT, 'steps' ) as $step ) {
		if ( ! is_array( $step ) || 'unzip' !== ( $step['step'] ?? null ) || ! is_array( $step['zipFile'] ?? null ) ) {
			continue;
		}
		$url = $step['zipFile']['url'] ?? null;
		if ( is_string( $url ) && str_contains( $url, KIT . '/' ) && 'url' === ( $step['zipFile']['resource'] ?? null ) ) {
			$urls[] = $url;
		}
	}
	$expected = 'https://github.com/' . KIT . '/archive/' . $ref . '.zip';
	if ( array( $expected ) !== $urls ) {
		fail( BLUEPRINT, "El paso unzip del kit debe usar {$expected}." );
	}
}

$dev = field( 'composer.json', 'require-dev' );
if ( ! is_string( $dev[ KIT ] ?? null ) ) {
	fail( 'composer.json', 'Declare el kit en require-dev.' );
}
$locked = package( 'composer.lock', 'packages-dev' );
if ( package( 'vendor/composer/installed.json', 'packages' ) !== $locked ) {
	fail( 'vendor/composer/installed.json', 'El kit instalado no coincide con el lock. Ejecute composer install.' );
}
list( $version, $commit ) = $locked;
$ref                      = workflow();
if ( 'dev-main' === $version ) {
	if ( 'dev-main#' . $commit !== $dev[ KIT ] ) {
		fail( 'composer.json', "El lock del borrador exige dev-main#{$commit}." );
	}
	if ( $commit !== $ref ) {
		fail( WORKFLOW, "Para el ensayo en borrador, use app-ci.yml@{$commit}." );
	}
	blueprint( $commit );
} else {
	$pattern = '/^v([0-9]+)\.[0-9]+\.[0-9]+$/D';
	if ( ! preg_match( $pattern, $version, $installed ) || ! preg_match( $pattern, $ref, $called ) || $installed[1] !== $called[1] || version_compare( substr( $version, 1 ), substr( $ref, 1 ), '<' ) ) {
		fail( WORKFLOW, "Use app-ci.yml@{$version} o una etiqueta anterior de la misma versión mayor." );
	}
	blueprint( 'refs/tags/' . $version );
}
echo "Kit {$version} ({$commit}), app-ci.yml@{$ref}.\n";
