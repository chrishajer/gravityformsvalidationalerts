<?php
/**
 * Renders alert email bodies from the bundled "Modern" template, with theme
 * and filter override points.
 *
 * @since   0.1.0-alpha.1
 * @package Gravity_Forms\Gravity_Forms_Validation_Alerts
 */

namespace Gravity_Forms\Gravity_Forms_Validation_Alerts;

defined( 'ABSPATH' ) || die();

/**
 * Class Email_Renderer
 *
 * @since 0.1.0-alpha.1
 */
class Email_Renderer {

	/**
	 * The only built-in template pack.
	 *
	 * @since 0.1.0-alpha.1
	 * @var string
	 */
	const PACK = 'modern';

	/**
	 * Default color palette, matching Gravity Forms' own Orbital theme tokens
	 * (gravity-forms-theme-framework.css, .gform-theme--framework). Hardcoded
	 * rather than parsed from that CSS file at runtime: email clients (notably
	 * Outlook desktop) don't reliably support CSS custom properties, so a
	 * literal hex value is required in the template's inline styles regardless,
	 * and parsing a minified vendor asset for a one-time lookup buys nothing.
	 *
	 * WCAG 2.1 AA contrast verified against both 'background' (#f2f3f5) and
	 * white: 'text' #474e5d (darkened slightly from GF's own #585e6a, which
	 * already passed at 5.87:1/6.51:1, for extra margin) reaches 7.52:1/8.35:1;
	 * 'text_heading' reaches 14.34:1/15.92:1; 'primary' as a link/button color
	 * on white reaches 6.51:1; 'danger' as text or white-on-danger reaches
	 * 5.85:1. 'success' / 'success_contrast' only reach 3.37:1 against each
	 * other — below the 4.5:1 normal-text threshold, fine for large/bold text
	 * (≥3:1) or non-text use (borders, icons) only. The bundled Modern
	 * template never uses 'success' for small text as a result.
	 *
	 * @since 0.1.0-alpha.1
	 * @var array
	 */
	const DEFAULT_COLORS = array(
		'primary'            => '#204ce5',
		'primary_contrast'   => '#ffffff',
		'secondary'          => '#ffffff',
		'secondary_contrast' => '#112337',
		'danger'             => '#c02b0a',
		'danger_contrast'    => '#ffffff',
		'success'            => '#399f4b',
		'success_contrast'   => '#ffffff',
		'text'               => '#474e5d',
		'text_heading'       => '#112337',
		'border'             => '#e5e7eb',
		'background'         => '#f2f3f5',
	);

	/**
	 * Add-on instance.
	 *
	 * @since 0.1.0-alpha.1
	 * @var GF_Validation_Alerts
	 */
	private $addon;

	/**
	 * Email_Renderer constructor.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param GF_Validation_Alerts $addon GF_Validation_Alerts instance.
	 */
	public function __construct( $addon ) {
		$this->addon = $addon;
	}

	/**
	 * Returns the default color palette, text color darkened from the GF
	 * token to meet WCAG 2.1 AA contrast (4.5:1) against the background token.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @return array
	 */
	public function default_colors() {
		return self::DEFAULT_COLORS;
	}

	/**
	 * Renders an alert email body.
	 *
	 * $vars must include an 'alert' key (the alert context array) so it can be
	 * passed to the gform_validationalerts_email_rendered_body filter below.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param string $template_name 'single' or 'digest'.
	 * @param array  $vars          Data for the template; must include 'alert'.
	 *
	 * @return string
	 */
	public function render( $template_name, $vars ) {
		$alert = isset( $vars['alert'] ) ? $vars['alert'] : array();
		$path  = $this->resolve_template_path( $template_name, $vars );
		$html  = $this->include_template( $path, $vars );

		/**
		 * Filters the fully rendered alert email HTML, after the template has run.
		 *
		 * Distinct from gform_validationalerts_email_body, which fires later in
		 * Alert_Dispatcher::send_email() and can also change the subject; this filter
		 * is scoped to the renderer's own output before that.
		 *
		 * @since 0.1.0-alpha.1
		 *
		 * @param string $html          The rendered HTML.
		 * @param string $template_name 'single' or 'digest'.
		 * @param array  $vars          The data handed to the template.
		 * @param array  $alert         The alert context: type (single|digest) plus event data.
		 */
		return apply_filters( 'gform_validationalerts_email_rendered_body', $html, $template_name, $vars, $alert );
	}

