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

	/**
	 * A single-alert webhook dispatch should be scheduled off the request thread via WP-Cron,
	 * never posted inline, so a slow or unreachable endpoint can't delay the visitor's response.
	 *
	 * @since 0.1.1-alpha.1
	 */
	public function test_webhook_dispatch_is_scheduled_not_sent_inline() {
		$hook = \Gravity_Forms\Gravity_Forms_Validation_Alerts\Throttle::WEBHOOK_SEND_HOOK;

		$this->assertFalse( $this->find_cron_event( $hook ), 'Precondition: nothing scheduled yet.' );

		$event = array(
			'form_id'          => 1,
			'form_title'       => 'Test Form',
			'page'             => 1,
			'context'          => 'form-submit',
			'time'             => time(),
			'failed_fields'    => array(),
			'submitted_values' => array(),
		);

		$this->addon->dispatcher()->send_single( $event, array( 'webhook_url' => 'https://example.com/webhook' ) );

		$this->assertTrue( $this->find_cron_event( $hook ), 'Webhook send should be scheduled via WP-Cron, not sent inline.' );

		wp_clear_scheduled_hook( $hook );
	}

	/**
	 * Whether a cron event for the given hook exists, regardless of its scheduled args.
	 *
	 * wp_next_scheduled() only matches events scheduled with identical args, which is no use
	 * here since the webhook payload (containing the current timestamp) is never identical
	 * between calls.
	 *
	 * @since 0.1.1-alpha.1
	 *
	 * @param string $hook The cron hook name.
	 *
	 * @return bool
	 */
	private function find_cron_event( $hook ) {
		foreach ( _get_cron_array() as $events ) {
			if ( isset( $events[ $hook ] ) ) {
				return true;
			}
		}

		return false;
	}
}
