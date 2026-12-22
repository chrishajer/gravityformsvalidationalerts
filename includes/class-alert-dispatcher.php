<?php
/**
 * Sends validation failure alerts by email and webhook.
 *
 * @since   0.1.0-alpha.1
 * @package Gravity_Forms\Gravity_Forms_Validation_Alerts
 */

namespace Gravity_Forms\Gravity_Forms_Validation_Alerts;

defined( 'ABSPATH' ) || die();

/**
 * Class Alert_Dispatcher
 *
 * @since 0.1.0-alpha.1
 */
class Alert_Dispatcher {

	/**
	 * Add-on instance.
	 *
	 * @since 0.1.0-alpha.1
	 * @var GF_Validation_Alerts
	 */
	private $addon;

	/**
	 * Whether the current webhook request was stopped at a redirect to a non-https URL.
	 *
	 * @since 0.1.0-alpha.1
	 * @var bool
	 */
	private $refused_redirect = false;

	/**
	 * Alert_Dispatcher constructor.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param GF_Validation_Alerts $addon GF_Validation_Alerts instance.
	 */
	public function __construct( $addon ) {
		$this->addon = $addon;
	}

	/**
	 * Sends a one-off test alert using a synthetic event, for the settings page "Send Test"
	 * action. Runs synchronously and bypasses throttling and WP-Cron entirely, since it's an
	 * explicit admin action, not a visitor-triggered one.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param string       $channel     The channel: email or webhook.
	 * @param array|string $destination Email recipients (array) for the email channel, or the
	 *                                  webhook URL (string) for the webhook channel.
	 *
	 * @return array {
	 *     @type string $status  'success' or 'dropped'.
	 *     @type string $message Present when $status is 'dropped'.
	 * }
	 */
	public function send_test( $channel, $destination ) {
		$event = array(
			'form_id'          => 0,
			'form_title'       => esc_html__( 'Send Test', 'gravityformsvalidationalerts' ),
			'page'             => 1,
			'context'          => 'form-submit',
			'time'             => time(),
			'failed_fields'    => array(
				array(
					'id'      => 0,
					'label'   => esc_html__( 'Sample Field', 'gravityformsvalidationalerts' ),
					'message' => esc_html__( 'Example message. No real submission failed validation.', 'gravityformsvalidationalerts' ),
				),
			),
			'submitted_values' => array(),
		);

		// The test shows what real alerts will look like, so it follows Privacy Mode too.
		if ( $this->addon->is_privacy_mode() ) {
			$event = $this->addon->apply_privacy_mode( $event );
		}

		$alert = array(
			'type'       => 'single',
			'event'      => $event,
			'suppressed' => 0,
			'test'       => true,
		);

		if ( 'email' === $channel ) {
			// Not esc_html__()/esc_html(): this is a mail header and the AltBody labels built
			// the same way, neither HTML, so escaping it leaves literal &amp; etc. in the
			// subject line and plain-text part. get_bloginfo( 'name' ) is entity-encoded for
			// its usual HTML context, so it needs decoding back for this plain-text use.
			$subject = sprintf(
				/* translators: %s: site name. */
				__( '[%s] Validation Alerts: Test Email', 'gravityformsvalidationalerts' ),
				wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES )
			);

			$sent = $this->send_email( $destination, $subject, $this->get_single_email_body( $event, 0, $alert ), $alert );

			if ( $sent ) {
				return array( 'status' => 'success' );
			}

			return array(
				'status'  => 'dropped',
				'message' => esc_html__( 'WordPress couldn\'t send the email. Check your site\'s mail or SMTP plugin settings.', 'gravityformsvalidationalerts' ),
			);
		}

		$payload = array(
			'event'         => 'validation_failed',
			'site_url'      => home_url(),
			'form'          => array(
				'id'    => $event['form_id'],
				'title' => $event['form_title'],
			),
			'page'          => $event['page'],
			'context'       => $event['context'],
			'timestamp'     => gmdate( 'c', $event['time'] ),
			'failed_fields' => $this->get_webhook_failed_fields( $event ),
			'test'          => true,
		);

		if ( ! empty( $event['privacy_mode'] ) ) {
			$payload['privacy_mode'] = true;
		}

		$outcome = $this->post_webhook( $destination, $payload, $alert, 0, wp_generate_uuid4() );

		if ( 'success' === $outcome['status'] ) {
			return array(
				'status' => 'success',
				'code'   => (int) rgar( $outcome, 'code' ),
			);
		}

