<?php
namespace SiteMirrorWP;
defined('ABSPATH') || exit;

final class Exporter {
    private const MAX_ASSETS = 40000;
    /** Answers after which the open browser tab may try the same address. */
    public const BLOCKED = [403, 408, 502, 503, 504, 598];
    private const MEDIA = ['src','poster','data-src','data-lazy-src','data-lazyload','data-rocket-src','data-original','data-bg','data-bg-src','data-background-image','data-lazy-bg','data-wood-src','data-large_image','data-thumb'];
    private const SETS = ['srcset','data-srcset','data-lazy-srcset','data-wood-srcset','imagesrcset'];
    private const SOCIAL_IMAGES = ['og:image','og:image:url','og:image:secure_url','twitter:image','twitter:image:src'];
    private const NAV = ['data-href','data-url','data-link','data-target-url'];

    public static function warning(array &$job, string $message): void {
        if (count($job['warnings']) < 250 && !in_array($message, $job['warnings'], true)) $job['warnings'][] = $message;
    }

    public static function addPage(array &$job, string $url, array $discoveryMeta = []): void {
        $url = Url::key(Url::pageUrl($url, $job));
        if (!$url || !Url::publicPage($url, $job['home']) || isset($job['pages'][$url]) || isset($job['aliases'][$url])) return;
        $post = ($discoveryMeta['type'] ?? '') === 'pager' ? 0 : ((int)($discoveryMeta['post_id'] ?? 0) ?: (int)url_to_postid($url));
        if ($post && !Discovery::publicPost($post)) {
            $job['skipped'][] = ['url'=>$url,'reason'=>'not_public'];
            return;
        }
        if (count($job['pages']) >= $job['settings']['max_pages']) { $job['limits']['page_limit'] = true; return; }
        $normal = Url::normalized($url);
        if (isset($job['lookup'][$normal])) {
            $job['aliases'][$url] = $job['lookup'][$normal];
            $job['skipped'][] = ['url'=>$url,'reason'=>'duplicate_alias'];
            return;
        }
        if ($post) {
            $discoveryMeta['post_id'] = $post;
            if (empty($discoveryMeta['slug'])) $discoveryMeta['slug'] = get_post_field('post_name', $post);
            foreach (['page_id','p'] as $param) $job['lookup'][$job['home'].'?'.$param.'='.$post] = $url;
        }
        $job['lookup'][$normal] = $url;
        $path = Url::pagePath($url, $job['home'], $discoveryMeta);
        $stem = preg_replace('~(?:/index)?\.html?$~i', '', $path);
        $suffix = 1;
        while (isset($job['paths'][strtolower($path)]) || in_array(strtolower(explode('/', $path)[0]), ['robots.txt','sitemap.xml','llms.txt','404.html','_sitemirror','sitemirror-package.json','sitemirror-routes.json','sitemirror-ai-index.json'], true)) {
            $path = 'pages/' . basename($stem) . '-' . (++$suffix) . '/index.html';
        }
        $job['paths'][strtolower($path)] = true;
        $job['pages'][$url] = ['url' => $url, 'path' => $path, 'status' => 'pending', 'attempts' => 0, 'discovery_meta' => $discoveryMeta];
    }

    private static function addAsset(array &$job, string $raw, string $base, string $hint = ''): string {
        if (str_starts_with(trim($raw), '#') || preg_match('~^(?:data|blob):~i', trim($raw))) return '';
        $url = Url::key(Url::resolve($raw, $base));
        if ($url && ($own = Outside::own($url, $job)) !== '') { $job['twins'][$url] = $own; $url = $own; }
        if ($url && !isset($job['outside'][$url]) && !Url::assetAllowed($url, $job) && Outside::wanted($url, $hint, $job)) $job['outside'][$url] = 1;
        if (!$url || !Url::assetAllowed($url, $job) || Outside::live($url, $hint)) {
            if ($hint === 'link') return '';
            if ($url && Url::origin($url) && !str_starts_with($raw, '#')) {
                $url = explode('?', $url, 2)[0];
                Quality::blocked($job, $url, $hint, 'not_allowed_by_asset_scope');
                self::warning($job, 'Asset was kept external or blocked by export scope: ' . substr($url, 0, 180));
            }
            return '';
        }
        if (!isset($job['assets'][$url])) {
            if (count($job['assets']) >= self::MAX_ASSETS - count($job['pages']) - 16) { Quality::blocked($job, $url, $hint, 'asset_count_limit'); self::warning($job, 'The asset count limit was reached.'); return ''; }
            $job['assets'][$url] = ['url' => $url, 'path' => Url::assetPath($url, $hint === 'link' ? '' : $hint), 'status' => 'pending', 'attempts' => 0, 'hint' => $hint === 'link' ? '' : $hint];
        }
        return $url;
    }

    private static function budget(array &$job, int $bytes): void {
        $free = @disk_free_space(Store::dir($job['id']));
        if (is_float($free) && $free < $bytes + 64 * 1024 * 1024) throw new \RuntimeException('Export stopped to preserve free disk space.');
        if ($job['bytes'] + $bytes > $job['settings']['max_bytes']) throw new \RuntimeException('The export size budget was reached. Start a smaller export or increase the budget.');
    }

    /**
     * All elements of a page, in their order. v15.24.0: before PHP 8.3 the usual list is walked from the top again for
     * each element, so a page of a page builder with 4,000 elements took ninety times as long as this.
     */
    public static function elements(\DOMDocument $dom, string $tag = '*'): \DOMNodeList { return (new \DOMXPath($dom))->query('//' . $tag); }

    private static function dom(string $html): \DOMDocument {
        $previous = libxml_use_internal_errors(true);
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        foreach (iterator_to_array($dom->childNodes) as $node) if ($node->nodeType === XML_PI_NODE) $dom->removeChild($node);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        return $dom;
    }

    /** A category or a page search engines skip comes along as soon as an exported page links to it. */
    private static function linked(array &$job, string $href): void {
        $url = $href === '' ? '' : Url::key(Url::pageUrl($href, $job));
        foreach ([$url, rtrim($url, '/') . '/', rtrim($url, '/')] as $try) if ($try !== '' && isset($job['linked'][$try])) { $url = $try; break; }
        if ($url === '' || isset($job['pages'][$url])) return;
        if (isset($job['linked'][$url])) { $route = $job['linked'][$url]; unset($job['linked'][$url]); }
        // The second and later pages of a list: without them “Older posts” would lead back to the old website.
        elseif (preg_match('~^(https?://[^?]+/)page/\d{1,4}/?$~', $url, $m) && Url::lookup($m[1], $job)[0] !== '') $route = ['type'=>'pager', 'label'=>$m[1]];
        else return;
        if (count($job['pages']) >= 5000) return;
        $job['paths'] = [];
        foreach ($job['pages'] as $page) $job['paths'][strtolower($page['path'])] = true;
        $job['settings']['max_pages'] = max($job['settings']['max_pages'], count($job['pages']) + 1);
        self::addPage($job, $url, $route + ['joined'=>true]);
        unset($job['paths']);
        $job['discovery']['hash'] = hash('sha256', implode("\n", array_keys($job['pages'])));
    }

    /** Tag, author and date lists that are not in this export: their links would lead back to the old website. */
    private static function leftOut(array $job, string $url): bool {
        if (!isset($job['left'])) return false;
        static $known = [], $of = '';
        if ($of !== $job['id']) { $of = $job['id']; $known = []; }
        return $known[$url] ??= self::extraList($job, $url);
    }

    private static function extraList(array $job, string $url): bool {
        $url = Url::key(Url::pageUrl($url, $job));
        foreach ([$url, preg_replace('~page/\d+/?$~', '', $url)] as $try) if (isset($job['left'][$try]) || isset($job['left'][rtrim($try, '/') . '/'])) return true;
        return empty($job['settings']['include_optional_routes']) && Url::sameSite($url, $job['home']) && preg_match('~^/\d{4}/(?:\d{2}/){0,2}$~', trailingslashit(substr((string)wp_parse_url($url, PHP_URL_PATH), strlen(rtrim((string)wp_parse_url($job['home'], PHP_URL_PATH), '/')))));
    }

    public static function srcset(string $value): array {
        $items = [];
        // A data URI may contain commas, so it is consumed to whitespace first.
        preg_match_all('~(?:^|,\s*)(data:[^\s]+|[^\s,]+)(?:\s+(\d+(?:\.\d+)?[wx]))?\s*~i', $value, $matches, PREG_SET_ORDER);
        foreach ($matches as $m) $items[] = [$m[1], $m[2] ?? ''];
        return $items;
    }

    public static function scanSavedPage(array &$job, string $url): void {
        $html = file_get_contents(Store::file($job['id'], 'raw/pages/' . hash('sha256', $url) . '.html'));
        if ($html === false) throw new \RuntimeException('A saved page is missing. Create a fresh export.');
        self::htmlScan($job, $job['pages'][$url]['final_url'] ?? $url, $html);
        unset($job['pages'][$url]['needs_scan']);
    }

