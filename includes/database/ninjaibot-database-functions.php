<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

function ninjaibot_create_table() {
  global $wpdb;
  $table_name = $wpdb->prefix . 'ninjaibot_conversations';

  $charset_collate = $wpdb->get_charset_collate();

  // dbDelta cannot parse "IF NOT EXISTS" (it would treat "IF" as the table
  // name and never apply schema upgrades) — plain CREATE TABLE is required.
  $sql = "CREATE TABLE $table_name (
        chatbot_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
        session_id VARCHAR(255) NOT NULL,
        conversation LONGTEXT NOT NULL,
        last_interaction DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL,
        handoff_status VARCHAR(20) NULL DEFAULT NULL,
        handoff_requested_at DATETIME NULL DEFAULT NULL,
        contact_email VARCHAR(191) NULL DEFAULT NULL,
        PRIMARY KEY  (chatbot_id, session_id),
        KEY session_id (session_id),
        KEY last_interaction (last_interaction),
        KEY handoff_status (handoff_status),
        KEY contact_email (contact_email)
    ) $charset_collate;";

  require_once ABSPATH . 'wp-admin/includes/upgrade.php';
  dbDelta( $sql );
}

/**
 * Create local knowledge-base tables.
 */
function ninjaibot_create_knowledge_tables() {
  global $wpdb;
  $charset_collate = $wpdb->get_charset_collate();
  $docs_table = $wpdb->prefix . 'ninjaibot_kb_docs';
  $chunks_table = $wpdb->prefix . 'ninjaibot_kb_chunks';

  $sql_docs = "CREATE TABLE $docs_table (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        chatbot_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
        source_key VARCHAR(191) NOT NULL,
        source_type VARCHAR(50) NOT NULL DEFAULT 'option',
        title VARCHAR(255) NOT NULL DEFAULT '',
        content_hash CHAR(32) NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        UNIQUE KEY source_key (source_key),
        KEY chatbot_id (chatbot_id)
    ) $charset_collate;";

  $sql_chunks = "CREATE TABLE $chunks_table (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        chatbot_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
        doc_id BIGINT UNSIGNED NOT NULL,
        chunk_index INT NOT NULL DEFAULT 0,
        chunk_text LONGTEXT NOT NULL,
        chunk_length INT NOT NULL DEFAULT 0,
        embedding LONGTEXT NULL DEFAULT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        KEY chatbot_id (chatbot_id),
        KEY doc_id (doc_id),
        FULLTEXT KEY chunk_text_ft (chunk_text)
    ) $charset_collate;";

  require_once ABSPATH . 'wp-admin/includes/upgrade.php';
  dbDelta( $sql_docs );
  dbDelta( $sql_chunks );
}

/**
 * Create analytics events table.
 */
function ninjaibot_create_analytics_table() {
  global $wpdb;
  $table = $wpdb->prefix . 'ninjaibot_analytics_events';
  $charset_collate = $wpdb->get_charset_collate();

  $sql = "CREATE TABLE $table (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        chatbot_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
        session_id VARCHAR(255) NOT NULL DEFAULT '',
        event_name VARCHAR(80) NOT NULL,
        variant VARCHAR(80) NOT NULL DEFAULT '',
        opener_slot SMALLINT UNSIGNED NULL DEFAULT NULL,
        opener_hash VARCHAR(32) NOT NULL DEFAULT '',
        opener_text VARCHAR(255) NOT NULL DEFAULT '',
        page_url TEXT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        KEY chatbot_created (chatbot_id,created_at),
        KEY event_created (event_name,created_at)
    ) $charset_collate;";

  require_once ABSPATH . 'wp-admin/includes/upgrade.php';
  dbDelta( $sql );
}

/**
 * Return the list of table names that this plugin owns and is allowed to
 * modify with raw DDL/DML statements.
 *
 * @return string[]
 */
function ninjaibot_get_allowed_tables() {
  global $wpdb;
  return array(
    $wpdb->prefix . 'ninjaibot_conversations',
    $wpdb->prefix . 'ninjaibot_analytics_events',
    $wpdb->prefix . 'ninjaibot_kb_docs',
    $wpdb->prefix . 'ninjaibot_kb_chunks',
    $wpdb->prefix . 'ninjaibot_chatbots',
  );
}

/**
 * Check whether a table name is in the plugin's allowed-table list.
 *
 * @param string $table_name Table name to validate.
 * @return bool
 */
function ninjaibot_is_allowed_table( $table_name ) {
  return in_array( (string) $table_name, ninjaibot_get_allowed_tables(), true );
}

function ninjaibot_flush_table_schema_cache( $table_name = '' ) {
  global $ninjaibot_table_schema_cache;

  if ( ! is_array( $ninjaibot_table_schema_cache ) ) {
    $ninjaibot_table_schema_cache = array(
      'columns' => array(),
      'indexes' => array(),
      'tables'  => array(),
    );
  }

  $table_name = (string) $table_name;
  if ( '' === $table_name ) {
    $ninjaibot_table_schema_cache = array(
      'columns' => array(),
      'indexes' => array(),
      'tables'  => array(),
    );
    // Also clear all persistent transient caches — table name is unknown so
    // we cannot target them individually; a full flush is the safe choice here.
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_ninjaibot_schema_%' OR option_name LIKE '_transient_timeout_ninjaibot_schema_%'" );
    return;
  }

  unset( $ninjaibot_table_schema_cache['columns'][ $table_name ] );
  unset( $ninjaibot_table_schema_cache['indexes'][ $table_name ] );
  unset( $ninjaibot_table_schema_cache['tables'][ $table_name ] );

  // Invalidate the corresponding persistent transients so the next request
  // re-runs SHOW COLUMNS / SHOW INDEX and picks up any schema changes.
  delete_transient( 'ninjaibot_schema_cols_' . md5( $table_name ) );
  delete_transient( 'ninjaibot_schema_idx_' . md5( $table_name ) );
}

function ninjaibot_get_table_columns( $table_name ) {
  global $wpdb, $ninjaibot_table_schema_cache;

  $table_name = (string) $table_name;
  if ( '' === $table_name ) {
    return array();
  }

  if ( ! ninjaibot_is_allowed_table( $table_name ) ) {
    return array();
  }

  if ( ! is_array( $ninjaibot_table_schema_cache ) ) {
    $ninjaibot_table_schema_cache = array(
      'columns' => array(),
      'indexes' => array(),
      'tables'  => array(),
    );
  }

  if ( ! isset( $ninjaibot_table_schema_cache['columns'][ $table_name ] ) ) {
    $transient_key = 'ninjaibot_schema_cols_' . md5( $table_name );
    $cached        = get_transient( $transient_key );

    if ( false !== $cached && is_array( $cached ) ) {
      $ninjaibot_table_schema_cache['columns'][ $table_name ] = $cached;
    } else {
      // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
      $columns = $wpdb->get_col( "SHOW COLUMNS FROM {$table_name}", 0 );
      $columns = is_array( $columns ) ? $columns : array();
      $ninjaibot_table_schema_cache['columns'][ $table_name ] = $columns;
      set_transient( $transient_key, $columns, DAY_IN_SECONDS );
    }
  }

  return $ninjaibot_table_schema_cache['columns'][ $table_name ];
}

function ninjaibot_get_table_indexes( $table_name ) {
  global $wpdb, $ninjaibot_table_schema_cache;

  $table_name = (string) $table_name;
  if ( '' === $table_name ) {
    return array();
  }

  if ( ! ninjaibot_is_allowed_table( $table_name ) ) {
    return array();
  }

  if ( ! is_array( $ninjaibot_table_schema_cache ) ) {
    $ninjaibot_table_schema_cache = array(
      'columns' => array(),
      'indexes' => array(),
      'tables'  => array(),
    );
  }

  if ( ! isset( $ninjaibot_table_schema_cache['indexes'][ $table_name ] ) ) {
    $transient_key = 'ninjaibot_schema_idx_' . md5( $table_name );
    $cached        = get_transient( $transient_key );

    if ( false !== $cached && is_array( $cached ) ) {
      $ninjaibot_table_schema_cache['indexes'][ $table_name ] = $cached;
    } else {
      // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
      $indexes = $wpdb->get_results( "SHOW INDEX FROM {$table_name}", ARRAY_A );
      $indexes = is_array( $indexes ) ? $indexes : array();
      $ninjaibot_table_schema_cache['indexes'][ $table_name ] = $indexes;
      set_transient( $transient_key, $indexes, DAY_IN_SECONDS );
    }
  }

  return $ninjaibot_table_schema_cache['indexes'][ $table_name ];
}

function ninjaibot_table_has_column( $table_name, $column_name ) {
  $table_name = (string) $table_name;
  $column_name = (string) $column_name;
  if ( '' === $table_name || '' === $column_name ) {
    return false;
  }

  return in_array( $column_name, ninjaibot_get_table_columns( $table_name ), true );
}

function ninjaibot_table_has_index( $table_name, $index_name ) {
  $indexes = ninjaibot_get_table_indexes( $table_name );
  if ( empty( $indexes ) ) {
    return false;
  }

  foreach ( $indexes as $index ) {
    if ( isset( $index['Key_name'] ) && $index_name === (string) $index['Key_name'] ) {
      return true;
    }
  }

  return false;
}

function ninjaibot_conversations_has_chatbot_primary_key( $table_name ) {
  $indexes = ninjaibot_get_table_indexes( $table_name );
  if ( empty( $indexes ) ) {
    return false;
  }

  // MySQL numbers Seq_in_index from 1; the SQLite translator used by Studio
  // and WordPress Playground reports 0 for every column. Keying by it alone
  // made the second column overwrite the first, so the key always looked
  // wrong and activation tried an unsupported DROP/ADD PRIMARY KEY. Sort by
  // position, falling back to the row order.
  $parts = array();
  foreach ( $indexes as $position => $row ) {
    if ( ! isset( $row['Key_name'], $row['Column_name'] ) || 'PRIMARY' !== (string) $row['Key_name'] ) {
      continue;
    }
    $parts[] = array(
      'seq'  => isset( $row['Seq_in_index'] ) ? (int) $row['Seq_in_index'] : 0,
      'pos'  => (int) $position,
      'name' => (string) $row['Column_name'],
    );
  }

  if ( empty( $parts ) ) {
    return false;
  }

  usort(
    $parts,
    static function ( $a, $b ) {
      return $a['seq'] === $b['seq'] ? $a['pos'] <=> $b['pos'] : $a['seq'] <=> $b['seq'];
    }
  );

  return array( 'chatbot_id', 'session_id' ) === array_column( $parts, 'name' );
}

function ninjaibot_maybe_add_chatbot_storage_columns() {
  global $wpdb;

  $conversation_table = $wpdb->prefix . 'ninjaibot_conversations';
  $analytics_table    = $wpdb->prefix . 'ninjaibot_analytics_events';
  $docs_table         = $wpdb->prefix . 'ninjaibot_kb_docs';
  $chunks_table       = $wpdb->prefix . 'ninjaibot_kb_chunks';

  // All table names are hardcoded above, but we validate them against the
  // allowlist as a defence-in-depth measure.
  foreach ( array( $conversation_table, $analytics_table, $docs_table, $chunks_table ) as $_t ) {
    if ( ! ninjaibot_is_allowed_table( $_t ) ) {
      return;
    }
  }

  if ( ninjaibot_table_has_column( $conversation_table, 'session_id' ) && ! ninjaibot_table_has_column( $conversation_table, 'chatbot_id' ) ) {
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $wpdb->query( "ALTER TABLE `{$conversation_table}` ADD COLUMN chatbot_id BIGINT UNSIGNED NOT NULL DEFAULT 0 FIRST" );
    ninjaibot_flush_table_schema_cache( $conversation_table );
  }
  if ( ninjaibot_table_has_column( $conversation_table, 'chatbot_id' ) && ! ninjaibot_conversations_has_chatbot_primary_key( $conversation_table ) ) {
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $wpdb->query( "ALTER TABLE `{$conversation_table}` DROP PRIMARY KEY, ADD PRIMARY KEY (chatbot_id, session_id)" );
    ninjaibot_flush_table_schema_cache( $conversation_table );
  }
  if ( ninjaibot_table_has_column( $conversation_table, 'chatbot_id' ) && ! ninjaibot_table_has_index( $conversation_table, 'chatbot_id' ) ) {
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $wpdb->query( "ALTER TABLE `{$conversation_table}` ADD KEY chatbot_id (chatbot_id)" );
    ninjaibot_flush_table_schema_cache( $conversation_table );
  }
  if ( ninjaibot_table_has_column( $analytics_table, 'session_id' ) && ! ninjaibot_table_has_column( $analytics_table, 'chatbot_id' ) ) {
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $wpdb->query( "ALTER TABLE `{$analytics_table}` ADD COLUMN chatbot_id BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER id" );
    ninjaibot_flush_table_schema_cache( $analytics_table );
  }
  if ( ninjaibot_table_has_column( $analytics_table, 'chatbot_id' ) && ! ninjaibot_table_has_index( $analytics_table, 'chatbot_id' ) ) {
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $wpdb->query( "ALTER TABLE `{$analytics_table}` ADD KEY chatbot_id (chatbot_id)" );
    ninjaibot_flush_table_schema_cache( $analytics_table );
  }
  if ( ninjaibot_table_has_column( $docs_table, 'source_key' ) && ! ninjaibot_table_has_column( $docs_table, 'chatbot_id' ) ) {
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $wpdb->query( "ALTER TABLE `{$docs_table}` ADD COLUMN chatbot_id BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER id" );
    ninjaibot_flush_table_schema_cache( $docs_table );
  }
  if ( ninjaibot_table_has_column( $docs_table, 'chatbot_id' ) && ! ninjaibot_table_has_index( $docs_table, 'chatbot_id' ) ) {
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $wpdb->query( "ALTER TABLE `{$docs_table}` ADD KEY chatbot_id (chatbot_id)" );
    ninjaibot_flush_table_schema_cache( $docs_table );
  }
  if ( ninjaibot_table_has_column( $chunks_table, 'doc_id' ) && ! ninjaibot_table_has_column( $chunks_table, 'chatbot_id' ) ) {
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $wpdb->query( "ALTER TABLE `{$chunks_table}` ADD COLUMN chatbot_id BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER id" );
    ninjaibot_flush_table_schema_cache( $chunks_table );
  }
  if ( ninjaibot_table_has_column( $chunks_table, 'chatbot_id' ) && ! ninjaibot_table_has_index( $chunks_table, 'chatbot_id' ) ) {
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $wpdb->query( "ALTER TABLE `{$chunks_table}` ADD KEY chatbot_id (chatbot_id)" );
    ninjaibot_flush_table_schema_cache( $chunks_table );
  }
  if ( ninjaibot_table_has_column( $chunks_table, 'chunk_length' ) && ! ninjaibot_table_has_column( $chunks_table, 'embedding' ) ) {
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $wpdb->query( "ALTER TABLE `{$chunks_table}` ADD COLUMN embedding LONGTEXT NULL DEFAULT NULL AFTER chunk_length" );
    ninjaibot_flush_table_schema_cache( $chunks_table );
  }
}

