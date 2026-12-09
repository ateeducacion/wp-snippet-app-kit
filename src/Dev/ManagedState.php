<?php
/**
 * What the repository manages of a snippet, and its fingerprint.
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Dev;

/**
 * The managed state of a snippet and its SHA-256 fingerprint, computed as
 * the apps' sync computes them today (R-6.3, ADR-0035 of `wp-eventos`), so
 * that the first sync after migrating changes nothing that did not change.
 */
final class ManagedState {

	/**
	 * The state that the file and the stored snippet are compared by: a
	 * difference that means nothing (a `<?php`, a final line, tags in
	 * another order) is no difference.
	 *
	 * @param string            $code     Its code, with or without PHP tags.
	 * @param string            $desc     Its description.
	 * @param string            $scope    Its scope.
	 * @param int               $priority Its priority.
	 * @param array<int|string> $tags     Its tags, in any order.
	 * @return array{code: string, desc: string, scope: string, priority: int, tags: list<string>} The state.
	 */
	public static function of( string $code, string $desc, string $scope, int $priority, array $tags ): array {
		$tags = array_unique( array_map( 'strval', $tags ) );
		sort( $tags, SORT_STRING );
		return array(
			'code'     => self::code( $code ),
			'desc'     => $desc,
			'scope'    => $scope,
			'priority' => $priority,
			'tags'     => $tags,
		);
	}

	/**
	 * The code as Code Snippets stores it: without the opening `<?php`, a
	 * final `?>` or the blanks around it, and with one final line.
	 *
	 * @param string $code Contents of the snippet file.
	 * @return string Its code.
	 */
	public static function code( string $code ): string {
		return trim( (string) preg_replace( '/\?>\s*$/', '', (string) preg_replace( '/^\s*<\?php\s*/', '', $code ) ) ) . "\n";
	}

	/**
	 * The fingerprint of a state: SHA-256 of its JSON, with the flags of
	 * `wp_json_encode()` in the apps. Nothing stores it: the fingerprints of
	 * the file and of the snippet are compared. Text that is not UTF-8 can
	 * only come from the table, because such a file is an error, and
	 * `wp_json_encode()` would convert it from the encoding it guesses; it is
	 * enough that two equal states give one fingerprint and two different
	 * ones two, so it is the SHA-256 of the state as it is (ADR-0007).
	 *
	 * @param array{code: string, desc: string, scope: string, priority: int, tags: list<string>} $state As of() gives it.
	 * @return string Its hexadecimal SHA-256.
	 */
	public static function fingerprint( array $state ): string {
		try {
			return hash( 'sha256', json_encode( $state, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- For UTF-8, the JSON of wp_json_encode(), without WordPress.
		} catch ( \JsonException ) {
			return hash( 'sha256', serialize( $state ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Strings and integers only, byte for byte, and never unserialized.
		}
	}
}
