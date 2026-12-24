<?php
namespace SiteMirrorWP;
defined('ABSPATH') || exit;

/**
 * v15.20.0: several public addresses are read at the same time over connections that stay open.
 * Until now every page and every file waited for the one before it.
 */
final class Net {
    /** Seconds one address may take. */
    public const PATIENCE = 20;
    /** A page of a slow server may take longer: a page that is left out is worse than a page that takes time. */
    public const PAGE = 40;

    public static function possible(): bool {
        return function_exists('curl_multi_exec') && function_exists('curl_init') && (bool)apply_filters('smwp_export_parallel', true);
    }

    private static function own(array $job, string $url): bool { return Url::origin($url) === Url::origin($job['home']); }

    /** curl's way of saying: this address, but over that machine. */
    private static function through(array $job, string $url): array {
        return !empty($job['route']) && self::own($job, $url) ? ['::' . $job['route'] . ':'] : [];
    }

    /** Calls that WordPress makes itself (the next shift, single files) take the same way. */
    public static function guide(array $job): void {
        static $route = null, $set = false;
        $route = $job['route'] ?? '';
        if ($set) return;
        $set = true;
        $origin = Url::origin($job['home']); $admin = Url::origin(admin_url('/'));
        add_action('http_api_curl', static function(&$handle, $args, $url) use (&$route, $origin, $admin) {
            if ($route !== '' && in_array(Url::origin($url), [$origin, $admin], true)) curl_setopt($handle, CURLOPT_CONNECT_TO, ['::' . $route . ':']);
        }, 20, 3);
    }

    /** Does this way lead to this very website? null = cannot be told, because the file is not there to compare. */
    private static function reaches(array $job, string $way): ?bool {
        $url = includes_url('js/wp-util.min.js?ver=' . substr(md5((string)time()), 0, 8)); $want = (string)@file_get_contents(ABSPATH . WPINC . '/js/wp-util.min.js');
        if ($want === '' || !self::own($job, $url)) return null;
        $h = curl_init($url);
        curl_setopt_array($h, [CURLOPT_RETURNTRANSFER => true, CURLOPT_NOSIGNAL => true, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 8, CURLOPT_USERAGENT => self::agent($url),
            CURLOPT_SSL_VERIFYPEER => self::verify($url), CURLOPT_SSL_VERIFYHOST => self::verify($url) ? 2 : 0, CURLOPT_CAINFO => ABSPATH . WPINC . '/certificates/ca-bundle.crt',
            CURLOPT_CONNECT_TO => $way === '' ? [] : ['::' . $way . ':']]);
        $got = curl_exec($h);
        // While all lines are silent, any answer at all means: the way is open. Only the detour must prove whose website it is.
        if ($way === '' && curl_getinfo($h, CURLINFO_RESPONSE_CODE) > 0) return true;
        return is_string($got) && curl_getinfo($h, CURLINFO_RESPONSE_CODE) === 200 && hash_equals($want, $got);
    }

    /**
     * v15.22.0: some hosts close the door when their own server knocks too often (a firewall counts connections), or
     * never let a server reach its own public address. The website is then still there on the machine itself. The answer
     * must be the very file that WordPress has on the disk; another website on that machine is not taken.
     * @return string 'open' = the usual way works again, 'route' = found another one, '' = none.
     */
    public static function detour(array &$job): string {
        $ways = [''];
        foreach ([(string)($_SERVER['SERVER_ADDR'] ?? ''), '127.0.0.1', '::1', (string)gethostbyname((string)gethostname())] as $ip) if (filter_var($ip, FILTER_VALIDATE_IP)) $ways[] = strpos($ip, ':') === false ? $ip : '[' . $ip . ']';
        foreach (array_unique($ways) as $way) {
            if (self::reaches($job, $way)) { $job['route'] = $way; return $way === '' ? 'open' : 'route'; }
        }
        return '';
    }

    /** A connection is an object since PHP 8 and a numbered resource before. */
    private static function slot($handle): int { return is_object($handle) ? spl_object_id($handle) : (int)$handle; }

    /** The site's own address is read the way WordPress calls itself, so a test certificate is no obstacle. */
    public static function verify(string $url): bool {
        $own = array_filter([wp_parse_url(home_url(), PHP_URL_HOST), wp_parse_url(site_url(), PHP_URL_HOST)]);
        return in_array(wp_parse_url($url, PHP_URL_HOST), $own, true) ? (bool)apply_filters('https_local_ssl_verify', false, $url) : true;
    }

