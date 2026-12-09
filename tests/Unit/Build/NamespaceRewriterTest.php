<?php
/**
 * Tests the rewriting of the kit's namespace (R-5.1, R-5.2, R-5.3, R-5.4).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Unit\Build;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SnippetAppKit\Build\NamespaceRewriter;
use SnippetAppKit\Build\Tokens;

/**
 * Each case is code without `<?php`, for the app `Evt`.
 */
final class NamespaceRewriterTest extends TestCase {

	/**
	 * R-5.1, R-5.3: one case for each construction that names the kit, and
	 * what it becomes.
	 *
	 * @return array<string, array{string, string}> Name => code and expected code.
	 */
	public static function rewritten(): array {
		return array(
			'namespace'                    => array( 'namespace SnippetAppKit\Runtime;', 'namespace Evt\Kit\Runtime;' ),
			'namespace of the root'        => array( 'namespace SnippetAppKit;', 'namespace Evt\Kit;' ),
			'use'                          => array( 'use SnippetAppKit\Runtime\A;', 'use Evt\Kit\Runtime\A;' ),
			'use of the root'              => array( 'use SnippetAppKit;', 'use Evt\Kit;' ),
			'prefix of a group'            => array( 'use SnippetAppKit\{A, B\C};', 'use Evt\Kit\{A, B\C};' ),
			'qualified prefix of a group'  => array( 'use \SnippetAppKit\{A};', 'use \Evt\Kit\{A};' ),
			'list of imports and an alias' => array( 'use Other\A, SnippetAppKit\B as C, SnippetAppKit;', 'use Other\A, Evt\Kit\B as C, Evt\Kit;' ),
			'use function and const'       => array( "use function SnippetAppKit\\f;\nuse const SnippetAppKit\\C;\nuse function SnippetAppKit;\nuse const SnippetAppKit;", "use function Evt\\Kit\\f;\nuse const Evt\\Kit\\C;\nuse function Evt\\Kit;\nuse const Evt\\Kit;" ),
			'attribute'                    => array( "#[\\SnippetAppKit\\Attr]\nfunction f() {}", "#[\\Evt\\Kit\\Attr]\nfunction f() {}" ),
			'types'                        => array( "class A {\n\tpublic \\SnippetAppKit\\P \$p;\n\tpublic function f( \\SnippetAppKit\\T \$t ): ?\\SnippetAppKit\\R {}\n}", "class A {\n\tpublic \\Evt\\Kit\\P \$p;\n\tpublic function f( \\Evt\\Kit\\T \$t ): ?\\Evt\\Kit\\R {}\n}" ),
			'instanceof'                   => array( '$a instanceof \SnippetAppKit\I;', '$a instanceof \Evt\Kit\I;' ),
			'catch'                        => array( 'try {} catch ( \SnippetAppKit\E $e ) {}', 'try {} catch ( \Evt\Kit\E $e ) {}' ),
			'new'                          => array( 'new \SnippetAppKit\N();', 'new \Evt\Kit\N();' ),
			'static call and ::class'      => array( '\SnippetAppKit\S::call( \SnippetAppKit\K::class );', '\Evt\Kit\S::call( \Evt\Kit\K::class );' ),
			'constant and function'        => array( '$c = \SnippetAppKit\C . \SnippetAppKit\f();', '$c = \Evt\Kit\C . \Evt\Kit\f();' ),
			'qualified name'               => array( 'SnippetAppKit\X::y();', 'Evt\Kit\X::y();' ),
			'any case'                     => array( '\SNIPPETAPPKIT\x(); snippetappkit\y();', '\Evt\Kit\x(); Evt\Kit\y();' ),
			'string'                       => array( "class_exists( 'SnippetAppKit\\Foo' );", "class_exists( 'Evt\\Kit\\Foo' );" ),
			'string with a leading \\'     => array( "\$a = '\\SnippetAppKit\\Foo';", "\$a = '\\Evt\\Kit\\Foo';" ),
			'string with \\\\'             => array( "\$a = 'SnippetAppKit\\\\Foo\\\\Bar';", "\$a = 'Evt\\\\Kit\\\\Foo\\\\Bar';" ),
			'double quotes'                => array( '$a = "SnippetAppKit\\\\Foo";', '$a = "Evt\\\\Kit\\\\Foo";' ),
			'double quotes, leading \\\\'  => array( '$a = "\\\\SnippetAppKit\\\\Foo";', '$a = "\\\\Evt\\\\Kit\\\\Foo";' ),
			'double quotes with one \\'    => array( '$a = "SnippetAppKit\Runtime\Name"; $b = "\SnippetAppKit\xyz";', '$a = "Evt\\\\Kit\Runtime\Name"; $b = "\\\\Evt\\\\Kit\xyz";' ),
			'callable string'              => array( "\$a = 'SnippetAppKit\\Foo::bar';", "\$a = 'Evt\\Kit\\Foo::bar';" ),
			'binary strings'               => array( "\$a = b'SnippetAppKit\\Foo';\n\$b = B\"SnippetAppKit\\\\Foo\";", "\$a = b'Evt\\Kit\\Foo';\n\$b = B\"Evt\\\\Kit\\\\Foo\";" ),
			'several names in one go'      => array( "namespace SnippetAppKit\\R;\nuse SnippetAppKit\\A;\n\\SnippetAppKit\\B::c( 'SnippetAppKit\\D' );", "namespace Evt\\Kit\\R;\nuse Evt\\Kit\\A;\n\\Evt\\Kit\\B::c( 'Evt\\Kit\\D' );" ),
		);
	}

