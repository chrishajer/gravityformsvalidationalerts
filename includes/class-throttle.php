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
	 * Cron hook name for a single (non-digest) webhook send, dispatched off the request thread.
	 *
	 * @since 0.1.0-alpha.1
	 */
	const WEBHOOK_SEND_HOOK = 'gfva_send_webhook_event';

	/**
	 * Maximum delivery attempts for a single webhook event, including the first.
	 *
	 * @since 0.1.0-alpha.1
	 */
	const WEBHOOK_MAX_ATTEMPTS = 4;

	/**
	 * Name prefix for the non-autoloaded options holding a scheduled webhook's URL, payload,
	 * and alert (see Alert_Dispatcher::schedule_webhook()).
	 *
	 * @since 0.1.0-alpha.1
	 */
	const WEBHOOK_JOB_OPTION_PREFIX = 'gfva_webhook_job_';

	/**
	 * Backoff delays in seconds between webhook retry attempts, indexed by attempt number
	 * (0 = delay before the 2nd attempt). The last value repeats for any further attempt.
	 *
	 * Used for transient failures (5xx responses, transport errors). A 429 response uses the
	 * endpoint's own Retry-After value instead, when present.
	 *
	 * @since 0.1.0-alpha.1
	 */
	const WEBHOOK_RETRY_DELAYS = array( 60, 300, 900 );

	/**
	 * Custom cron interval key, shared by both channels' "every 15 minutes" digest option.
	 *
	 * @since 0.1.0-alpha.1
	 */
	const CRON_INTERVAL = 'gfva_fifteen_minutes';

	/**
	 * Maximum number of events held per form in a digest queue.
	 *
	 * Per form, not per channel, so one form's failures can't crowd out another's.
	 *
	 * @since 0.1.0-alpha.1
	 */
	const DIGEST_QUEUE_CAP = 100;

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
		$form_id = $event['form_id'];

		$suppressed = $this->locked_update(
			self::immediate_budget_option( $channel ),
			function ( $budget ) use ( $channel, $form_id, $event ) {
				if ( ! is_array( $budget ) || time() - (int) rgar( $budget, 'window_start' ) >= self::IMMEDIATE_WINDOW ) {
					$budget = array(
						'window_start'      => time(),
						'sent'              => 0,
						'suppressed'        => is_array( rgar( $budget, 'suppressed' ) ) ? $budget['suppressed'] : array(),
						'suppressed_fields' => is_array( rgar( $budget, 'suppressed_fields' ) ) ? $budget['suppressed_fields'] : array(),
					);
				}

				$suppressed = (int) rgar( $budget['suppressed'], $form_id );
				$fields     = isset( $budget['suppressed_fields'][ $form_id ] ) ? $budget['suppressed_fields'][ $form_id ] : array();

				if ( $budget['sent'] < self::IMMEDIATE_CAP ) {
					++$budget['sent'];
					unset( $budget['suppressed'][ $form_id ], $budget['suppressed_fields'][ $form_id ] );

					return array( $budget, array( $suppressed, $fields ) );
				}

				$budget['suppressed'][ $form_id ]        = $suppressed + 1;
				$budget['suppressed_fields'][ $form_id ] = self::count_fields( $fields, $event );

				$this->addon->log_debug( __METHOD__ . sprintf( '(): %s immediate cap of %d per %d seconds reached; suppressed count for form #%d now %d.', $channel, self::IMMEDIATE_CAP, self::IMMEDIATE_WINDOW, $form_id, $suppressed + 1 ) );

				return array( $budget, false );
			}
		);

		if ( false !== $suppressed ) {
			$this->addon->dispatcher()->send_single( $event, $destinations, $suppressed[0], $suppressed[1] );
		}
	}

	/**
	 * Adds one to each failed field's count of held-back failures, so the next alert can
	 * say when the same field failed every time.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param array $fields Failure counts so far, keyed by field ID.
	 * @param array $event  The held-back event.
	 *
	 * @return array
	 */
	private static function count_fields( $fields, $event ) {
		$fields = is_array( $fields ) ? $fields : array();

		foreach ( (array) rgar( $event, 'failed_fields' ) as $failed ) {
			$id            = (string) $failed['id'];
			$fields[ $id ] = (int) rgar( $fields, $id ) + 1;
		}

		return $fields;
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

		$suppressed = $this->locked_update(
			self::rate_limit_option( $channel ),
			function ( $state ) use ( $channel, $form_id, $cooldown, $event ) {
				if ( ! is_array( $state ) ) {
					$state = array();
				}

				$form_state = isset( $state[ $form_id ] ) ? $state[ $form_id ] : array(
					'last_sent'  => 0,
					'suppressed' => 0,
				);
				$fields     = isset( $form_state['fields'] ) ? $form_state['fields'] : array();

				if ( time() - (int) $form_state['last_sent'] >= $cooldown ) {
					$state[ $form_id ] = array(
						'last_sent'  => time(),
						'suppressed' => 0,
					);

					return array( $state, array( (int) $form_state['suppressed'], $fields ) );
				}

				$form_state['suppressed'] = (int) $form_state['suppressed'] + 1;
				$form_state['fields']     = self::count_fields( $fields, $event );
				$state[ $form_id ]        = $form_state;

				$this->addon->log_debug( __METHOD__ . sprintf( '(): within %s cooldown for form #%d; suppressed count now %d.', $channel, $form_id, $form_state['suppressed'] ) );

				return array( $state, false );
			}
		);

		if ( false !== $suppressed ) {
			$this->addon->dispatcher()->send_single( $event, $destinations, $suppressed[0], $suppressed[1] );
		}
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

		$this->locked_update(
			self::digest_queue_option( $channel ),
			function ( $queue ) use ( $channel, $event ) {
				$queue   = self::normalize_queue( $queue );
				$form_id = $event['form_id'];

				if ( count( array_keys( array_column( $queue['events'], 'form_id' ), $form_id ) ) >= self::DIGEST_QUEUE_CAP ) {
					// Counted per form so each form's digest reports only its own dropped failures.
					$queue['overflow'][ $form_id ] = (int) rgar( $queue['overflow'], $form_id ) + 1;

					$this->addon->log_debug( __METHOD__ . sprintf( '(): %s digest queue at capacity for form #%d; its overflow count now %d.', $channel, $form_id, $queue['overflow'][ $form_id ] ) );
				} else {
					$queue['events'][] = $event;
				}

				return array( $queue, true );
			}
		);
	}

	/**
	 * Returns a stored digest queue value in its normalized shape.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param mixed $queue The stored option value.
	 *
	 * @return array
	 */
	private static function normalize_queue( $queue ) {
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
		// Take and empty the queue in one locked step, so an event added meanwhile isn't lost or sent twice.
		$queue = $this->locked_update(
			self::digest_queue_option( $channel ),
			function ( $queue ) {
				return array( array(), self::normalize_queue( $queue ) );
			}
		);

		if ( false === $queue || ( empty( $queue['events'] ) && empty( $queue['overflow'] ) ) ) {
			return;
		}

		$this->addon->log_debug( __METHOD__ . sprintf( '(): sending %s digest for %d queued events (overflow: %d).', $channel, count( $queue['events'] ), array_sum( $queue['overflow'] ) ) );

		$by_form = array();

		foreach ( $queue['events'] as $event ) {
			$by_form[ $event['form_id'] ][] = $event;
		}

		$destination_key = 'email' === $channel ? 'email_to' : 'webhook_url';

		foreach ( $by_form as $form_id => $events ) {
			$form = \GFAPI::get_form( $form_id );

			if ( ! $form ) {
				$this->addon->log_debug( __METHOD__ . sprintf( '(): form #%d no longer exists; skipping its %s digest.', $form_id, $channel ) );
				continue;
			}

			$destinations = $this->addon->resolve_destinations( $this->addon->get_form_settings( $form ), $form );
			$destination  = rgar( $destinations, $destination_key );

			if ( empty( $destination ) ) {
				$this->addon->log_debug( __METHOD__ . sprintf( '(): no %s destination for form #%d; skipping its digest.', $channel, $form_id ) );
				continue;
			}

			try {
				$this->addon->dispatcher()->send_digest( $events, array( $destination_key => $destination ), (int) rgar( $queue['overflow'], $form_id ) );
			} catch ( \Throwable $e ) {
				// One form's digest failing must not stop the remaining forms in this cron
				// run from sending theirs.
				$this->addon->log_error( __METHOD__ . sprintf( '(): %s digest for form #%d failed: %s', $channel, $form_id, $e->getMessage() ) );
			}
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
				// Flush whatever this channel already queued under digest mode before
				// clearing its cron: otherwise those events sit in the option forever (lost
				// if this mode never switches back, or sent stale if it does).
				$this->send_digest( $channel );

				wp_clear_scheduled_hook( $cron_hook );

				$this->addon->log_debug( __METHOD__ . sprintf( '(): %s digest mode inactive; sent queued digest and cleared scheduled digest event.', $channel ) );
			}

			return;
		}

		$schedules = wp_get_schedules();

		// Validate against registered schedules rather than a hardcoded list, so a custom
		// interval added via the gform_validationalerts_{email,webhook}_digest_interval_choices
		// filter (paired with its own cron_schedules registration) is honored instead of
		// being silently swapped for 'hourly'.
		if ( ! isset( $schedules[ $interval ] ) ) {
			$interval = 'hourly';
		}

		$current = $scheduled ? wp_get_schedule( $cron_hook ) : false;

		if ( $current === $interval ) {
			return;
		}

		wp_clear_scheduled_hook( $cron_hook );
		wp_schedule_event( time() + $schedules[ $interval ]['interval'], $interval, $cron_hook );

		$this->addon->log_debug( __METHOD__ . sprintf( '(): scheduled %s digest event with the %s interval.', $channel, $interval ) );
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
	 * Applies a read-modify-write to an option under a MySQL named lock.
	 *
	 * Concurrent submissions otherwise read the same stale state, so several could pass a
	 * cooldown or cap check at once. Callers send alerts only after this returns, so the
	 * lock is held for the database work alone, never for a slow email or webhook.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param string   $option The option name.
	 * @param callable $change Receives the current value; returns array( new value, result ).
	 *
	 * @return mixed The callback's result.
	 */
	private function locked_update( $option, $change ) {
		global $wpdb;

		// Named locks are server-wide, so scope the name to this site's database and prefix.
		$lock = 'gfva_' . md5( $wpdb->dbname . $wpdb->prefix . $option );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$locked = '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $lock, 2 ) );

		if ( ! $locked ) {
			// GET_LOCK() is unsupported or unavailable on some backends (e.g. SQLite, some
			// managed/proxied MySQL). Proceed unlocked rather than silently dropping the
			// alert; a race here can double-count a cap or cooldown, which is cheaper than
			// losing the alert outright.
			$this->addon->log_error( __METHOD__ . sprintf( '(): could not lock %s; proceeding without a lock.', $option ) );
		}

		// Read past any persistent object cache, which could hold a value from before the lock.
		wp_cache_delete( $option, 'options' );

		list( $value, $result ) = $change( get_option( $option, array() ) );

		$this->save_option( $option, $value );

		if ( $locked ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}

		return $result;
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

	/**
	 * Removes every option and scheduled cron event this class owns.
	 *
	 * Shared by GF_Validation_Alerts::uninstall() (reached via the add-on's own "Uninstall"
	 * link) and uninstall.php (reached via Plugins → Delete), so the two cleanup paths can't
	 * drift apart by each keeping their own hand-written copy of this list.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @return void
	 */
	public static function purge_state() {
		foreach ( array( 'email', 'webhook' ) as $channel ) {
			delete_option( self::rate_limit_option( $channel ) );
			delete_option( self::immediate_budget_option( $channel ) );
			delete_option( self::digest_queue_option( $channel ) );
		}

		wp_clear_scheduled_hook( self::EMAIL_CRON_HOOK );
		wp_clear_scheduled_hook( self::WEBHOOK_CRON_HOOK );

		// wp_clear_scheduled_hook() with no $args only matches events scheduled with an empty
		// args array; every real webhook-send/retry event carries args, so it would never
		// actually clear anything here. wp_unschedule_hook() clears all events regardless of args.
		wp_unschedule_hook( self::WEBHOOK_SEND_HOOK );

		global $wpdb;

		$job_options = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( self::WEBHOOK_JOB_OPTION_PREFIX ) . '%' ) );

		foreach ( $job_options as $job_option ) {
			delete_option( $job_option );
		}
	}
}
