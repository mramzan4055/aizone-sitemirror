<?php
namespace SiteMirrorWP;
defined('ABSPATH') || exit;

/**
 * Request-scoped lookup for files referenced by the public capture queue.
 * Only WordPress can supply a disk root. A URL alone cannot grant file access.
 *
 * v15.20.0: files that are not in the Media Library (page builder styles, small pictures of other plugins, SVG, PDF)
 * and folders with their own server rules come from disk too, as soon as the website itself has handed out one file
 * of the same kind from the same folder, byte for byte. Everything else is read like a visitor would.
 */
final class LocalAssets {
    private const IMAGE = ['jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','gif'=>'image/gif','webp'=>'image/webp','avif'=>'image/avif'];
    private const OTHER = ['css'=>'text/css','js'=>'application/javascript','mjs'=>'application/javascript',
        'svg'=>'image/svg+xml','ico'=>'image/x-icon','map'=>'application/json','pdf'=>'application/pdf','mp3'=>'audio/mpeg','mp4'=>'video/mp4','webm'=>'video/webm',
        'woff'=>'font/woff','woff2'=>'font/woff2','otf'=>'font/otf','ttf'=>'font/ttf','eot'=>'application/vnd.ms-fontobject'];
    private array $uploads;
    private array $roots = [];
    private array $registered = [];
    private array $lookedUp = [];
    private ?array $library = null;
    private array $read = [];
    private array $ahead = [0, []];
    private array $folders = [];
    private array $private = [];
    private array $wide = [];
    private array $asked = [];
    private array $rules = [];
    private string $origin;

    public function __construct(array $job) {
        $this->uploads = wp_get_upload_dir();
        $this->origin = Url::origin($job['home']);
        // Static directories only. Never map arbitrary web paths or the document root.
        $this->addRoot(includes_url('/'),ABSPATH.WPINC,'~^(?:css|js|images|fonts|blocks)/~i');
        $visible='~^(?:style(?:-rtl)?(?:\.min)?\.css$|(?:assets|build|dist|public|css|js|fonts|images|img)/)~i';
        $this->addRoot(get_stylesheet_directory_uri(),get_stylesheet_directory(),$visible);
        $this->addRoot(get_template_directory_uri(),get_template_directory(),$visible);
        // Wider places. A file from here needs proof from the website first.
        foreach ([[(string)($this->uploads['baseurl']??''),(string)($this->uploads['basedir']??'')],[plugins_url('/'),WP_PLUGIN_DIR],[includes_url('/'),ABSPATH.WPINC],[content_url('/'),WP_CONTENT_DIR]] as [$url,$dir])
            if ($url!=='' && $dir!=='' && Url::origin($url)===$this->origin) $this->wide[trailingslashit($url)]=$dir;
        $plugins=(array)get_option('active_plugins',[]);
        if (is_multisite()) $plugins=array_merge($plugins,array_keys((array)get_site_option('active_sitewide_plugins',[])));
        foreach ($plugins as $name) {
            $folder=dirname((string)$name);
            if (preg_match('~^[a-z0-9_-]+$~iD',$folder))
                $this->addRoot(plugins_url($folder), WP_PLUGIN_DIR.'/'.$folder, $visible);
        }
    }

    private function addRoot(string $url,string $dir,string $allow): void {
        if (Url::origin($url)===$this->origin) $this->roots[trailingslashit($url)]=[$dir,$allow];
    }

    private function relative(string $url,string $prefix): string {
        if ($prefix==='' || !str_starts_with($url,$prefix) || Url::origin($url)!==$this->origin) return '';
        [$path,$query]=array_pad(explode('?',substr($url,strlen($prefix)),2),2,'');
        // Keep size, crop, signed, generated and other query-dependent URLs on the network.
        if ($query!=='' && !preg_match('~^(?:(?:ver|v|version|rev|t|ts|time)=)?[a-z0-9._-]{1,80}$~iD',$query)) return '';
        if (preg_match('~%(?:00|25|2f|5c)~i',$path)) return '';
        $path=rawurldecode($path);
        if (!preg_match('~^[\pL\pN_@][\pL\pN\pM_@ .()+,&!=\'\[\]–—/-]*$~uD',$path) || str_contains($path,'//')
            || preg_match('~(?:^|/)(?:\.|(?:admin|private|backup[s]?|protected|restricted|tmp|vendor|node_modules|credentials|config|logs|secrets)(?:[./_-]|$))|\.(?:php\d*|env|phtml|phar|bak|sql|log|conf|key|ini|pem)(?:[./]|$)~i',$path)) return '';
        return $path;
    }

