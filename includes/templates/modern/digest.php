<?php
/**
 * Modern template: digest validation-failure alert.
 *
 * Only $vars is in scope (see Email_Renderer::include_template()). $vars
 * holds raw values from Alert_Dispatcher::get_digest_email_body() — this
 * file escapes each one at the point it's echoed, except: 'intro_html'
 * (already a safe, pre-built HTML fragment mixing markup with escaped data),
 * 'labels' (static, translator-controlled strings from __()/esc_html__()),
 * and 'colors' (sanitized to valid hex by Alert_Dispatcher::get_email_colors()).
 *
 * @since 0.1.0-alpha.1
 * @package Gravity_Forms\Gravity_Forms_Validation_Alerts
 */

defined( 'ABSPATH' ) || die();

/** @var array $vars Provided by Email_Renderer::include_template(). */
$c = $vars['colors'];
$l = $vars['labels'];
// Gmail and others drop the <html> element's attributes, so the outer table repeats dir.
$dir   = is_rtl() ? 'rtl' : 'ltr';
$align = is_rtl() ? 'right' : 'left';
?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr( $vars['lang'] ); ?>" dir="<?php echo $dir; ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo esc_html( $vars['heading'] ); ?></title>
</head>
<body style="margin:0;padding:0;background-color:<?php echo $c['background']; ?>;font-family:Helvetica,Arial,sans-serif;">
<?php if ( ! empty( $vars['preheader'] ) ) : ?>
<div style="display:none;font-size:1px;line-height:1px;max-height:0;max-width:0;opacity:0;overflow:hidden;mso-hide:all;"><?php echo esc_html( $vars['preheader'] ); ?></div>
<?php endif; ?>
<table role="presentation" dir="<?php echo $dir; ?>" width="100%" cellpadding="0" cellspacing="0" style="background-color:<?php echo $c['background']; ?>;">
<tr>
<td align="center" style="padding:24px 16px;">
<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background-color:<?php echo $c['secondary']; ?>;border-radius:8px;overflow:hidden;">
<tr>
<td style="background-color:<?php echo $c['primary']; ?>;padding:20px 24px;">
<h1 style="margin:0;font-size:20px;line-height:1.3;color:<?php echo $c['primary_contrast']; ?>;font-weight:normal;"><?php echo esc_html( $vars['heading'] ); ?></h1>
</td>
</tr>
<tr>
<td style="padding:24px;">
<?php
// Same order as a single alert: the verdict and likely causes lead, in a box with a
// danger-color border; the overflow count follows in plain text.
$causes     = array_filter( array_map( 'esc_html', array_merge( array( $vars['verdict'] ), isset( $vars['likely_causes'] ) ? (array) $vars['likely_causes'] : array() ) ) );
$box_margin = 8;
?>
<p style="margin:0 0 <?php echo $causes ? 12 : 4; ?>px;font-size:16px;line-height:1.5;color:<?php echo $c['text']; ?>;"><?php echo $vars['intro_html']; ?></p>
<?php if ( $causes ) : ?>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 <?php echo $box_margin; ?>px;border:1px solid <?php echo $c['danger']; ?>;border-radius:4px;">
<tr><td style="padding:12px 14px;">
<h2 style="margin:0 0 6px;font-size:15px;line-height:1.4;font-weight:bold;color:<?php echo $c['danger']; ?>;"><?php echo $l['likely_cause']; ?></h2>
	<?php foreach ( array_values( $causes ) as $i => $cause ) : ?>
<p style="margin:0 0 <?php echo count( $causes ) - 1 === $i ? 0 : 6; ?>px;font-size:15px;line-height:1.5;color:<?php echo $c['text_heading']; ?>;"><strong><?php echo $cause; ?></strong></p>
<?php endforeach; ?>
</td></tr>
</table>
<?php endif; ?>
<?php if ( ! empty( $l['overflow_notice'] ) ) : ?>
<p style="margin:0 0 4px;font-size:15px;line-height:1.5;color:<?php echo $c['text']; ?>;"><?php echo $l['overflow_notice']; ?></p>
<?php endif; ?>
<p style="margin:0 0 20px;font-size:13px;line-height:1.5;color:<?php echo $c['text']; ?>;"><strong><?php echo $l['period_label']; ?></strong> <?php echo esc_html( $vars['period_start'] ); ?> <?php echo $l['period_to']; ?> <?php echo esc_html( $vars['period_end'] ); ?></p>

