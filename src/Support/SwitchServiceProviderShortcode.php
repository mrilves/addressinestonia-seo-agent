<?php

namespace AddressInEstoniaSEOAgent\Support;

final class SwitchServiceProviderShortcode
{
    public const TAG = 'aisea_switch_service_provider_page';

    private bool $rendered = false;

    public function register(): void
    {
        add_shortcode(self::TAG, [$this, 'render']);
    }

    public static function template_path(): string
    {
        return AISEA_PATH . 'templates/switch-service-provider-page.html';
    }

    /**
     * Render the maintained provider-switch page template once per request.
     *
     * A single render prevents duplicate element IDs and page-specific JSON-LD
     * if the shortcode is accidentally placed more than once in Elementor.
     */
    public function render($attributes = [], $content = null, string $tag = ''): string
    {
        if ($this->rendered) {
            return '';
        }

        $template = self::template_path();

        if (!is_readable($template)) {
            return current_user_can('manage_options')
                ? '<!-- Address in Estonia provider-switch template is unavailable. -->'
                : '';
        }

        $html = file_get_contents($template);

        if (!is_string($html) || '' === trim($html)) {
            return '';
        }

        $this->rendered = true;

        return $html;
    }
}
