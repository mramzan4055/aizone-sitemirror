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
        static $closed = null;
        if ($kind !== 'page' || Url::origin($url) !== Url::origin($job['home']) || !($closed ??= self::closed())) return '';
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
        // This answer is for the export alone. No cache may keep it for visitors.
        foreach (['DONOTCACHEPAGE','DONOTCACHEOBJECT','DONOTCACHEDB'] as $c) if (!defined($c)) define($c, true);
        add_action('send_headers', static function() { nocache_headers(); header('X-LiteSpeed-Cache-Control: no-cache'); });
        do_action('litespeed_control_set_nocache', 'export');
        add_filter('woocommerce_coming_soon_exclude', '__return_true', 99);
        add_filter('ai_site_importer_open_for_export', '__return_true');
    }
}
