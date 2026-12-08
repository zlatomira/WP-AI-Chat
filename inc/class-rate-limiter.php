<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Simple fixed-window rate limiter backed by transients.
 *
 * The chat endpoint is public and every message costs money, so we limit
 * how many messages a single IP address can send.
 */
class WP_AI_Rate_Limiter {

    /**
     * @return bool True if the request is allowed.
     */
    public static function hit($bucket, $limit, $window_seconds) {
        $key = 'wpai_rl_' . md5($bucket);
        $now = time();
        $data = get_transient($key);

        if (!is_array($data) || $data['reset'] <= $now) {
            $data = ['count' => 0, 'reset' => $now + $window_seconds];
        }

        if ($data['count'] >= $limit) {
            return false;
        }

        $data['count']++;
        set_transient($key, $data, max(1, $data['reset'] - $now));

        return true;
    }

    public static function client_ip() {
        // REMOTE_ADDR only: X-Forwarded-For can be spoofed by the client.
        // If the site is behind a proxy/CDN, use the filter to return the real IP.
        $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';

        return (string) apply_filters('wp_ai_assistant_client_ip', $ip);
    }
}
