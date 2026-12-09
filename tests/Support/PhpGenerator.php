<?php
/**
 * Random PHP from a small grammar, for the property suite (R-13.3.1).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Support;

/**
 * Writes syntactically valid units in PHP mode, without `<?php`.
 *
 * A template marks with `·` each place between two tokens where the unit may
 * have whitespace, a comment or both: a comment with nothing around it is the
 * case that glues tokens (G-01). The grammar has namespaces with and without
 * braces, imports, classes with attributes, functions, enums, heredoc,
 * nowdoc, inline HTML, strings that look like comments and names of the kit,
 * also in imports and strings.
 */
final class PhpGenerator {

	private const COMMENTS = array( '/* c */', '/**/', "/* a\n b */", '/** d */', "// c\n", "# c\n", "#\n", '/* \\SnippetAppKit\\Kit */', "// SnippetAppKit\\Kit\n" );

	private const SPACES = array( ' ', "\n", "\t", "\n\t" );

	private const NAMES = array( 'Eje', 'Eje\\Sub', 'SnippetAppKit', 'SnippetAppKit\\Kit', 'Eje\\Kit\\Util' );

	/**
	 * The source of chance.
	 *
	 * @var \Random\Randomizer
	 */
	private \Random\Randomizer $random;

	/**
	 * How many names it has made, so that none repeats.
	 *
	 * @var int
	 */
	private int $count = 0;

	/**
	 * The seed of this run, printed so that a failure can be repeated.
	 *
	 * @return int SNIPPET_APP_FUZZ_SEED, which CI sets; a random one if unset.
	 */
	public static function seed(): int {
		$env  = getenv( 'SNIPPET_APP_FUZZ_SEED' );
		$seed = false === $env ? random_int( 1, 2 ** 31 ) : (int) $env;
		fwrite( STDERR, "SNIPPET_APP_FUZZ_SEED={$seed}\n" );
		return $seed;
	}

	/**
	 * Creates a generator.
	 *
	 * @param int $seed The same seed gives the same units, on any PHP from 8.3.
	 */
	public function __construct( int $seed ) {
		$this->random = new \Random\Randomizer( new \Random\Engine\Mt19937( $seed ) );
	}

	/**
	 * Writes a unit.
	 *
	 * @return string Code in PHP mode, without `<?php`.
	 */
	public function unit(): string {
		$this->count = 0;
		$unit        = $this->chance() ? $this->braced() : 'namespace·' . $this->pick( self::NAMES ) . '·;·' . $this->statements( 0, 4 );
		return (string) preg_replace_callback( '/·/u', fn (): string => $this->gap(), $unit ) . "\n";
	}

	/**
	 * One or two namespaces with braces.
	 *
	 * @return string Template.
	 */
	private function braced(): string {
		$out = '';
		for ( $i = $this->random->getInt( 1, 2 ); $i > 0; --$i ) {
			$out .= 'namespace·' . $this->pick( self::NAMES ) . '·{·' . $this->statements( 0, 3 ) . '}·';
		}
		return $out;
	}

	/**
	 * Some statements.
	 *
	 * @param int $depth How deep in blocks they are.
	 * @param int $most  At most this many.
	 * @return string Template.
	 */
	private function statements( int $depth, int $most ): string {
		$out = '';
		for ( $i = $this->random->getInt( 1, $most ); $i > 0; --$i ) {
			$out .= $this->statement( $depth ) . '·';
		}
		return $out;
	}

	/**
	 * One statement; declarations only outside blocks.
	 *
	 * @param int $depth How deep in blocks it is.
	 * @return string Template.
	 */
	private function statement( int $depth ): string {
		$n = ++$this->count;
		$e = $this->expression( 2 );
		return match ( $this->random->getInt( 0 === $depth ? 0 : 4, 0 === $depth ? 11 : 9 ) ) {
			0       => "#[Attr]·final·class·C{$n}·{·const·X·=·1·;·public·function·m·(·\$a·)·{·return·{$e}·;·}·}",
			1       => "function·f{$n}·(·\$a·)·{·return·{$e}·;·}",
			2       => "enum·E{$n}·:·string·{·case·A·=·'a'·;·}",
			3       => "\$h{$n}·=·<<<EOT\n  /* not a comment */ # nor this {\$a} \\SnippetAppKit\\Kit\n  EOT·;",
			4       => "\$n{$n}·=·<<<'EOT'\n// nor this /* */ SnippetAppKit\\Kit\nEOT·;",
			5       => "?>\n<p>/* html */ <?= {$e} ?> # still html</p>\n<?php ",
			6       => "if·(·{$e}·)·{·" . $this->statements( $depth + 1, 2 ) . '}',
			7       => "echo·{$e}·;",
			10      => "use·SnippetAppKit\\Kit\\Util·as·U{$n}·,·\\Eje\\Foo·as·F{$n}·;",
			11      => "use·SnippetAppKit\\{·Kit\\A·as·G{$n}·,·Kit·as·K{$n}·}·;·use·function·\\SnippetAppKit\\Kit\\f·as·f_{$n}·;",
			default => "\$v{$n}·=·{$e}·;",
		};
	}

	/**
	 * An expression.
	 *
	 * @param int $depth How many more levels it may nest.
	 * @return string Template.
	 */
	private function expression( int $depth ): string {
		$inner = 0 === $depth ? '$a' : $this->expression( $depth - 1 );
		return match ( $this->random->getInt( 0, 0 === $depth ? 5 : 16 ) ) {
			0       => '$a',
			1       => '1',
			2       => "'s /* c */ # d'",
			3       => '"d // e"',
			4       => '\\SnippetAppKit\\Kit\\Util·::·name·(·)',
			5       => 'new·\\Eje\\Foo·(·)',
			6       => "\$a·+·+{$inner}",
			7       => "\$a·-·-{$inner}",
			8       => "fn·(·\$x·)·=>·{$inner}",
			9       => "[·1·,·{$inner}·]",
			10      => "(·{$inner}·)·.·'x'",
			11      => "\$a·instanceof·Foo·?·{$inner}·:·1",
			12      => "'SnippetAppKit\\Kit\\Util::name'",
			13      => '"\\\\SnippetAppKit\\\\Kit"',
			14      => '\\SnippetAppKitX\\Foo·::·a·(·)·.·\\Foo\\SnippetAppKit\\Bar·::·b·(·)',
			15      => "'Usa SnippetAppKit\\Kit'",
			default => "\$a·?·{$inner}·:·2",
		};
	}

	/**
	 * What goes between two tokens: never nothing, so that no two glue.
	 *
	 * @return string Whitespace, a comment or both.
	 */
	private function gap(): string {
		$space   = $this->pick( self::SPACES );
		$comment = $this->pick( self::COMMENTS );
		return match ( $this->random->getInt( 0, 4 ) ) {
			0       => $comment,
			1       => $space . $comment,
			2       => $comment . $space,
			default => $space,
		};
	}

	/**
	 * Whether a coin falls heads.
	 *
	 * @return bool One of the two.
	 */
	private function chance(): bool {
		return 1 === $this->random->getInt( 0, 1 );
	}

	/**
	 * Picks one of a list.
	 *
	 * @param list<string> $items Choices.
	 * @return string One of them.
	 */
	private function pick( array $items ): string {
		return $items[ $this->random->getInt( 0, count( $items ) - 1 ) ];
	}
}
