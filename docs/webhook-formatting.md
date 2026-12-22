# Formatting webhooks for chat and notification services

Validation Alerts posts its own JSON payload (see [Webhook payload](../README.md#webhook-payload)). Automation tools such as Zapier, Make, n8n, or your own endpoint can use it as-is. Chat and push services expect their own format, so a post they don't understand is rejected. Discord, for example, answers `400` to a body without `content` or `embeds`, and the alert is silently lost.

Use one of two filters to reshape the request:

- `gform_validationalerts_webhook_payload` returns a new array, which is JSON-encoded and posted. Use it for JSON services (Discord, Slack, Google Chat, Microsoft Teams).
- `gform_validationalerts_webhook_args` changes the `wp_safe_remote_post()` arguments: body, headers, timeout. Use it for services that take plain text or need headers (ntfy, authenticated endpoints).

Tips:

- Add the snippets with the Code Snippets plugin or as an mu-plugin.
- Every example first checks the webhook URL, so it only changes requests to that service. Form-level webhook overrides can point different forms at different services, and the snippets can run side by side.
- Every example handles both events: `validation_failed` (one failed submission) and `validation_digest` (digest mode).
- `source_url` (`last_source_url` in a digest) is the page the form was submitted from. It's left out of the payload when there's no page, such as an API submission, so the complex examples check for it before showing it.
- With Privacy Mode enabled, `failed_fields` entries have no `message`, digest `fields` have no `last_message`, and `submitted_values` is empty. The examples allow for the missing keys: where a service rejects an empty field (Discord embeds, Google Chat, Teams), they show "(hidden by Privacy Mode)"; elsewhere they show the label alone.
- `submitted_values` holds the visitor's values for fields opted in on the form settings and **may contain personal data**. Only the complex Discord example sends them; leave them out unless the destination channel is private.
- The examples work on PHP 7.4+ (the plugin's minimum).
- The plugin adds an `Idempotency-Key` header after `gform_validationalerts_webhook_args` runs, so it is still sent when a snippet replaces `$args['headers']`. To send your own key instead, set `Idempotency-Key` in the filter.

## Discord

### Minimal

```php
add_filter( 'gform_validationalerts_webhook_payload', function ( $payload, $url ) {
	if ( false === strpos( $url, 'discord.com/api/webhooks/' ) ) {
		return $payload;
	}

	$title = $payload['form']['title'] . ' (#' . $payload['form']['id'] . ')';

	if ( 'validation_digest' === $payload['event'] ) {
		return array( 'content' => sprintf( '**Validation digest: %s** — %d failures', $title, $payload['total_failures'] ) );
	}

	$lines = array( '**Validation failure: ' . $title . '**' );
	foreach ( $payload['failed_fields'] as $field ) {
		$lines[] = '- ' . $field['label'] . ( isset( $field['message'] ) ? ': ' . $field['message'] : '' );
	}

	return array( 'content' => mb_substr( implode( "\n", $lines ), 0, 2000 ) ); // Discord's content limit.
}, 10, 2 );
```

### Complex: embed with fields, color, and submitted values

```php
add_filter( 'gform_validationalerts_webhook_payload', function ( $payload, $url ) {
	if ( false === strpos( $url, 'discord.com/api/webhooks/' ) ) {
		return $payload;
	}

	$is_digest = 'validation_digest' === $payload['event'];
	$source    = $is_digest ? ( $payload['last_source_url'] ?? '' ) : ( $payload['source_url'] ?? '' );
	$fields    = array();

	if ( $is_digest ) {
		foreach ( $payload['fields'] as $field ) {
			$fields[] = array(
				'name'  => mb_substr( $field['label'] . ' — ' . $field['count'] . ' failures', 0, 256 ),
				'value' => mb_substr( $field['last_message'] ?? '(hidden by Privacy Mode)', 0, 1024 ),
			);
		}
		$description = sprintf( '%d failures from %s to %s.', $payload['total_failures'], $payload['period_start'], $payload['period_end'] );
		if ( ! empty( $payload['overflow'] ) ) {
			$description .= sprintf( ' %d more were not recorded (queue full).', $payload['overflow'] );
		}
	} else {
		foreach ( $payload['failed_fields'] as $field ) {
			$fields[] = array(
				'name'  => mb_substr( '❌ ' . $field['label'], 0, 256 ),
				'value' => mb_substr( $field['message'] ?? '(hidden by Privacy Mode)', 0, 1024 ),
			);
		}
		// Personal data: only keep this if the channel is private.
		foreach ( $payload['submitted_values'] ?? array() as $value ) {
			$fields[] = array(
				'name'   => mb_substr( $value['label'], 0, 256 ),
				'value'  => mb_substr( $value['value'], 0, 1024 ),
				'inline' => true,
			);
		}
		$description = sprintf( 'Page %d, %s.', $payload['page'], $payload['context'] );
		if ( ! empty( $payload['suppressed_since_last_alert'] ) ) {
			$description .= sprintf( ' %d similar alerts were suppressed since the last one.', $payload['suppressed_since_last_alert'] );
		}
	}

	if ( $source ) {
		array_unshift(
			$fields,
			array(
				'name'  => $is_digest ? 'Last submitted from' : 'Submitted from',
				'value' => mb_substr( $source, 0, 1024 ),
			)
		);
	}

	return array(
		'embeds' => array(
			array(
				'title'       => mb_substr( ( $is_digest ? 'Validation digest: ' : 'Validation failure: ' ) . $payload['form']['title'], 0, 256 ),
				'url'         => admin_url( 'admin.php?page=gf_edit_forms&id=' . $payload['form']['id'] ),
				'description' => $description,
				'color'       => $is_digest ? 0xF59E0B : 0xDC2626, // Amber for digests, red for single failures.
				'fields'      => array_slice( $fields, 0, 25 ), // Discord allows 25 fields per embed.
				'footer'      => array( 'text' => $payload['site_url'] ),
				'timestamp'   => $is_digest ? $payload['period_end'] : $payload['timestamp'],
			),
		),
	);
}, 10, 2 );
```

## Slack

Use an [incoming webhook](https://docs.slack.dev/messaging/sending-messages-using-incoming-webhooks/) URL (`https://hooks.slack.com/services/…`).

### Minimal

```php
add_filter( 'gform_validationalerts_webhook_payload', function ( $payload, $url ) {
	if ( false === strpos( $url, 'hooks.slack.com/' ) ) {
		return $payload;
	}

	if ( 'validation_digest' === $payload['event'] ) {
		$text = sprintf( '*Validation digest: %s* — %d failures', $payload['form']['title'], $payload['total_failures'] );
	} else {
		$text = sprintf( '*Validation failure: %s* — %s', $payload['form']['title'], implode( ', ', array_column( $payload['failed_fields'], 'label' ) ) );
	}

	return array( 'text' => $text );
}, 10, 2 );
```

### Complex: Block Kit message

```php
add_filter( 'gform_validationalerts_webhook_payload', function ( $payload, $url ) {
	if ( false === strpos( $url, 'hooks.slack.com/' ) ) {
		return $payload;
	}

	$is_digest = 'validation_digest' === $payload['event'];
	$source    = $is_digest ? ( $payload['last_source_url'] ?? '' ) : ( $payload['source_url'] ?? '' );
	$title     = ( $is_digest ? 'Validation digest: ' : 'Validation failure: ' ) . $payload['form']['title'];
	$fields    = array();

	if ( $is_digest ) {
		foreach ( $payload['fields'] as $field ) {
			$fields[] = array( 'type' => 'mrkdwn', 'text' => sprintf( "*%s* (%d)\n%s", $field['label'], $field['count'], $field['last_message'] ?? '' ) );
		}
		$context = sprintf( '%d failures, %s to %s', $payload['total_failures'], $payload['period_start'], $payload['period_end'] );
	} else {
		foreach ( $payload['failed_fields'] as $field ) {
			$fields[] = array( 'type' => 'mrkdwn', 'text' => sprintf( "*%s*\n%s", $field['label'], $field['message'] ?? '' ) );
		}
		$context = sprintf( 'Page %d · %s · %s', $payload['page'], $payload['context'], $payload['timestamp'] );
	}

	if ( $source ) {
		$context .= ( $is_digest ? ' · Last submitted from ' : ' · Submitted from ' ) . '<' . $source . '>';
	}

	$blocks = array( array( 'type' => 'header', 'text' => array( 'type' => 'plain_text', 'text' => mb_substr( $title, 0, 150 ) ) ) );

	if ( $fields ) { // Slack rejects an empty section; the field list is empty if another plugin failed the form without flagging a field.
		$blocks[] = array( 'type' => 'section', 'fields' => array_slice( $fields, 0, 10 ) ); // Slack allows 10 fields per section.
	}

	$blocks[] = array(
		'type'     => 'context',
		'elements' => array(
			array( 'type' => 'mrkdwn', 'text' => $context . ' · <' . admin_url( 'admin.php?page=gf_edit_forms&id=' . $payload['form']['id'] ) . '|Edit form>' ),
		),
	);

	return array(
		'text'   => $title, // Fallback for notifications.
		'blocks' => $blocks,
	);
}, 10, 2 );
```

## ntfy

[ntfy](https://docs.ntfy.sh/publish/) takes the message as a plain-text body, with options in headers, so these use `gform_validationalerts_webhook_args`. Change `ntfy.sh/` to your server's host if you self-host.

### Minimal

```php
add_filter( 'gform_validationalerts_webhook_args', function ( $args, $url, $payload ) {
	if ( false === strpos( $url, 'ntfy.sh/' ) ) {
		return $args;
	}

	if ( 'validation_digest' === $payload['event'] ) {
		$args['body'] = sprintf( '%s: %d failures', $payload['form']['title'], $payload['total_failures'] );
	} else {
		$args['body'] = $payload['form']['title'] . ': ' . implode( '; ', array_column( $payload['failed_fields'], 'label' ) );
	}

	$args['headers'] = array(
		'Content-Type' => 'text/plain',
		'Title'        => 'Validation alert',
	);

	return $args;
}, 10, 3 );
```

### Complex: priority, tags, Markdown, and a click-through link

```php
add_filter( 'gform_validationalerts_webhook_args', function ( $args, $url, $payload ) {
	if ( false === strpos( $url, 'ntfy.sh/' ) ) {
		return $args;
	}

	$is_digest = 'validation_digest' === $payload['event'];
	$source    = $is_digest ? ( $payload['last_source_url'] ?? '' ) : ( $payload['source_url'] ?? '' );
	$lines     = array();

	if ( $is_digest ) {
		$lines[] = sprintf( '**%d failures** between %s and %s', $payload['total_failures'], $payload['period_start'], $payload['period_end'] );
		foreach ( $payload['fields'] as $field ) {
			$lines[] = sprintf( '- **%s** (%d)', $field['label'], $field['count'] ) . ( isset( $field['last_message'] ) ? ': ' . $field['last_message'] : '' );
		}
	} else {
		$lines[] = sprintf( 'Page %d, %s', $payload['page'], $payload['context'] );
		foreach ( $payload['failed_fields'] as $field ) {
			$lines[] = sprintf( '- **%s**', $field['label'] ) . ( isset( $field['message'] ) ? ': ' . $field['message'] : '' );
		}
		if ( ! empty( $payload['suppressed_since_last_alert'] ) ) {
			$lines[] = sprintf( '_%d similar alerts suppressed since the last one._', $payload['suppressed_since_last_alert'] );
		}
	}

	if ( $source ) {
		$lines[] = ( $is_digest ? 'Last submitted from: ' : 'Submitted from: ' ) . $source;
	}

	$args['body']    = implode( "\n", $lines );
	$args['headers'] = array(
		'Content-Type' => 'text/markdown', // Renders Markdown in the ntfy web app.
		'Title'        => ( $is_digest ? 'Validation digest: ' : 'Validation failure: ' ) . $payload['form']['title'],
		'Priority'     => $is_digest ? '3' : '4', // 1 (min) to 5 (max).
		'Tags'         => $is_digest ? 'clipboard' : 'warning',
		'Click'        => admin_url( 'admin.php?page=gf_edit_forms&id=' . $payload['form']['id'] ),
	);

	return $args;
}, 10, 3 );
```

To publish to a topic that requires a login, add `'Authorization' => 'Bearer tk_…'` (an ntfy access token) to the headers.

## Google Chat

Use a space's [incoming webhook](https://developers.google.com/workspace/chat/quickstart/webhooks) URL (`https://chat.googleapis.com/v1/spaces/…`).

### Minimal

```php
add_filter( 'gform_validationalerts_webhook_payload', function ( $payload, $url ) {
	if ( false === strpos( $url, 'chat.googleapis.com/' ) ) {
		return $payload;
	}

	if ( 'validation_digest' === $payload['event'] ) {
		$text = sprintf( '*Validation digest: %s* — %d failures', $payload['form']['title'], $payload['total_failures'] );
	} else {
		$text = sprintf( '*Validation failure: %s* — %s', $payload['form']['title'], implode( ', ', array_column( $payload['failed_fields'], 'label' ) ) );
	}

	return array( 'text' => $text );
}, 10, 2 );
```

### Complex: card

```php
add_filter( 'gform_validationalerts_webhook_payload', function ( $payload, $url ) {
	if ( false === strpos( $url, 'chat.googleapis.com/' ) ) {
		return $payload;
	}

	$is_digest = 'validation_digest' === $payload['event'];
	$source    = $is_digest ? ( $payload['last_source_url'] ?? '' ) : ( $payload['source_url'] ?? '' );
	$widgets   = array();

	if ( $source ) {
		$widgets[] = array(
			'decoratedText' => array(
				'topLabel' => $is_digest ? 'Last submitted from' : 'Submitted from',
				'text'     => $source,
				'wrapText' => true,
			),
		);
	}

	foreach ( $is_digest ? $payload['fields'] : $payload['failed_fields'] as $field ) {
		$widgets[] = array(
			'decoratedText' => array(
				'topLabel' => $is_digest ? sprintf( '%s (%d)', $field['label'], $field['count'] ) : $field['label'],
				'text'     => ( $is_digest ? ( $field['last_message'] ?? '' ) : ( $field['message'] ?? '' ) ) ?: '(hidden by Privacy Mode)',
				'wrapText' => true,
			),
		);
	}

	$widgets[] = array(
		'buttonList' => array(
			'buttons' => array(
				array(
					'text'    => 'Edit form',
					'onClick' => array( 'openLink' => array( 'url' => admin_url( 'admin.php?page=gf_edit_forms&id=' . $payload['form']['id'] ) ) ),
				),
			),
		),
	);

	return array(
		'cardsV2' => array(
			array(
				'cardId' => 'validation-alert',
				'card'   => array(
					'header'   => array(
						'title'    => ( $is_digest ? 'Validation digest: ' : 'Validation failure: ' ) . $payload['form']['title'],
						'subtitle' => $is_digest
							? sprintf( '%d failures, %s to %s', $payload['total_failures'], $payload['period_start'], $payload['period_end'] )
							: sprintf( 'Page %d · %s', $payload['page'], $payload['timestamp'] ),
					),
					'sections' => array( array( 'widgets' => $widgets ) ),
				),
			),
		),
	);
}, 10, 2 );
```

## Microsoft Teams

Microsoft is retiring Office 365 connectors in Teams. Create the webhook with the Workflows app instead (template: **Send webhook alerts to a channel**). Its URL contains `/workflows/`, and it expects an [Adaptive Card](https://adaptivecards.io/) wrapped in a message.

### Minimal

```php
add_filter( 'gform_validationalerts_webhook_payload', function ( $payload, $url ) {
	if ( false === strpos( $url, '/workflows/' ) ) {
		return $payload;
	}

	if ( 'validation_digest' === $payload['event'] ) {
		$text = sprintf( '**Validation digest: %s** — %d failures', $payload['form']['title'], $payload['total_failures'] );
	} else {
		$text = sprintf( '**Validation failure: %s** — %s', $payload['form']['title'], implode( ', ', array_column( $payload['failed_fields'], 'label' ) ) );
	}

	return array(
		'type'        => 'message',
		'attachments' => array(
			array(
				'contentType' => 'application/vnd.microsoft.card.adaptive',
				'content'     => array(
					'$schema' => 'http://adaptivecards.io/schemas/adaptive-card.json',
					'type'    => 'AdaptiveCard',
					'version' => '1.4',
					'body'    => array( array( 'type' => 'TextBlock', 'text' => $text, 'wrap' => true ) ),
				),
			),
		),
	);
}, 10, 2 );
```

### Complex: fact list and button

```php
add_filter( 'gform_validationalerts_webhook_payload', function ( $payload, $url ) {
	if ( false === strpos( $url, '/workflows/' ) ) {
		return $payload;
	}

	$is_digest = 'validation_digest' === $payload['event'];
	$source    = $is_digest ? ( $payload['last_source_url'] ?? '' ) : ( $payload['source_url'] ?? '' );
	$facts     = array();

	if ( $source ) {
		$facts[] = array(
			'title' => $is_digest ? 'Last submitted from' : 'Submitted from',
			'value' => $source,
		);
	}

	foreach ( $is_digest ? $payload['fields'] : $payload['failed_fields'] as $field ) {
		$facts[] = array(
			'title' => $is_digest ? sprintf( '%s (%d)', $field['label'], $field['count'] ) : $field['label'],
			'value' => ( $is_digest ? ( $field['last_message'] ?? '' ) : ( $field['message'] ?? '' ) ) ?: '(hidden by Privacy Mode)',
		);
	}

	return array(
		'type'        => 'message',
		'attachments' => array(
			array(
				'contentType' => 'application/vnd.microsoft.card.adaptive',
				'content'     => array(
					'$schema' => 'http://adaptivecards.io/schemas/adaptive-card.json',
					'type'    => 'AdaptiveCard',
					'version' => '1.4',
					'body'    => array(
						array(
							'type'   => 'TextBlock',
							'text'   => ( $is_digest ? 'Validation digest: ' : 'Validation failure: ' ) . $payload['form']['title'],
							'size'   => 'Large',
							'weight' => 'Bolder',
							'color'  => $is_digest ? 'Warning' : 'Attention',
							'wrap'   => true,
						),
						array(
							'type'     => 'TextBlock',
							'text'     => $is_digest
								? sprintf( '%d failures, %s to %s', $payload['total_failures'], $payload['period_start'], $payload['period_end'] )
								: sprintf( 'Page %d · %s · %s', $payload['page'], $payload['context'], $payload['timestamp'] ),
							'isSubtle' => true,
							'wrap'     => true,
						),
						array( 'type' => 'FactSet', 'facts' => $facts ),
					),
					'actions' => array(
						array(
							'type'  => 'Action.OpenUrl',
							'title' => 'Edit form',
							'url'   => admin_url( 'admin.php?page=gf_edit_forms&id=' . $payload['form']['id'] ),
						),
					),
				),
			),
		),
	);
}, 10, 2 );
```

## Authenticated endpoints

Zapier, Make, n8n, and custom endpoints accept the default JSON. If yours needs a secret, add it as a header:

```php
add_filter( 'gform_validationalerts_webhook_args', function ( $args, $url ) {
	if ( 0 !== strpos( $url, 'https://hooks.example.com/' ) ) {
		return $args;
	}

	$args['headers']['Authorization'] = 'Bearer ' . MY_WEBHOOK_TOKEN; // Define MY_WEBHOOK_TOKEN in wp-config.php.

	return $args;
}, 10, 2 );
```
