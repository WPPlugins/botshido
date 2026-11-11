<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

class NinjaiBot_LLM_Response_Normalizer {

  /**
   * Extract only final text from provider content blocks.
   *
   * @param array $body Provider response body.
   * @return string
   */
  private static function extract_text_content( $content ) {
    if ( is_string( $content ) ) { return $content; }
    $text = '';
    foreach ( (array) $content as $chunk ) {
      // Never expose thinking/reasoning blocks or metadata in the chat.
      if ( is_array( $chunk ) && in_array( $chunk['type'] ?? '', array( 'text', 'output_text' ), true )
        && isset( $chunk['text'] ) && is_string( $chunk['text'] ) ) { $text .= $chunk['text']; }
    }
    return $text;
  }

  private static function normalize_json_reply( $provider, $content, $body, $allowed_intents ) {
    $decoded = self::extract_json_object( self::extract_text_content( $content ) );
    if ( ! is_array( $decoded ) || ! isset( $decoded['answer'] ) || ! is_string( $decoded['answer'] ) || '' === trim( $decoded['answer'] ) ) {
      return new WP_Error( 'ninjaibot_invalid_response', __( 'The provider returned an invalid or empty structured response.', 'botshido' ) );
    }
    return array(
      'reply' => $decoded['answer'],
      'intent' => self::validate_intent( isset( $decoded['intent'] ) && is_string( $decoded['intent'] ) ? $decoded['intent'] : 'none', $allowed_intents ),
      'raw' => $body, 'provider' => $provider, 'model' => $body['model'] ?? '', 'fallback_model' => '',
    );
  }

  private static function extract_openai_responses_text( $body ) {
    if ( isset( $body['output_text'] ) && is_string( $body['output_text'] ) ) {
      return $body['output_text'];
    }

    if ( ! isset( $body['output'] ) || ! is_array( $body['output'] ) ) {
      return '';
    }

    $chunks = array();

    foreach ( $body['output'] as $item ) {
      if ( ! isset( $item['content'] ) || ! is_array( $item['content'] ) ) {
        continue;
      }

      foreach ( $item['content'] as $content_item ) {
        if ( isset( $content_item['text'] ) && is_string( $content_item['text'] ) ) {
          $chunks[] = $content_item['text'];
        }
      }
    }

    return implode( "\n", $chunks );
  }

  /**
   * Extract first JSON object from free-form text.
   *
   * @param string $text Raw output.
   * @return array|null
   */
  private static function extract_json_object( $text ) {
    $text = trim( (string) $text );
    if ( '' === $text ) {
      return null;
    }

    $direct = json_decode( $text, true );
    if ( json_last_error() === JSON_ERROR_NONE && is_array( $direct ) ) {
      return $direct;
    }

    if ( preg_match( '/\{[\s\S]*\}/', $text, $m ) ) {
      $obj = json_decode( $m[0], true );
      if ( json_last_error() === JSON_ERROR_NONE && is_array( $obj ) ) {
        return $obj;
      }
    }

    return null;
  }

  /**
   * Validate an intent string against the allowed list.
   *
   * Returns 'none' for anything outside the list so that LLM hallucinations
   * or unexpected values never reach the trigger engine.
   *
   * @param string        $intent          Raw intent from the LLM.
   * @param array<string> $allowed_intents Allowed values; empty = skip validation.
   * @return string
   */
  private static function validate_intent( $intent, $allowed_intents ) {
    $intent = sanitize_text_field( (string) $intent );
    if ( empty( $allowed_intents ) ) {
      return '' !== $intent ? $intent : 'none';
    }
    return in_array( $intent, $allowed_intents, true ) ? $intent : 'none';
  }

