<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Admin screens: conversation log ("what people ask") and settings.
 */
class WP_AI_Admin {

    const PAGE_SLUG = 'wp-ai-assistant';
    const SETTINGS_SLUG = 'wp-ai-assistant-settings';
    const PER_PAGE = 20;

    private $manager;

    public function __construct() {
        $this->manager = new WP_AI_Conversation_Manager();

        add_action('admin_menu', [$this, 'register_menu']);
        add_action('admin_init', [$this, 'register_settings']);
        add_action('admin_post_wp_ai_delete_conversation', [$this, 'handle_delete']);
        add_action('admin_notices', [$this, 'missing_key_notice']);
    }

    public function register_menu() {
        add_menu_page(
            'AI Assistant',
            'AI Assistant',
            'manage_options',
            self::PAGE_SLUG,
            [$this, 'render_conversations_page'],
            'dashicons-format-chat',
            80
        );

        add_submenu_page(
            self::PAGE_SLUG,
            'AI Assistant – Conversations',
            'Conversations',
            'manage_options',
            self::PAGE_SLUG,
            [$this, 'render_conversations_page']
        );

        add_submenu_page(
            self::PAGE_SLUG,
            'AI Assistant – Settings',
            'Settings',
            'manage_options',
            self::SETTINGS_SLUG,
            [$this, 'render_settings_page']
        );
    }

    public function missing_key_notice() {
        if (
            !current_user_can('manage_options') ||
            !wp_ai_assistant_ai_enabled() ||
            WP_AI_Assistant_OpenAI::get_api_key() !== ''
        ) {
            return;
        }

        printf(
            '<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
            esc_html__('WP AI Assistant: the chat is hidden until you add an OpenAI API key.', 'wp-ai-assistant'),
            esc_url(admin_url('admin.php?page=' . self::SETTINGS_SLUG)),
            esc_html__('Open settings', 'wp-ai-assistant')
        );
    }

    /* ------------------------------------------------------------------
     * Settings
     * ------------------------------------------------------------------ */

    public function register_settings() {
        $group = 'wp_ai_assistant_settings';

        register_setting($group, 'wp_ai_assistant_enabled', [
            'type' => 'string',
            'sanitize_callback' => function ($value) {
                return $value ? '1' : '0';
            },
            'default' => '1',
        ]);
        register_setting($group, 'wp_ai_assistant_ai_enabled', [
            'type' => 'string',
            'sanitize_callback' => function ($value) {
                return $value ? '1' : '0';
            },
            'default' => '1',
        ]);
        register_setting($group, 'wp_ai_assistant_api_key', [
            'type' => 'string',
            'sanitize_callback' => [$this, 'sanitize_api_key'],
        ]);
        register_setting($group, 'wp_ai_assistant_model', [
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field',
        ]);
        register_setting($group, 'wp_ai_assistant_title', [
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field',
        ]);
        register_setting($group, 'wp_ai_assistant_welcome', [
            'type' => 'string',
            'sanitize_callback' => 'sanitize_textarea_field',
        ]);
        register_setting($group, 'wp_ai_assistant_faq', [
            'type' => 'array',
            'sanitize_callback' => [$this, 'sanitize_faq'],
        ]);
        register_setting($group, 'wp_ai_assistant_instructions', [
            'type' => 'string',
            'sanitize_callback' => 'sanitize_textarea_field',
        ]);
    }

    public function sanitize_faq($value) {
        $clean = [];

        foreach (array_slice(is_array($value) ? $value : [], 0, 3) as $item) {
            $clean[] = [
                'question' => sanitize_text_field($item['question'] ?? ''),
                'answer' => sanitize_textarea_field($item['answer'] ?? ''),
            ];
        }

        return $clean;
    }

    /**
     * An empty submit keeps the existing key (the field is never pre-filled).
     */
    public function sanitize_api_key($value) {
        $value = trim(sanitize_text_field((string) $value));

        if ($value === '') {
            return get_option('wp_ai_assistant_api_key', '');
        }

        if ($value === '-') {
            return ''; // Explicit "remove key".
        }

        return $value;
    }

