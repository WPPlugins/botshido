<?php
/**
 * Shortcode handler.
 *
 * @package Botshido
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles frontend shortcodes.
 */
class NinjaiBot_Shortcode_Handler {

	/**
	 * Chatbot manager.
	 *
	 * @var NinjaiBot_Chatbot_Manager
	 */
	protected $chatbot_manager;

	/**
	 * Renderer.
	 *
	 * @var NinjaiBot_Chat_Renderer
	 */
	protected $renderer;

	/**
	 * Chatbot config resolver.
	 *
	 * @var NinjaiBot_Chatbot_Config_Resolver|null
	 */
	protected $chatbot_config_resolver;

	/**
	 * Queued chatbot models requested via shortcode during content rendering.
	 *
	 * @var array<int, NinjaiBot_Chatbot_Model>
	 */
	protected $queued_chatbots = array();

	/**
	 * Per-chatbot render flags (e.g. include_switcher) keyed by chatbot ID.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	protected $queued_flags = array();

	/**
	 * Number of shortcodes seen during this request.
	 *
	 * @var int
	 */
	protected $shortcode_requests = 0;

	/**
	 * Number of shortcodes that referenced an existing chatbot (even a hidden one).
	 *
	 * @var int
	 */
	protected $resolved_shortcode_requests = 0;

	/**
	 * Constructor.
	 *
	 * @param NinjaiBot_Chatbot_Manager              $chatbot_manager Chatbot manager.
	 * @param NinjaiBot_Chat_Renderer                $renderer Renderer.
	 * @param NinjaiBot_Chatbot_Config_Resolver|null $chatbot_config_resolver Chatbot resolver.
	 */
	public function __construct( NinjaiBot_Chatbot_Manager $chatbot_manager, NinjaiBot_Chat_Renderer $renderer, $chatbot_config_resolver = null ) {
		$this->chatbot_manager         = $chatbot_manager;
		$this->renderer                = $renderer;
		$this->chatbot_config_resolver = $chatbot_config_resolver;
	}

	/**
	 * Register frontend shortcodes.
	 *
	 * @return void
	 */
	public function register() {
		add_shortcode( 'botshido', array( $this, 'render_shortcode' ) );
		add_shortcode( 'botshido_switcher', array( $this, 'render_switcher_shortcode' ) );
	}

	/**
	 * Resolve a shortcode request and queue the chatbot for footer rendering.
	 *
	 * @param array<string, mixed> $atts Shortcode attributes.
	 * @param string               $tag  Shortcode tag.
	 * @return bool
	 */
	public function queue_shortcode_chatbot( $atts, $tag = 'botshido' ) {
		$tag = is_string( $tag ) && '' !== $tag ? $tag : 'botshido';

		$atts = shortcode_atts(
			array(
				'id'       => 0,
				'switcher' => 0,
			),
			$atts,
			$tag
		);

		$chatbot_id       = absint( $atts['id'] );
		$include_switcher = ! empty( $atts['switcher'] ) && '0' !== (string) $atts['switcher'];
		$chatbot          = null;

		if ( $chatbot_id > 0 && $this->chatbot_config_resolver instanceof NinjaiBot_Chatbot_Config_Resolver ) {
			$chatbot = $this->chatbot_config_resolver->resolve_from_shortcode_atts( $atts )->get_chatbot();
		}

		if ( ! $chatbot instanceof NinjaiBot_Chatbot_Model ) {
			$chatbot = $chatbot_id > 0 ? $this->chatbot_manager->get_chatbot( $chatbot_id ) : $this->chatbot_manager->get_default_chatbot();
		}

		++$this->shortcode_requests;

		// An ID that no longer exists (e.g. a deleted chatbot) must not silently
		// render another chatbot: ignore the shortcode, so the automatic
		// per-page selection applies instead.
		if ( $chatbot_id > 0 && ( ! $chatbot instanceof NinjaiBot_Chatbot_Model || $chatbot->get_id() !== $chatbot_id ) ) {
			return false;
		}
		if ( $chatbot instanceof NinjaiBot_Chatbot_Model ) {
			++$this->resolved_shortcode_requests;
		}

		if ( ! $chatbot instanceof NinjaiBot_Chatbot_Model || ! $chatbot->is_active() || ! (bool) $chatbot->get_configuration_setting( 'enabled', true ) ) {
			return false;
		}

		$this->queued_chatbots[ $chatbot->get_id() ]                       = $chatbot;
		$this->queued_flags[ $chatbot->get_id() ]['include_switcher']       = $include_switcher;

		return true;
	}

	/**
	 * Render the ninjaibot shortcode.
	 *
	 * @param array<string, mixed> $atts Shortcode attributes.
	 * @return string
	 */
	public function render_shortcode( $atts ) {
		$this->queue_shortcode_chatbot( $atts, 'botshido' );
		return '';
	}

	/**
	 * Render a chatbot with the public switcher explicitly enabled.
	 *
	 * @param array<string, mixed> $atts Shortcode attributes.
	 * @return string
	 */
	public function render_switcher_shortcode( $atts ) {
		$atts = is_array( $atts ) ? $atts : array();
		$atts['switcher'] = 1;
		$this->queue_shortcode_chatbot( $atts, 'botshido_switcher' );
		return '';
	}

	/**
	 * Whether the current request queued shortcode chatbots.
	 *
	 * @return bool
	 */
	public function has_queued_chatbots() {
		return ! empty( $this->queued_chatbots );
	}

	/**
	 * Whether shortcodes ran on this request but none referenced an existing chatbot.
	 *
	 * @return bool
	 */
	public function has_only_unresolved_shortcodes() {
		return $this->shortcode_requests > 0 && 0 === $this->resolved_shortcode_requests;
	}

	/**
	 * Return queued shortcode chatbots.
	 *
	 * @return array<int, NinjaiBot_Chatbot_Model>
	 */
	public function get_queued_chatbots() {
		return array_values( $this->queued_chatbots );
	}

	/**
	 * Return and clear queued shortcode chatbots.
	 *
	 * @return array<int, NinjaiBot_Chatbot_Model>
	 */
	public function consume_queued_chatbots() {
		$queued_chatbots       = $this->get_queued_chatbots();
		$this->queued_chatbots = array();
		$this->queued_flags    = array();

		return $queued_chatbots;
	}

	/**
	 * Return render flags for a queued chatbot.
	 *
	 * @param int $chatbot_id Chatbot ID.
	 * @return array<string, mixed>
	 */
	public function get_queued_flags( $chatbot_id ) {
		return isset( $this->queued_flags[ $chatbot_id ] ) ? $this->queued_flags[ $chatbot_id ] : array();
	}
}
