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

    public static function key(string $id): string {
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

    /** Only the worker keeps this file fresh; a tab that helps out does not count as one. */
    private static bool $here = false;
    public static function sign(string $id): void { if (self::$here) @touch(Store::file($id, 'beat')); }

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
        try { $live = json_decode((string)@file_get_contents(Store::file($id, 'live.json')), true); if (!empty($live['job']['home'])) Net::guide($live['job']); } catch (\Throwable $e) { /* the usual way */ }
        wp_remote_post($url, ['timeout'=>1, 'blocking'=>false, 'redirection'=>0, 'cookies'=>[], 'sslverify'=>Net::verify($url), 'user-agent'=>Net::agent($url),
            'body'=>['action'=>'smwp_export_run', 'job'=>$id, 'key'=>self::key($id)]]);
    }

    /** Only this server knows the key of an export. */
    public static function allowed(string $id, string $key): bool {
        try {
            $file = preg_match('/^[a-f0-9]{32}$/D', $id) && is_dir(Store::dir($id)) ? Store::file($id, 'run.key') : '';
            $real = $file && is_file($file) ? (string)file_get_contents($file) : '';
        } catch (\Throwable $e) { $real = ''; }
        return strlen($real) === 48 && hash_equals($real, $key);
    }

    public static function handle(): void {
        $id = is_string($_POST['job'] ?? null) ? $_POST['job'] : '';
        if (!self::allowed($id, is_string($_POST['key'] ?? null) ? $_POST['key'] : '')) wp_die('0', '', ['response'=>403]);
        self::release();
        self::run($id);
        exit;
    }

    /** The caller gets its answer at once; the work goes on after it. */
    public static function release(): void {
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
    public static function shift(): float {
        $limit = (int)ini_get('max_execution_time');
        if (function_exists('set_time_limit') && @set_time_limit(120)) $limit = 0;
        $time = $limit > 0 ? max(5, min(20, $limit * .6)) : 20;
        // A one-lane development server must also answer other requests.
        if (PHP_SAPI === 'cli-server') $time = 4;
        return (float)apply_filters('smwp_export_shift', $time);
    }

    /**
     * A change of shift costs a second or two while no page is built. Where a host lets a request run longer, it does;
     * where one was cut off in the middle, the shifts stay short.
     */
    private static function length(string $id): float {
        $base = self::shift(); $now = Store::file($id, 'shift.now'); $good = (float)@file_get_contents(Store::file($id, 'shift'));
        $cut = is_file($now); $top = $base >= 20 ? 50.0 : $base;
        $length = $cut ? max(8, min($base, .6 * (float)@file_get_contents($now))) : ($good > 0 ? min($top, max($base, $good * 1.5)) : $base);
        if (is_file(Store::file($id, 'shift.cut'))) $length = min($length, $base);
        if ($cut) @touch(Store::file($id, 'shift.cut'));
        @file_put_contents($now, (string)$length);
        return $length;
    }

    /** True in a worker whose call for the next one did not arrive. */
    public static bool $alone = false;

    /** Works one shift and calls the next worker. If none comes, because the server cannot reach itself, it stays. */
    public static function run(string $id): void {
        for ($round = 0; $round < 200; $round++) {
            if (!self::work($id)) return;
            self::spawn($id, true);
            if (self::relieved($id)) return;
            self::$alone = true;
            if (function_exists('set_time_limit')) @set_time_limit(120);
        }
    }

    private static function relieved(string $id): bool {
        // A host with one lane only starts the next one after this one has ended.
        if (PHP_SAPI === 'cli-server') return true;
        for ($end = microtime(true) + 4; microtime(true) < $end; usleep(100000)) {
            if (!is_file(Store::file($id, 'state.json'))) return true;
            $lock = @fopen(Store::file($id, 'runner.lock'), 'c');
            if (!$lock) return true;
            $free = flock($lock, LOCK_EX | LOCK_NB);
            if ($free) flock($lock, LOCK_UN);
            fclose($lock);
            if (!$free) return true;
        }
        return false;
    }

    private static function work(string $id): bool {
        $lock = @fopen(Store::file($id, 'runner.lock'), 'c');
        if (!$lock) return false;
        if (!flock($lock, LOCK_EX | LOCK_NB)) { fclose($lock); return false; }
        wp_raise_memory_limit('admin');
        $length = self::length($id); $end = microtime(true) + $length; $again = false;
        try {
            Plugin::schedule($id);
            self::$here = true;
            while (microtime(true) < $end) {
                @touch(Store::file($id, 'beat'));
                $now = Exporter::tick($id, null, max(1, $end - microtime(true)));
                $again = in_array($now['status'], ['queued','running'], true);
                // Closed doors often open again after some minutes. The worker waits for that, but not for hours.
                if ($again && !empty($now['needs_tab']) && !empty($now['deaf']) && !self::watched($id)) {
                    if (!is_file(Store::file($id, 'waits'))) @touch(Store::file($id, 'waits'));
                    if (time() - (int)@filemtime(Store::file($id, 'waits')) < 900) { $now['needs_tab'] = false; sleep(2); continue; }
                } else @unlink(Store::file($id, 'waits'));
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
            @file_put_contents(Store::file($id, 'shift'), (string)$length); @unlink(Store::file($id, 'shift.now'));
            flock($lock, LOCK_UN); fclose($lock);
        }
        return $again;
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
