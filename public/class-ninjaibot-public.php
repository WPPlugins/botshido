<?php
/**
 * Public module.
 *
 * @package Botshido
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles public-facing integration.
 */
class NinjaiBot_Public {

	/**
	 * Plugin slug.
	 *
	 * @var string
	 */
	protected $plugin_name;

	/**
	 * Plugin version.
	 *
	 * @var string
	 */
	protected $version;

	/**
	 * Chatbot manager.
	 *
	 * @var NinjaiBot_Chatbot_Manager
	 */
	protected $chatbot_manager;

	/**
	 * Chatbot config resolver.
	 *
	 * @var NinjaiBot_Chatbot_Config_Resolver
	 */
	protected $chatbot_config_resolver;

	/**
	 * Frontend script loader.
	 *
	 * @var NinjaiBot_Frontend_Script_Loader
	 */
	protected $script_loader;

	/**
	 * Chat renderer.
	 *
	 * @var NinjaiBot_Chat_Renderer
	 */
	protected $renderer;

	/**
	 * Shortcode handler.
	 *
	 * @var NinjaiBot_Shortcode_Handler
	 */
	protected $shortcode_handler;

	/**
	 * Constructor.
	 *
	 * @param string                            $plugin_name Plugin slug.
	 * @param string                            $version Plugin version.
	 * @param NinjaiBot_Chatbot_Manager         $chatbot_manager Chatbot manager.
	 * @param NinjaiBot_Chatbot_Config_Resolver $chatbot_config_resolver Chatbot resolver.
	 */
	public function __construct( $plugin_name, $version, NinjaiBot_Chatbot_Manager $chatbot_manager, NinjaiBot_Chatbot_Config_Resolver $chatbot_config_resolver ) {
		$this->plugin_name             = $plugin_name;
		$this->version                 = $version;
		$this->chatbot_manager         = $chatbot_manager;
		$this->chatbot_config_resolver = $chatbot_config_resolver;
		$this->script_loader           = new NinjaiBot_Frontend_Script_Loader( $version, $chatbot_manager );
		$this->renderer                = new NinjaiBot_Chat_Renderer( $this->script_loader );
		$this->shortcode_handler       = new NinjaiBot_Shortcode_Handler( $chatbot_manager, $this->renderer, $chatbot_config_resolver );
	}

	/**
	 * Register frontend shortcodes.
	 *
	 * @return void
	 */
	public function register_shortcodes() {
		$this->shortcode_handler->register();
		add_shortcode( 'botshido_display', array( $this, 'render_legacy_shortcode' ) );
		add_shortcode( 'botshido_display_switcher', array( $this, 'render_switcher_shortcode' ) );
	}

	/**
	 * Register frontend assets.
	 *
	 * @return void
	 */
	public function enqueue_assets() {
		$this->script_loader->register_assets();
	}

	/**
	 * Return a chatbot configuration value with legacy fallback.
	 *
	 * @param NinjaiBot_Chatbot_Model $chatbot       Chatbot.
	 * @param string                  $key           Configuration key.
	 * @param string                  $legacy_option Legacy option name.
	 * @param mixed                   $default       Default value.
	 * @return mixed
	 */
	protected function get_chatbot_display_config( NinjaiBot_Chatbot_Model $chatbot, $key, $legacy_option, $default ) {
		$configuration = $chatbot->get_configuration();
		if ( is_array( $configuration ) && array_key_exists( $key, $configuration ) ) {
			return $configuration[ $key ];
		}

		return get_option( $legacy_option, $default );
	}

	/**
	 * Return the ID that display_pages selections are matched against for the
	 * current request, or null when the request is not a page-like view.
	 *
	 * @return int|string|null 'home' on the front page, page ID otherwise.
	 */
	protected function get_current_display_page_id() {
		if ( is_front_page() ) {
			return 'home';
		}
		if ( is_home() ) {
			$page_for_posts = get_option( 'page_for_posts' );

			return $page_for_posts ? (int) $page_for_posts : null;
		}
		if ( is_page() ) {
			return get_queried_object_id();
		}

		return null;
	}

	/**
	 * Score how specifically a chatbot's Display & Placement rules match the
	 * current request. Higher scores win when multiple chatbots match:
	 *
	 *   3 — the current page is explicitly listed in display_pages
	 *   2 — an archive / all-posts rule matches
	 *   1 — catch-all (empty display_pages = "show on all pages")
	 *   0 — no rule matches
	 *
	 * @param NinjaiBot_Chatbot_Model $chatbot Chatbot.
	 * @return int
	 */
	protected function get_display_match_score( NinjaiBot_Chatbot_Model $chatbot ) {
		$selected_pages = $this->get_chatbot_display_config( $chatbot, 'display_pages', 'custom_ai_chatbot_display_pages', array() );
		$selected_pages = is_array( $selected_pages ) ? $selected_pages : array();

		// Stored page IDs can be integers or numeric strings. Compare like types
		// without a loose comparison that could match invalid values.
		$page_keys = array_map( static function( $page ) {
			return is_int( $page ) || is_string( $page ) ? (string) $page : null;
		}, $selected_pages );
		$current_page_id = $this->get_current_display_page_id();
		if ( null !== $current_page_id && in_array( (string) $current_page_id, $page_keys, true ) ) {
			return 3;
		}
		// The page picker saves the static front page's ID; the setup wizard
		// saves 'home'. Both must identify the same front-page request.
		if ( is_front_page() && is_page() && get_queried_object_id() > 0 && in_array( (string) get_queried_object_id(), $page_keys, true ) ) {
			return 3;
		}

		$display_on_archives  = (int) $this->get_chatbot_display_config( $chatbot, 'display_archives', 'custom_ai_chatbot_display_archives', 0 );
		$display_on_all_posts = (int) $this->get_chatbot_display_config( $chatbot, 'display_all_posts', 'custom_ai_chatbot_display_all_posts', 0 );

		if ( $display_on_archives && is_archive() ) {
			return 2;
		}
		if ( $display_on_all_posts && is_single() && 'post' === get_post_type() ) {
			return 2;
		}

		if ( empty( $selected_pages ) ) {
			return 1;
		}

		return 0;
	}

