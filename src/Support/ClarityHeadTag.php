<?php

namespace AddressInEstoniaSEOAgent\Support;

final class ClarityHeadTag
{
    public const DEFAULT_PROJECT_ID = 'y89zzcivhx';

    public function register(): void
    {
        add_action('wp_head', [$this, 'render'], PHP_INT_MAX);
    }

    public function render(): void
    {
        if (is_admin()) {
            return;
        }

        $settings = Options::get_settings();

        if (empty($settings['clarity_head_enabled'])) {
            return;
        }

        $project_id = (string) ($settings['clarity_project_id'] ?? '');

        if (!self::is_valid_project_id($project_id)) {
            return;
        }

        $encoded_project_id = wp_json_encode(
            $project_id,
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        );

        if (!is_string($encoded_project_id)) {
            return;
        }

        $script = sprintf(
            <<<'JS'
(function(c,l,a,r,i,t,y){
    if (c.__aiseaClarityHeadTagLoaded || c[a] || l.querySelector('script[src*="clarity.ms/tag/"]')) {
        return;
    }
    c.__aiseaClarityHeadTagLoaded = true;
    c[a] = c[a] || function(){(c[a].q = c[a].q || []).push(arguments)};
    t = l.createElement(r);
    t.async = 1;
    t.src = 'https://www.clarity.ms/tag/' + i;
    y = l.getElementsByTagName(r)[0];
    y.parentNode.insertBefore(t,y);
})(window, document, 'clarity', 'script', %s);
JS,
            $encoded_project_id
        );

        wp_print_inline_script_tag($script, ['id' => 'aisea-clarity-head-tag']);
    }

    public static function is_valid_project_id(string $project_id): bool
    {
        return 1 === preg_match('/^[A-Za-z0-9_-]{4,64}$/', $project_id);
    }
}
