<?php
/**
 * Chat renderer.
 *
 * @package Botshido
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the frontend chatbot markup.
 */
class NinjaiBot_Chat_Renderer {

	/**
	 * Script loader.
	 *
	 * @var NinjaiBot_Frontend_Script_Loader
	 */
	protected $script_loader;

	/**
	 * Constructor.
	 *
	 * @param NinjaiBot_Frontend_Script_Loader $script_loader Frontend script loader.
	 */
	public function __construct( NinjaiBot_Frontend_Script_Loader $script_loader ) {
		$this->script_loader = $script_loader;
	}

	/**
	 * Render a chatbot.
	 *
	 * @param NinjaiBot_Chatbot_Model $chatbot Chatbot model.
	 * @return string
	 */
	public function render( NinjaiBot_Chatbot_Model $chatbot ) {
		return $this->render_with_context(
			$chatbot,
			array(
				'instance_id'      => 'ninjaibot-' . $chatbot->get_id(),
				'include_switcher' => false,
			)
		);
	}

	/**
	 * Render a chatbot for shortcode usage without footer/switcher side effects.
	 *
	 * @param NinjaiBot_Chatbot_Model $chatbot          Chatbot model.
	 * @param bool                    $include_switcher Whether to include the multi-chatbot switcher.
	 * @return string
	 */
	public function render_shortcode( NinjaiBot_Chatbot_Model $chatbot, $include_switcher = false ) {
		return $this->render_with_context(
			$chatbot,
			array(
				'instance_id'      => 'ninjaibot-shortcode-' . $chatbot->get_id() . '-' . wp_unique_id(),
				'include_switcher' => (bool) $include_switcher,
			)
		);
	}

	/**
	 * Render a chatbot with the provided frontend context.
	 *
	 * @param NinjaiBot_Chatbot_Model   $chatbot Chatbot model.
	 * @param array<string, mixed> $context Render context.
	 * @return string
	 */
	protected function render_with_context( NinjaiBot_Chatbot_Model $chatbot, array $context ) {
		$is_admin_preview = is_admin() && current_user_can( 'manage_options' ) && isset( $_GET['page'] ) && 'botshido-chatbot-test' === sanitize_key( wp_unslash( $_GET['page'] ) );
		if ( ! $chatbot->is_active() || ( ! $is_admin_preview && ! (bool) $chatbot->get_configuration_setting( 'enabled', true ) ) ) {
			return '';
		}

		$instance_id      = ! empty( $context['instance_id'] ) && is_string( $context['instance_id'] ) ? $context['instance_id'] : 'ninjaibot-' . $chatbot->get_id();
		$include_switcher = ! empty( $context['include_switcher'] );

		$this->script_loader->enqueue_for_chatbot(
			$chatbot,
			$instance_id,
			array(
				'include_switcher' => $include_switcher,
			)
		);

		$ui_settings     = $chatbot->get_ui_settings();
		$configuration   = $chatbot->get_configuration();
		$switcher_config = $include_switcher ? $this->script_loader->get_switcher_config( $chatbot ) : array(
			'enabled'            => 0,
			'mode'               => 'single',
			'count'              => 0,
			'available_count'    => 0,
			'includes_current'   => 0,
			'current_chatbot_id' => $chatbot->get_id(),
			'chatbots'           => array(),
		);
		$template_path   = NINJAIBOT_PLUGIN_DIR . 'public/views/chatbot-template.php';

		$view_data = array(
			'chatbot'        => $chatbot,
			'ui_settings'    => $ui_settings,
			'configuration'  => $configuration,
			'switcher_config' => $switcher_config,
			'instance_id'    => $instance_id,
			'default_assets' => array(
				'fab_icon'           => NINJAIBOT_PLUGIN_URL . 'assets/public/images/bot-bubble.webp',
				'bot_avatar'         => NINJAIBOT_PLUGIN_URL . 'assets/public/images/bot-avatar.webp',
				'user_avatar'        => NINJAIBOT_PLUGIN_URL . 'assets/public/images/user-avatar.webp',
				'side_avatar'        => NINJAIBOT_PLUGIN_URL . 'assets/public/images/side-avatar.webp',
				'topbar_icon'        => NINJAIBOT_PLUGIN_URL . 'assets/public/images/chat-icon.webp',
				'brand_logo'         => NINJAIBOT_PLUGIN_URL . 'assets/public/images/brand.webp',
				'send_icon'          => NINJAIBOT_PLUGIN_URL . 'assets/public/images/ninjaibot-send.svg',
				'notification_sound' => NINJAIBOT_PLUGIN_URL . 'assets/public/sounds/notification.mp3',
			),
		);

		ob_start();
		$chatbot         = $view_data['chatbot'];
		$ui_settings     = $view_data['ui_settings'];
		$configuration   = $view_data['configuration'];
		$switcher_config = $view_data['switcher_config'];
		$instance_id     = $view_data['instance_id'];
		$default_assets  = $view_data['default_assets'];
		include $template_path;
		return ob_get_clean();
	}
}
