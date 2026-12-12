<?php
/**
 * Static rules on the kit's own code (R-1.2, R-1.3, R-2.3.1, R-2.4.2, R-2.6.2, R-7.1, R-13.1.4, R-13.2.1).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Infra;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SnippetAppKit\Tests\Support\Closures;
use SnippetAppKit\Tests\Support\PhpOnly;
use SnippetAppKit\Tests\Support\Tokens;

/**
 * Rules that no linter checks for us. Forbidden markers are spelled in two
 * pieces so that this file does not contain them.
 */
final class SourcePolicyTest extends TestCase {

	private const ROOT = __DIR__ . '/../..';

	/**
	 * Functions that read the clock, chance or the environment (R-2.4.2).
	 */
	private const NONDETERMINISTIC = '/^(time|date|gmdate|idate|mktime|gmmktime|strtotime|date_create(_immutable)?|getdate|localtime|strftime|gmstrftime|microtime|hrtime|rand|mt_rand|srand|mt_srand|random_\w+|lcg_value|uniqid|shuffle|str_shuffle|array_rand|tempnam|sys_get_temp_dir|getmypid|gethostname|php_uname|phpversion|ini_get|getcwd|getenv|setlocale|localeconv|nl_langinfo|strcoll|strcasecmp|strncasecmp|strnatcmp|strnatcasecmp|natsort|natcasesort|array_multisort)$/i';

	/**
	 * Sorts with a comparator, which must compare bytes with strcmp() (R-2.4.2).
	 */
	private const USER_SORTS = '/^(usort|uasort|uksort)$/i';

	/**
	 * Classes and variables that read the clock, chance or the environment (R-2.4.2).
	 */
	private const NONDETERMINISTIC_NAMES = '/^(\\\\?(DateTime|DateTimeImmutable|DatePeriod|Random\\\\\w+)|\$(_SERVER|_ENV|_GET|_POST|_COOKIE|_REQUEST|_FILES|_SESSION|GLOBALS))$/';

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
	 * R-1.2: the kit is not a WordPress plugin.
	 */
	public function test_not_a_plugin(): void {
		$this->assertFileDoesNotExist( self::ROOT . '/readme.txt' );
		foreach ( self::files( 'src', 'scripts', 'tests' ) as $path => $code ) {
			$this->assertStringNotContainsString( 'Plugin ' . 'Name:', $code, $path );
			foreach ( Tokens::calls( $code ) as $call ) {
				$this->assertNotContains( $call['name'], array( 'register_activation_hook', 'plugins_url' ), "{$path}:{$call['line']}" );
			}
		}
	}

