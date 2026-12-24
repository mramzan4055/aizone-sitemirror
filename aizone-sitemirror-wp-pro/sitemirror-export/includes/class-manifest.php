<?php
namespace SiteMirrorWP;
defined('ABSPATH') || exit;

/** Portable metadata used by the paired SiteMirror importer. */
final class Manifest {
    private static function textMeta(\DOMXPath $xp, string $query): string {
        $nodes = $xp->query($query);
        if (!$nodes || !$nodes->length) return '';
        return trim((string)$nodes->item(0)->getAttribute('content'));
    }

    public static function prepare(array $job, string $key, \DOMDocument $dom): void {
        $seo = self::headMetadata($dom);
        $page = $job['pages'][$key];
        $seo['robots'] = $page['seo']['robots'];
        if (!$page['seo']['summarize']) $seo['ai'] = [];
        Store::write($job['id'], 'raw/seo/' . hash('sha256', $key) . '.json',
            wp_json_encode($seo, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    private static function headMetadata(\DOMDocument $dom): array {
        $xp = new \DOMXPath($dom);
        $title = '';
        $titles = $dom->getElementsByTagName('title');
        if ($titles->length) $title = trim(html_entity_decode((string)$titles->item(0)->textContent, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $canonical = '';
        foreach ($dom->getElementsByTagName('link') as $link) {
            if (str_contains(strtolower((string)$link->getAttribute('rel')), 'canonical')) {
                $canonical = trim((string)$link->getAttribute('href'));
                break;
            }
        }
        $alternates = [];
        foreach ($dom->getElementsByTagName('link') as $link) {
            if (!str_contains(strtolower((string)$link->getAttribute('rel')), 'alternate')) continue;
            $hreflang = trim((string)$link->getAttribute('hreflang'));
            $href = trim((string)$link->getAttribute('href'));
            if ($hreflang && $href) $alternates[] = ['hreflang' => $hreflang, 'href' => $href];
        }
        $schema = [];
        foreach ($dom->getElementsByTagName('script') as $script) {
            if (strtolower(trim((string)$script->getAttribute('type'))) !== 'application/ld+json') continue;
            $raw = trim((string)$script->textContent);
            if ($raw !== '' && strlen($raw) <= 512000) $schema[] = $raw;
        }

        $headings = [];
        foreach (['h1','h2','h3'] as $tag) {
            foreach ($dom->getElementsByTagName($tag) as $heading) {
                if ($xp->query('ancestor-or-self::*[@data-nosnippet or @hidden or @aria-hidden="true"]', $heading)->length) continue;
                $text = trim(preg_replace('/\s+/u', ' ', (string)$heading->textContent));
                if (strlen($text) > 600) $text = wp_check_invalid_utf8(substr($text, 0, 600), true);
                if ($text !== '') $headings[] = ['level' => $tag, 'text' => $text];
                if (count($headings) >= 18) break 2;
            }
        }
        $summary = '';
        $body = $dom->getElementsByTagName('body')->item(0);
        if ($body) {
            $copy = ($dom->getElementsByTagName('main')->item(0) ?: $body)->cloneNode(true);
            if ($copy instanceof \DOMElement) {
                foreach (['script','style','noscript','svg','template','header','footer','nav','form','aside'] as $removeTag) {
                    while (($nodes = $copy->getElementsByTagName($removeTag))->length) {
                        $node = $nodes->item(0);
                        if ($node && $node->parentNode) $node->parentNode->removeChild($node); else break;
                    }
                }
                foreach (iterator_to_array($xp->query('.//*[@data-nosnippet or @hidden or @aria-hidden="true"]', $copy)) as $node) if ($node->parentNode) $node->parentNode->removeChild($node);
                $summary = trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags(preg_replace('~</(?:h[1-6]|p|li|div|section|article)>~i', ' ', $dom->saveHTML($copy)))));
                $summary = html_entity_decode($summary, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $summary = function_exists('mb_substr') ? mb_substr($summary, 0, 700, 'UTF-8') : wp_check_invalid_utf8(substr($summary, 0, 700), true);
            }
        }
        return [
            'title' => $title,
            'description' => self::textMeta($xp, '//meta[translate(@name,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="description"]'),
            'robots' => self::textMeta($xp, '//meta[translate(@name,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="robots"]'),
            'canonical' => $canonical,
            'og_title' => self::textMeta($xp, '//meta[translate(@property,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="og:title"]'),
            'og_description' => self::textMeta($xp, '//meta[translate(@property,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="og:description"]'),
            'og_image' => self::textMeta($xp, '//meta[translate(@property,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="og:image"]'),
            'twitter_title' => self::textMeta($xp, '//meta[translate(@name,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="twitter:title"]'),
            'twitter_description' => self::textMeta($xp, '//meta[translate(@name,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="twitter:description"]'),
            'hreflang' => $alternates,
            'json_ld' => $schema,
            'ai' => [
                'h1' => $headings && $headings[0]['level'] === 'h1' ? $headings[0]['text'] : '',
                'headings' => $headings,
                'summary' => $summary,
            ],
        ];
    }


    private static function navigation(): array {
        $menus = [];
        $locations = get_nav_menu_locations();
        $locationByTerm = [];
        foreach ((array)$locations as $location => $termId) {
            $termId = (int)$termId;
            if (!$termId) continue;
            if (!isset($locationByTerm[$termId])) $locationByTerm[$termId] = [];
            $locationByTerm[$termId][] = (string)$location;
        }
        foreach (wp_get_nav_menus() as $menu) {
            $items = [];
            foreach (wp_get_nav_menu_items($menu->term_id) ?: [] as $item) {
                $items[] = [
                    'id' => (int)$item->ID,
                    'parent_id' => (int)$item->menu_item_parent,
                    'order' => (int)$item->menu_order,
                    'title' => (string)$item->title,
                    'url' => (string)$item->url,
                    'type' => (string)$item->type,
                    'object' => (string)$item->object,
                    'object_id' => (int)$item->object_id,
                    'target' => (string)$item->target,
                    'attr_title' => (string)$item->attr_title,
                    'description' => (string)$item->description,
                    'classes' => array_values(array_filter((array)$item->classes)),
                    'xfn' => (string)$item->xfn,
                ];
            }
            if (!$items) continue;
            $menus[] = [
                'id' => (int)$menu->term_id,
                'name' => (string)$menu->name,
                'slug' => (string)$menu->slug,
                'locations' => array_values($locationByTerm[(int)$menu->term_id] ?? []),
                'items' => $items,
            ];
        }

        // Full-site-editing themes keep menus in wp_navigation posts. Export
        // those too and let the importer materialize them as editable native
        // menus on the destination, even when the destination theme differs.
        if (function_exists('parse_blocks') && post_type_exists('wp_navigation')) {
            foreach (get_posts(['post_type' => 'wp_navigation', 'post_status' => 'publish', 'posts_per_page' => -1, 'orderby' => 'ID', 'order' => 'ASC']) as $navPost) {
                $items = [];
                $counter = 0;
                $walk = function(array $blocks, int $parentId = 0) use (&$walk, &$items, &$counter, $navPost): void {
                    foreach ($blocks as $block) {
                        $name = (string)($block['blockName'] ?? '');
                        $attrs = (array)($block['attrs'] ?? []);
                        $currentParent = $parentId;
                        if (in_array($name, ['core/navigation-link','core/navigation-submenu'], true) && !empty($attrs['url'])) {
                            $counter++;
                            $syntheticId = ((int)$navPost->ID * 100000) + $counter;
                            $items[] = [
                                'id' => $syntheticId,
                                'parent_id' => $parentId,
                                'order' => $counter,
                                'title' => (string)($attrs['label'] ?? ''),
                                'url' => (string)$attrs['url'],
                                'type' => 'custom',
                                'object' => 'custom',
                                'object_id' => 0,
                                'target' => !empty($attrs['opensInNewTab']) ? '_blank' : '',
                                'attr_title' => '',
                                'description' => '',
                                'classes' => [],
                                'xfn' => '',
                            ];
                            $currentParent = $syntheticId;
                        }
                        if (!empty($block['innerBlocks']) && is_array($block['innerBlocks'])) $walk($block['innerBlocks'], $currentParent);
                    }
                };
                $walk(parse_blocks((string)$navPost->post_content));
                if ($items) {
                    $menus[] = [
                        'id' => (int)$navPost->ID,
                        'name' => (string)($navPost->post_title ?: 'Navigation'),
                        'slug' => 'block-navigation-' . (int)$navPost->ID,
                        'locations' => [],
                        'items' => $items,
                        'source' => 'wp_navigation',
                    ];
                }
            }
        }
        return [
            'menus' => $menus,
            'registered_locations' => array_keys((array)get_registered_nav_menus()),
        ];
    }

    public static function write(array &$job, array $pages): void {
        $migration = ($job['settings']['format'] ?? 'migration') === 'migration';
        $schemaBytes = 0;
        $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR;
        $head = self::head($job, $pages, $migration);
        // Page after page goes straight to the disk, so 5,000 pages need no more memory than 50.
        $list = Store::open($job['id'], 'export/sitemirror-package.json', $migration);
        $index = Store::open($job['id'], 'export/sitemirror-ai-index.json');
        if ($migration) Store::add($list, substr(wp_json_encode($head, $flags), 0, -1) . ',"pages":[');
        Store::add($index, substr(wp_json_encode([
            'format' => 'aizone-sitemirror-ai-index',
            'schema_version' => 1,
            'generated_at' => gmdate('c'),
            'site' => array_intersect_key($head['site'], array_flip(['name','description','language'])),
        ], JSON_PRETTY_PRINT | $flags), 0, -2) . ",\n    \"pages\": [");
        $llms = '# ' . trim((string)get_bloginfo('name')) . "\n";
        $tagline = trim((string)get_bloginfo('description'));
        if ($tagline !== '') $llms .= '> ' . preg_replace('/\s+/u', ' ', $tagline) . "\n";
        $llms .= "\n## Pages\n";
        $llmsCount = $aiCount = $written = 0;
        $forget = !wp_using_ext_object_cache();
        foreach ($pages as $p) {
            $source = (string)$p['url'];
            $postId = (int)($p['discovery_meta']['post_id'] ?? 0);
            $post = $postId ? get_post($postId) : null;
            $parentUrl = '';
            if ($post && $post->post_parent) {
                $parentUrl = (string)get_permalink((int)$post->post_parent);
            }
            $rawFile = Store::file($job['id'], 'raw/seo/' . hash('sha256', $source) . '.json');
            $seo = json_decode(file_get_contents($rawFile), true, 512, JSON_THROW_ON_ERROR);
            $schemaBytes += strlen(implode('', $seo['json_ld'] ?? []));
            if (!$migration || $schemaBytes > 2 * 1048576) {
                // Always present in the actual HTML. Avoid duplicating multi-megabyte blocks.
                $seo['json_ld'] = [];
                $seo['schema_in_html'] = true;
            }
            $path = (string)wp_parse_url($source, PHP_URL_PATH);
            $meta = (array)($p['discovery_meta'] ?? []);
            $summaryText = trim((string)($seo['ai']['summary'] ?? ''));
            if ($forget && $postId) wp_cache_delete($postId, 'posts');
            $record = [
                'source_url' => $source, 'public_url'=>$p['seo']['url'], 'include_summary'=>$p['seo']['summarize'],
                'route_path' => $path ?: '/',
                'file' => (string)$p['path'],
                'post_id' => $postId,
                'post_type' => $post ? $post->post_type : '',
                'post_title' => $post ? $post->post_title : ($seo['title'] ?? ''),
                'post_slug' => $post ? $post->post_name : '',
                'post_parent_url' => $parentUrl,
                'menu_order' => $post ? (int)$post->menu_order : 0,
                'route_type' => (string)($meta['type'] ?? ($post ? 'content:' . $post->post_type : 'route')),
                'authority_score' => (int)($meta['authority_score'] ?? 80),
                'authority_reasons' => array_values((array)($meta['authority_reasons'] ?? [])),
                'in_menu' => !empty($meta['in_menu']),
                'indexable' => $p['seo']['listed'],
                'import_default' => !array_key_exists('included', $meta) || !empty($meta['included']),
                'content_signal' => [
                    'summary_chars' => function_exists('mb_strlen') ? mb_strlen($summaryText, 'UTF-8') : strlen($summaryText),
                    'has_h1' => !empty($seo['ai']['h1']),
                ],
                'seo' => $seo,
            ];
            if ($migration) {
                // The summaries of a very large website stand in the AI index as well.
                if ($list['size'] > 16777216) unset($record['seo']['ai']);
                Store::add($list, ($written++ ? ',' : '') . wp_json_encode($record, $flags));
                if ($list['size'] > 25000000) { Store::drop($list); Store::drop($index); throw new \RuntimeException('This website has too many pages for one WordPress ZIP. Choose Published data or some of the pages, or export it as a plain website.'); }
            }
            if (empty($record['include_summary'])) continue;
            $targetUrl = $record['public_url'];
            $titleText = preg_replace('/\s+/u', ' ', trim((string)(($record['seo']['title'] ?? '') ?: $record['post_title'])));
            if ($titleText === '') $titleText = $targetUrl;
            $desc = trim((string)($record['seo']['description'] ?? ''));
            $ai = (array)($seo['ai'] ?? []);
            Store::add($index, ($aiCount++ ? ',' : '') . "\n        " . str_replace("\n", "\n        ", wp_json_encode([
                'url' => $targetUrl,
                'title' => $titleText,
                'description' => $desc,
                'h1' => (string)($ai['h1'] ?? ''),
                'summary' => (string)($ai['summary'] ?? ''),
                'headings' => (array)($ai['headings'] ?? []),
            ], JSON_PRETTY_PRINT | $flags)));
            if ($llmsCount < 1000) {
                $lineSummary = preg_replace('/\s+/u', ' ', $desc !== '' ? $desc : trim((string)($ai['summary'] ?? '')));
                $lineSummary = function_exists('mb_substr') ? mb_substr($lineSummary, 0, 240, 'UTF-8') : wp_check_invalid_utf8(substr($lineSummary, 0, 240), true);
                $llms .= '- [' . str_replace([']','['], '', $titleText) . '](' . $targetUrl . ')' . ($lineSummary !== '' ? ': ' . $lineSummary : '') . "\n";
                $llmsCount++;
            }
        }
        if ($migration) {
            Store::add($list, '],"ai_readiness":' . wp_json_encode([
                'semantic_headings_preserved' => true,
                'structured_data_preserved' => true,
                'page_summaries_indexed' => true,
                'llms_txt_generated' => true,
                'note' => 'AI discovery files improve machine readability but do not guarantee ranking or inclusion by any AI/search provider.',
            ], $flags) . '}');
            Store::shut($list);
        }
        Store::add($index, ($aiCount ? "\n    " : '') . "]\n}");
        Store::shut($index);
        if ($aiCount > $llmsCount) $llms .= "\nFull inventory " . Url::deployed($job, 'sitemirror-ai-index.json') . "\n";
        Store::write($job['id'], 'export/llms.txt', $llms);
    }

    private static function head(array $job, array $pages, bool $migration): array {
        return [
            'format' => 'aizone-sitemirror-wordpress-package',
            'schema_version' => 3,
            'plugin_version' => SMWP_VERSION,
            'generated_at' => gmdate('c'),
            'source_site' => home_url('/'),
            'destination_hint' => (string)($job['settings']['destination'] ?? ''),
            'site' => [
                'name' => get_bloginfo('name'),
                'description' => get_bloginfo('description'),
                'language' => get_bloginfo('language'),
                'permalink_structure' => (string)get_option('permalink_structure'),
                'show_on_front' => (string)get_option('show_on_front'),
                'front_page_url' => (int)get_option('page_on_front') ? (string)get_permalink((int)get_option('page_on_front')) : home_url('/'),
                'posts_page_url' => (int)get_option('page_for_posts') ? (string)get_permalink((int)get_option('page_for_posts')) : '',
            ],
            'seo_preservation' => [
                'titles' => true,
                'meta_descriptions' => true,
                'robots' => true,
                'canonical' => true,
                'open_graph' => true,
                'twitter_cards' => true,
                'hreflang' => true,
                'json_ld' => true,
                'sitemap' => true,
                'robots_txt' => true,
            ],
            'coverage' => ['scope'=>$job['settings']['scope'], 'failed_pages'=>count($job['pages']) - count($pages), 'limits'=>$job['limits'] ?? []],
            'navigation' => $migration ? self::navigation() : [],
        ];
    }
}
