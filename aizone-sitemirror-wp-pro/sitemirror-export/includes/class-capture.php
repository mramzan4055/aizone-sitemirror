<?php
namespace SiteMirrorWP;
defined('ABSPATH') || exit;

/** Network boundary. Only a scheduled public URL can be supplied by the browser. */
final class Capture {
    public const BLOCK = 262144;
    public static function limit(string $kind): int {
        return ($kind === 'page' ? 4 : 12) * 1048576;
    }

    public static function eligible(array $job, string $kind, string $url, string $from = ''): bool {
        if ($kind === 'asset') {
            // A copied picture may move to another address of its website, as long as it is still a picture.
            if ($from !== '' && isset($job['outside'][$from]) && Outside::wanted($url, $job['assets'][$from]['hint'] ?? '', $job)) $job['outside'][$url] = 1;
            return Url::assetAllowed($url, $job);
        }
        if (!Url::publicPage($url, $job['home'])) return false;
        $id = (int)($job['pages'][$url]['discovery_meta']['post_id'] ?? 0);
        if (!$id) $id = (int)url_to_postid($url);
        return !$id || Discovery::publicPost($id);
    }

    public static function browserAllowed(array $job, string $url): bool {
        return !empty($job['owner']) && ($job['settings']['capture'] ?? 'server') !== 'server'
            && Url::origin($url) === Url::origin($job['home'])
            && Url::origin($url) === Url::origin(admin_url('/'));
    }

    /** Only consider raster images inside this site's own uploads tree. Never expose the path or a local checksum. */
    private static function imageRelative(string $url, array $upload): string {
        if (empty($upload['baseurl']) || empty($upload['basedir']) || !empty($upload['error'])) return '';
        $base = trailingslashit($upload['baseurl']);
        if (!str_starts_with($url, $base)) return '';
        $encoded = explode('?', substr($url, strlen($base)), 2)[0];
        if (preg_match('~%(?:00|25|2f|5c)~i', $encoded)) return '';
        $path = rawurldecode($encoded);
        if (!preg_match('~\.(?:jpe?g|png|gif|avif|webp)$~iD', $path)
            || preg_match('~(?:^|/)(?:\.|/)|[\\\\:\x00-\x1f\x7f]~', $path)) return '';
        return $path;
    }

    private static function ticket(string $kind, string $url, array $job): array {
        $task = ['token'=>bin2hex(random_bytes(16)), 'kind'=>$kind, 'url'=>$url,
            'limit'=>self::limit($kind), 'block'=>self::BLOCK, 'offset'=>0];
        if (($pass = Pass::key($job, $kind, $url)) !== '') $task['pass'] = $pass;
        if (($ask = Pass::address($job, $kind, $url)) !== $url) $task['ask'] = $ask;
        if ($kind === 'asset' && self::imageRelative($url, wp_get_upload_dir()) !== '') $task['compare'] = true;
        return $task;
    }

    /** Match the actual anonymous browser response. A transformed, missing or changed image uses the regular upload. */
    private static function matchImage(array $job, array $task, array $data): ?array {
        $url = $task['url'];
        $sha = $data['digest'] ?? '';
        $size = $data['size'] ?? 0;
        $type = strtolower(trim(explode(';', (string)($data['type'] ?? ''))[0]));
        if (empty($task['compare']) || $task['kind'] !== 'asset' || $task['offset'] !== 0
            || !self::browserAllowed($job,$url) || !self::eligible($job,'asset',$url)
            || !is_string($sha) || !preg_match('/^[a-f0-9]{64}$/D',$sha)
            || !is_int($size) || $size < 1 || $size > self::limit('asset')
            || !in_array($type,['image/jpeg','image/png','image/gif','image/webp','image/avif'],true)) return null;
        $up = wp_get_upload_dir();
        $relative = self::imageRelative($url, $up);
        if ($relative === '' || !stream_is_local($up['basedir'])) return null;
        $root = realpath($up['basedir']);
        if (!$root || $root === DIRECTORY_SEPARATOR) return null;
        $file = $root . DIRECTORY_SEPARATOR . $relative;
        if (realpath($file) !== $file || !is_file($file) || !is_readable($file) || @filesize($file) !== $size) return null;
        $body = @file_get_contents($file,false,null,0,$size+1);
        if (!is_string($body) || strlen($body) !== $size || !hash_equals(hash('sha256',$body),$sha)) return null;
        return ['url'=>$url,'type'=>$type,'via'=>'verified_upload','body'=>$body,'robots'=>''];
    }