    private function uploadPath(string $url): string {
        if (!empty($this->uploads['error']) || empty($this->uploads['baseurl']) || empty($this->uploads['basedir'])) return '';
        $path=$this->relative($url,trailingslashit($this->uploads['baseurl']));
        return preg_match('~\.(?:jpe?g|gif|png|webp|avif)$~iD',$path) ? $path : '';
    }

    public static function publicAttachment(\WP_Post $post): bool {
        return $post->post_type==='attachment' && in_array($post->post_status,['inherit','publish'],true)
            && $post->post_password==='' && str_starts_with((string)$post->post_mime_type,'image/')
            && (!$post->post_parent || Discovery::publicPost((int)$post->post_parent));
    }

    /** Every original of the Media Library by its file name. Read once: a search for each single picture took longer than the pictures. */
    private function library(): array {
        global $wpdb;
        if ($this->library!==null) return $this->library;
        $this->library=[]; $last=0;
        do {
            $rows=$wpdb->get_results($wpdb->prepare("SELECT meta_id,post_id,meta_value FROM {$wpdb->postmeta} WHERE meta_key='_wp_attached_file' AND meta_id>%d ORDER BY meta_id LIMIT 20000",$last),ARRAY_N);
            foreach ($rows as [$last,$id,$file]) $this->library[$file][]=(int)$id;
        } while (count($rows)===20000);
        $wpdb->flush();
        return $this->library;
    }

    /** The entries of the Media Library an upload can belong to: the file itself, or the original of a smaller size. */
    private function entries(string $rel): array {
        $all=$this->library(); $ids=$all[$rel]??[];
        if (preg_match('~^(.+)-\d+x\d+(\.[^.]+)$~iD',$rel,$m)) foreach (['','-scaled','-rotated'] as $suffix) $ids=array_merge($ids,$all[$m[1].$suffix.$m[2]]??[]);
        return $ids;
    }

    /** Look at the entry of this picture, and at those of the next hundred. Only registered filenames and their declared sizes qualify. */
    private function prime(array $job,string $url): void {
        $ids=[]; $total=count($job['assets']);
        $note=function(string $candidate) use (&$ids): void {
            $rel=$this->uploadPath($candidate);
            if ($rel==='' || isset($this->lookedUp[$rel])) return;
            $this->lookedUp[$rel]=true;
            foreach ($this->entries($rel) as $id) if (!isset($this->read[$id])) { $this->read[$id]=true; $ids[]=$id; }
        };
        $note($url);
        if ($this->ahead[0]<$total) $this->ahead=[$total,array_keys(array_filter($job['assets'],static fn($a)=>$a['status']==='pending'))];
        while (count($ids)<100 && $this->ahead[1]) $note(array_pop($this->ahead[1]));
        if (!$ids) return;
        $posts=get_posts(['post_type'=>'attachment','post_status'=>['inherit','publish'],'post__in'=>$ids,
            'numberposts'=>count($ids),'orderby'=>'none','update_post_term_cache'=>false,'suppress_filters'=>false]);
        foreach ($posts as $post) {
            $id=(int)$post->ID;
            if (!self::publicAttachment($post)) {
                // Known to WordPress as not public: its files are never taken from disk.
                $file=(string)get_post_meta($id,'_wp_attached_file',true); $this->private[$file]=true;
                foreach ((wp_get_attachment_metadata($id,true)?:[])['sizes']??[] as $size) $this->private[(dirname($file)==='.'?'':dirname($file).'/').($size['file']??'')]=true;
                continue;
            }
            $path=get_post_meta($id,'_wp_attached_file',true);
            if (!is_string($path) || !isset($this->library[$path]) || $this->uploadPath((string)wp_get_attachment_url($id))!==$path) continue;
            $this->registered[$path]=$id;
            $meta=wp_get_attachment_metadata($id,true);
            if (($meta['file']??'')!==$path) continue;
            $directory=dirname($path)==='.' ? '' : dirname($path).'/';
            foreach ($meta['sizes']??[] as $size) {
                $file=$size['file']??'';
                if (is_string($file) && $file!=='' && basename($file)===$file) $this->registered[$directory.$file]=$id;
            }
        }
        // Thousands of entries would fill the memory of a small host.
        if (!wp_using_ext_object_cache()) foreach ($ids as $id) { wp_cache_delete($id,'posts'); wp_cache_delete($id,'post_meta'); }
    }

