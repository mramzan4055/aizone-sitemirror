<?php
namespace SiteMirrorWP;
defined('ABSPATH') || exit;

/** New independent workspace: frozen unselected HTML, fresh selected HTML and shared assets. */
final class Revision {
    public static function prepare(array &$job, string $parentId, array $selected): void {
        $lock = Store::lock($parentId);
        if (!$lock) throw new \RuntimeException('The previous export is busy. Try again.');
        try {
            $parent = Store::get($parentId);
            if (!in_array($parent['status'], ['ready', 'ready_with_warnings', 'ready_incomplete'], true)) throw new \RuntimeException('Repair requires a finished export.');
            if ($parent['home'] !== $job['home']) throw new \RuntimeException('The source website URL changed. Create a fresh export.');
            if (!$selected || count($selected) > 500) throw new \RuntimeException('Choose at least one captured page to repair.');
            $selected = array_values(array_unique($selected));
            foreach ($selected as $url) if (!is_string($url) || !isset($parent['pages'][$url])) throw new \RuntimeException('Repair pages must belong to the previous export.');
            $job['pages'] = []; $job['aliases'] = $parent['aliases'] ?? [];
            // Repair freezes the existing route inventory; it cannot recover
            // routes omitted by a previous page limit without a fresh full job.
            $job['limits'] = $parent['limits'] ?? [];
            if (!empty(($parent['limits'] ?? [])['page_limit'])) $job['limits']['page_limit'] = true;
            $job['revision'] = ['parent_id' => $parentId, 'selected_pages' => $selected, 'parent_archive_sha256' => hash_file('sha256', Store::file($parentId, 'frontend.zip')), 'parent_records' => ['pages' => [], 'assets' => []]];
            $job['freeze_routes'] = true;
            $plan = Discovery::plan($job['settings']);
            $current = array_flip(array_column($plan['start'], 'url')) + $plan['linked'];
            foreach ($parent['pages'] as $url => $page) {
                if (!isset($current[$url]) && ($page['discovery_meta']['type'] ?? '') !== 'pager') { $job['skipped'][] = ['url'=>$url,'reason'=>'removed_from_inventory']; continue; }
                $post = url_to_postid($url);
                // Re-check visibility now; do not copy a formerly public post made private.
                if ($post && !Discovery::publicPost($post)) {
                    Exporter::warning($job, 'A formerly public page is now private or protected and was excluded: ' . $url);
                    continue;
                }
                if (!Url::publicPage($url, $job['home'])) continue;
                $job['revision']['parent_records']['pages'][$url] = ['source_sha256' => $page['source_sha256'] ?? self::hash($parentId, 'raw/pages/' . hash('sha256', $url) . '.html'), 'export_sha256' => $page['export_sha256'] ?? self::hash($parentId, 'export/' . $page['path'])];
                if (in_array($url, $selected, true) || $page['status'] !== 'done') {
                    $job['pages'][$url] = ['url' => $url, 'path' => $page['path'], 'status' => 'pending', 'attempts' => 0, 'capture' => 'live', 'discovery_meta' => $page['discovery_meta'] ?? []];
                    continue;
                }
                $relative = 'raw/pages/' . hash('sha256', $url) . '.html';
                $bytes = file_get_contents(Store::file($parentId, $relative));
                if ($bytes === false) throw new \RuntimeException('A saved page is missing. Create a fresh export.');
                if ($job['bytes'] + strlen($bytes) > $job['settings']['max_bytes']) throw new \RuntimeException('The saved pages exceed the export budget.');
                Store::write($job['id'], $relative, $bytes);
                $job['bytes'] += strlen($bytes);
                $page['source_sha256'] = hash('sha256', $bytes); $page['capture'] = 'frozen'; $page['needs_scan'] = true; $page['attempts'] = 0; unset($page['error']);
                $job['pages'][$url] = $page;
            }
            $job['lookup'] = array_intersect($parent['lookup'] ?? [], array_keys($job['pages']));
            foreach ($parent['assets'] as $url => $asset) $job['revision']['parent_records']['assets'][$url] = ['source_sha256' => $asset['source_sha256'] ?? self::hash($parentId, 'raw/assets/' . hash('sha256', $url)), 'export_sha256' => $asset['export_sha256'] ?? self::hash($parentId, 'export/' . $asset['path'])];
            if (!$job['pages']) throw new \RuntimeException('No currently public pages remain in the export.');
            // Saved HTML is scanned in bounded worker ticks, not the create request.
        } finally { flock($lock, LOCK_UN); fclose($lock); }
    }

    private static function hash(string $id, string $relative): string {
        $file = Store::file($id, $relative);
        return is_file($file) ? hash_file('sha256', $file) : '';
    }

    public static function compare(array $job): ?array {
        if (!isset($job['revision'])) return null;
        $changes = [];
        foreach (['pages', 'assets'] as $kind) {
            $before = $job['revision']['parent_records'][$kind];
            $after = $job[$kind];
            $rows = [];
            foreach (array_unique(array_merge(array_keys($before), array_keys($after))) as $url) {
                $old = $before[$url] ?? null; $new = $after[$url] ?? null;
                $source = $new['source_sha256'] ?? '';
                $export = $new['export_sha256'] ?? '';
                $status = !$new ? 'removed' : ($new['status'] !== 'done' ? 'failed' : (!$old ? 'added' : (($old['export_sha256'] ?? '') !== $export ? 'changed' : 'unchanged')));
                $rows[] = ['url' => $url, 'status' => $status, 'source_changed' => $old ? ($old['source_sha256'] ?? '') !== $source : null, 'before_sha256' => $old['export_sha256'] ?? '', 'after_sha256' => $export, 'capture' => $new['capture'] ?? ($kind === 'assets' ? 'live' : null)];
            }
            $changes[$kind] = $rows;
        }
        return ['parent_id' => $job['revision']['parent_id'], 'parent_archive_sha256' => $job['revision']['parent_archive_sha256'], 'selected_pages' => $job['revision']['selected_pages'], 'comparison' => 'byte_hashes_not_visual_diff', 'shared_assets' => 'refetched_for_all_pages', 'changes' => $changes];
    }
}