    public static function agent(string $url): string {
        // Google sends the small modern font files only to a browser it knows.
        return wp_parse_url($url, PHP_URL_HOST) === 'fonts.googleapis.com' ? 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Safari/537.36' : 'SiteMirror-WordPress/' . SMWP_VERSION;
    }

    /**
     * @param callable $next  gives ['kind'=>'page'|'asset','url'=>…] or null when there is nothing (more) to begin now.
     * @param callable $done  gets (string $key, array $response). A failure is ['failure'=>text,'code'=>int].
     * @param callable $stop  true = give up the open requests at once (pause, cancel).
     */
    public static function pool(array $job, callable $next, callable $done, callable $stop, $lanes, float $deadline, ?callable $idle = null): void {
        $multi = curl_multi_init();
        $open = []; $spare = []; $more = true; $heard = microtime(true); $looked = false;
        try {
            while (true) {
                if ($stop()) return;
                while (count($open) < (is_int($lanes) ? $lanes : $lanes()) && microtime(true) < $deadline && ($task = $next())) {
                    if (is_array($bad = self::begin($multi, $spare, $open, $task + ['key'=>$task['url'], 'hops'=>0], $job))) $done($task['url'], $bad);
                }
                if (!$open) return;
                do { $state = curl_multi_exec($multi, $running); } while ($state === CURLM_CALL_MULTI_PERFORM);
                $some = false;
                while ($info = curl_multi_info_read($multi)) {
                    $some = true; $looked = false; $heard = microtime(true); $handle = $info['handle']; $slot = self::slot($handle);
                    $task = $open[$slot]; unset($open[$slot]);
                    $answer = self::answer($handle, (int)$info['result'], $task);
                    curl_multi_remove_handle($multi, $handle); $spare[] = $handle;
                    if (isset($answer['to'])) {
                        $task['url'] = $answer['to']; $task['hops']++;
                        $answer = $task['hops'] > 4 ? ['failure'=>'Too many redirects.', 'code'=>310]
                            : (!Capture::eligible($job, $task['kind'], $task['url'], $task['key']) ? ['failure'=>'Redirect left public export scope.', 'code'=>410] : self::begin($multi, $spare, $open, $task, $job));
                        if (!is_array($answer)) continue;
                    }
                    $done($task['key'], $answer);
                }
                // Silence on all lines: is the server only slow, or has its way to its own website been closed?
                if (!$some && !$looked && microtime(true) - $heard > 8) {
                    $looked = true;
                    if (array_filter($open, static fn($t) => self::own($job, $t['url'])) && self::reaches($job, (string)($job['route'] ?? '')) === false) {
                        foreach ($open as $task) { curl_multi_remove_handle($multi, $task['handle']); $done($task['key'], ['deaf'=>4, 'failure'=>'The server cannot reach its own website.', 'code'=>598]); }
                        $open = [];
                        return;
                    }
                }
                // The server is still busy with the pages: meanwhile files are fetched from the disk.
                if (!$some && $running && !($idle && $idle()) && curl_multi_select($multi, .2) === -1) usleep(5000);
            }
        } finally {
            foreach ($open as $task) curl_multi_remove_handle($multi, $task['handle']);
        }
    }

