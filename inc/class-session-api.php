<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * POST /wp-json/ai-assistant/v1/session
 *
 * Optional: the chat endpoint creates a session automatically on the first
 * message, but this can be used to start one up front.
 */
class WP_AI_Session_API {

    private $session_manager;

    public function __construct() {
        $this->session_manager = new WP_AI_Session_Manager();

        add_action('rest_api_init', [$this, 'register_routes']);
    }

    public function register_routes() {
        register_rest_route(WP_AI_ASSISTANT_REST_NAMESPACE, '/session', [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => [$this, 'initialize_session'],
            'permission_callback' => '__return_true',
        ]);
    }

    public function initialize_session() {
        if (!$this->session_manager->get_or_create_session_id()) {
            return new WP_Error('session_creation_failed', 'Could not initialize chat session.', ['status' => 500]);
        }

        return rest_ensure_response(['success' => true]);
    }
}
