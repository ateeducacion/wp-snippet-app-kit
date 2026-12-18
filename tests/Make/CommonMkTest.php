<?php
/**
 * Tests of make/common.mk.
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Tests\Make;

use PHPUnit\Framework\TestCase;
use SnippetAppKit\Tests\Support\Pinned;
use SnippetAppKit\Tests\Support\Process;
use SnippetAppKit\Tests\Support\TempDir;

/**
 * The common Makefile, included by a test project. `make -n` shows what a
 * target runs; stand-ins for docker, curl, wp-env, the CLI and Composer on the
 * PATH let the rest run for real (R-8.1 to R-8.4).
 */
final class CommonMkTest extends TestCase {

	/**
	 * The kit.
	 */
	private const KIT = __DIR__ . '/../..';

	/**
	 * What common.mk reads from the manifest, with values it cannot have
	 * written itself.
	 */
	private const MANIFEST = '{"source": "src/Eje", "wp_env": {"mount": "wp-content/eje-dev", "port": 8798, "tests_port": 8799}, "provision": ["scripts/roles.php", "scripts/demo.php"]}';

	/**
	 * The stand-ins. docker fails with DOCKER_DOWN, curl answers HTTP_CODE,
	 * and wp-env fails on the language and on whatever FAIL names.
	 */
	private const BIN = array(
		'bin/docker'      => '[ -z "$DOCKER_DOWN" ]',
		'bin/curl'        => 'printf "%s" "${HTTP_CODE:-200}"',
		'bin/wp-env'      => 'echo "[wp-env] $*"; case "$*" in *language*) exit 1 ;; esac; [ -z "$FAIL" ] || case "$*" in *"$FAIL"*) exit 1 ;; esac',
		'bin/snippet-app' => 'echo "[snippet-app] $*"',
	);

	/**
	 * The CLI inside WordPress, from the app's mount.
	 */
	private const WP_CLI = 'run cli --env-cwd=wp-content/eje-dev wp ';

	/**
	 * The same, as `make -n` prints it, before the shell removes the quotes.
	 */
	private const WP_CLI_RECIPE = 'run cli --env-cwd="wp-content/eje-dev" wp ';

	/**
	 * What `make up` prints when every step works.
	 */
	private const UP = array(
		'El entorno ya está en marcha en el puerto 8798; no se arranca de nuevo.',
		'Instalando el idioma es_ES...',
		'[wp-env] run cli wp language core install es_ES --activate',
		'AVISO: no se pudo instalar o activar es_ES; se continúa con el idioma disponible.',
		'snippet-app bundle',
		'[snippet-app] bundle',
		'Sincronizando snippets...',
		'[wp-env] ' . self::WP_CLI . 'eval-file snippet-app sync-snippets',
		'[wp-env] ' . self::WP_CLI . 'eval-file snippet-app check-snippets',
		'Ejecutando scripts/roles.php...',
		'[wp-env] run cli wp eval-file wp-content/eje-dev/scripts/roles.php',
		'Ejecutando scripts/demo.php...',
		'[wp-env] run cli wp eval-file wp-content/eje-dev/scripts/demo.php',
		'',
		'Entorno listo:',
		'  Sitio:            http://localhost:8798',
		'  Administración:   http://localhost:8798/wp-admin/',
		'  Entorno de tests: http://localhost:8799',
		'  Credenciales:     admin / password',
	);

