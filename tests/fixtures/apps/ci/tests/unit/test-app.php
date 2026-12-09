<?php
/**
 * Tests of the app.
 *
 * @package Aci
 */

/**
 * The bootstrap loads the source, not the bundle, and the app boots.
 */
class Test_App extends WP_UnitTestCase {

	/**
	 * The shortcode prints the greeting.
	 */
	public function test_shortcode(): void {
		$this->assertSame( 'Hola', do_shortcode( '[aci_saludo]' ) );
	}
}
