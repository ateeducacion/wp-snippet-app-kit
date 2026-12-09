<?php
/**
 * The command line.
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Cli;

use Composer\InstalledVersions;
use SnippetAppKit\Build\Files;
use SnippetAppKit\Build\Packer;
use SnippetAppKit\Dev\Check;
use SnippetAppKit\Dev\Plugin;
use SnippetAppKit\Dev\Report;
use SnippetAppKit\Dev\Sync;
use SnippetAppKit\Manifest\Diagnostic;
use SnippetAppKit\Manifest\Field;
use SnippetAppKit\Manifest\ManifestValidator;
use SnippetAppKit\Manifest\WpEnvCoherence;

/**
 * `snippet-app` (§7): one subcommand per run, with the exit codes of
 * R-2.5.2. run() gives back what to print, so the tests run it in-process;
 * main() prints it.
 *
 * @phpstan-type Outcome array{int, string, string}
 * @phpstan-type Pack callable(string, array<mixed>): array{array<string, string>, list<Diagnostic>}
 * @phpstan-type Kit callable(): array{?string, ?string}
 */
final class Application {

	/**
	 * What `help` prints, and what follows a wrong use.
	 */
	public const USAGE = <<<'TXT'
	Uso: snippet-app <subcomando>

	  bundle           Genera los bundles de snippet-app.json.
	  bundle --check   Comprueba, sin escribir, que los bundles versionados están al día.
	  check            Comprueba el manifiesto, los bundles, .wp-env.json y las skills.
	  sync-snippets    Sincroniza los snippets con Code Snippets.
	  check-snippets   Comprueba que los snippets cargan y sobreviven al guardado.
	                   Los dos corren dentro de WordPress, cada uno en su petición:
	                   wp eval-file vendor/bin/snippet-app sync-snippets
	                   wp eval-file vendor/bin/snippet-app check-snippets
	  skills:sync      Copia las skills del kit en .agents/skills/ y .claude/skills/.
	  skills:check     Comprueba que esas copias son las del kit y que las dos
	                   carpetas coinciden en las demás skills.
	  init --name=N --slug=S --prefix=P --namespace=E
	                   Crea snippet-app.json, el Makefile y los workflows de un
	                   aplicativo nuevo, sin sobrescribir nada.
	  help             Muestra esta ayuda.

	Sale con 0 si no hay errores, 1 con problemas del proyecto, 2 si el uso es
	incorrecto y 3 con un error interno del kit.

	TXT;

	/**
	 * What loads src/Dev inside WordPress and gives back Code Snippets.
	 */
	public const LOADER = __DIR__ . '/../Dev/load.php';

	/**
	 * The manifest, at the root of the project (R-3.1).
	 */
	private const MANIFEST = 'snippet-app.json';

	/**
	 * The configuration of wp-env, at the root of the project (R-3.7).
	 */
	private const WP_ENV = '.wp-env.json';

	/**
	 * The kit, as Composer names it.
	 */
	private const PACKAGE = 'ateeducacion/wp-snippet-app-kit';

	/**
	 * Runs the subcommand of `$argv`, or of `$args` inside WordPress, on the
	 * project of the current directory, and prints what it says.
	 *
	 * `wp eval-file` puts the arguments after the file in the global `$args`,
	 * and a `require` in Playground sets it too (R-7.4): only inside
	 * WordPress is it there.
	 *
	 * @param string $stderr Where the errors go.
	 * @return int The exit code.
	 */
	public static function main( string $stderr = 'php://stderr' ): int {
		[ $code, $out, $err ] = self::run( ...self::invocation( $GLOBALS ), root: '.', loader: self::LOADER, pack: Packer::pack( ... ), skills: Skills::KIT, kit: static fn (): array => array( InstalledVersions::getPrettyVersion( self::PACKAGE ), InstalledVersions::getReference( self::PACKAGE ) ) );
		echo $out; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A terminal, not a page.
		file_put_contents( $stderr, $err );
		return $code;
	}

