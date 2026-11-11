<?php
/**
 * Chatbot config resolver.
 *
 * @package Botshido
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolves chatbot context from shortcode attributes or request data.
 */
class NinjaiBot_Chatbot_Config_Resolver {

	/**
	 * Chatbot manager.
	 *
	 * @var NinjaiBot_Chatbot_Manager
	 */
	protected $chatbot_manager;

	/**
	 * Constructor.
	 *
	 * @param NinjaiBot_Chatbot_Manager $chatbot_manager Chatbot manager.
	 */
	public function __construct( NinjaiBot_Chatbot_Manager $chatbot_manager ) {
		$this->chatbot_manager = $chatbot_manager;
	}

	/**
	 * Resolve chatbot context from a chatbot ID.
	 *
	 * @param int $chatbot_id Chatbot ID.
	 * @return NinjaiBot_Chatbot_Context
	 */
	public function resolve_by_id( $chatbot_id ) {
		$chatbot_id = absint( $chatbot_id );
		if ( $chatbot_id > 0 ) {
			$chatbot = $this->chatbot_manager->get_chatbot( $chatbot_id );
			if ( $chatbot instanceof NinjaiBot_Chatbot_Model && $chatbot->is_active() ) {
				return new NinjaiBot_Chatbot_Context( $chatbot );
			}
		}

		return $this->get_default_context();
	}

	/**
	 * Resolve context from shortcode attributes.
	 *
	 * @param array<string, mixed> $atts Shortcode attributes.
	 * @return NinjaiBot_Chatbot_Context
	 */
	public function resolve_from_shortcode_atts( $atts ) {
		$chatbot_id = isset( $atts['id'] ) ? absint( $atts['id'] ) : 0;
		return $this->resolve_by_id( $chatbot_id );
	}

	/**
	 * Resolve context from the current request.
	 *
	 * @return NinjaiBot_Chatbot_Context
	 */
	public function resolve_from_request() {
		$chatbot_id = 0;

		if ( isset( $_POST['chatbot_id'] ) ) {
			$chatbot_id = absint( wp_unslash( $_POST['chatbot_id'] ) );
		} elseif ( isset( $_GET['chatbot_id'] ) ) {
			$chatbot_id = absint( wp_unslash( $_GET['chatbot_id'] ) );
		}

		return $this->resolve_by_id( $chatbot_id );
	}

	/**
	 * Return default chatbot context.
	 *
	 * @return NinjaiBot_Chatbot_Context
	 */
	public function get_default_context() {
		$chatbot = $this->chatbot_manager->get_default_chatbot();
		return new NinjaiBot_Chatbot_Context( $chatbot );
	}

}

