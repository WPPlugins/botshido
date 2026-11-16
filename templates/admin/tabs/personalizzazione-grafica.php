<?php
if ( !defined( 'ABSPATH' ) ) {
  exit;
}
// Mostra eventuali errori di impostazione
settings_errors();
?>
<div class="ninjaibot-customization-container">
  <div class="ninjaibot-customization-form">
    <form method="post" action="options.php">
      <?php
      // Campi di sicurezza e impostazioni registrate
      settings_fields( 'custom_ai_chatbot_settings_group_appearance' );
      echo '<input type="hidden" name="chatbot_id" value="' . esc_attr( (string) ( isset( $this ) && method_exists( $this, 'get_current_chatbot_id' ) ? $this->get_current_chatbot_id() : 0 ) ) . '" />';
      do_settings_sections( 'custom_ai_chatbot_settings_page_appearance' );
      ?>
      
      <!-- SEZIONE: Impostazioni Generali -->
      <fieldset>
        <legend>
        <?php esc_html_e( 'General Settings', 'botshido' ); ?>
        </legend>
        <table class="form-table">
          <!-- FAB Icon -->
          <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Floating Action Button (FAB) Icon', 'botshido' ); ?></th>
            <td><?php
              $ninjaibot_media_field = array(
                'id'      => 'custom_ai_chatbot_fab_icon',
                'value'   => get_option( 'custom_ai_chatbot_fab_icon', NINJAIBOT_PLUGIN_URL . 'assets/public/images/bot-bubble.webp' ),
                'default' => NINJAIBOT_PLUGIN_URL . 'assets/public/images/bot-bubble.webp',
                'button'  => 'upload_fab_icon_button',
                'alt'     => __( 'FAB icon preview', 'botshido' ),
              );
              include NINJAIBOT_PLUGIN_DIR . 'templates/admin/partials/media-field.php';
              ?>
              <p>
                <?php esc_html_e( 'Upload an image for the chatbot\'s FAB icon.', 'botshido' ); ?>
              </p></td>
          </tr>
          <!-- Chatbot Avatar -->
          <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Chatbot Avatar', 'botshido' ); ?></th>
            <td><?php
              $ninjaibot_media_field = array(
                'id'      => 'custom_ai_chatbot_bot_avatar',
                'value'   => get_option( 'custom_ai_chatbot_bot_avatar', NINJAIBOT_PLUGIN_URL . 'assets/public/images/bot-avatar.webp' ),
                'default' => NINJAIBOT_PLUGIN_URL . 'assets/public/images/bot-avatar.webp',
                'button'  => 'upload_bot_avatar_button',
                'alt'     => __( 'Chatbot avatar preview', 'botshido' ),
              );
              include NINJAIBOT_PLUGIN_DIR . 'templates/admin/partials/media-field.php';
              ?>
              <p>
                <?php esc_html_e( 'Upload an image for the chatbot\'s avatar.', 'botshido' ); ?>
              </p></td>
          </tr>
          <!-- Visitor Avatar -->
          <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Visitor Avatar', 'botshido' ); ?></th>
            <td><?php
              $ninjaibot_media_field = array(
                'id'      => 'custom_ai_chatbot_user_avatar',
                'value'   => get_option( 'custom_ai_chatbot_user_avatar', NINJAIBOT_PLUGIN_URL . 'assets/public/images/user-avatar.webp' ),
                'default' => NINJAIBOT_PLUGIN_URL . 'assets/public/images/user-avatar.webp',
                'button'  => 'upload_user_avatar_button',
                'alt'     => __( 'Visitor avatar preview', 'botshido' ),
              );
              include NINJAIBOT_PLUGIN_DIR . 'templates/admin/partials/media-field.php';
              ?>
              <p>
                <?php esc_html_e( 'Upload an image for the visitor\'s avatar.', 'botshido' ); ?>
              </p></td>
          </tr>
          <!-- Side Avatar -->
          <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Side Avatar', 'botshido' ); ?></th>
            <td><?php
              $side_avatar         = get_option( 'custom_ai_chatbot_side_avatar', NINJAIBOT_PLUGIN_URL . 'assets/public/images/side-avatar.webp' );
              $side_avatar_enabled = get_option( 'custom_ai_chatbot_side_avatar_enabled', 1 );
              ?>
              <p>
                <label>
                  <input type="checkbox" name="custom_ai_chatbot_side_avatar_enabled" id="custom_ai_chatbot_side_avatar_enabled" value="1" <?php checked( 1, $side_avatar_enabled, true ); ?> />
                  <?php esc_html_e( 'Show the side avatar', 'botshido' ); ?>
                </label>
              </p>
              <?php
              $ninjaibot_media_field = array(
                'id'      => 'custom_ai_chatbot_side_avatar',
                'value'   => $side_avatar,
                'default' => NINJAIBOT_PLUGIN_URL . 'assets/public/images/side-avatar.webp',
                'button'  => 'upload_side_avatar_button',
                'variant' => 'portrait',
                'alt'     => __( 'Side avatar preview', 'botshido' ),
              );
              include NINJAIBOT_PLUGIN_DIR . 'templates/admin/partials/media-field.php';
              ?>
              <p>
                <?php esc_html_e( 'Upload an image for the side avatar (recommended size: 200x350 px). Uncheck the box above to hide it entirely.', 'botshido' ); ?>
              </p></td>
          </tr>
        </table>
      </fieldset>
      
      <!-- SEZIONE: Tipografia e Colori -->
      <fieldset>
        <legend>
        <?php esc_html_e( 'Typography & Colors', 'botshido' ); ?>
        </legend>
        <table class="form-table">
          <!-- Text Font -->
          <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Text Font', 'botshido' ); ?></th>
            <td><?php
            $chat_font_family = get_option( 'custom_ai_chatbot_font_family' );
            $web_safe_fonts = array(
              'Arial, sans-serif' => 'Arial',
              '"Arial Black", Gadget, sans-serif' => 'Arial Black',
              '"Comic Sans MS", cursive, sans-serif' => 'Comic Sans MS',
              '"Courier New", Courier, monospace' => 'Courier New',
              'Garamond, serif' => 'Garamond',
              'Georgia, serif' => 'Georgia',
              'Impact, Charcoal, sans-serif' => 'Impact',
              '"Lucida Console", Monaco, monospace' => 'Lucida Console',
              '"Lucida Sans Unicode", "Lucida Grande", sans-serif' => 'Lucida Sans Unicode',
              '"Palatino Linotype", "Book Antiqua", Palatino, serif' => 'Palatino Linotype',
              'Tahoma, Geneva, sans-serif' => 'Tahoma',
              '"Times New Roman", Times, serif' => 'Times New Roman',
              '"Trebuchet MS", Helvetica, sans-serif' => 'Trebuchet MS',
              'Verdana, Geneva, sans-serif' => 'Verdana',
            );
            ?>
              <select name="custom_ai_chatbot_font_family">
                <?php foreach ( $web_safe_fonts as $font_value => $font_name ) : ?>
                <option value="<?php echo esc_attr( $font_value ); ?>" <?php selected( $chat_font_family, $font_value ); ?>><?php echo esc_html( $font_name ); ?></option>
                <?php endforeach; ?>
              </select>
              <p>
                <?php esc_html_e( 'Select the font to use.', 'botshido' ); ?>
              </p></td>
          </tr>
          <!-- Text Size -->
          <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Text Size', 'botshido' ); ?></th>
            <td><?php $chat_font_size = get_option( 'custom_ai_chatbot_font_size', '14px' ); ?>
              <input type="text" name="custom_ai_chatbot_font_size" value="<?php echo esc_attr( $chat_font_size ); ?>" size="10" />
              <p>
                <?php esc_html_e( 'Enter the text size (e.g., 14px, 1em).', 'botshido' ); ?>
              </p></td>
          </tr>
          <!-- Topbar Colors & Title -->
          <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Topbar Background Color', 'botshido' ); ?></th>
            <td><?php $topbar_bg_color = ninjaibot_get_option_value( 'custom_ai_chatbot_topbar_bg_color', '#0073aa' ); ?>
              <input type="text" name="custom_ai_chatbot_topbar_bg_color" value="<?php echo esc_attr( $topbar_bg_color ); ?>" class="my-color-field" data-default-color="#0073aa" />
              <p>
                <?php esc_html_e( 'Select the background color for the top bar.', 'botshido' ); ?>
              </p></td>
          </tr>
          <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Topbar Text Color', 'botshido' ); ?></th>
            <td><?php $topbar_text_color = ninjaibot_get_option_value( 'custom_ai_chatbot_topbar_text_color', '#ffffff' ); ?>
              <input type="text" name="custom_ai_chatbot_topbar_text_color" value="<?php echo esc_attr( $topbar_text_color ); ?>" class="my-color-field" data-default-color="#ffffff" />
              <p>
                <?php esc_html_e( 'Select the text color for the top bar.', 'botshido' ); ?>
              </p></td>
          </tr>
          <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Chat Title', 'botshido' ); ?></th>
            <td><?php $chat_title = get_option( 'custom_ai_chatbot_title', __( 'Chatbot', 'botshido' ) ); ?>
              <input type="text" name="custom_ai_chatbot_title" value="<?php echo esc_attr( $chat_title ); ?>" size="50" />
              <p>
                <?php esc_html_e( 'Enter the title for the top bar.', 'botshido' ); ?>
              </p></td>
          </tr>
          <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Topbar Icon', 'botshido' ); ?></th>
            <td><?php
              $ninjaibot_media_field = array(
                'id'      => 'custom_ai_chatbot_topbar_icon',
                'value'   => get_option( 'custom_ai_chatbot_topbar_icon', NINJAIBOT_PLUGIN_URL . 'assets/public/images/chat-icon.webp' ),
                'default' => NINJAIBOT_PLUGIN_URL . 'assets/public/images/chat-icon.webp',
                'button'  => 'upload_topbar_icon_button',
                'alt'     => __( 'Topbar icon preview', 'botshido' ),
              );
              include NINJAIBOT_PLUGIN_DIR . 'templates/admin/partials/media-field.php';
              ?>
              <p>
                <?php esc_html_e( 'Upload an icon for the top bar.', 'botshido' ); ?>
              </p></td>
          </tr>
          <!-- Chat Window Background -->
          <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Chat Window Background Color', 'botshido' ); ?></th>
            <td><?php $chat_window_bg_color = ninjaibot_get_option_value( 'custom_ai_chatbot_chat_window_bg_color', '#ffffff' ); ?>
              <input type="text" name="custom_ai_chatbot_chat_window_bg_color" value="<?php echo esc_attr( $chat_window_bg_color ); ?>" class="my-color-field" data-default-color="#ffffff" />
              <p>
                <?php esc_html_e( 'Select the background color for the chat window.', 'botshido' ); ?>
              </p></td>
          </tr>
        </table>
      </fieldset>
      
      <!-- SEZIONE: Impostazioni Chat -->
      <fieldset>
        <legend>
        <?php esc_html_e( 'Chat Settings', 'botshido' ); ?>
        </legend>
        <table class="form-table">
          <!-- Bot Name -->
          <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Bot Name', 'botshido' ); ?></th>
            <td><?php $bot_name = get_option( 'custom_ai_chatbot_bot_name', __( 'Bot', 'botshido' ) ); ?>
              <input type="text" name="custom_ai_chatbot_bot_name" value="<?php echo esc_attr( $bot_name ); ?>" size="50" />
              <p>
                <?php esc_html_e( 'Enter the name for the bot.', 'botshido' ); ?>
              </p>
              <p class="description">
                <?php esc_html_e( 'Choose a name that leaves no doubt that this is an AI (for example "Ninji AI" or "Virtual assistant"). A human name without an AI label can make visitors think they are talking to a person.', 'botshido' ); ?>
              </p></td>
          </tr>
          <!-- Bot Colors -->
          <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Bot Name Color', 'botshido' ); ?></th>
            <td><?php $bot_name_color = ninjaibot_get_option_value( 'custom_ai_chatbot_bot_name_color', '#000000' ); ?>
              <input type="text" name="custom_ai_chatbot_bot_name_color" value="<?php echo esc_attr( $bot_name_color ); ?>" class="my-color-field" data-default-color="#000000" />
              <p>
                <?php esc_html_e( 'Select the color for the bot name.', 'botshido' ); ?>
              </p></td>
          </tr>
          <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Bot Message Text Color', 'botshido' ); ?></th>
            <td><?php $bot_text_color = ninjaibot_get_option_value( 'custom_ai_chatbot_bot_text_color', '#000000' ); ?>
              <input type="text" name="custom_ai_chatbot_bot_text_color" value="<?php echo esc_attr( $bot_text_color ); ?>" class="my-color-field" data-default-color="#000000" />
              <p>
                <?php esc_html_e( 'Select the text color for the bot messages.', 'botshido' ); ?>
              </p></td>
          </tr>
          <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Bot Message Background Color', 'botshido' ); ?></th>
            <td><?php $bot_message_bg_color = ninjaibot_get_option_value( 'custom_ai_chatbot_bot_message_bg_color', '#f1f1f1' ); ?>
              <input type="text" name="custom_ai_chatbot_bot_message_bg_color" value="<?php echo esc_attr( $bot_message_bg_color ); ?>" class="my-color-field" data-default-color="#f1f1f1" />
              <p>
                <?php esc_html_e( 'Select the background color for the bot messages.', 'botshido' ); ?>
              </p></td>
          </tr>
          <!-- Visitor Settings -->
          <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Visitor Name', 'botshido' ); ?></th>
            <td><?php $user_name = get_option( 'custom_ai_chatbot_user_name', __( 'You', 'botshido' ) ); ?>
              <input type="text" name="custom_ai_chatbot_user_name" value="<?php echo esc_attr( $user_name ); ?>" size="50" />
              <p>
                <?php esc_html_e( 'Enter the generic visitor name.', 'botshido' ); ?>
              </p></td>
          </tr>
          <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Visitor Name Color', 'botshido' ); ?></th>
            <td><?php $user_name_color = ninjaibot_get_option_value( 'custom_ai_chatbot_user_name_color', '#000000' ); ?>
              <input type="text" name="custom_ai_chatbot_user_name_color" value="<?php echo esc_attr( $user_name_color ); ?>" class="my-color-field" data-default-color="#000000" />
              <p>
                <?php esc_html_e( 'Select the color for the visitor name.', 'botshido' ); ?>
              </p></td>
          </tr>
          <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Visitor Message Text Color', 'botshido' ); ?></th>
            <td><?php $user_text_color = ninjaibot_get_option_value( 'custom_ai_chatbot_user_text_color', '#ffffff' ); ?>
              <input type="text" name="custom_ai_chatbot_user_text_color" value="<?php echo esc_attr( $user_text_color ); ?>" class="my-color-field" data-default-color="#ffffff" />
              <p>
                <?php esc_html_e( 'Select the text color for the visitor messages.', 'botshido' ); ?>
              </p></td>
          </tr>
          <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Visitor Message Background Color', 'botshido' ); ?></th>
            <td><?php $user_message_bg_color = ninjaibot_get_option_value( 'custom_ai_chatbot_user_message_bg_color', '#0073aa' ); ?>
              <input type="text" name="custom_ai_chatbot_user_message_bg_color" value="<?php echo esc_attr( $user_message_bg_color ); ?>" class="my-color-field" data-default-color="#0073aa" />
              <p>
                <?php esc_html_e( 'Select the background color for the visitor messages.', 'botshido' ); ?>
              </p></td>
          </tr>
          <!-- Input Placeholder -->
          <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Input Placeholder', 'botshido' ); ?></th>
            <td><?php $input_placeholder = get_option( 'custom_ai_chatbot_input_placeholder', __( 'Type a message...', 'botshido' ) ); ?>
              <input type="text" name="custom_ai_chatbot_input_placeholder" value="<?php echo esc_attr( $input_placeholder ); ?>" size="50" />
              <p>
                <?php esc_html_e( 'Text to display as input placeholder.', 'botshido' ); ?>
              </p></td>
          </tr>
          
        </table>
      </fieldset>
      
      <!-- SEZIONE: Comportamento -->
      <fieldset>
        <legend>
        <?php esc_html_e( 'Behavior', 'botshido' ); ?>
        </legend>
        <table class="form-table">
          <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Enable Typing Indicator', 'botshido' ); ?></th>
            <td><?php $typing_indicator_enabled = get_option('custom_ai_chatbot_typing_indicator_enabled', 1); ?>
              <input type="checkbox" name="custom_ai_chatbot_typing_indicator_enabled" value="1" <?php checked(1, $typing_indicator_enabled, true); ?> />
              <p>
                <?php esc_html_e( 'Show an indicator while the bot is typing.', 'botshido' ); ?>
              </p></td>
          </tr>
          <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Enable Sound Notifications', 'botshido' ); ?></th>
            <td><?php $sound_notifications_enabled = get_option('custom_ai_chatbot_sound_notifications_enabled', 1); ?>
              <input type="checkbox" name="custom_ai_chatbot_sound_notifications_enabled" value="1" <?php checked(1, $sound_notifications_enabled, true); ?> />
              <p>
                <?php esc_html_e( 'Play a sound when the bot responds.', 'botshido' ); ?>
              </p></td>
          </tr>
          <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Notification Sound File', 'botshido' ); ?></th>
            <td><?php $notification_sound = get_option('custom_ai_chatbot_notification_sound', NINJAIBOT_PLUGIN_URL . 'assets/public/sounds/notification.mp3'); ?>
              <input type="text" id="custom_ai_chatbot_notification_sound" name="custom_ai_chatbot_notification_sound" value="<?php echo esc_attr( $notification_sound ); ?>" size="50" />
              <input type="button" id="upload_notification_sound_button" class="button" value="<?php esc_attr_e( 'Upload Audio', 'botshido' ); ?>" />
              <p>
                <?php esc_html_e( 'Upload a custom audio file for notifications.', 'botshido' ); ?>
              </p></td>
          </tr>
          <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Show Botshido Logo in Footer', 'botshido' ); ?></th>
            <td><input type="checkbox" name="custom_ai_chatbot_show_logo" value="1" <?php checked(1, get_option( 'custom_ai_chatbot_show_logo', 0 ), true); ?> />
              <p>
                <?php esc_html_e( 'Display the Botshido logo in the footer area.', 'botshido' ); ?>
              </p></td>
          </tr>
        </table>
      </fieldset>
      
      <!-- SEZIONE: Animazioni -->
      <fieldset>
        <legend>
        <?php esc_html_e( 'Animations', 'botshido' ); ?>
        </legend>
        <table class="form-table">
          <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Enable FAB Icon Animation', 'botshido' ); ?></th>
            <td><?php $fab_animation_enabled = get_option('custom_ai_chatbot_fab_animation_enabled', 0); ?>
              <input type="checkbox" name="custom_ai_chatbot_fab_animation_enabled" value="1" <?php checked(1, $fab_animation_enabled, true); ?> />
              <p>
                <?php esc_html_e( 'Enable animation for the FAB icon.', 'botshido' ); ?>
              </p></td>
          </tr>
          <tr valign="top" class="fab-animation-type-row">
            <th scope="row"><?php esc_html_e( 'FAB Icon Animation Type', 'botshido' ); ?></th>
            <td><?php $fab_animation_type = get_option('custom_ai_chatbot_fab_animation_type', 'intermittent'); ?>
              <select name="custom_ai_chatbot_fab_animation_type">
                <option value="continuous" <?php selected($fab_animation_type, 'continuous'); ?>>
                <?php esc_html_e( 'Continuous (Pulse)', 'botshido' ); ?>
                </option>
                <option value="intermittent" <?php selected($fab_animation_type, 'intermittent'); ?>>
                <?php esc_html_e( 'Intermittent (Pulse)', 'botshido' ); ?>
                </option>
                <option value="move" <?php selected($fab_animation_type, 'move'); ?>>
                <?php esc_html_e( 'Movement (Swing)', 'botshido' ); ?>
                </option>
                <option value="bounce" <?php selected($fab_animation_type, 'bounce'); ?>>
                <?php esc_html_e( 'Bounce', 'botshido' ); ?>
                </option>
