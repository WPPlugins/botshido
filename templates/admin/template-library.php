<?php
if (!defined('ABSPATH')) {exit;}
$templates_pro=ninjaibot_templates_pro_available();
?>
<section class="ninjaibot-template-card" id="ninjaibot-template-library" data-chatbot-id="<?php echo esc_attr($chatbot_id); ?>">
 <h3><?php esc_html_e('Chatbot templates','botshido'); ?></h3>
 <p><?php esc_html_e('Choose an appearance, opening messages and instructions for this chatbot. ZIP packages include avatars and icons. API keys, knowledge base, privacy settings and conversations stay unchanged.','botshido'); ?></p>
 <p class="description"><?php esc_html_e('Applying a template changes the selected chatbot, including when it is already public. You can undo the last application.','botshido'); ?></p>
 <div class="ninjaibot-preset-grid">
 <?php foreach(NinjaiBot_Template_Library::presets() as $preset_id=>$meta): $preset=NinjaiBot_Template_Library::preset($preset_id); if(is_wp_error($preset)){continue;} ?>
  <article class="ninjaibot-preset">
   <div class="ninjaibot-preset-swatch" style="background:<?php echo esc_attr($preset['ui_settings']['topbar_bg_color']); ?>" aria-hidden="true"></div>
   <img class="ninjaibot-preset-avatar" src="<?php echo esc_url(NinjaiBot_Template_Library::preset_media($preset_id)['fab_icon']); ?>" alt="" width="88" height="88" loading="lazy" decoding="async">
   <h4><?php echo esc_html($preset['name'].' — '.$meta[0]); ?></h4><p><?php echo esc_html($meta[1]); ?></p>
   <blockquote><?php echo esc_html($preset['ui_settings']['opening_message_1']); ?></blockquote>
   <details><summary><?php esc_html_e('View instructions','botshido'); ?></summary><p><?php echo esc_html($preset['base_prompt']); ?></p></details>
   <button type="button" class="button ninjaibot-apply-preset" data-source="local" data-template-id="<?php echo esc_attr($preset_id); ?>"><?php esc_html_e('Apply template','botshido'); ?></button>
  </article>
 <?php endforeach; ?>
 </div>
 <div class="ninjaibot-template-actions">
 <button type="button" id="ninjaibot-undo-template" class="button" <?php disabled(!get_option(NinjaiBot_Template_Library::snapshot_key($chatbot_id),false)); ?>><?php esc_html_e('Undo last application','botshido'); ?></button>
 <label for="ninjaibot-import-file" class="button"><?php esc_html_e('Import template (.zip / .json)','botshido'); ?></label>
 <input type="file" id="ninjaibot-import-file" accept=".zip,.json,application/zip,application/json" class="screen-reader-text">
 <?php if(ninjaibot_template_files_available()): ?>
  <button type="button" id="ninjaibot-export-template" class="button"><?php esc_html_e('Export template','botshido'); ?></button>
 <?php endif; ?>
 </div>
 <?php if($templates_pro): ?>
 <h4><?php esc_html_e('Online library','botshido'); ?></h4>
 <p><?php esc_html_e('Load the online catalog from botshido.com. This contacts our server; no chatbot content or API keys are sent.','botshido'); ?></p>
 <button type="button" class="button" id="ninjaibot-load-catalog"><?php esc_html_e('Load / refresh online catalog','botshido'); ?></button>
 <div id="ninjaibot-remote-presets" class="ninjaibot-preset-grid"></div>
 <?php else: ?>
 <?php ninjaibot_render_pro_upsell(__('Online template library','botshido'),__('Botshido Pro adds the online template library and template export, including ZIP packages with avatars and icons.','botshido')); ?>
 <?php endif; ?>
 <p id="ninjaibot-template-status" role="status" aria-live="polite"></p>
</section>
