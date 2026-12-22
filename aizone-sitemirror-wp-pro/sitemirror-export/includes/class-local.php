<?php
namespace SiteMirrorWP;
defined('ABSPATH') || exit;

/**
 * Request-scoped lookup for files referenced by the public capture queue.
 * Only WordPress can supply a disk root. A URL alone cannot grant file access.
 */
final class LocalAssets {
    private const IMAGE = ['jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','gif'=>'image/gif','webp'=>'image/webp','avif'=>'image/avif'];
    private const OTHER = ['css'=>'text/css','js'=>'application/javascript','mjs'=>'application/javascript',
        'woff'=>'font/woff','woff2'=>'font/woff2','otf'=>'font/otf','ttf'=>'font/ttf','eot'=>'application/vnd.ms-fontobject'];
    private array $uploads;
    private array $roots = [];
    private array $registered = [];
    private array $lookedUp = [];
    private array $folders = [];
    private string $origin;

    public function __construct(array $job) {
        $this->uploads = wp_get_upload_dir();
        $this->origin = Url::origin($job['home']);
        // Static directories only. Never map arbitrary web paths or the document root.
        $this->addRoot(includes_url('/'),ABSPATH.WPINC,'~^(?:css|js|images|fonts|blocks)/~i');
        $visible='~^(?:style(?:-rtl)?(?:\.min)?\.css$|(?:assets|build|dist|public|css|js|fonts|images|img)/)~i';
        $this->addRoot(get_stylesheet_directory_uri(),get_stylesheet_directory(),$visible);
        $this->addRoot(get_template_directory_uri(),get_template_directory(),$visible);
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
        if ($query!=='' && !preg_match('~^ver=[a-z0-9._-]{1,80}$~iD',$query)) return '';
        if (preg_match('~%(?:00|25|2f|5c)~i',$path)) return '';
        $path=rawurldecode($path);
        if (!preg_match('~^[\pL\pN_@][\pL\pN_@ .()/-]*$~uD',$path) || str_contains($path,'//')
            || preg_match('~(?:^|/)(?:\.|(?:admin|private|backup[s]?|protected|restricted|tmp|vendor|node_modules|credentials|config|logs|secrets)(?:[./_-]|$))|\.(?:php\d*|env|phtml|phar|bak|sql|log|conf|key|ini|pem)(?:[./]|$)~i',$path)) return '';
        return $path;
    }

    private function uploadPath(string $url): string {
        if (!empty($this->uploads['error']) || empty($this->uploads['baseurl']) || empty($this->uploads['basedir'])) return '';
        $path=$this->relative($url,trailingslashit($this->uploads['baseurl']));
        return preg_match('~^(?:\d{4}/(?:0[1-9]|1[0-2])/)?[^/]+\.(?:jpe?g|gif|png|webp|avif)$~iD',$path) ? $path : '';
    }

    public static function publicAttachment(\WP_Post $post): bool {
        return $post->post_type==='attachment' && in_array($post->post_status,['inherit','publish'],true)
            && $post->post_password==='' && str_starts_with((string)$post->post_mime_type,'image/')
            && (!$post->post_parent || Discovery::publicPost((int)$post->post_parent));
    }

    /** Query the next batch of Media Library originals once. Only registered filenames and their declared sizes qualify. */
    private function prime(array $job,string $url): void {
        global $wpdb;
        $urls=array_slice($job['queue']['assets']??[], (int)($job['next']['assets']??0), 96);
        $urls[]=$url;
        $paths=[];
        foreach ($urls as $candidate) {
            $rel=$this->uploadPath($candidate);
            if ($rel==='' || isset($this->lookedUp[$rel])) continue;
            $this->lookedUp[$rel]=true;
            $paths[$rel]=true;
            if (preg_match('~^(.+)-\d+x\d+(\.[^.]+)$~iD',$rel,$m)) {
                foreach (['','-scaled','-rotated'] as $suffix) $paths[$m[1].$suffix.$m[2]]=true;
            }
        }
        if (!$paths) return;
        $marks=implode(',',array_fill(0,count($paths),'%s'));
        $ids=$wpdb->get_col($wpdb->prepare("SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key='_wp_attached_file' AND meta_value IN ($marks) LIMIT 512",array_keys($paths)));
        if (!$ids) return;
        $posts=get_posts(['post_type'=>'attachment','post_status'=>['inherit','publish'],'post__in'=>array_map('intval',$ids),
            'numberposts'=>count($ids),'orderby'=>'none','update_post_term_cache'=>false,'suppress_filters'=>false]);
        foreach ($posts as $post) {
            $id=(int)$post->ID;
            if (!self::publicAttachment($post)) continue;
            $path=get_post_meta($id,'_wp_attached_file',true);
            if (!is_string($path) || !isset($paths[$path]) || $this->uploadPath((string)wp_get_attachment_url($id))!==$path) continue;
            $this->registered[$path]=$id;
            $meta=wp_get_attachment_metadata($id,true);
            if (($meta['file']??'')!==$path) continue;
            $directory=dirname($path)==='.' ? '' : dirname($path).'/';
            foreach ($meta['sizes']??[] as $size) {
                $file=$size['file']??'';
                if (is_string($file) && $file!=='' && basename($file)===$file) $this->registered[$directory.$file]=$id;
            }
        }
    }

    /** Ambiguous access rules, symlinks and files outside the nominated directory fall back to normal public capture. */
    private function diskPath(string $dir,string $path): ?string {
        if (!$dir || !stream_is_local($dir) || is_link($dir)) return null;
        $root=realpath($dir);
        if (!$root || $root==='/' || $root===rtrim(ABSPATH,'/')) return null;
        $file=$root.'/'.$path;
        if (realpath($file)!==$file || !is_file($file) || !is_readable($file)) return null;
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
        if (isset(self::IMAGE[$ext]) && ($path=$this->uploadPath($url))!=='') {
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

    public function read(array $job,string $url): ?array {
        $candidate=$this->candidate($job,$url);
        if (!$candidate) return null;
        [$path,$type,$id]=$candidate;
        $size=@filesize($path);
        if (!$size || $size>Capture::limit('asset')) return null;
        if (str_starts_with($type,'image/') && wp_get_image_mime($path)!==$type) return null;
        $body=@file_get_contents($path,false,null,0,$size+1);
        if (!is_string($body) || strlen($body)!==$size || stripos($body,'<?php')!==false || str_contains($body,'<?=')) return null;
        $response=['url'=>$url,'type'=>$type,'body'=>$body,'via'=>'local','robots'=>'','attachment'=>$id];
        try { Capture::validate($response,'asset'); } catch (\RuntimeException $ignored) { return null; }
        return $response;
    }
}
