<?php
/**
 * Controls how often validation failure alerts are sent, independently per channel.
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
 * limiting with a suppressed count, or a WP-Cron digest queue. Email and webhook
 * channels are throttled independently, each with its own mode, state, and cron
 * schedule, since a site may want e.g. immediate webhooks but a digest by email.
 *
 * @since 0.1.0-alpha.1
 */
class Throttle {

	/**
	 * Cron hook name for the email digest event.
	 *
	 * @since 0.1.0-alpha.1
	 */
	const EMAIL_CRON_HOOK = 'gfva_send_email_digest';

	/**
	 * Cron hook name for the webhook digest event.
	 *
	 * @since 0.1.0-alpha.1
	 */
	const WEBHOOK_CRON_HOOK = 'gfva_send_webhook_digest';

	/**
	 * Custom cron interval key, shared by both channels' "every 15 minutes" digest option.
	 *
	 * @since 0.1.0-alpha.1
	 */
	const CRON_INTERVAL = 'gfva_fifteen_minutes';

	/**
	 * Maximum number of events held in a digest queue.
	 *
	 * @since 0.1.0-alpha.1
	 */
	const DIGEST_QUEUE_CAP = 200;

	/**
	 * Maximum alerts per channel, across all forms, sent in immediate mode within one window.
	 *
	 * @since 0.1.0-alpha.1
	 */
	const IMMEDIATE_CAP = 30;

	/**
	 * Length in seconds of the immediate mode cap window.
	 *
	 * @since 0.1.0-alpha.1
	 */
	const IMMEDIATE_WINDOW = 600;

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
	 * Routes an event to each configured destination channel, independently throttled.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param array $event        The alert event record.
	 * @param array $destinations The resolved alert destinations.
	 *
	 * @return void
	 */
	public function handle( $event, $destinations ) {
		if ( ! empty( $destinations['email_to'] ) ) {
			$this->route( 'email', $event, array( 'email_to' => $destinations['email_to'] ) );
		}

		if ( ! empty( $destinations['webhook_url'] ) ) {
			$this->route( 'webhook', $event, array( 'webhook_url' => $destinations['webhook_url'] ) );
		}
	}

	/**
	 * Routes an event for a single channel according to that channel's configured throttle mode.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param string $channel      The channel: email or webhook.
	 * @param array  $event        The alert event record.
	 * @param array  $destinations The resolved destination for this channel only.
	 *
	 * @return void
	 */
	private function route( $channel, $event, $destinations ) {
		switch ( $this->get_mode( $channel ) ) {
			case 'rate_limit':
				$this->handle_rate_limited( $channel, $event, $destinations );
				break;

			case 'digest':
				$this->enqueue( $channel, $event );
				break;

			default:
				$this->handle_immediate( $channel, $event, $destinations );
		}
	}

	/**
	 * Dispatches an event immediately unless the channel has used its cap for the current window.
	 *
	 * The cap is a hard ceiling so repeated invalid submissions can't trigger unbounded
	 * alerts. Events over the cap are counted per form and reported on that form's next alert.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param string $channel      The channel: email or webhook.
	 * @param array  $event        The alert event record.
	 * @param array  $destinations The resolved destination for this channel only.
	 *
	 * @return void
	 */
	private function handle_immediate( $channel, $event, $destinations ) {
		$option = self::immediate_budget_option( $channel );
		$budget = get_option( $option, array() );

		if ( ! is_array( $budget ) || time() - (int) rgar( $budget, 'window_start' ) >= self::IMMEDIATE_WINDOW ) {
			$budget = array(
				'window_start' => time(),
				'sent'         => 0,
				'suppressed'   => is_array( rgar( $budget, 'suppressed' ) ) ? $budget['suppressed'] : array(),
			);
		}

		$form_id    = $event['form_id'];
		$suppressed = (int) rgar( $budget['suppressed'], $form_id );

		if ( $budget['sent'] < self::IMMEDIATE_CAP ) {
			$this->addon->dispatcher()->send_single( $event, $destinations, $suppressed );

			++$budget['sent'];
			unset( $budget['suppressed'][ $form_id ] );
		} else {
			$budget['suppressed'][ $form_id ] = $suppressed + 1;

			$this->addon->log_debug( 'Throttle::handle_immediate()' . sprintf( ': %s immediate cap of %d per %d seconds reached; suppressed count for form #%d now %d.', $channel, self::IMMEDIATE_CAP, self::IMMEDIATE_WINDOW, $form_id, $suppressed + 1 ) );
		}

		$this->save_option( $option, $budget );
	}

