<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit;
}
?>
<form method="post" action="options.php">
  <?php
  settings_fields( 'custom_ai_chatbot_settings_group_gdpr' );
  echo '<input type="hidden" name="chatbot_id" value="' . esc_attr( (string) ( isset( $this ) && method_exists( $this, 'get_current_chatbot_id' ) ? $this->get_current_chatbot_id() : 0 ) ) . '" />';
  ?>
  <!-- Tab: GDPR Compliance -->
  <table class="form-table">
    <!-- Checkbox to enable GDPR compliance -->
    <tr valign="top">
      <th scope="row"><?php esc_html_e( 'Enable GDPR Compliance', 'botshido' ); ?></th>
      <td><?php $gdpr_enabled = get_option( 'custom_ai_chatbot_gdpr_enabled' ); ?>
        <input type="checkbox" name="custom_ai_chatbot_gdpr_enabled" value="1" <?php checked( 1, $gdpr_enabled, true ); ?> />
        <p><?php esc_html_e( 'Select this option to enable the privacy notice in the chatbot.', 'botshido' ); ?></p></td>
    </tr>
    <!-- Field for the privacy notice message -->
    <tr valign="top">
      <th scope="row"><?php esc_html_e( 'Privacy Notice Message', 'botshido' ); ?></th>
      <td><?php $gdpr_message_default = __( 'Privacy & AI Notice: This chatbot is powered by an AI system. By continuing, you consent to your messages being processed to generate responses. Your data is handled in accordance with our privacy policy. Do not share sensitive personal information (financial, health, or legal details) in the chat.', 'botshido' ); ?>
        <?php $gdpr_message = get_option( 'custom_ai_chatbot_gdpr_message', $gdpr_message_default ); ?>
        <textarea id="custom_ai_chatbot_gdpr_message" name="custom_ai_chatbot_gdpr_message" rows="5" cols="50"><?php echo esc_textarea( $gdpr_message ); ?></textarea>
        <p>
          <button type="button" class="button button-secondary ninjaibot-restore-default"
            data-target="#custom_ai_chatbot_gdpr_message"
            data-default-text="<?php echo esc_attr( $gdpr_message_default ); ?>"
            data-confirm="<?php esc_attr_e( 'Replace the current text with the default privacy notice?', 'botshido' ); ?>"><?php esc_html_e( 'Restore default text', 'botshido' ); ?></button>
        </p>
        <p><?php esc_html_e( 'Modify the privacy notice message to display in the chatbot.', 'botshido' ); ?></p></td>
    </tr>
    <!-- Field for the Privacy Policy URL -->
    <tr valign="top">
      <th scope="row"><?php esc_html_e( 'Privacy Policy URL', 'botshido' ); ?></th>
      <td><?php $gdpr_privacy_url = get_option( 'custom_ai_chatbot_gdpr_privacy_url' ); ?>
        <input type="text" name="custom_ai_chatbot_gdpr_privacy_url" value="<?php echo esc_attr( $gdpr_privacy_url ); ?>" size="50" placeholder="<?php echo esc_attr( home_url( '/privacy-policy/' ) ); ?>" />
        <p><?php esc_html_e( 'Enter the URL of your Privacy Policy.', 'botshido' ); ?></p></td>
    </tr>
    <!-- Field for the consent button text -->
    <tr valign="top">
      <th scope="row"><?php esc_html_e( 'Consent Button Text', 'botshido' ); ?></th>
      <td><?php $gdpr_consent_default = __( 'Accept', 'botshido' ); ?>
        <?php $gdpr_consent_button_text = get_option( 'custom_ai_chatbot_gdpr_consent_button_text', $gdpr_consent_default ); ?>
        <input type="text" name="custom_ai_chatbot_gdpr_consent_button_text" value="<?php echo esc_attr( $gdpr_consent_button_text ); ?>" size="50" placeholder="<?php echo esc_attr( $gdpr_consent_default ); ?>" />
        <p><?php esc_html_e( 'Enter the text to display on the consent button. Default: "Accept".', 'botshido' ); ?></p></td>
    </tr>
    <!-- Field for the decline button text -->
    <tr valign="top">
      <th scope="row"><?php esc_html_e( 'Decline Button Text', 'botshido' ); ?></th>
      <td><?php $gdpr_decline_default = __( 'Decline', 'botshido' ); ?>
        <?php $gdpr_decline_button_text = get_option( 'custom_ai_chatbot_gdpr_decline_button_text', $gdpr_decline_default ); ?>
        <input type="text" name="custom_ai_chatbot_gdpr_decline_button_text" value="<?php echo esc_attr( $gdpr_decline_button_text ); ?>" size="50" placeholder="<?php echo esc_attr( $gdpr_decline_default ); ?>" />
        <p><?php esc_html_e( 'Enter the text to display on the decline button. Default: "Decline".', 'botshido' ); ?></p></td>
    </tr>
    <!-- Login requirement -->
    <tr valign="top">
      <th scope="row"><?php esc_html_e( 'Require Login', 'botshido' ); ?></th>
      <td>
        <?php $require_login = get_option( 'custom_ai_chatbot_require_login', 0 ); ?>
        <input type="checkbox" name="custom_ai_chatbot_require_login" value="1" <?php checked( 1, $require_login, true ); ?> />
        <p><?php esc_html_e( 'When enabled, users who are not logged in will see a login prompt instead of being able to chat.', 'botshido' ); ?></p>
      </td>
    </tr>
    <tr valign="top">
      <th scope="row"><?php esc_html_e( 'Login Required Message', 'botshido' ); ?></th>
      <td>
        <?php
        $login_message_default = __( 'Please log in to use this chatbot.', 'botshido' );
        $login_message = get_option( 'custom_ai_chatbot_login_message', $login_message_default );
        ?>
        <input type="text" name="custom_ai_chatbot_login_message" value="<?php echo esc_attr( $login_message ); ?>" size="60" placeholder="<?php echo esc_attr( $login_message_default ); ?>" />
        <p><?php esc_html_e( 'Message shown to guests when login is required.', 'botshido' ); ?></p>
      </td>
    </tr>
    <tr valign="top">
      <th scope="row"><?php esc_html_e( 'Login Button Text', 'botshido' ); ?></th>
      <td>
        <?php
        $login_btn_default = __( 'Log in', 'botshido' );
        $login_button_text = get_option( 'custom_ai_chatbot_login_button_text', $login_btn_default );
        ?>
        <input type="text" name="custom_ai_chatbot_login_button_text" value="<?php echo esc_attr( $login_button_text ); ?>" size="30" placeholder="<?php echo esc_attr( $login_btn_default ); ?>" />
      </td>
    </tr>
    <!-- Retention period -->
    <tr valign="top">
      <th scope="row"><?php esc_html_e( 'Delete Conversations After (days)', 'botshido' ); ?></th>
          <td><?php $delete_after_days = get_option( 'custom_ai_chatbot_delete_after_days', 90 ); ?>
        <input type="number" name="custom_ai_chatbot_delete_after_days" value="<?php echo esc_attr( $delete_after_days ); ?>" min="1" />
        <p><?php esc_html_e( 'Specify the number of days after which stored conversations will be automatically deleted. Default: 90 days.', 'botshido' ); ?></p></td>
    </tr>
  </table>
  <?php submit_button(); ?>
</form>
