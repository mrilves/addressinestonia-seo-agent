<?php

namespace AddressInEstoniaSEOAgent\Support;

/**
 * A deliberately small crawler for public URLs on this WordPress site's own
 * host. It can run manually or on the plugin's weekly read-only schedule. It
 * never follows off-site URLs, sends authentication, or makes site changes.
 */
final class CrawlLiteAudit
{
    private const SNAPSHOT_KEY = 'crawl-lite';
    private const MAX_URLS = 100;
    private const MAX_SITEMAPS = 12;
    private const RESPONSE_LIMIT = 524288;

    private ConnectorSnapshotRepository $snapshots;

    public function __construct(?ConnectorSnapshotRepository $snapshots = null)
    {
        $this->snapshots = $snapshots ?: new ConnectorSnapshotRepository();
    }

    public function summary(): array
    {
        $latest = $this->snapshots->latest(self::SNAPSHOT_KEY);

        return [
            'status' => (string) ($latest['status'] ?? 'not-run'),
            'latest' => $latest,
            'snapshot_count' => count($this->snapshots->get(self::SNAPSHOT_KEY)),
            'mode' => 'manual or weekly read-only same-origin crawl',
            'limits' => [
                'maximum_urls' => self::MAX_URLS,
                'maximum_sitemaps' => self::MAX_SITEMAPS,
                'response_limit_bytes' => self::RESPONSE_LIMIT,
            ],
            'next_step' => empty($latest)
                ? 'Run the first manual crawl or wait for the weekly read-only schedule. Only public URLs on this site’s own host are requested.'
                : 'Review the saved findings before deciding whether any separate, manual technical fix is worth approval.',
        ];
    }

    public function run(): array
    {
        if (!function_exists('home_url') || !function_exists('wp_remote_get')) {
            return $this->save([
                'status' => 'unavailable',
                'summary' => 'WordPress HTTP functions are unavailable in the current runtime.',
            ]);
        }

        $origin = $this->origin();
        if (empty($origin['url']) || empty($origin['host'])) {
            return $this->save([
                'status' => 'invalid-origin',
                'summary' => 'The configured WordPress site URL could not be validated for a same-origin crawl.',
            ]);
        }

        $robots = $this->read_robots($origin);
        $sitemaps = $this->discover_sitemaps($origin, $robots);
        $urls = $this->discover_urls($origin, $sitemaps);
        if (empty($urls)) {
            $urls = [$origin['url']];
        }

        $rows = [];
        foreach (array_slice($urls, 0, self::MAX_URLS) as $url) {
            if ($this->disallowed_by_robots($url, $origin, $robots['disallow'] ?? [])) {
                $rows[] = [
                    'url' => $url,
                    'status_code' => 0,
                    'title' => '',
                    'flags' => ['robots-disallowed'],
                    'internal_links' => 0,
                ];
                continue;
            }

            $rows[] = $this->crawl_url($url, $origin);
        }

        $issues = $this->issue_totals($rows);
        $status = empty($rows) ? 'no-pages-found' : 'available';

        return $this->save([
            'status' => $status,
            'summary' => 'Same-origin audit completed from robots.txt and public sitemap hints. Findings are review signals, not automatic SEO changes.',
            'mode' => 'manual or weekly read-only same-origin crawl',
            'captured_at' => gmdate('c'),
            'origin' => $origin['url'],
            'robots' => [
                'status' => (string) ($robots['status'] ?? 'not-found'),
                'sitemap_count' => count($sitemaps),
                'disallow_count' => count((array) ($robots['disallow'] ?? [])),
            ],
            'limits' => [
                'maximum_urls' => self::MAX_URLS,
                'maximum_sitemaps' => self::MAX_SITEMAPS,
                'response_limit_bytes' => self::RESPONSE_LIMIT,
            ],
            'audited_url_count' => count($rows),
            'discovered_url_count' => count($urls),
            'issues' => $issues,
            'risk_level' => $this->risk_level($issues),
            'rows' => $rows,
            'limitations' => [
                'The crawl runs after an administrator starts it or on the plugin’s weekly read-only schedule.',
                'Only public URLs with the exact WordPress site host are requested; redirects are not followed.',
                'It reads up to 100 sitemap-discovered pages and does not authenticate, submit forms, or change WordPress, Search Console, GA4, or checkout settings.',
                'Robots and sitemap files are discovery hints; a finding requires human review before any technical or content action.',
            ],
        ]);
    }

