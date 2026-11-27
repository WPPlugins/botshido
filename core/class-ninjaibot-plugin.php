<?php

/**
 * Main plugin class.
 *
 * @package Botshido
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
/**
 * Coordinates plugin services and hooks.
 */
class NinjaiBot_Plugin {
    /**
     * Current plugin instance.
     *
     * @var NinjaiBot_Plugin|null
     */
    protected static $instance;

    /**
     * Hook loader instance.
     *
     * @var NinjaiBot_Loader
     */
    protected $loader;

    /**
     * Plugin slug.
     *
     * @var string
     */
    protected $plugin_name;

    /**
     * Plugin version.
     *
     * @var string
     */
    protected $version;

    /**
     * Admin module.
     *
     * @var NinjaiBot_Admin
     */
    protected $admin;

    /**
     * Public module.
     *
     * @var NinjaiBot_Public
     */
    protected $public;

    /**
     * Chatbot manager.
     *
     * @var NinjaiBot_Chatbot_Manager
     */
    protected $chatbot_manager;

    /**
     * Chatbot config resolver.
     *
     * @var NinjaiBot_Chatbot_Config_Resolver
     */
    protected $chatbot_config_resolver;

    /**
     * API manager.
     *
     * @var NinjaiBot_Api_Manager
     */
    protected $api_manager;

    /**
     * Content block storage.
     *
     * @var NinjaiBot_Content_Block_Storage
     */
    protected $content_block_storage;

    /**
     * Database manager.
     *
     * @var NinjaiBot_Database_Manager
     */
    protected $database_manager;

    /**
     * Legacy admin module.
     *
     * @var NinjaiBot_Legacy_Admin|null
     */
    protected $legacy_admin;

    /**
     * Knowledge Base admin-post handlers.
     *
     * @var NinjaiBot_KB_Admin_Ajax|null
     */
    protected $kb_admin_ajax;

    /**
     * Content Blocks admin-post handlers.
     *
     * @var NinjaiBot_Content_Block_Admin|null
     */
    protected $content_block_admin;

    /**
     * Conversation and analytics admin pages.
     *
     * @var NinjaiBot_Conversation_Admin|null
     */
    protected $conversation_admin;

    /**
     * Settings API registration.
     *
     * @var NinjaiBot_Settings_Admin|null
     */
    protected $settings_admin;

    /**
     * Discreet review request (Free plugin, Botshido screens only).
     *
     * @var NinjaiBot_Review_Notice|null
     */
    protected $review_notice;

    /**
     * Constructor.
     */
    public function __construct() {
        self::$instance = $this;
        $this->plugin_name = 'botshido';
        $this->version = ( defined( 'NINJAIBOT_VERSION' ) ? NINJAIBOT_VERSION : '1.0.0' );
        $this->loader = new NinjaiBot_Loader();
        $this->database_manager = new NinjaiBot_Database_Manager();
        $this->chatbot_manager = new NinjaiBot_Chatbot_Manager($this->database_manager);
        $this->chatbot_config_resolver = new NinjaiBot_Chatbot_Config_Resolver($this->chatbot_manager);
        $this->content_block_storage = new NinjaiBot_Content_Block_Storage($this->chatbot_manager);
        $this->api_manager = new NinjaiBot_Api_Manager($this->chatbot_manager);
        $this->admin = new NinjaiBot_Admin($this->plugin_name, $this->version, $this->chatbot_manager);
        $this->public = new NinjaiBot_Public(
            $this->plugin_name,
            $this->version,
            $this->chatbot_manager,
            $this->chatbot_config_resolver
        );
        $this->legacy_admin = ( is_admin() ? new NinjaiBot_Legacy_Admin() : null );
        $this->kb_admin_ajax = ( is_admin() ? new NinjaiBot_KB_Admin_Ajax() : null );
        $this->content_block_admin = ( is_admin() ? new NinjaiBot_Content_Block_Admin() : null );
        $this->conversation_admin = ( is_admin() ? new NinjaiBot_Conversation_Admin() : null );
        $this->settings_admin = ( is_admin() ? new NinjaiBot_Settings_Admin() : null );
        $this->review_notice = ( is_admin() ? new NinjaiBot_Review_Notice() : null );
        // Seeding costs a SHOW TABLES + COUNT on every request it runs in:
        // restrict it to admin/cron requests. After activation the admin
        // lands in wp-admin, so the default chatbot exists before any
        // frontend render needs it.
        if ( is_admin() || wp_doing_cron() ) {
            $this->chatbot_manager->maybe_seed_default_chatbot();
        }
        $this->maybe_run_upgrade_routines();
        $this->set_locale_hooks();
        $this->define_admin_hooks();
        $this->define_public_hooks();
        $this->define_ajax_hooks();
    }

