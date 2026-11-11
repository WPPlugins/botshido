<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit;
}


/**
 * Store a passive text snapshot, never executable forms or shortcode source.
 * The HTML is rendered by the server, not supplied by the visitor.
 */
function ninjaibot_block_history_text( $html ) {
  $text = preg_replace( '#<(script|style|textarea)\b[^>]*>.*?</\1\s*>#is', '', (string) $html );
  $text = preg_replace_callback(
    '#<(a|img|iframe|video|audio|source)\b[^>]*>#i',
    function ( $match ) {
      $tag = strtolower( $match[1] );
      $attribute = 'a' === $tag ? 'href' : 'src';
      $url = '';
      if ( preg_match( '/\s' . $attribute . '\s*=\s*(?:"([^"]*)"|\x27([^\x27]*)\x27|([^\s>]+))/i', $match[0], $value ) ) {
        $raw = ! empty( $value[1] ) ? $value[1] : ( ! empty( $value[2] ) ? $value[2] : ( isset( $value[3] ) ? $value[3] : '' ) );
        $url = esc_url_raw( html_entity_decode( $raw, ENT_QUOTES, 'UTF-8' ), array( 'http', 'https', 'mailto', 'tel' ) );
      }
      $alt = '';
      if ( 'img' === $tag && preg_match( '/\salt\s*=\s*(?:"([^"]*)"|\x27([^\x27]*)\x27)/i', $match[0], $value ) ) {
        $alt = ! empty( $value[1] ) ? $value[1] : ( isset( $value[2] ) ? $value[2] : '' );
      }
      return ' ' . $alt . ( '' !== $url ? ' (' . $url . ') ' : ' ' );
    },
    $text
  );
  $text = preg_replace( '#</?(?:p|div|br|li|h[1-6]|tr|td|th|label|button|option)\b[^>]*>#i', ' ', $text );
  $text = html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' );
  $text = trim( preg_replace( '/\s+/u', ' ', $text ) );
  return '' !== $text ? ninjaibot_truncate_message( $text, 8000 ) : '';
}

