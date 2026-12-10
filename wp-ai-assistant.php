<?php
/**
 * Plugin Name: WP AI Assistant
 * Description: AI чат, който отговаря на въпросите на посетителите въз основа на съдържанието на целия сайт. Разговорите се записват за администраторите.
 * Version: 1.2.0
 * Author: Zlatomira Petkova
 * Requires PHP: 7.4
 * Update URI: https://github.com/zlatomira/WP-AI-Chat
 */

if (!defined('ABSPATH')) {
    exit;
}

define('WP_AI_ASSISTANT_VERSION', '1.2.0');
define('WP_AI_ASSISTANT_DB_VERSION', '1.1');
define('WP_AI_ASSISTANT_FILE', __FILE__);
define('WP_AI_ASSISTANT_DIR', plugin_dir_path(__FILE__));
define('WP_AI_ASSISTANT_URL', plugin_dir_url(__FILE__));
define('WP_AI_ASSISTANT_REST_NAMESPACE', 'ai-assistant/v1');

require_once WP_AI_ASSISTANT_DIR . 'inc/class-session-manager.php';
require_once WP_AI_ASSISTANT_DIR . 'inc/class-conversation-manager.php';
require_once WP_AI_ASSISTANT_DIR . 'inc/class-content-search.php';
require_once WP_AI_ASSISTANT_DIR . 'inc/class-openai-client.php';
require_once WP_AI_ASSISTANT_DIR . 'inc/class-rate-limiter.php';
require_once WP_AI_ASSISTANT_DIR . 'inc/class-chat-api.php';
require_once WP_AI_ASSISTANT_DIR . 'inc/class-conversation-api.php';
require_once WP_AI_ASSISTANT_DIR . 'inc/class-session-api.php';
require_once WP_AI_ASSISTANT_DIR . 'inc/class-admin.php';

/*
 * Updates from GitHub Releases: WordPress shows "Update now" when a release
 * with a newer version is published. The zip attached to the release
 * (wp-ai-assistant.zip) is installed, not the source code.
 */
require_once WP_AI_ASSISTANT_DIR . 'lib/plugin-update-checker/plugin-update-checker.php';

$wp_ai_assistant_updater = \YahnisElsts\PluginUpdateChecker\v6\PucFactory::buildUpdateChecker(
    'https://github.com/zlatomira/WP-AI-Chat/',
    __FILE__,
    'wp-ai-assistant'
);
$wp_ai_assistant_updater->getVcsApi()->enableReleaseAssets('/^wp-ai-assistant\.zip$/i');

new WP_AI_Chat_API();
new WP_AI_Conversation_API();
new WP_AI_Session_API();

if (is_admin()) {
    new WP_AI_Admin();
}

/*
 * Database tables.
 */
register_activation_hook(__FILE__, 'wp_ai_assistant_create_tables');

// Also run on updates (activation hook does not fire when files are replaced).
add_action('plugins_loaded', function () {
    if (get_option('wp_ai_assistant_db_version') !== WP_AI_ASSISTANT_DB_VERSION) {
        wp_ai_assistant_create_tables();
    }
});

function wp_ai_assistant_create_tables() {
    global $wpdb;

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    $charset_collate = $wpdb->get_charset_collate();

    $sessions_table = $wpdb->prefix . 'ai_chat_sessions';
    $conversations_table = $wpdb->prefix . 'ai_conversations';
    $messages_table = $wpdb->prefix . 'ai_messages';

    // Note: dbDelta is strict: lowercase types, one column per line,
    // and two spaces after PRIMARY KEY.
    dbDelta("CREATE TABLE $sessions_table (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  token_hash char(64) NOT NULL,
  created_at datetime NOT NULL,
  last_seen_at datetime NOT NULL,
  expires_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY token_hash (token_hash)
) $charset_collate;");

    dbDelta("CREATE TABLE $conversations_table (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  conversation_id varchar(36) NOT NULL,
  session_id bigint(20) unsigned NOT NULL,
  title varchar(255) NOT NULL DEFAULT 'New Chat',
  source_url varchar(2048) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY conversation_id (conversation_id),
  KEY session_id (session_id),
  KEY updated_at (updated_at)
) $charset_collate;");

    dbDelta("CREATE TABLE $messages_table (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  conversation_id varchar(36) NOT NULL,
  role varchar(20) NOT NULL,
  content longtext NOT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY conversation_id (conversation_id)
) $charset_collate;");

    update_option('wp_ai_assistant_db_version', WP_AI_ASSISTANT_DB_VERSION);
}