    /**
     * Return current plugin instance.
     *
     * @return NinjaiBot_Plugin|null
     */
    public static function get_instance() {
        return self::$instance;
    }

    /**
     * Return chatbot config resolver.
     *
     * @return NinjaiBot_Chatbot_Config_Resolver
     */
    public function get_chatbot_config_resolver() {
        return $this->chatbot_config_resolver;
    }

    /**
     * Return public module.
     *
     * @return NinjaiBot_Public
     */
    public function get_public_module() {
        return $this->public;
    }

    /**
     * Return content block storage.
     *
     * @return NinjaiBot_Content_Block_Storage
     */
    public function get_content_block_storage() {
        return $this->content_block_storage;
    }

    /**
     * Return chatbot manager.
     *
     * @return NinjaiBot_Chatbot_Manager
     */
    public function get_chatbot_manager() {
        return $this->chatbot_manager;
    }

    /**
     * Register all queued hooks.
     *
     * @return void
     */
    public function run() {
        $this->loader->run();
    }

    /**
     * Register shared hooks.
     *
     * @return void
     */
    protected function set_locale_hooks() {
        // Translations: the WordPress.org (Free) build relies on translate.wordpress.org; the
        // bundled catalogs are loaded by the Pro build only (method removed from the Free build).
        if ( method_exists( $this, 'load_textdomain__premium_only' ) ) {
            $this->loader->add_action( 'init', $this, 'load_textdomain__premium_only' );
        }
    }

