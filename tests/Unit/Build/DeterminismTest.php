<?php
/**
 * Tests that the same inputs give the same bytes (R-2.4.1).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Unit\Build;

use PHPUnit\Framework\TestCase;
use SnippetAppKit\Tests\Support\Process;
use SnippetAppKit\Tests\Support\TempDir;

/**
 * Path, order of creation, time zone, locale and working directory change nothing.
 */
final class DeterminismTest extends TestCase {

	private const EJE = __DIR__ . '/../../fixtures/apps/eje';

	/**
	 * Copies the example app, creating its files in some order.
	 *
	 * @param bool $reverse Whether to create them in reverse order.
	 * @return string Path of the copy.
	 */
	private static function copy( bool $reverse ): string {
		$root  = (string) realpath( self::EJE );
		$files = array_keys( iterator_to_array( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root, \FilesystemIterator::SKIP_DOTS ) ) ) );
		usort( $files, strcmp( ... ) );
		$files = $reverse ? array_reverse( $files ) : $files;
		$copy  = TempDir::create() . '/' . ( $reverse ? 'otra/ruta' : 'eje' );
		foreach ( $files as $file ) {
			TempDir::write( $copy . substr( $file, strlen( $root ) ), (string) file_get_contents( $file ) );
		}
		return $copy;
	}

	/**
	 * Packs a copy in a subprocess.
	 *
	 * @param string                $project Path of the copy.
	 * @param string                $cwd     Working directory.
	 * @param array<string, string> $env     Environment.
	 * @return string What the subprocess prints: the hash of each bundle.
	 */
	private static function pack( string $project, string $cwd, array $env ): string {
		$run = Process::run( array( PHP_BINARY, (string) realpath( __DIR__ . '/../../Support/bin/pack.php' ), $project ), $cwd, $env + array( 'PATH' => (string) getenv( 'PATH' ) ) );
		return $run['stdout'] . $run['stderr'];
	}

	/**
	 * R-2.4.1: two copies, different paths and order of creation, different
	 * TZ, LC_ALL and working directory: the same bytes, those versioned.
	 */
	public function test_same_bytes(): void {
		$expected = json_encode(
			array(
				'snippets/eje-app.php'   => hash( 'sha256', (string) file_get_contents( self::EJE . '/snippets/eje-app.php' ) ),
				'snippets/eje-ayuda.php' => hash( 'sha256', (string) file_get_contents( self::EJE . '/snippets/eje-ayuda.php' ) ),
			)
		);
		$first    = self::copy( false );
		$second   = self::copy( true );
		$this->assertSame(
			$expected,
			self::pack(
				$first,
				$first,
				array(
					'TZ'     => 'UTC',
					'LC_ALL' => 'C',
				)
			)
		);
		$this->assertSame(
			$expected,
			self::pack(
				$second,
				sys_get_temp_dir(),
				array(
					'TZ'     => 'Pacific/Kiritimati',
					'LC_ALL' => 'tr_TR.UTF-8',
				)
			)
		);
	}
}
