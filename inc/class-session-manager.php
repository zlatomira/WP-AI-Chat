<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Anonymous visitor sessions.
 *
 * The visitor gets a random token in an HttpOnly cookie; only its SHA-256
 * hash is stored in the database.
 */
class WP_AI_Session_Manager {

    private $table;
    private $cookie_name = 'wp_ai_chat_session';
    private $session_lifetime = 30 * DAY_IN_SECONDS;

    public function __construct() {
        global $wpdb;

        $this->table = $wpdb->prefix . 'ai_chat_sessions';
    }

    /**
     * Return the current session ID, creating a session if there is none.
     */
    public function get_or_create_session_id() {
        $session_id = $this->get_current_session_id();

        if (!$session_id) {
            $session_id = $this->create_session();
        }

        return $session_id;
    }

    /**
     * Create a new anonymous session and set the cookie.
     */
    public function create_session() {
        global $wpdb;

        $token = bin2hex(random_bytes(32));
        $token_hash = hash('sha256', $token);

        $now = time();
        $created_at = gmdate('Y-m-d H:i:s', $now);
        $expires_at = gmdate('Y-m-d H:i:s', $now + $this->session_lifetime);

        $result = $wpdb->insert(
            $this->table,
            [
                'token_hash' => $token_hash,
                'created_at' => $created_at,
                'last_seen_at' => $created_at,
                'expires_at' => $expires_at,
            ],
            ['%s', '%s', '%s', '%s']
        );

        if (!$result) {
            return false;
        }

        if (!headers_sent()) {
            setcookie(
                $this->cookie_name,
                $token,
                [
                    'expires' => $now + $this->session_lifetime,
                    'path' => '/',
                    'secure' => is_ssl(),
                    'httponly' => true,
                    'samesite' => 'Lax',
                ]
            );
        }

        // Make it available during the current PHP request.
        $_COOKIE[$this->cookie_name] = $token;

        return (int) $wpdb->insert_id;
    }

    /**
     * Get the current visitor's session ID, or false.
     */
    public function get_current_session_id() {
        global $wpdb;

        if (empty($_COOKIE[$this->cookie_name])) {
            return false;
        }

        $token = (string) wp_unslash($_COOKIE[$this->cookie_name]);

        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return false;
        }

        $now = gmdate('Y-m-d H:i:s');

        $session = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT id
                 FROM {$this->table}
                 WHERE token_hash = %s
                 AND expires_at > %s
                 LIMIT 1",
                hash('sha256', $token),
                $now
            )
        );

        if (!$session) {
            return false;
        }

        $wpdb->update(
            $this->table,
            ['last_seen_at' => $now],
            ['id' => $session->id],
            ['%s'],
            ['%d']
        );

        return (int) $session->id;
    }
}