function ninjaibot_table_exists( $table_name ) {
  global $wpdb, $ninjaibot_table_schema_cache;

  $table_name = (string) $table_name;
  if ( '' === $table_name ) {
    return false;
  }

  if ( ! is_array( $ninjaibot_table_schema_cache ) ) {
    $ninjaibot_table_schema_cache = array(
      'columns' => array(),
      'indexes' => array(),
      'tables'  => array(),
    );
  }

  if ( ! isset( $ninjaibot_table_schema_cache['tables'][ $table_name ] ) ) {
    $existing_table = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_name ) );
    $ninjaibot_table_schema_cache['tables'][ $table_name ] = ( $table_name === (string) $existing_table );
  }

  return (bool) $ninjaibot_table_schema_cache['tables'][ $table_name ];
}

function ninjaibot_migrate_analytics_privacy_data() {
  global $wpdb;

  $table = $wpdb->prefix . 'ninjaibot_analytics_events';
  if ( ! ninjaibot_table_exists( $table ) || ! ninjaibot_table_has_column( $table, 'session_id' ) ) {
    return;
  }

  $batch_size = 200;
  $last_id = 0;

  do {
    $rows = $wpdb->get_results(
      $wpdb->prepare(
        "SELECT id, session_id, page_url FROM {$table} WHERE id > %d ORDER BY id ASC LIMIT %d",
        $last_id,
        $batch_size
      ),
      ARRAY_A
    );

    if ( ! is_array( $rows ) || empty( $rows ) ) {
      break;
    }

    foreach ( $rows as $row ) {
      $last_id = isset( $row['id'] ) ? absint( $row['id'] ) : $last_id;
      if ( $last_id <= 0 ) {
        continue;
      }

      $raw_session_id = isset( $row['session_id'] ) ? (string) $row['session_id'] : '';
      $raw_page_url = isset( $row['page_url'] ) ? (string) $row['page_url'] : '';

      $normalized_session_id = $raw_session_id;
      if ( '' !== $raw_session_id && ! preg_match( '/^[a-f0-9]{64}$/i', $raw_session_id ) ) {
        $normalized_session_id = function_exists( 'ninjaibot_anonymize_analytics_session_id' )
          ? ninjaibot_anonymize_analytics_session_id( $raw_session_id )
          : $raw_session_id;
      }

      $normalized_page_url = $raw_page_url;
      if ( '' !== $raw_page_url ) {
        $normalized_page_url = function_exists( 'ninjaibot_minimize_tracking_page_url' )
          ? ninjaibot_minimize_tracking_page_url( $raw_page_url )
          : esc_url_raw( $raw_page_url );
      }

      if ( $normalized_session_id === $raw_session_id && $normalized_page_url === $raw_page_url ) {
        continue;
      }

      $wpdb->update(
        $table,
        array(
          'session_id' => $normalized_session_id,
          'page_url'   => $normalized_page_url,
        ),
        array( 'id' => $last_id ),
        array( '%s', '%s' ),
        array( '%d' )
      );
    }
  } while ( count( $rows ) === $batch_size );
}

// Database upgrades are handled by NinjaiBot_Plugin::maybe_run_upgrade_routines(),
// gated by NINJAIBOT_DB_VERSION (see botshido.php).

/**
 * Split raw text into chunks for retrieval.
 *
 * Splits by paragraph boundaries first, then by sentence endings, then by
 * words as a last resort. Chunks are ≤700 characters with a 120-character
 * overlap so context is not lost at boundaries.
 *
 * @param string $text Raw text (HTML will be stripped internally).
 * @return array
 */
function ninjaibot_chunk_text( $text ) {
  $text = wp_strip_all_tags( (string) $text );
  $text = trim( $text );
  if ( '' === $text ) {
    return array();
  }

  $max_len = 700;
  $overlap  = 120;

  // Build a flat list of sentence-level units, preserving paragraph breaks.
  $raw_units  = array();
  $paragraphs = preg_split( '/\n\s*\n/', $text, -1, PREG_SPLIT_NO_EMPTY );
  foreach ( $paragraphs as $para ) {
    $para = trim( preg_replace( '/[ \t]+/', ' ', $para ) );
    if ( '' === $para ) {
      continue;
    }
    $sentences = preg_split( '/(?<=[.!?])\s+/', $para, -1, PREG_SPLIT_NO_EMPTY );
    foreach ( $sentences as $s ) {
      $s = trim( $s );
      if ( '' !== $s ) {
        $raw_units[] = $s;
      }
    }
  }

  if ( empty( $raw_units ) ) {
    return array();
  }

  // Returns the overlap tail of $buf (a word-boundary-aware suffix).
  $get_overlap = static function ( $buf ) use ( $overlap ) {
    if ( strlen( $buf ) <= $overlap ) {
      return $buf;
    }
    $cut   = strlen( $buf ) - $overlap;
    $space = strpos( $buf, ' ', $cut );
    return false !== $space ? ltrim( substr( $buf, $space ) ) : substr( $buf, $cut );
  };

  $chunks  = array();
  $current = '';

  foreach ( $raw_units as $unit ) {
    // Unit itself exceeds max_len: fall back to word-by-word splitting.
    if ( strlen( $unit ) > $max_len ) {
      if ( '' !== $current ) {
        $chunks[] = $current;
        $current  = $get_overlap( $current );
      }
      foreach ( explode( ' ', $unit ) as $word ) {
        $candidate = '' === $current ? $word : $current . ' ' . $word;
        if ( strlen( $candidate ) > $max_len ) {
          if ( '' !== $current ) {
            $chunks[] = $current;
            $current  = $get_overlap( $current );
          }
          $current = $word;
        } else {
          $current = $candidate;
        }
      }
      continue;
    }

    $candidate = '' === $current ? $unit : $current . ' ' . $unit;
    if ( strlen( $candidate ) > $max_len ) {
      $chunks[] = $current;
      $tail     = $get_overlap( $current );
      $current  = '' === $tail ? $unit : $tail . ' ' . $unit;
    } else {
      $current = $candidate;
    }
  }

  if ( '' !== trim( $current ) ) {
    $chunks[] = trim( $current );
  }

  return array_values( array_unique( array_filter( array_map( 'trim', $chunks ) ) ) );
}

/**
 * Extract plain text from post_content, preserving paragraph boundaries.
 *
 * When the content contains Gutenberg blocks, parse_blocks() is used so that
 * media-only blocks (images, video, audio, etc.) are skipped and each text
 * block contributes a separate paragraph. Falls back to strip_shortcodes +
 * wp_strip_all_tags for classic-editor content.
 *
 * @param string $post_content Raw post_content value.
 * @return string Plain text with double-newline paragraph breaks.
 */
function ninjaibot_extract_post_text( $post_content ) {
  $post_content = (string) $post_content;

  if ( ! function_exists( 'parse_blocks' ) || false === strpos( $post_content, '<!-- wp:' ) ) {
    return trim( wp_strip_all_tags( strip_shortcodes( $post_content ) ) );
  }

  $skip_types = array(
    'core/image', 'core/gallery', 'core/video', 'core/audio',
    'core/file', 'core/spacer', 'core/separator', 'core/html',
    'core/shortcode',
  );

  $parts  = array();
  $blocks = parse_blocks( $post_content );

  foreach ( $blocks as $block ) {
    $name = isset( $block['blockName'] ) ? (string) $block['blockName'] : '';
    if ( '' !== $name && in_array( $name, $skip_types, true ) ) {
      continue;
    }
    $html = isset( $block['innerHTML'] ) ? (string) $block['innerHTML'] : '';
    $text = trim( wp_strip_all_tags( $html ) );
    if ( '' !== $text ) {
      $parts[] = $text;
    }
  }

  return implode( "\n\n", $parts );
}

function ninjaibot_get_chatbot_manager_instance() {
  if ( class_exists( 'NinjaiBot_Plugin' ) && method_exists( 'NinjaiBot_Plugin', 'get_instance' ) ) {
    $plugin = NinjaiBot_Plugin::get_instance();
    if ( $plugin instanceof NinjaiBot_Plugin && method_exists( $plugin, 'get_chatbot_manager' ) ) {
      return $plugin->get_chatbot_manager();
    }
  }

  return null;
}

function ninjaibot_get_kb_chatbot_context( $chatbot_id = 0 ) {
  $chatbot_id = absint( $chatbot_id );

  if ( $chatbot_id > 0 ) {
    // Indexing also serves inactive bots. Resolve the exact record, never the
    // public resolver's default fallback (which could use another bot's keys).
    $manager = ninjaibot_get_chatbot_manager_instance();
    $chatbot = $manager instanceof NinjaiBot_Chatbot_Manager ? $manager->get_chatbot( $chatbot_id ) : null;
    return new NinjaiBot_Chatbot_Context( $chatbot );
  }

  if ( function_exists( 'ninjaibot_get_current_chatbot_context' ) ) {
    $context = ninjaibot_get_current_chatbot_context();
    if ( $context instanceof NinjaiBot_Chatbot_Context ) {
      return $context;
    }
  }

  if ( class_exists( 'NinjaiBot_Plugin' ) && method_exists( 'NinjaiBot_Plugin', 'get_instance' ) ) {
    $plugin = NinjaiBot_Plugin::get_instance();
    if ( $plugin instanceof NinjaiBot_Plugin && method_exists( $plugin, 'get_chatbot_config_resolver' ) ) {
      $resolver = $plugin->get_chatbot_config_resolver();
      if ( $resolver instanceof NinjaiBot_Chatbot_Config_Resolver ) {
        return $resolver->get_default_context();
      }
    }
  }

  return null;
}

function ninjaibot_get_kb_chatbot_id( $chatbot_id = 0 ) {
  $context = ninjaibot_get_kb_chatbot_context( $chatbot_id );
  return $context instanceof NinjaiBot_Chatbot_Context ? $context->get_chatbot_id() : 0;
}

function ninjaibot_get_kb_config_value( $chatbot_id, $config_key, $legacy_option, $default = array() ) {
  $context = ninjaibot_get_kb_chatbot_context( $chatbot_id );
  if ( $context instanceof NinjaiBot_Chatbot_Context ) {
    $value = $context->get_config_value( $config_key, null );
    if ( null !== $value && '' !== $value ) {
      return $value;
    }
  }

  return get_option( $legacy_option, $default );
}

function ninjaibot_update_kb_config_value( $chatbot_id, $config_key, $legacy_option, $value ) {
  $chatbot_id = absint( $chatbot_id );
  $manager = ninjaibot_get_chatbot_manager_instance();

  if ( $chatbot_id > 0 && $manager instanceof NinjaiBot_Chatbot_Manager ) {
    $chatbot = $manager->get_chatbot( $chatbot_id );
    if ( $chatbot instanceof NinjaiBot_Chatbot_Model ) {
      $chatbot_data = $chatbot->to_array();
      $configuration = isset( $chatbot_data['configuration'] ) && is_array( $chatbot_data['configuration'] ) ? $chatbot_data['configuration'] : array();
      $configuration[ $config_key ] = $value;
      $chatbot_data['configuration'] = $configuration;
      $manager->update_chatbot( $chatbot_id, $chatbot_data );
      return;
    }
  }

  update_option( $legacy_option, $value );
}

function ninjaibot_build_kb_source_key( $chatbot_id, $source_key ) {
  $chatbot_id = absint( $chatbot_id );
  $source_key = (string) $source_key;

  if ( $chatbot_id <= 0 ) {
    return $source_key;
  }

  return 'chatbot:' . $chatbot_id . '|' . $source_key;
}

/**
 * Active site languages as code => native name, from Polylang or WPML.
 * Empty array when no supported multilingual plugin is active.
 *
 * @return array<string, string>
 */
