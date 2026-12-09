<?php
/**
 * Publication check (R-16.6).
 *
 * This repository is public. Nothing it versions may name a private
 * repository, its prefix or its code, nor data of a deployment. The generic
 * rules live here; the ones that name something cannot be versioned, because
 * they would publish what they look for. Those come from the
 * SNIPPET_APP_PUBLIC_RULES variable (a CI secret) or from
 * .local/check-public.rules.json, with the same shape as in the apps:
 * [ { "name", "pattern", "flags", "advice" } ].
 *
 * The output never shows the matched text, only `file:line: rule — advice`
 * on STDERR, because CI logs are public too. Private patterns get the `u`
 * modifier, so that `i` folds accented letters as it does in JavaScript.
 *
 * Usage: php scripts/check-public.php   (anywhere inside the repository)
 *
 * Exit codes: 0 nothing found, 1 something found, 2 the check cannot run.
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Scripts\CheckPublic;

/**
 * Rules that name nothing private, so they can be versioned.
 *
 * A rule reads every line of every file, except the files its `skip` matches;
 * with `path`, it reads the path instead.
 *
 * @return list<array{name: string, pattern: string, advice: string, skip?: string, path?: true}> Rules with PCRE patterns.
 */
function generic_rules(): array {
	return array(
		array(
			'name'    => 'ruta local de quien desarrolla',
			'pattern' => '~/(?:Users|home)/[A-Za-z]|[A-Za-z]:\\\\Users\\\\~',
			'advice'  => 'Una ruta absoluta de un portátil no le sirve a nadie y dice quién eres: usa una relativa a la raíz.',
		),
		// The golden copies of the public apps (R-4.7.2) carry two sample
		// addresses at ejemplo.*, which is a real domain: those two pass, and
		// any other address there does not.
		array(
			'name'    => 'dirección de correo',
			'pattern' => '~(?<![A-Za-z0-9._%+-])(?!(?:ana\.perez@ejemplo\.org|jos@ejemplo\.es)\b)[A-Za-z0-9._%+-]+@(?!example\.|users\.noreply\.github\.com)[A-Za-z0-9-]+\.[A-Za-z0-9.-]*[A-Za-z]{2,}~',
			'advice'  => 'Un correo personal no se versiona. En ejemplos, usa example.org.',
			'skip'    => '~(^|/)composer\.lock$~',
		),
		array(
			'name'    => 'fichero de .local',
			'pattern' => '~(^|/)\.local/~',
			'advice'  => 'Lo que hay en .local/ no se versiona: sácalo del índice y deja .local/ en .gitignore.',
			'path'    => true,
		),
	);
}

/**
 * Converts private rules written for JavaScript into PCRE rules.
 *
 * @param string $json JSON list of { name, pattern, flags, advice }.
 * @return list<array{name: string, pattern: string, advice: string}>|null Rules, or null when the JSON is not usable.
 */
