<?php
namespace SiteMirrorWP;
defined('ABSPATH') || exit;

/** Evidence from the collected source; resource completeness is not visual parity. */
final class Quality {
    public static function issue(array &$job, string $code, string $url, string $message): void {
        $key = hash('sha256', $code . $url);
        if (count($job['source_issues'] ?? []) < 500) $job['source_issues'][$key] = ['code' => $code, 'page' => $url, 'message' => $message];
        Exporter::warning($job, $message);
    }

    /** Steps of a shop that only a running shop can do. A copy cannot hold them, so nothing is missing. */
    public static function live(string $url): bool {
        $path = (string)wp_parse_url($url, PHP_URL_PATH);
        if (str_contains($path, '/wp-admin/')) return true;
        if (!function_exists('wc_get_checkout_url')) return false;
        $at = static fn($page) => rtrim((string)wp_parse_url((string)$page, PHP_URL_PATH), '/');
        $pay = $at(wc_get_checkout_url()); $me = $at(wc_get_page_permalink('myaccount')); $path = rtrim($path, '/');
        if (parse_url((string)wc_get_checkout_url(), PHP_URL_QUERY)) return $url === wc_get_checkout_url();
        return ('' !== $pay && ($path === $pay || str_starts_with($path, $pay . '/'))) || ('' !== $me && str_starts_with($path, $me . '/'));
    }

    public static function blocked(array &$job, string $url, string $hint, string $reason): void {
        // A counter, chat window or map is a live service. It stays where it is and nothing is missing.
        if (preg_match('~(?:^|\.)(?:googletagmanager\.com|google-analytics\.com|googlesyndication\.com|doubleclick\.net|facebook\.net|facebook\.com|tiktok\.com|hotjar\.com|clarity\.ms|tawk\.to|maps\.googleapis\.com|maps\.gstatic\.com|youtube\.com|ytimg\.com|vimeo\.com|recaptcha\.net|stats\.wp\.com|js\.stripe\.com|paypal\.com|challenges\.cloudflare\.com)$~i', (string)wp_parse_url($url, PHP_URL_HOST)) || str_starts_with($url, 'https://www.google.com/recaptcha')) return;
        if (self::live($url)) return;
        if (count($job['blocked_assets'] ?? []) >= 6000) return;
        $job['blocked_assets'][$url] = ['url' => $url, 'hint' => $hint, 'reason' => $reason, 'host' => wp_parse_url($url, PHP_URL_HOST) ?: ''];
    }

    public static function inspect(array &$job, \DOMDocument $dom, string $url): void {
        $theme = $job['source_theme'] ?? [];
        $cssThemes = []; $scriptThemes = [];
        foreach ($dom->getElementsByTagName('link') as $el) {
            if (str_contains(strtolower($el->getAttribute('rel')), 'stylesheet') && preg_match('~/wp-content/themes/([^/]+)/~', $el->getAttribute('href'), $m)) $cssThemes[$m[1]] = true;
        }
        foreach ($dom->getElementsByTagName('script') as $el) {
            if (preg_match('~/wp-content/themes/([^/]+)/~', $el->getAttribute('src'), $m)) $scriptThemes[$m[1]] = true;
            $type = strtolower(trim($el->getAttribute('type')));
            if (!$el->hasAttribute('src') && in_array($type, ['', 'text/javascript', 'application/javascript', 'module'], true) && preg_match('/&#(?:0*38|x0*26);\s*&#(?:0*38|x0*26);/i', $el->textContent)) {
                self::issue($job, 'encoded_javascript', $url, 'Source JavaScript contains HTML-encoded && operators. Check the source/imported HTML; preserving those tokens can break scripts.');
            }
        }
        foreach ($scriptThemes as $slug => $_) {
            if ($theme && !in_array($slug, [$theme['stylesheet'] ?? '', $theme['template'] ?? ''], true) && !isset($cssThemes[$slug])) {
                self::issue($job, 'theme_dependency_gap', $url, 'Source markup uses ' . $slug . ' scripts without its stylesheet, while the active theme is ' . ($theme['name'] ?? $theme['stylesheet'] ?? 'different') . '. Fix the source theme/import before expecting visual parity.');
            }
        }
    }

    public static function summary(array $job): array {
        $failed = array_values(array_filter($job['assets'] ?? [], fn($a) => $a['status'] === 'failed' && !self::live((string)($a['url'] ?? ''))));
        $blocked = array_values($job['blocked_assets'] ?? []);
        $pagesFailed = count(array_filter($job['pages'] ?? [], fn($p) => $p['status'] === 'failed' && !self::live((string)($p['url'] ?? ''))));
        $hosts = [];
        foreach ($blocked as $b) if ($b['host']) $hosts[$b['host']] = ($hosts[$b['host']] ?? 0) + 1;
        arsort($hosts);
        $issues = array_values($job['source_issues'] ?? []);
        $current = Store::compatible($job);
        $pages = $job['pages'] ?? [];
        $pending = count(array_filter(array_merge(array_values($pages), array_values($job['assets'] ?? [])), fn($r) => !in_array($r['status'], ['done','failed'], true)));
        $complete = $current && $pages && !$pending && !$failed && !$blocked && !$pagesFailed && !$issues && empty($job['limits']) && empty($job['unresolved']);
        return ['resources_complete' => (bool)$complete, 'verification' => $current ? 'current_release' : 'legacy_unverified', 'visual_validation' => 'not_performed', 'blocked_assets' => count($blocked), 'failed_assets' => count($failed), 'failed_pages' => $pagesFailed, 'source_issues' => count($issues), 'blocked_hosts' => $hosts, 'source_theme' => $job['source_theme'] ?? null, 'limits' => $job['limits'] ?? []];
    }

    public static function report(array $job): array {
        return ['version' => SMWP_VERSION, 'mode' => 'native-wordpress-public-html', 'source' => $job['home'],
            'retry_parent'=>$job['retry_parent']??null, 'reuse_count'=>$job['reuse_count']??0, 'retry_count'=>$job['retry_count']??0,
            'local_files'=>$job['local_files']??0, 'local_bytes'=>$job['local_bytes']??0,
            'capture_method'=>$job['settings']['capture'] ?? 'server','browser_saved'=>$job['browser_saved'] ?? 0,'recovery_reason'=>$job['recovery_reason'] ?? [],
            'format'=>$job['settings']['format'] ?? 'migration', 'skipped_routes'=>$job['skipped'] ?? [],
            'seo'=>$job['seo'] ?? [], 'unresolved_links'=>array_values($job['unresolved'] ?? []),
            'quality' => self::summary($job), 'warnings' => $job['warnings'],
            'search' => $job['search'] ?? ['enabled' => false], 'revision' => Revision::compare($job),
            'created_at' => $job['created_at'], 'finished_at' => $job['finished_at'] ?? null,
            'pages' => array_values($job['pages']), 'assets' => array_values($job['assets']),
            'blocked_assets' => array_values($job['blocked_assets'] ?? []), 'source_issues' => array_values($job['source_issues'] ?? []),
            'limitations' => ['PHP/database/auth/checkout are not converted.', 'Native capture does not execute JavaScript or certify visual parity.', 'Missing source theme/plugin CSS or corrupt imported scripts require fixing the source site.', 'Arbitrary runtime chunks, live APIs and third-party embeds may still need a browser renderer or an adapter.']];
    }
}
