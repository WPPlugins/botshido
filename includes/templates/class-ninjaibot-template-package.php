<?php
/** Image-bearing ZIP packages (import is Free, export Pro). Never extract archive paths to the filesystem. */
if (!defined('ABSPATH')) {exit;}
class NinjaiBot_Template_Package {
 const MAX_ZIP=20971520;
 const MAX_IMAGE=3145728;
 const MAX_TOTAL=16777216;
 public static function fields() {return array('fab_icon'=>'bot-bubble.webp','bot_avatar'=>'bot-avatar.webp','user_avatar'=>'user-avatar.webp','side_avatar'=>'side-avatar.webp','topbar_icon'=>'chat-icon.webp');}
 private static function fail($message) {return NinjaiBot_Template_Library::error($message);}
 private static function image_valid($bytes,$name) {
  if(!is_string($bytes) || strlen($bytes)>self::MAX_IMAGE){return false;}
  $info=@getimagesizefromstring($bytes);
  $mimes=array('png'=>'image/png','jpg'=>'image/jpeg','jpeg'=>'image/jpeg','webp'=>'image/webp');
  $ext=strtolower(pathinfo($name,PATHINFO_EXTENSION));
  return $info && isset($mimes[$ext]) && $info['mime']===$mimes[$ext] && $info[0]>0 && $info[1]>0 && $info[0]<=4096 && $info[1]<=4096 && $info[0]*$info[1]<=16777216;
 }
 public static function local_image($url) {
  $uploads=wp_upload_dir();
  foreach(array(array($uploads['baseurl'],$uploads['basedir']),array(NINJAIBOT_PLUGIN_URL,NINJAIBOT_PLUGIN_DIR)) as $root) {
   $base=rtrim($root[0],'/').'/';
   if(strpos($url,$base)!==0){continue;}
   $relative=rawurldecode(explode('?',substr($url,strlen($base)),2)[0]);
   if(strpos($relative,"\0")!==false){return false;}
   $file=realpath($root[1].'/'.$relative);$dir=realpath($root[1]);
   if($file && $dir && strpos(str_replace('\\','/',$file),rtrim(str_replace('\\','/',$dir),'/').'/')===0 && is_file($file) && filesize($file)<=self::MAX_IMAGE){return $file;}
  }
  return false;
 }
 public static function export($bot) {
  if(!class_exists('ZipArchive')){return self::fail(__('The PHP ZIP extension is required for template packages.','botshido'));}
  $template=NinjaiBot_Template_Library::export_bot($bot);if(is_wp_error($template)){return $template;}
  $images=array();$template['media']=array();
  foreach(self::fields() as $field=>$default) {
   $url=$bot->get_ui_setting($field,'');if(!$url){$url=NINJAIBOT_PLUGIN_URL.'assets/public/images/'.$default;}
   $file=self::local_image($url);
   if(!$file){return self::fail(sprintf(/* translators: %s: name of the image field. */ __('Cannot export image %s. Select a PNG, JPEG or WebP from this site\'s Media Library (maximum 3 MB).','botshido'),$field));}
   $name='images/'.$field.'.'.strtolower(pathinfo($file,PATHINFO_EXTENSION));$bytes=file_get_contents($file);
   if(!self::image_valid($bytes,$name)){return self::fail(sprintf(/* translators: %s: name of the image field. */ __('Invalid or oversized image: %s. Use PNG, JPEG or WebP up to 4096 pixels per side.','botshido'),$field));}
   $images[$name]=$bytes;$template['media'][$field]=$name;
  }
  $template['package_version']=1;
  $tmp=wp_tempnam('ninjaibot-template.zip');if(!$tmp){return self::fail(__('Could not create a temporary package.','botshido'));}
  $zip=new ZipArchive();$opened=false;
  try {
   if($zip->open($tmp,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true){return self::fail(__('Could not create the ZIP package.','botshido'));}$opened=true;
   if(!$zip->addFromString('template.json',wp_json_encode($template))){return self::fail(__('Could not create the ZIP package.','botshido'));}
   foreach($images as $name=>$bytes){if(!$zip->addFromString($name,$bytes)){return self::fail(__('Could not create the ZIP package.','botshido'));}}
   $ok=$zip->close();$opened=false;if(!$ok){return self::fail(__('Could not create the ZIP package.','botshido'));}
   return file_get_contents($tmp);
  } finally {if($opened){$zip->close();}wp_delete_file($tmp);}
 }
 public static function read($file) {
  if(!class_exists('ZipArchive')){return self::fail(__('The PHP ZIP extension is required for template packages.','botshido'));}
  if(!is_file($file) || filesize($file)>self::MAX_ZIP){return self::fail(__('The ZIP package is too large or invalid.','botshido'));}
  $zip=new ZipArchive();if($zip->open($file)!==true){return self::fail(__('Invalid ZIP package.','botshido'));}
  try {
   if($zip->numFiles<1 || $zip->numFiles>6){return self::fail(__('Unexpected files in the template package.','botshido'));}
   $files=array();$total=0;
   for($i=0;$i<$zip->numFiles;$i++) {
    $stat=$zip->statIndex($i);if(!$stat){return self::fail(__('Invalid ZIP package.','botshido'));}
    $name=$stat['name'];$max=$name==='template.json'?NinjaiBot_Template_Library::MAX_BYTES:self::MAX_IMAGE;
    if(isset($files[$name]) || !preg_match('~^(?:template\.json|images/(?:fab_icon|bot_avatar|user_avatar|side_avatar|topbar_icon)\.(?:png|jpg|jpeg|webp))$~D',$name) || $stat['size']>$max || !empty($stat['encryption_method'])){return self::fail(__('Unexpected files in the template package.','botshido'));}
    $total+=$stat['size'];if($total>self::MAX_TOTAL){return self::fail(__('The ZIP package is too large or invalid.','botshido'));}
    $bytes=$zip->getFromIndex($i,$max+1);
    if($bytes===false || strlen($bytes)!==$stat['size'] || strlen($bytes)>$max){return self::fail(__('Invalid ZIP package.','botshido'));}
    if($name!=='template.json' && !self::image_valid($bytes,$name)){return self::fail(__('The package contains an invalid image.','botshido'));}
    $files[$name]=$bytes;
   }
   $raw=json_decode($files['template.json']??'',true);
   if(!is_array($raw) || ($raw['package_version']??null)!==1 || !isset($raw['media']) || !is_array($raw['media'])){return self::fail(__('Invalid package manifest.','botshido'));}
   $template=NinjaiBot_Template_Library::validate($raw);if(is_wp_error($template)){return $template;}
   $media=array();$used=array('template.json'=>true);
   foreach($raw['media'] as $field=>$name) {
    if(!isset(self::fields()[$field]) || !is_string($name) || !isset($files[$name]) || $name==='template.json'){return self::fail(__('Invalid package image reference.','botshido'));}
    $media[$field]=array('name'=>basename($name),'bytes'=>$files[$name]);$used[$name]=true;
   }
   if(count($used)!==count($files)){return self::fail(__('Unexpected files in the template package.','botshido'));}
   return array('template'=>$template,'media'=>$media);
  } finally {$zip->close();}
 }
 public static function apply($manager,$id,$package) {
  if(!$manager->get_chatbot($id)){return self::fail(__('Chatbot not found.','botshido'));}
  if(!function_exists('media_handle_sideload')) {require_once ABSPATH.'wp-admin/includes/file.php';require_once ABSPATH.'wp-admin/includes/media.php';require_once ABSPATH.'wp-admin/includes/image.php';}
  $created=array();$urls=array();$success=false;
  try {
   foreach($package['media'] as $field=>$image) {
    $tmp=wp_tempnam($image['name']);if(!$tmp){return self::fail(__('Could not create a temporary image.','botshido'));}
    try {
     if(file_put_contents($tmp,$image['bytes'])!==strlen($image['bytes'])){return self::fail(__('Could not write the imported image.','botshido'));}
     $attachment=media_handle_sideload(array('name'=>$image['name'],'tmp_name'=>$tmp),0);
     if(is_wp_error($attachment)){return $attachment;}
     $created[]=$attachment;$url=wp_get_attachment_url($attachment);
     if(!$url){return self::fail(__('Could not resolve the imported image.','botshido'));}$urls[$field]=$url;
    } finally {if(is_file($tmp)){wp_delete_file($tmp);}}
   }
   $result=NinjaiBot_Template_Library::apply($manager,$id,$package['template'],false,$urls);
   $success=$result===true;return $result;
  } finally {if(!$success){foreach($created as $attachment){wp_delete_attachment($attachment,true);}}}
 }
}
