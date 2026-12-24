<?php
namespace SiteMirrorWP;
defined('ABSPATH') || exit;

/**
 * v15.20.1: the finished ZIP goes to the browser as an ordinary file of the web server, at the full speed of the line.
 * It gets an address nobody can guess, for a few hours; then the address is gone. The browser downloads by itself,
 * so leaving the page does not stop it, and a broken download can go on.
 */
final class Handoff {
    private const HOURS = 6;
    private const PREFIX = 'smwp-zip-';

    public static function boot(): void { add_action('smwp_export_tidy_links', [self::class, 'tidy']); }

    /** @return array{url:string,size:int,name:string} */
    public static function make(string $id): array {
        $job = Store::glance($id);
        if (empty($job['ready'])) throw new \RuntimeException('The ZIP is not ready.');
        // A workspace outside the web folder was chosen on purpose: then nothing leaves it by address.
        if (defined('SMWP_EXPORT_DIR') || !apply_filters('smwp_export_direct_download', true)) throw new \RuntimeException('Direct download is off.');
        self::tidy();
        $zip = Store::file($id, 'frontend.zip'); $size = (int)@filesize($zip);
        if ($size < 22 || $size !== (int)$job['zip_bytes']) throw new \RuntimeException('The saved ZIP is incomplete. Create a new export.');
        $up = wp_get_upload_dir();
        if (!empty($up['error']) || !is_dir($up['basedir'])) throw new \RuntimeException('The uploads folder is not available.');
        $note = Store::file($id, 'link.json'); $old = is_file($note) ? json_decode((string)file_get_contents($note), true) : null;
        $name = self::name($job);
        // Pressed twice: the same address, with fresh hours.
        if (is_array($old) && preg_match('/^' . self::PREFIX . '[a-f0-9]{40}$/D', $old['dir'] ?? '') && @filesize($up['basedir'] . '/' . $old['dir'] . '/' . $name) === $size) { $dir = $old['dir']; @touch($up['basedir'] . '/' . $dir); }
        else {
            $dir = self::PREFIX . bin2hex(random_bytes(20)); $to = $up['basedir'] . '/' . $dir;
            if (!wp_mkdir_p($to)) throw new \RuntimeException('The uploads folder is not writable.');
            @file_put_contents($to . '/index.html', '');
            @file_put_contents($to . '/.htaccess', "<IfModule mod_headers.c>\nHeader set X-Robots-Tag \"noindex, nofollow\"\nHeader set Cache-Control \"private, no-store, no-transform\"\nHeader set Content-Disposition \"attachment\"\n</IfModule>\n");
            // The same file under a second name: no copy, no waiting, no space.
            $free = @disk_free_space($to);
            if (!@link($zip, $to . '/' . $name) && !((!is_float($free) || $free > $size + 200 * 1048576) && @copy($zip, $to . '/' . $name))) { self::drop($to); throw new \RuntimeException('Not enough space for a direct download.'); }
            @chmod($to . '/' . $name, 0644);
            Store::write($id, 'link.json', wp_json_encode(['dir'=>$dir]));
        }
        wp_clear_scheduled_hook('smwp_export_tidy_links');
        wp_schedule_single_event(time() + self::HOURS * HOUR_IN_SECONDS + 60, 'smwp_export_tidy_links');
        return ['url'=>set_url_scheme($up['baseurl'] . '/' . $dir . '/' . rawurlencode($name), is_ssl() ? 'https' : 'http'), 'size'=>$size, 'name'=>$name];
    }

    public static function name(array $job): string {
        return sanitize_file_name((string)wp_parse_url(home_url(), PHP_URL_HOST)) . '-' . ($job['format'] ?? 'migration') . '-' . gmdate('Ymd-Hi', (int)$job['created_at']) . '.zip';
    }

    private static function drop(string $dir): void {
        foreach (array_merge(glob($dir . '/*') ?: [], [$dir . '/.htaccess']) as $f) @unlink($f);
        @rmdir($dir);
    }

    /** @param bool $all also the ones that are still valid. */
    public static function tidy(bool $all = false): void {
        $up = wp_get_upload_dir();
        foreach (glob($up['basedir'] . '/' . self::PREFIX . '*', GLOB_ONLYDIR) ?: [] as $dir)
            if (preg_match('~/' . self::PREFIX . '[a-f0-9]{40}$~D', $dir) && !is_link($dir) && ($all || (int)@filemtime($dir) < time() - self::HOURS * HOUR_IN_SECONDS)) self::drop($dir);
    }

    /** The export was deleted: its address goes with it. */
    public static function forget(string $id): void {
        $note = Store::file($id, 'link.json'); $old = is_file($note) ? json_decode((string)file_get_contents($note), true) : null;
        if (is_array($old) && preg_match('/^' . self::PREFIX . '[a-f0-9]{40}$/D', $old['dir'] ?? '')) self::drop(wp_get_upload_dir()['basedir'] . '/' . $old['dir']);
    }
}