    /**
     * Register admin hooks.
     *
     * @return void
     */
    protected function define_admin_hooks() {
        $wizard = new NinjaiBot_Setup_Wizard($this->plugin_name, $this->version, $this->chatbot_manager);
        $this->loader->add_action(
            'admin_menu',
            $wizard,
            'register_menus',
            12
        );
        $this->loader->add_action( 'admin_post_ninjaibot_setup', $wizard, 'handle_setup' );
        $this->loader->add_action( 'admin_menu', $this->admin, 'register_menus' );
        $this->loader->add_action( 'admin_enqueue_scripts', $this->admin, 'enqueue_assets' );
        $this->loader->add_action( 'admin_post_ninjaibot_save_chatbot', $this->admin, 'handle_save_chatbot' );
        $this->loader->add_action( 'admin_post_ninjaibot_delete_chatbot', $this->admin, 'handle_delete_chatbot' );
        $this->loader->add_action( 'wp_ajax_ninjaibot_toggle_chatbot_enabled', $this->admin, 'ajax_toggle_chatbot_enabled' );
        if ( $this->kb_admin_ajax instanceof NinjaiBot_KB_Admin_Ajax ) {
            $this->loader->add_action( 'admin_post_ninjaibot_reindex_kb', $this->kb_admin_ajax, 'ninjaibot_reindex_kb' );
            $this->loader->add_action( 'admin_post_ninjaibot_retry_kb_reindex_job', $this->kb_admin_ajax, 'ninjaibot_retry_kb_reindex_job' );
            $this->loader->add_action( 'admin_post_ninjaibot_clear_kb_reindex_failure', $this->kb_admin_ajax, 'ninjaibot_clear_kb_reindex_failure' );
            $this->loader->add_action( 'admin_post_ninjaibot_save_faq_pairs', $this->kb_admin_ajax, 'ninjaibot_save_faq_pairs' );
        }
        if ( $this->content_block_admin instanceof NinjaiBot_Content_Block_Admin ) {
            $this->loader->add_action( 'admin_post_ninjaibot_save_block', $this->content_block_admin, 'ninjaibot_save_block' );
            $this->loader->add_action( 'admin_post_ninjaibot_delete_block', $this->content_block_admin, 'ninjaibot_delete_block' );
        }
        if ( $this->conversation_admin instanceof NinjaiBot_Conversation_Admin ) {
            // Priority 11: the parent "ninjaibot" menu is registered by the legacy admin at 10.
            $this->loader->add_action(
                'admin_menu',
                $this->conversation_admin,
                'register_menu_pages',
                11
            );
            $this->loader->add_action( 'admin_post_ninjaibot_export_analytics', $this->conversation_admin, 'ninjaibot_export_analytics' );
            $this->loader->add_action( 'admin_post_ninjaibot_save_analytics_retention', $this->conversation_admin, 'ninjaibot_save_analytics_retention' );
        }
        if ( $this->settings_admin instanceof NinjaiBot_Settings_Admin ) {
            $this->loader->add_action( 'admin_init', $this->settings_admin, 'register_settings' );
            $this->loader->add_action( 'wp_ajax_ninjaibot_test_api_key', $this->settings_admin, 'ajax_test_api_key' );
        }
        if ( $this->review_notice instanceof NinjaiBot_Review_Notice ) {
            $this->loader->add_action( 'admin_init', $this->review_notice, 'record_first_seen' );
            $this->loader->add_action( 'admin_notices', $this->review_notice, 'maybe_render' );
            $this->loader->add_action( 'admin_post_ninjaibot_review_notice', $this->review_notice, 'handle_choice' );
        }
        // Link to the online documentation: Plugins list and Botshido menu.
        $this->loader->add_filter(
            'plugin_row_meta',
            $this,
            'add_docs_row_meta',
            10,
            2
        );
        $this->loader->add_action(
            'admin_menu',
            $this,
            'register_docs_menu',
            99
        );
    }

    /**
     * Add a Documentation link to the plugin's row in the Plugins list.
     *
     * @param array  $links Row meta links.
     * @param string $file  Plugin basename.
     * @return array
     */
    public function add_docs_row_meta( $links, $file ) {
        if ( plugin_basename( NINJAIBOT_PLUGIN_FILE ) === $file ) {
            $links[] = '<a href="' . esc_url( ninjaibot_docs_url() ) . '" target="_blank" rel="noopener">' . esc_html__( 'Documentation', 'botshido' ) . '</a>';
        }
        return $links;
    }

    /**
     * Add a "Documentation" entry at the end of the Botshido menu that opens the online docs.
     *
     * @return void
     */
    public function register_docs_menu() {
        $hook = add_submenu_page(
            'botshido',
            __( 'Documentation', 'botshido' ),
            __( 'Documentation', 'botshido' ),
            'manage_options',
            'botshido-docs',
            '__return_null'
        );
        if ( $hook ) {
            add_action( 'load-' . $hook, array($this, 'redirect_to_docs') );
        }
    }

    /**
     * Redirect the Documentation menu entry to the online documentation.
     *
     * @return void
     */
    public function redirect_to_docs() {
        // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- fixed botshido.com URL, opened by an administrator's menu click.
        wp_redirect( ninjaibot_docs_url() );
        exit;
    }

    /**
     * Register public hooks.
     *
     * @return void
     */
    protected function define_public_hooks() {
        $this->loader->add_action( 'init', $this->public, 'register_shortcodes' );
        $this->loader->add_action( 'wp_enqueue_scripts', $this->public, 'enqueue_assets' );
        $this->loader->add_action( 'wp_footer', $this->public, 'display_footer_chatbot' );
    }

