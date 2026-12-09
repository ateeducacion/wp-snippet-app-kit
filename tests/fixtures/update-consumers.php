<?php
/**
 * Refreshes the golden fixture of a public app (R-4.7.2).
 *
 * Usage: php tests/fixtures/update-consumers.php <slug> <commit>.
 *
 * It asks GitHub whether ateeducacion/wp-<slug> is public and refuses to go on
 * otherwise (R-4.7.3), clones it without credentials, checks out the commit
 * and copies what consumers/<slug>/snippet-app.json names: the source
 * directory, the assets, the changelog and the bundles. source.json records
 * the repository, the commit and the SHA-256 of each copied file. It reads
 * everything before it deletes anything, so a failed refresh leaves the
 * fixture as it was, and it always removes the clone.
 *
 * SNIPPET_APP_GITHUB_API replaces https://api.github.com, so that the tests
 * can answer for GitHub.
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Fixtures\UpdateConsumers;

/**
 * Reads the answer of the GitHub API about a repository.
 *
 * @param string $repository Owner/name.
 * @return array<mixed> The decoded answer; empty if there is none.
 */
function repository( string $repository ): array {
	$api     = getenv( 'SNIPPET_APP_GITHUB_API' );
	$context = stream_context_create( array( 'http' => array( 'header' => "User-Agent: wp-snippet-app-kit\r\nAccept: application/vnd.github+json\r\n" ) ) );
	$json    = @file_get_contents( ( false === $api ? 'https://api.github.com' : $api ) . '/repos/' . $repository, false, $context ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A private or missing repository answers 404, which is a refusal, not a warning.
	$answer  = json_decode( false === $json ? '' : $json, true );
	return is_array( $answer ) ? $answer : array();
}

/**
 * Runs a command and stops the script if it fails.
 *
 * @param list<string> $command Command and arguments.
 */
function run( array $command ): void {
	$process = proc_open( $command, array( 1 => STDERR ), $pipes, null, array_merge( getenv(), array( 'GIT_TERMINAL_PROMPT' => '0' ) ) );
	if ( ! is_resource( $process ) || 0 !== proc_close( $process ) ) {
		fwrite( STDERR, 'Falló: ' . implode( ' ', $command ) . "\n" );
		exit( 1 );
	}
}

/**
 * Lists the files under a path of the clone, relative to its root.
 *
 * @param string $root Root of the clone.
 * @param string $path File or directory, relative to the root.
 * @return list<string> Files, missing ones included so that the copy fails on them.
 */
function files( string $root, string $path ): array {
	if ( ! is_dir( $root . '/' . $path ) ) {
		return array( $path );
	}
	$found = array_keys( iterator_to_array( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root . '/' . $path, \FilesystemIterator::SKIP_DOTS ) ) ) );
	return array_map( static fn ( string $file ): string => substr( $file, strlen( $root ) + 1 ), $found );
}

/**
 * Lists what the manifest asks to copy.
 *
 * @param array<mixed> $manifest Manifest of the fixture.
 * @return array<string, bool> Paths, files or directories, and whether each
 *                             has to exist: an assets directory may be
 *                             missing, and the packer takes it as empty (D-05).
 */
function wanted( array $manifest ): array {
	$paths = array(
		text( $manifest, 'source' )    => true,
		text( $manifest, 'changelog' ) => true,
	);
	foreach ( (array) ( $manifest['bundles'] ?? array() ) as $bundle ) {
		$bundle                             = (array) $bundle;
		$paths[ text( $bundle, 'output' ) ] = true;
		if ( 'html' === text( $bundle, 'type' ) ) {
			$paths[ text( $bundle, 'html' ) ]   = true;
			$paths[ text( $bundle, 'images' ) ] = true;
		}
		// The packer takes css and js when `assets` gives no `dirs`.
		$assets = $bundle['assets'] ?? null;
		$dirs   = is_array( $assets ) ? (array) ( $assets['dirs'] ?? array( 'css', 'js' ) ) : array();
		foreach ( array_filter( $dirs, 'is_string' ) as $dir ) {
			$paths[ 'assets/' . $dir ] = $paths[ 'assets/' . $dir ] ?? false;
		}
	}
	return $paths;
}

/**
 * A text field of the manifest.
 *
 * @param array<mixed> $data An object of the manifest.
 * @param string       $key  Its field.
 * @return string The text, or nothing if it is not one.
 */
function text( array $data, string $key ): string {
	$value = $data[ $key ] ?? '';
	return is_string( $value ) ? $value : '';
}

/**
 * Deletes a file and the directories it leaves empty, up to the fixture.
 *
 * @param string $fixture Fixture directory.
 * @param string $path    File, relative to the fixture.
 */