function ninjaibot_get_block_html() {
  check_ajax_referer( 'ninjaibot_nonce', 'nonce' );

  if ( ninjaibot_is_rate_limited( 'chat_response', 40, MINUTE_IN_SECONDS ) ) {
    wp_send_json_error( __( 'Too many requests. Please wait a minute and try again.', 'botshido' ), 429 );
    wp_die();
  }

  if ( ! isset( $_POST['block_id'] ) ) {
    wp_send_json_error( __( 'No block ID provided.', 'botshido' ) );
    wp_die();
  }
  $block_id = sanitize_key( wp_unslash( $_POST['block_id'] ) );

  $chatbot_context = ninjaibot_get_current_chatbot_context();
  ninjaibot_require_available_chatbot( $chatbot_context );
  $log_chatbot_id = $chatbot_context instanceof NinjaiBot_Chatbot_Context ? $chatbot_context->get_chatbot_id() : 0;
  $conversation = array();
  ninjaibot_maybe_send_login_required_error( $chatbot_context );
  if ( ninjaibot_is_gdpr_consent_required( $chatbot_context ) && ! ninjaibot_has_request_gdpr_consent() ) {
    ninjaibot_send_gdpr_consent_required_error();
  }

  // Optional: log the quick question text as a user message in the conversation.
  $session_id          = isset( $_POST['session_id'] ) ? sanitize_text_field( wp_unslash( $_POST['session_id'] ) ) : '';
  $session_id          = preg_replace( '/[^a-zA-Z0-9_-]/', '', $session_id );
  if ( strlen( $session_id ) > 64 ) {
    $session_id = substr( $session_id, 0, 64 );
  }
  $quick_question_text = isset( $_POST['quick_question_text'] ) ? ninjaibot_truncate_message( sanitize_text_field( wp_unslash( $_POST['quick_question_text'] ) ), 2000 ) : '';
  if ( '' !== $session_id && function_exists( 'ninjaibot_get_conversation' ) ) {
    $conversation = ninjaibot_get_conversation( $session_id, $log_chatbot_id );
    // A handoff placeholder is an existing session even before its first message.
    $conversation_exists = ninjaibot_conversation_exists( $session_id, $log_chatbot_id );
    if (
      $conversation_exists
      && (
        ! function_exists( 'ninjaibot_has_valid_session_auth_cookie' )
        || ! ninjaibot_has_valid_session_auth_cookie( $session_id, $log_chatbot_id )
      )
    ) {
      wp_send_json_error( array( 'message' => __( 'Conversation access denied for this browser session.', 'botshido' ) ), 403 );
      wp_die();
    }
  }

  $blocks = ninjaibot_get_runtime_content_blocks( $chatbot_context );

  $found_block = null;
  foreach ( $blocks as $block ) {
    if ( isset( $block['block_id'] ) && $block['block_id'] === $block_id ) {
      $found_block = $block;
      break;
    }
  }

  if ( ! $found_block ) {
    wp_send_json_error( __( 'Block not found.', 'botshido' ) );
    wp_die();
  }

  if ( isset( $found_block['enabled'] ) && 1 !== absint( $found_block['enabled'] ) ) {
    wp_send_json_error( __( 'Block is disabled.', 'botshido' ) );
    wp_die();
  }

  if ( '' !== $session_id && '' !== $quick_question_text && function_exists( 'ninjaibot_save_conversation' ) ) {
    $conversation        = array_slice( is_array( $conversation ) ? $conversation : array(), -29 );
    $conversation[]      = array( 'role' => 'user', 'content' => $quick_question_text );
    ninjaibot_save_conversation( $session_id, $conversation, $log_chatbot_id );
    if ( function_exists( 'ninjaibot_set_session_auth_cookie' ) ) {
      ninjaibot_set_session_auth_cookie( $session_id, $log_chatbot_id );
    }
  }

  // Free build: a Quick Question linked to a Pro shortcode block gets a chat
  // turn instead of an empty reply.
  if ( isset( $found_block['content_type'] ) && 'shortcode' === $found_block['content_type'] && ! ninjaibot_block_type_available( 'shortcode' ) ) {
    wp_send_json_success( array(
      'flow_reply'        => __( 'This option is not available right now. Feel free to type your question.', 'botshido' ),
      'flow_step_options' => array(),
      'flow_block_id'     => '',
      'display_once'      => 0,
    ) );
    wp_die();
  }

  // A Quick Question can target a Guided Flow directly. Start that flow here
  // and return its first chat turn without invoking the LLM.
  if ( isset( $found_block['content_type'] ) && 'flow' === $found_block['content_type'] ) {
    // Free build: the flow engine is absent. Answer with a chat turn instead of
    // an error, so the visitor is not left without a reply.
    if ( ! function_exists( 'ninjaibot_start_flow' ) ) {
      wp_send_json_success( array(
        'flow_reply'        => __( 'This option is not available right now. Feel free to type your question.', 'botshido' ),
        'flow_step_options' => array(),
        'flow_block_id'     => '',
        'display_once'      => 0,
      ) );
      wp_die();
    }
    if ( '' === $session_id ) {
      wp_send_json_error( __( 'A valid session is required to start this guided flow.', 'botshido' ), 400 );
      wp_die();
    }

    $flow_steps = isset( $found_block['flow_steps'] ) ? array_values( (array) $found_block['flow_steps'] ) : array();
    $reply      = '';
    $options    = array();

    if ( ! empty( $found_block['flow_intro_message'] ) ) {
      $reply = function_exists( 'ninjaibot_i18n_get_block_field' )
        ? ninjaibot_i18n_get_block_field( $found_block, 'flow_intro_message' )
        : (string) $found_block['flow_intro_message'];
      $options = array( __( 'Yes, go ahead', 'botshido' ), __( 'No, thanks', 'botshido' ) );
    } elseif ( ! empty( $flow_steps[0]['question'] ) ) {
      $reply = (string) $flow_steps[0]['question'];
      if ( function_exists( 'ninjaibot_i18n_translate_flow_step_question' ) ) {
        $reply = ninjaibot_i18n_translate_flow_step_question( $found_block, $flow_steps[0], 0 );
      }
      if ( isset( $flow_steps[0]['input_type'] ) && 'buttons' === $flow_steps[0]['input_type'] ) {
        $options = isset( $flow_steps[0]['options'] ) ? (array) $flow_steps[0]['options'] : array();
        if ( ! empty( $options ) && function_exists( 'ninjaibot_i18n_translate_flow_step_options' ) ) {
          $options = ninjaibot_i18n_translate_flow_step_options( $found_block, $flow_steps[0], 0 );
        }
      }
    }

    if ( '' === $reply ) {
      wp_send_json_error( __( 'This guided flow has no usable first step.', 'botshido' ), 400 );
      wp_die();
    }

    ninjaibot_start_flow( $session_id, $log_chatbot_id, $found_block );
    $conversation   = isset( $conversation ) && is_array( $conversation ) ? $conversation : array();
    $conversation[] = array( 'role' => 'assistant', 'content' => $reply );
    ninjaibot_save_conversation( $session_id, $conversation, $log_chatbot_id );
    ninjaibot_set_session_auth_cookie( $session_id, $log_chatbot_id );

    wp_send_json_success(
      array(
        'html'              => '',
        'flow_reply'        => $reply,
        'flow_step_options' => $options,
        'flow_block_id'     => $block_id,
        'display_once'      => isset( $found_block['display_once'] ) ? (int) $found_block['display_once'] : 0,
        'display_delay_ms'  => 0,
      )
    );
  }

  $content_value = function_exists( 'ninjaibot_i18n_get_block_field' )
    ? ninjaibot_i18n_get_block_field( $found_block, 'content_value' )
    : ( isset( $found_block['content_value'] ) ? $found_block['content_value'] : '' );

  $html = ninjaibot_render_public_block_content( $found_block, $content_value );

  $history_text = ninjaibot_block_history_text( $html );
  if ( '' !== $session_id && '' !== $history_text ) {
    $conversation = array_slice( is_array( $conversation ) ? $conversation : array(), -29 );
    $conversation[] = array( 'role' => 'assistant', 'content' => $history_text );
    ninjaibot_save_conversation( $session_id, $conversation, $log_chatbot_id );
    ninjaibot_set_session_auth_cookie( $session_id, $log_chatbot_id );
  }

  wp_send_json_success(
    array(
      'html'             => $html,
      'history_text'     => $history_text,
      'display_once'     => isset( $found_block['display_once'] ) ? (int) $found_block['display_once'] : 0,
      'display_delay_ms' => isset( $found_block['display_delay_ms'] ) ? (int) $found_block['display_delay_ms'] : 0,
    )
  );
}