<h2 style="margin:0 0 8px;font-size:15px;font-weight:bold;line-height:1.4;color:<?php echo $c['text_heading']; ?>;"><?php echo $l['failed_fields_label']; ?></h2>
<table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin:0 0 20px;font-size:14px;">
<tr>
<th scope="col" align="<?php echo $align; ?>" style="padding:10px 12px;background-color:<?php echo $c['background']; ?>;border-bottom:2px solid <?php echo $c['border']; ?>;color:<?php echo $c['text_heading']; ?>;"><?php echo $l['field']; ?></th>
<th scope="col" align="<?php echo $align; ?>" style="padding:10px 12px;background-color:<?php echo $c['background']; ?>;border-bottom:2px solid <?php echo $c['border']; ?>;color:<?php echo $c['text_heading']; ?>;"><?php echo $l['failures']; ?></th>
<th scope="col" align="<?php echo $align; ?>" style="padding:10px 12px;background-color:<?php echo $c['background']; ?>;border-bottom:2px solid <?php echo $c['border']; ?>;color:<?php echo $c['text_heading']; ?>;"><?php echo $l['most_recent_message']; ?></th>
</tr>
<?php foreach ( $vars['fields'] as $field ) : ?>
<tr>
<td valign="top" style="padding:10px 12px;border-bottom:1px solid <?php echo $c['border']; ?>;color:<?php echo $c['text']; ?>;"><?php echo esc_html( $field['label'] ); ?></td>
<td valign="top" style="padding:10px 12px;border-bottom:1px solid <?php echo $c['border']; ?>;color:<?php echo $c['text']; ?>;"><?php echo (int) $field['count']; ?></td>
<td valign="top" style="padding:10px 12px;word-break:break-word;border-bottom:1px solid <?php echo $c['border']; ?>;color:<?php echo $c['text']; ?>;"><?php echo esc_html( $field['last_message'] ); ?></td>
</tr>
<?php endforeach; ?>
</table>

<table role="presentation" cellpadding="0" cellspacing="0">
<tr>
<td style="background-color:<?php echo $c['primary']; ?>;border-radius:4px;">
<a href="<?php echo esc_url( $vars['edit_url'] ); ?>" style="display:inline-block;padding:10px 20px;font-size:14px;font-weight:normal;color:<?php echo $c['primary_contrast']; ?>;text-decoration:none;"><?php echo $l['edit_form']; ?></a>
</td>
</tr>
</table>
<p style="margin:12px 0 0;font-size:14px;line-height:1.5;"><a href="<?php echo esc_url( $vars['preview_url'] ); ?>" style="color:<?php echo $c['primary']; ?>;"><?php echo $l['preview_form']; ?></a></p>
</td>
</tr>
<tr>
<td style="padding:16px 24px;border-top:1px solid <?php echo $c['border']; ?>;">
<?php if ( ! empty( $vars['settings_url'] ) ) : ?>
<p style="margin:0 0 8px;font-size:12px;line-height:1.5;color:<?php echo $c['text']; ?>;"><?php echo esc_html( $vars['frequency'] ); ?> <a href="<?php echo esc_url( $vars['settings_url'] ); ?>" style="color:<?php echo $c['text']; ?>;"><?php echo $l['change_alerts']; ?></a> · <a href="<?php echo esc_url( $vars['frequency_url'] ); ?>" style="color:<?php echo $c['text']; ?>;"><?php echo $l['change_frequency']; ?></a></p>
<?php endif; ?>
<?php if ( 'form-submit' === $vars['context'] && ! empty( $vars['source_url'] ) ) : ?>
<p style="margin:0;font-size:12px;line-height:1.5;color:<?php echo $c['text']; ?>;"><?php echo $l['source_url_label']; ?> <a href="<?php echo esc_url( $vars['source_url'] ); ?>" style="color:<?php echo $c['text']; ?>;"><?php echo esc_html( $vars['source_url'] ); ?></a></p>
<?php elseif ( 'api-submit' === $vars['context'] ) : ?>
<p style="margin:0;font-size:12px;line-height:1.5;color:<?php echo $c['text']; ?>;"><?php echo $l['submitted_via_api']; ?></p>
<?php else : ?>
<p style="margin:0;font-size:12px;line-height:1.5;color:<?php echo $c['text']; ?>;"><a href="<?php echo esc_url( $vars['site_url'] ); ?>" style="color:<?php echo $c['text']; ?>;"><?php echo esc_html( $vars['site_url'] ); ?></a></p>
<?php endif; ?>
<?php if ( ! empty( $vars['ip'] ) ) : ?>
<p style="margin:4px 0 0;font-size:12px;line-height:1.5;color:<?php echo $c['text']; ?>;"><?php echo $l['ip_label']; ?> <?php echo esc_html( $vars['ip'] ); ?></p>
<?php endif; ?>
</td>
</tr>
</table>
</td>
</tr>
</table>
</body>
</html>
