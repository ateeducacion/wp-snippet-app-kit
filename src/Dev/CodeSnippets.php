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
	 * manage (R-6.4, R-6.5). Code Snippets 4.2.0 may hand out none, through
	 * the `code_snippets/get_snippet` filter.
	 *
	 * @param Fields   $fields The managed fields.
	 * @param int|null $id     The stored snippet, or null for a new one.
	 * @return int Its id, or 0 if it was not saved.
	 */
	public function save( array $fields, ?int $id ): int {
		return null === $id ? self::saved( self::model( $fields ), $fields ) : self::updated( \Code_Snippets\get_snippet( $id ), $fields );
	}

	/**
	 * Whether a snippet is active, read from the table: the model of 4.2.0
	 * calls a snippet with a condition inactive, because the condition may be
	 * false now, and the row is what the sync manages.
	 *
	 * @param int $id The snippet.
	 * @return bool Whether it is.
	 */
	public function active( int $id ): bool {
		return self::stored_active( $id );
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
	 * change between versions. Whether it is active is read from the column:
	 * an update that changes no row says nothing, and the model of 4.2.0
	 * calls a snippet with a condition inactive. Then it does what
	 * activate_snippet() does after its own update, so that the flat files
	 * of Code Snippets, if they are on, run the snippet too.
	 *
	 * @param int $id The snippet.
	 * @return bool Whether it is active now.
	 */
	public function force( int $id ): bool {
		/**
		 * WordPress's database object.
		 *
		 * @var \wpdb $wpdb
		 */
		global $wpdb;
		$table = $wpdb->prefix . 'snippets';
		$wpdb->update( $table, array( 'active' => 1 ), array( 'id' => $id ), array( '%d' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table has no API that skips its validator; the next line empties its cache.
		\Code_Snippets\clean_snippets_cache( $table );
		$active = self::stored_active( $id );
		if ( $active ) {
			\do_action( 'code_snippets/activate_snippet', \Code_Snippets\get_snippet( $id ), false ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- The plugin's own hook, under its name.
		}
		return $active;
	}

	/**
	 * Whether the row of a snippet says it is active, without the model,
	 * which 4.2.0 changes for a condition.
	 *
	 * @param int $id The snippet.
	 * @return bool Whether it is.
	 */
	private static function stored_active( int $id ): bool {
		/**
		 * WordPress's database object.
		 *
		 * @var \wpdb $wpdb
		 */
		global $wpdb;
		$table = $wpdb->prefix . 'snippets';
		return '1' === $wpdb->get_var( $wpdb->prepare( 'SELECT active FROM %i WHERE id = %d', $table, $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table, read without the model's view of a condition.
	}

	/**
	 * Whether an activation error is the validator's rejection, and not a
	 * failure of the database: Code Snippets returns its own message for each,
	 * the same in 3.9.6 and 4.2.0 (R-6.6).
	 *
	 * @param string $error What activate() returned.
	 * @return bool Whether it is.
	 */
	public function rejected( string $error ): bool {
		return '' !== $error && \__( 'Could not activate snippet: code did not pass validation.', 'code-snippets' ) === $error;
	}

	/**
	 * Whether WordPress has a post type, taxonomy or shortcode registered.
	 *
	 * @param string $kind `post_types`, `taxonomies` or `shortcodes`.
	 * @param string $name Its name.
	 * @return bool Whether it has.
	 */
	public function registered( string $kind, string $name ): bool {
		return match ( $kind ) {
			'post_types' => \post_type_exists( $name ),
			'taxonomies' => \taxonomy_exists( $name ),
			'shortcodes' => \shortcode_exists( $name ),
			default => false,
		};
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
	 * Saves a copy of a stored snippet with its managed fields.
	 *
	 * @param \Code_Snippets\Snippet|\Code_Snippets\Model\Snippet|null $stored The snippet, if the plugin handed it out.
	 * @param Fields                                                   $fields The managed fields.
	 * @return int Its id, or 0 if it was not saved.
	 */
	private static function updated( \Code_Snippets\Snippet|\Code_Snippets\Model\Snippet|null $stored, array $fields ): int {
		return null === $stored ? 0 : self::saved( clone $stored, $fields );
	}

	/**
	 * Saves a snippet with its managed fields. Code Snippets 3.9.6 runs the
	 * code of an active snippet before it saves it, and lets out every error
	 * but a ParseError, with the output buffer it opened (4.2.0 catches them
	 * all): the snippet is then not saved, and the sync goes on (R-6.8).
	 *
	 * @param \Code_Snippets\Snippet|\Code_Snippets\Model\Snippet $snippet The snippet.
	 * @param Fields                                              $fields  The managed fields.
	 * @return int Its id, or 0 if it was not saved.
	 */
	private static function saved( \Code_Snippets\Snippet|\Code_Snippets\Model\Snippet $snippet, array $fields ): int {
		$snippet->set_fields( $fields );
		$level = ob_get_level();
		try {
			return (int) \Code_Snippets\save_snippet( $snippet )?->id;
		} catch ( \Throwable $thrown ) {
			self::close( $level );
			return 0;
		}
	}

	/**
	 * Closes the output buffers opened since a level.
	 *
	 * @param int $level The level before.
	 */
	private static function close( int $level ): void {
		array_map( static fn (): bool => ob_end_clean(), array_fill( 0, max( 0, ob_get_level() - $level ), 0 ) );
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
	 * What test_snippet_code() says of a snippet, as wp-eventos prints it. An
	 * error that 3.9.6 lets out is written as 4.2.0 writes it.
	 *
	 * @param \Code_Snippets\Snippet|\Code_Snippets\Model\Snippet $snippet The plugin's snippet.
	 * @return string Nothing, or the problem.
	 */
	private static function verdict( \Code_Snippets\Snippet|\Code_Snippets\Model\Snippet $snippet ): string {
		$level = ob_get_level();
		try {
			\Code_Snippets\test_snippet_code( $snippet );
		} catch ( \Throwable $thrown ) {
			self::close( $level );
			return (string) \wp_json_encode( array( ucfirst( rtrim( $thrown->getMessage(), '.' ) ) . '.', $thrown->getLine() ), JSON_UNESCAPED_UNICODE );
		}
		return empty( $snippet->code_error ) ? '' : (string) \wp_json_encode( $snippet->code_error, JSON_UNESCAPED_UNICODE );
	}
}
