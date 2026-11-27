<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit;
}


function ninjaibot_normalize_conversation_messages( $conversation, $max_chars = 500, $include_operator = false ) {
  $max_chars = absint( $max_chars );
  if ( $max_chars < 50 ) {
    $max_chars = 50;
  }
  if ( $max_chars > 2000 ) {
    $max_chars = 2000;
  }

  // Operator turns exist only in the server-stored history (written by the
  // handoff endpoints); they are accepted here only when the caller is
  // normalizing stored data, never for client-supplied conversations.
  $allowed_roles      = $include_operator ? array( 'user', 'assistant', 'operator' ) : array( 'user', 'assistant' );
  $clean_conversation = array();

  foreach ( (array) $conversation as $entry ) {
    if ( ! is_array( $entry ) ) {
      continue;
    }

    $role = isset( $entry['role'] ) ? sanitize_key( (string) $entry['role'] ) : '';
    if ( ! in_array( $role, $allowed_roles, true ) ) {
      continue;
    }

    // include_operator is reserved for trusted server-side history.
    // Preserve saved text: applying the input limit again damages AI replies.
    $content = isset( $entry['content'] ) && is_scalar( $entry['content'] ) ? (string) $entry['content'] : '';
    if ( ! $include_operator ) {
      $content = ninjaibot_truncate_message( sanitize_textarea_field( $content ), $max_chars );
    }
    if ( '' === $content ) {
      continue;
    }

    $clean_entry = array(
      'role'    => $role,
      'content' => $content,
    );
    if ( $include_operator ) {
      if ( isset( $entry['operator_name'] ) ) {
        $clean_entry['operator_name'] = sanitize_text_field( (string) $entry['operator_name'] );
      }
      if ( isset( $entry['sent_at'] ) ) {
        $clean_entry['sent_at'] = sanitize_text_field( (string) $entry['sent_at'] );
      }
    }
    $clean_conversation[] = $clean_entry;
  }

  if ( count( $clean_conversation ) > 30 ) {
    $clean_conversation = array_slice( $clean_conversation, -30 );
  }

  return $clean_conversation;
}

function ninjaibot_merge_conversation_history( $stored_conversation, $incoming_conversation, $max_chars = 500 ) {
  // Operator turns are kept from the stored history: the DB row is their only
  // source and they must survive AI turns that happen after a handoff.
  $stored_conversation   = array_values( ninjaibot_normalize_conversation_messages( $stored_conversation, $max_chars, true ) );
  $incoming_conversation = array_values( ninjaibot_normalize_conversation_messages( $incoming_conversation, $max_chars ) );

  if ( empty( $incoming_conversation ) ) {
    return $stored_conversation;
  }

  // The browser is not an authoritative source for prior assistant messages.
  // Accept only the newest user turn and append it to server-side history.
  // This prevents role spoofing and replacement of a stored conversation with
  // an unrelated client-supplied transcript.
  $latest = end( $incoming_conversation );
  if ( ! is_array( $latest ) || 'user' !== $latest['role'] ) {
    return $stored_conversation;
  }

  // Compare role+content only: stored entries may carry extra metadata
  // (e.g. sent_at on messages written during a handoff).
  $stored_latest = end( $stored_conversation );
  if (
    is_array( $stored_latest )
    && isset( $stored_latest['role'], $stored_latest['content'] )
    && $stored_latest['role'] === $latest['role']
    && $stored_latest['content'] === $latest['content']
  ) {
    return $stored_conversation;
  }

  $stored_conversation[] = $latest;

  return array_slice( $stored_conversation, -30 );
}

/**
 * Resolve the opening message the browser claims to have displayed.
 *
 * The opener is rendered client-side (the variant is picked in the browser), so
 * it never reaches the server through a trusted path. It is still the bot's
 * first turn and must be part of the stored transcript and of the LLM payload.
 * The claimed text is therefore accepted only when it matches one of the
 * openers configured for this chatbot — the client cannot inject arbitrary
 * assistant content.
 *
 * @param array                          $incoming_conversation Client-supplied conversation.
 * @param NinjaiBot_Chatbot_Context|null $chatbot_context       Chatbot context.
 * @param int                            $max_chars             Per-message length cap.
 * @return string Validated opener, or '' when there is no match.
 */
