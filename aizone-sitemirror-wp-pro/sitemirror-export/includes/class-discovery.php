<?php
namespace SiteMirrorWP;
defined('ABSPATH') || exit;

/**
 * Builds the authoritative WordPress route inventory used by SiteMirror.
 *
 * The important distinction in 8.2 is between "publicly queryable" and
 * "belongs to the real website". WordPress/plugins can expose archives,
 * taxonomies and utility routes that are technically public but are not part
 * of the customer-facing site. SiteMirror therefore defaults to authoritative
 * content + routes present in the site's navigation and keeps optional routes
 * out unless explicitly requested.
 */
final class Discovery {
    private const INVENTORY_CAP = 5000;

    public static function publicPost(int $id): bool {
        $p = get_post($id);
        return $p && $p->post_status === 'publish' && $p->post_password === '' && is_post_type_viewable($p->post_type);
    }

    public static function mayIndex(int $id): bool {
        return self::publicPost($id) && self::postIndexable($id);
    }

    private static function postIndexable(int $id): bool {
        // Common SEO-plugin noindex signals. Noindex utility/thank-you pages
        // should not become authoritative migration routes by default.
        if ((string)get_post_meta($id, '_yoast_wpseo_meta-robots-noindex', true) === '1') return false;
        $rank = get_post_meta($id, 'rank_math_robots', true);
        if (is_array($rank) && in_array('noindex', $rank, true)) return false;
        if (is_string($rank) && str_contains(strtolower($rank), 'noindex')) return false;
        if ((string)get_post_meta($id, '_seopress_robots_index', true) === 'yes') return false;
        return true;
    }

    private static function menuRoutes(): array {
        $routes = [];
        foreach (wp_get_nav_menus() as $menu) {
            foreach (wp_get_nav_menu_items($menu->term_id) ?: [] as $item) {
                $url = Url::key(Url::resolve((string)$item->url, home_url('/')));
                if (!$url || !Url::sameSite($url, home_url('/')) || !Url::publicPage($url, home_url('/'))) continue;
                if (!isset($routes[$url])) $routes[$url] = [];
                $routes[$url][] = [
                    'menu' => (string)$menu->name,
                    'label' => (string)($item->title ?: $url),
                    'order' => (int)$item->menu_order,
                ];
            }
        }

        // Block themes store Navigation blocks as wp_navigation posts rather
        // than classic nav_menu terms. Include those links in the authority
        // graph as well, otherwise a perfectly real menu page can look like a
        // crawler-only route on modern WordPress sites.
        if (function_exists('parse_blocks') && post_type_exists('wp_navigation')) {
            $navPosts = get_posts([
                'post_type' => 'wp_navigation', 'post_status' => 'publish',
                'posts_per_page' => -1, 'orderby' => 'ID', 'order' => 'ASC',
            ]);
            $walk = function(array $blocks, string $menuName, int &$order) use (&$walk, &$routes): void {
                foreach ($blocks as $block) {
                    $name = (string)($block['blockName'] ?? '');
                    $attrs = (array)($block['attrs'] ?? []);
                    if (in_array($name, ['core/navigation-link','core/navigation-submenu'], true) && !empty($attrs['url'])) {
                        $url = Url::key(Url::resolve((string)$attrs['url'], home_url('/')));
                        if ($url && Url::sameSite($url, home_url('/')) && Url::publicPage($url, home_url('/'))) {
                            if (!isset($routes[$url])) $routes[$url] = [];
                            $routes[$url][] = [
                                'menu' => $menuName,
                                'label' => (string)($attrs['label'] ?? $url),
                                'order' => ++$order,
                            ];
                        }
                    }
                    if (!empty($block['innerBlocks']) && is_array($block['innerBlocks'])) $walk($block['innerBlocks'], $menuName, $order);
                }
            };
            foreach ($navPosts as $navPost) {
                $order = 0;
                $walk(parse_blocks((string)$navPost->post_content), (string)($navPost->post_title ?: 'Navigation'), $order);
            }
        }
        return $routes;
    }

