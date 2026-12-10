<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Visitor-facing conversation endpoints. A visitor can only see their own
 * conversations (matched by the anonymous session cookie).
 */
class WP_AI_Conversation_API {

    private $manager;
    private $session_manager;

    public function __construct() {
        $this->manager = new WP_AI_Conversation_Manager();
        $this->session_manager = new WP_AI_Session_Manager();

        add_action('rest_api_init', [$this, 'register_routes']);
    }

    public function register_routes() {
        register_rest_route(WP_AI_ASSISTANT_REST_NAMESPACE, '/conversations', [
            [
                'methods' => WP_REST_Server::READABLE,
                'callback' => [$this, 'get_conversations'],
                'permission_callback' => [$this, 'check_permission'],
            ],
        ]);

        register_rest_route(
            WP_AI_ASSISTANT_REST_NAMESPACE,
            '/conversations/(?P<id>[a-fA-F0-9-]{36})',
            [
                [
                    'methods' => WP_REST_Server::READABLE,
                    'callback' => [$this, 'get_conversation'],
                    'permission_callback' => [$this, 'check_permission'],
                ],
                [
                    'methods' => WP_REST_Server::DELETABLE,
                    'callback' => [$this, 'delete_conversation'],
                    'permission_callback' => [$this, 'check_permission'],
                ],
            ]
        );
    }

    /**
     * The visitor must have a valid anonymous session.
     */
    public function check_permission() {
        if ($this->session_manager->get_current_session_id() === false) {
            return new WP_Error('no_session', 'Чат сесията не е намерена или е изтекла.', ['status' => 401]);
        }

        return true;
    }

    public function get_conversations() {
        $session_id = $this->session_manager->get_current_session_id();

        return rest_ensure_response([
            'success' => true,
            'conversations' => $this->manager->get_all($session_id),
        ]);
    }

    public function get_conversation(WP_REST_Request $request) {
        $session_id = $this->session_manager->get_current_session_id();
        $conversation_id = sanitize_text_field($request->get_param('id'));

        $conversation = $this->manager->get_owned_conversation($conversation_id, $session_id);

        if (!$conversation) {
            return new WP_Error('conversation_not_found', 'Разговорът не е намерен.', ['status' => 404]);
        }

        $messages = $this->manager->get_messages($conversation_id, $session_id);

        return rest_ensure_response([
            'success' => true,
            'conversation' => [
                'conversation_id' => $conversation->conversation_id,
                'title' => $conversation->title,
                'created_at' => $conversation->created_at,
                'updated_at' => $conversation->updated_at,
            ],
            'messages' => array_map(
                static function ($item) {
                    return [
                        'role' => $item['role'],
                        'content' => $item['content'],
                        'created_at' => $item['created_at'],
                    ];
                },
                $messages ?: []
            ),
        ]);
    }

    public function delete_conversation(WP_REST_Request $request) {
        $session_id = $this->session_manager->get_current_session_id();
        $conversation_id = sanitize_text_field($request->get_param('id'));

        if (!$this->manager->delete($conversation_id, $session_id)) {
            return new WP_Error('conversation_not_found', 'Разговорът не е намерен.', ['status' => 404]);
        }

        return rest_ensure_response(['success' => true]);
    }
}
