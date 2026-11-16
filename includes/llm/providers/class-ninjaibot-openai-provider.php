<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

class NinjaiBot_OpenAI_Provider implements NinjaiBot_LLM_Provider_Interface {

  /**
   * @return string
   */
  public function get_slug() {
    return 'openai';
  }

  /**
   * @param array $config Provider config.
   * @return true|WP_Error
   */
  public function validate_config( $config ) {
    $api_key = isset( $config['api_key'] ) ? trim( $config['api_key'] ) : '';
    if ( '' === $api_key ) {
      return new WP_Error( 'ninjaibot_missing_api_key', __( 'The API key has not been set.', 'botshido' ) );
    }

    return true;
  }

  /**
   * @param string $model Model id.
   * @return bool
   */
  private function is_responses_model( $model ) {
    $model = (string) $model;

    return NinjaiBot_LLM_Request_Builder::uses_openai_responses( $model );
  }

  /**
   * @param string $model Model id.
   * @return bool
   */
  private function supports_temperature( $model ) {
    $model = (string) $model;

    if ( NinjaiBot_LLM_Request_Builder::uses_openai_responses( $model ) ) {
      return false;
    }

    return true;
  }

  /**
   * @param array  $payload     Request payload.
   * @param float  $temperature Sampling temperature.
   * @param string $model       Selected model.
   * @return array
   */
  private function build_responses_body( $payload, $temperature, $model ) {
    $intent_list = isset( $payload['intent_list'] ) && is_array( $payload['intent_list'] ) && ! empty( $payload['intent_list'] )
      ? $payload['intent_list']
      : array( 'info', 'quote_request', 'booking', 'purchase', 'support', 'feedback', 'complaint', 'human_handoff', 'none' );

    $body = array(
      'model'             => $model,
      'input'             => isset( $payload['messages'] ) ? $payload['messages'] : array(),
      'max_output_tokens' => NinjaiBot_LLM_Service::get_max_tokens( $this->get_slug(), $model ),
      'text'  => array(
        'format' => array(
          'type'   => 'json_schema',
          'name'   => 'set_intent_response',
          'strict' => true,
          'schema' => array(
            'type'                 => 'object',
            'properties'           => array(
              'answer' => array(
                'type' => 'string',
              ),
              'intent' => array(
                'type' => 'string',
                'enum' => $intent_list,
              ),
            ),
            'required'             => array( 'answer', 'intent' ),
            'additionalProperties' => false,
          ),
        ),
      ),
    );

    if ( preg_match( '/^gpt-(?:6(?:[.-]|$)|5\.6(?:-|$))/', $model ) ) {
      $body['reasoning'] = array( 'effort' => 'low' );
    }
    if ( $this->supports_temperature( $model ) ) {
      $body['temperature'] = $temperature;
    }

    return $body;
  }

  /**
   * @param array  $payload     Request payload.
   * @param float  $temperature Sampling temperature.
   * @param string $model       Selected model.
   * @return array
   */
  private function build_chat_completions_body( $payload, $temperature, $model ) {
    return array(
      'model'         => $model,
      'messages'      => isset( $payload['messages'] ) ? $payload['messages'] : array(),
      'temperature'   => $temperature,
      'max_tokens'    => NinjaiBot_LLM_Service::get_max_tokens( $this->get_slug(), $model ),
      'functions'     => isset( $payload['functions'] ) ? $payload['functions'] : array(),
      'function_call' => isset( $payload['function_call'] ) ? $payload['function_call'] : array( 'name' => 'setIntent' ),
    );
  }

  /**
   * @param string $endpoint Endpoint URL.
   * @param array  $request_body Request body.
   * @param string $api_key API key.
   * @return array|WP_Error
   */
  private function perform_http_request( $endpoint, $request_body, $api_key ) {
    $response = NinjaiBot_LLM_Service::remote_post_json(
      $endpoint,
      array( 'Authorization' => 'Bearer ' . $api_key ),
      $request_body,
      $this->get_slug()
    );
    if ( is_wp_error( $response ) ) {
      $raw_message = trim( (string) $response->get_error_message() );
      $safe_message = $raw_message !== '' ? sanitize_text_field( $raw_message ) : __( 'An error occurred.', 'botshido' );
      return new WP_Error( 'ninjaibot_provider_request_failed', sprintf( /* translators: %s: error message returned by the provider. */ __( 'OpenAI request failed: %s', 'botshido' ), $safe_message ) );
    }

    return array(
      'status_code' => (int) wp_remote_retrieve_response_code( $response ),
      'body'        => json_decode( wp_remote_retrieve_body( $response ), true ),
    );
  }

