<?php
/**
 * Syncing the snippet files with Code Snippets.
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Dev;

use SnippetAppKit\Build\Files;

/**
 * What to do with each snippet file (R-6.4): it decides, and the plugin
 * makes the calls. A stored snippet is found by its exact name, and saved
 * again only when its managed state changed.
 *
 * @phpstan-import-type Stored from Plugin
 * @phpstan-import-type Fields from Plugin
 * @phpstan-type Result array{file: string, name: string, id: int, status: string, active: bool, error: string, reactivated: bool}
 */
final class Sync {

	/**
	 * What a locked snippet whose code changed is told: Code Snippets would
	 * keep its code and report it saved.
	 */
	public const LOCKED = 'El snippet está bloqueado en Code Snippets y su código difiere del repositorio; desbloquéelo para poder actualizarlo.';

	/**
	 * Syncs every `*.php` of a directory, each on its own: a problem in one
	 * does not undo the others (R-6.8).
	 *
	 * @param Plugin $plugin Code Snippets.
	 * @param string $dir    `snippets.dir`, absolute.
	 * @param string $tag    `snippets.tag`.
	 * @return list<Result> What happened to each file, by name.
	 */
	public static function run( Plugin $plugin, string $dir, string $tag ): array {
		$snippets = $plugin->snippets();
		$files    = self::files( $dir );
		$codes    = array_map( static fn ( string $file ): string|false => self::read( $dir, $file ), $files );
		$headers  = array_map( static fn ( string|false $code ): array => self::header_of( $code ), $codes );
		$clashes  = self::clashes( array_column( $snippets, 'name' ), array_column( $headers, 'name' ) );
		$stored   = array_column( $snippets, null, 'name' );
		return array_map(
			static fn ( string $file, string|false $code, array $header ): array => array( 'file' => $file ) + self::snippet( $plugin, $stored, $clashes, $header, $code, $tag ),
			$files,
			$codes,
			$headers
		);
	}

	/**
	 * The header of a snippet file, or an empty one if it cannot be read.
	 *
	 * @param string|false $code Its contents, or false.
	 * @return array{name: string, desc: string, scope: string, priority: int} The header.
	 */
	private static function header_of( string|false $code ): array {
		return SnippetHeader::parse( false === $code ? '' : $code );
	}

	/**
	 * What happens to one file that could be read or not.
	 *
	 * @param Plugin                                                          $plugin  Code Snippets.
	 * @param array<string, Stored>                                           $stored  The stored snippets, by name.
	 * @param array<int|string, string>                                       $clashes The names that two files or two stored snippets share.
	 * @param array{name: string, desc: string, scope: string, priority: int} $header  Its header.
	 * @param string|false                                                    $code    Its code, as stored, or false.
	 * @param string                                                          $tag     `snippets.tag`.
	 * @return array{name: string, id: int, status: string, active: bool, error: string, reactivated: bool} The result.
	 */
	private static function snippet( Plugin $plugin, array $stored, array $clashes, array $header, string|false $code, string $tag ): array {
		return match ( true ) {
			false === $code => self::result( '', 0, 'error', false, 'No se pudo leer el fichero.' ),
			1 !== preg_match( '//u', $code ) => self::result( '', 0, 'error', false, 'El fichero no está en UTF-8, y WordPress no lo guardaría en la base de datos.' ),
			default => self::header( $plugin, $stored, $clashes, $header, ManagedState::code( $code ), $tag ),
		};
	}

	/**
	 * The names that do not say which snippet they are: a name is how a
	 * file finds its snippet, so one that two files or two stored snippets
	 * share would let the last one win without a word.
	 *
	 * @param list<string> $stored The names of the stored snippets.
	 * @param list<string> $files  The names in the headers of the files.
	 * @return array<int|string, string> The error, by name.
	 */
	private static function clashes( array $stored, array $files ): array {
		$twice = static fn ( string ...$names ): array => array_filter( array_count_values( $names ), static fn ( int $count ): bool => 1 < $count );
		return array_map( static fn (): string => 'Otro fichero tiene el mismo "Snippet Name:"; cada snippet necesita un nombre propio.', $twice( ...$files ) )
			+ array_map( static fn (): string => 'Code Snippets tiene más de un snippet con este nombre, contando los de la papelera, y no se sabe cuál es el del repositorio; deje uno solo.', $twice( ...$stored ) );
	}

	/**
	 * The snippet files of a directory, those of `glob( '<dir>/*.php' )` in
	 * its order, as in the apps' sync today: no hidden ones, and none if the
	 * directory does not exist or cannot be listed.
	 *
	 * @param string $dir Its path, which may have `*`, `?` or `[` in it.
	 * @return list<string> Their names.
	 */
	private static function files( string $dir ): array {
		return array_keys( iterator_to_array( new \GlobIterator( addcslashes( $dir, '\\*?[' ) . '/*.php', \FilesystemIterator::KEY_AS_FILENAME ) ) );
	}