	/**
	 * The arguments, and whether it runs inside WordPress.
	 *
	 * @param array<mixed> $globals `$GLOBALS`.
	 * @return array{list<string>, bool} The arguments, without the script.
	 */
	private static function invocation( array $globals ): array {
		/**
		 * WP-CLI, Playground and PHP give lists of strings.
		 *
		 * @var array{args?: list<string>, argv?: list<string>} $globals
		 */
		return isset( $globals['args'] ) ? array( $globals['args'], true ) : array( array_slice( $globals['argv'] ?? array(), 1 ), false );
	}

	/**
	 * Runs one subcommand.
	 *
	 * @param list<string> $args      The arguments, without the script.
	 * @param bool         $wordpress Whether it runs inside WordPress.
	 * @param string       $root      The project, where snippet-app.json is.
	 * @param string       $loader    A file that returns the Plugin: LOADER.
	 * @param Pack         $pack      The packer: Packer::pack().
	 * @param string       $skills    The kit's skills: Skills::KIT.
	 * @param Kit          $kit       The version and the commit of the kit Composer installed, asked only by `init`.
	 * @return Outcome The exit code, and what goes to STDOUT and to STDERR.
	 */
	public static function run( array $args, bool $wordpress, string $root, string $loader, callable $pack, string $skills, callable $kit ): array {
		try {
			return match ( $args ) {
				array( 'help' ) => array( 0, self::USAGE, '' ),
				array( 'bundle' ) => self::bundle( $root, $pack, false ),
				array( 'bundle', '--check' ) => self::bundle( $root, $pack, true ),
				array( 'check' ) => self::check( $root, $pack, $skills ),
				array( 'skills:sync' ) => self::outcome( Skills::sync( $root, $skills ), "Skills del kit copiadas en .agents/skills/ y .claude/skills/.\n" ),
				array( 'skills:check' ) => self::outcome( Skills::check( $root, $skills ), "Skills: las del kit están al día y las dos carpetas coinciden.\n" ),
				array( 'sync-snippets' ), array( 'check-snippets' ) => $wordpress ? self::snippets( $args[0], $root, $loader ) : array( 2, '', "snippet-app: {$args[0]} corre dentro de WordPress; ejecútelo con wp eval-file vendor/bin/snippet-app {$args[0]}.\n" ),
				default => self::other( $args, $root, $kit ),
			};
		} catch ( \RuntimeException $broken ) {
			// Every input has its diagnostic, so this is a bug of the kit (R-4.5.4).
			return array( 3, '', 'snippet-app: error interno del kit: ' . $broken->getMessage() . "\n" );
		}
	}

	/**
	 * `init` (R-7.5), or a wrong use: no subcommand, one it does not know,
	 * or `init` without its four options.
	 *
	 * @param list<string> $args The arguments.
	 * @param string       $root The project.
	 * @param Kit          $kit  The kit Composer installed.
	 * @return Outcome What happened.
	 */
	private static function other( array $args, string $root, callable $kit ): array {
		$options = Init::options( array_slice( $args, 1 ) );
		return match ( true ) {
			array() === $args => array( 2, '', "snippet-app: falta el subcomando.\n\n" . self::USAGE ),
			array( 'init' ) !== array_slice( $args, 0, 1 ) => array( 2, '', 'snippet-app: no se entiende «' . implode( ' ', $args ) . "».\n\n" . self::USAGE ),
			null === $options => array( 2, '', "snippet-app: init necesita --name=, --slug=, --prefix= y --namespace=, cada una una vez.\n\n" . self::USAGE ),
			default => self::outcome( Init::run( $root, $options, $kit() ), implode( '', array_map( static fn ( string $file ): string => "Creado: {$file}\n", Init::FILES ) ) . "Falta .wp-env.json, que monte el repositorio en wp_env.mount de snippet-app.json con sus puertos. Después, ejecute snippet-app skills:sync.\n" ),
		};
	}

	/**
	 * `bundle` and `bundle --check` (R-4.5).
	 *
	 * @param string $root  The project.
	 * @param Pack   $pack  The packer.
	 * @param bool   $check Whether to compare instead of writing.
	 * @return Outcome What happened.
	 */
	private static function bundle( string $root, callable $pack, bool $check ): array {
		[ $manifest, $problems ] = self::manifest( $root );
		return array() === $problems ? self::packed( $root, $pack( $root, $manifest ), $check ) : self::outcome( $problems, '' );
	}

