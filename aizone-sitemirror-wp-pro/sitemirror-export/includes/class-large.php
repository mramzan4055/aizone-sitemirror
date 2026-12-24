<?php
namespace SiteMirrorWP;
defined('ABSPATH') || exit;

/**
 * v15.19.0: videos, sound and very large pictures. Until now anything above 12 MB stayed on the old site and the
 * exported pages loaded it from there. These files are copied from disk to disk and never read into memory.
 */
final class Large {
    private const TYPES = ['mp4'=>'video/mp4','m4v'=>'video/mp4','webm'=>'video/webm','ogv'=>'video/ogg','mov'=>'video/quicktime','mp3'=>'audio/mpeg','m4a'=>'audio/mp4','ogg'=>'audio/ogg','wav'=>'audio/wav',
        'pdf'=>'application/pdf','jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','gif'=>'image/gif','webp'=>'image/webp','avif'=>'image/avif'];
    public const LIMIT = 536870912;

    public static function type(string $url): string {
        return self::TYPES[strtolower(pathinfo((string)wp_parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION))] ?? '';
    }

    /** The file in this site's own uploads folder, only when it is large and a visitor may open it. */
    public static function local(array $job, string $url): ?string {
        $up = wp_get_upload_dir();
        $base = trailingslashit((string)($up['baseurl'] ?? ''));
        if (self::type($url) === '' || !empty($up['error']) || !str_starts_with($url, $base) || Url::origin($url) !== Url::origin($job['home']) || !stream_is_local($up['basedir'])) return null;
        $name = rawurldecode(preg_replace('/[?#].*$/s', '', substr($url, strlen($base))));
        if ($name === '' || preg_match('~(?:^|/)\.|[\\\\:\x00-\x1f\x7f]|//~', $name)) return null;
        $root = realpath($up['basedir']); $file = $root . '/' . $name;
        if (!$root || realpath($file) !== $file || !is_file($file) || !is_readable($file)) return null;
        $size = (int)@filesize($file);
        if ($size <= Capture::limit('asset') || $size > self::LIMIT) return null;
        // The public address must answer with this very file, so nothing private can slip in.
        $head = wp_safe_remote_head($url, ['timeout'=>6, 'sslverify'=>Net::verify($url), 'redirection'=>0, 'cookies'=>[], 'headers'=>['Accept-Encoding'=>'identity']]);
        if (is_wp_error($head) || (int)wp_remote_retrieve_response_code($head) !== 200) return null;
        $told = (int)wp_remote_retrieve_header($head, 'content-length');
        return !$told || $told === $size ? $file : null;
    }

    /** A large file on another address of the same owner is brought in as a stream. */
    public static function remote(array $job, string $url, string $to): bool {
        if (self::type($url) === '' || !Url::assetAllowed($url, $job)) return false;
        $limit = min(self::LIMIT, max(0, (int)$job['settings']['max_bytes'] - (int)$job['bytes']));
        $time = (int)ini_get('max_execution_time');
        $got = wp_safe_remote_get($url, ['timeout'=>$time > 0 ? max(8, min(60, $time - 8)) : 60, 'sslverify'=>Net::verify($url), 'redirection'=>0, 'cookies'=>[], 'stream'=>true, 'filename'=>$to, 'limit_response_size'=>$limit + 1, 'headers'=>['Accept-Encoding'=>'identity']]);
        clearstatcache(true, $to);
        $size = (int)@filesize($to);
        $told = is_wp_error($got) ? 0 : (int)wp_remote_retrieve_header($got, 'content-length');
        $ok = !is_wp_error($got) && (int)wp_remote_retrieve_response_code($got) === 200 && $size > 0 && $size <= $limit && (!$told || $told === $size)
            && !preg_match('~html|php~i', (string)wp_remote_retrieve_header($got, 'content-type'));
        if (!$ok) @unlink($to);
        return $ok;
    }
}
