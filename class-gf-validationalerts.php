<?php
/**
 * Gravity Forms Validation Alerts Add-On.
 *
 * @since   0.1.0-alpha.1
 * @package Gravity_Forms\Gravity_Forms_Validation_Alerts
 */

namespace Gravity_Forms\Gravity_Forms_Validation_Alerts;

defined( 'ABSPATH' ) || die();

\GFForms::include_addon_framework();

require_once plugin_dir_path( __FILE__ ) . 'includes/class-alert-dispatcher.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-throttle.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-email-renderer.php';

/**
 * Primary class for the Gravity Forms Validation Alerts Add-On.
 *
 * @since 0.1.0-alpha.1
 */
class GF_Validation_Alerts extends \GFAddOn {

	/**
	 * Contains an instance of this class, if available.
	 *
	 * @since 0.1.0-alpha.1
	 * @var GF_Validation_Alerts|null
	 */
	private static $_instance = null;

	/**
	 * Add-on version.
	 *
	 * @since 0.1.0-alpha.1
	 * @var string
	 */
	protected $_version = GF_VALIDATION_ALERTS_VERSION;

	/**
	 * Minimum Gravity Forms version.
	 *
	 * @since 0.1.0-alpha.1
	 * @var string
	 */
	protected $_min_gravityforms_version = GF_VALIDATION_ALERTS_MIN_GF_VERSION;

	/**
	 * Plugin slug.
	 *
	 * @since 0.1.0-alpha.1
	 * @var string
	 */
	protected $_slug = 'gravityformsvalidationalerts';

	/**
	 * Main plugin file path relative to the plugins directory.
	 *
	 * @since 0.1.0-alpha.1
	 * @var string
	 */
	protected $_path = 'gravityformsvalidationalerts/validationalerts.php';

	/**
	 * Full path to this class file.
	 *
	 * @since 0.1.0-alpha.1
	 * @var string
	 */
	protected $_full_path = __FILE__;

	/**
	 * Add-on URL.
	 *
	 * @since 0.1.0-alpha.1
	 * @var string
	 */
	protected $_url = 'https://gravityforms.com';

	/**
	 * Add-on title.
	 *
	 * @since 0.1.0-alpha.1
	 * @var string
	 */
	protected $_title = 'Gravity Forms Validation Alerts Add-On';

	/**
	 * Add-on short title.
	 *
	 * @since 0.1.0-alpha.1
	 * @var string
	 */
	protected $_short_title = 'Validation Alerts';

	/**
	 * Enables Rocketgenius auto-upgrade support.
	 *
	 * @since 0.1.0-alpha.1
	 * @var bool
	 */
	protected $_enable_rg_autoupgrade = true;

	/**
	 * Capabilities required by this add-on.
	 *
	 * @since 0.1.0-alpha.1
	 * @var array
	 */
	protected $_capabilities = array( 'gravityforms_validationalerts', 'gravityforms_validationalerts_uninstall' );

	/**
	 * Capability required to access the settings page.
	 *
	 * @since 0.1.0-alpha.1
	 * @var string
	 */
	protected $_capabilities_settings_page = 'gravityforms_validationalerts';

	/**
	 * Capability required to access form settings.
	 *
	 * @since 0.1.0-alpha.1
	 * @var string
	 */
	protected $_capabilities_form_settings = 'gravityforms_validationalerts';

	/**
	 * Capability required to uninstall the add-on.
	 *
	 * @since 0.1.0-alpha.1
	 * @var string
	 */
	protected $_capabilities_uninstall = 'gravityforms_validationalerts_uninstall';

	/**
	 * Alert dispatcher instance.
	 *
	 * @since 0.1.0-alpha.1
	 * @var Alert_Dispatcher|null
	 */
	private $dispatcher = null;

	/**
	 * Throttle instance.
	 *
	 * @since 0.1.0-alpha.1
	 * @var Throttle|null
	 */
	private $throttle = null;

	/**
	 * Email renderer instance.
	 *
	 * @since 0.1.0-alpha.1
	 * @var Email_Renderer|null
	 */
	private $email_renderer = null;

	/**
	 * Returns the singleton instance.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @return GF_Validation_Alerts
	 */
	public static function get_instance() {
		if ( null === self::$_instance ) {
			self::$_instance = new self();
		}

		return self::$_instance;
	}

	/**
	 * Registers add-on hooks.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @return void
	 */
	public function init() {
		parent::init();

		add_filter( 'gform_validation', array( $this, 'maybe_alert' ), 999, 2 );
		add_filter( 'cron_schedules', array( $this, 'add_cron_schedule' ) );
		add_action( Throttle::EMAIL_CRON_HOOK, array( $this, 'send_email_digest' ) );
		add_action( Throttle::WEBHOOK_CRON_HOOK, array( $this, 'send_webhook_digest' ) );
		add_action( Throttle::WEBHOOK_SEND_HOOK, array( $this->dispatcher(), 'dispatch_scheduled_webhook' ), 10, 4 );
		add_action( 'wp_ajax_gfva_send_test', array( $this, 'ajax_send_test' ) );

		// Self-heal the digest schedules in case a cron event was lost.
		$this->throttle()->reschedule( $this->get_plugin_settings() );
	}

	/**
	 * Returns the alert dispatcher, instantiating it on first use.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @return Alert_Dispatcher
	 */
	public function dispatcher() {
		if ( null === $this->dispatcher ) {
			$this->dispatcher = new Alert_Dispatcher( $this );
		}

		return $this->dispatcher;
	}

	/**
	 * Returns the throttle, instantiating it on first use.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @return Throttle
	 */
	public function throttle() {
		if ( null === $this->throttle ) {
			$this->throttle = new Throttle( $this );
		}

		return $this->throttle;
	}

	/**
	 * Returns the alert email renderer, instantiating it on first use.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @return Email_Renderer
	 */
	public function email_renderer() {
		if ( null === $this->email_renderer ) {
			$this->email_renderer = new Email_Renderer( $this );
		}

		return $this->email_renderer;
	}

	/**
	 * Returns the add-on menu icon.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @return string
	 */
	public function get_menu_icon() {
		return 'gform-icon--warning';
	}

	/**
	 * Returns the Labs disclaimer field for the top of the plugin settings page, matching other Labs
	 * add-ons: a non-dismissible Gravity Forms alert.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @return array An empty array when the notice is filtered off.
	 */
	private function get_labs_notice_fields() {
		/**
		 * Filters whether the "not officially supported" Labs disclaimer is shown on this
		 * add-on's plugin settings page.
		 *
		 * Deliberately not documented in README.md; internal implementation detail.
		 *
		 * @since 0.1.0-alpha.1
		 *
		 * @param bool $show_notice Whether to show the notice. Default true.
		 */
		if ( ! apply_filters( 'gform_validationalerts_show_labs_notice', true ) ) {
			return array();
		}

		return array(
			array(
				'name' => 'labs_notice',
				'type' => 'html',
				'html' => sprintf(
					'<div class="gform-alert gform-alert--notice"><span class="gform-alert__message">%s</span></div>',
					esc_html__( 'This is a Gravity Labs project and is not officially supported.', 'gravityformsvalidationalerts' )
				),
			),
		);
	}

	// # SETTINGS ------------------------------------------------------------------------------------------------------

	/**
	 * Defines plugin settings fields.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @return array
	 */
	public function plugin_settings_fields() {
		$every_failure_label = sprintf(
			/* translators: 1: maximum number of alerts, 2: number of minutes. */
			esc_html__( 'Every failure: alert on each failed submission, up to %1$d alerts every %2$d minutes across all forms', 'gravityformsvalidationalerts' ),
			Throttle::IMMEDIATE_CAP,
			Throttle::IMMEDIATE_WINDOW / MINUTE_IN_SECONDS
		);

		$sections = array(
			array(
				'title'       => esc_html__( 'Privacy Mode', 'gravityformsvalidationalerts' ),
				'description' => esc_html__( 'For healthcare, finance, and other sites that must keep personal or sensitive information out of email and third-party services. Alerts still name the form, the fields that failed validation, and the likely cause.', 'gravityformsvalidationalerts' ),
				'fields'      => array(
					array(
						'name'          => 'privacy_mode',
						'label'         => esc_html__( 'Enable Privacy Mode', 'gravityformsvalidationalerts' ),
						'type'          => 'toggle',
						'default_value' => '0',
						// GF links a field's own description to the toggle with aria-describedby,
						// so screen readers hear what it does along with its label and state.
						'description'   => esc_html__( 'Leaves submitted values, IP addresses, validation messages, and URL query strings out of every email and webhook alert, for all forms. Takes effect when you save these settings.', 'gravityformsvalidationalerts' ),
					),
				),
			),
			array(
				'title'       => esc_html__( 'Email Alerts', 'gravityformsvalidationalerts' ),
				'description' => esc_html__( 'Email and webhook alerts include the form name and ID, the fields that failed validation, and, unless Privacy Mode is enabled, each field\'s validation message. Submitted values are left out unless you enable "Include submitted values for selected fields" on a form\'s own Validation Alerts tab.', 'gravityformsvalidationalerts' ),
				'fields'      => array(
					array(
						'name'          => 'email_enabled',
						'label'         => esc_html__( 'Send email alerts', 'gravityformsvalidationalerts' ),
						'type'          => 'toggle',
						'default_value' => '0',
					),
					array(
						'name'                => 'email_to',
						'label'               => esc_html__( 'Default Email Recipient(s)', 'gravityformsvalidationalerts' ),
						'type'                => 'text',
						'class'               => 'medium',
						'default_value'       => get_option( 'admin_email' ),
						'placeholder'         => esc_attr__( 'you@example.com, team@example.com', 'gravityformsvalidationalerts' ),
						'description'         => esc_html__( 'Separate multiple addresses with commas.', 'gravityformsvalidationalerts' ),
						'validation_callback' => array( $this, 'validate_email_recipients' ),
						'dependency'          => array(
							'live'   => true,
							'fields' => array(
								array( 'field' => 'email_enabled' ),
							),
						),
					),
					array(
						'name'       => 'email_from_note',
						'type'       => 'html',
						'html'       => '<p class="description" style="margin: 0.3em 0 1.8em;">' . esc_html__( 'Alert emails are sent using your site\'s outgoing mail settings for the From address and From name.', 'gravityformsvalidationalerts' ) . '</p>',
						'dependency' => array(
							'live'   => true,
							'fields' => array(
								array( 'field' => 'email_enabled' ),
							),
						),
					),
					array(
						'name'       => 'send_test_email_tools',
						'type'       => 'html',
						'html'       => $this->get_form_send_test_markup( 'email', 'email_to' ),
						'dependency' => array(
							'live'   => true,
							'fields' => array(
								array( 'field' => 'email_enabled' ),
							),
						),
					),
				),
			),
			array(
				'title'      => esc_html__( 'Email Alert Frequency', 'gravityformsvalidationalerts' ),
				'dependency' => array(
					'live'   => true,
					'fields' => array(
						array( 'field' => 'email_enabled' ),
					),
				),
				'fields'     => array(
					array(
						'name'          => 'email_throttle_mode',
						'type'          => 'radio',
						'default_value' => 'rate_limit',
						'choices'       => array(
							array(
								'label' => $every_failure_label,
								'value' => 'immediate',
							),
							array(
								'label' => esc_html__( 'Rate limit: alert, then suppress repeats per form during a cooldown', 'gravityformsvalidationalerts' ),
								'value' => 'rate_limit',
							),
							array(
								'label' => esc_html__( 'Digest: collect failures and send a periodic summary', 'gravityformsvalidationalerts' ),
								'value' => 'digest',
							),
						),
					),
					array(
						'name'          => 'email_rate_limit_cooldown',
						'label'         => esc_html__( 'Cooldown', 'gravityformsvalidationalerts' ),
						'type'          => 'select',
						'default_value' => '300',
						/**
						 * Filters the Cooldown dropdown choices on the Email Alert Frequency settings.
						 *
						 * @since 0.1.0-alpha.1
						 *
						 * @param array $choices Array of settings-field choices ( label, value ); value
						 *                       is a cooldown length in seconds.
						 */
						'choices'       => apply_filters(
							'gform_validationalerts_email_rate_limit_cooldown_choices',
							array(
								array(
									'label' => esc_html__( '1 minute', 'gravityformsvalidationalerts' ),
									'value' => '60',
								),
								array(
									'label' => esc_html__( '5 minutes', 'gravityformsvalidationalerts' ),
									'value' => '300',
								),
								array(
									'label' => esc_html__( '15 minutes', 'gravityformsvalidationalerts' ),
									'value' => '900',
								),
								array(
									'label' => esc_html__( '30 minutes', 'gravityformsvalidationalerts' ),
									'value' => '1800',
								),
								array(
									'label' => esc_html__( '1 hour', 'gravityformsvalidationalerts' ),
									'value' => '3600',
								),
							)
						),
						'dependency'    => array(
							'live'   => true,
							'fields' => array(
								array(
									'field'  => 'email_throttle_mode',
									'values' => array( 'rate_limit' ),
								),
							),
						),
					),
					array(
						'name'          => 'email_digest_interval',
						'label'         => esc_html__( 'Digest Interval', 'gravityformsvalidationalerts' ),
						'type'          => 'select',
						'default_value' => 'hourly',
						/**
						 * Filters the Digest Interval dropdown choices on the Email Alert Frequency settings.
						 *
						 * @since 0.1.0-alpha.1
						 *
						 * @param array $choices Array of settings-field choices ( label, value ); value
						 *                       must be a valid WP-Cron schedule name (a WP core schedule,
						 *                       this plugin's own gfva_fifteen_minutes, or one registered
						 *                       via a cron_schedules filter).
						 */
						'choices'       => apply_filters(
							'gform_validationalerts_email_digest_interval_choices',
							array(
								array(
									'label' => esc_html__( 'Every 15 minutes', 'gravityformsvalidationalerts' ),
									'value' => Throttle::CRON_INTERVAL,
								),
								array(
									'label' => esc_html__( 'Hourly', 'gravityformsvalidationalerts' ),
									'value' => 'hourly',
								),
								array(
									'label' => esc_html__( 'Twice daily', 'gravityformsvalidationalerts' ),
									'value' => 'twicedaily',
								),
								array(
									'label' => esc_html__( 'Daily', 'gravityformsvalidationalerts' ),
									'value' => 'daily',
								),
							)
						),
						'dependency'    => array(
							'live'   => true,
							'fields' => array(
								array(
									'field'  => 'email_throttle_mode',
									'values' => array( 'digest' ),
								),
							),
						),
					),
				),
			),
			array(
				'title'  => esc_html__( 'Webhook Alerts', 'gravityformsvalidationalerts' ),
				'fields' => array(
					array(
						'name'          => 'webhook_enabled',
						'label'         => esc_html__( 'Send webhook alerts', 'gravityformsvalidationalerts' ),
						'type'          => 'toggle',
						'default_value' => '0',
					),
					array(
						'name'                => 'webhook_url',
						'label'               => esc_html__( 'Default Webhook URL', 'gravityformsvalidationalerts' ),
						'type'                => 'text',
						'class'               => 'medium',
						'description'         => esc_html__( 'Optional. If left blank, only forms with their own webhook URL send webhook alerts.', 'gravityformsvalidationalerts' ),
						'feedback_callback'   => array( $this, 'is_valid_webhook_url' ),
						'validation_callback' => array( $this, 'validate_webhook_url_optional' ),
						'dependency'          => array(
							'live'   => true,
							'fields' => array(
								array( 'field' => 'webhook_enabled' ),
							),
						),
					),
					array(
						'name'       => 'webhook_service_hint',
						'type'       => 'html',
						'html'       => $this->get_webhook_service_notice_markup( $this->get_plugin_setting( 'webhook_url' ) ),
						'dependency' => array(
							'live'   => true,
							'fields' => array(
								array( 'field' => 'webhook_enabled' ),
							),
						),
					),
					array(
						'name'       => 'send_test_webhook_tools',
						'type'       => 'html',
						'html'       => $this->get_form_send_test_markup( 'webhook', 'webhook_url' ),
						'dependency' => array(
							'live'   => true,
							'fields' => array(
								array( 'field' => 'webhook_enabled' ),
							),
						),
					),
				),
			),
			array(
				'title'      => esc_html__( 'Webhook Alert Frequency', 'gravityformsvalidationalerts' ),
				'dependency' => array(
					'live'   => true,
					'fields' => array(
						array( 'field' => 'webhook_enabled' ),
					),
				),
				'fields'     => array(
					array(
						'name'          => 'webhook_throttle_mode',
						'type'          => 'radio',
						'default_value' => 'rate_limit',
						'choices'       => array(
							array(
								'label' => $every_failure_label,
								'value' => 'immediate',
							),
							array(
								'label' => esc_html__( 'Rate limit: alert, then suppress repeats per form during a cooldown', 'gravityformsvalidationalerts' ),
								'value' => 'rate_limit',
							),
							array(
								'label' => esc_html__( 'Digest: collect failures and send a periodic summary', 'gravityformsvalidationalerts' ),
								'value' => 'digest',
							),
						),
					),
					array(
						'name'          => 'webhook_rate_limit_cooldown',
						'label'         => esc_html__( 'Cooldown', 'gravityformsvalidationalerts' ),
						'type'          => 'select',
						'default_value' => '300',
						/**
						 * Filters the Cooldown dropdown choices on the Webhook Alert Frequency settings.
						 *
						 * @since 0.1.0-alpha.1
						 *
						 * @param array $choices Array of settings-field choices ( label, value ); value
						 *                       is a cooldown length in seconds.
						 */
						'choices'       => apply_filters(
							'gform_validationalerts_webhook_rate_limit_cooldown_choices',
							array(
								array(
									'label' => esc_html__( '1 minute', 'gravityformsvalidationalerts' ),
									'value' => '60',
								),
								array(
									'label' => esc_html__( '5 minutes', 'gravityformsvalidationalerts' ),
									'value' => '300',
								),
								array(
									'label' => esc_html__( '15 minutes', 'gravityformsvalidationalerts' ),
									'value' => '900',
								),
								array(
									'label' => esc_html__( '30 minutes', 'gravityformsvalidationalerts' ),
									'value' => '1800',
								),
								array(
									'label' => esc_html__( '1 hour', 'gravityformsvalidationalerts' ),
									'value' => '3600',
								),
							)
						),
						'dependency'    => array(
							'live'   => true,
							'fields' => array(
								array(
									'field'  => 'webhook_throttle_mode',
									'values' => array( 'rate_limit' ),
								),
							),
						),
					),
					array(
						'name'          => 'webhook_digest_interval',
						'label'         => esc_html__( 'Digest Interval', 'gravityformsvalidationalerts' ),
						'type'          => 'select',
						'default_value' => 'hourly',
						/**
						 * Filters the Digest Interval dropdown choices on the Webhook Alert Frequency settings.
						 *
						 * @since 0.1.0-alpha.1
						 *
						 * @param array $choices Array of settings-field choices ( label, value ); value
						 *                       must be a valid WP-Cron schedule name (a WP core schedule,
						 *                       this plugin's own gfva_fifteen_minutes, or one registered
						 *                       via a cron_schedules filter).
						 */
						'choices'       => apply_filters(
							'gform_validationalerts_webhook_digest_interval_choices',
							array(
								array(
									'label' => esc_html__( 'Every 15 minutes', 'gravityformsvalidationalerts' ),
									'value' => Throttle::CRON_INTERVAL,
								),
								array(
									'label' => esc_html__( 'Hourly', 'gravityformsvalidationalerts' ),
									'value' => 'hourly',
								),
								array(
									'label' => esc_html__( 'Twice daily', 'gravityformsvalidationalerts' ),
									'value' => 'twicedaily',
								),
								array(
									'label' => esc_html__( 'Daily', 'gravityformsvalidationalerts' ),
									'value' => 'daily',
								),
							)
						),
						'dependency'    => array(
							'live'   => true,
							'fields' => array(
								array(
									'field'  => 'webhook_throttle_mode',
									'values' => array( 'digest' ),
								),
							),
						),
					),
				),
			),
			array(
				'title'       => esc_html__( 'Validation Alerts by Default', 'gravityformsvalidationalerts' ),
				'description' => esc_html__( 'Applies to new forms and to forms set to "Use the global default" on their own Validation Alerts tab. A form set to "Enabled for this form" or "Disabled for this form" there keeps that setting.', 'gravityformsvalidationalerts' ),
				'fields'      => array(
					array(
						'name'          => 'default_enabled',
						'type'          => 'toggle',
						'label'         => esc_html__( 'Enable Validation Alerts by default', 'gravityformsvalidationalerts' ),
						'default_value' => '1',
					),
					array(
						'type' => 'save',
					),
				),
			),
		);

		$top_fields = array(
			array(
				'name' => 'alerts_status',
				'type' => 'html',
				// A callable runs at render time, after a save; these fields are built before it.
				'html' => function () {
					return $this->get_alerts_status_markup();
				},
			),
		);

		return array_merge( array( array( 'fields' => array_merge( $this->get_labs_notice_fields(), $top_fields ) ) ), $sections );
	}