    /**
     * Register AJAX hooks for all plain-function handlers.
     *
     * These handlers are procedural functions so they cannot go through
     * NinjaiBot_Loader (which only supports object+method callbacks). They are
     * registered here so the full hook inventory is visible in one place.
     *
     * @return void
     */
    protected function define_ajax_hooks() {
        // Chat.
        add_action( 'wp_ajax_ninjaibot_get_response', 'ninjaibot_get_response' );
        add_action( 'wp_ajax_nopriv_ninjaibot_get_response', 'ninjaibot_get_response' );
        add_action( 'wp_ajax_ninjaibot_get_conversation_history', 'ninjaibot_get_conversation_history' );
        add_action( 'wp_ajax_nopriv_ninjaibot_get_conversation_history', 'ninjaibot_get_conversation_history' );
        // Fresh nonce for pages served from a page cache with an expired one.
        add_action( 'wp_ajax_ninjaibot_refresh_nonce', 'ninjaibot_refresh_nonce' );
        add_action( 'wp_ajax_nopriv_ninjaibot_refresh_nonce', 'ninjaibot_refresh_nonce' );
        // Analytics.
        add_action( 'wp_ajax_ninjaibot_track_event', 'ninjaibot_track_event' );
        add_action( 'wp_ajax_nopriv_ninjaibot_track_event', 'ninjaibot_track_event' );
        // Content blocks.
        add_action( 'wp_ajax_ninjaibot_get_block_html', 'ninjaibot_get_block_html' );
        add_action( 'wp_ajax_nopriv_ninjaibot_get_block_html', 'ninjaibot_get_block_html' );
        // Lead collector (Pro module, absent from the Free build).
        if ( function_exists( 'ninjaibot_lead_collector_submit_handler' ) ) {
            add_action( 'admin_post_ninjaibot_lead_collector_submit', 'ninjaibot_lead_collector_submit_handler' );
            add_action( 'admin_post_nopriv_ninjaibot_lead_collector_submit', 'ninjaibot_lead_collector_submit_handler' );
            add_action( 'wp_ajax_ninjaibot_lead_collector_submit_ajax', 'ninjaibot_lead_collector_submit_handler' );
            add_action( 'wp_ajax_nopriv_ninjaibot_lead_collector_submit_ajax', 'ninjaibot_lead_collector_submit_handler' );
        }
        add_action( 'ninjaibot_expire_pending_handoffs', 'ninjaibot_expire_pending_handoffs' );
        // Knowledge base: drop indexed copies of posts that stop being public.
        add_action(
            'save_post',
            'ninjaibot_revoke_kb_post_on_save',
            10,
            2
        );
        add_action( 'trashed_post', 'ninjaibot_revoke_kb_post' );
        add_action( 'before_delete_post', 'ninjaibot_revoke_kb_post' );
        // Human handoff hooks are only registered when the handoff module is
        // loaded (its file is stripped from the free Freemius build).
        if ( function_exists( 'ninjaibot_request_handoff' ) ) {
            // Human handoff — public.
            add_action( 'wp_ajax_ninjaibot_request_handoff', 'ninjaibot_request_handoff' );
            add_action( 'wp_ajax_nopriv_ninjaibot_request_handoff', 'ninjaibot_request_handoff' );
            add_action( 'wp_ajax_ninjaibot_check_human_reply', 'ninjaibot_check_human_reply' );
            add_action( 'wp_ajax_nopriv_ninjaibot_check_human_reply', 'ninjaibot_check_human_reply' );
            add_action( 'wp_ajax_ninjaibot_user_handoff_message', 'ninjaibot_user_handoff_message' );
            add_action( 'wp_ajax_nopriv_ninjaibot_user_handoff_message', 'ninjaibot_user_handoff_message' );
            // Human handoff — admin only.
            add_action( 'wp_ajax_ninjaibot_admin_handoff_reply', 'ninjaibot_admin_handoff_reply' );
            add_action( 'wp_ajax_ninjaibot_admin_poll_conversation', 'ninjaibot_admin_poll_conversation' );
            add_action( 'wp_ajax_ninjaibot_admin_close_handoff', 'ninjaibot_admin_close_handoff' );
            add_action( 'wp_ajax_ninjaibot_admin_toggle_availability', 'ninjaibot_admin_toggle_availability' );
        }
        // Template import/export — admin only.
        if ( function_exists( 'ninjaibot_export_template' ) ) {
            add_action( 'wp_ajax_ninjaibot_export_template', 'ninjaibot_export_template' );
        }
        if ( function_exists( 'ninjaibot_import_template' ) ) {
            add_action( 'wp_ajax_ninjaibot_import_template', 'ninjaibot_import_template' );
        }
    }