    /** Ambiguous access rules, symlinks and files outside the nominated directory fall back to normal public capture. */
    private function diskPath(string $dir,string $path,bool $proven=false): ?string {
        if (!$dir || !stream_is_local($dir) || (!$proven && is_link($dir))) return null;
        $root=realpath($dir);
        if (!$root || $root==='/' || $root===rtrim(ABSPATH,'/')) return null;
        $file=$root.'/'.$path;
        if (realpath($file)!==$file || !is_file($file) || !is_readable($file)) return null;
        if ($proven) return $file;
        for ($folder=dirname($file);; $folder=dirname($folder)) {
            if (!isset($this->folders[$folder])) {
                $this->folders[$folder]=!is_file($folder.'/.htaccess') && !is_file($folder.'/web.config') && !is_link($folder);
            }
            if (!$this->folders[$folder]) return null;
            if ($folder===$root) break;
            if ($folder==='/' || !str_starts_with($folder,$root.'/')) return null;
        }
        return $file;
    }

    public function candidate(array $job,string $url): ?array {
        if (!isset($job['assets'][$url]) || ($job['assets'][$url]['status']??'')!=='pending'
            || Url::origin($url)!==$this->origin || !Url::assetAllowed($url,$job)) return null;
        $ext=strtolower(pathinfo(wp_parse_url($url,PHP_URL_PATH)?:'',PATHINFO_EXTENSION));
        $type=self::IMAGE[$ext]??self::OTHER[$ext]??'';
        if ($type==='') return null;
        $id=0; $file=null;
        if (isset(self::IMAGE[$ext]) && preg_match('~^(?:\d{4}/(?:0[1-9]|1[0-2])/)?[^/]+$~D',$path=$this->uploadPath($url))) {
            if (!isset($this->lookedUp[$path])) $this->prime($job,$url);
            $id=$this->registered[$path]??0;
            if (!$id) return null;
            $file=$this->diskPath($this->uploads['basedir'],$path);
        } else {
            foreach ($this->roots as $prefix=>[$dir,$allow]) {
                if (!str_starts_with($url,$prefix)) continue;
                $rel=$this->relative($url,$prefix);
                if ($rel!=='' && preg_match($allow,$rel)) $file=$this->diskPath($dir,$rel);
                break;
            }
        }
        if (!$file || !apply_filters('smwp_local_asset_allowed',true,$url,$id)) return null;
        return [$file,$type,$id];
    }

    /** The file on disk that belongs to this address, and the name of the proof it needs. */
    private function claim(array $job,string $url): ?array {
        if (Url::origin($url)!==$this->origin || !Url::assetAllowed($url,$job)) return null;
        $ext=strtolower(pathinfo(wp_parse_url($url,PHP_URL_PATH)?:'',PATHINFO_EXTENSION));
        $type=self::IMAGE[$ext]??self::OTHER[$ext]??'';
        if ($type==='') return null;
        foreach ($this->wide as $prefix=>$dir) {
            if (!str_starts_with($url,$prefix)) continue;
            $rel=$this->relative($url,$prefix);
            $file=$rel==='' ? null : $this->diskPath($dir,$rel,true);
            if (!$file) continue;
            if (!$this->plain(dirname($file),(string)realpath($dir))) return null;
            if ($dir===$this->uploads['basedir'] && isset(self::IMAGE[$ext])) { if (!isset($this->lookedUp[$rel])) $this->prime($job,$url); if (isset($this->private[$rel])) return null; }
            if (!apply_filters('smwp_local_asset_allowed',true,$url,0)) return null;
            return [$file,$type,$this->registered[$rel]??0,substr(hash('sha256',dirname($file).'|'.$ext),0,16)];
        }
        return null;
    }

    /** Server rules between this folder and its root that could treat single files differently: then only the website answers. */
    private function plain(string $folder,string $root): bool {
        if (isset($this->rules[$folder])) return $this->rules[$folder];
        $ok=!is_file($folder.'/web.config');
        if ($ok && is_file($folder.'/.htaccess')) {
            $text=(string)@file_get_contents($folder.'/.htaccess',false,null,0,65536);
            $text=preg_replace('/^\s*#.*$/m','',$text)??'';
            // “No scripts in here” is what security plugins write. It does not touch pictures.
            $text=preg_replace_callback('~<Files(?:Match)?\s+([^>]*)>.*?</Files(?:Match)?>~is',static fn($m)=>preg_match('/ph(?:p|ar|tml)/i',$m[1]) && !preg_match('/jpe?g|png|gif|webp|avif|svg|css|js\b|pdf|mp[34]|woff|\^\.?\*?["\'$]/i',$m[1]) ? '' : $m[0],$text)??'deny';
            $ok=!preg_match('/deny|require|rewrite|redirect|auth|files|satisfy|order|allow|limit|sethandler|\bif\b|<else/i',$text);
        }
        if ($ok && $folder!==$root) $ok=$folder!=='/' && str_starts_with($folder,$root) && $this->plain(dirname($folder),$root);
        return $this->rules[$folder]=$ok;
    }