	/**
	 * Every target common.mk defines, with its description in `make help`.
	 */
	private const TARGETS = array(
		'help'                 => 'Muestra esta ayuda',
		'install'              => 'Instala las dependencias de Composer y npm en el host',
		'bundle'               => 'Genera los bundles de snippet-app.json',
		'check-docker'         => '',
		'start-if-not-running' => '',
		'up'                   => 'Arranca el entorno de desarrollo y lo provisiona',
		'down'                 => 'Para el entorno de desarrollo',
		'provision'            => 'Provisiona: idioma, bundles, snippets y los scripts de provision',
		'sync-snippets'        => 'Sincroniza los snippets con Code Snippets y comprueba que sobreviven',
		'check-snippets'       => 'Comprueba que los snippets cargan y sobreviven al guardado',
		'check-plugin'         => '',
		'test'                 => 'Ejecuta los tests de PHPUnit (admite FILE=... y FILTER=...)',
		'coverage'             => 'Mide la cobertura del código del aplicativo (reinicia wp-env con Xdebug)',
		'lint'                 => 'Comprueba el estilo del código con PHPCS',
		'fix'                  => 'Corrige automáticamente el estilo del código con PHPCBF',
		'phpmd'                => 'Ejecuta PHP Mess Detector con las reglas de phpmd.xml',
		'check-bundles'        => 'Comprueba el manifiesto, que los bundles están al día y .wp-env.json',
		'check-kit'            => 'Comprueba las referencias al kit, las skills y los bundles',
		'check'                => 'Ejecuta lint, phpmd, check-bundles, las comprobaciones del aplicativo y los tests',
		'playground'           => 'Arranca WordPress Playground local (sin Docker) con el repo montado',
		'skills-sync'          => 'Sincroniza las skills del kit y las canónicas del aplicativo',
		'check-skills'         => 'Comprueba que las copias de las skills son las canónicas',
	);

	/**
	 * The include line of a test project.
	 *
	 * @return string The line.
	 */
	private static function include_line(): string {
		return 'include ' . realpath( self::KIT ) . "/make/common.mk\n";
	}

	/**
	 * A test project with the manifest and the stand-ins.
	 *
	 * @param string                $makefile Its Makefile.
	 * @param array<string, string> $files    Other files by relative path.
	 * @return string Its absolute path.
	 */
	private static function project( string $makefile, array $files = array() ): string {
		$bin  = array_map( static fn ( string $body ): string => "#!/bin/sh\n" . $body . "\n", self::BIN );
		$root = TempDir::project(
			array(
				'snippet-app.json' => self::MANIFEST,
				'Makefile'         => $makefile,
			) + $files + $bin
		);
		foreach ( array_keys( $bin ) as $path ) {
			chmod( $root . '/' . $path, 0755 );
		}
		return $root;
	}

	/**
	 * Runs make in a test project, with its stand-ins first on the PATH.
	 *
	 * @param string                $root The project.
	 * @param array<string, string> $env  More environment.
	 * @param string                ...$args The arguments.
	 * @return array{int, string, string} Exit code, STDOUT and STDERR.
	 */
	private static function make( string $root, array $env, string ...$args ): array {
		$run = Process::run( array( 'make', '--no-print-directory', ...array_values( $args ) ), $root, array( 'PATH' => $root . '/bin:' . (string) getenv( 'PATH' ) ) + $env );
		return array( $run['code'], $run['stdout'], $run['stderr'] );
	}

	/**
	 * Lines, each ended by a newline.
	 *
	 * @param string ...$lines The lines.
	 * @return string The text.
	 */
	private static function lines( string ...$lines ): string {
		return implode( "\n", $lines ) . "\n";
	}