    /**
     * Run all database migrations, gated by the stored schema version.
     *
     * NINJAIBOT_DB_VERSION (botshido.php) is the single source of truth for
     * the schema version and is independent of the plugin version. To ship a
     * schema change: edit the dbDelta CREATE TABLE statements and bump
     * NINJAIBOT_DB_VERSION — the catch-all sync at the end of this method
     * applies it. Add a dedicated version gate only for work dbDelta cannot do
     * (data backfills, option cleanup, dropping columns or keys).
     *
     * Gates verify their result before bumping the stored version, so a failed
     * migration is retried on the next request (self-healing).
     *
     * @return void
     */
    protected function maybe_run_upgrade_routines() {
        $db_version = (string) get_option( 'ninjaibot_db_version', '0.0.0' );
        if ( version_compare( $db_version, NINJAIBOT_DB_VERSION, '>=' ) ) {
            return;
        }
        // Preserve generic provider options even when upgrading very old installs.
        if ( version_compare( $db_version, '1.1.0', '<' ) ) {
            update_option( 'ninjaibot_db_version', '1.1.0' );
            $db_version = '1.1.0';
        }
        // 1.2.1 — add human handoff columns + handoff_status index to the
        // conversations table. Gated by the stored schema version so the
        // SHOW TABLES / SHOW COLUMNS / SHOW INDEX probes do not run on every
        // page load. The version is only bumped after verifying the schema,
        // so a failed ALTER is retried on the next request (self-healing).
        if ( version_compare( $db_version, '1.2.1', '<' ) ) {
            global $wpdb;
            $conversations_table = $wpdb->prefix . 'ninjaibot_conversations';
            $table_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $conversations_table ) ) === $conversations_table;
            // If the table does not exist yet, the dbDelta sync below creates
            // the full schema (columns + index): nothing to ALTER here.
            if ( $table_exists ) {
                // Bypass the transient cache for this check: query the DB directly.
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $live_columns = $wpdb->get_col( "SHOW COLUMNS FROM {$conversations_table}", 0 );
                $live_columns = ( is_array( $live_columns ) ? $live_columns : array() );
                if ( !in_array( 'handoff_status', $live_columns, true ) ) {
                    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    $wpdb->query( "ALTER TABLE `{$conversations_table}` ADD COLUMN `handoff_status` VARCHAR(20) NULL DEFAULT NULL" );
                }
                if ( !in_array( 'handoff_requested_at', $live_columns, true ) ) {
                    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    $wpdb->query( "ALTER TABLE `{$conversations_table}` ADD COLUMN `handoff_requested_at` DATETIME NULL DEFAULT NULL" );
                }
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $live_indexes = $wpdb->get_col( "SHOW INDEX FROM {$conversations_table}", 2 );
                $live_indexes = ( is_array( $live_indexes ) ? $live_indexes : array() );
                if ( !in_array( 'handoff_status', $live_indexes, true ) ) {
                    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    $wpdb->query( "ALTER TABLE `{$conversations_table}` ADD INDEX `handoff_status` (`handoff_status`)" );
                }
                // Verify before bumping the version: if any ALTER failed, leave
                // the version unchanged so the migration retries on a later request.
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $final_columns = $wpdb->get_col( "SHOW COLUMNS FROM {$conversations_table}", 0 );
                $final_columns = ( is_array( $final_columns ) ? $final_columns : array() );
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $final_indexes = $wpdb->get_col( "SHOW INDEX FROM {$conversations_table}", 2 );
                $final_indexes = ( is_array( $final_indexes ) ? $final_indexes : array() );
                if ( !in_array( 'handoff_status', $final_columns, true ) || !in_array( 'handoff_requested_at', $final_columns, true ) || !in_array( 'handoff_status', $final_indexes, true ) ) {
                    return;
                }
            }
            update_option( 'ninjaibot_db_version', '1.2.1' );
            $db_version = '1.2.1';
        }
        // 1.2.2 — database maintenance. Historical key and asset imports are no longer supported.
        if ( version_compare( $db_version, '1.2.2', '<' ) ) {
            global $wpdb;
            // Same 1.2.2 pass: heavy options (training data can reach 100KB,
            // content blocks and the KB url map grow unbounded) must not be
            // autoloaded into memory on every request of the site.
            $no_autoload_options = array('custom_ai_chatbot_training_data', 'ninjaibot_content_blocks', 'ninjaibot_kb_url_map');
            $autoload_placeholders = implode( ',', array_fill( 0, count( $no_autoload_options ), '%s' ) );
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET autoload = 'no' WHERE option_name IN ({$autoload_placeholders})", $no_autoload_options ) );
            wp_cache_delete( 'alloptions', 'options' );
            // Same 1.2.2 pass: analytics_events is the most write-heavy table
            // and carried 7 single-column secondary indexes, 4 of which are
            // never used in any WHERE clause. The schema now defines two
            // composite keys (added by the dbDelta sync below); the old
            // single-column ones must be dropped explicitly because dbDelta
            // never removes indexes.
            $analytics_table = $wpdb->prefix . 'ninjaibot_analytics_events';
            if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $analytics_table ) ) === $analytics_table ) {
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $live_indexes = $wpdb->get_col( "SHOW INDEX FROM {$analytics_table}", 2 );
                $live_indexes = ( is_array( $live_indexes ) ? array_unique( $live_indexes ) : array() );
                foreach ( array(
                    'chatbot_id',
                    'event_name',
                    'session_id',
                    'variant',
                    'opener_slot',
                    'opener_hash',
                    'created_at'
                ) as $old_index ) {
                    if ( in_array( $old_index, $live_indexes, true ) ) {
                        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                        $wpdb->query( "ALTER TABLE `{$analytics_table}` DROP INDEX `{$old_index}`" );
                    }
                }
            }
            // Same 1.2.2 pass: network-activated subsites never ran the
            // activation routine, so the daily cleanup cron (and with it the
            // retention policy) was never scheduled there. The upgrade gate
            // runs once per site, which makes it the right self-healing spot.
            if ( !wp_next_scheduled( 'ninjaibot_cleanup_event' ) ) {
                wp_schedule_event( time(), 'daily', 'ninjaibot_cleanup_event' );
            }
            update_option( 'ninjaibot_db_version', '1.2.2' );
            $db_version = '1.2.2';
        }
        // Catch-all schema sync for any remaining version bump: dbDelta is
        // idempotent and applies CREATE TABLE differences (new columns/keys).
        $this->database_manager->create_tables();
        ninjaibot_create_table();
        ninjaibot_create_knowledge_tables();
        ninjaibot_create_analytics_table();
        ninjaibot_maybe_add_chatbot_storage_columns();
        // The schema just changed (or may have): drop all cached SHOW COLUMNS /
        // SHOW INDEX results so feature checks see the live schema.
        ninjaibot_flush_table_schema_cache();
        // One-time analytics privacy backfill (session_id/page_url normalization).
        // Installs that already ran it have a non-empty marker.
        if ( '' === (string) get_option( 'ninjaibot_analytics_privacy_migrated', '' ) ) {
            ninjaibot_migrate_analytics_privacy_data();
            update_option( 'ninjaibot_analytics_privacy_migrated', NINJAIBOT_DB_VERSION );
        }
        update_option( 'ninjaibot_db_version', NINJAIBOT_DB_VERSION );
    }

}