function ninjaibot_get_validated_opening_message( $incoming_conversation, $chatbot_context, $max_chars = 500 ) {
  $first = null;
  foreach ( (array) $incoming_conversation as $entry ) {
    if ( is_array( $entry ) && isset( $entry['role'] ) ) {
      $first = $entry;
      break;
    }
  }

  // The opener can only be the very first turn of the conversation.
  if ( ! is_array( $first ) || 'assistant' !== $first['role'] ) {
    return '';
  }

  $claimed = isset( $first['content'] ) ? (string) $first['content'] : '';
  if ( '' === $claimed ) {
    return '';
  }

  $configured = function_exists( 'ninjaibot_get_runtime_opening_messages' )
    ? ninjaibot_get_runtime_opening_messages( $chatbot_context )
    : array();

  foreach ( $configured as $message ) {
    // Normalize exactly like the incoming turn so the comparison is not broken
    // by sanitization or by the per-message length cap.
    $candidate = sanitize_textarea_field( (string) $message );
    $candidate = ninjaibot_truncate_message( $candidate, $max_chars );
    if ( '' !== $candidate && $candidate === $claimed ) {
      // The match authenticates the opener; store its full configured text.
      return sanitize_textarea_field( (string) $message );
    }
  }

  return '';
}

/**
 * Hand the browser a fresh chat nonce.
 *
 * Page caches (LiteSpeed, WP Rocket, Varnish, CDNs) serve logged-out visitors
 * HTML that can be days old, while a WordPress nonce lives at most 24 hours:
 * the nonce printed in a cached page then fails check_ajax_referer() with
 * "-1" / 403 and the chat breaks for every anonymous visitor. The widget calls
 * this endpoint after such a failure and retries once with the new value.
 *
 * Deliberate exception to the "every AJAX handler verifies a nonce" rule: this
 * is where the nonce comes from. It reads no input and changes no state; a
 * nonce is not a secret for logged-out visitors (it is printed in public
 * pages) and, for logged-in users, it is bound to their auth cookie anyway.
 *
 * @return void
 */
function ninjaibot_refresh_nonce() {
  if ( ninjaibot_is_rate_limited( 'nonce_refresh', 30, MINUTE_IN_SECONDS ) ) {
    wp_send_json_error( __( 'Too many requests. Please wait a minute and try again.', 'botshido' ), 429 );
    wp_die();
  }

  // The response must never be cached, or it would recreate the problem.
  nocache_headers();
  // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's own hook, not one of ours.
  do_action( 'litespeed_control_set_nocache', 'botshido nonce refresh' );

  wp_send_json_success( array( 'nonce' => wp_create_nonce( 'ninjaibot_nonce' ) ) );
  wp_die();
}