    private static function add(array &$items, string $url, string $type, string $label = '', int $postId = 0, array $extra = []): void {
        $url = Url::key(Url::resolve($url, home_url('/')));
        if (!$url || !Url::sameSite($url, home_url('/')) || !Url::publicPage($url, home_url('/'))) return;
        $defaults = [
            'url' => $url,
            'type' => $type,
            'label' => $label ?: $url,
            'post_id' => $postId,
            'included' => true,
            'authority_score' => 80,
            'authority_reasons' => [],
            'in_menu' => false,
            'indexable' => true,
        ];
        $candidate = array_merge($defaults, $extra);
        if (isset($items[$url])) {
            $current = $items[$url];
            // Prefer concrete content records and the strongest authority.
            if ($postId && empty($current['post_id'])) {
                $front = $current['type'] === 'system:home';
                unset($current['list']);
                $current = array_merge($current, ['post_id' => $postId, 'type' => $front ? 'system:home' : $type, 'label' => $label], $extra);
                if ($front) $current['included'] = true;
            } else {
                $current['included'] = !empty($current['included']) || !empty($candidate['included']);
                $current['in_menu'] = !empty($current['in_menu']) || !empty($candidate['in_menu']);
                $current['indexable'] = !empty($current['indexable']) && !empty($candidate['indexable']);
                $current['authority_score'] = max((int)($current['authority_score'] ?? 0), (int)$candidate['authority_score']);
                $current['authority_reasons'] = array_values(array_unique(array_merge((array)($current['authority_reasons'] ?? []), (array)$candidate['authority_reasons'])));
                if (!empty($candidate['menu_refs'])) $current['menu_refs'] = array_values(array_merge((array)($current['menu_refs'] ?? []), (array)$candidate['menu_refs']));
            }
            $items[$url] = $current;
            return;
        }
        if (count($items) >= self::INVENTORY_CAP) return;
        $items[$url] = $candidate;
    }

    private static function publishedIds(string $postType): array {
        $ids = [];
        $page = 1;
        do {
            $q = new \WP_Query([
                'post_type' => $postType,
                'post_status' => 'publish',
                'has_password' => false,
                'posts_per_page' => 250,
                'paged' => $page,
                'orderby' => 'ID',
                'order' => 'ASC',
                'fields' => 'ids',
                'no_found_rows' => false,
                'ignore_sticky_posts' => true,
                'update_post_meta_cache' => false,
                'update_post_term_cache' => false,
            ]);
            if ($q->posts) _prime_post_caches(array_map('intval', $q->posts), false, true);
            foreach ((array)$q->posts as $id) $ids[] = (int)$id;
            $more = $page < (int)$q->max_num_pages && count($ids) < self::INVENTORY_CAP;
            $page++;
        } while ($more);
        return array_slice($ids, 0, self::INVENTORY_CAP);
    }

