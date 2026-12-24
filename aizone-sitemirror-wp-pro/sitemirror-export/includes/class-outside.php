<?php
namespace SiteMirrorWP;
defined('ABSPATH') || exit;

/**
 * v15.20.1: files that a page takes from another address.
 * 1. The address belongs to a picture service that only repeats this site's own files: the own file is used.
 * 2. A picture, font or stylesheet of another website: it is copied, so the exported site stands on its own feet.
 * 3. A live service (reviews, maps, chat, counters): its script stays where it is, because a copy would stand still.
 */
final class Outside {
    private const PICTURE = '/\.(?:jpe?g|png|gif|webp|avif|svg|ico|bmp)$/i';
    private const FONT = '/\.(?:woff2?|ttf|otf|eot)$/i';
    /** Counters, films and maps: nothing of them is copied. */
    private const SERVICE = '~(?:^|\.)(?:googletagmanager\.com|google-analytics\.com|googlesyndication\.com|doubleclick\.net|facebook\.net|facebook\.com|tiktok\.com|hotjar\.com|clarity\.ms|tawk\.to|maps\.googleapis\.com|maps\.gstatic\.com|youtube\.com|ytimg\.com|vimeo\.com|recaptcha\.net|stats\.wp\.com|pixel\.wp\.com)$~i';
    /** Widgets whose script asks its own server. Their pictures and styles may be copied, their script not. */
    private const WIDGET = '~(?:^|\.)(?:trustindex\.io|elfsight\.com|elfsightcdn\.com|cdn-reach\.hostinger\.com|tripadvisor\.com|jscache\.com|tacdn\.com|trustpilot\.com|crisp\.chat|intercom\.io|smartsuppchat\.com|getbutton\.io|widget\.[a-z0-9-]+\.[a-z]+)$~i';
    /** Picture servers whose addresses often have no file ending. */
    private const PICTURES = '~(?:^|\.)(?:googleusercontent\.com|ggpht\.com|images\.unsplash\.com|wp\.com|gravatar\.com)$~i';
    /** Delivery networks a site rents for its own files. */
    private const RENTED = '~\.(?:b-cdn\.net|exactdn\.com|cloudfront\.net|kxcdn\.com|cdn77\.org|rocketcdn\.me|nitrocdn\.com|netdna-ssl\.com|stackpathcdn\.com|lswcdn\.net|hstgr\.io)$~i';

    public static function live(string $url, string $hint): bool {
        $host = (string)wp_parse_url($url, PHP_URL_HOST);
        return (bool)preg_match(self::SERVICE, $host) || (self::script($url, $hint) && preg_match(self::WIDGET, $host));
    }

    private static function script(string $url, string $hint): bool {
        return $hint === 'js' || preg_match('/\.m?js$/i', (string)wp_parse_url($url, PHP_URL_PATH));
    }

    /** May this foreign file be copied without asking? */
    public static function wanted(string $url, string $hint, array $job): bool {
        if (empty($job['settings']['outside']) || in_array($hint, ['js','link'], true) || self::live($url, $hint)) return false;
        $host = (string)wp_parse_url($url, PHP_URL_HOST); $path = rawurldecode((string)wp_parse_url($url, PHP_URL_PATH));
        if (wp_parse_url($url, PHP_URL_PORT) !== null || !preg_match('~^(?:[a-z0-9-]+\.)+[a-z][a-z0-9-]+$~i', $host)) return false;
        if (preg_match(self::PICTURE, $path) || preg_match(self::FONT, $path) || preg_match('/\.css$/i', $path) || $hint === 'css') return true;
        return !preg_match('/\.[a-z0-9]{2,5}$/i', $path) && (bool)preg_match(self::PICTURES, $host);
    }

    /** What came back must be what a page can show. */
    public static function check(array $response, string $hint): void {
        $type = strtolower(trim(explode(';', $response['type'])[0])); $path = (string)wp_parse_url($response['url'], PHP_URL_PATH);
        $ok = str_starts_with($type, 'image/') || str_starts_with($type, 'font/') || str_contains($type, 'font') || ($type === 'text/css' && ($hint === 'css' || preg_match('/\.css$/i', $path)))
            || (in_array($type, ['application/octet-stream','binary/octet-stream',''], true) && preg_match(self::FONT, $path));
        if (!$ok) throw new \RuntimeException('This is not a picture, font or stylesheet.', 415);
        if (str_contains($type, 'svg') && preg_match('/<script|\son[a-z]+\s*=/i', $response['body'])) throw new \RuntimeException('This drawing holds a script.', 415);
    }

