<?php
namespace SiteMirrorWP;
defined('ABSPATH') || exit;

/** Keep the canonical, sitemap, local search and machine-readable indexes in agreement. */
final class Seo {
    private static function directive(\DOMDocument $dom, \DOMElement $head, string $name, string $value): void {
        $meta = $dom->createElement('meta');
        $meta->setAttribute('name', $name);
        $meta->setAttribute('content', $value);
        $head->appendChild($meta);
    }

    public static function inspect(array &$job, string $key, \DOMDocument $dom): void {
        $page =& $job['pages'][$key];
        $url = Url::deployed($job, $page['path']);
        $head = $dom->getElementsByTagName('head')->item(0);
        if (!$head) {
            $head = $dom->createElement('head');
            $dom->documentElement->insertBefore($head, $dom->documentElement->firstChild);
        }
        $canonical = '';
        $schema = 0;
        $directives = [];
        $duplicates = [];
        foreach ($head->getElementsByTagName('link') as $link) {
            if (!preg_match('/(?:^|\s)canonical(?:$|\s)/i', $link->getAttribute('rel'))) continue;
            $href = trim($link->getAttribute('href'));
            if ($canonical !== '' || !Url::origin($href)) { $duplicates[] = $link; continue; }
            $canonical = Url::key($href);
            $link->setAttribute('href', $canonical);
        }
        foreach ($duplicates as $duplicate) $duplicate->parentNode->removeChild($duplicate);
        if ($duplicates) Exporter::warning($job, 'Duplicate or empty canonical tags were cleaned. Review the canonical list in the report.');
        if ($canonical === '') {
            $canonical = $url;
            $link = $dom->createElement('link');
            $link->setAttribute('rel', 'canonical');
            $link->setAttribute('href', $canonical);
            $head->appendChild($link);
        }
        foreach ($head->getElementsByTagName('meta') as $meta) {
            $name = strtolower(trim($meta->getAttribute('name')));
            if (in_array($name, ['robots','googlebot','bingbot'], true)) $directives[] = $meta->getAttribute('content');
        }
        $header = trim((string)($page['header_robots'] ?? ''));
        $agent = 'robots';
        if ($header !== '') {
            $rules = [];
            foreach (preg_split('/,\s*/', $header) as $rule) {
                if (preg_match('/^([a-z0-9_-]+bot[a-z0-9_-]*):\s*(.*)$/i', trim($rule), $m)) { $agent = strtolower($m[1]); $rule = $m[2]; }
                if ($rule !== '') $rules[$agent][] = $rule;
            }
            foreach ($rules as $name=>$values) {
                $value = implode(', ', $values);
                self::directive($dom, $head, $name, $value);
                $directives[] = $value;
            }
        }
        $robots = strtolower(implode(', ', $directives));
        $noindex = (bool)preg_match('/\b(?:noindex|none)\b/i', $robots);
        if ((!($job['site_public'] ?? true) || !($page['discovery_meta']['indexable'] ?? true)) && !$noindex) {
            self::directive($dom, $head, 'robots', 'noindex');
            $robots = trim($robots . ', noindex', ', ');
            $noindex = true;
        }
        $listed = !$noindex && Url::normalized($canonical) === Url::normalized($url);
        foreach ($dom->getElementsByTagName('script') as $script) {
            if (strtolower(trim($script->getAttribute('type'))) !== 'application/ld+json') continue;
            json_decode($script->textContent, false, 128);
            if (json_last_error() === JSON_ERROR_NONE) ++$schema;
            else Quality::issue($job, 'invalid_schema', $key, 'A source JSON-LD block is invalid. Its original text was retained.');
        }
        $page['seo'] = ['url'=>$url,'canonical'=>$canonical,'listed'=>$listed,'robots'=>$robots,
            'summarize'=>$listed && !preg_match('/\b(?:noai|nosnippet)\b|max-snippet\s*:\s*0\b/i', $robots),
            'schema'=>$schema,'title'=>trim($head->getElementsByTagName('title')->item(0)->textContent ?? '')];
        if ($page['seo']['title'] === '') Exporter::warning($job, 'Missing title on ' . $key);
        if (!$dom->getElementsByTagName('h1')->length) Exporter::warning($job, 'Missing H1 on ' . $key);
    }

