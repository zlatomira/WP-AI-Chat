<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Finds the content most relevant to a visitor's question, across the whole
 * site: posts, pages, products and any other public post type.
 *
 * Sending every page to the model on every message gets slow and expensive,
 * and eventually exceeds the model's context window. Instead we search for
 * each keyword, score the results, and send only the best matches.
 */
class WP_AI_Content_Search {

    const MAX_POSTS = 6;
    const MAX_CHARS_PER_POST = 4000;
    const MAX_KEYWORDS = 8;

    private static $stopwords = [
        // English
        'the', 'and', 'for', 'are', 'but', 'not', 'you', 'your', 'all', 'any',
        'can', 'had', 'has', 'have', 'her', 'his', 'how', 'its', 'our', 'out',
        'was', 'were', 'what', 'when', 'where', 'which', 'who', 'why', 'will',
        'with', 'about', 'this', 'that', 'there', 'their', 'them', 'they',
        'from', 'into', 'does', 'did', 'doing', 'would', 'could', 'should',
        'tell', 'know', 'please', 'want', 'need', 'some', 'more', 'most',
        'also', 'just', 'than', 'then', 'very', 'been', 'being', 'is', 'it',
        // Bulgarian
        'как', 'какво', 'какъв', 'каква', 'какви', 'кое', 'кой', 'коя', 'кои',
        'кога', 'къде', 'защо', 'колко', 'има', 'имате', 'имаш', 'няма', 'може',
        'мога', 'можете', 'искам', 'искате', 'трябва', 'това', 'този', 'тази',
        'тези', 'тук', 'там', 'вие', 'вас', 'ваш', 'ваша', 'ваше', 'ваши', 'нас',
        'наш', 'наша', 'наше', 'наши', 'мен', 'мене', 'той', 'тя', 'те', 'то',
        'ние', 'аз', 'ти', 'за', 'на', 'от', 'до', 'по', 'със', 'във', 'при',
        'след', 'преди', 'над', 'под', 'между', 'около', 'както', 'също', 'още',
        'само', 'много', 'малко', 'дали', 'ако', 'или', 'но', 'че', 'да', 'не',
        'ли', 'се', 'си', 'ще', 'бъде', 'беше', 'са', 'съм', 'сте', 'сме', 'е',
        'моля', 'кажете', 'кажи', 'знаете', 'някой', 'някоя', 'нещо', 'всичко',
        'всички', 'нужно', 'здравейте', 'здрасти', 'благодаря',
    ];

    /**
     * Common Bulgarian endings, longest first. Removing them turns "цените"
     * into "цен", so the search also finds "цена" and "цени".
     */
    private static $bg_suffixes = [
        'ията', 'ието', 'ите', 'ата', 'ото', 'ове', 'ища', 'ия', 'ът',
        'ят', 'та', 'то', 'те', 'ни', 'на', 'но', 'ен', 'ки', 'ка', 'а', 'я',
        'и', 'о', 'е', 'у',
    ];

    /**
     * Build the text context for the model.
     */
    public static function get_context($query) {
        $posts = self::find_relevant_posts($query);

        if (empty($posts)) {
            return '';
        }

        $context = '';

        foreach ($posts as $post) {
            $type = get_post_type_object($post->post_type);
            $terms = self::get_term_names($post);
            $extra = self::get_extra_details($post);

            $context .= sprintf(
                "Title: %s\nType: %s\nURL: %s\n%s%sPublished: %s\nContent:\n%s\n\n---\n\n",
                $post->post_title,
                $type ? $type->labels->singular_name : $post->post_type,
                get_permalink($post),
                $terms !== '' ? 'Categories/tags: ' . $terms . "\n" : '',
                $extra,
                get_the_date('Y-m-d', $post),
                self::clean_content($post->post_excerpt . "\n\n" . $post->post_content)
            );
        }

        return $context;
    }

    /**
     * Every public content type except media attachments: posts, pages,
     * WooCommerce products, portfolio items, events and so on.
     *
     * @return string[]
     */
    public static function get_post_types() {
        $types = get_post_types(['public' => true], 'names');
        unset($types['attachment']);

        return (array) apply_filters('wp_ai_assistant_post_types', array_values($types));
    }