	/**
	 * R-7.1: bin/snippet-app is the package's binary, and all it does is load
	 * the autoload and hand over to Application.
	 */
	public function test_bin_only_hands_over(): void {
		$composer = (array) json_decode( (string) file_get_contents( self::ROOT . '/composer.json' ), true );
		$tokens   = array_filter( \PhpToken::tokenize( (string) file_get_contents( self::ROOT . '/bin/snippet-app' ) ), static fn ( \PhpToken $token ): bool => ! $token->isIgnorable() );
		$this->assertSame( array( 'bin/snippet-app' ), $composer['bin'] ?? null );
		$this->assertSame(
			"#!/usr/bin/env php\nrequire\$GLOBALS['_composer_autoload_path']??dirname(__DIR__).'/vendor/autoload.php';exit(SnippetAppKit\\Cli\\Application::main());",
			implode( '', array_map( static fn ( \PhpToken $token ): string => $token->text, $tokens ) )
		);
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
			foreach ( Tokens::calls( $code ) as $call ) {
				if ( 1 === preg_match( self::NONDETERMINISTIC, $call['name'] ) ) {
					$problems[] = "{$path}:{$call['line']}: {$call['name']}()";
				}
				if ( 1 === preg_match( self::SORTS, $call['name'] ) && ( ! str_contains( $call['args'], 'SORT_STRING' ) || str_contains( $call['args'], 'SORT_FLAG_CASE' ) ) ) {
					$problems[] = "{$path}:{$call['line']}: {$call['name']}() sin SORT_STRING a secas";
				}
				if ( 1 === preg_match( self::USER_SORTS, $call['name'] ) && ! str_contains( $call['args'], 'strcmp(' ) ) {
					$problems[] = "{$path}:{$call['line']}: {$call['name']}() sin strcmp()";
				}
			}
			foreach ( Tokens::names( $code, self::NONDETERMINISTIC_NAMES ) as $name ) {
				$problems[] = "{$path}:{$name['line']}: {$name['text']}";
			}
		}
		$this->assertSame( array(), $problems );
	}

	/**
	 * R-6.1, R-6.11: src/Dev does not use WP-CLI, and only the adapter calls
	 * functions that PHP does not bring, which are those of WordPress and
	 * Code Snippets.
	 */
	public function test_dev_calls_only_php(): void {
		$this->assertSame(
			array( '3: WP_Post', '5: WP_CLI', '5: \\WP_CLI', '6: WP_CLI', '7: WP_CLI', '8: \\WP_Query', '8: \\ABSPATH', '7: add_action()', '7: wp_cli_run()' ),
			PhpOnly::uses( "<?php\nnamespace A;\nuse WP_Post;\nuse SnippetAppKit\\Dev\\Sync;\n\\WP_CLI::log( 'a' );\nif ( defined( 'WP_CLI' ) ) {}\nadd_action( strlen( 'a' ) ); wp_cli_run(); // WP_CLI\n\$q = new \\WP_Query( \\PHP_EOL, \\ArrayObject::class, \\ABSPATH, \\strlen( 'a' ), static fn () => 1 );\n", true )
		);
		$problems = array();
		foreach ( self::files( 'src/Dev' ) as $path => $code ) {
			foreach ( PhpOnly::uses( $code, 'src/Dev/CodeSnippets.php' !== $path ) as $use ) {
				$problems[] = "{$path}:{$use}";
			}
		}
		$this->assertSame( array(), $problems );
	}

	/**
	 * R-13.1.2: no closure of src/ holds a branch. Xdebug names every closure
	 * of a file under one key that php-code-coverage collapses, so the path
	 * gate would never count it: the branch goes to a named method.
	 */
	public function test_closures_have_no_branches(): void {
		$this->assertSame( array(), Closures::problems( self::files( 'src' ) ) );
	}

	/**
	 * The closure finder sees branches in closures, not in named functions,
	 * and does not take a nullable type for a ternary.
	 */
	public function test_closure_finder(): void {
		$code = "<?php\nfunction f( ?int \$x ): ?int { return \$x ? 1 : 2; }\n\$a = static fn ( ?string \$x ): ?string => \$x ?? '';\n\$b = static function (): void { if ( true ) {} };\n\$c = static fn (): int => 1;\n";
		$this->assertSame(
			array(
				array(
					'line'  => 3,
					'token' => '??',
				),
				array(
					'line'  => 4,
					'token' => 'if',
				),
			),
			Closures::branches( $code )
		);
	}

	/**
	 * R-4.1.2: every unit is tokenized with TOKEN_PARSE, by `token_get_all()`
	 * or by `PhpToken::tokenize()`.
	 */
	public function test_tokenizer_uses_token_parse(): void {
		$this->assertSame(
			array( 2, 3, 5, 6, 7 ),
			Tokens::tokenizer_without_parse(
				"<?php\n\$a = token_get_all( \$c );\n\$b = \\PhpToken::tokenize( \$c );\n\$d = \\PhpToken::tokenize( \$c, TOKEN_PARSE );\n\$e = \\PhpToken::tokenize( \$c )[0];\n\$f = \\token_get_all( \"<?php \\\$a;\" . \$c );\n\$g = array_merge( \\PhpToken::tokenize( \$a, TOKEN_PARSE ), \\PhpToken::tokenize( \$b ) );\n"
			)
		);
		$problems = array();
		foreach ( self::files( 'src' ) as $path => $code ) {
			foreach ( Tokens::tokenizer_without_parse( $code ) as $line ) {
				$problems[] = "{$path}:{$line}: tokeniza sin TOKEN_PARSE";
			}
		}
		$this->assertSame( array(), $problems );
	}

	/**
	 * The name finder sees date and random classes and superglobals.
	 */
	public function test_name_finder(): void {
		$names = Tokens::names( "<?php\n\$a = new \\DateTimeImmutable();\n\$b = \$_SERVER['x'];\n\$c = new Foo();\n\$d = new Random\\Randomizer();\n", self::NONDETERMINISTIC_NAMES );
		$this->assertSame( array( '\\DateTimeImmutable', '$_SERVER', 'Random\\Randomizer' ), array_column( $names, 'text' ) );
	}

	/**
	 * The call finder sees functions, not methods, and keeps the arguments.
	 */
	public function test_call_finder(): void {
		$calls = Tokens::calls( "<?php\nsort( \$a, SORT_STRING );\n\$o->time();\nA::date();\nfunction getenv() {}\n\\rand( f( 1 ) );\n" );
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
	 * R-13.2.1: infection.json5 keeps the thresholds at 100 %, leaves out of
	 * src/ only the adapter of R-6.11, and explains every mutator it switches
	 * off and every mutant it ignores.
	 */
	public function test_infection_config_is_not_loosened(): void {
		$text   = (string) file_get_contents( self::ROOT . '/infection.json5' );
		$config = json_decode( (string) preg_replace( '~(^|[^:])//[^\n]*~', '$1', $text ), true );
		$this->assertIsArray( $config, 'infection.json5 debe ser JSON salvo los comentarios //' );
		$this->assertSame( 100, $config['minMsi'] ?? null );
		$this->assertSame( 100, $config['minCoveredMsi'] ?? null );
		$this->assertSame(
			array(
				'directories' => array( 'src' ),
				'excludes'    => array( 'Dev/CodeSnippets.php' ),
			),
			$config['source'] ?? null
		);
		$lines     = explode( "\n", $text );
		$in_ignore = false;
		foreach ( $lines as $index => $line ) {
			$where     = 'infection.json5:' . ( $index + 1 );
			$commented = str_contains( $line, '//' ) || ( $index > 0 && 1 === preg_match( '~^\s*//~', $lines[ $index - 1 ] ) );
			if ( 1 === preg_match( '/"[\w@]+":\s*false/', $line ) ) {
				$this->assertTrue( $commented, "{$where}: mutador desactivado sin explicar" );
			}
			if ( 1 === preg_match( '/^\s*"ignore"\s*:/', $line ) ) {
				$this->assertMatchesRegularExpression( '/\[\s*(\/\/.*)?$/', $line, "{$where}: cada entrada de ignore va en su línea" );
				$in_ignore = true;
				continue;
			}
			if ( $in_ignore && 1 === preg_match( '/^\s*"/', $line ) ) {
				$this->assertTrue( $commented, "{$where}: mutante ignorado sin explicar" );
				$this->assertStringNotContainsString( ']', $line, "{$where}: cada entrada de ignore va en su línea" );
			}
			$in_ignore = $in_ignore && ! str_contains( $line, ']' );
		}
		$this->assertStringNotContainsString( 'ignoreSourceCodeByRegex', $text, 'infection.json5: ignoreSourceCodeByRegex esconde código sin nombrar el mutante' );
	}
}
