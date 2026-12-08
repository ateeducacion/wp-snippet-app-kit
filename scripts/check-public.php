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
 * The output never shows the matched text, only the rule and file:line,
 * because CI logs are public too.
 *
 * Usage: php scripts/check-public.php   (from the repository root)
 *
 * Exit codes: 0 nothing found, 1 something found, 2 the check cannot run.
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Scripts\CheckPublic;

/**
 * Rules that name nothing private, so they can be versioned.
 *
 * @return list<array{name: string, pattern: string, advice: string}> Rules with PCRE patterns.
 */
function generic_rules(): array {
	return array(
		array(
			'name'    => 'ruta local de quien desarrolla',
			'pattern' => '~/(?:Users|home)/[a-z]~',
			'advice'  => 'Una ruta absoluta de un portátil no le sirve a nadie y dice quién eres: usa una relativa a la raíz.',
		),
		array(
			'name'    => 'dirección de correo',
			'pattern' => '~[A-Za-z0-9._%+-]+@(?!example\.|users\.noreply\.github\.com)[A-Za-z0-9-]+\.[A-Za-z0-9.-]*[A-Za-z]{2,}~',
			'advice'  => 'Un correo personal no se versiona. En ejemplos, usa example.org.',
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
		$pattern = '~' . str_replace( '~', '\\~', $rule['pattern'] ) . '~' . str_replace( 'g', '', $flags );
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
 * @param array<string, string>                                      $files Relative path => content.
 * @param list<array{name: string, pattern: string, advice: string}> $rules Rules.
 * @return array<string, list<string>> Rule name => `file:line` of each hit, in rule order.
 */
function scan( array $files, array $rules ): array {
	$hits = array();
	foreach ( $rules as $rule ) {
		foreach ( $files as $path => $content ) {
			foreach ( explode( "\n", $content ) as $index => $line ) {
				if ( 1 === preg_match( $rule['pattern'], $line ) ) {
					$hits[ $rule['name'] ][] = $path . ':' . ( $index + 1 );
				}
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
		if ( '' === $path || 1 === preg_match( '~(^|/)(vendor/|composer\.lock$|\.local/)~', $path ) || ! is_file( $root . '/' . $path ) ) {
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
 * @return list<array{name: string, pattern: string, advice: string}>|null Rules, or null when the private ones are unusable.
 */
function load_rules( string $root, ?string $env_json, $out ): ?array {
	$local = $root . '/.local/check-public.rules.json';
	$json  = $env_json ?? ( is_file( $local ) ? (string) file_get_contents( $local ) : null );
	if ( null === $json ) {
		fwrite( $out, "Sin reglas privadas: solo se aplican las genéricas.\n" );
		return generic_rules();
	}
	$extra = private_rules( $json );
	if ( null === $extra ) {
		fwrite( $out, "Las reglas privadas no son una lista JSON de { name, pattern, flags, advice } con patrones válidos.\n" );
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
 * @return int Exit code.
 */
function main( string $root, ?string $env_json, $out ): int {
	$rules = load_rules( $root, $env_json, $out );
	$files = null === $rules ? null : publishable_files( $root );
	if ( null === $rules || null === $files ) {
		fwrite( $out, null === $rules ? '' : "No se ha podido preguntar a git qué ficheros se versionan.\n" );
		return 2;
	}
	$hits = scan( $files, $rules );
	if ( array() === $hits ) {
		fwrite( $out, 'Publicación: nada que no pueda salir del repositorio (' . count( $files ) . ' ficheros, ' . count( $rules ) . " reglas).\n" );
		return 0;
	}
	foreach ( $rules as $rule ) {
		foreach ( $hits[ $rule['name'] ] ?? array() as $index => $place ) {
			fwrite( $out, ( 0 === $index ? "\n{$rule['name']}: {$rule['advice']}\n" : '' ) . "  {$place}\n" );
		}
	}
	return 1;
}

if ( isset( $argv ) && realpath( $argv[0] ) === __FILE__ ) {
	$rules_env = getenv( 'SNIPPET_APP_PUBLIC_RULES' );
	exit( main( (string) getcwd(), false === $rules_env || '' === $rules_env ? null : $rules_env, STDOUT ) );
}