function remove( string $fixture, string $path ): void {
	@unlink( $fixture . '/' . $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A file already gone is what we want.
	$dir = dirname( $path );
	// rmdir() fails on a directory that is not empty, and that ends the loop.
	while ( '.' !== $dir && @rmdir( $fixture . '/' . $dir ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- See above.
		$dir = dirname( $dir );
	}
}

$snippet_app_args = $argv ?? array();
if ( 3 !== count( $snippet_app_args ) || 1 !== preg_match( '/^[a-z][a-z0-9-]*$/', $snippet_app_args[1] ) || 1 !== preg_match( '/^[0-9a-f]{40}$/', $snippet_app_args[2] ) ) {
	fwrite( STDERR, "Uso: php tests/fixtures/update-consumers.php <slug> <commit de 40 caracteres>\n" );
	exit( 2 );
}
[ , $snippet_app_slug, $snippet_app_commit ] = $snippet_app_args;

$snippet_app_fixture = __DIR__ . '/consumers/' . $snippet_app_slug;
$snippet_app_json    = @file_get_contents( $snippet_app_fixture . '/snippet-app.json' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A missing manifest has its own message below.
$snippet_app_options = json_decode( false === $snippet_app_json ? '' : $snippet_app_json, true );
if ( ! is_array( $snippet_app_options ) ) {
	fwrite( STDERR, "Falta tests/fixtures/consumers/{$snippet_app_slug}/snippet-app.json: escríbelo antes de copiar nada.\n" );
	exit( 1 );
}

$snippet_app_repository = 'ateeducacion/wp-' . $snippet_app_slug;
$snippet_app_answer     = repository( $snippet_app_repository );
if ( false !== ( $snippet_app_answer['private'] ?? null ) || ! is_string( $snippet_app_answer['clone_url'] ?? null ) ) {
	fwrite( STDERR, "{$snippet_app_repository} no es un repositorio público, o no existe: su código no se copia a este repositorio (R-4.7.3).\n" );
	exit( 1 );
}

$snippet_app_clone = sys_get_temp_dir() . '/snippet-app-consumer-' . bin2hex( random_bytes( 6 ) );
// Also when run() or a missing file ends the script.
register_shutdown_function( __NAMESPACE__ . '\\run', array( 'rm', '-rf', $snippet_app_clone ) );
run( array( 'git', '-c', 'credential.helper=', 'clone', '--quiet', '--no-checkout', $snippet_app_answer['clone_url'], $snippet_app_clone ) );
run( array( 'git', '-C', $snippet_app_clone, '-c', 'advice.detachedHead=false', 'checkout', '--quiet', $snippet_app_commit ) );

$snippet_app_contents = array();
foreach ( wanted( $snippet_app_options ) as $snippet_app_wanted => $snippet_app_required ) {
	if ( ! $snippet_app_required && ! file_exists( $snippet_app_clone . '/' . $snippet_app_wanted ) ) {
		continue;
	}
	foreach ( files( $snippet_app_clone, $snippet_app_wanted ) as $snippet_app_path ) {
		$snippet_app_content = @file_get_contents( $snippet_app_clone . '/' . $snippet_app_path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Reported below.
		if ( false === $snippet_app_content ) {
			fwrite( STDERR, "{$snippet_app_path} no existe en {$snippet_app_repository}@{$snippet_app_commit}.\n" );
			exit( 1 );
		}
		$snippet_app_contents[ $snippet_app_path ] = $snippet_app_content;
	}
}
ksort( $snippet_app_contents, SORT_STRING );

$snippet_app_old = json_decode( (string) @file_get_contents( $snippet_app_fixture . '/source.json' ), true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- The first copy has no source.json.
foreach ( array_keys( (array) ( is_array( $snippet_app_old ) ? $snippet_app_old['files'] ?? array() : array() ) ) as $snippet_app_path ) {
	remove( $snippet_app_fixture, (string) $snippet_app_path );
}
foreach ( $snippet_app_contents as $snippet_app_path => $snippet_app_content ) {
	@mkdir( dirname( $snippet_app_fixture . '/' . $snippet_app_path ), 0777, true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- It may exist.
	file_put_contents( $snippet_app_fixture . '/' . $snippet_app_path, $snippet_app_content );
}
$snippet_app_hashes = array_map( static fn ( string $content ): string => hash( 'sha256', $content ), $snippet_app_contents );

$snippet_app_source = array(
	'repository' => 'https://github.com/' . $snippet_app_repository,
	'commit'     => $snippet_app_commit,
	'files'      => $snippet_app_hashes,
);
file_put_contents( $snippet_app_fixture . '/source.json', json_encode( $snippet_app_source, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n" );
echo count( $snippet_app_hashes ), " ficheros de {$snippet_app_repository}@{$snippet_app_commit}\n";
