<?php
/**
 * Chatbot context value object.
 *
 * @package Botshido
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Holds the resolved chatbot and normalized config sections for one request.
 */
class NinjaiBot_Chatbot_Context {

	/**
	 * Chatbot model.
	 *
	 * @var NinjaiBot_Chatbot_Model|null
	 */
	protected $chatbot;

	/**
	 * Constructor.
	 *
	 * @param NinjaiBot_Chatbot_Model|null $chatbot Chatbot model.
	 */
	public function __construct( $chatbot = null ) {
		$this->chatbot = $chatbot instanceof NinjaiBot_Chatbot_Model ? $chatbot : null;
	}

	/**
	 * Return whether a chatbot was resolved.
	 *
	 * @return bool
	 */
	public function has_chatbot() {
		return $this->chatbot instanceof NinjaiBot_Chatbot_Model;
	}

	/**
	 * Return chatbot model.
	 *
	 * @return NinjaiBot_Chatbot_Model|null
	 */
	public function get_chatbot() {
		return $this->chatbot;
	}

	/**
	 * Return chatbot ID.
	 *
	 * @return int
	 */
	public function get_chatbot_id() {
		return $this->has_chatbot() ? $this->chatbot->get_id() : 0;
	}

	/**
	 * Return configuration section.
	 *
	 * @return array<string, mixed>
	 */
	public function get_configuration() {
		return $this->has_chatbot() ? $this->chatbot->get_configuration() : array();
	}

	/**
	 * Return API settings section.
	 *
	 * @return array<string, mixed>
	 */
	public function get_api_settings() {
		return $this->has_chatbot() ? $this->chatbot->get_api_settings() : array();
	}

	/**
	 * Return UI settings section.
	 *
	 * @return array<string, mixed>
	 */
	public function get_ui_settings() {
		return $this->has_chatbot() ? $this->chatbot->get_ui_settings() : array();
	}

	/**
	 * Get a configuration value.
	 *
	 * @param string $key Setting key.
	 * @param mixed  $default Default value.
	 * @return mixed
	 */
	public function get_config_value( $key, $default = null ) {
		$config = $this->get_configuration();
		return array_key_exists( $key, $config ) ? $config[ $key ] : $default;
	}

	/**
	 * Get an API setting value.
	 *
	 * @param string $key Setting key.
	 * @param mixed  $default Default value.
	 * @return mixed
	 */
	public function get_api_value( $key, $default = null ) {
		$settings = $this->get_api_settings();
		return array_key_exists( $key, $settings ) ? $settings[ $key ] : $default;
	}

	/**
	 * Get a UI setting value.
	 *
	 * @param string $key Setting key.
	 * @param mixed  $default Default value.
	 * @return mixed
	 */
	public function get_ui_value( $key, $default = null ) {
		$settings = $this->get_ui_settings();
		return array_key_exists( $key, $settings ) ? $settings[ $key ] : $default;
	}
}