	/**
	 * Renders the plain-text alternative part for an alert email, used as the
	 * PHPMailer AltBody so the message is genuinely multipart/alternative (see
	 * Alert_Dispatcher::send_email()). Generated directly from $vars rather
	 * than a second per-pack template file — it's unstyled, readable text,
	 * not a design surface.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param string $template_name 'single' or 'digest'.
	 * @param array  $vars          Data for the text body; must include 'alert'.
	 *
	 * @return string
	 */
	public function render_text( $template_name, $vars ) {
		$alert = isset( $vars['alert'] ) ? $vars['alert'] : array();
		$text  = 'digest' === $template_name ? $this->build_digest_text( $vars ) : $this->build_single_text( $vars );

		// $vars['labels'] (and the blog name folded into some of them) are built once and
		// shared with the HTML template, so they come in esc_html__()'d for that context.
		// Decoded here, in the one place both templates' text funnels through, rather than
		// threading a second unescaped copy of every label through both builders.
		$text = wp_specialchars_decode( $text, ENT_QUOTES );

		/**
		 * Filters the plain-text alternative part of the alert email.
		 *
		 * @since 0.1.0-alpha.1
		 *
		 * @param string $text          The plain-text body.
		 * @param string $template_name 'single' or 'digest'.
		 * @param array  $vars          The data used to build the text body.
		 * @param array  $alert         The alert context: type (single|digest) plus event data.
		 */
		return (string) apply_filters( 'gform_validationalerts_email_text_body', $text, $template_name, $vars, $alert );
	}

	/**
	 * Resolves which template file to load, in order: a filter-supplied path
	 * (validated to stay inside wp-content), the active child theme, the
	 * parent theme (if different), then the bundled "Modern" pack.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param string $template_name 'single' or 'digest'.
	 * @param array  $vars          The data that will be handed to the template.
	 *
	 * @return string Absolute path to a template file that exists.
	 */
	private function resolve_template_path( $template_name, $vars ) {
		$relative = self::PACK . '/' . $template_name . '.php';
		$bundled  = plugin_dir_path( __FILE__ ) . 'templates/' . $relative;

		/**
		 * Filters the path to a custom alert email template, bypassing the
		 * theme/bundled resolution below entirely when non-empty.
		 *
		 * Returned paths are validated to resolve inside wp-content before use;
		 * an invalid or outside-wp-content path is ignored and resolution falls
		 * through to the theme/bundled chain instead of being included as-is.
		 *
		 * @since 0.1.0-alpha.1
		 *
		 * @param string $path          Empty by default.
		 * @param string $template_name 'single' or 'digest'.
		 * @param array  $vars          The data that will be handed to the template.
		 */
		$custom = (string) apply_filters( 'gform_validationalerts_email_template_path', '', $template_name, $vars );

		if ( '' !== $custom ) {
			$resolved     = realpath( $custom );
			$content_root = realpath( WP_CONTENT_DIR );

			if ( false !== $resolved && false !== $content_root && 0 === strpos( $resolved, trailingslashit( $content_root ) ) ) {
				return $resolved;
			}

			$this->addon->log_error( __METHOD__ . '(): gform_validationalerts_email_template_path returned a path outside wp-content; ignoring it.' );
		}

		$child = get_stylesheet_directory() . '/gravityformsvalidationalerts/templates/' . $relative;

		if ( file_exists( $child ) ) {
			return $child;
		}

		if ( get_template_directory() !== get_stylesheet_directory() ) {
			$parent = get_template_directory() . '/gravityformsvalidationalerts/templates/' . $relative;

			if ( file_exists( $parent ) ) {
				return $parent;
			}
		}

		return $bundled;
	}

	/**
	 * Includes a template file with only $vars in scope, and returns its output.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param string $template_file Absolute path to the template file.
	 * @param array  $vars          Data for the template.
	 *
	 * @return string
	 */
	private function include_template( $template_file, $vars ) {
		if ( ! file_exists( $template_file ) ) {
			$this->addon->log_error( __METHOD__ . '(): template file not found, returning an empty body.' );

			return '';
		}

		ob_start();

		try {
			include $template_file;
		} catch ( \Throwable $e ) {
			// Discard the half-built email so it can't leak into the visitor's response.
			ob_end_clean();

			throw $e;
		}

		return ob_get_clean();
	}

	/**
	 * Builds the plain-text alternative for a single-failure alert.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param array $vars Data built by Alert_Dispatcher::get_single_email_body().
	 *
	 * @return string
	 */
	private function build_single_text( $vars ) {
		$lines = array( $vars['intro_text'] );
		// Same order as the HTML: the likely cause, then the held-back count.
		$causes = isset( $vars['likely_causes'] ) ? (array) $vars['likely_causes'] : array();
		if ( $causes ) {
			$lines[] = '';
			$lines[] = $vars['labels']['likely_cause'] . ':';
			foreach ( $causes as $cause ) {
				$lines[] = '- ' . $cause;
			}
		}
		if ( ! empty( $vars['labels']['suppressed_notice'] ) ) {
			$lines[] = $vars['labels']['suppressed_notice'];
		}
		$lines[] = '';
		$lines[] = $vars['labels']['time_label'] . ' ' . $vars['meta']['time'];
		if ( ! empty( $vars['meta']['page'] ) ) {
			$lines[] = $vars['labels']['page_label'] . ' ' . $vars['meta']['page'];
		}
		$lines   = array_merge( $lines, $this->source_lines( $vars ) );
		$lines[] = '';

		$lines[] = $vars['labels']['failed_fields_label'];
		foreach ( $vars['failed_fields'] as $field ) {
			// Privacy Mode leaves the message out; then the label stands alone.
			$line = '- ' . $field['label'] . ( isset( $field['message'] ) && '' !== $field['message'] ? ': ' . $field['message'] : '' );
			if ( ! empty( $vars['show_entered'] ) && isset( $field['value'] ) && '' !== $field['value'] ) {
				$line .= ' (' . $vars['labels']['entered'] . ': ' . $this->indent( $field['value'] ) . ')';
			}
			$lines[] = $line;
		}

		if ( ! empty( $vars['submitted_values'] ) ) {
			$lines[] = '';
			$lines[] = $vars['labels']['submitted_values'];
			foreach ( $vars['submitted_values'] as $value ) {
				$lines[] = '- ' . $value['label'] . ': ' . $this->indent( $value['value'] );
			}
		}

		$lines[] = '';
		if ( ! empty( $vars['edit_url'] ) ) {
			$lines[] = $vars['labels']['edit_form'] . ': ' . $vars['edit_url'];
		}
		$lines = array_merge( $lines, $this->footer_lines( $vars ) );

		return rtrim( implode( "\n", $lines ) );
	}

