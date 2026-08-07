<?php

namespace AddressInEstoniaSEOAgent\Support;

final class CrawlAudit
{
    private ContentInventory $inventory;

    public function __construct(ContentInventory $inventory)
    {
        $this->inventory = $inventory;
    }

    public function build(): array
    {
        $inventory = $this->inventory->build();
        $content = $inventory['recent_content'] ?? [];

        if (empty($inventory['available']) || !is_array($content)) {
            return [
                'available' => false,
                'summary' => 'WordPress content APIs are not available for crawl auditing.',
                'issues' => [],
                'rows' => [],
                'risk_level' => 'unknown',
            ];
        }

        $title_counts = [];
        foreach ($content as $item) {
            $title = strtolower(trim((string) ($item['title'] ?? '')));
            if ('' === $title) {
                continue;
            }

            if (!isset($title_counts[$title])) {
                $title_counts[$title] = 0;
            }

            $title_counts[$title]++;
        }

        $rows = [];
        $issues = [
            'missing_title' => 0,
            'thin_content' => 0,
            'duplicate_title' => 0,
            'noindex_signal' => 0,
        ];

        foreach ($content as $item) {
            $title = trim((string) ($item['title'] ?? ''));
            $slug = (string) ($item['slug'] ?? '');
            $permalink = (string) ($item['permalink'] ?? '');
            $content_length = (int) ($item['content_length'] ?? 0);
            $keywords = isset($item['keywords']) && is_array($item['keywords']) ? $item['keywords'] : [];
            $flags = [];

            if ('' === $title || '(untitled)' === strtolower($title)) {
                $issues['missing_title']++;
                $flags[] = 'missing-title';
            }

            if ($content_length > 0 && $content_length < 250) {
                $issues['thin_content']++;
                $flags[] = 'thin-content';
            }

            $normalized_title = strtolower($title);
            if ('' !== $normalized_title && !empty($title_counts[$normalized_title]) && $title_counts[$normalized_title] > 1) {
                $issues['duplicate_title']++;
                $flags[] = 'duplicate-title';
            }

            if ($this->looks_noindex((int) ($item['id'] ?? 0))) {
                $issues['noindex_signal']++;
                $flags[] = 'noindex-signal';
            }

            $rows[] = [
                'id' => (int) ($item['id'] ?? 0),
                'title' => $title,
                'slug' => $slug,
                'permalink' => $permalink,
                'content_length' => $content_length,
                'keywords' => $keywords,
                'flags' => $flags,
            ];
        }

        $risk_level = 'low';
        if ($issues['missing_title'] > 0 || $issues['duplicate_title'] > 5 || $issues['thin_content'] > 10) {
            $risk_level = 'medium';
        }
        if ($issues['noindex_signal'] > 0 && ($issues['thin_content'] > 10 || $issues['duplicate_title'] > 5)) {
            $risk_level = 'high';
        }

        return [
            'available' => true,
            'summary' => 'Local crawl audit is based on published WordPress content and lightweight SEO heuristics only.',
            'issues' => $issues,
            'rows' => $rows,
            'risk_level' => $risk_level,
        ];
    }

    private function looks_noindex(int $post_id): bool
    {
        if ($post_id < 1 || !function_exists('get_post_meta')) {
            return false;
        }

        $meta_keys = [
            '_yoast_wpseo_meta-robots-noindex',
            'rank_math_robots',
            '_rank_math_robots',
        ];

        foreach ($meta_keys as $meta_key) {
            $value = get_post_meta($post_id, $meta_key, true);
            if (is_array($value)) {
                $value = implode(',', $value);
            }

            $value = strtolower(trim((string) $value));
            if ('' === $value) {
                continue;
            }

            if ('1' === $value || 'noindex' === $value || false !== strpos($value, 'noindex')) {
                return true;
            }
        }

        return false;
    }
}
