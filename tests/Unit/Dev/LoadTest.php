<?php
/**
 * Tests for loading the sync without Composer (R-6.1).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Unit\Dev;

use PHPUnit\Framework\TestCase;
use SnippetAppKit\Tests\Support\Process;

/**
 * One `require` loads every class of src/Dev, without the autoload.
 */
final class LoadTest extends TestCase {

	/**
	 * Every class and interface of src/Dev, from its files.
	 *
	 * @return list<string> Their full names.
	 */
	private static function declared(): array {
		$files = glob( __DIR__ . '/../../../src/Dev/*.php' );
		$names = array_map( static fn ( string $file ): string => 'SnippetAppKit\\Dev\\' . basename( $file, '.php' ), false === $files ? array() : $files );
		return array_values( array_diff( $names, array( 'SnippetAppKit\\Dev\\load' ) ) );
	}

	/**
	 * R-6.1: in a PHP without the autoload, the one `require` declares them
	 * all; after the autoload, it declares nothing twice.
	 *
	 * Both run in a subprocess. The adapter calls WordPress, and compiled in
	 * this process, without it, it would get other branches than under
	 * WordPress, where its coverage is measured (ADR-0008).
	 */
	public function test_without_autoload(): void {
		$names = self::declared();
		$code  = 'array_map( fn ( $step ) => str_ends_with( $step, ".php" ) ? require $step : class_exists( $step ), explode( ",", $argv[1] ) ); foreach ( array_slice( $argv, 2 ) as $name ) { echo $name, " ", (int) ( class_exists( $name, false ) || interface_exists( $name, false ) ), "\n"; }';
		$load  = __DIR__ . '/../../../src/Dev/load.php';
		foreach ( array( $load, __DIR__ . '/../../../vendor/autoload.php,SnippetAppKit\\Dev\\Sync,' . $load ) as $steps ) {
			$run = Process::run( array( PHP_BINARY, '-n', '-r', $code, $steps, ...$names ) );
			$this->assertSame( '', $run['stderr'], $steps );
			$this->assertSame( implode( '', array_map( static fn ( string $name ): string => "{$name} 1\n", $names ) ), $run['stdout'], $steps );
		}
		$this->assertNotEmpty( $names, 'src/Dev tiene clases que cargar' );
		// Sync reads files with Build\Files, which load.php has to bring too.
		$run = Process::run( array( PHP_BINARY, '-n', '-r', 'require $argv[1]; echo (int) class_exists( "SnippetAppKit\\Build\\Files", false );', $load ) );
		$this->assertSame( '1', $run['stdout'] );
	}
}
