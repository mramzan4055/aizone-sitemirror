<?php
namespace SiteMirrorWP;
defined('ABSPATH') || exit;

final class Plugin {
    public static function boot(): void {
        add_action('admin_menu', [self::class, 'menu'], 20);
        add_action('admin_enqueue_scripts', [self::class, 'assets']);
        add_action('rest_api_init', [self::class, 'routes']);
        add_action('admin_post_smwp_download', [self::class, 'download']);
        Runner::boot();
        Helper::boot();
        Handoff::boot();
        Pass::boot();
        add_action('smwp_export_cleanup', [self::class, 'cleanup']);
    }

    public static function menu(): void {
        add_submenu_page(
            'ai-site-importer',
            __('Export / Mirror Site', 'ai-site-importer'),
            __('Export Site', 'ai-site-importer'),
            'manage_options',
            'aizone-sitemirror-export',
            [self::class, 'screen']
        );
    }

    public static function activate(): void {
        if (PHP_VERSION_ID < 70400 || !class_exists('DOMDocument') || !class_exists('ZipArchive')) {
            wp_die('This plugin needs PHP 7.4 or newer and the DOM/XML and ZIP extensions.');
        }
        try { Store::root(); } catch (\Throwable $e) { wp_die(esc_html($e->getMessage())); }
        if (!wp_next_scheduled('smwp_export_cleanup')) wp_schedule_event(time() + DAY_IN_SECONDS, 'daily', 'smwp_export_cleanup');
    }

    public static function deactivate(): void {
        wp_unschedule_hook('smwp_export_tick');
        wp_clear_scheduled_hook('smwp_export_cleanup');
    }

    public static function schedule(string $id): void {
        if (!wp_next_scheduled('smwp_export_tick', [$id])) wp_schedule_single_event(time() + 60, 'smwp_export_tick', [$id]);
    }

    public static function clearActive(string $id): void {
        if (get_option('smwp_active_job') === $id) delete_option('smwp_active_job');
        wp_clear_scheduled_hook('smwp_export_tick', [$id]);
    }

    public static function cleanup(): void {
        try { Speed::tidy(); Handoff::tidy(); } catch (\Throwable $e) { /* No folder, nothing to tidy. */ }
        foreach (Store::states() as $p) {
            try {
                $job = Store::get(basename(dirname($p)));
                if ($job['updated_at'] < time() - Store::DAYS * DAY_IN_SECONDS) {
                    Store::discard($job['id'], true);
                }
            } catch (\Throwable $e) { /* Temporary workspaces can expire. */ }
        }
    }

    public static function permission(): bool { return current_user_can('manage_options'); }