    /** A denied loopback cannot be fixed by repeatedly sending it. */
    public static function fetch(array &$job, string $kind, string $url, ?LocalAssets $local = null): ?array {
        if (!self::eligible($job, $kind, $url)) throw new \RuntimeException('Outside public export scope or no longer published.', 410);
        if ($kind==='asset' && $local) {
            $file=$local->read($job,$url) ?? $local->known($job,$url);
            if ($file!==null) return $file;
        }
        $allowed = self::browserAllowed($job, $url);
        $useBrowser = $allowed && ($job['settings']['capture'] === 'browser' || !empty($job['browser_preferred'][$kind]));
        if (!$useBrowser) {
            try {
                return self::server($url, $job, $kind);
            } catch (\RuntimeException $e) {
                if (!$allowed || !Runner::watched($job['id']) || !in_array($e->getCode(), Exporter::BLOCKED, true)) throw $e;
                $job['recovery_reason'][$kind] = $e->getMessage();
            }
        }
        // Only an open tab can go on from here, and an export never waits for one that is closed.
        if (!Runner::watched($job['id']) && $job['settings']['capture'] !== 'browser') throw new \RuntimeException($job['recovery_reason'][$kind] ?? 'The server could not read this public address.', 598);
        $job['browser_request'] = self::ticket($kind, $url, $job);
        // Issue a few additional tasks, only after one successful public capture.
        $group = $kind === 'page' ? 'pages' : 'assets';
        $pos = (int)($job['next'][$group] ?? 0);
        $queue = $job['queue'][$group] ?? [];
        if (!empty($job['browser_preferred'][$kind]) && ($queue[$pos] ?? '') === $url) {
            for ($i=1; $i<=7; $i++) {
                $next = $queue[$pos+$i] ?? '';
                if (!$next || ($job[$group][$next]['status'] ?? '') !== 'pending'
                    || !self::browserAllowed($job,$next) || !self::eligible($job,$kind,$next)
                    || ($local && ($local->candidate($job,$next) || $local->known($job,$next)))) break;
                $job['browser_request']['more'][] = self::ticket($kind, $next, $job);
            }
        }
        return null;
    }

    public static function server(string $url, array $job, string $kind): array {
        $limit = self::limit($kind);
        $deadline = microtime(true) + Net::PATIENCE;
        for ($redirect = 0; $redirect <= 4; $redirect++) {
            $remaining = $deadline - microtime(true);
            if ($remaining <= 0) throw new \RuntimeException('The server request timed out.', 408);
            if ($redirect && !self::eligible($job, $kind, $url)) throw new \RuntimeException('Redirect left public export scope.', 410);
            $pass = Pass::key($job, $kind, $url);
            $response = wp_safe_remote_get(Pass::address($job, $kind, $url), [
                'timeout' => $remaining, 'redirection' => 0, 'sslverify' => Net::verify($url),
                'cookies' => [], 'headers' => ['Accept' => $kind === 'page' ? 'text/html,application/xhtml+xml' : '*/*', 'Accept-Encoding' => 'identity'] + ($pass !== '' ? ['X-Smwp-Export' => $pass] : []),
                'user-agent' => Net::agent($url),
                'limit_response_size' => $limit + 1,
            ]);
            if (is_wp_error($response)) throw new \RuntimeException('WordPress could not read the public URL (' . sanitize_key($response->get_error_code()) . ').', 598);
            $status = (int)wp_remote_retrieve_response_code($response);
            if (in_array($status, [301, 302, 303, 307, 308], true)) {
                $url = Url::key(Url::resolve((string)wp_remote_retrieve_header($response, 'location'), $url));
                if (!$url) throw new \RuntimeException('Invalid redirect.', 410);
                continue;
            }
            if ($status !== 200) throw new \RuntimeException('HTTP ' . $status . ' on a public ' . $kind . ' request.', $status);
            $body = wp_remote_retrieve_body($response);
            if (strlen($body) > $limit) throw new \RuntimeException('The individual response size limit was exceeded.', 413);
            $declared = (int)wp_remote_retrieve_header($response, 'content-length');
            if ($declared > strlen($body) && !wp_remote_retrieve_header($response, 'content-encoding')) throw new \RuntimeException('Incomplete server response.', 598);
            $headers = wp_remote_retrieve_headers($response);
            $robots = is_object($headers) && method_exists($headers, 'getValues') ? $headers->getValues('x-robots-tag') : (array)wp_remote_retrieve_header($response, 'x-robots-tag');
            return ['url' => $url, 'body' => $body, 'type' => strtolower((string)wp_remote_retrieve_header($response, 'content-type')),
                'robots' => implode(', ', (array)$robots), 'via' => 'server'];
        }
        throw new \RuntimeException('Too many redirects.', 310);
    }

