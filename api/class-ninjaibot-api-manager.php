<?php
/**
 * API manager placeholder.
 *
 * @package Botshido
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Coordinates external API integrations.
 */
class NinjaiBot_Api_Manager {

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
}
