<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
$bots = $this->chatbot_manager->get_chatbots();
$cfg = $bot ? $bot->get_configuration() : array();
$api = $bot ? $bot->get_api_settings() : array();
$ui = $bot ? $bot->get_ui_settings() : array();
$provider = $api['provider'] ?? 'openai';
$defaults = $this->model_defaults();
$labels = array( 1 => __( 'AI connection', 'botshido' ), 2 => __( 'Role and greeting', 'botshido' ), 3 => __( 'Knowledge', 'botshido' ), 4 => __( 'Test and publish', 'botshido' ) );
?>
<div class="wrap ninjaibot-setup">
  <h1><?php esc_html_e( 'Set up your chatbot', 'botshido' ); ?></h1>
  <p><?php esc_html_e( 'Four steps, with progress saved after each one. You can leave and resume later.', 'botshido' ); ?></p>
  <?php if ( $error ) : ?><div class="notice notice-error" role="alert"><p><?php echo esc_html( $error ); ?></p></div><?php endif; ?>
  <?php if ( $step > 0 && $step < 5 ) : ?>
    <p><strong><?php echo esc_html( $bot->get_name() ); ?></strong> · <?php esc_html_e( 'Setup in progress. Kept hidden until you finish.', 'botshido' ); ?></p>
    <nav aria-label="<?php esc_attr_e( 'Setup steps', 'botshido' ); ?>"><ol class="ninjaibot-setup-steps">
      <?php foreach ( $labels as $number => $label ) : ?><li <?php if ( $number === $step ) : ?>aria-current="step"<?php endif; ?>>
        <?php if ( $number <= $state[$id] ) : ?><a href="<?php echo esc_url( $this->setup_url( $id, $number ) ); ?>"><?php echo esc_html( $number . '. ' . $label ); ?></a><?php else : ?><?php echo esc_html( $number . '. ' . $label ); ?><?php endif; ?>
      </li><?php endforeach; ?>
    </ol></nav>
  <?php endif; ?>
  <div class="ninjaibot-setup-card">
  <?php if ( 5 === $step ) : ?>
    <h2><?php esc_html_e( 'Setup complete', 'botshido' ); ?></h2>
    <p><?php echo esc_html( ! empty( $cfg['enabled'] ) ? __( 'Your chatbot is enabled on the selected pages.', 'botshido' ) : __( 'Your chatbot is saved and hidden from the site. You can publish it later in Display & Placement.', 'botshido' ) ); ?></p>
    <a class="button button-primary" href="<?php echo esc_url( add_query_arg( array( 'page'=>'botshido-chatbot-test', 'chatbot_id'=>$id ), admin_url('admin.php') ) ); ?>"><?php esc_html_e( 'Open test chat', 'botshido' ); ?></a>
    <a class="button" href="<?php echo esc_url( add_query_arg( array( 'page' => 'botshido', 'tab'=>'display', 'chatbot_id'=>$id ), admin_url('admin.php') ) ); ?>"><?php esc_html_e( 'Display & Placement', 'botshido' ); ?></a>
  <?php else : ?>
  <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="ninjaibot-setup-form">
    <?php wp_nonce_field( 'ninjaibot_setup', 'ninjaibot_setup_nonce' ); ?>
    <input type="hidden" name="action" value="ninjaibot_setup"><input type="hidden" name="chatbot_id" value="<?php echo (int) $id; ?>"><input type="hidden" name="setup_step" value="<?php echo (int) $step; ?>">
    <?php if ( 0 === $step ) : ?>
      <h2><?php esc_html_e( 'Start or resume', 'botshido' ); ?></h2>
      <?php foreach ( $bots as $candidate ) : if ( isset( $state[$candidate->get_id()] ) && $state[$candidate->get_id()] < 5 ) : ?>
        <p><a class="button" href="<?php echo esc_url( $this->setup_url( $candidate->get_id(), $state[$candidate->get_id()] ) ); ?>"><?php echo esc_html( sprintf( /* translators: %s: chatbot name. */ __( 'Resume: %s', 'botshido' ), $candidate->get_name() ) ); ?></a></p>
      <?php endif; endforeach; ?>
      <label for="setup-existing"><?php esc_html_e( 'Choose a chatbot', 'botshido' ); ?></label>
      <?php
      // With a single chatbot (typically the default one seeded on install),
      // configure it rather than adding a second bot: fewer duplicates, and
      // it is the only path in a one-chatbot plan.
      $preselect_id = is_array( $bots ) && 1 === count( $bots ) ? (int) reset( $bots )->get_id() : 0;
      ?>
      <select name="existing_id" id="setup-existing"><option value="0"><?php esc_html_e( 'Create a new chatbot', 'botshido' ); ?></option><?php foreach ( $bots as $candidate ) : ?><option value="<?php echo (int) $candidate->get_id(); ?>" <?php selected( $preselect_id, (int) $candidate->get_id() ); ?>><?php echo esc_html( $candidate->get_name() ); ?></option><?php endforeach; ?></select>
      <label for="setup-name"><?php esc_html_e( 'Name for the new chatbot', 'botshido' ); ?></label><input type="text" id="setup-name" name="name" maxlength="150">
      <p class="description"><?php esc_html_e( 'Starting setup hides the selected chatbot from your site until the final step. Existing settings are retained as your starting point.', 'botshido' ); ?></p>
    <?php elseif ( 1 === $step ) : ?>
      <h2><?php echo esc_html( $labels[1] ); ?></h2>
      <label for="setup-provider"><?php esc_html_e( 'AI provider', 'botshido' ); ?></label>
      <select id="setup-provider" name="provider"><?php foreach ( array('openai'=>'OpenAI','mistral'=>'Mistral','anthropic'=>'Anthropic','grok'=>'Grok / xAI') as $key=>$label ) : ?><option value="<?php echo esc_attr($key); ?>" <?php selected($provider,$key); ?>><?php echo esc_html($label); ?></option><?php endforeach; ?></select>
      <label for="setup-copy"><?php esc_html_e( 'Reuse API keys from', 'botshido' ); ?></label>
      <select name="copy_from" id="setup-copy"><option value="0"><?php esc_html_e( 'Keep current keys / enter a new key', 'botshido' ); ?></option><?php foreach($bots as $candidate) : if($candidate->get_id()===$id)continue; ?><option value="<?php echo (int)$candidate->get_id(); ?>"><?php echo esc_html($candidate->get_name()); ?></option><?php endforeach; ?></select>
      <label for="setup-key"><?php esc_html_e( 'API key', 'botshido' ); ?></label><input type="password" name="api_key" id="setup-key" value="" autocomplete="new-password">
      <p class="description"><?php esc_html_e( 'Leave blank to keep a saved key or reuse one from the selected chatbot. Server-defined keys take precedence. Keys are never displayed here.', 'botshido' ); ?></p>
      <p class="description"><?php esc_html_e( 'Do not have an API key yet?', 'botshido' ); ?> <a href="<?php echo esc_url( ninjaibot_docs_url( 'start/api-keys-costs/' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Step-by-step guide: get an API key and understand the costs', 'botshido' ); ?></a></p>
      <details><summary><?php esc_html_e( 'Model (optional)', 'botshido' ); ?></summary>
        <?php
        // Same verified list as Settings > API (no free text: a mistyped
        // model ID would silently break the chat). The first option keeps
        // the model saved for that provider, or its default.
        $model_options = function_exists( 'ninjaibot_get_provider_model_options' ) ? ninjaibot_get_provider_model_options() : array();
        $saved_models  = array();
        foreach ( array_keys( $defaults ) as $model_provider ) {
          $saved_models[ $model_provider ] = ! empty( $api[ 'model_' . $model_provider ] ) ? (string) $api[ 'model_' . $model_provider ] : $defaults[ $model_provider ];
        }
        /* translators: %s: model ID currently saved for the provider (or its default) */
        $keep_label = __( 'Keep %s', 'botshido' );
        ?>
        <label for="setup-model"><?php esc_html_e( 'Model identifier', 'botshido' ); ?></label>
        <select id="setup-model" name="model">
          <option value=""><?php echo esc_html( sprintf( $keep_label, $saved_models[ $provider ] ?? $defaults[ $provider ] ) ); ?></option>
          <?php foreach ( (array) ( $model_options[ $provider ] ?? array() ) as $model_option ) : ?>
            <option value="<?php echo esc_attr( $model_option ); ?>"><?php echo esc_html( $model_option ); ?></option>
          <?php endforeach; ?>
        </select>
        <p class="description"><?php esc_html_e( 'Keep the saved model or choose another one for the selected provider. Availability and pricing depend on your provider account.', 'botshido' ); ?></p>
      </details>
    <?php elseif ( 2 === $step ) : ?>
      <h2><?php echo esc_html( $labels[2] ); ?></h2>
      <div class="ninjaibot-setup-test">
        <select hidden name="custom_ai_chatbot_model_<?php echo esc_attr($provider); ?>"><option value="<?php echo esc_attr($api['model']); ?>"><?php echo esc_html($api['model']); ?></option></select>
        <button type="button" class="button ninjaibot-test-key" data-provider="<?php echo esc_attr($provider); ?>" data-test-mode="chat" data-key-field="setup-no-key"><?php esc_html_e( 'Test saved model', 'botshido' ); ?></button><span class="ninjaibot-test-key-status" role="status"></span>
        <p class="description"><?php esc_html_e( 'Sends a short test request to your provider. Its normal API charges apply.', 'botshido' ); ?></p>
      </div>
      <label for="setup-bot-name"><?php esc_html_e( 'Name shown in chat', 'botshido' ); ?></label><input type="text" id="setup-bot-name" name="bot_name" required value="<?php echo esc_attr($ui['bot_name'] ?? $bot->get_name()); ?>">
      <p class="description"><?php esc_html_e( 'Choose a name that leaves no doubt that this is an AI (for example "Ninji AI" or "Virtual assistant"). A human name without an AI label can make visitors think they are talking to a person.', 'botshido' ); ?></p>
      <label for="setup-prompt"><?php esc_html_e( 'What should your assistant do?', 'botshido' ); ?></label><textarea id="setup-prompt" name="base_prompt" rows="7" required maxlength="8000" placeholder="<?php esc_attr_e( 'Describe its role, preferred language, tone and what it should do when information is missing.', 'botshido' ); ?>"><?php echo esc_textarea( '' !== trim( (string) ( $cfg['base_prompt'] ?? '' ) ) ? $cfg['base_prompt'] : $this->starter_prompt() ); ?></textarea>
      <?php if ( '' === trim( (string) ( $cfg['base_prompt'] ?? '' ) ) ) : ?><p class="description"><?php esc_html_e( 'We have filled in an editable starter prompt. It is saved only when you choose Save and continue.', 'botshido' ); ?></p><?php endif; ?>
      <p class="description"><?php esc_html_e( 'Make it yours: add your business name, what the assistant should help with and your preferred tone. Add factual content in the Knowledge step. Existing instructions, including imported prompts, are kept.', 'botshido' ); ?></p>
      <label for="setup-greeting"><?php esc_html_e( 'First greeting (optional)', 'botshido' ); ?></label><input type="text" id="setup-greeting" name="greeting" value="<?php echo esc_attr($cfg['opening_messages'][0] ?? $ui['opening_message_1'] ?? ''); ?>">
      <p class="description"><?php esc_html_e( 'State in the first sentence that this is an AI assistant, for example "Hi! I am Ninji, the AI assistant of this website." The AI Disclaimer link in the chat footer is only the detailed version.', 'botshido' ); ?></p>
      <p class="description"><?php esc_html_e( 'You can configure up to three greetings in Appearance. Other saved greetings remain unchanged.', 'botshido' ); ?></p>
    <?php elseif ( 3 === $step ) : ?>
      <h2><?php echo esc_html($labels[3]); ?></h2>
      <label for="setup-knowledge-kind"><?php esc_html_e( 'Add a source', 'botshido' ); ?></label>
      <select name="knowledge_kind" id="setup-knowledge-kind"><option value="skip"><?php esc_html_e( 'Keep current knowledge / configure later', 'botshido' ); ?></option><option value="text"><?php esc_html_e( 'Paste or edit text', 'botshido' ); ?></option><?php if ( function_exists( 'ninjaibot_index_single_url_to_kb' ) ) : ?><option value="url"><?php esc_html_e( 'Import a public URL', 'botshido' ); ?></option><?php endif; ?><option value="posts"><?php esc_html_e( 'Select website pages or posts', 'botshido' ); ?></option></select>
      <div data-knowledge-kind="text"><label for="setup-training"><?php esc_html_e( 'Knowledge text', 'botshido' ); ?></label><textarea id="setup-training" name="training_data" rows="9" maxlength="100000"><?php echo esc_textarea($cfg['training_data'] ?? ''); ?></textarea><p class="description"><?php esc_html_e( 'This updates the text source; other Knowledge Base sources remain available.', 'botshido' ); ?></p></div>
      <?php if ( function_exists( 'ninjaibot_index_single_url_to_kb' ) ) : ?>
      <div data-knowledge-kind="url"><label for="setup-url"><?php esc_html_e( 'Public page URL', 'botshido' ); ?></label><input type="url" id="setup-url" name="source_url" placeholder="https://example.com/about"><p class="description"><?php esc_html_e( 'Imports one HTML or plain-text page. PDF, login-protected and JavaScript-only pages are not supported.', 'botshido' ); ?></p></div>
      <?php endif; ?>
      <div data-knowledge-kind="posts"><p><?php esc_html_e( 'Select published content to index in the background. This replaces the existing WordPress source selection.', 'botshido' ); ?></p><div class="ninjaibot-setup-posts">
        <?php $posts=get_posts(array('post_type'=>array('page','post'),'post_status'=>'publish','has_password'=>false,'numberposts'=>200,'orderby'=>'title','order'=>'ASC')); foreach($posts as $item): ?><label><input type="checkbox" name="post_ids[]" value="<?php echo (int)$item->ID; ?>" <?php checked(in_array($item->ID,(array)($cfg['kb_selected_posts']??array()),true)); ?>> <?php echo esc_html($item->post_title); ?></label><?php endforeach; ?>
      </div><p class="description"><?php esc_html_e( 'Shows up to 200 pages/posts. For larger selections use Knowledge Base after setup.', 'botshido' ); ?></p></div>
      <p class="description"><?php esc_html_e( 'If embeddings are enabled, importing knowledge can make additional provider requests. You can add more sources later.', 'botshido' ); ?></p>
    <?php elseif ( 4 === $step ) : ?>
      <h2><?php echo esc_html($labels[4]); ?></h2>
      <p><?php esc_html_e( 'Open the test chat and try a question about your content before publishing. The test opens in a separate tab so you can return here.', 'botshido' ); ?></p>
      <a class="button" target="_blank" rel="noopener" href="<?php echo esc_url(add_query_arg(array('page'=>'botshido-chatbot-test','chatbot_id'=>$id),admin_url('admin.php'))); ?>"><?php esc_html_e( 'Open test chat', 'botshido' ); ?></a>
      <a class="button" target="_blank" rel="noopener" href="<?php echo esc_url(add_query_arg(array('page'=>'botshido-sources','tab'=>'knowledge_base','chatbot_id'=>$id),admin_url('admin.php'))); ?>"><?php esc_html_e( 'Check indexing status', 'botshido' ); ?></a>
      <a class="button" target="_blank" rel="noopener" href="<?php echo esc_url(add_query_arg(array('page'=>'botshido-chatbots','action'=>'edit','chatbot_id'=>$id),admin_url('admin.php')).'#ninjaibot-template-library'); ?>"><?php esc_html_e('Choose a chatbot template','botshido'); ?></a>
      <p class="description"><?php esc_html_e( 'Wait for queued indexing to complete before evaluating answers. You can finish setup while keeping the chatbot hidden.', 'botshido' ); ?></p>
      <label for="setup-placement"><?php esc_html_e( 'Where should the chatbot appear?', 'botshido' ); ?></label><select name="placement" id="setup-placement" required><option value="" disabled selected><?php esc_html_e( 'Choose an option', 'botshido' ); ?></option><option value="hidden"><?php esc_html_e( 'Keep hidden for now', 'botshido' ); ?></option><option value="home"><?php esc_html_e( 'Homepage only', 'botshido' ); ?></option><option value="all"><?php esc_html_e( 'All website pages', 'botshido' ); ?></option></select>
      <p class="description"><?php esc_html_e( 'Review Privacy settings and Display & Placement for more options before sharing the chatbot with visitors.', 'botshido' ); ?></p>
    <?php endif; ?>
    <div class="ninjaibot-setup-actions"><?php if($step>1): ?><a class="button" href="<?php echo esc_url($this->setup_url($id,$step-1)); ?>"><?php esc_html_e('Back','botshido'); ?></a><?php endif; ?>
      <button type="submit" class="button button-primary"><?php echo esc_html(0===$step?__('Start setup','botshido'):(4===$step?__('Finish setup','botshido'):__('Save and continue','botshido'))); ?></button>
    </div>
  </form>
  <?php endif; ?>
  </div>
