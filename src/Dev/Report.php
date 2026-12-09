<?php
/**
 * What the sync says.
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Dev;

/**
 * One line for each snippet and a summary (R-6.8), in the words of the
 * apps' sync today. An error, a snippet left inactive or a status that is
 * not one of the sync's makes it fail, once every line is out.
 *
 * @phpstan-import-type Result from Sync
 */
final class Report {

	/**
	 * What each status that is not an error is called.
	 */
	private const ACTIONS = array(
		'created'   => 'creado',
		'updated'   => 'actualizado',
		'unchanged' => 'sin cambios',
	);

	/**
	 * The lines of a sync, and whether it failed. A snippet that was saved
	 * but is left inactive counts under what was done to it and also as an
	 * error, as the apps count it today.
	 *
	 * @param list<Result> $results As Sync::run() gives them.
	 * @return array{list<string>, bool} The lines, and whether it failed.
	 */
	public static function of( array $results ): array {
		if ( array() === $results ) {
			return array( array( 'No se ha encontrado ningún fichero de snippet que sincronizar.' ), true );
		}
		$counts  = array_count_values( array_column( $results, 'status' ) ) + array_fill_keys( array_keys( self::ACTIONS ), 0 );
		$errors  = count( array_filter( $results, static fn ( array $result ): bool => self::failed( $result ) ) );
		$lines   = array_map( static fn ( array $result ): string => self::line( $result ), $results );
		$lines[] = sprintf( 'Resumen: %1$d creado(s), %2$d actualizado(s), %3$d sin cambios, %4$d error(es).', $counts['created'], $counts['updated'], $counts['unchanged'], $errors );
		return array( $lines, 0 < $errors );
	}

	/**
	 * Whether a snippet is an error: its status, one that is not of the
	 * sync, or that it was left inactive.
	 *
	 * @param Result $result The result.
	 * @return bool Whether it is.
	 */
	private static function failed( array $result ): bool {
		return ! isset( self::ACTIONS[ $result['status'] ] ) || ! $result['active'];
	}

	/**
	 * The line of one snippet.
	 *
	 * @param Result $result The result.
	 * @return string Its line.
	 */
	private static function line( array $result ): string {
		return match ( true ) {
			'error' === $result['status'] => sprintf( '- %s: ERROR — %s', $result['file'], $result['error'] ),
			! isset( self::ACTIONS[ $result['status'] ] ) => sprintf( '- %s: ERROR — estado de sincronización inesperado: %s', $result['file'], $result['status'] ),
			default => sprintf( '- %1$s → «%2$s» (ID %3$d): %4$s, %5$s', $result['file'], $result['name'], $result['id'], self::action( $result ), self::state( $result ) ),
		};
	}

	/**
	 * What happened to a snippet that is not an error.
	 *
	 * @param Result $result The result.
	 * @return string What happened.
	 */
	private static function action( array $result ): string {
		return self::ACTIONS[ $result['status'] ] . ( $result['reactivated'] ? ', reactivado' : '' );
	}

	/**
	 * How a snippet that is not an error was left.
	 *
	 * @param Result $result The result.
	 * @return string Active, with a warning or not, or the error.
	 */
	private static function state( array $result ): string {
		return match ( true ) {
			! $result['active'] => 'ERROR al activar: ' . $result['error'],
			'' === $result['error'] => 'activo',
			default => 'activo con AVISO — ' . $result['error'],
		};
	}
}
