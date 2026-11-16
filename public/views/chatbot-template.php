<?php
/**
 * Frontend chatbot template.
 *
 * @package Botshido
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$topbar_bg_color       = isset( $ui_settings['topbar_bg_color'] ) ? (string) $ui_settings['topbar_bg_color'] : '#0073aa';
$fab_animation_enabled = ! empty( $ui_settings['fab_animation_enabled'] );
$fab_animation_type    = isset( $ui_settings['fab_animation_type'] ) ? (string) $ui_settings['fab_animation_type'] : 'intermittent';
$fab_classes           = '';

if ( $fab_animation_enabled ) {
	$fab_classes .= ' fab-animated';
	$fab_classes .= ' fab-animation-' . $fab_animation_type;
}

$fab_icon          = ! empty( $ui_settings['fab_icon'] ) ? (string) $ui_settings['fab_icon'] : $default_assets['fab_icon'];
$side_avatar       = ! empty( $ui_settings['side_avatar'] ) ? (string) $ui_settings['side_avatar'] : $default_assets['side_avatar'];
// The side avatar is optional: an unset flag means "enabled", so existing
// installs keep it. Disabling it blanks the URL, which drops both the <img>
// and the .with-avatar offset below.
$side_avatar_enabled = ! array_key_exists( 'side_avatar_enabled', $ui_settings ) || ! empty( $ui_settings['side_avatar_enabled'] );
if ( ! $side_avatar_enabled ) {
	$side_avatar = '';
}
$topbar_icon       = ! empty( $ui_settings['topbar_icon'] ) ? (string) $ui_settings['topbar_icon'] : $default_assets['topbar_icon'];
$title             = ! empty( $ui_settings['title'] ) ? (string) $ui_settings['title'] : $chatbot->get_name();
$title             = function_exists( 'ninjaibot_i18n_translate_chatbot_string' ) ? ninjaibot_i18n_translate_chatbot_string( $chatbot->get_id(), 'ui_title', $title ) : $title;
$gdpr_enabled      = ! empty( $configuration['gdpr_enabled'] );
$gdpr_message_default = function_exists( 'ninjaibot_i18n_get_option' )
	? (string) ninjaibot_i18n_get_option( 'custom_ai_chatbot_gdpr_message', __( 'Privacy & AI Notice: This chatbot is powered by an AI system. By continuing, you consent to your messages being processed to generate responses. Your data is handled in accordance with our privacy policy. Do not share sensitive personal information (financial, health, or legal details) in the chat.', 'botshido' ) )
	: __( 'Privacy & AI Notice: This chatbot is powered by an AI system. By continuing, you consent to your messages being processed to generate responses. Your data is handled in accordance with our privacy policy. Do not share sensitive personal information (financial, health, or legal details) in the chat.', 'botshido' );
$gdpr_message      = ! empty( $configuration['gdpr_message'] ) ? (string) $configuration['gdpr_message'] : $gdpr_message_default;
$gdpr_message      = function_exists( 'ninjaibot_i18n_translate_chatbot_string' ) ? ninjaibot_i18n_translate_chatbot_string( $chatbot->get_id(), 'configuration_gdpr_message', $gdpr_message ) : $gdpr_message;
$privacy_url       = isset( $configuration['gdpr_privacy_url'] ) ? (string) $configuration['gdpr_privacy_url'] : '';
$privacy_url       = function_exists( 'ninjaibot_i18n_translate_chatbot_string' ) ? ninjaibot_i18n_translate_chatbot_string( $chatbot->get_id(), 'configuration_gdpr_privacy_url', $privacy_url ) : $privacy_url;
$gdpr_decline_text = ! empty( $configuration['gdpr_decline_button_text'] ) ? (string) $configuration['gdpr_decline_button_text'] : __( 'Decline', 'botshido' );
$gdpr_decline_text = function_exists( 'ninjaibot_i18n_translate_chatbot_string' ) ? ninjaibot_i18n_translate_chatbot_string( $chatbot->get_id(), 'configuration_gdpr_decline_button_text', $gdpr_decline_text ) : $gdpr_decline_text;
$gdpr_accept_text  = ! empty( $configuration['gdpr_consent_button_text'] ) ? (string) $configuration['gdpr_consent_button_text'] : __( 'Accept', 'botshido' );
$gdpr_accept_text  = function_exists( 'ninjaibot_i18n_translate_chatbot_string' ) ? ninjaibot_i18n_translate_chatbot_string( $chatbot->get_id(), 'configuration_gdpr_consent_button_text', $gdpr_accept_text ) : $gdpr_accept_text;
$bot_avatar        = ! empty( $ui_settings['bot_avatar'] ) ? (string) $ui_settings['bot_avatar'] : $default_assets['bot_avatar'];
$bot_name          = ! empty( $ui_settings['bot_name'] ) ? (string) $ui_settings['bot_name'] : __( 'Bot', 'botshido' );
$bot_name          = function_exists( 'ninjaibot_i18n_translate_chatbot_string' ) ? ninjaibot_i18n_translate_chatbot_string( $chatbot->get_id(), 'ui_bot_name', $bot_name ) : $bot_name;
// Build quick_questions as [{text, block_id}] to support content-block triggers.
$_raw_qq       = isset( $configuration['quick_questions'] ) && is_array( $configuration['quick_questions'] ) ? array_values( array_filter( $configuration['quick_questions'] ) ) : array();
$quick_questions = array();
if ( ! empty( $_raw_qq ) ) {
	foreach ( $_raw_qq as $_qq_idx => $_qq_item ) {
		$_qq_text     = is_array( $_qq_item ) ? (string) ( isset( $_qq_item['text'] ) ? $_qq_item['text'] : '' ) : (string) $_qq_item;
		$_qq_block_id = is_array( $_qq_item ) ? (string) ( isset( $_qq_item['block_id'] ) ? $_qq_item['block_id'] : '' ) : '';
		if ( '' === $_qq_text ) {
			continue;
		}
		if ( function_exists( 'ninjaibot_i18n_translate_chatbot_string' ) ) {
			$_qq_text = ninjaibot_i18n_translate_chatbot_string( $chatbot->get_id(), 'configuration_quick_question_' . ( count( $quick_questions ) + 1 ), $_qq_text );
		}
		$quick_questions[] = array( 'text' => $_qq_text, 'block_id' => $_qq_block_id );
	}
} else {
	for ( $i = 1; $i <= 10; $i++ ) {
		$_qq_key = 'quick_question_' . $i;
		if ( empty( $ui_settings[ $_qq_key ] ) ) {
			continue;
		}
		$_qq_text     = (string) $ui_settings[ $_qq_key ];
		$_qq_block_id = ! empty( $ui_settings[ 'quick_question_block_' . $i ] ) ? (string) $ui_settings[ 'quick_question_block_' . $i ] : '';
		if ( function_exists( 'ninjaibot_i18n_translate_chatbot_string' ) ) {
			$_qq_text = ninjaibot_i18n_translate_chatbot_string( $chatbot->get_id(), 'ui_' . $_qq_key, $_qq_text );
		}
		$quick_questions[] = array( 'text' => $_qq_text, 'block_id' => $_qq_block_id );
	}
}
$quick_label       = isset( $configuration['quick_questions_label'] ) ? (string) $configuration['quick_questions_label'] : ( isset( $ui_settings['quick_questions_label'] ) ? (string) $ui_settings['quick_questions_label'] : __( 'Quick Questions', 'botshido' ) );
$quick_label       = function_exists( 'ninjaibot_i18n_translate_chatbot_string' )
	? (
		isset( $configuration['quick_questions_label'] )
			? ninjaibot_i18n_translate_chatbot_string( $chatbot->get_id(), 'configuration_quick_questions_label', $quick_label )
			: ninjaibot_i18n_translate_chatbot_string( $chatbot->get_id(), 'ui_quick_questions_label', $quick_label )
	)
	: $quick_label;
$bar_bg_color      = isset( $ui_settings['quick_questions_bar_bg_color'] ) ? (string) $ui_settings['quick_questions_bar_bg_color'] : '#f1f1f1';
$bar_text_color    = isset( $ui_settings['quick_questions_bar_text_color'] ) ? (string) $ui_settings['quick_questions_bar_text_color'] : '#000000';
$item_bg_color     = isset( $ui_settings['quick_questions_item_bg_color'] ) ? (string) $ui_settings['quick_questions_item_bg_color'] : '#ffffff';
$item_text_color   = isset( $ui_settings['quick_questions_item_text_color'] ) ? (string) $ui_settings['quick_questions_item_text_color'] : '#000000';
$input_placeholder = ! empty( $ui_settings['input_placeholder'] ) ? (string) $ui_settings['input_placeholder'] : __( 'Type a message...', 'botshido' );
$input_placeholder = function_exists( 'ninjaibot_i18n_translate_chatbot_string' ) ? ninjaibot_i18n_translate_chatbot_string( $chatbot->get_id(), 'ui_input_placeholder', $input_placeholder ) : $input_placeholder;
$show_logo         = ! empty( $ui_settings['show_logo'] );
$instance_id       = isset( $instance_id ) ? (string) $instance_id : ( 'ninjaibot-' . $chatbot->get_id() );
$switcher_config   = isset( $switcher_config ) && is_array( $switcher_config ) ? $switcher_config : array();
$fab_mode          = ! empty( $switcher_config['mode'] ) ? (string) $switcher_config['mode'] : 'single';
$ninjaibot_disclaimer_defaults = function_exists( 'ninjaibot_default_disclaimer' ) ? ninjaibot_default_disclaimer() : array(
	'label' => __( 'AI Disclaimer', 'botshido' ),
	'text'  => __( 'You are interacting with an AI system, not a human.', 'botshido' ),
);
$disclaimer_label  = function_exists( 'ninjaibot_i18n_translate_chatbot_string' ) ? ninjaibot_i18n_translate_chatbot_string( $chatbot->get_id(), 'configuration_disclaimer_label', $ninjaibot_disclaimer_defaults['label'] ) : $ninjaibot_disclaimer_defaults['label'];
$disclaimer_text   = function_exists( 'ninjaibot_i18n_translate_chatbot_string' ) ? ninjaibot_i18n_translate_chatbot_string( $chatbot->get_id(), 'configuration_disclaimer_text', $ninjaibot_disclaimer_defaults['text'] ) : $ninjaibot_disclaimer_defaults['text'];
?>
<div class="ninjaibot-instance" data-instance-id="<?php echo esc_attr( $instance_id ); ?>" data-chatbot-id="<?php echo esc_attr( $chatbot->get_id() ); ?>">
	<div id="ninjaibot-fab" class="<?php echo esc_attr( trim( $fab_classes . ' fab-mode-' . $fab_mode ) ); ?>" style="--ninjaibot-fab-accent: <?php echo esc_attr( $topbar_bg_color ); ?>;" data-chatbot-id="<?php echo esc_attr( $chatbot->get_id() ); ?>" data-fab-mode="<?php echo esc_attr( $fab_mode ); ?>" role="button" tabindex="0" aria-label="<?php echo esc_attr__( 'Open chatbot', 'botshido' ); ?>">
		<div class="ninjaibot-fab-shell">
			<button type="button" class="ninjaibot-fab-switch ninjaibot-fab-switch-prev" aria-label="<?php echo esc_attr__( 'Previous chatbot', 'botshido' ); ?>">&#9664;</button>
			<div class="ninjaibot-fab-track">
				<span class="ninjaibot-fab-bubble ninjaibot-fab-bubble-prev" aria-hidden="true"></span>
				<span class="ninjaibot-fab-bubble ninjaibot-fab-bubble-current">
					<img id="ninjaibot-fab-icon" src="<?php echo esc_url( $fab_icon ); ?>" alt="<?php echo esc_attr__( 'AI Chatbot', 'botshido' ); ?>" style="width: auto; height: auto;">
				</span>
				<span class="ninjaibot-fab-bubble ninjaibot-fab-bubble-next" aria-hidden="true"></span>
			</div>
			<button type="button" class="ninjaibot-fab-switch ninjaibot-fab-switch-next" aria-label="<?php echo esc_attr__( 'Next chatbot', 'botshido' ); ?>">&#9654;</button>
		</div>
	</div>
	<div id="ninjaibot-modal" class="<?php echo ! empty( $side_avatar ) ? 'with-avatar' : ''; ?>" data-chatbot-id="<?php echo esc_attr( $chatbot->get_id() ); ?>">
		<?php if ( ! empty( $side_avatar ) ) : ?>
			<img id="ninjaibot-side-avatar" src="<?php echo esc_url( $side_avatar ); ?>" alt="<?php echo esc_attr__( 'Avatar', 'botshido' ); ?>">
		<?php endif; ?>
		<div id="ninjaibot-header">
			<?php if ( ! empty( $topbar_icon ) ) : ?>
				<img id="ninjaibot-topbar-icon" src="<?php echo esc_url( $topbar_icon ); ?>" alt="<?php echo esc_attr__( 'Icon', 'botshido' ); ?>" width="32" height="32">
			<?php endif; ?>
			<h2 id="ninjaibot-title"><?php echo esc_html( $title ); ?></h2>
			<button id="ninjaibot-reset" type="button" title="<?php echo esc_attr__( 'Reset conversation', 'botshido' ); ?>" aria-label="<?php echo esc_attr__( 'Reset conversation', 'botshido' ); ?>">&#8635;</button>
			<button id="ninjaibot-close" type="button" title="<?php echo esc_attr__( 'Close chat', 'botshido' ); ?>" aria-label="<?php echo esc_attr__( 'Close chat', 'botshido' ); ?>">&times;</button>
		</div>
		<div id="ninjaibot-body">
			<div id="ninjaibot-chat-window" role="log" aria-live="polite" aria-relevant="additions" aria-label="<?php echo esc_attr__( 'Chat messages', 'botshido' ); ?>">
				<?php if ( $gdpr_enabled ) : ?>
					<div id="ninjaibot-gdpr-notice">
						<p><?php echo nl2br( esc_html( $gdpr_message ) ); ?></p>
						<div id="ninjaibot-gdpr-actions">
							<?php if ( ! empty( $privacy_url ) ) : ?>
								<a href="<?php echo esc_url( $privacy_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'Privacy Policy', 'botshido' ); ?></a>
							<?php endif; ?>
							<button id="ninjaibot-gdpr-decline-button"><?php echo esc_html( $gdpr_decline_text ); ?></button>
							<button id="ninjaibot-gdpr-consent-button"><?php echo esc_html( $gdpr_accept_text ); ?></button>
						</div>
					</div>
				<?php endif; ?>
			</div>
			<div id="ninjaibot-typing-indicator" style="display: none;">
				<div class="ninjaibot-chat-message ninjaibot-bot-message">
					<div class="ninjaibot-message-header ninjaibot-writing-bot"><img src="<?php echo esc_url( $bot_avatar ); ?>" class="ninjaibot-avatar"><strong class="ninjaibot-message-name"><?php echo esc_html( $bot_name ); ?></strong></div>
					<div class="ninjaibot-message-content ninjaibot-writing-bot"><span class="ninjaibot-typing-dots"></span> <span class="ninjaibot-typing-dots"></span> <span class="ninjaibot-typing-dots"></span></div>
				</div>
			</div>
			<?php
			$handoff_enabled = ! empty( $configuration['handoff_enabled'] );
			$handoff_label   = ! empty( $configuration['handoff_button_label'] )
				? (string) $configuration['handoff_button_label']
				: __( 'Talk to a human', 'botshido' );
			$handoff_label   = function_exists( 'ninjaibot_i18n_translate_chatbot_string' )
				? ninjaibot_i18n_translate_chatbot_string( $chatbot->get_id(), 'configuration_handoff_button_label', $handoff_label )
				: $handoff_label;
			?>
			<?php if ( ! empty( $quick_questions ) || $handoff_enabled ) : ?>
				<div id="ninjaibot-quick-questions-bar" role="button" aria-expanded="false" tabindex="0" style="background-color: <?php echo esc_attr( $bar_bg_color ); ?>; color: <?php echo esc_attr( $bar_text_color ); ?>;" <?php if ( $gdpr_enabled ) : ?>data-gdpr="enabled"<?php endif; ?>>
					<div id="ninjaibot-quick-questions-label"><?php echo esc_html( $quick_label ); ?></div>
					<div id="ninjaibot-quick-questions-list" role="group" aria-label="<?php echo esc_attr( $quick_label ); ?>">
						<?php foreach ( $quick_questions as $_qq ) : ?>
							<div class="ninjaibot-quick-question" role="button" tabindex="0" style="background-color: <?php echo esc_attr( $item_bg_color ); ?>; color: <?php echo esc_attr( $item_text_color ); ?>;"<?php if ( ! empty( $_qq['block_id'] ) ) : ?> data-block-id="<?php echo esc_attr( $_qq['block_id'] ); ?>"<?php endif; ?>><?php echo esc_html( $_qq['text'] ); ?></div>
						<?php endforeach; ?>
						<?php if ( $handoff_enabled ) : ?>
							<div class="ninjaibot-quick-question ninjaibot-quick-question-handoff" id="ninjaibot-handoff-btn" role="button" tabindex="0">
								<span class="ninjaibot-handoff-icon" aria-hidden="true">👤</span>
								<?php echo esc_html( $handoff_label ); ?>
							</div>
						<?php endif; ?>
					</div>
				</div>
			<?php endif; ?>
			<div id="ninjaibot-chat-input">
				<input type="text" id="ninjaibot-user-input" placeholder="<?php echo esc_attr( $input_placeholder ); ?>" aria-label="<?php echo esc_attr( $input_placeholder ); ?>" disabled>
				<button id="ninjaibot-send-button" disabled aria-label="<?php echo esc_attr__( 'Send', 'botshido' ); ?>"><img src="<?php echo esc_url( $default_assets['send_icon'] ); ?>" alt="<?php echo esc_attr__( 'Send', 'botshido' ); ?>"></button>
			</div>
			<div id="ninjaibot-footer">
				<p class="ninjaibot-footer-content">
					<?php if ( $show_logo ) : ?>
						<span class="ninjaibot-footer-brand"><?php echo esc_html__( 'Powered by', 'botshido' ); ?> <a href="https://botshido.com" target="_blank" title="<?php echo esc_attr__( 'Botshido', 'botshido' ); ?>"><img src="<?php echo esc_url( $default_assets['brand_logo'] ); ?>" alt="<?php echo esc_attr__( 'Botshido', 'botshido' ); ?>" style="height: 20px;"></a></span>
					<?php endif; ?>
					<button
						type="button"
						id="ninjaibot-disclaimer-link"
						class="ninjaibot-footer-link"
						data-disclaimer-title="<?php echo esc_attr( $disclaimer_label ); ?>"
						data-disclaimer-message="<?php echo esc_attr( $disclaimer_text ); ?>"
					><?php echo esc_html( $disclaimer_label ); ?></button>
				</p>
			</div>
		</div>
	</div>
	<div id="ninjaibot-dialog-backdrop" aria-hidden="true" hidden>
		<div id="ninjaibot-dialog" role="dialog" aria-modal="true" aria-labelledby="ninjaibot-dialog-title" aria-describedby="ninjaibot-dialog-message">
			<div id="ninjaibot-dialog-title"><?php esc_html_e( 'Confirm Action', 'botshido' ); ?></div>
			<div id="ninjaibot-dialog-message"></div>
			<div id="ninjaibot-dialog-actions">
				<button type="button" id="ninjaibot-dialog-cancel"><?php esc_html_e( 'Cancel', 'botshido' ); ?></button>
				<button type="button" id="ninjaibot-dialog-confirm"><?php esc_html_e( 'Confirm', 'botshido' ); ?></button>
			</div>
		</div>
	</div>
</div>