    public function render_settings_page() {
        if (!current_user_can('manage_options')) {
            return;
        }

        $key_from_constant = defined('WP_AI_ASSISTANT_OPENAI_KEY') && WP_AI_ASSISTANT_OPENAI_KEY;
        $has_saved_key = get_option('wp_ai_assistant_api_key', '') !== '';
        ?>
        <div class="wrap">
            <h1>AI Assistant – Settings</h1>

            <form method="post" action="options.php">
                <?php settings_fields('wp_ai_assistant_settings'); ?>

                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row">Chat widget</th>
                        <td>
                            <label>
                                <input type="checkbox" name="wp_ai_assistant_enabled" value="1"
                                    <?php checked(get_option('wp_ai_assistant_enabled', '1'), '1'); ?>>
                                Show the chat on the website
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">AI answers</th>
                        <td>
                            <label>
                                <input type="checkbox" name="wp_ai_assistant_ai_enabled" value="1"
                                    <?php checked(wp_ai_assistant_ai_enabled()); ?>>
                                Let the AI answer questions by searching your posts
                            </label>
                            <p class="description">
                                <strong>On:</strong> visitors can type any question and the AI answers from your posts.<br>
                                <strong>Off:</strong> visitors can only click your suggested questions and see your own answers.
                                No text box, no post search and no OpenAI calls (no API key needed).
                                Only questions that have an answer are shown.
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="wpai-api-key">OpenAI API key</label></th>
                        <td>
                            <?php if ($key_from_constant) : ?>
                                <p><strong>Set in wp-config.php</strong> (<code>WP_AI_ASSISTANT_OPENAI_KEY</code>).</p>
                            <?php else : ?>
                                <input type="password" id="wpai-api-key" name="wp_ai_assistant_api_key"
                                    class="regular-text" autocomplete="off"
                                    placeholder="<?php echo $has_saved_key ? esc_attr('•••••••• (saved, leave empty to keep)') : 'sk-...'; ?>">
                                <p class="description">
                                    Safer option: add <code>define('WP_AI_ASSISTANT_OPENAI_KEY', 'sk-...');</code>
                                    to wp-config.php. Enter <code>-</code> to remove a saved key.
                                </p>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="wpai-model">Model</label></th>
                        <td>
                            <input type="text" id="wpai-model" name="wp_ai_assistant_model" class="regular-text"
                                value="<?php echo esc_attr(get_option('wp_ai_assistant_model', '')); ?>"
                                placeholder="<?php echo esc_attr(WP_AI_Assistant_OpenAI::DEFAULT_MODEL); ?>">
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="wpai-title">Chat title</label></th>
                        <td>
                            <input type="text" id="wpai-title" name="wp_ai_assistant_title" class="regular-text"
                                value="<?php echo esc_attr(get_option('wp_ai_assistant_title', 'Ask us anything')); ?>">
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="wpai-welcome">Welcome message</label></th>
                        <td>
                            <textarea id="wpai-welcome" name="wp_ai_assistant_welcome" rows="2" class="large-text"><?php
                                echo esc_textarea(get_option('wp_ai_assistant_welcome', 'Hi! Ask me anything about the articles on this site.'));
                            ?></textarea>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Suggested questions</th>
                        <td>
                            <p class="description" style="margin-bottom:10px">
                                Shown as buttons in the chat. If you write an answer, it is shown instantly
                                (no AI call). Leave the answer empty to let the AI answer from your posts
                                (only when <em>AI answers</em> is on). Leave the question empty to hide that button.
                            </p>
                            <?php
                            $faq = wp_ai_assistant_get_faq();
                            for ($i = 0; $i < 3; $i++) :
                                $question = $faq[$i]['question'] ?? '';
                                $answer = $faq[$i]['answer'] ?? '';
                                ?>
                                <fieldset style="margin:0 0 16px;padding:12px;border:1px solid #dcdcde;border-radius:6px;max-width:700px">
                                    <label for="wpai-faq-q-<?php echo $i; ?>"><strong>Question <?php echo $i + 1; ?></strong></label>
                                    <input type="text" id="wpai-faq-q-<?php echo $i; ?>" class="large-text"
                                        name="wp_ai_assistant_faq[<?php echo $i; ?>][question]"
                                        value="<?php echo esc_attr($question); ?>">
                                    <label for="wpai-faq-a-<?php echo $i; ?>" style="display:block;margin-top:8px">Answer <em>(optional)</em></label>
                                    <textarea id="wpai-faq-a-<?php echo $i; ?>" rows="3" class="large-text"
                                        name="wp_ai_assistant_faq[<?php echo $i; ?>][answer]"
                                        placeholder="Leave empty to let the AI answer"><?php echo esc_textarea($answer); ?></textarea>
                                </fieldset>
                            <?php endfor; ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="wpai-instructions">Extra instructions</label></th>
                        <td>
                            <textarea id="wpai-instructions" name="wp_ai_assistant_instructions" rows="4" class="large-text"
                                placeholder="e.g. Always be friendly. Mention our newsletter when relevant."><?php
                                echo esc_textarea(get_option('wp_ai_assistant_instructions', ''));
                            ?></textarea>
                            <p class="description">Added to the assistant's built-in instructions.</p>
                        </td>
                    </tr>
                </table>

                <?php submit_button(); ?>
            </form>
        </div>
        <?php
    }