function ninjaibot_get_conversation_history() {
  check_ajax_referer( 'ninjaibot_nonce', 'nonce' );

  if ( ninjaibot_is_rate_limited( 'conversation_history', 60, MINUTE_IN_SECONDS ) ) {
    wp_send_json_error( __( 'Too many requests. Please wait a minute and try again.', 'botshido' ), 429 );
    wp_die();
  }

  $session_id = isset( $_POST['session_id'] ) ? sanitize_text_field( wp_unslash( $_POST['session_id'] ) ) : '';
  $session_id = preg_replace( '/[^a-zA-Z0-9_-]/', '', $session_id );
  if ( strlen( $session_id ) > 64 ) {
    $session_id = substr( $session_id, 0, 64 );
  }

  if ( '' === $session_id ) {
    wp_send_json_success( array( 'conversation' => array() ) );
    wp_die();
  }

  $chatbot_context = ninjaibot_get_current_chatbot_context();
  ninjaibot_require_available_chatbot( $chatbot_context );
  ninjaibot_maybe_send_login_required_error( $chatbot_context );
  if ( ninjaibot_is_gdpr_consent_required( $chatbot_context ) && ! ninjaibot_has_request_gdpr_consent() ) {
    ninjaibot_send_gdpr_consent_required_error();
  }

  $max_chars = absint( ninjaibot_get_runtime_config_value( $chatbot_context, 'max_message_length', 'custom_ai_chatbot_max_chars', 500 ) );
  if ( $max_chars < 50 ) {
    $max_chars = 50;
  }
  if ( $max_chars > 2000 ) {
    $max_chars = 2000;
  }

  $stored_conversation = function_exists( 'ninjaibot_get_conversation' )
    ? ninjaibot_get_conversation( $session_id, $chatbot_context instanceof NinjaiBot_Chatbot_Context ? $chatbot_context->get_chatbot_id() : 0 )
    : array();
  $chatbot_id = $chatbot_context instanceof NinjaiBot_Chatbot_Context ? $chatbot_context->get_chatbot_id() : 0;

  $conversation_exists = function_exists( 'ninjaibot_conversation_exists' )
    ? ninjaibot_conversation_exists( $session_id, $chatbot_id )
    : ! empty( $stored_conversation );

  if ( $conversation_exists && ! ninjaibot_has_valid_session_auth_cookie( $session_id, $chatbot_id ) ) {
    wp_send_json_error( array( 'message' => __( 'Conversation access denied for this browser session.', 'botshido' ) ), 403 );
    wp_die();
  }

  $history_handoff_status = function_exists( 'ninjaibot_get_handoff_status' ) ? ninjaibot_get_handoff_status( $session_id, $chatbot_id ) : null;
  if ( function_exists( 'ninjaibot_maybe_expire_stale_handoff' ) ) {
    $history_handoff_status = ninjaibot_maybe_expire_stale_handoff( $session_id, $chatbot_id, $history_handoff_status );
  }

  wp_send_json_success(
    array(
      'conversation'   => ninjaibot_normalize_conversation_messages( $stored_conversation, $max_chars, true ),
      'handoff_status' => $history_handoff_status,
    )
  );
  wp_die();
}