    /** The own file behind an address of a picture service, or ''. */
    public static function own(string $url, array $job): string {
        static $known = []; static $sizes = [];
        if (isset($known[$url])) return $known[$url];
        if (count($known) > 20000) $known = [];
        $known[$url] = '';
        $p = wp_parse_url($url); $host = strtolower($p['host'] ?? ''); $path = $p['path'] ?? '/'; parse_str($p['query'] ?? '', $q);
        $mine = array_unique(array_map(static fn($o) => preg_replace('/^www\./', '', strtolower((string)wp_parse_url($o, PHP_URL_HOST))), array_merge([$job['home']], $job['site_origins'] ?? [])));
        $isMine = static fn(string $h): bool => in_array(preg_replace('/^www\./', '', strtolower($h)), $mine, true);
        $rest = '';
        if (preg_match('~^i\d\.wp\.com$~', $host) && preg_match('~^/([^/]+)(/.*)$~', $path, $m) && $isMine($m[1])) $rest = $m[2];
        elseif ($host === 'cdn.statically.io' && preg_match('~^/img/([^/]+)/(?:[a-z]+=[^/]*/)?(.*)$~', $path, $m) && $isMine($m[1])) $rest = '/' . $m[2];
        elseif (str_ends_with($host, 'shortpixel.ai') && preg_match('~/(?:https?:/)?/?([a-z0-9.-]+)(/wp-content/.*)$~i', $path, $m) && $isMine($m[1])) $rest = $m[2];
        elseif (in_array($host, ['wsrv.nl','images.weserv.nl'], true) && is_string($q['url'] ?? null) && ($u = wp_parse_url(preg_match('~^https?://~i', $q['url']) ? $q['url'] : 'https://' . ltrim($q['url'], '/'))) && $isMine($u['host'] ?? '')) $rest = $u['path'] ?? '';
        elseif (preg_match(self::RENTED, $host) && preg_match('~(/wp-(?:content|includes)/.*)$~', $path, $m)) { $rest = $m[1]; $q = []; }
        // The same site, written with http or with www.
        elseif ($isMine($host) && !isset($p['port']) && !in_array(Url::origin($url), $job['site_origins'] ?? [], true) && preg_match('~/wp-(?:content|includes)/~', $path)) { $rest = $path; $q = []; }
        if ($rest === '') return '';
        $up = wp_get_upload_dir(); $base = (string)wp_parse_url($up['baseurl'], PHP_URL_PATH);
        $plain = rawurldecode($rest);
        if (str_contains($plain, '..') || str_contains($plain, "\0")) return '';
        if (!str_starts_with($rest, $base . '/')) {
            // A theme, plugin or WordPress file.
            foreach ([[content_url('/'), WP_CONTENT_DIR . '/'], [includes_url('/'), ABSPATH . WPINC . '/']] as [$u, $d]) {
                $at = (string)wp_parse_url($u, PHP_URL_PATH);
                if (str_starts_with($rest, $at) && is_file($d . substr($plain, strlen($at)))) return $known[$url] = Url::origin($u) . $rest . (isset($p['query']) && !$q ? '?' . $p['query'] : '');
            }
            return '';
        }
        $file = $up['basedir'] . substr($plain, strlen($base));
        if (!is_file($file)) return '';
        $to = Url::origin($up['baseurl']) . $rest;
        $ask = static fn(string $v): array => array_map('intval', explode(',', str_replace(['px','x'], ['', ','], $v)));
        $w = $h = 0; $crop = false;
        if (is_string($q['resize'] ?? null)) { [$w, $h] = $ask($q['resize']) + [0, 0]; $crop = true; }
        elseif (is_string($q['fit'] ?? null)) [$w, $h] = $ask($q['fit']) + [0, 0];
        elseif (is_string($q['w'] ?? null)) $w = (int)$q['w'];
        elseif (is_string($q['h'] ?? null) || isset($q['crop'])) $crop = true;
        if ($w < 1 && !$crop) return $known[$url] = $to;
        if (!isset($sizes[$file])) {
            $real = @getimagesize($file); $list = [];
            if ($real) foreach (glob(preg_replace('/([\[\]*?{}\\\\])/', '\\\\$1', substr($file, 0, strrpos($file, '.'))) . '-*x*' . strrchr($file, '.')) ?: [] as $f) if (preg_match('~-(\d+)x(\d+)\.[a-z]+$~i', $f, $m)) $list[basename($f)] = [(int)$m[1], (int)$m[2]];
            asort($list); $sizes[$file] = [$real ?: [0, 0], $list];
        }
        [$real, $list] = $sizes[$file];
        if (!$real[0]) return '';
        $near = static fn(int $a, int $b): bool => $a > 0 && $b > 0 && abs($a / $b / ($real[0] / $real[1]) - 1) < .02;
        foreach ($list as $name => [$a, $b]) {
            if ($crop && $h > 0 ? ($a === $w && $b === $h) : ($near($a, $b) && $a >= $w)) return $known[$url] = substr($to, 0, strrpos($to, '/') + 1) . rawurlencode($name);
        }
        // Another cut than the original has: only the picture service holds it.
        if ($crop && !$near($w, $h)) return '';
        return $known[$url] = $to;
    }

    public static function foreign(string $url, array $job): bool {
        return !in_array(Url::origin($url), array_merge([Url::origin($job['home'])], $job['site_origins'] ?? [], array_map([Url::class, 'origin'], $job['settings']['legacy_sites'] ?? [])), true);
    }

    /** One website that does not answer must not hold up the export. */
    public static function given(array $job, string $url): bool { return ($job['outside_bad'][(string)wp_parse_url($url, PHP_URL_HOST)] ?? 0) >= 4; }

    public static function note(array &$job, string $url, bool $ok): void {
        $host = (string)wp_parse_url($url, PHP_URL_HOST);
        $job['outside_bad'][$host] = $ok ? -50 : 1 + ($job['outside_bad'][$host] ?? 0);
    }
}