	/**
	 * Builds the plain-text alternative for a digest alert.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param array $vars Data built by Alert_Dispatcher::get_digest_email_body().
	 *
	 * @return string
	 */
	private function build_digest_text( $vars ) {
		$lines  = array( $vars['intro_text'] );
		$causes = array_filter( array_merge( isset( $vars['likely_causes'] ) ? (array) $vars['likely_causes'] : array(), array( $vars['verdict'] ) ) );
		if ( $causes ) {
			$lines[] = '';
			$lines[] = $vars['labels']['likely_cause'] . ':';
			foreach ( $causes as $cause ) {
				$lines[] = '- ' . $cause;
			}
			$lines[] = '';
		}
		if ( ! empty( $vars['labels']['overflow_notice'] ) ) {
			$lines[] = $vars['labels']['overflow_notice'];
		}
		$lines[] = $vars['labels']['period_label'] . ' ' . $vars['period_start'] . ' ' . $vars['labels']['period_to'] . ' ' . $vars['period_end'];
		$lines   = array_merge( $lines, $this->source_lines( $vars ) );
		$lines[] = '';

		$lines[] = $vars['labels']['failed_fields_label'];
		foreach ( $vars['fields'] as $field ) {
			$lines[] = '- ' . $field['label'] . ' (' . $field['count'] . ')' . ( isset( $field['last_message'] ) && '' !== $field['last_message'] ? ': ' . $field['last_message'] : '' );
		}

		$lines[] = '';
		$lines[] = $vars['labels']['edit_form'] . ': ' . $vars['edit_url'];
		$lines   = array_merge( $lines, $this->footer_lines( $vars ) );

		return rtrim( implode( "\n", $lines ) );
	}

	/**
	 * Indents the continuation lines of a multi-line value (a Paragraph field, an address)
	 * so it stays inside its "- Label: value" list item in the plain-text body.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param string $value The value.
	 *
	 * @return string
	 */
	private function indent( $value ) {
		return (string) preg_replace( '/\R/', "\n  ", (string) $value );
	}

	/**
	 * Builds the "where this came from" lines that follow the time or period: the source
	 * page for a form-submit event, "Gravity Forms API" for api-submit, the IP address
	 * when the form includes it, and the Privacy Mode line when it applies. Nothing for an
	 * event with no source page.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param array $vars Data built by Alert_Dispatcher::get_single_email_body()/get_digest_email_body().
	 *
	 * @return string[]
	 */
	private function source_lines( $vars ) {
		$lines = array();

		if ( 'form-submit' === $vars['context'] && ! empty( $vars['source_url'] ) ) {
			$lines[] = $vars['labels']['source_url_label'] . ' ' . $vars['source_url'];
		} elseif ( 'api-submit' === $vars['context'] ) {
			$lines[] = $vars['labels']['source_url_label'] . ' ' . $vars['labels']['submitted_via_api'];
		}

		if ( ! empty( $vars['ip'] ) ) {
			$lines[] = $vars['labels']['ip_label'] . ' ' . $vars['ip'];
		}

		if ( ! empty( $vars['labels']['privacy_notice'] ) ) {
			$lines[] = $vars['labels']['privacy_label'] . ' ' . $vars['labels']['privacy_notice'];
		}

		return $lines;
	}

	/**
	 * Builds the footer lines shared by the single and digest plain-text bodies: why this
	 * address gets alerts, how often, and where to change that. A Send Test has none.
	 *
	 * @since 0.1.0-alpha.1
	 *
	 * @param array $vars Data built by Alert_Dispatcher::get_single_email_body()/get_digest_email_body().
	 *
	 * @return string[]
	 */
	private function footer_lines( $vars ) {
		if ( empty( $vars['settings_url'] ) ) {
			return array();
		}

		return array(
			'',
			wp_strip_all_tags( $vars['labels']['recipient_notice'] ),
			$vars['frequency'],
			$vars['labels']['change_alerts'] . ': ' . $vars['settings_url'],
			$vars['labels']['change_frequency'] . ': ' . $vars['frequency_url'],
		);
	}
}