    /** The browser sends bytes, never an arbitrary file name, site, redirect or local path. */
    public static function receive(array &$job, array $data): ?array {
        $task = $job['browser_request'] ?? null;
        if (!$task || !self::owns($job)) throw new \RuntimeException('Resume this job with the administrator account that started it.');
        if (!is_string($data['token'] ?? null) || !hash_equals($task['token'], $data['token'])) throw new \RuntimeException('Capture already advanced. Resume the current job.');
        $path = Store::file($job['id'], 'capture.part');
        if (isset($data['failure'])) {
            $code = (int)$data['failure'];
            $reason = $code >= 100 && $code < 600 ? 'HTTP ' . $code : 'The browser could not read this public URL or it redirected';
            @unlink($path);
            unset($job['browser_request']);
            return ['failure' => $reason . ' during anonymous browser capture.', 'code' => $code];
        }
        if (isset($data['digest'])) {
            $matched = self::matchImage($job,$task,$data);
            if (!$matched) {
                // Same token, no position change. The client still has the original anonymous bytes.
                unset($job['browser_request']['compare']);
                return null;
            }
            @unlink($path);
            unset($job['browser_request']);
            return $matched;
        }
        if (isset($data['gz'])) {
            // A whole page, made small by the browser for a slow home line.
            $small = is_string($data['gz']) && strlen($data['gz']) <= 4 * (int)ceil(self::BLOCK / 3) ? base64_decode($data['gz'], true) : false;
            $size = is_int($data['size'] ?? null) ? $data['size'] : 0;
            $body = $small !== false && $size > 0 && $size <= $task['limit'] ? @gzdecode($small, $size + 1) : false;
            if (!is_string($body) || strlen($body) !== $size) throw new \RuntimeException('Invalid capture block or size.');
            @unlink($path);
            unset($job['browser_request']);
            if ($size + $job['bytes'] > $job['settings']['max_bytes']) return ['failure' => 'Export size budget reached. Increase the budget or select fewer pages.', 'code' => 507];
            if (!self::eligible($job, $task['kind'], $task['url'])) return ['failure'=>'This content is no longer public.', 'code'=>410];
            return ['url'=>$task['url'], 'body'=>$body, 'type'=>strtolower(substr(sanitize_text_field((string)($data['type'] ?? '')), 0, 180)),
                'robots'=>substr(sanitize_text_field((string)($data['robots'] ?? '')), 0, 1024), 'via'=>'browser'];
        }
        $offset = $data['offset'] ?? -1;
        $chunk = $data['data'] ?? '';
        if (!is_int($offset) || ($offset !== $task['offset'] && $offset !== 0) || !is_string($chunk) || strlen($chunk) > 4 * (int)ceil(self::BLOCK / 3)) {
            throw new \RuntimeException('Unexpected capture position. Resume this job.');
        }
        $buf = base64_decode($chunk, true);
        $last = ($data['last'] ?? null) === true;
        if ($buf === false || strlen($buf) > self::BLOCK || (!$last && strlen($buf) !== self::BLOCK) || $offset + strlen($buf) > $task['limit']) {
            throw new \RuntimeException('Invalid capture block or size.');
        }
        if ($offset + strlen($buf) + $job['bytes'] > $job['settings']['max_bytes']) {
            @unlink($path);
            unset($job['browser_request']);
            return ['failure' => 'Export size budget reached. Increase the budget or select fewer pages.', 'code' => 507];
        }
        if ($offset && (!is_file($path) || @filesize($path) !== $offset)) {
            $job['browser_request']['offset'] = 0;
            return null;
        }
        $handle = @fopen($path, $offset === 0 ? 'wb' : 'r+b');
        if (!$handle) throw new \RuntimeException('Unable to open a private capture file.');
        try {
            if (fseek($handle, $offset) !== 0 || fwrite($handle, $buf) !== strlen($buf) || !ftruncate($handle, $offset + strlen($buf))) throw new \RuntimeException('Could not save the capture block.');
        } finally { fclose($handle); }
        clearstatcache(true,$path);
        $job['browser_request']['offset'] = $offset + strlen($buf);
        if (!$last) return null;
        $body = file_get_contents($path);
        @unlink($path);
        unset($job['browser_request']);
        if ($body === false || strlen($body) !== $offset + strlen($buf)) return ['failure'=>'The browser response was incomplete.', 'code'=>422];
        if (!self::eligible($job, $task['kind'], $task['url'])) return ['failure'=>'This content is no longer public.', 'code'=>410];
        return ['url'=>$task['url'], 'body'=>$body, 'type'=>strtolower(substr(sanitize_text_field((string)($data['type'] ?? '')), 0, 180)),
            'robots'=>substr(sanitize_text_field((string)($data['robots'] ?? '')), 0, 1024), 'via'=>'browser'];
    }

