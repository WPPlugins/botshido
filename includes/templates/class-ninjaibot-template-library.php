<?php
/** Portable appearance/prompt templates. No credentials, remote media or code. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
class NinjaiBot_Template_Library {
 const FORMAT = 1;
 const MAX_BYTES = 1048576;

 public static function error( $message ) { return new WP_Error( 'ninjaibot_template', $message ); }
 public static function colors() {
  return array('topbar_bg_color','topbar_text_color','bot_message_bg_color','user_message_bg_color','bot_text_color','user_text_color','bot_name_color','user_name_color','chat_window_bg_color','quick_questions_bar_bg_color','quick_questions_bar_text_color','quick_questions_item_bg_color','quick_questions_item_text_color');
 }
 public static function texts() { return array('title','bot_name','user_name','input_placeholder','opening_message_1','opening_message_2','opening_message_3'); }
 public static function keys() { return array_merge(self::colors(),self::texts(),array('font_size')); }
 public static function decode( $json ) {
  if ( ! is_string($json) || strlen($json)>self::MAX_BYTES ) { return self::error(__('The template is too large or invalid.','botshido')); }
  return self::validate(json_decode($json,true));
 }
 public static function validate( $t ) {
  if (!is_array($t) || ($t['format']??null)!=='ninjaibot-template' || ($t['format_version']??null)!==self::FORMAT) { return self::error(__('Unsupported template format.','botshido')); }
  foreach(array('name','base_prompt','min_plugin_version') as $k) {
   if(!isset($t[$k]) || !is_string($t[$k])) {return self::error(__('Missing or invalid template fields.','botshido'));}
  }
  if(!preg_match('/^\d+\.\d+(?:\.\d+)?$/',$t['min_plugin_version']) || version_compare(NINJAIBOT_VERSION,$t['min_plugin_version'],'<')) {return self::error(__('This template requires a newer version of Botshido.','botshido'));}
  if(strlen($t['name'])>160 || strlen($t['base_prompt'])>50000 || !isset($t['ui_settings']) || !is_array($t['ui_settings'])) {return self::error(__('Invalid template fields.','botshido'));}
  $ui=array();
  foreach($t['ui_settings'] as $k=>$v) {
   if(!in_array($k,self::keys(),true)) {return self::error(__('The template contains unsupported appearance fields.','botshido'));}
   if(!is_string($v) || strlen($v)>4000) {return self::error(__('Invalid appearance value.','botshido'));}
   if(in_array($k,self::colors(),true)) {
    if($v!=='' && !sanitize_hex_color($v)) {return self::error(__('Invalid template color.','botshido'));}
    $ui[$k]=$v;
   } elseif($k==='font_size') {
    if($v!=='' && !preg_match('/^\d{1,3}(?:\.\d{1,3})?(?:px|em|rem|%)$/D',$v)) {return self::error(__('Invalid font size.','botshido'));}
    $ui[$k]=$v;
   } else { $ui[$k]=sanitize_text_field($v); }
  }
  // A complete opener set avoids inheriting unrelated alternative greetings.
  foreach(array('opening_message_1','opening_message_2','opening_message_3') as $k) {
   if(!array_key_exists($k,$ui)) {return self::error(__('All three opening message fields are required (they may be empty).','botshido'));}
  }
  return array('format'=>'ninjaibot-template','format_version'=>self::FORMAT,'name'=>sanitize_text_field($t['name']),'min_plugin_version'=>$t['min_plugin_version'],'base_prompt'=>sanitize_textarea_field($t['base_prompt']),'ui_settings'=>$ui);
 }
 public static function presets() {
  return array('default'=>array(__('Default','botshido'),__('A balanced assistant with a clean, readable appearance.','botshido')),'support'=>array(__('Customer support','botshido'),__('Clear, practical answers for customer assistance.','botshido')),'services'=>array(__('Services','botshido'),__('Introduce your services and help visitors find the right information.','botshido')));
 }
 public static function preset( $id ) {
  if(!is_string($id) || !isset(self::presets()[$id])) {return self::error(__('Template not found.','botshido'));}
  $t=self::decode(file_get_contents(NINJAIBOT_PLUGIN_DIR.'templates/presets/'.$id.'.json'));
  if(!is_wp_error($t) && strpos((string)get_locale(),'it')===0) {
   $copy=array('default'=>array('Assistente','Ciao! Sono Ninji, l’assistente AI di questo sito. Come posso aiutarti?'),'support'=>array('Assistenza clienti','Ciao! Sono Leo, l’assistente AI di questo sito per l’assistenza. Di cosa hai bisogno? Descrivi la tua richiesta e ti aiuto a trovare le informazioni disponibili.'),'services'=>array('I nostri servizi','Ciao! Sono Aria, l’assistente AI di questo sito. Quale servizio ti interessa? Ti aiuto a trovare le informazioni più utili.'));
   $t['ui_settings']['title']=$copy[$id][0];$t['ui_settings']['user_name']='Tu';$t['ui_settings']['input_placeholder']='Scrivi un messaggio…';$t['ui_settings']['opening_message_1']=$copy[$id][1];
  }
  return $t;
 }
 // Fixed bundled assets: IDs and paths never come from template JSON or user URLs.
 public static function preset_media($id) {
  if(!is_string($id) || !isset(self::presets()[$id])) {return self::error(__('Template not found.','botshido'));}
  $base=NINJAIBOT_PLUGIN_URL.'templates/presets/images/'.$id.'/';
  return array('fab_icon'=>$base.'bubble.webp','bot_avatar'=>$base.'avatar.webp','side_avatar'=>$base.'full.webp','topbar_icon'=>NINJAIBOT_PLUGIN_URL.'assets/public/images/chat-icon.webp','user_avatar'=>NINJAIBOT_PLUGIN_URL.'templates/presets/images/user-avatar-'.($id==='services'?'m':'f').'.webp');
 }
 public static function export_bot( $bot ) {
  $ui=array_intersect_key($bot->get_ui_settings(),array_flip(self::keys()));
  $openers=function_exists('ninjaibot_resolve_opening_messages') ? ninjaibot_resolve_opening_messages($bot->get_configuration(),$bot->get_ui_settings(),$bot->get_id()) : ($bot->get_configuration()['opening_messages']??array());
  for($i=1;$i<=3;$i++) {$ui['opening_message_'.$i]=(string)($openers[$i-1]??'');}
  return self::validate(array('format'=>'ninjaibot-template','format_version'=>self::FORMAT,'name'=>$bot->get_name(),'min_plugin_version'=>'1.2.2','base_prompt'=>$bot->get_configuration_setting('base_prompt',''),'ui_settings'=>$ui));
 }
 public static function snapshot_key($id) {return 'ninjaibot_template_undo_'.absint($id);}
 public static function apply( $manager, $id, $template, $undo=false, $media=array() ) {
  $lock='ninjaibot_template_lock_'.absint($id);
  // Atomic lock; no automatic takeover of a possibly still running request.
  if(!add_option($lock,time(),'','no')) {return self::error(__('Another template operation is in progress. Please try again.','botshido'));}
  try {
   $bot=$manager->get_chatbot($id);
   if(!$bot instanceof NinjaiBot_Chatbot_Model) {return self::error(__('Chatbot not found.','botshido'));}
   $key=self::snapshot_key($id);$previous=get_option($key,false);
   $ui=$bot->get_ui_settings();$cfg=$bot->get_configuration();
   if($undo) {
    if(!is_array($previous) || !isset($previous['ui'],$previous['configuration'])) {return self::error(__('No previous template settings are available.','botshido'));}
    foreach($previous['ui'] as $k=>$entry) {if($entry['present']){$ui[$k]=$entry['value'];}else{unset($ui[$k]);}}
    foreach($previous['configuration'] as $k=>$entry) {if($entry['present']){$cfg[$k]=$entry['value'];}else{unset($cfg[$k]);}}
   } else {
    $template=self::validate($template);if(is_wp_error($template)){return $template;}
    // Only server-selected bundled or Media Library URLs reach this argument; JSON fields cannot set it.
    foreach($media as $field=>$url) {
     if(!in_array($field,array('fab_icon','bot_avatar','user_avatar','side_avatar','topbar_icon'),true) || !is_string($url) || !preg_match('~^https?://~i',$url)) {return self::error(__('Invalid package image reference.','botshido'));}
     $template['ui_settings'][$field]=esc_url_raw($url,array('http','https'));
    }

    $snapshot=array('ui'=>array(),'configuration'=>array());
    foreach(array_keys($template['ui_settings']) as $k) {$snapshot['ui'][$k]=array('present'=>array_key_exists($k,$ui),'value'=>$ui[$k]??null);}
    foreach(array('base_prompt','opening_messages') as $k) {$snapshot['configuration'][$k]=array('present'=>array_key_exists($k,$cfg),'value'=>$cfg[$k]??null);}
    // Save recovery data before the bot write; abort if it cannot be persisted.
    update_option($key,$snapshot,false);
    if(get_option($key,false)!==$snapshot){return self::error(__('Could not save recovery settings. Nothing was applied.','botshido'));}
    $ui=array_merge($ui,$template['ui_settings']);$cfg['base_prompt']=$template['base_prompt'];
    $cfg['opening_messages']=array_values(array_filter(array($ui['opening_message_1'],$ui['opening_message_2'],$ui['opening_message_3']),'strlen'));
   }
   $saved=$manager->update_chatbot($id,array('name'=>$bot->get_name(),'status'=>$bot->get_status(),'configuration'=>$cfg,'ui_settings'=>$ui,'api_settings'=>$bot->get_api_settings()));
   if(!$saved) {
    if(!$undo){if($previous===false){delete_option($key);}else{update_option($key,$previous,false);}}
    return self::error(__('Could not save the chatbot.','botshido'));
   }
   if($undo){delete_option($key);}
   return true;
  } finally {delete_option($lock);}
 }
}
