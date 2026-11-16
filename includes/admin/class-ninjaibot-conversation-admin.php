<?php

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
/**
 * Admin pages for conversations and analytics (menu pages, CSV export,
 * retention setting).
 *
 * Extracted from NinjaiBot_Legacy_Admin. Hooks are registered in
 * NinjaiBot_Plugin::define_admin_hooks() through the Loader.
 */
class NinjaiBot_Conversation_Admin {
    /**
     * Shared admin chatbot context helper.
     *
     * @var NinjaiBot_Admin_Chatbot_Context
     */
    protected $chatbot_context;

    /**
     * Constructor.
     */
    public function __construct() {
        $this->chatbot_context = new NinjaiBot_Admin_Chatbot_Context();
    }

    /**
     * Return the shared chatbot manager from the plugin instance.
     *
     * @return NinjaiBot_Chatbot_Manager|null
     */
    protected function get_chatbot_manager() {
        $plugin = ( class_exists( 'NinjaiBot_Plugin' ) ? NinjaiBot_Plugin::get_instance() : null );
        if ( $plugin instanceof NinjaiBot_Plugin ) {
            return $plugin->get_chatbot_manager();
        }
        return null;
    }

    /**
     * Return all available chatbots for admin selection.
     *
     * Required by templates/admin/header.php (included by the conversation and
     * analytics page templates), which probes these helpers via method_exists.
     *
     * @return array<int, NinjaiBot_Chatbot_Model>
     */
    public function get_admin_chatbots() {
        $manager = $this->get_chatbot_manager();
        if ( !$manager instanceof NinjaiBot_Chatbot_Manager ) {
            return array();
        }
        return $manager->get_chatbots();
    }

    /**
     * Return the current admin chatbot ID.
     *
     * @return int
     */
    public function get_current_chatbot_id() {
        return $this->chatbot_context->get_current_chatbot_id();
    }

    /**
     * Return the current admin chatbot model.
     *
     * @return NinjaiBot_Chatbot_Model|null
     */
    public function get_current_chatbot() {
        return $this->chatbot_context->get_current_chatbot();
    }

    /**
     * Whether the given admin page should preserve chatbot context.
     *
     * @param string $page_slug Admin page slug.
     * @return bool
     */
    public function is_chatbot_scoped_page( $page_slug ) {
        return $this->chatbot_context->is_chatbot_scoped_page( $page_slug );
    }

    /**
     * Build an admin URL and preserve chatbot context when needed.
     *
     * @param string $page_slug Admin page slug.
     * @param array  $args      Extra query args.
     * @return string
     */
    public function get_admin_page_url( $page_slug, $args = array() ) {
        return $this->chatbot_context->get_admin_page_url( $page_slug, $args );
    }

    /**
     * Register the Conversation and Analytics submenu pages.
     *
     * Runs on admin_menu at priority 11 so the parent "ninjaibot" menu
     * (registered by the legacy admin at priority 10) already exists and the
     * submenu order is preserved.
     *
     * @return void
     */
    public function register_menu_pages() {
        // Pending-handoff bubble, same pattern as the WP comments-awaiting badge.
        $menu_label = __( 'Conversations', 'botshido' );
        $pending_count = ( function_exists( 'ninjaibot_count_pending_handoffs' ) ? ninjaibot_count_pending_handoffs() : 0 );
        if ( $pending_count > 0 ) {
            $menu_label .= sprintf( ' <span class="awaiting-mod count-%1$d"><span class="pending-count" aria-hidden="true">%1$d</span><span class="screen-reader-text">%2$s</span></span>', $pending_count, esc_html( sprintf( 
                /* translators: %d: number of pending handoff requests */
                _n(
                    '%d pending handoff request',
                    '%d pending handoff requests',
                    $pending_count,
                    'botshido'
                ),
                $pending_count
             ) ) );
        }
        add_submenu_page(
            'botshido',
            __( 'Conversations', 'botshido' ),
            $menu_label,
            'manage_options',
            'botshido-conversation',
            array($this, 'conversation_page')
        );
        add_submenu_page(
            'botshido',
            __( 'Analytics', 'botshido' ),
            __( 'Analytics', 'botshido' ),
            'manage_options',
            'botshido-analytics',
            array($this, 'analytics_page')
        );
    }

    public function conversation_page() {
        $conversation_view_data = $this->get_conversation_page_view_data();
        include NINJAIBOT_PLUGIN_DIR . 'templates/admin/conversation-page.php';
    }

