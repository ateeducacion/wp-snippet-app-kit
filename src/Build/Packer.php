<?php
/**
 * The packer.
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Build;

use SnippetAppKit\Manifest\Diagnostic;
use SnippetAppKit\Manifest\Field;

/**
 * Builds every bundle of a manifest in memory (§4).
 *
 * The steps follow ADR-0004: read and check each unit, rewrite the kit's
 * namespace (§5, ADR-0003), guard each declaration, join the units, guard
 * the bundle, add the assets, strip the comments, add header and footer, and
 * check the postconditions (R-4.2.7). Linting and writing are the CLI's
 * (R-4.5.1, R-2.5.4).
 */
final class Packer {

	/**
	 * Builds the bundles.
	 *
	 * The bundles come back whole even when there are diagnostics, so the
	 * golden tests can compare both at once (R-4.5.3).
	 *
	 * @param string       $root     Absolute path of the project.
	 * @param array<mixed> $manifest `snippet-app.json`, decoded to arrays and already valid.
	 * @return array{array<string, string>, list<Diagnostic>} Each bundle by its
	 *                                                        `output`, and the
	 *                                                        problems, sorted.
	 * @throws \RuntimeException If a bundle breaks a postcondition (R-4.5.4).
	 */
	public static function pack( string $root, array $manifest ): array {
		$changelog              = Field::text( $manifest, 'changelog' );
		[ $version, $problems ] = self::version( $root, $changelog );
		$objects                = Field::objects( $manifest, 'bundles' );
		$bundles                = array_map( static fn ( int $i, array $bundle ): array => self::bundle( $root, $manifest, $bundle, $version, $i ), array_keys( $objects ), $objects );
		return array(
			array_combine( array_column( $bundles, 0 ), array_column( $bundles, 1 ) ),
			self::unique( array_merge( $problems, self::sources( array_column( $objects, 'type' ), strtoupper( Field::text( $manifest, 'prefix' ) ) . '_BUNDLE_LOADED' ), self::outputs( $root, array_column( $bundles, 0 ), Field::text( $manifest, 'source' ), $changelog ), ...array_column( $bundles, 2 ) ) ),
		);
	}

	/**
	 * One problem for each output that is not a path of the project, that
	 * would overwrite a source or another file, or that an earlier bundle
	 * already has: only one of the two would come back, and be written.
	 *
	 * @param string       $root      Absolute path of the project.
	 * @param list<string> $outputs   `output` of each bundle, in order.
	 * @param string       $source    `source` of the manifest.
	 * @param string       $changelog `changelog` of the manifest.
	 * @return list<Diagnostic> The problems.
	 */
	private static function outputs( string $root, array $outputs, string $source, string $changelog ): array {
		$problems = array();
		$firsts   = array();
		$count    = count( $outputs );
		for ( $i = 0; $i < $count; $i++ ) {
			$output   = $outputs[ $i ];
			$path     = Files::normal( $output );
			$pointer  = Diagnostic::pointer( '', 'bundles', $i, 'output' );
			$problems = array_merge( $problems, self::output( $root, $output, $pointer, $source, $changelog ) );
			if ( isset( $firsts[ $path ] ) ) {
				$problems[] = new Diagnostic( 'snippet-app.json', $pointer, 'repite la salida de ' . Diagnostic::pointer( '', 'bundles', $firsts[ $path ], 'output' ) . ', y un bundle taparía al otro' );
			}
			$firsts[ $path ] = $firsts[ $path ] ?? $i;
		}
		return $problems;
	}