	/**
	 * Returns the configured throttle mode for a channel.
	 *
	 * Unsaved or unknown values fall back to rate limiting, so anonymous visitors can't
	 * trigger an alert per failed submission unless the site explicitly opts in.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param string $channel The channel: email or webhook.
	 *
	 * @return string
	 */
	private function get_mode( $channel ) {
		$mode = $this->addon->get_plugin_setting( $channel . '_throttle_mode' );

		return in_array( $mode, array( 'immediate', 'digest' ), true ) ? $mode : 'rate_limit';
	}

	/**
	 * Dispatches or suppresses an event based on the per-form, per-channel cooldown window.
	 *
	 * State is kept in a non-autoloaded option rather than a transient: a transient's
	 * expiry would discard the suppressed count exactly when the next alert needs it.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param string $channel      The channel: email or webhook.
	 * @param array  $event        The alert event record.
	 * @param array  $destinations The resolved destination for this channel only.
	 *
	 * @return void
	 */
	private function handle_rate_limited( $channel, $event, $destinations ) {
		$cooldown = (int) $this->addon->get_plugin_setting( $channel . '_rate_limit_cooldown' );

		if ( $cooldown < 1 ) {
			$cooldown = 300;
		}

		$form_id = $event['form_id'];
		$option  = self::rate_limit_option( $channel );
		$state   = get_option( $option, array() );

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

			$this->addon->log_debug( 'Throttle::handle_rate_limited()' . sprintf( ': within %s cooldown for form #%d; suppressed count now %d.', $channel, $form_id, $form_state['suppressed'] ) );
		}

