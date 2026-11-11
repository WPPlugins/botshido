<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

interface NinjaiBot_LLM_Provider_Interface {
  /**
   * Provider slug.
   *
   * @return string
   */
  public function get_slug();

  /**
   * Validate provider runtime config.
   *
   * @param array $config Provider config.
   * @return true|WP_Error
   */
  public function validate_config( $config );

  /**
   * Send a chat request and return provider raw response.
   *
   * @param array $payload Request payload.
   * @param array $config  Provider config.
   * @return array|WP_Error
   */
  public function send_chat( $payload, $config );
}