	/**
	 * The problems of one output path.
	 *
	 * @param string $root      Absolute path of the project.
	 * @param string $output    The path.
	 * @param string $pointer   Where it is in the manifest.
	 * @param string $source    `source` of the manifest.
	 * @param string $changelog `changelog` of the manifest.
	 * @return list<Diagnostic> Its problems.
	 */
	private static function output( string $root, string $output, string $pointer, string $source, string $changelog ): array {
		$path = Files::normal( $output );
		$from = Files::normal( $source );
		return match ( true ) {
			'' === Files::confined( $root, $output ) => array( new Diagnostic( 'snippet-app.json', $pointer, 'sale del proyecto, o no es una ruta relativa' ) ),
			'' === $path => array( new Diagnostic( 'snippet-app.json', $pointer, 'no es un fichero, sino el directorio del proyecto' ) ),
			$path === $from, str_starts_with( $path, $from . '/' ) => array( new Diagnostic( 'snippet-app.json', $pointer, 'está dentro de source, y sobrescribiría una fuente' ) ),
			in_array( $path, array( Files::normal( $changelog ), 'snippet-app.json', '.wp-env.json' ), true ) => array( new Diagnostic( 'snippet-app.json', $pointer, 'sobrescribe un fichero del proyecto que no es un bundle' ) ),
			default => array(),
		};
	}

	/**
	 * Builds one bundle and checks it.
	 *
	 * @param string       $root     Absolute path of the project.
	 * @param array<mixed> $manifest The manifest.
	 * @param array<mixed> $bundle   One of its `bundles`.
	 * @param string       $version  Version from the CHANGELOG.
	 * @param int          $i        Its index in `bundles`.
	 * @return array{string, string, list<Diagnostic>} Its `output`, the bundle and its problems.
	 * @throws \RuntimeException If it has no problems and still breaks a
	 *                           postcondition: only a bundle without problems
	 *                           gets written.
	 */
	private static function bundle( string $root, array $manifest, array $bundle, string $version, int $i ): array {
		$header                       = Field::object( $bundle, 'header' );
		$text                         = Assembler::header(
			Field::text( $header, 'name' ),
			Field::text( $header, 'description' ),
			Field::text( $header, 'scope' ),
			Field::number( $header, 'priority' ),
			Field::text( $manifest, 'namespace' ),
			$version
		);
		$output                       = Field::text( $bundle, 'output' );
		$space                        = Field::text( $manifest, 'namespace' );
		[ $code, $problems, $prefix ] = 'src' === Field::text( $bundle, 'type' )
			? self::src( $root, $manifest, $bundle, $text )
			: self::html( $root, $bundle, $text, $space, $i );
		$problems                     = array_merge( self::development( $bundle, $i, $space ), $problems );
		return array( $output, array() === $problems ? Postconditions::enforce( $output, $code, $text, $prefix, $space ) : $code, $problems );
	}

	/**
	 * Builds an `html` bundle, if its page and its images are in the project.
	 *
	 * @param string       $root   Absolute path of the project.
	 * @param array<mixed> $bundle The bundle.
	 * @param string       $header Its header.
	 * @param string       $space  `namespace` of the manifest.
	 * @param int          $i      Its index in `bundles`.
	 * @return array{string, list<Diagnostic>, null} The bundle, its problems and no guard prefix.
	 */
	private static function html( string $root, array $bundle, string $header, string $space, int $i ): array {
		$paths = array( Field::text( $bundle, 'html' ), Field::text( $bundle, 'images' ) );
		return array() === array_filter( $paths, static fn ( string $path ): bool => '' === Files::confined( $root, $path ) )
			? array( ...HtmlBundle::build( $root, $header, $paths[0], $paths[1], Field::text( $bundle, 'function' ), $space ), null )
			: array( '', array( new Diagnostic( 'snippet-app.json', Diagnostic::pointer( '', 'bundles', $i ), 'nombra un fichero que sale del proyecto' ) ), null );
	}

