<?php
/**
 * Tests for what the sync says (R-6.8).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Unit\Dev;

use PHPUnit\Framework\TestCase;
use SnippetAppKit\Dev\Report;

/**
 * One line for each snippet and a summary, in the words of the apps today.
 */
final class ReportTest extends TestCase {

	/**
	 * One result.
	 *
	 * @param string $file        The file.
	 * @param string $status      Its status.
	 * @param bool   $active      Whether it ends active.
	 * @param string $error       The warning or the error.
	 * @param bool   $reactivated Whether it was activated unchanged.
	 * @return array{file: string, name: string, id: int, status: string, active: bool, error: string, reactivated: bool} The result.
	 */
	private static function outcome( string $file, string $status, bool $active = true, string $error = '', bool $reactivated = false ): array {
		return array(
			'file'        => $file,
			'name'        => 'EVT ' . $file,
			'id'          => 4,
			'status'      => $status,
			'active'      => $active,
			'error'       => $error,
			'reactivated' => $reactivated,
		);
	}

	/**
	 * R-6.8: every snippet and the summary; an error, a snippet left
	 * inactive or an unknown status fail it, after every line.
	 */
	public function test_lines(): void {
		$this->assertSame(
			array(
				array(
					'- a.php → «EVT a.php» (ID 4): creado, activo',
					'- b.php → «EVT b.php» (ID 4): actualizado, activo con AVISO — activado saltando el validador',
					'- c.php → «EVT c.php» (ID 4): sin cambios, activo',
					'- d.php → «EVT d.php» (ID 4): sin cambios, reactivado, activo',
					'- e.php: ERROR — bloqueado',
					'- f.php → «EVT f.php» (ID 4): creado, ERROR al activar: Cannot redeclare',
					'- g.php: ERROR — estado de sincronización inesperado: moved',
					'Resumen: 2 creado(s), 1 actualizado(s), 2 sin cambios, 3 error(es).',
				),
				true,
			),
			Report::of(
				array(
					self::outcome( 'a.php', 'created' ),
					self::outcome( 'b.php', 'updated', true, 'activado saltando el validador' ),
					self::outcome( 'c.php', 'unchanged' ),
					self::outcome( 'd.php', 'unchanged', true, '', true ),
					self::outcome( 'e.php', 'error', true, 'bloqueado' ),
					self::outcome( 'f.php', 'created', false, 'Cannot redeclare' ),
					self::outcome( 'g.php', 'moved' ),
				)
			)
		);
	}

	/**
	 * R-6.8: with nothing wrong it does not fail, and a warning is not an
	 * error.
	 */
	public function test_success(): void {
		$this->assertSame(
			array(
				array(
					'- a.php → «EVT a.php» (ID 4): actualizado, activo con AVISO — forzado',
					'Resumen: 0 creado(s), 1 actualizado(s), 0 sin cambios, 0 error(es).',
				),
				false,
			),
			Report::of( array( self::outcome( 'a.php', 'updated', true, 'forzado' ) ) )
		);
	}

	/**
	 * Without snippet files there is nothing to sync, and that fails.
	 */
	public function test_nothing(): void {
		$this->assertSame( array( array( 'No se ha encontrado ningún fichero de snippet que sincronizar.' ), true ), Report::of( array() ) );
	}
}
