<?php
/**
 * Static rules on the kit's own code (R-1.2, R-1.3, R-2.3.1, R-2.4.2, R-2.6.2, R-13.1.4, R-13.2.1).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Infra;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Rules that no linter checks for us. Forbidden markers are spelled in two
 * pieces so that this file does not contain them.
 */
final class SourcePolicyTest extends TestCase {

	private const ROOT = __DIR__ . '/../..';

	/**
	 * Functions that read the clock, chance or the environment (R-2.4.2).
	 */
	private const NONDETERMINISTIC = '/^(time|date|gmdate|microtime|hrtime|rand|mt_rand|random_\w+|uniqid|getcwd|getenv|setlocale|strcoll|strcasecmp|strnatcmp|strnatcasecmp|natsort|natcasesort)$/i';

	/**
	 * Sort functions that must be told to compare bytes (R-2.4.2).
	 */
	private const SORTS = '/^(sort|rsort|asort|arsort|ksort|krsort|array_unique)$/i';

	/**
	 * PHP files under some directories of the kit.
	 *
	 * @param string ...$dirs Directories relative to the root.
	 * @return array<string, string> Relative path => content.
	 */
	private static function files( string ...$dirs ): array {
		$files = array();
		foreach ( $dirs as $dir ) {
			if ( ! is_dir( self::ROOT . '/' . $dir ) ) {
				continue;
			}
			foreach ( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( self::ROOT . '/' . $dir, \FilesystemIterator::SKIP_DOTS ) ) as $file ) {
				if ( $file instanceof \SplFileInfo && 'php' === $file->getExtension() ) {
					$files[ $dir . substr( $file->getPathname(), strlen( self::ROOT . '/' . $dir ) ) ] = (string) file_get_contents( $file->getPathname() );
				}
			}
		}
		ksort( $files, SORT_STRING );
		return $files;
	}

	/**
	 * Calls to global functions, with the text of their arguments.
	 *
	 * @param string $code PHP code.
	 * @return list<array{name: string, line: int, args: string}> Calls.
	 */
	public static function calls( string $code ): array {
		$tokens = array_values( \PhpToken::tokenize( $code, TOKEN_PARSE ) );
		$calls  = array();
		foreach ( $tokens as $i => $token ) {
			$next = self::meaningful( $tokens, $i, 1 );
			$prev = self::meaningful( $tokens, $i, -1 );
			if ( ! $token->is( array( T_STRING, T_NAME_FULLY_QUALIFIED ) ) || null === $next || '(' !== $tokens[ $next ]->text
				|| ( null !== $prev && $tokens[ $prev ]->is( array( T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW ) ) ) ) {
				continue;
			}
			$depth = 0;
			$args  = '';
			for ( $j = $next; isset( $tokens[ $j ] ); $j++ ) {
				$depth += ( '(' === $tokens[ $j ]->text ) - ( ')' === $tokens[ $j ]->text );
				$args  .= $tokens[ $j ]->text;
				if ( 0 === $depth ) {
					break;
				}
			}
			$calls[] = array(
				'name' => ltrim( $token->text, '\\' ),
				'line' => $token->line,
				'args' => $args,
			);
		}
		return $calls;
	}

	/**
	 * The nearest token in one direction that is not whitespace or a comment.
	 *
	 * @param list<\PhpToken> $tokens    Tokens.
	 * @param int             $index     Current index.
	 * @param int             $direction 1 forwards, -1 backwards.
	 * @return int|null Its index, or null past either end.
	 */
	private static function meaningful( array $tokens, int $index, int $direction ): ?int {
		for ( $j = $index + $direction; isset( $tokens[ $j ] ); $j += $direction ) {
			if ( ! $tokens[ $j ]->isIgnorable() ) {
				return $j;
			}
		}
		return null;
	}

	/**
	 * R-1.2: the kit is not a WordPress plugin.
	 */
	public function test_not_a_plugin(): void {
		$this->assertFileDoesNotExist( self::ROOT . '/readme.txt' );
		foreach ( self::files( 'src', 'scripts', 'tests' ) as $path => $code ) {
			$this->assertStringNotContainsString( 'Plugin ' . 'Name:', $code, $path );
			foreach ( self::calls( $code ) as $call ) {
				$this->assertNotContains( $call['name'], array( 'register_activation_hook', 'plugins_url' ), "{$path}:{$call['line']}" );
			}
		}
	}

	/**
	 * R-1.3: no npm package, no PHP-Scoper or Strauss, no runtime code in 1.x.
	 */
	public function test_no_forbidden_tooling(): void {
		foreach ( array( 'package.json', 'scoper.inc.php', 'src/Runtime' ) as $path ) {
			$this->assertFileDoesNotExist( self::ROOT . '/' . $path );
		}
		$composer = (string) file_get_contents( self::ROOT . '/composer.json' );
		$this->assertStringNotContainsString( 'strauss', $composer );
		$this->assertStringNotContainsString( 'php-scoper', $composer );
	}

	/**
	 * R-2.3.1: each file of src/ is in one of the four directories and declares its namespace.
	 */
	public function test_namespace_matches_directory(): void {
		foreach ( self::files( 'src' ) as $path => $code ) {
			$this->assertMatchesRegularExpression( '~^src/(Build|Dev|Manifest|Cli)/~', $path );
			$expected = 'SnippetAppKit\\' . str_replace( '/', '\\', dirname( substr( $path, 4 ) ) );
			$this->assertMatchesRegularExpression( '/^namespace ' . preg_quote( $expected, '/' ) . ';$/m', $code, $path );
		}
	}

	/**
	 * R-2.4.2: Build and Manifest read no clock, chance or environment, and sort bytes.
	 */
	public function test_build_and_manifest_are_deterministic(): void {
		$problems = array();
		foreach ( self::files( 'src/Build', 'src/Manifest' ) as $path => $code ) {
			foreach ( self::calls( $code ) as $call ) {
				if ( 1 === preg_match( self::NONDETERMINISTIC, $call['name'] ) ) {
					$problems[] = "{$path}:{$call['line']}: {$call['name']}()";
				}
				if ( 1 === preg_match( self::SORTS, $call['name'] ) && ! str_contains( $call['args'], 'SORT_STRING' ) ) {
					$problems[] = "{$path}:{$call['line']}: {$call['name']}() sin SORT_STRING";
				}
			}
		}
		$this->assertSame( array(), $problems );
	}

	/**
	 * The call finder sees functions, not methods, and keeps the arguments.
	 */
	public function test_call_finder(): void {
		$calls = self::calls( "<?php\nsort( \$a, SORT_STRING );\n\$o->time();\nA::date();\nfunction getenv() {}\n\\rand( f( 1 ) );\n" );
		$this->assertSame(
			array(
				array(
					'name' => 'sort',
					'line' => 2,
					'args' => '( $a, SORT_STRING )',
				),
				array(
					'name' => 'rand',
					'line' => 6,
					'args' => '( f( 1 ) )',
				),
				array(
					'name' => 'f',
					'line' => 6,
					'args' => '( 1 )',
				),
			),
			$calls
		);
	}

	/**
	 * Lines that hide code from a gate, and the gate.
	 *
	 * @return array<string, array{0: string}> Marker.
	 */
	public static function forbidden_markers(): array {
		return array(
			'coverage (R-13.1.4)'  => array( '@codeCoverage' . 'Ignore' ),
			'infection (R-13.2.1)' => array( '@infection-' . 'ignore-all' ),
		);
	}

	/**
	 * R-13.1.4, R-13.2.1: no marker hides code from coverage or mutation.
	 *
	 * @param string $marker Forbidden text.
	 */
	#[DataProvider( 'forbidden_markers' )]
	public function test_no_gate_is_silenced( string $marker ): void {
		foreach ( self::files( 'src', 'scripts', 'tests' ) as $path => $code ) {
			$this->assertStringNotContainsString( $marker, $code, $path );
		}
	}

	/**
	 * R-2.6.2: no baseline, and every ignore says why.
	 */
	public function test_phpstan_ignores_have_reasons(): void {
		$this->assertDoesNotMatchRegularExpression( '/^includes:/m', (string) file_get_contents( self::ROOT . '/phpstan.neon.dist' ), 'una baseline se carga con includes' );
		$marker = '@phpstan-' . 'ignore';
		foreach ( self::files( 'src', 'scripts', 'tests' ) as $path => $code ) {
			foreach ( explode( "\n", $code ) as $index => $line ) {
				if ( str_contains( $line, $marker ) ) {
					$this->assertMatchesRegularExpression( '/' . preg_quote( $marker, '/' ) . '\S* \S+ \(.{10,}\)/', $line, $path . ':' . ( $index + 1 ) );
				}
			}
		}
	}

	/**
	 * R-13.2.1: each ignored mutant in infection.json5 has a comment that explains it.
	 */
	public function test_infection_ignores_are_explained(): void {
		$lines     = explode( "\n", (string) file_get_contents( self::ROOT . '/infection.json5' ) );
		$in_ignore = false;
		foreach ( $lines as $index => $line ) {
			if ( str_contains( $line, '"ignore"' ) ) {
				$in_ignore = true;
				continue;
			}
			if ( $in_ignore && str_contains( $line, ']' ) ) {
				$in_ignore = false;
			}
			if ( $in_ignore && 1 === preg_match( '/^\s*"/', $line ) ) {
				$commented = str_contains( $line, '//' ) || 1 === preg_match( '~^\s*//~', $lines[ $index - 1 ] );
				$this->assertTrue( $commented, 'infection.json5:' . ( $index + 1 ) . ': mutante ignorado sin explicar' );
			}
		}
		$this->assertSame( 0, substr_count( implode( "\n", $lines ), 'ignoreSourceCodeByRegex' ), 'infection.json5: ignoreSourceCodeByRegex esconde código sin nombrar el mutante' );
	}
}
