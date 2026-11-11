<?php
if (!defined('ABSPATH')) {exit;}
require_once dirname(__DIR__).'/templates/class-ninjaibot-template-library.php';
require_once dirname(__DIR__).'/templates/class-ninjaibot-template-package.php';
if(file_exists(dirname(__DIR__).'/templates/catalog__premium_only.php')) {require_once dirname(__DIR__).'/templates/catalog__premium_only.php';}
function ninjaibot_templates_pro_available() {
 return function_exists('ninjaibot_template_license__premium_only') && ninjaibot_template_license__premium_only();
}
function ninjaibot_template_files_available() {
 return ninjaibot_templates_pro_available() || (class_exists('NinjaiBot_Template_Package') && defined('NINJAIBOT_TEMPLATE_AUTHORING') && NINJAIBOT_TEMPLATE_AUTHORING===true);
}
function ninjaibot_template_authorize_files() {
 ninjaibot_template_authorize();
 if(!ninjaibot_template_files_available()){wp_send_json_error(array('message'=>__('This feature requires Botshido Pro.','botshido')),403);}
}
function ninjaibot_template_authorize($premium=false) {
 if(!current_user_can('manage_options')) {wp_send_json_error(array('message'=>__('Not allowed.','botshido')),403);}
 check_ajax_referer('ninjaibot_template','nonce');
 if($premium && !ninjaibot_templates_pro_available()) {wp_send_json_error(array('message'=>__('This feature requires Botshido Pro.','botshido')),403);}
}
function ninjaibot_template_result($result) {
 if(is_wp_error($result)) {wp_send_json_error(array('message'=>$result->get_error_message()),400);}
 wp_send_json_success(array('message'=>__('Template settings saved.','botshido')));
}
function ninjaibot_template_post_id() {return isset($_POST['chatbot_id']) && is_scalar($_POST['chatbot_id'])?absint($_POST['chatbot_id']):0;}
function ninjaibot_apply_template() {
 ninjaibot_template_authorize();
 $source=isset($_POST['source']) && is_string($_POST['source'])?sanitize_key(wp_unslash($_POST['source'])):'';
 $id=isset($_POST['template_id']) && is_string($_POST['template_id'])?sanitize_text_field(wp_unslash($_POST['template_id'])):'';
 if($source==='local') {$t=NinjaiBot_Template_Library::preset($id);}
 elseif($source==='remote') {ninjaibot_template_authorize(true);$t=class_exists('NinjaiBot_Template_Catalog')?NinjaiBot_Template_Catalog::template($id):NinjaiBot_Template_Library::error(__('This feature requires Botshido Pro.','botshido'));}
 else {$t=NinjaiBot_Template_Library::error(__('Invalid template source.','botshido'));}
 if(is_wp_error($t)){ninjaibot_template_result($t);}
 if($source==='remote' && isset($t['template'],$t['media']) && class_exists('NinjaiBot_Template_Package')) {ninjaibot_template_result(NinjaiBot_Template_Package::apply(NinjaiBot_Plugin::get_instance()->get_chatbot_manager(),ninjaibot_template_post_id(),$t));}
 $media=$source==='local'?NinjaiBot_Template_Library::preset_media($id):array();
 if(is_wp_error($media)){ninjaibot_template_result($media);}
 ninjaibot_template_result(NinjaiBot_Template_Library::apply(NinjaiBot_Plugin::get_instance()->get_chatbot_manager(),ninjaibot_template_post_id(),$t,false,$media));
}
/** Import a .zip/.json template file: Free (export and the online catalog are Pro). */
function ninjaibot_import_template() {
 ninjaibot_template_authorize();
 if(isset($_FILES['template_file'])) {
  $file=$_FILES['template_file'];
  if(!is_array($file) || ($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK || !is_string($file['tmp_name']??null) || !is_uploaded_file($file['tmp_name']) || filesize($file['tmp_name'])>NinjaiBot_Template_Package::MAX_ZIP) {ninjaibot_template_result(NinjaiBot_Template_Library::error(__('Upload failed or exceeds the server limit.','botshido')));}
  $manager=NinjaiBot_Plugin::get_instance()->get_chatbot_manager();
  if(strtolower(pathinfo($file['name'],PATHINFO_EXTENSION))==='zip') {
   $package=NinjaiBot_Template_Package::read($file['tmp_name']);if(is_wp_error($package)){ninjaibot_template_result($package);}
   ninjaibot_template_result(NinjaiBot_Template_Package::apply($manager,ninjaibot_template_post_id(),$package));
  }
  if(filesize($file['tmp_name'])>NinjaiBot_Template_Library::MAX_BYTES){ninjaibot_template_result(NinjaiBot_Template_Library::error(__('The template is too large or invalid.','botshido')));}
  $t=NinjaiBot_Template_Library::decode(file_get_contents($file['tmp_name']));if(is_wp_error($t)){ninjaibot_template_result($t);}
  ninjaibot_template_result(NinjaiBot_Template_Library::apply($manager,ninjaibot_template_post_id(),$t));
 }

 $t=NinjaiBot_Template_Library::decode(isset($_POST['template_json'])?wp_unslash($_POST['template_json']):null);
 if(is_wp_error($t)){ninjaibot_template_result($t);}
 ninjaibot_template_result(NinjaiBot_Template_Library::apply(NinjaiBot_Plugin::get_instance()->get_chatbot_manager(),ninjaibot_template_post_id(),$t));
}
function ninjaibot_undo_template() {
 ninjaibot_template_authorize();
 ninjaibot_template_result(NinjaiBot_Template_Library::apply(NinjaiBot_Plugin::get_instance()->get_chatbot_manager(),ninjaibot_template_post_id(),null,true));
}
add_action('wp_ajax_ninjaibot_apply_template','ninjaibot_apply_template');
add_action('wp_ajax_ninjaibot_undo_template','ninjaibot_undo_template');