function ninjaibot_get_response() {
  // Shared deadline for embeddings, provider calls and any fallback.
  NinjaiBot_LLM_Service::start_request_budget();
  // Extend execution time to cover external LLM API calls (default 30 s is too short).
  if ( function_exists( 'wp_set_time_limit' ) ) {
    wp_set_time_limit( 150 );
  } elseif ( function_exists( 'set_time_limit' ) ) {
    // phpcs:ignore WordPress.PHP.NoSilencedErrors
    @set_time_limit( 150 );
  }

  check_ajax_referer( 'ninjaibot_nonce', 'nonce' );

  if ( ninjaibot_chat_rate_limit_exceeded() ) {
    wp_send_json_error( __( 'You have sent many messages in a short time. Please wait a little and try again.', 'botshido' ), 429 );
    wp_die();
  }

  $conversation_raw = isset( $_POST['conversation'] ) ? wp_unslash( $_POST['conversation'] ) : array();
  $conversation = is_array( $conversation_raw ) ? $conversation_raw : array();
  $session_id = isset( $_POST['session_id'] ) ? sanitize_text_field( wp_unslash( $_POST['session_id'] ) ) : '';
  $session_id = preg_replace( '/[^a-zA-Z0-9_-]/', '', $session_id );
  if ( strlen( $session_id ) > 64 ) {
    $session_id = substr( $session_id, 0, 64 );
  }

  if ( empty( $session_id ) ) {
    wp_send_json_error( __( 'Missing Session ID.', 'botshido' ) );
    wp_die();
  }

  $chatbot_context = ninjaibot_get_current_chatbot_context();
  ninjaibot_require_available_chatbot( $chatbot_context );
  ninjaibot_maybe_send_login_required_error( $chatbot_context );
  if ( ninjaibot_is_gdpr_consent_required( $chatbot_context ) && ! ninjaibot_has_request_gdpr_consent() ) {
    ninjaibot_send_gdpr_consent_required_error();
  }

  $max_chars = absint( ninjaibot_get_runtime_config_value( $chatbot_context, 'max_message_length', 'custom_ai_chatbot_max_chars', 500 ) );
  if ( $max_chars < 50 ) {
    $max_chars = 50;
  }
  if ( $max_chars > 2000 ) {
    $max_chars = 2000;
  }

  $conversation = ninjaibot_normalize_conversation_messages( $conversation, $max_chars );
  $latest_incoming = end( $conversation );
  if ( ! is_array( $latest_incoming ) || 'user' !== $latest_incoming['role'] ) {
    wp_send_json_error( __( 'A valid user message is required.', 'botshido' ), 400 );
    wp_die();
  }

  $stored_conversation = array();
  if ( function_exists( 'ninjaibot_get_conversation' ) ) {
    $stored_conversation = ninjaibot_get_conversation(
      $session_id,
      $chatbot_context instanceof NinjaiBot_Chatbot_Context ? $chatbot_context->get_chatbot_id() : 0
    );
  }
  $chatbot_id = $chatbot_context instanceof NinjaiBot_Chatbot_Context ? $chatbot_context->get_chatbot_id() : 0;

  $conversation_exists = function_exists( 'ninjaibot_conversation_exists' )
    ? ninjaibot_conversation_exists( $session_id, $chatbot_id )
    : ! empty( $stored_conversation );

  if ( $conversation_exists && ! ninjaibot_has_valid_session_auth_cookie( $session_id, $chatbot_id ) ) {
    wp_send_json_error( array( 'message' => __( 'Conversation access denied for this browser session.', 'botshido' ) ), 403 );
    wp_die();
  }

  // One AI request at a time per session (released automatically on exit).
  if ( ! ninjaibot_acquire_chat_session_lock( $session_id, $chatbot_id ) ) {
    wp_send_json_error( __( 'Please wait for the previous answer before sending a new message.', 'botshido' ), 429 );
    wp_die();
  }

  // --- OPENING MESSAGE: on the first exchange of a session the bot has already
  // spoken in the browser. Seed that turn server-side (validated against the
  // configured openers) so it is stored with the conversation and given to the
  // LLM as context — the merge below only accepts user turns from the client.
  if ( empty( $stored_conversation ) ) {
    $stored_conversation = array();
    $opening_message     = ninjaibot_get_validated_opening_message( $conversation, $chatbot_context, $max_chars );
    if ( '' !== $opening_message ) {
      $stored_conversation[] = array(
        'role'    => 'assistant',
        'content' => $opening_message,
      );
    }
  }

  // --- HUMAN HANDOFF: while a handoff is pending/active the AI must stay out
  // of the conversation. Store the message for the operator instead. This also
  // covers clients that lost their local handoff state (e.g. after navigating
  // to another page): the response carries handoff_active so they can resync.
  $handoff_status = function_exists( 'ninjaibot_get_handoff_status' ) ? ninjaibot_get_handoff_status( $session_id, $chatbot_id ) : null;
  if ( function_exists( 'ninjaibot_maybe_expire_stale_handoff' ) ) {
    $handoff_status = ninjaibot_maybe_expire_stale_handoff( $session_id, $chatbot_id, $handoff_status );
  }
  if ( in_array( $handoff_status, array( 'pending', 'active' ), true ) ) {
    $handoff_conversation = function_exists( 'ninjaibot_bound_handoff_conversation' )
      ? ninjaibot_bound_handoff_conversation( $stored_conversation, 199 )
      : $stored_conversation;
    $handoff_conversation[] = array(
      'role'    => 'user',
      'content' => $latest_incoming['content'],
      'sent_at' => current_time( 'mysql' ),
    );
    ninjaibot_save_conversation( $session_id, $handoff_conversation, $chatbot_id );
    ninjaibot_set_session_auth_cookie( $session_id, $chatbot_id );
    wp_send_json_success( array(
      'reply'          => '',
      'handoff_active' => true,
      'handoff_status' => $handoff_status,
    ) );
    wp_die();
  }

  $stored_conversation = ninjaibot_normalize_conversation_messages( $stored_conversation, $max_chars, true );
  $conversation        = ninjaibot_merge_conversation_history( $stored_conversation, $conversation, $max_chars );

  // --- GUIDED FLOW (Pro): an active flow answers the step itself and ends the
  // request; it returns only when no usable flow is pending. The flow engine
  // file is absent from the Free build.
  if ( function_exists( 'ninjaibot_process_active_flow' ) ) {
    ninjaibot_process_active_flow( $session_id, $chatbot_id, $conversation, $chatbot_context );
  }

  // Resolve block list once and pass it along with the client-supplied list of
  // already-triggered IDs so display_once blocks are not repeated in a session.
  // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
  $triggered_ids_raw = isset( $_POST['triggered_block_ids'] ) ? wp_unslash( $_POST['triggered_block_ids'] ) : array();
  $triggered_ids     = is_array( $triggered_ids_raw ) ? $triggered_ids_raw : array();
  $blocks            = ninjaibot_get_runtime_content_blocks( $chatbot_context );

  // A guided flow started by keyword/regex/message count replaces the AI
  // answer anyway: start it before calling the provider instead of paying for
  // a reply that would be discarded. Intent triggers need the AI, so this only
  // applies when no intent-triggered block ranks at or above the flow.
  $pre_llm_flow = function_exists( 'ninjaibot_find_pre_llm_flow_block' ) ? ninjaibot_find_pre_llm_flow_block( $conversation, $blocks, $triggered_ids ) : null;
  if ( null !== $pre_llm_flow ) {
    ninjaibot_send_flow_start_response( $pre_llm_flow['block'], $pre_llm_flow['triggered'], $conversation, $session_id, $chatbot_id );
  }

  $llm_config  = ninjaibot_resolve_llm_runtime_config( $chatbot_context );
  $provider    = $llm_config['provider'];
  $model       = $llm_config['model'];
  $api_key     = $llm_config['api_key'];
  $temperature = $llm_config['temperature'];

  // KB retrieval may call the paid embeddings API: stop before it when the
  // daily breaker is already tripped (send_chat() would reject anyway).
  if ( NinjaiBot_LLM_Service::daily_budget_is_exhausted() ) {
    ninjaibot_send_budget_exhausted_error();
  }

  $last_user_query   = ninjaibot_get_last_user_message_from_conversation( $conversation );
  $retrieved_context = ninjaibot_get_kb_context_for_query( $last_user_query, 6, $chatbot_context instanceof NinjaiBot_Chatbot_Context ? $chatbot_context->get_chatbot_id() : 0 );

  $wc_context = function_exists( 'ninjaibot_get_woocommerce_conversation_context' ) ? ninjaibot_get_woocommerce_conversation_context( $conversation ) : '';
  if ( '' !== $wc_context ) {
    $retrieved_context = ( '' !== $retrieved_context ? $retrieved_context . "\n" : '' ) . $wc_context;
  }

  /* TODO: The Events Calendar and Easy Digital Downloads are deferred to the project roadmap.
  $tec_context = function_exists( 'ninjaibot_get_events_calendar_context' ) ? ninjaibot_get_events_calendar_context( $last_user_query ) : '';
  if ( '' !== $tec_context ) {
    $retrieved_context = ( '' !== $retrieved_context ? $retrieved_context . "\n" : '' ) . $tec_context;
  }

  $edd_context = function_exists( 'ninjaibot_get_edd_context' ) ? ninjaibot_get_edd_context( $last_user_query ) : '';
  if ( '' !== $edd_context ) {
    $retrieved_context = ( '' !== $retrieved_context ? $retrieved_context . "\n" : '' ) . $edd_context;
  }

  */

  // Read any custom intents configured on this chatbot (extends the default set).
  $configured_intents      = array();
  $configured_intent_hints = array();
  if ( $chatbot_context instanceof NinjaiBot_Chatbot_Context ) {
    $chatbot_config = $chatbot_context->get_configuration();
    if ( isset( $chatbot_config['intents'] ) && is_array( $chatbot_config['intents'] ) ) {
      $configured_intents = $chatbot_config['intents'];
    }
    if ( isset( $chatbot_config['intent_hints'] ) && is_array( $chatbot_config['intent_hints'] ) ) {
      $configured_intent_hints = $chatbot_config['intent_hints'];
    }
  }

  // Providers only accept user/assistant roles: map operator turns (kept in the
  // stored history after a handoff) to assistant turns for the LLM payload.
  $llm_conversation = array();
  foreach ( $conversation as $llm_entry ) {
    $llm_conversation[] = array(
      'role'    => ( isset( $llm_entry['role'] ) && 'operator' === $llm_entry['role'] ) ? 'assistant' : $llm_entry['role'],
      'content' => isset( $llm_entry['content'] ) ? $llm_entry['content'] : '',
    );
  }

  $payload = NinjaiBot_LLM_Request_Builder::build_payload(
    array(
      'provider'                        => $provider,
      'model'                           => $model,
      'temperature'                     => $temperature,
      'conversation'                    => $llm_conversation,
      'intents'                         => $configured_intents,
      'intent_hints'                    => $configured_intent_hints,
      'base_prompt'                     => ninjaibot_get_runtime_prompt_value( $chatbot_context, 'base_prompt', 'custom_ai_chatbot_base_prompt', '' ),
      'retrieved_context'               => $retrieved_context,
      'tone_funny_serious'              => intval( ninjaibot_get_runtime_config_value( $chatbot_context, 'tone_funny_serious', 'custom_ai_chatbot_tone_funny_serious', 0 ) ),
      'tone_formal_casual'              => intval( ninjaibot_get_runtime_config_value( $chatbot_context, 'tone_formal_casual', 'custom_ai_chatbot_tone_formal_casual', 0 ) ),
      'tone_respectful_irreverent'      => intval( ninjaibot_get_runtime_config_value( $chatbot_context, 'tone_respectful_irreverent', 'custom_ai_chatbot_tone_respectful_irreverent', 0 ) ),
      'tone_enthusiastic_matteroffact'  => intval( ninjaibot_get_runtime_config_value( $chatbot_context, 'tone_enthusiastic_matteroffact', 'custom_ai_chatbot_tone_enthusiastic_matteroffact', 0 ) ),
    )
  );

  $llm_service = new NinjaiBot_LLM_Service();
  $llm_response = $llm_service->send_chat(
    $payload,
    array(
      'api_key' => $api_key,
    )
  );

  if ( is_wp_error( $llm_response ) ) {
    if ( 'ninjaibot_llm_budget_exceeded' === $llm_response->get_error_code() ) {
      ninjaibot_send_budget_exhausted_error();
    }
    ninjaibot_debug_log( 'LLM error [' . $llm_response->get_error_code() . ']: ' . $llm_response->get_error_message() );
    $public_message = __( 'The AI assistant is temporarily unavailable. Please try again.', 'botshido' );
    $error_message  = current_user_can( 'manage_options' ) ? $llm_response->get_error_message() : $public_message;
    wp_send_json_error( $error_message, 503 );
    wp_die();
  }

  $bot_reply = isset( $llm_response['reply'] ) ? $llm_response['reply'] : '';
  $intent = isset( $llm_response['intent'] ) ? $llm_response['intent'] : 'none';
  $fallback_model = isset( $llm_response['fallback_model'] ) ? sanitize_text_field( (string) $llm_response['fallback_model'] ) : '';
  $model_used = isset( $llm_response['model'] ) ? sanitize_text_field( (string) $llm_response['model'] ) : '';

  $triggered_block   = ninjaibot_maybe_trigger_block( $conversation, $intent, $blocks, $triggered_ids );

  // If the triggered block is a guided flow, start it and return the intro (if set) or the first question.
  if ( '' !== $triggered_block['block_id'] && function_exists( 'ninjaibot_send_flow_start_response' ) ) {
    foreach ( $blocks as $b ) {
      if ( isset( $b['block_id'] ) && $b['block_id'] === $triggered_block['block_id']
        && isset( $b['content_type'] ) && 'flow' === $b['content_type'] ) {
        ninjaibot_send_flow_start_response( $b, $triggered_block, $conversation, $session_id, $chatbot_id, array(
          'fallback_model' => $fallback_model,
          'model_used'     => $model_used,
        ) );
        break; // Only reached when the flow has no usable first turn.
      }
    }
  }

  $conversation[] = array( 'role' => 'assistant', 'content' => $bot_reply );
  ninjaibot_save_conversation( $session_id, $conversation, $chatbot_id );
  ninjaibot_set_session_auth_cookie( $session_id, $chatbot_id );

  wp_send_json_success(
    array(
      'reply'            => $bot_reply,
      'block_id'         => $triggered_block['block_id'],
      'display_once'     => $triggered_block['display_once'],
      'display_delay_ms' => $triggered_block['display_delay_ms'],
      'fallback_model'   => $fallback_model,
      'model_used'       => $model_used,
    )
  );
  wp_die();
}

