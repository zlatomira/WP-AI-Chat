<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Finds the posts most relevant to a visitor's question.
 *
 * Sending every post to the model on every message gets slow and expensive,
 * and eventually exceeds the model's context window. Instead we search for
 * each keyword, score the posts, and send only the best matches.
 */
class WP_AI_Content_Search {

    const MAX_POSTS = 5;
    const MAX_CHARS_PER_POST = 4000;
    const MAX_KEYWORDS = 8;

    private static $stopwords = [
        'the', 'and', 'for', 'are', 'but', 'not', 'you', 'your', 'all', 'any',
        'can', 'had', 'has', 'have', 'her', 'his', 'how', 'its', 'our', 'out',
        'was', 'were', 'what', 'when', 'where', 'which', 'who', 'why', 'will',
        'with', 'about', 'this', 'that', 'there', 'their', 'them', 'they',
        'from', 'into', 'does', 'did', 'doing', 'would', 'could', 'should',
        'tell', 'know', 'please', 'want', 'need', 'some', 'more', 'most',
        'also', 'just', 'than', 'then', 'very', 'been', 'being', 'is', 'it',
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
            $categories = wp_list_pluck(get_the_category($post->ID), 'name');

            $context .= sprintf(
                "Title: %s\nURL: %s\nCategories: %s\nPublished: %s\nContent:\n%s\n\n---\n\n",
                $post->post_title,
                get_permalink($post),
                implode(', ', $categories),
                get_the_date('Y-m-d', $post),
                self::clean_content($post->post_content)
            );
        }

        return $context;
    }

    /**
     * @return WP_Post[]
     */
    public static function find_relevant_posts($query) {
        $post_types = apply_filters('wp_ai_assistant_post_types', ['post']);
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
            ]);

            foreach ($ids as $id) {
                $scores[$id] = ($scores[$id] ?? 0) + 1;
            }
        }

        if (empty($scores)) {
            // Nothing matched: fall back to the most recent posts.
            return get_posts([
                'post_type' => $post_types,
                'post_status' => 'publish',
                'has_password' => false,
                'posts_per_page' => self::MAX_POSTS,
                'orderby' => 'date',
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

        return array_slice(array_values(array_unique($words)), 0, self::MAX_KEYWORDS);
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
