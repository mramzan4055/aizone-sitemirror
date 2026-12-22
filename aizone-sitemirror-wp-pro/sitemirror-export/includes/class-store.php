<?php
namespace SiteMirrorWP;
defined('ABSPATH') || exit;

final class Store {
    public static function siteKey(): string { return substr(hash('sha256', ABSPATH . ':' . get_current_blog_id()), 0, 24); }

    public static function root(): string {
        $root = defined('SMWP_EXPORT_DIR') ? SMWP_EXPORT_DIR : sys_get_temp_dir() . '/sitemirror-wp-' . substr(hash('sha256', ABSPATH . home_url('/') . get_current_blog_id()), 0, 20);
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

    public static function dir(string $id): string {
        if (!preg_match('/^[a-f0-9]{32}$/', $id)) throw new \RuntimeException('Invalid export ID.');
        $dir = self::root() . '/' . $id;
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

    public static function save(array &$job): void {
        $job['updated_at'] = time();
        self::write($job['id'], 'state.json', wp_json_encode($job, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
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
        return in_array($job['version'] ?? '', [SMWP_VERSION, '8.4.0', '8.4.1', '8.5.0', '8.6.0', '8.7.0', '8.8.0','8.9.0','9.0.0'], true);
    }

    public static function summary(array $job): array {
        $pages = array_count_values(array_column($job['pages'], 'status'));
        $assets = array_count_values(array_column($job['assets'], 'status'));
        return [
            'id' => $job['id'], 'status' => $job['status'], 'stage' => $job['stage'],
            'created_at' => $job['created_at'], 'updated_at' => $job['updated_at'],
            'compatible' => self::compatible($job),
            'can_resume'=>in_array($job['status'],['paused','cancelled'],true) && Recovery::owner($job),
            'can_retry'=>($job['status']==='failed' || ($job['status']==='ready_incomplete' && (!empty($pages['failed']) || !empty($assets['failed'])))) && Recovery::owner($job),
            'reuse_count'=>(int)($job['reuse_count']??0), 'retry_count'=>(int)($job['retry_count']??0),
            'zip_bytes' => (int)($job['zip_bytes'] ?? 0), 'zip_hash' => $job['zip_hash'] ?? '',
            'pages_total' => count($job['pages']), 'pages_done' => $pages['done'] ?? 0,
            'capture' => $job['settings']['capture'] ?? 'server', 'format' => $job['settings']['format'] ?? 'migration',
            'browser_request' => Capture::owns($job) ? ($job['browser_request'] ?? null) : null,
            'waiting_other' => !empty($job['browser_request']) && !Capture::owns($job),
            'browser_saved' => $job['browser_saved'] ?? 0, 'recovery_reason' => $job['recovery_reason'] ?? [],
            'local_files' => (int)($job['local_files'] ?? 0), 'local_bytes' => (int)($job['local_bytes'] ?? 0),
            'verified_images' => (int)($job['verified_images'] ?? 0), 'assets_failed' => $assets['failed'] ?? 0, 'cursor' => $job['cursor'] ?? 0,
            'skipped' => count($job['skipped'] ?? []), 'seo' => $job['seo'] ?? null,
            'discovered_initial' => (int)($job['discovery']['initial_total'] ?? count($job['pages'])),
            'pages_failed' => $pages['failed'] ?? 0, 'assets_total' => count($job['assets']),
            'assets_done' => $assets['done'] ?? 0, 'bytes' => $job['bytes'],
            'failure_report'=>!empty($job['failure_report']),
            'warnings' => array_slice($job['warnings'], -12), 'error' => $job['error'] ?? '',
            'quality' => Quality::summary($job),
            'parent_id' => $job['retry_parent'] ?? $job['revision']['parent_id'] ?? null, 'search' => $job['search'] ?? null,
            'ready' => in_array($job['status'], ['ready', 'ready_with_warnings', 'ready_incomplete'], true),
            // JSON clients need raw URLs. wp_nonce_url() HTML-escapes ampersands.
            'download' => add_query_arg('_wpnonce', wp_create_nonce('smwp_download_' . $job['id']), admin_url('admin-post.php?action=smwp_download&job=' . $job['id'])),
            'report' => add_query_arg('_wpnonce', wp_create_nonce('smwp_download_' . $job['id']), admin_url('admin-post.php?action=smwp_download&kind=report&job=' . $job['id'])),
        ];
    }

    public static function listing(): array {
        $jobs = [];
        foreach (glob(self::root() . '/*/state.json') ?: [] as $p) {
            try { $jobs[] = self::summary(self::get(basename(dirname($p)))); } catch (\Throwable $e) { /* Ignore an expired/incomplete generated job. */ }
        }
        usort($jobs, fn($a, $b) => $b['created_at'] <=> $a['created_at']);
        return array_slice($jobs, 0, 20);
    }

    /** Retire the checkpoint under lock, then close the handle before removing its file. */
    public static function discard(string $id, bool $expiredOnly = false): bool {
        $lock = self::lock($id);
        if (!$lock) return false;
        try {
            $job = self::get($id);
            if ($expiredOnly && $job['updated_at'] >= time() - 7 * DAY_IN_SECONDS) return false;
            if (!$expiredOnly && in_array($job['status'], ['queued','running'], true)) throw new \RuntimeException('Cancel the running export before deleting it.');
            if (!rename(self::file($id, 'state.json'), self::file($id, 'removing.json'))) throw new \RuntimeException('Could not retire this export.');
            Plugin::clearActive($id);
        } finally { flock($lock, LOCK_UN); fclose($lock); }
        self::remove($id);
        return true;
    }

    public static function remove(string $id): void {
        $dir = self::dir($id);
        if (!is_dir($dir)) return;
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $p) {
            if ($p->isLink() || $p->isFile()) unlink($p->getPathname());
            elseif ($p->isDir()) rmdir($p->getPathname());
        }
        rmdir($dir);
    }
}