    /** @return array|null a failure, or null when the request is on its way. */
    private static function begin($multi, array &$spare, array &$open, array $task, array $job): ?array {
        static $hosts = [];
        $url = $task['url'];
        $host = (string)Url::origin($url);
        // The same check WordPress makes before it calls a foreign address: never an internal network.
        $hosts[$host] ??= (bool)wp_http_validate_url($host . '/');
        if (!$hosts[$host]) return ['failure'=>'This address could not be found, or it is not public.', 'code'=>410];
        $limit = Capture::limit($task['kind']);
        $args = ['timeout'=>$task['kind'] === 'page' ? self::PAGE : self::PATIENCE, 'redirection'=>0, 'sslverify'=>self::verify($url), 'cookies'=>[], 'user-agent'=>self::agent($url), 'headers'=>['Accept'=>$task['kind'] === 'page' ? 'text/html,application/xhtml+xml' : '*/*', 'Accept-Encoding'=>'identity']];
        $pass = Pass::key($job, $task['kind'], $url);
        if ($pass !== '') $args['headers']['X-Smwp-Export'] = $pass;
        $ready = has_filter('pre_http_request') ? apply_filters('pre_http_request', false, $args, $url) : false;
        if ($ready !== false) {
            // Another plugin answers for this address. Its answer goes through the ordinary way.
            try { return Capture::server($url, $job, $task['kind']); }
            catch (\RuntimeException $e) { return ['failure'=>$e->getMessage(), 'code'=>$e->getCode()]; }
        }
        $handle = array_pop($spare) ?: curl_init();
        curl_reset($handle);
        $task['head'] = new \ArrayObject(); $task['body'] = new \ArrayObject(['', 0]);
        $head = $task['head']; $body = $task['body'];
        curl_setopt_array($handle, [
            CURLOPT_URL => Pass::address($job, $task['kind'], $url), CURLOPT_HTTPGET => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_NOSIGNAL => true,
            CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_CONNECT_TO => self::through($job, $url), CURLOPT_TIMEOUT => $args['timeout'], CURLOPT_USERAGENT => $args['user-agent'],
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS, CURLOPT_SSL_VERIFYPEER => $args['sslverify'], CURLOPT_SSL_VERIFYHOST => $args['sslverify'] ? 2 : 0,
            CURLOPT_CAINFO => ABSPATH . WPINC . '/certificates/ca-bundle.crt',
            CURLOPT_HTTPHEADER => ['Accept: ' . $args['headers']['Accept'], 'Accept-Encoding: identity', 'Expect:', ...($pass !== '' ? ['X-Smwp-Export: ' . $pass] : [])],
            CURLOPT_HEADERFUNCTION => static function($h, $line) use ($head) {
                if (preg_match('~^HTTP/~i', $line)) $head->exchangeArray([]);
                elseif (str_contains($line, ':')) { [$k, $v] = explode(':', $line, 2); $k = strtolower(trim($k)); $head[$k] = array_merge($head[$k] ?? [], [trim($v)]); }
                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => static function($h, $bytes) use ($body, $limit) {
                if (strlen($body[0]) + strlen($bytes) > $limit) { $body[1] = 1; return 0; }
                $body[0] .= $bytes;
                return strlen($bytes);
            },
        ]);
        $proxy = new \WP_HTTP_Proxy();
        if ($proxy->is_enabled() && $proxy->send_through_proxy($url)) {
            curl_setopt($handle, CURLOPT_PROXY, $proxy->host()); curl_setopt($handle, CURLOPT_PROXYPORT, (int)$proxy->port());
            if ($proxy->use_authentication()) curl_setopt($handle, CURLOPT_PROXYUSERPWD, $proxy->authentication());
        }
        $task['handle'] = $handle;
        $open[self::slot($handle)] = $task;
        curl_multi_add_handle($multi, $handle);
        return null;
    }

    private static function answer($handle, int $error, array $task): array {
        $head = $task['head']; $body = $task['body'][0];
        if ($task['body'][1]) return ['failure'=>'The individual response size limit was exceeded.', 'code'=>413];
        // Not even a connection: that is no fault of this one file. Its way to its own website is closed for the server.
        // A file that lies ready gives its first byte at once; when nothing at all comes on an open line, that line is dead too.
        $deaf = $error !== CURLE_OK && (float)curl_getinfo($handle, $task['kind'] === 'page' ? CURLINFO_PRETRANSFER_TIME : CURLINFO_STARTTRANSFER_TIME) <= 0;
        if ($error !== CURLE_OK) return ['deaf'=>$deaf, 'failure'=>'WordPress could not read the public URL (' . sanitize_text_field(curl_strerror($error) ?: (string)$error) . ').', 'code'=>$error === CURLE_OPERATION_TIMEDOUT ? 408 : 598];
        $status = (int)curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $first = static fn(string $name): string => (string)(($head[$name] ?? [''])[0]);
        if (in_array($status, [301,302,303,307,308], true)) {
            $to = Url::key(Url::resolve($first('location'), $task['url']));
            return $to ? ['to'=>$to] : ['failure'=>'Invalid redirect.', 'code'=>410];
        }
        if ($status !== 200) return ['failure'=>'HTTP ' . $status . ' on a public ' . $task['kind'] . ' request.', 'code'=>$status, 'wait'=>min(120, (int)$first('retry-after'))];
        if ((int)$first('content-length') > strlen($body) && $first('content-encoding') === '') return ['failure'=>'Incomplete server response.', 'code'=>598];
        return ['url'=>$task['url'], 'body'=>$body, 'type'=>strtolower($first('content-type')), 'robots'=>implode(', ', $head['x-robots-tag'] ?? []), 'via'=>'server',
            'took'=>(float)curl_getinfo($handle, CURLINFO_TOTAL_TIME)];
    }
}