	/**
	 * R-5.1, R-5.3: each name of the kit moves to `Evt\Kit`.
	 *
	 * @param string $code     Code.
	 * @param string $expected What it becomes.
	 */
	#[DataProvider( 'rewritten' )]
	public function test_rewritten( string $code, string $expected ): void {
		$this->assertSame( $expected, NamespaceRewriter::rewrite( $code, 'Evt' ) );
	}

	/**
	 * R-5.2, R-5.3, R-5.4: what only looks like a name of the kit.
	 *
	 * @return array<string, array{string}> Name => code that stays.
	 */
	public static function kept(): array {
		return array(
			'relative name'                 => array( 'namespace\SnippetAppKit\Q::r();' ),
			'escapes in double quotes'      => array( '$a = "SnippetAppKit\nombre"; $b = "SnippetAppKit\x41b"; $c = "SnippetAppKit\X4"; $d = "SnippetAppKit\e"; $e = "SnippetAppKit\\\\\\Foo";' ),
			'text that names it'            => array( "\$a = 'Usa SnippetAppKit\\Foo';" ),
			'name and something else'       => array( "\$a = 'SnippetAppKit\\Foo ';\n\$b = 'SnippetAppKit\\Foo::';\n\$c = 'SnippetAppKit\\\\';" ),
			'interpolation'                 => array( '$a = "SnippetAppKit\\\\$x";' ),
			'heredoc and nowdoc'            => array( "\$a = <<<H\nSnippetAppKit\\Foo\nH;\n\$b = <<<'N'\nSnippetAppKit\\Foo\nN;" ),
			'comments'                      => array( "// SnippetAppKit\\Foo\n/** @var \\SnippetAppKit\\Foo */\n\$a = 1;" ),
			'look-alike names'              => array( 'SnippetAppKitX\Foo::a(); MySnippetAppKit\Foo::a(); Foo\SnippetAppKit\Bar::a();' ),
			'variable and members'          => array( '$SnippetAppKit->SnippetAppKit; X::SnippetAppKit; $o?->SnippetAppKit;' ),
			'array key'                     => array( "\$a = array( 'SnippetAppKit' => 1 );" ),
			'bare name outside imports'     => array( "new SnippetAppKit();\nfunction SnippetAppKit() {}\nconst SnippetAppKit = 1;\nclass SnippetAppKit {}" ),
			'names inside the group braces' => array( "namespace Evt;\nuse Foo\\{SnippetAppKit\\Bar, SnippetAppKit};" ),
			'alias'                         => array( 'use Foo\Bar as SnippetAppKit;' ),
			'closure and trait use'         => array( "\$f = function () use ( \$SnippetAppKit ) {};\nclass A {\n\tuse SnippetAppKit;\n}" ),
		);
	}

	/**
	 * R-5.2, R-5.3, R-5.4: nothing else changes.
	 *
	 * @param string $code Code.
	 */
	#[DataProvider( 'kept' )]
	public function test_kept( string $code ): void {
		$this->assertSame( $code, NamespaceRewriter::rewrite( $code, 'Evt' ) );
	}

	/**
	 * A string that PCRE cannot check stops the packer instead of passing
	 * for one that does not name the kit, which R-5.7 would then miss too.
	 */
	public function test_regular_expression_error(): void {
		$jit   = (string) ini_get( 'pcre.jit' );
		$limit = (string) ini_get( 'pcre.backtrack_limit' );
		// phpcs:disable WordPress.PHP.IniSet.Risky -- PCRE has to fail here, and both values go back.
		ini_set( 'pcre.jit', '0' );
		ini_set( 'pcre.backtrack_limit', '1' );
		try {
			$this->expectExceptionObject( new \RuntimeException( 'no se pudo comprobar si una cadena nombra el kit: Backtrack limit exhausted' ) );
			NamespaceRewriter::rewrite( "\$a = 'SnippetAppKit\\Foo';", 'Evt' );
		} finally {
			ini_set( 'pcre.jit', $jit );
			ini_set( 'pcre.backtrack_limit', $limit );
		}
		// phpcs:enable
	}

	/**
	 * An app with a namespace of two segments.
	 */
	public function test_long_namespace(): void {
		$this->assertSame( "use Acme\\Evt\\Kit\\A;\n\$a = \"Acme\\\\Evt\\\\Kit\\\\B\";", NamespaceRewriter::rewrite( "use SnippetAppKit\\A;\n\$a = \"SnippetAppKit\\\\B\";", 'Acme\\Evt' ) );
	}

	/**
	 * R-5.1: `boot` and `assets.setter` of the manifest, which the footer
	 * calls, move as well.
	 */
	public function test_callable(): void {
		$this->assertSame(
			array( 'Evt\Kit\Runtime\App::boot', 'Evt\App::boot', 'Evt\Kit::set' ),
			array(
				NamespaceRewriter::callable( 'SnippetAppKit\Runtime\App::boot', 'Evt' ),
				NamespaceRewriter::callable( 'Evt\App::boot', 'Evt' ),
				NamespaceRewriter::callable( 'snippetappkit::set', 'Evt' ),
			)
		);
	}

	/**
	 * R-5.7: a file that still names the kit, and one that does not.
	 */
	public function test_remains(): void {
		$this->assertSame(
			array( true, true, false ),
			array(
				NamespaceRewriter::remains( Tokens::parse( "<?php\n\\SnippetAppKit\\X::y();\n" ) ),
				NamespaceRewriter::remains( Tokens::parse( "<?php\n\$a = 'SnippetAppKit\\X';\n" ) ),
				NamespaceRewriter::remains( Tokens::parse( "<?php\nnamespace Evt\\Kit;\n\\Evt\\Kit\\X::y( 'Evt\\Kit\\Z' );\n" ) ),
			)
		);
	}
}
