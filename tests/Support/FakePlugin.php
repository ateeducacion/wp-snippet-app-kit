<?php
/**
 * A double of Code Snippets for the sync's decisions.
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Support;

use SnippetAppKit\Dev\Plugin;

/**
 * Answers as it is told and writes down every call (R-6.11).
 *
 * @phpstan-import-type Stored from Plugin
 * @phpstan-import-type Fields from Plugin
 */
final class FakePlugin implements Plugin {

	/**
	 * Every call, in order, as `method(id)`; a new snippet's id is `new`.
	 *
	 * @var list<string>
	 */
	public array $calls = array();

	/**
	 * The fields of every save, in order.
	 *
	 * @var list<Fields>
	 */
	public array $saved = array();

	/**
	 * Whether an activation or a forced activation was asked for.
	 *
	 * @var bool
	 */
	private bool $activated = false;

	/**
	 * Sets up the double.
	 *
	 * @param list<Stored>                $stored     The snippets of the table.
	 * @param int                         $save_id    What save() returns: the id, or 0.
	 * @param bool                        $row_active What active() says.
	 * @param string                      $activation What activate() says.
	 * @param bool                        $forced     What force() says.
	 * @param list<string>                $registered `kind:name` of what is registered.
	 * @param list<array{string, string}> $verdicts   What verdicts() says.
	 * @param list<string>                $rejections What rejected() takes as the validator's.
	 * @param bool                        $throws     Whether activate() throws.
	 * @param bool                        $active_after What active() says after an activation.
	 * @param bool                        $force_throws Whether force() throws.
	 */
	public function __construct(
		private array $stored = array(),
		private int $save_id = 7,
		private bool $row_active = true,
		private string $activation = '',
		private bool $forced = true,
		private array $registered = array(),
		private array $verdicts = array(),
		private array $rejections = array(),
		private bool $throws = false,
		private bool $active_after = true,
		private bool $force_throws = false
	) {}

	/**
	 * The stored snippets.
	 *
	 * @return list<Stored> Them.
	 */
	public function snippets(): array {
		$this->calls[] = 'snippets()';
		return $this->stored;
	}

	/**
	 * Writes down a save.
	 *
	 * @param Fields   $fields The managed fields.
	 * @param int|null $id     The stored snippet, or null.
	 * @return int The id it was told.
	 */
	public function save( array $fields, ?int $id ): int {
		$this->calls[] = 'save(' . ( $id ?? 'new' ) . ')';
		$this->saved[] = $fields;
		return $this->save_id;
	}

	/**
	 * Writes down a read of the row.
	 *
	 * @param int $id The snippet.
	 * @return bool What it was told.
	 */
	public function active( int $id ): bool {
		$this->calls[] = "active({$id})";
		return $this->activated ? $this->active_after : $this->row_active;
	}

	/**
	 * Writes down an activation.
	 *
	 * @param int $id The snippet.
	 * @return string What it was told.
	 * @throws \RuntimeException If it was told to.
	 */
	public function activate( int $id ): string {
		$this->calls[] = "activate({$id})";
		if ( $this->throws ) {
			throw new \RuntimeException( 'no se pudo activar' );
		}
		$this->activated = true;
		return $this->activation;
	}

	/**
	 * Writes down a forced activation.
	 *
	 * @param int $id The snippet.
	 * @return bool What it was told.
	 * @throws \RuntimeException If it was told to.
	 */
	public function force( int $id ): bool {
		$this->calls[] = "force({$id})";
		if ( $this->force_throws ) {
			throw new \RuntimeException( 'no se pudo forzar' );
		}
		$this->activated = true;
		return $this->forced;
	}

	/**
	 * Writes down a classification of an activation error.
	 *
	 * @param string $error The error.
	 * @return bool Whether it was told it is the validator's.
	 */
	public function rejected( string $error ): bool {
		$this->calls[] = 'rejected()';
		return in_array( $error, $this->rejections, true );
	}

	/**
	 * Whether something is registered.
	 *
	 * @param string $kind `post_types` or `taxonomies`.
	 * @param string $name Its name.
	 * @return bool Whether it was told so.
	 */
	public function registered( string $kind, string $name ): bool {
		$this->calls[] = "registered({$kind}:{$name})";
		return in_array( "{$kind}:{$name}", $this->registered, true );
	}

	/**
	 * What Code Snippets says of each snippet.
	 *
	 * @param string $prefix The start of the name.
	 * @return list<array{string, string}> What it was told.
	 */
	public function verdicts( string $prefix ): array {
		$this->calls[] = "verdicts({$prefix})";
		return $this->verdicts;
	}
}
