<?php
namespace SiteMirrorWP;
defined('ABSPATH') || exit;

final class Recovery {
    private const STAGES=['pages','scan_frozen','assets','pictures','rewrite_assets','rewrite_pages','zip','pack','check'];

    public static function owner(array $job): bool {
        return Store::compatible($job) && !empty($job['owner']) && (int)$job['owner']===get_current_user_id() && current_user_can('manage_options');
    }

    public static function requestStop(string $id, bool $pause): array {
        $job=Store::get($id);
        if (!self::owner($job)) throw new \RuntimeException('Use the administrator account that started this export.');
        if (in_array($job['status'],['queued','running'],true)) Store::write($id,'cancel',$pause?'pause':'cancel');
        return Exporter::tick($id);
    }

    /** Called with the job lock. A partial upload is not a completed file. */
    public static function checkpoint(array &$job): void {
        $id=$job['id'];
        $job['resume_stage']=$job['stage'];
        $job['status']=$job['stage']=@file_get_contents(Store::file($id,'cancel'))==='pause'?'paused':'cancelled';
        $job['stopped_at']=time();
        unset($job['browser_request']);
        @unlink(Store::file($id,'capture.part'));
    }

    private static function reserve(string $id): void {
        $active=get_option('smwp_active_job');
        if ($active) {
            try { $other=Store::get($active); } catch (\Throwable $e) { $other=null; }
            if ($other && Store::compatible($other) && in_array($other['status'],['queued','running'],true)
                && time()-($other['started_at']??$other['created_at'])<Store::LIFE)
                throw new \RuntimeException('Another export is already running. Pause or finish it first.');
            delete_option('smwp_active_job');
        }
        if (!add_option('smwp_active_job',$id,'',false)) throw new \RuntimeException('Another export is already running.');
    }

    /** Retain the old downloadable ZIP. Share immutable private source files only, never live website files. */
    private static function reuse(string $old,string $new,string $relative): void {
        $src=Store::file($old,$relative);
        $dest=Store::file($new,$relative);
        if (!is_file($src) || !is_readable($src)) throw new \RuntimeException('A saved file is missing. Keep the previous ZIP and start a new export.');
        if (!is_dir(dirname($dest)) && !wp_mkdir_p(dirname($dest))) throw new \RuntimeException('Unable to prepare the retry folder.');
        if (function_exists('link') && @link($src,$dest)) return;
        if (!@copy($src,$dest) || filesize($src)!==filesize($dest)) throw new \RuntimeException('Could not reuse a saved file. Check storage space.');
        @chmod($dest,0600);
    }

    private static function prepareRetry(array &$job,string $original,bool $child): void {
        $failed=0; $reused=0;
        foreach (['pages','assets'] as $group) {
            foreach ($job[$group] as $url=>&$item) {
                if ($item['status']==='done') {
                    if ($child) {
                        $rel='raw/'.$group.'/'.hash('sha256',$url).($group==='pages'?'.html':'');
                        self::reuse($original,$job['id'],$rel);
                    }
                    ++$reused;
                } else {
                    if ($item['status']==='failed') ++$failed;
                    $item['status']='pending';
                    $item['attempts']=0;
                    unset($item['error']);
                }
                unset($item['export_sha256'],$item['seo']);
            }
            unset($item);
        }
        if ($child && !$failed) throw new \RuntimeException('No failed files to retry. Review the export details for excluded items.');
        $job['warnings']=array_values(array_filter($job['warnings']??[],static fn($s)=>!preg_match('/^(Page skipped:|Asset skipped:|The home page was not selected|Some internal links still use)/',$s)));
        $job['reuse_count']=$reused;
        $job['retry_count']=$failed;
        $job['stage']='pages';
        $job['cursor']=0;
        @unlink(Store::file($job['id'],'help.time'));
        unset($job['denied'],$job['held'],$job['browser_preferred'],$job['lanes'],$job['smooth'],$job['proof'],$job['proof_tries'],$job['pack'],$job['ahead'],$job['light_time'],$job['next'],$job['queue'],$job['unresolved'],$job['plain_links'],$job['seo'],$job['search'],$job['quality'],$job['zip_hash'],$job['zip_bytes']);
    }

    public static function recover(string $original,bool $retry): array {
        $control=fopen(Store::root().'/control.lock','c');
        if (!$control || !flock($control,LOCK_EX|LOCK_NB)) {
            if ($control) fclose($control);
            throw new \RuntimeException('Another export request is being handled. Try again.');
        }
        $lock=null; $reserved=false; $child=false; $id=$original;
        try {
            $lock=Store::lock($original);
            if (!$lock) throw new \RuntimeException('The previous request is still saving. Try again shortly.');
            $job=Store::get($original);
            if (!self::owner($job) || $job['home']!==Url::key(Url::resolve(home_url('/'),home_url('/'))))
                throw new \RuntimeException('This saved export belongs to a different website, version or administrator.');
            if (!in_array($job['status'],$retry?['failed','ready_incomplete']:['paused','cancelled'],true))
                throw new \RuntimeException('This export has already changed. Open its latest entry in History.');
            if (($job['settings']['capture']??'')==='browser' && !Capture::owns($job))
                throw new \RuntimeException('This export needs permission to capture public pages in your browser.');
            $child=$retry && $job['status']==='ready_incomplete';
            if ($child) $id=bin2hex(random_bytes(16));
            self::reserve($id);
            $reserved=true;
            if ($child) {
                $job['id']=$id;
                $job['created_at']=time();
                $job['retry_parent']=$original;
            }
            if ($retry) self::prepareRetry($job,$original,$child);
            else {
                // 8.7 and older did not record resume_stage. The pending cursors still skip every finished file.
                $stage=$job['resume_stage']??'pages';
                $job['stage']=in_array($stage,self::STAGES,true)?$stage:'pages';
            }
            $job['started_at']=time();
            $job['status']='queued';
            $job['version']=SMWP_VERSION;
            $job['local_enabled']=$job['settings']['capture']==='auto' && current_user_can('unfiltered_html');
            $job['site_public']=(bool)get_option('blog_public',1);
            unset($job['error'],$job['finished_at'],$job['failed_stage'],$job['resume_stage'],$job['stopped_at'],$job['browser_request'],$job['failure_report'],$job['rest_until'],$job['needs_tab']);
            $marker=Store::file($id,'cancel');
            if (is_file($marker) && !@unlink($marker)) throw new \RuntimeException('Unable to clear the saved pause marker.');
            @unlink(Store::file($id,'capture.part'));
            Store::save($job);
            Plugin::schedule($id);
            Runner::watch($id);
            $go=true;
            return Store::summary($job);
        } catch (\Throwable $e) {
            if ($reserved) Plugin::clearActive($id);
            if ($reserved && $child && $id!==$original) Store::remove($id);
            throw $e;
        } finally {
            if ($lock) { flock($lock,LOCK_UN); fclose($lock); }
            flock($control,LOCK_UN); fclose($control);
            if (!empty($go)) Runner::spawn($id,true);
        }
    }
}
