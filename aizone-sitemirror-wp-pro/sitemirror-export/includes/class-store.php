<?php
namespace SiteMirrorWP;
defined('ABSPATH') || exit;

final class Store {
    /** How long an export is kept. */
    public const DAYS = 60;
    /** A running export that is older than this is no longer in the way of a new one. */
    public const LIFE = 172800;

    public static function siteKey(): string { return substr(hash('sha256', ABSPATH . ':' . get_current_blog_id()), 0, 24); }

    public static function root(): string {
        if (!defined('SMWP_EXPORT_DIR')) return self::own();
        $root = SMWP_EXPORT_DIR;
        if (!is_string($root) || $root === '' || $root[0] !== '/' || str_contains($root, "\0")) throw new \RuntimeException('Configure an absolute private SMWP_EXPORT_DIR outside the web root.');
        if (defined('SMWP_EXPORT_DIR') && is_multisite()) $root = rtrim($root, '/') . '/site-' . self::siteKey();
        if (!is_dir($root) && !wp_mkdir_p($root)) throw new \RuntimeException('The export workspace is not writable.');
        $real = realpath($root);
        foreach ([ABSPATH, $_SERVER['DOCUMENT_ROOT'] ?? ''] as $web) {
            $web = $web ? realpath($web) : false;
            if ($web && ($real === $web || str_starts_with($real . '/', rtrim($web, '/') . '/'))) throw new \RuntimeException('The export workspace must be outside the web root.');
        }
        if (!$real || !is_writable($real) || is_link($root)) throw new \RuntimeException('A private writable export directory is required.');
        @chmod($real, 0700);
        return $real;
    }

    /** Many web hosts empty the folder for temporary files every day, and the finished exports went with it. */
    private static function own(): string {
        static $known = [];
        $blog = get_current_blog_id();
        if (isset($known[$blog]) && is_dir($known[$blog])) return $known[$blog];
        $secret = get_option('smwp_export_key');
        if (!is_string($secret) || !preg_match('/^[a-f0-9]{40}$/D', $secret)) {
            $secret = bin2hex(random_bytes(20));
            update_option('smwp_export_key', $secret, false);
        }
        // Nobody can guess this name, and the server is told to show nothing of it.
        $root = WP_CONTENT_DIR . '/sitemirror-exports-' . $secret;
        if (is_link($root)) throw new \RuntimeException('A private writable export directory is required.');
        if (!is_dir($root) && !@mkdir($root, 0700, true)) return $known[$blog] = self::temporary(true);
        if (!is_writable($root)) return $known[$blog] = self::temporary(true);
        foreach (['.htaccess'=>"<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n", 'index.html'=>'', 'web.config'=>'<?xml version="1.0"?><configuration><system.webServer><security><authorization><remove users="*" roles="" verbs=""/><add accessType="Deny" users="*"/></authorization></security></system.webServer></configuration>'] as $name=>$text) if (!is_file($root . '/' . $name)) @file_put_contents($root . '/' . $name, $text);
        return $known[$blog] = (string)realpath($root);
    }

    /** The place used until 15.18: exports that are still there stay in the list. */
    private static function temporary(bool $make = false): string {
        $root = sys_get_temp_dir() . '/sitemirror-wp-' . substr(hash('sha256', ABSPATH . home_url('/') . get_current_blog_id()), 0, 20);
        if (is_link($root) || !is_dir($root) && (!$make || !wp_mkdir_p($root))) { if ($make) throw new \RuntimeException('The export workspace is not writable.'); return ''; }
        @chmod($root, 0700);
        return (string)realpath($root);
    }

    /** @return string[] state files of all exports. */
    public static function states(): array {
        $old = defined('SMWP_EXPORT_DIR') ? '' : self::temporary();
        return array_merge(glob(self::root() . '/*/state.json') ?: [], $old && $old !== self::root() ? (glob($old . '/*/state.json') ?: []) : []);
    }

