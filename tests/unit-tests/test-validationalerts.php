<?php
/**
 * Smoke test for the generated Validation Alerts Add-On.
 *
 * Verifies that the add-on registers correctly and exposes its global helper
 * function. Extend this file with feature tests as the add-on grows.
 *
 * @package gravityformsvalidationalerts
 * @since   1.0.0
 */

/**
 * Class Test_GF_Validation_Alerts
 *
 * @since 1.0.0
 */
class Test_GF_Validation_Alerts extends WP_UnitTestCase {

	/**
	 * The GF_Validation_Alerts instance under test.
	 *
	 * @since 1.0.0
	 * @var \Gravity_Forms\Gravity_Forms_Validation_Alerts\GF_Validation_Alerts
	 */
	private $addon;

	/**
	 * Set up the add-on instance before each test.
	 *
	 * @since 1.0.0
	 */
	public function setUp(): void {
		parent::setUp();
		$this->addon = gf_validationalerts();
	}

	/**
	 * The global helper should return the namespaced add-on instance.
	 *
	 * @since 1.0.0
	 */
	public function test_get_instance() {
		$this->assertInstanceOf( 'Gravity_Forms\\Gravity_Forms_Validation_Alerts\\GF_Validation_Alerts', $this->addon );
	}

	/**
	 * The add-on should expose the generated slug.
	 *
	 * @since 1.0.0
	 */
	public function test_slug() {
		$this->assertEquals( 'gravityformsvalidationalerts', $this->addon->get_slug() );
	}
}