	/**
	 * Returns a one-line summary of whether alerts will be sent, built from the saved
	 * settings, so a site with both channels off doesn't look set up.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @return string
	 */
	private function get_alerts_status_markup() {
		$forms  = $this->get_own_setting_forms();
		$status = $this->get_alerts_status( $forms );

		$list = $this->get_own_setting_forms_html( $forms );

		// The list says "Enabled", but with both channels off nothing is sent.
		if ( $list && ! $this->get_plugin_setting( 'email_enabled' ) && ! $this->get_plugin_setting( 'webhook_enabled' ) ) {
			$list .= '<p class="gfva-status-note">' . esc_html__( 'No alerts are sent while both email and webhook alerts are disabled.', 'gravityformsvalidationalerts' ) . '</p>';
		}

		if ( $this->is_privacy_mode() ) {
			$list .= '<p class="gfva-status-note">' . esc_html__( 'Privacy Mode is enabled: alerts leave out submitted values, IP addresses, validation messages, and URL query strings.', 'gravityformsvalidationalerts' ) . '</p>';
		}

		return $this->get_status_box( $status['type'], $status['html'] . $list );
	}

	/**
	 * Works out, from the saved settings, whether any alert can be sent and to which forms.
	 * "Off" includes the cases where the switches are on but no form qualifies: the
	 * default is off and no form is set to Enabled, or only webhooks are on and no form
	 * has a URL.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param array|null $forms Forms with their own setting (see get_own_setting_forms()).
	 *
	 * @return array { @type string $type Gravity Forms alert type. @type string $message Plain text. }
	 */
	public function get_alerts_status( $forms = null ) {
		$forms           = null === $forms ? $this->get_own_setting_forms() : $forms;
		$default_enabled = $this->get_plugin_setting( 'default_enabled' );
		$default_off     = null !== $default_enabled && ! $default_enabled;
		$webhook_only    = ! $this->get_plugin_setting( 'email_enabled' ) && rgblank( $this->get_plugin_setting( 'webhook_url' ) );

		if ( ! $this->get_plugin_setting( 'email_enabled' ) && ! $this->get_plugin_setting( 'webhook_enabled' ) ) {
			return $this->status( 'error', __( 'Saved settings: alerts are disabled. Enable "Send email alerts" or "Send webhook alerts" below to start receiving them.', 'gravityformsvalidationalerts' ) );
		}

		if ( $default_off && empty( $forms['1'] ) ) {
			/* translators: 1: opening link tag to the "Enable Validation Alerts by default" setting, 2: closing link tag. */
			return $this->status( 'error', __( 'Saved settings: no form sends alerts. "%1$sEnable Validation Alerts by default%2$s" is disabled, and no form is set to "Enabled for this form" on its own Validation Alerts tab.', 'gravityformsvalidationalerts' ) );
		}

		if ( $webhook_only && empty( $forms['webhook'] ) ) {
			return $this->status( 'error', __( 'Saved settings: no form sends alerts. Only webhook alerts are enabled, and there\'s no webhook URL here or on any form.', 'gravityformsvalidationalerts' ) );
		}

		if ( $default_off ) {
			/* translators: 1: opening link tag to the "Enable Validation Alerts by default" setting, 2: closing link tag. */
			return $this->status( 'notice', __( 'Saved settings: alerts are enabled only for forms set to "Enabled for this form" on their own Validation Alerts tab. To cover the rest, enable the "%1$sEnable Validation Alerts by default%2$s" setting.', 'gravityformsvalidationalerts' ) );
		}

		if ( $webhook_only ) {
			return $this->status( 'notice', __( 'Saved settings: alerts are enabled only for forms with their own webhook URL. Enter a "Default Webhook URL" or enable "Send email alerts" below to cover the rest.', 'gravityformsvalidationalerts' ) );
		}

		return $this->status( 'success', __( 'Saved settings: alerts are enabled for all forms, except forms set to "Disabled for this form" on their own Validation Alerts tab.', 'gravityformsvalidationalerts' ) );
	}

	/**
	 * Builds a status for get_alerts_status(): the plain message (for Send Test and the test
	 * email) and the HTML one, where %1$s/%2$s wrap a link to the "by default" setting.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param string $type    Gravity Forms alert type.
	 * @param string $message Translated message, optionally with %1$s/%2$s link placeholders.
	 *
	 * @return array { @type string $type @type string $message Plain text. @type string $html Escaped HTML. }
	 */
	private function status( $type, $message ) {
		return array(
			'type'    => $type,
			'message' => sprintf( $message, '', '' ),
			'html'    => sprintf( esc_html( $message ), '<a href="#gform_setting_default_enabled">', '</a>' ),
		);
	}

	/**
	 * Returns a status line box for the top of a settings page. It describes the saved
	 * settings, so once any control changes it says so until the page is saved.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param string $type Gravity Forms alert type: notice, success, error, or info.
	 * @param string $html The message, already escaped.
	 *
	 * @return string HTML.
	 */
	private function get_status_box( $type, $html ) {
		ob_start();
		?>
		<div class="gform-alert gform-alert--<?php echo esc_attr( $type ); ?>" data-gfva-status aria-live="polite"><div class="gform-alert__message"><?php echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the callers. ?></div></div>
		<style>
			/* GF's success green (#22a753) is 3.12:1 on white; this is 5.06:1 (WCAG 1.4.3). */
			.gform-admin .gform-alert.gform-alert--success[data-gfva-status] {
				color: #1a7f3f;
			}
			.gform-admin [data-gfva-status] .gfva-status-list {
				margin: 0.5em 0 0 1.5em;
				padding: 0;
			}
			/* GF admin sets list-style: none on every ul li. */
			.gform-admin [data-gfva-status] .gfva-status-note,
			.gform-admin [data-gfva-status] .gfva-unsaved {
				display: block;
				margin: 0.5em 0 0;
			}
			.gform-admin [data-gfva-status] .gfva-status-list li {
				list-style: disc;
				margin: 0.25em 0 0;
			}
		</style>
		<script>
		( function() {
			document.addEventListener( 'DOMContentLoaded', function() {
				var form = document.getElementById( 'gform-settings' );
				var box  = document.querySelector( '[data-gfva-status] .gform-alert__message' );

				if ( ! form || ! box ) {
					return;
				}

				form.addEventListener( 'change', function() {
					if ( box.querySelector( '.gfva-unsaved' ) ) {
						return;
					}

					var note         = document.createElement( 'strong' );
					note.className   = 'gfva-unsaved';
					note.textContent = <?php echo wp_json_encode( __( 'You have unsaved changes; this summary updates after you save.', 'gravityformsvalidationalerts' ) ); ?>;
					box.appendChild( note );
				} );
			} );
		} )();
		</script>
		<?php
		return ob_get_clean();
	}

	/**
	 * Returns the forms with their own Validation Alerts settings: links to those set to
	 * Enabled ('1') or Disabled ('0'), and the IDs of forms with their own webhook URL.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @return array
	 */
	private function get_own_setting_forms() {
		$groups = array(
			'1'       => array(),
			'0'       => array(),
			'webhook' => array(),
		);

		foreach ( \GFAPI::get_forms() as $form ) {
			$enabled = (string) rgars( $form, $this->get_slug() . '/enabled' );

			if ( '1' === $enabled || '0' === $enabled ) {
				$url                  = admin_url( 'admin.php?page=gf_edit_forms&view=settings&subview=' . $this->get_slug() . '&id=' . (int) $form['id'] );
				$groups[ $enabled ][] = '<a href="' . esc_url( $url ) . '">' . esc_html( $form['title'] ) . '</a>';
			}

			if ( ! rgblank( rgars( $form, $this->get_slug() . '/webhook_url' ) ) ) {
				$url                 = admin_url( 'admin.php?page=gf_edit_forms&view=settings&subview=' . $this->get_slug() . '&id=' . (int) $form['id'] );
				$groups['webhook'][] = '<a href="' . esc_url( $url ) . '">' . esc_html( $form['title'] ) . '</a>';
			}
		}

		return $groups;
	}