  /**
   * Replacement for a deprecated GPT-5 model when the request fails.
   *
   * gpt-5 / gpt-5-mini / gpt-5-nano are deprecated (shutdown 2026-12-11).
   * Saved selections keep working through OpenAI's official migration
   * targets instead of failing with model_not_found.
   *
   * @param string $model       Model id.
   * @param int    $status_code HTTP status code.
   * @param array  $body        Provider response body.
   * @return string Fallback model id, or '' when no fallback applies.
   */
  private function get_fallback_model( $model, $status_code, $body ) {
    $replacements = array(
      'gpt-5'      => 'gpt-5.6-sol',
      'gpt-5-mini' => 'gpt-5.6-terra',
      'gpt-5-nano' => 'gpt-5.6-luna',
    );
    $model = (string) $model;
    if ( ! isset( $replacements[ $model ] ) ) {
      return '';
    }

    if ( 429 === (int) $status_code || (int) $status_code >= 500 ) {
      return $replacements[ $model ];
    }

    if ( ! is_array( $body ) ) {
      return '';
    }

    $error_code = isset( $body['error']['code'] ) ? sanitize_text_field( (string) $body['error']['code'] ) : '';

    return in_array( $error_code, array( 'model_not_found', 'server_error', 'overloaded_error', 'rate_limit_exceeded' ), true )
      ? $replacements[ $model ]
      : '';
  }

  /**
   * Replacement for a retired GPT-4 era model, used only once OpenAI answers
   * that the model no longer exists (shutdown announced for 2027-01-14).
   * Until then the saved model keeps being used as chosen.
   *
   * @param string $model       Model id.
   * @param int    $status_code HTTP status code.
   * @param array  $body        Provider response body.
   * @return string Replacement model id, or '' when none applies.
   */
  private function get_retired_model_replacement( $model, $status_code, $body ) {
    $replacements = array(
      'gpt-4o-mini' => 'gpt-6-luna',
      'gpt-4o'      => 'gpt-6.1-terra',
    );
    $model = (string) $model;
    if ( ! isset( $replacements[ $model ] ) ) {
      return '';
    }

    $error_code = is_array( $body ) && isset( $body['error']['code'] ) ? sanitize_text_field( (string) $body['error']['code'] ) : '';

    return ( 404 === (int) $status_code || 'model_not_found' === $error_code ) ? $replacements[ $model ] : '';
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

    $temperature = isset( $payload['temperature'] ) ? floatval( $payload['temperature'] ) : 0.7;
    if ( $temperature < 0 || $temperature > 1 ) {
      $temperature = 0.7;
    }

    $model = isset( $payload['model'] ) ? (string) $payload['model'] : 'gpt-6-luna';
    $use_responses_api = $this->is_responses_model( $model );

    $request_body = $use_responses_api
      ? $this->build_responses_body( $payload, $temperature, $model )
      : $this->build_chat_completions_body( $payload, $temperature, $model );

    $endpoint = $use_responses_api
      ? 'https://api.openai.com/v1/responses'
      : 'https://api.openai.com/v1/chat/completions';

    $result = $this->perform_http_request( $endpoint, $request_body, $config['api_key'] );
    if ( is_wp_error( $result ) ) {
      return $result;
    }

    $status_code = isset( $result['status_code'] ) ? (int) $result['status_code'] : 0;
    $body = isset( $result['body'] ) ? $result['body'] : array();

    $fallback_model = '';
    if ( $status_code >= 400 ) {
      $fallback_model = $use_responses_api
        ? $this->get_fallback_model( $model, $status_code, $body )
        : $this->get_retired_model_replacement( $model, $status_code, $body );
    }
    if ( '' !== $fallback_model ) {
      $fallback_request_body = $this->build_responses_body( $payload, $temperature, $fallback_model );
      $fallback_result = $this->perform_http_request( $endpoint, $fallback_request_body, $config['api_key'] );

      if ( ! is_wp_error( $fallback_result ) ) {
        $fallback_status = isset( $fallback_result['status_code'] ) ? (int) $fallback_result['status_code'] : 0;
        $fallback_body = isset( $fallback_result['body'] ) ? $fallback_result['body'] : array();

        if ( $fallback_status < 400 && is_array( $fallback_body ) ) {
          if ( empty( $fallback_body['model'] ) ) {
            $fallback_body['model'] = $fallback_model;
          }
          $fallback_body['_ninjaibot_fallback_model'] = $fallback_model;
          return $fallback_body;
        }
      }
    }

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