    private static function htmlScan(array &$job, string $url, string $html): void {
        $dom = self::dom($html);
        Quality::inspect($job, $dom, $url);
        $base = $url;
        $bases = $dom->getElementsByTagName('base');
        if ($bases->length && $bases->item(0)->hasAttribute('href')) $base = Url::resolve($bases->item(0)->getAttribute('href'), $url) ?: $url;
        foreach (self::elements($dom) as $el) {
            $tag = strtolower($el->tagName);
            if (in_array($tag, ['a','area'], true) && $el->hasAttribute('href')) {
                $href = Url::resolve($el->getAttribute('href'), $base);
                if ($job['settings']['scope'] === 'all' && empty($job['freeze_routes'])) self::addPage($job, $href);
                elseif (isset($job['linked'])) self::linked($job, (string)$href);
                if (preg_match('/\.(?:pdf|png|gif|jpe?g|avif|webp|svg|mp4|mp3|webm)(?:[?#]|$)/i', $href)) self::addAsset($job, $href, $base, 'link');
            }
            if ($tag === 'link' && preg_match('/(?:stylesheet|icon|preload|modulepreload)/i', $el->getAttribute('rel'))) self::addAsset($job, $el->getAttribute('href'), $base, str_contains($el->getAttribute('rel'), 'stylesheet') ? 'css' : '');
            if ($tag === 'link' && preg_match('/(?:canonical|alternate|prev|next)/i', $el->getAttribute('rel')) && $el->hasAttribute('href')) {
                $seoHref = Url::resolve($el->getAttribute('href'), $base);
                if ($job['settings']['scope'] === 'all' && empty($job['freeze_routes']) && $seoHref && Url::sameSite($seoHref, $job['home'])) self::addPage($job, $seoHref);
            }
            if ($tag === 'meta') {
                $metaKey = strtolower($el->getAttribute('property') ?: $el->getAttribute('name'));
                if (in_array($metaKey, self::SOCIAL_IMAGES, true) && $el->hasAttribute('content')) self::addAsset($job, $el->getAttribute('content'), $base);
            }
            if ($tag === 'use' || $tag === 'image') foreach (['href', 'xlink:href'] as $attr) if ($el->hasAttribute($attr) && !str_starts_with($el->getAttribute($attr), '#')) self::addAsset($job, $el->getAttribute($attr), $base);
            foreach (self::MEDIA as $attr) {
                if ($el->hasAttribute($attr) && !in_array($tag, ['iframe', 'embed', 'object'], true)) {
                    if (in_array($attr, ['data-bg', 'data-background-image'], true) && str_contains($el->getAttribute($attr), 'url(')) self::css($job, $el->getAttribute($attr), $base, '', false);
                    else self::addAsset($job, $el->getAttribute($attr), $base, $tag === 'script' ? 'js' : '');
                }
            }
            foreach (self::SETS as $attr) if ($el->hasAttribute($attr)) foreach (self::srcset($el->getAttribute($attr)) as [$src]) self::addAsset($job, $src, $base);
            self::loose($job, $el, $base, '', false);
            if ($el->hasAttribute('style')) self::css($job, $el->getAttribute('style'), $base, '', false);
            if ($tag === 'style') self::css($job, $el->textContent, $base, '', false);
            if ($tag === 'script' && !$el->hasAttribute('src')) {
                $type = strtolower(trim($el->getAttribute('type')));
                if ($type === 'application/ld+json') self::jsonMedia($job, $el->textContent, $base, '', false, true);
                elseif ($type === 'importmap') self::importMap($job, $el->textContent, $base, '', false);
                elseif (in_array($type, ['', 'module', 'text/javascript', 'application/javascript'], true)) self::js($job, $el->textContent, $base, '', false);
            }
            if ($tag === 'form') {
                $search = false;
                if (!empty($job['settings']['local_search']) && strtolower($el->getAttribute('method') ?: 'get') === 'get' && ($el->getAttribute('action') === '' || Url::sameSite(Url::resolve($el->getAttribute('action'), $base), $job['home']))) {
                    foreach ($el->getElementsByTagName('input') as $input) if ($input->getAttribute('name') === 's') $search = true;
                }
                if (!$search) self::warning($job, 'Contact/account forms need a separate static integration; exported forms are disabled.');
            }
            if ($tag === 'iframe' || $tag === 'object') self::warning($job, 'Embedded media may require its external provider and an internet connection.');
            if ($tag === 'script' && !$el->hasAttribute('src') && preg_match('/wp-json|admin-ajax|ajaxurl|XMLHttpRequest|\bfetch\s*\(/', $el->textContent)) self::warning($job, 'A frontend script uses live data. Browser-rendered capture or a static adapter is required for offline behavior.');
        }
    }