	/**
	 * Lists the forms set to Enabled or Disabled on their own Validation Alerts tab, so the
	 * status line can say which forms ignore "Enable Validation Alerts by default".
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param array $groups Forms from get_own_setting_forms().
	 *
	 * @return string HTML, or '' when no form has its own setting.
	 */
	private function get_own_setting_forms_html( $groups ) {
		$lines = array();
		// ponytail: lists every form; cap the list if a site with hundreds of overrides shows up.
		if ( $groups['1'] ) {
			/* translators: %s: comma-separated links to forms. */
			$lines[] = sprintf( esc_html__( 'Set to "Enabled for this form" on their own tab: %s.', 'gravityformsvalidationalerts' ), implode( ', ', $groups['1'] ) );
		}
		if ( $groups['0'] ) {
			/* translators: %s: comma-separated links to forms. */
			$lines[] = sprintf( esc_html__( 'Set to "Disabled for this form" on their own tab: %s.', 'gravityformsvalidationalerts' ), implode( ', ', $groups['0'] ) );
		}
		// Only webhooks are on and there's no Default Webhook URL: these are the forms that alert.
		if ( $groups['webhook'] && ! $this->get_plugin_setting( 'email_enabled' ) && $this->get_plugin_setting( 'webhook_enabled' ) && rgblank( $this->get_plugin_setting( 'webhook_url' ) ) ) {
			/* translators: %s: comma-separated links to forms. */
			$lines[] = sprintf( esc_html__( 'Forms with their own webhook URL: %s.', 'gravityformsvalidationalerts' ), implode( ', ', $groups['webhook'] ) );
		}

		return $this->get_status_list( $lines );
	}

	/**
	 * Returns the lines under a status box's first sentence as a bulleted list.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param string[] $items Lines, already escaped.
	 *
	 * @return string HTML, or '' when there are no lines.
	 */
	private function get_status_list( $items ) {
		return $items ? '<ul class="gfva-status-list"><li>' . implode( '</li><li>', $items ) . '</li></ul>' : '';
	}

	/**
	 * Returns the markup and inline script for a single "Send Test" button, used on both the
	 * plugin settings page and the per-form Validation Alerts settings tab. The button is its
	 * own standalone settings field, shown or hidden entirely by GF's native field dependency
	 * (tied to that channel's toggle) — no custom JS toggle-watching needed.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param string $channel  The channel: email or webhook.
	 * @param string $field_id The id of this page's field holding the value to test (matches
	 *                         that settings field's own `name`: `email_to` or `webhook_url`).
	 *
	 * @return string
	 */
	private function get_form_send_test_markup( $channel, $field_id ) {
		$nonce        = wp_create_nonce( 'gfva_send_test' );
		$result_class = 'gfva-send-test-result-' . $channel . '-' . $field_id;

		ob_start();
		?>
		<p>
			<button type="button" class="button gfva-send-test" data-channel="<?php echo esc_attr( $channel ); ?>" data-field="<?php echo esc_attr( $field_id ); ?>" data-nonce="<?php echo esc_attr( $nonce ); ?>">
				<?php
				if ( 'email' === $channel ) {
					esc_html_e( 'Send Test Email', 'gravityformsvalidationalerts' );
				} else {
					esc_html_e( 'Send Test Webhook', 'gravityformsvalidationalerts' );
				}
				?>
			</button>
		</p>
		<div class="gfva-send-test-result <?php echo esc_attr( $result_class ); ?>" role="status" aria-live="polite"></div>
		<style>
			.gfva-send-test-result {
				margin: 0 0 1em;
			}
			/* GF's success green (#22a753) is 3.12:1 on white; this is 5.06:1 (WCAG 1.4.3). */
			.gform-admin .gform-alert.gform-alert--success.gfva-send-test-result {
				color: #1a7f3f;
			}
		</style>
		<script>
		( function() {
			document.addEventListener( 'DOMContentLoaded', function() {
				var button = document.querySelector( '.gfva-send-test[data-channel="<?php echo esc_js( $channel ); ?>"][data-field="<?php echo esc_js( $field_id ); ?>"]' );
				var result = document.querySelector( '.' + <?php echo wp_json_encode( $result_class ); ?> );

				if ( ! button || ! result ) {
					return;
				}

				button.addEventListener( 'click', function() {
					var field = document.getElementById( button.dataset.field );

					// aria-disabled, not disabled: disabling the focused button would drop
					// keyboard focus to the page body.
					if ( ! field || 'true' === button.getAttribute( 'aria-disabled' ) ) {
						return;
					}

					button.setAttribute( 'aria-disabled', 'true' );
					result.className   = 'gfva-send-test-result ' + <?php echo wp_json_encode( $result_class ); ?> + ' gform-alert gform-alert--info';
					result.textContent = <?php echo wp_json_encode( esc_html__( 'Sending…', 'gravityformsvalidationalerts' ) ); ?>;

					var data = new FormData();
					data.append( 'action', 'gfva_send_test' );
					data.append( 'nonce', button.dataset.nonce );
					data.append( 'channel', button.dataset.channel );
					data.append( 'value', field.value );

					fetch( ajaxurl, { method: 'POST', credentials: 'same-origin', body: data } )
						.then( function( response ) {
							return response.json();
						} )
						.then( function( response ) {
							result.innerHTML = response.data && response.data.message ? response.data.message : '';
							result.className = 'gfva-send-test-result ' + <?php echo wp_json_encode( $result_class ); ?> + ' gform-alert ' + ( response.success ? ( 'notice' === response.data.type ? 'gform-alert--notice' : 'gform-alert--success' ) : 'gform-alert--error' );
						} )
						.catch( function() {
							result.textContent = <?php echo wp_json_encode( esc_html__( 'Request failed.', 'gravityformsvalidationalerts' ) ); ?>;
							result.className   = 'gfva-send-test-result ' + <?php echo wp_json_encode( $result_class ); ?> + ' gform-alert gform-alert--error';
						} )
						.finally( function() {
							button.removeAttribute( 'aria-disabled' );
						} );
				} );
			} );
		} )();
		</script>
		<?php
		return ob_get_clean();
	}

	/**
	 * Builds the fields for a per-form channel toggle shown when that channel is off globally.
	 *
	 * The toggle is rendered off and aria-disabled (it can't be flipped on here, since the
	 * global setting is the ceiling — see resolve_destinations()), rather than disappearing.
	 * It posts under its own `_inert` name, so a second, separate `html` field carries a
	 * hidden input with this form's saved value so Save Settings doesn't wipe it out. That
	 * field also holds the toggle's disabled styles and click block. This can't be done with the
	 * toggle field's own `after_input` property: GF's Settings\Fields\Base declares it
	 * `protected`, but Toggle::markup() reads it via the global `rgobj()` helper, which can
	 * only see public properties — so `after_input` is a silent no-op on toggle fields in
	 * this GF version, confirmed by tracing Fields::create() -> Base::__construct().
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param string $name             The field name: `email_channel_enabled` or `webhook_channel_enabled`.
	 * @param string $label            The field label.
	 * @param string $description      Explanation shown beneath the toggle for why it's inert.
	 * @param array  $form_settings    This form's currently saved settings (for the real value).
	 * @param array  $enabled_only_dep Dependency array requiring just the form-level `enabled` toggle.
	 *
	 * @return array[] Two field definitions: the disabled toggle, then the hidden-input carrier.
	 */
	private function get_disabled_channel_toggle_fields( $name, $label, $description, $form_settings, $enabled_only_dep ) {
		// Not rgar( $form_settings, $name, '1' ): rgar() treats a stored '0' as empty and
		// silently substitutes the default whenever one is passed, which would make an
		// explicitly-saved "off" indistinguishable from "never saved" here.
		$saved = isset( $form_settings[ $name ] ) ? (string) $form_settings[ $name ] : '1';
		$value = '1' === $saved ? '1' : '0';
		$html  = sprintf(
			'<input type="hidden" name="_gform_setting_%1$s" value="%2$s" />',
			esc_attr( $name ),
			esc_attr( $value )
		);

		// aria-disabled, not disabled: GF hides a disabled toggle's checkbox with
		// display:none, which drops it from the tab order and from screen readers. This way
		// it stays reachable and is announced as unavailable, and every click (mouse, label,
		// or Space key) is blocked so it can't be switched on.
		$html .= sprintf(
			// An empty, dotted track: reads as unavailable without relying on color or fading.
			'<style>.gform-settings-field__toggle input[aria-disabled="true"] { cursor: not-allowed; } .gform-settings-field__toggle input[aria-disabled="true"] + .gform-field__toggle-container { background: transparent; border: 2px dotted #9092b2; } .gform-settings-field__toggle input[aria-disabled="true"] + .gform-field__toggle-container .gform-field__toggle-switch { background: #9092b2; } .gform-settings-field__toggle input[aria-disabled="true"]:focus-visible + .gform-field__toggle-container { outline: 2px solid #3e7da6; outline-offset: 2px; } @media (forced-colors: active) { .gform-settings-field__toggle input[aria-disabled="true"] + .gform-field__toggle-container .gform-field__toggle-switch { background: GrayText; } }</style>'
			. '<script>( function() { var toggle = document.getElementById( %s ); if ( toggle ) { toggle.addEventListener( "click", function( event ) { event.preventDefault(); } ); } } )();</script>',
			wp_json_encode( '_gform_setting_' . $name . '_inert' )
		);

		return array(
			// Shown off, under its own name: with the channel off globally nothing is sent,
			// so showing the saved "on" would mislead. The carrier below keeps the saved value.
			array(
				'name'          => $name . '_inert',
				'label'         => $label,
				'type'          => 'toggle',
				'default_value' => '0',
				'aria-disabled' => 'true',
				// Never stores "on", even if the click block above didn't run.
				'save_callback' => function () {
					return '0';
				},
				'description'   => $description,
				'dependency'    => $enabled_only_dep,
			),
			array(
				'name'       => $name . '_preserved_value',
				'type'       => 'html',
				'html'       => $html,
				'dependency' => $enabled_only_dep,
			),
		);
	}

	/**
	 * Builds a hidden-input carrier field for a saved value whose real field isn't part of
	 * the current render pass at all (omitted by a PHP if/else in form_settings_fields(),
	 * not merely hidden by a `dependency`). GFAddOn::save_form_settings() merges posted
	 * values over the existing stored settings, so a field that's missing from the posted
	 * values entirely is left untouched either way; this carrier exists only so that stays
	 * true even if a future add-on/version starts explicitly posting a value (e.g. '') for
	 * every field named in form_settings_fields() regardless of whether it rendered.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param string $name  The field name whose value to preserve.
	 * @param mixed  $value The value currently stored for that field.
	 *
	 * @return array A single `html` field definition.
	 */
	private function get_preserved_value_field( $name, $value ) {
		return array(
			'name' => $name . '_preserved_value',
			'type' => 'html',
			'html' => sprintf(
				'<input type="hidden" name="_gform_setting_%1$s" value="%2$s" />',
				esc_attr( $name ),
				esc_attr( (string) $value )
			),
		);
	}