    /** @return array<string,array<string,mixed>> */
    private static function build(array $settings = []): array {
        $scope = ($settings['scope'] ?? 'all') === 'selected' ? 'selected' : 'all';
        $includeOptional = !empty($settings['include_optional_routes']);
        $items = [];
        $menuRoutes = self::menuRoutes();

        if ($scope === 'selected') {
            foreach ((array)($settings['post_ids'] ?? []) as $id) {
                $id = absint($id);
                if (!$id || !self::publicPost($id)) continue;
                $p = get_post($id);
                $url = (string)get_permalink($id);
                $key = Url::key($url);
                $inMenu = isset($menuRoutes[$key]);
                self::add($items, $url, 'content:' . $p->post_type, $p->post_title ?: '(Untitled)', $id, [
                    'post_type' => $p->post_type,
                    'slug' => $p->post_name,
                    'parent_id' => (int)$p->post_parent,
                    'included' => true,
                    'in_menu' => $inMenu,
                    'menu_refs' => $menuRoutes[$key] ?? [],
                    'indexable' => self::postIndexable($id),
                    'authority_score' => 100,
                    'authority_reasons' => ['explicit_selection'],
                ]);
            }
            return $items;
        }

        $home = Url::key(home_url('/'));
        self::add($items, home_url('/'), 'system:home', get_bloginfo('name') ?: 'Home', 0, [
            'included' => true,
            'in_menu' => isset($menuRoutes[$home]),
            'menu_refs' => $menuRoutes[$home] ?? [],
            'authority_score' => 100,
            'authority_reasons' => ['front_route'],
        ]);

        $authors = [];
        $types = get_post_types(['public' => true], 'objects');
        unset($types['attachment']);
        foreach ($types as $type => $object) {
            if (!$object || !is_post_type_viewable($object)) continue;
            foreach (self::publishedIds($type) as $id) {
                if (!self::publicPost($id)) continue;
                $p = get_post($id);
                $url = (string)get_permalink($id);
                $key = Url::key($url);
                $inMenu = isset($menuRoutes[$key]);
                $indexable = self::postIndexable($id);
                if ($type === 'post' && $indexable && $p->post_author) $authors[(int)$p->post_author] = true;
                $coreType = in_array($type, ['page','post'], true);
                $included = $indexable && ($coreType || $inMenu || empty($object->exclude_from_search));
                self::add($items, $url, 'content:' . $type, $p->post_title ?: '(Untitled)', $id, [
                    'post_type' => $type,
                    'slug' => $p->post_name,
                    'parent_id' => (int)$p->post_parent,
                    'included' => $included,
                    'in_menu' => $inMenu,
                    'menu_refs' => $menuRoutes[$key] ?? [],
                    'indexable' => $indexable,
                    'authority_score' => $inMenu ? 100 : ($coreType ? 92 : 82),
                    'authority_reasons' => array_values(array_filter([$inMenu ? 'navigation' : '', $coreType ? 'core_content' : 'public_content', $indexable ? 'indexable' : 'noindex'])),
                ]);
            }
            if (!empty($object->has_archive)) {
                $archive = get_post_type_archive_link($type);
                if ($archive) {
                    $key = Url::key($archive);
                    $inMenu = isset($menuRoutes[$key]);
                    self::add($items, $archive, 'archive:' . $type, ($object->labels->name ?? $type) . ' archive', 0, [
                        'included' => $includeOptional || $inMenu,
                        'list' => $inMenu ? '' : 'linked',
                        'in_menu' => $inMenu,
                        'menu_refs' => $menuRoutes[$key] ?? [],
                        'authority_score' => $inMenu ? 96 : 45,
                        'authority_reasons' => [$inMenu ? 'navigation' : 'unlinked_archive'],
                    ]);
                }
            }
        }

        $blog = (int)get_option('page_for_posts');
        if ($blog && self::publicPost($blog)) {
            $url = (string)get_permalink($blog);
            $key = Url::key($url);
            self::add($items, $url, 'system:posts', get_the_title($blog) ?: 'Posts page', $blog, [
                'included' => true,
                'in_menu' => isset($menuRoutes[$key]),
                'menu_refs' => $menuRoutes[$key] ?? [],
                'authority_score' => 100,
                'authority_reasons' => ['posts_page'],
            ]);
        }

        // Only authors of indexable published posts can contribute an optional archive.
        foreach (array_keys($authors) as $author) {
            $url = get_author_posts_url($author);
            if ($url) self::add($items, $url, 'archive:author', 'Author archive', 0, [
                'included'=>$includeOptional, 'list'=>'extra', 'authority_score'=>45, 'authority_reasons'=>['optional_author_archive'],
            ]);
        }

        // Taxonomy archives can explode into hundreds of thin/unused routes.
        // Keep only navigation-backed terms by default; Advanced can opt in.
        $taxes = get_taxonomies(['public' => true], 'objects');
        foreach ($taxes as $tax => $object) {
            if (!$object || (empty($object->publicly_queryable) && empty($object->public))) continue;
            $terms = get_terms([
                'taxonomy' => $tax,
                'hide_empty' => true,
                'number' => self::INVENTORY_CAP,
                'fields' => 'all',
            ]);
            if (is_wp_error($terms)) continue;
            foreach ($terms as $term) {
                $url = get_term_link($term);
                if (is_wp_error($url)) continue;
                $key = Url::key((string)$url);
                $inMenu = isset($menuRoutes[$key]);
                self::add($items, (string)$url, 'taxonomy:' . $tax, $term->name ?: $term->slug, 0, [
                    'included' => $includeOptional || $inMenu,
                    // Categories lead visitors through a website; tags and the like repeat the same posts.
                    'list' => $inMenu ? '' : (!empty($object->hierarchical) ? 'linked' : 'extra'),
                    'in_menu' => $inMenu,
                    'menu_refs' => $menuRoutes[$key] ?? [],
                    'authority_score' => $inMenu ? 95 : 40,
                    'authority_reasons' => [$inMenu ? 'navigation' : 'unlinked_taxonomy'],
                ]);
                if (count($items) >= self::INVENTORY_CAP) break 2;
            }
        }

        // Menu custom links are authoritative even when no post object owns
        // them; they are part of the site's real navigation by definition.
        foreach ($menuRoutes as $url => $refs) {
            $pid = (int)url_to_postid($url);
            if ($pid && !self::publicPost($pid)) continue;
            $label = (string)($refs[0]['label'] ?? 'Menu route');
            self::add($items, $url, 'menu', $label, $pid, [
                'included' => true,
                'in_menu' => true,
                'menu_refs' => $refs,
                'authority_score' => 100,
                'authority_reasons' => ['navigation'],
            ]);
            if (count($items) >= self::INVENTORY_CAP) break;
        }

        uasort($items, static function(array $a, array $b): int {
            $ia = !empty($a['included']) ? 0 : 1;
            $ib = !empty($b['included']) ? 0 : 1;
            if ($ia !== $ib) return $ia <=> $ib;
            $ta = str_starts_with($a['type'], 'system:') ? 0 : (str_starts_with($a['type'], 'content:') ? 1 : (str_starts_with($a['type'], 'menu') ? 2 : 3));
            $tb = str_starts_with($b['type'], 'system:') ? 0 : (str_starts_with($b['type'], 'content:') ? 1 : (str_starts_with($b['type'], 'menu') ? 2 : 3));
            if ($ta !== $tb) return $ta <=> $tb;
            $score = (int)($b['authority_score'] ?? 0) <=> (int)($a['authority_score'] ?? 0);
            return $score !== 0 ? $score : strcasecmp($a['url'], $b['url']);
        });
        return $items;
    }