    public static function dir(string $id): string {
        if (!preg_match('/^[a-f0-9]{32}$/', $id)) throw new \RuntimeException('Invalid export ID.');
        $dir = self::root() . '/' . $id;
        if (!is_dir($dir) && !defined('SMWP_EXPORT_DIR') && ($old = self::temporary()) && is_dir($old . '/' . $id)) $dir = $old . '/' . $id;
        if (is_link($dir)) throw new \RuntimeException('Invalid workspace.');
        return $dir;
    }

    public static function file(string $id, string $relative): string {
        if ($relative === '' || $relative[0] === '/' || preg_match('~(?:^|/)\.\.(?:/|$)|[\\\\\x00]~', $relative)) throw new \RuntimeException('Invalid export path.');
        $root = self::dir($id);
        $p = $root;
        foreach (explode('/', $relative) as $segment) {
            $p .= '/' . $segment;
            if (is_link($p)) throw new \RuntimeException('Symlinks are not permitted in export workspaces.');
        }
        return $p;
    }

    public static function write(string $id, string $relative, string $bytes): void {
        $path = self::file($id, $relative);
        if (!is_dir(dirname($path)) && !wp_mkdir_p(dirname($path))) throw new \RuntimeException('Could not create export directory.');
        if (str_starts_with($relative, 'raw/') || str_starts_with($relative, 'export/')) {
            $free = @disk_free_space(dirname($path));
            if (is_float($free) && $free < strlen($bytes) + 64 * 1024 * 1024) throw new \RuntimeException('Not enough free disk space to write export content safely.');
        }
        $temp = $path . '.tmp-' . bin2hex(random_bytes(6));
        if (file_put_contents($temp, $bytes, LOCK_EX) !== strlen($bytes)) { @unlink($temp); throw new \RuntimeException('Could not save the full export checkpoint.'); }
        @chmod($temp, 0600);
        if (!rename($temp, $path)) { @unlink($temp); throw new \RuntimeException('Could not commit an export file.'); }
    }

    /** A long file, written piece by piece. It takes its place only when it is complete. */
    public static function open(string $id, string $relative, bool $really = true): array {
        if (!$really) return [];
        $path = self::file($id, $relative);
        if (!is_dir(dirname($path)) && !wp_mkdir_p(dirname($path))) throw new \RuntimeException('Could not create export directory.');
        foreach (glob($path . '.tmp-*') ?: [] as $left) @unlink($left);
        $temp = $path . '.tmp-' . bin2hex(random_bytes(6));
        $handle = fopen($temp, 'xb');
        if (!$handle) throw new \RuntimeException('Could not write an export file.');
        return ['handle' => $handle, 'temp' => $temp, 'path' => $path, 'size' => 0];
    }

    public static function add(array &$file, string $bytes): void {
        if (fwrite($file['handle'], $bytes) !== strlen($bytes)) { self::drop($file); throw new \RuntimeException('Could not save the full export file. Check the free space of your hosting.'); }
        $file['size'] += strlen($bytes);
    }

    public static function shut(array &$file): void {
        $ok = fflush($file['handle']) && fclose($file['handle']) && filesize($file['temp']) === $file['size'];
        if ($ok) @chmod($file['temp'], 0600);
        if (!$ok || !rename($file['temp'], $file['path'])) { @unlink($file['temp']); throw new \RuntimeException('Could not commit an export file.'); }
    }

    public static function drop(array &$file): void {
        if (is_resource($file['handle'] ?? null)) fclose($file['handle']);
        if (!empty($file['temp'])) @unlink($file['temp']);
    }

    /** The same SHA-256 as hash(), four times as fast where OpenSSL is there: its version uses the processor's own commands. */
    public static function sum(string $bytes): string {
        $sum = strlen($bytes) > 4096 && function_exists('openssl_digest') ? openssl_digest($bytes, 'sha256') : false;
        return is_string($sum) && strlen($sum) === 64 ? $sum : hash('sha256', $bytes);
    }

