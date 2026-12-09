<?php
/**
 * Tests the generator of the property suite (R-13.3.1).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Property;

use PHPUnit\Framework\TestCase;
use SnippetAppKit\Tests\Support\PhpGenerator;

/**
 * The grammar writes valid PHP with everything it promises, and a seed
 * always gives the same units.
 */
final class GeneratorTest extends TestCase {

	/**
	 * R-13.3.1: valid PHP, with each part of the grammar somewhere.
	 */
	public function test_valid_and_complete(): void {
		$generator = new PhpGenerator( PhpGenerator::seed() );
		$seen      = array();
		for ( $i = 0; $i < 200; $i++ ) {
			$unit   = $generator->unit();
			$tokens = \PhpToken::tokenize( '<?php ' . $unit, TOKEN_PARSE );
			foreach ( $tokens as $token ) {
				$seen[ (string) $token->getTokenName() ] = true;
			}
			$seen['braced'] = ( $seen['braced'] ?? false ) || 1 === preg_match( '/^namespace\s*(?:\/\*.*?\*\/\s*|(?:\/\/|#)[^\n]*\n\s*)*[\w\\\\]+\s*(?:\/\*.*?\*\/\s*|(?:\/\/|#)[^\n]*\n\s*)*\{/s', $unit );
			$seen['nowdoc'] = ( $seen['nowdoc'] ?? false ) || str_contains( $unit, "<<<'EOT'" );
			$seen['kit']    = ( $seen['kit'] ?? false ) || str_contains( $unit, 'SnippetAppKit\\Kit' );
		}
		foreach ( array( 'T_NAMESPACE', 'braced', 'T_USE', 'T_CLASS', 'T_ATTRIBUTE', 'T_FUNCTION', 'T_ENUM', 'T_START_HEREDOC', 'nowdoc', 'T_INLINE_HTML', 'T_COMMENT', 'T_DOC_COMMENT', 'kit' ) as $part ) {
			$this->assertArrayHasKey( $part, $seen, $part );
		}
	}

	/**
	 * R-13.3.1: the same seed gives the same units, and another seed others.
	 */
	public function test_seed(): void {
		$units = static function ( int $seed ): string {
			$generator = new PhpGenerator( $seed );
			return $generator->unit() . $generator->unit();
		};
		$this->assertSame( $units( 42 ), $units( 42 ) );
		$this->assertNotSame( $units( 42 ), $units( 43 ) );
	}
}
