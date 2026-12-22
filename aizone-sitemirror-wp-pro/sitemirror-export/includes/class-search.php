<?php
namespace SiteMirrorWP;
defined('ABSPATH') || exit;

final class Search {
    public const PAGE = '_sitemirror/search.html';

    public static function prepare(array $job, string $url, \DOMDocument $dom): void {
        $page = $job['pages'][$url];
        if (empty($job['settings']['local_search']) || empty($page['seo']['summarize'])) return;
        $title = trim($dom->getElementsByTagName('title')->item(0)->textContent ?? '') ?: $url;
        $xpath = new \DOMXPath($dom);
        foreach (iterator_to_array($xpath->query('//script|//style|//noscript|//template|//nav|//header|//footer|//form|//*[@id="wpadminbar" or @hidden or @data-nosnippet]')) as $node) if ($node->parentNode) $node->parentNode->removeChild($node);
        $text = preg_replace('/\s+/u', ' ', $dom->getElementsByTagName('body')->item(0)->textContent ?? $dom->textContent) ?? '';
        // Bounded public rendered text, not database fields or hidden credentials.
        $text = function_exists('mb_substr') ? mb_substr($text, 0, 40000, 'UTF-8') : wp_check_invalid_utf8(substr($text, 0, 40000), true);
        $entry = ['title'=>$title, 'url'=>Url::link(self::PAGE, $page['path']), 'text'=>trim($text)];
        Store::write($job['id'], 'raw/search/' . hash('sha256', $url), wp_json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR));
    }

    public static function write(array &$job): void {
        if (empty($job['settings']['local_search'])) return;
        $index = 0;
        $path = Store::file($job['id'], 'export/_sitemirror/search-index.js');
        if (!is_dir(dirname($path))) wp_mkdir_p(dirname($path));
        $handle = fopen($path, 'wb');
        if (!$handle) throw new \RuntimeException('Cannot create search index.');
        $put = static function(string $bytes) use ($handle) {
            if (fwrite($handle, $bytes) !== strlen($bytes)) throw new \RuntimeException('Could not save the complete search index.');
        };
        try {
            $put('window.SMWP_SEARCH_INDEX=[');
            foreach ($job['pages'] as $url=>$page) {
                if ($page['status'] !== 'done' || empty($page['seo']['summarize'])) continue;
                $bytes = file_get_contents(Store::file($job['id'], 'raw/search/' . hash('sha256', $url)));
                if (!$bytes) throw new \RuntimeException('Search record is missing.');
                $put(($index++ ? ',' : '') . $bytes);
            }
            $put('];');
        } finally { fclose($handle); }
        Store::write($job['id'], 'export/_sitemirror/search.js', file_get_contents(SMWP_DIR . 'assets/search.js'));
        $lang = esc_attr(str_replace('_', '-', get_locale())); $dir = is_rtl() ? 'rtl' : 'ltr';
        Store::write($job['id'], 'export/' . self::PAGE, '<!doctype html><html lang="' . $lang . '" dir="' . $dir . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>Search this website</title><style>body{font:17px/1.6 system-ui,sans-serif;margin:0;background:#f4f7fb;color:#17263b}main{max-width:800px;margin:auto;padding:40px 20px}a{color:#145eaa}form{display:flex;gap:10px;flex-wrap:wrap}input{flex:1;min-width:160px;padding:12px;border:1px solid #acb8c8;border-radius:8px;font:inherit}button{padding:12px 20px;border:0;border-radius:8px;background:#145eaa;color:white;font:inherit}li{margin:20px 0;padding:20px;background:white;border-radius:12px;overflow-wrap:anywhere}h2{font-size:21px;margin:0}p{margin:8px 0}ol{padding:0;list-style:none}</style><script src="./search-index.js" defer></script><script src="./search.js" defer></script></head><body><main><h1>Search this website</h1><form id="smwp-local-search" role="search"><label for="q">Search</label><input id="q" name="q" type="search" maxlength="200" required autocomplete="off"><button>Search</button></form><p id="smwp-search-status" role="status" aria-live="polite">Enter a phrase to search exported pages.</p><ol id="smwp-search-results"></ol><noscript>Enable JavaScript to search the exported pages.</noscript></main></body></html>');
        $job['search'] = ['enabled' => true, 'path' => self::PAGE, 'indexed_pages' => $index, 'content' => 'captured_public_rendered_text'];
    }
}