    private static function settings(array $raw): array {
        $scope = ($raw['scope'] ?? 'all') === 'selected' ? 'selected' : 'all';
        $budget = max(20, min(3900, (int)($raw['max_mb'] ?? 3000)));
        $ids = array_slice(array_unique(array_filter(array_map('absint', (array)($raw['post_ids'] ?? [])))), 0, 5000);
        if ($scope === 'selected' && !$ids) throw new \RuntimeException('Choose at least one public page or post.');
        $hosts = preg_split('/[\s,]+/', strtolower((string)($raw['asset_hosts'] ?? '')), -1, PREG_SPLIT_NO_EMPTY);
        if (count($hosts) > 50) throw new \RuntimeException('Allow at most 50 external asset hosts.');
        foreach ($hosts as $host) if (!preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $host)) throw new \RuntimeException('Use exact external hostnames, such as fonts.googleapis.com.');
        $legacy = preg_split('/[\s,]+/', trim((string)($raw['legacy_sites'] ?? '')), -1, PREG_SPLIT_NO_EMPTY);
        if (count($legacy) > 20) throw new \RuntimeException('Approve at most 20 legacy site bases.');
        foreach ($legacy as &$site) {
            if (!Url::origin($site)) throw new \RuntimeException('Use full HTTP(S) legacy site URLs.');
            $site = Url::resolve($site, home_url('/'));
            if (!$site || wp_parse_url($site, PHP_URL_QUERY) !== null || wp_parse_url($site, PHP_URL_FRAGMENT) !== null) throw new \RuntimeException('Legacy site bases must have no query or fragment.');
            $site = rtrim($site, '/') . '/';
        }
        unset($site);
        $destination = trim((string)($raw['destination'] ?? ''));
        if ($destination !== '') {
            if (!Url::origin($destination)) throw new \RuntimeException('Enter an absolute HTTP(S) destination.');
            $destination = Url::resolve($destination, home_url('/'));
            if (!Url::origin($destination) || wp_parse_url($destination, PHP_URL_QUERY) !== null || wp_parse_url($destination, PHP_URL_FRAGMENT) !== null) throw new \RuntimeException('Enter an HTTP(S) destination without a query or fragment.');
            $destination = rtrim($destination, '/');
        }
        $capture = in_array($raw['capture'] ?? 'auto', ['auto','server','browser'], true) ? ($raw['capture'] ?? 'auto') : 'auto';
        $canAssist = current_user_can('unfiltered_html') && Url::origin(home_url('/')) === Url::origin(admin_url('/'));
        if ($capture === 'browser' && !$canAssist) throw new \RuntimeException('Browser capture needs a trusted administrator and the same origin for WordPress admin and the public site.');
        return [
            'capture' => $canAssist ? $capture : 'server',
            'format' => ($raw['format'] ?? '') === 'static' ? 'static' : 'migration',
            'scope' => $scope,
            'post_ids' => $ids,
            'max_pages' => 5000,
            'max_bytes' => $budget * 1024 * 1024,
            'asset_hosts' => array_values(array_unique($hosts)),
            'legacy_sites' => array_values(array_unique($legacy)),
            'destination' => $destination,
            'outside' => filter_var($raw['outside'] ?? true, FILTER_VALIDATE_BOOLEAN),
            'local_search' => filter_var($raw['local_search'] ?? true, FILTER_VALIDATE_BOOLEAN),
            // 'published' = what visitors read; 'all' = also every tag, author and category list. The older switch says the same.
            'include_optional_routes' => in_array($raw['which'] ?? '', ['published','all'], true) ? $raw['which'] === 'all' : filter_var($raw['include_optional_routes'] ?? false, FILTER_VALIDATE_BOOLEAN),
        ];
    }

    public static function create(array $raw, string $parentId = '', array $repairPages = []): array {
        if (!class_exists('DOMDocument') || !class_exists('ZipArchive')) throw new \RuntimeException('Enable PHP DOM/XML and ZIP extensions first.');
        if ($parentId !== '') {
            $parent = Store::get($parentId);
            $s = $parent['settings'];
            $raw = array_merge([
                'scope' => $s['scope'], 'post_ids' => $s['post_ids'], 'max_mb' => (int)ceil($s['max_bytes'] / 1048576),
                'asset_hosts' => implode(', ', $s['asset_hosts']), 'legacy_sites' => implode(', ', $s['legacy_sites'] ?? []),
                'capture' => $s['capture'] ?? 'auto', 'format' => $s['format'] ?? 'migration',
                'destination' => $s['destination'], 'outside' => $s['outside'] ?? true, 'local_search' => $s['local_search'] ?? false, 'include_optional_routes' => $s['include_optional_routes'] ?? false,
            ], array_intersect_key($raw, array_flip(['asset_hosts','legacy_sites','destination','outside','local_search','include_optional_routes','max_mb','capture','format'])));
        }
        $settings = self::settings($raw);
        $plan = Discovery::plan($settings); $inventory = $plan['start'];
        if (!$inventory) throw new \RuntimeException('No public WordPress routes were discovered.');
        // v8.2 freezes capture to the authoritative WordPress inventory.
        // Arbitrary links found in rendered HTML cannot silently create extra pages.
        $settings['max_pages'] = min(5000, count($inventory));

        $control = fopen(Store::root() . '/control.lock', 'c');
        if (!$control || !flock($control, LOCK_EX | LOCK_NB)) { if ($control) fclose($control); throw new \RuntimeException('Another export request is starting. Try again.'); }
        try {
            if ($active = get_option('smwp_active_job')) {
                try { $old = Store::get($active); } catch (\Throwable $e) { $old = null; }
                if ($old && Store::compatible($old) && time() - ($old['started_at'] ?? $old['created_at']) < Store::LIFE && in_array($old['status'], ['queued','running'], true)) throw new \RuntimeException('An export is already running. Resume or cancel it before starting another.');
                delete_option('smwp_active_job');
            }
            $id = bin2hex(random_bytes(16));
            $uploads = wp_get_upload_dir();
            $siteOrigins = array_values(array_unique(array_filter(array_map([Url::class, 'origin'], [home_url('/'), site_url('/'), content_url('/'), $uploads['baseurl'] ?? '']))));
            $job = [
                'version' => SMWP_VERSION, 'site_key' => Store::siteKey(), 'owner' => get_current_user_id(), 'id' => $id,
                'local_enabled' => $settings['capture']==='auto' && current_user_can('manage_options') && current_user_can('unfiltered_html'),
                'interactive_images' => !empty($raw['interactive_images']) && current_user_can('unfiltered_html'),
                'home' => Url::key(Url::resolve(home_url('/'), home_url('/'))),
                'closed' => Pass::closed(),
                'status' => 'queued', 'stage' => 'pages', 'created_at' => time(), 'updated_at' => time(),
                'settings' => $settings, 'pages' => [], 'assets' => [], 'aliases' => [], 'blocked_assets' => [], 'source_issues' => [], 'site_origins' => $siteOrigins,
                'source_theme' => ['name' => wp_get_theme()->get('Name'), 'stylesheet' => get_stylesheet(), 'template' => get_template()],
                'bytes' => 0, 'warnings' => [], 'cursor' => 0,
                'discovery' => ['found' => count($inventory)], 'skipped' => [], 'lookup' => [],
                'site_public' => (bool)get_option('blog_public', 1),
                'freeze_routes' => true,
            ];
            if ($parentId !== '') Revision::prepare($job, $parentId, $repairPages);
            else foreach ($inventory as $route) Exporter::addPage($job, (string)$route['url'], $route);
            if (!$job['pages']) throw new \RuntimeException('No public pages matched your selection.');
            unset($job['paths']);
            if ($settings['scope'] === 'all') { $job['left'] = $plan['out']; if ($parentId === '') $job['linked'] = $plan['linked']; }
            $job['discovery']['initial_total'] = count($job['pages']);
            $job['discovery']['hash'] = hash('sha256', implode("\n", array_keys($job['pages'])));
            if (count($inventory) >= 5000) { $job['limits']['route_limit'] = true; Exporter::warning($job, 'The inventory reached its safety limit. Check coverage before publishing.'); }
            Store::save($job);
            if (!add_option('smwp_active_job', $id, '', false)) throw new \RuntimeException('Another export started. Try again.');
            update_option('smwp_export_preferences', [
                'capture' => $settings['capture'], 'format' => $settings['format'],
                'max_mb' => $settings['max_bytes'] / 1048576, 'asset_hosts' => implode(', ', $settings['asset_hosts']),
                'legacy_sites' => implode(', ', $settings['legacy_sites']), 'destination' => $settings['destination'],
                'outside' => $settings['outside'], 'local_search' => $settings['local_search'], 'include_optional_routes' => $settings['include_optional_routes'],
                'which' => $settings['include_optional_routes'] ? 'all' : 'published',
            ], false);
            self::schedule($id);
            Runner::watch($id);
            $go = true;
            return Store::summary($job);
        } catch (\Throwable $e) {
            if (isset($id) && is_dir(Store::dir($id))) { self::clearActive($id); Store::remove($id); }
            throw $e;
        } finally { flock($control, LOCK_UN); fclose($control); if (!empty($go)) Runner::spawn($id, true); }
    }

    private static function safe(callable $fn) {
        try { return rest_ensure_response($fn()); }
        catch (\Throwable $e) { return new \WP_Error('smwp_export_error', $e->getMessage(), ['status' => str_contains($e->getMessage(), 'already running') ? 409 : 400]); }
    }

    public static function routes(): void {
        $namespace = 'aizone-sitemirror/v1';
        $permissions = ['permission_callback' => [self::class, 'permission']];
        register_rest_route($namespace, '/discovery', array_merge($permissions, [
            'methods' => 'GET', 'callback' => fn($r) => self::safe(fn() => Discovery::summary(['scope' => 'all', 'include_optional_routes' => !empty($r['optional'])])),
        ]));
        register_rest_route($namespace, '/jobs', [
            array_merge($permissions, ['methods' => 'GET', 'callback' => fn() => self::safe(fn() => ['jobs' => Store::listing()])]),
            array_merge($permissions, ['methods' => 'POST', 'callback' => fn($r) => self::safe(fn() => self::create($r->get_json_params() ?: []))]),
        ]);
        register_rest_route($namespace, '/jobs/(?P<id>[a-f0-9]{32})', array_merge($permissions, [
            'methods' => 'GET', 'callback' => fn($r) => self::safe(function() use ($r) {
                if (!empty($r['watch'])) Runner::watch($r['id']);
                return Store::glance($r['id']);
            }),
        ]));
        register_rest_route($namespace, '/jobs/(?P<id>[a-f0-9]{32})/tick', array_merge($permissions, [
            'methods' => 'POST', 'callback' => fn($r) => self::safe(function() use ($r) {
                Runner::watch($r['id']);
                $now = Exporter::tick($r['id']);
                // The open tab helps out; the server is asked again and again to take over.
                if (in_array($now['status'], ['queued','running'], true) && empty($now['needs_tab']) && !Runner::alive($r['id'])) Runner::spawn($r['id']);
                return $now;
            }),
        ]));
        register_rest_route($namespace, '/jobs/(?P<id>[a-f0-9]{32})/browser', [
            'permission_callback' => static fn() => self::permission() && current_user_can('unfiltered_html'),
            'methods' => 'POST', 'callback' => fn($r) => self::safe(function() use ($r) {
                if (strlen($r->get_body()) > 1080000) throw new \RuntimeException('Capture block too large.');
                $packet = $r->get_json_params();
                if (!is_array($packet)) throw new \RuntimeException('A capture block is required.');
                Runner::watch($r['id']);
                return Exporter::tick($r['id'], $packet);
            }),
        ]);
        foreach (['cancel','pause','resume','retry'] as $op) {
            register_rest_route($namespace, '/jobs/(?P<id>[a-f0-9]{32})/'.$op, array_merge($permissions, [
                'methods'=>'POST', 'callback'=>fn($r)=>self::safe(fn()=> in_array($op,['pause','cancel'],true)
                    ? Recovery::requestStop($r['id'],$op==='pause') : Recovery::recover($r['id'],$op==='retry')),
            ]));
        }
        register_rest_route($namespace, '/jobs/(?P<id>[a-f0-9]{32})/delete', array_merge($permissions, [
            'methods' => 'POST', 'callback' => fn($r) => self::safe(function() use ($r) {
                if (!Store::discard($r['id'])) throw new \RuntimeException('The export is busy. Try again.');
                return ['deleted' => true];
            }),
        ]));
        register_rest_route($namespace, '/jobs/(?P<id>[a-f0-9]{32})/link', array_merge($permissions, [
            'methods' => 'POST', 'callback' => fn($r) => self::safe(fn() => Handoff::make($r['id'])),
        ]));
        register_rest_route($namespace, '/jobs/(?P<id>[a-f0-9]{32})/repair', array_merge($permissions, [
            'methods' => 'POST', 'callback' => fn($r) => self::safe(fn() => self::create((array)($r->get_json_params()['settings'] ?? []), $r['id'], (array)($r->get_json_params()['pages'] ?? []))),
        ]));
        register_rest_route($namespace, '/jobs/(?P<id>[a-f0-9]{32})/details', array_merge($permissions, [
            'methods' => 'GET', 'callback' => fn($r) => self::safe(function() use ($r) {
                $job = Store::get($r['id']);
                return [
                    'pages' => array_values(array_map(fn($p) => ['url' => $p['url'], 'path' => $p['path'], 'status' => $p['status'], 'error' => $p['error'] ?? ''], $job['pages'])),
                    'issues' => array_values($job['source_issues'] ?? []), 'blocked_assets' => array_values($job['blocked_assets'] ?? []),
                    'revision' => Revision::compare($job), 'discovery' => $job['discovery'] ?? [],
                ];
            }),
        ]));
        register_rest_route($namespace, '/diagnostics', array_merge($permissions, [
            'methods' => 'GET', 'callback' => fn() => self::safe(fn() => [
                'version' => SMWP_VERSION, 'php' => PHP_VERSION, 'dom' => class_exists('DOMDocument'), 'zip' => class_exists('ZipArchive'),
                'private_workspace' => (bool)Store::root(), 'browser' => current_user_can('unfiltered_html') && Url::origin(home_url('/')) === Url::origin(admin_url('/')), 'cron_disabled' => defined('DISABLE_WP_CRON') && DISABLE_WP_CRON,
                'theme' => wp_get_theme()->get('Name'), 'home_url' => home_url('/'), 'front_page_type' => get_option('show_on_front'),
            ]),
        ]));
    }

    public static function download(): void {
        if (!self::permission()) wp_die('You cannot download this export.', '', ['response' => 403]);
        $id = sanitize_text_field(wp_unslash($_GET['job'] ?? ''));
        check_admin_referer('smwp_download_' . $id);
        try {
            // The small file is enough: a large export was read from the start for every part of its download.
            $job = Store::glance($id);
            $kind = sanitize_key($_GET['kind'] ?? 'zip');
            if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
            if (function_exists('set_time_limit')) @set_time_limit(0);
            if ($kind === 'report' && empty($job['failure_report']) && !in_array($job['status'], ['ready','ready_with_warnings','ready_incomplete'], true)) throw new \RuntimeException('This report is not ready.');
            if ($kind !== 'report' && !in_array($job['status'], ['ready','ready_with_warnings','ready_incomplete'], true)) throw new \RuntimeException('The ZIP is not ready.');
            $file = Store::file($id, $kind === 'report' ? 'report.json' : 'frontend.zip');
            if (!is_file($file)) throw new \RuntimeException('This export file is unavailable.');
            $zip = $kind !== 'report';
            $size = (int)filesize($file);
            if ($size < 1 || ($zip && !empty($job['zip_bytes']) && $size !== (int)$job['zip_bytes'])) throw new \RuntimeException('The saved ZIP is incomplete. Create a new export.');
            $handle = @fopen($file, 'rb');
            if (!$handle) throw new \RuntimeException('Could not open this download.');
            $block = null;
            if ($zip && isset($_GET['part'])) {
                // Each authenticated request uses a fixed window so a host timeout only affects one part.
                $part = filter_var($_GET['part'], FILTER_VALIDATE_INT, ['options'=>['min_range'=>0, 'max_range'=>65535]]);
                $offset = $part * 4194304;
                if ($part === false || $offset >= $size || fseek($handle, $offset) !== 0) throw new \RuntimeException('Invalid ZIP part.');
                $length = min(4194304, $size - $offset);
                $block = stream_get_contents($handle, $length);
                if ($block === false || strlen($block) !== $length) throw new \RuntimeException('Incomplete ZIP part. Please retry.');
            }
            $name = substr(Handoff::name($job), 0, -4);
            @ini_set('display_errors', '0');
            @ini_set('zlib.output_compression', '0');
            while (ob_get_level()) {
                if (!@ob_end_clean()) throw new \RuntimeException('A server output filter prevented a clean download.');
            }
            if (headers_sent()) throw new \RuntimeException('Output started before the download. Check the server error log.');
            nocache_headers();
            header('Cache-Control: private, no-store, no-transform');
            header('X-Content-Type-Options: nosniff');
            header('Content-Type: ' . ($zip ? 'application/zip' : 'application/json'));
            header('Content-Disposition: attachment; filename="' . $name . ($zip ? '.zip' : '-report.json') . '"');
            header('Content-Length: ' . ($block === null ? $size : strlen($block)));
            if ($block !== null) {
                header('X-SiteMirror-Offset: ' . $offset);
                header('X-SiteMirror-Total: ' . $size);
                header('X-SiteMirror-SHA256: ' . hash('sha256', $block));
                echo $block;
            } else {
                while (!feof($handle) && !connection_aborted()) {
                    $bytes = fread($handle, 262144);
                    if ($bytes === false || $bytes === '') break;
                    echo $bytes;
                }
            }
            fclose($handle);
            // Keep unrelated shutdown output out of the binary response.
            ob_start(static fn($extra) => '');
            exit;
        } catch (\Throwable $e) { wp_die(esc_html($e->getMessage()), '', ['response' => 400]); }
    }

    public static function assets(string $hook): void {
        if ($hook !== 'toplevel_page_ai-site-importer' && !str_contains($hook, 'aizone-sitemirror-export')) return;
        wp_enqueue_style('aizone-smwp-admin', plugins_url('assets/admin.css', SMWP_FILE), [], SMWP_VERSION);
        wp_enqueue_script('aizone-smwp-admin', plugins_url('assets/admin.js', SMWP_FILE), [], SMWP_VERSION, true);
        wp_localize_script('aizone-smwp-admin', 'SMWP', ['api' => rest_url('aizone-sitemirror/v1/'), 'nonce' => wp_create_nonce('wp_rest')]);
    }

    public static function screen(bool $dashboard = false): void {
        if (!self::permission()) return;
        $pref = (array)get_option('smwp_export_preferences', []);
        // Shortcuts only preselect a format. A GET never starts or resumes an export.
        $requested = $_GET['smwp_format'] ?? '';
        $review = !$dashboard && in_array($requested, ['static','migration'], true);
        if ($review) $pref['format'] = $requested;
        $notice = get_transient('ai_site_importer_notice');
        if ($notice) delete_transient('ai_site_importer_notice');
        require AI_SITE_IMPORTER_PATH . 'includes/views/home.php';
    }
}
