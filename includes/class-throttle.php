<?php
/**
 * Controls how often validation failure alerts are sent.
 *
 * @since   0.1.0-alpha.1
 * @package Gravity_Forms\Gravity_Forms_Validation_Alerts
 */

namespace Gravity_Forms\Gravity_Forms_Validation_Alerts;

defined( 'ABSPATH' ) || die();

/**
 * Class Throttle
 *
 * Gates events by the configured throttle mode: immediate dispatch, per-form rate
 * limiting with a suppressed count, or a WP-Cron digest queue.
 *
 * @since 0.1.0-alpha.1
 */
class Throttle {

	/**
	 * Cron hook name for the digest event.
	 *
	 * @since 0.1.0-alpha.1
	 */
	const CRON_HOOK = 'gfva_send_digest';

	/**
	 * Custom cron interval key.
	 *
	 * @since 0.1.0-alpha.1
	 */
	const CRON_INTERVAL = 'gfva_fifteen_minutes';

	/**
	 * Option storing per-form rate limit state.
	 *
	 * @since 0.1.0-alpha.1
	 */
	const RATE_LIMIT_OPTION = 'gfva_rate_limit_state';

	/**
	 * Option storing the digest event queue.
	 *
	 * @since 0.1.0-alpha.1
	 */
	const DIGEST_QUEUE_OPTION = 'gfva_digest_queue';

	/**
	 * Maximum number of events held in the digest queue.
	 *
	 * @since 0.1.0-alpha.1
	 */
	const DIGEST_QUEUE_CAP = 200;

	/**
	 * Add-on instance.
	 *
	 * @since 0.1.0-alpha.1
	 * @var GF_Validation_Alerts
	 */
	private $addon;

	/**
	 * Throttle constructor.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param GF_Validation_Alerts $addon GF_Validation_Alerts instance.
	 */
	public function __construct( $addon ) {
		$this->addon = $addon;
	}

	/**
	 * Routes an event according to the configured throttle mode.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param array $event        The alert event record.
	 * @param array $destinations The resolved alert destinations.
	 *
	 * @return void
	 */
	public function handle( $event, $destinations ) {
		$mode = $this->get_mode();

		switch ( $mode ) {
			case 'rate_limit':
				$this->handle_rate_limited( $event, $destinations );
				break;

			case 'digest':
				$this->enqueue( $event );
				break;

			default:
				$this->addon->dispatcher()->send_single( $event, $destinations );
		}
	}

	/**
	 * Returns the configured throttle mode.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @return string
	 */
	private function get_mode() {
		$mode = $this->addon->get_plugin_setting( 'throttle_mode' );

		return in_array( $mode, array( 'rate_limit', 'digest' ), true ) ? $mode : 'immediate';
	}

	/**
	 * Dispatches or suppresses an event based on the per-form cooldown window.
	 *
	 * State is kept in a non-autoloaded option rather than a transient: a transient's
	 * expiry would discard the suppressed count exactly when the next alert needs it.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param array $event        The alert event record.
	 * @param array $destinations The resolved alert destinations.
	 *
	 * @return void
	 */
	private function handle_rate_limited( $event, $destinations ) {
		$cooldown = (int) $this->addon->get_plugin_setting( 'rate_limit_cooldown' );

		if ( $cooldown < 1 ) {
			$cooldown = 300;
		}

		$form_id = $event['form_id'];
		$state   = get_option( self::RATE_LIMIT_OPTION, array() );

		if ( ! is_array( $state ) ) {
			$state = array();
		}

		$form_state = isset( $state[ $form_id ] ) ? $state[ $form_id ] : array(
			'last_sent'  => 0,
			'suppressed' => 0,
		);

		if ( time() - (int) $form_state['last_sent'] >= $cooldown ) {
			$this->addon->dispatcher()->send_single( $event, $destinations, (int) $form_state['suppressed'] );

			$state[ $form_id ] = array(
				'last_sent'  => time(),
				'suppressed' => 0,
			);
		} else {
			$form_state['suppressed'] = (int) $form_state['suppressed'] + 1;
			$state[ $form_id ]        = $form_state;

			$this->addon->log_debug( __METHOD__ . sprintf( '(): within cooldown for form #%d; suppressed count now %d.', $form_id, $form_state['suppressed'] ) );
		}

		$this->save_option( self::RATE_LIMIT_OPTION, $state );
	}