function ninjaibot_get_active_content_languages() {
  $languages = array();

  if ( function_exists( 'pll_languages_list' ) ) {
    $slugs = (array) pll_languages_list( array( 'fields' => 'slug' ) );
    $names = (array) pll_languages_list( array( 'fields' => 'name' ) );
    foreach ( $slugs as $i => $slug ) {
      $slug = sanitize_key( (string) $slug );
      if ( '' !== $slug ) {
        $languages[ $slug ] = isset( $names[ $i ] ) ? (string) $names[ $i ] : $slug;
      }
    }

    return $languages;
  }

  if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
    $wpml_languages = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) );
    foreach ( (array) $wpml_languages as $code => $language ) {
      $code = sanitize_key( (string) $code );
      if ( '' !== $code ) {
        $languages[ $code ] = isset( $language['native_name'] ) ? (string) $language['native_name'] : $code;
      }
    }
  }

  return $languages;
}

/**
 * KB content language configured for a chatbot. Empty string means
 * "all languages" (or no multilingual plugin active).
 *
 * @param int $chatbot_id Chatbot ID.
 * @return string Validated language code or ''.
 */
function ninjaibot_get_kb_language( $chatbot_id = 0 ) {
  $active_languages = ninjaibot_get_active_content_languages();
  if ( empty( $active_languages ) ) {
    return '';
  }

  $lang = function_exists( 'ninjaibot_get_kb_config_value' )
    ? (string) ninjaibot_get_kb_config_value( $chatbot_id, 'kb_language', 'ninjaibot_kb_language', '' )
    : (string) get_option( 'ninjaibot_kb_language', '' );
  $lang = sanitize_key( $lang );

  return isset( $active_languages[ $lang ] ) ? $lang : '';
}

/**
 * Restrict WP_Query/get_posts args to one language.
 *
 * Polylang honors a 'lang' query var even with suppress_filters; WPML filters
 * the SQL instead, so its queries need suppress_filters=false plus a language
 * switch around the query (see ninjaibot_switch_kb_language()).
 *
 * @param array  $args Query args.
 * @param string $lang Language code ('' = no restriction).
 * @return array
 */
function ninjaibot_add_kb_language_query_args( $args, $lang ) {
  if ( '' === $lang ) {
    return $args;
  }

  if ( function_exists( 'pll_languages_list' ) ) {
    $args['lang'] = $lang;
  } elseif ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
    $args['suppress_filters'] = false;
  }

  return $args;
}

/**
 * Switch WPML to the given language before a query. No-op for Polylang.
 *
 * @param string $lang Language code ('' = no switch).
 * @return string|null Previous language code to pass to
 *                     ninjaibot_restore_kb_language(), or null if unchanged.
 */
function ninjaibot_switch_kb_language( $lang ) {
  if ( '' === $lang || function_exists( 'pll_languages_list' ) || ! defined( 'ICL_SITEPRESS_VERSION' ) ) {
    return null;
  }

  $previous = apply_filters( 'wpml_current_language', null );
  do_action( 'wpml_switch_language', $lang );

  return is_string( $previous ) ? $previous : null;
}

/**
 * Restore the WPML language after a query.
 *
 * @param string|null $previous Value returned by ninjaibot_switch_kb_language().
 * @return void
 */
function ninjaibot_restore_kb_language( $previous ) {
  if ( null !== $previous && defined( 'ICL_SITEPRESS_VERSION' ) ) {
    do_action( 'wpml_switch_language', $previous );
  }
}

function ninjaibot_sync_training_data_to_kb( $training_data, $chatbot_id = 0 ) {
  global $wpdb;

  $chatbot_id = function_exists( 'ninjaibot_get_kb_chatbot_id' ) ? ninjaibot_get_kb_chatbot_id( $chatbot_id ) : absint( $chatbot_id );
  $training_data = (string) $training_data;
  $hash = md5( $training_data );
  $stored_hash = function_exists( 'ninjaibot_get_kb_config_value' )
    ? (string) ninjaibot_get_kb_config_value( $chatbot_id, 'kb_training_hash', 'ninjaibot_kb_training_hash', '' )
    : (string) get_option( 'ninjaibot_kb_training_hash', '' );
  if ( $hash === $stored_hash ) {
    // Hash matches but verify chunks actually exist — a mismatched state can occur after
    // fresh installs or table recreation. If the table is empty, fall through to re-index.
    ninjaibot_create_knowledge_tables();
    $docs_table_check   = $wpdb->prefix . 'ninjaibot_kb_docs';
    $chunks_table_check = $wpdb->prefix . 'ninjaibot_kb_chunks';
    $source_key_check   = function_exists( 'ninjaibot_build_kb_source_key' )
      ? ninjaibot_build_kb_source_key( $chatbot_id, 'option:custom_ai_chatbot_training_data' )
      : 'option:custom_ai_chatbot_training_data';
    $chunk_count = (int) $wpdb->get_var(
      $wpdb->prepare(
        "SELECT COUNT(*) FROM $chunks_table_check c INNER JOIN $docs_table_check d ON d.id = c.doc_id WHERE d.source_key = %s",
        $source_key_check
      )
    );
    if ( $chunk_count > 0 ) {
      return; // Hash matches AND chunks exist — nothing to do.
    }
    // Hash matches but no chunks found — force re-index by resetting the stored hash.
    if ( function_exists( 'ninjaibot_update_kb_config_value' ) ) {
      ninjaibot_update_kb_config_value( $chatbot_id, 'kb_training_hash', 'ninjaibot_kb_training_hash', '' );
    } else {
      delete_option( 'ninjaibot_kb_training_hash' );
    }
  }

  ninjaibot_create_knowledge_tables();

  $docs_table = $wpdb->prefix . 'ninjaibot_kb_docs';
  $chunks_table = $wpdb->prefix . 'ninjaibot_kb_chunks';
  $docs_has_chatbot_id = function_exists( 'ninjaibot_table_has_column' ) && ninjaibot_table_has_column( $docs_table, 'chatbot_id' );
  $chunks_has_chatbot_id = function_exists( 'ninjaibot_table_has_column' ) && ninjaibot_table_has_column( $chunks_table, 'chatbot_id' );
  $source_key = function_exists( 'ninjaibot_build_kb_source_key' ) ? ninjaibot_build_kb_source_key( $chatbot_id, 'option:custom_ai_chatbot_training_data' ) : 'option:custom_ai_chatbot_training_data';

  if ( $docs_has_chatbot_id && $chatbot_id > 0 ) {
    $existing_doc_id = (int) $wpdb->get_var(
      $wpdb->prepare( "SELECT id FROM $docs_table WHERE source_key = %s AND chatbot_id = %d LIMIT 1", $source_key, $chatbot_id )
    );
  } else {
    $existing_doc_id = (int) $wpdb->get_var(
      $wpdb->prepare( "SELECT id FROM $docs_table WHERE source_key = %s LIMIT 1", $source_key )
    );
  }

  if ( $existing_doc_id > 0 ) {
    $wpdb->delete( $chunks_table, array( 'doc_id' => $existing_doc_id ), array( '%d' ) );
    $doc_update = array(
      'source_key'   => $source_key,
      'content_hash' => $hash,
      'title'        => 'Training Data',
      'source_type'  => 'option',
    );
    $doc_update_format = array( '%s', '%s', '%s', '%s' );
    if ( $docs_has_chatbot_id ) {
      $doc_update['chatbot_id'] = $chatbot_id;
      $doc_update_format[] = '%d';
    }
    $wpdb->update( $docs_table, $doc_update, array( 'id' => $existing_doc_id ), $doc_update_format, array( '%d' ) );
    $doc_id = $existing_doc_id;
  } else {
    $doc_insert = array(
      'source_key'   => $source_key,
      'source_type'  => 'option',
      'title'        => 'Training Data',
      'content_hash' => $hash,
    );
    $doc_insert_format = array( '%s', '%s', '%s', '%s' );
    if ( $docs_has_chatbot_id ) {
      $doc_insert['chatbot_id'] = $chatbot_id;
      $doc_insert_format[] = '%d';
    }
    $wpdb->insert( $docs_table, $doc_insert, $doc_insert_format );
    $doc_id = (int) $wpdb->insert_id;
  }

  if ( $doc_id > 0 ) {
    $chunks_has_embedding = function_exists( 'ninjaibot_table_has_column' ) && ninjaibot_table_has_column( $chunks_table, 'embedding' );
    $embed_config = ( $chunks_has_embedding && class_exists( 'NinjaiBot_Embedding_Service' ) && NinjaiBot_Embedding_Service::is_enabled() )
      ? NinjaiBot_Embedding_Service::resolve_config( $chatbot_id )
      : null;
    $chunks = ninjaibot_chunk_text( $training_data );
    foreach ( $chunks as $i => $chunk ) {
      $chunk_insert = array(
        'doc_id'       => $doc_id,
        'chunk_index'  => (int) $i,
        'chunk_text'   => $chunk,
        'chunk_length' => strlen( $chunk ),
      );
      $chunk_format = array( '%d', '%d', '%s', '%d' );
      if ( $chunks_has_chatbot_id ) {
        $chunk_insert['chatbot_id'] = $chatbot_id;
        $chunk_format[] = '%d';
      }
      $wpdb->insert( $chunks_table, $chunk_insert, $chunk_format );

      if ( $embed_config ) {
        $vector = NinjaiBot_Embedding_Service::generate( $chunk, $embed_config['api_key'], $embed_config['provider'], $embed_config['model'] );
        if ( $vector ) {
          $wpdb->update( $chunks_table, array( 'embedding' => wp_json_encode( $vector ) ), array( 'id' => (int) $wpdb->insert_id ), array( '%s' ), array( '%d' ) );
        }
      }
    }
  }

  if ( function_exists( 'ninjaibot_update_kb_config_value' ) ) {
    ninjaibot_update_kb_config_value( $chatbot_id, 'kb_training_hash', 'ninjaibot_kb_training_hash', $hash );
  } else {
    update_option( 'ninjaibot_kb_training_hash', $hash );
  }
}

/**
 * Sync FAQ pairs into the Knowledge Base.
 *
 * Each {question, answer} pair is stored as its own chunk so that the question
 * text matches user queries directly during RAG retrieval.
 *
 * @param array $faq_pairs Array of ['question' => string, 'answer' => string].
 * @param int   $chatbot_id Chatbot ID (0 = global/legacy).
 * @return void
 */
function ninjaibot_sync_faq_to_kb( $faq_pairs, $chatbot_id = 0 ) {
  global $wpdb;

  $chatbot_id = function_exists( 'ninjaibot_get_kb_chatbot_id' ) ? ninjaibot_get_kb_chatbot_id( $chatbot_id ) : absint( $chatbot_id );
  $faq_pairs  = is_array( $faq_pairs ) ? $faq_pairs : array();

  // Build normalised pairs, skipping incomplete entries.
  $valid_pairs = array();
  foreach ( $faq_pairs as $pair ) {
    $q = isset( $pair['question'] ) ? trim( (string) $pair['question'] ) : '';
    $a = isset( $pair['answer'] )   ? trim( (string) $pair['answer'] )   : '';
    if ( '' !== $q && '' !== $a ) {
      $valid_pairs[] = array( 'question' => $q, 'answer' => $a );
    }
  }

  $hash        = md5( wp_json_encode( $valid_pairs ) );
  $stored_hash = function_exists( 'ninjaibot_get_kb_config_value' )
    ? (string) ninjaibot_get_kb_config_value( $chatbot_id, 'kb_faq_hash', 'ninjaibot_kb_faq_hash', '' )
    : (string) get_option( 'ninjaibot_kb_faq_hash', '' );

  if ( $hash === $stored_hash && ! empty( $valid_pairs ) ) {
    return;
  }

  ninjaibot_create_knowledge_tables();

  $docs_table   = $wpdb->prefix . 'ninjaibot_kb_docs';
  $chunks_table = $wpdb->prefix . 'ninjaibot_kb_chunks';

  $docs_has_chatbot_id   = function_exists( 'ninjaibot_table_has_column' ) && ninjaibot_table_has_column( $docs_table, 'chatbot_id' );
  $chunks_has_chatbot_id = function_exists( 'ninjaibot_table_has_column' ) && ninjaibot_table_has_column( $chunks_table, 'chatbot_id' );
  $chunks_has_embedding  = function_exists( 'ninjaibot_table_has_column' ) && ninjaibot_table_has_column( $chunks_table, 'embedding' );

  $source_key = function_exists( 'ninjaibot_build_kb_source_key' )
    ? ninjaibot_build_kb_source_key( $chatbot_id, 'faq:pairs' )
    : 'faq:pairs';

  // Upsert doc record.
  if ( $docs_has_chatbot_id && $chatbot_id > 0 ) {
    $existing_doc_id = (int) $wpdb->get_var(
      $wpdb->prepare( "SELECT id FROM $docs_table WHERE source_key = %s AND chatbot_id = %d LIMIT 1", $source_key, $chatbot_id )
    );
  } else {
    $existing_doc_id = (int) $wpdb->get_var(
      $wpdb->prepare( "SELECT id FROM $docs_table WHERE source_key = %s LIMIT 1", $source_key )
    );
  }

  if ( $existing_doc_id > 0 ) {
    $wpdb->delete( $chunks_table, array( 'doc_id' => $existing_doc_id ), array( '%d' ) );
    $doc_data   = array( 'source_key' => $source_key, 'source_type' => 'faq', 'title' => 'FAQ', 'content_hash' => $hash );
    $doc_format = array( '%s', '%s', '%s', '%s' );
    if ( $docs_has_chatbot_id ) { $doc_data['chatbot_id'] = $chatbot_id; $doc_format[] = '%d'; }
    $wpdb->update( $docs_table, $doc_data, array( 'id' => $existing_doc_id ), $doc_format, array( '%d' ) );
    $doc_id = $existing_doc_id;
  } elseif ( ! empty( $valid_pairs ) ) {
    $doc_data   = array( 'source_key' => $source_key, 'source_type' => 'faq', 'title' => 'FAQ', 'content_hash' => $hash );
    $doc_format = array( '%s', '%s', '%s', '%s' );
    if ( $docs_has_chatbot_id ) { $doc_data['chatbot_id'] = $chatbot_id; $doc_format[] = '%d'; }
    $wpdb->insert( $docs_table, $doc_data, $doc_format );
    $doc_id = (int) $wpdb->insert_id;
  } else {
    $doc_id = 0;
  }

  // Insert one chunk per Q+A pair (no standard chunking — each pair is its own retrieval unit).
  if ( $doc_id > 0 && ! empty( $valid_pairs ) ) {
    $embed_config = ( $chunks_has_embedding && class_exists( 'NinjaiBot_Embedding_Service' ) && NinjaiBot_Embedding_Service::is_enabled() )
      ? NinjaiBot_Embedding_Service::resolve_config( $chatbot_id )
      : null;

    foreach ( $valid_pairs as $index => $pair ) {
      $chunk_text   = 'Q: ' . $pair['question'] . "\nA: " . $pair['answer'];
      $chunk_insert = array(
        'doc_id'       => $doc_id,
        'chunk_index'  => $index,
        'chunk_text'   => $chunk_text,
        'chunk_length' => strlen( $chunk_text ),
      );
      $chunk_format = array( '%d', '%d', '%s', '%d' );
      if ( $chunks_has_chatbot_id ) { $chunk_insert['chatbot_id'] = $chatbot_id; $chunk_format[] = '%d'; }
      $wpdb->insert( $chunks_table, $chunk_insert, $chunk_format );

      if ( $embed_config ) {
        $vector = NinjaiBot_Embedding_Service::generate( $chunk_text, $embed_config['api_key'], $embed_config['provider'], $embed_config['model'] );
        if ( $vector ) {
          $wpdb->update( $chunks_table, array( 'embedding' => wp_json_encode( $vector ) ), array( 'id' => (int) $wpdb->insert_id ), array( '%s' ), array( '%d' ) );
        }
      }
    }
  }

  if ( function_exists( 'ninjaibot_update_kb_config_value' ) ) {
    ninjaibot_update_kb_config_value( $chatbot_id, 'kb_faq_hash', 'ninjaibot_kb_faq_hash', $hash );
  } else {
    update_option( 'ninjaibot_kb_faq_hash', $hash );
  }
}

