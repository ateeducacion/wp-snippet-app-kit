<?php
/**
 * Tests for the snippet header (R-6.2).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Unit\Dev;

use PHPUnit\Framework\TestCase;
use SnippetAppKit\Dev\SnippetHeader;

/**
 * The header of a bundle, and the defaults. ManagedStateTest compares more
 * headers with those of `wp-eventos`.
 */
final class SnippetHeaderTest extends TestCase {

	/**
	 * R-6.2: the four fields of a header as the packer writes it.
	 */
	public function test_header(): void {
		$this->assertSame(
			array(
				'name'     => 'EVT — Aplicativo',
				'desc'     => 'CPT y pantallas.',
				'scope'    => 'front-end',
				'priority' => 15,
			),
			SnippetHeader::parse( "<?php\n/**\n * Snippet Name: EVT — Aplicativo\n * Description: CPT y pantallas.\n * Scope: front-end\n * Priority: 15\n *\n * @package Evt\n */\n" )
		);
	}

	/**
	 * R-6.2: without a header, no name, `global` and 10.
	 */
	public function test_defaults(): void {
		$this->assertSame(
			array(
				'name'     => '',
				'desc'     => '',
				'scope'    => 'global',
				'priority' => 10,
			),
			SnippetHeader::parse( "<?php\necho 1;\n" )
		);
	}
}