    public static function sumFile(string $file): string {
        $size = (int)@filesize($file); $room = wp_convert_hr_to_bytes((string)ini_get('memory_limit'));
        if ($size < 1 || $size > 67108864 || ($room > 0 && $size + memory_get_usage() > $room * .7)) return (string)hash_file('sha256', $file);
        return self::sum((string)file_get_contents($file));
    }

    public static function save(array &$job): void {
        $job['updated_at'] = time();
        self::write($job['id'], 'state.json', wp_json_encode($job, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        self::live($job);
    }

    /** The screen asks every second or two. It reads this small file, not the whole state. */
    public static function live(array $job): void {
        self::write($job['id'], 'live.json', wp_json_encode(['facts'=>self::facts($job), 'job'=>array_intersect_key($job, array_flip(['id','version','site_key','owner','status','created_at','started_at','updated_at','browser_request','home','route']))], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    public static function get(string $id): array {
        $p = self::file($id, 'state.json');
        if (!is_file($p)) throw new \RuntimeException('Export not found or its temporary workspace expired.');
        $job = json_decode(file_get_contents($p), true, 512, JSON_THROW_ON_ERROR);
        if (($job['id'] ?? '') !== $id) throw new \RuntimeException('Invalid export checkpoint.');
        if (isset($job['site_key']) && !hash_equals(self::siteKey(), $job['site_key'])) throw new \RuntimeException('This export belongs to a different WordPress site.');
        return $job;
    }

    public static function lock(string $id) {
        $handle = fopen(self::file($id, 'worker.lock'), 'c');
        if (!$handle || !flock($handle, LOCK_EX | LOCK_NB)) { if ($handle) fclose($handle); return false; }
        return $handle;
    }

    /** New checks are optional so older capture queues remain resumable. */
    public static function compatible(array $job): bool {
        return in_array($job['version'] ?? '', [SMWP_VERSION, '15.24.0', '15.23.0', '15.22.0', '15.21.0', '8.4.0', '8.4.1', '8.5.0', '8.6.0', '8.7.0', '8.8.0','8.9.0','9.0.0'], true);
    }

    public static function summary(array $job): array { return self::view(self::facts($job), $job); }

    /** The state of an export without reading its large file. */
    public static function glance(string $id): array {
        $file = self::file($id, 'live.json');
        $live = is_file($file) ? json_decode((string)file_get_contents($file), true) : null;
        if (!is_array($live) || ($live['job']['id'] ?? '') !== $id || !is_file(self::file($id, 'state.json'))) return self::summary(self::get($id));
        if (isset($live['job']['site_key']) && !hash_equals(self::siteKey(), $live['job']['site_key'])) throw new \RuntimeException('This export belongs to a different WordPress site.');
        return self::view($live['facts'], $live['job']);
    }

    /** What is the same for everybody. */
    private static function facts(array $job): array {
        $pages = array_count_values(array_column($job['pages'], 'status'));
        $assets = array_count_values(array_column($job['assets'], 'status'));
        $quality = Quality::summary($job);
        return [
            'id' => $job['id'], 'status' => $job['status'], 'stage' => $job['stage'],
            'created_at' => $job['created_at'], 'updated_at' => $job['updated_at'], 'finished_at' => $job['finished_at'] ?? 0,
            'reuse_count'=>(int)($job['reuse_count']??0), 'retry_count'=>(int)($job['retry_count']??0),
            'zip_bytes' => (int)($job['zip_bytes'] ?? 0), 'lighter' => (int)($job['lighter'] ?? 0), 'until' => $job['updated_at'] + self::DAYS * DAY_IN_SECONDS, 'zip_hash' => $job['zip_hash'] ?? '',
            'pages_total' => count($job['pages']), 'pages_done' => $pages['done'] ?? 0,
            'capture' => $job['settings']['capture'] ?? 'server', 'format' => $job['settings']['format'] ?? 'migration',
            'browser_saved' => $job['browser_saved'] ?? 0, 'recovery_reason' => $job['recovery_reason'] ?? [],
            'local_files' => (int)($job['local_files'] ?? 0), 'local_bytes' => (int)($job['local_bytes'] ?? 0),
            'verified_images' => (int)($job['verified_images'] ?? 0), 'assets_failed' => $job['quality']['failed_assets'] ?? $assets['failed'] ?? 0, 'assets_open' => ($assets['pending'] ?? 0) + ($assets['held'] ?? 0), 'deaf' => Exporter::deaf($job), 'cursor' => $job['cursor'] ?? 0,
            'missing' => ($pages['failed'] ?? 0) + ($assets['failed'] ?? 0),
            'light' => isset($job['light']) ? $job['light'] + ['part'=>min(1, round((($job['light_time'] ?? 0) + Helper::spent($job['id'])) / Speed::TIME, 2))] : null, 'pack' => isset($job['pack']) ? array_intersect_key($job['pack'], ['n'=>1,'i'=>1,'checked'=>1]) : null,
            'needs_tab' => !empty($job['needs_tab']) || !empty($job['browser_request']), 'rest' => (int)($job['rest_until'] ?? 0),
            'skipped' => count($job['skipped'] ?? []), 'copied_outside' => count(array_filter(array_intersect_key($job['assets'], $job['outside'] ?? []), static fn($a) => $a['status'] === 'done')), 'own_twins' => count($job['twins'] ?? []),
            'live_hosts' => array_slice(array_keys($job['stays_live'] ?? []), 0, 20), 'lost_links' => array_slice(self::lost($job), 0, 20), 'scope' => $job['settings']['scope'] ?? 'all', 'which' => !empty($job['settings']['include_optional_routes']) ? 'all' : 'published', 'plain_links' => (int)($job['plain_links'] ?? 0),
            'left' => ($job['eta']['stage'] ?? '') === $job['stage'] ? (int)($job['eta']['left'] ?? 0) : 0, 'server' => (Pass::pace($job['id']) ?? ['page'=>0]) + ['php'=>PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION, 'opcache'=>function_exists('opcache_get_status') && filter_var(ini_get('opcache.enable'), FILTER_VALIDATE_BOOLEAN)],
            'closed' => $job['closed'] ?? '', 'waiting' => count(array_filter(array_column($job['pages'], 'waiting'))), 'alike' => (int)max([0, ...array_values(array_count_values(array_column($job['pages'], 'words')))]),
            'lost_links_total' => count(self::lost($job)), 'seo' => $job['seo'] ?? null,
            'discovered_initial' => (int)($job['discovery']['initial_total'] ?? count($job['pages'])),
            'pages_failed' => $job['quality']['failed_pages'] ?? $pages['failed'] ?? 0, 'assets_total' => count($job['assets']),
            'assets_done' => $assets['done'] ?? 0, 'bytes' => $job['bytes'],
            'failure_report'=>!empty($job['failure_report']),
            'warnings' => array_slice($job['warnings'], -12), 'error' => $job['error'] ?? '',
            'quality' => $quality,
            'parent_id' => $job['retry_parent'] ?? $job['revision']['parent_id'] ?? null, 'search' => $job['search'] ?? null,
            'ready' => in_array($job['status'], ['ready', 'ready_with_warnings', 'ready_incomplete'], true),
        ];
    }

    /** One broken address in a footer is one mistake, not one for each page. */
    private static function lost(array $job): array {
        $list = [];
        foreach ($job['unresolved'] ?? [] as $l) { $list[$l['target']] ??= $l + ['pages'=>0]; $list[$l['target']]['pages']++; }
        return array_values($list);
    }

    /** What depends on who looks, and on this moment. */
    private static function view(array $facts, array $job): array {
        // Begun with an older version: it cannot go on, so it does not look as if it were running.
        if (in_array($job['status'], ['queued','running'], true) && !self::compatible($job)) {
            $facts['status'] = $facts['stage'] = $job['status'] = 'failed';
            $facts['error'] = 'The plugin was updated while this export was running. Please start it again.';
        }
        $kept = is_dir(self::dir($job['id']) . '/raw');
        return $facts + [
            'compatible' => self::compatible($job),
            'can_resume'=>in_array($job['status'],['paused','cancelled'],true) && Recovery::owner($job),
            'can_retry'=>($job['status']==='failed' || ($job['status']==='ready_incomplete' && $facts['missing'] > 0 && $kept)) && Recovery::owner($job),
            'files_kept' => $kept,
            'browser_request' => Capture::owns($job) ? ($job['browser_request'] ?? null) : null,
            'waiting_other' => !empty($job['browser_request']) && !Capture::owns($job),
            'beat' => in_array($job['status'], ['queued','running'], true) ? Runner::beat($job['id']) : null,
            'open_store' => !empty($facts['closed']) ? admin_url($facts['closed'] === 'sazavo' ? 'admin.php?page=ai-site-templates' : 'admin.php?page=wc-settings&tab=site-visibility') : '',
            // JSON clients need raw URLs. wp_nonce_url() HTML-escapes ampersands.
            'download' => add_query_arg('_wpnonce', wp_create_nonce('smwp_download_' . $job['id']), admin_url('admin-post.php?action=smwp_download&job=' . $job['id'])),
            'report' => add_query_arg('_wpnonce', wp_create_nonce('smwp_download_' . $job['id']), admin_url('admin-post.php?action=smwp_download&kind=report&job=' . $job['id'])),
        ];
    }

    public static function listing(): array {
        $jobs = [];
        foreach (self::states() as $p) {
            try { $jobs[] = self::glance(basename(dirname($p))); } catch (\Throwable $e) { /* Ignore an expired/incomplete generated job. */ }
        }
        usort($jobs, fn($a, $b) => $b['created_at'] <=> $a['created_at']);
        return array_slice($jobs, 0, 40);
    }

    /** Retire the checkpoint under lock, then close the handle before removing its file. */
    public static function discard(string $id, bool $expiredOnly = false): bool {
        $lock = self::lock($id);
        if (!$lock) return false;
        try {
            $job = self::get($id);
            if ($expiredOnly && $job['updated_at'] >= time() - self::DAYS * DAY_IN_SECONDS) return false;
            if (!$expiredOnly && in_array($job['status'], ['queued','running'], true) && self::compatible($job)) throw new \RuntimeException('Cancel the running export before deleting it.');
            @unlink(self::file($id, 'live.json'));
            if (!rename(self::file($id, 'state.json'), self::file($id, 'removing.json'))) throw new \RuntimeException('Could not retire this export.');
            Plugin::clearActive($id);
        } finally { flock($lock, LOCK_UN); fclose($lock); }
        Handoff::forget($id);
        self::remove($id);
        return true;
    }

    /**
     * v15.24.0: a finished export kept every file three times: as it was read, as it was rewritten and in the ZIP. With a
     * few exports that filled the hosting account. The ZIP stays; the working files stay for the newest export only.
     */
    public static function tidy(string $id): void {
        $done = ['ready','ready_with_warnings','ready_incomplete'];
        self::remove($id, 'export');
        $mine = json_decode((string)@file_get_contents(self::file($id, 'live.json')), true)['job']['created_at'] ?? 0;
        foreach (self::states() as $file) {
            $other = basename(dirname($file));
            if ($other === $id || (!is_dir(dirname($file) . '/raw') && !is_dir(dirname($file) . '/export'))) continue;
            try {
                $now = self::glance($other);
                if (!in_array($now['status'], $done, true) || $now['created_at'] > $mine || !($lock = self::lock($other))) continue;
                try { self::remove($other, 'export'); self::remove($other, 'raw'); }
                finally { flock($lock, LOCK_UN); fclose($lock); }
            } catch (\Throwable $e) { /* It is looked at again after the next export. */ }
        }
    }

    public static function remove(string $id, string $part = ''): void {
        $dir = $part === '' ? self::dir($id) : self::file($id, $part);
        if (!is_dir($dir)) return;
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $p) {
            if ($p->isLink() || $p->isFile()) unlink($p->getPathname());
            elseif ($p->isDir()) rmdir($p->getPathname());
        }
        rmdir($dir);
    }
}
