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
            if (!$this->is_auditable_content($item)) {
                continue;
            }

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

                if ($this->is_revenue_discovery_page($item)) {
                    $flags[] = 'noindex-revenue-page';
                }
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

        $blocking_rows = array_values(array_filter($rows, static function (array $row): bool {
            return in_array('missing-title', (array) ($row['flags'] ?? []), true)
                || in_array('noindex-revenue-page', (array) ($row['flags'] ?? []), true);
        }));

        // Thin content, duplicate titles, and noindex signals are useful review
        // prompts, but they are not individually proof of a crawl failure. In
        // particular, checkout/cart and template-driven pages are often
        // intentionally noindex or contain little editor text. Only concrete
        // discovery-page failures block the Phase 0 evidence gate.
        $risk_level = 'low';
        if (!empty($blocking_rows)) {
            $risk_level = 'high';
        } elseif ($issues['duplicate_title'] > 0 || $issues['thin_content'] > 0 || $issues['noindex_signal'] > 0) {
            $risk_level = 'medium';
        }

        return [
            'available' => true,
            'summary' => 'Local crawl audit is based on standard public content types and lightweight SEO heuristics only. Review signals do not prove a crawl failure.',
            'issues' => $issues,
            'rows' => $rows,
            'blocking_rows' => $blocking_rows,
            'risk_level' => $risk_level,
        ];
    }

    private function is_auditable_content(array $item): bool
    {
        return in_array((string) ($item['post_type'] ?? ''), ['post', 'page', 'product'], true);
    }

    private function is_revenue_discovery_page(array $item): bool
    {
        $haystack = strtolower((string) ($item['title'] ?? '') . ' ' . (string) ($item['slug'] ?? ''));

        // Do not use a generic "service" match here: it incorrectly treats
        // utility pages such as "Terms of service" as revenue discovery pages.
        // This list intentionally favours precise service and offer phrases.
        foreach ([
            'pricing',
            'package',
            'legal address',
            'legal-address',
            'contact person',
            'contact-person',
            'virtual office',
            'virtual-office',
            'company formation',
            'company-formation',
            'annual report',
            'annual-report',
            'liquidation',
        ] as $needle) {
            if (false !== strpos($haystack, $needle)) {
                return true;
            }
        }

        return false;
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
