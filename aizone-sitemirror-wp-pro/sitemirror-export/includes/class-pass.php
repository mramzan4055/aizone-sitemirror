<?php
namespace SiteMirrorWP;
defined('ABSPATH') || exit;

/**
 * v15.20.1: a shop in WooCommerce's “Coming soon” mode shows every visitor the same waiting page instead of its products.
 * The export is started by the owner and must hold the real pages, so its own requests carry a key that opens them.
 * The key works only while this one export runs, and only for the waiting page: nothing private is opened by it.
 */
final class Pass {
    /** The waiting page of WooCommerce, however it came here. */
    private const WAITING = '~<meta\s+name=[\'"]woo-coming-soon-page~i';

    /** @return string '' or who closes the site: 'store' | 'site' | 'sazavo'. */
    public static function closed(): string {
        if (class_exists('AI_Site_Importer_Templates')) { $s = \AI_Site_Importer_Templates::get_settings(); if (!empty($s['maintenance_enabled']) || !empty($s['coming_soon_enabled'])) return 'sazavo'; }
        if (!class_exists('WooCommerce') || get_option('woocommerce_coming_soon') !== 'yes') return '';
        return get_option('woocommerce_store_pages_only') === 'yes' ? 'store' : 'site';
    }

    private static function sign(string $id): string {
        $file = Store::file($id, 'run.key');
        $key = is_file($file) ? (string)file_get_contents($file) : '';
        return strlen($key) === 48 ? hash_hmac('sha256', 'read|' . $id, $key) : '';
    }

    /** What a request for one of our own pages carries. Never sent to another website. */
    public static function key(array $job, string $kind, string $url): string {
        if ($kind !== 'page' || Url::origin($url) !== Url::origin($job['home'])) return '';
        Runner::key($job['id']);
        $sign = self::sign($job['id']);
        return $sign === '' ? '' : $job['id'] . '.' . $sign;
    }

    /** A page cache may still hold the waiting page: then the page is asked for once more under a fresh address. */
    public static function address(array $job, string $kind, string $url): string {
        return $kind === 'page' && !empty($job['pages'][$url]['fresh']) ? add_query_arg('smwp_fresh', substr(hash('sha256', $job['id'] . $url), 0, 10), $url) : $url;
    }

    public static function waiting(string $body): bool { return (bool)preg_match(self::WAITING, substr($body, 0, 400000)); }

    public static function boot(): void {
        $sent = $_SERVER['HTTP_X_SMWP_EXPORT'] ?? '';
        if (!is_string($sent) || !preg_match('/^([a-f0-9]{32})\.([a-f0-9]{64})$/D', $sent, $m)) return;
        try {
            if (!is_dir(Store::dir($m[1])) || ($sign = self::sign($m[1])) === '' || !hash_equals($sign, $m[2])) return;
            if (!in_array(Store::glance($m[1])['status'], ['queued','running'], true)) return;
        } catch (\Throwable $e) { return; }
        self::quick($m[1]);
        if (!self::closed()) return;
        // This answer is for the export alone. No cache may keep it for visitors.
        foreach (['DONOTCACHEPAGE','DONOTCACHEOBJECT','DONOTCACHEDB'] as $c) if (!defined($c)) define($c, true);
        add_action('send_headers', static function() { nocache_headers(); header('X-LiteSpeed-Cache-Control: no-cache'); });
        do_action('litespeed_control_set_nocache', 'export');
        add_filter('woocommerce_coming_soon_exclude', '__return_true', 99);
        add_filter('ai_site_importer_open_for_export', '__return_true');
    }