function ninjaibot_reindex_training_data_kb( $training_data, $chatbot_id = 0 ) {
  $chatbot_id = function_exists( 'ninjaibot_get_kb_chatbot_id' ) ? ninjaibot_get_kb_chatbot_id( $chatbot_id ) : absint( $chatbot_id );
  if ( function_exists( 'ninjaibot_update_kb_config_value' ) ) {
    ninjaibot_update_kb_config_value( $chatbot_id, 'kb_training_hash', 'ninjaibot_kb_training_hash', '' );
  } else {
    delete_option( 'ninjaibot_kb_training_hash' );
  }
  ninjaibot_sync_training_data_to_kb( (string) $training_data, $chatbot_id );
}

function ninjaibot_sync_legacy_training_data_option( $old_value, $value, $option ) {
  if ( 'custom_ai_chatbot_training_data' !== (string) $option ) {
    return;
  }

  $old_value = (string) $old_value;
  $value = (string) $value;

  if ( $old_value === $value || ! function_exists( 'ninjaibot_reindex_training_data_kb' ) ) {
    return;
  }

  ninjaibot_reindex_training_data_kb( $value, 0 );
}

function ninjaibot_sync_added_legacy_training_data_option( $option, $value ) {
  if ( 'custom_ai_chatbot_training_data' !== (string) $option || ! function_exists( 'ninjaibot_reindex_training_data_kb' ) ) {
    return;
  }

  ninjaibot_reindex_training_data_kb( (string) $value, 0 );
}

add_action( 'update_option_custom_ai_chatbot_training_data', 'ninjaibot_sync_legacy_training_data_option', 10, 3 );
add_action( 'add_option_custom_ai_chatbot_training_data', 'ninjaibot_sync_added_legacy_training_data_option', 10, 2 );

function ninjaibot_cleanup_missing_wp_post_docs( $chatbot_id = 0, $expected_source_keys = array() ) {
  global $wpdb;

  $chatbot_id = function_exists( 'ninjaibot_get_kb_chatbot_id' ) ? ninjaibot_get_kb_chatbot_id( $chatbot_id ) : absint( $chatbot_id );
  $expected_source_keys = array_values( array_unique( array_filter( array_map( 'sanitize_text_field', (array) $expected_source_keys ) ) ) );

  $docs_table = $wpdb->prefix . 'ninjaibot_kb_docs';
  $chunks_table = $wpdb->prefix . 'ninjaibot_kb_chunks';
  $docs_has_chatbot_id = function_exists( 'ninjaibot_table_has_column' ) && ninjaibot_table_has_column( $docs_table, 'chatbot_id' );

  if ( $docs_has_chatbot_id && $chatbot_id > 0 ) {
    $stale_docs = $wpdb->get_results(
      $wpdb->prepare( "SELECT id, source_key FROM $docs_table WHERE source_type = 'post' AND chatbot_id = %d", $chatbot_id ),
      ARRAY_A
    );
  } else {
    $stale_docs = $wpdb->get_results( "SELECT id, source_key FROM $docs_table WHERE source_type = 'post'", ARRAY_A );
  }

  if ( empty( $stale_docs ) ) {
    return;
  }

  foreach ( $stale_docs as $doc_row ) {
    if ( empty( $doc_row['source_key'] ) || in_array( $doc_row['source_key'], $expected_source_keys, true ) ) {
      continue;
    }

    $doc_id = (int) $doc_row['id'];
    if ( $doc_id > 0 ) {
      $wpdb->delete( $chunks_table, array( 'doc_id' => $doc_id ), array( '%d' ) );
      $wpdb->delete( $docs_table, array( 'id' => $doc_id ), array( '%d' ) );
    }
  }
}

/**
 * Remove a WordPress post from every chatbot's knowledge base.
 *
 * Indexed copies must not outlive the post's public visibility: without this,
 * a page made private, password-protected, trashed or deleted would stay
 * retrievable until the next manual re-index.
 *
 * @param int $post_id Post ID.
 * @return void
 */
function ninjaibot_revoke_kb_post( $post_id ) {
  global $wpdb;

  $post_id = absint( $post_id );
  if ( $post_id <= 0 ) {
    return;
  }

  $docs_table   = $wpdb->prefix . 'ninjaibot_kb_docs';
  $chunks_table = $wpdb->prefix . 'ninjaibot_kb_chunks';
  if ( ! ninjaibot_table_exists( $docs_table ) ) {
    return;
  }

  // Keys are 'post:ID' (legacy) or 'chatbot:N|post:ID' (see ninjaibot_build_kb_source_key()).
  $plain_key = 'post:' . $post_id;
  $doc_ids   = $wpdb->get_col(
    $wpdb->prepare(
      "SELECT id FROM {$docs_table} WHERE source_type = 'post' AND ( source_key = %s OR source_key LIKE %s )",
      $plain_key,
      'chatbot:%|' . $wpdb->esc_like( $plain_key )
    )
  );
  $doc_ids = array_values( array_filter( array_map( 'absint', (array) $doc_ids ) ) );
  if ( empty( $doc_ids ) ) {
    return;
  }

  $placeholders = implode( ',', array_fill( 0, count( $doc_ids ), '%d' ) );
  // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
  $wpdb->query( $wpdb->prepare( "DELETE FROM {$chunks_table} WHERE doc_id IN ({$placeholders})", $doc_ids ) );
  // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
  $wpdb->query( $wpdb->prepare( "DELETE FROM {$docs_table} WHERE id IN ({$placeholders})", $doc_ids ) );
}

/**
 * save_post hook: revoke indexed copies once a post stops being public.
 *
 * Covers unpublish, private, draft, scheduled, trash and password protection.
 * Public posts are left alone; re-indexing stays an explicit admin action.
 *
 * @param int     $post_id Post ID.
 * @param WP_Post $post    Post object.
 * @return void
 */
function ninjaibot_revoke_kb_post_on_save( $post_id, $post = null ) {
  if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
    return;
  }
  $post = $post instanceof WP_Post ? $post : get_post( $post_id );
  if ( ! $post ) {
    return;
  }
  if ( 'publish' === $post->post_status && '' === (string) $post->post_password ) {
    return;
  }
  ninjaibot_revoke_kb_post( $post_id );
}

function ninjaibot_sync_wp_posts_to_kb( $post_types = array( 'page', 'post' ), $post_ids = array(), $chatbot_id = 0, $cleanup_stale = true, $expected_source_keys = array() ) {
  global $wpdb;
  ninjaibot_create_knowledge_tables();

  $chatbot_id = function_exists( 'ninjaibot_get_kb_chatbot_id' ) ? ninjaibot_get_kb_chatbot_id( $chatbot_id ) : absint( $chatbot_id );
  $docs_table = $wpdb->prefix . 'ninjaibot_kb_docs';
  $chunks_table = $wpdb->prefix . 'ninjaibot_kb_chunks';
  $docs_has_chatbot_id = function_exists( 'ninjaibot_table_has_column' ) && ninjaibot_table_has_column( $docs_table, 'chatbot_id' );
  $chunks_has_chatbot_id = function_exists( 'ninjaibot_table_has_column' ) && ninjaibot_table_has_column( $chunks_table, 'chatbot_id' );
  $post_types = array_values( array_unique( array_filter( array_map( 'sanitize_key', (array) $post_types ) ) ) );
  if ( empty( $post_types ) ) {
    return;
  }

  $post_ids = array_values( array_unique( array_filter( array_map( 'intval', (array) $post_ids ) ) ) );

  $kb_language = ninjaibot_get_kb_language( $chatbot_id );

  $base_args = ninjaibot_add_kb_language_query_args( array(
    'post_type'              => $post_types,
    'post_status'            => 'publish',
    'has_password'           => false,
    'fields'                 => 'ids',
    'no_found_rows'          => true,
    'update_post_meta_cache' => false,
    'update_post_term_cache' => false,
  ), $kb_language );

  $previous_language = ninjaibot_switch_kb_language( $kb_language );
  if ( ! empty( $post_ids ) ) {
    $posts = get_posts( array_merge( $base_args, array(
      'post__in'       => $post_ids,
      'orderby'        => 'post__in',
      'posts_per_page' => count( $post_ids ),
    ) ) );
  } else {
    $posts    = array();
    $per_page = 200;
    $page     = 1;
    do {
      $batch = get_posts( array_merge( $base_args, array(
        'orderby'        => 'modified',
        'order'          => 'DESC',
        'posts_per_page' => $per_page,
        'paged'          => $page,
      ) ) );
      $batch = array_values( array_filter( array_map( 'intval', (array) $batch ) ) );
      $posts = array_merge( $posts, $batch );
      $page++;
    } while ( count( $batch ) === $per_page );
  }
  ninjaibot_restore_kb_language( $previous_language );
  $active_source_keys = array();
  $chunks_has_embedding = function_exists( 'ninjaibot_table_has_column' ) && ninjaibot_table_has_column( $chunks_table, 'embedding' );
  $embed_config = ( $chunks_has_embedding && class_exists( 'NinjaiBot_Embedding_Service' ) && NinjaiBot_Embedding_Service::is_enabled() )
    ? NinjaiBot_Embedding_Service::resolve_config( $chatbot_id )
    : null;

  foreach ( $posts as $post_id ) {
    $post = get_post( $post_id );
    // Recheck after selection: a post may have changed while a queued job waited.
    if ( ! $post || 'publish' !== $post->post_status || '' !== (string) $post->post_password ) {
      continue;
    }

    $source_key = function_exists( 'ninjaibot_build_kb_source_key' ) ? ninjaibot_build_kb_source_key( $chatbot_id, 'post:' . intval( $post_id ) ) : 'post:' . intval( $post_id );
    $active_source_keys[] = $source_key;

    $title        = get_the_title( $post_id );
    $excerpt      = (string) $post->post_excerpt;
    $content_text = ninjaibot_extract_post_text( (string) $post->post_content );
    $raw_text     = trim( $title . "\n\n" . $excerpt . "\n\n" . $content_text );
    if ( '' === $raw_text ) {
      continue;
    }

    $hash = md5( $raw_text . '|' . (string) $post->post_modified_gmt );

    if ( $docs_has_chatbot_id && $chatbot_id > 0 ) {
      $existing_doc = $wpdb->get_row(
        $wpdb->prepare( "SELECT id, content_hash FROM $docs_table WHERE source_key = %s AND chatbot_id = %d LIMIT 1", $source_key, $chatbot_id ),
        ARRAY_A
      );
    } else {
      $existing_doc = $wpdb->get_row(
        $wpdb->prepare( "SELECT id, content_hash FROM $docs_table WHERE source_key = %s LIMIT 1", $source_key ),
        ARRAY_A
      );
    }

    $doc_id = 0;
    $needs_rebuild = true;
    if ( ! empty( $existing_doc ) ) {
      $doc_id = (int) $existing_doc['id'];
      if ( isset( $existing_doc['content_hash'] ) && (string) $existing_doc['content_hash'] === $hash ) {
        $needs_rebuild = false;
      }
    }

    if ( ! $needs_rebuild ) {
      continue;
    }

    if ( $doc_id > 0 ) {
      $wpdb->delete( $chunks_table, array( 'doc_id' => $doc_id ), array( '%d' ) );
      $doc_update = array(
        'source_key'   => $source_key,
        'source_type'  => 'post',
        'title'        => wp_strip_all_tags( $title ),
        'content_hash' => $hash,
      );
      $doc_update_format = array( '%s', '%s', '%s', '%s' );
      if ( $docs_has_chatbot_id ) {
        $doc_update['chatbot_id'] = $chatbot_id;
        $doc_update_format[] = '%d';
      }
      $wpdb->update( $docs_table, $doc_update, array( 'id' => $doc_id ), $doc_update_format, array( '%d' ) );
    } else {
      $doc_insert = array(
        'source_key'   => $source_key,
        'source_type'  => 'post',
        'title'        => wp_strip_all_tags( $title ),
        'content_hash' => $hash,
      );
      $doc_insert_format = array( '%s', '%s', '%s', '%s' );
      if ( $docs_has_chatbot_id ) {
        $doc_insert['chatbot_id'] = $chatbot_id;
        $doc_insert_format[] = '%d';
      }
      $wpdb->insert( $docs_table, $doc_insert, $doc_insert_format );
      $doc_id = (int) $wpdb->insert_id;
    }

    if ( $doc_id <= 0 ) {
      continue;
    }

    $chunks        = ninjaibot_chunk_text( $raw_text );
    $chunk_row_ids = array();
    foreach ( $chunks as $i => $chunk ) {
      $chunk_insert = array(
        'doc_id'       => $doc_id,
        'chunk_index'  => (int) $i,
        'chunk_text'   => $chunk,
        'chunk_length' => strlen( $chunk ),
      );
      $chunk_format = array( '%d', '%d', '%s', '%d' );
      if ( $chunks_has_chatbot_id ) {
        $chunk_insert['chatbot_id'] = $chatbot_id;
        $chunk_format[] = '%d';
      }
      $wpdb->insert( $chunks_table, $chunk_insert, $chunk_format );
      $chunk_row_ids[ $i ] = (int) $wpdb->insert_id;
    }

    // One batched embedding request per document (in groups of 50 chunks)
    // instead of one HTTP round-trip per chunk.
    if ( $embed_config && ! empty( $chunk_row_ids ) ) {
      foreach ( array_chunk( $chunks, 50, true ) as $chunk_batch ) {
        $vectors = NinjaiBot_Embedding_Service::generate_batch(
          $chunk_batch,
          $embed_config['api_key'],
          $embed_config['provider'],
          $embed_config['model']
        );
        foreach ( $vectors as $i => $vector ) {
          if ( $vector && ! empty( $chunk_row_ids[ $i ] ) ) {
            $wpdb->update(
              $chunks_table,
              array( 'embedding' => wp_json_encode( $vector ) ),
              array( 'id' => $chunk_row_ids[ $i ] ),
              array( '%s' ),
              array( '%d' )
            );
          }
        }
      }
    }
  }

  if ( ! $cleanup_stale ) {
    return;
  }

  if ( ! empty( $expected_source_keys ) ) {
    $active_source_keys = array_values( array_unique( array_filter( array_map( 'sanitize_text_field', (array) $expected_source_keys ) ) ) );
  }

  ninjaibot_cleanup_missing_wp_post_docs( $chatbot_id, $active_source_keys );
}