    /* ------------------------------------------------------------------
     * Conversations
     * ------------------------------------------------------------------ */

    public function render_conversations_page() {
        if (!current_user_can('manage_options')) {
            return;
        }

        $view = isset($_GET['conversation']) ? sanitize_text_field(wp_unslash($_GET['conversation'])) : '';

        if ($view !== '' && wp_is_uuid($view)) {
            $this->render_single_conversation($view);
            return;
        }

        $paged = max(1, isset($_GET['paged']) ? absint($_GET['paged']) : 1);
        $search = isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';

        $result = $this->manager->admin_list($paged, self::PER_PAGE, $search);
        $stats = $this->manager->admin_stats();
        $total_pages = (int) ceil($result['total'] / self::PER_PAGE);
        ?>
        <div class="wrap">
            <h1 class="wp-heading-inline">AI Assistant – Conversations</h1>
            <hr class="wp-header-end">

            <?php if (isset($_GET['deleted'])) : ?>
                <div class="notice notice-success is-dismissible"><p>Conversation deleted.</p></div>
            <?php endif; ?>

            <p>
                <strong><?php echo esc_html(number_format_i18n($stats['conversations'])); ?></strong> conversations ·
                <strong><?php echo esc_html(number_format_i18n($stats['questions'])); ?></strong> questions in total ·
                <strong><?php echo esc_html(number_format_i18n($stats['questions_7d'])); ?></strong> questions in the last 7 days
            </p>

            <form method="get">
                <input type="hidden" name="page" value="<?php echo esc_attr(self::PAGE_SLUG); ?>">
                <p class="search-box">
                    <label class="screen-reader-text" for="wpai-search">Search questions</label>
                    <input type="search" id="wpai-search" name="s" value="<?php echo esc_attr($search); ?>">
                    <input type="submit" class="button" value="Search questions">
                </p>
            </form>

            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th style="width:45%">First question</th>
                        <th>Questions</th>
                        <th>Asked on page</th>
                        <th>Started</th>
                        <th>Last activity</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($result['items'])) : ?>
                    <tr><td colspan="5">No conversations yet.</td></tr>
                <?php endif; ?>

