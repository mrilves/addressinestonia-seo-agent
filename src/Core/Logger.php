<?php

namespace AddressInEstoniaSEOAgent\Core;

use AddressInEstoniaSEOAgent\Support\Options;

final class Logger
{
    private const OPTION_KEY = 'aisea_log_entries';
    private const MAX_ENTRIES = 100;

    public function log(string $message, array $context = []): void
    {
        $entry = [
            'time' => gmdate('c'),
            'message' => $message,
            'context' => $context,
        ];

        $entries = Options::get_option(self::OPTION_KEY, []);
        if (!is_array($entries)) {
            $entries = [];
        }

        $entries[] = $entry;
        $entries = array_slice($entries, -self::MAX_ENTRIES);

        Options::update_option(self::OPTION_KEY, $entries, false);

        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('[AISEA] ' . $message . ' ' . wp_json_encode($context));
        }
    }

    public function get_entries(): array
    {
        $entries = Options::get_option(self::OPTION_KEY, []);

        return is_array($entries) ? $entries : [];
    }
}