/**
 * Suggested questions shown in an empty chat (max 3), each with an optional
 * custom answer. Empty answer = the AI answers it.
 *
 * @return array<int, array{question: string, answer: string}>
 */
function wp_ai_assistant_get_faq() {
    $faq = get_option('wp_ai_assistant_faq', null);

    if (!is_array($faq)) {
        $faq = [
            ['question' => __('С какво се занимавате?', 'wp-ai-assistant'), 'answer' => ''],
            ['question' => __('Как мога да се свържа с вас?', 'wp-ai-assistant'), 'answer' => ''],
            ['question' => __('Какво ново има на сайта?', 'wp-ai-assistant'), 'answer' => ''],
        ];
    }

    $faq = array_values(array_filter($faq, function ($item) {
        return is_array($item) && trim((string) ($item['question'] ?? '')) !== '';
    }));

    return array_slice($faq, 0, 3);
}

/**
 * Whether AI answers (post search + OpenAI) are turned on.
 * When off, the chat only offers the suggested questions with custom answers.
 */
function wp_ai_assistant_ai_enabled() {
    return get_option('wp_ai_assistant_ai_enabled', '1') === '1';
}

/**
 * Questions shown as buttons. In questions-only mode, questions without an
 * answer are hidden because nothing could answer them.
 */
function wp_ai_assistant_get_suggestions() {
    $faq = wp_ai_assistant_get_faq();

    if (!wp_ai_assistant_ai_enabled()) {
        $faq = array_filter($faq, function ($item) {
            return trim((string) $item['answer']) !== '';
        });
    }

    return array_values(array_map(function ($item) {
        return $item['question'];
    }, $faq));
}

/**
 * The custom answer for a question, or '' if there is none.
 */
function wp_ai_assistant_find_custom_answer($message) {
    $normalize = function ($text) {
        return trim(preg_replace('/\s+/u', ' ', mb_strtolower((string) $text)), " \t?!.");
    };

    $needle = $normalize($message);

    foreach (wp_ai_assistant_get_faq() as $item) {
        if (trim((string) $item['answer']) !== '' && $normalize($item['question']) === $needle) {
            return trim((string) $item['answer']);
        }
    }

    return '';
}

/*
 * Front-end chat widget (for all visitors, logged in or not).
 */
add_action('wp_enqueue_scripts', function () {
    if (!get_option('wp_ai_assistant_enabled', '1')) {
        return;
    }

    $ai_enabled = wp_ai_assistant_ai_enabled();
    $suggestions = wp_ai_assistant_get_suggestions();

    // Do not load the widget if it could not answer anything:
    // AI mode needs an API key; questions-only mode needs at least one answer.
    if ($ai_enabled ? WP_AI_Assistant_OpenAI::get_api_key() === '' : empty($suggestions)) {
        return;
    }

    $script_path = WP_AI_ASSISTANT_DIR . 'assets/chat.js';
    $style_path = WP_AI_ASSISTANT_DIR . 'assets/chat.css';

    if (!file_exists($script_path)) {
        return;
    }

    wp_enqueue_script(
        'wp-ai-assistant-chat',
        WP_AI_ASSISTANT_URL . 'assets/chat.js',
        [],
        filemtime($script_path),
        true
    );

    // No REST nonce on purpose: visitors are anonymous (identified by an
    // HttpOnly session cookie), and nonces break on cached pages.
    wp_localize_script('wp-ai-assistant-chat', 'wpAiAssistant', [
        'restUrl' => esc_url_raw(rest_url(WP_AI_ASSISTANT_REST_NAMESPACE . '/')),
        'title' => get_option('wp_ai_assistant_title', __('Попитайте ни', 'wp-ai-assistant')),
        'welcome' => get_option(
            'wp_ai_assistant_welcome',
            __('Здравейте! Попитайте ме каквото искате за този сайт.', 'wp-ai-assistant')
        ),
        'maxLength' => WP_AI_Chat_API::MAX_MESSAGE_LENGTH,
        'suggestions' => $suggestions,
        // wp_localize_script turns values into strings, so use '1' / '0'.
        'aiEnabled' => $ai_enabled ? '1' : '0',
    ]);

    if (file_exists($style_path)) {
        wp_enqueue_style(
            'wp-ai-assistant-chat',
            WP_AI_ASSISTANT_URL . 'assets/chat.css',
            [],
            filemtime($style_path)
        );
    }
});