/**
 * Post types an indexing run may contain.
 *
 * Selecting a page or post by hand is enough to index it, even when its type
 * is not checked.
 *
 * @param array $post_types     Checked post types.
 * @param array $selected_posts Manually selected post IDs.
 * @return array
 */
function ninjaibot_get_kb_selection_post_types( $post_types, $selected_posts ) {
  if ( empty( $selected_posts ) ) {
    return (array) $post_types;
  }

  return array_values( array_unique( array_merge( (array) $post_types, array( 'page', 'post' ) ) ) );
}

/**
 * IDs of the posts to index.
 *
 * A manual selection narrows pages and posts only, because the selection list
 * offers nothing else, and applies whether or not those two types are checked.
 * Every other checked post type is indexed in full.
 *
 * @param array $post_types     Checked post types.
 * @param array $selected_posts Manually selected post IDs; empty means no selection.
 * @param int   $chatbot_id     Chatbot ID.
 * @return int[]
 */
function ninjaibot_get_kb_post_ids_for_reindex( $post_types = array( 'page', 'post' ), $selected_posts = array(), $chatbot_id = 0 ) {
  $post_types = array_values( array_unique( array_filter( array_map( 'sanitize_key', (array) $post_types ) ) ) );
  if ( empty( $post_types ) ) {
    return array();
  }

  $selected_posts = array_values( array_unique( array_filter( array_map( 'intval', (array) $selected_posts ) ) ) );

  $kb_language       = ninjaibot_get_kb_language( $chatbot_id );
  $previous_language = ninjaibot_switch_kb_language( $kb_language );

  $all_ids = array();
  if ( ! empty( $selected_posts ) ) {
    $posts = get_posts(
      ninjaibot_add_kb_language_query_args( array(
        'post_type'      => ninjaibot_get_kb_selection_post_types( $post_types, $selected_posts ),
        'post_status'    => 'publish',
        'has_password'           => false,
        'post__in'       => $selected_posts,
        'orderby'        => 'post__in',
        'posts_per_page' => count( $selected_posts ),
        'fields'         => 'ids',
        'no_found_rows'  => true,
      ), $kb_language )
    );
    $all_ids    = array_map( 'intval', (array) $posts );
    $post_types = array_values( array_diff( $post_types, array( 'page', 'post' ) ) );

    // An empty post_type would make WordPress query plain posts.
    if ( empty( $post_types ) ) {
      ninjaibot_restore_kb_language( $previous_language );
      return array_values( array_unique( array_filter( $all_ids ) ) );
    }
  }

  $per_page = 200;
  $page     = 1;
  do {
    $batch = get_posts(
      ninjaibot_add_kb_language_query_args( array(
        'post_type'              => $post_types,
        'post_status'            => 'publish',
        'has_password'           => false,
        'posts_per_page'         => $per_page,
        'paged'                  => $page,
        'orderby'                => 'modified',
        'order'                  => 'DESC',
        'fields'                 => 'ids',
        'no_found_rows'          => true,
        'update_post_meta_cache' => false,
        'update_post_term_cache' => false,
      ), $kb_language )
    );
    $batch    = array_values( array_filter( array_map( 'intval', (array) $batch ) ) );
    $all_ids  = array_merge( $all_ids, $batch );
    $page++;
  } while ( count( $batch ) === $per_page );

  ninjaibot_restore_kb_language( $previous_language );

  return array_values( array_unique( $all_ids ) );
}

function ninjaibot_build_kb_post_source_keys( $post_ids, $chatbot_id = 0 ) {
  $chatbot_id = function_exists( 'ninjaibot_get_kb_chatbot_id' ) ? ninjaibot_get_kb_chatbot_id( $chatbot_id ) : absint( $chatbot_id );
  $post_ids = array_values( array_unique( array_filter( array_map( 'intval', (array) $post_ids ) ) ) );
  $source_keys = array();

  foreach ( $post_ids as $post_id ) {
    $source_keys[] = function_exists( 'ninjaibot_build_kb_source_key' )
      ? ninjaibot_build_kb_source_key( $chatbot_id, 'post:' . $post_id )
      : 'post:' . $post_id;
  }

  return array_values( array_unique( array_filter( $source_keys ) ) );
}

function ninjaibot_reindex_all_kb( $chatbot_id = 0 ) {
  $chatbot_id = function_exists( 'ninjaibot_get_kb_chatbot_id' ) ? ninjaibot_get_kb_chatbot_id( $chatbot_id ) : absint( $chatbot_id );
  $training_data = function_exists( 'ninjaibot_get_kb_config_value' )
    ? (string) ninjaibot_get_kb_config_value( $chatbot_id, 'training_data', 'custom_ai_chatbot_training_data', '' )
    : (string) get_option( 'custom_ai_chatbot_training_data', '' );
  ninjaibot_reindex_training_data_kb( $training_data, $chatbot_id );

  $post_types = function_exists( 'ninjaibot_get_kb_config_value' )
    ? (array) ninjaibot_get_kb_config_value( $chatbot_id, 'kb_post_types', 'ninjaibot_kb_post_types', array( 'page', 'post' ) )
    : (array) get_option( 'ninjaibot_kb_post_types', array( 'page', 'post' ) );
  $post_types = array_values( array_unique( array_filter( array_map( 'sanitize_key', $post_types ) ) ) );
  if ( empty( $post_types ) ) {
    $post_types = array( 'page', 'post' );
  }

  $selected_posts = function_exists( 'ninjaibot_get_kb_config_value' )
    ? (array) ninjaibot_get_kb_config_value( $chatbot_id, 'kb_selected_posts', 'ninjaibot_kb_selected_posts', array() )
    : (array) get_option( 'ninjaibot_kb_selected_posts', array() );
  $selected_posts = array_values( array_unique( array_filter( array_map( 'intval', $selected_posts ) ) ) );

  if ( ! empty( $selected_posts ) ) {
    $post_types     = ninjaibot_get_kb_selection_post_types( $post_types, $selected_posts );
    $selected_posts = ninjaibot_get_kb_post_ids_for_reindex( $post_types, $selected_posts, $chatbot_id );
    if ( empty( $selected_posts ) ) {
      ninjaibot_cleanup_missing_wp_post_docs( $chatbot_id, array() );
      return;
    }
  }

  ninjaibot_sync_wp_posts_to_kb( $post_types, $selected_posts, $chatbot_id );
}

function ninjaibot_get_kb_reindex_queue_service() {
  static $service = null;

  if ( null === $service ) {
    $service = new NinjaiBot_KB_Reindex_Queue();
  }

  return $service;
}

function ninjaibot_get_kb_reindex_queue_state() {
  return ninjaibot_get_kb_reindex_queue_service()->get_state();
}

function ninjaibot_format_kb_reindex_scope_label( $scope ) {
  return ninjaibot_get_kb_reindex_queue_service()->format_scope_label( $scope );
}

function ninjaibot_get_kb_reindex_job_progress( $job ) {
  return ninjaibot_get_kb_reindex_queue_service()->get_job_progress( $job );
}

function ninjaibot_update_kb_reindex_queue_state( $state ) {
  ninjaibot_get_kb_reindex_queue_service()->update_state( $state );
}

function ninjaibot_schedule_kb_reindex_processor() {
  ninjaibot_get_kb_reindex_queue_service()->schedule_processor();
}

function ninjaibot_build_kb_reindex_jobs( $scope, $chatbot_id = 0, $post_types = array(), $selected_posts = array() ) {
  return ninjaibot_get_kb_reindex_queue_service()->build_jobs( $scope, $chatbot_id, $post_types, $selected_posts );
}

function ninjaibot_enqueue_kb_reindex_jobs( $jobs ) {
  return ninjaibot_get_kb_reindex_queue_service()->enqueue_jobs( $jobs );
}


function ninjaibot_retry_failed_kb_reindex_job( $chatbot_id = 0 ) {
  return ninjaibot_get_kb_reindex_queue_service()->retry_failed_job( $chatbot_id );
}


function ninjaibot_clear_failed_kb_reindex_job( $chatbot_id = 0 ) {
  return ninjaibot_get_kb_reindex_queue_service()->clear_failed_job( $chatbot_id );
}
function ninjaibot_remove_kb_reindex_jobs_for_chatbot( $chatbot_id ) {
  ninjaibot_get_kb_reindex_queue_service()->remove_chatbot_jobs( $chatbot_id );
}
function ninjaibot_process_kb_reindex_job( $job ) {
  return ninjaibot_get_kb_reindex_queue_service()->process_job( $job );
}