	/**
	 * R-8.1, R-8.4: each target runs what the apps run today, with the mount,
	 * the ports and the source from the manifest, and `APP_URL=` as `--url=`.
	 */
	public function test_recipes(): void {
		$root    = self::project(
			self::include_line(),
			array(
				'src/App.php'          => "<?php\n",
				'app.php'              => "<?php\n",
				'vendor/autoload.php'  => "<?php\n",
				'node_modules/a/a.php' => "<?php\n",
			)
		);
		$wp      = 'npx @wordpress/env@' . Pinned::version( 'WP_ENV_VERSION' ) . ' ' . self::WP_CLI_RECIPE;
		$recipes = array(
			array( array( 'install' ), self::lines( 'composer install', 'if [ -f package-lock.json ]; then npm ci; elif [ -f package.json ]; then npm install; fi' ) ),
			array( array( 'bundle' ), self::lines( 'vendor/bin/snippet-app bundle' ) ),
			array( array( 'down' ), self::lines( 'npx @wordpress/env@' . Pinned::version( 'WP_ENV_VERSION' ) . ' stop' ) ),
			array( array( 'lint' ), self::lines( './vendor/bin/phpcs' ) ),
			array( array( 'fix' ), self::lines( './vendor/bin/phpcbf || [ $? -eq 1 ]' ) ),
			array( array( 'check-bundles' ), self::lines( 'vendor/bin/snippet-app check' ) ),
			array(
				array( 'check-kit' ),
				self::lines( 'vendor/bin/snippet-app check', 'composer validate --no-check-publish --check-lock', 'php vendor/ateeducacion/wp-snippet-app-kit/scripts/check-kit.php' ),
			),
			array(
				array( 'sync-snippets' ),
				self::lines( 'echo "Sincronizando snippets..."', $wp . ' eval-file vendor/bin/snippet-app sync-snippets', $wp . ' eval-file vendor/bin/snippet-app check-snippets' ),
			),
			array(
				array( 'sync-snippets', 'APP_URL=http://localhost:8798/eventos' ),
				self::lines( 'echo "Sincronizando snippets..."', $wp . '--url=http://localhost:8798/eventos eval-file vendor/bin/snippet-app sync-snippets', $wp . '--url=http://localhost:8798/eventos eval-file vendor/bin/snippet-app check-snippets' ),
			),
			array(
				array( 'coverage' ),
				self::lines(
					'npx @wordpress/env@' . Pinned::version( 'WP_ENV_VERSION' ) . ' start --xdebug=coverage',
					'npx @wordpress/env@' . Pinned::version( 'WP_ENV_VERSION' ) . ' run tests-cli --env-cwd="wp-content/eje-dev" ./vendor/bin/phpunit \\',
					'--coverage-filter "src/Eje" --coverage-text --coverage-clover coverage.xml; \\',
					'ESTADO=$?; \\',
					'[ -n "$CI" ] || npx @wordpress/env@' . Pinned::version( 'WP_ENV_VERSION' ) . ' start > /dev/null; \\',
					'exit $ESTADO'
				),
			),
			array(
				array( 'phpmd', 'PHPMD_FORMAT=sarif', 'PHPMD_EXTRA=--reportfile-sarif phpmd-results.sarif' ),
				self::lines( 'php -d error_reporting=\'E_ALL & ~E_DEPRECATED\' ./vendor/bin/phpmd analyze bin/ src/ app.php --format sarif --ruleset phpmd.xml --exclude "*/vendor/*" --exclude "*/node_modules/*" --exclude "*/wp/*" --exclude "*/.local/*" --reportfile-sarif phpmd-results.sarif' ),
			),
			array(
				array( 'playground' ),
				self::lines(
					'npx @wp-playground/cli@' . Pinned::version( 'PLAYGROUND_CLI_VERSION' ) . ' server \\',
					'--blueprint=blueprint-local.json \\',
					'--mount=".:/wordpress/wp-content/eje-dev" \\',
					'--mount=./scripts/mu-plugins:/wordpress/wp-content/mu-plugins \\',
					'--login'
				),
			),
		);
		// Make 3.81, the one macOS ships, prints the continuation lines of a
		// recipe with their tab; later versions without it.
		foreach ( $recipes as list( $args, $expected ) ) {
			list( $code, $out, $err ) = self::make( $root, array(), '-n', ...$args );
			$this->assertSame( array( 0, $expected, '' ), array( $code, (string) preg_replace( '/^\t+/m', '', $out ), $err ), implode( ' ', $args ) );
		}
		$this->assertStringContainsString( 'http://127.0.0.1:8798)" = "000"', self::make( $root, array(), '-n', 'start-if-not-running' )[1] );
	}

