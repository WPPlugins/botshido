<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit;
}


/**
 * Track frontend analytics events.
 */
function ninjaibot_track_event() {
  check_ajax_referer( 'ninjaibot_nonce', 'nonce' );

  if ( ninjaibot_is_rate_limited( 'track_event', 120, MINUTE_IN_SECONDS ) ) {
    wp_send_json_error( __( 'Too many requests.', 'botshido' ), 429 );
    wp_die();
  }

  global $wpdb;
  $table = $wpdb->prefix . 'ninjaibot_analytics_events';

  $allowed_events = array(
    'teaser_impression',
    'teaser_click',
    'chat_open',
    'first_user_message',
    'lead_submit',
  );

  $event_name = isset( $_POST['event_name'] ) ? sanitize_key( wp_unslash( $_POST['event_name'] ) ) : '';
  if ( ! in_array( $event_name, $allowed_events, true ) ) {
    wp_send_json_error( __( 'Invalid event.', 'botshido' ), 400 );
    wp_die();
  }

  $session_id = isset( $_POST['session_id'] ) ? sanitize_text_field( wp_unslash( $_POST['session_id'] ) ) : '';
  $session_id = ninjaibot_anonymize_analytics_session_id( $session_id );
  $chatbot_context = ninjaibot_get_current_chatbot_context();
  ninjaibot_require_available_chatbot( $chatbot_context );
  ninjaibot_maybe_send_login_required_error( $chatbot_context );

  // When the administrator enables consent gating, it applies to every
  // analytics event. A keyed hash is pseudonymization, not anonymization, and
  // this record also contains the visited path and opener metadata.
  if ( ninjaibot_is_gdpr_consent_required( $chatbot_context )
    && ! ninjaibot_has_request_gdpr_consent() ) {
    ninjaibot_send_gdpr_consent_required_error();
  }
  $chatbot_id = $chatbot_context instanceof NinjaiBot_Chatbot_Context ? $chatbot_context->get_chatbot_id() : 0;
  $variant = isset( $_POST['variant'] ) ? sanitize_text_field( wp_unslash( $_POST['variant'] ) ) : '';
  $page_url = isset( $_POST['page_url'] ) ? ninjaibot_minimize_tracking_page_url( wp_unslash( $_POST['page_url'] ) ) : '';
  $opener_slot = isset( $_POST['opener_slot'] ) ? absint( wp_unslash( $_POST['opener_slot'] ) ) : 0;
  $opener_hash = isset( $_POST['opener_hash'] ) ? sanitize_key( wp_unslash( $_POST['opener_hash'] ) ) : '';
  $opener_text = isset( $_POST['opener_text'] ) ? sanitize_text_field( wp_unslash( $_POST['opener_text'] ) ) : '';

  if ( strlen( $variant ) > 80 ) {
    $variant = substr( $variant, 0, 80 );
  }
  if ( strlen( $opener_hash ) > 32 ) {
    $opener_hash = substr( $opener_hash, 0, 32 );
  }
  if ( strlen( $opener_text ) > 255 ) {
    $opener_text = substr( $opener_text, 0, 255 );
  }

  $insert_data = array(
    'chatbot_id'  => $chatbot_id,
    'session_id'  => $session_id,
    'event_name'  => $event_name,
    'variant'     => $variant,
    'page_url'    => $page_url,
    'created_at'  => current_time( 'mysql' ),
    'opener_slot' => $opener_slot,
    'opener_hash' => $opener_hash,
    'opener_text' => $opener_text,
  );
  $insert_format = array( '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s' );

  $inserted = $wpdb->insert( $table, $insert_data, $insert_format );

  if ( false === $inserted ) {
    $legacy_insert_data = array(
      'session_id' => $session_id,
      'event_name' => $event_name,
      'variant'    => $variant,
      'page_url'   => $page_url,
      'created_at' => current_time( 'mysql' ),
    );
    $legacy_insert_format = array( '%s', '%s', '%s', '%s', '%s' );
    $inserted             = $wpdb->insert( $table, $legacy_insert_data, $legacy_insert_format );
  }

  if ( false === $inserted ) {
    wp_send_json_error( __( 'Analytics insert failed.', 'botshido' ), 500 );
    wp_die();
  }

  wp_send_json_success();
  wp_die();
}
