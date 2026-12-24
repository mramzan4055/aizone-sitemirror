<?php
namespace SiteMirrorWP;
defined('ABSPATH') || exit;

/** v15.19.0: the exported site opens fast. Pictures get lighter, and only what the visitor sees is loaded first. */
final class Speed {
    public const WIDTH = 2000;

    /** A large JPEG or PNG becomes a WebP that looks the same. Anything doubtful stays as it was. */
    public static function picture(array $response): array {
        $type = strtolower(trim(explode(';', (string)$response['type'])[0]));
        // 'file' = a very large picture that is read from disk by the picture library only.
        $file = (string)($response['file'] ?? ''); $body = $response['body']; $had = $file ? (int)filesize($file) : strlen($body);
        if (!in_array($type, ['image/jpeg','image/png'], true) || $had < 40960 || !apply_filters('smwp_export_lighter_pictures', true)) return $response;
        $size = $file ? @getimagesize($file) : @getimagesizefromstring($body);
        // A picture that would not fit into the memory of this server is left alone.
        $room = wp_convert_hr_to_bytes((string)ini_get('memory_limit'));
        if (!$size || $size[0] < 1 || $size[1] < 1 || ($room > 0 && $size[0] * $size[1] * 5 + memory_get_usage() > $room * .8)) return $response;
        require_once ABSPATH . 'wp-admin/includes/file.php';
        if (!wp_image_editor_supports(['mime_type'=>'image/webp'])) return $response;
        $in = wp_tempnam('smwp-in'); $out = $in . '.webp'; $made = '';
        try {
            if (!$file && file_put_contents($in, $body) !== strlen($body)) return $response;
            $editor = wp_get_image_editor($file ?: $in, ['mime_type'=>$type]);
            if (is_wp_error($editor)) return $response;
            if ($type === 'image/jpeg') $editor->maybe_exif_rotate();
            $now = $editor->get_size();
            if ($now['width'] > self::WIDTH && is_wp_error($editor->resize(self::WIDTH, null))) return $response;
            $editor->set_quality($type === 'image/png' ? 86 : 80);
            $saved = $editor->save($out, 'image/webp');
            if (is_wp_error($saved)) return $response;
            $made = $saved['path'];
            $new = (string)file_get_contents($made);
            if (strlen($new) > 100 && strlen($new) < $had * .85) { $response['body'] = $new; $response['type'] = 'image/webp'; $response['saved_bytes'] = $had - strlen($new); }
        } catch (\Throwable $e) {
            return $response;
        } finally {
            foreach (array_unique([$in, $out, $made]) as $f) if ($f && is_file($f)) @unlink($f);
        }
        return $response;
    }

    /** Seconds one export may spend on pictures. The result is kept, so the next export goes on where this one ended. */
    public const TIME = 20;

    private static function shelf(string $hash): string {
        $dir = Store::root() . '/pictures/' . substr($hash, 0, 2);
        if (!is_dir($dir)) wp_mkdir_p($dir);
        return $dir . '/' . $hash . '-' . self::WIDTH . '.webp';
    }

    public static function limit(): float { return (float)apply_filters('smwp_export_picture_seconds', self::TIME); }

    /** Pictures that are worth it, the heaviest first. */
    public static function heavy(array $job): array {
        $list = [];
        foreach ($job['assets'] as $url => $a) if ($a['status'] === 'done' && empty($a['light']) && ($a['bytes'] ?? 0) >= 81920 && in_array(explode(';', (string)($a['type'] ?? ''))[0], ['image/jpeg','image/png'], true)) $list[$url] = $a['bytes'];
        arsort($list);
        return $list;
    }

    /** Is there enough to do for a request of its own? */
    public static function waiting(array $job, int $least): bool {
        $n = 0;
        foreach (self::heavy($job) as $url => $bytes) if (!is_file(self::shelf($job['assets'][$url]['source_sha256'])) && ++$n >= $least) return true;
        return false;
    }

    /** Makes the light version once for all exports. @return bool false = it is there, or somebody else is making it. */
    public static function shelve(string $hash, string $type, string $raw): bool {
        $kept = self::shelf($hash); $mine = $kept . '.busy';
        if (is_file($kept) || !is_file($raw)) return false;
        // Left behind by a request that was stopped.
        if (($old = @filemtime($mine)) && time() - $old > 60) @unlink($mine);
        if (!($h = @fopen($mine, 'x'))) return false;
        fclose($h);
        try {
            $new = self::picture(['type'=>$type, 'body'=>'', 'file'=>$raw]);
            // An empty file remembers: this one gains nothing.
            if (@file_put_contents($mine, empty($new['saved_bytes']) ? '' : $new['body']) === strlen(empty($new['saved_bytes']) ? '' : $new['body'])) @rename($mine, $kept);
        } finally { if (is_file($mine)) @unlink($mine); }
        return true;
    }

