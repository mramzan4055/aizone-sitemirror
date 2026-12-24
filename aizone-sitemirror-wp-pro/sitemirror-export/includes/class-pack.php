<?php
namespace SiteMirrorWP;
defined('ABSPATH') || exit;

/**
 * v15.20.0: the ZIP is written piece by piece. One request used to pack, read back and check everything,
 * and on a large site the host stopped it at 97 %.
 */
final class Pack {
    private static array $known = [];
    private const TEXT = '/\.(?:html?|css|js|mjs|svg|xml|txt|json)$/i';

    /** The list of files, once. */
    public static function open(array &$job): void {
        $id = $job['id']; $root = Store::file($id, 'export'); $names = []; $bytes = 0;
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->isLink()) throw new \RuntimeException('A symlink was found in the output.');
            if (!$file->isFile() || preg_match('/\.tmp-[0-9a-f]{12}$/D', $file->getFilename())) continue;
            $name = substr($file->getPathname(), strlen($root) + 1);
            if (preg_match('/\.(?:php|phtml|sql|env|sqlite|pem|key)$/i', $name) || str_contains($name, '..')) throw new \RuntimeException('An unsafe output path was rejected.');
            $names[] = $name; $bytes += $file->getSize();
        }
        sort($names, SORT_STRING);
        [$first, $p] = self::done($job, $names);
        if ($first) $names = array_merge($first, array_values(array_diff($names, $first)));
        if (count($names) > 65000 || $bytes > 4100000000) throw new \RuntimeException('This website is larger than one ZIP can hold (4 GB). Export it in parts with “Choose pages”.');
        $free = @disk_free_space(Store::dir($id));
        if (is_float($free) && $free + ($p['at'] ?? 0) < $bytes + 64 * 1024 * 1024) throw new \RuntimeException('Not enough free space to safely create the ZIP. Delete an older generated export or reduce the size budget.');
        Store::write($id, 'pack.list', implode("\n", $names));
        self::$known = [];
        if (!$first) { Store::write($id, 'frontend.zip.part', ''); Store::write($id, 'pack.index', ''); }
        $job['pack'] = ['n'=>count($names), 'bytes'=>$bytes] + ($p ?: []) + ['i'=>0, 'at'=>0, 'index'=>0, 'checked'=>0, 'look'=>0, 'pos'=>0];
    }

    /** v15.25.0: pictures, fonts and videos do not change any more while the pages are written. The helper packs them now. */
    public static function ahead(array &$job): void {
        $id = $job['id']; unset($job['ahead']);
        if (Helper::busy($id, 'pack')) return;
        $names = [];
        foreach ($job['assets'] as $a) if ($a['status'] === 'done' && ($a['kind'] ?? '') === 'binary' && !preg_match(self::TEXT, $a['path']) && !str_contains($a['path'], '..')) $names[$a['path']] = 1;
        if (count($names) < 40) return;
        $names = array_map('strval', array_keys($names)); sort($names, SORT_STRING);
        @unlink(Store::file($id, 'pack.stop'));
        Store::write($id, 'ahead.list', implode("\n", $names)); Store::write($id, 'frontend.zip.part', ''); Store::write($id, 'pack.index', '');
        Store::write($id, 'ahead.json', wp_json_encode(['n'=>count($names), 'i'=>0, 'at'=>0, 'index'=>0, 'checked'=>0, 'look'=>0, 'pos'=>0, 'made'=>(int)$job['created_at']]));
        $job['ahead'] = 1;
    }

    /** The helper: packs, and reads back what it packed, until the export wants to go on by itself. */
    public static function help(string $id, float $end, callable $gone): void {
        $file = Store::file($id, 'ahead.json'); $wanted = Store::file($id, 'pack.stop');
        $p = json_decode((string)@file_get_contents($file), true);
        if (!is_array($p) || is_file($wanted)) return;
        $job = ['id'=>$id, 'created_at'=>$p['made'], 'pack'=>$p];
        self::$known[$id] = explode("\n", (string)file_get_contents(Store::file($id, 'ahead.list')));
        $stop = static function() use ($gone, $wanted): bool { clearstatcache(true, $wanted); return $gone() || is_file($wanted); };
        $note = static function(array $job) use ($file): void { if (is_dir(dirname($file)) && @file_put_contents($file . '.new', wp_json_encode($job['pack'])) && !@rename($file . '.new', $file)) @unlink($file . '.new'); };
        if (self::add($job, $end, $stop, $note)) self::check($job, $end, $stop, $note);
        $note($job);
    }

    /** What the helper has finished. @return array{0:string[],1:?array} */
    private static function done(array &$job, array $names): array {
        $id = $job['id']; $none = [[], null];
        if (empty($job['ahead'])) return $none;
        unset($job['ahead']);
        Store::write($id, 'pack.stop', '1');
        $lock = @fopen(Store::file($id, 'help.pack.lock'), 'c'); $free = false;
        for ($t = microtime(true) + 6; $lock && !($free = flock($lock, LOCK_EX | LOCK_NB)) && microtime(true) < $t;) usleep(20000);
        try {
            if (!$free) return $none;
            $p = json_decode((string)@file_get_contents(Store::file($id, 'ahead.json')), true);
            $first = explode("\n", (string)@file_get_contents(Store::file($id, 'ahead.list')));
            if (!is_array($p) || empty($p['i']) || $p['n'] !== count($first) || array_diff($first, $names)) return $none;
            unset($p['n'], $p['made']);
            return [$first, $p];
        } finally {
            foreach (['ahead.json','ahead.list'] as $f) @unlink(Store::file($id, $f));
            if ($free) flock($lock, LOCK_UN);
            if ($lock) fclose($lock);
        }
    }

    private static function names(string $id): array {
        return self::$known[$id] ??= explode("\n", (string)file_get_contents(Store::file($id, 'pack.list')));
    }

    /** @return bool true = every file is in. */
    public static function add(array &$job, float $deadline, callable $stop, ?callable $note = null): bool {
        $id = $job['id']; $names = self::names($id); $p =& $job['pack'];
        if ($p['i'] >= $p['n']) return true;
        $zip = fopen(Store::file($id, 'frontend.zip.part'), 'r+b'); $index = fopen(Store::file($id, 'pack.index'), 'r+b');
        if (!$zip || !$index) throw new \RuntimeException('Could not create the ZIP.');
        try {
            // A worker that was stopped in the middle left half a file behind: continue from the last saved one.
            foreach ([[$zip, $p['at']], [$index, $p['index']]] as [$h, $at]) if (!ftruncate($h, $at) || fseek($h, $at) !== 0) throw new \RuntimeException('Could not continue the ZIP.');
            $put = static function($h, string $bytes): void { if (fwrite($h, $bytes) !== strlen($bytes)) throw new \RuntimeException('Not enough free disk space to write export content safely.'); };
            while ($p['i'] < $p['n'] && microtime(true) < $deadline && !$stop()) {
                $name = $names[$p['i']]; $path = Store::file($id, 'export/' . $name); clearstatcache(true, $path); $size = @filesize($path);
                if ($size === false) throw new \RuntimeException('Could not add a file to the ZIP.');
                $method = 0; $body = null; $kept = $size;
                if ($size < 16777216) {
                    $body = file_get_contents($path);
                    if ($body === false || strlen($body) !== $size) throw new \RuntimeException('Could not add a file to the ZIP.');
                    $crc = crc32($body);
                    if ($size > 60 && preg_match(self::TEXT, $name) && ($small = gzdeflate($body, 3)) !== false && strlen($small) < $size) { $body = $small; $method = 8; $kept = strlen($small); }
                } else $crc = hexdec(hash_file('crc32b', $path));
                $t = getdate((int)$job['created_at']);
                $common = pack('vvvvVVV', 0x0800, $method, ($t['hours'] << 11) | ($t['minutes'] << 5) | ($t['seconds'] >> 1), (max(0, $t['year'] - 1980) << 9) | ($t['mon'] << 5) | $t['mday'], $crc, $kept, $size) . pack('v', strlen($name));
                $put($zip, "PK\x03\x04" . pack('v', 20) . $common . pack('v', 0) . $name);
                if ($body !== null) $put($zip, $body);
                else {
                    $in = fopen($path, 'rb'); $sent = $in ? stream_copy_to_stream($in, $zip) : 0; if ($in) fclose($in);
                    if ($sent !== $size) throw new \RuntimeException('Not enough free disk space to write export content safely.');
                }
                $row = "PK\x01\x02" . pack('vv', 0x0314, 20) . $common . pack('vvvvVV', 0, 0, 0, 0, 0100644 << 16, $p['at']) . $name;
                $put($index, $row);
                $p['index'] += strlen($row); $p['at'] += 30 + strlen($name) + $kept; $p['i']++;
                if ($p['i'] % 50 === 0) { fflush($zip); fflush($index); if ($note) $note($job); else Exporter::keep($job); }
            }
            if (!fflush($zip) || !fflush($index)) throw new \RuntimeException('Not enough free disk space to write export content safely.');
            if ($p['i'] < $p['n']) return false;
            if ($note) return true;
            rewind($index);
            if (stream_copy_to_stream($index, $zip) !== $p['index']) throw new \RuntimeException('Could not finalize the ZIP.');
            $put($zip, "PK\x05\x06" . pack('vvvvVVv', 0, 0, $p['n'], $p['n'], $p['index'], $p['at'], 0));
            return true;
        } finally { fclose($zip); fclose($index); }
    }

    /** The finished file; under its last name when a worker was stopped right after giving it that name. */
    public static function file(array $job): string {
        $part = Store::file($job['id'], 'frontend.zip.part'); $last = Store::file($job['id'], 'frontend.zip');
        clearstatcache();
        return !is_file($part) && is_file($last) && filesize($last) === $job['pack']['at'] + $job['pack']['index'] + 22 ? $last : $part;
    }

    /**
     * Every file is read back out of the ZIP and compared. @return bool true = all of them.
     * v15.23.0: in one go from front to back. PHP's own reader opens the whole archive again for each file, which took
     * minutes with some thousand pictures.
     */
    public static function check(array &$job, float $deadline, callable $stop, ?callable $note = null): bool {
        $id = $job['id']; $p =& $job['pack']; $file = $note ? Store::file($id, 'frontend.zip.part') : self::file($job); $list = Store::file($id, 'pack.index');
        if (!$note && empty($p['open'])) {
            $zip = new \ZipArchive();
            if ($zip->open($file, \ZipArchive::CHECKCONS) !== true || $zip->numFiles !== $p['n']) throw new \RuntimeException('ZIP verification failed.');
            foreach ($job['pages'] as $page) if ($page['status'] === 'done' && $zip->locateName($page['path']) === false) { $zip->close(); throw new \RuntimeException('A page is missing in the ZIP.'); }
            $zip->close();
            if (!isset($p['look']) || !$p['checked']) $p['checked'] = $p['look'] = $p['pos'] = 0;
        }
        $in = fopen($file, 'rb'); $index = fopen($list, 'rb');
        if (!$in || !$index) throw new \RuntimeException('ZIP verification failed.');
        $bad = static function(): void { throw new \RuntimeException('ZIP integrity check failed. Create a new export.'); };
        try {
            // The table of contents in the ZIP is the one that was written down while packing.
            if (!$note && empty($p['open']) && (fseek($in, $p['at']) !== 0 || filesize($list) !== $p['index'] || stream_get_contents($in, $p['index']) !== stream_get_contents($index))) $bad();
            if (!$note) $p['open'] = 1;
            if (fseek($index, $p['look']) !== 0 || fseek($in, $p['pos']) !== 0) $bad();
            while ($p['checked'] < $p['n'] && microtime(true) < $deadline && !$stop()) {
                $row = (string)fread($index, 46);
                if (strlen($row) !== 46 || substr($row, 0, 4) !== "PK\x01\x02") $bad();
                $e = unpack('vmethod/Vtime/Vcrc/Vkept/Vsize/vname', substr($row, 10, 20)); $at = unpack('V', substr($row, 42, 4))[1];
                $name = (string)fread($index, $e['name']); $head = (string)fread($in, 30 + $e['name']);
                if ($at !== $p['pos'] || substr($head, 0, 4) !== "PK\x03\x04" || substr($head, 6, 22) !== substr($row, 8, 22) || substr($head, 30) !== $name) $bad();
                $crc = hash_init('crc32b'); $size = 0; $left = $e['kept'];
                $out = $e['method'] === 8 ? inflate_init(ZLIB_ENCODING_RAW) : null;
                while ($left > 0) {
                    $bytes = fread($in, min($left, 1048576));
                    if ($bytes === false || $bytes === '') $bad();
                    $left -= strlen($bytes);
                    if ($out) { $bytes = inflate_add($out, $bytes, $left > 0 ? ZLIB_SYNC_FLUSH : ZLIB_FINISH); if ($bytes === false) $bad(); }
                    $size += strlen($bytes); hash_update($crc, $bytes);
                    if ($left > 0) $stop();
                }
                if ($size !== $e['size'] || hash_final($crc) !== sprintf('%08x', $e['crc'])) $bad();
                $p['checked']++; $p['look'] += 46 + $e['name']; $p['pos'] += 30 + $e['name'] + $e['kept'];
                if ($p['checked'] % 50 === 0) { if ($note) $note($job); else Exporter::keep($job); }
            }
        } finally { fclose($in); fclose($index); }
        return $p['checked'] >= $p['n'];
    }

    public static function close(array &$job): int {
        $id = $job['id']; $n = (int)$job['pack']['n'];
        $file = self::file($job); $last = Store::file($id, 'frontend.zip');
        if ($file !== $last && !rename($file, $last)) throw new \RuntimeException('Could not commit the ZIP.');
        unset($job['pack']);
        return $n;
    }
}