	/**
	 * Builds a `src` bundle.
	 *
	 * @param string       $root     Absolute path of the project.
	 * @param array<mixed> $manifest The manifest.
	 * @param array<mixed> $bundle   The bundle.
	 * @param string       $header   Its header.
	 * @return array{string, list<Diagnostic>, string} The bundle, its problems and the prefix of its guard.
	 */
	private static function src( string $root, array $manifest, array $bundle, string $header ): array {
		$source               = rtrim( Field::text( $manifest, 'source' ), '/' );
		$namespace            = Field::text( $manifest, 'namespace' );
		$prefix               = Field::text( $manifest, 'prefix' );
		[ $order, $problems ] = LoadOrder::read( $root, $source, Field::texts( $bundle, 'ignore', array( 'bootstrap.php', 'load-order.php' ) ) );
		$paths                = array_map( static fn ( string $unit ): string => $source . '/' . $unit, $order );
		$contents             = array_combine( $paths, array_map( static fn ( string $path ): string => Files::read( $root . '/' . $path ), $paths ) );
		$units                = array_map( static fn ( string $path, string $content ): array => UnitReader::read( $path, $content, $namespace ), $paths, $contents );
		$codes                = array_column( $units, 0 );
		// A unit that does not parse has no code, and its problem is enough.
		$parsed              = array_intersect_key( $contents, array_filter( array_combine( $paths, $codes ), static fn ( string $code ): bool => '' !== $code ) );
		[ $setter, $assets ] = self::setter( $root, Field::optional( $bundle, 'assets' ) );
		return array(
			// The kit's names move before the guards, which then carry them (R-4.2.7).
			Assembler::src(
				$header,
				$prefix,
				array_map( static fn ( string $code ): string => DeclarationGuard::guard( NamespaceRewriter::rewrite( $code, $namespace ) ), $codes ),
				NamespaceRewriter::callable( $setter, $namespace ),
				$assets,
				NamespaceRewriter::callable( Field::text( $bundle, 'boot' ), $namespace )
			),
			array_merge( $problems, self::namespaced( $source, $codes, array_merge( $problems, ...array_column( $units, 1 ) ) ), ShortNames::repeated( $parsed ), ClassOrder::late( $parsed ), self::asset_problems( $assets, $namespace ), ...array_column( $units, 1 ) ),
			$prefix,
		);
	}

	/**
	 * The problems of a second `src` bundle: both would carry the same units
	 * behind the same guard, and the one that loads later would do nothing.
	 *
	 * @param array<mixed> $types    `type` of each bundle.
	 * @param string       $constant The guard, `<PREFIX>_BUNDLE_LOADED`.
	 * @return list<Diagnostic> One for each `src` bundle after the first.
	 */
	private static function sources( array $types, string $constant ): array {
		$sources = array_keys( $types, 'src', true );
		return array_map(
			static fn ( int $i ): Diagnostic => new Diagnostic( 'snippet-app.json', Diagnostic::pointer( '', 'bundles', $i, 'type' ), 'es otro bundle `src`, con las mismas unidades y la misma guarda, `' . $constant . '`, que ' . Diagnostic::pointer( '', 'bundles', $sources[0] ) . ', y el que cargue después no haría nada; deje uno' ),
			array_slice( $sources, 1 )
		);
	}

	/**
	 * The problem of a bundle whose manifest entry names the kit's
	 * development code, which would end up in the bundle (R-2.3.2).
	 *
	 * @param array<mixed> $bundle The bundle.
	 * @param int          $i      Its index in `bundles`.
	 * @param string       $space  `namespace` of the manifest.
	 * @return list<Diagnostic> The problem, if it has it.
	 */
	private static function development( array $bundle, int $i, string $space ): array {
		return array() !== preg_grep( Postconditions::development( $space ), iterator_to_array( new \RecursiveIteratorIterator( new \RecursiveArrayIterator( $bundle ) ), false ) )
			? array( new Diagnostic( 'snippet-app.json', Diagnostic::pointer( '', 'bundles', $i ), Postconditions::NAMES ) )
			: array();
	}

	/**
	 * The problems of the assets: a carriage return, which the bundle would
	 * carry (R-2.4.3), a name of the kit's development code (R-2.3.2), and
	 * an asset that is only a name of the kit (R-5.7).
	 *
	 * @param array<string, string> $assets Contents of each asset by its path under `assets/`.
	 * @param string                $space  `namespace` of the manifest.
	 * @return list<Diagnostic> The problems.
	 */
	private static function asset_problems( array $assets, string $space ): array {
		return array_merge(
			array(),
			...array_map(
				static fn ( string $path, string $content ): array => array_merge(
					array_map( static fn ( int $line ): Diagnostic => new Diagnostic( 'assets/' . $path, $line, Files::LINE_ENDS ), Files::line_ends( $content ) ),
					Postconditions::lines( 'assets/' . $path, $content, $space ),
					Postconditions::literal( 'assets/' . $path, 1, $content ),
					// The name goes into the bundle too, as a key of the assets.
					Postconditions::lines( 'assets/' . $path, $path, $space )
				),
				array_keys( $assets ),
				$assets
			)
		);
	}