  /**
   * Normalize provider response into common shape.
   *
   * @param string        $provider        Provider slug.
   * @param array         $body            Raw provider body.
   * @param array<string> $allowed_intents Allowed intent values for validation.
   * @return array|WP_Error
   */
  public static function normalize( $provider, $body, $allowed_intents = array() ) {
    if ( ! is_array( $body ) ) {
      return new WP_Error( 'ninjaibot_invalid_response', __( 'No valid response was received from the chatbot.', 'botshido' ) );
    }
    if ( in_array( $body['status'] ?? '', array( 'incomplete', 'failed', 'cancelled' ), true )
      || in_array( $body['stop_reason'] ?? '', array( 'max_tokens', 'refusal' ), true )
      || in_array( $body['choices'][0]['finish_reason'] ?? '', array( 'length', 'model_length', 'content_filter' ), true ) ) {
      return new WP_Error( 'ninjaibot_incomplete_response', __( 'The provider could not complete the response. Try a shorter question or check the output token limit.', 'botshido' ) );
    }
    if ( 'anthropic' === $provider ) {
      $reply  = '';
      $intent = 'none';

      // Claude responds with a tool_use content block when tool_choice forces setIntent.
      if ( isset( $body['content'] ) && is_array( $body['content'] ) ) {
        foreach ( $body['content'] as $content_item ) {
          if ( isset( $content_item['type'] ) && 'tool_use' === $content_item['type']
            && isset( $content_item['name'] ) && 'setIntent' === $content_item['name']
            && isset( $content_item['input'] ) && is_array( $content_item['input'] ) ) {

            $reply  = isset( $content_item['input']['answer'] ) ? (string) $content_item['input']['answer'] : '';
            $intent = isset( $content_item['input']['intent'] ) ? (string) $content_item['input']['intent'] : 'none';
            break;
          }
        }
      }

      if ( '' === trim( $reply ) ) {
        return self::normalize_json_reply( $provider, $body['content'] ?? array(), $body, $allowed_intents );
      }

      return array(
        'reply'          => $reply,
        'intent'         => self::validate_intent( $intent, $allowed_intents ),
        'raw'            => $body,
        'provider'       => 'anthropic',
        'model'          => isset( $body['model'] ) ? $body['model'] : '',
        'fallback_model' => '',
      );
    }

    if ( 'openai' === $provider ) {
      // Legacy Chat Completions path.
      if ( isset( $body['choices'][0]['message'] ) ) {
        $assistant_message = $body['choices'][0]['message'];
        $reply = '';
        $intent = 'none';

        if ( isset( $assistant_message['function_call']['arguments'] ) ) {
          $decoded = json_decode( $assistant_message['function_call']['arguments'], true );
          if ( json_last_error() === JSON_ERROR_NONE && is_array( $decoded ) ) {
            $reply  = isset( $decoded['answer'] ) ? $decoded['answer'] : '';
            $intent = isset( $decoded['intent'] ) ? (string) $decoded['intent'] : 'none';
          } else {
            $reply  = "Sorry, I couldn't parse the function arguments.";
            $intent = 'none';
          }
        } else {
          if ( isset( $assistant_message['content'] ) ) {
            if ( is_string( $assistant_message['content'] ) ) {
              $reply = $assistant_message['content'];
            } elseif ( is_array( $assistant_message['content'] ) ) {
              $reply = wp_json_encode( $assistant_message['content'] );
            }
          }
          ninjaibot_debug_log( 'OpenAI: no function_call in assistant message, intent classification unavailable.' );
        }

        return array(
          'reply'          => $reply,
          'intent'         => self::validate_intent( $intent, $allowed_intents ),
          'raw'            => $body,
          'provider'       => 'openai',
          'model'          => isset( $body['model'] ) ? $body['model'] : '',
          'fallback_model' => isset( $body['_ninjaibot_fallback_model'] ) ? sanitize_text_field( (string) $body['_ninjaibot_fallback_model'] ) : '',
        );
      }

      // Responses API path (used for GPT-5 models).
      $raw_text = self::extract_openai_responses_text( $body );
      if ( '' === $raw_text ) {
        return new WP_Error( 'ninjaibot_invalid_response', __( 'No valid response was received from the chatbot.', 'botshido' ) );
      }

      $reply = $raw_text;
      $intent = 'none';

      $decoded = self::extract_json_object( $raw_text );
      if ( is_array( $decoded ) ) {
        if ( isset( $decoded['answer'] ) && is_string( $decoded['answer'] ) ) {
          $reply = $decoded['answer'];
        }
        if ( isset( $decoded['intent'] ) && is_string( $decoded['intent'] ) ) {
          $intent = $decoded['intent'];
        }
      }

      return array(
        'reply'          => $reply,
        'intent'         => self::validate_intent( $intent, $allowed_intents ),
        'raw'            => $body,
        'provider'       => 'openai',
        'model'          => isset( $body['model'] ) ? $body['model'] : '',
        'fallback_model' => isset( $body['_ninjaibot_fallback_model'] ) ? sanitize_text_field( (string) $body['_ninjaibot_fallback_model'] ) : '',
      );
    }

    if ( 'mistral' === $provider || 'grok' === $provider ) {
      return self::normalize_json_reply( $provider, $body['choices'][0]['message']['content'] ?? '', $body, $allowed_intents );
    }

    return new WP_Error( 'ninjaibot_provider_not_supported', __( 'The selected LLM provider is not supported yet.', 'botshido' ) );
  }
}