    /**
     * v15.22.0: the page stays exactly what a visitor gets, but work that is the same for all pages is done once.
     * Some plugins ask a foreign server on every page (reviews, licences, feeds). The first answer serves all pages of
     * this export, and a server that does not answer is waited for only once.
     */
    private static function quick(string $id): void {
        // Background jobs of WordPress start with the visits of others, not with each of our pages.
        add_filter('pre_get_ready_cron_jobs', '__return_empty_array');
        $cpu = static function(): float { $u = function_exists('getrusage') ? getrusage() : null; return $u ? $u['ru_utime.tv_sec'] + $u['ru_stime.tv_sec'] + ($u['ru_utime.tv_usec'] + $u['ru_stime.tv_usec']) / 1e6 : 0.0; };
        $before = $cpu();
        $began = (float)($_SERVER['REQUEST_TIME_FLOAT'] ?? microtime(true)); $away = 0.0; $asked = 0.0;
        $dir = Store::file($id, 'asked');
        $name = static function($args, $url) use ($dir): string {
            if (!is_array($args) || strtoupper((string)($args['method'] ?? 'GET')) !== 'GET' || !empty($args['stream']) || empty($args['blocking']) || !empty($args['body'])) return '';
            return $dir . '/' . hash('sha256', $url . '|' . wp_json_encode([$args['headers'] ?? [], $args['cookies'] ?? []]));
        };
        add_filter('pre_http_request', static function($ready, $args, $url) use ($name, &$asked) {
            $asked = microtime(true);
            if ($ready !== false || ($file = $name($args, $url)) === '' || !is_file($file)) return $ready;
            $r = json_decode((string)file_get_contents($file), true);
            if (!is_array($r)) return $ready;
            // A failure counts only after it was seen three times, and it is looked at again each minute: a server that
            // was busy for a moment must not leave a gap in all pages.
            if (isset($r['error'])) return $r['times'] >= 3 && filemtime($file) > time() - 60 ? new \WP_Error($r['error'][0], $r['error'][1]) : $ready;
            $headers = $r['headers'];
            foreach (['\\WpOrg\\Requests\\Utility\\CaseInsensitiveDictionary', '\\Requests_Utility_CaseInsensitiveDictionary'] as $class) if (class_exists($class)) { $headers = new $class($headers); break; }
            return ['headers'=>$headers, 'body'=>(string)base64_decode($r['body']), 'response'=>$r['response'], 'cookies'=>[], 'filename'=>null];
        }, 5, 3);
        add_action('http_api_debug', static function($response, $context, $class, $args, $url) use ($name, $dir, &$asked, &$away) {
            if ($asked) $away += microtime(true) - $asked;
            if (($file = $name($args, $url)) === '') return;
            if (is_wp_error($response)) {
                $before = json_decode((string)@file_get_contents($file), true);
                $keep = ['error'=>[(string)$response->get_error_code(), $response->get_error_message()], 'times'=>1 + (int)($before['times'] ?? 0)];
            }
            else {
                $body = wp_remote_retrieve_body($response);
                if (strlen($body) > 1048576 || wp_remote_retrieve_response_code($response) !== 200) return;
                $headers = wp_remote_retrieve_headers($response);
                $keep = ['headers'=>is_object($headers) && method_exists($headers, 'getAll') ? $headers->getAll() : (array)$headers, 'body'=>base64_encode($body), 'response'=>$response['response']];
            }
            if (!is_dir($dir)) @mkdir($dir, 0700);
            $part = $file . '.' . bin2hex(random_bytes(4));
            if (@file_put_contents($part, (string)wp_json_encode($keep)) !== false) @rename($part, $file);
        }, 10, 5);
        // How long this server really needs for a page: the screen explains it to the owner.
        register_shutdown_function(static function() use ($id, $began, $before, $cpu, &$away) {
            $file = Store::file($id, 'pace.log');
            if (@filesize($file) < 60000) @file_put_contents($file, sprintf("%.2f %.2f %.2f %d\n", microtime(true) - $began, $cpu() - $before, $away, function_exists('get_num_queries') ? get_num_queries() : 0), FILE_APPEND | LOCK_EX);
        });
    }

    /** The pages are read: nothing of the answers is kept. */
    public static function forget(string $id): void {
        $dir = Store::file($id, 'asked');
        foreach ((array)glob($dir . '/*') as $file) @unlink($file);
        @rmdir($dir);
    }

    /** @return array{page:float,work:float,away:float,ask:int}|null seconds for one page, of these computing, waiting for others, and database questions. */
    public static function pace(string $id): ?array {
        $rows = array_filter(explode("\n", (string)@file_get_contents(Store::file($id, 'pace.log')))); $n = count($rows);
        if ($n < 5) return null;
        $sum = [0, 0, 0, 0];
        foreach ($rows as $row) foreach (explode(' ', $row) as $i => $v) if ($i < 4) $sum[$i] += (float)$v;
        return ['page'=>round($sum[0] / $n, 2), 'work'=>round($sum[1] / $n, 2), 'away'=>round($sum[2] / $n, 2), 'ask'=>(int)round($sum[3] / $n)];
    }
}