    /** Only change known URL values. Leave prose, bare strings and object types intact. */
    private static function jsonMedia(array &$job, string $json, string $base, string $from, bool $rewrite, bool $schema = false): string {
        if (strlen($json) > 2097152 || !preg_match('/^\s*[\[{]/', $json)) return $json;
        try { $data = json_decode($json, false, 128, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING); }
        catch (\Throwable $e) { return $json; }
        $changed = false;
        $walk = function($value) use (&$walk, &$changed, &$job, $base, $from, $rewrite, $schema) {
            if (is_object($value) || is_array($value)) {
                foreach ($value as $k=>$v) {
                    if (is_object($value)) $value->$k = $walk($v);
                    else $value[$k] = $walk($v);
                }
                return $value;
            }
            if (is_string($value) && preg_match('~^(?:https?://|/)\S+\s+\d+(?:\.\d+)?[wx]\s*(?:,|$)~i', $value)) {
                $mapped = self::pictureSet($job, $value, $base, $from, $rewrite);
                if ($mapped !== $value) $changed = true;
                return $mapped;
            }
            if (!is_string($value) || !preg_match('~^(?:https?://|/|\.\.?/)~i', $value)) return $value;
            $url = Url::resolve($value, $base);
            if (!$url) return $value;
            $key = Url::key($url);
            if (!$rewrite) {
                if (preg_match('~\.(?:avif|webp|png|gif|jpe?g|svg|mp4|mp3|webm|pdf)$~i', (string)wp_parse_url($url, PHP_URL_PATH))
                    && (in_array(Url::origin($url), $job['site_origins'], true) || Url::assetAllowed($url, $job) || Outside::own($key, $job) !== '' || Outside::wanted($key, '', $job))) self::addAsset($job, $value, $base);
                return $value;
            }
            $mapped = $value;
            if (isset($job['assets'][$job['twins'][$key] ?? $key])) $mapped = self::localized($job, $value, $base, $from, true, $schema);
            elseif ($schema && Url::lookup($url, $job)[0] !== '') $mapped = self::localized($job, $value, $base, $from, false, true);
            if ($mapped !== $value) $changed = true;
            return $mapped;
        };
        $data = $walk($data);
        return $changed ? (wp_json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_PRESERVE_ZERO_FRACTION) ?: $json) : $json;
    }

    /**
     * v15.20.1: every other data- attribute that holds a picture. Themes and shops keep the second picture of a product,
     * the picture of a colour and the pictures of all choices there, each under a name of its own.
     */
    private static function loose(array &$job, \DOMElement $el, string $base, string $from, bool $rewrite): void {
        if (!$el->hasAttributes()) return;
        $picture = '~\.(?:avif|webp|png|gif|jpe?g|svg|mp4|webm)(?=$|[?#"\'\s\\\\&])~i';
        $names = [];
        foreach ($el->attributes as $a) if (str_starts_with($a->nodeName, 'data-') && !in_array($a->nodeName, self::MEDIA, true) && !in_array($a->nodeName, self::SETS, true)) $names[$a->nodeName] = $a->nodeValue;
        foreach ($names as $name => $value) {
            if (strlen($value) < 5 || !(preg_match($picture, $value) || in_array($name, ['data-settings','data-options','data-bgset-json'], true))) continue;
            $first = ltrim($value)[0] ?? ''; $new = $value;
            if ($first === '{' || $first === '[') $new = self::jsonMedia($job, $value, $base, $from, $rewrite);
            elseif (str_contains($name, 'srcset') || preg_match('~^\S+\s+\d+(?:\.\d+)?[wx]\s*(?:,|$)~', trim($value))) $new = self::pictureSet($job, $value, $base, $from, $rewrite);
            elseif (preg_match('~^(?:https?:)?//\S+$|^\.{0,2}/\S+$~i', trim($value))) {
                if (!$rewrite) self::addAsset($job, trim($value), $base);
                else $new = self::localized($job, trim($value), $base, $from, true);
            }
            if ($rewrite && $new !== $value) $el->setAttribute($name, $new);
        }
    }

    private static function pictureSet(array &$job, string $value, string $base, string $from, bool $rewrite): string {
        $items = [];
        foreach (self::srcset($value) as [$src, $descriptor]) {
            if (!$rewrite) self::addAsset($job, $src, $base);
            else $items[] = self::localized($job, $src, $base, $from, true) . ($descriptor ? ' ' . $descriptor : '');
        }
        return $rewrite && $items ? implode(', ', $items) : $value;
    }

    /** “Only blue ones”, “add this to the cart”: a copy has the page itself, not the server that sorts and sells. */
    private static function nearest(array $job, string $url): string {
        $query = (string)wp_parse_url($url, PHP_URL_QUERY);
        if ($query === '' || !Url::sameSite($url, $job['home']) || str_contains((string)wp_parse_url($url, PHP_URL_PATH), '/wp-')) return '';
        parse_str($query, $q); $base = explode('?', $url, 2)[0]; $try = [];
        if (is_scalar($q['add-to-cart'] ?? null) && ctype_digit((string)$q['add-to-cart'])) $try[] = (string)get_permalink((int)$q['add-to-cart']);
        foreach (get_taxonomies(['public'=>true], 'objects') as $tax) if ($tax->query_var && is_string($q[$tax->query_var] ?? null) && ($term = get_term_by('slug', $q[$tax->query_var], $tax->name))) $try[] = is_string($link = get_term_link($term)) ? $link : '';
        foreach (['page_id','p'] as $k) if (is_scalar($q[$k] ?? null) && ctype_digit((string)$q[$k])) { $try[] = $base . '?' . $k . '=' . $q[$k]; $try[] = (string)get_permalink((int)$q[$k]); }
        if (!$try || !isset($q['add-to-cart'])) $try[] = $base;
        foreach ($try as $t) if ($t !== '' && ($page = Url::lookup($t, $job)[0]) !== '' && ($job['pages'][$page]['status'] ?? '') === 'done') return $page;
        return '';
    }

    private static function localized(array &$job, string $raw, string $base, string $from, bool $asset, bool $absolute = false): string {
        if (!$absolute && str_starts_with(trim($raw), '#')) return $raw;
        $url = Url::resolve($raw, $base);
        if (!$url) return $raw;
        $fragment = wp_parse_url($url, PHP_URL_FRAGMENT);
        $fragment = $fragment !== null ? '#' . $fragment : '';
        $key = Url::key($url);
        $key = $job['twins'][$key] ?? $key;
        $query = '';
        $record = null;
        if (!$asset) {
            [$page, $query] = Url::lookup($url, $job);
            $record = $job['pages'][$page] ?? null;
        }
        if (!$record && isset($job['assets'][$key])) {
            $record = $job['assets'][$key];
            $asset = true;
        }
        if (!$record || $record['status'] !== 'done') return $url;
        if ($absolute) return Url::deployed($job, $record['path']) . $fragment;
        if ($asset) return Url::relative($from, $record['path']) . $fragment;
        if ($record['path'] === $from && $fragment && !$query) return $fragment;
        return Url::link($from, $record['path']) . $query . $fragment;
    }

    private static function navigation(array &$job, string $raw, string $base, string $from): string {
        $result = self::localized($job, $raw, $base, $from, false);
        if (Url::origin($result) && !Quality::live(explode('?', $result, 2)[0]) && ($page = self::nearest($job, $result)) !== '') return Url::link($from, $job['pages'][$page]['path']);
        if (Url::origin($result) && !Quality::live($result) && Url::publicPage(Url::key($result), $job['home']) && count($job['unresolved'] ?? []) < 1500) {
            $job['unresolved'][hash('sha256', $from . "\n" . $result)] = ['from'=>$from, 'target'=>$result];
        }
        return $result;
    }

    private static function integrity(array $job, \DOMElement $el, string $raw, string $base): void {
        if (!$el->hasAttribute('integrity')) return;
        $asset = $job['assets'][Url::key(Url::resolve($raw, $base))] ?? [];
        if (empty($asset['export_sha256'])) return;
        if ($asset['source_sha256'] !== $asset['export_sha256']) $el->setAttribute('integrity', 'sha256-' . base64_encode(hex2bin($asset['export_sha256'])));
    }

    private static function importMap(array &$job, string $json, string $base, string $from, bool $rewrite): string {
        try {
            $object = json_decode($json, false, 64, JSON_THROW_ON_ERROR);
            if (!is_object($object)) throw new \RuntimeException('Import maps must be objects.');
            foreach (['imports','scopes','integrity'] as $field) if (property_exists($object, $field) && !is_object($object->$field)) throw new \RuntimeException('Import map dictionaries must be objects.');
            if (isset($object->scopes)) foreach ($object->scopes as $entries) if (!is_object($entries)) throw new \RuntimeException('Scoped import maps must be objects.');
            $map = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        }
        catch (\Throwable $e) { Quality::issue($job, 'invalid_import_map', $base, 'An import map has invalid JSON or dictionary structure; source module dependencies cannot be resolved.'); return $json; }
        if (!is_array($map)) return $json;
        $convert = function($entries) use (&$job, $base, $from, $rewrite): array {
            if (!is_array($entries)) return [];
            foreach ($entries as $key => $address) {
                if (!is_string($address)) continue;
                if (str_ends_with($address, '/')) { Quality::issue($job, 'import_map_prefix', $base, 'A directory-prefix import map needs browser/chunk discovery; its source mapping is retained.'); $entries[$key] = Url::resolve($address, $base) ?: $address; continue; }
                if (!$rewrite) self::addAsset($job, $address, $base, 'js');
                else $entries[$key] = self::localized($job, $address, $base, $from, true);
            }
            return $entries;
        };
        if (isset($map['imports'])) $map['imports'] = (object)$convert($map['imports']);
        if (isset($map['scopes']) && is_array($map['scopes'])) {
            $scopes = [];
            foreach ($map['scopes'] as $scope => $entries) {
                $entries = $convert($entries);
                $scopeUrl = Url::resolve((string)$scope, $base);
                if ($rewrite) {
                    $matched = false;
                    foreach ($job['assets'] as $asset) if ($asset['status'] === 'done' && $scopeUrl && str_starts_with($asset['url'], $scopeUrl)) {
                        $scopes[Url::relative($from, $asset['path'])] = (object)$entries; $matched = true;
                    }
                    if (!$matched) $scopes[$scopeUrl ?: $scope] = (object)$entries;
                } else $scopes[$scope] = (object)$entries;
            }
            $map['scopes'] = (object)$scopes;
        }
        if (!$rewrite) return $json;
        // Import-map hashes for localized files must describe the rewritten bytes.
        if (isset($map['integrity']) && is_array($map['integrity'])) {
            $integrity = [];
            foreach ($map['integrity'] as $url => $value) {
                $key = Url::key(Url::resolve((string)$url, $base));
                $asset = $job['assets'][$key] ?? null;
                if ($asset && $asset['status'] === 'done') $integrity[Url::relative($from, $asset['path'])] = 'sha256-' . base64_encode(hash_file('sha256', Store::file($job['id'], 'export/' . $asset['path']), true));
                else $integrity[$url] = $value;
            }
            $map['integrity'] = (object)$integrity;
        }
        return wp_json_encode((object)$map, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
    }

    private static function css(array &$job, string $css, string $base, string $from, bool $rewrite): string {
        $convert = function(string $raw, string $hint = '') use (&$job, $base, $from, $rewrite): string {
            if ($raw === '' || str_starts_with($raw, '#') || preg_match('/^(?:data:|blob:|var\()/i',$raw)) return $raw;
            // Browsers encode spaces in quoted URLs. Preserve CSS escapes elsewhere.
            $url = str_replace(['\\(', '\\)', '\\ ', ' '], ['(', ')', '%20', '%20'], $raw);
            if (str_contains($url, '\\')) return $raw;
            if (!$rewrite) { self::addAsset($job, $url, $base, $hint); return $raw; }
            return self::localized($job, $url, $base, $from, true);
        };
        // Leave comments, literal strings, data URIs, filter fragments and the original CSS syntax intact.
        $pattern = <<<'REGEX'
~\/\*.*?\*\/(*SKIP)(*F)|(?<![\w-])(?:(url\(\s*)(?:"([^"]*)"|'([^']*)'|((?:\\.|[^\\()'"])+))(\s*\))|(@import\s+)(["'])(.*?)\7)|"(?:[^"\\]++|\\.)*"(*SKIP)(*F)|'(?:[^'\\]++|\\.)*'(*SKIP)(*F)~is
REGEX;
        $css = preg_replace_callback($pattern, static function($m) use ($convert) {
            if (isset($m[6])) {
                $value=$convert($m[8],'css');
                return $value === $m[8] ? $m[0] : $m[6].$m[7].str_replace($m[7],rawurlencode($m[7]),$value).$m[7];
            }
            $raw = $m[2] !== '' ? $m[2] : ($m[3] !== '' ? $m[3] : trim($m[4]));
            $value = $convert($raw);
            if ($value === $raw) return $m[0];
            return $m[1].'"'.str_replace('"','%22',$value).'"'.$m[5];
        },$css) ?? $css;
        // The bare string form of image-set() is also a URL. Keep type() and scale descriptors.
        if (stripos($css,'image-set(') !== false) {
            $css=preg_replace_callback('~(?:-webkit-)?image-set\((?:[^()"\']++|"[^"]*"|\'[^\']*\'|\([^()]*\))*\)~i',static function($set) use ($convert) {
                return preg_replace_callback('~((?:image-set\(|,)\s*)(["\'])(.*?)\2~is',static function($m) use ($convert) {
                    $value=$convert($m[3]);
                    return $value===$m[3] ? $m[0] : $m[1].$m[2].str_replace($m[2],rawurlencode($m[2]),$value).$m[2];
                },$set[0]) ?? $set[0];
            },$css) ?? $css;
        }
        return $css;
    }

    private static function js(array &$job, string $js, string $base, string $from, bool $rewrite): string {
        // Only literal module specifiers are rewritten. Runtime expressions are not guessed.
        $patterns = [
            '~(\b(?:import|export)\s+(?:[^;\n]*?\s+from\s*)?)(["\'])([^"\']+)\2~',
            '~(\bimport\s*\(\s*)(["\'])([^"\']+)\2~',
            '~(\bnew\s+URL\s*\(\s*)(["\'])([^"\']+)\2(?=\s*,\s*import\.meta\.url)~',
        ];
        foreach ($patterns as $pattern) $js = preg_replace_callback($pattern, function($m) use (&$job, $base, $from, $rewrite) {
            if (!preg_match('~^(?:\.{1,2}/|/|https?://)~', $m[3])) return $m[0];
            if (!$rewrite) { self::addAsset($job, $m[3], $base, str_contains($m[1], 'URL') ? '' : 'js'); return $m[0]; }
            return $m[1] . $m[2] . self::localized($job, $m[3], $base, $from, true) . $m[2];
        }, $js);
        return $js;
    }

    /** Server and browser bytes pass the same checks, discovery and rewrite pipeline. */
    private static function collect(array &$job, string $kind, string $key, ?array $response = null, ?LocalAssets $local = null, bool $net = false): void {
        $group = $kind === 'page' ? 'pages' : 'assets';
        $item =& $job[$group][$key];
        $wasBrowser = $response !== null && !$net;
        try {
            if ($net && ($response['code'] ?? 0) === 413 && $kind === 'asset' && self::collectLarge($job, $key, null)) return;
            if ($response === null && $kind === 'asset' && ($file = Large::local($job, $key)) && self::collectLarge($job, $key, $file)) return;
            if ($response === null) {
                try { $response = Capture::fetch($job, $kind, $key, $local); }
                catch (\RuntimeException $e) {
                    if ($kind !== 'asset' || $e->getCode() !== 413 || !self::collectLarge($job, $key, null)) throw $e;
                    return;
                }
            }
            if ($response === null) return;
            if (isset($response['failure'])) throw new \RuntimeException($response['failure'], $response['code']);
            self::at($job['id'], $group . ' ' . $key);
            $meta = $kind === 'page' ? ($job['pages'][$key]['discovery_meta'] ?? []) : [];
            Capture::validate($response, $kind, !empty($meta['post_id']) ? Discovery::publicPost((int)$meta['post_id']) : preg_match('~^(?:(?:system|archive|taxonomy):|pager$)~', (string)($meta['type'] ?? '')) === 1);
            if ($kind === 'asset' && isset($job['outside'][$key])) { Outside::check($response, $item['hint']); Outside::note($job, $key, true); }
            if ($kind === 'page' && Pass::waiting($response['body']) && empty($item['fresh'])) { $item['fresh'] = 1; return; }
            if ($kind === 'page') self::collectPage($job, $key, $response);
            else self::collectAsset($job, $key, $response);
            $job['bytes'] += strlen($response['body']);
            $item['capture'] = $response['via'];
            if ($response['via'] === 'local') {
                $job['local_files'] = 1 + ($job['local_files'] ?? 0);
                $job['local_bytes'] = strlen($response['body']) + ($job['local_bytes'] ?? 0);
                if (!empty($response['attachment'])) $item['attachment']=(int)$response['attachment'];
            }
            if ($response['via'] === 'verified_upload') $job['verified_images'] = 1 + ($job['verified_images'] ?? 0);
            unset($item['error']);
            if ($wasBrowser) {
                // The tab brought one file of a folder: if it is the one on the disk, the others need no trip.
                if ($kind === 'asset' && ($response['via'] ?? '') === 'browser') (new LocalAssets($job))->confirm($job, $key, $response);
                $job['browser_preferred'][$kind] = true;
                $job['browser_saved'] = ($job['browser_saved'] ?? 0) + 1;
            }
        } catch (\Throwable $e) {
            $item['status'] = 'pending';
            $item['error'] = $e->getMessage();
            ++$item['attempts'];
            $code = (int)$e->getCode();
            if ($code === 507 || str_contains($e->getMessage(), 'disk space') || str_contains($e->getMessage(), 'size budget')) throw $e;
            // A foreign website that refuses a picture: the page keeps its address, and the export does not slow down for it.
            if ($kind === 'asset' && (isset($job['outside'][$key]) || Outside::foreign($key, $job))) {
                Outside::note($job, $key, false);
                if (in_array($code, [408,500,502,504,598], true) && $item['attempts'] < 2 && !Outside::given($job, $key)) return;
                $item['status'] = 'online';
                Quality::blocked($job, $key, $item['hint'], 'not_available');
                return;
            }
            // The host asks to go slower. The export waits and goes on by itself instead of giving up.
            // A page that was not ready in time comes again, with fewer others beside it.
            if ($net && $kind === 'page' && $code === 408) { $job['lanes'] = max(1, (int)floor(($job['lanes'] ?? 4) / 2)); $job['tune'] = ['t'=>microtime(true), 'n'=>0, 'with'=>$job['lanes'], 'best'=>0.0001, 'rest'=>6]; }
            if (in_array($code, [429, 503, 508], true) && $item['attempts'] < 8) {
                $job['lanes'] = max(1, (int)floor(($job['lanes'] ?? 4) / 2));
                $job['rest_until'] = max((int)($job['rest_until'] ?? 0), time() + max((int)($response['wait'] ?? 0), ($code === 429 ? 6 : 2) * $item['attempts']));
                return;
            }
            if ($code === 429) throw new \RuntimeException('HTTP 429. The host is limiting requests. Wait for the host limit to reset, then press Retry unfinished.');
            // A server that is busy answers a page with an error now and then. A page is worth two more tries.
            if (!$wasBrowser && $item['attempts'] < ($kind === 'page' && in_array($code, [500,502,504], true) ? 5 : 3) && in_array($code, [408,500,502,504,598], true)) {
                // Asked again at once, a busy server gives the same answer. The others go first.
                if ($kind === 'page' && $code !== 408) $item['due'] = time() + $item['attempts'];
                return;
            }
            if ($net && in_array($code, self::BLOCKED, true) && Capture::browserAllowed($job, $key)) {
                $item['status'] = 'held'; $job['held'][$kind] = 1 + ($job['held'][$kind] ?? 0); $job['recovery_reason'][$kind] = $e->getMessage();
                return;
            }
            $item['status'] = 'failed';
            self::warning($job, ucfirst($kind) . ' skipped: ' . substr(explode('?', $key, 2)[0], 0, 170) . ' — ' . $e->getMessage());
            if ($kind === 'page' && $code === 403 && $job['bytes'] === 0) {
                $job['denied'] = ($job['denied'] ?? 0) + 1;
                if ($job['denied'] >= 3) throw new \RuntimeException('HTTP 403 on three public pages. Capture stopped before requesting the rest. Check a URL in a private window and ask your host to review the denied public requests. No ZIP was published.');
            }
        }
    }

    /** @param string|null $file On this server; null = bring it from its own address. */
    private static function collectLarge(array &$job, string $key, ?string $file): bool {
        $rel = 'raw/assets/' . hash('sha256', $key);
        $to = Store::file($job['id'], $rel);
        if (!is_dir(dirname($to)) && !wp_mkdir_p(dirname($to))) return false;
        $type = Large::type($key);
        if ($file) {
            // A huge photo becomes a normal one first.
            if (in_array($type, ['image/jpeg','image/png'], true) && filesize($file) < 83886080) {
                $small = Speed::picture(['url'=>$key, 'type'=>$type, 'body'=>'', 'file'=>$file, 'via'=>'local', 'robots'=>'']);
                if (!empty($small['saved_bytes'])) {
                    $job['lighter'] = (int)($job['lighter'] ?? 0) + $small['saved_bytes'];
                    self::collectAsset($job, $key, $small);
                    $job['bytes'] += strlen($small['body']);
                    $job['assets'][$key]['capture'] = 'local';
                    unset($job['assets'][$key]['error']);
                    return true;
                }
            }
            self::budget($job, (int)filesize($file));
            if (!self::carry($file, $to)) { @unlink($to); return false; }
        } elseif (!Large::remote($job, $key, $to)) return false;
        @chmod($to, 0600);
        clearstatcache(true, $to);
        $size = (int)filesize($to); $hash = Store::sumFile($to);
        $job['assets'][$key] = array_merge($job['assets'][$key], ['type'=>$type, 'final_url'=>$key, 'kind'=>'binary', 'path'=>Url::mimePath($key, $type), 'status'=>'done', 'bytes'=>$size, 'source_sha256'=>$hash, 'capture'=>$file ? 'local' : 'server']);
        unset($job['assets'][$key]['error']);
        $job['bytes'] += $size;
        return true;
    }

    /** A long video takes a while on a slow disk: the worker shows that it is alive. */
    private static function carry(string $file, string $to): bool {
        $in = @fopen($file, 'rb'); $out = @fopen($to, 'wb'); $size = 0; $seen = microtime(true);
        while ($in && $out && !feof($in)) {
            $n = stream_copy_to_stream($in, $out, 4194304);
            if (!$n) break;
            $size += $n;
            if (microtime(true) - $seen > 2) { Runner::sign(basename(dirname($to, 3))); $seen = microtime(true); }
        }
        if ($in) fclose($in);
        $ok = $out && fclose($out);
        clearstatcache(true, $to);
        return $ok && $size > 0 && $size === filesize($file) && filesize($to) === $size;
    }

    private static function collectPage(array &$job, string $key, array $response): void {
        self::budget($job, strlen($response['body']));
        Store::write($job['id'], 'raw/pages/' . hash('sha256', $key) . '.html', $response['body']);
        $job['pages'][$key]['status'] = 'done';
        $job['pages'][$key]['source_sha256'] = Store::sum($response['body']);
        if (Pass::waiting($response['body'])) $job['pages'][$key]['waiting'] = 1;
        // The words a visitor reads. The same ones on many pages mean that something stood in front of them.
        $text = preg_replace(['~<(script|style|noscript|template|svg)\b.*?</\1>~is', '~<[^>]+>~', '~\s+~'], ['', ' ', ' '], (string)preg_replace('~^.*?<body\b~is', '<body', $response['body']));
        $job['pages'][$key]['words'] = substr(hash('sha256', (string)$text), 0, 12);
        $job['pages'][$key]['header_robots'] = substr($response['robots'], 0, 1024);
        $job['pages'][$key]['final_url'] = $response['url'];
        if ($response['url'] !== $key && !isset($job['pages'][$response['url']])) $job['aliases'][$response['url']] = $key;
        self::htmlScan($job, $response['url'], $response['body']);
    }

    private static function collectAsset(array &$job, string $key, array $response): void {
        if (!empty($response['saved_bytes']) && empty($response['file'])) $job['lighter'] = (int)($job['lighter'] ?? 0) + $response['saved_bytes'];
        self::budget($job, strlen($response['body']));
        $record =& $job['assets'][$key];
        $record['type'] = $response['type'];
        $record['final_url'] = $response['url'];
        if (str_contains($response['type'], 'application/json') && !preg_match('/\.json(?:\?|$)/i', $key) && in_array($record['hint'], ['css','js'], true)) throw new \RuntimeException('A stylesheet/script endpoint returned JSON rather than executable content.');
        $kind = str_contains($response['type'], 'text/css') || $record['hint'] === 'css' || str_ends_with($record['path'], '.css') ? 'css' : (preg_match('/javascript|ecmascript/', $response['type']) || $record['hint'] === 'js' || preg_match('/\.m?js$/', $record['path']) ? 'js' : 'binary');
        if (str_contains($response['type'], 'application/json') && preg_match('/\.json(?:\?|$)/i', $key)) $kind = 'binary';
        $record['kind'] = $kind;
        if ($kind === 'binary') $record['path'] = !empty($response['saved_bytes']) ? Url::assetPath(preg_replace('/[?#].*$/s', '', $key) . '.webp?' . $key, 'webp') : Url::mimePath($key, $response['type']);
        if ($kind !== 'binary' && !str_ends_with($record['path'], '.' . $kind) && !($kind === 'js' && str_ends_with($record['path'], '.mjs'))) $record['path'] = 'assets/' . $kind . '/' . pathinfo($record['path'], PATHINFO_FILENAME) . '.' . $kind;
        Store::write($job['id'], 'raw/assets/' . hash('sha256', $key), $response['body']);
        $record['status'] = 'done';
        $record['bytes'] = strlen($response['body']);
        $record['source_sha256'] = Store::sum($response['body']);
        if ($kind === 'css') self::css($job, $response['body'], $response['url'], '', false);
        if ($kind === 'js') {
            self::js($job, $response['body'], $response['url'], '', false);
            if (preg_match('/wp-json|admin-ajax|ajaxurl|XMLHttpRequest|\bfetch\s*\(/', $response['body'])) self::warning($job, 'Some preserved JavaScript depends on a live backend; the report lists native-export limitations.');
        }
    }

    private static function renderPage(array &$job, string $key): void {
        $record = $job['pages'][$key];
        $dom = self::dom(file_get_contents(Store::file($job['id'], 'raw/pages/' . hash('sha256', $key) . '.html')));
        $base = $record['final_url'] ?? $key;
        $bases = $dom->getElementsByTagName('base');
        if ($bases->length) $base = Url::resolve($bases->item(0)->getAttribute('href'), $base) ?: $base;
        foreach (iterator_to_array($dom->getElementsByTagName('base')) as $el) $el->parentNode->removeChild($el);
        foreach (iterator_to_array(self::elements($dom)) as $el) {
            $tag = strtolower($el->tagName);
            if ($el->getAttribute('id') === 'wpadminbar') { $el->parentNode->removeChild($el); continue; }
            if ($tag === 'link' && preg_match('/https:\/\/api\.w\.org|EditURI|wlwmanifest|shortlink/i', $el->getAttribute('rel'))) { $el->parentNode->removeChild($el); continue; }
            if ($tag === 'link' && ($job['settings']['format'] ?? '') === 'static' && preg_match('~(?:application/(?:json|rsd\+xml|rss\+xml|atom\+xml)|text/xml\+oembed)~i', $el->getAttribute('type')) && Url::sameSite(Url::resolve($el->getAttribute('href'), $base), $job['home'])) {
                $el->parentNode->removeChild($el); continue;
            }
            if ($tag === 'meta' && strtolower($el->getAttribute('name')) === 'generator' && preg_match('/^WordPress\b/i', $el->getAttribute('content'))) {
                $el->parentNode->removeChild($el); continue;
            }
            if (in_array($tag, ['a','area'], true) && $el->hasAttribute('href')) {
                $full = Url::resolve($el->getAttribute('href'), $base);
                if ($full && self::leftOut($job, $full) && Url::lookup($full, $job)[0] === '') {
                    // The words stay as they are, only the way to a page that does not exist goes.
                    foreach (['href','target','rel','ping'] as $attr) $el->removeAttribute($attr);
                    $job['plain_links'] = 1 + ($job['plain_links'] ?? 0);
                } else $el->setAttribute('href', self::navigation($job, $el->getAttribute('href'), $base, $record['path']));
            }
            foreach (self::NAV as $attr) if ($el->hasAttribute($attr)) {
                $raw = $el->getAttribute($attr);
                if (preg_match('~^(?:https?://|/|\.\.?/)~i', $raw) || Url::lookup(Url::resolve($raw, $base), $job)[0] !== '') {
                    $el->setAttribute($attr, self::navigation($job, $raw, $base, $record['path']));
                }
            }
            self::loose($job, $el, $base, $record['path'], true);
            if ($tag === 'script') self::integrity($job, $el, $el->getAttribute('src'), $base);
            if ($tag === 'link' && $el->hasAttribute('href')) {
                $rel = strtolower($el->getAttribute('rel'));
                self::integrity($job, $el, $el->getAttribute('href'), $base);
                $isSeoPageLink = (bool)preg_match('/(?:canonical|alternate|prev|next)/i', $rel);
                $el->setAttribute('href', self::localized($job, $el->getAttribute('href'), $base, $record['path'], !$isSeoPageLink, $isSeoPageLink));
            }
            if ($tag === 'meta') {
                $metaKey = strtolower($el->getAttribute('property') ?: $el->getAttribute('name'));
                if (in_array($metaKey, ['og:url','twitter:url'], true)) $el->setAttribute('content', self::localized($job, $el->getAttribute('content'), $base, $record['path'], false, true));
                elseif (in_array($metaKey, self::SOCIAL_IMAGES, true)) $el->setAttribute('content', self::localized($job, $el->getAttribute('content'), $base, $record['path'], true, true));
            }
            if ($tag === 'use' || $tag === 'image') foreach (['href', 'xlink:href'] as $attr) if ($el->hasAttribute($attr) && !str_starts_with($el->getAttribute($attr), '#')) $el->setAttribute($attr, self::localized($job, $el->getAttribute($attr), $base, $record['path'], true));
            foreach (self::MEDIA as $attr) {
                if ($el->hasAttribute($attr) && !in_array($tag, ['iframe', 'embed', 'object'], true)) {
                    $value = in_array($attr, ['data-bg', 'data-background-image'], true) && str_contains($el->getAttribute($attr), 'url(') ? self::css($job, $el->getAttribute($attr), $base, $record['path'], true) : self::localized($job, $el->getAttribute($attr), $base, $record['path'], true);
                    $el->setAttribute($attr, $value);
                }
            }
            foreach (self::SETS as $attr) if ($el->hasAttribute($attr)) {
                $items = [];
                foreach (self::srcset($el->getAttribute($attr)) as [$src, $descriptor]) $items[] = self::localized($job, $src, $base, $record['path'], true) . ($descriptor ? ' ' . $descriptor : '');
                $el->setAttribute($attr, implode(', ', $items));
            }
            if ($el->hasAttribute('style')) $el->setAttribute('style', self::css($job, $el->getAttribute('style'), $base, $record['path'], true));
            if ($tag === 'style') $el->textContent = self::css($job, $el->textContent, $base, $record['path'], true);
            if ($tag === 'script') {
                if (!$el->hasAttribute('src')) {
                    $type = strtolower(trim($el->getAttribute('type')));
                    if ($type === 'importmap') $el->textContent = self::importMap($job, $el->textContent, $base, $record['path'], true);
                    elseif ($type === 'application/ld+json') $el->textContent = self::jsonMedia($job, $el->textContent, $base, $record['path'], true, true);
                    elseif (in_array($type, ['', 'module', 'text/javascript', 'application/javascript'], true)) $el->textContent = self::js($job, $el->textContent, $base, $record['path'], true);
                }
            }
            if ($tag === 'form') {
                $search = !empty($job['settings']['local_search']) && strtolower($el->getAttribute('method') ?: 'get') === 'get' && ($el->getAttribute('action') === '' || Url::sameSite(Url::resolve($el->getAttribute('action'), $base), $job['home']));
                $searchInput = null;
                foreach ($el->getElementsByTagName('input') as $input) if ($input->getAttribute('name') === 's') $searchInput = $input;
                if ($search && $searchInput) {
                    $searchInput->setAttribute('name', 'q');
                    $el->setAttribute('action', Url::relative($record['path'], Search::PAGE));
                    $el->setAttribute('method', 'get'); $el->setAttribute('data-sitemirror-search', 'true');
                    $el->removeAttribute('target'); $el->removeAttribute('onsubmit');
                    continue;
                }
                $el->removeAttribute('action'); $el->removeAttribute('target');
                $el->removeAttribute('onsubmit');
                $el->setAttribute('data-sitemirror-static-form', 'true');
            }
            if ($tag === 'input' && (strtolower($el->getAttribute('type')) === 'password' || preg_match('/nonce|password|csrf|authenticity_token/i', $el->getAttribute('name')))) $el->setAttribute('value', '');
        }
        Speed::page($dom);
        Seo::inspect($job, $key, $dom);
        Manifest::prepare($job, $key, $dom);
        $body = $dom->getElementsByTagName('body')->item(0) ?: $dom->documentElement;
        $script = $dom->createElement('script');
        $script->setAttribute('src', Url::relative($record['path'], 'assets/js/sitemirror-static.js'));
        $script->setAttribute('defer', ''); $body->appendChild($script);
        // Whole-document saveHTML() can entity-encode Unicode in raw script/style
        // text. Serializing top-level nodes preserves UTF-8 and the source doctype.
        $html = '';
        foreach ($dom->childNodes as $node) $html .= $dom->saveHTML($node);
        if (!preg_match('/^\s*<!doctype/i', $html)) $html = "<!doctype html>\n" . $html;
        Store::write($job['id'], 'export/' . $record['path'], $html);
        Search::prepare($job, $key, $dom);
        $job['pages'][$key]['export_sha256'] = Store::sum($html);
    }

    private static function finish(array &$job): void {
        if (!empty($job['discovery']['hash']) && !hash_equals($job['discovery']['hash'], hash('sha256', implode("\n", array_keys($job['pages']))))) throw new \RuntimeException('The saved queue changed. Start a new export.');
        $pages = array_filter($job['pages'], fn($p) => $p['status'] === 'done');
        foreach ($pages as $page) {
            $pid = (int)($page['discovery_meta']['post_id'] ?? 0);
            if ($pid && !Discovery::publicPost($pid)) throw new \RuntimeException('A published page became private or was removed. Start a fresh export.');
            if (empty($page['export_sha256']) || !is_file(Store::file($job['id'], 'export/' . $page['path']))) throw new \RuntimeException('A rewritten document is missing. Restart this export.');
        }
        foreach ($job['assets'] as $asset) {
            if (empty($asset['attachment']) || $asset['status']!=='done') continue;
            $post=get_post((int)$asset['attachment']);
            if (!$post || !LocalAssets::publicAttachment($post)) throw new \RuntimeException('The visibility of a media item changed. Start a new export.');
        }
        if (!$pages) throw new \RuntimeException(!empty($job['denied']) ? 'HTTP 403. No pages were accessible. Check public access in a private window and ask the host to review denied requests.' : 'No public pages could be captured. Check Export notes and try Browser mode on the same origin.');
        if (!isset($pages[Url::key($job['home'])])) self::warning($job, 'The home page was not selected or could not be captured. Open a selected page from its folder.');
        if ($job['settings']['destination'] === '') self::warning($job, 'SEO canonical URLs retain the original website. Set a destination URL when exporting for a new live domain.');
        Store::write($job['id'], 'export/assets/js/sitemirror-static.js', file_get_contents(SMWP_DIR . 'assets/static-runtime.js'));
        if (($job['settings']['format'] ?? '') === 'static') Speed::rules($job['id']);
        Seo::write($job, $pages);
        $home = $pages[Url::key($job['home'])] ?? reset($pages);
        $homeLink = htmlspecialchars(Url::deployed($job, $home['path']), ENT_QUOTES, 'UTF-8');
        Store::write($job['id'], 'export/404.html', '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="robots" content="noindex"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Page not found</title></head><body><main><h1>Page not found</h1><a href="' . $homeLink . '">Return to website</a></main></body></html>');
        Search::write($job);
        Manifest::write($job, $pages);
        if (($job['settings']['format'] ?? 'migration') === 'migration') Store::write($job['id'], 'export/sitemirror-routes.json', wp_json_encode(['version' => SMWP_VERSION, 'pages' => array_values(array_map(fn($p) => ['source' => $p['url'], 'public_url'=>$p['seo']['url'], 'path' => $p['path'], 'source_sha256' => $p['source_sha256'] ?? '', 'export_sha256' => $p['export_sha256'] ?? ''], $pages))], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        Pack::open($job);
    }

    private static function done(array &$job): void {
        // Everything that takes time comes before the last rename, so a stop in between loses nothing.
        $file = Pack::file($job);
        $job['zip_bytes'] = (int)filesize($file);
        // The fingerprint of a very large ZIP takes some seconds. It follows when the download is there already.
        $job['zip_hash'] = $job['zip_bytes'] <= 67108864 ? Store::sumFile($file) : '';
        $count = Pack::close($job);
        $job['quality'] = Quality::summary($job);
        $job['status'] = !$job['quality']['resources_complete'] ? 'ready_incomplete' : ($job['warnings'] ? 'ready_with_warnings' : 'ready');
        $job['stage'] = 'ready';
        $job['finished_at'] = time();
        Store::write($job['id'], 'report.json', wp_json_encode(array_merge(Quality::report($job), ['status' => $job['status'], 'archive_files' => $count, 'archive_sha256' => $job['zip_hash']]), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        Store::save($job);
        foreach (['pack.list','pack.index','pack.stop','help.time','help.pack','help.pictures'] as $f) @unlink(Store::file($job['id'], $f));
    }

    /** The fingerprint of a large ZIP, written down after it is ready. */
    private static function seal(string $id): void {
        $job = Store::get($id);
        if (!empty($job['zip_hash'])) return;
        $hash = (string)hash_file('sha256', Store::file($id, 'frontend.zip'));
        if (strlen($hash) !== 64 || !($lock = Store::lock($id))) return;
        try {
            $job = Store::get($id); $job['zip_hash'] = $hash;
            $report = json_decode((string)@file_get_contents(Store::file($id, 'report.json')), true);
            if (is_array($report)) Store::write($id, 'report.json', wp_json_encode(['archive_sha256'=>$hash] + $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            Store::save($job);
        } finally { flock($lock, LOCK_UN); fclose($lock); }
    }

    /** Pages, or files, from several places at once: from disk when they are ours, otherwise over a few open connections. */
    private static function drain(array &$job, string $kind, ?LocalAssets $local, float $deadline, callable $stop): void {
        $group = $kind === 'page' ? 'pages' : 'assets';
        $queue = new \SplQueue(); $again = []; $flying = []; $due = 0;
        foreach ($job[$group] as $url => $item) if ($item['status'] === 'pending') {
            if (($item['due'] ?? 0) > time()) { $due = $due ? min($due, $item['due']) : $item['due']; continue; }
            if (empty($item['attempts'])) $queue->enqueue($url); else $again[] = $url; }
        foreach ($again as $url) $queue->enqueue($url);
        if ($due && !count($queue)) { $job['rest_until'] = $due; return; }
        $next = static function() use (&$job, &$flying, $queue, $kind, $local, $deadline, $stop): ?array {
            // While requests are open, work on the disk stays short so their answers do not wait.
            $until = $flying ? min($deadline, microtime(true) + .15) : $deadline;
            for ($n = count($queue); $n > 0 && microtime(true) < $until && !$stop(); $n--) {
                if (!empty($job['rest_until']) && $job['rest_until'] > time()) return null;
                if (self::deaf($job)) return null;
                $url = $queue->dequeue();
                if ($kind === 'asset') {
                    self::at($job['id'], 'assets ' . $url);
                    if (($file = Large::local($job, $url)) && self::collectLarge($job, $url, $file)) { self::keep($job); continue; }
                    $got = $local ? $local->take($job, $url) : null;
                    if (is_array($got)) { self::collect($job, $kind, $url, $got, null, true); self::keep($job); continue; }
                    if ($got === 'wait') { $queue->enqueue($url); continue; }
                    // The website said “not found” for five such files and never anything else: the others are not asked for.
                    if ($local && $got === null && ($job['gone'] ?? []) && ($place = $local->absent($job, $url)) !== '' && ($job['gone'][$place] ?? 0) >= 5) { self::collect($job, $kind, $url, ['failure'=>'HTTP 404 on a public asset request.', 'code'=>404], null, true); self::keep($job); continue; }
                }
                if ($kind === 'asset' && isset($job['outside'][$url]) && Outside::given($job, $url)) { self::collect($job, $kind, $url, ['failure'=>'This website did not answer.', 'code'=>410], null, true); continue; }
                if (!Capture::eligible($job, $kind, $url)) { if ($local) $local->excuse($url); self::collect($job, $kind, $url, ['failure'=>'Outside public export scope or no longer published.', 'code'=>410], null, true); continue; }
                $flying[$url] = true;
                return ['kind'=>$kind, 'url'=>$url];
            }
            return null;
        };
        $done = static function(string $url, array $answer) use (&$job, &$flying, $kind, $local): void {
            unset($flying[$url]);
            if (!empty($answer['deaf']) && !isset($job['outside'][$url]) && !Outside::foreign($url, $job)) {
                // The door is closed, the file is innocent. It keeps its place in the queue.
                if ($local) $local->excuse($url);
                $job['deaf'] = (int)$answer['deaf'] + ($job['deaf'] ?? 0); $job['smooth'] = 0;
                self::keep($job); return;
            }
            if (empty($answer['deaf'])) unset($job['deaf']);
            if ($local) $local->prove($job, $url, $answer);
            if ($local && ($place = $local->absent($job, $url)) !== '') {
                if (isset($answer['body'])) $job['gone'][$place] = -100000;
                elseif ((int)$answer['code'] === 404) $job['gone'][$place] = 1 + ($job['gone'][$place] ?? 0);
            }
            self::collect($job, $kind, $url, $answer, null, true);
            if (!isset($answer['body'])) $job['smooth'] = 0;
            else {
                $took = (float)($answer['took'] ?? 0); $job['smooth']++;
                $job['pace'] = empty($job['pace']) ? $took : $job['pace'] * .9 + $took * .1;
                if ($kind === 'page') self::tune($job);
            }
            self::keep($job);
        };
        $job['smooth'] ??= 0; $job['lanes'] = min(self::lanes(), max(1, (int)($job['lanes'] ?? 4)));
        // The first page alone shows whether this server can read itself.
        $first = $kind === 'page' && !array_filter($job['pages'], static fn($p) => $p['status'] === 'done');
        // Measuring begins anew with each shift: the first answers of a cold start say nothing.
        $job['tune']['t'] = microtime(true); $job['tune']['n'] = 0;
        $lanes = static function() use (&$job, $kind): int { return $kind === 'page' ? (int)$job['lanes'] : min(12, (int)$job['lanes'] * 2); };
        Net::pool($job, $next, $done, $stop, $first ? 1 : $lanes, $first ? microtime(true) + .001 : $deadline, $kind === 'page' && !$first ? self::meanwhile($job) : null);
    }

    /**
     * v15.22.0: how many pages at once? The one that brings the most pages in a minute. A slow answer alone says nothing:
     * many servers wait for their database and can do ten pages in the time of one.
     */
    private static function tune(array &$job): void {
        $t =& $job['tune']; $t['n']++; $now = microtime(true); $time = $now - $t['t'];
        if ($t['n'] < 2 * $job['lanes'] || $time < max(4, 2 * $job['pace'])) return;
        $rate = $t['n'] / $time; $t['n'] = 0; $t['t'] = $now;
        $job['rate'] = empty($job['rate']) ? $rate : $job['rate'] * .6 + $rate * .4;
        if (!empty($t['rest'])) { $t['rest']--; return; }
        if (empty($t['best']) || $rate > $t['best'] * 1.07) { $t['best'] = $rate; $t['with'] = $job['lanes']; $job['lanes'] = min(self::lanes(), $job['lanes'] + 2); if ($job['lanes'] === $t['with']) $t['rest'] = 12; }
        else { $job['lanes'] = max(1, min(self::lanes(), (int)$t['with'])); $t['best'] = $rate; $t['rest'] = 12; }
    }

    /** Work for the time in which the server builds pages: own files from the disk. Never anything that takes longer than a blink, or finished pages would wait. */
    private static function meanwhile(array &$job): ?callable {
        if (empty($job['local_enabled']) || $job['settings']['capture'] !== 'auto') return null;
        $local = null; $queue = []; $seen = 0;
        return static function() use (&$job, &$local, &$queue, &$seen): bool {
            $until = microtime(true) + .08; $did = false;
            if (count($job['assets']) > $seen) { foreach (array_slice($job['assets'], $seen, null, true) as $url => $a) if ($a['status'] === 'pending') $queue[] = $url; $seen = count($job['assets']); }
            $local ??= new LocalAssets($job);
            while ($queue && microtime(true) < $until) {
                $url = array_pop($queue);
                if (($job['assets'][$url]['status'] ?? '') !== 'pending' || !($got = $local->read($job, $url))) continue;
                self::collect($job, 'asset', $url, $got, null, true); $did = true;
            }
            if ($did) self::keep($job);
            return $did;
        };
    }

    /** Pages asked for at the same time. More would keep visitors of a small host waiting. */
    private static function lanes(): int { return max(1, min(12, (int)apply_filters('smwp_export_lanes', 10))); }

    /** Progress is written down every second or two, not after every few files: that file has several MB on a large site. */
    private static float $kept = 0.0;
    private static float $shown = 0.0;
    private static float $pause = 1.5;
    public static function keep(array &$job, bool $now = false): void {
        $time = microtime(true);
        if (!$now && $time - self::$shown < 1.5) return;
        self::estimate($job);
        if ($now || $time - self::$kept >= self::$pause) {
            Store::save($job);
            // On a slow disk the notes must not take more time than the work.
            if (!empty($job['ahead'])) Helper::call($job, 'pack');
            elseif (in_array($job['stage'], ['pages','assets','pictures'], true) && count($job['assets']) > 20 && Helper::spent($job['id']) < Speed::limit() - 1 && apply_filters('smwp_export_lighter_pictures', true) && Helper::due($job['id'], 'pictures') && Speed::waiting($job, $job['stage'] === 'pages' ? 12 : 3)) Helper::call($job, 'pictures');
            self::$kept = microtime(true); self::$pause = max(1.5, min(8, 15 * (self::$kept - $time)));
        } else Store::live($job);
        self::$shown = microtime(true);
    }

    /** How far this step is, as [done, all]. */
    private static function progress(array $job): array {
        switch ($job['stage']) {
            case 'pages': case 'assets':
                $n = 0; foreach ($job[$job['stage']] as $item) if ($item['status'] === 'pending' || $item['status'] === 'held') $n++;
                return [count($job[$job['stage']]) - $n, count($job[$job['stage']])];
            case 'rewrite_assets': return [$job['cursor'] ?? 0, count($job['assets'])];
            case 'rewrite_pages': return [$job['cursor'] ?? 0, count($job['pages'])];
            case 'pack': return [$job['pack']['at'] ?? 0, max($job['pack']['at'] ?? 0, $job['pack']['bytes'] ?? 0)];
            case 'check': return [$job['pack']['pos'] ?? 0, $job['pack']['at'] ?? 0];
        }
        return [0, 0];
    }

    /** Seconds left in this step, from the speed of the last half minute or so. */
    private static function estimate(array &$job): void {
        $now = microtime(true); $e =& $job['eta'];
        if ($job['stage'] === 'pictures') { $e = ['stage'=>'pictures', 'left'=>max(1, (int)ceil(Speed::TIME - ($job['light_time'] ?? 0) - Helper::spent($job['id'])))]; return; }
        [$done, $all] = self::progress($job);
        if (($e['stage'] ?? '') !== $job['stage']) { $e = ['stage'=>$job['stage'], 't'=>$now, 'n'=>$done, 'rate'=>0, 'left'=>0]; return; }
        $time = $now - $e['t'];
        if ($time < 3) return;
        $rate = max(0, $done - $e['n']) / $time;
        $e['rate'] = $e['rate'] ? $e['rate'] * .75 + $rate * .25 : $rate;
        $e['t'] = $now; $e['n'] = $done;
        $e['left'] = $e['rate'] > 0 ? (int)ceil(($all - $done) / $e['rate']) : 0;
    }

    /** Four times in a row without a connection; at the very beginning one is enough. */
    public static function deaf(array $job): bool {
        $n = (int)($job['deaf'] ?? 0);
        return $n >= 4 || ($n && !in_array('done', array_column($job['pages'], 'status'), true));
    }

    /** The server cannot reach its own website. Is there another way, or is the usual one open again? One look a minute. */
    private static function knock(array &$job, string $kind): bool {
        if (!Net::possible() || ($job['deaf_look'] ?? 0) > time() - 45) return false;
        $job['deaf_look'] = time(); self::keep($job, true);
        $way = Net::detour($job); Net::guide($job);
        if ($way === '') return false;
        unset($job['deaf'], $job['deaf_look'], $job['browser_preferred'][$kind]);
        // It may have been the number of connections that closed the door.
        $job['lanes'] = max(1, min(3, (int)($job['lanes'] ?? 3)));
        // What failed while the door was closed has all its tries again, and so have the folders.
        foreach (['pages','assets'] as $group) foreach ($job[$group] as &$item) if ($item['status'] === 'pending') $item['attempts'] = 0;
        unset($item);
        foreach ($job['proof_tries'] ?? [] as $proof => $n) if (($job['proof'][$proof] ?? '') === 'no') unset($job['proof'][$proof]);
        $job['proof_tries'] = []; $job['next'] = [];
        return true;
    }

    /**
     * v15.22.0: one file must not hold up everything. Whatever is being worked on is written down; if the server ended
     * the work twice at the same place (memory, time), that file or page is noted as missing and the export goes on.
     */
    private static function at(string $id, string $what): void {
        static $of = '', $h = null;
        if ($of !== $id) { $of = $id; $h = @fopen(Store::file($id, 'at'), 'c+b'); }
        if ($h && ftruncate($h, 0) && rewind($h) && $what !== '') { fwrite($h, $what); fflush($h); }
    }
    private static function guard(array &$job): void {
        $file = Store::file($job['id'], 'at'); $what = (string)@file_get_contents($file); self::at($job['id'], '');
        if ($what === '') return;
        $times = $job['fatal'][$what] = 1 + ($job['fatal'][$what] ?? 0);
        [$group, $key] = explode(' ', $what, 2) + ['', ''];
        if ($times < 2 || !isset($job[$group][$key]) || !in_array($job[$group][$key]['status'], ['pending','done'], true)) return;
        if ($job[$group][$key]['status'] === 'done' && in_array($job['stage'], ['pages','assets'], true)) return;
        $job[$group][$key]['status'] = 'failed'; $job[$group][$key]['error'] = 'The server stopped twice while working on it.';
        self::warning($job, ($group === 'pages' ? 'Page' : 'Asset') . ' skipped: ' . substr(explode('?', $key, 2)[0], 0, 170) . ' — The server stopped twice while working on it.');
    }

    /** What the server could not read goes to the open tab. Without one, the export does not stop for a few files. */
    private static function held(array &$job, string $kind): bool {
        if (empty($job['held'][$kind])) return false;
        unset($job['held'][$kind]);
        $group = $kind === 'page' ? 'pages' : 'assets';
        $nothing = $kind === 'page' && !array_filter($job['pages'], static fn($p) => $p['status'] === 'done');
        $tab = Runner::watched($job['id']) || $nothing;
        foreach ($job[$group] as $url => &$item) if ($item['status'] === 'held') {
            $item['status'] = $tab ? 'pending' : 'failed';
            if (!$tab) self::warning($job, ucfirst($kind) . ' skipped: ' . substr(explode('?', $url, 2)[0], 0, 170) . ' — ' . ($item['error'] ?? ''));
        }
        unset($item);
        if ($tab) { $job['browser_preferred'][$kind] = true; $job['next'][$group] = 0; }
        return $tab;
    }

    private static function nextKey(array &$job, string $group): ?string {
        $cursor = (int)($job['next'][$group] ?? 0);
        while ($cursor < count($job[$group])) {
            $key = $job['queue'][$group][$cursor] ?? null;
            if ($key === null) {
                $job['queue'][$group] = array_keys($job[$group]);
                $key = $job['queue'][$group][$cursor];
            }
            if (($job[$group][$key]['status'] ?? '') === 'pending') return $key;
            $job['next'][$group] = ++$cursor;
        }
        return null;
    }

    public static function tick(string $id, ?array $packet = null, float $seconds = 6): array {
        $lock = Store::lock($id);
        if (!$lock) return ['busy'=>true] + Store::glance($id);
        wp_raise_memory_limit('admin');
        $receiving = false;
        try {
            $job = Store::get($id);
            if (in_array($job['status'], ['ready','ready_with_warnings','ready_incomplete','failed','cancelled','paused'], true)) return Store::summary($job);
            if (is_file(Store::file($id, 'cancel'))) {
                Recovery::checkpoint($job);
                Store::save($job); Plugin::clearActive($id);
                return Store::summary($job);
            }
            if (!Store::compatible($job)) throw new \RuntimeException('The plugin was updated. Start a fresh export with the new version.');
            if (time() - ($job['started_at'] ?? $job['created_at']) > Store::LIFE) throw new \RuntimeException('This export stood still for too long. Start a new export.');
            if (!empty($job['browser_request'])) {
                if ($packet === null && Runner::watched($id)) return ['needs_tab'=>true] + Store::summary($job);
                // The tab that was asked is closed.
                if ($packet === null) unset($job['browser_request']);
            }
            if (!empty($job['browser_request'])) {
                $receiving = true;
                $extra = $packet['extra'] ?? [];
                if (!is_array($extra) || count($extra)>7) throw new \RuntimeException('Invalid capture group.');
                $tasks = $job['browser_request']['more'] ?? [];
                unset($packet['extra']);
                $items = array_merge([$packet],array_values($extra));
                foreach ($items as $index=>$part) {
                    if ($index && is_file(Store::file($id, 'cancel'))) break;
                    if (empty($job['browser_request'])) {
                        $next = array_shift($tasks);
                        if (!$next || self::nextKey($job,$job['stage']) !== $next['url']) throw new \RuntimeException('Refresh the export to resume.');
                        // A split image can carry over into the next request. Preserve outstanding tickets.
                        if ($tasks) $next['more'] = $tasks;
                        $job['browser_request'] = $next;
                    }
                    $task = $job['browser_request'];
                    if ($index && !hash_equals($task['token'],(string)($part['token']??''))) throw new \RuntimeException('Stale batch.');
                    $response = Capture::receive($job, $part);
                    if ($response === null) {
                        if (isset($part['digest']) || !$job['browser_request']['offset']) break;
                        continue;
                    }
                    $receiving = false;
                    self::collect($job, $task['kind'], $task['url'], $response);
                    $receiving = true;
                }
                $receiving = false;
                if (!empty($job['browser_request']) && !is_file(Store::file($id,'cancel'))) { Store::save($job); return Store::summary($job); }
            } elseif ($packet !== null) return Store::summary($job);
            self::guard($job); Net::guide($job);
            // Nobody took over the last shift: look once whether the server still reaches its own website.
            if (Runner::$alone && empty($job['alone'])) { $job['alone'] = 1; $job['deaf'] = max(4, (int)($job['deaf'] ?? 0)); unset($job['deaf_look']); }
            $job['status'] = 'running';
            $deadline = microtime(true) + $seconds;
            $stop = static function() use ($id): bool { static $file = null; static $seen = 0.0; if (microtime(true) - $seen > 2) { $seen = microtime(true); Runner::sign($id); } return is_file($file ??= Store::file($id, 'cancel')); };
            unset($job['needs_tab']); self::$kept = microtime(true);
            if (!empty($job['rest_until']) && $job['rest_until'] <= time()) unset($job['rest_until']);
            $keysByStage = []; $local = null;
            while (microtime(true) < $deadline) {
                self::keep($job);
                if ($stop()) { Recovery::checkpoint($job); break; }
                if (!empty($job['rest_until'])) break;
                if (in_array($job['stage'], ['pages','assets'], true)) {
                    $kind = $job['stage'] === 'pages' ? 'page' : 'asset';
                    $key = self::nextKey($job, $job['stage']);
                    if ($kind === 'asset' && !empty($job['local_enabled']) && $job['settings']['capture'] === 'auto') $local ??= new LocalAssets($job);
                    // Nothing could be read so far: do not knock on a closed door a thousand times.
                    if ($key === null || (($job['held'][$kind] ?? 0) > 2 && $kind === 'page' && !array_filter($job['pages'], static fn($p) => $p['status'] === 'done'))) {
                        if (self::held($job, $kind)) continue;
                        if ($key === null) { $job['stage'] = $kind === 'page' ? 'scan_frozen' : 'pictures'; if ($kind === 'page') Pass::forget($id); }
                        continue;
                    }
                    if (self::deaf($job) && !self::knock($job, $kind)) {
                        if (!Runner::watched($id)) { $job['needs_tab'] = true; break; }
                        $job['browser_preferred'][$kind] = true;
                    }
                    if ($job['settings']['capture'] === 'browser' || !empty($job['browser_preferred'][$kind])) {
                        if (!Runner::watched($id)) {
                            // The tab was closed. What the server had already tried itself is noted as missing;
                            // only when it can read nothing at all does the export wait for the tab.
                            if (($job['settings']['capture'] === 'auto') && !empty($job[$job['stage']][$key]['error']) && ($kind === 'asset' || in_array('done', array_column($job['pages'], 'status'), true))) {
                                $job[$job['stage']][$key]['status'] = 'failed';
                                self::warning($job, ucfirst($kind) . ' skipped: ' . substr(explode('?', $key, 2)[0], 0, 170) . ' — ' . $job[$job['stage']][$key]['error']);
                                continue;
                            }
                            // Perhaps the host lets the server read again by now: one look a minute.
                            if ($job['settings']['capture'] === 'auto' && ($job['knock'] ?? 0) < time() - 50) {
                                $job['knock'] = time();
                                try { $answer = Capture::server($key, $job, $kind); }
                                catch (\RuntimeException $e) { $answer = null; }
                                if ($answer) { unset($job['browser_preferred'][$kind]); self::collect($job, $kind, $key, $answer, null, true); continue; }
                            }
                            $job['needs_tab'] = true; break;
                        }
                        self::collect($job, $kind, $key, null, $local);
                        if (!empty($job['browser_request'])) break;
                    } elseif (Net::possible()) self::drain($job, $kind, $local, $deadline, $stop);
                    else self::collect($job, $kind, $key, null, $local);
                } elseif ($job['stage'] === 'scan_frozen') {
                    $pending = array_filter($job['pages'], fn($p) => !empty($p['needs_scan']));
                    if ($pending) self::scanSavedPage($job, array_key_first($pending));
                    else $job['stage'] = 'assets';
                } elseif ($job['stage'] === 'pictures') {
                    if (Speed::lighter($job, $deadline, $stop)) { $job['stage'] = 'rewrite_assets'; $job['cursor'] = 0; }
                } elseif ($job['stage'] === 'rewrite_assets') {
                    $keys = $keysByStage['assets'] ??= array_keys($job['assets']);
                    if ($job['cursor'] < count($keys)) {
                        $key = $keys[$job['cursor']++]; $asset = $job['assets'][$key]; if (($asset['kind'] ?? 'binary') !== 'binary') self::at($id, 'assets ' . $key);
                        if ($asset['status'] === 'done') {
                            $raw = Store::file($id, 'raw/assets/' . hash('sha256', $key));
                            if ($asset['kind'] === 'binary') {
                                $dest = Store::file($id,'export/'.$asset['path']);
                                if (!is_dir(dirname($dest))) wp_mkdir_p(dirname($dest));
                                if (function_exists('link') && !is_file($dest) && @link($raw,$dest)) {
                                    $job['assets'][$key]['export_sha256'] = $asset['source_sha256'];
                                    continue;
                                }
                            }
                            if ($asset['kind'] === 'binary' && filesize($raw) > 8388608) {
                                if (!@copy($raw, $dest) || filesize($dest) !== filesize($raw)) throw new \RuntimeException('Not enough free disk space to write export content safely.');
                                $job['assets'][$key]['export_sha256'] = $asset['source_sha256'];
                                continue;
                            }
                            $body = file_get_contents($raw);
                            $base = $asset['final_url'] ?? $key;
                            if ($asset['kind'] === 'css') $body = self::css($job, $body, $base, $asset['path'], true);
                            if ($asset['kind'] === 'js') $body = self::js($job, $body, $base, $asset['path'], true);
                            Store::write($id, 'export/' . $asset['path'], $body);
                            $job['assets'][$key]['export_sha256'] = Store::sum($body);
                        }
                    } else { $job['stage'] = 'rewrite_pages'; $job['cursor'] = 0; Pack::ahead($job); self::keep($job, true); }
                } elseif ($job['stage'] === 'rewrite_pages') {
                    $keys = $keysByStage['pages'] ??= array_keys($job['pages']);
                    if ($job['cursor'] < count($keys)) { $key = $keys[$job['cursor']++]; if ($job['pages'][$key]['status'] === 'done') { self::at($id, 'pages ' . $key); self::renderPage($job, $key); } }
                    else $job['stage'] = 'zip';
                } elseif ($job['stage'] === 'zip') { self::finish($job); $job['stage'] = 'pack'; }
                elseif ($job['stage'] === 'pack') { if (Pack::add($job, $deadline, $stop)) $job['stage'] = 'check'; }
                elseif ($job['stage'] === 'check') { if (Pack::check($job, $deadline, $stop)) { self::done($job); break; } }
            }
            if ($job['status']==='running' && is_file(Store::file($id,'cancel'))) Recovery::checkpoint($job);
            Store::save($job); self::at($id, '');
            if ($job['status'] !== 'running') Plugin::clearActive($id);
            $done = $job['stage'] === 'ready';
            return ['resting'=>!empty($job['rest_until']), 'needs_tab'=>!empty($job['needs_tab']) || !empty($job['browser_request'])] + Store::summary($job);
        } catch (\Throwable $e) {
            if ($receiving || !isset($job)) throw $e;
            unset($job['browser_request']);
            $job['failed_stage'] = $job['stage'];
            $job['status'] = 'failed'; $job['stage'] = 'failed'; $job['error'] = $e->getMessage();
            $job['finished_at'] = time();
            try {
                $report = Quality::report($job);
                $report['status'] = 'failed';
                $report['error'] = $job['error'];
                $report['failed_stage'] = $job['failed_stage'];
                Store::write($id, 'report.json', wp_json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR));
                $job['failure_report'] = true;
            } catch (\Throwable $ignored) { /* Preserve the original failure even if disk space ran out. */ }
            Store::save($job); Plugin::clearActive($id);
            return Store::summary($job);
        } finally {
            flock($lock, LOCK_UN); fclose($lock);
            // Nobody has to wait for the tidying: the export is open for the next request already.
            if (!empty($done)) { try { self::seal($id); Store::tidy($id); } catch (\Throwable $e) { /* The ZIP is ready all the same. */ } }
        }
    }
}
