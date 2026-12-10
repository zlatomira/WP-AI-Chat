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
            'AI Асистент',
            'AI Асистент',
            'manage_options',
            self::PAGE_SLUG,
            [$this, 'render_conversations_page'],
            'dashicons-format-chat',
            80
        );

        add_submenu_page(
            self::PAGE_SLUG,
            'AI Асистент – Разговори',
            'Разговори',
            'manage_options',
            self::PAGE_SLUG,
            [$this, 'render_conversations_page']
        );

        add_submenu_page(
            self::PAGE_SLUG,
            'AI Асистент – Настройки',
            'Настройки',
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
            esc_html__('AI Асистент: чатът е скрит, докато не добавите OpenAI API ключ.', 'wp-ai-assistant'),
            esc_url(admin_url('admin.php?page=' . self::SETTINGS_SLUG)),
            esc_html__('Към настройките', 'wp-ai-assistant')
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
            <h1>AI Асистент – Настройки</h1>

            <form method="post" action="options.php">
                <?php settings_fields('wp_ai_assistant_settings'); ?>

                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row">Чат прозорец</th>
                        <td>
                            <label>
                                <input type="checkbox" name="wp_ai_assistant_enabled" value="1"
                                    <?php checked(get_option('wp_ai_assistant_enabled', '1'), '1'); ?>>
                                Показвай чата на сайта
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">AI отговори</th>
                        <td>
                            <label>
                                <input type="checkbox" name="wp_ai_assistant_ai_enabled" value="1"
                                    <?php checked(wp_ai_assistant_ai_enabled()); ?>>
                                AI отговаря на въпроси, като търси в съдържанието на целия сайт
                            </label>
                            <p class="description">
                                <strong>Включено:</strong> посетителите пишат произволен въпрос и AI отговаря въз основа на страниците, публикациите, продуктите и останалото съдържание на сайта.<br>
                                <strong>Изключено:</strong> посетителите само избират от предложените въпроси и виждат вашите отговори.
                                Няма поле за писане, търсене в сайта и заявки към OpenAI (не е нужен API ключ).
                                Показват се само въпросите, които имат отговор.
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="wpai-api-key">OpenAI API ключ</label></th>
                        <td>
                            <?php if ($key_from_constant) : ?>
                                <p><strong>Зададен в wp-config.php</strong> (<code>WP_AI_ASSISTANT_OPENAI_KEY</code>).</p>
                            <?php else : ?>
                                <input type="password" id="wpai-api-key" name="wp_ai_assistant_api_key"
                                    class="regular-text" autocomplete="off"
                                    placeholder="<?php echo $has_saved_key ? esc_attr('•••••••• (запазен; оставете празно, за да остане)') : 'sk-...'; ?>">
                                <p class="description">
                                    По-сигурен вариант: добавете <code>define('WP_AI_ASSISTANT_OPENAI_KEY', 'sk-...');</code>
                                    в wp-config.php. Въведете <code>-</code>, за да изтриете запазен ключ.
                                </p>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="wpai-model">Модел</label></th>
                        <td>
                            <input type="text" id="wpai-model" name="wp_ai_assistant_model" class="regular-text"
                                value="<?php echo esc_attr(get_option('wp_ai_assistant_model', '')); ?>"
                                placeholder="<?php echo esc_attr(WP_AI_Assistant_OpenAI::DEFAULT_MODEL); ?>">
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="wpai-title">Заглавие на чата</label></th>
                        <td>
                            <input type="text" id="wpai-title" name="wp_ai_assistant_title" class="regular-text"
                                value="<?php echo esc_attr(get_option('wp_ai_assistant_title', 'Попитайте ни')); ?>">
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="wpai-welcome">Приветствие</label></th>
                        <td>
                            <textarea id="wpai-welcome" name="wp_ai_assistant_welcome" rows="2" class="large-text"><?php
                                echo esc_textarea(get_option('wp_ai_assistant_welcome', 'Здравейте! Попитайте ме каквото искате за този сайт.'));
                            ?></textarea>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Предложени въпроси</th>
                        <td>
                            <p class="description" style="margin-bottom:10px">
                                Показват се като бутони в чата. Ако напишете отговор, той се показва веднага
                                (без заявка към AI). Оставете отговора празен, за да отговори AI от съдържанието на сайта
                                (само когато <em>AI отговори</em> е включено). Оставете въпроса празен, за да скриете бутона.
                            </p>
                            <?php
                            $faq = wp_ai_assistant_get_faq();
                            for ($i = 0; $i < 3; $i++) :
                                $question = $faq[$i]['question'] ?? '';
                                $answer = $faq[$i]['answer'] ?? '';
                                ?>
                                <fieldset style="margin:0 0 16px;padding:12px;border:1px solid #dcdcde;border-radius:6px;max-width:700px">
                                    <label for="wpai-faq-q-<?php echo $i; ?>"><strong>Въпрос <?php echo $i + 1; ?></strong></label>
                                    <input type="text" id="wpai-faq-q-<?php echo $i; ?>" class="large-text"
                                        name="wp_ai_assistant_faq[<?php echo $i; ?>][question]"
                                        value="<?php echo esc_attr($question); ?>">
                                    <label for="wpai-faq-a-<?php echo $i; ?>" style="display:block;margin-top:8px">Отговор <em>(по желание)</em></label>
                                    <textarea id="wpai-faq-a-<?php echo $i; ?>" rows="3" class="large-text"
                                        name="wp_ai_assistant_faq[<?php echo $i; ?>][answer]"
                                        placeholder="Оставете празно, за да отговори AI"><?php echo esc_textarea($answer); ?></textarea>
                                </fieldset>
                            <?php endfor; ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="wpai-instructions">Допълнителни инструкции</label></th>
                        <td>
                            <textarea id="wpai-instructions" name="wp_ai_assistant_instructions" rows="4" class="large-text"
                                placeholder="Напр. Винаги бъди любезен. Споменавай бюлетина ни, когато е уместно."><?php
                                echo esc_textarea(get_option('wp_ai_assistant_instructions', ''));
                            ?></textarea>
                            <p class="description">Добавят се към вградените инструкции на асистента.</p>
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
            <h1 class="wp-heading-inline">AI Асистент – Разговори</h1>
            <hr class="wp-header-end">

            <?php if (isset($_GET['deleted'])) : ?>
                <div class="notice notice-success is-dismissible"><p>Разговорът е изтрит.</p></div>
            <?php endif; ?>

            <p>
                <strong><?php echo esc_html(number_format_i18n($stats['conversations'])); ?></strong> разговора ·
                <strong><?php echo esc_html(number_format_i18n($stats['questions'])); ?></strong> въпроса общо ·
                <strong><?php echo esc_html(number_format_i18n($stats['questions_7d'])); ?></strong> въпроса през последните 7 дни
            </p>

            <form method="get">
                <input type="hidden" name="page" value="<?php echo esc_attr(self::PAGE_SLUG); ?>">
                <p class="search-box">
                    <label class="screen-reader-text" for="wpai-search">Търсене във въпросите</label>
                    <input type="search" id="wpai-search" name="s" value="<?php echo esc_attr($search); ?>">
                    <input type="submit" class="button" value="Търсене във въпросите">
                </p>
            </form>

            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th style="width:45%">Първи въпрос</th>
                        <th>Въпроси</th>
                        <th>Зададен на страница</th>
                        <th>Започнат</th>
                        <th>Последна активност</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($result['items'])) : ?>
                    <tr><td colspan="5">Все още няма разговори.</td></tr>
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
            echo '<div class="wrap"><h1>Разговорът не е намерен</h1><p><a href="' . esc_url($back_url) . '">&larr; Назад</a></p></div>';
            return;
        }

        $messages = $this->manager->admin_get_messages($conversation_id);
        $delete_url = wp_nonce_url(
            admin_url('admin-post.php?action=wp_ai_delete_conversation&conversation=' . rawurlencode($conversation_id)),
            'wp_ai_delete_' . $conversation_id
        );
        ?>
        <div class="wrap">
            <p><a href="<?php echo esc_url($back_url); ?>">&larr; Всички разговори</a></p>
            <h1><?php echo esc_html($conversation->title); ?></h1>
            <p>
                Започнат на <?php echo esc_html($this->format_date($conversation->created_at)); ?>
                <?php if (!empty($conversation->source_url)) : ?>
                    от <a href="<?php echo esc_url($conversation->source_url); ?>" target="_blank" rel="noopener"><?php echo esc_html($conversation->source_url); ?></a>
                <?php endif; ?>
            </p>

            <div style="max-width:800px">
                <?php foreach ($messages as $msg) :
                    $is_user = $msg['role'] === 'user';
                    ?>
                    <div style="margin:12px 0;padding:12px 16px;border-radius:8px;background:<?php echo $is_user ? '#e7f0fb' : '#fff'; ?>;border:1px solid #dcdcde">
                        <div style="font-size:12px;color:#646970;margin-bottom:6px">
                            <strong><?php echo $is_user ? 'Посетител' : 'Асистент'; ?></strong>
                            · <?php echo esc_html($this->format_date($msg['created_at'])); ?>
                        </div>
                        <div><?php echo nl2br(esc_html($msg['content'])); ?></div>
                    </div>
                <?php endforeach; ?>
            </div>

            <p>
                <a href="<?php echo esc_url($delete_url); ?>" class="button button-link-delete"
                   onclick="return confirm('Да изтрия ли този разговор?');">Изтрий разговора</a>
            </p>
        </div>
        <?php
    }

    public function handle_delete() {
        $conversation_id = isset($_GET['conversation']) ? sanitize_text_field(wp_unslash($_GET['conversation'])) : '';

        if (!current_user_can('manage_options') || !wp_is_uuid($conversation_id)) {
            wp_die('Нямате права за това действие.');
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
