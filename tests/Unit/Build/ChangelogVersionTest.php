<?php
/**
 * Tests for the version of a bundle (R-4.2.2).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Unit\Build;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SnippetAppKit\Build\ChangelogVersion;

/**
 * The version is the first `## [X.Y.Z]`.
 */
final class ChangelogVersionTest extends TestCase {

	/**
	 * CHANGELOGs and their version.
	 *
	 * @return array<string, array{string, string}> Name => CHANGELOG and version.
	 */
	public static function changelogs(): array {
		return array(
			'after Unreleased'  => array( "# Changelog\n\n## [Unreleased]\n\n- x\n\n## [10.20.30] - 2026-12-01\n\n## [1.0.0]\n", '10.20.30' ),
			'on the first line' => array( "## [0.1.2]\n", '0.1.2' ),
			'with CRLF'         => array( "# Changelog\r\n## [1.2.3]\r\n", '1.2.3' ),
		);
	}

	/**
	 * R-4.2.2: the first heading with three numbers wins.
	 *
	 * @param string $changelog CHANGELOG.
	 * @param string $version   Expected version.
	 */
	#[DataProvider( 'changelogs' )]
	public function test_version( string $changelog, string $version ): void {
		$this->assertSame( array( $version, array() ), ChangelogVersion::read( 'CHANGELOG.md', $changelog ) );
	}

	/**
	 * CHANGELOGs without a version.
	 *
	 * @return array<string, array{string}> Name => CHANGELOG.
	 */
	public static function without(): array {
		return array(
			'only Unreleased'      => array( "## [Unreleased]\n" ),
			'two numbers'          => array( "## [1.2]\n" ),
			'not at the start'     => array( "Ver ## [1.2.3]\n" ),
			'a third-level header' => array( "### [1.2.3]\n" ),
			'empty'                => array( '' ),
		);
	}

	/**
	 * R-4.2.2: without a version, one diagnostic on line 1 of the CHANGELOG.
	 *
	 * @param string $changelog CHANGELOG.
	 */
	#[DataProvider( 'without' )]
	public function test_without_version( string $changelog ): void {
		[ $version, $diagnostics ] = ChangelogVersion::read( 'docs/CHANGELOG.md', $changelog );
		$this->assertSame( '', $version );
		$this->assertSame( array( 'docs/CHANGELOG.md:1: no tiene ningún encabezado `## [X.Y.Z]` del que sacar la versión del bundle; `## [Unreleased]` no cuenta' ), array_map( static fn ( $d ): string => $d->format(), $diagnostics ) );
	}
}