	/**
	 * R-8.1: `make` alone lists the targets, the app's description first when
	 * it redefines one.
	 */
	public function test_help(): void {
		$targets = array_filter( self::TARGETS );
		$rows    = array_map( static fn ( string $target, string $text ): string => sprintf( "  \033[36m%-16s\033[0m %s\n", $target, $text ), array_keys( $targets ), $targets );
		$this->assertSame( array( 0, "Comandos disponibles:\n\n" . implode( '', $rows ) . "\n", '' ), self::make( self::project( self::include_line() ), array() ) );

		$root          = self::project( "SNIPPET_APP_OVERRIDES = lint\n" . self::include_line() . "lint: ## Lint propio\n\t@echo propio\n" );
		list( , $out ) = self::make( $root, array(), 'help' );
		$this->assertSame( 1, substr_count( $out, "\033[36mlint " ) );
		$this->assertStringContainsString( "  \033[36mlint            \033[0m Lint propio\n", $out );
	}

	/**
	 * R-8.1: `up` starts wp-env if it is not running, provisions, prints
	 * where everything is and then the app's own lines.
	 */
	public function test_up(): void {
		$root = self::project( self::include_line() . "up-info::\n\t@echo \"  Demo:             gestion  (password)\"\n" );
		$this->assertSame(
			array( 0, self::lines( ...self::UP ) . "  Demo:             gestion  (password)\n", '' ),
			self::make( $root, array(), 'up', 'WP_ENV=wp-env', 'SNIPPET_APP=snippet-app' )
		);

		$this->assertSame(
			array( 0, self::lines( 'El entorno no está en marcha. Arrancando wp-env...', '[wp-env] start --update' ), '' ),
			self::make( $root, array( 'HTTP_CODE' => '000' ), 'start-if-not-running', 'WP_ENV=wp-env' )
		);
		list( $code, $out ) = self::make( $root, array( 'DOCKER_DOWN' => '1' ), 'up', 'WP_ENV=wp-env' );
		$this->assertSame( array( 2, "\nError: Docker no está en marcha. Arranca Docker e inténtalo de nuevo.\n\n" ), array( $code, $out ) );
	}

	/**
	 * R-8.1, R-6.9: only the language may fail. A snippet that does not
	 * survive the check, or a provision script that fails, stops provision.
	 */
	public function test_provision_stops(): void {
		$root = self::project( self::include_line() );
		$up   = array_slice( self::UP, 1, 12 );
		foreach ( array(
			'check-snippets' => 9,
			'roles.php'      => 11,
		) as $fail => $ran ) {
			list( $code, $out ) = self::make( $root, array( 'FAIL' => $fail ), 'provision', 'WP_ENV=wp-env', 'SNIPPET_APP=snippet-app' );
			$this->assertSame( array( 2, self::lines( ...array_slice( $up, 0, $ran - 1 ) ) ), array( $code, $out ), $fail );
		}
	}

	/**
	 * R-8.4: a manifest value with spaces stays one value, and the recipe
	 * quotes it.
	 */
	public function test_values_with_spaces(): void {
		$root = self::project( self::include_line() );
		TempDir::write( $root . '/snippet-app.json', '{"wp_env": {"mount": "wp content/eje dev", "port": 8798, "tests_port": 8799}, "source": "src/Eje"}' );
		$this->assertStringContainsString( '--env-cwd="wp content/eje dev"', self::make( $root, array(), '-n', 'test' )[1] );
		$this->assertStringContainsString( '--coverage-filter "src/Eje"', self::make( $root, array(), '-n', 'coverage' )[1] );
	}

	/**
	 * R-8.4: a `#` or a `$` of a manifest value arrives whole, and quoted, to
	 * the recipe: $(eval) would read them as make syntax.
	 */
	public function test_values_with_make_syntax(): void {
		$root = self::project( self::include_line() );
		TempDir::write( $root . '/snippet-app.json', '{"wp_env": {"mount": "wp #content/$HOME eje dev", "port": 8798, "tests_port": 8799}, "source": "src/Eje#x$y"}' );
		$this->assertStringContainsString( '--env-cwd="wp #content/$HOME eje dev"', self::make( $root, array(), '-n', 'test' )[1] );
		$this->assertStringContainsString( '--coverage-filter "src/Eje#x$y"', self::make( $root, array(), '-n', 'coverage' )[1] );
	}