    /**
     * @return WP_Post[]
     */
    public static function find_relevant_posts($query) {
        $post_types = self::get_post_types();
        $keywords = self::extract_keywords($query);
        $scores = [];

        foreach ($keywords as $keyword) {
            $ids = get_posts([
                'post_type' => $post_types,
                'post_status' => 'publish',
                'has_password' => false,
                's' => $keyword,
                'fields' => 'ids',
                'posts_per_page' => 20,
                'no_found_rows' => true,
                'suppress_filters' => false,
            ]);

            foreach ($ids as $id) {
                $scores[$id] = ($scores[$id] ?? 0) + 1;
            }
        }

        if (empty($scores)) {
            // Nothing matched: fall back to the most recent content.
            return get_posts([
                'post_type' => $post_types,
                'post_status' => 'publish',
                'has_password' => false,
                'posts_per_page' => self::MAX_POSTS,
                'orderby' => 'modified',
                'order' => 'DESC',
            ]);
        }

        // Bonus points for keywords appearing in the title.
        foreach (array_keys($scores) as $id) {
            $title = mb_strtolower(get_the_title($id));

            foreach ($keywords as $keyword) {
                if (mb_strpos($title, $keyword) !== false) {
                    $scores[$id] += 2;
                }
            }
        }

        arsort($scores);
        $top_ids = array_slice(array_keys($scores), 0, self::MAX_POSTS);

        return get_posts([
            'post_type' => $post_types,
            'post__in' => $top_ids,
            'orderby' => 'post__in',
            'posts_per_page' => self::MAX_POSTS,
        ]);
    }

    private static function extract_keywords($text) {
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY);

        $words = array_filter($words, function ($word) {
            return mb_strlen($word) >= 3 && !in_array($word, self::$stopwords, true);
        });

        $words = array_map(function ($word) {
            return self::stem($word);
        }, $words);

        return array_slice(array_values(array_unique($words)), 0, self::MAX_KEYWORDS);
    }

    /**
     * Strip one Bulgarian ending so different forms of a word match.
     * The search uses LIKE '%word%', so a shorter stem finds all forms.
     */
    private static function stem($word) {
        if (!preg_match('/\p{Cyrillic}/u', $word) || mb_strlen($word) < 5) {
            return $word;
        }

        foreach (self::$bg_suffixes as $suffix) {
            $length = mb_strlen($suffix);

            if (mb_substr($word, -$length) === $suffix && mb_strlen($word) - $length >= 4) {
                return mb_substr($word, 0, -$length);
            }
        }

        return $word;
    }

    /**
     * Category, tag and other taxonomy names of the post (e.g. product categories).
     */
    private static function get_term_names($post) {
        $names = [];

        foreach (get_object_taxonomies($post->post_type, 'objects') as $taxonomy) {
            if (!$taxonomy->public || $taxonomy->name === 'post_format') {
                continue;
            }

            $terms = get_the_terms($post, $taxonomy->name);

            if (is_array($terms)) {
                $names = array_merge($names, wp_list_pluck($terms, 'name'));
            }
        }

        return implode(', ', array_slice(array_unique($names), 0, 15));
    }

    /**
     * Facts that are not in the text, such as the price of a WooCommerce product.
     */
    private static function get_extra_details($post) {
        $details = '';

        if ($post->post_type === 'product' && function_exists('wc_get_product')) {
            $product = wc_get_product($post->ID);

            if ($product) {
                $price = html_entity_decode(wp_strip_all_tags($product->get_price_html()), ENT_QUOTES, 'UTF-8');

                if (trim($price) !== '') {
                    $details .= 'Price: ' . trim($price) . "\n";
                }

                $details .= 'In stock: ' . ($product->is_in_stock() ? 'yes' : 'no') . "\n";
            }
        }

        return (string) apply_filters('wp_ai_assistant_post_details', $details, $post);
    }

    private static function clean_content($content) {
        // Avoid apply_filters('the_content'): other plugins (and this widget)
        // hook into it and it is slow. Strip shortcodes and HTML instead.
        $content = strip_shortcodes($content);
        $content = wp_strip_all_tags($content);
        $content = html_entity_decode($content, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $content = preg_replace('/\s+/u', ' ', $content);
        $content = trim($content);

        if (mb_strlen($content) > self::MAX_CHARS_PER_POST) {
            $content = mb_substr($content, 0, self::MAX_CHARS_PER_POST) . '…';
        }

        return $content;
    }
}
