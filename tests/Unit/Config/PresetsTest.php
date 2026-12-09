<?php
/**
 * Tests of the presets under config/.
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Tests\Unit\Config;

use PHPUnit\Framework\TestCase;
use SnippetAppKit\Tests\Support\Process;
use SnippetAppKit\Tests\Support\TempDir;

/**
 * Each preset in a test project that has the kit where Composer puts it, run
 * by the tool that reads it (R-9.1 to R-9.3).
 */
final class PresetsTest extends TestCase {

	/**
	 * The kit.
	 */
	private const KIT = __DIR__ . '/../../..';

	/**
	 * Where an app has the presets.
	 */
	private const PRESETS = 'vendor/ateeducacion/wp-snippet-app-kit/config/';

	/**
	 * PHP for the tools: PDepend and PHPCS have deprecations on the newest
	 * versions, which go to STDERR, out of the reports.
	 */
	private const PHP = array( PHP_BINARY, '-d', 'error_reporting=E_ALL & ~E_DEPRECATED', '-d', 'display_errors=stderr', '-d', 'log_errors=0' );

	/**
	 * A project with the presets and other files.
	 *
	 * @param array<string, string> $files Contents by relative path.
	 * @return string Its absolute path.
	 */
	private static function project( array $files ): string {
		foreach ( array( 'phpcs.xml', 'phpmd.xml', 'phpunit.xml.dist', 'bootstrap.php' ) as $name ) {
			$files[ self::PRESETS . $name ] = (string) file_get_contents( self::KIT . '/config/' . $name );
		}
		return TempDir::project( $files );
	}

	/**
	 * The objects under a key of a decoded report.
	 *
	 * @param mixed  $data The report, or a part of it.
	 * @param string $key  The key.
	 * @return array<array<mixed>> The objects, with their keys.
	 */
	private static function under( mixed $data, string $key ): array {
		$value = is_array( $data ) ? ( $data[ $key ] ?? null ) : null;
		return array_filter( is_array( $value ) ? $value : array(), 'is_array' );
	}

	/**
	 * What PHPCS finds in a project: file, line and sniff of each finding.
	 *
	 * @param string $root    The project.
	 * @param string ...$args More arguments.
	 * @return list<list<mixed>> The findings, sorted.
	 */
	private static function phpcs( string $root, string ...$args ): array {
		$run    = Process::run( array( ...self::PHP, self::KIT . '/vendor/bin/phpcs', '-q', '--report=json', ...array_values( $args ) ), $root );
		$report = json_decode( $run['stdout'], true );
		self::assertIsArray( $report, $run['stdout'] . $run['stderr'] );
		$found = array();
		foreach ( self::under( $report, 'files' ) as $file => $result ) {
			foreach ( self::under( $result, 'messages' ) as $message ) {
				$found[] = array( substr( (string) $file, strlen( $root ) + 1 ), $message['line'] ?? null, $message['source'] ?? null );
			}
		}
		sort( $found );
		return $found;
	}

	/**
	 * R-9.1: an app that references the preset gets WPCS, PHPCompatibilityWP
	 * with PHP 8.3 as the floor, its exclusions and its capabilities, and adds
	 * its own capabilities to them.
	 */
	public function test_phpcs(): void {
		$root  = self::project(
			array(
				'.phpcs.xml.dist'         => implode(
					"\n",
					array(
						'<?xml version="1.0"?>',
						'<ruleset name="App">',
						'	<file>src</file>',
						'	<file>snippets</file>',
						'	<rule ref="' . self::PRESETS . 'phpcs.xml"/>',
						'	<rule ref="WordPress.WP.Capabilities">',
						'		<properties>',
						'			<property name="custom_capabilities" type="array" extend="true">',
						'				<element value="eje_manage_app"/>',
						'			</property>',
						'		</properties>',
						'	</rule>',
						'</ruleset>',
						'',
					)
				),
				'src/app.php'             => implode(
					"\n",
					array(
						'<?php',
						'/**',
						' * File.',
						' *',
						' * @package Eje',
						' */',
						'',
						'$eje_list   = array( 1 );',
						'$eje_item   = each( $eje_list );',
						'$eje_item ??= 1;',
						'current_user_can( \'switch_users\' );',
						'current_user_can( \'eje_manage_app\' );',
						'current_user_can( \'eje_unknown\' );',
						'$eje_text = "x";',
						'',
					)
				),
				'src/other.inc'           => "<?php\n\$x=1;\n",
				'snippets/app.bundle.php' => "<?php\n\$x=1;\n",
			)
		);
		$found = array(
			array( 'src/app.php', 9, 'PHPCompatibility.FunctionUse.RemovedFunctions.eachDeprecated' ),
			array( 'src/app.php', 13, 'WordPress.WP.Capabilities.Unknown' ),
			array( 'src/app.php', 14, 'Squiz.Strings.DoubleQuoteUsage.NotRequired' ),
		);
		$this->assertSame( $found, self::phpcs( $root ) );

		// ??= is from PHP 7.4: only a floor below it finds it.
		array_splice( $found, 1, 0, array( array( 'src/app.php', 10, 'PHPCompatibility.Operators.NewOperators.t_coalesce_equalFound' ) ) );
		$this->assertSame( $found, self::phpcs( $root, '--runtime-set', 'testVersion', '7.3-' ) );
	}