function private_rules( string $json ): ?array {
	$decoded = json_decode( $json, true );
	if ( ! is_array( $decoded ) ) {
		return null;
	}
	$rules = array();
	foreach ( $decoded as $rule ) {
		if ( ! is_array( $rule ) || ! is_string( $rule['name'] ?? null ) || ! is_string( $rule['pattern'] ?? null ) ) {
			return null;
		}
		$flags   = is_string( $rule['flags'] ?? null ) ? $rule['flags'] : '';
		$pattern = "\x01" . $rule['pattern'] . "\x01" . str_replace( array( 'g', 'u' ), '', $flags ) . 'u';
		if ( false === @preg_match( $pattern, '' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- an invalid pattern is reported below, not as a warning.
			return null;
		}
		$rules[] = array(
			'name'    => $rule['name'],
			'pattern' => $pattern,
			'advice'  => is_string( $rule['advice'] ?? null ) ? $rule['advice'] : '',
		);
	}
	return $rules;
}

/**
 * Finds the lines that break a rule.
 *
 * @param array<string, string>                                                                  $files Relative path => content.
 * @param list<array{name: string, pattern: string, advice: string, skip?: string, path?: true}> $rules Rules.
 * @return list<string> `file:line: rule — advice` of each hit, in rule order.
 * @throws \RuntimeException If a pattern cannot be evaluated (backtrack limit, invalid UTF-8).
 */
function scan( array $files, array $rules ): array {
	$hits = array();
	foreach ( $rules as $rule ) {
		foreach ( $files as $path => $content ) {
			if ( isset( $rule['skip'] ) && 1 === preg_match( $rule['skip'], $path ) ) {
				continue;
			}
			foreach ( isset( $rule['path'] ) ? array( $path ) : explode( "\n", $content ) as $index => $line ) {
				$found = preg_match( $rule['pattern'], $line );
				if ( false === $found ) {
					throw new \RuntimeException( "{$path}:" . ( $index + 1 ) . ": la regla «{$rule['name']}» no se puede evaluar: " . preg_last_error_msg() );
				}
				$hits = array_merge( $hits, 1 === $found ? array( "{$path}:" . ( $index + 1 ) . ": {$rule['name']} — {$rule['advice']}" ) : array() );
			}
		}
	}
	return $hits;
}

/**
 * Reads what git would publish: tracked files and untracked ones not ignored.
 *
 * @param string $root Repository root.
 * @return array<string, string>|null Relative path => content of each text file, or null without git.
 */
function publishable_files( string $root ): ?array {
	$output = array();
	$code   = 0;
	exec( 'git -C ' . escapeshellarg( $root ) . ' ls-files -z --cached --others --exclude-standard 2>/dev/null', $output, $code );
	if ( 0 !== $code ) {
		return null;
	}
	$files = array();
	foreach ( explode( "\0", implode( "\n", $output ) ) as $path ) {
		if ( '' === $path || ! is_file( $root . '/' . $path ) ) {
			continue;
		}
		$content = (string) file_get_contents( $root . '/' . $path );
		if ( ! str_contains( $content, "\0" ) ) {
			$files[ $path ] = $content;
		}
	}
	ksort( $files, SORT_STRING );
	return $files;
}

/**
 * Loads the rules: the generic ones and, if there are any, the private ones.
 *
 * @param string      $root     Repository root.
 * @param string|null $env_json Private rules from the environment, if any.
 * @param resource    $out      Stream for the report.
 * @param resource    $err      Stream for errors.
 * @return list<array{name: string, pattern: string, advice: string, skip?: string, path?: true}>|null Rules, or null when the private ones are unusable.
 */
function load_rules( string $root, ?string $env_json, $out, $err ): ?array {
	$local = $root . '/.local/check-public.rules.json';
	$json  = $env_json ?? ( is_file( $local ) ? (string) file_get_contents( $local ) : null );
	if ( null === $json ) {
		fwrite( $out, "Sin reglas privadas: solo se aplican las genéricas.\n" );
		return generic_rules();
	}
	$extra = private_rules( $json );
	if ( null === $extra ) {
		fwrite( $err, "Las reglas privadas no son una lista JSON de { name, pattern, flags, advice } con patrones válidos.\n" );
		return null;
	}
	return array_merge( generic_rules(), $extra );
}

/**
 * Runs the check.
 *
 * @param string      $root     Repository root.
 * @param string|null $env_json Private rules from the environment, if any.
 * @param resource    $out      Stream for the report.
 * @param resource    $err      Stream for hits and errors.
 * @return int Exit code.
 */
function main( string $root, ?string $env_json, $out, $err ): int {
	$rules = load_rules( $root, $env_json, $out, $err );
	$files = null === $rules ? null : publishable_files( $root );
	if ( null === $rules || null === $files ) {
		fwrite( $err, null === $rules ? '' : "No se ha podido preguntar a git qué ficheros se versionan.\n" );
		return 2;
	}
	try {
		$hits = scan( $files, $rules );
	} catch ( \RuntimeException $e ) {
		fwrite( $err, $e->getMessage() . "\n" );
		return 2;
	}
	fwrite( $err, implode( '', array_map( static fn ( string $hit ): string => $hit . "\n", $hits ) ) );
	if ( array() !== $hits ) {
		return 1;
	}
	fwrite( $out, 'Publicación: nada que no pueda salir del repositorio (' . count( $files ) . ' ficheros, ' . count( $rules ) . " reglas).\n" );
	return 0;
}

if ( isset( $argv ) && realpath( $argv[0] ) === __FILE__ ) {
	$rules_env = getenv( 'SNIPPET_APP_PUBLIC_RULES' );
	$toplevel  = array();
	exec( 'git rev-parse --show-toplevel 2>/dev/null', $toplevel );
	exit( main( $toplevel[0] ?? (string) getcwd(), false === $rules_env || '' === $rules_env ? null : $rules_env, STDOUT, STDERR ) );
}