	/**
	 * Contents of a snippet file, if it is a readable file of the directory.
	 *
	 * @param string $dir  The directory.
	 * @param string $file Its name.
	 * @return string|false Its contents, or false if it cannot be read or is
	 *                      not a file, such as a directory called `x.php`.
	 */
	private static function read( string $dir, string $file ): string|false {
		$path = Files::confined( $dir, $file );
		return '' === $path ? false : Files::contents( $path );
	}

	/**
	 * What happens to a file that could be read.
	 *
	 * @param Plugin                                                          $plugin  Code Snippets.
	 * @param array<string, Stored>                                           $stored  The stored snippets, by name.
	 * @param array<int|string, string>                                       $clashes The names that two files or two stored snippets share.
	 * @param array{name: string, desc: string, scope: string, priority: int} $header  Its header.
	 * @param string                                                          $code   Its code, as stored.
	 * @param string                                                          $tag    `snippets.tag`.
	 * @return array{name: string, id: int, status: string, active: bool, error: string, reactivated: bool} The result.
	 */
	private static function header( Plugin $plugin, array $stored, array $clashes, array $header, string $code, string $tag ): array {
		$fields = array(
			'name'     => $header['name'],
			'desc'     => $header['desc'],
			'code'     => $code,
			'tags'     => array( $tag ),
			'scope'    => $header['scope'],
			'priority' => $header['priority'],
		);
		return match ( true ) {
			'' === $header['name'] => self::result( '', 0, 'error', false, 'Falta la cabecera "Snippet Name:" en el fichero.' ),
			isset( $clashes[ $header['name'] ] ) => self::result( $header['name'], 0, 'error', false, $clashes[ $header['name'] ] ),
			isset( $stored[ $header['name'] ] ) => self::existing( $plugin, $stored[ $header['name'] ], $fields ),
			default => self::saved( $plugin, $fields, null, 'created' ),
		};
	}

	/**
	 * What happens to a snippet that is stored already. Saving it again
	 * without a change would rewrite the row, its `modified` and its caches,
	 * and run its code once more, so it is only activated if it is not.
	 *
	 * @param Plugin $plugin  Code Snippets.
	 * @param Stored $current The stored snippet.
	 * @param Fields $fields  The managed fields from the file.
	 * @return array{name: string, id: int, status: string, active: bool, error: string, reactivated: bool} The result.
	 */
	private static function existing( Plugin $plugin, array $current, array $fields ): array {
		$same = hash_equals( self::fingerprint( $current ), self::fingerprint( $fields ) );
		return match ( true ) {
			$same => self::unchanged( $plugin, $current ),
			self::locked_out( $current, $fields ) => self::result( $current['name'], $current['id'], 'error', $current['active'], self::LOCKED ),
			default => self::saved( $plugin, $fields, $current['id'], 'updated' ),
		};
	}

	/**
	 * The fingerprint of what the repository manages of a snippet.
	 *
	 * @param Stored|Fields $snippet A stored snippet, or the fields of a file.
	 * @return string Its fingerprint.
	 */
	private static function fingerprint( array $snippet ): string {
		return ManagedState::fingerprint( ManagedState::of( $snippet['code'], $snippet['desc'], $snippet['scope'], $snippet['priority'], $snippet['tags'] ) );
	}

	/**
	 * Whether a snippet is locked and its code changed: Code Snippets keeps
	 * the code of a locked snippet, so the change cannot be saved, and
	 * nothing else of it is, so that it is not left half done.
	 *
	 * @param Stored $current The stored snippet.
	 * @param Fields $fields  The managed fields from the file.
	 * @return bool Whether it is.
	 */
	private static function locked_out( array $current, array $fields ): bool {
		return $current['locked'] && ManagedState::code( $current['code'] ) !== $fields['code'];
	}

	/**
	 * An unchanged snippet: active, or activated.
	 *
	 * @param Plugin $plugin  Code Snippets.
	 * @param Stored $current The stored snippet.
	 * @return array{name: string, id: int, status: string, active: bool, error: string, reactivated: bool} The result.
	 */
	private static function unchanged( Plugin $plugin, array $current ): array {
		if ( $current['active'] ) {
			return self::result( $current['name'], $current['id'], 'unchanged', true, '' );
		}
		[ $active, $error ] = self::activate( $plugin, $current['id'], $current['code'] );
		return self::result( $current['name'], $current['id'], 'unchanged', $active, $error, $active );
	}

	/**
	 * Saves a snippet and leaves it active, as the row read again says.
	 *
	 * @param Plugin   $plugin Code Snippets.
	 * @param Fields   $fields The managed fields from the file.
	 * @param int|null $id     The stored snippet, or null for a new one.
	 * @param string   $status `created` or `updated`.
	 * @return array{name: string, id: int, status: string, active: bool, error: string, reactivated: bool} The result.
	 */
	private static function saved( Plugin $plugin, array $fields, ?int $id, string $status ): array {
		$saved = $plugin->save( $fields, $id );
		if ( 0 === $saved ) {
			return self::result( $fields['name'], 0, 'error', false, 'No se pudo guardar el snippet en la base de datos.' );
		}
		// Activating an active snippet updates no row, which Code Snippets reports as a failure.
		[ $active, $error ] = $plugin->active( $saved ) ? array( true, '' ) : self::activate( $plugin, $saved, $fields['code'] );
		return self::result( $fields['name'], $saved, $status, $active, $error );
	}