    public static function owns(array $job): bool {
        return !empty($job['owner']) && (int)$job['owner'] === get_current_user_id() && current_user_can('manage_options') && current_user_can('unfiltered_html');
    }

    public static function validate(array $response, string $kind, bool $open = false): void {
        $body = $response['body'];
        if ($body === '' || strlen($body) > self::limit($kind)) throw new \RuntimeException('Empty or oversized response.', 413);
        $type = $response['type'];
        if (preg_match('~^\s*<\?(?:php|=)|^\s*(?:<!doctype\s+html|<html\b)~i', substr($body, 0, 512)) && $kind === 'asset') throw new \RuntimeException('The asset returned a document.', 422);
        if ($kind === 'page') {
            if (!preg_match('~^(?:text/html|application/xhtml\+xml)(?:;|$)~i', $type) || !preg_match('/<(?:html|body|!doctype)\b/i', $body)) throw new \RuntimeException('This URL did not return HTML.', 422);
            if (preg_match('~<title[^>]*>\s*(?:Just a moment|Attention Required|Access Denied|403 Forbidden|Verify you are human)|/cdn-cgi/challenge-platform/[^"\' ]*/orchestrate/|id=["\']challenge-form["\']~i', $body)) throw new \RuntimeException('The host returned an access challenge instead of a page.', 403);
            if (preg_match('~\bid\s*=\s*["\']wpadminbar["\']|<body\b[^>]*\bclass=["\'][^"\']*\blogged-in\b|<form\b[^>]*\bid=["\']loginform["\'][^>]*\baction=["\'][^"\']*wp-login\.php~i', $body)) throw new \RuntimeException('A private, logged-in or password screen was excluded.', 401);
            // v15.24.0: a blog page that only lists a protected post is not protected itself. Where WordPress knows the
            // page, its own state has been checked already.
            if (!$open && preg_match('~\bname\s*=\s*["\']post_password["\']|\bclass\s*=\s*["\'][^"\']*\bpost-password-required\b~i', $body)) throw new \RuntimeException('A private, logged-in or password screen was excluded.', 401);
        } elseif (preg_match('~html|php|x-sh|x-executable~i', $type)) throw new \RuntimeException('The asset returned an unsupported content type.', 422);
    }
}
