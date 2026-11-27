<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

class NinjaiBot_LLM_Request_Builder {

  /**
   * Normalize tone values to -1 / 0 / 1.
   *
   * @param mixed $value Raw tone value.
   * @return int
   */
  public static function uses_openai_responses( $model ) {
    return (bool) preg_match( '/^(gpt-[56](?:[.-]|$)|o[134](?:-|$))/', (string) $model );
  }

  public static function uses_anthropic_json( $model ) {
    return (bool) preg_match( '/^claude-(?:sonnet-5|opus-5|fable-5|haiku-5)(?:-|$)/', (string) $model );
  }

  private static function normalize_tone_value( $value ) {
    $value = intval( $value );
    if ( $value < 0 ) {
      return -1;
    }
    if ( $value > 0 ) {
      return 1;
    }
    return 0;
  }

  /**
   * Build normalized payload for chat providers.
   *
   * @param array $args Input args.
   * @return array
   */
  /**
   * Default intent labels used when the chatbot has no custom list configured.
   *
   * @var array<string>
   */
  private static $default_intents = array(
    'info', 'quote_request', 'booking', 'purchase',
    'support', 'feedback', 'complaint', 'human_handoff',
  );

  /**
   * Build and sanitize the intent list for a request.
   *
   * Merges the caller-supplied list with the defaults, deduplicates, and
   * appends 'none' as the last entry (always present and always last).
   *
   * @param mixed $raw_intents Caller-supplied intents (may be empty/null).
   * @return array<string>
   */
  private static function build_intent_list( $raw_intents ) {
    $custom = ( is_array( $raw_intents ) && ! empty( $raw_intents ) )
      ? $raw_intents
      : array();

    $merged = array_merge( self::$default_intents, $custom );
    $merged = array_values(
      array_unique(
        array_filter(
          array_map( 'sanitize_key', $merged ),
          static function ( $v ) { return '' !== $v && 'none' !== $v; }
        )
      )
    );
    $merged[] = 'none';

    return $merged;
  }