function ninjaibot_process_kb_reindex_queue() {
  ninjaibot_get_kb_reindex_queue_service()->process_queue();
}
add_action( 'ninjaibot_process_kb_reindex_queue', 'ninjaibot_process_kb_reindex_queue' );
function ninjaibot_delete_kb_url_sources( $source_keys, $chatbot_id = 0 ) {
  global $wpdb;

  $chatbot_id = function_exists( 'ninjaibot_get_kb_chatbot_id' ) ? ninjaibot_get_kb_chatbot_id( $chatbot_id ) : absint( $chatbot_id );
  $source_keys = array_values( array_unique( array_filter( array_map( 'sanitize_text_field', (array) $source_keys ) ) ) );
  if ( empty( $source_keys ) ) {
    return 0;
  }

  $docs_table = $wpdb->prefix . 'ninjaibot_kb_docs';
  $chunks_table = $wpdb->prefix . 'ninjaibot_kb_chunks';
  $docs_has_chatbot_id = function_exists( 'ninjaibot_table_has_column' ) && ninjaibot_table_has_column( $docs_table, 'chatbot_id' );
  $deleted = 0;

  foreach ( $source_keys as $source_key ) {
    if ( false === strpos( $source_key, 'url:' ) ) {
      continue;
    }

    if ( $docs_has_chatbot_id && $chatbot_id > 0 ) {
      $doc_id = (int) $wpdb->get_var(
        $wpdb->prepare( "SELECT id FROM $docs_table WHERE source_key = %s AND source_type = 'url' AND chatbot_id = %d LIMIT 1", $source_key, $chatbot_id )
      );
    } else {
      $doc_id = (int) $wpdb->get_var(
        $wpdb->prepare( "SELECT id FROM $docs_table WHERE source_key = %s AND source_type = 'url' LIMIT 1", $source_key )
      );
    }

    if ( $doc_id <= 0 ) {
      continue;
    }

    $wpdb->delete( $chunks_table, array( 'doc_id' => $doc_id ), array( '%d' ) );
    $wpdb->delete( $docs_table, array( 'id' => $doc_id ), array( '%d' ) );
    $deleted++;
  }

  if ( $deleted > 0 ) {
    $excluded = function_exists( 'ninjaibot_get_kb_config_value' )
      ? (array) ninjaibot_get_kb_config_value( $chatbot_id, 'kb_excluded_sources', 'ninjaibot_kb_excluded_sources', array() )
      : (array) get_option( 'ninjaibot_kb_excluded_sources', array() );
    $excluded = array_values( array_diff( $excluded, $source_keys ) );

    if ( function_exists( 'ninjaibot_update_kb_config_value' ) ) {
      ninjaibot_update_kb_config_value( $chatbot_id, 'kb_excluded_sources', 'ninjaibot_kb_excluded_sources', $excluded );
    } else {
      update_option( 'ninjaibot_kb_excluded_sources', $excluded );
    }

    $url_map = function_exists( 'ninjaibot_get_kb_config_value' )
      ? ninjaibot_get_kb_config_value( $chatbot_id, 'kb_url_map', 'ninjaibot_kb_url_map', array() )
      : get_option( 'ninjaibot_kb_url_map', array() );
    if ( is_array( $url_map ) ) {
      foreach ( $source_keys as $source_key ) {
        unset( $url_map[ $source_key ] );
      }
      if ( function_exists( 'ninjaibot_update_kb_config_value' ) ) {
        ninjaibot_update_kb_config_value( $chatbot_id, 'kb_url_map', 'ninjaibot_kb_url_map', $url_map );
      } else {
        update_option( 'ninjaibot_kb_url_map', $url_map );
      }
    }
  }

  return $deleted;
}
/**
 * Title and permalink of the WordPress post a knowledge base document comes from.
 *
 * Resolved at retrieval time, so it follows slug changes without reindexing.
 * Only pages any visitor can open get a source: imported URLs may point to
 * private or staging addresses and are deliberately left out.
 *
 * @param string $source_key Document key: 'post:ID' or 'chatbot:N|post:ID'.
 * @return array{title: string, url: string}|null
 */
function ninjaibot_get_kb_post_source( $source_key ) {
  if ( ! preg_match( '/(?:^|\|)post:(\d+)$/', (string) $source_key, $matches ) ) {
    return null;
  }

  $post = get_post( (int) $matches[1] );
  if ( ! $post || 'publish' !== $post->post_status || '' !== (string) $post->post_password || ! is_post_type_viewable( $post->post_type ) ) {
    return null;
  }

  $url = esc_url_raw( (string) get_permalink( $post ) );
  if ( '' === $url ) {
    return null;
  }

  $title = html_entity_decode( wp_strip_all_tags( (string) get_the_title( $post ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );

  return array(
    'title' => trim( preg_replace( '/\s+/', ' ', $title ) ),
    'url'   => $url,
  );
}

/**
 * Turn retrieved chunk rows into the context text sent to the LLM.
 *
 * @param array<int, array<string, mixed>> $rows Rows with chunk_text and, optionally, source_key.
 * @return string
 */
function ninjaibot_format_kb_context_rows( $rows ) {
  $parts   = array();
  $sources = array();

  foreach ( (array) $rows as $row ) {
    $text = trim( preg_replace( '/\s+/', ' ', isset( $row['chunk_text'] ) ? (string) $row['chunk_text'] : '' ) );
    if ( '' === $text ) {
      continue;
    }

    $source_key = isset( $row['source_key'] ) ? (string) $row['source_key'] : '';
    $first_use  = ! array_key_exists( $source_key, $sources );
    if ( $first_use ) {
      $sources[ $source_key ] = ninjaibot_get_kb_post_source( $source_key );
    }

    $label  = '';
    $source = $sources[ $source_key ];
    if ( null !== $source ) {
      // The URL is sent once per page; its other chunks only repeat the title.
      $details = $first_use ? array( $source['title'], $source['url'] ) : array( $source['title'] );
      $details = array_filter( $details, 'strlen' );
      if ( ! empty( $details ) ) {
        $label = '[Source page: ' . implode( ' | ', $details ) . '] ';
      }
    }

    $parts[] = '- ' . $label . $text;
  }

  return implode( "\n", $parts );
}

/**
 * Run a FULLTEXT (MATCH ... AGAINST) query without letting $wpdb print its failure.
 *
 * Databases without MySQL FULLTEXT (SQLite, used by WordPress Studio and
 * Playground) reject the query. The callers already fall back to LIKE and to a
 * plain chunk listing, but with errors displayed $wpdb would print the failure
 * into the AJAX response and break the JSON the chat widget expects. Error
 * display is restored even if the query throws.
 *
 * @param string $prepared_sql Fully prepared SQL.
 * @return array<int, array<string, mixed>>|null Rows, or null when the query failed.
 */
function ninjaibot_get_fulltext_results( $prepared_sql ) {
  global $wpdb;

  $previous = $wpdb->suppress_errors( true );
  try {
    // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.UnescapedDBParameter, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Caller passes SQL already built with $wpdb->prepare().
    return $wpdb->get_results( $prepared_sql, ARRAY_A );
  } finally {
    $wpdb->suppress_errors( $previous );
  }
}

function ninjaibot_get_kb_context_for_query( $query, $limit = 4, $chatbot_id = 0 ) {
  global $wpdb;

  $chatbot_id = function_exists( 'ninjaibot_get_kb_chatbot_id' ) ? ninjaibot_get_kb_chatbot_id( $chatbot_id ) : absint( $chatbot_id );
  $query = trim( wp_strip_all_tags( (string) $query ) );
  if ( '' === $query ) {
    return '';
  }

  $chunks_table = $wpdb->prefix . 'ninjaibot_kb_chunks';
  $docs_table = $wpdb->prefix . 'ninjaibot_kb_docs';
  $docs_has_chatbot_id = function_exists( 'ninjaibot_table_has_column' ) && ninjaibot_table_has_column( $docs_table, 'chatbot_id' );
  $limit = max( 1, min( 8, (int) $limit ) );

  $excluded_sources = function_exists( 'ninjaibot_get_kb_config_value' )
    ? (array) ninjaibot_get_kb_config_value( $chatbot_id, 'kb_excluded_sources', 'ninjaibot_kb_excluded_sources', array() )
    : (array) get_option( 'ninjaibot_kb_excluded_sources', array() );
  $excluded_sources = array_values( array_unique( array_filter( array_map( 'sanitize_text_field', $excluded_sources ) ) ) );

  $where_clauses = array();
  $params = array();
  if ( $docs_has_chatbot_id && $chatbot_id > 0 ) {
    $where_clauses[] = 'd.chatbot_id = %d';
    $params[] = $chatbot_id;
  }

  // Training-data docs (source_type = 'option') are now retrieved via RAG like
  // any other source — they are no longer injected verbatim into the system prompt.

  if ( ! empty( $excluded_sources ) ) {
    $placeholders = implode( ',', array_fill( 0, count( $excluded_sources ), '%s' ) );
    $where_clauses[] = "d.source_key NOT IN ($placeholders)";
    $params = array_merge( $params, $excluded_sources );
  }

  $where_sql = '';
  if ( ! empty( $where_clauses ) ) {
    $where_sql = ' AND ' . implode( ' AND ', $where_clauses );
  }

  // --- Embedding-based retrieval (opt-in) ---
  $chunks_has_embedding = function_exists( 'ninjaibot_table_has_column' ) && ninjaibot_table_has_column( $chunks_table, 'embedding' );
  if ( $chunks_has_embedding && class_exists( 'NinjaiBot_Embedding_Service' ) && NinjaiBot_Embedding_Service::is_enabled() ) {
    $embed_config = NinjaiBot_Embedding_Service::resolve_config( $chatbot_id );
    if ( $embed_config ) {
      $query_vector = NinjaiBot_Embedding_Service::generate(
        $query,
        $embed_config['api_key'],
        $embed_config['provider'],
        $embed_config['model']
      );
      if ( $query_vector ) {
        /**
         * Each chunk row carries a JSON-encoded vector of tens of KB, so
         * cosine scoring must run on a handful of likely rows, not on the
         * newest N of the whole table. Use FULLTEXT relevance to pick the
         * candidates, then re-rank only those with embeddings.
         *
         * @param int $candidate_limit Maximum FULLTEXT candidates to score. Default 80.
         */
        $candidate_limit = (int) apply_filters( 'ninjaibot_embedding_candidate_limit', 80 );
        $candidate_limit = max( 1, $candidate_limit );

        $emb_where_sql = 'WHERE c.embedding IS NOT NULL AND MATCH(c.chunk_text) AGAINST (%s IN NATURAL LANGUAGE MODE)' . $where_sql;
        $emb_sql = "SELECT c.chunk_text, c.embedding, d.source_key
             FROM {$chunks_table} c
             INNER JOIN {$docs_table} d ON d.id = c.doc_id
             {$emb_where_sql}
             ORDER BY MATCH(c.chunk_text) AGAINST (%s IN NATURAL LANGUAGE MODE) DESC
             LIMIT %d";
        $emb_params  = array_merge( array( $query ), $params, array( $query, $candidate_limit ) );
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $emb_results = ninjaibot_get_fulltext_results( $wpdb->prepare( $emb_sql, $emb_params ) );

        if ( empty( $emb_results ) ) {
          /**
           * FULLTEXT found no candidates (stopword-only or very short
           * queries): fall back to scanning the most recent vectors.
           *
           * @param int $scan_limit Maximum chunk rows to score. Default 200.
           */
          $scan_limit = (int) apply_filters( 'ninjaibot_embedding_scan_limit', 200 );
          $scan_limit = max( 1, $scan_limit );

          $emb_where_sql = '' === $where_sql ? 'WHERE c.embedding IS NOT NULL' : 'WHERE c.embedding IS NOT NULL' . $where_sql;
          $emb_sql = "SELECT c.chunk_text, c.embedding, d.source_key
               FROM {$chunks_table} c
               INNER JOIN {$docs_table} d ON d.id = c.doc_id
               {$emb_where_sql}
               ORDER BY c.id DESC
               LIMIT %d";
          $emb_params  = array_merge( $params, array( $scan_limit ) );
          // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
          $emb_results = $wpdb->get_results( $wpdb->prepare( $emb_sql, $emb_params ), ARRAY_A );
        }

        if ( ! empty( $emb_results ) ) {
          $scored = array();
          foreach ( $emb_results as $row ) {
            $vec = json_decode( (string) $row['embedding'], true );
            // A vector from another embedding model (different size) is not
            // comparable: skip it, so stale rows cannot outrank keyword search.
            if ( ! is_array( $vec ) || empty( $vec ) || count( $vec ) !== count( $query_vector ) ) {
              continue;
            }
            $scored[] = array(
              'score'      => NinjaiBot_Embedding_Service::cosine_similarity( $query_vector, $vec ),
              'chunk_text' => (string) $row['chunk_text'],
              'source_key' => isset( $row['source_key'] ) ? (string) $row['source_key'] : '',
            );
          }
          if ( ! empty( $scored ) ) {
            usort( $scored, static function ( $a, $b ) {
              return $b['score'] <=> $a['score'];
            } );
            $top = array_slice( $scored, 0, $limit );
            $context = ninjaibot_format_kb_context_rows( $top );
            if ( '' !== $context ) {
              return $context;
            }
          }
        }
      }
    }
  }

  // --- FULLTEXT + LIKE fallback ---
  $sql_params = array_merge( array( $query ), $params, array( $query, $limit ) );
  $sql = "SELECT c.id, c.chunk_text, d.source_key
       FROM $chunks_table c
       INNER JOIN $docs_table d ON d.id = c.doc_id
       WHERE MATCH(c.chunk_text) AGAINST (%s IN NATURAL LANGUAGE MODE)
       $where_sql
       ORDER BY MATCH(c.chunk_text) AGAINST (%s IN NATURAL LANGUAGE MODE) DESC
       LIMIT %d";

  // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.UnescapedDBParameter -- Internal table names and fixed clauses only; every value is bound with $wpdb->prepare().
  $results = ninjaibot_get_fulltext_results( $wpdb->prepare( $sql, $sql_params ) );

  if ( empty( $results ) ) {
    $like ='%' . $wpdb->esc_like( substr( $query, 0, 80 ) ) . '%';
    $like_params = array_merge( array( $like ), $params, array( $limit ) );
    $sql_like = "SELECT c.id, c.chunk_text, d.source_key
         FROM $chunks_table c
         INNER JOIN $docs_table d ON d.id = c.doc_id
         WHERE c.chunk_text LIKE %s
         $where_sql
         ORDER BY c.chunk_length ASC
         LIMIT %d";
    // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.UnescapedDBParameter -- Internal table names and fixed clauses only; every value is bound with $wpdb->prepare().
    $results = $wpdb->get_results( $wpdb->prepare( $sql_like, $like_params ), ARRAY_A );
  }

  // Final fallback: broad/listing queries ("elenca il menu", "show me all products", etc.)
  // don't contain keywords present in chunk text, so both FULLTEXT and LIKE return nothing.
  // Return all available chunks ordered naturally so the LLM has the full KB context.
  if ( empty( $results ) ) {
    $fallback_limit = min( $limit * 2, 12 );
    // Build a clean WHERE clause: start with 1=1 and append the chatbot_id filter if present.
    $fallback_where_parts  = array( '1=1' );
    $fallback_params       = array();
    if ( $docs_has_chatbot_id && $chatbot_id > 0 ) {
      $fallback_where_parts[] = 'd.chatbot_id = %d';
      $fallback_params[]      = $chatbot_id;
    }
    if ( ! empty( $excluded_sources ) ) {
      $fb_placeholders        = implode( ',', array_fill( 0, count( $excluded_sources ), '%s' ) );
      $fallback_where_parts[] = "d.source_key NOT IN ($fb_placeholders)";
      $fallback_params        = array_merge( $fallback_params, $excluded_sources );
    }
    $fallback_params[] = $fallback_limit;
    $fallback_where_sql = implode( ' AND ', $fallback_where_parts );

    $sql_fallback = "SELECT c.chunk_text, d.source_key
         FROM $chunks_table c
         INNER JOIN $docs_table d ON d.id = c.doc_id
         WHERE $fallback_where_sql
         ORDER BY c.doc_id ASC, c.chunk_index ASC
         LIMIT %d";
    // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
    $results = $wpdb->get_results( $wpdb->prepare( $sql_fallback, $fallback_params ), ARRAY_A );
  }

  if ( empty( $results ) ) {
    return '';
  }

  return ninjaibot_format_kb_context_rows( $results );
}

/**
 * Decode a conversation stored in the current JSON format.
 *
 * @param mixed $raw Raw value from the database.
 * @return array Decoded conversation array, or empty array on failure.
 */
/**
 * Remove every stored knowledge base embedding.
 *
 * Used when the embedding model changes: vectors from different models cannot
 * be compared. Chunks keep their text, so keyword search keeps working.
 *
 * @return int Number of chunks cleared.
 */
function ninjaibot_clear_kb_embeddings() {
  global $wpdb;
  $table = $wpdb->prefix . 'ninjaibot_kb_chunks';
  $found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
  if ( $found !== $table ) {
    return 0;
  }
  // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
  $cleared = $wpdb->query( "UPDATE {$table} SET embedding = NULL WHERE embedding IS NOT NULL" );
  return false === $cleared ? 0 : (int) $cleared;
}

function ninjaibot_decode_conversation_string( $raw ) {
  if ( ! is_string( $raw ) || '' === $raw ) {
    return array();
  }

  // Conversations are written as JSON by ninjaibot_save_conversation().
  $decoded = json_decode( $raw, true );
  if ( JSON_ERROR_NONE === json_last_error() && is_array( $decoded ) ) {
    return $decoded;
  }

  return array();
}

/**
 * JSON flags for stored transcripts.
 *
 * Plain accents and slashes keep transcripts searchable with LIKE (the admin
 * search for "perché" must match). Only safe when the column stores 4-byte
 * UTF-8; otherwise keep the escaped form, which fits any charset.
 *
 * @param string $table_name Conversations table.
 * @return int
 */
function ninjaibot_conversation_json_flags( $table_name ) {
  static $flags = null;
  if ( null === $flags ) {
    global $wpdb;
    $charset = method_exists( $wpdb, 'get_col_charset' ) ? $wpdb->get_col_charset( $table_name, 'conversation' ) : false;
    $flags   = ( is_string( $charset ) && 'utf8mb4' === strtolower( $charset ) ) ? ( JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) : 0;
  }
  return $flags;
}

// Function to save the conversation in the database
function ninjaibot_save_conversation( $session_id, $conversation, $chatbot_id = 0 ) {
  global $wpdb;
  $table_name = $wpdb->prefix . 'ninjaibot_conversations';
  $table_has_chatbot_id = function_exists( 'ninjaibot_table_has_column' ) && ninjaibot_table_has_column( $table_name, 'chatbot_id' );
  $chatbot_id = absint( $chatbot_id );

  $data = array(
    'session_id'       => sanitize_text_field( $session_id ),
    'conversation'     => wp_json_encode( is_array( $conversation ) ? $conversation : array(), ninjaibot_conversation_json_flags( $table_name ) ),
    'last_interaction' => current_time( 'mysql' ),
  );
  $format = array( '%s', '%s', '%s' );

  if ( $table_has_chatbot_id ) {
    $data['chatbot_id'] = $chatbot_id;
    $format[] = '%d';
  }

  if ( $table_has_chatbot_id ) {
    $existing = (int) $wpdb->get_var(
      $wpdb->prepare( "SELECT COUNT(*) FROM $table_name WHERE session_id = %s AND chatbot_id = %d", $session_id, $chatbot_id )
    );
  } else {
    $existing = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table_name WHERE session_id = %s", $session_id ) );
  }

  if ( $existing ) {
    $where = $table_has_chatbot_id
      ? array( 'session_id' => $session_id, 'chatbot_id' => $chatbot_id )
      : array( 'session_id' => $session_id );
    $where_format = $table_has_chatbot_id ? array( '%s', '%d' ) : array( '%s' );
    $wpdb->update( $table_name, $data, $where, $format, $where_format );
  } else {
    $wpdb->insert( $table_name, $data, $format );
  }
}

function ninjaibot_get_conversation( $session_id, $chatbot_id = 0 ) {
  global $wpdb;
  $table_name = $wpdb->prefix . 'ninjaibot_conversations';
  $table_has_chatbot_id = function_exists( 'ninjaibot_table_has_column' ) && ninjaibot_table_has_column( $table_name, 'chatbot_id' );
  $session_id = sanitize_text_field( (string) $session_id );
  $chatbot_id = absint( $chatbot_id );

  if ( '' === $session_id ) {
    return array();
  }

  if ( $table_has_chatbot_id ) {
    $row = $wpdb->get_var( $wpdb->prepare( "SELECT conversation FROM $table_name WHERE session_id = %s AND chatbot_id = %d LIMIT 1", $session_id, $chatbot_id ) );
  } else {
    $row = $wpdb->get_var( $wpdb->prepare( "SELECT conversation FROM $table_name WHERE session_id = %s LIMIT 1", $session_id ) );
  }

  if ( null === $row ) {
    return array();
  }

  return ninjaibot_decode_conversation_string( $row );
}

/**
 * Return whether a conversation row exists, including rows whose transcript
 * is still empty.
 *
 * An empty decoded conversation is not proof that a session is new: handoff
 * can create a placeholder row before the first message is persisted. Access
 * control must therefore check row existence independently from its content.
 *
 * @param string $session_id Session ID.
 * @param int    $chatbot_id Chatbot ID (0 = legacy single-chatbot).
 * @return bool
 */
function ninjaibot_conversation_exists( $session_id, $chatbot_id = 0 ) {
  global $wpdb;

  $table_name          = $wpdb->prefix . 'ninjaibot_conversations';
  $table_has_chatbot_id = function_exists( 'ninjaibot_table_has_column' )
    && ninjaibot_table_has_column( $table_name, 'chatbot_id' );
  $session_id = preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) $session_id );
  $chatbot_id = absint( $chatbot_id );

  if ( '' === $session_id ) {
    return false;
  }

  if ( $table_has_chatbot_id ) {
    $exists = $wpdb->get_var(
      $wpdb->prepare(
        "SELECT 1 FROM $table_name WHERE session_id = %s AND chatbot_id = %d LIMIT 1",
        $session_id,
        $chatbot_id
      )
    );
  } else {
    $exists = $wpdb->get_var(
      $wpdb->prepare( "SELECT 1 FROM $table_name WHERE session_id = %s LIMIT 1", $session_id )
    );
  }

  return null !== $exists;
}