	/**
	 * The problems, sorted and each once: two `src` bundles read the same units.
	 *
	 * @param list<Diagnostic> $problems The problems of every bundle.
	 * @return list<Diagnostic> The same, without repeats.
	 */
	private static function unique( array $problems ): array {
		return Diagnostic::sort( array_combine( array_map( static fn ( Diagnostic $problem ): string => $problem->format(), $problems ), $problems ) );
	}

	/**
	 * The version of the bundles and its problem (R-4.2.2).
	 *
	 * @param string $root      Absolute path of the project.
	 * @param string $changelog `changelog` of the manifest.
	 * @return array{string, list<Diagnostic>} The version, or nothing with a problem.
	 */
	private static function version( string $root, string $changelog ): array {
		$path = Files::confined( $root, $changelog );
		return match ( true ) {
			'' === $path => array( '', array( new Diagnostic( $changelog, 1, 'sale del proyecto, o no es una ruta relativa' ) ) ),
			is_file( $path ) => ChangelogVersion::read( $changelog, Files::read( $path ) ),
			default => array( '', array( new Diagnostic( $changelog, 1, 'no existe, y el bundle no tendría versión' ) ) ),
		};
	}

	/**
	 * The problem of a bundle whose units declare no namespace.
	 *
	 * @param string           $source `source` of the manifest.
	 * @param list<string>     $codes  Code of each unit.
	 * @param list<Diagnostic> $order  Problems of the load order and the units, which leave code out.
	 * @return list<Diagnostic> The problem, if they declare none: the guard
	 *                          of the bundle goes after the first one.
	 */
	private static function namespaced( string $source, array $codes, array $order ): array {
		return match ( true ) {
			array() !== $order, array() !== Tokens::indices( Tokens::parse( '<?php ' . implode( "\n", $codes ) ), T_NAMESPACE ) => array(),
			default => array( new Diagnostic( $source . '/load-order.php', 1, 'ninguna unidad declara un namespace, y el bundle no tendría dónde poner su guarda' ) ),
		};
	}

	/**
	 * The setter and the assets of a bundle.
	 *
	 * @param string            $root   Absolute path of the project.
	 * @param array<mixed>|null $assets `assets` of the bundle.
	 * @return array{string, array<string, string>} The setter and the assets,
	 *                                              or nothing without `assets`.
	 */
	private static function setter( string $root, ?array $assets ): array {
		return null === $assets ? array( '', array() ) : array( Field::text( $assets, 'setter' ), self::assets( $root, Field::texts( $assets, 'dirs', array( 'css', 'js' ) ) ) );
	}

	/**
	 * The assets of a bundle: `assets/<dir>/*.<dir>` for each directory (R-4.2.6).
	 *
	 * A directory that does not exist counts as empty (D-05). Hidden files
	 * are left out, as `glob()` leaves them out in the apps' packers.
	 *
	 * @param string       $root Absolute path of the project.
	 * @param list<string> $dirs `assets.dirs`.
	 * @return array<string, string> Contents of each asset by its path under `assets/`, sorted by bytes.
	 */
	private static function assets( string $root, array $dirs ): array {
		$paths = array_merge( ...array_map( static fn ( string $dir ): array => self::listing( $root . '/assets', $dir ), $dirs ) );
		usort( $paths, strcmp( ... ) );
		return array_combine( $paths, array_map( static fn ( string $path ): string => Files::read( $root . '/assets/' . $path ), $paths ) );
	}

	/**
	 * The files `<dir>/*.<dir>` under a directory.
	 *
	 * @param string $assets Absolute path of `assets/`.
	 * @param string $dir    One of `assets.dirs`.
	 * @return array<int, string> Their paths under `assets/`.
	 */
	private static function listing( string $assets, string $dir ): array {
		return array_map(
			static fn ( string $name ): string => $dir . '/' . $name,
			array_filter( Files::names( $assets . '/' . $dir ), static fn ( string $name ): bool => str_ends_with( $name, '.' . $dir ) )
		);
	}
}
