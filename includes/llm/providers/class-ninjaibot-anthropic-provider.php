<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

/**
 * Anthropic (Claude) LLM provider.
 *
 * Uses the Anthropic Messages API with forced tool use (tool_choice) to obtain
 * a structured { answer, intent } response identical to the OpenAI function-calling
 * path. The system prompt is passed as the top-level "system" field (not as a message).
 *
 * Docs: https://docs.anthropic.com/en/api/messages
 */
class NinjaiBot_Anthropic_Provider implements NinjaiBot_LLM_Provider_Interface {

  /**
   * @return string
   */
  public function get_slug() {
    return 'anthropic';
  }

  /**
   * @param array $config Provider config.
   * @return true|WP_Error
   */
  public function validate_config( $config ) {
    $api_key = isset( $config['api_key'] ) ? trim( (string) $config['api_key'] ) : '';
    if ( '' === $api_key ) {
      return new WP_Error( 'ninjaibot_missing_api_key', __( 'The API key has not been set.', 'botshido' ) );
    }
    return true;
  }

  /**
   * @param array $payload Request payload.
   * @param array $config  Provider config.
   * @return array|WP_Error
   */
  public function send_chat( $payload, $config ) {
    $validation = $this->validate_config( $config );
    if ( is_wp_error( $validation ) ) {
      return $validation;
    }

    $model       = isset( $payload['model'] ) ? (string) $payload['model'] : 'claude-sonnet-5-5';
    $temperature = isset( $payload['temperature'] ) ? floatval( $payload['temperature'] ) : 0.7;
    if ( $temperature < 0 || $temperature > 1 ) {
      $temperature = 0.7;
    }

    $intent_list = isset( $payload['intent_list'] ) && is_array( $payload['intent_list'] ) && ! empty( $payload['intent_list'] )
      ? $payload['intent_list']
      : array( 'info', 'quote_request', 'booking', 'purchase', 'support', 'feedback', 'complaint', 'human_handoff', 'none' );

    $messages = isset( $payload['messages'] ) && is_array( $payload['messages'] ) ? $payload['messages'] : array();

    // Anthropic requires the system prompt as a separate field; extract it from messages.
    $system_content     = '';
    $anthropic_messages = array();
    foreach ( $messages as $msg ) {
      if ( isset( $msg['role'] ) && 'system' === $msg['role'] ) {
        $system_content = isset( $msg['content'] ) ? (string) $msg['content'] : '';
      } else {
        $anthropic_messages[] = $msg;
      }
    }

    // Define the setIntent tool (Anthropic uses input_schema instead of parameters).
    $tools = array(
      array(
        'name'         => 'setIntent',
        'description'  => 'Return the final answer plus an intent label.',
        'input_schema' => array(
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
          'required' => array( 'answer', 'intent' ),
        ),
      ),
    );

    $request_body = array(
      'model'       => $model,
      'max_tokens'  => NinjaiBot_LLM_Service::get_max_tokens( $this->get_slug(), $model ),
      'temperature' => $temperature,
      'tools'       => $tools,
      'tool_choice' => array( 'type' => 'tool', 'name' => 'setIntent' ),
      'messages'    => $anthropic_messages,
    );

    if ( NinjaiBot_LLM_Request_Builder::uses_anthropic_json( $model ) ) {
      // Current Claude models use native JSON output; forced tools are not
      // compatible with always-on thinking (Fable 5.1).
      unset( $request_body['tools'], $request_body['tool_choice'], $request_body['temperature'] );
      $schema = $tools[0]['input_schema'];
      $schema['additionalProperties'] = false;
      $request_body['output_config'] = array( 'format' => array( 'type' => 'json_schema', 'schema' => $schema ), 'effort' => 'low' );
    }

    if ( '' !== $system_content ) {
      $request_body['system'] = $system_content;
    }

    $response = NinjaiBot_LLM_Service::remote_post_json(
      'https://api.anthropic.com/v1/messages',
      array(
        'x-api-key'         => $config['api_key'],
        'anthropic-version' => '2023-06-01',
      ),
      $request_body,
      $this->get_slug()
    );
    if ( is_wp_error( $response ) ) {
      $raw_message = trim( (string) $response->get_error_message() );
      $safe_message = $raw_message !== '' ? sanitize_text_field( $raw_message ) : __( 'An error occurred.', 'botshido' );
      return new WP_Error( 'ninjaibot_provider_request_failed', sprintf( /* translators: %s: error message returned by the provider. */ __( 'Anthropic request failed: %s', 'botshido' ), $safe_message ) );
    }

    $status_code = (int) wp_remote_retrieve_response_code( $response );
    $body        = json_decode( wp_remote_retrieve_body( $response ), true );

    if ( $status_code < 200 || $status_code >= 300 ) {
      return NinjaiBot_LLM_Service::provider_http_error( $this->get_slug(), $status_code, $body, $config['api_key'] );
    }

    if ( ! is_array( $body ) ) {
      return new WP_Error( 'ninjaibot_invalid_provider_response', __( 'No valid response was received from the chatbot.', 'botshido' ) );
    }

    if ( empty( $body['model'] ) ) {
      $body['model'] = $model;
    }

    return $body;
  }
}