    /** @return array|string|null the file; 'wait' while another file proves this folder; 'proof' = read it from the website and compare; null = only the website may answer. */
    public function take(array &$job,string $url) {
        if ($file=$this->read($job,$url)) return $file;
        $claim=$this->claim($job,$url);
        if (!$claim) return null;
        [$path,$type,$id,$proof]=$claim;
        $known=$job['proof'][$proof]??null;
        if ($known==='no') return null;
        if ($known==='yes') return $this->bytes($url,$path,$type,$id);
        if (isset($this->asked[$proof]) && $this->asked[$proof]!==$url) return 'wait';
        $this->asked[$proof]=$url;
        return 'proof';
    }

    /**
     * A file of ours that is not on the disk. WordPress builds a whole “not found” page for each of them, which takes
     * seconds on a slow server. @return string the place it should be in, '' = it is there or cannot be told.
     */
    public function absent(array $job,string $url): string {
        if (Url::origin($url)!==$this->origin) return '';
        foreach ($this->wide as $prefix=>$dir) {
            if (!str_starts_with($url,$prefix)) continue;
            $rel=$this->relative($url,$prefix);
            return $rel!=='' && isset((self::IMAGE+self::OTHER)[strtolower(pathinfo($rel,PATHINFO_EXTENSION))]) && stream_is_local($dir) && is_dir($dir) && !file_exists($dir.'/'.$rel) ? $prefix : '';
        }
        return '';
    }

    /** No answer at all says nothing about the folder. */
    public function excuse(string $url): void { foreach (array_keys($this->asked,$url,true) as $proof) unset($this->asked[$proof]); }

    /** A folder that is already proven. */
    public function known(array $job,string $url): ?array {
        $claim=$this->claim($job,$url);
        return $claim && ($job['proof'][$claim[3]]??'')==='yes' ? $this->bytes($url,$claim[0],$claim[1],$claim[2]) : null;
    }

    public function confirm(array &$job,string $url,array $response): void {
        if (!$claim=$this->claim($job,$url)) return;
        $this->asked[$claim[3]]=$url; $this->prove($job,$url,$response);
    }

    /** What the website answered decides about the whole folder. */
    public function prove(array &$job,string $url,array $response): void {
        $proof=array_search($url,$this->asked,true);
        if ($proof===false) return;
        unset($this->asked[$proof]);
        $claim=$this->claim($job,$url);
        $same=isset($response['body']) && $claim && $claim[3]===$proof && @filesize($claim[0])===strlen($response['body']) && hash_equals((string)hash_file('sha256',$claim[0]),hash('sha256',$response['body']));
        // One missing or broken file says nothing about the others: ask with the next one, a few times.
        if (!$same && isset($response['failure']) && ($job['proof_tries'][$proof]=1+($job['proof_tries'][$proof]??0))<3) return;
        $job['proof'][$proof]=$same ? 'yes' : 'no';
    }

    private function bytes(string $url,string $path,string $type,int $id): ?array {
        $size=@filesize($path);
        if (!$size || $size>Capture::limit('asset')) return null;
        if (str_starts_with($type,'image/') && !in_array($type,['image/svg+xml','image/x-icon'],true) && wp_get_image_mime($path)!==$type) return null;
        $body=@file_get_contents($path,false,null,0,$size+1);
        if (!is_string($body) || strlen($body)!==$size || preg_match('~<\?php~i',$body)!==0) return null;
        // In a photo these three characters turn up by chance; in a text they are code.
        if (str_contains($body,'<?=') && !isset(self::IMAGE[strtolower(pathinfo($path,PATHINFO_EXTENSION))])) return null;
        $response=['url'=>$url,'type'=>$type,'body'=>$body,'via'=>'local','robots'=>'','attachment'=>$id];
        try { Capture::validate($response,'asset'); } catch (\RuntimeException $ignored) { return null; }
        return $response;
    }

    public function read(array $job,string $url): ?array {
        $candidate=$this->candidate($job,$url);
        if (!$candidate) return null;
        return $this->bytes($url,$candidate[0],$candidate[1],$candidate[2]);
    }
}