	/**
	 * R-9.2: an app's ruleset that references the preset gets its thresholds:
	 * a cyclomatic complexity of 14 passes, which PHPMD's own 10 does not.
	 */
	public function test_phpmd(): void {
		$switch = static function ( string $name, int $cases ): string {
			$body = '';
			for ( $i = 0; $i < $cases; $i++ ) {
				$body .= "\t\tcase {$i}:\n\t\t\treturn {$i};\n";
			}
			return "function {$name}( int \$value ): int {\n\tswitch ( \$value ) {\n{$body}\t}\n\treturn -1;\n}\n";
		};
		$root   = self::project(
			array(
				'phpmd.xml' => '<?xml version="1.0"?><ruleset name="App" xmlns="http://pmd.sf.net/ruleset/1.0.0"><description>App.</description><rule ref="' . self::PRESETS . 'phpmd.xml"/></ruleset>',
				'src/m.php' => "<?php\n" . $switch( 'eje_fourteen', 13 ) . $switch( 'eje_sixteen', 15 ),
			)
		);
		$run    = Process::run( array( ...self::PHP, self::KIT . '/vendor/bin/phpmd', 'analyze', 'src', '--format', 'json', '--ruleset', 'phpmd.xml', '--no-progress', '--threads', '1' ), $root );
		$report = json_decode( $run['stdout'], true );
		$this->assertIsArray( $report, $run['stdout'] . $run['stderr'] );
		$found = array();
		foreach ( self::under( $report, 'files' ) as $file ) {
			foreach ( self::under( $file, 'violations' ) as $violation ) {
				$found[] = array( $violation['function'] ?? null, $violation['rule'] ?? null );
			}
		}
		$this->assertSame( array( 2, array( array( 'eje_sixteen', 'CyclomaticComplexity' ) ) ), array( $run['code'], $found ) );
	}

	/**
	 * R-9.3: the template points at the common bootstrap, which loads the
	 * app's source and loose snippets, not its bundles, before WordPress's
	 * test suite starts.
	 */
	public function test_phpunit(): void {
		$template = simplexml_load_file( self::KIT . '/config/phpunit.xml.dist' );
		$this->assertNotFalse( $template );
		$this->assertSame( self::PRESETS . 'bootstrap.php', (string) $template['bootstrap'] );

		$root = self::project(
			array(
				'snippet-app.json'                => '{"source": "src/Eje", "snippets": {"dir": "snippets"}, "bundles": [{"output": "snippets/eje-app.php"}, {"output": "snippets/eje-ayuda.php"}]}',
				'src/Eje/bootstrap.php'           => "<?php\necho \"source\\n\";\n",
				'snippets/eje-app.php'            => "<?php\necho \"bundle\\n\";\n",
				'snippets/eje-ayuda.php'          => "<?php\necho \"bundle\\n\";\n",
				'snippets/eje-roles.php'          => "<?php\necho \"roles\\n\";\n",
				'snippets/eje-avisos.php'         => "<?php\necho \"avisos\\n\";\n",
				'wp-tests/includes/functions.php' => "<?php\nfunction tests_add_filter( \$hook, \$callback ) { \$GLOBALS['hooks'][ \$hook ][] = \$callback; }\n",
				'vendor/yoast/wp-test-utils/src/WPIntegration/bootstrap-functions.php' => implode(
					"\n",
					array(
						'<?php',
						'namespace Yoast\WPTestUtils\WPIntegration;',
						'function get_path_to_wp_test_dir() { return getenv( "WP_TESTS_DIR" ) ?: false; }',
						'function bootstrap_it() { echo "wordpress\n"; foreach ( $GLOBALS["hooks"]["muplugins_loaded"] as $callback ) { $callback(); } }',
						'',
					)
				),
			)
		);
		// PHPUnit loads the app's autoloader, which has the kit, first.
		$bootstrap = array( PHP_BINARY, '-r', 'require "' . realpath( self::KIT ) . '/vendor/autoload.php"; require "' . self::PRESETS . 'bootstrap.php";' );
		$this->assertSame(
			array(
				'code'   => 0,
				'stdout' => "wordpress\nsource\navisos\nroles\n",
				'stderr' => '',
			),
			Process::run( $bootstrap, $root, array( 'WP_TESTS_DIR' => $root . '/wp-tests/' ) )
		);
		$this->assertSame(
			array(
				'code'   => 1,
				'stdout' => '',
				'stderr' => "No se encuentran los tests de WordPress: defina WP_TESTS_DIR o WP_DEVELOP_DIR.\n",
			),
			Process::run( $bootstrap, $root, array() )
		);
	}
}