	/**
	 * R-8.5: opt in before the include. A failed wp-env is fatal.
	 */
	public function test_plugin_check(): void {
		$root = self::project( self::include_line() );
		$this->assertNotSame( 0, self::make( $root, array(), '-n', 'check-plugin' )[0] );
		$root           = self::project( "PLUGIN_CHECK_SLUG = eje\n" . self::include_line() );
		$args           = array( 'check-plugin', 'WP_ENV=wp-env', 'SNIPPET_APP=snippet-app' );
		[ $code, $out ] = self::make( $root, array(), ...$args );
		$this->assertSame( 0, $code );
		$this->assertStringContainsString( "[snippet-app] bundle\n[wp-env] run cli sh wp-content/eje-dev/vendor/ateeducacion/wp-snippet-app-kit/make/check-plugin.sh wp-content/eje-dev eje 0", $out );
		$this->assertStringContainsString( 'eje 1 https://example.test/subsite', self::make( $root, array(), ...array_merge( $args, array( 'PLUGIN_CHECK_IGNORE_WARNINGS=1', 'APP_URL=https://example.test/subsite' ) ) )[1] );
		$this->assertNotSame( 0, self::make( $root, array( 'FAIL' => 'check-plugin.sh' ), ...$args )[0] );
	}

	/**
	 * R-8.1: FILE= runs the class the file declares and FILTER= narrows it.
	 */
	public function test_test_filter(): void {
		$root  = self::project(
			self::include_line(),
			array(
				'tests/FooTest.php' => "<?php\nclass FooTest extends TestCase {}\n",
				'tests/helper.php'  => "<?php\n",
			)
		);
		$ready = 'El entorno ya está en marcha en el puerto 8798; no se arranca de nuevo.';
		$run   = '[wp-env] run tests-cli --env-cwd=wp-content/eje-dev ./vendor/bin/phpunit ';
		foreach ( array(
			'--colors=always'                          => array(),
			'--filter bar --colors=always'             => array( 'FILTER=bar' ),
			'--filter ^FooTest::.* --colors=always'    => array( 'FILE=tests/FooTest.php' ),
			'--filter ^FooTest::.*bar --colors=always' => array( 'FILE=tests/FooTest.php', 'FILTER=bar' ),
		) as $tail => $args ) {
			$this->assertSame( array( 0, self::lines( $ready, $run . $tail ), '' ), self::make( $root, array(), 'test', 'WP_ENV=wp-env', ...$args ), $tail );
		}
		list( $code, $out ) = self::make( $root, array(), 'test', 'WP_ENV=wp-env', 'FILE=tests/helper.php' );
		$this->assertSame( array( 2, self::lines( $ready, 'No encuentro la clase de test en tests/helper.php' ) ), array( $code, $out ) );
	}

	/**
	 * R-8.1: `check` runs the gates, the app's own checks and then the tests.
	 */
	public function test_check(): void {
		$root   = self::project( "SNIPPET_APP_CHECK = check-public\n" . self::include_line() . "check-public:\n\tnode scripts/check-public.mjs\n" );
		$out    = self::make( $root, array(), '-n', 'check' )[1];
		$places = array_map( static fn ( string $line ): int|false => strpos( $out, $line ), array( './vendor/bin/phpcs', './vendor/bin/phpmd', 'vendor/bin/snippet-app check', 'node scripts/check-public.mjs', 'docker version', 'npx @wordpress/env@' . Pinned::version( 'WP_ENV_VERSION' ) . ' run tests-cli' ) );
		$sorted = $places;
		sort( $sorted );
		$this->assertNotContains( false, $places );
		$this->assertSame( $sorted, $places );
		// `snippet-app check` already checks the skills: check-skills runs once.
		$this->assertStringNotContainsString( 'skills:check', $out );
	}