<option value="heartbeat" <?php selected($fab_animation_type, 'heartbeat'); ?>>
                <?php esc_html_e( 'Heartbeat', 'botshido' ); ?>
                </option>
                <option value="wobble" <?php selected($fab_animation_type, 'wobble'); ?>>
                <?php esc_html_e( 'Wobble', 'botshido' ); ?>
                </option>
                <option value="swing" <?php selected($fab_animation_type, 'swing'); ?>>
                <?php esc_html_e( 'Swing', 'botshido' ); ?>
                </option>
                <option value="flash" <?php selected($fab_animation_type, 'flash'); ?>>
                <?php esc_html_e( 'Flash', 'botshido' ); ?>
                </option>
                <option value="tada" <?php selected($fab_animation_type, 'tada'); ?>>
                <?php esc_html_e( 'Tada', 'botshido' ); ?>
                </option>
              </select>
              <p>
                <?php esc_html_e( 'Choose the animation type for the FAB icon.', 'botshido' ); ?>
              </p></td>
          </tr>
        </table>
      </fieldset>
      
      <!-- SEZIONE: Apertura Automatica -->
      <fieldset>
        <legend>
        <?php esc_html_e( 'Teaser Bubble', 'botshido' ); ?>
        </legend>
        <table class="form-table">
          <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Enable Teaser Bubble', 'botshido' ); ?></th>
            <td><?php $auto_open_enabled = get_option('custom_ai_chatbot_auto_open_enabled', 0); ?>
              <input type="checkbox" name="custom_ai_chatbot_auto_open_enabled" value="1" <?php checked(1, $auto_open_enabled, true); ?> />
              <p>
                <?php esc_html_e( 'Show a small opening bubble near FAB before the chat is opened.', 'botshido' ); ?>
              </p></td>
          </tr>
          <!-- Questa riga verra nascosta se l'apertura automatica non e abilitata. -->
          <tr valign="top" class="auto-open-delay">
            <th scope="row"><?php esc_html_e( 'Seconds Before Teaser Bubble', 'botshido' ); ?></th>
            <td><?php $auto_open_delay = get_option('custom_ai_chatbot_auto_open_delay', 10); ?>
              <input type="number" name="custom_ai_chatbot_auto_open_delay" value="<?php echo esc_attr($auto_open_delay); ?>" min="1" />
              <p>
                <?php esc_html_e( 'Set the delay before showing the teaser bubble near the FAB.', 'botshido' ); ?>
              </p></td>
          </tr>
        </table>
      </fieldset>
      <!-- SEZIONE: Messaggi di Apertura -->
      <fieldset>
        <legend>
        <?php esc_html_e( 'Opening Messages', 'botshido' ); ?>
        </legend>
        <?php if ( ninjaibot_has_pro() ) : ?>
          <p><?php esc_html_e( 'These are alternative greetings: the widget shows one at a time, not all three in sequence. Leave unused fields empty; clear all three to remove the greeting.', 'botshido' ); ?></p>
        <?php endif; ?>
        <p><?php esc_html_e( 'These messages are used by the teaser bubble before the chat window is opened.', 'botshido' ); ?></p>
        <p><?php esc_html_e( 'State in the first sentence that this is an AI assistant, for example "Hi! I am Ninji, the AI assistant of this website." The AI Disclaimer link in the chat footer is only the detailed version.', 'botshido' ); ?></p>
        <?php
        $ninjaibot_has_opening_message = false;
        foreach ( array( 1, 2, 3 ) as $ninjaibot_slot ) {
          if ( '' !== trim( (string) get_option( 'custom_ai_chatbot_opening_message_' . $ninjaibot_slot, '' ) ) ) {
            $ninjaibot_has_opening_message = true;
            break;
          }
        }
        if ( ! $ninjaibot_has_opening_message ) :
          ?>
          <div class="notice notice-warning inline"><p><?php esc_html_e( 'There is no opening message, so nothing in the chat tells visitors that they are talking to an AI. The AI Disclaimer link in the footer is not enough on its own: add an opening message that says it.', 'botshido' ); ?></p></div>
        <?php endif; ?>
        <table class="form-table">
          <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Opening Message 1', 'botshido' ); ?></th>
            <td><?php $opening_message_1 = get_option( 'custom_ai_chatbot_opening_message_1', '' ); ?>
              <input type="text" name="custom_ai_chatbot_opening_message_1" value="<?php echo esc_attr( $opening_message_1 ); ?>" size="50" />
            </td>
          </tr>
          <?php if ( file_exists( __DIR__ . '/partials/appearance-openers-ab__premium_only.php' ) ) : ?>
            <?php include __DIR__ . '/partials/appearance-openers-ab__premium_only.php'; ?>
          <?php else : ?>
          <tr valign="top">
            <td colspan="2">
              <?php
              // Keep greetings 2-3 and the rotation mode saved under Pro: the
              // settings form would otherwise store them as empty on save.
              foreach ( array( 'custom_ai_chatbot_opening_message_2', 'custom_ai_chatbot_opening_message_3', 'custom_ai_chatbot_opening_message_mode' ) as $ninjaibot_kept_option ) :
                ?>
                <input type="hidden" name="<?php echo esc_attr( $ninjaibot_kept_option ); ?>" value="<?php echo esc_attr( (string) get_option( $ninjaibot_kept_option, '' ) ); ?>" />
              <?php endforeach; ?>
              <?php ninjaibot_render_pro_upsell( __( 'A/B test your opening message', 'botshido' ), __( 'Add up to three greetings: Botshido rotates them and Analytics shows which one gets more chats and leads.', 'botshido' ) ); ?>
            </td>
          </tr>
          <?php endif; ?>
        </table>
      </fieldset>
      <?php submit_button(); ?>
    </form>
  </div>
  
  <!-- Dynamic Preview -->
  <div class="ninjaibot-chatbot-preview" id="ninjaibot-preview-panel">
    <h2><?php esc_html_e( 'Chatbot Preview', 'botshido' ); ?></h2>
    <div id="chatbot-preview">
      <?php
      $preview_side_avatar = get_option( 'custom_ai_chatbot_side_avatar', '' );
      $preview_side_avatar_src = ! empty( $preview_side_avatar )
        ? $preview_side_avatar
        : NINJAIBOT_PLUGIN_URL . 'assets/public/images/side-avatar.webp';
      $preview_side_avatar_enabled = (bool) get_option( 'custom_ai_chatbot_side_avatar_enabled', 1 );
      ?>
      <div id="ninjaibot-modal" class="<?php echo $preview_side_avatar_enabled ? 'with-avatar' : ''; ?>" style="display: block;">
        <!-- Side Avatar: always rendered in preview so JS updatePreview() can find the element -->
        <img id="ninjaibot-side-avatar" src="<?php echo esc_url( $preview_side_avatar_src ); ?>" alt="<?php echo esc_attr__( 'Avatar', 'botshido' ); ?>"<?php echo $preview_side_avatar_enabled ? '' : ' style="display: none;"'; ?> />
        <div id="ninjaibot-header">
          <?php
          // Topbar icon: always rendered in preview so JS updatePreview() can find the element.
          // Empty values fall back to the default asset, same as the frontend template.
          $preview_default_topbar_icon = NINJAIBOT_PLUGIN_URL . 'assets/public/images/chat-icon.webp';
          $preview_topbar_icon         = (string) get_option( 'custom_ai_chatbot_topbar_icon', $preview_default_topbar_icon );
          if ( '' === $preview_topbar_icon ) {
            $preview_topbar_icon = $preview_default_topbar_icon;
          }
          ?>
          <img id="ninjaibot-topbar-icon" src="<?php echo esc_url( $preview_topbar_icon ); ?>" alt="<?php echo esc_attr__( 'Icon', 'botshido' ); ?>" width="32" height="32">
          <h2 id="ninjaibot-title"><?php echo esc_html( get_option( 'custom_ai_chatbot_title', __( 'Chatbot', 'botshido' ) ) ); ?></h2>
        </div>
        <div id="ninjaibot-body">
          <div id="ninjaibot-chat-window">
            <div class="ninjaibot-chat-message ninjaibot-bot-message">
              <div class="ninjaibot-message-header"> <img src="<?php echo esc_url( get_option( 'custom_ai_chatbot_bot_avatar', NINJAIBOT_PLUGIN_URL . 'assets/public/images/bot-avatar.webp' ) ); ?>" class="ninjaibot-avatar"> <strong class="ninjaibot-message-name"><?php echo esc_html( get_option( 'custom_ai_chatbot_bot_name', __( 'Bot', 'botshido' ) ) ); ?></strong> </div>
              <?php
              // Show the first configured greeting, as visitors will see it;
              // fall back to a sample line when no greeting is set.
              $preview_greeting = '';
              foreach ( array( 1, 2, 3 ) as $preview_slot ) {
                $preview_greeting = trim( (string) get_option( 'custom_ai_chatbot_opening_message_' . $preview_slot, '' ) );
                if ( '' !== $preview_greeting ) {
                  break;
                }
              }
              $preview_sample = __( 'Hello! How can I assist you?', 'botshido' );
              ?>
              <p class="ninjaibot-preview-greeting" data-sample="<?php echo esc_attr( $preview_sample ); ?>"><?php echo esc_html( '' !== $preview_greeting ? $preview_greeting : $preview_sample ); ?></p>
            </div>
            <div class="ninjaibot-chat-message ninjaibot-user-message">
              <div class="ninjaibot-message-header"> <strong class="ninjaibot-message-name"><?php echo esc_html( get_option( 'custom_ai_chatbot_user_name', __( 'You', 'botshido' ) ) ); ?></strong> <img src="<?php echo esc_url( get_option( 'custom_ai_chatbot_user_avatar', NINJAIBOT_PLUGIN_URL . 'assets/public/images/user-avatar.webp' ) ); ?>" class="ninjaibot-avatar"> </div>
              <p><?php esc_html_e( 'I am looking for information.', 'botshido' ); ?></p>
            </div>
          </div>
          <div id="ninjaibot-chat-input">
            <input type="text" id="ninjaibot-user-input" placeholder="<?php echo esc_attr( get_option( 'custom_ai_chatbot_input_placeholder', __( 'Type a message...', 'botshido' ) ) ); ?>" disabled>
            <button id="ninjaibot-send-button" disabled aria-label="<?php echo esc_attr__( 'Send', 'botshido' ); ?>"><img src="<?php echo esc_url( NINJAIBOT_PLUGIN_URL . 'assets/public/images/ninjaibot-send.svg' ); ?>" alt="<?php echo esc_attr__( 'Send', 'botshido' ); ?>" /></button>
          </div>
          <?php
          $show_logo = get_option( 'custom_ai_chatbot_show_logo', 0 );
          ?>
          <?php if ( $show_logo ) : ?>
          <div id="ninjaibot-footer">
            <p style="display: flex; align-items: center; justify-content: center; gap: 5px;"> <?php echo esc_html__( 'Powered by', 'botshido' ); ?> <a href="https://botshido.com" target="_blank" title="<?php echo esc_attr__( 'Botshido', 'botshido' ); ?>"> <img src="<?php echo esc_url( NINJAIBOT_PLUGIN_URL . 'assets/public/images/brand.webp' ); ?>" alt="<?php echo esc_attr__( 'Botshido', 'botshido' ); ?>" style="height: 20px;"/> </a> </p>
          </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>

</div>

<!-- Script per gestire la visibilita dei campi. --> 
<?php botshido_inline_open(); ?>
jQuery(document).ready(function($) {
  // Gestione campo di Apertura Automatica
  function toggleAutoOpenDelay() {
    if ($('input[name="custom_ai_chatbot_auto_open_enabled"]').is(':checked')) {
      $('tr.auto-open-delay').show();
    } else {
      $('tr.auto-open-delay').hide();
    }
  }

  // Gestione delle animazioni FAB
  function toggleFABAnimationType() {
    if ($('input[name="custom_ai_chatbot_fab_animation_enabled"]').is(':checked')) {
      $('tr.fab-animation-type-row').show();
    } else {
      $('tr.fab-animation-type-row').hide();
    }
  }

  // Inizializzazione delle funzioni
  toggleAutoOpenDelay();
  toggleFABAnimationType();

  // Event listeners per i cambiamenti
  $('input[name="custom_ai_chatbot_auto_open_enabled"]').on('change', toggleAutoOpenDelay);
  $('input[name="custom_ai_chatbot_fab_animation_enabled"]').on('change', toggleFABAnimationType);
});
<?php botshido_inline_js_close( 'botshido-appearance-js-1' ); ?>






