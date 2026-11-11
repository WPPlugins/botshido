<?php
/**
 * Media field: thumbnail + URL input + upload button.
 *
 * Set $ninjaibot_media_field before including this partial:
 *
 *   'id'      string  Input id, also used as the option name.
 *   'value'   string  Current stored value (may be empty).
 *   'default' string  Asset URL used when the value is empty.
 *   'button'  string  Upload button id (wired in assets/js/ninjaibot-admin.js).
 *   'variant' string  'square' (default) or 'portrait' for tall images.
 *   'alt'     string  Accessible name for the thumbnail.
 *
 * The thumbnail is kept in sync client-side through the data-thumb-* attributes,
 * so the markup here only has to render the initial state.
 *
 * @package Botshido
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$field = isset( $ninjaibot_media_field ) && is_array( $ninjaibot_media_field ) ? $ninjaibot_media_field : array();

$field_id      = isset( $field['id'] ) ? (string) $field['id'] : '';
$field_value   = isset( $field['value'] ) ? (string) $field['value'] : '';
$field_default = isset( $field['default'] ) ? (string) $field['default'] : '';
$field_button  = isset( $field['button'] ) ? (string) $field['button'] : '';
$field_variant = isset( $field['variant'] ) && 'portrait' === $field['variant'] ? 'portrait' : 'square';
$field_alt     = isset( $field['alt'] ) ? (string) $field['alt'] : __( 'Image preview', 'botshido' );

if ( '' === $field_id ) {
	return;
}

// Empty means "use the default asset" for every media field except the side
// avatar, which has its own visibility checkbox — so the thumbnail always has
// something to show.
$field_thumb_src = '' !== $field_value ? $field_value : $field_default;
?>
<div class="ninjaibot-media-field">
	<img
		class="ninjaibot-media-thumb is-<?php echo esc_attr( $field_variant ); ?>"
		src="<?php echo esc_url( $field_thumb_src ); ?>"
		alt="<?php echo esc_attr( $field_alt ); ?>"
		data-thumb-for="<?php echo esc_attr( $field_id ); ?>"
		data-thumb-default="<?php echo esc_url( $field_default ); ?>" />
	<div class="ninjaibot-media-field-controls">
		<input type="text" name="<?php echo esc_attr( $field_id ); ?>" id="<?php echo esc_attr( $field_id ); ?>" value="<?php echo esc_attr( $field_value ); ?>" size="50" />
		<?php if ( '' !== $field_button ) : ?>
			<input type="button" id="<?php echo esc_attr( $field_button ); ?>" class="button" value="<?php esc_attr_e( 'Upload Image', 'botshido' ); ?>" />
		<?php endif; ?>
	</div>
</div>
<?php
unset( $ninjaibot_media_field );
