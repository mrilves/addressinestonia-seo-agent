<?php

namespace AddressInEstoniaSEOAgent\Support;

final class ContentInventory
{
    public function build(): array
    {
        if (!function_exists('get_post_types') || !function_exists('get_posts')) {
            return [
                'available' => false,
                'reason' => 'WordPress content APIs are not available in the current runtime.',
                'post_types' => [],
                'revenue_pages' => [],
                'recent_content' => [],
            ];
        }

        $post_types = get_post_types(['public' => true], 'names');
        $post_types = is_array($post_types) ? $post_types : [];
        $post_types = array_values(array_filter($post_types, static function ($post_type) {
            return !in_array($post_type, ['attachment', 'nav_menu_item', 'revision'], true);
        }));

        $analysis_post_types = array_values(array_intersect($post_types, ['post', 'page', 'product']));
        $post_type_rows = [];
        foreach ($post_types as $post_type) {
            $counts = wp_count_posts($post_type);
            $counts = is_object($counts) ? get_object_vars($counts) : [];

            $post_type_rows[] = [
                'key' => $post_type,
                'label' => $this->label_from_key($post_type),
                'publish' => (int) ($counts['publish'] ?? 0),
                'draft' => (int) ($counts['draft'] ?? 0),
                'pending' => (int) ($counts['pending'] ?? 0),
                'private' => (int) ($counts['private'] ?? 0),
                'total' => (int) array_sum(array_map('intval', $counts)),
                'included_in_analysis' => in_array($post_type, $analysis_post_types, true),
            ];
        }

        // Builder libraries, reusable templates, email templates, and other
        // public utility post types can be queryable without representing
        // customer-facing business pages. Keep their counts visible, but do
        // not let them inflate revenue-page coverage or crawl heuristics.
        $recent_content = $this->recent_content($analysis_post_types);
        $revenue_pages = $this->revenue_pages($recent_content);

        return [
            'available' => true,
            'reason' => 'Derived from local WordPress content only.',
            'post_types' => $post_type_rows,
            'analysis_post_types' => $analysis_post_types,
            'excluded_post_types' => array_values(array_diff($post_types, $analysis_post_types)),
            'revenue_pages' => $revenue_pages,
            'recent_content' => $recent_content,
        ];
    }

    private function recent_content(array $post_types): array
    {
        if (empty($post_types)) {
            return [];
        }

        $rows = get_posts([
            'post_type' => $post_types,
            'post_status' => 'publish',
            'posts_per_page' => 200,
            'orderby' => 'modified',
            'order' => 'DESC',
            'fields' => 'all',
        ]);

        $rows = is_array($rows) ? $rows : [];
        $items = [];

        foreach ($rows as $row) {
            if (!is_object($row) || empty($row->ID)) {
                continue;
            }

            $title = get_the_title($row->ID);
            $permalink = get_permalink($row->ID);
            $slug = !empty($row->post_name) ? (string) $row->post_name : '';
            $content = isset($row->post_content) ? (string) $row->post_content : '';
            $analysis_content = $this->content_for_analysis($content);
            $visible_content = preg_replace('/\s+/', ' ', wp_strip_all_tags($analysis_content['content']));
            $content_length = strlen(trim(is_string($visible_content) ? $visible_content : ''));

            $items[] = [
                'id' => (int) $row->ID,
                'post_type' => (string) ($row->post_type ?? ''),
                'title' => $title ? (string) $title : '(untitled)',
                'slug' => $slug,
                'permalink' => $permalink ? (string) $permalink : '',
                'content_length' => $content_length,
                'content_source' => $analysis_content['source'],
                'modified' => !empty($row->post_modified_gmt) ? (string) $row->post_modified_gmt : '',
                'keywords' => $this->keyword_flags($title, $slug),
            ];
        }

        return $items;
    }

    /**
     * Expand only plugin-owned, static page shortcodes for local analysis.
     *
     * Calling do_shortcode() here would execute arbitrary third-party code and
     * could create side effects while a read-only report is being built. The
     * explicit template lookup keeps inventory reads deterministic and local.
     */
    private function content_for_analysis(string $content): array
    {
        $templates = [
            [
                'tag' => CompanyFormationShortcode::TAG,
                'path' => CompanyFormationShortcode::template_path(),
                'label' => 'aisea company-formation template',
            ],
            [
                'tag' => SwitchServiceProviderShortcode::TAG,
                'path' => SwitchServiceProviderShortcode::template_path(),
                'label' => 'aisea provider-switch template',
            ],
        ];

        $expanded = [];
        $sources = [];
        $warnings = [];

        foreach ($templates as $template) {
            if (false === stripos($content, '[' . $template['tag'])) {
                continue;
            }

            if (!is_readable($template['path'])) {
                $warnings[] = $template['label'] . ' unavailable';
                continue;
            }

            $template_html = file_get_contents($template['path']);
            if (!is_string($template_html) || '' === trim($template_html)) {
                $warnings[] = $template['label'] . ' empty';
                continue;
            }

            $template_html = preg_replace('/<(style|script)\b[^>]*>.*?<\/\1>/is', ' ', $template_html);
            $template_html = preg_replace('/<!--.*?-->/s', ' ', is_string($template_html) ? $template_html : '');
            $expanded[] = is_string($template_html) ? $template_html : '';
            $sources[] = $template['label'];
        }

        if (empty($sources)) {
            return [
                'content' => $content,
                'source' => empty($warnings)
                    ? 'stored-content'
                    : 'stored-content; ' . implode('; ', $warnings),
            ];
        }

        return [
            'content' => $content . ' ' . implode(' ', $expanded),
            'source' => 'stored-content + ' . implode(' + ', $sources)
                . (empty($warnings) ? '' : '; ' . implode('; ', $warnings)),
        ];
    }

    private function revenue_pages(array $recent_content): array
    {
        $signals = [
            'pricing' => ['pricing', 'price', 'packages', 'package', 'plans', 'fees'],
            'checkout' => ['checkout', 'cart', 'order', 'payment'],
            'contact' => ['contact', 'book', 'call', 'enquiry', 'inquiry', 'support'],
            'service' => ['service', 'legal address', 'contact person', 'virtual office'],
            'trust' => ['about', 'reviews', 'testimonials', 'trust'],
        ];

        $matches = [];
        foreach ($signals as $signal => $needles) {
            $matches[$signal] = [];
            foreach ($recent_content as $item) {
                $haystack = strtolower(($item['title'] ?? '') . ' ' . ($item['slug'] ?? ''));
                foreach ($needles as $needle) {
                    if (false !== strpos($haystack, strtolower($needle))) {
                        $matches[$signal][] = [
                            'id' => $item['id'],
                            'title' => $item['title'],
                            'permalink' => $item['permalink'],
                        ];
                        break;
                    }
                }
            }
        }

        return $matches;
    }

    private function keyword_flags($title, $slug): array
    {
        $haystack = strtolower((string) $title . ' ' . (string) $slug);
        $flags = [];

        foreach (['pricing', 'checkout', 'contact', 'service', 'trust', 'faq'] as $keyword) {
            if (false !== strpos($haystack, $keyword)) {
                $flags[] = $keyword;
            }
        }

        return $flags;
    }

    private function label_from_key(string $key): string
    {
        $label = str_replace(['-', '_'], ' ', $key);

        return ucwords($label);
    }
}
