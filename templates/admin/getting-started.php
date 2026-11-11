<?php
/**
 * Getting Started checklist shown at the top of the main Settings page.
 *
 * Reads chatbot-scoped options (the settings page is a scoped page, so the
 * pre_option filters resolve values for the currently selected chatbot).
 * The card renders only while at least one step is incomplete.
 */
if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

global $wpdb;

// Step 1 — API key for the active provider (PHP constant wins over the option).
$gs_provider     = (string) get_option( 'custom_ai_chatbot_provider', 'openai' );
$gs_constant_map = array(
  'openai'    => 'NINJAIBOT_OPENAI_API_KEY',
  'mistral'   => 'NINJAIBOT_MISTRAL_API_KEY',
  'anthropic' => 'NINJAIBOT_ANTHROPIC_API_KEY',
  'grok'      => 'NINJAIBOT_GROK_API_KEY',
);
$gs_option_map   = array(
  'openai'    => 'ninjaibot_openai_api_key',
  'mistral'   => 'ninjaibot_mistral_api_key',
  'anthropic' => 'ninjaibot_anthropic_api_key',
  'grok'      => 'ninjaibot_grok_api_key',
);
$gs_constant     = isset( $gs_constant_map[ $gs_provider ] ) ? $gs_constant_map[ $gs_provider ] : 'NINJAIBOT_OPENAI_API_KEY';
$gs_key_option   = isset( $gs_option_map[ $gs_provider ] ) ? $gs_option_map[ $gs_provider ] : 'ninjaibot_openai_api_key';
$gs_has_api_key  = ( defined( $gs_constant ) && '' !== trim( (string) constant( $gs_constant ) ) )
  || '' !== trim( (string) get_option( $gs_key_option, '' ) );

// Step 2 — widget enabled.
$gs_enabled = (bool) get_option( 'custom_ai_chatbot_enabled', 0 );

// Step 3 — base prompt written.
$gs_has_prompt = '' !== trim( (string) get_option( 'custom_ai_chatbot_base_prompt', '' ) );

// Step 4 — knowledge content: indexed KB docs for this chatbot, or inline training data.
$gs_has_knowledge = '' !== trim( (string) get_option( 'custom_ai_chatbot_training_data', '' ) );
if ( ! $gs_has_knowledge ) {
  $gs_kb_table = $wpdb->prefix . 'ninjaibot_kb_docs';
  if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $gs_kb_table ) ) === $gs_kb_table ) {
    $gs_chatbot_id = ( isset( $this ) && method_exists( $this, 'get_current_chatbot_id' ) ) ? (int) $this->get_current_chatbot_id() : 0;
    if ( $gs_chatbot_id > 0 && function_exists( 'ninjaibot_table_has_column' ) && ninjaibot_table_has_column( $gs_kb_table, 'chatbot_id' ) ) {
      $gs_has_knowledge = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $gs_kb_table WHERE chatbot_id = %d", $gs_chatbot_id ) ) > 0; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    } else {
      $gs_has_knowledge = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $gs_kb_table" ) > 0; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    }
  }
}

// Defined inside a class method's include, so the closure inherits $this.
$gs_url = function ( $page, $tab ) {
  if ( isset( $this ) && method_exists( $this, 'get_admin_page_url' ) ) {
    return $this->get_admin_page_url( $page, array( 'tab' => $tab ) );
  }
  return admin_url( 'admin.php?page=' . $page . '&tab=' . $tab );
};

$gs_steps = array(
  array(
    'done'  => $gs_has_api_key,
    'label' => __( 'Add your LLM provider API key', 'botshido' ),
    'url'   => $gs_url( 'botshido', 'impostazioni_api' ),
  ),
  array(
    'done'  => $gs_enabled,
    'label' => __( 'Enable the chatbot widget and choose where it appears', 'botshido' ),
    'url'   => $gs_url( 'botshido', 'display' ),
  ),
  array(
    'done'  => $gs_has_prompt,
    'label' => __( 'Write the Base Prompt (role and tone of your assistant)', 'botshido' ),
    'url'   => $gs_url( 'botshido-sources', 'base_prompt' ),
  ),
  array(
    'done'  => $gs_has_knowledge,
    'label' => __( 'Feed the Knowledge Base so answers use your content', 'botshido' ),
    'url'   => $gs_url( 'botshido-sources', 'knowledge_base' ),
  ),
);

$gs_all_done = true;
foreach ( $gs_steps as $gs_step ) {
  if ( ! $gs_step['done'] ) {
    $gs_all_done = false;
    break;
  }
}

if ( $gs_all_done ) {
  return;
}
?>
<div class="ninjaibot-onboarding">
  <h2><?php esc_html_e( 'Getting Started', 'botshido' ); ?></h2>
  <p><a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=botshido-setup' ) ); ?>"><?php esc_html_e( 'Open setup wizard', 'botshido' ); ?></a></p>
  <p><?php esc_html_e( 'Complete these steps to get your chatbot live. This box disappears once everything is set up.', 'botshido' ); ?></p>
  <ol>
    <?php foreach ( $gs_steps as $gs_index => $gs_step ) : ?>
      <li class="<?php echo $gs_step['done'] ? 'is-done' : ''; ?>">
        <span class="ninjaibot-onboarding-badge"><?php echo $gs_step['done'] ? '&#10003;' : (int) ( $gs_index + 1 ); ?></span>
        <span class="ninjaibot-onboarding-text">
          <?php if ( $gs_step['done'] ) : ?>
            <?php echo esc_html( $gs_step['label'] ); ?>
          <?php else : ?>
            <a href="<?php echo esc_url( $gs_step['url'] ); ?>"><?php echo esc_html( $gs_step['label'] ); ?></a>
          <?php endif; ?>
        </span>
      </li>
    <?php endforeach; ?>
  </ol>
</div>