    private function origin(): array
    {
        $url = home_url('/');
        $parts = wp_parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));

        if (!in_array($scheme, ['http', 'https'], true) || '' === $host || !empty($parts['user']) || !empty($parts['pass'])) {
            return [];
        }

        return [
            'url' => rtrim($scheme . '://' . $host . (!empty($parts['port']) ? ':' . (int) $parts['port'] : ''), '/') . '/',
            'scheme' => $scheme,
            'host' => $host,
        ];
    }

    private function request(string $url): array
    {
        $response = wp_remote_get($url, [
            'timeout' => 12,
            'redirection' => 0,
            'limit_response_size' => self::RESPONSE_LIMIT,
            'headers' => [
                'User-Agent' => 'AddressInEstoniaSEOAgent-CrawlLite/1.0 (+local WordPress audit)',
                'Accept' => 'text/html,application/xhtml+xml,application/xml,text/xml,text/plain;q=0.9,*/*;q=0.1',
            ],
        ]);

        if (function_exists('is_wp_error') && is_wp_error($response)) {
            return ['status_code' => 0, 'body' => '', 'error' => 'request-failed'];
        }

        return [
            'status_code' => function_exists('wp_remote_retrieve_response_code') ? (int) wp_remote_retrieve_response_code($response) : 0,
            'body' => function_exists('wp_remote_retrieve_body') ? (string) wp_remote_retrieve_body($response) : '',
            'error' => '',
        ];
    }

    private function read_robots(array $origin): array
    {
        $response = $this->request($origin['url'] . 'robots.txt');
        if (200 !== (int) $response['status_code']) {
            return ['status' => 'not-found', 'sitemaps' => [], 'disallow' => []];
        }

        $sitemaps = [];
        $disallow = [];
        $in_global_group = false;
        foreach (preg_split('/\r?\n/', (string) $response['body']) ?: [] as $line) {
            $line = trim((string) preg_replace('/\s+#.*$/', '', $line));
            if ('' === $line || false === strpos($line, ':')) {
                continue;
            }
            [$name, $value] = array_map('trim', explode(':', $line, 2));
            $name = strtolower($name);
            if ('user-agent' === $name) {
                $in_global_group = '*' === $value;
            } elseif ('sitemap' === $name && '' !== $value && $this->same_origin_url($value, $origin)) {
                $sitemaps[] = $value;
            } elseif ('disallow' === $name && $in_global_group && '' !== $value && '/' === $value[0]) {
                $disallow[] = $value;
            }
        }

        return [
            'status' => 'available',
            'sitemaps' => array_values(array_unique($sitemaps)),
            'disallow' => array_values(array_unique($disallow)),
        ];
    }

    private function discover_sitemaps(array $origin, array $robots): array
    {
        $candidates = array_merge(
            (array) ($robots['sitemaps'] ?? []),
            [$origin['url'] . 'sitemap_index.xml', $origin['url'] . 'sitemap.xml']
        );
        $sitemaps = [];

        foreach ($candidates as $candidate) {
            if (!$this->same_origin_url((string) $candidate, $origin) || in_array($candidate, $sitemaps, true)) {
                continue;
            }
            $response = $this->request((string) $candidate);
            if (200 !== (int) $response['status_code'] || '' === trim((string) $response['body'])) {
                continue;
            }
            $sitemaps[] = (string) $candidate;
            if (count($sitemaps) >= self::MAX_SITEMAPS) {
                break;
            }
        }

        return $sitemaps;
    }

    private function discover_urls(array $origin, array $sitemaps): array
    {
        $urls = [];
        $visited_sitemaps = [];
        $queue = $sitemaps;

        while (!empty($queue) && count($visited_sitemaps) < self::MAX_SITEMAPS && count($urls) < self::MAX_URLS) {
            $sitemap = array_shift($queue);
            if (!is_string($sitemap) || isset($visited_sitemaps[$sitemap])) {
                continue;
            }
            $visited_sitemaps[$sitemap] = true;
            $response = $this->request($sitemap);
            if (200 !== (int) $response['status_code']) {
                continue;
            }

            $locations = $this->xml_locations((string) $response['body']);
            $is_index = false !== stripos((string) $response['body'], '<sitemapindex');
            foreach ($locations as $location) {
                if (!$this->same_origin_url($location, $origin)) {
                    continue;
                }
                if ($is_index) {
                    if (count($queue) + count($visited_sitemaps) < self::MAX_SITEMAPS) {
                        $queue[] = $location;
                    }
                } elseif (!in_array($location, $urls, true)) {
                    $urls[] = $location;
                    if (count($urls) >= self::MAX_URLS) {
                        break;
                    }
                }
            }
        }

        return $urls;
    }

    private function xml_locations(string $xml): array
    {
        preg_match_all('#<loc>\s*(.*?)\s*</loc>#is', $xml, $matches);
        $locations = [];
        foreach ((array) ($matches[1] ?? []) as $location) {
            $location = trim(html_entity_decode(strip_tags((string) $location), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ('' !== $location) {
                $locations[] = $location;
            }
        }

        return array_values(array_unique($locations));
    }

    private function crawl_url(string $url, array $origin): array
    {
        $response = $this->request($url);
        $status = (int) $response['status_code'];
        $html = (string) $response['body'];
        $flags = [];
        if ($status >= 400 || 0 === $status) {
            $flags[] = 'http-error';
        }
        if ($status >= 300 && $status < 400) {
            $flags[] = 'redirect';
        }

        $title = $this->tag_value($html, 'title');
        $description = $this->meta_value($html, 'description');
        $robots = strtolower($this->meta_value($html, 'robots'));
        $canonical = $this->link_value($html, 'canonical');
        $h1_count = preg_match_all('#<h1\b[^>]*>#i', $html, $unused);
        $without_dynamic_content = preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', ' ', $html);
        $text = trim((string) preg_replace('/\s+/', ' ', wp_strip_all_tags((string) $without_dynamic_content)));
        $internal_links = $this->internal_link_count($html, $origin);

        if ($status >= 200 && $status < 300) {
            if ('' === $title) {
                $flags[] = 'missing-title';
            }
            if ('' === $description) {
                $flags[] = 'missing-description';
            }
            if (0 === $h1_count) {
                $flags[] = 'missing-h1';
            }
            if ('' === $canonical) {
                $flags[] = 'missing-canonical';
            } elseif (!$this->same_origin_url($canonical, $origin)) {
                $flags[] = 'offsite-canonical';
            }
            if (false !== strpos($robots, 'noindex')) {
                $flags[] = 'noindex';
            }
            if (strlen($text) > 0 && strlen($text) < 250) {
                $flags[] = 'thin-content';
            }
        }

        return [
            'url' => $url,
            'status_code' => $status,
            'title' => $title,
            'description_length' => strlen($description),
            'h1_count' => (int) $h1_count,
            'canonical' => $canonical,
            'content_length' => strlen($text),
            'internal_links' => $internal_links,
            'flags' => $flags,
        ];
    }

    private function tag_value(string $html, string $tag): string
    {
        if (!preg_match('#<' . preg_quote($tag, '#') . '\b[^>]*>(.*?)</' . preg_quote($tag, '#') . '>#is', $html, $matches)) {
            return '';
        }
        return trim(wp_strip_all_tags((string) ($matches[1] ?? '')));
    }

    private function meta_value(string $html, string $name): string
    {
        if (!preg_match('#<meta\b(?=[^>]*(?:name|property)=["\']' . preg_quote($name, '#') . '["\'])[^>]*content=["\']([^"\']*)["\'][^>]*>#is', $html, $matches)) {
            return '';
        }
        return trim(html_entity_decode((string) ($matches[1] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    private function link_value(string $html, string $rel): string
    {
        if (!preg_match('#<link\b(?=[^>]*rel=["\']' . preg_quote($rel, '#') . '["\'])[^>]*href=["\']([^"\']*)["\'][^>]*>#is', $html, $matches)) {
            return '';
        }
        return trim(html_entity_decode((string) ($matches[1] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    private function internal_link_count(string $html, array $origin): int
    {
        preg_match_all('#<a\b[^>]*href=["\']([^"\']+)["\']#is', $html, $matches);
        $count = 0;
        foreach ((array) ($matches[1] ?? []) as $href) {
            $href = trim((string) $href);
            if ('' === $href || '#' === $href[0] || 0 === strpos($href, 'mailto:') || 0 === strpos($href, 'tel:')) {
                continue;
            }
            if (0 === strpos($href, '/') || $this->same_origin_url($href, $origin)) {
                $count++;
            }
        }
        return $count;
    }

    private function same_origin_url(string $url, array $origin): bool
    {
        $parts = wp_parse_url($url);
        if (empty($parts)) {
            return false;
        }
        if (empty($parts['host'])) {
            return 0 === strpos($url, '/');
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        return in_array($scheme, ['http', 'https'], true)
            && strtolower((string) $parts['host']) === (string) ($origin['host'] ?? '')
            && empty($parts['user']) && empty($parts['pass']);
    }

    private function disallowed_by_robots(string $url, array $origin, array $disallow): bool
    {
        $path = (string) (wp_parse_url($url, PHP_URL_PATH) ?: '/');
        foreach ($disallow as $rule) {
            if ('/' === $rule || ('' !== $rule && 0 === strpos($path, $rule))) {
                return true;
            }
        }
        return false;
    }

    private function issue_totals(array $rows): array
    {
        $issues = [
            'http_error' => 0,
            'redirect' => 0,
            'missing_title' => 0,
            'missing_description' => 0,
            'missing_h1' => 0,
            'missing_canonical' => 0,
            'offsite_canonical' => 0,
            'noindex' => 0,
            'thin_content' => 0,
            'robots_disallowed' => 0,
        ];
        foreach ($rows as $row) {
            foreach ((array) ($row['flags'] ?? []) as $flag) {
                $key = str_replace('-', '_', (string) $flag);
                if (isset($issues[$key])) {
                    $issues[$key]++;
                }
            }
        }
        return $issues;
    }

    private function risk_level(array $issues): string
    {
        if ((int) ($issues['http_error'] ?? 0) > 0 || (int) ($issues['offsite_canonical'] ?? 0) > 0) {
            return 'high';
        }
        foreach (['missing_title', 'noindex', 'missing_canonical'] as $key) {
            if ((int) ($issues[$key] ?? 0) > 0) {
                return 'medium';
            }
        }
        return 'low';
    }

    private function save(array $snapshot): array
    {
        $snapshot['captured_at'] = $snapshot['captured_at'] ?? gmdate('c');
        return $this->snapshots->save(self::SNAPSHOT_KEY, $snapshot);
    }
}
