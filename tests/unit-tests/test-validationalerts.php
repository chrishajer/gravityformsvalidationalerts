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
	 * Clears state that build_event() leaves behind: Gravity Forms caches conditional-logic
	 * results per form ID, and the tests set $_POST.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function tearDown(): void {
		$_POST = array();
		GFCache::flush();
		parent::tearDown();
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
	 * @since 0.1.0-alpha.1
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
	 * uninstall() must clear a pending/retrying webhook-send cron event even though it always
	 * carries args (url, payload, alert, attempt). wp_clear_scheduled_hook() with no $args only
	 * matches events scheduled with an empty args array, so it would never actually clear one
	 * of these; uninstall() has to use wp_unschedule_hook() instead for this particular hook.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_uninstall_clears_webhook_send_event_scheduled_with_args() {
		$hook = \Gravity_Forms\Gravity_Forms_Validation_Alerts\Throttle::WEBHOOK_SEND_HOOK;

		wp_schedule_single_event(
			time() + 300,
			$hook,
			array( 'https://example.com/webhook', array( 'test' => true ), array( 'type' => 'single' ), 1 )
		);

		$this->assertTrue( $this->find_cron_event( $hook ), 'Precondition: the retry event should be scheduled.' );

		$this->addon->uninstall();

		$this->assertFalse( $this->find_cron_event( $hook ), 'uninstall() should clear the webhook-send event regardless of its scheduled args.' );
	}

	/**
	 * uninstall.php is the native WordPress "Plugins → Delete" cleanup path, separate from
	 * (and run without) GF_Validation_Alerts::uninstall(): WordPress only loads uninstall.php
	 * itself, never the main plugin file, so this has to clear the same state on its own. Tests
	 * it the same way WordPress core runs it: via WP_UNINSTALL_PLUGIN defined, then include.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_uninstall_php_clears_options_and_cron_events() {
		$throttle = 'Gravity_Forms\\Gravity_Forms_Validation_Alerts\\Throttle';

		foreach ( array( 'email', 'webhook' ) as $channel ) {
			update_option( $throttle::rate_limit_option( $channel ), array( 'count' => 1 ) );
			update_option( $throttle::immediate_budget_option( $channel ), array( 'count' => 1 ) );
			update_option( $throttle::digest_queue_option( $channel ), array( array( 'form_id' => 1 ) ) );
		}
		update_option( 'gravityformsaddon_gravityformsvalidationalerts_settings', array( 'email_enabled' => '1' ) );
		update_option( 'gravityformsaddon_gravityformsvalidationalerts_version', '0.1.0-alpha.1' );

		wp_schedule_event( time() + 300, 'hourly', $throttle::EMAIL_CRON_HOOK );
		wp_schedule_event( time() + 300, 'hourly', $throttle::WEBHOOK_CRON_HOOK );
		wp_schedule_single_event(
			time() + 300,
			$throttle::WEBHOOK_SEND_HOOK,
			array( 'https://example.com/webhook', array( 'test' => true ), array( 'type' => 'single' ), 1 )
		);

		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'gravityformsvalidationalerts/validationalerts.php' );
		}

		require dirname( __DIR__, 2 ) . '/uninstall.php';

		foreach ( array( 'email', 'webhook' ) as $channel ) {
			$this->assertFalse( get_option( $throttle::rate_limit_option( $channel ) ), "rate limit option ($channel) should be cleared." );
			$this->assertFalse( get_option( $throttle::immediate_budget_option( $channel ) ), "immediate budget option ($channel) should be cleared." );
			$this->assertFalse( get_option( $throttle::digest_queue_option( $channel ) ), "digest queue option ($channel) should be cleared." );
		}
		$this->assertFalse( get_option( 'gravityformsaddon_gravityformsvalidationalerts_settings' ) );
		$this->assertFalse( get_option( 'gravityformsaddon_gravityformsvalidationalerts_version' ) );

		$this->assertFalse( $this->find_cron_event( $throttle::EMAIL_CRON_HOOK ) );
		$this->assertFalse( $this->find_cron_event( $throttle::WEBHOOK_CRON_HOOK ) );
		$this->assertFalse( $this->find_cron_event( $throttle::WEBHOOK_SEND_HOOK ) );
	}

	/**
	 * Regression test for a real bug: rgar( $form_settings, $name, '1' ) treats a stored
	 * string '0' as empty and silently substitutes the '1' default, which made an
	 * explicitly-saved "off" per-form channel toggle indistinguishable from "never saved"
	 * and meant resolve_destinations() always sent alerts regardless of the toggle. The fix
	 * reads the raw array value directly instead of through rgar()'s default-substitution.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_resolve_destinations_honors_explicit_per_form_channel_off() {
		$this->addon->update_plugin_settings(
			array(
				'email_enabled'   => '1',
				'email_to'        => 'global@example.com',
				'webhook_enabled' => '1',
				'webhook_url'     => 'https://example.com/global-webhook',
			)
		);

		$both_off = $this->addon->resolve_destinations(
			array(
				'email_channel_enabled'   => '0',
				'webhook_channel_enabled' => '0',
			)
		);
		$this->assertSame( array(), $both_off['email_to'], 'email_channel_enabled explicitly "0" must suppress email.' );
		$this->assertSame( '', $both_off['webhook_url'], 'webhook_channel_enabled explicitly "0" must suppress the webhook.' );

		$both_on = $this->addon->resolve_destinations(
			array(
				'email_channel_enabled'   => '1',
				'webhook_channel_enabled' => '1',
			)
		);
		$this->assertSame( array( 'global@example.com' ), $both_on['email_to'] );
		$this->assertSame( 'https://example.com/global-webhook', $both_on['webhook_url'] );

		$key_absent = $this->addon->resolve_destinations( array() );
		$this->assertSame( array( 'global@example.com' ), $key_absent['email_to'], 'A form saved before this toggle existed must default to enabled.' );
		$this->assertSame( 'https://example.com/global-webhook', $key_absent['webhook_url'] );
	}

	/**
	 * With webhook alerts on but no default webhook URL, a form's own webhook URL is
	 * optional: blank means no webhook for that form, so it must not block saving the
	 * form's other settings. A bad URL is still refused.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_form_webhook_url_is_optional_without_a_default() {
		$this->addon->update_plugin_settings(
			array(
				'webhook_enabled' => '1',
				'webhook_url'     => '',
			)
		);

		$fields   = wp_list_pluck( $this->addon->form_settings_fields( array( 'id' => 1, 'title' => 'Contact', 'fields' => array() ) ), 'fields' );
		$url      = wp_list_filter( call_user_func_array( 'array_merge', $fields ), array( 'name' => 'webhook_url' ) );
		$callback = reset( $url )['validation_callback'];

		$blank = new class() {
			public $error = '';
			public function set_error( $message ) {
				$this->error = $message;
			}
		};
		$bad   = clone $blank;

		call_user_func( $callback, $blank, '' );
		call_user_func( $callback, $bad, 'http://example.com/hook' );

		$this->assertSame( '', $blank->error );
		$this->assertNotSame( '', $bad->error );
		$this->assertSame( '', $this->addon->resolve_destinations( array() )['webhook_url'] );
	}

	/**
	 * The plugin settings status line lists the forms set to Enabled or Disabled on their own
	 * tab, linked, so nobody has to open each form to find them.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_status_line_lists_forms_with_their_own_setting() {
		$on  = GFAPI::add_form( array( 'title' => 'Donate', 'fields' => array(), 'gravityformsvalidationalerts' => array( 'enabled' => '1' ) ) );
		$off = GFAPI::add_form( array( 'title' => 'Newsletter', 'fields' => array(), 'gravityformsvalidationalerts' => array( 'enabled' => '0' ) ) );
		GFAPI::add_form( array( 'title' => 'Plain', 'fields' => array() ) );

		$this->addon->update_plugin_settings( array( 'email_enabled' => '1', 'email_to' => 'a@example.com', 'default_enabled' => '0' ) );

		$method = new ReflectionMethod( $this->addon, 'get_alerts_status_markup' );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}
		$html = $method->invoke( $this->addon );

		$this->assertMatchesRegularExpression( '/Set to &quot;Enabled for this form&quot; on their own tab: <a href="[^"]*id=' . $on . '">Donate<\/a>\./', $html );
		$this->assertMatchesRegularExpression( '/Set to &quot;Disabled for this form&quot; on their own tab: <a href="[^"]*id=' . $off . '">Newsletter<\/a>\./', $html );
		$this->assertStringNotContainsString( 'Plain', $html );
		$this->assertStringNotContainsString( '<p class="gfva-status-note"', $html );
		$this->assertStringNotContainsString( 'Forms with their own webhook URL', $html );
		$this->assertStringContainsString( 'data-gfva-status', $html );
		$this->assertSame( 2, substr_count( $html, '<li>' ) );

		// With both channels off, the "Enabled" list gets a note that nothing is sent.
		$this->addon->update_plugin_settings( array( 'email_enabled' => '0', 'webhook_enabled' => '0' ) );
		$this->assertStringContainsString( '</ul><p class="gfva-status-note">No alerts are sent while both email and webhook alerts are disabled.</p>', $method->invoke( $this->addon ) );

		// Only webhooks on, no Default Webhook URL: list the forms with their own URL.
		$hook = GFAPI::add_form( array( 'title' => 'Hooked', 'fields' => array(), 'gravityformsvalidationalerts' => array( 'webhook_url' => 'https://example.com/hook' ) ) );
		$this->addon->update_plugin_settings( array( 'email_enabled' => '0', 'webhook_enabled' => '1', 'webhook_url' => '' ) );
		$this->assertMatchesRegularExpression( '/<li>Forms with their own webhook URL: <a href="[^"]*id=' . $hook . '">Hooked<\/a>\.<\/li>/', $method->invoke( $this->addon ) );
	}

	/**
	 * The Labs disclaimer is the first thing on the plugin settings page, above the status line.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_labs_notice_is_first_on_settings_page() {
		$fields = $this->addon->plugin_settings_fields();

		$this->assertSame( array( 'labs_notice', 'alerts_status' ), array_column( $fields[0]['fields'], 'name' ) );
	}

	/**
	 * Both status lines describe the settings as saved by the current request: Gravity Forms
	 * builds the fields before it saves, so the markup must be built at render time.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_status_lines_reflect_settings_saved_after_fields_are_built() {
		$this->addon->update_plugin_settings( array( 'email_enabled' => '1', 'email_to' => 'a@example.com', 'default_enabled' => '1' ) );
		$form_id = GFAPI::add_form( array( 'title' => 'Donate', 'fields' => array(), 'gravityformsvalidationalerts' => array( 'enabled' => '1' ) ) );

		$form_field   = $this->addon->form_settings_fields( GFAPI::get_form( $form_id ) )[0]['fields'][0];
		$global_field = $this->addon->plugin_settings_fields()[0]['fields'][1];

		// Simulate the save that follows field construction.
		$form = GFAPI::get_form( $form_id );
		$form['gravityformsvalidationalerts']['enabled'] = '0';
		GFAPI::update_form( $form );
		$this->addon->update_plugin_settings( array( 'email_enabled' => '0', 'default_enabled' => '1' ) );

		$this->assertSame( 'form_status', $form_field['name'] );
		$this->assertStringContainsString( 'set to &quot;Disabled for this form&quot; below', call_user_func( $form_field['html'] ) );
		$this->assertSame( 'alerts_status', $global_field['name'] );
		$this->assertStringNotContainsString( 'a@example.com', call_user_func( $global_field['html'] ) );
	}

	/**
	 * Toggles hidden by a Disabled save keep their saved value on the page drawn after the
	 * save, so enabling the form again doesn't silently turn its channels back on.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_fields_default_to_saved_values() {
		$this->addon->update_plugin_settings( array( 'email_enabled' => '1', 'email_to' => 'a@example.com', 'webhook_enabled' => '1' ) );
		$form_id = GFAPI::add_form(
			array(
				'title'                        => 'Donate',
				'fields'                       => array(),
				'gravityformsvalidationalerts' => array( 'enabled' => '0', 'email_channel_enabled' => '0', 'webhook_channel_enabled' => '' ),
			)
		);

		$defaults = array();
		$collect  = function ( $items ) use ( &$collect, &$defaults ) {
			foreach ( $items as $item ) {
				if ( isset( $item['name'], $item['default_value'] ) ) {
					$defaults[ $item['name'] ] = $item['default_value'];
				}
				$collect( isset( $item['fields'] ) ? $item['fields'] : array() );
			}
		};
		$collect( $this->addon->form_settings_fields( GFAPI::get_form( $form_id ) ) );

		$this->assertSame( '0', $defaults['email_channel_enabled'] );
		$this->assertSame( '', $defaults['webhook_channel_enabled'] );
		$this->assertSame( '0', $defaults['enabled'] );
	}

	/**
	 * With a channel off globally, the form's toggle is shown aria-disabled and off, while the
	 * saved per-form value is still carried through a save.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_globally_off_channel_toggle_shows_off_and_keeps_saved_value() {
		$this->addon->update_plugin_settings( array( 'email_enabled' => '1', 'email_to' => 'a@example.com', 'webhook_enabled' => '0' ) );
		$form_id = GFAPI::add_form(
			array(
				'title'                        => 'Donate',
				'fields'                       => array(),
				'gravityformsvalidationalerts' => array( 'enabled' => '1', 'webhook_channel_enabled' => '1' ),
			)
		);

		$fields  = array();
		$collect = function ( $items ) use ( &$collect, &$fields ) {
			foreach ( $items as $item ) {
				if ( isset( $item['name'] ) ) {
					$fields[ $item['name'] ] = $item;
				}
				$collect( isset( $item['fields'] ) ? $item['fields'] : array() );
			}
		};
		$collect( $this->addon->form_settings_fields( GFAPI::get_form( $form_id ) ) );

		$this->assertArrayNotHasKey( 'webhook_channel_enabled', $fields );
		$this->assertSame( '0', $fields['webhook_channel_enabled_inert']['default_value'] );
		$this->assertArrayNotHasKey( 'disabled', $fields['webhook_channel_enabled_inert'], 'A disabled toggle is display:none in GF, so keyboard and screen reader users never reach it.' );
		$this->assertSame( 'true', $fields['webhook_channel_enabled_inert']['aria-disabled'] );
		$this->assertSame( '0', call_user_func( $fields['webhook_channel_enabled_inert']['save_callback'], null, '1' ), 'The inert toggle must never save "on".' );
		$this->assertStringContainsString( '"_gform_setting_webhook_channel_enabled_inert"', $fields['webhook_channel_enabled_preserved_value']['html'] );
		$this->assertStringContainsString( 'name="_gform_setting_webhook_channel_enabled" value="1"', $fields['webhook_channel_enabled_preserved_value']['html'] );
	}

	/**
	 * The form tab's summary line states where this form's alerts go and how often, and
	 * says when a webhook won't be sent for lack of a URL.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_form_status_line_summarizes_destinations() {
		$this->addon->update_plugin_settings(
			array(
				'email_enabled'       => '1',
				'email_to'            => 'global@example.com',
				'email_throttle_mode' => 'immediate',
				'webhook_enabled'     => '1',
				'webhook_url'         => '',
			)
		);

		$method = new ReflectionMethod( $this->addon, 'get_form_status_markup' );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}
		$form = array( 'id' => 1, 'title' => 'Contact', 'fields' => array() );

		$on = $method->invoke( $this->addon, array( 'enabled' => '1' ), $form );
		$this->assertStringContainsString( 'Email to global@example.com, every failure', $on );
		$this->assertStringContainsString( 'No webhook alerts', $on );
		$this->assertStringContainsString( 'gform-alert--success', $on );
		$this->assertMatchesRegularExpression( '/Saved settings: alerts are enabled for this form\.<ul class="gfva-status-list"><li>Email to [^<]*<\/li><li>No webhook alerts[^<]*<\/li><\/ul>/', $on );

		$off = $method->invoke( $this->addon, array( 'enabled' => '0' ), $form );
		$this->assertStringContainsString( 'sends no validation alerts because it&#039;s set to &quot;Disabled for this form&quot; below', $off );
		$this->assertStringNotContainsString( '<ul', $off );

		// Every enabled state lists both channels, with the reason a channel sends nothing.
		$no_email = $method->invoke( $this->addon, array( 'enabled' => '1', 'email_channel_enabled' => '0' ), $form );
		$this->assertStringContainsString( '<li>No email alerts: email alerts are disabled for this form below.</li><li>No webhook alerts: there&#039;s no webhook URL for this form.</li>', $no_email );
		$this->assertStringContainsString( 'gform-alert--error', $no_email );

		$this->addon->update_plugin_settings( array( 'email_enabled' => '1', 'email_to' => 'not-an-address', 'webhook_enabled' => '0' ) );
		$globally_off = $method->invoke( $this->addon, array( 'enabled' => '1' ), $form );
		$this->assertStringContainsString( 'No email alerts: there&#039;s no valid email recipient for this form.', $globally_off );
		$this->assertMatchesRegularExpression( '/No webhook alerts: webhook alerts are disabled for all forms in <a href="[^"]*subview=gravityformsvalidationalerts">Validation Alerts settings<\/a>\./', $globally_off );

		$this->addon->update_plugin_settings( array( 'email_enabled' => '1', 'email_to' => 'a@example.com', 'default_enabled' => '0' ) );
		$inherited = $method->invoke( $this->addon, array(), $form );
		$this->assertMatchesRegularExpression( '/because &quot;<a href="[^"]*#gform_setting_default_enabled">Enable Validation Alerts by default<\/a>&quot; is disabled/', $inherited );
	}

	/**
	 * When every channel that's on is set to Digest, the form tab says why submitted values
	 * can't be included instead of dropping the setting without a word.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_form_tab_explains_missing_submitted_values_in_digest_mode() {
		$this->addon->update_plugin_settings(
			array(
				'email_enabled'       => '1',
				'email_to'            => 'a@example.com',
				'email_throttle_mode' => 'digest',
			)
		);

		$fields = wp_list_pluck( $this->addon->form_settings_fields( array( 'id' => 1, 'title' => 'Contact', 'fields' => array() ) ), 'fields' );
		$names  = wp_list_pluck( call_user_func_array( 'array_merge', $fields ), 'name' );

		$this->assertContains( 'values_digest_notice', $names );
		$this->assertNotContains( 'include_values', $names );
	}

	/**
	 * The per-form "enabled" setting is a tri-state radio ('1' / '0' / 'default'), with
	 * '1'/'' also accepted for forms saved before it was a radio (when it was a toggle
	 * storing only those two values). A form with no 'enabled' key at all (never saved)
	 * must behave the same as 'default'.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_is_enabled_for_form_tri_state_values() {
		$method = new ReflectionMethod( $this->addon, 'is_enabled_for_form' );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}

		$this->addon->update_plugin_settings( array( 'default_enabled' => '1' ) );
		$this->assertTrue( $method->invoke( $this->addon, array( 'enabled' => '1' ) ), '"1" must always resolve enabled.' );
		$this->assertFalse( $method->invoke( $this->addon, array( 'enabled' => '0' ) ), '"0" must always resolve disabled.' );
		$this->assertFalse( $method->invoke( $this->addon, array( 'enabled' => '' ) ), 'Legacy toggle-off ("") must resolve disabled.' );
		$this->assertTrue( $method->invoke( $this->addon, array( 'enabled' => 'default' ) ), '"default" must resolve to the current global default.' );
		$this->assertTrue( $method->invoke( $this->addon, array() ), 'A form with no "enabled" key must resolve the same as "default".' );
		$this->assertTrue( $method->invoke( $this->addon, false ), 'A form with no saved settings at all must resolve the same as "default".' );

		$this->addon->update_plugin_settings( array( 'default_enabled' => '0' ) );
		$this->assertFalse( $method->invoke( $this->addon, array( 'enabled' => 'default' ) ), '"default" must track the global default when it changes.' );
		$this->assertFalse( $method->invoke( $this->addon, array() ) );
		$this->assertTrue( $method->invoke( $this->addon, array( 'enabled' => '1' ) ), '"1" must stay enabled regardless of the global default.' );
		$this->assertFalse( $method->invoke( $this->addon, array( 'enabled' => '0' ) ), '"0" must stay disabled regardless of the global default.' );
	}

	/**
	 * Without the gform_validationalerts_email_from filter, Validation Alerts shouldn't pass
	 * its own From header to wp_mail(), so wp_mail()'s own default (WordPress core's, or an
	 * SMTP plugin's) is what ends up on the sent email, same as any other mail on the site.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_email_uses_wp_mail_default_from_by_default() {
		reset_phpmailer_instance();

		$this->addon->dispatcher()->send_test( 'email', array( 'test@example.com' ) );

		global $phpmailer;
		$sent = $phpmailer->get_sent( 0 );

		$this->assertNotFalse( $sent, 'Precondition: the test email should have been captured by the mock mailer.' );
		$this->assertStringContainsString( 'From: WordPress <wordpress@', $sent->header );
	}

	/**
	 * The gform_validationalerts_email_from / _email_from_name filters should set the From
	 * header on alert emails when used.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_email_from_filters_set_from_header() {
		reset_phpmailer_instance();

		add_filter(
			'gform_validationalerts_email_from',
			function () {
				return 'alerts@example.com';
			}
		);
		add_filter(
			'gform_validationalerts_email_from_name',
			function () {
				return 'Validation Alerts';
			}
		);

		$this->addon->dispatcher()->send_test( 'email', array( 'test@example.com' ) );

		global $phpmailer;
		$sent = $phpmailer->get_sent( 0 );

		$this->assertNotFalse( $sent, 'Precondition: the test email should have been captured by the mock mailer.' );
		$this->assertStringContainsString( 'From: Validation Alerts <alerts@example.com>', $sent->header );
	}

	/**
	 * Gravity SMTP reads the Email Log Source through gravitysmtp_email_attribute_source.
	 * During an alert send it should replace only this plugin's header name with the short
	 * title (mail sent by another plugin's hook mid-send keeps its source), and the filter
	 * must be removed afterwards.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_email_sets_gravity_smtp_source_only_during_send() {
		reset_phpmailer_instance();

		$long   = 'Gravity Forms Validation Alerts Add-On';
		$during = null;
		$other  = null;
		$probe  = function () use ( $long, &$during, &$other ) {
			$during = apply_filters( 'gravitysmtp_email_attribute_source', $long );
			$other  = apply_filters( 'gravitysmtp_email_attribute_source', 'Some Other Plugin' );
		};
		add_action( 'phpmailer_init', $probe );

		$this->addon->dispatcher()->send_test( 'email', array( 'test@example.com' ) );

		remove_action( 'phpmailer_init', $probe );

		$this->assertSame( 'Validation Alerts', $during );
		$this->assertSame( 'Some Other Plugin', $other );
		$this->assertSame( $long, apply_filters( 'gravitysmtp_email_attribute_source', $long ) );
	}

	/**
	 * A transient failure (5xx) should reschedule the webhook with an incremented attempt
	 * number, rather than giving up after one try.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_webhook_5xx_response_schedules_retry() {
		$hook = \Gravity_Forms\Gravity_Forms_Validation_Alerts\Throttle::WEBHOOK_SEND_HOOK;

		add_filter( 'pre_http_request', array( $this, 'mock_http_response_500' ) );

		$this->addon->dispatcher()->dispatch_scheduled_webhook( 'https://example.com/webhook', array( 'event' => 'test' ), array( 'type' => 'single' ), 0 );

		remove_filter( 'pre_http_request', array( $this, 'mock_http_response_500' ) );

		$attempts = $this->cron_event_attempts( $hook );

		$this->assertContains( 1, $attempts, 'A 5xx response should schedule a retry at attempt 1 (the second try).' );

		wp_clear_scheduled_hook( $hook );
	}

	/**
	 * A permanent failure (e.g. 404 — webhook no longer exists) should not be retried, and
	 * the after-alert action should still fire so integrators see the dispatch was attempted.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_webhook_404_response_does_not_retry() {
		$hook  = \Gravity_Forms\Gravity_Forms_Validation_Alerts\Throttle::WEBHOOK_SEND_HOOK;
		$fired = false;

		add_filter( 'pre_http_request', array( $this, 'mock_http_response_404' ) );
		add_action(
			'gform_validationalerts_after_alert',
			function () use ( &$fired ) {
				$fired = true;
			}
		);

		$this->addon->dispatcher()->dispatch_scheduled_webhook( 'https://example.com/webhook', array( 'event' => 'test' ), array( 'type' => 'single' ), 0 );

		remove_filter( 'pre_http_request', array( $this, 'mock_http_response_404' ) );

		$this->assertEmpty( $this->cron_event_attempts( $hook ), 'A 404 response is permanent; it should not schedule a retry.' );
		$this->assertTrue( $fired, 'after_alert should fire once delivery is attempted, even on permanent failure.' );
	}

	/**
	 * The settings page "Send Test" webhook action should report success on a 200 response and
	 * run synchronously (no cron event scheduled), unlike a real validation-failure alert.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_send_test_webhook_success() {
		$hook = \Gravity_Forms\Gravity_Forms_Validation_Alerts\Throttle::WEBHOOK_SEND_HOOK;

		add_filter( 'pre_http_request', array( $this, 'mock_http_response_200' ) );

		$result = $this->addon->dispatcher()->send_test( 'webhook', 'https://example.com/webhook' );

		remove_filter( 'pre_http_request', array( $this, 'mock_http_response_200' ) );

		$this->assertSame( 'success', $result['status'] );
		$this->assertSame( 200, $result['code'], 'The HTTP status is shown in the Send Test result.' );
		$this->assertEmpty( $this->cron_event_attempts( $hook ), 'Send Test should run synchronously, not via cron.' );
	}

	/**
	 * Webhooks must go through wp_safe_remote_post(), so a URL pointing at a loopback or
	 * private-network address is refused by core (no blind SSRF from a form setting).
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_webhook_request_rejects_unsafe_urls() {
		$seen = null;
		$spy  = function ( $pre, $args ) use ( &$seen ) {
			$seen = $args;
			return $this->mock_http_response_200();
		};

		add_filter( 'pre_http_request', $spy, 10, 2 );
		$this->addon->dispatcher()->send_test( 'webhook', 'https://example.com/webhook' );
		remove_filter( 'pre_http_request', $spy, 10 );

		$this->assertTrue( ! empty( $seen['reject_unsafe_urls'] ), 'Webhook must be sent with reject_unsafe_urls (wp_safe_remote_post).' );

		// A loopback URL is refused before any request is made.
		$seen = null;
		add_filter( 'pre_http_request', $spy, 10, 2 );
		$result = $this->addon->dispatcher()->send_test( 'webhook', 'https://127.0.0.1/webhook' );
		remove_filter( 'pre_http_request', $spy, 10 );

		$this->assertNull( $seen, 'A loopback webhook URL must never reach the HTTP API.' );
		$this->assertSame( 'dropped', $result['status'] );
		$this->assertStringContainsString( 'refused', $result['message'] );
	}

	/**
	 * A refused URL fails the same way every time, so a real alert must not schedule retries.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_unsafe_webhook_url_is_not_retried() {
		$hook = \Gravity_Forms\Gravity_Forms_Validation_Alerts\Throttle::WEBHOOK_SEND_HOOK;

		$this->addon->dispatcher()->dispatch_scheduled_webhook( 'https://127.0.0.1/webhook', array( 'event' => 'test' ), array( 'type' => 'single' ), 0 );

		$this->assertEmpty( $this->cron_event_attempts( $hook ) );
	}

	/**
	 * Returns a pre_http_request callback that acts like a receiver redirecting to $location:
	 * it fires core's before_redirect action the way WP_Http's Requests hooks do, and returns
	 * a WP_Error if a callback stops the redirect, as core would.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param string $location The redirect target.
	 *
	 * @return \Closure
	 */
	private function redirecting_receiver( $location ) {
		return function () use ( $location ) {
			try {
				do_action_ref_array( 'requests-requests.before_redirect', array( $location ) );
			} catch ( \WpOrg\Requests\Exception $e ) {
				return new \WP_Error( 'http_request_failed', $e->getMessage() );
			}

			return $this->mock_http_response_200();
		};
	}

	/**
	 * A redirect from an https webhook to a plain http URL is stopped, reported, and not
	 * retried, so the alert body never goes out unencrypted.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_webhook_redirect_to_http_is_refused_and_not_retried() {
		$hook     = \Gravity_Forms\Gravity_Forms_Validation_Alerts\Throttle::WEBHOOK_SEND_HOOK;
		$receiver = $this->redirecting_receiver( 'http://example.com/insecure' );

		add_filter( 'pre_http_request', $receiver );
		$result = $this->addon->dispatcher()->send_test( 'webhook', 'https://example.com/webhook' );
		$this->addon->dispatcher()->dispatch_scheduled_webhook( 'https://example.com/webhook', array( 'event' => 'test' ), array( 'type' => 'single' ), 0 );
		remove_filter( 'pre_http_request', $receiver );

		$this->assertSame( 'dropped', $result['status'] );
		$this->assertStringContainsString( 'https', $result['message'] );
		$this->assertEmpty( $this->cron_event_attempts( $hook ), 'A refused redirect fails the same way every time; it should not schedule a retry.' );
		$this->assertFalse( has_action( 'requests-requests.before_redirect' ), 'The redirect guard is removed after the request.' );
	}

	/**
	 * A redirect that stays on https is followed as before.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_webhook_redirect_to_https_is_followed() {
		$receiver = $this->redirecting_receiver( 'https://example.org/moved' );

		add_filter( 'pre_http_request', $receiver );
		$result = $this->addon->dispatcher()->send_test( 'webhook', 'https://example.com/webhook' );
		$second = $this->addon->dispatcher()->send_test( 'webhook', 'https://example.com/webhook' );
		remove_filter( 'pre_http_request', $receiver );

		$this->assertSame( 'success', $result['status'] );
		$this->assertSame( 'success', $second['status'], 'A refused redirect on one request must not carry over to the next.' );
	}

	/**
	 * A webhook URL allowed as http on purpose (via the URL filter) has no redirect guard.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_http_webhook_allowed_by_filter_is_not_guarded() {
		$guarded = null;
		$spy     = function () use ( &$guarded ) {
			$guarded = has_action( 'requests-requests.before_redirect' );
			return $this->mock_http_response_200();
		};

		add_filter( 'gform_validationalerts_is_valid_webhook_url', '__return_true' );
		add_filter( 'pre_http_request', $spy );
		$result = $this->addon->dispatcher()->send_test( 'webhook', 'http://example.com/webhook' );
		remove_filter( 'pre_http_request', $spy );
		remove_filter( 'gform_validationalerts_is_valid_webhook_url', '__return_true' );

		$this->assertSame( 'success', $result['status'] );
		$this->assertFalse( $guarded );
	}

	/**
	 * A scheduled webhook keeps its URL, payload, and alert in a non-autoloaded option. The
	 * autoloaded cron option only gets that option's name and the attempt number, never
	 * submitted values or the visitor IP. Delivery removes the option.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_scheduled_webhook_keeps_alert_data_out_of_cron_args() {
		global $wpdb;

		$throttle = 'Gravity_Forms\\Gravity_Forms_Validation_Alerts\\Throttle';
		$event    = array(
			'form_id'          => 1,
			'form_title'       => 'Test Form',
			'page'             => 1,
			'context'          => 'form-submit',
			'time'             => time(),
			'ip'               => '203.0.113.9',
			'failed_fields'    => array(),
			'submitted_values' => array(
				array(
					'id'    => '2',
					'label' => 'Email',
					'value' => 'visitor@example.com',
				),
			),
		);

		$this->addon->dispatcher()->send_single( $event, array( 'webhook_url' => 'https://example.com/webhook' ) );

		$args = null;
		foreach ( _get_cron_array() as $events ) {
			if ( ! empty( $events[ $throttle::WEBHOOK_SEND_HOOK ] ) ) {
				$args = reset( $events[ $throttle::WEBHOOK_SEND_HOOK ] )['args'];
			}
		}

		$this->assertCount( 2, $args, 'Cron args should be only the job option name and the attempt.' );
		$this->assertStringStartsWith( $throttle::WEBHOOK_JOB_OPTION_PREFIX, $args[0] );
		$this->assertSame( 0, $args[1] );
		$this->assertStringNotContainsString( 'visitor@example.com', serialize( _get_cron_array() ) );
		$this->assertStringNotContainsString( '203.0.113.9', serialize( _get_cron_array() ) );
		$this->assertSame( 'off', $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", $args[0] ) ) );

		$sent = null;
		$spy  = function ( $pre, $request ) use ( &$sent ) {
			$sent = $request['body'];
			return $this->mock_http_response_200();
		};

		add_filter( 'pre_http_request', $spy, 10, 2 );
		$this->addon->dispatcher()->dispatch_scheduled_webhook( $args[0], $args[1] );
		remove_filter( 'pre_http_request', $spy, 10 );

		$this->assertStringContainsString( 'visitor@example.com', (string) $sent, 'The stored payload should be what gets delivered.' );
		$this->assertFalse( get_option( $args[0] ), 'The job option should be removed once delivered.' );

		wp_unschedule_hook( $throttle::WEBHOOK_SEND_HOOK );
	}

	/**
	 * The webhook carries the page the form was submitted from: source_url on a single
	 * alert, last_source_url on a digest. Both are left out when the event has none
	 * (an api-submit, or a page that isn't on this site).
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_webhook_payload_includes_source_url_only_when_present() {
		$throttle = 'Gravity_Forms\\Gravity_Forms_Validation_Alerts\\Throttle';
		$event    = array(
			'form_id'          => 1,
			'form_title'       => 'Test Form',
			'page'             => 1,
			'context'          => 'form-submit',
			'time'             => time(),
			'source_url'       => 'https://example.org/contact/',
			'failed_fields'    => array(),
			'submitted_values' => array(),
		);
		$api_event = array_merge( $event, array( 'context' => 'api-submit', 'source_url' => '' ) );

		// A single alert's webhook is scheduled and a digest's is posted inline (the digest
		// already runs in WP-Cron), so send, deliver anything scheduled, and keep what was posted.
		$payload_for = function ( $send ) use ( $throttle ) {
			$payload = null;
			$spy     = function ( $pre, $request ) use ( &$payload ) {
				$payload = json_decode( $request['body'], true );
				return $this->mock_http_response_200();
			};

			add_filter( 'pre_http_request', $spy, 10, 2 );
			$send();
			foreach ( _get_cron_array() as $events ) {
				if ( ! empty( $events[ $throttle::WEBHOOK_SEND_HOOK ] ) ) {
					$args = reset( $events[ $throttle::WEBHOOK_SEND_HOOK ] )['args'];
					$this->addon->dispatcher()->dispatch_scheduled_webhook( $args[0], $args[1] );
				}
			}
			remove_filter( 'pre_http_request', $spy, 10 );
			wp_unschedule_hook( $throttle::WEBHOOK_SEND_HOOK );

			return $payload;
		};

		$destinations = array( 'webhook_url' => 'https://example.com/webhook' );
		$dispatcher   = $this->addon->dispatcher();

		$single = $payload_for( function () use ( $dispatcher, $event, $destinations ) {
			$dispatcher->send_single( $event, $destinations );
		} );
		$this->assertSame( 'https://example.org/contact/', $single['source_url'] );

		$single_api = $payload_for( function () use ( $dispatcher, $api_event, $destinations ) {
			$dispatcher->send_single( $api_event, $destinations );
		} );
		$this->assertArrayNotHasKey( 'source_url', $single_api );

		$digest = $payload_for( function () use ( $dispatcher, $api_event, $event, $destinations ) {
			$dispatcher->send_digest( array( $api_event, $event ), $destinations );
		} );
		$this->assertSame( 'https://example.org/contact/', $digest['last_source_url'] );

		$digest_api = $payload_for( function () use ( $dispatcher, $api_event, $event, $destinations ) {
			$dispatcher->send_digest( array( $event, $api_event ), $destinations );
		} );
		$this->assertArrayNotHasKey( 'last_source_url', $digest_api );
	}

	/**
	 * If WP-Cron refuses the event, the job option must not be left behind.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_failed_webhook_schedule_removes_job_option() {
		global $wpdb;

		$block = function () {
			return new WP_Error( 'blocked', 'Blocked for the test.' );
		};

		add_filter( 'pre_schedule_event', $block );
		$this->addon->dispatcher()->send_single(
			array(
				'form_id'          => 1,
				'form_title'       => 'Test Form',
				'page'             => 1,
				'context'          => 'form-submit',
				'time'             => time(),
				'failed_fields'    => array(),
				'submitted_values' => array(),
			),
			array( 'webhook_url' => 'https://example.com/webhook' )
		);
		remove_filter( 'pre_schedule_event', $block );

		$prefix = \Gravity_Forms\Gravity_Forms_Validation_Alerts\Throttle::WEBHOOK_JOB_OPTION_PREFIX;
		$this->assertSame( '0', $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $prefix ) . '%' ) ) );
	}

	/**
	 * A 429 Retry-After is honored but capped at an hour.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_webhook_429_retry_after_is_capped() {
		$hook = \Gravity_Forms\Gravity_Forms_Validation_Alerts\Throttle::WEBHOOK_SEND_HOOK;
		$mock = function () {
			return array(
				'response' => array(
					'code'    => 429,
					'message' => 'Too Many Requests',
				),
				'body'     => '',
				'headers'  => array( 'retry-after' => '31536000' ),
			);
		};

		add_filter( 'pre_http_request', $mock );
		$this->addon->dispatcher()->dispatch_scheduled_webhook( 'https://example.com/webhook', array( 'event' => 'test' ), array( 'type' => 'single' ), 0 );
		remove_filter( 'pre_http_request', $mock );

		$timestamps = array();
		foreach ( _get_cron_array() as $timestamp => $events ) {
			if ( ! empty( $events[ $hook ] ) ) {
				$timestamps[] = $timestamp;
			}
		}

		$this->assertCount( 1, $timestamps );
		$this->assertLessThanOrEqual( time() + HOUR_IN_SECONDS, $timestamps[0] );

		wp_unschedule_hook( $hook );
	}

	/**
	 * The settings page "Send Test" webhook action should report a dropped status and a
	 * message (not retry) on a permanent failure, since it's a one-off synchronous check.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_send_test_webhook_failure() {
		$hook = \Gravity_Forms\Gravity_Forms_Validation_Alerts\Throttle::WEBHOOK_SEND_HOOK;

		add_filter( 'pre_http_request', array( $this, 'mock_http_response_500' ) );

		$result = $this->addon->dispatcher()->send_test( 'webhook', 'https://example.com/webhook' );

		remove_filter( 'pre_http_request', array( $this, 'mock_http_response_500' ) );

		$this->assertSame( 'dropped', $result['status'] );
		$this->assertNotEmpty( $result['message'] );
		$this->assertEmpty( $this->cron_event_attempts( $hook ), 'Send Test should not schedule a retry on failure.' );
	}

	/**
	 * The webhook "Send Test" result box is a shared node that gets its text/class mutated in
	 * place by AJAX, with no page reload, so a screen reader user needs role="status"
	 * aria-live="polite" on it to hear the outcome; otherwise the update is silent to them even
	 * though it's visually obvious. Covers both the plugin-wide and per-form markup, since
	 * get_form_send_test_markup() is shared by both settings pages.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_webhook_send_test_result_is_an_aria_live_region() {
		$method = new ReflectionMethod( $this->addon, 'get_form_send_test_markup' );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}

		$html = $method->invoke( $this->addon, 'webhook', 'webhook_url' );

		$this->assertStringContainsString( 'class="gfva-send-test-result gfva-send-test-result-webhook-webhook_url"', $html );
		$this->assertStringContainsString( 'role="status"', $html );
		$this->assertStringContainsString( 'aria-live="polite"', $html );
	}

	/**
	 * The status line at the top of the plugin settings page should say plainly when no
	 * alerts will be sent, and when they only cover some forms.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_plugin_settings_status_line_reflects_saved_settings() {
		$method = new ReflectionMethod( $this->addon, 'get_alerts_status_markup' );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}

		$cases = array(
			'alerts are disabled'                  => array( 'email_enabled' => '0', 'webhook_enabled' => '0' ),
			'no form sends alerts. &quot;<a href'  => array( 'email_enabled' => '1', 'email_to' => 'a@example.com', 'default_enabled' => '0' ),
			'no webhook URL here or on any form'   => array( 'webhook_enabled' => '1', 'webhook_url' => '', 'default_enabled' => '1' ),
			'gform-alert--success'                 => array( 'email_enabled' => '1', 'email_to' => 'a@example.com', 'default_enabled' => '1' ),
		);

		foreach ( $cases as $expected => $settings ) {
			$this->addon->update_plugin_settings( $settings );
			$this->assertStringContainsString( $expected, $method->invoke( $this->addon ), $expected );
		}

		// With a form set to Enabled (or with its own webhook URL), those forms do alert.
		GFAPI::add_form( array( 'title' => 'Donate', 'fields' => array(), 'gravityformsvalidationalerts' => array( 'enabled' => '1', 'webhook_url' => 'https://example.com/hook' ) ) );

		$this->addon->update_plugin_settings( array( 'email_enabled' => '1', 'email_to' => 'a@example.com', 'default_enabled' => '0' ) );
		$this->assertStringContainsString( 'only for forms set to &quot;Enabled for this form&quot;', $method->invoke( $this->addon ) );

		$this->addon->update_plugin_settings( array( 'webhook_enabled' => '1', 'webhook_url' => '', 'default_enabled' => '1' ) );
		$this->assertStringContainsString( 'only for forms with their own webhook URL', $method->invoke( $this->addon ) );
	}

	/**
	 * @since 0.1.0-alpha.1
	 *
	 * @return array[] Each row: webhook URL, expected detected service slug ('' for none).
	 */
	public function known_webhook_service_urls() {
		return array(
			'discord'                 => array( 'https://discord.com/api/webhooks/123/abc', 'discord' ),
			'discord subdomain'       => array( 'https://ptb.discord.com/api/webhooks/123/abc', 'discord' ),
			'slack'                   => array( 'https://hooks.slack.com/services/T0/B0/xyz', 'slack' ),
			'ntfy'                    => array( 'https://ntfy.sh/my-topic', 'ntfy' ),
			'google chat'             => array( 'https://chat.googleapis.com/v1/spaces/AAA/messages', 'google_chat' ),
			'teams workflow'          => array( 'https://prod-01.westus.logic.azure.com/workflows/abc123', 'teams' ),
			'teams wrong path'        => array( 'https://prod-01.westus.logic.azure.com/other/abc123', '' ),
			'lookalike host suffix'   => array( 'https://evil-discord.com.attacker.net/webhooks/1', '' ),
			'generic webhook'         => array( 'https://example.com/webhooks/validation-alerts', '' ),
			'blank'                   => array( '', '' ),
		);
	}

	/**
	 * @since 0.1.0-alpha.1
	 *
	 * @dataProvider known_webhook_service_urls
	 *
	 * @param string $url      Webhook URL under test.
	 * @param string $expected Expected service slug.
	 */
	public function test_detect_known_webhook_service( $url, $expected ) {
		$method = new ReflectionMethod( $this->addon, 'detect_known_webhook_service' );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}

		$this->assertSame( $expected, $method->invoke( $this->addon, $url ) );
	}

	/**
	 * @since 0.1.0-alpha.1
	 *
	 * @return array[] Each row: plugin settings, expected visible, expected blocked_label,
	 *                 expected carrier_label (all '' when not applicable).
	 */
	public function submitted_values_visibility_cases() {
		return array(
			'both channels disabled'                      => array(
				array( 'email_enabled' => '0', 'webhook_enabled' => '0' ),
				false,
				'',
				'',
			),
			'both enabled, neither digest'                 => array(
				array( 'email_enabled' => '1', 'webhook_enabled' => '1', 'email_throttle_mode' => 'rate_limit', 'webhook_throttle_mode' => 'immediate' ),
				true,
				'',
				'',
			),
			'email digest, webhook disabled (none can carry)' => array(
				array( 'email_enabled' => '1', 'webhook_enabled' => '0', 'email_throttle_mode' => 'digest' ),
				false,
				'',
				'',
			),
			'both channels digest (none can carry)'        => array(
				array( 'email_enabled' => '1', 'webhook_enabled' => '1', 'email_throttle_mode' => 'digest', 'webhook_throttle_mode' => 'digest' ),
				false,
				'',
				'',
			),
			'email digest, webhook not digest (partial)'   => array(
				array( 'email_enabled' => '1', 'webhook_enabled' => '1', 'email_throttle_mode' => 'digest', 'webhook_throttle_mode' => 'rate_limit' ),
				true,
				'Email Alert Frequency',
				'webhook',
			),
			'webhook digest, email not digest (partial)'   => array(
				array( 'email_enabled' => '1', 'webhook_enabled' => '1', 'email_throttle_mode' => 'rate_limit', 'webhook_throttle_mode' => 'digest' ),
				true,
				'Webhook Alert Frequency',
				'email',
			),
		);
	}

	/**
	 * The per-form "Submitted Values" section must be hidden entirely whenever neither
	 * enabled channel can ever carry submitted values (disabled, Digest mode, or a mix),
	 * since showing the field checklist in that case would be misleading rather than just
	 * under-explained. When exactly one enabled channel is blocked by Digest mode and the
	 * other can still carry values, the section stays visible, names the blocked channel,
	 * and names the other channel as the one that will still receive values.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @dataProvider submitted_values_visibility_cases
	 *
	 * @param array  $settings          Plugin settings to store before checking.
	 * @param bool   $expected_visible  Expected 'visible' value.
	 * @param string $expected_blocked  Expected 'blocked_label' value ('' for none).
	 * @param string $expected_carrier  Expected 'carrier_label' value ('' for none).
	 */
	public function test_submitted_values_visibility( $settings, $expected_visible, $expected_blocked, $expected_carrier ) {
		// update_plugin_settings() (not a raw update_option()) is required here: GFAddOn
		// caches get_plugin_settings() in a static array per slug, so a bare update_option()
		// after the first read in this test run would be invisible to get_plugin_setting().
		$this->addon->update_plugin_settings( $settings );

		$method = new ReflectionMethod( $this->addon, 'get_submitted_values_visibility' );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}

		$result = $method->invoke( $this->addon );

		$this->assertSame( $expected_visible, $result['visible'] );
		$this->assertSame( $expected_blocked, $result['blocked_label'] );
		$this->assertSame( $expected_carrier, $result['carrier_label'] );
	}

	/**
	 * @since 0.1.0-alpha.1
	 */
	public function test_webhook_service_notice_names_the_service_and_filter() {
		$method = new ReflectionMethod( $this->addon, 'get_webhook_service_notice_markup' );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}

		$html = $method->invoke( $this->addon, 'https://discord.com/api/webhooks/123/abc' );

		$this->assertStringContainsString( 'Discord', $html );
		$this->assertStringContainsString( 'gform_validationalerts_webhook_payload', $html );
		$this->assertStringNotContainsString( 'href=', $html, 'No link until the add-on has a published docs page.' );
	}

	/**
	 * @since 0.1.0-alpha.1
	 */
	public function test_webhook_service_notice_is_blank_for_unknown_url() {
		$method = new ReflectionMethod( $this->addon, 'get_webhook_service_notice_markup' );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}

		$this->assertSame( '', $method->invoke( $this->addon, 'https://example.com/webhooks/validation-alerts' ) );
	}

	/**
	 * @since 0.1.0-alpha.1
	 */
	public function test_log_guidance_adds_filter_pointer_for_unmatched_webhook_url() {
		$method = new ReflectionMethod( $this->addon, 'get_log_guidance_html' );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}

		$html = $method->invoke( $this->addon, 'https://example.com/my-own-endpoint' );

		$this->assertStringContainsString( 'gform_validationalerts_webhook_payload', $html );
		$this->assertStringContainsString( 'gform_validationalerts_webhook_args', $html );
	}

	/**
	 * @since 0.1.0-alpha.1
	 */
	public function test_log_guidance_adds_filter_pointer_for_known_service_url() {
		$method = new ReflectionMethod( $this->addon, 'get_log_guidance_html' );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}

		// A known service's inline notice only shows for a saved URL, so the failure message
		// must carry the pointer for one typed in and tested before saving.
		$html = $method->invoke( $this->addon, 'https://discord.com/api/webhooks/1/2' );

		$this->assertStringContainsString( 'gform_validationalerts_webhook_payload', $html );
	}

	/**
	 * Each override toggle on the form tab shows the global default it would replace.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_override_toggles_show_the_default_destination() {
		$this->addon->update_plugin_settings(
			array(
				'email_enabled'   => '1',
				'email_to'        => 'global@example.com',
				'webhook_enabled' => '1',
				'webhook_url'     => 'https://example.com/global-webhook',
			)
		);

		$fields = wp_list_pluck( $this->addon->form_settings_fields( array( 'id' => 1, 'title' => 'Contact', 'fields' => array() ) ), 'fields' );
		$fields = array_column( call_user_func_array( 'array_merge', $fields ), null, 'name' );

		$this->assertSame( 'Default: global@example.com', $fields['override_email']['description'] );
		$this->assertSame( 'Default: https://example.com/global-webhook', $fields['override_webhook']['description'] );
	}

	/**
	 * @since 0.1.0-alpha.1
	 */
	public function test_log_guidance_omits_filter_pointer_for_email_test() {
		$method = new ReflectionMethod( $this->addon, 'get_log_guidance_html' );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}

		$html = $method->invoke( $this->addon, null );

		$this->assertStringNotContainsString( 'gform_validationalerts_webhook_payload', $html );
	}

	/**
	 * @since 0.1.0-alpha.1
	 *
	 * @return array A sample event record and matching alert context.
	 */
	private function sample_single_event() {
		$event = array(
			'form_id'          => 12,
			'form_title'       => 'Contact',
			'page'             => 1,
			'context'          => 'form-submit',
			'time'             => time(),
			'failed_fields'    => array(
				array( 'id' => 3, 'label' => 'Email', 'message' => 'Please enter a valid email address.' ),
			),
			'submitted_values' => array(),
		);

		return array( $event, array( 'type' => 'single', 'event' => $event, 'suppressed' => 0 ) );
	}

	/**
	 * Builds the HTML + text bodies for the sample single event via
	 * Alert_Dispatcher::get_single_email_body(), accessed through reflection
	 * since it's private.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param array $event      The event record.
	 * @param int   $suppressed Number of suppressed alerts.
	 * @param array $alert      The alert context.
	 *
	 * @return array { @type string $html @type string $text }
	 */
	private function build_single_email_body( $event, $suppressed, $alert ) {
		$method = new ReflectionMethod( $this->addon->dispatcher(), 'get_single_email_body' );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}

		return $method->invoke( $this->addon->dispatcher(), $event, $suppressed, $alert );
	}

	/**
	 * Builds the HTML + text bodies for a sample digest via
	 * Alert_Dispatcher::get_digest_email_body(), accessed through reflection
	 * since it's private.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @return array { @type string $html @type string $text }
	 */
	private function build_digest_email_body() {
		list( $event, ) = $this->sample_single_event();
		$events         = array( $event );
		$fields         = array(
			array( 'id' => 3, 'label' => 'Email', 'count' => 1, 'last_message' => 'Please enter a valid email address.' ),
		);
		$period         = array( $event['time'] - 3600, $event['time'] );
		$alert          = array( 'type' => 'digest', 'events' => $events, 'fields' => $fields, 'period' => $period, 'overflow' => 0 );

		$method = new ReflectionMethod( $this->addon->dispatcher(), 'get_digest_email_body' );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}

		return $method->invoke( $this->addon->dispatcher(), $event, $events, $fields, $period, 0, $alert );
	}

	/**
	 * The "Modern" template should render a well-formed HTML email plus a
	 * plain-text alternative containing the same key facts.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_single_email_body_renders_html_and_text() {
		list( $event, $alert ) = $this->sample_single_event();
		$body                  = $this->build_single_email_body( $event, 0, $alert );

		$this->assertStringContainsString( '<!DOCTYPE html>', $body['html'] );
		$this->assertStringContainsString( 'Contact', $body['html'] );
		$this->assertStringContainsString( 'Email', $body['html'] );
		$this->assertStringContainsString( 'Contact', $body['text'] );
		$this->assertStringContainsString( 'Email', $body['text'] );
		$this->assertStringNotContainsString( '<!DOCTYPE', $body['text'] );
	}

	/**
	 * @since 0.1.0-alpha.1
	 */
	public function test_digest_email_body_renders_html_and_text() {
		$body = $this->build_digest_email_body();

		$this->assertStringContainsString( '<!DOCTYPE html>', $body['html'] );
		$this->assertStringContainsString( 'Contact', $body['html'] );
		$this->assertStringContainsString( 'Contact', $body['text'] );
		$this->assertMatchesRegularExpression( '/recipient for the <strong>[^<]+<\/strong> form\./', $body['html'] );
		$this->assertMatchesRegularExpression( '/recipient for the [^<\n]+ form\./', $body['text'] );
		$this->assertStringContainsString( "To stop receiving these alerts, contact this site's administrator.", $body['text'] );
	}

	/**
	 * A single-page form's alert leaves out "Page:" (always 1), and a multi-line submitted
	 * value stays indented inside its list item in the plain-text body.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_single_email_omits_page_and_indents_multiline_values() {
		list( $event, $alert )     = $this->sample_single_event();
		$event['submitted_values'] = array(
			array( 'id' => '7', 'label' => 'Message', 'value' => "First line\r\nSecond line" ),
		);
		$body                      = $this->build_single_email_body( $event, 0, $alert );

		$this->assertStringNotContainsString( 'Page:', $body['text'] );
		$this->assertStringNotContainsString( 'Page:', $body['html'] );
		$this->assertStringContainsString( "- Message: First line\n  Second line", $body['text'] );
	}

	/**
	 * A failed field's submitted value should sit next to its error, other values in their
	 * own list, and the email should link to the form editor, not a preview or the entries
	 * list (a failed submission never creates an entry).
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_single_email_shows_entered_value_and_form_links() {
		list( $event, $alert )     = $this->sample_single_event();
		$event['submitted_values'] = array(
			array( 'id' => '1', 'label' => 'Name', 'value' => 'Jordan' ),
			array( 'id' => '3', 'label' => 'Email', 'value' => 'jordan@example' ),
		);
		$body                      = $this->build_single_email_body( $event, 0, $alert );

		$this->assertStringContainsString( 'Please enter a valid email address. (Entered: jordan@example)', $body['text'] );
		$this->assertStringContainsString( "Other submitted values:\n- Name: Jordan\n", $body['text'] );
		$this->assertStringContainsString( 'page=gf_edit_forms&#038;id=12', $body['html'] );
		$this->assertStringNotContainsString( 'gf_page=preview', $body['html'] );
		$this->assertStringNotContainsString( 'gf_page=preview', $body['text'] );
		$this->assertMatchesRegularExpression( '/recipient for the <strong>[^<]+<\/strong> form\./', $body['html'] );
		$this->assertMatchesRegularExpression( '/recipient for the [^<\n]+ form\./', $body['text'] );
		$this->assertStringContainsString( "To stop receiving these alerts, contact this site's administrator.", $body['text'] );
		$this->assertStringContainsString( 'subview=gravityformsvalidationalerts&#038;id=12', $body['html'] );
		$this->assertStringContainsString( 'Frequency: ', $body['text'] );
		$this->assertStringContainsString( 'Change frequency for all forms: ', $body['text'] );
		$this->assertStringNotContainsString( 'gf_entries', $body['html'] );
	}

	/**
	 * Digest fields should be sorted by failure count, highest first, and a field that
	 * failed on every submission should be named in the email.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_digest_sorts_fields_and_names_field_failing_every_time() {
		list( $event, ) = $this->sample_single_event();
		$phone          = array( 'id' => 5, 'label' => 'Phone', 'message' => 'This field is required.' );
		$email          = $event['failed_fields'][0];
		$events         = array( $event, $event, $event );

		$events[0]['failed_fields'] = array( $phone, $email );

		$aggregate = new ReflectionMethod( $this->addon->dispatcher(), 'aggregate_fields' );
		if ( PHP_VERSION_ID < 80100 ) {
			$aggregate->setAccessible( true );
		}
		$fields = $aggregate->invoke( $this->addon->dispatcher(), $events );

		$this->assertSame( array( 'Email', 'Phone' ), array_column( array_values( $fields ), 'label' ) );

		$method = new ReflectionMethod( $this->addon->dispatcher(), 'get_digest_email_body' );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}
		$period = array( $event['time'] - 60, $event['time'] );
		$body   = $method->invoke( $this->addon->dispatcher(), $event, $events, $fields, $period, 0, array( 'type' => 'digest' ) );

		$this->assertStringContainsString( 'All 3 submissions failed on Email.', $body['text'] );
	}

	/**
	 * A form-submit event's source page and the opt-in IP address sit with the time, before
	 * the failed fields, in both bodies. The footer is only about the recipient's alerts.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_single_email_footer_shows_source_url_only() {
		list( $event, $alert ) = $this->sample_single_event();
		$event['source_url']   = 'https://example.com/contact-us/';

		$event['ip']           = '203.0.113.42';

		$body   = $this->build_single_email_body( $event, 0, $alert );
		$footer = substr( $body['html'], strpos( $body['html'], 'You received this alert' ) );

		$this->assertMatchesRegularExpression( '/<strong>Submitted from:<\/strong> <a href="https:\/\/example\.com\/contact-us\/"/', $body['html'] );
		$this->assertStringContainsString( '<strong>IP address:</strong> 203.0.113.42', $body['html'] );
		$this->assertLessThan( strpos( $body['html'], 'Fields that failed validation' ), strpos( $body['html'], 'Submitted from:' ) );
		$this->assertStringNotContainsString( 'Submitted from', $footer );
		$this->assertStringNotContainsString( '203.0.113.42', $footer );
		$this->assertMatchesRegularExpression( "/^Time: .+\nSubmitted from: https:\/\/example\.com\/contact-us\/\nIP address: 203\.0\.113\.42\n\n/m", $body['text'] );
		$this->assertStringContainsString( "\n\nYou received this alert", $body['text'] );
	}

	/**
	 * A form-submit event with no source page (not on this site, or only the admin-ajax.php
	 * endpoint) shows no "Submitted from" row and no bare site URL in its place.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_single_email_omits_source_row_when_source_url_absent() {
		list( $event, $alert ) = $this->sample_single_event();
		unset( $event['source_url'] );

		$body = $this->build_single_email_body( $event, 0, $alert );

		$this->assertStringNotContainsString( 'Submitted from', $body['html'] );
		$this->assertStringNotContainsString( 'Submitted from', $body['text'] );
		$this->assertStringNotContainsString( '>' . esc_html( home_url( '/' ) ) . '<', $body['html'] );
		$this->assertStringNotContainsString( "\n" . home_url( '/' ) . "\n", $body['text'] . "\n" );
	}

	/**
	 * A digest shows where its most recent failure came from, with the period: "Last
	 * submitted from: Gravity Forms API" for an API submission, and the last IP address.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_digest_shows_last_source_and_ip_with_the_period() {
		list( $event, ) = $this->sample_single_event();
		$event['context'] = 'api-submit';
		$event['ip']      = '203.0.113.42';
		$fields           = array(
			array( 'id' => 3, 'label' => 'Email', 'count' => 1, 'last_message' => 'Please enter a valid email address.' ),
		);
		$period           = array( $event['time'] - 3600, $event['time'] );

		$method = new ReflectionMethod( $this->addon->dispatcher(), 'get_digest_email_body' );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}
		$body = $method->invoke( $this->addon->dispatcher(), $event, array( $event ), $fields, $period, 0, array( 'type' => 'digest' ) );

		$this->assertStringContainsString( '<strong>Last submitted from:</strong> Gravity Forms API', $body['html'] );
		$this->assertStringContainsString( '<strong>Last IP address:</strong> 203.0.113.42', $body['html'] );
		$this->assertMatchesRegularExpression( "/^Period: .+\nLast submitted from: Gravity Forms API\nLast IP address: 203\.0\.113\.42\n\n/m", $body['text'] );
	}

	/**
	 * A Send Test has no form, so it has no footer: no recipient notice, no links to change
	 * alerts, and no empty footer row.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_send_test_email_has_no_footer() {
		list( $event, $alert ) = $this->sample_single_event();
		$alert['test']         = true;

		$body = $this->build_single_email_body( $event, 0, $alert );

		$this->assertStringNotContainsString( 'You received this alert', $body['html'] );
		$this->assertStringNotContainsString( 'padding:16px 24px;border-top', $body['html'] );
		$this->assertStringNotContainsString( 'You received this alert', $body['text'] );
		$this->assertSame( rtrim( $body['text'] ), $body['text'] );
	}

	/**
	 * An api-submit event (REST API, GF_API::submit_form(), etc.) has no
	 * meaningful source page — get_current_page_url() would just return the
	 * API endpoint itself — so "Submitted from" names the Gravity Forms API
	 * instead of linking to a page.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_single_email_footer_shows_api_notice_for_api_submit() {
		list( $event, $alert ) = $this->sample_single_event();
		$event['context']      = 'api-submit';
		// A real api-submit event never has a source_url (class-gf-validationalerts.php's
		// build_event() only sets it for form-submit), but assert the footer ignores one
		// even if a filter added it, since there's still no real page it came from.
		$event['source_url']   = 'https://example.com/should-be-ignored/';

		$body = $this->build_single_email_body( $event, 0, $alert );

		$this->assertStringContainsString( '<strong>Submitted from:</strong> Gravity Forms API', $body['html'] );
		$this->assertStringContainsString( 'Submitted from: Gravity Forms API', $body['text'] );
		$this->assertStringNotContainsString( 'https://example.com/should-be-ignored/', $body['html'] );
		$this->assertStringNotContainsString( 'https://example.com/should-be-ignored/', $body['text'] );
	}

	/**
	 * The IP address line is opt-in: it only appears in the alert body when the
	 * event carries a non-empty 'ip' (i.e. the form's "Include the visitor IP
	 * address" setting was on when build_event() ran), and never otherwise.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_single_email_shows_ip_only_when_present() {
		list( $event, $alert ) = $this->sample_single_event();
		$event['ip']            = '203.0.113.42';

		$body = $this->build_single_email_body( $event, 0, $alert );

		$this->assertStringContainsString( '203.0.113.42', $body['html'] );
		$this->assertStringContainsString( '203.0.113.42', $body['text'] );

		list( $event_without_ip, $alert_without_ip ) = $this->sample_single_event();
		$body_without_ip                             = $this->build_single_email_body( $event_without_ip, 0, $alert_without_ip );

		$this->assertStringNotContainsString( 'IP address', $body_without_ip['html'] );
		$this->assertStringNotContainsString( 'IP address', $body_without_ip['text'] );
	}

	/**
	 * A field label/message or submitted value containing markup must come out
	 * HTML-entity-escaped in the rendered HTML body — this is the regression
	 * guard for Alert_Dispatcher building $vars with raw values and the Modern
	 * template escaping them at output time.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_single_email_html_escapes_hostile_field_values() {
		list( $event, $alert ) = $this->sample_single_event();

		$event['failed_fields']    = array(
			array( 'id' => 3, 'label' => '<script>alert(1)</script>', 'message' => 'Say "hi" & bye' ),
		);
		$event['submitted_values'] = array(
			array( 'id' => 1, 'label' => 'Name', 'value' => '<script>alert(2)</script>' ),
		);

		$body = $this->build_single_email_body( $event, 0, $alert );

		$this->assertStringNotContainsString( '<script>', $body['html'] );
		$this->assertStringContainsString( '&lt;script&gt;', $body['html'] );
	}

	/**
	 * gform_validationalerts_email_template_vars should be able to adjust the
	 * data handed to the template before it renders.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_email_template_vars_filter_can_adjust_data() {
		list( $event, $alert ) = $this->sample_single_event();

		$filter = function ( $vars ) {
			$vars['heading'] = 'Custom heading from filter';
			return $vars;
		};

		add_filter( 'gform_validationalerts_email_template_vars', $filter );
		$body = $this->build_single_email_body( $event, 0, $alert );
		remove_filter( 'gform_validationalerts_email_template_vars', $filter );

		$this->assertStringContainsString( 'Custom heading from filter', $body['html'] );
	}

	/**
	 * gform_validationalerts_email_rendered_body should be able to override the
	 * rendered HTML outright, distinct from the existing gform_validationalerts_email_body.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_email_rendered_body_filter_can_override_output() {
		list( $event, $alert ) = $this->sample_single_event();

		$filter = function () {
			return '<p>totally custom body</p>';
		};

		add_filter( 'gform_validationalerts_email_rendered_body', $filter );
		$body = $this->build_single_email_body( $event, 0, $alert );
		remove_filter( 'gform_validationalerts_email_rendered_body', $filter );

		$this->assertSame( '<p>totally custom body</p>', $body['html'] );
	}

	/**
	 * gform_validationalerts_email_text_body should be able to override the
	 * plain-text alternative part.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_email_text_body_filter_can_override_output() {
		list( $event, $alert ) = $this->sample_single_event();

		$filter = function () {
			return 'totally custom text';
		};

		add_filter( 'gform_validationalerts_email_text_body', $filter );
		$body = $this->build_single_email_body( $event, 0, $alert );
		remove_filter( 'gform_validationalerts_email_text_body', $filter );

		$this->assertSame( 'totally custom text', $body['text'] );
	}

	/**
	 * gform_validationalerts_email_colors should be able to override the
	 * template's color palette with a valid hex value.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_email_colors_filter_overrides_palette() {
		list( $event, $alert ) = $this->sample_single_event();

		$filter = function ( $colors ) {
			$colors['primary'] = '#010101';
			return $colors;
		};

		add_filter( 'gform_validationalerts_email_colors', $filter );
		$body = $this->build_single_email_body( $event, 0, $alert );
		remove_filter( 'gform_validationalerts_email_colors', $filter );

		$this->assertStringContainsString( '#010101', $body['html'] );
	}

	/**
	 * A gform_validationalerts_email_colors filter returning something that
	 * isn't a valid hex color must fall back to the default for that key, since
	 * the value is echoed directly into an inline style="" attribute.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_email_colors_filter_invalid_value_falls_back_to_default() {
		list( $event, $alert ) = $this->sample_single_event();

		$filter = function ( $colors ) {
			$colors['primary'] = 'red; background-image:url(javascript:alert(1))';
			return $colors;
		};

		add_filter( 'gform_validationalerts_email_colors', $filter );
		$body = $this->build_single_email_body( $event, 0, $alert );
		remove_filter( 'gform_validationalerts_email_colors', $filter );

		$this->assertStringNotContainsString( 'javascript:', $body['html'] );
		$this->assertStringContainsString( '#204ce5', $body['html'] );
	}

	/**
	 * A theme file at wp-content/themes/{theme}/gravityformsvalidationalerts/templates/modern/single.php
	 * should be used in preference to the bundled template.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_theme_override_template_is_preferred_over_bundled() {
		$dir = get_stylesheet_directory() . '/gravityformsvalidationalerts/templates/modern';

		if ( ! is_dir( $dir ) && ! mkdir( $dir, 0777, true ) && ! is_dir( $dir ) ) {
			$this->fail( 'Could not create test theme directory: ' . $dir );
		}

		file_put_contents( $dir . '/single.php', '<?php echo "theme override marker"; ?>' );

		list( $event, $alert ) = $this->sample_single_event();
		$body                  = $this->build_single_email_body( $event, 0, $alert );

		unlink( $dir . '/single.php' );

		$this->assertSame( 'theme override marker', $body['html'] );
	}

	/**
	 * gform_validationalerts_email_template_path should load a custom file when
	 * it resolves inside wp-content.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_email_template_path_filter_loads_custom_file_inside_wp_content() {
		$custom_path = WP_CONTENT_DIR . '/gfva-test-custom-single.php';
		file_put_contents( $custom_path, '<?php echo "custom path marker"; ?>' );

		$filter = function () use ( $custom_path ) {
			return $custom_path;
		};

		add_filter( 'gform_validationalerts_email_template_path', $filter );
		list( $event, $alert ) = $this->sample_single_event();
		$body                  = $this->build_single_email_body( $event, 0, $alert );
		remove_filter( 'gform_validationalerts_email_template_path', $filter );

		unlink( $custom_path );

		$this->assertSame( 'custom path marker', $body['html'] );
	}

	/**
	 * gform_validationalerts_email_template_path must not be used if it resolves
	 * outside wp-content (e.g. a path-traversal attempt) — the renderer should
	 * fall back to the bundled template instead of including it.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_email_template_path_filter_rejects_path_outside_wp_content() {
		$filter = function () {
			return '/etc/passwd';
		};

		add_filter( 'gform_validationalerts_email_template_path', $filter );
		list( $event, $alert ) = $this->sample_single_event();
		$body                  = $this->build_single_email_body( $event, 0, $alert );
		remove_filter( 'gform_validationalerts_email_template_path', $filter );

		$this->assertStringContainsString( '<!DOCTYPE html>', $body['html'] );
	}

	/**
	 * The existing gform_validationalerts_email_subject/_body/_from/_from_name
	 * filters must keep firing unchanged now that the body is built via
	 * Email_Renderer instead of inline string concatenation.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_existing_email_filters_still_fire() {
		$subject_filter = function ( $subject ) {
			return $subject . ' [filtered]';
		};
		$body_filter    = function ( $body ) {
			return $body . '<!-- filtered -->';
		};

		reset_phpmailer_instance();

		add_filter( 'gform_validationalerts_email_subject', $subject_filter );
		add_filter( 'gform_validationalerts_email_body', $body_filter );

		$result = $this->addon->dispatcher()->send_test( 'email', array( 'test@example.com' ) );

		remove_filter( 'gform_validationalerts_email_subject', $subject_filter );
		remove_filter( 'gform_validationalerts_email_body', $body_filter );

		$mailer = tests_retrieve_phpmailer_instance();
		$sent   = $mailer->get_sent( 0 );

		$this->assertSame( 'success', $result['status'] );
		$this->assertStringContainsString( '[filtered]', $sent->subject );
		$this->assertStringContainsString( 'filtered -->', $sent->body );
	}

	/**
	 * A sent alert email must be a genuine multipart/alternative message (an
	 * HTML part plus a plain-text AltBody), not HTML-only — HTML-only trips
	 * SpamAssassin's MIME_HTML_ONLY rule and leaves plain-text clients with
	 * nothing to render.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_single_email_is_multipart_alternative() {
		reset_phpmailer_instance();

		$result = $this->addon->dispatcher()->send_test( 'email', array( 'test@example.com' ) );

		$mailer = tests_retrieve_phpmailer_instance();
		$sent   = $mailer->get_sent( 0 );

		$this->assertSame( 'success', $result['status'] );
		$this->assertNotFalse( $sent );
		$this->assertStringContainsString( 'multipart/alternative', $sent->header . $sent->body );
		$this->assertStringContainsString( 'text/plain', $sent->body );
		$this->assertStringContainsString( 'text/html', $sent->body );
	}

	/**
	 * The Send Test email must read as a test, not as a real failure: its heading says
	 * so, and it has no link to form ID 0's (nonexistent) entries page.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_send_test_email_reads_as_a_test() {
		reset_phpmailer_instance();

		$this->addon->dispatcher()->send_test( 'email', array( 'test@example.com' ) );

		$sent = tests_retrieve_phpmailer_instance()->get_sent( 0 );

		$this->assertNotFalse( $sent );
		$this->assertStringContainsString( 'Test alert from', $sent->body );
		$this->assertStringNotContainsString( 'Validation failure:', $sent->body );
		$this->assertStringNotContainsString( 'gf_edit_forms', $sent->body );
		$this->assertStringNotContainsString( 'Validation Alerts recipient', $sent->body );
	}

	/**
	 * Send Test ignores every on/off setting, so the test email says when the saved settings
	 * send no real alerts, and stays quiet when they do.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_send_test_email_warns_when_no_real_alerts_are_sent() {
		$this->addon->update_plugin_settings( array( 'email_enabled' => '0', 'webhook_enabled' => '0' ) );
		reset_phpmailer_instance();
		$this->addon->dispatcher()->send_test( 'email', array( 'test@example.com' ) );
		$body = tests_retrieve_phpmailer_instance()->get_sent( 0 )->body;
		$this->assertStringContainsString( 'Saved settings: alerts are disabled.', $body, 'The reason nothing real is sent.' );
		$this->assertMatchesRegularExpression( '/display:none[^>]*>Saved settings: alerts are disabled\./', $body, 'The inbox preview says it too.' );

		$this->addon->update_plugin_settings( array( 'email_enabled' => '1', 'email_to' => 'a@example.com', 'default_enabled' => '1' ) );
		reset_phpmailer_instance();
		$this->addon->dispatcher()->send_test( 'email', array( 'test@example.com' ) );
		$body = tests_retrieve_phpmailer_instance()->get_sent( 0 )->body;
		$this->assertStringNotContainsString( 'Saved settings:', $body );
		$this->assertMatchesRegularExpression( '/display:none[^>]*>This is a test to confirm/', $body, 'A test\'s preview is its intro, not the sample field.' );
	}

	/**
	 * Short-circuits wp_safe_remote_post() with a canned 200 response.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @return array
	 */
	public function mock_http_response_200() {
		return array(
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'body'     => '',
			'headers'  => array(),
		);
	}

	/**
	 * Short-circuits wp_safe_remote_post() with a canned 500 response.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @return array
	 */
	public function mock_http_response_500() {
		return array(
			'response' => array(
				'code'    => 500,
				'message' => 'Internal Server Error',
			),
			'body'     => '',
			'headers'  => array(),
		);
	}

	/**
	 * Short-circuits wp_safe_remote_post() with a canned 404 response.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @return array
	 */
	public function mock_http_response_404() {
		return array(
			'response' => array(
				'code'    => 404,
				'message' => 'Not Found',
			),
			'body'     => '',
			'headers'  => array(),
		);
	}

	/**
	 * Returns the attempt number of every event scheduled for a hook: the 2nd arg (after the
	 * job option name), or the 4th for events scheduled in the legacy format.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param string $hook The cron hook name.
	 *
	 * @return array
	 */
	private function cron_event_attempts( $hook ) {
		$attempts = array();

		foreach ( _get_cron_array() as $events ) {
			if ( empty( $events[ $hook ] ) ) {
				continue;
			}

			foreach ( $events[ $hook ] as $scheduled ) {
				$args       = $scheduled['args'];
				$attempts[] = isset( $args[3] ) ? $args[3] : ( isset( $args[1] ) && is_int( $args[1] ) ? $args[1] : 0 );
			}
		}

		return $attempts;
	}

	/**
	 * Whether a cron event for the given hook exists, regardless of its scheduled args.
	 *
	 * wp_next_scheduled() only matches events scheduled with identical args, which is no use
	 * here since the webhook payload (containing the current timestamp) is never identical
	 * between calls.
	 *
	 * @since 0.1.0-alpha.1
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
	/**
	 * Builds a 3-page form and runs build_event() with the given source/target pages.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param int $source_page The page submitted from.
	 * @param int $target_page The page being moved to (0 = final submit).
	 *
	 * @return string[] Submitted value labels.
	 */
	private function get_submitted_value_labels( $source_page, $target_page ) {
		$form_id = 9901;
		$fields  = array(
			array( 'type' => 'text', 'id' => 1, 'label' => 'Course', 'pageNumber' => 1 ),
			array( 'type' => 'text', 'id' => 2, 'label' => 'Nickname', 'pageNumber' => 1 ),
			array( 'type' => 'total', 'id' => 7, 'label' => 'Total', 'pageNumber' => 1 ),
			array(
				'type'             => 'text',
				'id'               => 5,
				'label'            => 'Hidden',
				'pageNumber'       => 1,
				'conditionalLogic' => array(
					'actionType' => 'show',
					'logicType'  => 'all',
					'rules'      => array( array( 'fieldId' => '2', 'operator' => 'is', 'value' => 'nope' ) ),
				),
			),
			array( 'type' => 'page', 'id' => 8, 'pageNumber' => 2 ),
			array(
				'type'       => 'address',
				'id'         => 3,
				'label'      => 'Address',
				'pageNumber' => 2,
				'inputs'     => array(
					array( 'id' => '3.1', 'label' => 'Street' ),
					array( 'id' => '3.4', 'label' => 'State' ),
					array( 'id' => '3.6', 'label' => 'Country' ),
				),
			),
			array( 'type' => 'page', 'id' => 10, 'pageNumber' => 3 ),
			array( 'type' => 'text', 'id' => 12, 'label' => 'Notes', 'pageNumber' => 3 ),
		);

		$form     = array(
			'id'     => $form_id,
			'title'  => 'Multi-page',
			'fields' => array(),
		);
		$settings = array( 'include_values' => '1' );
		foreach ( $fields as $props ) {
			$field                                     = GF_Fields::create( $props + array( 'formId' => $form_id ) );
			$form['fields'][]                          = $field;
			$settings[ 'value_field_' . $props['id'] ] = '1';
		}
		$form['fields'][0]->failed_validation = true;

		$event = $this->run_build_event(
			$form,
			$settings,
			array(
				"is_submit_{$form_id}"                => '1',
				"gform_source_page_number_{$form_id}" => (string) $source_page,
				"gform_target_page_number_{$form_id}" => (string) $target_page,
				'input_2'                             => 'Sailor',
				'input_7'                             => '0',
				'input_5'                             => 'should not appear',
				'input_3_4'                           => 'Illinois',
				'input_3_6'                           => 'United States',
				'input_12'                            => 'Later page',
			)
		);

		return wp_list_pluck( $event['submitted_values'], 'label' );
	}

	/**
	 * Card fields from payment add-ons (Square, Stripe, etc.) are never offered in the
	 * submitted-values checklist, and never included even when a saved setting selects them.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_payment_add_on_card_fields_are_excluded_from_submitted_values() {
		$form_id = 9911;
		$name    = GF_Fields::create( array( 'type' => 'text', 'id' => 1, 'label' => 'Name', 'formId' => $form_id ) );
		$square  = GF_Fields::create( array( 'type' => 'square_creditcard', 'id' => 14, 'label' => 'Credit Card', 'formId' => $form_id ) );
		$stripe  = GF_Fields::create( array( 'type' => 'stripe_creditcard', 'id' => 15, 'label' => 'Card', 'formId' => $form_id ) );
		$form    = array( 'id' => $form_id, 'title' => 'Join', 'fields' => array( $name, $square, $stripe ) );

		$method = new ReflectionMethod( $this->addon, 'get_value_field_choices' );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}
		$choices = wp_list_pluck( $method->invoke( $this->addon, $form ), 'name' );

		$this->assertContains( 'value_field_1', $choices );
		$this->assertNotContains( 'value_field_14', $choices );
		$this->assertNotContains( 'value_field_15', $choices );

		$name->failed_validation = true;
		$event                   = $this->run_build_event(
			$form,
			array( 'include_values' => '1', 'value_field_1' => '1', 'value_field_14' => '1', 'value_field_15' => '1' ),
			array( "is_submit_{$form_id}" => '1', 'input_1' => 'Pat', 'input_14_1' => 'XXXXXXXXXXXX1111', 'input_14_2' => 'Visa', 'input_14_3' => 'Pat Tester' )
		);

		$this->assertSame( array( 'Name' ), wp_list_pluck( $event['submitted_values'], 'label' ) );
	}

	/**
	 * build_event() records email-only hints for failures a form setting likely caused:
	 * No Duplicates on a field with a value, a payment field, or no field flagged at all.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_build_event_records_likely_cause_hints() {
		$form_id = 9910;
		$level   = GF_Fields::create( array( 'type' => 'text', 'id' => 1, 'label' => 'Membership Level', 'noDuplicates' => true, 'formId' => $form_id ) );
		$card    = GF_Fields::create( array( 'type' => 'creditcard', 'id' => 2, 'label' => 'Card', 'formId' => $form_id ) );

		$level->failed_validation = true;
		$card->failed_validation  = true;

		$form  = array( 'id' => $form_id, 'title' => 'Join', 'fields' => array( $level, $card ) );
		$post  = array( "is_submit_{$form_id}" => '1', 'input_1' => 'Gold' );
		$event = $this->run_build_event( $form, array(), $post );

		$this->assertSame(
			array(
				array( 'type' => 'no_duplicates', 'id' => '1', 'label' => 'Membership Level' ),
				array( 'type' => 'payment', 'id' => '2', 'label' => 'Card' ),
			),
			$event['hints']
		);

		$level->failed_validation = false;
		$card->failed_validation  = false;

		$event = $this->run_build_event( $form, array(), $post );

		$this->assertSame( array( array( 'type' => 'no_field' ) ), $event['hints'] );
	}

	/**
	 * Hints become "likely cause" lines in the single alert email, and a field that failed in
	 * every held-back failure since the last alert is named; the webhook payload is unchanged.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_single_email_shows_likely_causes_but_webhook_payload_does_not() {
		list( $event, $alert )     = $this->sample_single_event();
		$event['hints']            = array(
			array( 'type' => 'no_duplicates', 'label' => 'Email' ),
			array( 'type' => 'no_field' ),
		);
		$alert['event']             = $event;
		$alert['suppressed']        = 3;
		$alert['suppressed_fields'] = array( '3' => 3 );

		$body = $this->build_single_email_body( $event, 3, $alert );

		$this->assertStringContainsString( '"No Duplicates" is enabled for Email', $body['text'] );
		$this->assertStringContainsString( 'No field was flagged.', $body['text'] );
		$this->assertStringContainsString( 'Email failed all 4 times since the last alert.', $body['text'] );
		$this->assertStringContainsString( 'No Duplicates&quot; is enabled', $body['html'] );

		// send_single() stores the webhook job (URL, payload, alert) for WP-Cron.
		$this->addon->dispatcher()->send_single( $event, array( 'webhook_url' => 'https://example.com/webhook' ) );
		global $wpdb;
		$job = $wpdb->get_var( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( \Gravity_Forms\Gravity_Forms_Validation_Alerts\Throttle::WEBHOOK_JOB_OPTION_PREFIX ) . '%' ) );

		$this->assertNotEmpty( $job, 'Precondition: the webhook job should have been stored.' );
		$this->assertArrayNotHasKey( 'hints', get_option( $job )['payload'] );
		wp_clear_scheduled_hook( \Gravity_Forms\Gravity_Forms_Validation_Alerts\Throttle::WEBHOOK_SEND_HOOK );
	}

	/**
	 * When a likely cause exists, it shows in the inbox before the email is opened: as a tag
	 * after the unchanged subject prefix and as the hidden preview line, and the field it
	 * names moves to the top of the failed-fields table.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_likely_cause_reaches_subject_preview_and_leads_the_table() {
		list( $event, )            = $this->sample_single_event();
		$event['failed_fields'][]  = array( 'id' => '9', 'label' => 'Membership Level', 'message' => 'This field requires a unique entry.' );
		$event['hints']            = array( array( 'type' => 'no_duplicates', 'id' => '9', 'label' => 'Membership Level' ) );

		reset_phpmailer_instance();
		$this->addon->dispatcher()->send_single( $event, array( 'email_to' => array( 'a@example.com' ) ) );
		$sent = tests_retrieve_phpmailer_instance()->get_sent( 0 );

		$this->assertStringContainsString( 'Validation failure: Contact (form #12) - "No Duplicates" on Membership Level', $sent->subject );
		$this->assertMatchesRegularExpression( '/display:none[^>]*>(&quot;|")No Duplicates(&quot;|") is enabled for Membership Level/', $sent->body );
		$this->assertNotFalse( strpos( $sent->body, '>Email</strong>' ) );
		$this->assertLessThan( strpos( $sent->body, '>Email</strong>' ), strpos( $sent->body, '>Membership Level</strong>' ), 'The field the cause names comes first.' );
	}

	/**
	 * With no likely cause, the subject tag and inbox preview still name what failed. With a
	 * "failed every time" line, the separate held-back count is dropped (it says the same),
	 * and the plain text lists the likely cause before anything else, like the HTML.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_subject_falls_back_to_failed_fields_and_count_is_not_repeated() {
		list( $event, ) = $this->sample_single_event();

		reset_phpmailer_instance();
		$this->addon->dispatcher()->send_single( $event, array( 'email_to' => array( 'a@example.com' ) ) );
		$sent = tests_retrieve_phpmailer_instance()->get_sent( 0 );

		$this->assertStringEndsWith( 'Validation failure: Contact (form #12) - Email', $sent->subject );
		$this->assertMatchesRegularExpression( '/display:none[^>]*>Email: Please enter a valid email address\./', $sent->body );

		list( $event, $alert )      = $this->sample_single_event();
		$alert['suppressed']        = 2;
		$alert['suppressed_fields'] = array( '3' => 2 );
		$body                       = $this->build_single_email_body( $event, 2, $alert );

		$this->assertStringContainsString( "Likely cause:\n- Email failed all 3 times since the last alert.", $body['text'] );
		$this->assertStringNotContainsString( 'more times since the last alert', $body['text'] );
	}

	/**
	 * A digest's subject and intro count every failure, including ones past the digest's
	 * size limit, and its subject shares the "Validation failure" prefix with single alerts.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_digest_counts_overflow_and_shares_the_subject_prefix() {
		list( $event, ) = $this->sample_single_event();

		reset_phpmailer_instance();
		$this->addon->dispatcher()->send_digest( array( $event, $event ), array( 'email_to' => array( 'a@example.com' ) ), 3 );
		$sent = tests_retrieve_phpmailer_instance()->get_sent( 0 );

		$this->assertStringContainsString( 'Validation failure digest: 5 failures for Contact', $sent->subject );
		$this->assertStringContainsString( '5 submissions of Contact (form #12) failed validation; details cover the first 2.', $sent->body );
	}

	/**
	 * Rate limit mode counts each field's held-back failures and hands them to the next alert.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_rate_limit_passes_held_back_field_counts_to_the_next_alert() {
		$this->addon->update_plugin_settings(
			array(
				'email_enabled'             => '1',
				'email_to'                  => 'a@example.com',
				'email_throttle_mode'       => 'rate_limit',
				'email_rate_limit_cooldown' => '60',
			)
		);
		list( $event, ) = $this->sample_single_event();
		$destinations   = array(
			'email_to'    => array( 'a@example.com' ),
			'webhook_url' => '',
		);
		$throttle       = $this->addon->throttle();
		$option         = \Gravity_Forms\Gravity_Forms_Validation_Alerts\Throttle::rate_limit_option( 'email' );

		$throttle->handle( $event, $destinations );
		$throttle->handle( $event, $destinations );

		$state = get_option( $option );
		$this->assertSame( array( '3' => 1 ), $state[ $event['form_id'] ]['fields'] );

		$state[ $event['form_id'] ]['last_sent'] -= 120;
		update_option( $option, $state, false );
		reset_phpmailer_instance();

		$throttle->handle( $event, $destinations );

		$sent = tests_retrieve_phpmailer_instance()->get_sent( 0 );
		$this->assertNotFalse( $sent );
		$this->assertStringContainsString( 'Email failed all 2 times since the last alert.', $sent->body );
	}

	/**
	 * Runs build_event() for a form-submit failure on page 1 with the given $_POST, and
	 * restores $_POST afterwards even if it throws.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param array $form     The form.
	 * @param array $settings The add-on's form settings.
	 * @param array $post     The $_POST data.
	 *
	 * @return array The event.
	 */
	private function run_build_event( $form, $settings, $post ) {
		$method = new ReflectionMethod( $this->addon, 'build_event' );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}

		$_POST = $post;

		try {
			return $method->invoke(
				$this->addon,
				array(
					'form'                   => $form,
					'failed_validation_page' => 1,
				),
				'form-submit',
				$settings
			);
		} finally {
			$_POST = array();
		}
	}

	/**
	 * Builds a single-page form from field properties, with every field selected for values.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param int   $form_id The form ID.
	 * @param array $fields  Field property arrays.
	 *
	 * @return array { @type array $form, @type array $settings }
	 */
	private function build_form_with_value_fields( $form_id, $fields ) {
		$form     = array(
			'id'     => $form_id,
			'title'  => 'Values',
			'fields' => array(),
		);
		$settings = array( 'include_values' => '1' );

		foreach ( $fields as $props ) {
			$form['fields'][]                          = GF_Fields::create( $props + array( 'formId' => $form_id, 'pageNumber' => 1 ) );
			$settings[ 'value_field_' . $props['id'] ] = '1';
		}

		return array( $form, $settings );
	}

	/**
	 * Products with no quantity, an Address holding only its default country and state (as
	 * names or as codes), and an empty List field are not values the visitor entered.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_submitted_values_skip_unpicked_products_default_address_and_empty_list() {
		$product_inputs = function ( $id ) {
			return array(
				array( 'id' => "$id.1", 'label' => 'Name' ),
				array( 'id' => "$id.2", 'label' => 'Price' ),
				array( 'id' => "$id.3", 'label' => 'Quantity' ),
			);
		};
		$address_inputs = function ( $id ) {
			return array(
				array( 'id' => "$id.1", 'label' => 'Street' ),
				array( 'id' => "$id.4", 'label' => 'State' ),
				array( 'id' => "$id.6", 'label' => 'Country' ),
			);
		};

		list( $form, $settings ) = $this->build_form_with_value_fields(
			9902,
			array(
				array( 'type' => 'text', 'id' => 1, 'label' => 'Nickname' ),
				array( 'type' => 'product', 'inputType' => 'singleproduct', 'id' => 4, 'label' => 'Widget', 'inputs' => $product_inputs( 4 ) ),
				array( 'type' => 'product', 'inputType' => 'calculation', 'id' => 6, 'label' => 'Calculated', 'inputs' => $product_inputs( 6 ) ),
				array( 'type' => 'product', 'inputType' => 'singleproduct', 'id' => 9, 'label' => 'Gadget', 'inputs' => $product_inputs( 9 ) ),
				array( 'type' => 'address', 'id' => 3, 'label' => 'Default address', 'defaultCountry' => 'United States', 'defaultState' => 'Illinois', 'inputs' => $address_inputs( 3 ) ),
				array( 'type' => 'address', 'id' => 13, 'label' => 'Entered address', 'defaultCountry' => 'United States', 'inputs' => $address_inputs( 13 ) ),
				array( 'type' => 'address', 'id' => 15, 'label' => 'Coded default address', 'addressType' => 'us', 'defaultCountry' => 'United States', 'defaultState' => 'Illinois', 'inputs' => $address_inputs( 15 ) ),
				array(
					'type'          => 'list',
					'id'            => 11,
					'label'         => 'Items',
					'enableColumns' => true,
					'choices'       => array(
						array( 'text' => 'A', 'value' => 'A' ),
						array( 'text' => 'B', 'value' => 'B' ),
					),
				),
			)
		);

		$event = $this->run_build_event(
			$form,
			$settings,
			array(
				'is_submit_9902' => '1',
				'input_1'        => 'Sailor',
				'input_4_1'      => 'Widget',
				'input_4_2'      => '$10.00',
				'input_4_3'      => '',
				'input_6_1'      => 'Calculated',
				'input_6_2'      => '$0.00',
				'input_6_3'      => '',
				'input_9_1'      => 'Gadget',
				'input_9_2'      => '$5.00',
				'input_9_3'      => '2',
				'input_3_1'      => '',
				'input_3_4'      => 'Illinois',
				'input_3_6'      => 'United States',
				'input_13_1'     => '1 Main St',
				'input_13_6'     => 'United States',
				'input_15_4'     => 'IL',
				'input_15_6'     => 'US',
				'input_11'       => array( '', '' ),
			)
		);

		$this->assertSame( array( 'Nickname', 'Gadget', 'Entered address' ), wp_list_pluck( $event['submitted_values'], 'label' ) );
	}

	/**
	 * "Submitted from" is built from request data the visitor controls (the Host header, or a
	 * posted current_page_url on newer Gravity Forms AJAX submissions), so only a URL on this
	 * site is kept.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_source_url_from_another_site_is_dropped() {
		list( $form, $settings ) = $this->build_form_with_value_fields( 9903, array( array( 'type' => 'text', 'id' => 1, 'label' => 'Name' ) ) );

		$server = $_SERVER;

		$_SERVER['REQUEST_URI'] = '/contact/';
		unset( $_SERVER['HTTP_REFERER'], $_SERVER['HTTPS'] );

		try {
			$_SERVER['HTTP_HOST'] = 'evil.example';
			$foreign              = $this->run_build_event( $form, $settings, array() );

			$_SERVER['HTTP_HOST'] = wp_parse_url( home_url(), PHP_URL_HOST );
			$own                  = $this->run_build_event( $form, $settings, array() );
		} finally {
			$_SERVER = $server;
		}

		$this->assertSame( '', $foreign['source_url'] );
		$this->assertSame( home_url( '/contact/' ), $own['source_url'] );
	}

	/**
	 * An AJAX submission with no Referer and no posted current_page_url leaves Gravity Forms
	 * with only the admin-ajax.php URL. That isn't the visitor's page, so it's dropped.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_source_url_admin_ajax_endpoint_is_dropped() {
		list( $form, $settings ) = $this->build_form_with_value_fields( 9905, array( array( 'type' => 'text', 'id' => 1, 'label' => 'Name' ) ) );

		$server = $_SERVER;
		$post   = $_POST;

		// Gravity Forms 3.x returns the admin-ajax.php URL itself when there's no Referer and
		// no current_page_url; older versions return the Referer. A Referer that is the
		// endpoint gives the same source_url on both.
		$_SERVER['HTTP_HOST']    = wp_parse_url( admin_url(), PHP_URL_HOST );
		$_SERVER['REQUEST_URI']  = wp_parse_url( admin_url( 'admin-ajax.php' ), PHP_URL_PATH ) . '?action=gform_submit_form';
		$_SERVER['HTTP_REFERER'] = admin_url( 'admin-ajax.php' );
		unset( $_SERVER['HTTPS'], $_POST['current_page_url'], $_REQUEST['_wp_http_referer'] );

		try {
			$event = $this->run_build_event( $form, $settings, array() );
		} finally {
			$_SERVER = $server;
			$_POST   = $post;
		}

		$this->assertSame( '', $event['source_url'] );
	}

	/**
	 * An exception from building or filtering the event must not escape into the visitor's
	 * validation response.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_maybe_alert_contains_exceptions_from_the_event_filter() {
		list( $form ) = $this->build_form_with_value_fields( 9904, array( array( 'type' => 'text', 'id' => 1, 'label' => 'Name' ) ) );

		$form['gravityformsvalidationalerts'] = array( 'enabled' => '1' );
		$result                               = array(
			'is_valid'               => false,
			'form'                   => $form,
			'failed_validation_page' => 1,
		);
		$throw                                = function () {
			throw new RuntimeException( 'Broken filter.' );
		};

		add_filter( 'gform_validationalerts_event', $throw );
		$returned = $this->addon->maybe_alert( $result );
		remove_filter( 'gform_validationalerts_event', $throw );

		$this->assertSame( $result, $returned );
	}

	/**
	 * A blank override_webhook (written while the toggle wasn't rendered) means "never chosen":
	 * the form keeps its own URL after a global default is added. An explicit '0' still
	 * follows the global default.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_blank_override_webhook_keeps_the_forms_own_url() {
		$this->addon->update_plugin_settings(
			array(
				'webhook_enabled' => '1',
				'webhook_url'     => 'https://example.com/global-webhook',
			)
		);

		$blank = $this->addon->get_form_settings(
			array(
				'gravityformsvalidationalerts' => array(
					'override_webhook' => '',
					'webhook_url'      => 'https://example.com/form-webhook',
				),
			)
		);
		$off   = $this->addon->get_form_settings(
			array(
				'gravityformsvalidationalerts' => array(
					'override_webhook' => '0',
					'webhook_url'      => 'https://example.com/form-webhook',
				),
			)
		);

		$this->assertSame( 'https://example.com/form-webhook', $this->addon->resolve_destinations( $blank )['webhook_url'] );
		$this->assertSame( 'https://example.com/global-webhook', $this->addon->resolve_destinations( $off )['webhook_url'] );
	}

	/**
	 * A template that throws must not leave its half-built output in the buffer.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_throwing_template_leaves_no_output_buffer() {
		$file = wp_tempnam( 'gfva-template' );
		file_put_contents( $file, '<p>partial alert</p><?php throw new RuntimeException( "Broken template." );' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		$method = new ReflectionMethod( $this->addon->email_renderer(), 'include_template' );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}

		$level = ob_get_level();

		try {
			$method->invoke( $this->addon->email_renderer(), $file, array() );
			$this->fail( 'The template exception should be rethrown.' );
		} catch ( RuntimeException $e ) {
			$this->assertSame( 'Broken template.', $e->getMessage() );
		} finally {
			unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
		}

		$this->assertSame( $level, ob_get_level() );
	}

	/**
	 * A custom template path must be inside wp-content, not in a sibling folder whose name
	 * merely starts with "wp-content".
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_custom_template_path_in_wp_content_sibling_is_ignored() {
		$dir  = WP_CONTENT_DIR . '-gfva-test';
		$file = $dir . '/single.php';

		wp_mkdir_p( $dir );
		file_put_contents( $file, '<?php // Test template.' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		$path_filter = function () use ( $file ) {
			return $file;
		};

		$method = new ReflectionMethod( $this->addon->email_renderer(), 'resolve_template_path' );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}

		add_filter( 'gform_validationalerts_email_template_path', $path_filter );

		try {
			$resolved = $method->invoke( $this->addon->email_renderer(), 'single', array() );
		} finally {
			remove_filter( 'gform_validationalerts_email_template_path', $path_filter );
			unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		}

		$this->assertNotSame( realpath( $file ), $resolved );
		$this->assertStringContainsString( 'templates/modern/single.php', $resolved );
	}

	/**
	 * The plain-text body hook is removed even when sending throws, so it can't attach this
	 * alert's text to a later, unrelated email.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_alt_body_hook_is_removed_when_sending_throws() {
		$throw = function () {
			throw new RuntimeException( 'Mailer broke.' );
		};
		$count = function () {
			return isset( $GLOBALS['wp_filter']['phpmailer_init'] ) ? count( $GLOBALS['wp_filter']['phpmailer_init']->callbacks, COUNT_RECURSIVE ) : 0;
		};
		$before = $count();

		add_action( 'phpmailer_init', $throw, 99 );

		try {
			$this->addon->dispatcher()->send_test( 'email', array( 'test@example.com' ) );
		} catch ( RuntimeException $e ) {
			// Expected from the hook above.
			unset( $e );
		} finally {
			remove_action( 'phpmailer_init', $throw, 99 );
		}

		$this->assertSame( $before, $count(), 'No phpmailer_init callback should be left behind.' );
	}

	/**
	 * A Next-button failure on page 1 must not include later pages' posted defaults,
	 * fields hidden by conditional logic, or a calculated $0.00 total.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_submitted_values_skip_unreached_pages_hidden_fields_and_zero_total() {
		$this->assertSame( array( 'Nickname' ), $this->get_submitted_value_labels( 1, 2 ) );
	}

	/**
	 * The final submit covers every page.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_submitted_values_include_all_pages_on_final_submit() {
		$this->assertSame( array( 'Nickname', 'Address', 'Notes' ), $this->get_submitted_value_labels( 3, 0 ) );
	}

	// # SETTINGS: BLANK, MISSING, AND INVALID VALUES -------------------------------------------------------------------

	/**
	 * Returns the validation callback of the first settings field with the given name.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param array  $items Settings sections or fields, nested to any depth.
	 * @param string $name  The field name.
	 *
	 * @return callable|null
	 */
	private function find_validation_callback( $items, $name ) {
		foreach ( (array) $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			if ( rgar( $item, 'name' ) === $name && isset( $item['validation_callback'] ) ) {
				return $item['validation_callback'];
			}

			$found = $this->find_validation_callback( rgar( $item, 'fields', array() ), $name );

			if ( $found ) {
				return $found;
			}
		}

		return null;
	}

	/**
	 * Runs a settings validation callback and returns the error it set ('' when the value passes).
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param callable $callback The field's validation callback.
	 * @param string   $value    The posted value.
	 *
	 * @return string
	 */
	private function validation_error( $callback, $value ) {
		$field = new class() {
			public $error = '';
			public function set_error( $message ) {
				$this->error = $message;
			}
		};

		call_user_func( $callback, $field, $value );

		return $field->error;
	}

	/**
	 * Email recipient values and whether saving accepts them.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @return array
	 */
	public function email_recipient_cases() {
		return array(
			'blank'               => array( '', false ),
			'spaces only'         => array( '   ', false ),
			'one address'         => array( 'a@example.com', true ),
			'two addresses'       => array( 'a@example.com, b@example.com', true ),
			'trailing comma'      => array( 'a@example.com,', false ),
			'one invalid in list' => array( 'a@example.com, not-an-email', false ),
		);
	}

	/**
	 * Rule: a recipient field that is shown can't be saved blank or with any bad entry, on the
	 * plugin settings page or a form's override. (A hidden field isn't validated by Gravity
	 * Forms, and a blank saved value then means no email; see the destinations test below.)
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @dataProvider email_recipient_cases
	 *
	 * @param string $value    The posted value.
	 * @param bool   $accepted Whether saving should accept it.
	 */
	public function test_email_recipient_fields_reject_blank_and_invalid_values( $value, $accepted ) {
		$this->addon->update_plugin_settings(
			array(
				'email_enabled' => '1',
				'email_to'      => 'default@example.com',
			)
		);

		$callbacks = array(
			'plugin settings' => $this->find_validation_callback( $this->addon->plugin_settings_fields(), 'email_to' ),
			'form override'   => $this->find_validation_callback( $this->addon->form_settings_fields( array( 'id' => 1, 'title' => 'Contact', 'fields' => array() ) ), 'email_to' ),
		);

		foreach ( $callbacks as $where => $callback ) {
			$this->assertNotNull( $callback, "The {$where} email field has a validation callback." );
			$this->assertSame( $accepted, '' === $this->validation_error( $callback, $value ), "{$where}: " . var_export( $value, true ) );
		}
	}

	/**
	 * Webhook URL values and whether saving accepts them where the URL is optional
	 * (plugin default, or a form with no default to fall back to) and where it's required
	 * (a form overriding a default).
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @return array
	 */
	public function webhook_url_cases() {
		return array(
			'blank'     => array( '', true, false ),
			'https'     => array( 'https://example.com/hook', true, true ),
			'http'      => array( 'http://example.com/hook', false, false ),
			'no scheme' => array( 'example.com/hook', false, false ),
		);
	}

	/**
	 * Rule: a blank plugin webhook URL is saved as "no default"; a form overriding a default
	 * can't save a blank URL; any non-blank value must be a valid https:// URL.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @dataProvider webhook_url_cases
	 *
	 * @param string $value             The posted value.
	 * @param bool   $accepted_optional Whether the plugin settings field accepts it.
	 * @param bool   $accepted_required Whether a form's override field accepts it.
	 */
	public function test_webhook_url_fields_blank_and_invalid_values( $value, $accepted_optional, $accepted_required ) {
		$this->addon->update_plugin_settings(
			array(
				'webhook_enabled' => '1',
				'webhook_url'     => 'https://example.com/default',
			)
		);

		$plugin_callback = $this->find_validation_callback( $this->addon->plugin_settings_fields(), 'webhook_url' );
		$form_callback   = $this->find_validation_callback( $this->addon->form_settings_fields( array( 'id' => 1, 'title' => 'Contact', 'fields' => array() ) ), 'webhook_url' );

		$this->assertSame( $accepted_optional, '' === $this->validation_error( $plugin_callback, $value ), 'plugin settings' );
		$this->assertSame( $accepted_required, '' === $this->validation_error( $form_callback, $value ), 'form override' );
	}

	/**
	 * Rule: an unsaved, blank, or unknown throttle mode means Rate limit, so visitors can't
	 * trigger one alert per failed submission unless the site picks Every failure.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_unsaved_blank_or_unknown_throttle_mode_means_rate_limit() {
		$method = new ReflectionMethod( $this->addon->throttle(), 'get_mode' );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}

		$cases = array(
			'unsaved'   => array( array(), 'rate_limit' ),
			'blank'     => array( array( 'email_throttle_mode' => '' ), 'rate_limit' ),
			'unknown'   => array( array( 'email_throttle_mode' => 'every_time' ), 'rate_limit' ),
			'immediate' => array( array( 'email_throttle_mode' => 'immediate' ), 'immediate' ),
			'digest'    => array( array( 'email_throttle_mode' => 'digest' ), 'digest' ),
		);

		foreach ( $cases as $label => list( $settings, $expected ) ) {
			$this->addon->update_plugin_settings( $settings );
			$this->assertSame( $expected, $method->invoke( $this->addon->throttle(), 'email' ), $label );
		}
	}

	/**
	 * Rule: a blank or unknown digest interval schedules the digest hourly; a known one is used.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_blank_or_unknown_digest_interval_schedules_hourly() {
		$hook = \Gravity_Forms\Gravity_Forms_Validation_Alerts\Throttle::EMAIL_CRON_HOOK;

		foreach ( array( '' => 'hourly', 'every_minute' => 'hourly', 'daily' => 'daily' ) as $saved => $expected ) {
			$this->addon->update_plugin_settings(
				array(
					'email_throttle_mode'   => 'digest',
					'email_digest_interval' => $saved,
				)
			);

			$this->assertSame( $expected, wp_get_schedule( $hook ), var_export( $saved, true ) );
		}

		wp_clear_scheduled_hook( $hook );
	}

	/**
	 * Rule: a blank form override keeps the default recipients; a blank default (saved while
	 * email was off, so the field wasn't validated) means no email; bad entries in a stored
	 * list are dropped and the rest still get the alert.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_blank_email_settings_resolve_to_default_or_nothing() {
		$override_blank = array(
			'override_email' => '1',
			'email_to'       => '',
		);

		$this->addon->update_plugin_settings(
			array(
				'email_enabled' => '1',
				'email_to'      => 'default@example.com, not-an-email',
			)
		);
		$this->assertSame( array( 'default@example.com' ), $this->addon->resolve_destinations( $override_blank )['email_to'] );

		$this->addon->update_plugin_settings(
			array(
				'email_enabled' => '1',
				'email_to'      => '',
			)
		);
		$this->assertSame( array(), $this->addon->resolve_destinations( $override_blank )['email_to'] );
		$this->assertSame( array(), $this->addon->resolve_destinations( array() )['email_to'] );
	}

	// # BOUNDARY VALUES -----------------------------------------------------------------------------------------------

	/**
	 * Saved cooldowns and the cooldown in seconds each one means.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @return array
	 */
	public function cooldown_cases() {
		return array(
			'blank'        => array( '', 300 ),
			'zero'         => array( '0', 300 ),
			'negative'     => array( '-5', 300 ),
			'not a number' => array( 'soon', 300 ),
			'one minute'   => array( '60', 60 ),
			'one hour'     => array( '3600', 3600 ),
		);
	}

	/**
	 * Rate limit: one second short of the cooldown is held back; exactly at the cooldown sends.
	 * A blank or invalid cooldown means the 5-minute default.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @dataProvider cooldown_cases
	 *
	 * @param string $saved    The saved cooldown setting.
	 * @param int    $cooldown The cooldown in seconds it should mean.
	 */
	public function test_rate_limit_cooldown_boundary( $saved, $cooldown ) {
		$this->addon->update_plugin_settings(
			array(
				'email_enabled'             => '1',
				'email_to'                  => 'a@example.com',
				'email_throttle_mode'       => 'rate_limit',
				'email_rate_limit_cooldown' => $saved,
			)
		);
		list( $event, ) = $this->sample_single_event();
		$destinations   = array( 'email_to' => array( 'a@example.com' ) );
		$throttle       = $this->addon->throttle();
		$option         = \Gravity_Forms\Gravity_Forms_Validation_Alerts\Throttle::rate_limit_option( 'email' );
		$form_id        = $event['form_id'];
		$last_sent_ago  = function ( $seconds ) use ( $option, $form_id ) {
			$state                         = get_option( $option );
			$state[ $form_id ]['last_sent'] = time() - $seconds;
			update_option( $option, $state, false );
		};

		$throttle->handle( $event, $destinations );

		$last_sent_ago( $cooldown - 1 );
		$throttle->handle( $event, $destinations );
		$this->assertSame( 1, get_option( $option )[ $form_id ]['suppressed'], 'One second short of the cooldown is held back.' );

		$last_sent_ago( $cooldown );
		$throttle->handle( $event, $destinations );
		$state = get_option( $option )[ $form_id ];
		$this->assertSame( 0, $state['suppressed'], 'Exactly at the cooldown sends.' );
		$this->assertEqualsWithDelta( time(), $state['last_sent'], 2 );
	}

	/**
	 * Every failure mode: the last alert under the cap sends, the next one in the same window
	 * is held back and counted, and the first alert of a new window sends and clears the count.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_immediate_cap_boundary() {
		$throttle_class = 'Gravity_Forms\\Gravity_Forms_Validation_Alerts\\Throttle';

		$this->addon->update_plugin_settings(
			array(
				'email_enabled'       => '1',
				'email_to'            => 'a@example.com',
				'email_throttle_mode' => 'immediate',
			)
		);
		list( $event, ) = $this->sample_single_event();
		$destinations   = array( 'email_to' => array( 'a@example.com' ) );
		$option         = $throttle_class::immediate_budget_option( 'email' );
		$form_id        = $event['form_id'];

		update_option(
			$option,
			array(
				'window_start'      => time() - ( $throttle_class::IMMEDIATE_WINDOW - 1 ),
				'sent'              => $throttle_class::IMMEDIATE_CAP - 1,
				'suppressed'        => array(),
				'suppressed_fields' => array(),
			),
			false
		);
		reset_phpmailer_instance();

		$this->addon->throttle()->handle( $event, $destinations );
		$this->assertNotFalse( tests_retrieve_phpmailer_instance()->get_sent( 0 ), 'The last alert under the cap sends.' );
		$this->assertSame( $throttle_class::IMMEDIATE_CAP, get_option( $option )['sent'] );

		$this->addon->throttle()->handle( $event, $destinations );
		$this->assertFalse( tests_retrieve_phpmailer_instance()->get_sent( 1 ), 'One over the cap is held back.' );
		$this->assertSame( 1, get_option( $option )['suppressed'][ $form_id ] );

		$budget                 = get_option( $option );
		$budget['window_start'] = time() - $throttle_class::IMMEDIATE_WINDOW;
		update_option( $option, $budget, false );

		$this->addon->throttle()->handle( $event, $destinations );
		$budget = get_option( $option );
		$this->assertNotFalse( tests_retrieve_phpmailer_instance()->get_sent( 1 ), 'A new window sends again.' );
		$this->assertSame( 1, $budget['sent'] );
		$this->assertArrayNotHasKey( $form_id, $budget['suppressed'], 'The held-back count was reported and cleared.' );
	}

	/**
	 * Digest: a form's queue takes events up to the cap, then counts the rest as overflow,
	 * without crowding out another form.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_digest_queue_cap_boundary() {
		$throttle_class = 'Gravity_Forms\\Gravity_Forms_Validation_Alerts\\Throttle';

		$this->addon->update_plugin_settings(
			array(
				'email_enabled'       => '1',
				'email_to'            => 'a@example.com',
				'email_throttle_mode' => 'digest',
			)
		);
		list( $event, ) = $this->sample_single_event();
		$destinations   = array( 'email_to' => array( 'a@example.com' ) );
		$option         = $throttle_class::digest_queue_option( 'email' );

		update_option(
			$option,
			array(
				'events'   => array_fill( 0, $throttle_class::DIGEST_QUEUE_CAP - 1, $event ),
				'overflow' => array(),
			),
			false
		);

		$this->addon->throttle()->handle( $event, $destinations );
		$queue = get_option( $option );
		$this->assertCount( $throttle_class::DIGEST_QUEUE_CAP, $queue['events'], 'The event that reaches the cap is queued.' );
		$this->assertSame( array(), $queue['overflow'] );

		$this->addon->throttle()->handle( $event, $destinations );
		$queue = get_option( $option );
		$this->assertCount( $throttle_class::DIGEST_QUEUE_CAP, $queue['events'] );
		$this->assertSame( array( $event['form_id'] => 1 ), $queue['overflow'], 'One over the cap is counted, not queued.' );

		$other            = $event;
		$other['form_id'] = $event['form_id'] + 1;
		$this->addon->throttle()->handle( $other, $destinations );
		$this->assertCount( $throttle_class::DIGEST_QUEUE_CAP + 1, get_option( $option )['events'], 'Another form still gets in.' );

		wp_clear_scheduled_hook( $throttle_class::EMAIL_CRON_HOOK );
	}

	/**
	 * A digest run with nothing queued sends nothing on either channel.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_digest_with_nothing_queued_sends_nothing() {
		global $wpdb;

		$throttle_class = 'Gravity_Forms\\Gravity_Forms_Validation_Alerts\\Throttle';

		$this->addon->update_plugin_settings(
			array(
				'email_enabled'         => '1',
				'email_to'              => 'a@example.com',
				'email_throttle_mode'   => 'digest',
				'webhook_enabled'       => '1',
				'webhook_url'           => 'https://example.com/webhook',
				'webhook_throttle_mode' => 'digest',
			)
		);
		reset_phpmailer_instance();

		// Never queued, then emptied by an earlier run.
		$this->addon->throttle()->send_digest( 'email' );
		$this->addon->throttle()->send_digest( 'webhook' );
		$this->addon->throttle()->send_digest( 'email' );
		$this->addon->throttle()->send_digest( 'webhook' );

		$this->assertFalse( tests_retrieve_phpmailer_instance()->get_sent( 0 ) );
		$this->assertFalse( $this->find_cron_event( $throttle_class::WEBHOOK_SEND_HOOK ) );
		$this->assertSame( '0', $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $throttle_class::WEBHOOK_JOB_OPTION_PREFIX ) . '%' ) ) );

		wp_clear_scheduled_hook( $throttle_class::EMAIL_CRON_HOOK );
		wp_clear_scheduled_hook( $throttle_class::WEBHOOK_CRON_HOOK );
	}

	/**
	 * Returns the delay in seconds, from now, of every scheduled webhook send.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @return int[]
	 */
	private function scheduled_webhook_delays() {
		$hook   = \Gravity_Forms\Gravity_Forms_Validation_Alerts\Throttle::WEBHOOK_SEND_HOOK;
		$delays = array();

		foreach ( _get_cron_array() as $timestamp => $events ) {
			foreach ( isset( $events[ $hook ] ) ? $events[ $hook ] : array() as $scheduled ) {
				$delays[] = $timestamp - time();
			}
		}

		return $delays;
	}

	/**
	 * 429 Retry-After values and the retry delay each should give. A value that isn't a
	 * positive number of seconds (including the HTTP-date form) uses the normal backoff.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @return array
	 */
	public function retry_after_cases() {
		$backoff = \Gravity_Forms\Gravity_Forms_Validation_Alerts\Throttle::WEBHOOK_RETRY_DELAYS[0];

		return array(
			'at the cap' => array( '3600', 3600 ),
			'one over'   => array( '3601', 3600 ),
			'one second' => array( '1', 1 ),
			'zero'       => array( '0', $backoff ),
			'missing'    => array( null, $backoff ),
			'HTTP-date'  => array( 'Wed, 21 Oct 2026 07:28:00 GMT', $backoff ),
		);
	}

	/**
	 * A 429 retry waits for Retry-After, capped at an hour.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @dataProvider retry_after_cases
	 *
	 * @param string|null $retry_after The Retry-After header, or null for none.
	 * @param int         $expected    The expected delay in seconds.
	 */
	public function test_webhook_429_retry_after_boundaries( $retry_after, $expected ) {
		$mock = function () use ( $retry_after ) {
			return array(
				'response' => array(
					'code'    => 429,
					'message' => 'Too Many Requests',
				),
				'body'     => '',
				'headers'  => null === $retry_after ? array() : array( 'retry-after' => $retry_after ),
			);
		};

		add_filter( 'pre_http_request', $mock );
		$this->addon->dispatcher()->dispatch_scheduled_webhook( 'https://example.com/webhook', array( 'event' => 'test' ), array( 'type' => 'single' ), 0 );
		remove_filter( 'pre_http_request', $mock );

		$delays = $this->scheduled_webhook_delays();
		$this->assertCount( 1, $delays );
		$this->assertEqualsWithDelta( $expected, $delays[0], 2 );

		wp_unschedule_hook( \Gravity_Forms\Gravity_Forms_Validation_Alerts\Throttle::WEBHOOK_SEND_HOOK );
	}

	/**
	 * Each failed attempt before the last schedules the next one with the backoff delay; the
	 * failed last attempt schedules nothing and fires after_alert once.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_webhook_retry_backoff_and_last_attempt() {
		$throttle_class = 'Gravity_Forms\\Gravity_Forms_Validation_Alerts\\Throttle';
		$hook           = $throttle_class::WEBHOOK_SEND_HOOK;
		$backoff        = $throttle_class::WEBHOOK_RETRY_DELAYS;
		$fired          = 0;
		$count          = function () use ( &$fired ) {
			++$fired;
		};

		add_filter( 'pre_http_request', array( $this, 'mock_http_response_500' ) );
		add_action( 'gform_validationalerts_after_alert', $count );

		for ( $attempt = 0; $attempt < $throttle_class::WEBHOOK_MAX_ATTEMPTS; $attempt++ ) {
			wp_unschedule_hook( $hook );

			$this->addon->dispatcher()->dispatch_scheduled_webhook( 'https://example.com/webhook', array( 'event' => 'test' ), array( 'type' => 'single' ), $attempt );

			if ( $attempt + 1 < $throttle_class::WEBHOOK_MAX_ATTEMPTS ) {
				$this->assertSame( array( $attempt + 1 ), $this->cron_event_attempts( $hook ), "Attempt {$attempt} schedules the next one." );
				$this->assertEqualsWithDelta( isset( $backoff[ $attempt ] ) ? $backoff[ $attempt ] : end( $backoff ), $this->scheduled_webhook_delays()[0], 2 );
				$this->assertSame( 0, $fired, 'after_alert waits for the final outcome.' );
			} else {
				$this->assertSame( array(), $this->cron_event_attempts( $hook ), 'The last attempt schedules nothing.' );
				$this->assertSame( 1, $fired );
			}
		}

		remove_filter( 'pre_http_request', array( $this, 'mock_http_response_500' ) );
		remove_action( 'gform_validationalerts_after_alert', $count );
	}

	// # UNAVAILABLE SERVICES ------------------------------------------------------------------------------------------

	/**
	 * Collects this add-on's log messages, whether or not logging is turned on.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param string[] $log Receives each message.
	 *
	 * @return callable The listener, to remove afterwards.
	 */
	private function capture_log( &$log ) {
		$slug     = $this->addon->get_slug();
		$listener = function ( $plugin, $message ) use ( &$log, $slug ) {
			if ( $slug === $plugin ) {
				$log[] = $message;
			}
		};

		add_action( 'gform_pre_log_message', $listener, 10, 2 );

		return $listener;
	}

	/**
	 * A webhook that times out on every attempt: each attempt runs, the log says it gave up,
	 * nothing is logged as delivered, after_alert fires once, and no cron event or job option
	 * is left behind.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_webhook_that_keeps_failing_gives_up_and_leaves_nothing_behind() {
		global $wpdb;

		$throttle_class = 'Gravity_Forms\\Gravity_Forms_Validation_Alerts\\Throttle';
		$hook           = $throttle_class::WEBHOOK_SEND_HOOK;
		$log            = array();
		$requests       = 0;
		$fired          = 0;
		$timeout        = function () use ( &$requests ) {
			++$requests;

			return new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out after 3001 milliseconds' );
		};
		$count          = function () use ( &$fired ) {
			++$fired;
		};

		add_filter( 'pre_http_request', $timeout );
		add_action( 'gform_validationalerts_after_alert', $count );
		$listener = $this->capture_log( $log );

		list( $event, ) = $this->sample_single_event();
		$this->addon->dispatcher()->send_single( $event, array( 'webhook_url' => 'https://example.com/webhook' ) );

		// Run each scheduled attempt the way WP-Cron would, without waiting out the backoff.
		while ( $requests <= $throttle_class::WEBHOOK_MAX_ATTEMPTS ) {
			$next = null;

			foreach ( _get_cron_array() as $timestamp => $events ) {
				foreach ( isset( $events[ $hook ] ) ? $events[ $hook ] : array() as $scheduled ) {
					$next = array( $timestamp, $scheduled['args'] );
				}
			}

			if ( ! $next ) {
				break;
			}

			wp_unschedule_event( $next[0], $hook, $next[1] );
			$this->addon->dispatcher()->dispatch_scheduled_webhook( ...$next[1] );
		}

		remove_filter( 'pre_http_request', $timeout );
		remove_action( 'gform_validationalerts_after_alert', $count );
		remove_action( 'gform_pre_log_message', $listener, 10 );

		$log = implode( "\n", $log );

		$this->assertSame( $throttle_class::WEBHOOK_MAX_ATTEMPTS, $requests );
		$this->assertSame( 1, $fired );
		$this->assertFalse( $this->find_cron_event( $hook ) );
		$this->assertSame( '0', $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $throttle_class::WEBHOOK_JOB_OPTION_PREFIX ) . '%' ) ) );
		$this->assertStringContainsString( sprintf( 'giving up on webhook after %d attempts', $throttle_class::WEBHOOK_MAX_ATTEMPTS ), $log );
		$this->assertStringContainsString( 'timed out', $log );
		$this->assertStringNotContainsString( 'webhook responded with code 2', $log );
	}

	/**
	 * When wp_mail() fails, Send Test reports a failure and a real alert logs it; neither is
	 * logged as sent.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_failed_wp_mail_is_logged_and_not_reported_as_sent() {
		$log  = array();
		$fail = function () {
			return false;
		};

		add_filter( 'pre_wp_mail', $fail );
		$listener = $this->capture_log( $log );

		$result         = $this->addon->dispatcher()->send_test( 'email', array( 'a@example.com' ) );
		list( $event, ) = $this->sample_single_event();
		$this->addon->dispatcher()->send_single( $event, array( 'email_to' => array( 'a@example.com' ) ) );

		remove_filter( 'pre_wp_mail', $fail );
		remove_action( 'gform_pre_log_message', $listener, 10 );

		$log = implode( "\n", $log );

		$this->assertSame( 'dropped', $result['status'] );
		$this->assertNotEmpty( $result['message'] );
		$this->assertSame( 2, substr_count( $log, 'wp_mail to a@example.com failed' ), 'Both the test and the real alert are logged as failed.' );
		$this->assertStringNotContainsString( 'succeeded', $log );
	}

	// # PERMISSIONS ---------------------------------------------------------------------------------------------------

	/**
	 * Runs the Send Test AJAX handler as the current user and returns what it sent back.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param string $nonce The posted nonce.
	 *
	 * @return array { @type array|null $json The decoded JSON response, or null if none. @type int $requests HTTP requests made. }
	 */
	private function run_ajax_send_test( $nonce ) {
		$requests = 0;
		$http     = function () use ( &$requests ) {
			++$requests;

			return $this->mock_http_response_200();
		};
		$handler  = function () {
			return function ( $message ) {
				throw new WPDieException( (string) $message );
			};
		};

		$_POST    = array(
			'nonce'   => $nonce,
			'channel' => 'webhook',
			'value'   => 'https://example.com/webhook',
		);
		$_REQUEST = $_POST;

		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'wp_die_ajax_handler', $handler, 1 );
		add_filter( 'pre_http_request', $http );
		ob_start();

		try {
			$this->addon->ajax_send_test();
		} catch ( WPDieException $e ) {
			// wp_send_json_*() and a failed nonce check both end in wp_die().
			unset( $e );
		} finally {
			$output = ob_get_clean();
			remove_filter( 'wp_doing_ajax', '__return_true' );
			remove_filter( 'wp_die_ajax_handler', $handler, 1 );
			remove_filter( 'pre_http_request', $http );
			$_REQUEST = array();
		}

		return array(
			'json'     => json_decode( $output, true ),
			'requests' => $requests,
		);
	}

	/**
	 * Send Test needs a valid nonce and the add-on's settings capability (or Gravity Forms full
	 * access). A valid nonce alone is refused, and a refused request sends nothing.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_ajax_send_test_requires_nonce_and_capability() {
		$users = array(
			'logged out'              => 0,
			'subscriber'              => self::factory()->user->create( array( 'role' => 'subscriber' ) ),
			'editor'                  => self::factory()->user->create( array( 'role' => 'editor' ) ),
			'other Gravity Forms cap' => self::factory()->user->create( array( 'role' => 'subscriber' ) ),
			'add-on cap'              => self::factory()->user->create( array( 'role' => 'subscriber' ) ),
			'full access'             => self::factory()->user->create( array( 'role' => 'subscriber' ) ),
		);

		get_user_by( 'id', $users['other Gravity Forms cap'] )->add_cap( 'gravityforms_edit_settings' );
		get_user_by( 'id', $users['add-on cap'] )->add_cap( 'gravityforms_validationalerts' );
		get_user_by( 'id', $users['full access'] )->add_cap( 'gform_full_access' );

		foreach ( $users as $label => $user_id ) {
			wp_set_current_user( $user_id );
			$allowed = in_array( $label, array( 'add-on cap', 'full access' ), true );
			$result  = $this->run_ajax_send_test( wp_create_nonce( 'gfva_send_test' ) );

			$this->assertSame( $allowed, (bool) rgar( $result['json'], 'success' ), "{$label}: valid nonce" );
			$this->assertSame( $allowed ? 1 : 0, $result['requests'], "{$label}: a refused request sends nothing." );

			if ( ! $allowed ) {
				$this->assertSame( 'Access denied.', rgars( $result['json'], 'data/message' ), $label );
			}

			$bad_nonce = $this->run_ajax_send_test( 'not-a-nonce' );
			$this->assertNull( $bad_nonce['json'], "{$label}: a bad nonce stops before any response." );
			$this->assertSame( 0, $bad_nonce['requests'], "{$label}: a bad nonce sends nothing." );
		}

		wp_set_current_user( 0 );
	}

	// # IDEMPOTENCY KEY -----------------------------------------------------------------------------------------------

	/**
	 * Returns a pre_http_request callback that records each request's Idempotency-Key header
	 * ('' when missing) and answers with the given response.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param string[] $keys     Receives each request's key.
	 * @param array    $response The canned response.
	 *
	 * @return callable
	 */
	private function idempotency_key_spy( &$keys, $response ) {
		return function ( $pre, $args ) use ( &$keys, $response ) {
			$headers = isset( $args['headers'] ) && is_array( $args['headers'] ) ? array_change_key_case( $args['headers'] ) : array();
			$keys[]  = isset( $headers['idempotency-key'] ) ? $headers['idempotency-key'] : '';

			return $response;
		};
	}

	/**
	 * Runs every scheduled webhook send, including the retries each one schedules, the way
	 * WP-Cron would but without waiting out the backoff.
	 *
	 * @since 0.1.0-alpha.1
	 */
	private function run_scheduled_webhooks() {
		$hook = \Gravity_Forms\Gravity_Forms_Validation_Alerts\Throttle::WEBHOOK_SEND_HOOK;

		for ( $guard = 0; $guard < 20; $guard++ ) {
			$next = null;

			foreach ( _get_cron_array() as $timestamp => $events ) {
				foreach ( isset( $events[ $hook ] ) ? $events[ $hook ] : array() as $scheduled ) {
					$next = array( $timestamp, $scheduled['args'] );
				}
			}

			if ( ! $next ) {
				return;
			}

			wp_unschedule_event( $next[0], $hook, $next[1] );
			$this->addon->dispatcher()->dispatch_scheduled_webhook( ...$next[1] );
		}
	}

	/**
	 * Every attempt at one alert sends the same Idempotency-Key, and another alert (single or
	 * digest) gets a different one.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_webhook_retries_send_the_same_idempotency_key() {
		$keys         = array();
		$spy          = $this->idempotency_key_spy( $keys, $this->mock_http_response_500() );
		$destinations = array( 'webhook_url' => 'https://example.com/webhook' );

		list( $event, ) = $this->sample_single_event();

		add_filter( 'pre_http_request', $spy, 10, 2 );
		$this->addon->dispatcher()->send_single( $event, $destinations );
		$this->run_scheduled_webhooks();
		$this->addon->dispatcher()->send_single( $event, $destinations );
		$this->run_scheduled_webhooks();
		$this->addon->dispatcher()->send_digest( array( $event ), $destinations );
		$this->run_scheduled_webhooks();
		remove_filter( 'pre_http_request', $spy, 10 );

		$attempts = \Gravity_Forms\Gravity_Forms_Validation_Alerts\Throttle::WEBHOOK_MAX_ATTEMPTS;
		$alerts   = array_chunk( $keys, $attempts );

		$this->assertCount( 3 * $attempts, $keys );

		foreach ( $alerts as $alert_keys ) {
			$this->assertTrue( wp_is_uuid( $alert_keys[0] ), 'The key is a UUID.' );
			$this->assertSame( array( $alert_keys[0] ), array_unique( $alert_keys ), 'Every retry sends the same key.' );
		}

		$this->assertCount( 3, array_unique( array_column( $alerts, 0 ) ), 'Each alert gets its own key.' );
	}

	/**
	 * A single alert's key is stored in its job when scheduled, so two overlapping cron runs of
	 * that job, which both read the job before either deletes it, send the same key.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_overlapping_runs_of_one_job_send_the_same_key() {
		$keys  = array();
		$spy   = $this->idempotency_key_spy( $keys, $this->mock_http_response_200() );
		$hook  = \Gravity_Forms\Gravity_Forms_Validation_Alerts\Throttle::WEBHOOK_SEND_HOOK;
		$args  = null;
		$job   = null;

		list( $event, ) = $this->sample_single_event();
		$this->addon->dispatcher()->send_single( $event, array( 'webhook_url' => 'https://example.com/webhook' ) );

		foreach ( _get_cron_array() as $events ) {
			foreach ( isset( $events[ $hook ] ) ? $events[ $hook ] : array() as $scheduled ) {
				$args = $scheduled['args'];
			}
		}

		$job = get_option( $args[0] );

		add_filter( 'pre_http_request', $spy, 10, 2 );
		$this->addon->dispatcher()->dispatch_scheduled_webhook( ...$args );
		add_option( $args[0], $job, '', false ); // The second runner read the job before the first deleted it.
		$this->addon->dispatcher()->dispatch_scheduled_webhook( ...$args );
		remove_filter( 'pre_http_request', $spy, 10 );

		$this->assertTrue( wp_is_uuid( $job['key'] ), 'The key is stored when the job is scheduled.' );
		$this->assertSame( array( $job['key'], $job['key'] ), $keys );

		wp_unschedule_hook( $hook );
	}

	/**
	 * The header survives an args filter that replaces the headers (as the ntfy examples do),
	 * and a key the filter sets itself is sent unchanged, with no second copy.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_idempotency_key_header_and_args_filter() {
		$seen    = array();
		$capture = function ( $pre, $args ) use ( &$seen ) {
			$seen[] = $args['headers'];

			return $this->mock_http_response_200();
		};
		$replace = function ( $args ) {
			$args['headers'] = array( 'Title' => 'Validation failure' );

			return $args;
		};
		$own_key = function ( $args ) {
			$args['headers']['idempotency-key'] = 'from-the-filter';

			return $args;
		};

		add_filter( 'pre_http_request', $capture, 10, 2 );

		add_filter( 'gform_validationalerts_webhook_args', $replace );
		$this->addon->dispatcher()->send_test( 'webhook', 'https://example.com/webhook' );
		remove_filter( 'gform_validationalerts_webhook_args', $replace );

		add_filter( 'gform_validationalerts_webhook_args', $own_key );
		$this->addon->dispatcher()->send_test( 'webhook', 'https://example.com/webhook' );
		remove_filter( 'gform_validationalerts_webhook_args', $own_key );

		$this->addon->dispatcher()->send_test( 'webhook', 'https://example.com/webhook' );

		remove_filter( 'pre_http_request', $capture, 10 );

		$this->assertSame( 'Validation failure', $seen[0]['Title'] );
		$this->assertTrue( wp_is_uuid( $seen[0]['Idempotency-Key'] ), 'Added after the filter replaced the headers.' );
		$this->assertSame( array( 'Content-Type' => 'application/json', 'idempotency-key' => 'from-the-filter' ), $seen[1] );
		$this->assertNotSame( $seen[0]['Idempotency-Key'], $seen[2]['Idempotency-Key'], 'Each Send Test gets a new key.' );
	}

	/**
	 * A filter that sets the headers as a raw string still gets the key, unless the string
	 * already has one.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_idempotency_key_with_string_headers_from_the_filter() {
		$seen    = array();
		$capture = function ( $pre, $args ) use ( &$seen ) {
			$seen[] = array_change_key_case( (array) $args['headers'] );

			return $this->mock_http_response_200();
		};

		add_filter( 'pre_http_request', $capture, 10, 2 );

		foreach ( array( "Content-Type: text/plain\r\nTitle: Validation failure", "Title: Validation failure\r\nIdempotency-Key: from-the-filter" ) as $string ) {
			$filter = function ( $args ) use ( $string ) {
				$args['headers'] = $string;

				return $args;
			};

			add_filter( 'gform_validationalerts_webhook_args', $filter );
			$this->addon->dispatcher()->send_test( 'webhook', 'https://example.com/webhook' );
			remove_filter( 'gform_validationalerts_webhook_args', $filter );
		}

		remove_filter( 'pre_http_request', $capture, 10 );

		$this->assertSame( 'Validation failure', $seen[0]['title'] );
		$this->assertSame( 'text/plain', $seen[0]['content-type'] );
		$this->assertTrue( wp_is_uuid( $seen[0]['idempotency-key'] ) );
		$this->assertSame( 'from-the-filter', $seen[1]['idempotency-key'] );
	}

	/**
	 * When two cron runs of one job overlap and the other run deletes the job first, this run
	 * sends nothing.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_overlapping_run_that_loses_the_claim_sends_nothing() {
		global $wpdb;

		$requests = 0;
		$count    = function () use ( &$requests ) {
			++$requests;

			return $this->mock_http_response_200();
		};
		$hook     = \Gravity_Forms\Gravity_Forms_Validation_Alerts\Throttle::WEBHOOK_SEND_HOOK;
		$args     = null;

		list( $event, ) = $this->sample_single_event();
		$this->addon->dispatcher()->send_single( $event, array( 'webhook_url' => 'https://example.com/webhook' ) );

		foreach ( _get_cron_array() as $events ) {
			foreach ( isset( $events[ $hook ] ) ? $events[ $hook ] : array() as $scheduled ) {
				$args = $scheduled['args'];
			}
		}

		// The other run deletes the row after this run read the job, but before its own delete.
		$other_run = function ( $option ) use ( $args, $wpdb ) {
			if ( $option === $args[0] ) {
				$wpdb->delete( $wpdb->options, array( 'option_name' => $option ) );
			}
		};

		add_filter( 'pre_http_request', $count );
		add_action( 'delete_option', $other_run );
		$this->addon->dispatcher()->dispatch_scheduled_webhook( ...$args );
		remove_action( 'delete_option', $other_run );
		remove_filter( 'pre_http_request', $count );

		$this->assertSame( 0, $requests );

		wp_unschedule_hook( $hook );
	}

	/**
	 * A job scheduled before keys existed (legacy args, or a job option with no key) is sent
	 * with a new key, and its retry reuses it.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_job_without_a_key_gets_one_that_its_retry_reuses() {
		$keys = array();
		$spy  = $this->idempotency_key_spy( $keys, $this->mock_http_response_500() );

		add_filter( 'pre_http_request', $spy, 10, 2 );
		$this->addon->dispatcher()->dispatch_scheduled_webhook( 'https://example.com/webhook', array( 'event' => 'test' ), array( 'type' => 'single' ), 2 );
		$this->run_scheduled_webhooks();

		$job_option = \Gravity_Forms\Gravity_Forms_Validation_Alerts\Throttle::WEBHOOK_JOB_OPTION_PREFIX . 'oldjob';
		add_option(
			$job_option,
			array(
				'url'     => 'https://example.com/webhook',
				'payload' => array( 'event' => 'test' ),
				'alert'   => array( 'type' => 'single' ),
			),
			'',
			false
		);
		$this->addon->dispatcher()->dispatch_scheduled_webhook( $job_option, 2 );
		$this->run_scheduled_webhooks();
		remove_filter( 'pre_http_request', $spy, 10 );

		$this->assertCount( 4, $keys, 'Attempts 3 and 4 of each job.' );
		$this->assertTrue( wp_is_uuid( $keys[0] ) && wp_is_uuid( $keys[2] ) );
		$this->assertSame( $keys[0], $keys[1] );
		$this->assertSame( $keys[2], $keys[3] );
		$this->assertNotSame( $keys[0], $keys[2] );
	}


	/**
	 * Runs a callback with the given plugin settings saved, then puts the earlier settings
	 * back. GFAddOn caches plugin settings in a static array that outlives each test's
	 * database rollback, so Privacy Mode would otherwise leak into later tests.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param array    $settings The plugin settings to save.
	 * @param callable $callback The test body.
	 *
	 * @return void
	 */
	private function with_plugin_settings( $settings, $callback ) {
		$before = $this->addon->get_plugin_settings();
		$this->addon->update_plugin_settings( $settings );

		try {
			$callback();
		} finally {
			$this->addon->update_plugin_settings( is_array( $before ) ? $before : array() );
		}
	}

	/**
	 * An event carrying every kind of visitor data Privacy Mode removes.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @return array
	 */
	private function visitor_data_event() {
		return array(
			'form_id'          => 12,
			'form_title'       => 'Contact',
			'page'             => 1,
			'context'          => 'form-submit',
			'time'             => time(),
			'source_url'       => 'https://example.org/contact/?email=visitor%40example.com#step-2',
			'ip'               => '203.0.113.9',
			'failed_fields'    => array(
				array( 'id' => 3, 'label' => 'Email', 'message' => "This field requires a unique entry and 'visitor@example.com' has already been used" ),
			),
			'submitted_values' => array(
				array( 'id' => '1', 'label' => 'Name', 'value' => 'Jane Visitor' ),
			),
			'hints'            => array(
				array( 'type' => 'no_duplicates', 'id' => '3', 'label' => 'Email' ),
			),
		);
	}

	/**
	 * Asserts that a string holds none of visitor_data_event()'s visitor data.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param string $haystack What was sent.
	 * @param string $where    Which output, for the failure message.
	 *
	 * @return void
	 */
	private function assert_no_visitor_data( $haystack, $where ) {
		foreach ( array( 'visitor@example.com', 'visitor%40example.com', 'Jane Visitor', '203.0.113.9', 'unique entry', 'step-2' ) as $needle ) {
			$this->assertStringNotContainsString( $needle, $haystack, "$where should not contain '$needle'." );
		}
	}

	/**
	 * apply_privacy_mode() keeps the form, page, labels, and hints, drops the values, the IP,
	 * and every message, cuts the source URL to its path, and is safe to run twice.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_apply_privacy_mode_strips_visitor_data() {
		$event    = $this->addon->apply_privacy_mode( $this->visitor_data_event() );
		$original = $this->visitor_data_event();

		$this->assertSame( array(), $event['submitted_values'] );
		$this->assertSame( '', $event['ip'] );
		$this->assertSame( '', $event['failed_fields'][0]['message'] );
		$this->assertSame( 'Email', $event['failed_fields'][0]['label'] );
		$this->assertSame( 'https://example.org/contact/', $event['source_url'] );
		$this->assertSame( $original['hints'], $event['hints'] );
		$this->assertSame( 'Contact', $event['form_title'] );
		$this->assertTrue( $event['privacy_mode'] );
		$this->assertSame( $event, $this->addon->apply_privacy_mode( $event ) );
	}

	/**
	 * With Privacy Mode enabled, build_event() collects no values and no IP address, even
	 * for a form that opted into both.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_build_event_ignores_value_and_ip_opt_ins_in_privacy_mode() {
		list( $form, $settings ) = $this->build_form_with_value_fields( 9920, array( array( 'type' => 'text', 'id' => 1, 'label' => 'Name' ) ) );
		$settings['include_ip']  = '1';
		$post                    = array( 'is_submit_9920' => '1', 'input_1' => 'Jane Visitor' );
		$remote_addr             = isset( $_SERVER['REMOTE_ADDR'] ) ? $_SERVER['REMOTE_ADDR'] : null;
		$_SERVER['REMOTE_ADDR']  = '203.0.113.9';

		try {
			$event = $this->run_build_event( $form, $settings, $post );
			$this->assertSame( 'Jane Visitor', $event['submitted_values'][0]['value'], 'Without Privacy Mode the opt-ins apply.' );
			$this->assertSame( '203.0.113.9', $event['ip'] );

			$this->with_plugin_settings(
				array( 'privacy_mode' => '1' ),
				function () use ( $form, $settings, $post ) {
					$event = $this->run_build_event( $form, $settings, $post );
					$this->assertSame( array(), $event['submitted_values'] );
					$this->assertSame( '', $event['ip'] );
				}
			);
		} finally {
			$_SERVER['REMOTE_ADDR'] = $remote_addr;
		}
	}

	/**
	 * Privacy Mode is applied after the gform_validationalerts_event filter, so a filter
	 * can't put visitor data back, and before the throttle, so the digest queue never
	 * stores it.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_privacy_mode_runs_after_the_event_filter_and_keeps_the_digest_queue_clean() {
		$throttle                             = 'Gravity_Forms\\Gravity_Forms_Validation_Alerts\\Throttle';
		list( $form )                         = $this->build_form_with_value_fields( 9921, array( array( 'type' => 'text', 'id' => 1, 'label' => 'Name' ) ) );
		$form['gravityformsvalidationalerts'] = array( 'enabled' => '1' );
		$result                               = array(
			'is_valid'               => false,
			'form'                   => $form,
			'failed_validation_page' => 1,
		);
		$restore                              = function ( $event ) {
			$data = $this->visitor_data_event();

			return array_merge( $event, array_intersect_key( $data, array_flip( array( 'ip', 'source_url', 'failed_fields', 'submitted_values' ) ) ) );
		};

		$this->with_plugin_settings(
			array(
				'privacy_mode'          => '1',
				'webhook_enabled'       => '1',
				'webhook_url'           => 'https://example.com/webhook',
				'webhook_throttle_mode' => 'digest',
			),
			function () use ( $throttle, $result, $restore ) {
				add_filter( 'gform_validationalerts_event', $restore );
				$this->addon->maybe_alert( $result );
				remove_filter( 'gform_validationalerts_event', $restore );

				$queue = get_option( $throttle::digest_queue_option( 'webhook' ) );

				$this->assertCount( 1, $queue['events'] );
				$this->assertSame( 'Email', $queue['events'][0]['failed_fields'][0]['label'] );
				$this->assert_no_visitor_data( serialize( $queue ), 'The digest queue' );
			}
		);
	}

	/**
	 * A single alert in Privacy Mode: the email names the field and says what was left out,
	 * and the webhook's failed fields are only id and label.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_privacy_mode_single_email_and_webhook_hold_no_visitor_data() {
		$throttle = 'Gravity_Forms\\Gravity_Forms_Validation_Alerts\\Throttle';

		$this->with_plugin_settings(
			array( 'privacy_mode' => '1' ),
			function () use ( $throttle ) {
				$html    = '';
				$text    = '';
				$payload = null;
				$keep    = function ( $body ) use ( &$html ) {
					$html = $body;
					return $body;
				};
				$keep_t  = function ( $body ) use ( &$text ) {
					$text = $body;
					return $body;
				};
				$spy     = function ( $pre, $request ) use ( &$payload ) {
					$payload = $request['body'];
					return $this->mock_http_response_200();
				};

				add_filter( 'gform_validationalerts_email_rendered_body', $keep );
				add_filter( 'gform_validationalerts_email_text_body', $keep_t );
				reset_phpmailer_instance();
				// Straight to the dispatcher, as an event queued or built before the mode was enabled.
				$this->addon->dispatcher()->send_single(
					$this->visitor_data_event(),
					array(
						'email_to'    => array( 'a@example.com' ),
						'webhook_url' => 'https://example.com/webhook',
					)
				);
				remove_filter( 'gform_validationalerts_email_rendered_body', $keep );
				remove_filter( 'gform_validationalerts_email_text_body', $keep_t );

				add_filter( 'pre_http_request', $spy, 10, 2 );
				foreach ( _get_cron_array() as $events ) {
					if ( ! empty( $events[ $throttle::WEBHOOK_SEND_HOOK ] ) ) {
						$args = reset( $events[ $throttle::WEBHOOK_SEND_HOOK ] )['args'];
						$this->addon->dispatcher()->dispatch_scheduled_webhook( $args[0], $args[1] );
					}
				}
				remove_filter( 'pre_http_request', $spy, 10 );
				wp_unschedule_hook( $throttle::WEBHOOK_SEND_HOOK );

				$sent = tests_retrieve_phpmailer_instance()->get_sent( 0 );

				$this->assert_no_visitor_data( $html, 'The HTML email' );
				$this->assert_no_visitor_data( $text, 'The text email' );
				$this->assert_no_visitor_data( $sent->subject, 'The subject' );
				$this->assertStringContainsString( '"No Duplicates" is enabled for Email', $text );
				$this->assertStringContainsString( "- Email\n", $text );
				$this->assertStringContainsString( 'Privacy Mode: Submitted values, IP addresses, validation messages, and URL query strings are left out of this alert.', $text );
				$this->assertStringContainsString( 'https://example.org/contact/', $text );
				$this->assertStringContainsString( 'Privacy Mode:', $html );

				$this->assert_no_visitor_data( (string) $payload, 'The webhook payload' );
				$decoded = json_decode( $payload, true );
				$this->assertSame( array( array( 'id' => 3, 'label' => 'Email' ) ), $decoded['failed_fields'] );
				$this->assertSame( array(), $decoded['submitted_values'] );
				$this->assertArrayNotHasKey( 'ip', $decoded );
				$this->assertSame( 'https://example.org/contact/', $decoded['source_url'] );
				$this->assertTrue( $decoded['privacy_mode'] );
			}
		);
	}

	/**
	 * A digest sent in Privacy Mode strips events queued before it was enabled: no
	 * last_message, no last_ip, and no "Most recent error" line in the email.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_privacy_mode_digest_strips_events_queued_before_it_was_enabled() {
		$this->with_plugin_settings(
			array( 'privacy_mode' => '1' ),
			function () {
				$text    = '';
				$payload = null;
				$keep_t  = function ( $body ) use ( &$text ) {
					$text = $body;
					return $body;
				};
				$spy     = function ( $pre, $request ) use ( &$payload ) {
					$payload = $request['body'];
					return $this->mock_http_response_200();
				};
				$event   = $this->visitor_data_event();
				unset( $event['submitted_values'] );

				add_filter( 'gform_validationalerts_email_text_body', $keep_t );
				add_filter( 'pre_http_request', $spy, 10, 2 );
				$this->addon->dispatcher()->send_digest(
					array( $event, $event ),
					array(
						'email_to'    => array( 'a@example.com' ),
						'webhook_url' => 'https://example.com/webhook',
					)
				);
				remove_filter( 'pre_http_request', $spy, 10 );
				remove_filter( 'gform_validationalerts_email_text_body', $keep_t );

				$this->assert_no_visitor_data( $text, 'The digest email' );
				$this->assertStringNotContainsString( 'Most recent error', $text );
				$this->assertStringContainsString( "- Email (2)\n", $text );

				$this->assert_no_visitor_data( (string) $payload, 'The digest payload' );
				$decoded = json_decode( $payload, true );
				$this->assertSame( array( array( 'id' => 3, 'label' => 'Email', 'count' => 2 ) ), $decoded['fields'] );
				$this->assertArrayNotHasKey( 'last_ip', $decoded );
				$this->assertSame( 'https://example.org/contact/', $decoded['last_source_url'] );
				$this->assertTrue( $decoded['privacy_mode'] );
			}
		);
	}

	/**
	 * With Privacy Mode disabled, alerts are unchanged: messages, values, IP, and the full
	 * source URL go out, and there's no privacy_mode key or Privacy Mode line.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_privacy_mode_disabled_leaves_alerts_unchanged() {
		$this->with_plugin_settings(
			array( 'privacy_mode' => '0' ),
			function () {
				$text   = '';
				$keep_t = function ( $body ) use ( &$text ) {
					$text = $body;
					return $body;
				};

				add_filter( 'gform_validationalerts_email_text_body', $keep_t );
				$this->addon->dispatcher()->send_single( $this->visitor_data_event(), array( 'email_to' => array( 'a@example.com' ) ) );
				remove_filter( 'gform_validationalerts_email_text_body', $keep_t );

				$this->assertStringContainsString( 'unique entry', $text );
				$this->assertStringContainsString( 'Jane Visitor', $text );
				$this->assertStringContainsString( '203.0.113.9', $text );
				$this->assertStringContainsString( '?email=', $text );
				$this->assertStringNotContainsString( 'Privacy Mode', $text );
			}
		);
	}

	/**
	 * Send Test follows Privacy Mode, so the test shows what real alerts will look like.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_send_test_follows_privacy_mode() {
		$this->with_plugin_settings(
			array( 'privacy_mode' => '1' ),
			function () {
				$text    = '';
				$payload = null;
				$keep_t  = function ( $body ) use ( &$text ) {
					$text = $body;
					return $body;
				};
				$spy     = function ( $pre, $request ) use ( &$payload ) {
					$payload = json_decode( $request['body'], true );
					return $this->mock_http_response_200();
				};

				add_filter( 'gform_validationalerts_email_text_body', $keep_t );
				$this->addon->dispatcher()->send_test( 'email', array( 'a@example.com' ) );
				remove_filter( 'gform_validationalerts_email_text_body', $keep_t );

				add_filter( 'pre_http_request', $spy, 10, 2 );
				$this->addon->dispatcher()->send_test( 'webhook', 'https://example.com/webhook' );
				remove_filter( 'pre_http_request', $spy, 10 );

				$this->assertStringNotContainsString( 'Example message.', $text );
				$this->assertStringContainsString( 'Privacy Mode:', $text );
				$this->assertArrayNotHasKey( 'message', $payload['failed_fields'][0] );
				$this->assertTrue( $payload['privacy_mode'] );
			}
		);
	}

	/**
	 * The plugin settings page has the Privacy Mode toggle, described for screen readers, in
	 * the first section after the status line; the status line says when it's enabled.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_privacy_mode_setting_is_first_and_status_line_mentions_it() {
		$sections = $this->addon->plugin_settings_fields();
		$field    = $sections[1]['fields'][0];

		$this->assertSame( 'Privacy Mode', $sections[1]['title'] );
		$this->assertSame( 'privacy_mode', $field['name'] );
		$this->assertSame( 'toggle', $field['type'] );
		$this->assertSame( 'Enable Privacy Mode', $field['label'] );
		$this->assertStringContainsString( 'Takes effect when you save these settings.', $field['description'] );

		$this->with_plugin_settings(
			array( 'email_enabled' => '1', 'email_to' => 'a@example.com', 'privacy_mode' => '1' ),
			function () {
				$method = new ReflectionMethod( $this->addon, 'get_alerts_status_markup' );
				if ( PHP_VERSION_ID < 80100 ) {
					$method->setAccessible( true );
				}

				$this->assertStringContainsString( 'Privacy Mode is enabled', $method->invoke( $this->addon ) );
			}
		);
	}

	/**
	 * With Privacy Mode enabled, a form's tab renders neither opt-in, only a notice, and
	 * carries the saved choices through a save so they apply again once it's disabled.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_form_tab_hides_value_and_ip_opt_ins_in_privacy_mode() {
		$form  = array(
			'id'                           => 1,
			'title'                        => 'Contact',
			'fields'                       => array(),
			'gravityformsvalidationalerts' => array( 'include_values' => '1', 'include_ip' => '1' ),
		);
		$names = function () use ( $form ) {
			$fields = wp_list_pluck( $this->addon->form_settings_fields( $form ), 'fields' );

			return wp_list_pluck( call_user_func_array( 'array_merge', $fields ), 'name' );
		};

		$this->with_plugin_settings(
			array( 'email_enabled' => '1', 'email_to' => 'a@example.com', 'privacy_mode' => '1' ),
			function () use ( $names, $form ) {
				$list = $names();
				$this->assertContains( 'privacy_mode_notice', $list );
				$this->assertNotContains( 'include_values', $list );
				$this->assertNotContains( 'include_ip', $list );
				$this->assertContains( 'include_values_preserved_value', $list );
				$this->assertContains( 'include_ip_preserved_value', $list );

				$fields = call_user_func_array( 'array_merge', wp_list_pluck( $this->addon->form_settings_fields( $form ), 'fields' ) );
				// The status line's html is a render-time callable; only the strings matter here.
				$html = implode( '', array_filter( wp_list_pluck( wp_list_filter( $fields, array( 'type' => 'html' ) ), 'html' ), 'is_string' ) );
				$this->assertStringContainsString( 'name="_gform_setting_include_ip" value="1"', $html );
			}
		);

		$this->with_plugin_settings(
			array( 'email_enabled' => '1', 'email_to' => 'a@example.com', 'privacy_mode' => '0' ),
			function () use ( $names ) {
				$list = $names();
				$this->assertNotContains( 'privacy_mode_notice', $list );
				$this->assertContains( 'include_values', $list );
				$this->assertContains( 'include_ip', $list );
			}
		);
	}


	/**
	 * A webhook scheduled before Privacy Mode was enabled is stripped when it's delivered,
	 * keeps its Idempotency-Key, and a retry stores only the stripped payload. Listeners
	 * get a stripped alert context too.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_privacy_mode_strips_webhooks_scheduled_before_it_was_enabled() {
		$throttle = 'Gravity_Forms\\Gravity_Forms_Validation_Alerts\\Throttle';
		$args     = null;

		$this->with_plugin_settings(
			array( 'privacy_mode' => '0' ),
			function () use ( $throttle, &$args ) {
				$this->addon->dispatcher()->send_single( $this->visitor_data_event(), array( 'webhook_url' => 'https://example.com/webhook' ) );
				foreach ( _get_cron_array() as $events ) {
					if ( ! empty( $events[ $throttle::WEBHOOK_SEND_HOOK ] ) ) {
						$args = reset( $events[ $throttle::WEBHOOK_SEND_HOOK ] )['args'];
					}
				}
			}
		);
		wp_unschedule_hook( $throttle::WEBHOOK_SEND_HOOK );

		$job = get_option( $args[0] );
		$this->assertStringContainsString( '203.0.113.9', serialize( $job ), 'The job was stored before Privacy Mode, with visitor data.' );

		$this->with_plugin_settings(
			array( 'privacy_mode' => '1' ),
			function () use ( $throttle, $args, $job ) {
				$body     = null;
				$key      = null;
				$listened = null;
				$fail     = function ( $pre, $request ) use ( &$body, &$key ) {
					$body = $request['body'];
					$key  = $request['headers']['Idempotency-Key'];
					return array(
						'response' => array( 'code' => 503, 'message' => 'Unavailable' ),
						'body'     => '',
						'headers'  => array(),
					);
				};
				$listen   = function ( $alert ) use ( &$listened ) {
					$listened = $alert;
				};

				add_filter( 'pre_http_request', $fail, 10, 2 );
				$this->addon->dispatcher()->dispatch_scheduled_webhook( $args[0], $args[1] );
				remove_filter( 'pre_http_request', $fail, 10 );

				$this->assert_no_visitor_data( (string) $body, 'The delivered payload' );
				$this->assertSame( $job['key'], $key, 'The Idempotency-Key is kept.' );
				$decoded = json_decode( $body, true );
				$this->assertTrue( $decoded['privacy_mode'] );
				$this->assertSame( array( array( 'id' => 3, 'label' => 'Email' ) ), $decoded['failed_fields'] );

				// The 503 rescheduled the delivery: the retry's stored job holds no visitor data.
				$retry = null;
				foreach ( _get_cron_array() as $events ) {
					if ( ! empty( $events[ $throttle::WEBHOOK_SEND_HOOK ] ) ) {
						$retry = reset( $events[ $throttle::WEBHOOK_SEND_HOOK ] )['args'];
					}
				}
				$retry_job = get_option( $retry[0] );
				$this->assert_no_visitor_data( serialize( $retry_job ), 'The retry job' );
				$this->assertSame( $job['key'], $retry_job['key'] );

				add_action( 'gform_validationalerts_after_alert', $listen );
				add_filter( 'pre_http_request', array( $this, 'mock_http_response_200' ) );
				$this->addon->dispatcher()->dispatch_scheduled_webhook( $retry[0], $retry[1] );
				remove_filter( 'pre_http_request', array( $this, 'mock_http_response_200' ) );
				remove_action( 'gform_validationalerts_after_alert', $listen );

				// The listener ran and got a real alert context, not null or an empty array.
				$this->assertSame( 'single', $listened['type'] );
				$this->assertSame( 12, $listened['event']['form_id'] );
				$this->assert_no_visitor_data( serialize( $listened ), 'The after-alert context' );
			}
		);
		wp_unschedule_hook( $throttle::WEBHOOK_SEND_HOOK );
	}

	/**
	 * A queued event flagged private with any truthy value (a filter may set '1') is
	 * stripped in the digest even while Privacy Mode is disabled.
	 *
	 * @since 0.1.0-alpha.1
	 */
	public function test_digest_treats_any_truthy_privacy_flag_as_private() {
		$this->with_plugin_settings(
			array( 'privacy_mode' => '0' ),
			function () {
				$payload = null;
				$spy     = function ( $pre, $request ) use ( &$payload ) {
					$payload = $request['body'];
					return $this->mock_http_response_200();
				};
				$event                 = $this->visitor_data_event();
				$event['privacy_mode'] = '1';

				add_filter( 'pre_http_request', $spy, 10, 2 );
				$this->addon->dispatcher()->send_digest( array( $this->visitor_data_event(), $event ), array( 'webhook_url' => 'https://example.com/webhook' ) );
				remove_filter( 'pre_http_request', $spy, 10 );

				$this->assert_no_visitor_data( (string) $payload, 'The digest payload' );
				$this->assertTrue( json_decode( $payload, true )['privacy_mode'] );
			}
		);
	}
}
