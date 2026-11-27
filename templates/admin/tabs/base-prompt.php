<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit;
}
?>
<form method="post" action="options.php">
  <?php
  settings_fields( 'custom_ai_chatbot_settings_group_base_prompt' );
  echo '<input type="hidden" name="chatbot_id" value="' . esc_attr( (string) ( isset( $this ) && method_exists( $this, 'get_current_chatbot_id' ) ? $this->get_current_chatbot_id() : 0 ) ) . '" />';
  ?>
  <!-- Tab: Base Prompt -->
  <table class="form-table">
    <!-- Field for the base prompt -->
    <tr valign="top">
      <th scope="row"><?php esc_html_e( 'Base Prompt (System Prompt)', 'botshido' ); ?></th>
      <td><?php $base_prompt = get_option( 'custom_ai_chatbot_base_prompt' ); ?>
        <textarea id="custom_ai_chatbot_base_prompt" data-limit-message="<?php /* translators: %d: character limit */ echo esc_attr( sprintf( __( 'Base Prompt exceeds the %d-character limit. This field is sent on every request — keep it concise.', 'botshido' ), 8000 ) ); ?>" name="custom_ai_chatbot_base_prompt" rows="8"><?php echo esc_textarea( $base_prompt ); ?></textarea>
        <p><?php esc_html_e( 'Characters:', 'botshido' ); ?> <span id="base_prompt_char_count">0</span></p>
        <p><?php esc_html_e( 'Instructions and persona for the chatbot. This text is included in every request — keep it concise. Describe the role, tone rules, and any fixed constraints.', 'botshido' ); ?><br>
          <?php esc_html_e( 'Example: "You are a virtual assistant providing technical support to customers."', 'botshido' ); ?><br>
          <?php esc_html_e( 'For factual knowledge (products, FAQs, company info), use the Training Data or Knowledge Base sections instead.', 'botshido' ); ?></p></td>
    </tr>
    <tr valign="top">
      <th scope="row"><?php esc_html_e( 'Temperature', 'botshido' ); ?></th>
      <td><?php $temperature = get_option( 'custom_ai_chatbot_temperature', '0.7' ); ?>
        <input type="number" id="custom_ai_chatbot_temperature" name="custom_ai_chatbot_temperature" value="<?php echo esc_attr( $temperature ); ?>" min="0" max="1" step="0.1">
        <p><?php esc_html_e( 'Controls variation in wording (0–1): lower values favor more consistent answers; higher values allow more variety. Some models manage this automatically and ignore the setting. This does not add knowledge or guarantee accurate answers.', 'botshido' ); ?></p></td>
    </tr>
  </table>
  <?php if ( file_exists( __DIR__ . '/partials/custom-intents__premium_only.php' ) ) : ?>
    <?php include __DIR__ . '/partials/custom-intents__premium_only.php'; ?>
  <?php else : ?>
    <?php
    // Keep custom intents saved under Pro: the settings form would otherwise
    // store them as empty when this tab is saved in the Free build.
    ?>
    <input type="hidden" name="custom_ai_chatbot_custom_intents" value="<?php echo esc_attr( (string) get_option( 'custom_ai_chatbot_custom_intents', '' ) ); ?>" />
  <?php endif; ?>
  <h2><?php esc_html_e( 'Chatbot\'s Tone of Voice', 'botshido' ); ?></h2>
  <p class="description"><?php esc_html_e( 'The center position is neutral. These sliders guide writing style; these sliders take precedence if they conflict with tone instructions in the Base Prompt.', 'botshido' ); ?></p>
  <table class="form-table">
    <!-- Funny vs. Serious -->
    <tr valign="top">
      <th scope="row"><?php esc_html_e( 'Funny vs. Serious', 'botshido' ); ?></th>
      <td><?php $tone_funny_serious = intval( get_option( 'custom_ai_chatbot_tone_funny_serious', 0 ) ); ?>
        <div class="tone-slider" style="max-width: 500px;"> <span><?php esc_html_e( 'Funny', 'botshido' ); ?></span>
          <input type="range" name="custom_ai_chatbot_tone_funny_serious" min="-1" max="1" value="<?php echo esc_attr( $tone_funny_serious ); ?>" step="1">
          <span><?php esc_html_e( 'Serious', 'botshido' ); ?></span> </div></td>
    </tr>
    <!-- Formal vs. Casual -->
    <tr valign="top">
      <th scope="row"><?php esc_html_e( 'Formal vs. Casual', 'botshido' ); ?></th>
      <td><?php $tone_formal_casual = intval( get_option( 'custom_ai_chatbot_tone_formal_casual', 0 ) ); ?>
        <div class="tone-slider" style="max-width: 500px;"> <span><?php esc_html_e( 'Formal', 'botshido' ); ?></span>
          <input type="range" name="custom_ai_chatbot_tone_formal_casual" min="-1" max="1" value="<?php echo esc_attr( $tone_formal_casual ); ?>" step="1">
          <span><?php esc_html_e( 'Casual', 'botshido' ); ?></span> </div></td>
    </tr>
    <!-- Respectful vs. Irreverent -->
    <tr valign="top">
      <th scope="row"><?php esc_html_e( 'Respectful vs. Irreverent', 'botshido' ); ?></th>
      <td><?php $tone_respectful_irreverent = intval( get_option( 'custom_ai_chatbot_tone_respectful_irreverent', 0 ) ); ?>
        <div class="tone-slider" style="max-width: 500px;"> <span><?php esc_html_e( 'Respectful', 'botshido' ); ?></span>
          <input type="range" name="custom_ai_chatbot_tone_respectful_irreverent" min="-1" max="1" value="<?php echo esc_attr( $tone_respectful_irreverent ); ?>" step="1">
          <span><?php esc_html_e( 'Irreverent', 'botshido' ); ?></span> </div></td>
    </tr>
    <!-- Enthusiastic vs. Matter-of-fact -->
    <tr valign="top">
      <th scope="row"><?php esc_html_e( 'Enthusiastic vs. Matter-of-fact', 'botshido' ); ?></th>
      <td><?php $tone_enthusiastic_matteroffact = intval( get_option( 'custom_ai_chatbot_tone_enthusiastic_matteroffact', 0 ) ); ?>
        <div class="tone-slider" style="max-width: 500px;"> <span><?php esc_html_e( 'Enthusiastic', 'botshido' ); ?></span>
          <input type="range" name="custom_ai_chatbot_tone_enthusiastic_matteroffact" min="-1" max="1" value="<?php echo esc_attr( $tone_enthusiastic_matteroffact ); ?>" step="1">
          <span><?php esc_html_e( 'Matter-of-fact', 'botshido' ); ?></span> </div></td>
    </tr>
  </table>
  <div id="ninjaibot-tone-preview" class="notice notice-info inline" style="padding: 10px 12px; margin: 12px 0;">
    <p style="margin:0 0 6px;"><strong><?php esc_html_e( 'Tone Preview', 'botshido' ); ?></strong> &mdash; <?php esc_html_e( 'your assistant will sound:', 'botshido' ); ?></p>
    <ul style="margin:0; padding-left:18px;">
      <li><?php esc_html_e( 'Humor:', 'botshido' ); ?> <strong id="tone-preview-funny-serious" data-negative="<?php esc_attr_e( 'Funny', 'botshido' ); ?>" data-positive="<?php esc_attr_e( 'Serious', 'botshido' ); ?>" data-neutral="<?php esc_attr_e( 'Balanced', 'botshido' ); ?>"><?php esc_html_e( 'Balanced', 'botshido' ); ?></strong></li>
      <li><?php esc_html_e( 'Formality:', 'botshido' ); ?> <strong id="tone-preview-formal-casual" data-negative="<?php esc_attr_e( 'Formal', 'botshido' ); ?>" data-positive="<?php esc_attr_e( 'Casual', 'botshido' ); ?>" data-neutral="<?php esc_attr_e( 'Balanced', 'botshido' ); ?>"><?php esc_html_e( 'Balanced', 'botshido' ); ?></strong></li>
      <li><?php esc_html_e( 'Attitude:', 'botshido' ); ?> <strong id="tone-preview-respectful-irreverent" data-negative="<?php esc_attr_e( 'Respectful', 'botshido' ); ?>" data-positive="<?php esc_attr_e( 'Irreverent', 'botshido' ); ?>" data-neutral="<?php esc_attr_e( 'Balanced', 'botshido' ); ?>"><?php esc_html_e( 'Balanced', 'botshido' ); ?></strong></li>
      <li><?php esc_html_e( 'Energy:', 'botshido' ); ?> <strong id="tone-preview-enthusiastic-matteroffact" data-negative="<?php esc_attr_e( 'Enthusiastic', 'botshido' ); ?>" data-positive="<?php esc_attr_e( 'Matter-of-fact', 'botshido' ); ?>" data-neutral="<?php esc_attr_e( 'Balanced', 'botshido' ); ?>"><?php esc_html_e( 'Balanced', 'botshido' ); ?></strong></li>
    </ul>
  </div>
  <?php submit_button(); ?>
</form>