    /**
     * Build conversation page data and handle requested actions.
     *
     * @return array<string, mixed>
     */
    protected function get_conversation_page_view_data() {
        global $wpdb;
        if ( !current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'botshido' ) );
        }
        $table_name = $wpdb->prefix . 'ninjaibot_conversations';
        $chatbot_table = $wpdb->prefix . 'ninjaibot_chatbots';
        $table_has_chatbot_id = function_exists( 'ninjaibot_table_has_column' ) && ninjaibot_table_has_column( $table_name, 'chatbot_id' );
        $conversation_form_action = admin_url( 'admin.php' );
        $chatbot_filter = ( isset( $_GET['chatbot_id'] ) ? absint( wp_unslash( $_GET['chatbot_id'] ) ) : 0 );
        $current_page = ( isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1 );
        $per_page = 20;
        $offset = ($current_page - 1) * $per_page;
        $notice = $this->handle_conversation_page_actions( $table_name, $table_has_chatbot_id, $chatbot_filter );
        $chatbots = $wpdb->get_results( "SELECT id, name FROM {$chatbot_table} ORDER BY id ASC", ARRAY_A );
        if ( !is_array( $chatbots ) ) {
            $chatbots = array();
        }
        $list_base_args = array(
            'page' => 'botshido-conversation',
        );
        if ( $chatbot_filter > 0 ) {
            $list_base_args['chatbot_id'] = $chatbot_filter;
        }
        $conversation_page_url = $this->chatbot_context->get_admin_page_url( 'botshido-conversation', array(
            'chatbot_id' => $chatbot_filter,
        ) );
        $where_clauses = array();
        $where_params = array();
        if ( $table_has_chatbot_id && $chatbot_filter > 0 ) {
            $where_clauses[] = 'chatbot_id = %d';
            $where_params[] = $chatbot_filter;
        }
        // Free-text search in transcripts (and linked contact email), e.g. to
        // review conversations a privacy request flagged as mentioning an address.
        // Deliberately NOT part of $list_base_args: "Delete All" builds on those
        // args and only honours the chatbot filter.
        $search = ( isset( $_GET['conversation_search'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['conversation_search'] ) ) ) : '' );
        $search = ( function_exists( 'mb_substr' ) ? mb_substr( $search, 0, 200 ) : substr( $search, 0, 200 ) );
        if ( '' !== $search ) {
            $search_like = '%' . $wpdb->esc_like( $search ) . '%';
            $search_clauses = array('conversation LIKE %s');
            $search_params = array($search_like);
            // Older transcripts store accents, slashes and quotes JSON-escaped
            // (e.g. "è" as è): also match that form, or "perché" would find nothing.
            $search_json = wp_json_encode( $search );
            $search_json = ( is_string( $search_json ) ? substr( $search_json, 1, -1 ) : '' );
            if ( '' !== $search_json && $search_json !== $search ) {
                $search_clauses[] = 'conversation LIKE %s';
                $search_params[] = '%' . $wpdb->esc_like( $search_json ) . '%';
            }
            if ( function_exists( 'ninjaibot_table_has_column' ) && ninjaibot_table_has_column( $table_name, 'contact_email' ) ) {
                $search_clauses[] = 'contact_email LIKE %s';
                $search_params[] = $search_like;
            }
            $where_clauses[] = '( ' . implode( ' OR ', $search_clauses ) . ' )';
            $where_params = array_merge( $where_params, $search_params );
        }
        $where_sql = '';
        if ( !empty( $where_clauses ) ) {
            $where_sql = 'WHERE ' . implode( ' AND ', $where_clauses );
        }
        $total_sql = "SELECT COUNT(*) FROM {$table_name} {$where_sql}";
        if ( !empty( $where_params ) ) {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.UnescapedDBParameter -- Internal table names and fixed clauses only; every value is bound with $wpdb->prepare().
            $total_sql = $wpdb->prepare( $total_sql, $where_params );
        }
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.UnescapedDBParameter -- Internal table names and fixed clauses only; every value is bound with $wpdb->prepare().
        $total_items = (int) $wpdb->get_var( $total_sql );
        $total_pages = (int) ceil( $total_items / $per_page );
        $list_sql = "SELECT * FROM {$table_name} {$where_sql} ORDER BY last_interaction DESC LIMIT %d OFFSET %d";
        $list_params = $where_params;
        $list_params[] = $per_page;
        $list_params[] = $offset;
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.UnescapedDBParameter -- Internal table names and fixed clauses only; every value is bound with $wpdb->prepare().
        $conversations = $wpdb->get_results( $wpdb->prepare( $list_sql, $list_params ) );
        $conversation_details = $this->get_conversation_detail_data( $table_name, $table_has_chatbot_id, $chatbot_filter );
        $pending_handoffs = ( function_exists( 'ninjaibot_get_pending_handoffs' ) ? ninjaibot_get_pending_handoffs( $chatbot_filter ) : array() );
        return array(
            'notice'                   => $notice,
            'table_has_chatbot_id'     => $table_has_chatbot_id,
            'conversation_form_action' => $conversation_form_action,
            'chatbot_filter'           => $chatbot_filter,
            'search'                   => $search,
            'conversation_page_url'    => $conversation_page_url,
            'chatbots'                 => $chatbots,
            'list_base_args'           => $list_base_args,
            'conversations'            => ( is_array( $conversations ) ? $conversations : array() ),
            'current_page'             => $current_page,
            'total_pages'              => $total_pages,
            'conversation_details'     => $conversation_details,
            'pending_handoffs'         => ( is_array( $pending_handoffs ) ? $pending_handoffs : array() ),
        );
    }

    /**
     * Handle conversation list deletion actions.
     *
     * @param string $table_name          Conversation table.
     * @param bool   $table_has_chatbot_id Whether chatbot IDs are available.
     * @param int    $chatbot_filter      Current chatbot filter.
     * @return array<string, string>|null
     */
    protected function handle_conversation_page_actions( $table_name, $table_has_chatbot_id, $chatbot_filter ) {
        global $wpdb;
        if ( !current_user_can( 'manage_options' ) ) {
            return null;
        }
        if ( isset( $_GET['delete_conversation'] ) ) {
            $session_id = sanitize_text_field( wp_unslash( $_GET['delete_conversation'] ) );
            $nonce = ( isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '' );
            if ( !wp_verify_nonce( $nonce, 'delete_conversation_' . $session_id ) ) {
                return array(
                    'type'    => 'error',
                    'message' => __( 'Nonce verification failed. Please try again.', 'botshido' ),
                );
            }
            $delete_where = array(
                'session_id' => $session_id,
            );
            $delete_format = array('%s');
            if ( $table_has_chatbot_id && $chatbot_filter > 0 ) {
                $delete_where['chatbot_id'] = $chatbot_filter;
                $delete_format[] = '%d';
            }
            $deleted = $wpdb->delete( $table_name, $delete_where, $delete_format );
            // The action stays in the URL: a page reload finds nothing to delete.
            if ( 0 === $deleted ) {
                return array(
                    'type'    => 'info',
                    'message' => __( 'This conversation no longer exists.', 'botshido' ),
                );
            }
            return array(
                'type'    => ( false === $deleted ? 'error' : 'success' ),
                'message' => ( false === $deleted ? __( 'Database error while deleting the conversation.', 'botshido' ) : __( 'Conversation deleted.', 'botshido' ) ),
            );
        }
        if ( isset( $_GET['delete_all_conversations'] ) ) {
            $nonce = ( isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '' );
            if ( !wp_verify_nonce( $nonce, 'delete_all_conversations' ) ) {
                return array(
                    'type'    => 'error',
                    'message' => __( 'Nonce verification failed. Please try again.', 'botshido' ),
                );
            }
            if ( $table_has_chatbot_id && $chatbot_filter > 0 ) {
                $deleted = $wpdb->delete( $table_name, array(
                    'chatbot_id' => $chatbot_filter,
                ), array('%d') );
            } elseif ( function_exists( 'ninjaibot_is_allowed_table' ) && ninjaibot_is_allowed_table( $table_name ) ) {
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $deleted = $wpdb->query( "DELETE FROM `{$table_name}`" );
            } else {
                $deleted = false;
            }
            return array(
                'type'    => ( false === $deleted ? 'error' : 'success' ),
                'message' => ( false === $deleted ? __( 'Database error while deleting conversations.', 'botshido' ) : __( 'Conversations deleted.', 'botshido' ) ),
            );
        }
        return null;
    }

    /**
     * Load a single conversation detail view.
     *
     * @param string $table_name           Conversation table.
     * @param bool   $table_has_chatbot_id Whether chatbot IDs are available.
     * @param int    $chatbot_filter       Current chatbot filter.
     * @return array<string, mixed>|null
     */
    protected function get_conversation_detail_data( $table_name, $table_has_chatbot_id, $chatbot_filter ) {
        global $wpdb;
        if ( !isset( $_GET['view_conversation'] ) ) {
            return null;
        }
        $session_id = sanitize_text_field( wp_unslash( $_GET['view_conversation'] ) );
        $detail_sql = "SELECT * FROM {$table_name} WHERE session_id = %s";
        $detail_params = array($session_id);
        if ( $table_has_chatbot_id && $chatbot_filter > 0 ) {
            $detail_sql .= ' AND chatbot_id = %d';
            $detail_params[] = $chatbot_filter;
        }
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.UnescapedDBParameter -- Internal table names and fixed clauses only; every value is bound with $wpdb->prepare().
        $conversation = $wpdb->get_row( $wpdb->prepare( $detail_sql, $detail_params ) );
        if ( !$conversation ) {
            return array(
                'error' => __( 'Conversation not found.', 'botshido' ),
            );
        }
        $conversation_data = ( function_exists( 'ninjaibot_decode_conversation_string' ) ? ninjaibot_decode_conversation_string( $conversation->conversation ) : array() );
        $messages = array();
        foreach ( $conversation_data as $message ) {
            if ( !is_array( $message ) ) {
                continue;
            }
            $raw_role = ( isset( $message['role'] ) ? sanitize_key( (string) $message['role'] ) : 'user' );
            $role = ( in_array( $raw_role, array('assistant', 'user', 'operator'), true ) ? $raw_role : 'user' );
            if ( 'operator' === $role ) {
                $label = ( !empty( $message['operator_name'] ) ? (string) $message['operator_name'] : __( 'Operator', 'botshido' ) );
            } elseif ( 'assistant' === $role ) {
                $label = get_option( 'custom_ai_chatbot_bot_name', __( 'Bot', 'botshido' ) );
            } else {
                $label = get_option( 'custom_ai_chatbot_user_name', __( 'You', 'botshido' ) );
            }
            $messages[] = array(
                'role'    => $role,
                'label'   => $label,
                'content' => ( isset( $message['content'] ) ? (string) $message['content'] : '' ),
            );
        }
        return array(
            'session_id'           => $conversation->session_id,
            'last_interaction'     => $conversation->last_interaction,
            'chatbot_id'           => ( isset( $conversation->chatbot_id ) ? (int) $conversation->chatbot_id : 0 ),
            'messages'             => $messages,
            'handoff_status'       => ( isset( $conversation->handoff_status ) ? (string) $conversation->handoff_status : '' ),
            'handoff_requested_at' => ( isset( $conversation->handoff_requested_at ) ? (string) $conversation->handoff_requested_at : '' ),
        );
    }

    public function analytics_page() {
        $analytics_view_data = wp_parse_args( $this->get_analytics_page_view_data(), $this->get_default_analytics_page_view_data() );
        include NINJAIBOT_PLUGIN_DIR . 'templates/admin/analytics-page.php';
    }

    /**
     * Build analytics page data.
     *
     * @return array<string, mixed>
     */
    protected function get_analytics_page_view_data() {
        global $wpdb;
        $analytics_form_action = admin_url( 'admin.php' );
        $table = $wpdb->prefix . 'ninjaibot_analytics_events';
        $table_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table;
        $chatbot_table = $wpdb->prefix . 'ninjaibot_chatbots';
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name built from $wpdb->prefix; SHOW COLUMNS cannot be prepared.
        $analytics_columns = ( $table_exists ? $wpdb->get_col( "SHOW COLUMNS FROM {$table}", 0 ) : array() );
        $analytics_columns = ( is_array( $analytics_columns ) ? $analytics_columns : array() );
        $table_has_chatbot_id = in_array( 'chatbot_id', $analytics_columns, true );
        $chatbots = $wpdb->get_results( "SELECT id, name FROM {$chatbot_table} ORDER BY id ASC", ARRAY_A );
        if ( !is_array( $chatbots ) ) {
            $chatbots = array();
        }
        $event_options = array(
            'all'                => __( 'All events', 'botshido' ),
            'teaser_impression'  => __( 'Teaser impression', 'botshido' ),
            'teaser_click'       => __( 'Teaser click', 'botshido' ),
            'chat_open'          => __( 'Chat open', 'botshido' ),
            'first_user_message' => __( 'First user message', 'botshido' ),
            'lead_submit'        => __( 'Lead submit', 'botshido' ),
        );
        $date_from = ( isset( $_GET['date_from'] ) ? sanitize_text_field( wp_unslash( $_GET['date_from'] ) ) : '' );
        $date_to = ( isset( $_GET['date_to'] ) ? sanitize_text_field( wp_unslash( $_GET['date_to'] ) ) : '' );
        // First load without any explicit date filter: default to the last 30
        // days so the aggregate queries never scan the whole events table.
        // Submitting the filter form with cleared fields still shows all time.
        if ( !isset( $_GET['date_from'] ) && !isset( $_GET['date_to'] ) ) {
            $date_from = gmdate( 'Y-m-d', current_time( 'timestamp' ) - 30 * DAY_IN_SECONDS );
        }
        $event_filter = ( isset( $_GET['event_filter'] ) ? sanitize_key( wp_unslash( $_GET['event_filter'] ) ) : 'all' );
        $page_contains = ( isset( $_GET['page_contains'] ) ? sanitize_text_field( wp_unslash( $_GET['page_contains'] ) ) : '' );
        $chatbot_filter = ( isset( $_GET['chatbot_id'] ) ? absint( wp_unslash( $_GET['chatbot_id'] ) ) : 0 );
        $analytics_page_url = $this->chatbot_context->get_admin_page_url( 'botshido-analytics', array(
            'chatbot_id' => $chatbot_filter,
        ) );
        $recent_page = ( isset( $_GET['recent_page'] ) ? max( 1, absint( wp_unslash( $_GET['recent_page'] ) ) ) : 1 );
        $recent_per_page = ( isset( $_GET['recent_per_page'] ) ? absint( wp_unslash( $_GET['recent_per_page'] ) ) : 25 );
        $allowed_recent_per_page = array(10, 25, 50);
        if ( !in_array( $recent_per_page, $allowed_recent_per_page, true ) ) {
            $recent_per_page = 25;
        }
        if ( !isset( $event_options[$event_filter] ) ) {
            $event_filter = 'all';
        }
        $where_clauses = array();
        $where_params = array();
        if ( $table_has_chatbot_id && $chatbot_filter > 0 ) {
            $where_clauses[] = 'chatbot_id = %d';
            $where_params[] = $chatbot_filter;
        }
        if ( preg_match( '/^\\d{4}-\\d{2}-\\d{2}$/', $date_from ) ) {
            $where_clauses[] = 'created_at >= %s';
            $where_params[] = $date_from . ' 00:00:00';
        } else {
            $date_from = '';
        }
        if ( preg_match( '/^\\d{4}-\\d{2}-\\d{2}$/', $date_to ) ) {
            $where_clauses[] = 'created_at <= %s';
            $where_params[] = $date_to . ' 23:59:59';
        } else {
            $date_to = '';
        }
        if ( 'all' !== $event_filter ) {
            $where_clauses[] = 'event_name = %s';
            $where_params[] = $event_filter;
        }
        if ( '' !== trim( $page_contains ) ) {
            $where_clauses[] = 'page_url LIKE %s';
            $where_params[] = '%' . $wpdb->esc_like( $page_contains ) . '%';
        }
        $where_sql = '';
        if ( !empty( $where_clauses ) ) {
            $where_sql = 'WHERE ' . implode( ' AND ', $where_clauses );
        }
        $totals = array(
            'teaser_impression'  => 0,
            'teaser_click'       => 0,
            'chat_open'          => 0,
            'first_user_message' => 0,
            'lead_submit'        => 0,
        );
        $by_variant = array();
        $by_page = array();
        $recent_events = array();
        $recent_total = 0;
        if ( $table_exists ) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name built from $wpdb->prefix; SHOW COLUMNS cannot be prepared.
            $analytics_columns = $wpdb->get_col( "SHOW COLUMNS FROM {$table}", 0 );
            $analytics_columns = ( is_array( $analytics_columns ) ? $analytics_columns : array() );
            $has_opener_slot = in_array( 'opener_slot', $analytics_columns, true );
            $has_opener_text = in_array( 'opener_text', $analytics_columns, true );
            $variant_slot_sql = ( $has_opener_slot ? "MAX(CASE WHEN opener_slot IS NULL THEN 0 ELSE opener_slot END) AS opener_slot" : "0 AS opener_slot" );
            $variant_text_sql = ( $has_opener_text ? "MAX(CASE WHEN opener_text = '' OR opener_text IS NULL THEN '' ELSE opener_text END) AS opener_text" : "'' AS opener_text" );
            $recent_slot_sql = ( $has_opener_slot ? 'opener_slot' : '0 AS opener_slot' );
            $recent_text_sql = ( $has_opener_text ? 'opener_text' : "'' AS opener_text" );
            $totals_sql = "SELECT event_name, COUNT(*) AS cnt FROM {$table} {$where_sql} GROUP BY event_name";
            if ( !empty( $where_params ) ) {
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.UnescapedDBParameter -- Internal table names and fixed clauses only; every value is bound with $wpdb->prepare().
                $totals_sql = $wpdb->prepare( $totals_sql, $where_params );
            }
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.UnescapedDBParameter -- Internal table names and fixed clauses only; every value is bound with $wpdb->prepare().
            $rows = $wpdb->get_results( $totals_sql, ARRAY_A );
            foreach ( $rows as $row ) {
                $name = ( isset( $row['event_name'] ) ? (string) $row['event_name'] : '' );
                $cnt = ( isset( $row['cnt'] ) ? (int) $row['cnt'] : 0 );
                if ( isset( $totals[$name] ) ) {
                    $totals[$name] = $cnt;
                }
            }
            // Counted per visitor session, then per variant. The variant id embeds a
            // hash of the opener text (msg_<slot>_h<hash>), so each text keeps its
            // own numbers even when a slot is edited.
            // Clicks and opens only count sessions that actually SAW the teaser:
            // a visitor can open the chat from the FAB without ever seeing it, and
            // counting those produced open rates above 100%. Starts and leads count
            // every session of the variant, since the opener is also the first
            // message shown inside the chat.
            $has_opener_hash = in_array( 'opener_hash', $analytics_columns, true );
            $session_hash_sql = ( $has_opener_hash ? "MAX(opener_hash) AS opener_hash" : "'' AS opener_hash" );
            $session_where = ( '' === $where_sql ? "WHERE session_id <> ''" : $where_sql . " AND session_id <> ''" );
            $variant_sql = "SELECT\n          variant_id,\n          MAX(opener_slot) AS opener_slot,\n          MAX(opener_hash) AS opener_hash,\n          MAX(opener_text) AS opener_text,\n          SUM(saw_teaser) AS impressions,\n          SUM(CASE WHEN saw_teaser = 1 AND clicked = 1 THEN 1 ELSE 0 END) AS clicks,\n          SUM(CASE WHEN saw_teaser = 1 AND opened = 1 THEN 1 ELSE 0 END) AS opens,\n          SUM(started) AS starters,\n          SUM(submitted_lead) AS leads\n        FROM (\n          SELECT\n            CASE WHEN variant = '' THEN 'unknown' ELSE variant END AS variant_id,\n            session_id,\n            {$variant_slot_sql},\n            {$session_hash_sql},\n            {$variant_text_sql},\n            MAX(CASE WHEN event_name = 'teaser_impression' THEN 1 ELSE 0 END) AS saw_teaser,\n            MAX(CASE WHEN event_name = 'teaser_click' THEN 1 ELSE 0 END) AS clicked,\n            MAX(CASE WHEN event_name = 'chat_open' THEN 1 ELSE 0 END) AS opened,\n            MAX(CASE WHEN event_name = 'first_user_message' THEN 1 ELSE 0 END) AS started,\n            MAX(CASE WHEN event_name = 'lead_submit' THEN 1 ELSE 0 END) AS submitted_lead\n          FROM {$table}\n          {$session_where}\n          GROUP BY variant_id, session_id\n        ) AS ninjaibot_variant_sessions\n        GROUP BY variant_id\n        ORDER BY impressions DESC, variant_id ASC";
            if ( !empty( $where_params ) ) {
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.UnescapedDBParameter -- Internal table names and fixed clauses only; every value is bound with $wpdb->prepare().
                $variant_sql = $wpdb->prepare( $variant_sql, $where_params );
            }
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.UnescapedDBParameter -- Internal table names and fixed clauses only; every value is bound with $wpdb->prepare().
            $by_variant = $wpdb->get_results( $variant_sql, ARRAY_A );
            $page_sql = "SELECT\n          CASE WHEN page_url = '' OR page_url IS NULL THEN '(unknown)' ELSE page_url END AS page_label,\n          COUNT(*) AS events_count,\n          SUM(CASE WHEN event_name = 'chat_open' THEN 1 ELSE 0 END) AS opens,\n          SUM(CASE WHEN event_name = 'lead_submit' THEN 1 ELSE 0 END) AS leads\n        FROM {$table}\n        {$where_sql}\n        GROUP BY page_label\n        ORDER BY events_count DESC\n        LIMIT 15";
            if ( !empty( $where_params ) ) {
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.UnescapedDBParameter -- Internal table names and fixed clauses only; every value is bound with $wpdb->prepare().
                $page_sql = $wpdb->prepare( $page_sql, $where_params );
            }
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.UnescapedDBParameter -- Internal table names and fixed clauses only; every value is bound with $wpdb->prepare().
            $by_page = $wpdb->get_results( $page_sql, ARRAY_A );
            $recent_count_sql = "SELECT COUNT(*) FROM {$table} {$where_sql}";
            if ( !empty( $where_params ) ) {
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.UnescapedDBParameter -- Internal table names and fixed clauses only; every value is bound with $wpdb->prepare().
                $recent_count_sql = $wpdb->prepare( $recent_count_sql, $where_params );
            }
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.UnescapedDBParameter -- Internal table names and fixed clauses only; every value is bound with $wpdb->prepare().
            $recent_total = (int) $wpdb->get_var( $recent_count_sql );
            $recent_offset = ($recent_page - 1) * $recent_per_page;
            $recent_sql = "SELECT created_at, event_name, variant, {$recent_slot_sql}, {$recent_text_sql}, page_url, session_id\n        FROM {$table}\n        {$where_sql}\n        ORDER BY created_at DESC\n        LIMIT %d OFFSET %d";
            $recent_query_params = $where_params;
            $recent_query_params[] = $recent_per_page;
            $recent_query_params[] = $recent_offset;
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.UnescapedDBParameter -- Internal table names and fixed clauses only; every value is bound with $wpdb->prepare().
            $recent_sql = $wpdb->prepare( $recent_sql, $recent_query_params );
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.UnescapedDBParameter -- Internal table names and fixed clauses only; every value is bound with $wpdb->prepare().
            $recent_events = $wpdb->get_results( $recent_sql, ARRAY_A );
        }
        // Rates are computed on visitor sessions, like the opener table: raw event
        // counts gave open rates above 100% (one visitor opening the chat several
        // times, or opening it from the FAB without ever seeing the teaser).
        $funnel = array(
            'saw'         => 0,
            'saw_clicked' => 0,
            'saw_opened'  => 0,
            'opened'      => 0,
            'started'     => 0,
            'leads'       => 0,
        );
        if ( $table_exists ) {
            $funnel_where = ( '' === $where_sql ? "WHERE session_id <> ''" : $where_sql . " AND session_id <> ''" );
            $funnel_sql = "SELECT\n          SUM(saw) AS saw,\n          SUM(CASE WHEN saw = 1 AND clicked = 1 THEN 1 ELSE 0 END) AS saw_clicked,\n          SUM(CASE WHEN saw = 1 AND opened = 1 THEN 1 ELSE 0 END) AS saw_opened,\n          SUM(opened) AS opened,\n          SUM(CASE WHEN opened = 1 AND started = 1 THEN 1 ELSE 0 END) AS started,\n          SUM(CASE WHEN opened = 1 AND has_lead = 1 THEN 1 ELSE 0 END) AS leads\n        FROM (\n          SELECT\n            session_id,\n            MAX(CASE WHEN event_name = 'teaser_impression' THEN 1 ELSE 0 END) AS saw,\n            MAX(CASE WHEN event_name = 'teaser_click' THEN 1 ELSE 0 END) AS clicked,\n            MAX(CASE WHEN event_name = 'chat_open' THEN 1 ELSE 0 END) AS opened,\n            MAX(CASE WHEN event_name = 'first_user_message' THEN 1 ELSE 0 END) AS started,\n            MAX(CASE WHEN event_name = 'lead_submit' THEN 1 ELSE 0 END) AS has_lead\n          FROM {$table}\n          {$funnel_where}\n          GROUP BY session_id\n        ) AS ninjaibot_funnel_sessions";
            if ( !empty( $where_params ) ) {
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.UnescapedDBParameter -- Internal table names and fixed clauses only; every value is bound with $wpdb->prepare().
                $funnel_sql = $wpdb->prepare( $funnel_sql, $where_params );
            }
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.UnescapedDBParameter -- Internal table names and fixed clauses only; every value is bound with $wpdb->prepare().
            $funnel_row = $wpdb->get_row( $funnel_sql, ARRAY_A );
            if ( is_array( $funnel_row ) ) {
                foreach ( array_keys( $funnel ) as $key ) {
                    $funnel[$key] = ( isset( $funnel_row[$key] ) ? (int) $funnel_row[$key] : 0 );
                }
            }
        }
        $open_rate = ( $funnel['saw'] > 0 ? $funnel['saw_opened'] / $funnel['saw'] * 100 : 0 );
        $click_rate = ( $funnel['saw'] > 0 ? $funnel['saw_clicked'] / $funnel['saw'] * 100 : 0 );
        $start_rate = ( $funnel['opened'] > 0 ? $funnel['started'] / $funnel['opened'] * 100 : 0 );
        $lead_rate = ( $funnel['opened'] > 0 ? $funnel['leads'] / $funnel['opened'] * 100 : 0 );
        $by_variant = ( is_array( $by_variant ) ? $by_variant : array() );
        $opening_text_map = $this->get_configured_opening_texts( $chatbot_filter );
        $active_opening_metrics = array(
            1 => array(
                'impressions' => 0,
                'clicks'      => 0,
                'opens'       => 0,
                'starters'    => 0,
                'leads'       => 0,
            ),
            2 => array(
                'impressions' => 0,
                'clicks'      => 0,
                'opens'       => 0,
                'starters'    => 0,
                'leads'       => 0,
            ),
            3 => array(
                'impressions' => 0,
                'clicks'      => 0,
                'opens'       => 0,
                'starters'    => 0,
                'leads'       => 0,
            ),
        );
        // Attribute each variant to a slot by the TEXT it showed, never by its
        // slot number alone: editing a slot must start from zero instead of
        // inheriting the previous message's numbers (which stay visible as
        // "Previous" rows). The event slot is also the position among the
        // non-empty openers, so it may not even match the configured slot.
        foreach ( $by_variant as $index => $variant_row ) {
            $matched_slot = $this->match_variant_to_opening_slot( $variant_row, $opening_text_map );
            $by_variant[$index]['current_slot'] = $matched_slot;
            if ( $matched_slot <= 0 ) {
                continue;
            }
            $active_opening_metrics[$matched_slot]['impressions'] += ( isset( $variant_row['impressions'] ) ? (int) $variant_row['impressions'] : 0 );
            $active_opening_metrics[$matched_slot]['clicks'] += ( isset( $variant_row['clicks'] ) ? (int) $variant_row['clicks'] : 0 );
            $active_opening_metrics[$matched_slot]['opens'] += ( isset( $variant_row['opens'] ) ? (int) $variant_row['opens'] : 0 );
            $active_opening_metrics[$matched_slot]['starters'] += ( isset( $variant_row['starters'] ) ? (int) $variant_row['starters'] : 0 );
            $active_opening_metrics[$matched_slot]['leads'] += ( isset( $variant_row['leads'] ) ? (int) $variant_row['leads'] : 0 );
        }
        // The winner is chosen among the messages currently in use only.
        $winner_min_impressions = 20;
        $winner_variant_id = '';
        $winner_rate = -1;
        foreach ( $by_variant as $winner_row ) {
            if ( empty( $winner_row['current_slot'] ) ) {
                continue;
            }
            $winner_impressions = ( isset( $winner_row['impressions'] ) ? (int) $winner_row['impressions'] : 0 );
            $winner_opens = ( isset( $winner_row['opens'] ) ? (int) $winner_row['opens'] : 0 );
            if ( $winner_impressions < $winner_min_impressions ) {
                continue;
            }
            $current_rate = $winner_opens / $winner_impressions * 100;
            if ( $current_rate > $winner_rate ) {
                $winner_rate = $current_rate;
                $winner_variant_id = ( isset( $winner_row['variant_id'] ) ? (string) $winner_row['variant_id'] : '' );
            }
        }
        $retention_days = absint( get_option( 'custom_ai_chatbot_analytics_retention_days', 180 ) );
        if ( $retention_days < 7 ) {
            $retention_days = 7;
        }
        if ( $retention_days > 3650 ) {
            $retention_days = 3650;
        }
        $retention_saved = isset( $_GET['retention_saved'] ) && '1' === sanitize_key( wp_unslash( $_GET['retention_saved'] ) );
        $gdpr_consent_gating_enabled = (bool) get_option( 'custom_ai_chatbot_gdpr_enabled', 0 );
        $recent_total_pages = max( 1, (int) ceil( $recent_total / $recent_per_page ) );
        if ( $recent_page > $recent_total_pages ) {
            $recent_page = $recent_total_pages;
        }
        return compact(
            'analytics_form_action',
            'table_exists',
            'chatbots',
            'event_options',
            'date_from',
            'date_to',
            'event_filter',
            'page_contains',
            'chatbot_filter',
            'analytics_page_url',
            'recent_page',
            'recent_per_page',
            'allowed_recent_per_page',
            'table_has_chatbot_id',
            'totals',
            'by_variant',
            'by_page',
            'recent_events',
            'recent_total',
            'open_rate',
            'click_rate',
            'start_rate',
            'lead_rate',
            'winner_min_impressions',
            'winner_variant_id',
            'winner_rate',
            'opening_text_map',
            'active_opening_metrics',
            'retention_days',
            'retention_saved',
            'gdpr_consent_gating_enabled',
            'recent_total_pages'
        );
    }

    /**
     * Return safe default analytics page data.
     *
     * @return array<string, mixed>
     */
    protected function get_default_analytics_page_view_data() {
        return array(
            'analytics_form_action'       => admin_url( 'admin.php' ),
            'table_exists'                => false,
            'chatbots'                    => array(),
            'event_options'               => array(
                'all'                => __( 'All events', 'botshido' ),
                'teaser_impression'  => __( 'Teaser impression', 'botshido' ),
                'teaser_click'       => __( 'Teaser click', 'botshido' ),
                'chat_open'          => __( 'Chat open', 'botshido' ),
                'first_user_message' => __( 'First user message', 'botshido' ),
                'lead_submit'        => __( 'Lead submit', 'botshido' ),
            ),
            'date_from'                   => '',
            'date_to'                     => '',
            'event_filter'                => 'all',
            'page_contains'               => '',
            'chatbot_filter'              => 0,
            'analytics_page_url'          => $this->chatbot_context->get_admin_page_url( 'botshido-analytics' ),
            'recent_page'                 => 1,
            'recent_per_page'             => 25,
            'allowed_recent_per_page'     => array(10, 25, 50),
            'table_has_chatbot_id'        => false,
            'totals'                      => array(
                'teaser_impression'  => 0,
                'teaser_click'       => 0,
                'chat_open'          => 0,
                'first_user_message' => 0,
                'lead_submit'        => 0,
            ),
            'by_variant'                  => array(),
            'by_page'                     => array(),
            'recent_events'               => array(),
            'recent_total'                => 0,
            'open_rate'                   => 0,
            'click_rate'                  => 0,
            'start_rate'                  => 0,
            'lead_rate'                   => 0,
            'winner_min_impressions'      => 20,
            'winner_variant_id'           => '',
            'winner_rate'                 => -1,
            'opening_text_map'            => array(
                1 => '',
                2 => '',
                3 => '',
            ),
            'active_opening_metrics'      => array(
                1 => array(
                    'impressions' => 0,
                    'clicks'      => 0,
                    'opens'       => 0,
                    'starters'    => 0,
                    'leads'       => 0,
                ),
                2 => array(
                    'impressions' => 0,
                    'clicks'      => 0,
                    'opens'       => 0,
                    'starters'    => 0,
                    'leads'       => 0,
                ),
                3 => array(
                    'impressions' => 0,
                    'clicks'      => 0,
                    'opens'       => 0,
                    'starters'    => 0,
                    'leads'       => 0,
                ),
            ),
            'retention_days'              => 180,
            'retention_saved'             => false,
            'gdpr_consent_gating_enabled' => false,
            'recent_total_pages'          => 1,
        );
    }

    /**
     * Resolve a displayable opener text for analytics rows.
     *
     * @param string $text    Stored opener text.
     * @param int    $slot    Stored opener slot.
     * @param string $variant Variant identifier.
     * @param array  $map     Current slot-to-text mapping.
     * @return string
     */
    /**
     * Opening messages currently configured, keyed by slot (1-3, gaps kept).
     *
     * Same precedence as ninjaibot_resolve_opening_messages() (the widget's
     * source): configuration opening_messages, then the UI slots, then the
     * legacy options. With no chatbot filter, the legacy options are used.
     *
     * @param int $chatbot_id Chatbot filter (0 = all).
     * @return array<int, string>
     */
    protected function get_configured_opening_texts( $chatbot_id ) {
        $texts = array(
            1 => '',
            2 => '',
            3 => '',
        );
        $chatbot = null;
        if ( $chatbot_id > 0 && class_exists( 'NinjaiBot_Plugin' ) && method_exists( 'NinjaiBot_Plugin', 'get_instance' ) ) {
            $plugin = NinjaiBot_Plugin::get_instance();
            $manager = ( $plugin && method_exists( $plugin, 'get_chatbot_manager' ) ? $plugin->get_chatbot_manager() : null );
            $chatbot = ( $manager ? $manager->get_chatbot( $chatbot_id ) : null );
        }
        if ( $chatbot instanceof NinjaiBot_Chatbot_Model ) {
            $configuration = (array) $chatbot->get_configuration();
            $ui_settings = (array) $chatbot->get_ui_settings();
            $messages = ( isset( $configuration['opening_messages'] ) && is_array( $configuration['opening_messages'] ) ? array_values( $configuration['opening_messages'] ) : array() );
            $has_ui_slots = array_key_exists( 'opening_message_1', $ui_settings ) || array_key_exists( 'opening_message_2', $ui_settings ) || array_key_exists( 'opening_message_3', $ui_settings );
            if ( empty( $messages ) && $has_ui_slots ) {
                $messages = array(( isset( $ui_settings['opening_message_1'] ) ? $ui_settings['opening_message_1'] : '' ), ( isset( $ui_settings['opening_message_2'] ) ? $ui_settings['opening_message_2'] : '' ), ( isset( $ui_settings['opening_message_3'] ) ? $ui_settings['opening_message_3'] : '' ));
            }
            if ( !empty( array_filter( array_map( 'strval', $messages ), 'strlen' ) ) || $has_ui_slots ) {
                for ($slot = 1; $slot <= 3; $slot++) {
                    $texts[$slot] = ( isset( $messages[$slot - 1] ) && is_string( $messages[$slot - 1] ) ? trim( $messages[$slot - 1] ) : '' );
                }
                return $texts;
            }
        }
        for ($slot = 1; $slot <= 3; $slot++) {
            $texts[$slot] = trim( (string) ninjaibot_i18n_get_option( 'custom_ai_chatbot_opening_message_' . $slot, '' ) );
        }
        return $texts;
    }

    /**
     * Hash of an opener text, identical to hashOpeningMessage() in
     * assets/public/js/ninjaibot.js (djb2 over UTF-16 code units, 31 bits,
     * hex, first 8 characters as stored in opener_hash / the variant id).
     *
     * @param string $text Opener text.
     * @return string Hash, or '' when mbstring is unavailable.
     */
    protected function opener_text_hash( $text ) {
        if ( !function_exists( 'mb_convert_encoding' ) ) {
            return '';
        }
        $units = unpack( 'v*', (string) mb_convert_encoding( (string) $text, 'UTF-16LE', 'UTF-8' ) );
        $hash = 5381;
        foreach ( (array) $units as $unit ) {
            // Only the low 31 bits survive the JS mask, so 64-bit PHP ints give
            // the same result as the JS int32 arithmetic.
            $hash = ($hash << 5) + $hash + (int) $unit & 0x7fffffff;
        }
        return substr( dechex( $hash ), 0, 8 );
    }

    /**
     * Configured slot (1-3) whose current text produced this variant, or 0.
     *
     * @param array<string, mixed> $variant_row Aggregated variant row.
     * @param array<int, string>   $texts       Configured texts by slot.
     * @return int
     */
    protected function match_variant_to_opening_slot( $variant_row, $texts ) {
        $row_hash = ( isset( $variant_row['opener_hash'] ) ? strtolower( trim( (string) $variant_row['opener_hash'] ) ) : '' );
        if ( '' === $row_hash && isset( $variant_row['variant_id'] ) && preg_match( '/_h([0-9a-f]+)$/', (string) $variant_row['variant_id'], $matches ) ) {
            $row_hash = $matches[1];
        }
        $row_text = ( isset( $variant_row['opener_text'] ) ? trim( (string) $variant_row['opener_text'] ) : '' );
        foreach ( $texts as $slot => $text ) {
            if ( '' === $text ) {
                continue;
            }
            if ( '' !== $row_hash && $row_hash === $this->opener_text_hash( $text ) ) {
                return (int) $slot;
            }
            // Fallback on the stored text (sanitized and capped like the tracker does).
            if ( '' !== $row_text && $row_text === substr( sanitize_text_field( $text ), 0, 255 ) ) {
                return (int) $slot;
            }
        }
        return 0;
    }

    public function resolve_analytics_opener_text(
        $text,
        $slot,
        $variant,
        $map
    ) {
        $text = trim( (string) $text );
        if ( '' !== $text ) {
            return $text;
        }
        $slot_num = (int) $slot;
        if ( $slot_num <= 0 && preg_match( '/msg_(\\d+)/', (string) $variant, $matches ) ) {
            $slot_num = (int) $matches[1];
        }
        if ( $slot_num > 0 && isset( $map[$slot_num] ) && '' !== $map[$slot_num] ) {
            return (string) $map[$slot_num];
        }
        return __( '(not available)', 'botshido' );
    }

    public function ninjaibot_export_analytics() {
        if ( !current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Not allowed.', 'botshido' ) );
        }
        check_admin_referer( 'ninjaibot_export_analytics', 'ninjaibot_export_nonce' );
        // CSV export is Pro: Freemius strips __premium_only methods from the Free build.
        if ( !method_exists( $this, 'export_analytics_csv__premium_only' ) ) {
            wp_die( esc_html__( 'Exporting analytics to CSV is available in Botshido Pro.', 'botshido' ) );
        }
        $this->export_analytics_csv__premium_only();
    }

    /**
     * Neutralize CSV/spreadsheet formula injection by prefixing risky cells.
     *
     * @param string $value Raw cell value.
     * @return string Safe cell value.
     */
    private function escape_csv_cell( $value ) {
        $value = (string) $value;
        if ( '' === $value ) {
            return $value;
        }
        if ( in_array( $value[0], array(
            '=',
            '+',
            '-',
            '@',
            "\t",
            "\r"
        ), true ) ) {
            $value = "'" . $value;
        }
        return $value;
    }

    public function ninjaibot_save_analytics_retention() {
        if ( !current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Not allowed.', 'botshido' ) );
        }
        check_admin_referer( 'ninjaibot_save_analytics_retention', 'ninjaibot_analytics_retention_nonce' );
        $chatbot_id = ( isset( $_POST['chatbot_id'] ) ? absint( wp_unslash( $_POST['chatbot_id'] ) ) : 0 );
        $retention_days = ( isset( $_POST['analytics_retention_days'] ) ? absint( wp_unslash( $_POST['analytics_retention_days'] ) ) : 180 );
        if ( $retention_days < 7 ) {
            $retention_days = 7;
        }
        if ( $retention_days > 3650 ) {
            $retention_days = 3650;
        }
        update_option( 'custom_ai_chatbot_analytics_retention_days', $retention_days );
        wp_safe_redirect( add_query_arg( array(
            'page'            => 'botshido-analytics',
            'retention_saved' => 1,
            'chatbot_id'      => $chatbot_id,
        ), admin_url( 'admin.php' ) ) );
        exit;
    }

}