	/**
	 * R-8.1: both skills targets are the CLI's, which is the only
	 * implementation; it never deletes the app's own skills.
	 */
	public function test_skills(): void {
		$root = self::project( self::include_line() );
		$this->assertSame( array( 0, "[snippet-app] skills:sync\n", '' ), self::make( $root, array(), 'skills-sync', 'SNIPPET_APP=snippet-app' ) );
		$this->assertSame( array( 0, "[snippet-app] skills:check\n", '' ), self::make( $root, array(), 'check-skills', 'SNIPPET_APP=snippet-app' ) );
		$this->assertStringNotContainsString( 'rm -rf .claude', (string) file_get_contents( self::KIT . '/make/common.mk' ) );
	}

	/**
	 * R-8.2: every target can be redefined by naming it before the include,
	 * and make does not warn; without the name, it does.
	 */
	public function test_overrides(): void {
		$common = (string) file_get_contents( self::KIT . '/make/common.mk' );
		preg_match_all( '/^([a-z-]+):(?!:)/m', $common, $rules );
		preg_match_all( '/^ifeq \(\$\(filter ([a-z-]+),\$\(SNIPPET_APP_OVERRIDES\)\),\)\n\1:/m', $common, $guarded );
		$this->assertSame( array_keys( self::TARGETS ), $rules[1] );
		$this->assertSame( $rules[1], $guarded[1] );

		$own  = array_map( static fn ( string $target ): string => $target . ":\n\t@echo propio-" . $target . "\n", array_keys( self::TARGETS ) );
		$root = self::project( 'SNIPPET_APP_OVERRIDES = ' . implode( ' ', array_keys( self::TARGETS ) ) . "\n" . self::include_line() . implode( '', $own ) );
		foreach ( array_keys( self::TARGETS ) as $target ) {
			$this->assertSame( array( 0, 'echo propio-' . $target . "\n", '' ), self::make( $root, array(), '-n', $target ), $target );
		}

		list( $code, $out, $err ) = self::make( self::project( self::include_line() . "lint:\n\t@echo propio\n" ), array(), '-n', 'lint' );
		$this->assertSame( array( 0, "echo propio\n" ), array( $code, $out ) );
		$this->assertStringContainsString( 'warning: overriding', $err );
	}

	/**
	 * R-8.3, R-8.4: from a clean clone the template's Makefile installs the
	 * dependencies and goes on, and it repeats nothing of the manifest.
	 */
	public function test_clean_clone(): void {
		$template = (string) file_get_contents( self::KIT . '/templates/consumer/Makefile' );
		$this->assertDoesNotMatchRegularExpression( '/\d{4}|wp-content|eje/', $template );

		$composer = 'echo "$*" >> composer.log; mkdir -p vendor/ateeducacion/wp-snippet-app-kit/make; cp ' . realpath( self::KIT ) . '/make/common.mk vendor/ateeducacion/wp-snippet-app-kit/make/';
		$root     = self::project( $template, array( 'bin/composer' => "#!/bin/sh\n" . $composer . "\n" ) );
		chmod( $root . '/bin/composer', 0755 );
		list( $code, $out ) = self::make( $root, array(), '-n', 'down' );
		$this->assertSame( array( 0, self::lines( 'composer install', 'npx @wordpress/env@' . Pinned::version( 'WP_ENV_VERSION' ) . ' stop' ) ), array( $code, $out ) );
		$this->assertSame( "install\n", file_get_contents( $root . '/composer.log' ) );
		$this->assertSame( array( 0, self::lines( 'npx @wordpress/env@' . Pinned::version( 'WP_ENV_VERSION' ) . ' stop' ), '' ), self::make( $root, array(), '-n', 'down' ) );
	}
}