		$this->save_option( $option, $state );
	}

	/**
	 * Adds an event to a channel's digest queue, tracking overflow past the cap.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param string $channel The channel: email or webhook.
	 * @param array  $event   The alert event record.
	 *
	 * @return void
	 */
	private function enqueue( $channel, $event ) {
		// Digests report per-field counts only, so don't keep submitted values (possible PII) in the queue.
		unset( $event['submitted_values'] );

		$queue = $this->get_queue( $channel );

		if ( count( $queue['events'] ) >= self::DIGEST_QUEUE_CAP ) {
			// Counted per form so each form's digest reports only its own dropped failures.
			$form_id                       = $event['form_id'];
			$queue['overflow'][ $form_id ] = (int) rgar( $queue['overflow'], $form_id ) + 1;

			$this->addon->log_debug( 'Throttle::enqueue()' . sprintf( ': %s digest queue at capacity; overflow count for form #%d now %d.', $channel, $form_id, $queue['overflow'][ $form_id ] ) );
		} else {
			$queue['events'][] = $event;
		}

		$this->save_option( self::digest_queue_option( $channel ), $queue );
	}

	/**
	 * Returns a channel's digest queue in its normalized shape.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param string $channel The channel: email or webhook.
	 *
	 * @return array
	 */
	private function get_queue( $channel ) {
		$queue = get_option( self::digest_queue_option( $channel ), array() );

		return array(
			'events'   => isset( $queue['events'] ) && is_array( $queue['events'] ) ? $queue['events'] : array(),
			'overflow' => isset( $queue['overflow'] ) && is_array( $queue['overflow'] ) ? $queue['overflow'] : array(),
		);
	}

	/**
	 * Sends a channel's queued digest, one alert per form, and empties that channel's queue.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param string $channel The channel: email or webhook.
	 *
	 * @return void
	 */
	public function send_digest( $channel ) {
		$queue = $this->get_queue( $channel );

		if ( empty( $queue['events'] ) && empty( $queue['overflow'] ) ) {
			return;
		}

		// Empty the queue first to minimize the double-send window if the send is slow.
		$this->save_option( self::digest_queue_option( $channel ), array() );

		$this->addon->log_debug( 'Throttle::send_digest()' . sprintf( ': sending %s digest for %d queued events (overflow: %d).', $channel, count( $queue['events'] ), array_sum( $queue['overflow'] ) ) );

		$by_form = array();

		foreach ( $queue['events'] as $event ) {
			$by_form[ $event['form_id'] ][] = $event;
		}

		// A digest needs at least one queued event, so overflow for a form with none can't be reported.
		foreach ( array_diff_key( $queue['overflow'], $by_form ) as $form_id => $count ) {
			$this->addon->log_debug( 'Throttle::send_digest()' . sprintf( ': form #%d had %d %s failures dropped and none queued; not reported.', $form_id, $count, $channel ) );
		}

		$destination_key = 'email' === $channel ? 'email_to' : 'webhook_url';

		foreach ( $by_form as $form_id => $events ) {
			$form = \GFAPI::get_form( $form_id );

			if ( ! $form ) {
				$this->addon->log_debug( 'Throttle::send_digest()' . sprintf( ': form #%d no longer exists; skipping its %s digest.', $form_id, $channel ) );
				continue;
			}

			$destinations = $this->addon->resolve_destinations( $this->addon->get_form_settings( $form ), $form );
			$destination  = rgar( $destinations, $destination_key );

			if ( empty( $destination ) ) {
				$this->addon->log_debug( 'Throttle::send_digest()' . sprintf( ': no %s destination for form #%d; skipping its digest.', $channel, $form_id ) );
				continue;
			}

			$this->addon->dispatcher()->send_digest( $events, array( $destination_key => $destination ), (int) rgar( $queue['overflow'], $form_id ) );
		}
	}

	/**
	 * Clears each channel's digest cron event and schedules it again when that channel is in digest mode.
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
		$settings = is_array( $settings ) ? $settings : array();

		$this->reschedule_channel( 'email', self::EMAIL_CRON_HOOK, rgar( $settings, 'email_throttle_mode' ), rgar( $settings, 'email_digest_interval' ) );
		$this->reschedule_channel( 'webhook', self::WEBHOOK_CRON_HOOK, rgar( $settings, 'webhook_throttle_mode' ), rgar( $settings, 'webhook_digest_interval' ) );
	}

	/**
	 * Clears and reschedules the digest cron event for a single channel.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param string $channel   The channel: email or webhook.
	 * @param string $cron_hook The channel's cron hook name.
	 * @param string $mode      The channel's configured throttle mode.
	 * @param string $interval  The channel's configured digest interval.
	 *
	 * @return void
	 */
	private function reschedule_channel( $channel, $cron_hook, $mode, $interval ) {
		$scheduled = wp_next_scheduled( $cron_hook );

		if ( 'digest' !== $mode ) {
			if ( $scheduled ) {
				wp_clear_scheduled_hook( $cron_hook );

				$this->addon->log_debug( 'Throttle::reschedule_channel()' . sprintf( ': %s digest mode inactive; cleared scheduled digest event.', $channel ) );
			}

			return;
		}

		if ( ! in_array( $interval, array( self::CRON_INTERVAL, 'hourly', 'twicedaily', 'daily' ), true ) ) {
			$interval = 'hourly';
		}

		$schedules = wp_get_schedules();
		$current   = $scheduled ? wp_get_schedule( $cron_hook ) : false;

		if ( $current === $interval ) {
			return;
		}

		wp_clear_scheduled_hook( $cron_hook );
		wp_schedule_event( time() + $schedules[ $interval ]['interval'], $interval, $cron_hook );

		$this->addon->log_debug( 'Throttle::reschedule_channel()' . sprintf( ': scheduled %s digest event with the %s interval.', $channel, $interval ) );
	}

	/**
	 * Returns the rate limit state option name for a channel.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param string $channel The channel: email or webhook.
	 *
	 * @return string
	 */
	public static function rate_limit_option( $channel ) {
		return 'gfva_rate_limit_state_' . $channel;
	}

	/**
	 * Returns the immediate mode cap state option name for a channel.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param string $channel The channel: email or webhook.
	 *
	 * @return string
	 */
	public static function immediate_budget_option( $channel ) {
		return 'gfva_immediate_budget_' . $channel;
	}

	/**
	 * Returns the digest queue option name for a channel.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param string $channel The channel: email or webhook.
	 *
	 * @return string
	 */
	public static function digest_queue_option( $channel ) {
		return 'gfva_digest_queue_' . $channel;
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
