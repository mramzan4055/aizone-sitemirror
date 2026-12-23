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

    /** What is further down waits until the visitor gets there. */
    public static function page(\DOMDocument $dom): void {
        $n = 0; $first = null;
        foreach ($dom->getElementsByTagName('img') as $img) {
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
