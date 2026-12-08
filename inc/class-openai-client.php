<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Thin wrapper around the OpenAI Responses API.
 *
 * API key: define WP_AI_ASSISTANT_OPENAI_KEY in wp-config.php (recommended),
 * or enter it under AI Assistant → Settings.
 */
class WP_AI_Assistant_OpenAI {

    const API_URL = 'https://api.openai.com/v1/responses';
    const DEFAULT_MODEL = 'gpt-6-luna';

    public static function get_api_key() {
        if (defined('WP_AI_ASSISTANT_OPENAI_KEY') && WP_AI_ASSISTANT_OPENAI_KEY) {
            return (string) WP_AI_ASSISTANT_OPENAI_KEY;
        }

        return trim((string) get_option('wp_ai_assistant_api_key', ''));
    }

    public static function get_model() {
        $model = trim((string) get_option('wp_ai_assistant_model', ''));

        return $model !== '' ? $model : self::DEFAULT_MODEL;
    }

    /**
     * Send a request and return the reply text, or a WP_Error.
     *
     * @param string $instructions System instructions.
     * @param array  $input        List of ['role' => ..., 'content' => ...].
     * @return string|WP_Error
     */
    public static function create_response($instructions, array $input) {
        $api_key = self::get_api_key();

        if ($api_key === '') {
            return new WP_Error('missing_api_key', 'OpenAI API key is not configured.');
        }

        $response = wp_remote_post(self::API_URL, [
            'headers' => [
                'Authorization' => 'Bearer ' . $api_key,
                'Content-Type' => 'application/json',
            ],
            'body' => wp_json_encode([
                'model' => self::get_model(),
                'instructions' => $instructions,
                'input' => $input,
                'max_output_tokens' => (int) apply_filters('wp_ai_assistant_max_output_tokens', 1200),
                'store' => false,
            ]),
            'timeout' => 60,
        ]);

        if (is_wp_error($response)) {
            return new WP_Error('openai_connection_error', $response->get_error_message());
        }

        $status_code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($status_code < 200 || $status_code >= 300 || !is_array($body)) {
            return new WP_Error(
                'openai_api_error',
                sprintf(
                    'OpenAI API error (HTTP %d): %s',
                    $status_code,
                    $body['error']['message'] ?? 'unknown error'
                )
            );
        }

        $reply = '';

        foreach ($body['output'] ?? [] as $output) {
            if (($output['type'] ?? '') !== 'message') {
                continue;
            }

            foreach ($output['content'] ?? [] as $content) {
                if (($content['type'] ?? '') === 'output_text' && isset($content['text'])) {
                    $reply .= $content['text'];
                }
            }
        }

        $reply = trim($reply);

        if ($reply === '') {
            return new WP_Error(
                'empty_ai_response',
                'OpenAI returned an empty response (status: ' . ($body['status'] ?? 'unknown') . ').'
            );
        }

        return $reply;
    }
}