</div>
<?php botshido_inline_open(); ?>
jQuery(function($){
  var form=$('#ninjaibot-setup-form'), dirty=false;
  function knowledge(){var value=$('#setup-knowledge-kind').val();$('[data-knowledge-kind]').each(function(){var inactive=$(this).attr('data-knowledge-kind')!==value;$(this).prop('hidden',inactive).find(':input').prop('disabled',inactive);});}
  $('#setup-knowledge-kind').on('change',knowledge);knowledge();
  <?php if ( 1 === $step ) : ?>
  $('#setup-provider').on('change',function(){
    var models=<?php echo wp_json_encode( $model_options ); ?>, saved=<?php echo wp_json_encode( $saved_models ); ?>, keep=<?php echo wp_json_encode( $keep_label ); ?>;
    var $model=$('#setup-model').empty();
    $('<option>',{value:''}).text(keep.replace('%s',saved[this.value]||'')).appendTo($model);
    $.each(models[this.value]||[],function(_,id){$('<option>',{value:id}).text(id).appendTo($model);});
  });
  <?php endif; ?>
  function existing(){$('#setup-name').prop('disabled',$('#setup-existing').val()!=='0');}
  $('#setup-existing').on('change',existing);if($('#setup-existing').length)existing();
  form.on('input change',function(){dirty=true;}).on('submit',function(){dirty=false;form.find('button[type="submit"]').prop('disabled',true);});
  window.addEventListener('beforeunload',function(e){if(dirty){e.preventDefault();e.returnValue='';}});
});
<?php botshido_inline_js_close( 'botshido-wizard-js-1' ); ?>