	/**
	 * Adds an event to the digest queue, tracking overflow past the cap.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param array $event The alert event record.
	 *
	 * @return void
	 */
	private function enqueue( $event ) {
		$queue = $this->get_queue();

		if ( count( $queue['events'] ) >= self::DIGEST_QUEUE_CAP ) {
			$queue['overflow'] = (int) $queue['overflow'] + 1;

			$this->addon->log_debug( __METHOD__ . sprintf( '(): digest queue at capacity; overflow count now %d.', $queue['overflow'] ) );
		} else {
			$queue['events'][] = $event;
		}

		$this->save_option( self::DIGEST_QUEUE_OPTION, $queue );
	}

	/**
	 * Returns the digest queue in its normalized shape.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @return array
	 */
	private function get_queue() {
		$queue = get_option( self::DIGEST_QUEUE_OPTION, array() );

		return array(
			'events'   => isset( $queue['events'] ) && is_array( $queue['events'] ) ? $queue['events'] : array(),
			'overflow' => isset( $queue['overflow'] ) ? (int) $queue['overflow'] : 0,
		);
	}

	/**
	 * Sends the queued digest, one alert per form, and empties the queue.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @return void
	 */
	public function send_digest() {
		$queue = $this->get_queue();

		if ( empty( $queue['events'] ) && empty( $queue['overflow'] ) ) {
			return;
		}

		// Empty the queue first to minimize the double-send window if the send is slow.
		$this->save_option( self::DIGEST_QUEUE_OPTION, array() );

		$this->addon->log_debug( __METHOD__ . sprintf( '(): sending digest for %d queued events (overflow: %d).', count( $queue['events'] ), $queue['overflow'] ) );

		$by_form = array();

		foreach ( $queue['events'] as $event ) {
			$by_form[ $event['form_id'] ][] = $event;
		}

		foreach ( $by_form as $form_id => $events ) {
			$form = \GFAPI::get_form( $form_id );

			if ( ! $form ) {
				$this->addon->log_debug( __METHOD__ . sprintf( '(): form #%d no longer exists; skipping its digest.', $form_id ) );
				continue;
			}

			$destinations = $this->addon->resolve_destinations( $this->addon->get_form_settings( $form ), $form );

			if ( empty( $destinations['email_to'] ) && empty( $destinations['webhook_url'] ) ) {
				$this->addon->log_debug( __METHOD__ . sprintf( '(): no destinations for form #%d; skipping its digest.', $form_id ) );
				continue;
			}

			$this->addon->dispatcher()->send_digest( $events, $destinations, (int) $queue['overflow'] );
		}
	}

	/**
	 * Clears the digest cron event and schedules it again when digest mode is active.
	 *
	 * Called when plugin settings are saved, and on init as a self-heal check.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param array|false $settings The plugin settings.
	 *
	 * @return void
	 */
	public function reschedule( $settings ) {
		$mode      = rgar( is_array( $settings ) ? $settings : array(), 'throttle_mode' );
		$scheduled = wp_next_scheduled( self::CRON_HOOK );

		if ( 'digest' !== $mode ) {
			if ( $scheduled ) {
				wp_clear_scheduled_hook( self::CRON_HOOK );

				$this->addon->log_debug( __METHOD__ . '(): digest mode inactive; cleared scheduled digest event.' );
			}

			return;
		}

		$interval = rgar( is_array( $settings ) ? $settings : array(), 'digest_interval' );

		if ( ! in_array( $interval, array( self::CRON_INTERVAL, 'hourly', 'twicedaily', 'daily' ), true ) ) {
			$interval = 'hourly';
		}

		$schedules = wp_get_schedules();
		$current   = $scheduled ? wp_get_schedule( self::CRON_HOOK ) : false;

		if ( $current === $interval ) {
			return;
		}

		wp_clear_scheduled_hook( self::CRON_HOOK );
		wp_schedule_event( time() + $schedules[ $interval ]['interval'], $interval, self::CRON_HOOK );

		$this->addon->log_debug( __METHOD__ . sprintf( '(): scheduled digest event with the %s interval.', $interval ) );
	}

	/**
	 * Saves an option without autoloading it.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param string $option The option name.
	 * @param mixed  $value  The option value.
	 *
	 * @return void
	 */
	private function save_option( $option, $value ) {
		if ( false === get_option( $option, false ) ) {
			add_option( $option, $value, '', false );
		} else {
			update_option( $option, $value, false );
		}
	}
}