                <?php foreach ($result['items'] as $item) :
                    $view_url = add_query_arg(
                        ['page' => self::PAGE_SLUG, 'conversation' => $item['conversation_id']],
                        admin_url('admin.php')
                    );
                    ?>
                    <tr>
                        <td>
                            <strong><a href="<?php echo esc_url($view_url); ?>"><?php echo esc_html($item['title']); ?></a></strong>
                        </td>
                        <td><?php echo esc_html((int) $item['question_count']); ?></td>
                        <td>
                            <?php if (!empty($item['source_url'])) : ?>
                                <a href="<?php echo esc_url($item['source_url']); ?>" target="_blank" rel="noopener">
                                    <?php echo esc_html(wp_parse_url($item['source_url'], PHP_URL_PATH) ?: '/'); ?>
                                </a>
                            <?php else : ?>—<?php endif; ?>
                        </td>
                        <td><?php echo esc_html($this->format_date($item['created_at'])); ?></td>
                        <td><?php echo esc_html($this->format_date($item['updated_at'])); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>

            <?php if ($total_pages > 1) : ?>
                <div class="tablenav"><div class="tablenav-pages">
                    <?php
                    echo wp_kses_post(paginate_links([
                        'base' => add_query_arg('paged', '%#%'),
                        'format' => '',
                        'current' => $paged,
                        'total' => $total_pages,
                    ]));
                    ?>
                </div></div>
            <?php endif; ?>
        </div>
        <?php
    }

    private function render_single_conversation($conversation_id) {
        $conversation = $this->manager->admin_get($conversation_id);
        $back_url = admin_url('admin.php?page=' . self::PAGE_SLUG);

        if (!$conversation) {
            echo '<div class="wrap"><h1>Conversation not found</h1><p><a href="' . esc_url($back_url) . '">&larr; Back</a></p></div>';
            return;
        }

        $messages = $this->manager->admin_get_messages($conversation_id);
        $delete_url = wp_nonce_url(
            admin_url('admin-post.php?action=wp_ai_delete_conversation&conversation=' . rawurlencode($conversation_id)),
            'wp_ai_delete_' . $conversation_id
        );
        ?>
        <div class="wrap">
            <p><a href="<?php echo esc_url($back_url); ?>">&larr; All conversations</a></p>
            <h1><?php echo esc_html($conversation->title); ?></h1>
            <p>
                Started <?php echo esc_html($this->format_date($conversation->created_at)); ?>
                <?php if (!empty($conversation->source_url)) : ?>
                    on <a href="<?php echo esc_url($conversation->source_url); ?>" target="_blank" rel="noopener"><?php echo esc_html($conversation->source_url); ?></a>
                <?php endif; ?>
            </p>

            <div style="max-width:800px">
                <?php foreach ($messages as $msg) :
                    $is_user = $msg['role'] === 'user';
                    ?>
                    <div style="margin:12px 0;padding:12px 16px;border-radius:8px;background:<?php echo $is_user ? '#e7f0fb' : '#fff'; ?>;border:1px solid #dcdcde">
                        <div style="font-size:12px;color:#646970;margin-bottom:6px">
                            <strong><?php echo $is_user ? 'Visitor' : 'Assistant'; ?></strong>
                            · <?php echo esc_html($this->format_date($msg['created_at'])); ?>
                        </div>
                        <div><?php echo nl2br(esc_html($msg['content'])); ?></div>
                    </div>
                <?php endforeach; ?>
            </div>

            <p>
                <a href="<?php echo esc_url($delete_url); ?>" class="button button-link-delete"
                   onclick="return confirm('Delete this conversation?');">Delete conversation</a>
            </p>
        </div>
        <?php
    }

    public function handle_delete() {
        $conversation_id = isset($_GET['conversation']) ? sanitize_text_field(wp_unslash($_GET['conversation'])) : '';

        if (!current_user_can('manage_options') || !wp_is_uuid($conversation_id)) {
            wp_die('Not allowed.');
        }

        check_admin_referer('wp_ai_delete_' . $conversation_id);

        $this->manager->admin_delete($conversation_id);

        wp_safe_redirect(admin_url('admin.php?page=' . self::PAGE_SLUG . '&deleted=1'));
        exit;
    }

    private function format_date($mysql_date) {
        return mysql2date(get_option('date_format') . ' ' . get_option('time_format'), $mysql_date);
    }
}