  public static function build_payload( $args ) {
    $conversation = isset( $args['conversation'] ) && is_array( $args['conversation'] ) ? $args['conversation'] : array();
    $conversation = array_slice( $conversation, -20 );

    $funny_serious = self::normalize_tone_value( isset( $args['tone_funny_serious'] ) ? $args['tone_funny_serious'] : 0 );
    $formal_casual = self::normalize_tone_value( isset( $args['tone_formal_casual'] ) ? $args['tone_formal_casual'] : 0 );
    $respectful_irreverent = self::normalize_tone_value( isset( $args['tone_respectful_irreverent'] ) ? $args['tone_respectful_irreverent'] : 0 );
    $enthusiastic_matteroffact = self::normalize_tone_value( isset( $args['tone_enthusiastic_matteroffact'] ) ? $args['tone_enthusiastic_matteroffact'] : 0 );

    $tone_funny_serious = ( -1 === $funny_serious ) ? 'funny' : ( 1 === $funny_serious ? 'serious' : 'neutral' );
    $tone_formal_casual = ( -1 === $formal_casual ) ? 'formal' : ( 1 === $formal_casual ? 'informal' : 'neutral' );
    $tone_respectful_irreverent = ( -1 === $respectful_irreverent ) ? 'respectful' : ( 1 === $respectful_irreverent ? 'irreverent' : 'neutral' );
    $tone_enthusiastic_matteroffact = ( -1 === $enthusiastic_matteroffact ) ? 'enthusiastic' : ( 1 === $enthusiastic_matteroffact ? 'matter-of-fact' : 'neutral' );

    $tone_profile_lines = array(
      'Apply this tone profile consistently unless it conflicts with safety requirements:',
      ' - funny_vs_serious: ' . $tone_funny_serious,
      ' - formal_vs_casual: ' . $tone_formal_casual,
      ' - respectful_vs_irreverent: ' . $tone_respectful_irreverent,
      ' - enthusiastic_vs_matter_of_fact: ' . $tone_enthusiastic_matteroffact,
      'If a dimension is neutral, keep a balanced default on that axis.',
      'These tone settings override stylistic preferences in the base prompt when there is a conflict.',
    );

    $system_content = '';
    if ( ! empty( $args['base_prompt'] ) ) {
      $system_content .= $args['base_prompt'] . "\n\n";
    }
    $system_content .= implode( "\n", $tone_profile_lines ) . "\n\n";

    $system_content .= __( 'Always reply in the same language used by the user.', 'botshido' ) . "\n\n";

    // Fixed instruction, not editable from the base prompt: the visitor must never be led to believe the assistant is a person (EU AI Act, Art. 50).
    $system_content .= 'If the user asks whether they are talking to a human or to an AI, state clearly that you are an AI assistant. Never claim or imply that you are a human, even if you have a human name.' . "\n\n";

    if ( ! empty( $args['retrieved_context'] ) ) {
      $system_content .= "KNOWLEDGE BASE — authoritative information for this assistant.\n";
      $system_content .= "You MUST use the following information to answer questions about this business or service.\n";
      $system_content .= "Do not contradict it, do not say you lack information when it is present below, and do not invent details outside it:\n";
      $system_content .= (string) $args['retrieved_context'] . "\n\n";
      $system_content .= "LINKS: add a link only when the user asks for one or when opening that page clearly helps them. Write it as a Markdown link with a short descriptive text, copying the URL exactly. ";
      $system_content .= "Use only URLs that appear in these instructions or in the information above; never invent, guess or alter a URL. The [Source page: ...] labels are for your reference: do not reproduce them in the answer.\n\n";
    }

    $provider = isset( $args['provider'] ) ? (string) $args['provider'] : 'openai';
    $model    = isset( $args['model'] ) ? (string) $args['model'] : 'gpt-6-luna';

    // Build the dynamic intent list (default + any custom intents configured on the chatbot).
    $intent_list     = self::build_intent_list( isset( $args['intents'] ) ? $args['intents'] : array() );
    $intent_list_str = implode( ',', $intent_list );

    // Determine output strategy:
    //   json_output  — Mistral and Grok (plain chat completions) and OpenAI reasoning models (Responses API handles schema)
    //   tool_calling — OpenAI Chat Completions and Anthropic (both support structured tool use)
    $is_openai_reasoning = 'openai' === $provider && self::uses_openai_responses( $model );
    $use_json_output = in_array( $provider, array( 'mistral', 'grok' ), true ) || $is_openai_reasoning
      || ( 'anthropic' === $provider && self::uses_anthropic_json( $model ) );

    if ( $use_json_output ) {
      $system_content .= "Return ONLY a valid JSON object with these keys:\n";
      $system_content .= " - answer: the textual answer to the user (can contain Markdown)\n";
      $system_content .= " - intent: one of [{$intent_list_str}]\n";
      $system_content .= "Do not include any other keys or text outside the JSON object.\n";
    } else {
      $system_content .= "You must produce your final answer by calling the function 'setIntent', passing:\n";
      $system_content .= " - answer: the textual answer to the user (can contain Markdown)\n";
      $system_content .= " - intent: one of [{$intent_list_str}]. If you are unsure, use 'none'.\n";
      $system_content .= "DO NOT write any additional text outside the function call. Return only the function arguments.\n";
    }

    // Site-specific intent descriptions: without them, models fall back to the
    // generic label that seems closest and custom intents are never chosen.
    if ( ! empty( $args['intent_hints'] ) && is_array( $args['intent_hints'] ) ) {
      $hint_lines = array();
      foreach ( $args['intent_hints'] as $hint_slug => $hint_text ) {
        $hint_slug = sanitize_key( $hint_slug );
        $hint_text = sanitize_text_field( (string) $hint_text );
        if ( '' !== $hint_slug && '' !== $hint_text && in_array( $hint_slug, $intent_list, true ) ) {
          $hint_lines[] = "   - {$hint_slug}: {$hint_text}";
        }
      }
      if ( ! empty( $hint_lines ) ) {
        $system_content .= "Intent meanings (prefer one of these when it matches the user's request):\n" . implode( "\n", $hint_lines ) . "\n";
      }
    }

    $messages   = array();
    $messages[] = array( 'role' => 'system', 'content' => $system_content );

    foreach ( $conversation as $conv_message ) {
      if ( ! is_array( $conv_message ) || ! isset( $conv_message['content'] ) ) {
        continue;
      }

      if ( strpos( $conv_message['content'], 'ninjaibot-content-block' ) !== false ) {
        continue;
      }

      $role = isset( $conv_message['role'] ) ? sanitize_text_field( $conv_message['role'] ) : 'user';
      $content = sanitize_textarea_field( $conv_message['content'] );
      if ( 'operator' === $role ) { $role = 'assistant'; }
      if ( ! in_array( $role, array( 'user', 'assistant' ), true ) || '' === trim( $content ) ) { continue; }
      $messages[] = array( 'role' => $role, 'content' => $content );
    }

    $payload = array(
      'provider'    => $provider,
      'model'       => $model,
      'temperature' => isset( $args['temperature'] ) ? floatval( $args['temperature'] ) : 0.7,
      'messages'    => $messages,
      // intent_list is forwarded to providers that enforce the enum at the schema level
      // (OpenAI Responses API, Anthropic tool input_schema).
      'intent_list' => $intent_list,
    );

    if ( ! $use_json_output ) {
      $payload['functions'] = array(
        array(
          'name'        => 'setIntent',
          'description' => 'Return the final answer plus an intent label.',
          'parameters'  => array(
            'type'       => 'object',
            'properties' => array(
              'answer' => array(
                'type'        => 'string',
                'description' => 'The text the assistant wants to show to the user (Markdown allowed).',
              ),
              'intent' => array(
                'type'        => 'string',
                'enum'        => $intent_list,
                'description' => 'Classified intent. Use none if unsure.',
              ),
            ),
            'required'             => array( 'answer', 'intent' ),
            'additionalProperties' => false,
          ),
        ),
      );
      $payload['function_call'] = array( 'name' => 'setIntent' );
    }

    return $payload;
  }
}