	/**
	 * Activates a snippet. If the validator of Code Snippets rejects it and
	 * PHP compiles it, activates it in the table with a warning (R-6.6). A
	 * failure that is not the validator's, such as one of the database or of
	 * the code at run time, is reported as it is: it is not bypassed.
	 *
	 * @param Plugin $plugin Code Snippets.
	 * @param int    $id     The snippet.
	 * @param string $code   Its code.
	 * @return array{bool, string} Whether it is active, and the warning or the error.
	 */
	private static function activate( Plugin $plugin, int $id, string $code ): array {
		$error = self::activation( $plugin, $id );
		return match ( true ) {
			'' === $error => self::verified( $plugin, $id ),
			self::false_positive( $plugin, $id, $code ) && self::forced( $plugin, $id ) => array( true, 'activado saltando el validador de Code Snippets: ' . $error ),
			default => array( false, $error ),
		};
	}

	/**
	 * Whether the plugin left the snippet active when it said it activated it.
	 *
	 * @param Plugin $plugin Code Snippets.
	 * @param int    $id     The snippet.
	 * @return array{bool, string} Whether it is active, and the error if it is not.
	 */
	private static function verified( Plugin $plugin, int $id ): array {
		return $plugin->active( $id ) ? array( true, '' ) : array( false, 'No se pudo activar el snippet.' );
	}

	/**
	 * Activates a snippet, and turns an unexpected error into its message, so
	 * that it does not stop the others.
	 *
	 * @param Plugin $plugin Code Snippets.
	 * @param int    $id     The snippet.
	 * @return string Nothing if it did, or why not.
	 */
	private static function activation( Plugin $plugin, int $id ): string {
		try {
			return $plugin->activate( $id );
		} catch ( \Throwable $thrown ) {
			return $thrown->getMessage();
		}
	}

	/**
	 * Whether the validator rejects this snippet and PHP compiles it: the
	 * rejection is the validator's, not a real error of the code.
	 *
	 * @param Plugin $plugin Code Snippets.
	 * @param int    $id     The snippet.
	 * @param string $code   Its code.
	 * @return bool Whether it is.
	 */
	private static function false_positive( Plugin $plugin, int $id, string $code ): bool {
		try {
			return '' !== $plugin->invalid( $id ) && self::lints( $code );
		} catch ( \Throwable ) {
			return false;
		}
	}

	/**
	 * Whether forcing the activation worked and the snippet is active now.
	 *
	 * @param Plugin $plugin Code Snippets.
	 * @param int    $id     The snippet.
	 * @return bool Whether it is.
	 */
	private static function forced( Plugin $plugin, int $id ): bool {
		try {
			return $plugin->force( $id ) && $plugin->active( $id );
		} catch ( \Throwable ) {
			return false;
		}
	}

	/**
	 * Whether PHP compiles the code: `php -l`, which also sees the compile
	 * errors that tokenizing alone does not.
	 *
	 * @param string $code Its code, with or without the opening tag.
	 * @return bool Whether it does.
	 */
	private static function lints( string $code ): bool {
		$file = tempnam( sys_get_temp_dir(), 'snippet-app-' );
		if ( false === $file ) {
			return false;
		}
		$written = false !== file_put_contents( $file, "<?php\n" . self::body( $code ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temporary file of the host, not of WordPress.
		$ok      = $written && self::lints_file( $file );
		unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- The temporary file it just made.
		return $ok;
	}

	/**
	 * Whether a file passes `php -l`.
	 *
	 * @param string $file Its path.
	 * @return bool Whether it does.
	 */
	private static function lints_file( string $file ): bool {
		$lines = array();
		$code  = 0;
		exec( escapeshellarg( PHP_BINARY ) . ' -n -l ' . escapeshellarg( $file ), $lines, $code ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- R-6.6: the same php -l the packer uses.
		return 0 === $code;
	}

	/**
	 * The code without the opening tag, if it has one.
	 *
	 * @param string $code Its code.
	 * @return string The code that goes after `<?php`.
	 */
	private static function body( string $code ): string {
		return (string) preg_replace( '/^\s*<\?php/', '', $code );
	}

	/**
	 * One result.
	 *
	 * @param string $name        The snippet's name.
	 * @param int    $id          Its id, or 0.
	 * @param string $status      `created`, `updated`, `unchanged` or `error`.
	 * @param bool   $active      Whether it ends active.
	 * @param string $error       The warning or the error, or nothing.
	 * @param bool   $reactivated Whether an unchanged snippet was activated.
	 * @return array{name: string, id: int, status: string, active: bool, error: string, reactivated: bool} The result.
	 */
	private static function result( string $name, int $id, string $status, bool $active, string $error, bool $reactivated = false ): array {
		return array(
			'name'        => $name,
			'id'          => $id,
			'status'      => $status,
			'active'      => $active,
			'error'       => $error,
			'reactivated' => $reactivated,
		);
	}
}
