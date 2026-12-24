<?php
namespace SiteMirrorWP;
defined('ABSPATH') || exit;

/**
 * v15.20.0: the export works on the server by itself. The site calls itself, works for a while, and hands over to
 * a fresh request, so no time limit of a host is met and the browser tab may be closed. WP-Cron looks after it and
 * starts it again when the server was restarted in the middle.
 */
final class Runner {
    /** A worker that gave no sign for this many seconds is gone. */
    private const SILENT = 25;

    public static function boot(): void {
        add_action('wp_ajax_smwp_export_run', [self::class, 'handle']);
        add_action('wp_ajax_nopriv_smwp_export_run', [self::class, 'handle']);
        add_action('smwp_export_tick', [self::class, 'cron']);
    }

    private static function key(string $id): string {
        $file = Store::file($id, 'run.key');
        $key = is_file($file) ? (string)file_get_contents($file) : '';
        if (!preg_match('/^[a-f0-9]{48}$/D', $key)) { $key = bin2hex(random_bytes(24)); Store::write($id, 'run.key', $key); }
        return $key;
    }

    /** Seconds since the worker was last seen; null = it was never there. */
    public static function beat(string $id): ?int {
        clearstatcache();
        $time = @filemtime(Store::file($id, 'beat'));
        return $time ? max(0, time() - $time) : null;
    }

    public static function alive(string $id): bool { $beat = self::beat($id); return $beat !== null && $beat < self::SILENT; }

    /** Somebody has the export screen open: files a server may not read can go through that browser. */
    public static function watched(string $id): bool {
        clearstatcache();
        $time = @filemtime(Store::file($id, 'tab'));
        return $time && time() - $time < 20;
    }

    public static function watch(string $id): void { @touch(Store::file($id, 'tab')); }

    public static function spawn(string $id, bool $force = false): void {
        if (!apply_filters('smwp_export_background', true)) return;
        clearstatcache();
        $mark = Store::file($id, 'spawned');
        if (!$force && ($last = @filemtime($mark)) && time() - $last < 20) return;
        @touch($mark);
        $url = admin_url('admin-ajax.php');
        wp_remote_post($url, ['timeout'=>1, 'blocking'=>false, 'redirection'=>0, 'cookies'=>[], 'sslverify'=>Net::verify($url), 'user-agent'=>Net::agent($url),
            'body'=>['action'=>'smwp_export_run', 'job'=>$id, 'key'=>self::key($id)]]);
    }

    public static function handle(): void {
        $id = is_string($_POST['job'] ?? null) ? $_POST['job'] : ''; $key = is_string($_POST['key'] ?? null) ? $_POST['key'] : '';
        try {
            $file = preg_match('/^[a-f0-9]{32}$/D', $id) && is_dir(Store::dir($id)) ? Store::file($id, 'run.key') : '';
            $real = $file && is_file($file) ? (string)file_get_contents($file) : '';
        } catch (\Throwable $e) { $real = ''; }
        if (strlen($real) !== 48 || !hash_equals($real, $key)) wp_die('0', '', ['response'=>403]);
        self::release();
        self::run($id);
        exit;
    }

    /** The caller gets its answer at once; the work goes on after it. */
    private static function release(): void {
        ignore_user_abort(true);
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
        while (ob_get_level() && @ob_end_clean()) { /* nothing of ours is in there */ }
        if (!headers_sent()) { nocache_headers(); header('Content-Type: text/plain'); header('Content-Encoding: none'); header('Connection: close'); header('Content-Length: 1'); }
        echo '1';
        if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
        elseif (function_exists('litespeed_finish_request')) litespeed_finish_request();
        else @flush();
    }

    /** One shift. Shared hosts end a request after 30 seconds or more, so it hands over well before. */
    private static function shift(): float {
        $limit = (int)ini_get('max_execution_time');
        if (function_exists('set_time_limit') && @set_time_limit(120)) $limit = 0;
        $time = $limit > 0 ? max(5, min(20, $limit * .6)) : 20;
        // A one-lane development server must also answer other requests.
        if (PHP_SAPI === 'cli-server') $time = 4;
        return (float)apply_filters('smwp_export_shift', $time);
    }

    public static function run(string $id): void {
        $lock = @fopen(Store::file($id, 'runner.lock'), 'c');
        if (!$lock) return;
        if (!flock($lock, LOCK_EX | LOCK_NB)) { fclose($lock); return; }
        wp_raise_memory_limit('admin');
        $end = microtime(true) + self::shift(); $again = false;
        try {
            Plugin::schedule($id);
            while (microtime(true) < $end) {
                @touch(Store::file($id, 'beat'));
                $now = Exporter::tick($id, null, min(8, max(1, $end - microtime(true))));
                $again = in_array($now['status'], ['queued','running'], true);
                if (!$again || !empty($now['needs_tab'])) break;
                // The host asked for a break, or the open tab is working on it right now.
                if (!empty($now['resting']) || !empty($now['busy'])) usleep(700000);
            }
            if ($again && !empty($now['needs_tab'])) $again = false;
        } catch (\Throwable $e) {
            // An export that was deleted, or a file that could not be written: the next look decides.
            $again = false;
        } finally {
            if ($again) { @touch(Store::file($id, 'beat')); }
            flock($lock, LOCK_UN); fclose($lock);
        }
        if ($again) self::spawn($id, true);
    }

    /** Every minute or so: when nobody works although the export is not finished, it goes on from the last saved step. */
    public static function cron($id): void {
        $id = is_string($id) ? $id : '';
        try {
            $job = Store::glance($id);
            if (!in_array($job['status'], ['queued','running'], true)) return;
            Plugin::schedule($id);
            if (!self::alive($id)) self::run($id);
        } catch (\Throwable $e) { /* The export was removed. */ }
    }
}