    /** @return array<int,array<string,mixed>> */
    public static function inventory(array $settings = []): array {
        return array_values(array_filter(self::build($settings), static fn(array $item): bool => !empty($item['included'])));
    }

    public static function seeds(array $settings): array {
        return array_values(array_unique(array_column(self::inventory($settings), 'url')));
    }

    public static function summary(array $settings = []): array {
        $all = self::build($settings);
        $items = array_values(array_filter($all, static fn(array $item): bool => !empty($item['included'])));
        $excluded = array_values(array_filter($all, static fn(array $item): bool => empty($item['included'])));
        $types = [];
        foreach ($items as $item) {
            $group = explode(':', (string)$item['type'], 2)[0];
            $types[$group] = ($types[$group] ?? 0) + 1;
        }
        foreach ($items as &$item) $item['group'] = self::group($item);
        unset($item);
        return [
            'total' => count($items),
            'published_total' => count(array_filter($items, static fn(array $item): bool => empty($item['list']))),
            'hidden' => self::hidden(),
            'excluded_total' => count($excluded),
            'cap' => self::INVENTORY_CAP, 'at_limit' => count($all) >= self::INVENTORY_CAP,
            'groups' => $types,
            'routes' => $items,
            'excluded' => array_slice($excluded, 0, 250),
        ];
    }

    /**
     * v15.24.0: what an export starts with, what joins when a page links to it, and what stays out.
     * @return array{start:array,linked:array<string,array>,out:array<string,int>}
     */
    public static function plan(array $settings): array {
        $plan = ['start'=>[], 'linked'=>[], 'out'=>[]];
        foreach (self::build($settings) as $url => $item) {
            if (!empty($item['included'])) $plan['start'][] = $item;
            elseif (($item['list'] ?? '') === 'extra') $plan['out'][$url] = 1;
            elseif (($item['list'] ?? '') === 'linked' || self::noindexPage($item)) $plan['linked'][$url] = array_filter(array_intersect_key($item, array_flip(['type','label','post_id','post_type','slug','parent_id'])));
        }
        return $plan;
    }

    /** A published page that only search engines are asked to skip, such as a privacy page. Visitors can open it. */
    private static function noindexPage(array $item): bool {
        return empty($item['indexable']) && in_array($item['post_type'] ?? '', ['page','post','product'], true);
    }

    /** Written, but not open to visitors. Never part of an export. */
    private static function hidden(): array {
        global $wpdb;
        $n = ['draft'=>0, 'private'=>0, 'password'=>0]; $types = [];
        foreach (get_post_types(['public' => true], 'objects') as $type => $object) {
            if ($type === 'attachment' || !is_post_type_viewable($object) || (!empty($object->exclude_from_search) && !in_array($type, ['page','post'], true))) continue;
            $types[] = $type; $count = wp_count_posts($type);
            $n['draft'] += (int)($count->draft ?? 0) + (int)($count->pending ?? 0) + (int)($count->future ?? 0);
            $n['private'] += (int)($count->private ?? 0);
        }
        if ($types) $n['password'] = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status='publish' AND post_password<>'' AND post_type IN (" . implode(',', array_fill(0, count($types), '%s')) . ')', $types)); // phpcs:ignore WordPress.DB.PreparedSQL
        return $n;
    }

    /** The name of the kind of page, as the owner knows it from the WordPress menu. */
    private static function group(array $item): string {
        [$kind, $name] = explode(':', $item['type'], 2) + ['', ''];
        if (!empty($item['post_id'])) { $kind = 'content'; $name = get_post_type((int)$item['post_id']); }
        if ($kind === 'system' || $kind === 'menu') return 'Pages';
        if ($kind === 'archive') return $name === 'author' ? 'Authors' : 'Overviews';
        $object = $kind === 'taxonomy' ? get_taxonomy($name) : get_post_type_object((string)$name);
        return $object ? (string)$object->labels->name : 'Pages';
    }

    public static function choices(): array {
        $choices = [];
        foreach (self::inventory(['scope' => 'all']) as $item) {
            if (empty($item['post_id'])) continue;
            $choices[] = [
                'id' => (int)$item['post_id'],
                'title' => (string)$item['label'],
                'type' => (string)($item['post_type'] ?? str_replace('content:', '', (string)$item['type'])),
                'url' => (string)$item['url'],
            ];
        }
        return $choices;
    }
}
