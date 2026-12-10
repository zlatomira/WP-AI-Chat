<?php

if (!defined('ABSPATH')) {
    exit;
}

class WP_AI_Conversation_Manager {

    private $conversations_table;
    private $messages_table;

    public function __construct() {
        global $wpdb;

        $this->conversations_table = $wpdb->prefix . 'ai_conversations';
        $this->messages_table = $wpdb->prefix . 'ai_messages';
    }

    /* ------------------------------------------------------------------
     * Visitor-facing methods (always scoped to the visitor's session).
     * ------------------------------------------------------------------ */

    /**
     * Create a new conversation for an anonymous session.
     */
    public function create($session_id, $title = 'Нов разговор', $source_url = '') {
        global $wpdb;

        $conversation_id = wp_generate_uuid4();
        $now = current_time('mysql');

        $result = $wpdb->insert(
            $this->conversations_table,
            [
                'conversation_id' => $conversation_id,
                'session_id' => $session_id,
                'title' => mb_substr($title, 0, 255),
                'source_url' => mb_substr($source_url, 0, 2048),
                'created_at' => $now,
                'updated_at' => $now,
            ],
            ['%s', '%d', '%s', '%s', '%s', '%s']
        );

        return $result ? $conversation_id : false;
    }

    /**
     * Get all conversations belonging to a session.
     */
    public function get_all($session_id) {
        global $wpdb;

        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT conversation_id, title, created_at, updated_at
                 FROM {$this->conversations_table}
                 WHERE session_id = %d
                 ORDER BY updated_at DESC",
                $session_id
            ),
            ARRAY_A
        );
    }

    /**
     * Get a conversation only if it belongs to the session.
     */
    public function get_owned_conversation($conversation_id, $session_id) {
        global $wpdb;

        return $wpdb->get_row(
            $wpdb->prepare(
                "SELECT *
                 FROM {$this->conversations_table}
                 WHERE conversation_id = %s
                 AND session_id = %d
                 LIMIT 1",
                $conversation_id,
                $session_id
            )
        );
    }

    /**
     * Get messages from an owned conversation.
     */
    public function get_messages($conversation_id, $session_id) {
        if (!$this->get_owned_conversation($conversation_id, $session_id)) {
            return false;
        }

        return $this->fetch_messages($conversation_id);
    }

    /**
     * Save a message to an owned conversation.
     */
    public function save_message($conversation_id, $session_id, $role, $content) {
        global $wpdb;

        if (!in_array($role, ['user', 'assistant'], true)) {
            return false;
        }

        if (!$this->get_owned_conversation($conversation_id, $session_id)) {
            return false;
        }

        $now = current_time('mysql');

        $result = $wpdb->insert(
            $this->messages_table,
            [
                'conversation_id' => $conversation_id,
                'role' => $role,
                'content' => $content,
                'created_at' => $now,
            ],
            ['%s', '%s', '%s', '%s']
        );

        if (!$result) {
            return false;
        }

        $wpdb->update(
            $this->conversations_table,
            ['updated_at' => $now],
            ['conversation_id' => $conversation_id],
            ['%s'],
            ['%s']
        );

        return true;
    }

    /**
     * Delete an owned conversation and its messages.
     */
    public function delete($conversation_id, $session_id) {
        if (!$this->get_owned_conversation($conversation_id, $session_id)) {
            return false;
        }

        return $this->delete_by_id($conversation_id);
    }

    /* ------------------------------------------------------------------
     * Admin methods (not scoped to a session; check capabilities first).
     * ------------------------------------------------------------------ */

    /**
     * Paginated list of conversations with question counts.
     *
     * @return array{items: array, total: int}
     */
    public function admin_list($page = 1, $per_page = 20, $search = '') {
        global $wpdb;

        $where = '';
        $args = [];

        if ($search !== '') {
            $where = "WHERE c.conversation_id IN (
                SELECT conversation_id FROM {$this->messages_table}
                WHERE role = 'user' AND content LIKE %s
            )";
            $args[] = '%' . $wpdb->esc_like($search) . '%';
        }

        $total_sql = "SELECT COUNT(*) FROM {$this->conversations_table} c $where";
        $total = (int) ($args
            ? $wpdb->get_var($wpdb->prepare($total_sql, $args))
            : $wpdb->get_var($total_sql));

        $offset = max(0, ($page - 1) * $per_page);

        $items_sql = "SELECT c.conversation_id, c.title, c.source_url,
                c.created_at, c.updated_at,
                SUM(m.role = 'user') AS question_count,
                COUNT(m.id) AS message_count
            FROM {$this->conversations_table} c
            LEFT JOIN {$this->messages_table} m
                ON m.conversation_id = c.conversation_id
            $where
            GROUP BY c.id
            ORDER BY c.updated_at DESC
            LIMIT %d OFFSET %d";

        $items = $wpdb->get_results(
            $wpdb->prepare($items_sql, array_merge($args, [$per_page, $offset])),
            ARRAY_A
        );

        return [
            'items' => $items ?: [],
            'total' => $total,
        ];
    }

    /**
     * Summary numbers for the admin screen.
     */
    public function admin_stats() {
        global $wpdb;

        // Messages are stored in site-local time (current_time('mysql')).
        $week_ago = wp_date('Y-m-d H:i:s', time() - WEEK_IN_SECONDS);

        return [
            'conversations' => (int) $wpdb->get_var(
                "SELECT COUNT(*) FROM {$this->conversations_table}"
            ),
            'questions' => (int) $wpdb->get_var(
                "SELECT COUNT(*) FROM {$this->messages_table} WHERE role = 'user'"
            ),
            'questions_7d' => (int) $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT COUNT(*) FROM {$this->messages_table}
                     WHERE role = 'user' AND created_at >= %s",
                    $week_ago
                )
            ),
        ];
    }

    public function admin_get($conversation_id) {
        global $wpdb;

        return $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$this->conversations_table}
                 WHERE conversation_id = %s LIMIT 1",
                $conversation_id
            )
        );
    }

    public function admin_get_messages($conversation_id) {
        return $this->fetch_messages($conversation_id);
    }

    public function admin_delete($conversation_id) {
        return $this->delete_by_id($conversation_id);
    }

    /* ------------------------------------------------------------------ */

    private function fetch_messages($conversation_id) {
        global $wpdb;

        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, role, content, created_at
                 FROM {$this->messages_table}
                 WHERE conversation_id = %s
                 ORDER BY id ASC",
                $conversation_id
            ),
            ARRAY_A
        );
    }

    private function delete_by_id($conversation_id) {
        global $wpdb;

        $messages_deleted = $wpdb->delete(
            $this->messages_table,
            ['conversation_id' => $conversation_id],
            ['%s']
        );

        if ($messages_deleted === false) {
            return false;
        }

        $conversation_deleted = $wpdb->delete(
            $this->conversations_table,
            ['conversation_id' => $conversation_id],
            ['%s']
        );

        return $conversation_deleted === 1;
    }
}
