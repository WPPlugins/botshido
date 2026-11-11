<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

require_once __DIR__ . '/ninjaibot-helpers.php';
require_once __DIR__ . '/ninjaibot-analytics-ajax.php';
require_once __DIR__ . '/ninjaibot-chat-ajax.php';
require_once __DIR__ . '/ninjaibot-content-blocks-ajax.php';
// Pro modules (guided flows, Lead Collector): stripped from the Free build,
// so they are loaded only when present.
foreach ( array( 'ninjaibot-flow-engine__premium_only.php', 'ninjaibot-lead-collector-ajax__premium_only.php' ) as $ninjaibot_pro_file ) {
  if ( file_exists( __DIR__ . '/' . $ninjaibot_pro_file ) ) {
    require_once __DIR__ . '/' . $ninjaibot_pro_file;
  }
}
unset( $ninjaibot_pro_file );
