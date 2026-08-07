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
            ];
        }

        $recent_content = $this->recent_content($post_types);
        $revenue_pages = $this->revenue_pages($recent_content);

        return [
            'available' => true,
            'reason' => 'Derived from local WordPress content only.',
            'post_types' => $post_type_rows,
            'revenue_pages' => $revenue_pages,
            'recent_content' => $recent_content,
        ];
    }

    private function recent_content(array $post_types): array
    {
        $rows = get_posts([
            'post_type' => $post_types ?: 'any',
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
            $content_length = strlen(trim(wp_strip_all_tags($content)));

            $items[] = [
                'id' => (int) $row->ID,
                'post_type' => (string) ($row->post_type ?? ''),
                'title' => $title ? (string) $title : '(untitled)',
                'slug' => $slug,
                'permalink' => $permalink ? (string) $permalink : '',
                'content_length' => $content_length,
                'modified' => !empty($row->post_modified_gmt) ? (string) $row->post_modified_gmt : '',
                'keywords' => $this->keyword_flags($title, $slug),
            ];
        }

        return $items;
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