	/**
	 * Writes or compares the bundles, if they have no problems.
	 *
	 * @param string                                         $root   The project.
	 * @param array{array<string, string>, list<Diagnostic>} $packed Each bundle by its `output`, and the problems.
	 * @param bool                                           $check  Whether to compare instead of writing.
	 * @return Outcome What happened.
	 */
	private static function packed( string $root, array $packed, bool $check ): array {
		[ $bundles, $problems ] = $packed;
		return match ( true ) {
			array() !== $problems => self::outcome( $problems, '' ),
			$check => self::outcome( self::differences( $root, $bundles ), "Los bundles están al día.\n" ),
			default => self::write( $root, $bundles ),
		};
	}

	/**
	 * Writes the bundles, all or none (R-2.5.4): each into a temporary file
	 * beside it, which has to pass `php -l` (R-4.5.1), and then over it.
	 *
	 * @param string                $root    The project.
	 * @param array<string, string> $bundles Each bundle by its `output`.
	 * @return Outcome What happened.
	 */
	private static function write( string $root, array $bundles ): array {
		$outputs  = array_keys( $bundles );
		$paths    = array_map( static fn ( string $output ): string => $root . '/' . $output, $outputs );
		$staged   = array_combine( $outputs, array_map( static fn ( string $path, string $text ): bool => self::stage( $path, $text ), $paths, $bundles ) );
		$problems = array_map( static fn ( string $output ): Diagnostic => new Diagnostic( $output, 1, 'no se pudo escribir' ), array_keys( array_filter( $staged, static fn ( bool $written ): bool => ! $written ) ) );
		return array() === $problems ? self::linted( $outputs, $paths ) : self::discard( $paths, $problems );
	}

