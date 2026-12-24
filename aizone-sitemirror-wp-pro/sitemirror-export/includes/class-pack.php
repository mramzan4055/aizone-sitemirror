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
        if (count($names) > 65000 || $bytes > 4100000000) throw new \RuntimeException('This website is larger than one ZIP can hold (4 GB). Export it in parts with “Choose pages”.');
        $free = @disk_free_space(Store::dir($id));
        if (is_float($free) && $free < $bytes + 64 * 1024 * 1024) throw new \RuntimeException('Not enough free space to safely create the ZIP. Delete an older generated export or reduce the size budget.');
        Store::write($id, 'pack.list', implode("\n", $names));
        self::$known = [];
        Store::write($id, 'frontend.zip.part', ''); Store::write($id, 'pack.index', '');
        $job['pack'] = ['n'=>count($names), 'i'=>0, 'at'=>0, 'index'=>0, 'checked'=>0];
    }

    private static function names(string $id): array {
        return self::$known[$id] ??= explode("\n", (string)file_get_contents(Store::file($id, 'pack.list')));
    }

    /** @return bool true = every file is in. */
    public static function add(array &$job, float $deadline, callable $stop): bool {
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
            }
            if (!fflush($zip) || !fflush($index)) throw new \RuntimeException('Not enough free disk space to write export content safely.');
            if ($p['i'] < $p['n']) return false;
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

    /** Every file is read back out of the ZIP and compared. @return bool true = all of them. */
    public static function check(array &$job, float $deadline, callable $stop): bool {
        $p =& $job['pack']; $zip = new \ZipArchive();
        if ($zip->open(self::file($job), $p['checked'] ? 0 : \ZipArchive::CHECKCONS) !== true || $zip->numFiles !== $p['n']) throw new \RuntimeException('ZIP verification failed.');
        try {
            if (!$p['checked']) foreach ($job['pages'] as $page) if ($page['status'] === 'done' && $zip->locateName($page['path']) === false) throw new \RuntimeException('A page is missing in the ZIP.');
            while ($p['checked'] < $p['n'] && microtime(true) < $deadline && !$stop()) {
                $entry = $zip->statIndex($p['checked']);
                $stream = $entry ? $zip->getStream($entry['name']) : false;
                if (!$stream) throw new \RuntimeException('A ZIP entry could not be read. Recreate the export.');
                $crc = hash_init('crc32b'); $read = hash_update_stream($crc, $stream); fclose($stream);
                if ($read !== (int)$entry['size'] || sprintf('%08x', $entry['crc'] & 0xffffffff) !== hash_final($crc)) throw new \RuntimeException('ZIP integrity check failed. Create a new export.');
                $p['checked']++;
            }
        } finally { $zip->close(); }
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