	/**
	 * AJAX handler for the settings page "Send Test" buttons. Tests the email or webhook
	 * channel using whatever value is currently in that field, saved or not.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @return void
	 */
	public function ajax_send_test() {
		check_ajax_referer( 'gfva_send_test', 'nonce' );

		if ( ! $this->current_user_can_any( $this->_capabilities_settings_page ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Access denied.', 'gravityformsvalidationalerts' ) ) );
		}

		$channel = sanitize_key( rgpost( 'channel' ) );

		if ( 'email' === $channel ) {
			$recipients = array_filter( array_map( 'trim', explode( ',', (string) rgpost( 'value' ) ) ), array( $this, 'is_valid_email_recipient_entry' ) );

			if ( empty( $recipients ) ) {
				wp_send_json_error( array( 'message' => esc_html__( 'Enter at least one valid email address before sending a test.', 'gravityformsvalidationalerts' ) ) );
			}

			$result = $this->dispatcher()->send_test( 'email', array_values( $recipients ) );
		} elseif ( 'webhook' === $channel ) {
			$url = esc_url_raw( trim( (string) rgpost( 'value' ) ) );

			if ( ! $this->is_valid_webhook_url_required( $url ) ) {
				wp_send_json_error( array( 'message' => esc_html__( 'Enter a valid https:// webhook URL before sending a test.', 'gravityformsvalidationalerts' ) ) );
			}

			$result = $this->dispatcher()->send_test( 'webhook', $url );
		} else {
			wp_send_json_error( array( 'message' => esc_html__( 'Unknown channel.', 'gravityformsvalidationalerts' ) ) );
		}

		if ( 'success' === $result['status'] ) {
			// Say where it went and what to do next: the test used the field as typed, which
			// may not be saved, and an email can still land in spam.
			if ( 'email' === $channel ) {
				$message = sprintf(
					/* translators: %s: email address(es) the test was sent to. */
					esc_html__( 'Test email sent to %s. If it doesn\'t arrive in a few minutes, check spam. If you changed this field, click "Save Settings" to keep it.', 'gravityformsvalidationalerts' ),
					esc_html( implode( ', ', $recipients ) )
				);
			} else {
				$message = sprintf(
					/* translators: %d: HTTP status code returned by the webhook endpoint. */
					esc_html__( 'The webhook endpoint accepted the test (HTTP %d). If you changed this field, click "Save Settings" to keep it.', 'gravityformsvalidationalerts' ),
					(int) rgar( $result, 'code' )
				);
			}

			// The test ignores every on/off setting, so a pass can hide that nothing real
			// will be sent. Then it isn't a green success: say why nothing will be sent.
			$status = $this->get_alerts_status();
			$type   = 'success';

			if ( 'error' === $status['type'] ) {
				$type     = 'notice';
				$message .= ' ' . esc_html__( 'But no real alerts will be sent yet.', 'gravityformsvalidationalerts' ) . ' ' . esc_html( $status['message'] );
			}

			wp_send_json_success(
				array(
					'message' => $message,
					'type'    => $type,
				)
			);
		}

		$message = isset( $result['message'] ) ? $result['message'] : esc_html__( 'Could not send the test alert.', 'gravityformsvalidationalerts' );

		wp_send_json_error(
			array(
				'message' => $message . ' ' . $this->get_log_guidance_html( 'webhook' === $channel ? $url : null ),
			)
		);
	}

	/**
	 * Returns a sentence pointing to the Validation Alerts log for more detail on a failed
	 * test send, or to the Logging settings page to turn logging on if it's currently off.
	 * Never tells someone to "check the log" without saying where, or points at Logging
	 * settings that wouldn't actually have anything in them.
	 *
	 * For a webhook failure, also points at the reshaping filters: the log only records the
	 * endpoint's response, never the payload sent, so someone whose endpoint rejects the
	 * default JSON has no other way to find the fix. Shown for known services (Discord,
	 * Slack, etc.) too: their inline notice is built from the saved URL, so it isn't on
	 * the page yet when a newly typed URL is tested before saving.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param string|null $webhook_url The webhook URL that was tested, or null for an email test.
	 *
	 * @return string HTML.
	 */
	private function get_log_guidance_html( $webhook_url = null ) {
		$logging_url = admin_url( 'admin.php?page=gf_settings&subview=gravityformslogging' );

		if ( ! class_exists( '\GFLogging' ) || ! \GFLogging::is_enabled( $this->get_slug() ) ) {
			$html = sprintf(
				/* translators: %s: link text "Logging settings". */
				esc_html__( 'Logging for Validation Alerts is currently disabled, so no further detail was recorded for this attempt. Enable it under %s to see the full response next time.', 'gravityformsvalidationalerts' ),
				'<a href="' . esc_url( $logging_url ) . '">' . esc_html__( 'Logging settings', 'gravityformsvalidationalerts' ) . '</a>'
			);
		} else {
			$html = sprintf(
				/* translators: %s: link text "Logging settings". */
				esc_html__( 'See the Validation Alerts log under %s for the full response.', 'gravityformsvalidationalerts' ),
				'<a href="' . esc_url( $logging_url ) . '">' . esc_html__( 'Logging settings', 'gravityformsvalidationalerts' ) . '</a>'
			);
		}

		if ( null !== $webhook_url ) {
			$html .= ' ' . sprintf(
				// Translators: 1. Filter name "gform_validationalerts_webhook_payload", 2. Filter name "gform_validationalerts_webhook_args".
				esc_html__( 'If the endpoint expects something other than this add-on\'s default JSON payload, reshape it with the %1$s or %2$s filter.', 'gravityformsvalidationalerts' ),
				'<code>gform_validationalerts_webhook_payload</code>',
				'<code>gform_validationalerts_webhook_args</code>'
			);
		}

		return $html;
	}

	/**
	 * Saves plugin settings and reschedules the digest cron event to match the new throttle mode.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param array $settings The settings being saved.
	 *
	 * @return void
	 */
	public function update_plugin_settings( $settings ) {
		parent::update_plugin_settings( $settings );

		$this->throttle()->reschedule( $settings );
	}

	/**
	 * Returns how often a channel sends alerts, in words, matching Throttle::get_mode()
	 * (an unset or unknown mode is Rate limit).
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param string $channel The channel: email or webhook.
	 *
	 * @return string Plain text.
	 */
	public function get_frequency_summary( $channel ) {
		$mode = $this->get_plugin_setting( $channel . '_throttle_mode' );

		if ( 'immediate' === $mode ) {
			return sprintf(
				/* translators: 1: maximum number of alerts, 2: number of minutes. */
				__( 'every failure, up to %1$d alerts every %2$d minutes across all forms', 'gravityformsvalidationalerts' ),
				Throttle::IMMEDIATE_CAP,
				Throttle::IMMEDIATE_WINDOW / MINUTE_IN_SECONDS
			);
		}

		if ( 'digest' === $mode ) {
			$digests  = array(
				Throttle::CRON_INTERVAL => __( 'as a digest every 15 minutes', 'gravityformsvalidationalerts' ),
				'hourly'                => __( 'as an hourly digest', 'gravityformsvalidationalerts' ),
				'twicedaily'            => __( 'as a digest twice a day', 'gravityformsvalidationalerts' ),
				'daily'                 => __( 'as a daily digest', 'gravityformsvalidationalerts' ),
			);
			$interval = (string) $this->get_plugin_setting( $channel . '_digest_interval' );

			return isset( $digests[ $interval ] ) ? $digests[ $interval ] : __( 'as a periodic digest', 'gravityformsvalidationalerts' );
		}

		$cooldown = (int) $this->get_plugin_setting( $channel . '_rate_limit_cooldown' );
		$minutes  = max( 1, intdiv( $cooldown > 0 ? $cooldown : 300, MINUTE_IN_SECONDS ) );

		return sprintf(
			/* translators: %d: number of minutes. */
			_n( 'at most one alert every %d minute', 'at most one alert every %d minutes', $minutes, 'gravityformsvalidationalerts' ),
			$minutes
		);
	}

	/**
	 * Returns a summary, from the saved settings, of where this form's alerts go and how
	 * often, so nobody has to combine the global and per-form settings in their head.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param array|string $form_settings This form's saved settings ('' if never saved).
	 * @param array        $form          The form.
	 *
	 * @return string HTML.
	 */
	private function get_form_status_markup( $form_settings, $form ) {
		$form_settings = is_array( $form_settings ) ? $form_settings : array();
		$lines         = array();

		if ( ! $this->is_enabled_for_form( $form_settings ) ) {
			// Say which switch is responsible: this form's own Disabled, or the global default.
			if ( isset( $form_settings['enabled'] ) && '0' === (string) $form_settings['enabled'] ) {
				$type    = 'info';
				$lines[] = esc_html__( 'Saved settings: this form sends no validation alerts because it\'s set to "Disabled for this form" below.', 'gravityformsvalidationalerts' );
			} else {
				$type    = 'notice';
				$lines[] = sprintf(
					/* translators: 1: opening link tag to the "Enable Validation Alerts by default" setting, 2: closing link tag. */
					esc_html__( 'Saved settings: this form sends no validation alerts because "%1$sEnable Validation Alerts by default%2$s" is disabled. Choose "Enabled for this form" below to enable them.', 'gravityformsvalidationalerts' ),
					'<a href="' . esc_url( admin_url( 'admin.php?page=gf_settings&subview=' . $this->get_slug() ) . '#gform_setting_default_enabled' ) . '">',
					'</a>'
				);
			}
		} else {
			$destinations = $this->resolve_destinations( $form_settings, $form );

			if ( ! empty( $destinations['email_to'] ) ) {
				$lines[] = esc_html(
					sprintf(
						/* translators: 1: email address(es), 2: how often, e.g. "every failure". */
						__( 'Email to %1$s, %2$s.', 'gravityformsvalidationalerts' ),
						implode( ', ', $destinations['email_to'] ),
						$this->get_frequency_summary( 'email' )
					)
				);
			} else {
				$lines[] = $this->get_channel_off_line( 'email', $form_settings );
			}

			if ( '' !== $destinations['webhook_url'] ) {
				$lines[] = esc_html(
					sprintf(
						/* translators: 1: webhook host name, 2: how often, e.g. "every failure". */
						__( 'Webhook to %1$s, %2$s.', 'gravityformsvalidationalerts' ),
						wp_parse_url( $destinations['webhook_url'], PHP_URL_HOST ),
						$this->get_frequency_summary( 'webhook' )
					)
				);
			} else {
				$lines[] = $this->get_channel_off_line( 'webhook', $form_settings );
			}

			$type = ( empty( $destinations['email_to'] ) && '' === $destinations['webhook_url'] ) ? 'error' : 'success';

			$heading = 'error' === $type
				? esc_html__( 'Saved settings: alerts are enabled but have nowhere to go.', 'gravityformsvalidationalerts' )
				: esc_html__( 'Saved settings: alerts are enabled for this form.', 'gravityformsvalidationalerts' );

			return $this->get_status_box( $type, $heading . $this->get_status_list( $lines ) );
		}

		return $this->get_status_box( $type, implode( '', $lines ) );
	}

	/**
	 * Returns the form status line for a channel that sends nothing for this form, saying why:
	 * off for all forms, off for this form, or no recipient / URL. Matches resolve_destinations().
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param string $channel       email or webhook.
	 * @param array  $form_settings This form's saved settings.
	 *
	 * @return string HTML.
	 */
	private function get_channel_off_line( $channel, $form_settings ) {
		$key = $channel . '_channel_enabled';

		if ( ! $this->get_plugin_setting( $channel . '_enabled' ) ) {
			$line = 'email' === $channel
				/* translators: 1: opening link tag to the Validation Alerts settings page, 2: closing link tag. */
				? esc_html__( 'No email alerts: email alerts are disabled for all forms in %1$sValidation Alerts settings%2$s.', 'gravityformsvalidationalerts' )
				/* translators: 1: opening link tag to the Validation Alerts settings page, 2: closing link tag. */
				: esc_html__( 'No webhook alerts: webhook alerts are disabled for all forms in %1$sValidation Alerts settings%2$s.', 'gravityformsvalidationalerts' );

			return sprintf( $line, '<a href="' . esc_url( admin_url( 'admin.php?page=gf_settings&subview=' . $this->get_slug() ) ) . '">', '</a>' );
		}

		if ( isset( $form_settings[ $key ] ) && '1' !== (string) $form_settings[ $key ] ) {
			return 'email' === $channel
				? esc_html__( 'No email alerts: email alerts are disabled for this form below.', 'gravityformsvalidationalerts' )
				: esc_html__( 'No webhook alerts: webhook alerts are disabled for this form below.', 'gravityformsvalidationalerts' );
		}

		return 'email' === $channel
			? esc_html__( 'No email alerts: there\'s no valid email recipient for this form.', 'gravityformsvalidationalerts' )
			: esc_html__( 'No webhook alerts: there\'s no webhook URL for this form.', 'gravityformsvalidationalerts' );
	}

	/**
	 * Defines form settings fields.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param array $form The current form.
	 *
	 * @return array
	 */
	public function form_settings_fields( $form ) {
		$default_enabled        = $this->get_plugin_setting( 'default_enabled' );
		$global_default_enabled = ( $default_enabled === null ) ? true : (bool) $default_enabled;
		$global_default_label   = $global_default_enabled
			? esc_html__( 'Enabled', 'gravityformsvalidationalerts' )
			: esc_html__( 'Disabled', 'gravityformsvalidationalerts' );
		$settings_url           = esc_url( admin_url( 'admin.php?page=gf_settings&subview=gravityformsvalidationalerts' ) );
		$form_settings          = $this->get_form_settings( $form );

		// Dependents should show whenever alerts actually resolve enabled for this form:
		// either explicitly on, or left on "default" while the global default is currently
		// on. The global default can't change on this page, so this is safe to compute once.
		$enabled_dep_values = $global_default_enabled ? array( '1', 'default' ) : array( '1' );
		$enabled_only_dep   = array(
			'live'   => true,
			'fields' => array(
				array( 'field' => 'enabled', 'values' => $enabled_dep_values ),
			),
		);

		$sections = array(
			array(
				'title'  => esc_html__( 'Validation Alerts', 'gravityformsvalidationalerts' ),
				'fields' => array(
					array(
						'name' => 'form_status',
						'type' => 'html',
						// A callable runs at render time, after a save; these fields are built before it.
						'html' => function () use ( $form ) {
							$saved_form = \GFAPI::get_form( $form['id'] );
							$saved_form = is_array( $saved_form ) ? $saved_form : $form;

							return $this->get_form_status_markup( $this->get_form_settings( $saved_form ), $saved_form );
						},
					),
					array(
						'name'          => 'enabled',
						'label'         => esc_html__( 'Enable Validation Alerts for this form', 'gravityformsvalidationalerts' ),
						'type'          => 'radio',
						'default_value' => 'default',
						'choices'       => array(
							array(
								// Translators: %s is "On" or "Off", the global default's current value.
								'label' => sprintf( esc_html__( 'Use the global default (currently: %s)', 'gravityformsvalidationalerts' ), $global_default_label ),
								'value' => 'default',
							),
							array(
								'label' => esc_html__( 'Enabled for this form', 'gravityformsvalidationalerts' ),
								'value' => '1',
							),
							array(
								'label' => esc_html__( 'Disabled for this form', 'gravityformsvalidationalerts' ),
								'value' => '0',
							),
						),
					),
				),
			),
		);

		// Each section below is its own titled box (matching the plugin-wide settings page's
		// "Alert Destinations" / "Email Alert Frequency" pattern) rather than one long list, so
		// the section heading — not an inflated field label — is what marks each group, and the
		// grouping survives regardless of which toggle/notice variant renders inside it.
		$email_fields = array();

		// Email override fields only make sense, and are only shown, when email alerts are
		// enabled globally; otherwise a form-level override would silently do nothing.
		if ( $this->get_plugin_setting( 'email_enabled' ) ) {
			$email_fields[] = array(
				'name'          => 'email_channel_enabled',
				'label'         => esc_html__( 'Send email alerts for this form', 'gravityformsvalidationalerts' ),
				'type'          => 'toggle',
				'default_value' => '1',
				'dependency'    => $enabled_only_dep,
			);
			$email_fields[] = array(
				'name'          => 'override_email',
				'label'         => esc_html__( 'Override default email recipient(s)', 'gravityformsvalidationalerts' ),
				'description'   => sprintf(
					/* translators: %s: the default destination from the plugin settings (email recipients or webhook URL). */
					esc_html__( 'Default: %s', 'gravityformsvalidationalerts' ),
					esc_html( $this->get_plugin_setting( 'email_to' ) )
				),
				'type'          => 'toggle',
				'default_value' => '0',
				'dependency'    => array(
					'live'   => true,
					'fields' => array(
						array( 'field' => 'enabled', 'values' => $enabled_dep_values ),
						array( 'field' => 'email_channel_enabled' ),
					),
				),
			);
			$email_fields[] = array(
				'name'                => 'email_to',
				'label'               => esc_html__( 'Email Recipient(s)', 'gravityformsvalidationalerts' ),
				'type'                => 'text',
				'class'               => 'medium',
				'placeholder'         => esc_attr__( 'you@example.com, team@example.com', 'gravityformsvalidationalerts' ),
				'description'         => esc_html__( 'Separate multiple addresses with commas.', 'gravityformsvalidationalerts' ),
				'feedback_callback'   => array( $this, 'is_valid_email_list' ),
				'validation_callback' => array( $this, 'validate_email_recipients' ),
				'dependency'          => array(
					'live'   => true,
					'fields' => array(
						array( 'field' => 'enabled', 'values' => $enabled_dep_values ),
						array( 'field' => 'email_channel_enabled' ),
						array( 'field' => 'override_email' ),
					),
				),
			);
			$email_fields[] = array(
				'name'       => 'send_test_email_tools',
				'type'       => 'html',
				'html'       => $this->get_form_send_test_markup( 'email', 'email_to' ),
				'dependency' => array(
					'live'   => true,
					'fields' => array(
						array( 'field' => 'enabled', 'values' => $enabled_dep_values ),
						array( 'field' => 'email_channel_enabled' ),
						array( 'field' => 'override_email' ),
					),
				),
			);
		} else {
			$email_fields[] = array(
				'name'       => 'email_disabled_notice',
				'type'       => 'html',
				'html'       => '<div class="gform-alert gform-alert--notice"><span class="gform-alert__message">' . sprintf(
					// Translators: 1. Opening link tag to the Validation Alerts settings page, 2. Closing link tag.
					esc_html__( 'Email alerts are disabled in %1$sValidation Alerts settings%2$s. Enable "Send email alerts" there to use this toggle and set a recipient.', 'gravityformsvalidationalerts' ),
					sprintf( '<a href="%s">', $settings_url ),
					'</a>'
				) . '</span></div>',
				'dependency' => $enabled_only_dep,
			);
			$email_fields   = array_merge(
				$email_fields,
				$this->get_disabled_channel_toggle_fields(
					'email_channel_enabled',
					esc_html__( 'Send email alerts for this form', 'gravityformsvalidationalerts' ),
					sprintf(
						/* translators: 1: opening link tag to the Validation Alerts settings page, 2: closing link tag. */
						esc_html__( 'Unavailable while "Send email alerts" is disabled in %1$sValidation Alerts settings%2$s.', 'gravityformsvalidationalerts' ),
						'<a href="' . $settings_url . '">',
						'</a>'
					),
					$form_settings,
					$enabled_only_dep
				)
			);
			// override_email and email_to aren't rendered at all in this branch; carry their
			// stored values through so re-enabling email alerts later doesn't find them blank.
			$email_fields[] = $this->get_preserved_value_field( 'override_email', rgar( $form_settings, 'override_email' ) );
			$email_fields[] = $this->get_preserved_value_field( 'email_to', rgar( $form_settings, 'email_to' ) );
		}

		$sections[] = array(
			'title'      => esc_html__( 'Email Alerts', 'gravityformsvalidationalerts' ),
			'dependency' => $enabled_only_dep,
			'fields'     => $email_fields,
		);

		$webhook_fields = array();

		// Same reasoning for the webhook override: it is hidden entirely when webhook
		// alerts are off globally, since resolve_destinations() ignores the form-level
		// override in that case and a visible-but-inert field just misleads.
		if ( $this->get_plugin_setting( 'webhook_enabled' ) && rgblank( $this->get_plugin_setting( 'webhook_url' ) ) ) {
			// No global default webhook URL: there's nothing to fall back to, so this
			// form's URL is the only source once the channel toggle below is on.
			$webhook_fields[]    = array(
				'name'          => 'webhook_channel_enabled',
				'label'         => esc_html__( 'Send webhook alerts for this form', 'gravityformsvalidationalerts' ),
				'type'          => 'toggle',
				'default_value' => '1',
				'dependency'    => $enabled_only_dep,
			);
			$webhook_channel_dep = array(
				'live'   => true,
				'fields' => array(
					array( 'field' => 'enabled', 'values' => $enabled_dep_values ),
					array( 'field' => 'webhook_channel_enabled' ),
				),
			);
			// Optional: a blank URL just means this form sends no webhook alerts (see
			// resolve_destinations()), so it mustn't block saving the form's other settings.
			$webhook_fields[] = array(
				'name'                => 'webhook_url',
				'label'               => esc_html__( 'Webhook URL', 'gravityformsvalidationalerts' ),
				'type'                => 'text',
				'class'               => 'medium',
				'description'         => sprintf(
					/* translators: 1: opening link tag to the Validation Alerts settings page, 2: closing link tag. */
					esc_html__( 'Optional. There\'s no "Default Webhook URL" in %1$sValidation Alerts settings%2$s, so this form sends webhook alerts only if you enter a URL here.', 'gravityformsvalidationalerts' ),
					'<a href="' . $settings_url . '">',
					'</a>'
				),
				'feedback_callback'   => array( $this, 'is_valid_webhook_url' ),
				'validation_callback' => array( $this, 'validate_webhook_url_optional' ),
				'dependency'          => $webhook_channel_dep,
			);
			$webhook_fields[] = array(
				'name'       => 'webhook_service_hint',
				'type'       => 'html',
				'html'       => $this->get_webhook_service_notice_markup( rgar( $form_settings, 'webhook_url' ) ),
				'dependency' => $webhook_channel_dep,
			);
			$webhook_fields[] = array(
				'name'       => 'send_test_webhook_tools',
				'type'       => 'html',
				'html'       => $this->get_form_send_test_markup( 'webhook', 'webhook_url' ),
				'dependency' => $webhook_channel_dep,
			);
			// override_webhook isn't rendered in this branch (no global default to override);
			// carry its stored value through so a later-added global default sees it, rather
			// than resolve_destinations() treating the saved form as having never set it.
			$webhook_fields[] = $this->get_preserved_value_field( 'override_webhook', rgar( $form_settings, 'override_webhook' ) );
		} elseif ( $this->get_plugin_setting( 'webhook_enabled' ) ) {
			$webhook_fields[] = array(
				'name'          => 'webhook_channel_enabled',
				'label'         => esc_html__( 'Send webhook alerts for this form', 'gravityformsvalidationalerts' ),
				'type'          => 'toggle',
				'default_value' => '1',
				'dependency'    => $enabled_only_dep,
			);
			$webhook_fields[] = array(
				'name'          => 'override_webhook',
				'label'         => esc_html__( 'Override default webhook URL', 'gravityformsvalidationalerts' ),
				'description'   => sprintf(
					/* translators: %s: the default destination from the plugin settings (email recipients or webhook URL). */
					esc_html__( 'Default: %s', 'gravityformsvalidationalerts' ),
					esc_html( $this->get_plugin_setting( 'webhook_url' ) )
				),
				'type'          => 'toggle',
				// On for a form that saved its own URL before there was a global default, so
				// the toggle shows what resolve_destinations() actually does for it.
				'default_value' => ! isset( $form_settings['override_webhook'] ) && ! rgblank( rgar( $form_settings, 'webhook_url' ) ) ? '1' : '0',
				'dependency'    => array(
					'live'   => true,
					'fields' => array(
						array( 'field' => 'enabled', 'values' => $enabled_dep_values ),
						array( 'field' => 'webhook_channel_enabled' ),
					),
				),
			);
			$webhook_fields[] = array(
				'name'                => 'webhook_url',
				'label'               => esc_html__( 'Webhook URL', 'gravityformsvalidationalerts' ),
				'type'                => 'text',
				'class'               => 'medium',
				'feedback_callback'   => array( $this, 'is_valid_webhook_url' ),
				'validation_callback' => array( $this, 'validate_webhook_url_required' ),
				'dependency'          => array(
					'live'   => true,
					'fields' => array(
						array( 'field' => 'enabled', 'values' => $enabled_dep_values ),
						array( 'field' => 'webhook_channel_enabled' ),
						array( 'field' => 'override_webhook' ),
					),
				),
			);
			$webhook_fields[] = array(
				'name'       => 'webhook_service_hint',
				'type'       => 'html',
				'html'       => $this->get_webhook_service_notice_markup( rgar( $form_settings, 'webhook_url' ) ),
				'dependency' => array(
					'live'   => true,
					'fields' => array(
						array( 'field' => 'enabled', 'values' => $enabled_dep_values ),
						array( 'field' => 'webhook_channel_enabled' ),
						array( 'field' => 'override_webhook' ),
					),
				),
			);
			$webhook_fields[] = array(
				'name'       => 'send_test_webhook_tools',
				'type'       => 'html',
				'html'       => $this->get_form_send_test_markup( 'webhook', 'webhook_url' ),
				'dependency' => array(
					'live'   => true,
					'fields' => array(
						array( 'field' => 'enabled', 'values' => $enabled_dep_values ),
						array( 'field' => 'webhook_channel_enabled' ),
						array( 'field' => 'override_webhook' ),
					),
				),
			);
		} else {
			$webhook_fields[] = array(
				'name'       => 'webhook_disabled_notice',
				'type'       => 'html',
				'html'       => '<div class="gform-alert gform-alert--notice"><span class="gform-alert__message">' . sprintf(
					// Translators: 1. Opening link tag to the Validation Alerts settings page, 2. Closing link tag.
					esc_html__( 'Webhook alerts are disabled in %1$sValidation Alerts settings%2$s. Enable "Send webhook alerts" there to use this toggle and set a URL.', 'gravityformsvalidationalerts' ),
					sprintf( '<a href="%s">', $settings_url ),
					'</a>'
				) . '</span></div>',
				'dependency' => $enabled_only_dep,
			);
			$webhook_fields   = array_merge(
				$webhook_fields,
				$this->get_disabled_channel_toggle_fields(
					'webhook_channel_enabled',
					esc_html__( 'Send webhook alerts for this form', 'gravityformsvalidationalerts' ),
					sprintf(
						/* translators: 1: opening link tag to the Validation Alerts settings page, 2: closing link tag. */
						esc_html__( 'Unavailable while "Send webhook alerts" is disabled in %1$sValidation Alerts settings%2$s.', 'gravityformsvalidationalerts' ),
						'<a href="' . $settings_url . '">',
						'</a>'
					),
					$form_settings,
					$enabled_only_dep
				)
			);
			// override_webhook and webhook_url aren't rendered at all in this branch; carry
			// their stored values through so re-enabling webhook alerts later doesn't find
			// them blank.
			$webhook_fields[] = $this->get_preserved_value_field( 'override_webhook', rgar( $form_settings, 'override_webhook' ) );
			$webhook_fields[] = $this->get_preserved_value_field( 'webhook_url', rgar( $form_settings, 'webhook_url' ) );
		}

		$sections[] = array(
			'title'      => esc_html__( 'Webhook Alerts', 'gravityformsvalidationalerts' ),
			'dependency' => $enabled_only_dep,
			'fields'     => $webhook_fields,
		);

		// Privacy Mode leaves submitted values and the IP address out of every alert, so
		// neither opt-in is rendered: no way to turn them back on here, and no hidden but
		// focusable controls. GFAddOn::save_form_settings() merges over the stored settings,
		// so each form's saved choices are kept and return if Privacy Mode is disabled.
		if ( $this->is_privacy_mode() ) {
			$sections[] = array(
				'title'      => esc_html__( 'Privacy Mode', 'gravityformsvalidationalerts' ),
				'dependency' => $enabled_only_dep,
				'fields'     => array(
					array(
						'name' => 'privacy_mode_notice',
						'type' => 'html',
						'html' => sprintf(
							'<div class="gform-alert gform-alert--notice"><span class="gform-alert__message">%s</span></div>',
							sprintf(
								/* translators: 1: opening link tag to the Validation Alerts settings page, 2: closing link tag. */
								esc_html__( 'Privacy Mode is enabled for all forms, so alerts never include submitted values, the visitor IP address, or validation messages. This form\'s earlier choices are kept and apply again if Privacy Mode is disabled in %1$sValidation Alerts settings%2$s.', 'gravityformsvalidationalerts' ),
								'<a href="' . $settings_url . '#gform_setting_privacy_mode">',
								'</a>'
							)
						),
					),
					$this->get_preserved_value_field( 'include_values', rgar( $form_settings, 'include_values' ) ),
					$this->get_preserved_value_field( 'include_ip', rgar( $form_settings, 'include_ip' ) ),
				),
			);

			return $this->default_to_saved_values( $sections, is_array( $form_settings ) ? $form_settings : array() );
		}

		$submitted_values_visibility = $this->get_submitted_values_visibility();

		if ( $submitted_values_visibility['visible'] ) {
			$digest_blocked_name = $submitted_values_visibility['blocked_label'];
			$digest_carrier_name = $submitted_values_visibility['carrier_label'];
			$value_fields        = array();

			$value_fields[] = array(
				'name'          => 'include_values',
				'label'         => esc_html__( 'Include submitted values for selected fields', 'gravityformsvalidationalerts' ),
				'type'          => 'toggle',
				'default_value' => '0',
				'dependency'    => $enabled_only_dep,
			);
			$value_fields[] = array(
				'name'       => 'pii_warning',
				'type'       => 'html',
				'html'       => '<div class="gform-alert gform-alert--notice"><span class="gform-alert__message">' . esc_html__( 'Warning: submitted values may contain personal or sensitive information (PII). Values are sent in plain text to the alert email recipients and webhook destination. Select only fields you\'re sure are safe to send and store.', 'gravityformsvalidationalerts' ) . '</span></div>',
				'dependency' => array(
					'live'   => true,
					'fields' => array(
						array( 'field' => 'enabled', 'values' => $enabled_dep_values ),
						array( 'field' => 'include_values' ),
					),
				),
			);

			// Only ever one blocked channel here: if both were digest (or digest/disabled),
			// $email_can_carry and $webhook_can_carry would both be false and this whole
			// section would already be omitted above.
			if ( '' !== $digest_blocked_name ) {
				$value_fields[] = array(
					'name'       => 'digest_mode_notice',
					'type'       => 'html',
					'html'       => sprintf(
						'<div class="gform-alert gform-alert--notice" role="status"><span class="gform-alert__message">%s</span></div>',
						sprintf(
							/* translators: 1: "Email Alert Frequency" or "Webhook Alert Frequency", 2: "email" or "webhook" (the other channel, lowercase mid-sentence), 3: opening link tag to the global settings page, 4: closing link tag. */
							esc_html__( '"%1$s" is set to "Digest", and digests never include submitted values. Only %2$s alerts will include the values selected below. Change this in %3$sValidation Alerts settings%4$s.', 'gravityformsvalidationalerts' ),
							$digest_blocked_name,
							$digest_carrier_name,
							'<a href="' . $settings_url . '">',
							'</a>'
						)
					),
					'dependency' => array(
						'live'   => true,
						'fields' => array(
							array( 'field' => 'enabled', 'values' => $enabled_dep_values ),
							array( 'field' => 'include_values' ),
						),
					),
				);
			}
			$value_fields[] = array(
				'name'       => 'value_fields',
				'label'      => esc_html__( 'Fields to include values for:', 'gravityformsvalidationalerts' ),
				'type'       => 'checkbox',
				'choices'    => $this->get_value_field_choices( $form ),
				'dependency' => array(
					'live'   => true,
					'fields' => array(
						array( 'field' => 'enabled', 'values' => $enabled_dep_values ),
						array( 'field' => 'include_values' ),
					),
				),
			);
			$value_fields[] = array(
				'name'       => 'value_fields_excluded_notice',
				'type'       => 'html',
				'html'       => '<p class="description">' . esc_html__( 'Password and payment card fields can\'t be included.', 'gravityformsvalidationalerts' ) . '</p>',
				'dependency' => array(
					'live'   => true,
					'fields' => array(
						array( 'field' => 'enabled', 'values' => $enabled_dep_values ),
						array( 'field' => 'include_values' ),
					),
				),
			);
			$value_fields[] = array(
				'name'       => 'value_fields_select_all_script',
				'type'       => 'html',
				'html'       => $this->get_select_all_value_fields_script(),
				'dependency' => array(
					'live'   => true,
					'fields' => array(
						array( 'field' => 'enabled', 'values' => $enabled_dep_values ),
						array( 'field' => 'include_values' ),
					),
				),
			);

			$sections[] = array(
				'title'      => esc_html__( 'Submitted Values', 'gravityformsvalidationalerts' ),
				'dependency' => $enabled_only_dep,
				'fields'     => $value_fields,
			);
		} elseif ( $this->get_plugin_setting( 'email_enabled' ) || $this->get_plugin_setting( 'webhook_enabled' ) ) {
			// Every channel that's on is set to Digest, which never carries values. Say why
			// the setting is missing instead of leaving it to vanish without a word.
			$sections[] = array(
				'title'      => esc_html__( 'Submitted Values', 'gravityformsvalidationalerts' ),
				'dependency' => $enabled_only_dep,
				'fields'     => array(
					array(
						'name' => 'values_digest_notice',
						'type' => 'html',
						'html' => sprintf(
							'<div class="gform-alert gform-alert--notice"><span class="gform-alert__message">%s</span></div>',
							sprintf(
								/* translators: 1: opening link tag to the global settings page, 2: closing link tag. */
								esc_html__( 'Submitted values can\'t be included because every channel that\'s on is set to "Digest", and digests never include them. To include them, change a channel\'s frequency in %1$sValidation Alerts settings%2$s.', 'gravityformsvalidationalerts' ),
								'<a href="' . $settings_url . '">',
								'</a>'
							)
						),
					),
				),
			);
		}

		$sections[] = array(
			'title'      => esc_html__( 'Visitor IP Address', 'gravityformsvalidationalerts' ),
			'dependency' => $enabled_only_dep,
			'fields'     => array(
				array(
					'name'          => 'include_ip',
					'label'         => esc_html__( 'Include the visitor IP address', 'gravityformsvalidationalerts' ),
					'type'          => 'toggle',
					'default_value' => '0',
					'dependency'    => $enabled_only_dep,
				),
				array(
					'name'       => 'ip_warning',
					'type'       => 'html',
					'html'       => '<div class="gform-alert gform-alert--notice"><span class="gform-alert__message">' . esc_html__( 'Warning: the IP address is sent in plain text to the alert email recipients and webhook destination. If your site is behind a proxy, load balancer, or CDN such as Cloudflare, it may be the proxy\'s address instead of the visitor\'s. A developer can correct it with the gform_validationalerts_event filter.', 'gravityformsvalidationalerts' ) . '</span></div>',
					'dependency' => array(
						'live'   => true,
						'fields' => array(
							array( 'field' => 'enabled', 'values' => $enabled_dep_values ),
							array( 'field' => 'include_ip' ),
						),
					),
				),
			),
		);

		return $this->default_to_saved_values( $sections, is_array( $form_settings ) ? $form_settings : array() );
	}

	/**
	 * Sets each field's and checkbox choice's default to its saved value.
	 *
	 * Gravity Forms skips a field whose dependency is unmet when saving, and an unchecked
	 * toggle posts nothing. It keeps the stored value, but the page drawn after saving a form
	 * as Disabled shows those hidden toggles at their defaults (on), and the next save would
	 * store that. Defaulting to the saved value shows them as they were.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param array $items         Sections, fields or choices.
	 * @param array $form_settings The form's saved Validation Alerts settings.
	 *
	 * @return array
	 */
	private function default_to_saved_values( $items, $form_settings ) {
		foreach ( $items as $key => $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$name = isset( $item['name'] ) && is_string( $item['name'] ) ? $item['name'] : '';

			if ( '' !== $name && isset( $form_settings[ $name ] ) && ! is_array( $form_settings[ $name ] ) ) {
				$items[ $key ]['default_value'] = (string) $form_settings[ $name ];
			}

			foreach ( array( 'fields', 'choices' ) as $children ) {
				if ( isset( $item[ $children ] ) && is_array( $item[ $children ] ) ) {
					$items[ $key ][ $children ] = $this->default_to_saved_values( $item[ $children ], $form_settings );
				}
			}
		}

		return $items;
	}

	/**
	 * Returns the script wiring up the "Select All" choice in the value fields checkbox list.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @return string
	 */
	private function get_select_all_value_fields_script() {
		return '<script>
			( function() {
				document.addEventListener( "DOMContentLoaded", function() {
					var container  = document.getElementById( "gform_setting_value_fields" );
					var selectAll  = document.getElementById( "select_all_value_fields" );

					if ( ! container || ! selectAll ) {
						return;
					}

					var checkboxes = function() {
						return Array.prototype.slice.call( container.querySelectorAll( "input[type=\'checkbox\']" ) ).filter( function( checkbox ) {
							return checkbox !== selectAll;
						} );
					};

					var syncSelectAll = function() {
						var boxes = checkboxes();
						selectAll.checked = boxes.length > 0 && boxes.every( function( checkbox ) {
							return checkbox.checked;
						} );
					};

					selectAll.addEventListener( "change", function() {
						checkboxes().forEach( function( checkbox ) {
							if ( checkbox.checked === selectAll.checked ) {
								return;
							}

							checkbox.checked = selectAll.checked;

							var hidden = checkbox.previousElementSibling;

							if ( hidden && "hidden" === hidden.type ) {
								hidden.value = selectAll.checked ? "1" : "0";
								hidden.dispatchEvent( new Event( "change" ) );
							}
						} );
					} );

					container.addEventListener( "change", function( event ) {
						if ( event.target && "checkbox" === event.target.type && event.target !== selectAll ) {
							syncSelectAll();
						}
					} );

					syncSelectAll();
				} );
			} )();
		</script>';
	}

	/**
	 * Determines whether the per-form "Submitted Values" section has any point in showing
	 * at all, and if so, whether one of the two channels is blocked from ever carrying
	 * submitted values because its global Frequency is set to Digest
	 * (Throttle::enqueue() always strips submitted_values before queuing a digest event,
	 * regardless of which fields are selected here).
	 *
	 * The section is hidden entirely when neither enabled channel can ever carry values
	 * (both disabled, both on Digest, or one of each) — showing the field checklist in
	 * that case would be actively misleading, not just unhelpfully unexplained.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @return array {
	 *     @type bool   $visible       Whether the section should render at all.
	 *     @type string $blocked_label Empty, or the one channel's Frequency field label
	 *                                 ("Email Alert Frequency" / "Webhook Alert Frequency")
	 *                                 when it alone is set to Digest while the other channel
	 *                                 can still carry values. Only ever one at a time here:
	 *                                 if both were blocked, $visible would already be false.
	 *     @type string $carrier_label Empty unless $blocked_label is set, in which case it
	 *                                 names the other channel ("Email" / "Webhook") — the
	 *                                 only one of the two that can carry submitted values.
	 * }
	 */
	private function get_submitted_values_visibility() {
		$email_enabled     = (bool) $this->get_plugin_setting( 'email_enabled' );
		$webhook_enabled   = (bool) $this->get_plugin_setting( 'webhook_enabled' );
		$email_is_digest   = 'digest' === $this->get_plugin_setting( 'email_throttle_mode' );
		$webhook_is_digest = 'digest' === $this->get_plugin_setting( 'webhook_throttle_mode' );
		$email_can_carry   = $email_enabled && ! $email_is_digest;
		$webhook_can_carry = $webhook_enabled && ! $webhook_is_digest;
		$visible           = $email_can_carry || $webhook_can_carry;
		$blocked_label     = '';
		$carrier_label     = '';

		if ( $visible && $email_enabled && $email_is_digest ) {
			$blocked_label = esc_html__( 'Email Alert Frequency', 'gravityformsvalidationalerts' );
			$carrier_label = esc_html__( 'webhook', 'gravityformsvalidationalerts' );
		} elseif ( $visible && $webhook_enabled && $webhook_is_digest ) {
			$blocked_label = esc_html__( 'Webhook Alert Frequency', 'gravityformsvalidationalerts' );
			$carrier_label = esc_html__( 'email', 'gravityformsvalidationalerts' );
		}

		return array(
			'visible'       => $visible,
			'blocked_label' => $blocked_label,
			'carrier_label' => $carrier_label,
		);
	}

	/**
	 * Returns one checkbox choice per alert-eligible form field for the value inclusion setting.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param array $form The current form.
	 *
	 * @return array
	 */
	private function get_value_field_choices( $form ) {
		$choices = array();

		foreach ( rgar( $form, 'fields', array() ) as $field ) {
			if ( $field->displayOnly || in_array( $field->get_input_type(), array( 'page', 'section', 'html', 'captcha' ), true ) ) {
				continue;
			}

			if ( $this->is_excluded_from_submitted_values( $field ) ) {
				continue;
			}

			$label = \GFFormsModel::get_label( $field ) . ' (ID ' . $field->id . ')';

			if ( $field->isRequired ) {
				$label .= ' ' . esc_html__( '(required)', 'gravityformsvalidationalerts' );
			}

			$choices[] = array(
				'name'  => 'value_field_' . $field->id,
				'label' => $label,
			);
		}

		if ( ! empty( $choices ) ) {
			// First, so keyboard and screen reader users reach it before the fields it controls.
			array_unshift(
				$choices,
				array(
					'name'  => 'select_all_value_fields',
					'label' => esc_html__( 'Select All', 'gravityformsvalidationalerts' ),
				)
			);
		}

		return $choices;
	}

	/**
	 * Feedback callback validating a comma-separated list of email addresses.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param string $value The setting value.
	 *
	 * @return bool|null
	 */
	public function is_valid_email_list( $value ) {
		if ( rgblank( $value ) ) {
			return null;
		}

		foreach ( array_map( 'trim', explode( ',', $value ) ) as $email ) {
			if ( ! is_email( $email ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Feedback callback validating a webhook URL.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param string $value The setting value.
	 *
	 * @return bool|null
	 */
	public function is_valid_webhook_url( $value ) {
		if ( rgblank( $value ) ) {
			return null;
		}

		return $this->is_valid_webhook_url_required( $value );
	}

	/**
	 * Validation callback blocking settings save unless the email recipient list is non-blank and valid.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param \Gravity_Forms\Gravity_Forms\Settings\Fields\Base $field The field being validated.
	 * @param string                                             $value The posted value.
	 *
	 * @return void
	 */
	public function validate_email_recipients( $field, $value ) {
		if ( ! $this->is_valid_email_recipients( $value ) ) {
			$field->set_error( esc_html__( 'Enter at least one valid email address. Separate multiple addresses with commas.', 'gravityformsvalidationalerts' ) );
		}
	}

	/**
	 * Validation callback blocking settings save unless the webhook URL is non-blank and valid.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param \Gravity_Forms\Gravity_Forms\Settings\Fields\Base $field The field being validated.
	 * @param string                                             $value The posted value.
	 *
	 * @return void
	 */
	public function validate_webhook_url_required( $field, $value ) {
		if ( ! $this->is_valid_webhook_url_required( $value ) ) {
			$field->set_error( esc_html__( 'Enter a valid https:// webhook URL.', 'gravityformsvalidationalerts' ) );
		}
	}

	/**
	 * Validation callback blocking settings save only if a non-blank webhook URL is invalid.
	 *
	 * Unlike validate_webhook_url_required(), a blank value is allowed here: it's a valid
	 * global state meaning no default webhook, relying entirely on per-form overrides.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param \Gravity_Forms\Gravity_Forms\Settings\Fields\Base $field The field being validated.
	 * @param string                                             $value The posted value.
	 *
	 * @return void
	 */
	public function validate_webhook_url_optional( $field, $value ) {
		if ( rgblank( $value ) ) {
			return;
		}

		if ( ! $this->is_valid_webhook_url( $value ) ) {
			$field->set_error( esc_html__( 'Enter a valid https:// webhook URL.', 'gravityformsvalidationalerts' ) );
		}
	}

	/**
	 * Returns whether a comma-separated list of email addresses is non-blank and valid.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param string $value The setting value.
	 *
	 * @return bool
	 */
	public function is_valid_email_recipients( $value ) {
		if ( rgblank( $value ) ) {
			return false;
		}

		foreach ( array_map( 'trim', explode( ',', $value ) ) as $entry ) {
			if ( '' === $entry || ! $this->is_valid_email_recipient_entry( $entry ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Returns whether a single, already-trimmed recipient entry is a valid email address.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param string $entry The trimmed entry.
	 *
	 * @return bool
	 */
	public function is_valid_email_recipient_entry( $entry ) {
		/**
		 * Filters whether a single email-recipient entry is valid.
		 *
		 * Deliberately not documented in README.md; internal implementation detail.
		 *
		 * @since 0.1.0-alpha.1
		 *
		 * @param bool   $is_valid Whether the entry is valid.
		 * @param string $entry    The trimmed entry.
		 */
		return (bool) apply_filters( 'gform_validationalerts_is_valid_email_recipient', is_email( $entry ), $entry );
	}

	/**
	 * Returns whether a webhook URL setting is non-blank, valid, and uses https.
	 *
	 * Also checked at send time, so a stale http:// setting is never posted in cleartext.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param string $value The setting value.
	 *
	 * @return bool
	 */
	public function is_valid_webhook_url_required( $value ) {
		if ( rgblank( $value ) ) {
			return false;
		}

		$is_valid = \GFCommon::is_valid_url( $value ) && 'https' === strtolower( (string) wp_parse_url( $value, PHP_URL_SCHEME ) );

		/**
		 * Filters whether a webhook URL is considered valid.
		 *
		 * Deliberately not documented in README.md; internal implementation detail.
		 *
		 * @since 0.1.0-alpha.1
		 *
		 * @param bool   $is_valid Whether the URL is valid.
		 * @param string $value    The webhook URL.
		 */
		return (bool) apply_filters( 'gform_validationalerts_is_valid_webhook_url', $is_valid, $value );
	}

	/**
	 * Chat/notification services whose webhooks reject this plugin's default JSON payload
	 * unless reshaped by a filter (see docs/webhook-formatting.md). Keyed by a stable
	 * internal slug, not the translated label, so detection stays correct regardless of
	 * the current locale.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @return array<string, array{label: string, filter: string, host: string}>
	 */
	private function get_known_webhook_services() {
		return array(
			'discord'     => array(
				'label'  => __( 'Discord', 'gravityformsvalidationalerts' ),
				'filter' => 'gform_validationalerts_webhook_payload',
				'host'   => 'discord.com',
			),
			'slack'       => array(
				'label'  => __( 'Slack', 'gravityformsvalidationalerts' ),
				'filter' => 'gform_validationalerts_webhook_payload',
				'host'   => 'hooks.slack.com',
			),
			'ntfy'        => array(
				'label'  => __( 'ntfy', 'gravityformsvalidationalerts' ),
				'filter' => 'gform_validationalerts_webhook_args',
				'host'   => 'ntfy.sh',
			),
			'google_chat' => array(
				'label'  => __( 'Google Chat', 'gravityformsvalidationalerts' ),
				'filter' => 'gform_validationalerts_webhook_payload',
				'host'   => 'chat.googleapis.com',
			),
			'teams'       => array(
				'label'  => __( 'Microsoft Teams', 'gravityformsvalidationalerts' ),
				'filter' => 'gform_validationalerts_webhook_payload',
				'host'   => 'logic.azure.com',
			),
		);
	}

	/**
	 * Detects whether a webhook URL points at a known chat/notification service that
	 * rejects this plugin's default JSON payload unless reshaped by a filter.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param string $url Webhook URL (global default or per-form override).
	 *
	 * @return string Service slug (a key from get_known_webhook_services()), or '' if the
	 *                URL doesn't match a known service.
	 */
	private function detect_known_webhook_service( $url ) {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );

		if ( '' === $host ) {
			return '';
		}

		foreach ( $this->get_known_webhook_services() as $slug => $service ) {
			if ( 'teams' === $slug ) {
				// Teams Workflows webhooks live on a region-specific logic.azure.com host; path is the stable signal.
				$path = (string) wp_parse_url( $url, PHP_URL_PATH );
				if ( false !== strpos( $host, $service['host'] ) && false !== strpos( $path, '/workflows/' ) ) {
					return $slug;
				}
				continue;
			}

			if ( $host === $service['host'] || '.' . $service['host'] === substr( $host, -strlen( '.' . $service['host'] ) ) ) {
				return $slug;
			}
		}

		return '';
	}

	/**
	 * Renders a notice pointing to the right reshaping filter when a webhook URL field's
	 * current value matches a known chat/notification service, so someone whose test
	 * alert fails (or whose message arrives malformed, e.g. ntfy accepting raw JSON as a
	 * plain-text body) finds the fix without reading logs.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param string $url The webhook URL field's current saved value.
	 *
	 * @return string Notice markup, or '' if the URL doesn't match a known service.
	 */
	private function get_webhook_service_notice_markup( $url ) {
		$slug = $this->detect_known_webhook_service( $url );

		if ( '' === $slug ) {
			return '';
		}

		$service = $this->get_known_webhook_services()[ $slug ];

		return '<div class="gform-alert gform-alert--notice"><span class="gform-alert__message">' . sprintf(
			// Translators: 1. Service name (e.g. "Discord"), 2. Filter name.
			esc_html__( '%1$s expects its own message format and will reject this add-on\'s default JSON payload. Use the %2$s filter to reshape it.', 'gravityformsvalidationalerts' ),
			esc_html( $service['label'] ),
			'<code>' . esc_html( $service['filter'] ) . '</code>'
		) . '</span></div>';
	}

	/**
	 * Returns this add-on's settings for a form, treating a blank `override_webhook` as never set.
	 *
	 * While there's no global default webhook URL (or webhook alerts are off globally), the
	 * override toggle isn't rendered and get_preserved_value_field() posts its stored value,
	 * which is '' for a form that never had the toggle. A saved '' means "never chosen", not
	 * "off": the form uses its own URL, so a global default added later must not take over.
	 * Used for both the settings page values and resolve_destinations().
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param array $form The form.
	 *
	 * @return array|mixed
	 */
	public function get_form_settings( $form ) {
		$settings = parent::get_form_settings( $form );

		if ( is_array( $settings ) && isset( $settings['override_webhook'] ) && '' === (string) $settings['override_webhook'] ) {
			unset( $settings['override_webhook'] );
		}

		return $settings;
	}

	// # VALIDATION LISTENER -------------------------------------------------------------------------------------------

	/**
	 * Determines if validation alerts are enabled for a form.
	 *
	 * The form-level "enabled" setting is a tri-state radio: '1' (always on),
	 * '0' (always off), or 'default' (inherit the global default). A form that
	 * has never had this settings page saved has no 'enabled' key at all, which
	 * is treated the same as 'default'. '1'/'' are also accepted for forms saved
	 * before this setting became a radio, when it was a toggle storing only
	 * those two values.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param array|false $form_settings The form's Validation Alerts settings.
	 *
	 * @return bool
	 */
	private function is_enabled_for_form( $form_settings ) {
		$value = ( is_array( $form_settings ) && array_key_exists( 'enabled', $form_settings ) )
			? $form_settings['enabled']
			: 'default';

		if ( '1' === $value ) {
			return true;
		}

		if ( '0' === $value || '' === $value ) {
			return false;
		}

		$default_enabled = $this->get_plugin_setting( 'default_enabled' );

		if ( $default_enabled === null ) {
			return true;
		}

		return (bool) $default_enabled;
	}

	/**
	 * Target for the gform_validation filter. Queues or dispatches an alert when validation failed.
	 *
	 * Runs at priority 999 so the final validation result, after other add-ons' filters, is observed.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param array  $validation_result The validation result: is_valid, form, failed_validation_page.
	 * @param string $context           The submission context: form-submit, api-submit or api-validate.
	 *
	 * @return array
	 */
	public function maybe_alert( $validation_result, $context = 'form-submit' ) {
		if ( rgar( $validation_result, 'is_valid' ) ) {
			return $validation_result;
		}

		// api-validate is a validation-only probe (e.g. REST /validate); no visitor was blocked.
		if ( 'api-validate' === $context ) {
			return $validation_result;
		}

		if ( \GFCommon::is_entry_detail_edit() ) {
			return $validation_result;
		}

		$form     = rgar( $validation_result, 'form' );
		$settings = $this->get_form_settings( $form );

		if ( ! $this->is_enabled_for_form( $settings ) ) {
			return $validation_result;
		}

		$this->log_debug( __METHOD__ . sprintf( '(): validation failed for form #%d (context: %s, page: %d).', rgar( $form, 'id' ), $context, rgar( $validation_result, 'failed_validation_page' ) ) );

		// This runs inside the visitor's gform_validation filter. An exception from building
		// the event, a third-party filter, or dispatch must not break their submission response.
		try {
			$this->send_alert( $validation_result, $context, $form, $settings );
		} catch ( \Throwable $e ) {
			$this->log_error( __METHOD__ . sprintf( '(): alert for form #%d failed: %s', rgar( $form, 'id' ), $e->getMessage() ) );
		}

		return $validation_result;
	}

	/**
	 * Builds the alert event for a failed validation and hands it to the throttle.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param array  $validation_result The validation result.
	 * @param string $context           The submission context: form-submit or api-submit.
	 * @param array  $form              The current form.
	 * @param array  $settings          The form settings for this add-on.
	 *
	 * @return void
	 */
	private function send_alert( $validation_result, $context, $form, $settings ) {
		$event = $this->build_event( $validation_result, $context, $settings );

		/**
		 * Filters the alert event record before throttling and dispatch.
		 *
		 * @since 0.1.0-alpha.1
		 *
		 * @param array  $event   The event record: form_id, form_title, page, context, time,
		 *                        source_url, ip, failed_fields, submitted_values, hints.
		 * @param array  $form    The current form.
		 * @param string $context The submission context: form-submit or api-submit.
		 */
		$event = apply_filters( 'gform_validationalerts_event', $event, $form, $context );

		// After the filter, so no filter can put visitor data back, and before the throttle,
		// so the digest queue never stores it.
		if ( $this->is_privacy_mode() ) {
			$event = $this->apply_privacy_mode( $event );
		}

		/**
		 * Allows an alert to be suppressed entirely.
		 *
		 * @since 0.1.0-alpha.1
		 *
		 * @param bool  $skip  Whether to skip this alert. Default false.
		 * @param array $event The event record.
		 * @param array $form  The current form.
		 */
		if ( apply_filters( 'gform_validationalerts_skip_alert', false, $event, $form ) ) {
			$this->log_debug( __METHOD__ . '(): alert skipped by the gform_validationalerts_skip_alert filter.' );

			return;
		}

		$destinations = $this->resolve_destinations( $settings, $form );

		if ( $this->get_plugin_setting( 'webhook_enabled' ) && empty( $destinations['webhook_url'] ) ) {
			$this->log_debug( __METHOD__ . sprintf( '(): Webhook alert not sent. Webhook alerts are enabled, but form #%d has no webhook URL and there is no global default.', rgar( $form, 'id' ) ) );
		}

		if ( empty( $destinations['email_to'] ) && empty( $destinations['webhook_url'] ) ) {
			$this->log_debug( __METHOD__ . '(): no alert destinations configured; skipping alert.' );

			return;
		}

		$this->throttle()->handle( $event, $destinations );
	}

	/**
	 * Builds the alert event record from a failed validation result.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param array  $validation_result The validation result.
	 * @param string $context           The submission context.
	 * @param array  $settings          The form settings for this add-on.
	 *
	 * @return array
	 */
	private function build_event( $validation_result, $context, $settings ) {
		$form             = rgar( $validation_result, 'form' );
		$privacy_mode     = $this->is_privacy_mode();
		$include_values   = ! $privacy_mode && (bool) rgar( $settings, 'include_values' );
		$failed_fields    = array();
		$submitted_values = array();
		$hints            = array();

		// Every page's inputs are posted on every submission (later pages carry defaults
		// like an Address field's state/country), but a Next click only submits the
		// current and earlier pages. Mirrors GFFormDisplay::validate(): the final submit
		// (target page 0) covers all pages. Gravity Forms loads GFFormDisplay only when needed.
		if ( ! class_exists( 'GFFormDisplay' ) ) {
			require_once \GFCommon::get_base_path() . '/form_display.php';
		}

		$source_page = \GFFormDisplay::get_source_page( (int) rgar( $form, 'id' ) );
		$is_final    = 0 === \GFFormDisplay::get_target_page( $form, $source_page, array() );

		foreach ( rgar( $form, 'fields', array() ) as $field ) {
			// Submitted values are collected independently of validation status, so a
			// visitor's already-entered contact fields (name, email, etc.) are captured
			// even when only a different field on the form failed validation.
			if ( $include_values && rgar( $settings, 'value_field_' . $field->id ) && ! $this->is_excluded_from_submitted_values( $field ) && $this->is_value_field_submitted( $field, $form, $source_page, $is_final ) ) {
				$raw_value = \GFFormsModel::get_field_value( $field );

				if ( $this->is_unentered_value( $field, $form, $raw_value ) ) {
					// Checked on the raw value: formatting adds labels (a product's
					// "Qty: , Price:") that would make an empty field look filled in.
					$value = '';
				} elseif ( in_array( $field->get_input_type(), array( 'fileupload', 'post_image' ), true ) ) {
					// File Upload's and Post Image's own get_value_entry_detail() each need a
					// saved entry (a download URL keyed to the entry ID; a pipe-delimited
					// string only assembled when the entry is saved) that doesn't exist yet
					// at validation time. Post Image's version even throws a TypeError when
					// handed the raw submission array instead of that string. Use the raw
					// submitted value for both instead of calling it.
					$value = $this->flatten_value( $raw_value );
				} else {
					// Delegates to each field type's own entry-detail formatting (same code
					// path GF itself uses for the entry detail page and {all_fields}), so
					// multi-input/array-shaped values (address, name, list with columns,
					// consent, etc.) render correctly without any field-type-specific code
					// here. Guarded: a third-party field type could have the same
					// submission-vs-entry-format mismatch just found in Post Image, and a
					// thrown exception here must never break the rest of validation.
					try {
						$value = $this->flatten_value( $field->get_value_entry_detail( $raw_value, array(), false, 'text', 'screen' ) );
					} catch ( \Throwable $e ) {
						$this->log_debug( __METHOD__ . sprintf( '(): get_value_entry_detail() failed for field #%d (type: %s): %s. Falling back to the raw submitted value.', $field->id, $field->get_input_type(), $e->getMessage() ) );
						$value = $this->flatten_value( $raw_value );
					}
				}

				if ( '' !== $value ) {
					$submitted_values[] = array(
						'id'    => (string) $field->id,
						'label' => \GFFormsModel::get_label( $field ),
						'value' => $value,
					);
				}
			}

			if ( ! $field->failed_validation ) {
				continue;
			}

			$failed_fields[] = array(
				'id'      => (string) $field->id,
				'label'   => \GFFormsModel::get_label( $field ),
				'message' => (string) $field->validation_message,
			);

			$hint = $this->get_failure_hint( $field, $form );

			if ( $hint ) {
				$hints[] = $hint;
			}
		}

		// Validation failed but no field says why: something other than a field's own
		// rules (another plugin's gform_validation filter, a form-level check) blocked it.
		if ( empty( $failed_fields ) ) {
			$hints[] = array( 'type' => 'no_field' );
		}

		// Only a 'form-submit' context (a visitor on a page with the embedded form) has a
		// meaningful source page. 'api-submit' (GF_API::submit_form(), REST API, etc.) has no
		// browser page at all; GFFormsModel::get_current_page_url() would return the API
		// endpoint itself in that case, which isn't a "submitted from" page and would mislead.
		// The URL can come from the visitor (Gravity Forms falls back to a posted
		// current_page_url on AJAX submissions), so keep it only when it's on this site;
		// otherwise anyone could put a link to any site in the alert email.
		$source_url = 'form-submit' === $context ? wp_validate_redirect( \GFFormsModel::get_current_page_url(), '' ) : '';
		$ip         = ! $privacy_mode && (bool) rgar( $settings, 'include_ip' ) ? $this->get_visitor_ip() : '';

		// An AJAX submission with no Referer and no posted current_page_url leaves Gravity Forms
		// with only the admin-ajax.php endpoint, which isn't the page the visitor was on.
		if ( $source_url && wp_parse_url( $source_url, PHP_URL_PATH ) === wp_parse_url( admin_url( 'admin-ajax.php' ), PHP_URL_PATH ) ) {
			$source_url = '';
		}

		return array(
			'form_id'          => (int) rgar( $form, 'id' ),
			'form_title'       => (string) rgar( $form, 'title' ),
			'page'             => (int) rgar( $validation_result, 'failed_validation_page' ),
			'context'          => $context,
			'time'             => time(),
			'source_url'       => $source_url,
			'ip'               => $ip,
			'failed_fields'    => $failed_fields,
			'submitted_values' => $submitted_values,
			// Email-only clues to whether a form setting, not the visitor, caused the failure.
			// Kept out of failed_fields, which goes into the webhook payload as-is.
			'hints'            => $hints,
		);
	}

	/**
	 * Returns a clue that a failed field's own settings, not the visitor, likely caused
	 * the failure: a payment field (gateway mode or a declined card), or No Duplicates
	 * rejecting a value that was entered.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param \GF_Field $field The failed field.
	 * @param array     $form  The form.
	 *
	 * @return array A hint (type, label), or an empty array.
	 */
	private function get_failure_hint( $field, $form ) {
		$label = \GFFormsModel::get_label( $field );

		if ( $this->is_card_field( $field ) ) {
			return array(
				'type'  => 'payment',
				'id'    => (string) $field->id,
				'label' => $label,
			);
		}

		if ( ! empty( $field->noDuplicates ) && ! $this->is_unentered_value( $field, $form, \GFFormsModel::get_field_value( $field ) ) ) {
			return array(
				'type'  => 'no_duplicates',
				'id'    => (string) $field->id,
				'label' => $label,
			);
		}

		return array();
	}

	/**
	 * Returns the current visitor's IP address, for an event's opt-in 'ip' field.
	 *
	 * This is the direct TCP peer address. On a site behind a reverse proxy or load
	 * balancer, that's the proxy's address, not the visitor's; REMOTE_ADDR is used
	 * as the default here (rather than trusting a header like X-Forwarded-For or
	 * CF-Connecting-IP out of the box) because those headers are trivially spoofable
	 * by the client whenever no proxy that actually sets them sits in front of the
	 * site. Sites that do sit behind a trusted proxy should override 'ip' on the
	 * event via the gform_validationalerts_event filter instead.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @return string
	 */
	private function get_visitor_ip() {
		return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	}

	/**
	 * Returns a URL without its query string and fragment, which can carry visitor data
	 * (an email address in ?email=, a token in #access_token=).
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param string $url The URL.
	 *
	 * @return string
	 */
	public function strip_url_query( $url ) {
		return (string) preg_replace( '/[?#].*$/s', '', (string) $url );
	}

	/**
	 * Returns whether Privacy Mode is enabled in the saved plugin settings.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @return bool
	 */
	public function is_privacy_mode() {
		return (bool) $this->get_plugin_setting( 'privacy_mode' );
	}

	/**
	 * Removes visitor data from an alert event: submitted values, the IP address, every
	 * validation message (Gravity Forms' No Duplicates message quotes the entered value, and
	 * payment gateway errors can repeat customer details), and the source URL's query string
	 * and fragment. Form, page, time, field labels, and hints are kept. Safe to run twice.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param array $event The event record.
	 *
	 * @return array The event record, marked with 'privacy_mode' => true.
	 */
	public function apply_privacy_mode( $event ) {
		$event['submitted_values'] = array();
		$event['ip']               = '';

		if ( ! empty( $event['failed_fields'] ) && is_array( $event['failed_fields'] ) ) {
			foreach ( $event['failed_fields'] as $i => $failed ) {
				// Kept as an empty string, not removed, so custom email templates that print
				// it don't hit an undefined index.
				$event['failed_fields'][ $i ]['message'] = '';
			}
		}

		if ( ! empty( $event['source_url'] ) ) {
			$event['source_url'] = $this->strip_url_query( $event['source_url'] );
		}

		$event['privacy_mode'] = true;

		return $event;
	}

	/**
	 * Whether a field is a card field from Gravity Forms or one of its payment add-ons.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param \GF_Field $field The field.
	 *
	 * @return bool
	 */
	private function is_card_field( $field ) {
		// ponytail: fixed list, add a type here when a new gateway add-on ships its own card field.
		$types = array( 'creditcard', 'stripe_creditcard', 'square_creditcard', 'paypal', 'mollie' );

		return in_array( $field->type, $types, true ) || in_array( $field->get_input_type(), $types, true );
	}

	/**
	 * Whether a field's value is never offered or included in submitted values: a Password
	 * field's plaintext, or any card field (masked number, brand and cardholder name).
	 * Checked both when building the per-field checklist and when collecting values, so a
	 * value_field_{id} setting saved before this exclusion (or edited directly) can't
	 * re-enable it.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param \GF_Field $field The field.
	 *
	 * @return bool
	 */
	private function is_excluded_from_submitted_values( $field ) {
		return $this->is_card_field( $field ) || 'password' === $field->get_input_type();
	}

	/**
	 * Whether the visitor actually submitted a field: it's on a page they've reached
	 * and not hidden by conditional logic.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param \GF_Field $field       The field.
	 * @param array     $form        The current form.
	 * @param int       $source_page The page the visitor submitted from.
	 * @param bool      $is_final    Whether this is the final submit (all pages count).
	 *
	 * @return bool
	 */
	private function is_value_field_submitted( $field, $form, $source_page, $is_final ) {
		if ( ! $is_final && (int) $field->pageNumber > $source_page ) {
			return false;
		}

		return ! \GFFormsModel::is_field_hidden( $form, $field, array() );
	}

	/**
	 * Whether a submitted field value holds nothing the visitor actually entered or chose.
	 *
	 * Covers values that are always posted even when the visitor left the field alone:
	 * blank inputs (including every cell of a List field), a calculated $0.00 total, a
	 * Single Product or Calculation product with no quantity (its name and price are
	 * hidden inputs), and an Address field holding only its default country or state.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param \GF_Field $field     The field.
	 * @param array     $form      The current form.
	 * @param mixed     $raw_value The raw submitted value from GFFormsModel::get_field_value().
	 *
	 * @return bool
	 */
	private function is_unentered_value( $field, $form, $raw_value ) {
		$blank = true;

		if ( is_array( $raw_value ) ) {
			array_walk_recursive(
				$raw_value,
				static function ( $value ) use ( &$blank ) {
					if ( ! rgblank( $value ) ) {
						$blank = false;
					}
				}
			);
		} else {
			$blank = rgblank( $raw_value );
		}

		if ( $blank ) {
			return true;
		}

		$input_type = $field->get_input_type();

		if ( 'total' === $input_type ) {
			return 0.0 === (float) \GFCommon::to_number( $raw_value );
		}

		if ( 'product' === $field->type && in_array( $input_type, array( 'singleproduct', 'calculation', 'hiddenproduct' ), true ) ) {
			// Same quantity rules as GFCommon::get_product_fields().
			$quantity_fields = \GFCommon::get_product_fields_by_type( $form, array( 'quantity' ), $field->id );
			$quantity_field  = reset( $quantity_fields );

			if ( $quantity_field ) {
				if ( \GFFormsModel::is_field_hidden( $form, $quantity_field, array() ) ) {
					return true;
				}

				$quantity = \GFFormsModel::get_field_value( $quantity_field );
			} elseif ( $field->disableQuantity ) {
				return false;
			} else {
				$quantity = rgar( $raw_value, $field->id . '.3' );
			}

			return (float) \GFCommon::to_number( (string) $quantity ) <= 0;
		}

		if ( 'address' === $input_type && is_array( $raw_value ) ) {
			$defaults = array( (string) $field->defaultCountry, (string) $field->defaultState, (string) $field->defaultProvince );

			// The country and US state dropdowns can post codes ("US", "IL") while the defaults are saved as names.
			if ( method_exists( $field, 'get_country_code' ) && '' !== $defaults[0] ) {
				$defaults[] = (string) $field->get_country_code( $defaults[0] );
			}

			if ( method_exists( $field, 'get_us_state_code' ) && '' !== $defaults[1] ) {
				$defaults[] = (string) $field->get_us_state_code( $defaults[1] );
			}

			$defaults = array_filter( $defaults );

			foreach ( $raw_value as $input_id => $value ) {
				if ( rgblank( $value ) ) {
					continue;
				}

				// Input .4 is the state/province and .6 the country, both pre-filled from the field's defaults.
				$input_number = substr( strrchr( (string) $input_id, '.' ), 1 );

				if ( in_array( $input_number, array( '4', '6' ), true ) && in_array( (string) $value, $defaults, true ) ) {
					continue;
				}

				return false;
			}

			return true;
		}

		return false;
	}

	/**
	 * Flattens a submitted field value to a truncated string for alert payloads.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param mixed $value The submitted value.
	 *
	 * @return string
	 */
	private function flatten_value( $value ) {
		if ( is_array( $value ) ) {
			$value = implode( ', ', array_filter( array_map( 'strval', $value ), 'strlen' ) );
		}

		$value = (string) $value;

		if ( mb_strlen( $value ) > 500 ) {
			$value = mb_substr( $value, 0, 500 ) . '…';
		}

		return $value;
	}

	/**
	 * Resolves the alert destinations for a form, falling back to the global defaults per channel.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param array $form_settings The form settings for this add-on.
	 * @param array $form          The current form.
	 *
	 * @return array Array with an email_to list and a webhook_url string; empty when a channel is off.
	 */
	public function resolve_destinations( $form_settings, $form = array() ) {
		$destinations = array(
			'email_to'    => array(),
			'webhook_url' => '',
		);

		// A key absent entirely (form settings saved before this per-channel toggle
		// existed) means enabled, matching the toggle's own default_value of '1'. Not
		// rgar( $form_settings, $name, '1' ): rgar() treats a stored '0' as empty and
		// silently substitutes the default whenever one is passed, which would make an
		// explicitly-saved "off" indistinguishable from "never saved" and defeat this
		// toggle entirely.
		$email_channel_on   = '1' === ( isset( $form_settings['email_channel_enabled'] ) ? (string) $form_settings['email_channel_enabled'] : '1' );
		$webhook_channel_on = '1' === ( isset( $form_settings['webhook_channel_enabled'] ) ? (string) $form_settings['webhook_channel_enabled'] : '1' );

		if ( $this->get_plugin_setting( 'email_enabled' ) && $email_channel_on ) {
			$email_to = (bool) rgar( $form_settings, 'override_email' ) ? rgar( $form_settings, 'email_to' ) : '';

			if ( rgblank( $email_to ) ) {
				$email_to = $this->get_plugin_setting( 'email_to' );
			}

			if ( ! rgblank( $email_to ) ) {
				$destinations['email_to'] = array_values(
					array_filter(
						array_map( 'trim', explode( ',', $email_to ) ),
						array( $this, 'is_valid_email_recipient_entry' )
					)
				);
			}
		}

		if ( $this->get_plugin_setting( 'webhook_enabled' ) && $webhook_channel_on ) {
			$global_webhook_url = $this->get_plugin_setting( 'webhook_url' );

			if ( rgblank( $global_webhook_url ) ) {
				// No global default: the form-level field is the only source, whether or
				// not "override" is checked, since form_settings_fields() shows it directly
				// (no override toggle) in this case. Blank means no webhook for this form.
				$webhook_url = rgar( $form_settings, 'webhook_url' );
			} elseif ( isset( $form_settings['override_webhook'] ) ) {
				$webhook_url = (bool) $form_settings['override_webhook'] ? rgar( $form_settings, 'webhook_url' ) : $global_webhook_url;
			} else {
				// override_webhook was never saved for this form, which only happens when
				// it was last saved while no global default existed (the toggle wasn't
				// rendered then). Keep using its own stored URL rather than silently
				// switching it over to the new global default.
				$webhook_url = rgar( $form_settings, 'webhook_url' );

				if ( rgblank( $webhook_url ) ) {
					$webhook_url = $global_webhook_url;
				}
			}

			if ( ! rgblank( $webhook_url ) ) {
				$destinations['webhook_url'] = (string) $webhook_url;
			}
		}

		/**
		 * Filters the resolved alert destinations for a form.
		 *
		 * Deliberately not documented in README.md; internal implementation detail.
		 *
		 * @since 0.1.0-alpha.1
		 *
		 * @param array $destinations Array with an email_to list and a webhook_url string.
		 * @param array $form         The current form.
		 */
		return apply_filters( 'gform_validationalerts_destinations', $destinations, $form );
	}

	// # DIGEST CRON ---------------------------------------------------------------------------------------------------

	/**
	 * Registers the fifteen-minute cron interval used by the digest mode.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param array $schedules Registered cron schedules.
	 *
	 * @return array
	 */
	public function add_cron_schedule( $schedules ) {
		$schedules[ Throttle::CRON_INTERVAL ] = array(
			'interval' => 900,
			'display'  => esc_html__( 'Every 15 minutes', 'gravityformsvalidationalerts' ),
		);

		return $schedules;
	}

	/**
	 * Target for the email digest cron event.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @return void
	 */
	public function send_email_digest() {
		$this->throttle()->send_digest( 'email' );
	}

	/**
	 * Target for the webhook digest cron event.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @return void
	 */
	public function send_webhook_digest() {
		$this->throttle()->send_digest( 'webhook' );
	}

	// # UNINSTALL -----------------------------------------------------------------------------------------------------

	/**
	 * Removes the add-on's options and scheduled events on uninstall.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @return bool
	 */
	public function uninstall() {
		Throttle::purge_state();

		return true;
	}
}