	/**
	 * Writes a bundle into its temporary file.
	 *
	 * @param string $path Where the bundle goes.
	 * @param string $text The bundle.
	 * @return bool Whether all of it was written.
	 */
	private static function stage( string $path, string $text ): bool {
		return strlen( $text ) === @file_put_contents( $path . '.tmp', $text ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A file that cannot be written is a diagnostic, not a warning.
	}

	/**
	 * Moves the bundles over the old ones if every one passes `php -l`.
	 *
	 * @param list<string> $outputs `output` of each bundle.
	 * @param list<string> $paths   Where each goes.
	 * @return Outcome What happened.
	 */
	private static function linted( array $outputs, array $paths ): array {
		$problems = array_merge( ...array_map( static fn ( string $output, string $path ): array => self::lint( $output, $path ), $outputs, $paths ) );
		return array() === $problems ? self::commit( $outputs, $paths ) : self::discard( $paths, $problems );
	}

	/**
	 * Runs `php -l` with the PHP that runs the CLI on the temporary file of a
	 * bundle (R-4.5.1).
	 *
	 * Without php.ini, which may load Xdebug, the message is the same on any
	 * machine, and it goes to STDOUT only.
	 *
	 * @param string $output `output` of the bundle.
	 * @param string $path   Where it goes.
	 * @return list<Diagnostic> Its problem, at its line of the bundle, if it has one.
	 */
	private static function lint( string $output, string $path ): array {
		$file = $path . '.tmp';
		exec( escapeshellarg( PHP_BINARY ) . ' -n -d log_errors=0 -l ' . escapeshellarg( $file ), $lines, $code ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- R-4.5.1: php -l with the PHP that runs the CLI.
		$text = implode( "\n", $lines );
		return 0 === $code ? array() : array( new Diagnostic( $output, self::line( $text ), 'no pasa php -l: ' . preg_replace( '/^.*?error: +| in ' . preg_quote( $file, '/' ) . ' on line \d+.*$/s', '', $text ) ) );
	}

	/**
	 * The line that `php -l` names.
	 *
	 * @param string $text What it printed.
	 * @return int The line, or 0 if it names none.
	 */
	private static function line( string $text ): int {
		return (int) preg_replace( '/^.*? on line (\d+).*$/s', '$1', $text );
	}

	/**
	 * Puts each bundle in its place.
	 *
	 * @param list<string> $outputs `output` of each bundle.
	 * @param list<string> $paths   Where each goes.
	 * @return Outcome What happened.
	 */
	private static function commit( array $outputs, array $paths ): array {
		array_map( static fn ( string $path ): bool => rename( $path . '.tmp', $path ), $paths );
		return array( 0, implode( '', array_map( static fn ( string $output ): string => "Bundle generado: {$output}\n", $outputs ) ), '' );
	}

	/**
	 * Removes the temporary files and reports why.
	 *
	 * @param list<string>     $paths    Where each bundle would go.
	 * @param list<Diagnostic> $problems Why.
	 * @return Outcome What happened.
	 */
	private static function discard( array $paths, array $problems ): array {
		array_map( static fn ( string $path ): bool => @unlink( $path . '.tmp' ), $paths ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A file that was never written is not there to remove.
		return self::outcome( $problems, '' );
	}

	/**
	 * One problem for each versioned bundle that is not the generated one
	 * (R-4.5.2), at the first line where they part.
	 *
	 * @param string                $root    The project.
	 * @param array<string, string> $bundles Each bundle by its `output`.
	 * @return list<Diagnostic> The problems.
	 */
	private static function differences( string $root, array $bundles ): array {
		return array_merge(
			...array_map(
				static fn ( string $output, string $bundle ): array => self::difference( $output, $bundle, Files::read( $root . '/' . $output ) ),
				array_keys( $bundles ),
				$bundles
			)
		);
	}

	/**
	 * The problem of a versioned bundle, if it is not the generated one.
	 *
	 * @param string $output    `output` of the bundle.
	 * @param string $generated The bundle from the sources.
	 * @param string $versioned The bundle on disk, or nothing.
	 * @return list<Diagnostic> The problem, if there is one.
	 */
	private static function difference( string $output, string $generated, string $versioned ): array {
		$after = substr( $generated, strspn( $generated ^ $versioned, "\0" ) );
		return $generated === $versioned ? array() : array( new Diagnostic( $output, substr_count( $generated, "\n" ) - substr_count( $after, "\n" ) + 1, 'no es el bundle que generan las fuentes; ejecute snippet-app bundle' ) );
	}

	/**
	 * `check`: the manifest, the bundles, .wp-env.json and `skills:check`
	 * (R-7.2).
	 *
	 * @param string $root   The project.
	 * @param Pack   $pack   The packer.
	 * @param string $skills The kit's skills.
	 * @return Outcome What happened.
	 */
	private static function check( string $root, callable $pack, string $skills ): array {
		[ $manifest, $problems ] = self::manifest( $root );
		return self::outcome( array_merge( array() === $problems ? self::checked( $root, $manifest, $pack ) : $problems, Skills::check( $root, $skills ) ), "Todo en orden: el manifiesto, los bundles, .wp-env.json y las skills.\n" );
	}

	/**
	 * The problems of a project with a valid manifest: those of its
	 * bundles, or that they are not the versioned ones, and those of
	 * .wp-env.json (R-3.7).
	 *
	 * @param string       $root     The project.
	 * @param array<mixed> $manifest Its manifest.
	 * @param Pack         $pack     The packer.
	 * @return list<Diagnostic> The problems.
	 */
	private static function checked( string $root, array $manifest, callable $pack ): array {
		[ $bundles, $problems ] = $pack( $root, $manifest );
		$wp_env                 = Field::object( $manifest, 'wp_env' );
		return array_merge(
			array() === $problems ? self::differences( $root, $bundles ) : $problems,
			WpEnvCoherence::check( Field::text( $wp_env, 'mount' ), Field::number( $wp_env, 'port' ), Field::number( $wp_env, 'tests_port' ), self::WP_ENV, self::wp_env( $root ) )
		);
	}

	/**
	 * .wp-env.json, or what wp-env reads without it: no file is no option.
	 *
	 * @param string $root The project.
	 * @return string Its contents.
	 */
	private static function wp_env( string $root ): string {
		$path = $root . '/' . self::WP_ENV;
		return is_file( $path ) ? Files::read( $path ) : '{}';
	}

	/**
	 * `sync-snippets` and `check-snippets`, inside WordPress (R-7.4).
	 *
	 * @param string $command Which.
	 * @param string $root    The project.
	 * @param string $loader  A file that returns the Plugin.
	 * @return Outcome What happened.
	 */
	private static function snippets( string $command, string $root, string $loader ): array {
		[ $manifest, $problems ] = self::manifest( $root );
		return array() === $problems ? self::in_wordpress( $command, $root, $manifest, $loader ) : self::outcome( $problems, '' );
	}

	/**
	 * Syncs the snippets (§6), or checks that they survive (R-6.9): never
	 * both, because the check needs a request that loaded the code just
	 * synced.
	 *
	 * @param string       $command `sync-snippets` or `check-snippets`.
	 * @param string       $root    The project.
	 * @param array<mixed> $manifest Its manifest, valid.
	 * @param string       $loader  A file that returns the Plugin.
	 * @return Outcome What happened.
	 */
	private static function in_wordpress( string $command, string $root, array $manifest, string $loader ): array {
		/**
		 * LOADER returns Code Snippets; a test, its double.
		 *
		 * @var Plugin $plugin
		 */
		$plugin             = require $loader;
		[ $lines, $failed ] = 'sync-snippets' === $command ? self::sync( $plugin, $root, Field::object( $manifest, 'snippets' ) ) : self::check_snippets( $plugin, $manifest );
		return array( (int) $failed, implode( "\n", $lines ) . "\n", '' );
	}

	/**
	 * Syncs the snippet files.
	 *
	 * @param Plugin       $plugin   Code Snippets.
	 * @param string       $root     The project.
	 * @param array<mixed> $snippets `snippets` of the manifest.
	 * @return array{list<string>, bool} The lines, and whether it failed.
	 */
	private static function sync( Plugin $plugin, string $root, array $snippets ): array {
		return Report::of( Sync::run( $plugin, $root . '/' . Field::text( $snippets, 'dir' ), Field::text( $snippets, 'tag' ) ) );
	}

	/**
	 * Checks what `check` of the manifest asks, and each snippet of the app.
	 *
	 * @param Plugin       $plugin   Code Snippets.
	 * @param array<mixed> $manifest The manifest.
	 * @return array{list<string>, bool} The lines, and whether it failed.
	 */
	private static function check_snippets( Plugin $plugin, array $manifest ): array {
		/**
		 * `check` of a valid manifest: lists of names under the keys that
		 * Check knows.
		 *
		 * @var array<string, list<string>> $lists
		 */
		$lists = Field::object( $manifest, 'check' );
		return Check::run( $plugin, $lists, Field::text( $manifest, 'prefix' ) );
	}

	/**
	 * The manifest, and its problems (R-3.2): nothing else is read until it
	 * has none.
	 *
	 * @param string $root The project.
	 * @return array{array<mixed>, list<Diagnostic>} The manifest, decoded, and its problems.
	 */
	private static function manifest( string $root ): array {
		$path = $root . '/' . self::MANIFEST;
		return is_file( $path )
			? self::validated( Files::read( $path ) )
			: array( array(), array( new Diagnostic( self::MANIFEST, 1, 'no existe: cada aplicativo describe su proyecto en este fichero, en su raíz' ) ) );
	}

	/**
	 * A manifest and its problems.
	 *
	 * @param string $json The manifest.
	 * @return array{array<mixed>, list<Diagnostic>} It, decoded, and its problems.
	 */
	private static function validated( string $json ): array {
		$problems = ( new ManifestValidator( Files::read( ManifestValidator::SCHEMA ) ) )->validate( self::MANIFEST, $json );
		return array( array() === $problems ? Field::object( array( self::MANIFEST => json_decode( $json, true ) ), self::MANIFEST ) : array(), $problems );
	}

	/**
	 * The outcome of a subcommand: every problem on STDERR, sorted (R-2.5.1,
	 * R-2.5.3), or what it did.
	 *
	 * @param list<Diagnostic> $problems The problems.
	 * @param string           $done     What to say without them.
	 * @return Outcome The outcome.
	 */
	private static function outcome( array $problems, string $done ): array {
		return array() === $problems
			? array( 0, $done, '' )
			: array( 1, '', implode( '', array_map( static fn ( Diagnostic $problem ): string => $problem->format() . "\n", Diagnostic::sort( $problems ) ) ) );
	}
}