	/**
	 * Pick the chatbot to render as the floating footer widget.
	 *
	 * Every active + enabled chatbot is scored against the current request and
	 * the most specific match wins (see get_display_match_score()). On a tie
	 * the earliest chatbot in storage order wins — for single-chatbot sites
	 * this reduces exactly to the previous default-chatbot behavior.
	 *
	 * @return NinjaiBot_Chatbot_Model|null
	 */
	protected function select_footer_chatbot() {
		$best       = null;
		$best_score = 0;

		foreach ( $this->chatbot_manager->get_chatbots( true ) as $chatbot ) {
			if ( ! $chatbot instanceof NinjaiBot_Chatbot_Model ) {
				continue;
			}
			if ( ! (bool) $chatbot->get_configuration_setting( 'enabled', true ) ) {
				continue;
			}

			$score = $this->get_display_match_score( $chatbot );
			if ( $score > $best_score ) {
				$best       = $chatbot;
				$best_score = $score;
			}
		}

		return $best;
	}

	/**
	 * Whether the current page already contains a chatbot shortcode.
	 *
	 * @return bool
	 */
	protected function is_shortcode_present() {
		global $post;

		if ( ! isset( $post->post_content ) ) {
			return false;
		}

		return has_shortcode( $post->post_content, 'botshido_display' )
			|| has_shortcode( $post->post_content, 'botshido_display_switcher' )
			|| has_shortcode( $post->post_content, 'botshido_switcher' )
			|| has_shortcode( $post->post_content, 'botshido' );
	}

	/**
	 * Render the footer chatbot through the shared frontend bridge.
	 *
	 * @return void
	 */
	public function display_footer_chatbot() {
		if ( $this->shortcode_handler instanceof NinjaiBot_Shortcode_Handler && $this->shortcode_handler->has_queued_chatbots() ) {
			// Read flags before consuming (consume also clears flags).
			$peek_chatbots = $this->shortcode_handler->get_queued_chatbots();
			$peek_chatbot  = reset( $peek_chatbots );
			$flags         = $peek_chatbot instanceof NinjaiBot_Chatbot_Model
				? $this->shortcode_handler->get_queued_flags( $peek_chatbot->get_id() )
				: array();

			$this->shortcode_handler->consume_queued_chatbots();

			if ( $peek_chatbot instanceof NinjaiBot_Chatbot_Model ) {
				$include_switcher = ! empty( $flags['include_switcher'] );
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The renderer returns the chat widget markup, escaped inside its own template.
				echo $this->renderer->render_shortcode( $peek_chatbot, $include_switcher );
			}

			return;
		}

		// A shortcode claims the page, unless every shortcode on it pointed to a
		// chatbot that does not exist: then the automatic selection applies.
		$unresolved_only = $this->shortcode_handler instanceof NinjaiBot_Shortcode_Handler && $this->shortcode_handler->has_only_unresolved_shortcodes();
		if ( $this->is_shortcode_present() && ! $unresolved_only ) {
			return;
		}

		$chatbot = $this->select_footer_chatbot();
		if ( $chatbot instanceof NinjaiBot_Chatbot_Model ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The renderer returns the chat widget markup, escaped inside its own template.
			echo $this->renderer->render( $chatbot );
		}
	}

	/**
	 * Render the legacy-compatible frontend shortcode.
	 *
	 * @param array<string, mixed> $atts Shortcode attributes.
	 * @return string
	 */
	public function render_legacy_shortcode( $atts = array() ) {
		if ( $this->shortcode_handler instanceof NinjaiBot_Shortcode_Handler ) {
			$this->shortcode_handler->queue_shortcode_chatbot( $atts, 'botshido_display' );
		}

		return '';
	}

	/**
	 * Render a chatbot shortcode with the public switcher explicitly enabled.
	 *
	 * @param array<string, mixed> $atts Shortcode attributes.
	 * @return string
	 */
	public function render_switcher_shortcode( $atts = array() ) {
		$atts = is_array( $atts ) ? $atts : array();
		$atts['switcher'] = 1;

		if ( $this->shortcode_handler instanceof NinjaiBot_Shortcode_Handler ) {
			$this->shortcode_handler->queue_shortcode_chatbot( $atts, 'botshido_display_switcher' );
		}

		return '';
	}

	/**
	 * Return the chatbot renderer.
	 *
	 * @return NinjaiBot_Chat_Renderer
	 */
	public function get_renderer() {
		return $this->renderer;
	}

	/**
	 * Return chatbot config resolver.
	 *
	 * @return NinjaiBot_Chatbot_Config_Resolver
	 */
	public function get_chatbot_config_resolver() {
		return $this->chatbot_config_resolver;
	}
}