    private static function robots(array &$job): string {
        $base = rtrim($job['settings']['destination'] ?: $job['home'], '/');
        $url = Url::origin($job['home']) . '/robots.txt';
        $raw = '';
        if (($job['settings']['capture'] ?? 'server') !== 'browser') {
            $res = wp_safe_remote_get($url, ['timeout'=>4,'limit_response_size'=>512001,'redirection'=>0,'sslverify'=>true,'cookies'=>[]]);
            if (!is_wp_error($res) && (int)wp_remote_retrieve_response_code($res) === 200) {
                $body = wp_remote_retrieve_body($res);
                if (strlen($body) < 512001 && preg_match('/^\s*User-agent\s*:/mi', $body) && !preg_match('/<html|<script|\x00/i', $body)) $raw = $body;
            }
        }
        $job['seo']['robots_source'] = $raw ? 'public_file' : 'wordpress_rules';
        if (!$raw) {
            $wp = (string)wp_parse_url(site_url('/'), PHP_URL_PATH);
            $raw = apply_filters('robots_txt', "User-agent: *\nDisallow: " . rtrim($wp, '/') . "/wp-admin/\nAllow: " . rtrim($wp, '/') . "/wp-admin/admin-ajax.php\n", (string)get_option('blog_public', 1));
            Exporter::warning($job, 'Used WordPress robots rules. Compare custom hosting rules with the generated robots.txt before publishing.');
        }
        $raw = preg_replace('/^[ \t]*(?:sitemap|host)[ \t]*:.*$/mi', '', str_replace("\r", '', (string)$raw));
        $sourceRoot = rtrim((string)wp_parse_url($job['home'], PHP_URL_PATH), '/');
        $destRoot = rtrim((string)wp_parse_url($base, PHP_URL_PATH), '/');
        if ($sourceRoot !== $destRoot) {
            $raw = preg_replace_callback('~^([ \t]*(?:allow|disallow)[ \t]*:[ \t]*)(/[^\s#]*)~mi', static function($m) use ($sourceRoot, $destRoot) {
                if ($m[2] === '/' || ($sourceRoot !== '' && !str_starts_with($m[2], $sourceRoot . '/'))) return $m[0];
                return $m[1] . $destRoot . substr($m[2], strlen($sourceRoot));
            }, $raw);
        }
        if (!($job['site_public'] ?? true)) return "User-agent: *\nDisallow: /\n";
        if ($destRoot !== '') Exporter::warning($job, 'For a subfolder deployment merge robots.txt into the domain root.');
        return trim($raw) . "\n" . ($job['seo']['listed'] ? "Sitemap: " . $base . "/sitemap.xml\n" : '');
    }

    public static function write(array &$job, array $pages): void {
        $job['seo'] = ['listed'=>0,'excluded'=>0,'schema'=>0,'unresolved'=>count($job['unresolved'] ?? [])];
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($pages as $page) {
            $job['seo']['schema'] += (int)($page['seo']['schema'] ?? 0);
            if (empty($page['seo']['listed'])) { ++$job['seo']['excluded']; continue; }
            $xml .= '  <url><loc>' . htmlspecialchars($page['seo']['url'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</loc></url>\n";
            ++$job['seo']['listed'];
        }
        if ($job['seo']['unresolved']) Exporter::warning($job, 'Some internal links still use the original site. Check the unresolved links in the private report.');
        if (!$job['seo']['listed']) Exporter::warning($job, 'No canonical, indexable pages were found. Check visibility settings before publishing.');
        Store::write($job['id'], 'export/sitemap.xml', $xml . "</urlset>\n");
        Store::write($job['id'], 'export/robots.txt', self::robots($job));
    }
}