/**
 * Link a conversation to the email address its visitor typed into a lead form
 * or guided flow.
 *
 * This explicit link is what the privacy exporter/eraser rely on: a bare
 * mention of an address inside a transcript does not prove the conversation
 * belongs to that person. The link is written only when the request carries
 * the signed session cookie, so nobody can attach someone else's conversation
 * to their own address and then request its export.
 *
 * @param string $session_id Session ID.
 * @param int    $chatbot_id Chatbot ID.
 * @param string $email      Email address supplied by the visitor.
 * @return bool True when the link was stored.
 */
function ninjaibot_link_conversation_contact( $session_id, $chatbot_id, $email ) {
  global $wpdb;

  $session_id = preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) $session_id );
  $chatbot_id = absint( $chatbot_id );
  $email      = strtolower( sanitize_email( (string) $email ) );
  $table_name = $wpdb->prefix . 'ninjaibot_conversations';

  if ( '' === $session_id || '' === $email || ! is_email( $email ) || strlen( $email ) > 191 ) {
    return false;
  }
  if ( ! ninjaibot_table_has_column( $table_name, 'contact_email' ) || ! ninjaibot_conversation_exists( $session_id, $chatbot_id ) ) {
    return false;
  }
  if ( ! function_exists( 'ninjaibot_has_valid_session_auth_cookie' ) || ! ninjaibot_has_valid_session_auth_cookie( $session_id, $chatbot_id ) ) {
    return false;
  }

  $where        = array( 'session_id' => $session_id );
  $where_format = array( '%s' );
  if ( ninjaibot_table_has_column( $table_name, 'chatbot_id' ) ) {
    $where['chatbot_id'] = $chatbot_id;
    $where_format[]      = '%d';
  }

  return false !== $wpdb->update( $table_name, array( 'contact_email' => $email ), $where, array( '%s' ), $where_format );
}

/**
 * Return the first valid email address among guided-flow answers, preferring
 * fields whose name mentions "email"/"mail".
 *
 * @param array $data Collected flow data (field => answer).
 * @return string Email address, or '' when none was given.
 */
function ninjaibot_find_flow_contact_email( $data ) {
  $fallback = '';
  foreach ( (array) $data as $field => $value ) {
    $value = trim( (string) $value );
    if ( '' === $value || ! is_email( $value ) ) {
      continue;
    }
    if ( false !== stripos( (string) $field, 'mail' ) ) {
      return $value;
    }
    if ( '' === $fallback ) {
      $fallback = $value;
    }
  }

  return $fallback;
}

/**
 * Return conversation retention days keyed by chatbot IDs.
 *
 * @return array{default_days:int, grouped_ids:array<int, array<int, int>>, known_chatbot_ids:array<int, int>}
 */
function ninjaibot_get_conversation_retention_configuration() {
  $default_days = max( 1, absint( get_option( 'custom_ai_chatbot_delete_after_days', 90 ) ) );
  $grouped_ids  = array();
  $known_ids    = array();

  if ( ! class_exists( 'NinjaiBot_Database_Manager' ) || ! class_exists( 'NinjaiBot_Chatbot_Manager' ) || ! class_exists( 'NinjaiBot_Chatbot_Model' ) ) {
    return array(
      'default_days'      => $default_days,
      'grouped_ids'       => $grouped_ids,
      'known_chatbot_ids' => $known_ids,
    );
  }

  $manager = new NinjaiBot_Chatbot_Manager( new NinjaiBot_Database_Manager() );
  $chatbots = $manager->get_chatbots( false );

  if ( empty( $chatbots ) || ! is_array( $chatbots ) ) {
    return array(
      'default_days'      => $default_days,
      'grouped_ids'       => $grouped_ids,
      'known_chatbot_ids' => $known_ids,
    );
  }

  foreach ( $chatbots as $chatbot ) {
    if ( ! $chatbot instanceof NinjaiBot_Chatbot_Model ) {
      continue;
    }

    $chatbot_id = (int) $chatbot->get_id();
    if ( $chatbot_id <= 0 ) {
      continue;
    }

    $configuration = $chatbot->get_configuration();
    $delete_after_days = isset( $configuration['delete_after_days'] ) ? max( 1, absint( $configuration['delete_after_days'] ) ) : $default_days;

    if ( ! isset( $grouped_ids[ $delete_after_days ] ) ) {
      $grouped_ids[ $delete_after_days ] = array();
    }

    $grouped_ids[ $delete_after_days ][] = $chatbot_id;
    $known_ids[] = $chatbot_id;
  }

  return array(
    'default_days'      => $default_days,
    'grouped_ids'       => $grouped_ids,
    'known_chatbot_ids' => $known_ids,
  );
}

function ninjaibot_get_cleanup_service() {
  static $service = null;

  if ( null === $service ) {
    $service = new NinjaiBot_Cleanup_Service();
  }

  return $service;
}

/**
 * Delete stored data related to a chatbot before deleting the chatbot itself.
 *
 * @param int $chatbot_id Chatbot ID.
 * @return void
 */
