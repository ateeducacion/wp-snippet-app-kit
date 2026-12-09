<?php
/**
 * The calls of the sync to Code Snippets and WordPress.
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Dev;

/**
 * The only class of src/ that calls WordPress and Code Snippets (R-6.11). It
 * makes the calls that Sync and Check decide, and decides nothing itself.
 * It works with Code Snippets 3.9.6 and 4.2.0 (R-6.7).
 *
 * @phpstan-import-type Stored from Plugin
 * @phpstan-import-type Fields from Plugin
 */
final class CodeSnippets implements Plugin {

	/**
	 * Every snippet of the table.
	 *
	 * @return list<Stored> The snippets.
	 */
	public function snippets(): array {
		return array_map( static fn ( \Code_Snippets\Snippet|\Code_Snippets\Model\Snippet $snippet ): array => self::stored( $snippet ), \Code_Snippets\get_snippets() );
	}

	/**
	 * Saves a snippet. A stored one is cloned before its managed fields
	 * change: the plugin hands out the instance it caches, and a new object
	 * would bring the defaults of every field that the repository does not
	 * manage (R-6.4, R-6.5).
	 *
	 * @param Fields   $fields The managed fields.
	 * @param int|null $id     The stored snippet, or null for a new one.
	 * @return int Its id, or 0 if it was not saved.
	 */
	public function save( array $fields, ?int $id ): int {
		$snippet = null === $id ? self::model( $fields ) : clone \Code_Snippets\get_snippet( $id );
		$snippet->set_fields( $fields );
		return (int) \Code_Snippets\save_snippet( $snippet )?->id;
	}

	/**
	 * Whether a snippet is active, read again from the table: save_snippet()
	 * has emptied the cache.
	 *
	 * @param int $id The snippet.
	 * @return bool Whether it is.
	 */
	public function active( int $id ): bool {
		return (bool) \Code_Snippets\get_snippet( $id )->active;
	}

	/**
	 * Activates a snippet through Code Snippets.
	 *
	 * @param int $id The snippet.
	 * @return string Nothing if it did, or why not.
	 */
	public function activate( int $id ): string {
		$result = \Code_Snippets\activate_snippet( $id );
		return is_string( $result ) ? $result : '';
	}

	/**
	 * Activates a snippet in the table, past the validator (R-6.6). The table
	 * is named as the plugin has always named it, because its accessors
	 * change between versions.
	 *
	 * @param int $id The snippet.
	 * @return bool Whether it did.
	 */
	public function force( int $id ): bool {
		/**
		 * WordPress's database object.
		 *
		 * @var \wpdb $wpdb
		 */
		global $wpdb;
		$table = $wpdb->prefix . 'snippets';
		$done  = $wpdb->update( $table, array( 'active' => 1 ), array( 'id' => $id ), array( '%d' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table has no API that skips its validator; the next line empties its cache.
		\Code_Snippets\clean_snippets_cache( $table );
		return false !== $done;
	}

	/**
	 * Whether WordPress has a post type or a taxonomy registered.
	 *
	 * @param string $kind `post_types` or `taxonomies`.
	 * @param string $name Its name.
	 * @return bool Whether it has.
	 */
	public function registered( string $kind, string $name ): bool {
		return 'post_types' === $kind ? \post_type_exists( $name ) : \taxonomy_exists( $name );
	}

	/**
	 * What Code Snippets says when it saves again each snippet whose name
	 * starts with a prefix: test_snippet_code() leaves it in `code_error`.
	 *
	 * @param string $prefix The start of the name.
	 * @return list<array{string, string}> Each snippet's name and nothing, or the problem.
	 */
	public function verdicts( string $prefix ): array {
		$snippets = array_filter( \Code_Snippets\get_snippets(), static fn ( \Code_Snippets\Snippet|\Code_Snippets\Model\Snippet $snippet ): bool => str_starts_with( (string) $snippet->name, $prefix ) );
		return array_values( array_map( static fn ( \Code_Snippets\Snippet|\Code_Snippets\Model\Snippet $snippet ): array => array( (string) $snippet->name, self::verdict( $snippet ) ), $snippets ) );
	}

	/**
	 * A snippet as the sync reads it. Code Snippets 3.9.6 has no lock.
	 *
	 * @param \Code_Snippets\Snippet|\Code_Snippets\Model\Snippet $snippet The plugin's snippet.
	 * @return Stored The snippet.
	 */
	private static function stored( \Code_Snippets\Snippet|\Code_Snippets\Model\Snippet $snippet ): array {
		return array(
			'id'       => (int) $snippet->id,
			'name'     => (string) $snippet->name,
			'code'     => (string) $snippet->code,
			'desc'     => (string) $snippet->desc,
			'scope'    => (string) $snippet->scope,
			'priority' => (int) $snippet->priority,
			'tags'     => array_values( $snippet->tags ),
			'active'   => (bool) $snippet->active,
			'locked'   => isset( $snippet->locked ) && (bool) $snippet->locked,
		);
	}

	/**
	 * A new snippet of the model class: Code_Snippets\Model\Snippet since
	 * 3.10, Code_Snippets\Snippet before (R-6.7).
	 *
	 * @param Fields $fields The managed fields.
	 * @return \Code_Snippets\Snippet|\Code_Snippets\Model\Snippet The snippet.
	 */
	private static function model( array $fields ): \Code_Snippets\Snippet|\Code_Snippets\Model\Snippet {
		return class_exists( \Code_Snippets\Model\Snippet::class ) ? new \Code_Snippets\Model\Snippet( $fields ) : new \Code_Snippets\Snippet( $fields );
	}

	/**
	 * What test_snippet_code() says of a snippet, as wp-eventos prints it.
	 *
	 * @param \Code_Snippets\Snippet|\Code_Snippets\Model\Snippet $snippet The plugin's snippet.
	 * @return string Nothing, or the problem.
	 */
	private static function verdict( \Code_Snippets\Snippet|\Code_Snippets\Model\Snippet $snippet ): string {
		\Code_Snippets\test_snippet_code( $snippet );
		return empty( $snippet->code_error ) ? '' : (string) \wp_json_encode( $snippet->code_error, JSON_UNESCAPED_UNICODE );
	}
}
