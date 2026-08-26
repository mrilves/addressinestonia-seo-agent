<?php

namespace AddressInEstoniaSEOAgent\Support;

final class CompanyFormationShortcode
{
    public const TAG = 'aisea_company_formation_page';

    private bool $rendered = false;

    public function register(): void
    {
        add_shortcode(self::TAG, [$this, 'render']);
    }

    public static function template_path(): string
    {
        return AISEA_PATH . 'templates/company-formation-page.html';
    }

    /**
     * Render the maintained company-formation page template.
     *
     * The template contains a single set of page IDs and page-specific JSON-LD,
     * so it is intentionally rendered no more than once per request.
     */
    public function render($attributes = [], $content = null, string $tag = ''): string
    {
        if ($this->rendered) {
            return '';
        }

        $template = self::template_path();

        if (!is_readable($template)) {
            return current_user_can('manage_options')
                ? '<!-- Address in Estonia company formation template is unavailable. -->'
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
