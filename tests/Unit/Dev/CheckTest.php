<?php
/**
 * Tests for the check after syncing (R-6.9).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Unit\Dev;

use PHPUnit\Framework\TestCase;
use SnippetAppKit\Dev\Check;
use SnippetAppKit\Tests\Support\FakePlugin;

/**
 * First what `check` asks to exist, then what Code Snippets says of each
 * snippet of the app.
 */
final class CheckTest extends TestCase {

	/**
	 * R-6.9: each thing of `check` in the order of the schema, then each
	 * snippet; what is missing or does not survive fails it.
	 */
	public function test_failures(): void {
		$plugin = new FakePlugin(
			registered: array( 'post_types:evt_event', 'shortcodes:evt_page' ),
			verdicts: array(
				array( 'EVT A', '' ),
				array( 'EVT B', '{"message":"Cannot redeclare class Evt\\\\App","line":3}' ),
				array( 'EVT B', '' ),
			)
		);
		$this->assertSame(
			array(
				array(
					'✓ Primera pasada: tipo de contenido evt_event',
					'✗ Primera pasada: taxonomía evt_area',
					'✓ Primera pasada: función strlen',
					'✗ Primera pasada: función evt_missing',
					'✓ Primera pasada: constante PHP_VERSION',
					'✓ Primera pasada: clase ArrayObject',
					'✓ Primera pasada: clase Countable',
					'✗ Primera pasada: clase Evt\\Missing',
					'✓ Primera pasada: shortcode evt_page',
					'✗ Primera pasada: shortcode evt_missing',
					'✓ EVT A',
					'✗ EVT B: {"message":"Cannot redeclare class Evt\\\\App","line":3}',
					'✓ EVT B',
					'Fallan 5 comprobación(es) de las de arriba.',
				),
				true,
			),
			Check::run(
				$plugin,
				array(
					'classes'    => array( 'ArrayObject', 'Countable', 'Evt\\Missing' ),
					'constants'  => array( 'PHP_VERSION' ),
					'functions'  => array( 'strlen', 'evt_missing' ),
					'taxonomies' => array( 'evt_area' ),
					'post_types' => array( 'evt_event' ),
					'shortcodes' => array( 'evt_page', 'evt_missing' ),
				),
				'evt'
			)
		);
		$this->assertSame( array( 'registered(post_types:evt_event)', 'registered(taxonomies:evt_area)', 'registered(shortcodes:evt_page)', 'registered(shortcodes:evt_missing)', 'verdicts(EVT)' ), $plugin->calls );
	}

	/**
	 * R-6.9: with nothing missing it does not fail, also with an empty
	 * `check`.
	 */
	public function test_success(): void {
		$this->assertSame( array( array( '✓ EVT A' ), false ), Check::run( new FakePlugin( verdicts: array( array( 'EVT A', '' ) ) ), array(), 'evt' ) );
	}
}