		return array(
			'status'  => 'dropped',
			'message' => isset( $outcome['message'] ) ? $outcome['message'] : esc_html__( 'The webhook endpoint did not respond successfully.', 'gravityformsvalidationalerts' ),
		);
	}

	/**
	 * Sends an alert for a single validation failure.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param array $event        The alert event record.
	 * @param array $destinations The resolved alert destinations.
	 * @param int   $suppressed   Number of alerts suppressed since the last one (rate limit mode).
	 * @param array $suppressed_fields How many of those suppressed failures each field had, keyed by field ID.
	 *
	 * @return void
	 */
	public function send_single( $event, $destinations, $suppressed = 0, $suppressed_fields = array() ) {
		// GF_Validation_Alerts::send_alert() already strips the event; this also covers a
		// direct call, and the setting being enabled after the event was built.
		if ( ! empty( $event['privacy_mode'] ) || $this->addon->is_privacy_mode() ) {
			$event = $this->addon->apply_privacy_mode( $event );
		}

		$alert = array(
			'type'              => 'single',
			'event'             => $event,
			'suppressed'        => $suppressed,
			'suppressed_fields' => $suppressed_fields,
		);

		if ( ! empty( $destinations['email_to'] ) ) {
			// Isolated so an exception from the email template, a gform_validationalerts_*
			// filter, a pluggable wp_mail(), or a gform_validationalerts_after_alert listener
			// can't stop the webhook send below (or escape to the caller).
			try {
				// Not esc_html__(): a mail header, not HTML; see send_test()'s comment.
				$subject = sprintf(
					/* translators: 1: site name, 2: form title, 3: form ID. */
					__( '[%1$s] Validation failure: %2$s (form #%3$d)', 'gravityformsvalidationalerts' ),
					wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
					$event['form_title'],
					$event['form_id']
				);
				// The likely cause goes after the unchanged prefix, so mail rules keyed on
				// "Validation failure" still match.
				$tag = $this->get_single_causes( $event, $suppressed, $suppressed_fields )['tag'];
				if ( '' !== $tag ) {
					$subject .= ' - ' . $tag;
				}

				$this->send_email( $destinations['email_to'], $subject, $this->get_single_email_body( $event, $suppressed, $alert ), $alert );

				/**
				 * Fires after an alert has been dispatched to the configured destinations.
				 *
				 * @since 0.1.0-alpha.1
				 *
				 * @param array $alert        The alert context: type (single|digest) plus event data.
				 * @param array $destinations The resolved alert destinations.
				 */
				do_action( 'gform_validationalerts_after_alert', $alert, array( 'email_to' => $destinations['email_to'] ) );
			} catch ( \Throwable $e ) {
				$this->addon->log_error( __METHOD__ . sprintf( '(): email alert for form #%d failed: %s', $event['form_id'], $e->getMessage() ) );
			}
		}

		if ( ! empty( $destinations['webhook_url'] ) ) {
			$payload = array(
				'event'            => 'validation_failed',
				'site_url'         => home_url(),
				'form'             => array(
					'id'    => $event['form_id'],
					'title' => $event['form_title'],
				),
				'page'             => $event['page'],
				'context'          => $event['context'],
				'timestamp'        => gmdate( 'c', $event['time'] ),
				'failed_fields'    => $this->get_webhook_failed_fields( $event ),
				'submitted_values' => $event['submitted_values'],
			);

			if ( ! empty( $event['privacy_mode'] ) ) {
				$payload['privacy_mode'] = true;
			}

			// Only a form-submit from a page on this site has one; see build_event().
			if ( ! empty( $event['source_url'] ) ) {
				$payload['source_url'] = $event['source_url'];
			}

			if ( ! empty( $event['ip'] ) ) {
				$payload['ip'] = $event['ip'];
			}

			if ( $suppressed > 0 ) {
				$payload['suppressed_since_last_alert'] = $suppressed;
			}

			// Dispatched off the request thread via WP-Cron so a slow or unreachable webhook
			// endpoint can't delay the visitor's validation response. gform_validationalerts_after_alert
			// fires once delivery is actually attempted, from dispatch_scheduled_webhook().
			$this->schedule_webhook( $destinations['webhook_url'], $payload, $alert, 0, 0 );
		}
	}

	/**
	 * Schedules a webhook delivery (first try or retry) via Throttle::WEBHOOK_SEND_HOOK.
	 *
	 * The URL, payload, and alert are stored in their own non-autoloaded option, and only that
	 * option's name goes into the cron event's args. Cron args live in the autoloaded `cron`
	 * option, which would otherwise hold submitted values, the visitor IP, and (for a digest)
	 * every queued event, and load them on every request until the delivery finishes.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param string $url     The webhook URL.
	 * @param array  $payload The alert payload.
	 * @param array  $alert   The alert context: type (single|digest) plus event data.
	 * @param int    $attempt Zero-based attempt number for this delivery.
	 * @param int    $delay   Seconds from now to run it.
	 * @param string $key     The alert's Idempotency-Key from an earlier attempt; empty for a
	 *                        first try, which creates one here. Stored in the job, not made
	 *                        when it runs, so two overlapping cron runs of one job send the
	 *                        same key.
	 *
	 * @return void
	 */
	private function schedule_webhook( $url, $payload, $alert, $attempt, $delay, $key = '' ) {
		$job_option = Throttle::WEBHOOK_JOB_OPTION_PREFIX . str_replace( '-', '', wp_generate_uuid4() );

		add_option(
			$job_option,
			array(
				'url'     => $url,
				'payload' => $payload,
				'alert'   => $alert,
				'key'     => '' !== $key ? $key : wp_generate_uuid4(),
			),
			'',
			false
		);

		$scheduled = wp_schedule_single_event( time() + $delay, Throttle::WEBHOOK_SEND_HOOK, array( $job_option, $attempt ), true );

		if ( true !== $scheduled ) {
			delete_option( $job_option );
			$this->addon->log_error( __METHOD__ . sprintf( '(): could not schedule the webhook alert for form #%d (attempt %d): %s', rgars( $payload, 'form/id' ), $attempt + 1, is_wp_error( $scheduled ) ? $scheduled->get_error_message() : 'unknown error' ) );
		}
	}

	/**
	 * Sends a digest alert summarizing one form's queued validation failures.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param array $events       The queued event records for one form, oldest first.
	 * @param array $destinations The resolved alert destinations.
	 * @param int   $overflow     This form's failures dropped because the queue was full.
	 *
	 * @return void
	 */
	public function send_digest( $events, $destinations, $overflow = 0 ) {
		// Events queued before Privacy Mode was enabled still hold messages and IP addresses.
		$private = $this->addon->is_privacy_mode() || (bool) array_filter( array_column( $events, 'privacy_mode' ) );
		if ( $private ) {
			$events = array_map( array( $this->addon, 'apply_privacy_mode' ), $events );
		}

		$first  = reset( $events );
		$last   = end( $events );
		$times  = wp_list_pluck( $events, 'time' );
		$period = array( min( $times ), max( $times ) );
		$fields = $this->aggregate_fields( $events );

		$alert = array(
			'type'       => 'digest',
			'form_id'    => $first['form_id'],
			'form_title' => $first['form_title'],
			'events'     => $events,
			'fields'     => array_values( $fields ),
			'period'     => $period,
			'overflow'   => $overflow,
		);

		if ( ! empty( $destinations['email_to'] ) ) {
			// Isolated for the same reason as send_single(): an email-side failure must not
			// block the webhook digest below.
			try {
				// Not esc_html()/esc_html_n(): a mail header, not HTML; see send_test()'s comment.
				// "Validation failure" like a single alert, so one mail rule catches both.
				$subject = sprintf(
					/* translators: 1: site name, 2: number of failures, 3: form title. */
					_n( '[%1$s] Validation failure digest: %2$d failure for %3$s', '[%1$s] Validation failure digest: %2$d failures for %3$s', count( $events ) + $overflow, 'gravityformsvalidationalerts' ),
					wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
					count( $events ) + $overflow,
					$first['form_title']
				);
				$tag = $this->describe_causes( $this->collect_hints( $events ) )['tag'];
				if ( '' !== $tag ) {
					$subject .= ' - ' . $tag;
				}

				$this->send_email( $destinations['email_to'], $subject, $this->get_digest_email_body( $first, $events, $fields, $period, $overflow, $alert ), $alert );

				/** This action is documented in includes/class-alert-dispatcher.php */
				do_action( 'gform_validationalerts_after_alert', $alert, array( 'email_to' => $destinations['email_to'] ) );
			} catch ( \Throwable $e ) {
				$this->addon->log_error( __METHOD__ . sprintf( '(): email digest for form #%d failed: %s', $first['form_id'], $e->getMessage() ) );
			}
		}

		if ( ! empty( $destinations['webhook_url'] ) ) {
			$payload = array(
				'event'          => 'validation_digest',
				'site_url'       => home_url(),
				'form'           => array(
					'id'    => $first['form_id'],
					'title' => $first['form_title'],
				),
				'period_start'   => gmdate( 'c', $period[0] ),
				'period_end'     => gmdate( 'c', $period[1] ),
				'total_failures' => count( $events ),
				'fields'         => array_values( $fields ),
			);

			if ( ! empty( $last['source_url'] ) ) {
				$payload['last_source_url'] = $last['source_url'];
			}

			if ( ! empty( $last['ip'] ) ) {
				$payload['last_ip'] = $last['ip'];
			}

			if ( $private ) {
				$payload = $this->apply_privacy_mode_to_payload( $payload );
			}

			if ( $overflow > 0 ) {
				$payload['overflow'] = $overflow;
			}

			$this->dispatch_webhook( $destinations['webhook_url'], $payload, $alert );
		}
	}

	/**
	 * Removes visitor data from a built webhook payload of any kind (single, digest, or Send
	 * Test): failed_fields keep only id and label, digest fields lose last_message,
	 * submitted_values is emptied where present, the IP keys are dropped, and source URLs lose
	 * their query string and fragment. Safe to run twice.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param array $payload The webhook payload.
	 *
	 * @return array The payload, marked with 'privacy_mode' => true.
	 */
	private function apply_privacy_mode_to_payload( $payload ) {
		if ( isset( $payload['failed_fields'] ) && is_array( $payload['failed_fields'] ) ) {
			$payload['failed_fields'] = $this->get_webhook_failed_fields(
				array(
					'privacy_mode'  => true,
					'failed_fields' => $payload['failed_fields'],
				)
			);
		}

		if ( isset( $payload['fields'] ) && is_array( $payload['fields'] ) ) {
			foreach ( array_keys( $payload['fields'] ) as $i ) {
				unset( $payload['fields'][ $i ]['last_message'] );
			}
		}

		if ( isset( $payload['submitted_values'] ) ) {
			$payload['submitted_values'] = array();
		}

		unset( $payload['ip'], $payload['last_ip'] );

		foreach ( array( 'source_url', 'last_source_url' ) as $key ) {
			if ( ! empty( $payload[ $key ] ) ) {
				$payload[ $key ] = $this->addon->strip_url_query( $payload[ $key ] );
			}
		}

		$payload['privacy_mode'] = true;

		return $payload;
	}

	/**
	 * Removes visitor data from an alert context (what gform_validationalerts_webhook_payload
	 * and gform_validationalerts_after_alert receive) for a delivery made in Privacy Mode.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param array $alert The alert context: type (single|digest) plus event data.
	 *
	 * @return array
	 */
	private function apply_privacy_mode_to_alert( $alert ) {
		if ( isset( $alert['event'] ) && is_array( $alert['event'] ) ) {
			$alert['event'] = $this->addon->apply_privacy_mode( $alert['event'] );
		}

		if ( isset( $alert['events'] ) && is_array( $alert['events'] ) ) {
			$alert['events'] = array_map( array( $this->addon, 'apply_privacy_mode' ), $alert['events'] );
		}

		if ( isset( $alert['fields'] ) && is_array( $alert['fields'] ) ) {
			foreach ( array_keys( $alert['fields'] ) as $i ) {
				$alert['fields'][ $i ]['last_message'] = '';
			}
		}

		return $alert;
	}

	/**
	 * Returns an event's failed fields for a webhook payload. With Privacy Mode, each entry
	 * is only its id and label: the message key is left out, not sent empty.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param array $event The alert event record.
	 *
	 * @return array
	 */
	private function get_webhook_failed_fields( $event ) {
		if ( empty( $event['privacy_mode'] ) ) {
			return $event['failed_fields'];
		}

		return array_map(
			function ( $failed ) {
				return array(
					'id'    => rgar( $failed, 'id' ),
					'label' => rgar( $failed, 'label' ),
				);
			},
			$event['failed_fields']
		);
	}

	/**
	 * Returns the email template's Privacy Mode line, which says what the alert leaves out
	 * so a recipient doesn't mistake the missing details for a fault. Empty when it's off.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param bool $is_private Whether Privacy Mode applied to this alert.
	 *
	 * @return array { @type string $privacy_label @type string $privacy_notice } Escaped.
	 */
	private function get_privacy_labels( $is_private ) {
		if ( ! $is_private ) {
			return array(
				'privacy_label'  => '',
				'privacy_notice' => '',
			);
		}

		return array(
			'privacy_label'  => esc_html__( 'Privacy Mode:', 'gravityformsvalidationalerts' ),
			'privacy_notice' => esc_html__( 'Submitted values, IP addresses, validation messages, and URL query strings are left out of this alert.', 'gravityformsvalidationalerts' ),
		);
	}

	/**
	 * Aggregates queued events into per-field failure tallies.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param array $events The queued event records for one form.
	 *
	 * @return array
	 */
	private function aggregate_fields( $events ) {
		$fields = array();

		foreach ( $events as $event ) {
			foreach ( $event['failed_fields'] as $failed ) {
				$id = $failed['id'];

				if ( ! isset( $fields[ $id ] ) ) {
					$fields[ $id ] = array(
						'id'           => $id,
						'label'        => $failed['label'],
						'count'        => 0,
						'last_message' => '',
					);
				}

				++$fields[ $id ]['count'];
				$fields[ $id ]['last_message'] = isset( $failed['message'] ) ? (string) $failed['message'] : '';
			}
		}

		// Most failures first, so the field blocking the most submissions leads. Ties keep
		// arrival order (PHP 7.4's sort isn't stable, so the original position breaks ties).
		$position = array_flip( array_keys( $fields ) );
		uksort(
			$fields,
			function ( $a, $b ) use ( $fields, $position ) {
				$by_count = $fields[ $b ]['count'] - $fields[ $a ]['count'];
				return 0 !== $by_count ? $by_count : $position[ $a ] - $position[ $b ];
			}
		);

		return $fields;
	}

	/**
	 * Builds the HTML + plain-text email bodies for a single failure alert,
	 * via the "Modern" template (see Email_Renderer).
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param array $event      The alert event record.
	 * @param int   $suppressed Number of alerts suppressed since the last one.
	 * @param array $alert      The alert context: type (single|digest) plus event data.
	 *
	 * @return array {
	 *     @type string $html The HTML email body.
	 *     @type string $text The plain-text alternative body.
	 * }
	 */
	private function get_single_email_body( $event, $suppressed, $alert ) {
		$colors   = $this->get_email_colors( $alert );
		$edit_url = admin_url( 'admin.php?page=gf_edit_forms&id=' . $event['form_id'] );
		$site     = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

		$causes        = $this->get_single_causes( $event, $suppressed, isset( $alert['suppressed_fields'] ) ? $alert['suppressed_fields'] : array() );
		$likely_causes = $causes['lines'];

		// "Failed all N times since the last alert" already carries the held-back count.
		$suppressed_notice = $suppressed > 0 && ! $causes['every_time'] ? sprintf(
			/* translators: %d: number of failures that didn't get their own alert. */
			esc_html( _n( 'This form also failed validation %d more time since the last alert.', 'This form also failed validation %d more times since the last alert.', $suppressed, 'gravityformsvalidationalerts' ) ),
			$suppressed
		) : '';

		// Show what the visitor entered next to the error it caused, instead of in a second
		// table the reader has to match up by label. Values for fields that didn't fail stay
		// in their own table.
		$values        = array_column( $event['submitted_values'], 'value', 'id' );
		$failed_fields = $event['failed_fields'];
		foreach ( $failed_fields as $i => $failed ) {
			$failed_fields[ $i ]['value'] = isset( $values[ (string) $failed['id'] ] ) ? $values[ (string) $failed['id'] ] : '';
		}
		// The fields a likely cause names come first, so the culprit isn't the last row.
		$failed_fields = array_merge(
			array_filter(
				$failed_fields,
				function ( $failed ) use ( $causes ) {
					return in_array( (string) $failed['id'], $causes['ids'], true );
				}
			),
			array_filter(
				$failed_fields,
				function ( $failed ) use ( $causes ) {
					return ! in_array( (string) $failed['id'], $causes['ids'], true );
				}
			)
		);
		$failed_ids    = array_map( 'strval', array_column( $failed_fields, 'id' ) );
		$other_values  = array_values(
			array_filter(
				$event['submitted_values'],
				function ( $value ) use ( $failed_ids ) {
					return ! in_array( (string) $value['id'], $failed_ids, true );
				}
			)
		);

		$vars = array(
			'alert'            => $alert,
			'lang'             => get_bloginfo( 'language' ),
			'source_url'       => isset( $event['source_url'] ) ? $event['source_url'] : '',
			'ip'               => isset( $event['ip'] ) ? $event['ip'] : '',
			'context'          => $event['context'],
			'heading'          => sprintf(
				/* translators: %s: site name. */
				__( 'Validation failure on %s', 'gravityformsvalidationalerts' ),
				$site
			),
			'intro_html'       => sprintf(
				/* translators: 1: form title (linked in HTML), 2: form ID. */
				__( 'A submission of %1$s (form #%2$d) failed validation.', 'gravityformsvalidationalerts' ),
				'<a href="' . esc_url( $edit_url ) . '" style="color:' . $colors['primary'] . ';">' . esc_html( $event['form_title'] ) . '</a>',
				(int) $event['form_id']
			),
			'intro_text'       => sprintf(
				/* translators: 1: form title (linked in HTML), 2: form ID. */
				__( 'A submission of %1$s (form #%2$d) failed validation.', 'gravityformsvalidationalerts' ),
				$event['form_title'],
				(int) $event['form_id']
			),
			'meta'             => array(
				'time' => $this->format_time( $event['time'] ),
				// 0 hides the "Form page:" line: on a single-page form it's always 1 and says nothing.
				'page' => $this->form_has_pages( $event['form_id'] ) ? (int) $event['page'] : 0,
			),
			'likely_causes'    => $likely_causes,
			// Inbox preview text: the likely cause, or the first failure when there's none.
			'preheader'        => $causes['preheader'],
			'failed_fields'    => $failed_fields,
			// Only values for fields that didn't fail; failed fields carry their own 'value'.
			'submitted_values' => $other_values,
			'show_entered'     => ! empty( $event['submitted_values'] ),
			'edit_url'         => $edit_url,
			// Where the recipient can turn this form's alerts down, and how often they come now.
			'settings_url'     => admin_url( 'admin.php?page=gf_edit_forms&view=settings&subview=gravityformsvalidationalerts&id=' . (int) $event['form_id'] ),
			'frequency_url'    => admin_url( 'admin.php?page=gf_settings&subview=gravityformsvalidationalerts' ),
			'frequency'        => sprintf(
				/* translators: %s: how often alerts are sent, e.g. "every failure, up to 30 alerts every 10 minutes across all forms" or "as an hourly digest". */
				__( 'Frequency: %s.', 'gravityformsvalidationalerts' ),
				$this->addon->get_frequency_summary( 'email' )
			),
			'labels'           => array(
				'time_label'          => esc_html__( 'Time:', 'gravityformsvalidationalerts' ),
				'page_label'          => esc_html__( 'Form page:', 'gravityformsvalidationalerts' ),
				'field'               => esc_html__( 'Field', 'gravityformsvalidationalerts' ),
				'message'             => esc_html__( 'Error', 'gravityformsvalidationalerts' ),
				'entered'             => esc_html__( 'Entered', 'gravityformsvalidationalerts' ),
				'value'               => esc_html__( 'Value', 'gravityformsvalidationalerts' ),
				'failed_fields_label' => esc_html__( 'Fields that failed validation:', 'gravityformsvalidationalerts' ),
				'submitted_values'    => esc_html__( 'Other submitted values:', 'gravityformsvalidationalerts' ),
				'suppressed_notice'   => $suppressed_notice,
				'edit_form'           => esc_html__( 'Edit this form in Gravity Forms', 'gravityformsvalidationalerts' ),
				'likely_cause'        => esc_html__( 'Likely cause', 'gravityformsvalidationalerts' ),
				'change_alerts'       => esc_html__( 'Disable alerts for this form', 'gravityformsvalidationalerts' ),
				'change_frequency'    => esc_html__( 'Change frequency for all forms', 'gravityformsvalidationalerts' ),
				'recipient_notice'    => sprintf(
					/* translators: %s: form title (bold in HTML). */
					esc_html__( 'You received this alert because your email address is listed as a Validation Alerts recipient for the %s form. To stop receiving these alerts, contact this site\'s administrator.', 'gravityformsvalidationalerts' ),
					'<strong>' . esc_html( $event['form_title'] ) . '</strong>'
				),
				'source_url_label'    => esc_html__( 'Submitted from:', 'gravityformsvalidationalerts' ),
				'ip_label'            => esc_html__( 'IP address:', 'gravityformsvalidationalerts' ),
				'submitted_via_api'   => esc_html__( 'Gravity Forms API', 'gravityformsvalidationalerts' ),
			) + $this->get_privacy_labels( ! empty( $event['privacy_mode'] ) ),
			'colors'           => $colors,
		);

		// A Send Test isn't a failure: say so, and drop the form links (form ID 0 doesn't
		// exist). The template and plain-text body skip the links when edit_url is empty.
		if ( ! empty( $alert['test'] ) ) {
			$vars['heading'] = sprintf(
				/* translators: %s: site name. */
				__( 'Test alert from %s', 'gravityformsvalidationalerts' ),
				$site
			);
			$vars['intro_text']   = __( 'This is a test to confirm that Validation Alerts emails reach this address. Real alerts name the form and list the fields that failed validation, like the sample below.', 'gravityformsvalidationalerts' );
			$vars['intro_html']   = esc_html( $vars['intro_text'] );
			$vars['edit_url']     = '';
			$vars['settings_url'] = '';
			$vars['preheader']    = $vars['intro_text'];

			// The test ignores every on/off setting. When the saved settings send nothing
			// real, say so in the box a real alert uses for its likely cause, with the reason.
			$status = $this->addon->get_alerts_status();
			if ( 'error' === $status['type'] ) {
				$vars['likely_causes']          = array( $status['message'] );
				$vars['labels']['likely_cause'] = esc_html__( 'Real alerts aren\'t being sent yet', 'gravityformsvalidationalerts' );
				$vars['preheader']              = $status['message'];
			}
		}

		/**
		 * Filters the data handed to the alert email template before rendering.
		 *
		 * @since 0.1.0-alpha.1
		 *
		 * @param array $vars  The template data (see Email_Renderer::render()).
		 * @param array $alert The alert context: type (single|digest) plus event data.
		 */
		$vars = apply_filters( 'gform_validationalerts_email_template_vars', $vars, $alert );

		$renderer = $this->addon->email_renderer();

		return array(
			'html' => $renderer->render( 'single', $vars ),
			'text' => $renderer->render_text( 'single', $vars ),
		);
	}

	/**
	 * Builds the HTML + plain-text email bodies for a digest alert, via the
	 * "Modern" template (see Email_Renderer).
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param array $first    The oldest event record, used for form identity.
	 * @param array $events   All queued event records for the form.
	 * @param array $fields   Per-field failure tallies from aggregate_fields().
	 * @param array $period   Start and end timestamps of the digest period.
	 * @param int   $overflow This form's failures dropped because the queue was full.
	 * @param array $alert    The alert context: type (single|digest) plus event data.
	 *
	 * @return array {
	 *     @type string $html The HTML email body.
	 *     @type string $text The plain-text alternative body.
	 * }
	 */
	private function get_digest_email_body( $first, $events, $fields, $period, $overflow, $alert ) {
		$colors   = $this->get_email_colors( $alert );
		$edit_url = admin_url( 'admin.php?page=gf_edit_forms&id=' . $first['form_id'] );
		$listed   = count( $events );
		// The headline counts every failure, including ones past the digest's size limit.
		$total = $listed + $overflow;

		// The intro says how many of the failures have details, so no separate notice.
		$overflow_notice = '';

		// A field that failed on every submission is the strongest sign the form itself is
		// broken (a No Duplicates product, a gateway in test mode), so say it outright.
		$every_time = array();
		foreach ( $fields as $field ) {
			if ( $listed > 1 && $field['count'] >= $listed ) {
				$every_time[] = $field['label'];
			}
		}
		if ( ! $every_time ) {
			$verdict = '';
		} elseif ( $overflow > 0 ) {
			$verdict = sprintf(
				/* translators: 1: number of submissions with details, 2: one or more field labels, e.g. "Email" or "Email and Phone". */
				__( 'All %1$d detailed submissions failed on %2$s.', 'gravityformsvalidationalerts' ),
				$listed,
				wp_sprintf( '%l', $every_time )
			);
		} else {
			$verdict = sprintf(
				/* translators: 1: number of submissions, 2: one or more field labels, e.g. "Email" or "Email and Phone". */
				__( 'All %1$d submissions failed on %2$s.', 'gravityformsvalidationalerts' ),
				$listed,
				wp_sprintf( '%l', $every_time )
			);
		}

		// Past the digest's size limit, the headline still counts every failure and says
		// how many have details below.
		$intro_format = $overflow > 0
			/* translators: 1: number of failures, 2: form title (linked in HTML), 3: form ID, 4: number of failures with details below. */
			? _n( '%1$d submission of %2$s (form #%3$d) failed validation; details cover the first %4$d.', '%1$d submissions of %2$s (form #%3$d) failed validation; details cover the first %4$d.', $total, 'gravityformsvalidationalerts' )
			/* translators: 1: number of failures, 2: form title (linked in HTML), 3: form ID. */
			: _n( '%1$d submission of %2$s (form #%3$d) failed validation.', '%1$d submissions of %2$s (form #%3$d) failed validation.', $total, 'gravityformsvalidationalerts' );

		$digest_causes = $this->describe_causes( $this->collect_hints( $events ) );

		$last = end( $events );

		$vars = array(
			'alert'         => $alert,
			'lang'          => get_bloginfo( 'language' ),
			'source_url'    => isset( $last['source_url'] ) ? $last['source_url'] : '',
			'ip'            => isset( $last['ip'] ) ? $last['ip'] : '',
			'context'       => $last['context'],
			'heading'       => sprintf(
				/* translators: %s: site name. */
				__( 'Validation digest for %s', 'gravityformsvalidationalerts' ),
				wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES )
			),
			'intro_html'    => sprintf(
				$intro_format,
				$total,
				'<a href="' . esc_url( $edit_url ) . '" style="color:' . $colors['primary'] . ';">' . esc_html( $first['form_title'] ) . '</a>',
				(int) $first['form_id'],
				$listed
			),
			'intro_text'    => sprintf( $intro_format, $total, $first['form_title'], (int) $first['form_id'], $listed ),
			'verdict'       => $verdict,
			'likely_causes' => $digest_causes['lines'],
			// The cause leads, as in a single alert; the verdict is the evidence after it.
			'preheader'     => $digest_causes['lines'] ? $digest_causes['lines'][0] : $verdict,
			'period_start'  => $this->format_time( $period[0] ),
			'period_end'    => $this->format_time( $period[1] ),
			'fields'        => $fields,
			'edit_url'      => $edit_url,
			'settings_url'  => admin_url( 'admin.php?page=gf_edit_forms&view=settings&subview=gravityformsvalidationalerts&id=' . (int) $first['form_id'] ),
			'frequency_url' => admin_url( 'admin.php?page=gf_settings&subview=gravityformsvalidationalerts' ),
			'frequency'     => sprintf(
				/* translators: %s: how often alerts are sent, e.g. "every failure, up to 30 alerts every 10 minutes across all forms" or "as an hourly digest". */
				__( 'Frequency: %s.', 'gravityformsvalidationalerts' ),
				$this->addon->get_frequency_summary( 'email' )
			),
			'labels'        => array(
				'period_label'        => esc_html__( 'Period:', 'gravityformsvalidationalerts' ),
				'period_to'           => esc_html__( 'to', 'gravityformsvalidationalerts' ),
				'field'               => esc_html__( 'Field', 'gravityformsvalidationalerts' ),
				'failed_fields_label' => esc_html__( 'Fields that failed validation:', 'gravityformsvalidationalerts' ),
				'failures'            => esc_html__( 'Failures', 'gravityformsvalidationalerts' ),
				'most_recent_message' => esc_html__( 'Most recent error:', 'gravityformsvalidationalerts' ),
				'edit_form'           => esc_html__( 'Edit this form in Gravity Forms', 'gravityformsvalidationalerts' ),
				'likely_cause'        => esc_html__( 'Likely cause', 'gravityformsvalidationalerts' ),
				'change_alerts'       => esc_html__( 'Disable alerts for this form', 'gravityformsvalidationalerts' ),
				'change_frequency'    => esc_html__( 'Change frequency for all forms', 'gravityformsvalidationalerts' ),
				'recipient_notice'    => sprintf(
					/* translators: %s: form title (bold in HTML). */
					esc_html__( 'You received this alert because your email address is listed as a Validation Alerts recipient for the %s form. To stop receiving these alerts, contact this site\'s administrator.', 'gravityformsvalidationalerts' ),
					'<strong>' . esc_html( $first['form_title'] ) . '</strong>'
				),
				'overflow_notice'     => $overflow_notice,
				'source_url_label'    => esc_html__( 'Last submitted from:', 'gravityformsvalidationalerts' ),
				'ip_label'            => esc_html__( 'Last IP address:', 'gravityformsvalidationalerts' ),
				'submitted_via_api'   => esc_html__( 'Gravity Forms API', 'gravityformsvalidationalerts' ),
			) + $this->get_privacy_labels( ! empty( $first['privacy_mode'] ) ),
			'colors'        => $colors,
		);

		/** This filter is documented in includes/class-alert-dispatcher.php */
		$vars = apply_filters( 'gform_validationalerts_email_template_vars', $vars, $alert );

		$renderer = $this->addon->email_renderer();

		return array(
			'html' => $renderer->render( 'digest', $vars ),
			'text' => $renderer->render_text( 'digest', $vars ),
		);
	}

	/**
	 * Works out a single alert's likely causes: the event's hints (see
	 * GF_Validation_Alerts::build_event()) plus any field that failed in this submission
	 * and in every failure held back since the last alert.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param array $event             The alert event record.
	 * @param int   $suppressed        Failures held back since the last alert.
	 * @param array $suppressed_fields How many of those each field had, keyed by field ID.
	 *
	 * @return array { @type string[] $lines Plain-text lines. @type string $tag Short subject tag. @type string[] $ids Field IDs named. }
	 */
	private function get_single_causes( $event, $suppressed, $suppressed_fields ) {
		$every_time = array();

		if ( $suppressed > 0 ) {
			foreach ( $event['failed_fields'] as $failed ) {
				if ( (int) rgar( $suppressed_fields, (string) $failed['id'] ) >= $suppressed ) {
					$every_time[ (string) $failed['id'] ] = $failed['label'];
				}
			}
		}

		$causes = $this->describe_causes( isset( $event['hints'] ) ? $event['hints'] : array(), $every_time, $suppressed + 1 );

		// No likely cause: the subject tag and inbox preview still name what failed, so a
		// glance tells a one-off typo from something worth opening.
		$causes['preheader'] = $causes['lines'] ? $causes['lines'][0] : '';

		if ( '' === $causes['tag'] && ! empty( $event['failed_fields'] ) ) {
			$first               = reset( $event['failed_fields'] );
			$causes['tag']       = wp_sprintf( '%l', array_slice( array_column( $event['failed_fields'], 'label' ), 0, 3 ) );
			$causes['preheader'] = '' !== (string) rgar( $first, 'message' ) ? $first['label'] . ': ' . $first['message'] : $first['label'];
		}

		return $causes;
	}

	/**
	 * Returns every hint from a digest's events.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param array $events The queued event records.
	 *
	 * @return array
	 */
	private function collect_hints( $events ) {
		$hints = array();

		foreach ( $events as $event ) {
			$hints = array_merge( $hints, isset( $event['hints'] ) ? $event['hints'] : array() );
		}

		return $hints;
	}

	/**
	 * Turns hints, and fields that failed every time, into the "likely cause" lines shown at
	 * the top of an alert email, plus a short tag for the subject line.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param array $hints      Hints with a type and, for field hints, an id and label.
	 * @param array $every_time Labels of fields that failed every time, keyed by field ID.
	 * @param int   $count      How many failures "every time" covers.
	 *
	 * @return array { @type string[] $lines Plain-text lines. @type string $tag Short subject tag. @type string[] $ids Field IDs named. }
	 */
	private function describe_causes( $hints, $every_time = array(), $count = 0 ) {
		$lines = array();
		$tags  = array();
		$ids   = array();

		// The field's own setting is the diagnosis, so it leads (and becomes the subject tag
		// and inbox preview); "failed every time" is supporting evidence after it.
		foreach ( $hints as $hint ) {
			if ( isset( $hint['id'] ) ) {
				$ids[] = (string) $hint['id'];
			}

			switch ( rgar( $hint, 'type' ) ) {
				case 'no_duplicates':
					$lines[] = sprintf(
						/* translators: %s: field label. */
						__( '"No Duplicates" is enabled for %s, so each value can only be submitted once. If it should accept repeats, disable it in the field settings under "Rules".', 'gravityformsvalidationalerts' ),
						$hint['label']
					);
					/* translators: %s: field label. */
					$tags[] = sprintf( __( '"No Duplicates" on %s', 'gravityformsvalidationalerts' ), $hint['label'] );
					break;

				case 'payment':
					$lines[] = sprintf(
						/* translators: %s: payment field label. */
						__( 'Payment field: if %s keeps failing, check that your payment gateway is in live mode and review its logs.', 'gravityformsvalidationalerts' ),
						$hint['label']
					);
					/* translators: %s: payment field label. */
					$tags[] = sprintf( __( 'Payment field %s', 'gravityformsvalidationalerts' ), $hint['label'] );
					break;

				case 'no_field':
					$lines[] = __( 'No field was flagged. Another plugin or a form-level rule probably blocked this submission.', 'gravityformsvalidationalerts' );
					$tags[]  = __( 'No field flagged', 'gravityformsvalidationalerts' );
					break;
			}
		}

		if ( $every_time ) {
			$names   = wp_sprintf( '%l', array_values( $every_time ) );
			$lines[] = sprintf(
				/* translators: 1: one or more field labels, e.g. "Email" or "Email and Phone", 2: number of failures (at least 2). */
				__( '%1$s failed all %2$d times since the last alert.', 'gravityformsvalidationalerts' ),
				$names,
				$count
			);
			$tags[] = sprintf(
				/* translators: 1: one or more field labels, 2: number of failures. */
				__( '%1$s failed %2$d times', 'gravityformsvalidationalerts' ),
				$names,
				$count
			);
			$ids = array_merge( $ids, array_map( 'strval', array_keys( $every_time ) ) );
		}

		return array(
			'lines'      => array_values( array_unique( $lines ) ),
			'tag'        => $tags ? $tags[0] : '',
			'ids'        => array_values( array_unique( $ids ) ),
			'every_time' => ! empty( $every_time ),
		);
	}

	/**
	 * Formats a timestamp for an alert email with the site's own date and time formats
	 * (Settings > General), the way the rest of wp-admin and Gravity Forms show dates.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param int $timestamp Unix timestamp.
	 *
	 * @return string
	 */
	private function format_time( $timestamp ) {
		$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );

		// Alerts are often read in another timezone, so name the site's own unless the
		// site's time format already does (e, T, O, or P, not backslash-escaped).
		if ( ! preg_match( '/(?<!\\\\)[eTOP]/', get_option( 'time_format' ) ) ) {
			$format .= ' T';
		}

		return wp_date( $format, $timestamp );
	}

	/**
	 * Returns whether a form has more than one page, so single-page alerts can leave out
	 * the "Page:" line.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param int $form_id The form ID.
	 *
	 * @return bool
	 */
	private function form_has_pages( $form_id ) {
		$form = $form_id ? \GFAPI::get_form( $form_id ) : false;

		return is_array( $form ) && \GFCommon::has_pages( $form );
	}

	/**
	 * Returns the color palette for alert email templates: Email_Renderer's
	 * defaults (matching Gravity Forms' own Orbital theme tokens), filtered,
	 * then sanitized back to valid hex colors — the palette is echoed directly
	 * into inline style="" attributes, so a filter returning something other
	 * than a color (e.g. "red; background:url(javascript:..)") is dropped back
	 * to the default for that key rather than used as-is.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param array $alert The alert context: type (single|digest) plus event data.
	 *
	 * @return array
	 */
	private function get_email_colors( $alert ) {
		$defaults = $this->addon->email_renderer()->default_colors();

		/**
		 * Filters the color palette used by the bundled alert email template.
		 *
		 * @since 0.1.0-alpha.1
		 *
		 * @param array $colors The color palette: primary, primary_contrast, secondary,
		 *                      secondary_contrast, danger, danger_contrast, success,
		 *                      success_contrast, text, text_heading, border, background.
		 * @param array $alert  The alert context: type (single|digest) plus event data.
		 */
		$colors = apply_filters( 'gform_validationalerts_email_colors', $defaults, $alert );

		if ( ! is_array( $colors ) ) {
			return $defaults;
		}

		foreach ( $defaults as $key => $default ) {
			if ( empty( $colors[ $key ] ) || ! sanitize_hex_color( $colors[ $key ] ) ) {
				$colors[ $key ] = $default;
			}
		}

		return $colors;
	}

	/**
	 * Sends an alert email.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param array $to      The recipient email addresses.
	 * @param string $subject The email subject.
	 * @param array  $body    { @type string $html The HTML body. @type string $text The plain-text alternative. }
	 * @param array  $alert   The alert context: type (single|digest) plus event data.
	 *
	 * @return bool Whether wp_mail() reported success.
	 */
	private function send_email( $to, $subject, $body, $alert ) {
		/**
		 * Filters the alert email subject.
		 *
		 * @since 0.1.0-alpha.1
		 *
		 * @param string $subject The email subject.
		 * @param array  $alert   The alert context: type (single|digest) plus event data.
		 */
		$subject = apply_filters( 'gform_validationalerts_email_subject', $subject, $alert );

		/**
		 * Filters the alert email body.
		 *
		 * @since 0.1.0-alpha.1
		 *
		 * @param string $body  The HTML email body.
		 * @param array  $alert The alert context: type (single|digest) plus event data.
		 */
		$html = apply_filters( 'gform_validationalerts_email_body', $body['html'], $alert );
		$text = $body['text'];

		$headers = array( 'Content-Type: text/html; charset=UTF-8' );

		/**
		 * Filters the From email address for alert emails.
		 *
		 * Unfiltered, alert emails carry no From header at all, so they use whatever From
		 * wp_mail() applies by default (WordPress core: wordpress@{site domain}) or whatever
		 * an SMTP plugin overrides that to — the same as any other mail sent by this site.
		 * This filter only affects alert emails specifically, independent of other mail.
		 *
		 * @since 0.1.0-alpha.1
		 *
		 * @param string $from_email The From email address. Empty string (default) leaves
		 *                           wp_mail()'s own From behavior untouched.
		 * @param array  $alert      The alert context: type (single|digest) plus event data.
		 */
		$from_email = (string) apply_filters( 'gform_validationalerts_email_from', '', $alert );

		/**
		 * Filters the From display name for alert emails. Only applied when a From email
		 * address is also set, either by this filter's sibling above or already present on
		 * the $headers array via another filter.
		 *
		 * @since 0.1.0-alpha.1
		 *
		 * @param string $from_name The From display name. Empty string (default) leaves
		 *                          wp_mail()'s own From name behavior untouched.
		 * @param array  $alert     The alert context: type (single|digest) plus event data.
		 */
		$from_name = (string) apply_filters( 'gform_validationalerts_email_from_name', '', $alert );

		if ( '' !== $from_email ) {
			$headers[] = $from_name
				? sprintf( 'From: %s <%s>', $from_name, $from_email )
				: sprintf( 'From: %s', $from_email );
		}

		// Sets a plain-text AltBody so the message is genuinely multipart/alternative
		// (wp_mail()/PHPMailer default to HTML-only otherwise, which trips
		// SpamAssassin's MIME_HTML_ONLY rule and leaves plain-text clients with
		// nothing to render). Scoped narrowly to this one wp_mail() call, not left
		// attached for the rest of the request.
		$set_alt_body = static function ( $phpmailer ) use ( $text ) {
			$phpmailer->AltBody = $text;
		};

		// Gravity SMTP logs the plugin header name ("Gravity Forms Validation Alerts Add-On")
		// as the Source in its Email Log; show the short title instead. Only that exact name
		// is replaced, so mail sent by another plugin's hook during this call keeps its own
		// source. Only Gravity SMTP fires this filter, so without it this is a no-op.
		$short_title = $this->addon->get_short_title();
		$header_name = get_file_data( dirname( __DIR__ ) . '/validationalerts.php', array( 'Name' => 'Plugin Name' ) )['Name'];
		$set_source  = static function ( $source ) use ( $short_title, $header_name ) {
			return $header_name === $source ? $short_title : $source;
		};

		add_action( 'phpmailer_init', $set_alt_body );
		add_filter( 'gravitysmtp_email_attribute_source', $set_source );

		try {
			$sent = wp_mail( $to, $subject, $html, $headers );
		} finally {
			remove_action( 'phpmailer_init', $set_alt_body );
			remove_filter( 'gravitysmtp_email_attribute_source', $set_source );
		}

		$this->addon->log_debug( __METHOD__ . sprintf( '(): wp_mail to %s %s.', implode( ', ', $to ), $sent ? 'succeeded' : 'failed' ) );

		return $sent;
	}

	/**
	 * Target for Throttle::WEBHOOK_SEND_HOOK. Delivers a webhook (scheduled by send_single() or
	 * send_digest(), or a retry of either) off the request thread.
	 *
	 * Events scheduled by earlier builds carried ( $url, $payload, $alert, $attempt ) as args
	 * instead of a job option name; those are still delivered as-is.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param string    $job_option     The option holding the job (see schedule_webhook()), or a legacy URL.
	 * @param int|array $attempt        Zero-based attempt number, or a legacy payload.
	 * @param array     $legacy_alert   Legacy events only: the alert context.
	 * @param int       $legacy_attempt Legacy events only: the attempt number.
	 *
	 * @return void
	 */
	public function dispatch_scheduled_webhook( $job_option, $attempt = 0, $legacy_alert = array(), $legacy_attempt = 0 ) {
		if ( is_array( $attempt ) ) {
			$this->dispatch_webhook( $job_option, $attempt, (array) $legacy_alert, (int) $legacy_attempt );

			return;
		}

		$job = get_option( $job_option );

		// Deleting the job claims it: when two cron runs overlap, only the one whose delete
		// removed the row sends, so the alert isn't posted twice.
		if ( ! delete_option( $job_option ) ) {
			$this->addon->log_debug( __METHOD__ . '(): webhook job already taken by another cron run, or missing; skipping.' );

			return;
		}

		if ( ! is_array( $job ) || empty( $job['url'] ) ) {
			$this->addon->log_error( __METHOD__ . '(): webhook job not found; alert not sent.' );

			return;
		}

		$this->dispatch_webhook( $job['url'], (array) $job['payload'], (array) $job['alert'], (int) $attempt, (string) rgar( $job, 'key' ) );
	}

	/**
	 * Posts a webhook alert and, on a transient failure, reschedules the attempt via
	 * Throttle::WEBHOOK_SEND_HOOK with backoff. Fires the after-alert action once delivery
	 * succeeds, fails permanently, or retries are exhausted — never on a retry in progress.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param string $url     The webhook URL.
	 * @param array  $payload The alert payload.
	 * @param array  $alert   The alert context: type (single|digest) plus event data.
	 * @param int    $attempt Zero-based attempt number for this delivery.
	 * @param string $key     The alert's Idempotency-Key from its job; empty for a digest's
	 *                        first try or a job scheduled before keys existed, which creates it.
	 *
	 * @return void
	 */
	private function dispatch_webhook( $url, $payload, $alert, $attempt = 0, $key = '' ) {
		if ( '' === $key ) {
			$key = wp_generate_uuid4();
		}

		// A job scheduled, or a retry rescheduled, before Privacy Mode was enabled still holds
		// the payload built then. Every webhook delivery passes through here, so strip it now;
		// a retry then stores the stripped copy under the same Idempotency-Key.
		if ( $this->addon->is_privacy_mode() || ! empty( $payload['privacy_mode'] ) ) {
			$payload = $this->apply_privacy_mode_to_payload( $payload );
			$alert   = $this->apply_privacy_mode_to_alert( $alert );
		}

		$outcome = $this->post_webhook( $url, $payload, $alert, $attempt, $key );

		if ( 'retry' === $outcome['status'] && $attempt + 1 < Throttle::WEBHOOK_MAX_ATTEMPTS ) {
			$this->schedule_webhook( $url, $payload, $alert, $attempt + 1, $outcome['delay'], $key );

			return;
		}

		if ( 'retry' === $outcome['status'] ) {
			$this->addon->log_error( __METHOD__ . sprintf( '(): giving up on webhook after %d attempts.', $attempt + 1 ) );
		}

		/** This action is documented in includes/class-alert-dispatcher.php */
		do_action( 'gform_validationalerts_after_alert', $alert, array( 'webhook_url' => $url ) );
	}

	/**
	 * Posts an alert payload to the webhook URL as JSON.
	 *
	 * Runs synchronously with a short timeout; always called from WP-Cron (never the request
	 * thread), so failures are logged and never shown to the visitor.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param string $url     The webhook URL.
	 * @param array  $payload The alert payload.
	 * @param array  $alert   The alert context: type (single|digest) plus event data.
	 * @param int    $attempt Zero-based attempt number for this delivery, for logging and
	 *                        choosing the backoff delay.
	 * @param string $key     Sent as the Idempotency-Key header, the same on every retry of one
	 *                        alert, so a receiver can drop a repeat (e.g. after a timeout on a
	 *                        POST it had already accepted).
	 *
	 * @return array {
	 *     @type string $status 'success', 'retry', or 'dropped'.
	 *     @type int    $delay  Seconds to wait before the next attempt. Only set when $status is 'retry'.
	 * }
	 */
	private function post_webhook( $url, $payload, $alert, $attempt = 0, $key = '' ) {
		if ( ! $this->addon->is_valid_webhook_url_required( $url ) ) {
			$this->addon->log_error( __METHOD__ . '(): webhook URL is not a valid https:// URL; alert not sent.' );

			return array( 'status' => 'dropped' );
		}

		// The same check wp_safe_remote_post() makes below. A refused URL (loopback, private
		// network, or a blocked port) fails the same way on every try, so don't retry it.
		if ( ! wp_http_validate_url( $url ) ) {
			$this->addon->log_error( __METHOD__ . '(): webhook URL was rejected as unsafe (it resolves to a local or private address, or uses a blocked port); alert not sent.' );

			return array(
				'status'  => 'dropped',
				'message' => esc_html__( 'WordPress refused this webhook URL because it points to a local or private network address, or uses a blocked port.', 'gravityformsvalidationalerts' ),
			);
		}

		/**
		 * Filters the JSON payload posted to the webhook URL.
		 *
		 * @since 0.1.0-alpha.1
		 *
		 * @param array  $payload The alert payload.
		 * @param string $url     The webhook URL.
		 * @param array  $alert   The alert context: type (single|digest) plus event data.
		 */
		$payload = apply_filters( 'gform_validationalerts_webhook_payload', $payload, $url, $alert );

		$args = array(
			'headers' => array( 'Content-Type' => 'application/json' ),
			'body'    => wp_json_encode( $payload ),
			'timeout' => 3,
		);

		/**
		 * Filters the wp_safe_remote_post() arguments for the webhook request, e.g. to add auth headers.
		 *
		 * Note: changing the body after this filter overrides the encoded payload.
		 *
		 * @since 0.1.0-alpha.1
		 *
		 * @param array  $args    The wp_safe_remote_post() arguments.
		 * @param string $url     The webhook URL.
		 * @param array  $payload The alert payload (already JSON-encoded into the body).
		 */
		$args = apply_filters( 'gform_validationalerts_webhook_args', $args, $url, $payload );

		// Added after the filter: snippets that replace $args['headers'] outright (such as the
		// ntfy examples) would otherwise drop it. A key the filter set itself is kept.
		if ( '' !== $key && is_array( $args ) ) {
			$headers = isset( $args['headers'] ) ? $args['headers'] : array();

			// WP_Http accepts a raw header string too; parse it the same way it would. Read with
			// rgar(): core returns the parsed headers as 'headers', though its docblock (and so
			// PHPStan's stubs) says 'newheaders'.
			if ( is_string( $headers ) ) {
				$headers = rgar( \WP_Http::processHeaders( $headers ), 'headers' );
			}

			if ( is_array( $headers ) ) {
				if ( ! in_array( 'idempotency-key', array_map( 'strtolower', array_keys( $headers ) ), true ) ) {
					$headers['Idempotency-Key'] = $key;
				}

				$args['headers'] = $headers;
			}
		}

		// Core follows redirects to any safe URL, plain http included, and a 307 or 308 keeps
		// the POST body. Stop at any hop that leaves https, so the alert can't go out
		// unencrypted. A URL allowed as http on purpose (via the URL filter) isn't guarded.
		$guard = 'https' === strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) );

		if ( $guard ) {
			add_action( 'requests-requests.before_redirect', array( $this, 'refuse_insecure_redirect' ) );
		}

		try {
			$response = wp_safe_remote_post( $url, $args );
		} finally {
			if ( $guard ) {
				remove_action( 'requests-requests.before_redirect', array( $this, 'refuse_insecure_redirect' ) );
			}

			// Read and reset, so the flag never carries over to the next request.
			$refused                = $this->refused_redirect;
			$this->refused_redirect = false;
		}

		// The receiver redirects every time, so retrying won't help.
		if ( $refused ) {
			$this->addon->log_error( __METHOD__ . '(): webhook URL redirected to a non-https URL; alert not sent.' );

			return array(
				'status'  => 'dropped',
				'message' => esc_html__( 'The webhook URL redirected to an address that doesn\'t use https, so the alert wasn\'t sent.', 'gravityformsvalidationalerts' ),
			);
		}

		if ( is_wp_error( $response ) ) {
			$this->addon->log_error( __METHOD__ . sprintf( '(): webhook request failed (attempt %d): %s.', $attempt + 1, $response->get_error_message() ) );

			return array(
				'status' => 'retry',
				'delay'  => $this->webhook_retry_delay( $attempt ),
			);
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = substr( wp_remote_retrieve_body( $response ), 0, 200 );

		if ( $code >= 200 && $code < 300 ) {
			$this->addon->log_debug( __METHOD__ . sprintf( '(): webhook responded with code %d', $code ) );

			return array(
				'status' => 'success',
				'code'   => (int) $code,
			);
		}

		if ( 429 === $code ) {
			$retry_after = (int) wp_remote_retrieve_header( $response, 'retry-after' );
			// Capped so one response can't park the alert data in the database for days.
			$delay = $retry_after > 0 ? min( $retry_after, HOUR_IN_SECONDS ) : $this->webhook_retry_delay( $attempt );

			$this->addon->log_debug( __METHOD__ . sprintf( '(): webhook rate-limited (429, attempt %d); retrying after %d seconds.', $attempt + 1, $delay ) );

			return array(
				'status' => 'retry',
				'delay'  => $delay,
			);
		}

		if ( $code >= 500 ) {
			$this->addon->log_debug( __METHOD__ . sprintf( '(): webhook server error (%d, attempt %d); retrying.', $code, $attempt + 1 ) );

			return array(
				'status' => 'retry',
				'delay'  => $this->webhook_retry_delay( $attempt ),
			);
		}

		// Any other 4xx (400, 401, 403, 404, etc.) is a permanent failure — the webhook URL,
		// payload, or auth is wrong, and retrying it unchanged won't help.
		$sanitized_body = preg_replace( '/[\r\n\x00-\x1F]+/', ' ', $body );
		$this->addon->log_error( __METHOD__ . sprintf( '(): webhook responded with code %d: %s; not retrying.', $code, $sanitized_body ) );

		return array( 'status' => 'dropped' );
	}

	/**
	 * Stops a webhook redirect to a URL that isn't https.
	 *
	 * Hooked to core's requests-requests.before_redirect only for the duration of one webhook
	 * request. The exception ends the request; core returns it as a WP_Error.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param string $location The URL the receiver redirected to.
	 *
	 * @throws \WpOrg\Requests\Exception When $location isn't https.
	 *
	 * @return void
	 */
	public function refuse_insecure_redirect( $location ) {
		if ( 'https' === strtolower( (string) wp_parse_url( (string) $location, PHP_URL_SCHEME ) ) ) {
			return;
		}

		$this->refused_redirect = true;

		throw new \WpOrg\Requests\Exception( 'Refused a webhook redirect to a non-https URL.', 'gfva.insecure_redirect' );
	}

	/**
	 * Returns the backoff delay in seconds for a transient webhook failure.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param int $attempt Zero-based attempt number that just failed.
	 *
	 * @return int
	 */
	private function webhook_retry_delay( $attempt ) {
		$delays = Throttle::WEBHOOK_RETRY_DELAYS;

		return isset( $delays[ $attempt ] ) ? $delays[ $attempt ] : end( $delays );
	}
}