function ninjaibot_delete_chatbot_related_data( $chatbot_id ) {
  global $wpdb;

  $chatbot_id = absint( $chatbot_id );
  if ( $chatbot_id <= 0 ) {
    return;
  }

  if ( function_exists( 'ninjaibot_remove_kb_reindex_jobs_for_chatbot' ) ) {
    ninjaibot_remove_kb_reindex_jobs_for_chatbot( $chatbot_id );
  }

  $conversation_table = $wpdb->prefix . 'ninjaibot_conversations';
  if ( ninjaibot_table_exists( $conversation_table ) && ninjaibot_table_has_column( $conversation_table, 'chatbot_id' ) ) {
    $wpdb->delete( $conversation_table, array( 'chatbot_id' => $chatbot_id ), array( '%d' ) );
  }

  $analytics_table = $wpdb->prefix . 'ninjaibot_analytics_events';
  if ( ninjaibot_table_exists( $analytics_table ) && ninjaibot_table_has_column( $analytics_table, 'chatbot_id' ) ) {
    $wpdb->delete( $analytics_table, array( 'chatbot_id' => $chatbot_id ), array( '%d' ) );
  }

  $docs_table = $wpdb->prefix . 'ninjaibot_kb_docs';
  $chunks_table = $wpdb->prefix . 'ninjaibot_kb_chunks';
  if ( ! ninjaibot_table_exists( $docs_table ) ) {
    return;
  }

  $doc_ids = array();

  if ( ninjaibot_table_has_column( $docs_table, 'chatbot_id' ) ) {
    $doc_ids = $wpdb->get_col(
      $wpdb->prepare(
        "SELECT id FROM {$docs_table} WHERE chatbot_id = %d",
        $chatbot_id
      )
    );
  } else {
    $source_key_like = 'chatbot:' . $chatbot_id . '|%';
    $doc_ids = $wpdb->get_col(
      $wpdb->prepare(
        "SELECT id FROM {$docs_table} WHERE source_key LIKE %s",
        $source_key_like
      )
    );
  }

  $doc_ids = array_values( array_filter( array_map( 'absint', is_array( $doc_ids ) ? $doc_ids : array() ) ) );

  if ( ! empty( $doc_ids ) && ninjaibot_table_exists( $chunks_table ) ) {
    $placeholders = implode( ',', array_fill( 0, count( $doc_ids ), '%d' ) );
    $wpdb->query(
      $wpdb->prepare(
        "DELETE FROM {$chunks_table} WHERE doc_id IN ({$placeholders})",
        $doc_ids
      )
    );
  }

  if ( ninjaibot_table_has_column( $docs_table, 'chatbot_id' ) ) {
    $wpdb->delete( $docs_table, array( 'chatbot_id' => $chatbot_id ), array( '%d' ) );
    return;
  }

  $wpdb->query(
    $wpdb->prepare(
      "DELETE FROM {$docs_table} WHERE source_key LIKE %s",
      'chatbot:' . $chatbot_id . '|%'
    )
  );
}

// Function to clean up old conversations
function ninjaibot_cleanup_old_conversations() {
  ninjaibot_get_cleanup_service()->cleanup_old_conversations();
}


function ninjaibot_cleanup_old_analytics_events() {
  ninjaibot_get_cleanup_service()->cleanup_old_analytics_events();
}

function ninjaibot_cleanup_expired_rate_limits() {
  ninjaibot_get_cleanup_service()->cleanup_expired_rate_limits();
}

/**
 * Daily watchdog: if the reindex queue has pending jobs but no scheduled
 * processor event (worker died before rescheduling), kick it again.
 */
function ninjaibot_kb_queue_watchdog() {
  if ( ! class_exists( 'NinjaiBot_KB_Reindex_Queue' ) ) {
    return;
  }
  $queue = new NinjaiBot_KB_Reindex_Queue();
  $state = $queue->get_state();
  if ( ( ! empty( $state['jobs'] ) || ! empty( $state['current_job'] ) ) && empty( $state['failed_job'] ) ) {
    $queue->schedule_processor();
  }
}

// Action Hooks
add_action( 'ninjaibot_cleanup_event', 'ninjaibot_cleanup_old_conversations' );
add_action( 'ninjaibot_cleanup_event', 'ninjaibot_cleanup_old_analytics_events' );
add_action( 'ninjaibot_cleanup_event', 'ninjaibot_cleanup_expired_rate_limits' );
add_action( 'ninjaibot_cleanup_event', 'ninjaibot_kb_queue_watchdog' );

/* =========================================================================
 * HANDOFF HELPERS
 * ======================================================================= */

/**
 * Return true when the conversations table has the handoff columns.
 *
 * @return bool
 */
function ninjaibot_conversations_has_handoff_columns() {
  // Called on every admin page (menu badge) and by the 15s frontend handoff
  // polling: use the transient-backed column cache (invalidated by
  // ninjaibot_flush_table_schema_cache() after every migration) plus a
  // per-request memo, instead of a raw SHOW COLUMNS on each call.
  static $memo = null;
  if ( null !== $memo ) {
    return $memo;
  }

  global $wpdb;
  $table = $wpdb->prefix . 'ninjaibot_conversations';
  $memo  = ninjaibot_table_has_column( $table, 'handoff_status' )
    && ninjaibot_table_has_column( $table, 'handoff_requested_at' );

  return $memo;
}

/** Maximum pending time; independent of the optional frontend fallback block. */
function ninjaibot_handoff_max_wait_seconds() {
  return max( 60, min( DAY_IN_SECONDS, (int) apply_filters( 'ninjaibot_handoff_max_wait_seconds', 15 * MINUTE_IN_SECONDS ) ) );
}

/** Close unanswered requests atomically, without changing active operator sessions. */
function ninjaibot_expire_pending_handoffs() {
  global $wpdb;
  if ( ! ninjaibot_conversations_has_handoff_columns() ) { return; }
  $table = $wpdb->prefix . 'ninjaibot_conversations';
  $seconds = ninjaibot_handoff_max_wait_seconds();
  $cutoff = gmdate( 'Y-m-d H:i:s', strtotime( current_time( 'mysql' ) ) - $seconds );
  $wpdb->query( $wpdb->prepare(
    "UPDATE $table SET handoff_status = 'resolved' WHERE handoff_status = 'pending' AND COALESCE(handoff_requested_at, last_interaction) <= %s", $cutoff
  ) );
  // A single future wake-up covers requests created after the current one.
  $next = $wpdb->get_var( "SELECT MIN(COALESCE(handoff_requested_at, last_interaction)) FROM $table WHERE handoff_status = 'pending'" );
  if ( $next && ! wp_next_scheduled( 'ninjaibot_expire_pending_handoffs' ) ) {
    $remaining = strtotime( $next ) + $seconds - strtotime( current_time( 'mysql' ) );
    wp_schedule_single_event( time() + max( 1, $remaining ), 'ninjaibot_expire_pending_handoffs' );
  }
}

/**
 * Throttled inline expiry for status reads (chat, polling, admin badge).
 *
 * The scheduled event does the exact-time work; reads only need a coarse
 * safety net, so run the UPDATE at most once per minute instead of on every
 * request.
 */
function ninjaibot_maybe_expire_pending_handoffs() {
  static $ran = false;
  if ( $ran ) {
    return;
  }
  $ran = true;
  if ( false !== get_transient( 'ninjaibot_handoff_expiry_check' ) ) {
    return;
  }
  set_transient( 'ninjaibot_handoff_expiry_check', 1, MINUTE_IN_SECONDS );
  ninjaibot_expire_pending_handoffs();
}

/**
 * Write the handoff status for a conversation row.
 *
 * @param string $session_id Session ID.
 * @param int    $chatbot_id Chatbot ID (0 = legacy single-chatbot).
 * @param string $status     One of: pending, active, resolved.
 * @return int|false Number of rows updated or false on failure.
 */
function ninjaibot_set_handoff_status( $session_id, $chatbot_id, $status ) {
  global $wpdb;
  if ( ! ninjaibot_conversations_has_handoff_columns() ) {
    return false;
  }
  $table      = $wpdb->prefix . 'ninjaibot_conversations';
  $has_chatbot_col = function_exists( 'ninjaibot_table_has_column' ) && ninjaibot_table_has_column( $table, 'chatbot_id' );
  $data    = array( 'handoff_status' => sanitize_key( $status ) );
  $formats = array( '%s' );
  if ( 'pending' === $status ) {
    if ( ! wp_next_scheduled( 'ninjaibot_expire_pending_handoffs' ) ) {
      wp_schedule_single_event( time() + ninjaibot_handoff_max_wait_seconds(), 'ninjaibot_expire_pending_handoffs' );
    }
    $data['handoff_requested_at'] = current_time( 'mysql' );
    $formats[]                    = '%s';
  }
  $where     = array( 'session_id' => $session_id );
  $where_fmt = array( '%s' );
  if ( (int) $chatbot_id > 0 && $has_chatbot_col ) {
    $where['chatbot_id'] = (int) $chatbot_id;
    $where_fmt[]         = '%d';
  }
  $updated = $wpdb->update( $table, $data, $where, $formats, $where_fmt );
  // If no row existed for this session, insert a minimal placeholder row.
  // update() also returns 0 when the row exists with the same values (e.g. a
  // second operator reply on an already 'active' handoff), so check existence
  // explicitly: an INSERT there would hit the primary key.
  if ( false !== $updated && 0 === $updated && ninjaibot_conversation_exists( $session_id, $chatbot_id ) ) {
    return true;
  }
  if ( 0 === $updated || false === $updated ) {
    $insert = array_merge( $data, array(
      'session_id'      => $session_id,
      'conversation'    => wp_json_encode( array() ),
      'last_interaction'=> current_time( 'mysql' ),
    ) );
    $insert_fmt = array_merge( $formats, array( '%s', '%s', '%s' ) );
    if ( (int) $chatbot_id > 0 && $has_chatbot_col ) {
      $insert['chatbot_id'] = (int) $chatbot_id;
      $insert_fmt[]         = '%d';
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    $wpdb->insert( $table, $insert, $insert_fmt );
  }
  return true;
}

/**
 * Read the handoff status for a conversation.
 *
 * @param string $session_id Session ID.
 * @param int    $chatbot_id Chatbot ID (0 = legacy).
 * @return string|null Status string or null if not set / columns missing.
 */
function ninjaibot_get_handoff_status( $session_id, $chatbot_id = 0 ) {
  ninjaibot_maybe_expire_pending_handoffs();
  global $wpdb;
  if ( ! ninjaibot_conversations_has_handoff_columns() ) {
    return null;
  }
  $table = $wpdb->prefix . 'ninjaibot_conversations';
  if ( (int) $chatbot_id > 0 && function_exists( 'ninjaibot_table_has_column' ) && ninjaibot_table_has_column( $table, 'chatbot_id' ) ) {
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    return $wpdb->get_var( $wpdb->prepare( "SELECT handoff_status FROM $table WHERE session_id = %s AND chatbot_id = %d LIMIT 1", $session_id, (int) $chatbot_id ) );
  }
  // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
  return $wpdb->get_var( $wpdb->prepare( "SELECT handoff_status FROM $table WHERE session_id = %s LIMIT 1", $session_id ) );
}

/**
 * Read the handoff request timestamp for a conversation.
 *
 * @param string $session_id Session ID.
 * @param int    $chatbot_id Chatbot ID (0 = legacy).
 * @return string|null MySQL datetime or null if not set / columns missing.
 */
function ninjaibot_get_handoff_requested_at( $session_id, $chatbot_id = 0 ) {
  global $wpdb;
  if ( ! ninjaibot_conversations_has_handoff_columns() ) {
    return null;
  }
  $table = $wpdb->prefix . 'ninjaibot_conversations';
  if ( (int) $chatbot_id > 0 && function_exists( 'ninjaibot_table_has_column' ) && ninjaibot_table_has_column( $table, 'chatbot_id' ) ) {
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    return $wpdb->get_var( $wpdb->prepare( "SELECT handoff_requested_at FROM $table WHERE session_id = %s AND chatbot_id = %d LIMIT 1", $session_id, (int) $chatbot_id ) );
  }
  // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
  return $wpdb->get_var( $wpdb->prepare( "SELECT handoff_requested_at FROM $table WHERE session_id = %s LIMIT 1", $session_id ) );
}

/**
 * Return pending/active handoff conversations for a chatbot.
 *
 * @param int $chatbot_id Chatbot ID (0 = all).
 * @param int $limit      Maximum rows to return.
 * @return array<int, array<string, mixed>>
 */
function ninjaibot_get_pending_handoffs( $chatbot_id = 0, $limit = 50 ) {
  ninjaibot_maybe_expire_pending_handoffs();
  global $wpdb;
  if ( ! ninjaibot_conversations_has_handoff_columns() ) {
    return array();
  }
  $table = $wpdb->prefix . 'ninjaibot_conversations';
  if ( (int) $chatbot_id > 0 && function_exists( 'ninjaibot_table_has_column' ) && ninjaibot_table_has_column( $table, 'chatbot_id' ) ) {
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    return (array) $wpdb->get_results( $wpdb->prepare(
      "SELECT session_id, chatbot_id, handoff_status, handoff_requested_at, last_interaction FROM $table WHERE handoff_status IN ('pending','active') AND chatbot_id = %d ORDER BY handoff_requested_at DESC LIMIT %d",
      (int) $chatbot_id, (int) $limit
    ), ARRAY_A );
  }
  // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
  return (array) $wpdb->get_results( $wpdb->prepare(
    "SELECT session_id, chatbot_id, handoff_status, handoff_requested_at, last_interaction FROM $table WHERE handoff_status IN ('pending','active') ORDER BY handoff_requested_at DESC LIMIT %d",
    (int) $limit
  ), ARRAY_A );
}

/**
 * Count handoff requests still waiting for an operator (status 'pending').
 *
 * Used for the admin menu badge; cheap thanks to the handoff_status index.
 *
 * @return int
 */
function ninjaibot_count_pending_handoffs() {
  ninjaibot_maybe_expire_pending_handoffs();
  global $wpdb;
  if ( ! ninjaibot_conversations_has_handoff_columns() ) {
    return 0;
  }
  $table = $wpdb->prefix . 'ninjaibot_conversations';
  // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
  return (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table WHERE handoff_status = 'pending'" );
}












