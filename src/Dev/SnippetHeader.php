<?php
/**
 * The header of a snippet file.
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Dev;

/**
 * Reads `Snippet Name:`, `Description:`, `Scope:` and `Priority:` as the
 * apps' sync does today (R-6.2), quirks included: a label is found at the
 * start of any line, in any case, and an empty one takes the next line.
 */
final class SnippetHeader {

	/**
	 * The label of each field.
	 */
	private const LABELS = array(
		'name'     => 'Snippet Name',
		'desc'     => 'Description',
		'scope'    => 'Scope',
		'priority' => 'Priority',
	);

	/**
	 * The header of a snippet.
	 *
	 * @param string $code Contents of the snippet file.
	 * @return array{name: string, desc: string, scope: string, priority: int} Its fields: an empty
	 *                                                                         name if it has none,
	 *                                                                         `global` and 10 by default.
	 */
	public static function parse( string $code ): array {
		$found = array_map( static fn ( string $label ): ?string => self::field( $code, $label ), self::LABELS );
		$scope = $found['scope'] ?? '';
		return array(
			'name'     => $found['name'] ?? '',
			'desc'     => $found['desc'] ?? '',
			'scope'    => '' === $scope ? 'global' : $scope,
			'priority' => (int) ( $found['priority'] ?? 10 ),
		);
	}

	/**
	 * The value of one label, from its first line.
	 *
	 * @param string $code  Contents of the snippet file.
	 * @param string $label The label, which has nothing special in a regular expression.
	 * @return string|null Its value, trimmed, or null without it.
	 */
	private static function field( string $code, string $label ): ?string {
		return 1 === preg_match( '/^[ \t\/*#@]*' . $label . ':\s*(.+)$/mi', $code, $matches ) ? trim( $matches[1] ) : null;
	}
}
