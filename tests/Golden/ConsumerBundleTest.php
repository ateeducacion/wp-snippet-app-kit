<?php
/**
 * Tests the kit against the versioned bundles of the public apps (R-4.7.1).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Golden;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SnippetAppKit\Build\Packer;
use SnippetAppKit\Tests\Support\Golden;
use SnippetAppKit\Tests\Support\Process;
use SnippetAppKit\Tests\Support\TempDir;

/**
 * Each public app with a fixture in tests/fixtures/consumers/.
 */
final class ConsumerBundleTest extends TestCase {

	/**
	 * The fixtures, one per app.
	 *
	 * @return array<string, array{string}> Slug => fixture directory.
	 */
	public static function consumers(): array {
		$dirs = glob( __DIR__ . '/../fixtures/consumers/*', GLOB_ONLYDIR );
		$dirs = false === $dirs ? array() : $dirs;
		return array_combine( array_map( 'basename', $dirs ), array_map( static fn ( string $dir ): array => array( (string) realpath( $dir ) ), $dirs ) );
	}

	/**
	 * R-4.7.1, R-4.6.2: the kit gives the versioned bundles but for the
	 * declared blocks, each of its class, and the declared diagnostics.
	 *
	 * @param string $dir Fixture directory.
	 */
	#[DataProvider( 'consumers' )]
	public function test_bundle( string $dir ): void {
		$this->assertSame( array(), Golden::problems( $dir ) );
	}

	/**
	 * R-4.7.2: the copied files are those source.json records.
	 *
	 * @param string $dir Fixture directory.
	 */
	#[DataProvider( 'consumers' )]
	public function test_copies( string $dir ): void {
		$this->assertSame( array(), Golden::tampered( $dir ) );
	}

	/**
	 * R-2.1.2: each bundle passes `php -l` with the PHP of the run, which CI
	 * sets from 8.3 to 8.6.
	 *
	 * @param string $dir Fixture directory.
	 */
	#[DataProvider( 'consumers' )]
	public function test_lint( string $dir ): void {
		$manifest    = json_decode( (string) file_get_contents( $dir . '/snippet-app.json' ), true );
		[ $bundles ] = Packer::pack( $dir, is_array( $manifest ) ? $manifest : array() );
		$this->assertNotSame( array(), $bundles );
		foreach ( $bundles as $output => $bundle ) {
			$file = TempDir::create() . '/' . basename( $output );
			file_put_contents( $file, $bundle );
			$this->assertSame( 0, Process::run( array( PHP_BINARY, '-l', $file ) )['code'], $output );
		}
	}
}
