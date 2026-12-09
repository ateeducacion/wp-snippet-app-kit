<?php
/**
 * Putting a bundle together.
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Build;

/**
 * Writes the header, the units, the guards, the assets and the footer (R-4.2).
 *
 * The bytes are those of the bundles the apps version today, with the
 * decisions of ADR-0004, so the golden tests can compare them (R-4.7.1).
 */
final class Assembler {

	/**
	 * What goes after the first `namespace` of a `src` bundle (R-4.2.4).
	 *
	 * The blank lines stand where the apps' bundles have the 4 + 3 lines of
	 * comment that explain the guard, which comment stripping leaves empty
	 * (D-04): with them, the lines of the bundle are where they were.
	 */
	private const GUARD = "\n\n\n\n\n\ndefined( 'ABSPATH' ) || exit;\n\n\n\n\nif ( \\defined( '%1\$s_BUNDLE_LOADED' ) ) {\n\treturn;\n}\n\\define( '%1\$s_BUNDLE_LOADED', true );";

	/**
	 * The header of a bundle (R-4.2.1).
	 *
	 * @param string    $name        `header.name`.
	 * @param string    $description `header.description`.
	 * @param string    $scope       `header.scope`.
	 * @param int|float $priority    `header.priority`; `15.0` prints as `15`.
	 * @param string    $package     `namespace` of the manifest.
	 * @param string    $version     Version from the CHANGELOG (R-4.2.2).
	 * @return string The header, up to `// phpcs:disable` and its newline.
	 */
	public static function header( string $name, string $description, string $scope, int|float $priority, string $package, string $version ): string {
		return "<?php\n/**\n * Snippet Name: " . $name . "\n * Description: " . $description . "\n * Scope: " . $scope . "\n * Priority: " . $priority
			. "\n *\n * @package " . $package . "\n * @version " . $version . "\n */\n\n// phpcs:disable\n";
	}

	/**
	 * A `src` bundle.
	 *
	 * @param string                $header Its header.
	 * @param string                $prefix `prefix` of the manifest.
	 * @param list<string>          $units  Code of each unit, guarded, in load order.
	 * @param string                $setter `assets.setter`, or empty without assets.
	 * @param array<string, string> $assets Contents of each asset by its path under `assets/`, sorted.
	 * @param string                $boot   `boot` of the bundle.
	 * @return string The bundle.
	 */
	public static function src( string $header, string $prefix, array $units, string $setter, array $assets, string $boot ): string {
		// The apps' packers write a `// ---- <path> ----` line before each unit
		// and before the assets (C-06); once comments go, two newlines are left.
		$body  = implode( '', array_map( static fn ( string $code ): string => "\n\n" . $code . "\n", $units ) );
		$body  = self::guard( $body, strtoupper( $prefix ) )
			. ( array() === $assets ? '' : "\n\n\\" . $setter . '( ' . var_export( $assets, true ) . " );\n" ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- It writes the assets as a PHP literal.
		$class = explode( '::', $boot )[0];
		return $header . CommentStripper::strip( $body ) . "\nif ( \\class_exists( \\" . $class . "::class ) ) {\n\t\\" . $boot . "();\n}\n\n// phpcs:enable\n";
	}

	/**
	 * Puts `ABSPATH` and the bundle's own guard after its first `namespace`.
	 *
	 * @param string $body   The units, joined.
	 * @param string $prefix Prefix of the guard's constant, in capitals.
	 * @return string The body with the guard, or as it was if it declares no
	 *                namespace, which the postconditions then report.
	 */
	private static function guard( string $body, string $prefix ): string {
		$tokens     = Tokens::parse( '<?php ' . $body );
		$namespaces = Tokens::indices( $tokens, T_NAMESPACE );
		return array() === $namespaces ? $body : self::insert( $tokens, Tokens::find( $tokens, $namespaces[0], array( ...Scopes::END, '{' ) ), $prefix );
	}

	/**
	 * Puts the guard of the bundle after the `;` or `{` of its first namespace.
	 *
	 * @param list<\PhpToken> $tokens Tokens of the body, with `<?php ` first.
	 * @param int             $end    Index of that `;` or `{`.
	 * @param string          $prefix `prefix` of the manifest, in capitals.
	 * @return string The body with its guard.
	 */
	private static function insert( array $tokens, int $end, string $prefix ): string {
		return Tokens::text( array_slice( $tokens, 1, $end ) ) . sprintf( self::GUARD, $prefix ) . Tokens::text( array_slice( $tokens, $end + 1 ) );
	}
}
