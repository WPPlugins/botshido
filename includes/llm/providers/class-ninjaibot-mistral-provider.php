<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

class NinjaiBot_Mistral_Provider implements NinjaiBot_LLM_Provider_Interface {

  /**
   * @return string
   */
  public function get_slug() {
    return 'mistral';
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

    $temperature = isset( $payload['temperature'] ) ? floatval( $payload['temperature'] ) : 0.7;
    if ( $temperature < 0 || $temperature > 1 ) {
      $temperature = 0.7;
    }

    $model = isset( $payload['model'] ) ? (string) $payload['model'] : 'mistral-small-latest';
    $messages = isset( $payload['messages'] ) && is_array( $payload['messages'] ) ? $payload['messages'] : array();

    $request_body = array(
      'model'       => $model,
      'messages'    => $messages,
      'response_format' => array( 'type' => 'json_object' ),
      'temperature' => $temperature,
      'max_tokens'  => NinjaiBot_LLM_Service::get_max_tokens( $this->get_slug(), $model ),
    );

    $response = NinjaiBot_LLM_Service::remote_post_json(
      'https://api.mistral.ai/v1/chat/completions',
      array( 'Authorization' => 'Bearer ' . $config['api_key'] ),
      $request_body,
      $this->get_slug()
    );
    if ( is_wp_error( $response ) ) {
      $raw_message = trim( (string) $response->get_error_message() );
      $safe_message = $raw_message !== '' ? sanitize_text_field( $raw_message ) : __( 'An error occurred.', 'botshido' );
      return new WP_Error( 'ninjaibot_provider_request_failed', sprintf( /* translators: %s: error message returned by the provider. */ __( 'Mistral request failed: %s', 'botshido' ), $safe_message ) );
    }

    $status_code = (int) wp_remote_retrieve_response_code( $response );
    $body = json_decode( wp_remote_retrieve_body( $response ), true );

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