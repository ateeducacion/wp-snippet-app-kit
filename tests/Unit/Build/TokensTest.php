<?php
/**
 * Tests for the token helpers at the edges of the code.
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Unit\Build;

use PHPUnit\Framework\TestCase;
use SnippetAppKit\Build\Tokens;

/**
 * What the helpers return where there is nothing more to find.
 */
final class TokensTest extends TestCase {

	/**
	 * Past the last token or before the first, there is no code.
	 */
	public function test_ends(): void {
		$tokens = Tokens::parse( "<?php\n\$a; // end\n" );
		$this->assertSame( count( $tokens ), Tokens::next( $tokens, 2 ) );
		$this->assertSame( -1, Tokens::previous( $tokens, 0 ) );
		$this->assertSame( count( $tokens ), Tokens::find( $tokens, 0, '}' ) );
	}

	/**
	 * A sign is found by what it is, not by its text: HTML that reads `;` is not one.
	 */
	public function test_find_skips_html(): void {
		$tokens = Tokens::parse( "<?php if ( 1 ) { ?>;<?php }\n\$a;" );
		$this->assertSame( ';', $tokens[ Tokens::find( $tokens, 0, ';' ) ]->text );
		$this->assertTrue( $tokens[ Tokens::find( $tokens, 0, ';' ) - 1 ]->is( T_VARIABLE ) );
	}

	/**
	 * The previous code token is the last one with text: whitespace and
	 * comments between it and the index are skipped.
	 */
	public function test_previous_skips_what_is_not_code(): void {
		$tokens = Tokens::parse( "<?php\n\$a; // c\n\$b;" );
		$index  = 0;
		while ( '$b' !== $tokens[ $index ]->text ) {
			++$index;
		}
		$this->assertSame( ';', $tokens[ Tokens::previous( $tokens, $index ) ]->text );
	}
}
