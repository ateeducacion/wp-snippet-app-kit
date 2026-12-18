<?php
/**
 * What the sync asks of Code Snippets and WordPress.
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Dev;

/**
 * The calls to Code Snippets and WordPress. One adapter makes them, and the
 * decisions of the sync are tested against a double of it (R-6.11).
 *
 * @phpstan-type Stored array{id: int, name: string, code: string, desc: string, scope: string, priority: int, tags: list<string>, active: bool, locked: bool}
 * @phpstan-type Fields array{name: string, desc: string, code: string, tags: list<string>, scope: string, priority: int}
 */
interface Plugin {

	/**
	 * Every snippet of the table.
	 *
	 * @return list<Stored> The snippets.
	 */
	public function snippets(): array;

	/**
	 * Saves a snippet: a new one, or a clone of a stored one with only the
	 * fields that the repository manages changed, so that the rest keep
	 * their values (R-6.4, R-6.5).
	 *
	 * @param Fields   $fields The managed fields.
	 * @param int|null $id     The stored snippet, or null for a new one.
	 * @return int Its id, or 0 if it was not saved.
	 */
	public function save( array $fields, ?int $id ): int;

	/**
	 * Whether a snippet is active, read again from the table and not from
	 * what save_snippet() returned (R-6.4).
	 *
	 * @param int $id The snippet.
	 * @return bool Whether it is.
	 */
	public function active( int $id ): bool;

	/**
	 * Activates a snippet through Code Snippets.
	 *
	 * @param int $id The snippet.
	 * @return string Nothing if it did, or why not.
	 */
	public function activate( int $id ): string;

	/**
	 * Activates a snippet in the table, past the validator of Code Snippets
	 * (R-6.6).
	 *
	 * @param int $id The snippet.
	 * @return bool Whether it did.
	 */
	public function force( int $id ): bool;

	/**
	 * Whether an activation error is the validator's rejection, and not a
	 * failure of the database or of the code at run time (R-6.6).
	 *
	 * @param string $error What activate() returned.
	 * @return bool Whether it is.
	 */
	public function rejected( string $error ): bool;

	/**
	 * Whether WordPress has a post type, taxonomy or shortcode registered.
	 *
	 * @param string $kind `post_types`, `taxonomies` or `shortcodes`, as in `check`.
	 * @param string $name Its name.
	 * @return bool Whether it has.
	 */
	public function registered( string $kind, string $name ): bool;

	/**
	 * What Code Snippets says when it saves again each snippet whose name
	 * starts with a prefix (R-6.9).
	 *
	 * @param string $prefix The start of the name.
	 * @return list<array{string, string}> Each snippet's name and nothing, or
	 *                                     the problem; two snippets can share
	 *                                     a name.
	 */
	public function verdicts( string $prefix ): array;
}
