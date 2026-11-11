<?php
/**
 * Helpers that print admin inline JS/CSS through the WordPress enqueue API
 * (wp_add_inline_script / wp_add_inline_style) instead of raw <script>/<style> tags.
 *
 * Usage in a template:
 *   botshido_inline_open();   // start buffering the code (PHP echoes still work)
 *   ... JS or CSS ...
 *   botshido_inline_js_close( 'botshido-handle' );  // or botshido_inline_css_close()
 *
 * @package Botshido
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Starts capturing inline code.
 */
function botshido_inline_open() {
	ob_start();
}

/**
 * Stops capturing and attaches the captured JS to a footer script handle.
 *
 * @param string $handle Unique handle for this block.
 */
function botshido_inline_js_close( $handle ) {
	$js = trim( (string) ob_get_clean() );
	if ( '' === $js ) {
		return;
	}
	wp_register_script( $handle, false, array( 'jquery' ), defined( 'NINJAIBOT_VERSION' ) ? NINJAIBOT_VERSION : false, true );
	wp_enqueue_script( $handle );
	wp_add_inline_script( $handle, $js );
}

/**
 * Stops capturing and attaches the captured CSS to a style handle.
 *
 * @param string $handle Unique handle for this block.
 */
function botshido_inline_css_close( $handle ) {
	$css = trim( (string) ob_get_clean() );
	if ( '' === $css ) {
		return;
	}
	wp_register_style( $handle, false, array(), defined( 'NINJAIBOT_VERSION' ) ? NINJAIBOT_VERSION : false );
	wp_enqueue_style( $handle );
	wp_add_inline_style( $handle, $css );
}
