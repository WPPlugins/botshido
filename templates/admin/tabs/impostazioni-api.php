<?php
if ( !defined( 'ABSPATH' ) ) {
  exit;
}
?>
<div class="ninjaibot-settings-content"> 
<?php
$embedding_configuration_warning = class_exists( 'NinjaiBot_Embedding_Service' )
  ? NinjaiBot_Embedding_Service::get_configuration_warning( isset( $this ) && method_exists( $this, 'get_current_chatbot_id' ) ? $this->get_current_chatbot_id() : 0 ) : '';
if ( '' !== $embedding_configuration_warning ) : ?>
  <div class="notice notice-warning inline ninjaibot-embedding-warning" role="status">
    <p><?php echo esc_html( $embedding_configuration_warning ); ?></p>
  </div>
<?php endif; ?>
  <!-- Page Content -->
  <form method="post" action="options.php">
    <?php
    settings_fields( 'custom_ai_chatbot_settings_group_api' );
    echo '<input type="hidden" name="chatbot_id" value="' . esc_attr( (string) ( isset( $this ) && method_exists( $this, 'get_current_chatbot_id' ) ? $this->get_current_chatbot_id() : 0 ) ) . '" />';
    ?>
    <!-- Tab: API Settings -->
    <table class="form-table ninjaibot-api-table">
      <?php
      $selected_provider = get_option( 'custom_ai_chatbot_provider', 'openai' );
      $openai_api_key = (string) get_option( 'ninjaibot_openai_api_key', '' );
      $mistral_api_key = (string) get_option( 'ninjaibot_mistral_api_key', '' );
      $anthropic_api_key = (string) get_option( 'ninjaibot_anthropic_api_key', '' );
      $grok_api_key = (string) get_option( 'ninjaibot_grok_api_key', '' );
      $openai_constant_key = defined( 'NINJAIBOT_OPENAI_API_KEY' ) ? trim( (string) NINJAIBOT_OPENAI_API_KEY ) : '';
      $mistral_constant_key = defined( 'NINJAIBOT_MISTRAL_API_KEY' ) ? trim( (string) NINJAIBOT_MISTRAL_API_KEY ) : '';
      $anthropic_constant_key = defined( 'NINJAIBOT_ANTHROPIC_API_KEY' ) ? trim( (string) NINJAIBOT_ANTHROPIC_API_KEY ) : '';
      $grok_constant_key = defined( 'NINJAIBOT_GROK_API_KEY' ) ? trim( (string) NINJAIBOT_GROK_API_KEY ) : '';
      $selected_openai_model = get_option( 'custom_ai_chatbot_model_openai', get_option( 'custom_ai_chatbot_model', 'gpt-6-luna' ) );
      $selected_mistral_model = get_option( 'custom_ai_chatbot_model_mistral', 'mistral-small-latest' );
      $selected_anthropic_model = get_option( 'custom_ai_chatbot_model_anthropic', 'claude-sonnet-5-5' );
      $selected_grok_model = get_option( 'custom_ai_chatbot_model_grok', 'grok-4.7' );

      $mask_key = function( $key ) {
        $key = trim( (string) $key );
        if ( '' === $key ) {
          return '';
        }
        $len = strlen( $key );
        if ( $len <= 8 ) {
          return str_repeat( '*', $len );
        }
        return substr( $key, 0, 4 ) . str_repeat( '*', max( 0, $len - 8 ) ) . substr( $key, -4 );
      };

      $openai_masked    = '' !== $openai_constant_key    ? __( 'Managed via NINJAIBOT_OPENAI_API_KEY', 'botshido' )    : $mask_key( $openai_api_key );
      $mistral_masked   = '' !== $mistral_constant_key   ? __( 'Managed via NINJAIBOT_MISTRAL_API_KEY', 'botshido' )   : $mask_key( $mistral_api_key );
      $anthropic_masked = '' !== $anthropic_constant_key ? __( 'Managed via NINJAIBOT_ANTHROPIC_API_KEY', 'botshido' ) : $mask_key( $anthropic_api_key );
      $grok_masked      = '' !== $grok_constant_key      ? __( 'Managed via NINJAIBOT_GROK_API_KEY', 'botshido' )      : $mask_key( $grok_api_key );
      ?>
      <tr class="ninjaibot-section-title"><td colspan="2"><?php esc_html_e( 'Core Settings', 'botshido' ); ?></td></tr>
      <tr valign="top" class="ninjaibot-section-row">
        <th scope="row"><?php esc_html_e( 'LLM Provider', 'botshido' ); ?></th>
        <td>
          <select name="custom_ai_chatbot_provider" id="custom_ai_chatbot_provider">
            <option value="openai" <?php selected( $selected_provider, 'openai' ); ?>>OpenAI</option>
            <option value="mistral" <?php selected( $selected_provider, 'mistral' ); ?>>Mistral AI</option>
            <option value="anthropic" <?php selected( $selected_provider, 'anthropic' ); ?>>Anthropic (Claude)</option>
            <option value="grok" <?php selected( $selected_provider, 'grok' ); ?>>xAI (Grok)</option>
          </select>
          <p class="description"><?php esc_html_e( 'Choose the active provider for runtime requests. Test connection checks authentication; Test selected model sends a short AI request and may incur a small API charge.', 'botshido' ); ?></p>
          <p class="description">
            <?php esc_html_e( 'Do not have an API key yet?', 'botshido' ); ?>
            <a href="<?php echo esc_url( ninjaibot_docs_url( 'start/api-keys-costs/' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Step-by-step guide: get an API key and understand the costs', 'botshido' ); ?></a>
          </p>
        </td>
      </tr>

      <tr class="ninjaibot-section-title"><td colspan="2"><?php esc_html_e( 'API Credentials', 'botshido' ); ?></td></tr>
      <tr valign="top" class="ninjaibot-provider-row ninjaibot-section-row" data-provider="openai">
        <th scope="row"><?php esc_html_e( 'OpenAI API Key', 'botshido' ); ?></th>
        <td>
          <input
            type="password"
            id="ninjaibot_openai_api_key"
            name="ninjaibot_openai_api_key"
            value=""
            placeholder="<?php echo esc_attr( $openai_masked ); ?>"
            size="50"
            autocomplete="new-password"
          />
          <button type="button" class="button ninjaibot-test-key" data-provider="openai" data-key-field="ninjaibot_openai_api_key"><?php esc_html_e( 'Test connection', 'botshido' ); ?></button>
          <button type="button" class="button ninjaibot-test-key" data-test-mode="chat" data-provider="openai" data-key-field="ninjaibot_openai_api_key"><?php esc_html_e( 'Test selected model', 'botshido' ); ?></button>
          <span class="ninjaibot-test-key-status" aria-live="polite"></span>
          <p class="description"><?php esc_html_e( 'Key is hidden by default. Leave empty to keep the existing key unchanged.', 'botshido' ); ?></p>
          <?php if ( '' !== $openai_constant_key ) : ?>
            <p class="description"><?php esc_html_e( 'This site is using the OpenAI key from a PHP constant, so admin edits here are ignored.', 'botshido' ); ?></p>
          <?php endif; ?>
        </td>
      </tr>

      <tr valign="top" class="ninjaibot-provider-row ninjaibot-section-row" data-provider="mistral">
        <th scope="row"><?php esc_html_e( 'Mistral API Key', 'botshido' ); ?></th>
        <td>
          <input
            type="password"
            id="ninjaibot_mistral_api_key"
            name="ninjaibot_mistral_api_key"
            value=""
            placeholder="<?php echo esc_attr( $mistral_masked ); ?>"
            size="50"
            autocomplete="new-password"
          />
          <button type="button" class="button ninjaibot-test-key" data-provider="mistral" data-key-field="ninjaibot_mistral_api_key"><?php esc_html_e( 'Test connection', 'botshido' ); ?></button>
          <button type="button" class="button ninjaibot-test-key" data-test-mode="chat" data-provider="mistral" data-key-field="ninjaibot_mistral_api_key"><?php esc_html_e( 'Test selected model', 'botshido' ); ?></button>
          <span class="ninjaibot-test-key-status" aria-live="polite"></span>
          <p class="description"><?php esc_html_e( 'Key is hidden by default. Leave empty to keep the existing key unchanged.', 'botshido' ); ?></p>
          <?php if ( '' !== $mistral_constant_key ) : ?>
            <p class="description"><?php esc_html_e( 'This site is using the Mistral key from a PHP constant, so admin edits here are ignored.', 'botshido' ); ?></p>
          <?php endif; ?>
        </td>
      </tr>

      <tr valign="top" class="ninjaibot-provider-row ninjaibot-section-row" data-provider="anthropic">
        <th scope="row"><?php esc_html_e( 'Anthropic API Key', 'botshido' ); ?></th>
        <td>
          <input
            type="password"
            id="ninjaibot_anthropic_api_key"
            name="ninjaibot_anthropic_api_key"
            value=""
            placeholder="<?php echo esc_attr( $anthropic_masked ); ?>"
            size="50"
            autocomplete="new-password"
          />
          <button type="button" class="button ninjaibot-test-key" data-provider="anthropic" data-key-field="ninjaibot_anthropic_api_key"><?php esc_html_e( 'Test connection', 'botshido' ); ?></button>
          <button type="button" class="button ninjaibot-test-key" data-test-mode="chat" data-provider="anthropic" data-key-field="ninjaibot_anthropic_api_key"><?php esc_html_e( 'Test selected model', 'botshido' ); ?></button>
          <span class="ninjaibot-test-key-status" aria-live="polite"></span>
          <p class="description"><?php esc_html_e( 'Key is hidden by default. Leave empty to keep the existing key unchanged.', 'botshido' ); ?></p>
          <?php if ( '' !== $anthropic_constant_key ) : ?>
            <p class="description"><?php esc_html_e( 'This site is using the Anthropic key from a PHP constant, so admin edits here are ignored.', 'botshido' ); ?></p>
          <?php endif; ?>
        </td>
      </tr>

      <tr valign="top" class="ninjaibot-provider-row ninjaibot-section-row" data-provider="grok">
        <th scope="row"><?php esc_html_e( 'xAI API Key', 'botshido' ); ?></th>
        <td>
          <input
            type="password"
            id="ninjaibot_grok_api_key"
            name="ninjaibot_grok_api_key"
            value=""
            placeholder="<?php echo esc_attr( $grok_masked ); ?>"
            size="50"
            autocomplete="new-password"
          />
          <button type="button" class="button ninjaibot-test-key" data-provider="grok" data-key-field="ninjaibot_grok_api_key"><?php esc_html_e( 'Test connection', 'botshido' ); ?></button>
          <button type="button" class="button ninjaibot-test-key" data-test-mode="chat" data-provider="grok" data-key-field="ninjaibot_grok_api_key"><?php esc_html_e( 'Test selected model', 'botshido' ); ?></button>
          <span class="ninjaibot-test-key-status" aria-live="polite"></span>
          <p class="description"><?php esc_html_e( 'Key is hidden by default. Leave empty to keep the existing key unchanged.', 'botshido' ); ?></p>
          <?php if ( '' !== $grok_constant_key ) : ?>
            <p class="description"><?php esc_html_e( 'This site is using the xAI key from a PHP constant, so admin edits here are ignored.', 'botshido' ); ?></p>
          <?php endif; ?>
        </td>
      </tr>

      <tr class="ninjaibot-section-title"><td colspan="2"><?php esc_html_e( 'Model Selection', 'botshido' ); ?></td></tr>
      <tr valign="top" class="ninjaibot-provider-row ninjaibot-section-row" data-provider="openai">
        <th scope="row"><?php esc_html_e( 'OpenAI Model', 'botshido' ); ?></th>
        <td>
          <?php $provider_models = ninjaibot_get_provider_model_options()['openai'] ?? array(); ?>
          <select name="custom_ai_chatbot_model_openai">
            <?php if ( ! in_array( $selected_openai_model, $provider_models, true ) && '' !== (string) $selected_openai_model ) : ?>
              <option value="<?php echo esc_attr( $selected_openai_model ); ?>" selected><?php echo esc_html( $selected_openai_model . ' — ' . __( 'Saved model; check availability', 'botshido' ) ); ?></option>
            <?php endif; ?>
            <?php foreach ( $provider_models as $provider_model ) : ?>
              <option value="<?php echo esc_attr( $provider_model ); ?>" <?php selected( $selected_openai_model, $provider_model ); ?>><?php echo esc_html( $provider_model ); ?></option>
            <?php endforeach; ?>
          </select>
          <p class="description"><?php esc_html_e( 'Availability and pricing depend on your provider account. Saved model selections are preserved.', 'botshido' ); ?></p>
        </td>
      </tr>

      <tr valign="top" class="ninjaibot-provider-row ninjaibot-section-row" data-provider="mistral">
        <th scope="row"><?php esc_html_e( 'Mistral Model', 'botshido' ); ?></th>
        <td>
          <?php $provider_models = ninjaibot_get_provider_model_options()['mistral'] ?? array(); ?>
          <select name="custom_ai_chatbot_model_mistral">
            <?php if ( ! in_array( $selected_mistral_model, $provider_models, true ) && '' !== (string) $selected_mistral_model ) : ?>
              <option value="<?php echo esc_attr( $selected_mistral_model ); ?>" selected><?php echo esc_html( $selected_mistral_model . ' — ' . __( 'Saved model; check availability', 'botshido' ) ); ?></option>
            <?php endif; ?>
            <?php foreach ( $provider_models as $provider_model ) : ?>
              <option value="<?php echo esc_attr( $provider_model ); ?>" <?php selected( $selected_mistral_model, $provider_model ); ?>><?php echo esc_html( $provider_model ); ?></option>
            <?php endforeach; ?>
          </select>
          <p class="description"><?php esc_html_e( 'Availability and pricing depend on your provider account. Saved model selections are preserved.', 'botshido' ); ?></p>
        </td>
      </tr>

      <tr valign="top" class="ninjaibot-provider-row ninjaibot-section-row" data-provider="anthropic">
        <th scope="row"><?php esc_html_e( 'Anthropic Model', 'botshido' ); ?></th>
        <td>
          <?php $provider_models = ninjaibot_get_provider_model_options()['anthropic'] ?? array(); ?>
          <select name="custom_ai_chatbot_model_anthropic">
            <?php if ( ! in_array( $selected_anthropic_model, $provider_models, true ) && '' !== (string) $selected_anthropic_model ) : ?>
              <option value="<?php echo esc_attr( $selected_anthropic_model ); ?>" selected><?php echo esc_html( $selected_anthropic_model . ' — ' . __( 'Saved model; check availability', 'botshido' ) ); ?></option>
            <?php endif; ?>
            <?php foreach ( $provider_models as $provider_model ) : ?>
              <option value="<?php echo esc_attr( $provider_model ); ?>" <?php selected( $selected_anthropic_model, $provider_model ); ?>><?php echo esc_html( $provider_model ); ?></option>
            <?php endforeach; ?>
          </select>
          <p class="description"><?php esc_html_e( 'Availability and pricing depend on your provider account. Saved model selections are preserved.', 'botshido' ); ?></p>
        </td>
      </tr>

      <tr valign="top" class="ninjaibot-provider-row ninjaibot-section-row" data-provider="grok">
        <th scope="row"><?php esc_html_e( 'Grok Model', 'botshido' ); ?></th>
        <td>
          <?php $provider_models = ninjaibot_get_provider_model_options()['grok'] ?? array(); ?>
          <select name="custom_ai_chatbot_model_grok">
            <?php if ( ! in_array( $selected_grok_model, $provider_models, true ) && '' !== (string) $selected_grok_model ) : ?>
              <option value="<?php echo esc_attr( $selected_grok_model ); ?>" selected><?php echo esc_html( $selected_grok_model . ' — ' . __( 'Saved model; check availability', 'botshido' ) ); ?></option>
            <?php endif; ?>
            <?php foreach ( $provider_models as $provider_model ) : ?>
              <option value="<?php echo esc_attr( $provider_model ); ?>" <?php selected( $selected_grok_model, $provider_model ); ?>><?php echo esc_html( $provider_model ); ?></option>
            <?php endforeach; ?>
          </select>
          <p class="description"><?php esc_html_e( 'Availability and pricing depend on your provider account. Saved model selections are preserved.', 'botshido' ); ?></p>
        </td>
      </tr>

      <?php
      // --- Usage limits (site-wide, all chatbots) ---
      $ninjaibot_daily_budget = (int) get_option( 'ninjaibot_llm_daily_budget', 5000 );
      $ninjaibot_daily_count  = class_exists( 'NinjaiBot_LLM_Service' ) ? NinjaiBot_LLM_Service::get_daily_request_count() : 0;
      $ninjaibot_rl_minute    = (int) get_option( 'ninjaibot_rate_limit_minute', 15 );
      $ninjaibot_rl_hour      = (int) get_option( 'ninjaibot_rate_limit_hour', 100 );
      $ninjaibot_rl_day       = (int) get_option( 'ninjaibot_rate_limit_day', 400 );
      $ninjaibot_alerts       = (int) get_option( 'ninjaibot_budget_alerts_enabled', 1 );
      $ninjaibot_exhausted    = (string) get_option( 'ninjaibot_budget_exhausted_message', '' );
      // Behind a CDN/reverse proxy every visitor arrives from the proxy address
      // unless trusted proxies are declared: they would all share one limit.
      $ninjaibot_behind_proxy = ( ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) || ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) || ! empty( $_SERVER['HTTP_X_REAL_IP'] ) )
        && empty( apply_filters( 'ninjaibot_trusted_proxy_ranges', array() ) );
      ?>
      <tr class="ninjaibot-section-title"><td colspan="2"><?php esc_html_e( 'Usage limits (all chatbots)', 'botshido' ); ?></td></tr>
      <tr valign="top">
        <td colspan="2">
          <p class="description"><?php esc_html_e( 'These limits protect your API credit from abuse. They apply to the whole site and do not limit logged-in administrators. For a real spending cap, also set a monthly limit in your AI provider\'s account: Botshido only sees the requests that go through the plugin.', 'botshido' ); ?></p>
          <?php if ( $ninjaibot_behind_proxy ) : ?>
            <div class="notice notice-warning inline" role="status"><p>
              <?php esc_html_e( 'Your site seems to be behind a proxy or CDN (for example Cloudflare), but no trusted proxy is configured. Botshido may see the proxy address instead of each visitor\'s address, so all visitors could share the same per-visitor limit. Declare your proxy ranges with the ninjaibot_trusted_proxy_ranges filter, or set the per-visitor limits to 0.', 'botshido' ); ?>
            </p></div>
          <?php endif; ?>
        </td>
      </tr>
      <tr valign="top">
        <th scope="row"><label for="ninjaibot_llm_daily_budget"><?php esc_html_e( 'Daily AI request limit', 'botshido' ); ?></label></th>
        <td>
          <input type="number" min="0" step="1" class="small-text" id="ninjaibot_llm_daily_budget" name="ninjaibot_llm_daily_budget" value="<?php echo esc_attr( (string) $ninjaibot_daily_budget ); ?>" />
          <p class="description">
            <?php
            if ( $ninjaibot_daily_budget > 0 ) {
              /* translators: 1: requests used today, 2: daily limit. */
              echo esc_html( sprintf( __( 'Used today: %1$d of %2$d. The counter resets at midnight UTC.', 'botshido' ), $ninjaibot_daily_count, $ninjaibot_daily_budget ) );
            } else {
              /* translators: %d: requests used today. */
              echo esc_html( sprintf( __( 'No daily limit (0). Used today: %d.', 'botshido' ), $ninjaibot_daily_count ) );
            }
            ?>
            <br /><?php esc_html_e( 'Maximum AI answers per day for the whole site. The cost of each answer depends on the model and on its length. 0 = no limit (not recommended).', 'botshido' ); ?>
          </p>
        </td>
      </tr>
      <tr valign="top">
        <th scope="row"><?php esc_html_e( 'Per-visitor limits', 'botshido' ); ?></th>
        <td>
          <fieldset>
            <label><input type="number" min="0" step="1" class="small-text" name="ninjaibot_rate_limit_minute" value="<?php echo esc_attr( (string) $ninjaibot_rl_minute ); ?>" /> <?php esc_html_e( 'messages per minute', 'botshido' ); ?></label><br />
            <label><input type="number" min="0" step="1" class="small-text" name="ninjaibot_rate_limit_hour" value="<?php echo esc_attr( (string) $ninjaibot_rl_hour ); ?>" /> <?php esc_html_e( 'messages per hour', 'botshido' ); ?></label><br />
            <label><input type="number" min="0" step="1" class="small-text" name="ninjaibot_rate_limit_day" value="<?php echo esc_attr( (string) $ninjaibot_rl_day ); ?>" /> <?php esc_html_e( 'messages per day', 'botshido' ); ?></label>
          </fieldset>
          <p class="description"><?php esc_html_e( 'Counted per IP address, so a single visitor cannot use up the daily limit. Offices, schools and mobile networks can put many people behind one address: keep these values generous. 0 = no limit for that period.', 'botshido' ); ?></p>
        </td>
      </tr>
      <tr valign="top">
        <th scope="row"><?php esc_html_e( 'Email alerts', 'botshido' ); ?></th>
        <td>
          <input type="hidden" name="ninjaibot_budget_alerts_enabled" value="0" />
          <label><input type="checkbox" name="ninjaibot_budget_alerts_enabled" value="1" <?php checked( 1, $ninjaibot_alerts ); ?> /> <?php esc_html_e( 'Email the site administrator when usage reaches 80% and when the daily limit is reached', 'botshido' ); ?></label>
        </td>
      </tr>
      <tr valign="top">
        <th scope="row"><label for="ninjaibot_budget_exhausted_message"><?php esc_html_e( 'Message when the limit is reached', 'botshido' ); ?></label></th>
        <td>
          <textarea id="ninjaibot_budget_exhausted_message" name="ninjaibot_budget_exhausted_message" rows="3" class="large-text" placeholder="<?php echo esc_attr( __( 'Our AI assistant is unavailable right now. Please try again later or contact us directly.', 'botshido' ) ); ?>"><?php echo esc_textarea( $ninjaibot_exhausted ); ?></textarea>
          <p class="description"><?php esc_html_e( 'Shown in the chat instead of an AI answer. Add how to reach you (email, phone). Quick questions linked to a content block keep working, because they do not use the AI.', 'botshido' ); ?></p>
        </td>
      </tr>

      <!-- Button to reset sessions
      <tr valign="top">
        <th scope="row"><?php esc_html_e( 'Reset Sessions and Conversation Log', 'botshido' ); ?></th>
        <td><input type="button" id="reset-sessions-button" class="button" value="<?php esc_attr_e( 'Reset Sessions', 'botshido' ); ?>" />
          <p>
            <?php esc_html_e( 'Click to reset all sessions and start new conversations.', 'botshido' ); ?>
          </p></td>
      </tr>-->
      <?php if ( file_exists( __DIR__ . '/partials/api-embeddings__premium_only.php' ) ) : ?>
        <?php include __DIR__ . '/partials/api-embeddings__premium_only.php'; ?>
      <?php else : ?>
      <tr class="ninjaibot-section-title"><td colspan="2"><?php esc_html_e( 'Semantic Embeddings (RAG)', 'botshido' ); ?></td></tr>
      <tr valign="top"><td colspan="2">
        <?php // Keep the Pro embedding settings: the form would otherwise reset them on save (and a model reset clears stored embeddings). ?>
        <input type="hidden" name="ninjaibot_embedding_enabled" value="<?php echo esc_attr( (string) (int) get_option( 'ninjaibot_embedding_enabled', 0 ) ); ?>" />
        <input type="hidden" name="ninjaibot_embedding_model" value="<?php echo esc_attr( (string) get_option( 'ninjaibot_embedding_model', 'text-embedding-3-small' ) ); ?>" />
        <?php ninjaibot_render_pro_upsell( __( 'Semantic search', 'botshido' ), __( 'The chatbot finds the right content even when visitors use different words from your pages, thanks to OpenAI or Mistral embeddings.', 'botshido' ) ); ?>
      </td></tr>
      <?php endif; ?>
    </table>
    <?php
    // Runtime model mirror: kept in sync with the selected provider's model
    // by the admin JS (#custom_ai_chatbot_model_runtime). Not a user-facing
    // setting, so no visible row.
    if ( 'mistral' === $selected_provider ) {
      $runtime_model = $selected_mistral_model;
    } elseif ( 'anthropic' === $selected_provider ) {
      $runtime_model = $selected_anthropic_model;
    } elseif ( 'grok' === $selected_provider ) {
      $runtime_model = $selected_grok_model;
    } else {
      $runtime_model = $selected_openai_model;
    }
    ?>
    <input type="hidden" id="custom_ai_chatbot_model_runtime" name="custom_ai_chatbot_model" value="<?php echo esc_attr( $runtime_model ); ?>" />
    <?php submit_button(); ?>
  </form>
  <!-- End of Page Content --> 
</div>
