<?php
/**
 * Chatbot model.
 *
 * @package Botshido
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Represents a chatbot configuration.
 */
class NinjaiBot_Chatbot_Model {

	/**
	 * Chatbot ID.
	 *
	 * @var int
	 */
	protected $id;

	/**
	 * Chatbot name.
	 *
	 * @var string
	 */
	protected $name;

	/**
	 * Chatbot status.
	 *
	 * @var string
	 */
	protected $status;

	/**
	 * Generic chatbot configuration.
	 *
	 * @var array<string, mixed>
	 */
	protected $configuration;

	/**
	 * API settings.
	 *
	 * @var array<string, mixed>
	 */
	protected $api_settings;

	/**
	 * UI settings.
	 *
	 * @var array<string, mixed>
	 */
	protected $ui_settings;

	/**
	 * Constructor.
	 *
	 * @param int                  $id            Chatbot ID.
	 * @param string               $name          Chatbot name.
	 * @param string               $status        Chatbot status.
	 * @param array<string, mixed> $configuration Generic configuration.
	 * @param array<string, mixed> $api_settings  API settings.
	 * @param array<string, mixed> $ui_settings   UI settings.
	 */
	public function __construct( $id, $name, $status, array $configuration = array(), array $api_settings = array(), array $ui_settings = array() ) {
		$this->id            = (int) $id;
		$this->name          = (string) $name;
		$this->status        = (string) $status;
		$this->configuration = $configuration;
		$this->api_settings  = $api_settings;
		$this->ui_settings   = $ui_settings;
	}

	/**
	 * Create a model from a DB row.
	 *
	 * @param array<string, mixed> $row Database row.
	 * @return self
	 */
	public static function from_array( array $row ) {
		return new self(
			isset( $row['id'] ) ? (int) $row['id'] : 0,
			isset( $row['name'] ) ? (string) $row['name'] : '',
			isset( $row['status'] ) ? (string) $row['status'] : 'inactive',
			self::decode_json_field( isset( $row['configuration_json'] ) ? $row['configuration_json'] : array() ),
			self::decode_json_field( isset( $row['api_settings_json'] ) ? $row['api_settings_json'] : array() ),
			self::decode_json_field( isset( $row['ui_settings_json'] ) ? $row['ui_settings_json'] : array() )
		);
	}

	/**
	 * Return the chatbot ID.
	 *
	 * @return int
	 */
	public function get_id() {
		return $this->id;
	}

	/**
	 * Return the chatbot name.
	 *
	 * @return string
	 */
	public function get_name() {
		return $this->name;
	}

	/**
	 * Return the chatbot status.
	 *
	 * @return string
	 */
	public function get_status() {
		return $this->status;
	}

	/**
	 * Whether the chatbot is active.
	 *
	 * @return bool
	 */
	public function is_active() {
		return 'active' === $this->status;
	}

	/**
	 * Return full configuration.
	 *
	 * @return array<string, mixed>
	 */
	public function get_configuration() {
		return $this->configuration;
	}

	/**
	 * Return API settings.
	 *
	 * @return array<string, mixed>
	 */
	public function get_api_settings() {
		return $this->api_settings;
	}

	/**
	 * Return UI settings.
	 *
	 * @return array<string, mixed>
	 */
	public function get_ui_settings() {
		return $this->ui_settings;
	}

	/**
	 * Return a UI setting with fallback.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Default value.
	 * @return mixed
	 */
	public function get_ui_setting( $key, $default = '' ) {
		return array_key_exists( $key, $this->ui_settings ) ? $this->ui_settings[ $key ] : $default;
	}

	/**
	 * Return a configuration setting with fallback.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Default value.
	 * @return mixed
	 */
	public function get_configuration_setting( $key, $default = '' ) {
		return array_key_exists( $key, $this->configuration ) ? $this->configuration[ $key ] : $default;
	}

	/**
	 * Whether the chatbot should appear in the public switcher.
	 *
	 * @return bool
	 */
	public function show_in_switcher() {
		return ! empty( $this->configuration['show_in_switcher'] );
	}

	/**
	 * Return the public switcher order.
	 *
	 * @return int
	 */
	public function get_switcher_order() {
		return isset( $this->configuration['switcher_order'] ) ? (int) $this->configuration['switcher_order'] : 100;
	}

	/**
	 * Return the short role label shown in the public switcher (e.g. "Sales", "Support").
	 *
	 * @return string
	 */
	public function get_switcher_role() {
		return isset( $this->configuration['switcher_role'] ) ? (string) $this->configuration['switcher_role'] : '';
	}

	/**
	 * Return whether human handoff is enabled for this chatbot.
	 *
	 * @return bool
	 */
	public function is_handoff_enabled() {
		return ! empty( $this->configuration['handoff_enabled'] );
	}

	/**
	 * Return the full handoff configuration subset.
	 *
	 * @return array<string, mixed>
	 */
	public function get_handoff_config() {
		$defaults = array(
			'handoff_enabled'              => false,
			'handoff_availability_mode'    => 'schedule',
			'handoff_schedule'             => array(),
			'handoff_timezone'             => '',
			'handoff_manual_available'     => null,
			'handoff_notify_email'         => '',
			'handoff_button_label'         => '',
			'handoff_available_message'    => '',
			'handoff_unavailable_message'  => '',
			'handoff_connecting_message'   => '',
			'handoff_operator_name'        => '',
			'handoff_operator_avatar_url'  => '',
			'handoff_timeout_minutes'      => 0,
			'handoff_timeout_block_id'     => '',
			'handoff_webhook_url'          => '',
		);
		$config = array();
		foreach ( array_keys( $defaults ) as $key ) {
			$config[ $key ] = array_key_exists( $key, $this->configuration ) ? $this->configuration[ $key ] : $defaults[ $key ];
		}
		return $config;
	}

	/**
	 * Export the chatbot as an array.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array() {
		return array(
			'id'            => $this->id,
			'name'          => $this->name,
			'status'        => $this->status,
			'configuration' => $this->configuration,
			'api_settings'  => $this->api_settings,
			'ui_settings'   => $this->ui_settings,
		);
	}

	/**
	 * Decode a JSON field into an array.
	 *
	 * @param mixed $value JSON string or array.
	 * @return array<string, mixed>
	 */
	protected static function decode_json_field( $value ) {
		if ( is_array( $value ) ) {
			return $value;
		}

		if ( ! is_string( $value ) || '' === $value ) {
			return array();
		}

		$decoded = json_decode( $value, true );

		return is_array( $decoded ) ? $decoded : array();
	}
}
