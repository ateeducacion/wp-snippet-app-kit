<?php
/**
 * Tests for comment removal (R-4.3.1, R-4.3.2, R-4.3.3, R-4.3.5).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Unit\Build;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SnippetAppKit\Build\CommentStripper;

/**
 * Each case is code without `<?php` and what it becomes.
 */
final class CommentStripperTest extends TestCase {

	/**
	 * Inputs and outputs.
	 *
	 * @return array<string, array{string, string}> Name => code and expected code.
	 */
	public static function cases(): array {
		return array(
			'line comment keeps its line'                  => array( "\$a = 1;\n// c\n\$b = 2;\n", "\$a = 1;\n\n\$b = 2;\n" ),
			'hash comment'                                 => array( "\$a = 1; # c\n", "\$a = 1;\n" ),
			'docblock keeps its newlines'                  => array( "/**\n * Doc.\n */\nfunction f() {}\n", "\n\n\nfunction f() {}\n" ),
			'indentation before a comment goes'            => array( "if ( 1 ) {\n\t\t// c\n\t\$a = 1;\n}\n", "if ( 1 ) {\n\n\t\$a = 1;\n}\n" ),
			'spaces before a trailing comment go'          => array( "\$a = 1; \t // c\n", "\$a = 1;\n" ),
			'R-4.3.5 comment between words'                => array( '$x = new/**/Foo();', '$x = new Foo();' ),
			'R-4.3.5 comment after a space'                => array( '$x = new /* c */Foo();', '$x = new Foo();' ),
			'R-4.3.5 two signs'                            => array( '$a + /**/+$b;', '$a + +$b;' ),
			'R-4.3.5 two comments in a row'                => array( '$x = new/*a*//*b*/Foo();', '$x = new Foo();' ),
			'R-4.3.5 two comments with a space'            => array( '$x = new/*a*/ /*b*/Foo();', '$x = new Foo();' ),
			'R-4.3.5 nothing glues before a space'         => array( '$a/* c */ = 1;', '$a = 1;' ),
			'R-4.3.5 nothing glues before ?>'              => array( "echo 1; // phpcs:ignore ?>\n<p>", "echo 1;?>\n<p>" ),
			'R-4.3.5 nothing glues at the start'           => array( '/* c */$a = 1;', '$a = 1;' ),
			'R-4.3.5 nothing glues at the end'             => array( '$a = 1;/* c */', '$a = 1;' ),
			'R-4.3.3 opening tag keeps its space'          => array( "?><p><?php  /* c */?></p>\n<?php\n", "?><p><?php ?></p>\n<?php\n" ),
			'R-4.3.3 strings stay as they are'             => array( "\$a = '  // no ';  \$b = \"  /* no */  \";\n", "\$a = '  // no ';  \$b = \"  /* no */  \";\n" ),
			'R-4.3.3 heredoc stays as it is'               => array( "\$a = <<<EOT\n  // no \n  EOT;\n", "\$a = <<<EOT\n  // no \n  EOT;\n" ),
			'R-4.3.3 inline HTML stays as it is'           => array( "?>  <!-- // -->  \n<?php \$a = 1;\n", "?>  <!-- // -->  \n<?php \$a = 1;\n" ),
			'whitespace without a comment stays'           => array( "\t\$a = 1;   \n", "\t\$a = 1;   \n" ),
			'nothing at all'                               => array( '', '' ),
			'a block comment with a newline'               => array( "\$a = 1; /* a\n b */ \$b = 2;", "\$a = 1;\n \$b = 2;" ),
			'R-4.3.5 two comments, then a space'           => array( '$x = new/*a*//*b*/ Foo();', '$x = new Foo();' ),
			'a comment with a newline glues nothing'       => array( "\$x = new/*a\n*/Foo();", "\$x = new\nFoo();" ),
			'R-4.3.5 nothing glues after a newline'        => array( "\$a = 1;\n/* c */\$b = 2;", "\$a = 1;\n\$b = 2;" ),
			'R-4.3.5 two comments at the end glue nothing' => array( '$a = 1;/*a*//*b*/', '$a = 1;' ),
		);
	}

	/**
	 * R-4.3.1 to R-4.3.5: comments go, everything else stays.
	 *
	 * @param string $code     Code.
	 * @param string $expected Code without comments.
	 */
	#[DataProvider( 'cases' )]
	public function test_strip( string $code, string $expected ): void {
		$this->assertSame( $expected, CommentStripper::strip( $code ) );
	}

	/**
	 * Code that is not PHP is not guessed at.
	 */
	public function test_invalid_code(): void {
		$this->expectException( \ParseError::class );
		CommentStripper::strip( '$a = ;' );
	}
}
