<?php
namespace SiteMirrorWP;
defined('ABSPATH') || exit;

final class Url {
    public static function origin(string $url): string {
        $p = wp_parse_url($url);
        if (!$p || !isset($p['scheme'], $p['host']) || isset($p['user']) || isset($p['pass'])) return '';
        $scheme = strtolower($p['scheme']);
        if (!in_array($scheme, ['http', 'https'], true)) return '';
        $host = strtolower($p['host']);
        if (!$host || preg_match('~[^a-z0-9.\[\]:-]~i', $host)) return '';
        $port = isset($p['port']) && !(($scheme === 'http' && $p['port'] === 80) || ($scheme === 'https' && $p['port'] === 443)) ? ':' . $p['port'] : '';
        return $scheme . '://' . $host . $port;
    }

    public static function resolve(string $raw, string $base): string {
        $raw = trim(html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($raw === '' || preg_match('/[\x00-\x20\x7f\\\\]/', $raw)) return '';
        if (preg_match('/^[a-z][a-z0-9+.-]*:/i', $raw)) {
            if (!self::origin($raw)) return '';
            $absolute = $raw;
        } elseif (str_starts_with($raw, '//')) {
            $absolute = (wp_parse_url($base, PHP_URL_SCHEME) ?: 'https') . ':' . $raw;
        } else {
            $origin = self::origin($base);
            if (!$origin) return '';
            $basePath = wp_parse_url($base, PHP_URL_PATH) ?: '/';
            if ($raw[0] === '#') return self::key($base) . $raw;
            if ($raw[0] === '?') $absolute = $origin . $basePath . $raw;
            elseif ($raw[0] === '/') $absolute = $origin . $raw;
            else $absolute = $origin . substr($basePath, 0, strrpos($basePath, '/') + 1) . $raw;
        }
        $p = wp_parse_url($absolute);
        if (!$p || !self::origin($absolute)) return '';
        $parts = [];
        foreach (explode('/', $p['path'] ?? '/') as $segment) {
            if ($segment === '.') continue;
            if ($segment === '..') { array_pop($parts); continue; }
            $parts[] = $segment;
        }
        $path = implode('/', $parts);
        if (!str_starts_with($path, '/')) $path = '/' . $path;
        return self::origin($absolute) . ($path ?: '/') . (isset($p['query']) ? '?' . $p['query'] : '') . (isset($p['fragment']) ? '#' . $p['fragment'] : '');
    }

    public static function key(string $url): string {
        return explode('#', $url, 2)[0];
    }

    public static function sameSite(string $url, string $home): bool {
        if (!self::origin($url) || self::origin($url) !== self::origin($home)) return false;
        $root = rtrim(wp_parse_url($home, PHP_URL_PATH) ?: '/', '/');
        $path = wp_parse_url($url, PHP_URL_PATH) ?: '/';
        return $root === '' || $path === $root || str_starts_with($path, $root . '/');
    }

    public static function publicPage(string $url, string $home): bool {
        if (!self::sameSite($url, $home) || strlen($url) > 2000) return false;
        $path = wp_parse_url($url, PHP_URL_PATH) ?: '/';
        $decoded = rawurldecode(rawurldecode($path));
        if (preg_match('~(?:^|/)\.|%(?:2f|5c|00|25)|[\x00-\x1f\x7f]~i', $path) || preg_match('~(?:^|/)\.|[\x00-\x1f\x7f]~', $decoded)) return false;
        if (preg_match('~(?:^|/)(?:wp-admin|wp-login\.php|wp-json|wp-content|wp-includes|xmlrpc\.php|wp-config\.php|cart|checkout|my-account|account|logout|feed)(?:/|$)|\.(?:php|json|xml|zip|sql|env|png|jpg|jpeg|gif|webp|svg|avif|ico|css|js|mjs|woff2?|ttf|pdf|mp3|mp4|webm|wav|docx?|xlsx?)/?$~i', $decoded)) return false;
        if (preg_match('~(?:^|/)\.\.(?:/|$)|[\\\\\x00]~', $decoded)) return false;
        parse_str(wp_parse_url($url, PHP_URL_QUERY) ?: '', $q);
        foreach ($q as $key => $value) {
            if (!in_array($key, ['p', 'page_id', 'paged', 'page'], true) || !is_scalar($value) || !ctype_digit((string)$value)) return false;
        }
        return true;
    }

    public static function assetAllowed(string $url, array $job): bool {
        $origin = self::origin($url);
        if (!$origin || strlen($url) > 3000) return false;
        $host = strtolower(wp_parse_url($url, PHP_URL_HOST) ?: '');
        $owned = array_merge([self::origin($job['home'])], $job['site_origins'] ?? [], array_map([self::class, 'origin'], $job['settings']['legacy_sites'] ?? []));
        // Web fonts and profile pictures travel with the site, so its pages do not wait for another server.
        if (!in_array($origin, $owned, true) && !in_array($host, $job['settings']['asset_hosts'], true) && !in_array($host, ['fonts.googleapis.com','fonts.gstatic.com','secure.gravatar.com'], true) && !isset($job['outside'][$url])) return false;
        if (!in_array($origin, $owned, true) && wp_parse_url($url, PHP_URL_PORT) !== null) return false;
        $path = rawurldecode(rawurldecode(wp_parse_url($url, PHP_URL_PATH) ?: '/'));
        if (preg_match('~(?:^|/)\.|[\x00-\x1f\x7f]|\.(?:ini|bak|log|conf|config|db|sqlite3|p12|pfx|sh|asp|cgi|zip|tar|gz|rar|7z)(?:/|$)~i', $path)) return false;
        if (preg_match('~(?:^|/)(?:wp-admin|wp-json|wp-login\.php|xmlrpc\.php|wp-config\.php|\.git|\.env)(?:/|$)|\.(?:php\d?|phtml|phar|sql|sqlite|key|pem)$|(?:^|/)\.\.(?:/|$)|[\\\\\x00]~i', $path)) return false;
        parse_str(wp_parse_url($url, PHP_URL_QUERY) ?: '', $q);
        foreach (array_keys($q) as $key) if (preg_match('/nonce|password|secret|token|authorization|signature|api_?key|^key$|^auth$|^rest_route$|^preview|^action$|add.to.cart/i', $key)) return false;
        return true;
    }

    /** Map only explicitly approved legacy site bases into this site's page tree. */
    public static function pageUrl(string $url, array $job): string {
        $url = self::resolve($url, $job['home']);
        if (!$url) return '';
        foreach ($job['settings']['legacy_sites'] ?? [] as $legacy) {
            if (!self::sameSite($url, $legacy)) continue;
            $old = rtrim(wp_parse_url($legacy, PHP_URL_PATH) ?: '/', '/');
            $path = wp_parse_url($url, PHP_URL_PATH) ?: '/';
            $base = rtrim($job['home'], '/');
            return $base . '/' . ltrim(substr($path, strlen($old)), '/') . (wp_parse_url($url, PHP_URL_QUERY) !== null ? '?' . wp_parse_url($url, PHP_URL_QUERY) : '') . (wp_parse_url($url, PHP_URL_FRAGMENT) !== null ? '#' . wp_parse_url($url, PHP_URL_FRAGMENT) : '');
        }
        return $url;
    }

    /** Physical names use decoded Unicode. Links percent-encode each filename exactly once. */
    private static function segment(string $part): string {
        $part = rawurldecode($part);
        $s = preg_replace('~[^\p{L}\p{N}\p{M}_.-]+~u', '-', $part) ?? '';
        $s = trim(preg_replace('/\.{2,}/', '-', $s), '.');
        if (class_exists('AI_Site_Importer_Extractor') && \AI_Site_Importer_Extractor::is_executable_upload($s)) $s = str_replace('.', '-', $s);
        if ($s === '' || $s === '-' || preg_match('/^(?:con|prn|aux|nul|com\d|lpt\d)(?:\.|$)/i', $s)) $s = 'page-' . substr(hash('sha256', $part), 0, 10);
        if (strlen($s) > 180) $s = wp_check_invalid_utf8(substr($s, 0, 155), true) . '-' . substr(hash('sha256', $part), 0, 12);
        return $s;
    }

    public static function pagePath(string $url, string $home, array $meta = []): string {
        $root = rtrim(wp_parse_url($home, PHP_URL_PATH) ?: '/', '/');
        $path = trim(substr(wp_parse_url($url, PHP_URL_PATH) ?: '/', strlen($root)), '/');
        $segments = [];
        foreach (explode('/', $path) as $part) if ($part !== '') $segments[] = self::segment($part);
        parse_str((string)wp_parse_url($url, PHP_URL_QUERY), $q);
        if (isset($q['p']) || isset($q['page_id'])) {
            $slug = (string)($meta['slug'] ?? '');
            $segments[] = self::segment($slug !== '' ? $slug : 'post-' . (int)($q['p'] ?? $q['page_id']));
        }
        if (isset($q['paged']) || isset($q['page'])) {
            $segments[] = 'page';
            $segments[] = (string)(int)($q['paged'] ?? $q['page']);
        }
        $result = implode('/', $segments);
        if (preg_match('/\.html?$/i', $result)) return $result;
        return ($result !== '' ? $result . '/' : '') . 'index.html';
    }

    public static function pretty(string $file): string {
        return implode('/', array_map('rawurlencode', explode('/', preg_replace('~(?:^|(?<=/))index\.html$~', '', $file))));
    }

    /** All SEO surfaces share the same deployed base, including sites installed in a subdirectory. */
    public static function deployed(array $job, string $file): string {
        return rtrim($job['settings']['destination'] ?: $job['home'], '/') . '/' . self::pretty($file);
    }

    public static function link(string $from, string $to): string {
        $href = self::relative($from, $to);
        return preg_replace_callback('~[^/]+~', static fn($m) => rawurlencode($m[0]), preg_replace('~(?<=/)index\.html$~', '', $href));
    }

    /** Use aliases only for known pages. Preserve non-routing parameters and fragments. */
    public static function lookup(string $value, array $job): array {
        $url = self::key(self::pageUrl($value, $job));
        if (!$url || !self::sameSite($url, $job['home'])) return ['', ''];
        [$base, $params] = array_pad(explode('?', $url, 2), 2, '');
        $route = $extra = [];
        foreach (explode('&', $params) as $pair) {
            if ($pair === '') continue;
            if (preg_match('/^(?:p|page_id|paged|page)=\d+$/D', $pair)) $route[] = $pair;
            elseif (preg_match('/^(?:utm_[a-z0-9_]+|gclid|fbclid|msclkid|ref|source|campaign|lang|_gl)=/i', $pair)) $extra[] = $pair;
            else return ['', ''];
        }
        $query = $route ? '?' . implode('&', $route) : '';
        $bases = [$base, rtrim($base, '/'), rtrim($base, '/') . '/'];
        if (str_ends_with($base, '/index.html')) $bases[] = substr($base, 0, -10);
        foreach ($bases as $candidate) {
            $key = $candidate . $query;
            $found = $job['aliases'][$key] ?? $job['lookup'][$key] ?? $key;
            if (isset($job['pages'][$found])) return [$found, $extra ? '?' . implode('&', $extra) : ''];
        }
        $normal = self::normalized($base . $query);
        $found = $job['lookup'][$normal] ?? '';
        return [$found, $extra ? '?' . implode('&', $extra) : ''];
    }

    public static function normalized(string $url): string {
        [$base,$query] = array_pad(explode('?', self::key($url), 2), 2, '');
        return rtrim(preg_replace_callback('/%[0-9a-f]{2}/i', static fn($m) => rawurldecode($m[0]), $base), '/') . ($query !== '' ? '?' . $query : '');
    }

    public static function assetPath(string $url, string $hint = ''): string {
        $ext = strtolower(pathinfo(wp_parse_url($url, PHP_URL_PATH) ?: '', PATHINFO_EXTENSION));
        $allowed = ['css','js','mjs','png','jpg','jpeg','gif','webp','avif','svg','ico','woff','woff2','ttf','otf','eot','mp4','webm','ogv','mov','m4v','m4a','mp3','ogg','wav','pdf','json','wasm'];
        if (!in_array($ext, $allowed, true)) $ext = in_array($hint, $allowed, true) ? $hint : 'bin';
        $folder = in_array($ext, ['css','js','mjs'], true) ? ($ext === 'css' ? 'css' : 'js') : (in_array($ext, ['woff','woff2','ttf','otf','eot'], true) ? 'fonts' : 'media');
        $name = pathinfo(wp_parse_url($url, PHP_URL_PATH) ?: '', PATHINFO_FILENAME);
        $stem = trim(preg_replace('/[^a-zA-Z0-9_-]+/', '-', rawurldecode($name)), '-_');
        return 'assets/' . $folder . '/' . substr($stem ?: $folder, 0, 76) . '-' . substr(hash('sha256', $url), 0, 12) . '.' . $ext;
    }

    public static function mimePath(string $url, string $type, string $hint = ''): string {
        $path = self::assetPath($url, $hint);
        if (!str_ends_with($path, '.bin')) return $path;
        $mime = strtolower(trim(explode(';', $type)[0]));
        $ext = ['image/svg+xml'=>'svg','image/png'=>'png','image/jpeg'=>'jpg','image/webp'=>'webp','image/avif'=>'avif','image/gif'=>'gif','font/woff'=>'woff','font/woff2'=>'woff2','application/font-woff'=>'woff','font/ttf'=>'ttf','font/otf'=>'otf','application/pdf'=>'pdf','application/json'=>'json','application/wasm'=>'wasm','video/mp4'=>'mp4','video/webm'=>'webm','audio/mpeg'=>'mp3'][$mime] ?? '';
        return $ext ? self::assetPath($url, $ext) : $path;
    }

    public static function relative(string $from, string $to): string {
        $a = explode('/', dirname($from) === '.' ? '' : dirname($from));
        if ($a === ['']) $a = [];
        $b = explode('/', $to);
        while ($a && $b && $a[0] === $b[0]) { array_shift($a); array_shift($b); }
        return ($a ? str_repeat('../', count($a)) : './') . implode('/', $b);
    }
}