/**
 * Evaluate content block triggers and return the first matching block's data.
 *
 * Blocks arrive pre-sorted by priority (lowest first) from the storage layer.
 * $triggered_ids lists block IDs already shown this session; display_once blocks
 * in that list are skipped so they are never shown twice.
 *
 * @param array  $conversation  Full conversation messages.
 * @param string $intent        Intent label from the LLM response.
 * @param array  $blocks        Pre-resolved, priority-sorted block list.
 * @param array  $triggered_ids Block IDs already triggered this session.
 * @return array{block_id: string, display_once: int, display_delay_ms: int}
 */
function ninjaibot_maybe_trigger_block( $conversation, $intent, $blocks, $triggered_ids = array() ) {
  $no_match = array( 'block_id' => '', 'display_once' => 0, 'display_delay_ms' => 0 );

  if ( empty( $blocks ) ) {
    return $no_match;
  }

  // Sanitize the triggered-IDs list supplied by the client.
  $triggered_ids = array_map( 'sanitize_key', (array) $triggered_ids );

  $message_count = count(
    array_filter(
      $conversation,
      function ( $msg ) {
        return ( isset( $msg['role'] ) && $msg['role'] === 'assistant' );
      }
    )
  );

  $last_user_message = '';
  for ( $i = count( $conversation ) - 1; $i >= 0; $i-- ) {
    if ( isset( $conversation[ $i ]['role'] ) && 'user' === $conversation[ $i ]['role'] ) {
      $last_user_message = isset( $conversation[ $i ]['content'] ) ? sanitize_text_field( (string) $conversation[ $i ]['content'] ) : '';
      break;
    }
  }

  // Blocks are already priority-sorted by NinjaiBot_Content_Block_Storage::normalize_blocks().
  foreach ( $blocks as $block ) {
    if ( isset( $block['enabled'] ) && intval( $block['enabled'] ) !== 1 ) {
      continue;
    }
    // Pro block types (flow, shortcode) saved under Pro stay stored but never
    // trigger in the Free build: they are skipped, not deleted.
    if ( isset( $block['content_type'] ) && ! ninjaibot_block_type_available( (string) $block['content_type'] ) ) {
      continue;
    }

    $block_id = isset( $block['block_id'] ) ? sanitize_key( $block['block_id'] ) : '';
    if ( '' === $block_id ) {
      continue;
    }

    $display_once = isset( $block['display_once'] ) ? (int) $block['display_once'] : 0;

    $trigger_type  = isset( $block['trigger_type'] ) ? sanitize_text_field( $block['trigger_type'] ) : '';
    $trigger_value = isset( $block['trigger_value'] ) ? sanitize_textarea_field( (string) $block['trigger_value'] ) : '';
    $delay_ms      = isset( $block['display_delay_ms'] ) ? (int) $block['display_delay_ms'] : 0;

    // message_count blocks are always "fire once at threshold": once the client
    // has seen and tracked the block, skip it for the rest of the session regardless
    // of the display_once setting. Other trigger types (keyword, intent, regex) keep
    // their configured display_once behaviour.
    $effective_display_once = ( 'message_count' === $trigger_type ) ? 1 : $display_once;

    // Skip blocks that have already been shown this session (when applicable).
    if ( $effective_display_once && in_array( $block_id, $triggered_ids, true ) ) {
      continue;
    }

    $matched = false;

    if ( 'message_count' === $trigger_type ) {
      if ( $message_count >= intval( $trigger_value ) && intval( $trigger_value ) > 0 ) {
        $matched = true;
      }
    } elseif ( 'keyword' === $trigger_type ) {
      $keywords = preg_split( '/[\r\n,;]+/', strtolower( $trigger_value ) );
      if ( is_array( $keywords ) ) {
        $normalized_message = strtolower( $last_user_message );
        foreach ( $keywords as $kw ) {
          $kw = trim( $kw );
          if ( '' !== $kw && strpos( $normalized_message, $kw ) !== false ) {
            $matched = true;
            break;
          }
        }
      }
    } elseif ( function_exists( 'ninjaibot_pro_block_trigger_matches' ) ) {
      // Intent and regex triggers are Pro (absent from the Free build, where
      // blocks using them are simply never triggered).
      $matched = ninjaibot_pro_block_trigger_matches( $trigger_type, $trigger_value, $intent, $last_user_message );
    }

    if ( $matched ) {
      return array(
        'block_id'        => $block_id,
        'display_once'    => $effective_display_once,
        'display_delay_ms' => $delay_ms,
      );
    }
  }

  return $no_match;
}