    /**
     * v15.20.0: pictures get lighter after everything is collected, the heaviest first, and never twice.
     * @return bool true = finished with them.
     */
    public static function lighter(array &$job, float $deadline, callable $stop, bool $spare = false): bool {
        if (!apply_filters('smwp_export_lighter_pictures', true)) return true;
        $id = $job['id']; $list = self::heavy($job);
        $job['light'] ??= ['n'=>count($list), 'i'=>0];
        // What the helper did while the pages were read counts.
        $limit = self::limit() - Helper::spent($id);
        foreach ($list as $url => $had) {
            if (microtime(true) >= $deadline || $stop()) return false;
            $a =& $job['assets'][$url]; $a['light'] = 1; $job['light']['i']++;
            $kept = self::shelf($a['source_sha256']); $raw = Store::file($id, 'raw/assets/' . hash('sha256', $url));
            if (!is_file($kept)) {
                if (!$spare && ($job['light_time'] ?? 0) >= $limit) { unset($a); continue; }
                $began = microtime(true);
                if (!self::shelve($a['source_sha256'], $a['type'], $raw)) for ($n = 0; $n < 50 && !is_file($kept); $n++) { usleep(100000); clearstatcache(true, $kept); }
                $job['light_time'] = ($job['light_time'] ?? 0) + microtime(true) - $began;
            } else @touch($kept);
            $body = (string)@file_get_contents($kept);
            if (strlen($body) < 100) { unset($a); continue; }
            Store::write($id, 'raw/assets/' . hash('sha256', $url), $body);
            $a['type'] = 'image/webp'; $a['bytes'] = strlen($body); $a['source_sha256'] = Store::sum($body);
            $a['path'] = Url::assetPath(preg_replace('/[?#].*$/s', '', $url) . '.webp?' . $url, 'webp');
            $job['bytes'] += strlen($body) - $had; $job['lighter'] = (int)($job['lighter'] ?? 0) + $had - strlen($body);
            unset($a);
            Exporter::keep($job);
        }
        if (!$spare) unset($job['light']);
        return true;
    }

    /** Kept pictures that no export used for three months go. */
    public static function tidy(): void {
        foreach (glob(Store::root() . '/pictures/*/*.webp') ?: [] as $f) if (@filemtime($f) < time() - 90 * DAY_IN_SECONDS) @unlink($f);
    }

    /** What is further down waits until the visitor gets there. */
    public static function page(\DOMDocument $dom): void {
        $n = 0; $first = null;
        foreach (Exporter::elements($dom, 'img') as $img) {
            $small = (int)$img->getAttribute('width') > 0 && (int)$img->getAttribute('width') < 90;
            if ($n < 3) {
                if ($img->getAttribute('loading') === 'lazy' && !$small) $img->removeAttribute('loading');
                if (!$first && !$small && !preg_match('/logo|icon|avatar/i', $img->getAttribute('class') . $img->getAttribute('src'))) $first = $img;
            } elseif (!$img->hasAttribute('loading')) $img->setAttribute('loading', 'lazy');
            if (!$img->hasAttribute('decoding')) $img->setAttribute('decoding', 'async');
            if (!$small) $n++;
        }
        if ($first && !$first->hasAttribute('fetchpriority')) $first->setAttribute('fetchpriority', 'high');
        foreach ($dom->getElementsByTagName('iframe') as $f) if (!$f->hasAttribute('loading')) $f->setAttribute('loading', 'lazy');
        foreach ($dom->getElementsByTagName('video') as $v) {
            if ($v->hasAttribute('autoplay') || $v->getAttribute('preload') === 'none') continue;
            $v->setAttribute('preload', $v->hasAttribute('poster') ? 'none' : 'metadata');
        }
    }

    /** Files keep their name for ever: a second visit loads nothing again. */
    public static function rules(string $job): void {
        Store::write($job, 'export/.htaccess', "# Pictures, fonts and styles have a new name when they change, so browsers may keep them.\n<IfModule mod_expires.c>\nExpiresActive On\nExpiresByType image/webp \"access plus 1 year\"\nExpiresByType image/jpeg \"access plus 1 year\"\nExpiresByType image/png \"access plus 1 year\"\nExpiresByType image/svg+xml \"access plus 1 year\"\nExpiresByType image/avif \"access plus 1 year\"\nExpiresByType image/gif \"access plus 1 year\"\nExpiresByType font/woff2 \"access plus 1 year\"\nExpiresByType video/mp4 \"access plus 1 year\"\nExpiresByType text/css \"access plus 1 month\"\nExpiresByType text/javascript \"access plus 1 month\"\nExpiresByType application/javascript \"access plus 1 month\"\nExpiresByType text/html \"access plus 0 seconds\"\n</IfModule>\n<IfModule mod_deflate.c>\nAddOutputFilterByType DEFLATE text/html text/css text/plain text/xml text/javascript application/javascript application/json application/xml image/svg+xml\n</IfModule>\n<IfModule mod_mime.c>\nAddType image/webp .webp\nAddType image/avif .avif\nAddType font/woff2 .woff2\n</IfModule>\nErrorDocument 404 /404.html\n");
        // The same for Netlify and Cloudflare Pages.
        Store::write($job, 'export/_headers', "/assets/media/*\n  Cache-Control: public, max-age=31536000, immutable\n/assets/fonts/*\n  Cache-Control: public, max-age=31536000, immutable\n/assets/css/*\n  Cache-Control: public, max-age=2592000\n/assets/js/*\n  Cache-Control: public, max-age=2592000\n");
    }
}
