<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Compatibility bridge for ZIPs produced by AI Zone SiteMirror Export.
 * Keeps route hierarchy and search/AI/SEO metadata attached to the migrated
 * pages instead of treating the package as an anonymous folder of HTML.
 */
if ( ! class_exists( 'AI_Site_Importer_SiteMirror_Package' ) ) {
class AI_Site_Importer_SiteMirror_Package {
    const MANIFEST = 'sitemirror-package.json';

    public static function validate_zip( $zip_path ) {
        if ( ! class_exists( 'ZipArchive' ) ) {
            return new WP_Error(
                'ais_ziparchive_required',
                __( 'SiteMirror needs the PHP ZipArchive extension to safely inspect website ZIP files before import.', 'ai-site-importer' )
            );
        }

        $zip = new ZipArchive();
        $opened = $zip->open( $zip_path );
        if ( true !== $opened ) return new WP_Error( 'ais_zip_open', __( 'The ZIP archive could not be opened.', 'ai-site-importer' ) );

        $total_uncompressed = 0;
        $total_compressed   = 0;
        $blocked_files      = 0;
        $html_files         = 0;
        $manifests          = 0;
        $blocked_samples    = array();

        if ( $zip->numFiles > 65000 ) {
            $zip->close();
            return new WP_Error( 'ais_zip_files', __( 'The ZIP contains too many files for a safe shared-hosting import.', 'ai-site-importer' ) );
        }

        for ( $i = 0; $i < $zip->numFiles; $i++ ) {
            $stat = $zip->statIndex( $i );
            if ( ! is_array( $stat ) ) continue;

            $name = str_replace( '\\', '/', (string) ( $stat['name'] ?? '' ) );
            if ( '' === $name || str_contains( $name, "\0" ) || str_starts_with( $name, '/' ) || preg_match( '#(^|/)\.\.(/|$)#', $name ) ) {
                $zip->close();
                return new WP_Error( 'ais_zip_path', __( 'The ZIP contains an unsafe file path.', 'ai-site-importer' ) );
            }

            if ( $zip->getExternalAttributesIndex( $i, $zip_os, $zip_attrs ) ) $stat['external_attributes'] = $zip_attrs;
            if ( isset( $stat['external_attributes'] ) ) {
                $mode = ( (int) $stat['external_attributes'] >> 16 ) & 0170000;
                if ( 0120000 === $mode ) {
                    $zip->close();
                    return new WP_Error( 'ais_zip_symlink', __( 'Symlinks are not allowed in imported ZIP packages.', 'ai-site-importer' ) );
                }
            }

            $is_dir = str_ends_with( $name, '/' );
            if ( ! $is_dir ) {
                $base = basename( $name );
                if ( 0 === strcasecmp( $base, self::MANIFEST ) ) {
                    if ( ++$manifests > 1 || (int) $stat['size'] > 24 * 1024 * 1024 ) {
                        $zip->close();
                        return new WP_Error( 'ais_manifest_invalid', 'The ZIP must contain a single page list of at most 24 MB.' );
                    }
                }
                if ( preg_match( '/\.html?$/i', $base ) ) $html_files++;
                if ( $base && method_exists( 'AI_Site_Importer_Extractor', 'is_executable_upload' ) && AI_Site_Importer_Extractor::is_executable_upload( $base ) ) {
                    $blocked_files++;
                    if ( count( $blocked_samples ) < 5 ) $blocked_samples[] = $name;
                }
            }

            $size = max( 0, (int) ( $stat['size'] ?? 0 ) );
            $comp = max( 0, (int) ( $stat['comp_size'] ?? 0 ) );
            $total_uncompressed += $size;
            $total_compressed   += $comp;

            if ( $size > 512 * 1024 * 1024 ) {
                $zip->close();
                return new WP_Error( 'ais_zip_item_size', __( 'A file inside the ZIP is too large for a safe import.', 'ai-site-importer' ) );
            }
            if ( $comp > 0 && $size > 20 * 1024 * 1024 && ( $size / $comp ) > 250 ) {
                $zip->close();
                return new WP_Error( 'ais_zip_ratio', __( 'The ZIP has an unsafe compression ratio.', 'ai-site-importer' ) );
            }
        }
        $zip->close();

        if ( $total_uncompressed > 4096 * 1024 * 1024 ) return new WP_Error( 'ais_zip_total', __( 'The expanded ZIP is too large for this importer.', 'ai-site-importer' ) );
        if ( $total_compressed > 0 && $total_uncompressed > 100 * 1024 * 1024 && ( $total_uncompressed / $total_compressed ) > 200 ) return new WP_Error( 'ais_zip_total_ratio', __( 'The ZIP expansion ratio is unsafe.', 'ai-site-importer' ) );

        // A real static package needs at least one HTML entry. PHP-only/source
        // archives cannot become static pages merely by allowing execution.
        if ( $blocked_files > 0 && 0 === $html_files ) {
            return new WP_Error(
                'ais_zip_not_static',
                __( 'This ZIP looks like a WordPress plugin/source or server-side package, not a static website export. Upload the SiteMirror frontend/site export ZIP here. To install a plugin ZIP, use Plugins > Add Plugin > Upload Plugin.', 'ai-site-importer' )
            );
        }

        return array(
            'safe'            => true,
            'blocked_files'   => $blocked_files,
            'blocked_samples' => $blocked_samples,
            'html_files'      => $html_files,
            'has_manifest'    => $manifests > 0,
        );
    }

    // Recognize SiteMirror HTML without a private migration manifest. Never load remote XML or HTML.
    private static function static_plan( $dir ) {
        static $cache = [];
        $dir = trailingslashit( $dir );
        if ( isset( $cache[$dir] ) ) return $cache[$dir];
        if ( !class_exists('DOMDocument') || ! is_file($dir.'assets/js/sitemirror-static.js') || !is_file($dir.'robots.txt') ) return [];
        $base = '';
        $robots = file_get_contents($dir.'robots.txt',false,null,0,512512);
        if (preg_match('~^Sitemap:\s*(https?://[^\s]+)/sitemap\.xml\s*$~mi',$robots,$m)) $base=rtrim($m[1],'/');
        $files = [];
        $walk = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir,FilesystemIterator::SKIP_DOTS));
        foreach ($walk as $f) {
            $file = str_replace('\\','/',substr($f->getPathname(),strlen($dir)));
            if ($f->isLink() || !$f->isFile() || $file==='404.html' || !preg_match('~\.html?$~i',$file)) continue;
            $files[$file]=preg_replace('~(^|/)index\.html?$~i','$1',$file);
        }
        if (!$files) return [];
        $pages=[];
        foreach ($files as $file=>$path) {
            $raw=file_get_contents($dir.$file,false,null,0,262144);
            $dom=new DOMDocument();
            if (!$raw || !$dom->loadHTML('<?xml encoding="UTF-8">'.explode('</head>',$raw,2)[0],LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING)) continue;
            $canonical=''; $rules=''; $desc='';
            foreach($dom->getElementsByTagName('link') as $el) if(strtolower($el->getAttribute('rel'))==='canonical') $canonical=$el->getAttribute('href');
            foreach($dom->getElementsByTagName('meta') as $el) {
                $name=strtolower($el->getAttribute('name'));
                if(in_array($name,['robots','googlebot','bingbot'],true)) $rules.=' '.$el->getAttribute('content');
                if($name==='description') $desc=$el->getAttribute('content');
            }
            if(!$base && !$path && $canonical) $base=rtrim($canonical,'/');
            $pages[$file]=['file'=>$file,'canonical'=>$canonical,'seo'=>['title'=>$dom->getElementsByTagName('title')->item(0)->textContent??'','robots'=>$rules,'description'=>$desc]];
        }
        if (!$base || !\SiteMirrorWP\Url::origin($base)) return [];
        foreach($pages as $file=>&$page) {
            $path=$files[$file]; $url=$base.'/'.$path;
            $page['source_url']=$url;
            $page['post_type']='page';
            $parent=dirname(rtrim($path,'/')).'/index.html';
            if(isset($files[$parent])) $page['post_parent_url']=$base.'/'.$files[$parent];
            $rules=$page['seo']['robots'];
            $page['indexable']=!preg_match('/\b(noindex|none)\b/i',$rules) && (!$page['canonical'] || untrailingslashit($url)===untrailingslashit($page['canonical']));
            $page['include_summary']=!preg_match('/noai|nosnippet|max-snippet\s*:\s*0/i',$rules);
        }
        unset($page);
        return $cache[$dir]=['schema_version'=>3,'source_site'=>$base.'/','pages'=>array_values($pages),'site'=>[],'coverage'=>['scope'=>'selected']];
    }

    public static function load( $dir_path, $allow_static = true ) {
        $path = trailingslashit( $dir_path ) . self::MANIFEST;
        if ( ! is_file( $path ) ) return $allow_static ? self::static_plan( $dir_path ) : array();
        $raw = file_get_contents( $path );
        if ( false === $raw || strlen( $raw ) > 24 * 1024 * 1024 ) return array();
        $data = json_decode( $raw, true );
        if ( ! is_array( $data ) || ( $data['format'] ?? '' ) !== 'aizone-sitemirror-wordpress-package' || empty( $data['pages'] ) || ! is_array( $data['pages'] ) ) return array();
        return $data;
    }


    /**
     * Build the import plan before WordPress pages are created. A paired
     * SiteMirror package is authoritative: only manifest routes become pages.
     * This prevents utility HTML, framework fallbacks and abandoned templates
     * from turning into blank WordPress pages merely because they exist in the
     * ZIP.
     */
    public static function import_plan( $dir_path ) {
        $manifest = self::load( $dir_path );
        if ( empty( $manifest ) ) {
            return array( 'detected' => false, 'files' => array(), 'skipped' => array(), 'manifest' => array() );
        }

        $files = array();
        $skipped = array();
        $seen = array();

        // v8.2.0 can also clean older schema-v2 packages that predate the
        // authority flags. Treat real WordPress objects and routes exposed by
        // the homepage navigation as trusted; do not resurrect arbitrary
        // crawler-only HTML as pages.
        $legacy_authority = array();
        $schema_version = (int) ( $manifest['schema_version'] ?? 1 );
        if ( $schema_version < 3 ) {
            $source_site = (string) ( $manifest['source_site'] ?? '' );
            $source_home_key = preg_replace( '/\?.*$/', '', self::route_key( $source_site, $source_site ) );
            foreach ( (array) $manifest['pages'] as $legacy_row ) {
                $legacy_key = preg_replace( '/\?.*$/', '', self::route_key( (string) ( $legacy_row['source_url'] ?? $legacy_row['route_path'] ?? '' ), $source_site ) );
                if ( $legacy_key !== $source_home_key ) continue;
                $home_file = self::normalized_file( $legacy_row['file'] ?? '' );
                $home_path = $home_file ? trailingslashit( $dir_path ) . $home_file : '';
                if ( ! $home_path || ! is_file( $home_path ) ) break;
                $home_html = (string) file_get_contents( $home_path );
                if ( preg_match_all( '/\bhref\s*=\s*(["\'])(.*?)\1/i', $home_html, $matches ) ) {
                    foreach ( (array) $matches[2] as $href ) {
                        $key = self::route_key( $href, $source_site );
                        if ( $key ) $legacy_authority[ preg_replace( '/\?.*$/', '', $key ) ] = true;
                    }
                }
                break;
            }
        }

        foreach ( (array) $manifest['pages'] as $row ) {
            $file = self::normalized_file( $row['file'] ?? '' );
            if ( '' === $file || isset( $seen[ $file ] ) ) continue;
            $seen[ $file ] = true;
            $absolute = trailingslashit( $dir_path ) . $file;
            if ( ! is_file( $absolute ) || ! preg_match( '/\.html?$/i', $file ) ) {
                $skipped[] = array( 'file' => $file, 'reason' => 'missing_or_not_html' );
                continue;
            }
            if ( array_key_exists( 'import_default', $row ) && empty( $row['import_default'] ) ) {
                $skipped[] = array( 'file' => $file, 'reason' => 'not_authoritative' );
                continue;
            }
            if ( $schema_version < 3 ) {
                $source_key = self::route_key( (string) ( $row['source_url'] ?? $row['route_path'] ?? '' ), (string) ( $manifest['source_site'] ?? '' ) );
                $source_path = preg_replace( '/\?.*$/', '', $source_key );
                $trusted_legacy = ! empty( $row['post_id'] ) || ! empty( $row['post_type'] ) || $source_path === preg_replace( '/\?.*$/', '', self::route_key( (string) ( $manifest['source_site'] ?? '' ), (string) ( $manifest['source_site'] ?? '' ) ) ) || isset( $legacy_authority[ $source_path ] );
                if ( ! $trusted_legacy ) {
                    $skipped[] = array( 'file' => $file, 'reason' => 'legacy_unverified_route' );
                    continue;
                }
            }
            $html = file_get_contents( $absolute );
            if ( false === $html || ! self::meaningful_html( $html, $row ) ) {
                $skipped[] = array( 'file' => $file, 'reason' => 'blank_or_placeholder' );
                continue;
            }
            $files[] = $file;
        }

        return array(
            'detected' => true,
            'files' => array_values( array_unique( $files ) ),
            'skipped' => $skipped,
            'manifest' => $manifest,
        );
    }

    private static function meaningful_html( $html, $row = array() ) {
        $html = (string) $html;
        if ( '' === trim( $html ) ) return false;
        $body = $html;
        if ( preg_match( '/<body\b[^>]*>(.*?)<\/body>/is', $html, $m ) ) $body = $m[1];
        $body = preg_replace( '#<(script|style|noscript|template)\b[^>]*>.*?</\1>#is', ' ', $body );
        $text = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $body ) ) );
        $chars = function_exists( 'mb_strlen' ) ? mb_strlen( $text, 'UTF-8' ) : strlen( $text );
        if ( $chars >= 24 ) return true;
        // Visual landing pages can legitimately be image/video first. Require
        // actual content-bearing elements, not an empty framework shell.
        if ( preg_match( '/<(?:main|article|section)\b[^>]*>[\s\S]{80,}<\/(?:main|article|section)>/i', $body ) ) return true;
        if ( preg_match( '/<(?:img|picture|video|iframe|form|canvas)\b/i', $body ) && strlen( trim( $body ) ) >= 180 ) return true;
        if ( ! empty( $row['in_menu'] ) && strlen( trim( $body ) ) >= 120 ) return true;
        return false;
    }

    private static function normalized_file( $file ) {
        $name = str_replace( '\\', '/', (string) $file );
        if ( preg_match( '~^(?:/|[A-Za-z]:)|(?:^|/)\.\.(?:/|$)|[\x00-\x1f]~', $name ) ) return '';
        return preg_replace( '~^(?:\./)+~', '', $name );
    }

    private static function set_noindex( $post_id, $active, $noindex ) {
        if ( empty( $active['key'] ) || empty( $active['schema']['noindex'] ) ) return;
        $key = $active['schema']['noindex'];
        if ( 'rankmath' === $active['key'] ) update_post_meta( $post_id, $key, $noindex ? array( 'noindex' ) : array( 'index' ) );
        elseif ( 'yoast' === $active['key'] ) update_post_meta( $post_id, $key, $noindex ? '1' : '2' );
        elseif ( 'seopress' === $active['key'] ) update_post_meta( $post_id, $key, $noindex ? 'yes' : '' );
    }

    private static function seo_from_imported_head( $post_id, $fallback ) {
        $seo = is_array( $fallback ) ? $fallback : array();
        $head = (string) get_post_meta( $post_id, '_ai_site_importer_head', true );
        if ( '' === $head ) return $seo;
        if ( preg_match( '#<title[^>]*>(.*?)</title\s*>#is', $head, $m ) ) {
            $seo['title'] = trim( html_entity_decode( wp_strip_all_tags( $m[1] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
        }
        $patterns = array(
            'description' => '#<meta\b[^>]*name=["\']description["\'][^>]*content=["\']([^"\']*)["\'][^>]*>#i',
            'robots'      => '#<meta\b[^>]*name=["\']robots["\'][^>]*content=["\']([^"\']*)["\'][^>]*>#i',
            'og_image'    => '#<meta\b[^>]*property=["\']og:image(?::url)?["\'][^>]*content=["\']([^"\']*)["\'][^>]*>#i',
        );
        foreach ( $patterns as $key => $pattern ) {
            if ( preg_match( $pattern, $head, $m ) ) $seo[ $key ] = trim( html_entity_decode( $m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
        }
        return $seo;
    }

    private static function normalized_route_path( $url ) {
        $path = (string) wp_parse_url( (string) $url, PHP_URL_PATH );
        if ( '' === $path ) $path = '/';
        $path = '/' . ltrim( $path, '/' );
        if ( '/' !== $path ) $path = untrailingslashit( $path );
        return $path;
    }

    private static function migration_request_path() {
        $path = (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/', PHP_URL_PATH );
        return self::normalized_route_path( $path ?: '/' );
    }

    public static function maybe_redirect_legacy_route() {
        if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) return;
        $method = strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) );
        if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) || ! is_404() ) return;
        $data = get_option( 'aizone_sitemirror_last_migration_map', array() );
        $redirects = is_array( $data ) ? (array) ( $data['redirects'] ?? array() ) : array();
        if ( empty( $redirects ) ) return;
        $path = self::migration_request_path();
        if ( empty( $redirects[ $path ] ) ) return;
        $target = esc_url_raw( (string) $redirects[ $path ] );
        if ( ! $target || self::normalized_route_path( $target ) === $path ) return;
        wp_safe_redirect( $target, 301, 'SiteMirror' );
        exit;
    }

    public static function maybe_output_llms() {
        if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) return;
        $method = strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) );
        if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) ) return;
        $home_path = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
        $llms_path = self::normalized_route_path( trailingslashit( $home_path ?: '/' ) . 'llms.txt' );
        if ( self::migration_request_path() !== $llms_path || ! is_404() ) return;
        if ( ! get_option( 'blog_public', 1 ) ) return;
        $index = get_option( 'aizone_sitemirror_ai_index', array() );
        if ( empty( $index['pages'] ) || ! is_array( $index['pages'] ) ) return;
        if ( defined( 'ABSPATH' ) && is_file( trailingslashit( ABSPATH ) . 'llms.txt' ) ) return;
        $name = trim( (string) ( $index['site']['name'] ?? get_bloginfo( 'name' ) ) );
        $desc = trim( (string) ( $index['site']['description'] ?? get_bloginfo( 'description' ) ) );
        $out = '# ' . ( $name ?: 'Website' ) . "\n";
        if ( '' !== $desc ) $out .= '> ' . preg_replace( '/\s+/u', ' ', $desc ) . "\n";
        $out .= "\n## Pages\n";
        $count = 0;
        foreach ( $index['pages'] as $row ) {
            if ( $count >= 1000 ) break;
            if ( ! empty( $row['post_id'] ) && ! \SiteMirrorWP\Discovery::mayIndex( (int) $row['post_id'] ) ) continue;
            $url = !empty($row['post_id']) ? get_permalink((int)$row['post_id']) : '';
            if ( ! $url ) continue;
            $title = trim( (string) ( $row['title'] ?? '' ) );
            if ( '' === $title ) $title = $url;
            $title = str_replace( array( '[', ']' ), '', $title );
            $summary = trim( (string) ( $row['description'] ?? $row['summary'] ?? '' ) );
            $summary = function_exists( 'mb_substr' ) ? mb_substr( preg_replace( '/\s+/u', ' ', $summary ), 0, 240, 'UTF-8' ) : substr( preg_replace( '/\s+/u', ' ', $summary ), 0, 240 );
            $out .= '- [' . $title . '](' . $url . ')' . ( '' !== $summary ? ': ' . $summary : '' ) . "\n";
            $count++;
        }
        status_header( 200 );
        nocache_headers();
        header( 'Content-Type: text/plain; charset=UTF-8' );
        header( 'X-Content-Type-Options: nosniff' );
        if ( 'HEAD' !== $method ) echo $out;
        exit;
    }


    public static function maybe_output_sitemap() {
        if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) return;
        $method = strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) );
        if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) || ! is_404() ) return;
        $home_path = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
        $wanted = array(
            self::normalized_route_path( trailingslashit( $home_path ?: '/' ) . 'sitemap.xml' ),
            self::normalized_route_path( trailingslashit( $home_path ?: '/' ) . 'sitemirror-sitemap.xml' ),
        );
        if ( ! get_option( 'blog_public', 1 ) || ! in_array( self::migration_request_path(), $wanted, true ) ) return;
        $data = get_option( 'aizone_sitemirror_last_migration_map', array() );
        $routes = is_array( $data ) ? (array) ( $data['routes'] ?? array() ) : array();
        if ( empty( $routes ) ) return;
        $urls = array();
        foreach ( $routes as $row ) {
            $post_id = (int) ( $row['post_id'] ?? 0 );
            $url = $post_id ? get_permalink( $post_id ) : '';
            if ( ! $post_id || ! $url || ! ( $row['indexable'] ?? true ) || ! \SiteMirrorWP\Discovery::mayIndex( $post_id ) ) continue;
            $robots = strtolower( (string) get_post_meta( $post_id, '_ai_site_importer_head', true ) );
            if ( preg_match( '/<meta\b[^>]*name=["\']robots["\'][^>]*content=["\'][^"\']*noindex/i', $robots ) ) continue;
            $urls[ $url ] = $post_id;
        }
        if ( empty( $urls ) ) return;
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ( $urls as $url => $post_id ) {
            $modified = get_post_modified_time( 'c', true, $post_id );
            $xml .= '  <url><loc>' . esc_xml( $url ) . '</loc>';
            if ( $modified ) $xml .= '<lastmod>' . esc_xml( $modified ) . '</lastmod>';
            $xml .= '</url>' . "\n";
        }
        $xml .= '</urlset>';
        status_header( 200 );
        nocache_headers();
        header( 'Content-Type: application/xml; charset=UTF-8' );
        header( 'X-Content-Type-Options: nosniff' );
        if ( 'HEAD' !== $method ) echo $xml;
        exit;
    }

    public static function filter_robots_txt( $output, $public ) {
        $data = get_option( 'aizone_sitemirror_last_migration_map', array() );
        if ( empty( $data['routes'] ) || ! $public ) return $output;
        $line = 'Sitemap: ' . home_url( '/sitemirror-sitemap.xml' );
        if ( false === stripos( (string) $output, $line ) ) $output = rtrim( (string) $output ) . "\n" . $line . "\n";
        return $output;
    }

    private static function route_key( $url, $source_site = '' ) {
        $url = html_entity_decode( trim( (string) $url ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
        if ( '' === $url || preg_match( '~^(?:#|mailto:|tel:|javascript:|data:|blob:)~i', $url ) ) return '';
        if ( 0 === strpos( $url, '//' ) ) $url = ( is_ssl() ? 'https:' : 'http:' ) . $url;
        if ( 0 === strpos( $url, '/' ) && $source_site ) $url = \SiteMirrorWP\Url::origin( $source_site ) . $url;
        $host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
        $source_host = strtolower( (string) wp_parse_url( $source_site, PHP_URL_HOST ) );
        if ( $host && $source_host && $host !== $source_host ) return '';
        $path = self::normalized_route_path( $url );
        $query = (string) wp_parse_url( $url, PHP_URL_QUERY );
        return $path . ( '' !== $query ? '?' . $query : '' );
    }

    private static function rewrite_route_url( $url, $route_map, $source_site ) {
        $raw = html_entity_decode( trim( (string) $url ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
        if ( '' === $raw || preg_match( '~^(?:#|mailto:|tel:|javascript:|data:|blob:)~i', $raw ) ) return $url;
        $fragment = (string) wp_parse_url( $raw, PHP_URL_FRAGMENT );
        $key = self::route_key( $raw, $source_site );
        if ( '' === $key ) return $url;
        $path_key = preg_replace( '/\?.*$/', '', $key );
        $target = $route_map[ $key ] ?? '';
        if ( ! $target && str_contains( $key, '?' ) ) {
            $params = explode( '&', explode( '?', $key, 2 )[1] );
            $routing = $extra = array();
            foreach ( $params as $pair ) {
                if ( preg_match( '/^(?:p|page_id|page|paged)=\d+$/', $pair ) ) $routing[] = $pair;
                else $extra[] = $pair;
            }
            $lookup = $path_key . ( $routing ? '?' . implode( '&', $routing ) : '' );
            $target = $route_map[ $lookup ] ?? '';
            if ( $target && $extra ) $target .= ( str_contains( $target, '?' ) ? '&' : '?' ) . implode( '&', $extra );
        }
        if ( ! $target ) return $url;
        if ( '' !== $fragment ) $target .= '#' . ltrim( sanitize_text_field( $fragment ), '#' );
        return $target;
    }

    private static function rewrite_markup_routes( $html, $route_map, $source_site ) {
        if ( '' === trim( (string) $html ) || empty( $route_map ) ) return $html;
        $html = preg_replace_callback(
            '/\b(href|action|data-href|data-url|data-link|data-target-url)\s*=\s*(["\'])(.*?)\2/is',
            static function ( $m ) use ( $route_map, $source_site ) {
                $new = self::rewrite_route_url( $m[3], $route_map, $source_site );
                return $m[1] . '=' . $m[2] . esc_attr( $new ) . $m[2];
            },
            (string) $html
        );
        // Some generated menus navigate from small inline scripts rather than
        // anchor hrefs. Rewrite only quoted strings that resolve to a known
        // page route; asset URLs cannot match the route map and stay intact.
        return preg_replace_callback(
            '/(["\'])(https?:\/\/[^"\']+|\/[^"\'<>\s]+)\1/i',
            static function ( $m ) use ( $route_map, $source_site ) {
                $new = self::rewrite_route_url( $m[2], $route_map, $source_site );
                return $m[1] . $new . $m[1];
            },
            $html
        );
    }

    private static function rewrite_imported_route_links( $session_id, $migration_map, $manifest ) {
        $route_map = array();
        $source_site = (string) ( $manifest['source_site'] ?? '' );
        foreach ( (array) $migration_map as $row ) {
            $source = (string) ( $row['source'] ?? '' );
            $target = (string) ( $row['target'] ?? '' );
            if ( ! $source || ! $target ) continue;
            $key = self::route_key( $source, $source_site );
            if ( $key ) {
                $route_map[ $key ] = $target;
            }
        }
        if ( empty( $route_map ) ) return 0;
        $aliases=[];
        foreach ($manifest['pages'] as $page) {
            $target=$route_map[self::route_key($page['source_url']??'',$source_site)]??'';
            if(!$target) continue;
            foreach ([$page['public_url']??'', $page['source_url']??''] as $url) {
                if (!$url || !\SiteMirrorWP\Url::origin($url)) continue;
                $aliases[untrailingslashit($url)]=$target;
            }
        }
        $replace=static function($text) use ($aliases,$route_map,$source_site,$manifest) {
            $text=self::rewrite_markup_routes($text,$route_map,$source_site);
            return preg_replace_callback('~(?<![a-z0-9./?=&_-])(?:https?:)?(?:\\\\?/){2}[^"\x27\s<>(),?#]+~i',static function($m) use ($aliases,$source_site,$manifest) {
                $raw=$m[0]; $url=str_replace('\/','/',$raw);
                if(str_starts_with($url,'//')) $url=wp_parse_url($source_site,PHP_URL_SCHEME).':'.$url;
                $new=$aliases[untrailingslashit($url)]??'';
                if (!$new) foreach ([$source_site,$manifest['destination_hint']??''] as $base) {
                    if (!$base || !\SiteMirrorWP\Url::origin($base)) continue;
                    $prefix=trailingslashit($base);
                    if (str_starts_with($url,$prefix) && !str_starts_with($url,home_url('/'))) {
                        $new=home_url('/').substr($url,strlen($prefix));break;
                    }
                }
                if(!$new) return $raw;
                return str_contains($raw,'\/') ? str_replace('/','\/',$new) : $new;
            },$text) ?? $text;
        };
        $changed = 0;
        foreach ( (array) $migration_map as $row ) {
            $post_id = (int) ( $row['post_id'] ?? 0 );
            $post = $post_id ? get_post( $post_id ) : null;
            if ( ! $post ) continue;
            $content = $replace( (string) $post->post_content );
            $head = $replace( (string) get_post_meta( $post_id, '_ai_site_importer_head', true ) );
            foreach (['_ai_site_importer_body_attrs','_smwp_html_attributes'] as $key) {
                $before=get_post_meta($post_id,$key,true);
                if (!$before) continue;
                $after=is_array($before) ? array_map(static fn($v)=>is_string($v)?$replace($v):$v,$before) : $replace($before);
                if ($after!==$before) update_post_meta($post_id,$key,wp_slash($after));
            }
            if ( $content !== $post->post_content ) {
                wp_update_post( array( 'ID' => $post_id, 'post_content' => wp_slash( $content ) ) );
                $changed++;
            }
            update_post_meta( $post_id, '_ai_site_importer_head', wp_slash( $head ) );
        }
        if ( class_exists( 'AI_Site_Importer_Parts' ) && $session_id ) {
            foreach ( AI_Site_Importer_Parts::names() as $which ) {
                $part = AI_Site_Importer_Parts::get( $which, $session_id );
                if ( empty( $part['html'] ) ) continue;
                $rewritten = $replace( (string) $part['html'] );
                if ( $rewritten !== $part['html'] ) {
                    AI_Site_Importer_Parts::save( $which, $rewritten, ! empty( $part['enabled'] ), $session_id, null );
                    $changed++;
                }
            }
        }
        return $changed;
    }

    private static function restore_navigation( $manifest, $by_source, $migration_map ) {
        $nav = (array) ( $manifest['navigation'] ?? array() );
        if ( empty( $nav['menus'] ) || ! is_array( $nav['menus'] ) ) return array( 'menus' => 0, 'items' => 0, 'locations' => 0 );
        $source_site = (string) ( $manifest['source_site'] ?? '' );
        $route_map = array();
        foreach ( (array) $migration_map as $row ) {
            $key = self::route_key( (string) ( $row['source'] ?? '' ), $source_site );
            if ( $key && ! empty( $row['target'] ) ) {
                $route_map[ $key ] = (string) $row['target'];
                $route_map[ preg_replace( '/\?.*$/', '', $key ) ] = (string) $row['target'];
            }
        }
        $registered = (array) get_registered_nav_menus();
        $locations = (array) get_theme_mod( 'nav_menu_locations', array() );
        $menu_count = 0; $item_count = 0; $location_count = 0;
        foreach ( $nav['menus'] as $menu_row ) {
            $source_menu_id = (int) ( $menu_row['id'] ?? 0 );
            $source_slug = sanitize_title( (string) ( $menu_row['slug'] ?? '' ) );
            $name = sanitize_text_field( (string) ( $menu_row['name'] ?? 'SiteMirror Menu' ) );
            $existing_terms = get_terms( array(
                'taxonomy' => 'nav_menu', 'hide_empty' => false,
                'meta_query' => array( array( 'key' => '_aizone_sitemirror_source_menu', 'value' => $source_slug ?: (string) $source_menu_id ) ),
            ) );
            $menu_id = ( ! is_wp_error( $existing_terms ) && ! empty( $existing_terms ) ) ? (int) $existing_terms[0]->term_id : 0;
            if ( ! $menu_id ) {
                $created = wp_create_nav_menu( $name );
                if ( is_wp_error( $created ) ) {
                    $created = wp_create_nav_menu( $name . ' - ' . AI_Site_Importer_Brand::name() );
                }
                if ( is_wp_error( $created ) ) continue;
                $menu_id = (int) $created;
                add_term_meta( $menu_id, '_aizone_sitemirror_source_menu', $source_slug ?: (string) $source_menu_id, true );
            } else {
                foreach ( wp_get_nav_menu_items( $menu_id ) ?: array() as $old_item ) wp_delete_post( $old_item->ID, true );
            }
            $menu_count++;
            $new_items = array();
            $pending_parents = array();
            $items = (array) ( $menu_row['items'] ?? array() );
            usort( $items, static fn( $a, $b ) => (int) ( $a['order'] ?? 0 ) <=> (int) ( $b['order'] ?? 0 ) );
            foreach ( $items as $item ) {
                $source_url = (string) ( $item['url'] ?? '' );
                $source_key = self::route_key( $source_url, $source_site );
                $mapped_post_id = 0;
                if ( $source_url && isset( $by_source[ $source_url ] ) ) $mapped_post_id = (int) $by_source[ $source_url ];
                if ( ! $mapped_post_id && $source_key ) {
                    foreach ( $by_source as $source => $pid ) {
                        if ( self::route_key( $source, $source_site ) === $source_key ) { $mapped_post_id = (int) $pid; break; }
                    }
                }
                $args = array(
                    'menu-item-title' => sanitize_text_field( (string) ( $item['title'] ?? '' ) ),
                    'menu-item-status' => 'publish',
                    'menu-item-position' => (int) ( $item['order'] ?? 0 ),
                    'menu-item-target' => sanitize_text_field( (string) ( $item['target'] ?? '' ) ),
                    'menu-item-attr-title' => sanitize_text_field( (string) ( $item['attr_title'] ?? '' ) ),
                    'menu-item-description' => sanitize_text_field( (string) ( $item['description'] ?? '' ) ),
                    'menu-item-classes' => implode( ' ', array_map( 'sanitize_html_class', (array) ( $item['classes'] ?? array() ) ) ),
                    'menu-item-xfn' => sanitize_text_field( (string) ( $item['xfn'] ?? '' ) ),
                );
                if ( $mapped_post_id && get_post( $mapped_post_id ) ) {
                    $target_post = get_post( $mapped_post_id );
                    $args['menu-item-type'] = 'post_type';
                    $args['menu-item-object'] = $target_post->post_type;
                    $args['menu-item-object-id'] = $mapped_post_id;
                } else {
                    $args['menu-item-type'] = 'custom';
                    $args['menu-item-url'] = esc_url_raw( self::rewrite_route_url( $source_url, $route_map, $source_site ) ?: $source_url );
                }
                $new_id = wp_update_nav_menu_item( $menu_id, 0, $args );
                if ( is_wp_error( $new_id ) || ! $new_id ) continue;
                $source_item_id = (int) ( $item['id'] ?? 0 );
                $new_items[ $source_item_id ] = (int) $new_id;
                $pending_parents[ (int) $new_id ] = (int) ( $item['parent_id'] ?? 0 );
                $item_count++;
            }
            foreach ( $pending_parents as $new_id => $source_parent ) {
                if ( $source_parent && isset( $new_items[ $source_parent ] ) ) {
                    wp_update_post( array( 'ID' => $new_id, 'post_parent' => (int) $new_items[ $source_parent ] ) );
                    update_post_meta( $new_id, '_menu_item_menu_item_parent', (int) $new_items[ $source_parent ] );
                }
            }
            foreach ( (array) ( $menu_row['locations'] ?? array() ) as $location ) {
                $location = sanitize_key( $location );
                if ( $location && isset( $registered[ $location ] ) ) {
                    $locations[ $location ] = $menu_id;
                    $location_count++;
                }
            }
        }
        if ( $location_count ) set_theme_mod( 'nav_menu_locations', $locations );
        return array( 'menus' => $menu_count, 'items' => $item_count, 'locations' => $location_count );
    }

    /**
     * A migration tool should replace its previous copy, not publish another
     * duplicate set every time the customer retries an import. Once the new
     * authoritative map exists, move older SiteMirror-managed pages from the
     * same source site to Trash. User-authored WordPress pages are never
     * touched because they do not carry the importer ownership marker.
     */
    private static function cleanup_previous_source_imports( $manifest, $migration_map ) {
        $source_site = (string) ( $manifest['source_site'] ?? '' );
        $source_host = strtolower( (string) wp_parse_url( $source_site, PHP_URL_HOST ) );
        if ( ! $source_host ) return 0;
        $keep_ids = array();
        foreach ( (array) $migration_map as $row ) {
            $id = (int) ( $row['post_id'] ?? 0 );
            if ( $id ) $keep_ids[ $id ] = true;
        }
        $ids = get_posts( array(
            'post_type' => 'any',
            'post_status' => array( 'publish', 'draft', 'private', 'pending', 'future' ),
            'posts_per_page' => -1,
            'fields' => 'ids',
            'meta_query' => array(
                'relation' => 'AND',
                array( 'key' => '_ai_site_importer_page', 'value' => '1' ),
                array( 'key' => '_aizone_sitemirror_source_url', 'compare' => 'EXISTS' ),
            ),
        ) );
        $removed = array();
        foreach ( (array) $ids as $id ) {
            $id = (int) $id;
            if ( isset( $keep_ids[ $id ] ) ) continue;
            $old_source = (string) get_post_meta( $id, '_aizone_sitemirror_source_url', true );
            if ( ! $old_source || strtolower( (string) wp_parse_url( $old_source, PHP_URL_HOST ) ) !== $source_host ) continue;
            if ( wp_trash_post( $id ) ) $removed[] = $id;
        }
        // Older importer versions could create extra session pages that
        // never received _aizone_sitemirror_source_url because they were not
        // in the package manifest. Use the retained import workspace manifest
        // to identify same-source sessions and clean those orphan pages too.
        $history = get_option( '_ai_site_importer_history', array() );
        if ( is_array( $history ) && $history ) {
            $upload = wp_upload_dir();
            $base = empty( $upload['error'] ) ? trailingslashit( $upload['basedir'] ) . 'imported-sites/' : '';
            foreach ( $history as $session => $row ) {
                $same_source_session = false;
                if ( $base && ! empty( $row['folder_name'] ) ) {
                    $dir = $base . sanitize_file_name( (string) $row['folder_name'] );
                    $candidates = array( $dir );
                    foreach ( (array) glob( trailingslashit( $dir ) . '*/' . self::MANIFEST ) as $manifest_path ) {
                        $candidates[] = dirname( $manifest_path );
                    }
                    foreach ( array_unique( $candidates ) as $candidate ) {
                        $old_manifest = self::load( $candidate );
                        $old_host = strtolower( (string) wp_parse_url( (string) ( $old_manifest['source_site'] ?? '' ), PHP_URL_HOST ) );
                        if ( $old_host && $old_host === $source_host ) { $same_source_session = true; break; }
                    }
                }
                if ( ! $same_source_session || empty( $row['pages'] ) || ! is_array( $row['pages'] ) ) continue;
                foreach ( array_keys( $row['pages'] ) as $old_id ) {
                    $old_id = (int) $old_id;
                    if ( ! $old_id || isset( $keep_ids[ $old_id ] ) || in_array( $old_id, $removed, true ) ) continue;
                    if ( '1' !== (string) get_post_meta( $old_id, '_ai_site_importer_page', true ) ) continue;
                    if ( wp_trash_post( $old_id ) ) $removed[] = $old_id;
                }
            }
            foreach ( $history as $session => &$row ) {
                if ( empty( $row['pages'] ) || ! is_array( $row['pages'] ) ) continue;
                foreach ( $removed as $id ) unset( $row['pages'][ $id ] );
                if ( empty( $row['pages'] ) ) unset( $history[ $session ] );
            }
            unset( $row );
            update_option( '_ai_site_importer_history', $history, false );
        }
        return count( array_unique( array_map( 'intval', $removed ) ) );
    }

    private static function migrate_seo_plugin_values( $post_id, $seo ) {
        $original_robots = (string) ( $seo['robots'] ?? '' );
        $seo = self::seo_from_imported_head( $post_id, $seo );
        $seo['robots'] = $original_robots . ', ' . ( $seo['robots'] ?? '' );
        if ( ! class_exists( 'AI_Site_Importer_SEO' ) ) return false;
        $active = AI_Site_Importer_SEO::active();
        if ( empty( $active['key'] ) || empty( $active['schema'] ) ) return false;
        $schema = $active['schema'];
        if ( ! empty( $seo['title'] ) ) update_post_meta( $post_id, $schema['title'], sanitize_text_field( $seo['title'] ) );
        if ( ! empty( $seo['description'] ) ) update_post_meta( $post_id, $schema['description'], sanitize_text_field( $seo['description'] ) );
        if ( ! empty( $seo['og_image'] ) ) update_post_meta( $post_id, $schema['image'], esc_url_raw( $seo['og_image'] ) );
        // Canonical intentionally follows the new WordPress permalink. Saving
        // the source-domain canonical would tell search engines the migration
        // target is a duplicate of the old site.
        if ( ! empty( $schema['canonical'] ) ) delete_post_meta( $post_id, $schema['canonical'] );
        self::set_noindex( $post_id, $active, (bool) preg_match( '/\b(?:noindex|none)\b/i', $seo['robots'] ) );
        return true;
    }

    private static function rewrite_head_origin( $post_id, $manifest, $source_url ) {
        $head = (string) get_post_meta( $post_id, '_ai_site_importer_head', true );
        if ( '' === $head ) return;
        $permalink = get_permalink($post_id);
        if (!$permalink) return;
        $external = false;
        $head = preg_replace_callback('~<link\b[^>]*\brel\s*=\s*["\x27]canonical["\x27][^>]*>~i',static function($m) use (&$external,$manifest,$source_url){
            if (preg_match('~\bhref=["\x27]([^"\x27]+)~i',$m[0],$h)) {
                $host=wp_parse_url($h[1],PHP_URL_HOST);
                if ($host && !in_array($host,array_map(static fn($u)=>wp_parse_url($u,PHP_URL_HOST),[home_url(),$source_url,$manifest['destination_hint']??'']),true)) {
                    $external=true; return $m[0];
                }
            }
            return '';
        },$head);
        $head=preg_replace('~<meta\b[^>]*\bproperty\s*=\s*["\x27]og:url["\x27][^>]*>~i','',$head);
        if(!$external) $head.="\n".'<link rel="canonical" href="'.esc_url($permalink).'">';
        $head.="\n".'<meta property="og:url" content="'.esc_url($permalink).'">';
        update_post_meta( $post_id, '_ai_site_importer_head', wp_slash( $head ) );
    }

    public static function apply( $dir_path, $session_id, $pages_created ) {
        $manifest = self::load( $dir_path );
        if ( empty( $manifest ) ) return array( 'detected' => false, 'updated' => 0, 'seo' => 0, 'route_mismatches' => 0 );
        $session_map = class_exists( 'AI_Site_Importer_Parser' ) ? AI_Site_Importer_Parser::session_pages( $session_id ) : array();
        $by_source = array(); $by_file = array();
        foreach ( $manifest['pages'] as $row ) {
            $file = self::normalized_file( $row['file'] ?? '' );
            if ( '' === $file || empty( $session_map[ $file ] ) ) continue;
            $id = (int) $session_map[ $file ];
            $by_file[ $file ] = $id;
            if ( ! empty( $row['source_url'] ) ) $by_source[ (string) $row['source_url'] ] = $id;
        }
        $updated = 0; $seo_count = 0; $migration_map = array();
        foreach ( $manifest['pages'] as $row ) {
            $file = self::normalized_file( $row['file'] ?? '' );
            if ( ! isset( $by_file[ $file ] ) ) continue;
            $id = $by_file[ $file ]; $post = get_post( $id ); if ( ! $post ) continue;
            $args = array( 'ID' => $id );
            if ( ! empty( $row['post_title'] ) ) $args['post_title'] = sanitize_text_field( $row['post_title'] );
            if ( ! empty( $row['post_slug'] ) ) $args['post_name'] = sanitize_title( $row['post_slug'] );
            if ( isset( $row['menu_order'] ) ) $args['menu_order'] = (int) $row['menu_order'];
            $original_type = sanitize_key( (string) ( $row['post_type'] ?? '' ) );
            if ( $original_type && 'attachment' !== $original_type && post_type_exists( $original_type ) ) {
                $type_object = get_post_type_object( $original_type );
                if ( $type_object && ! empty( $type_object->public ) ) $args['post_type'] = $original_type;
            }
            $effective_type = (string) ( $args['post_type'] ?? $post->post_type );
            if ( is_post_type_hierarchical( $effective_type ) && ! empty( $row['post_parent_url'] ) && isset( $by_source[ $row['post_parent_url'] ] ) ) $args['post_parent'] = (int) $by_source[ $row['post_parent_url'] ];
            if ( count( $args ) > 1 ) wp_update_post( $args );
            update_post_meta( $id, '_aizone_sitemirror_source_url', esc_url_raw( (string) ( $row['source_url'] ?? '' ) ) );
            update_post_meta( $id, '_aizone_sitemirror_route_path', sanitize_text_field( (string) ( $row['route_path'] ?? '' ) ) );
            update_post_meta( $id, '_aizone_sitemirror_original_post_type', sanitize_key( (string) ( $row['post_type'] ?? '' ) ) );
            $migration_map[] = array( 'source' => (string) ( $row['source_url'] ?? '' ), 'target' => (string) get_permalink( $id ), 'post_id' => $id, 'file' => $file );
            $updated++;
        }
        // Prefer the original WordPress front-page setting over filename
        // guessing. Fall back to the source home route when no static front
        // page was recorded in the package.
        $front_source = (string) ( $manifest['site']['front_page_url'] ?? '' );
        if ( '' === $front_source ) $front_source = (string) ( $manifest['source_site'] ?? '' );
        $front_key = self::route_key( $front_source, (string) ( $manifest['source_site'] ?? '' ) );
        $front_id = 0;
        if ( $front_key ) {
            foreach ( $by_source as $source => $pid ) {
                if ( self::route_key( $source, (string) ( $manifest['source_site'] ?? '' ) ) === $front_key ) {
                    $front_id = (int) $pid;
                    break;
                }
            }
        }
        if ( $front_id && 'page' === get_post_type( $front_id ) ) {
            update_option( 'show_on_front', 'page' );
            update_option( 'page_on_front', $front_id );
        }
        $posts_source = (string) ( $manifest['site']['posts_page_url'] ?? '' );
        $posts_key = self::route_key( $posts_source, (string) ( $manifest['source_site'] ?? '' ) );
        if ( $posts_key ) {
            foreach ( $by_source as $source => $pid ) {
                if ( 'page' === get_post_type( (int) $pid ) && self::route_key( $source, (string) ( $manifest['source_site'] ?? '' ) ) === $posts_key ) {
                    update_option( 'page_for_posts', (int) $pid );
                    break;
                }
            }
        }

        // Parents can change permalinks, so refresh targets after every page
        // has its hierarchy restored.
        $mismatches = 0; $redirects = array(); $ai_pages = array();
        $manifest_by_source = array();
        foreach ( $manifest['pages'] as $manifest_row ) {
            if ( ! empty( $manifest_row['source_url'] ) ) $manifest_by_source[ (string) $manifest_row['source_url'] ] = $manifest_row;
        }
        $home_path = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
        $home_prefix = '/' === $home_path || '' === $home_path ? '' : untrailingslashit( '/' . ltrim( $home_path, '/' ) );
        foreach ($migration_map as &$item) $item['target']=(string)get_permalink($item['post_id']);
        unset($item);
        $links_rewritten = self::rewrite_imported_route_links( $session_id, $migration_map, $manifest );
        foreach ( $migration_map as &$m ) {
            $m['target'] = (string) get_permalink( (int) $m['post_id'] );
            $source_path = self::normalized_route_path( $m['source'] );
            $target_path = self::normalized_route_path( $m['target'] );
            if ( $source_path !== $target_path ) {
                $mismatches++;
                $request_source_path = self::normalized_route_path( $home_prefix . '/' . ltrim( $source_path, '/' ) );
                $redirects[ $request_source_path ] = $m['target'];
            }
            $source_row = (array) ( $manifest_by_source[ $m['source'] ] ?? array() );
            $seo_row = (array) ( $source_row['seo'] ?? array() );
            self::rewrite_head_origin( (int) $m['post_id'], $manifest, $m['source'] );
            if ( $seo_row && self::migrate_seo_plugin_values( (int) $m['post_id'], $seo_row ) ) $seo_count++;
            $ai_row = (array) ( $source_row['ai'] ?? $seo_row['ai'] ?? array() );
            $m['indexable'] = $source_row['indexable'] ?? true;
            if ($m['indexable']) delete_post_meta($m['post_id'],'_smwp_exclude_sitemap');
            else update_post_meta($m['post_id'],'_smwp_exclude_sitemap','1');
            if ( ! $m['indexable'] || ! ( $source_row['include_summary'] ?? true ) ) continue;
            $ai_pages[] = array(
                'post_id' => (int) $m['post_id'],
                'url' => $m['target'],
                'title' => (string) ( $source_row['post_title'] ?? $seo_row['title'] ?? get_the_title( (int) $m['post_id'] ) ),
                'description' => (string) ( $seo_row['description'] ?? '' ),
                'h1' => (string) ( $ai_row['h1'] ?? '' ),
                'summary' => (string) ( $ai_row['summary'] ?? '' ),
            );
        }
        unset( $m );
        // Never retire unrelated pages after a selected, partial or unsuccessful import.
        $complete = ( $manifest['coverage']['scope'] ?? '' ) === 'all' && empty( $manifest['coverage']['failed_pages'] )
            && empty( $manifest['coverage']['limits'] ) && count( $migration_map ) === count( $manifest['pages'] );
        $superseded_pages = $complete ? self::cleanup_previous_source_imports( $manifest, $migration_map ) : 0;

        // Restore the source WordPress menu model when the exporter supplied
        // it. The exact captured header still renders pixel-perfect markup,
        // while the native menu gives the migrated site an editable, semantic
        // navigation source for themes/builders and future redesigns.
        $nav_stats = self::restore_navigation( $manifest, $by_source, $migration_map );

        $migration_state = array(
            'time' => time(),
            'source_site' => $manifest['source_site'] ?? '',
            'routes' => $migration_map,
            'redirects' => $redirects,
            'navigation' => $nav_stats,
            'sitemap_url' => home_url( '/sitemirror-sitemap.xml' ),
            'superseded_pages' => (int) $superseded_pages,
        );
        update_option( 'aizone_sitemirror_last_migration_map', $migration_state, false );
        update_option( 'aizone_sitemirror_ai_index', array(
            'time' => time(),
            'site' => (array) ( $manifest['site'] ?? array() ),
            'pages' => $ai_pages,
        ), false );
        // Let WordPress manage its own rewrite block. Never install source server directives.
        if (is_admin() && !function_exists('save_mod_rewrite_rules')) require_once ABSPATH.'wp-admin/includes/misc.php';
        flush_rewrite_rules(true);
        return array(
            'detected' => true,
            'updated' => $updated,
            'seo' => $seo_count,
            'route_mismatches' => $mismatches,
            'redirects' => count( $redirects ),
            'ai_pages' => count( $ai_pages ),
            'links_rewritten' => (int) $links_rewritten,
            'navigation_menus' => (int) ( $nav_stats['menus'] ?? 0 ),
            'navigation_items' => (int) ( $nav_stats['items'] ?? 0 ),
            'navigation_locations' => (int) ( $nav_stats['locations'] ?? 0 ),
            'sitemap_url' => home_url( '/sitemirror-sitemap.xml' ),
            'superseded_pages' => (int) $superseded_pages,
        );
    }
}
}
