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
 * Builds the requested bundles of a manifest in memory (§4).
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
	 * @param list<string> $only     Exact outputs to build, or none for all (R-4.5.5).
	 * @return array{array<string, string>, list<Diagnostic>} Each bundle by its
	 *                                                        `output`, and the
	 *                                                        problems, sorted.
	 * @throws \RuntimeException If a bundle breaks a postcondition (R-4.5.4).
	 */
	public static function pack( string $root, array $manifest, array $only = array() ): array {
		$changelog              = Field::text( $manifest, 'changelog' );
		[ $version, $problems ] = self::version( $root, $changelog );
		$objects                = Field::objects( $manifest, 'bundles' );
		$outputs                = array_map( static fn ( array $bundle ): string => Field::text( $bundle, 'output' ), $objects );
		$codes                  = array();
		foreach ( array_diff( $only, $outputs ) as $unknown ) {
			$problems[] = new Diagnostic( 'snippet-app.json', '/bundles', 'no hay un bundle con salida «' . $unknown . '»' );
		}
		foreach ( $outputs as $i => $output ) {
			if ( array() !== $only && ! in_array( $output, $only, true ) ) {
				$problems = array_merge( $problems, self::development( $objects[ $i ], $i, Field::text( $manifest, 'namespace' ) ), BundleInputs::unselected( $root, $manifest, $objects[ $i ], $i ) );
				continue;
			}
			[ $codes[ $output ], $found ] = self::bundle( $root, $manifest, $objects[ $i ], $version, $i );
			$problems                     = array_merge( $problems, $found );
		}
		$guards = self::sources( array_column( $objects, 'type' ), strtoupper( Field::text( $manifest, 'prefix' ) ) . '_BUNDLE_LOADED' );
		$paths  = self::outputs( $root, $outputs, BundleInputs::protected_paths( $manifest, $objects ) );
		return array( $codes, self::unique( array_merge( $problems, $guards, $paths ) ) );
	}

	/**
	 * One problem for each output that is not a path of the project, that
	 * would overwrite a declared input, that an earlier bundle already has
	 * once the file system resolves it, or that is inside another output:
	 * only one of the two would come back, and be written.
	 *
	 * @param string                                    $root    Absolute path of the project.
	 * @param list<string>                              $outputs `output` of each bundle, in order.
	 * @param array{list<string>, list<string>, string} $inputs  The directories and files the manifest declares.
	 * @return list<Diagnostic> The problems.
	 */
	private static function outputs( string $root, array $outputs, array $inputs ): array {
		$problems = array();
		$firsts   = array();
		// What the manifest declares does not change from one output to the
		// next, so it is confined once.
		$base     = Files::confined( $root, '.' );
		$dirs     = array_map( static fn ( string $dir ): string => self::protected_dir( $root, $dir, $base ), $inputs[0] );
		$files    = array_map( static fn ( string $file ): string => Files::confined( $root, $file ), $inputs[1] );
		$declared = array_merge( $dirs, $files, array( Files::confined( $root, $inputs[2] ) ) );
		$count    = count( $outputs );
		for ( $i = 0; $i < $count; $i++ ) {
			$output   = $outputs[ $i ];
			$path     = Files::confined( $root, $output );
			$pointer  = Diagnostic::pointer( '', 'bundles', $i, 'output' );
			$problems = array_merge( $problems, self::output( $path, $output, $pointer, $dirs, $files, $declared ) );
			if ( '' !== $path && '' !== Files::normal( $output ) ) {
				if ( isset( $firsts[ $path ] ) ) {
					$problems[] = new Diagnostic( 'snippet-app.json', $pointer, 'repite la salida de ' . Diagnostic::pointer( '', 'bundles', $firsts[ $path ], 'output' ) . ', y un bundle taparía al otro' );
				}
				$parents = array_values( array_filter( array_keys( $firsts ), static fn ( string $other ): bool => str_starts_with( $path, $other . '/' ) ) );
				if ( array() !== $parents ) {
					$problems[] = new Diagnostic( 'snippet-app.json', $pointer, 'está dentro de la salida de ' . Diagnostic::pointer( '', 'bundles', $firsts[ $parents[0] ], 'output' ) . ', y no son dos ficheros' );
				}
				$children = array_values( array_filter( array_keys( $firsts ), static fn ( string $other ): bool => str_starts_with( $other, $path . '/' ) ) );
				if ( array() !== $children ) {
					$problems[] = new Diagnostic( 'snippet-app.json', $pointer, 'contiene la salida de ' . Diagnostic::pointer( '', 'bundles', $firsts[ $children[0] ], 'output' ) . ', y no son dos ficheros' );
				}
				$firsts[ $path ] = $firsts[ $path ] ?? $i;
			}
		}
		return $problems;
	}

	/**
	 * A directory that outputs must stay out of, confined, or nothing if it is
	 * the project itself.
	 *
	 * @param string $root Absolute path of the project.
	 * @param string $dir  The directory, relative.
	 * @param string $base The project, confined.
	 * @return string The directory, or nothing.
	 */
	private static function protected_dir( string $root, string $dir, string $base ): string {
		$path = Files::confined( $root, $dir );
		return $base === $path ? '' : $path;
	}

	/**
	 * Whether a path is a directory or is inside it.
	 *
	 * @param string $path A confined path.
	 * @param string $dir  A confined directory, or nothing.
	 * @return bool Whether it is.
	 */
	private static function under( string $path, string $dir ): bool {
		return '' !== $dir && ( $path === $dir || str_starts_with( $path, $dir . '/' ) );
	}

	/**
	 * The problems of one output path.
	 *
	 * @param string       $path    Its confined path.
	 * @param string       $output  The path as the manifest writes it.
	 * @param string       $pointer Where it is in the manifest.
	 * @param list<string> $dirs    The confined directories the manifest declares, source first.
	 * @param list<string> $files   The confined files it declares.
	 * @param list<string> $declared All inputs, including the directory for snippets.
	 * @return list<Diagnostic> Its problems.
	 */
	private static function output( string $path, string $output, string $pointer, array $dirs, array $files, array $declared ): array {
		return match ( true ) {
			'' === $path => array( new Diagnostic( 'snippet-app.json', $pointer, 'sale del proyecto, o no es una ruta relativa' ) ),
			'' === Files::normal( $output ) => array( new Diagnostic( 'snippet-app.json', $pointer, 'no es un fichero, sino el directorio del proyecto' ) ),
			self::under( $path, $dirs[0] ) => array( new Diagnostic( 'snippet-app.json', $pointer, 'está dentro de source, y sobrescribiría una fuente' ) ),
			array() !== array_filter( $dirs, static fn ( string $dir ): bool => self::under( $path, $dir ) ) => array( new Diagnostic( 'snippet-app.json', $pointer, 'está dentro de un directorio del proyecto que no es el de los bundles' ) ),
			in_array( $path, $files, true ) => array( new Diagnostic( 'snippet-app.json', $pointer, 'sobrescribe un fichero del proyecto que no es un bundle' ) ),
			array() !== array_filter( $files, static fn ( string $file ): bool => self::under( $path, $file ) ) => array( new Diagnostic( 'snippet-app.json', $pointer, 'usa como directorio un fichero de entrada del proyecto' ) ),
			array() !== array_filter( $declared, static fn ( string $input ): bool => self::under( $input, $path ) ) => array( new Diagnostic( 'snippet-app.json', $pointer, 'ocupa un directorio que necesita el proyecto' ) ),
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
	 * @return array{string, list<Diagnostic>} The bundle and its problems.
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
		return array(
			array() === $problems ? Postconditions::enforce( $output, $code, $text, $prefix, $space ) : $code,
			$problems,
		);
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
		$codes                = array();
		$unit_problems        = array();
		$parsed               = array();
		foreach ( $units as $i => $unit ) {
			[ $code, $problems_of_unit ] = $unit;
			$codes[]                     = $code;
			$unit_problems               = array_merge( $unit_problems, $problems_of_unit );
			// A unit that does not parse has no code, and its problem is enough.
			if ( '' !== $code ) {
				$parsed[ $paths[ $i ] ] = $contents[ $paths[ $i ] ];
			}
		}
		[ $setter, $assets, $asset_problems ] = self::setter( $root, Field::optional( $bundle, 'assets' ) );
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
			array_merge( $problems, self::namespaced( $source, $codes, array_merge( $problems, $unit_problems ) ), ShortNames::repeated( $parsed ), ClassOrder::late( $parsed ), $asset_problems, self::asset_problems( $assets, $namespace ), $unit_problems ),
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
	 * @return array{string, array<string, string>, list<Diagnostic>} The setter, the assets and their problems.
	 */
	private static function setter( string $root, ?array $assets ): array {
		if ( null === $assets ) {
			return array( '', array(), array() );
		}
		[ $files, $problems ] = self::assets( $root, Field::texts( $assets, 'dirs', array( 'css', 'js' ) ) );
		return array( Field::text( $assets, 'setter' ), $files, $problems );
	}

	/**
	 * The assets of a bundle: `assets/<dir>/*.<dir>` for each directory (R-4.2.6).
	 *
	 * A directory that does not exist counts as empty (D-05). Hidden files
	 * are left out, as `glob()` leaves them out in the apps' packers. A
	 * directory or a file that leaves the project, or a file that cannot be
	 * read, is a problem and not an empty asset.
	 *
	 * @param string       $root Absolute path of the project.
	 * @param list<string> $dirs `assets.dirs`.
	 * @return array{array<string, string>, list<Diagnostic>} Contents of each asset by its path under `assets/`, sorted by bytes, and the problems.
	 */
	private static function assets( string $root, array $dirs ): array {
		$assets   = array();
		$problems = array();
		foreach ( $dirs as $dir ) {
			[ $files, $listed ] = self::listing( $root, $dir );
			$assets             = array_merge( $assets, $files );
			$problems           = array_merge( $problems, $listed );
		}
		ksort( $assets, SORT_STRING );
		return array( $assets, $problems );
	}

	/**
	 * The files `<dir>/*.<dir>` under a directory, with their contents or the
	 * problem.
	 *
	 * @param string $root Absolute path of the project.
	 * @param string $dir  One of `assets.dirs`.
	 * @return array{array<string, string>, list<Diagnostic>} Their contents by their path under `assets/`, and the problems.
	 */
	private static function listing( string $root, string $dir ): array {
		$relative = 'assets/' . $dir;
		if ( ! Files::inside( $relative ) ) {
			// The schema only allows a plain name here; anything else is no directory.
			return array( array(), array() );
		}
		$base = Files::confined( $root, $relative );
		if ( '' === $base ) {
			return array( array(), array( new Diagnostic( $relative, 1, 'sale del proyecto con un enlace' ) ) );
		}
		$files    = array();
		$problems = array();
		foreach ( Files::names( $base ) as $name ) {
			if ( ! str_ends_with( $name, '.' . $dir ) ) {
				continue;
			}
			$path = $base . '/' . $name;
			// Only a link can leave: a regular file of a confined directory is in it.
			$safe = is_link( $path ) ? Files::confined( $base, $name ) : $path;
			$text = Files::contents( $safe );
			if ( false === $text ) {
				$problems[] = new Diagnostic( 'assets/' . $dir . '/' . $name, 1, '' === $safe ? 'sale de assets/' . $dir . ' con un enlace' : 'no se puede leer' );
				continue;
			}
			$files[ $dir . '/' . $name ] = $text;
		}
		return array( $files, $problems );
	}
}
