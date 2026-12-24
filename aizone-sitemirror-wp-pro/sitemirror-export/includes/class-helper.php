<?php
namespace SiteMirrorWP;
defined('ABSPATH') || exit;

/**
 * v15.25.0: a second pair of hands. While the export reads pages, this request already makes pictures lighter; while it
 * writes pages, this one already packs the files that are finished. If it never starts, or is stopped in the middle, the
 * export does the same work itself: nothing depends on it.
 */
final class Helper {
    public static function boot(): void {
        add_action('wp_ajax_smwp_export_help', [self::class, 'handle']);
        add_action('wp_ajax_nopriv_smwp_export_help', [self::class, 'handle']);
    }

    public static function due(string $id, string $what): bool {
        clearstatcache();
        return !(($last = @filemtime(Store::file($id, 'help.' . $what))) && time() - $last < 12);
    }

    /** Called by the export with every turn; asks at most every few seconds and never for a second one. */
    public static function call(array $job, string $what): void {
        if (PHP_SAPI === 'cli-server' || Exporter::deaf($job) || !apply_filters('smwp_export_background', true) || !apply_filters('smwp_export_helper', true, $what)) return;
        $id = $job['id']; $mark = Store::file($id, 'help.' . $what);
        if (!self::due($id, $what) || self::busy($id, $what)) return;
        @touch($mark);
        $url = admin_url('admin-ajax.php');
        wp_remote_post($url, ['timeout'=>1, 'blocking'=>false, 'redirection'=>0, 'cookies'=>[], 'sslverify'=>Net::verify($url), 'user-agent'=>Net::agent($url),
            'body'=>['action'=>'smwp_export_help', 'job'=>$id, 'key'=>Runner::key($id), 'what'=>$what]]);
    }

    /** Is it at work right now? */
    public static function busy(string $id, string $what): bool {
        $file = Store::file($id, 'help.' . $what . '.lock');
        if (!is_file($file) || !($h = @fopen($file, 'c'))) return false;
        $free = flock($h, LOCK_EX | LOCK_NB);
        if ($free) flock($h, LOCK_UN);
        fclose($h);
        return !$free;
    }

    /** Seconds it has spent on pictures for this export. */
    public static function spent(string $id): float { return (float)@file_get_contents(Store::file($id, 'help.time')); }

    public static function handle(): void {
        $id = is_string($_POST['job'] ?? null) ? $_POST['job'] : ''; $what = ($_POST['what'] ?? '') === 'pack' ? 'pack' : 'pictures';
        if (!Runner::allowed($id, is_string($_POST['key'] ?? null) ? $_POST['key'] : '')) wp_die('0', '', ['response'=>403]);
        Runner::release();
        $lock = @fopen(Store::file($id, 'help.' . $what . '.lock'), 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) exit;
        wp_raise_memory_limit('admin');
        $end = microtime(true) + Runner::shift();
        $gone = static function() use ($id): bool {
            static $seen = 0.0, $is = false;
            if (microtime(true) - $seen > .3) { $seen = microtime(true); clearstatcache(); $is = !is_file(Store::file($id, 'state.json')) || is_file(Store::file($id, 'cancel')); }
            return $is;
        };
        try { if ($what === 'pack') Pack::help($id, $end, $gone); else self::pictures($id, $end, $gone); }
        catch (\Throwable $e) { /* The export does it itself. */ }
        flock($lock, LOCK_UN); fclose($lock);
        exit;
    }

    private static function pictures(string $id, float $end, callable $gone): void {
        $spent = self::spent($id);
        while (microtime(true) < $end && !$gone()) {
            $job = Store::get($id);
            if ($job['status'] !== 'running' || !in_array($job['stage'], ['pages','scan_frozen','assets','pictures'], true)) return;
            $list = Speed::heavy($job); $did = 0; $since = microtime(true);
            foreach ($list as $url => $bytes) {
                // New ones came in the meantime, perhaps heavier ones.
                if (microtime(true) >= $end || $gone() || ($did && microtime(true) - $since > 6)) break;
                if ($spent >= Speed::limit()) return;
                $a = $job['assets'][$url]; $began = microtime(true);
                if (!Speed::shelve($a['source_sha256'], $a['type'], Store::file($id, 'raw/assets/' . hash('sha256', $url)))) continue;
                $did++; $spent += microtime(true) - $began;
                if (is_dir(Store::dir($id))) @file_put_contents(Store::file($id, 'help.time'), (string)round($spent, 2), LOCK_EX);
            }
            // On a small host every request that only waits stands in the way of a page. It is called again when there is work.
            if (!$did) return;
            unset($job, $list);
        }
    }
}
