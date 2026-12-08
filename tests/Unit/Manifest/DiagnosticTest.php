<?php
/**
 * Tests for Diagnostic (R-2.5.1, R-2.5.3).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Unit\Manifest;

use PHPUnit\Framework\TestCase;
use SnippetAppKit\Manifest\Diagnostic;

/**
 * Diagnostics print as `path:location: message` and sort by path and location.
 */
final class DiagnosticTest extends TestCase {

	/**
	 * A source diagnostic carries the line, a manifest one the JSON pointer.
	 */
	public function test_format(): void {
		$this->assertSame( 'src/A.php:12: falta el namespace', ( new Diagnostic( 'src/A.php', 12, 'falta el namespace' ) )->format() );
		$this->assertSame( 'snippet-app.json:/bundles/0/name: no es un slug', ( new Diagnostic( 'snippet-app.json', '/bundles/0/name', 'no es un slug' ) )->format() );
	}

	/**
	 * Path first, compared as bytes, then line as a number.
	 */
	public function test_sort_by_path_then_line(): void {
		$sorted = Diagnostic::sort(
			array(
				new Diagnostic( 'src/b.php', 1, 'b1' ),
				new Diagnostic( 'src/a.php', 10, 'a10' ),
				new Diagnostic( 'src/B.php', 5, 'B5' ),
				new Diagnostic( 'src/a.php', 9, 'a9' ),
			)
		);
		$this->assertSame( array( 'B5', 'a9', 'a10', 'b1' ), array_map( static fn ( Diagnostic $d ): string => $d->message, $sorted ) );
	}

	/**
	 * A path sorts before a longer path that starts with it, whatever the lines.
	 */
	public function test_sort_path_before_its_extensions(): void {
		$sorted = Diagnostic::sort(
			array(
				new Diagnostic( 'src/a0', 1, 'a0:1' ),
				new Diagnostic( 'src/a', 5, 'a:5' ),
			)
		);
		$this->assertSame( array( 'a:5', 'a0:1' ), array_map( static fn ( Diagnostic $d ): string => $d->message, $sorted ) );
	}

	/**
	 * JSON pointers of the manifest compare as bytes.
	 */
	public function test_sort_json_pointers_as_bytes(): void {
		$sorted = Diagnostic::sort(
			array(
				new Diagnostic( 'snippet-app.json', '/prefix', 'p' ),
				new Diagnostic( 'snippet-app.json', '/bundles/1', 'b1' ),
				new Diagnostic( 'snippet-app.json', '/bundles/10', 'b10' ),
			)
		);
		$this->assertSame( array( 'b1', 'b10', 'p' ), array_map( static fn ( Diagnostic $d ): string => $d->message, $sorted ) );
	}

	/**
	 * Two diagnostics at the same place keep the order in which they were found.
	 */
	public function test_sort_is_stable(): void {
		$sorted = Diagnostic::sort(
			array(
				new Diagnostic( 'src/a.php', 3, 'first' ),
				new Diagnostic( 'src/a.php', 3, 'second' ),
				new Diagnostic( 'src/a.php', 2, 'earlier line' ),
			)
		);
		$this->assertSame( array( 'earlier line', 'first', 'second' ), array_map( static fn ( Diagnostic $d ): string => $d->message, $sorted ) );
	}

	/**
	 * A JSON pointer escapes `~` and `/` in its keys and takes list indexes (RFC 6901).
	 */
	public function test_pointer(): void {
		$this->assertSame( '', Diagnostic::pointer( '' ) );
		$this->assertSame( '/bundles/0/a~1b~0c', Diagnostic::pointer( '/bundles', 0, 'a/b~c' ) );
	}

	/**
	 * Sorting takes any keys and gives a list, so callers can filter before sorting.
	 */
	public function test_sort_renumbers(): void {
		$diagnostic = new Diagnostic( 'a.json', '/b', 'm' );
		$this->assertSame( array( $diagnostic ), Diagnostic::sort( array( 7 => $diagnostic ) ) );
	}
}
