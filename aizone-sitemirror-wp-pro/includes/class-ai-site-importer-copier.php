<?php
/**
 * v15.19.0: a page from a web address, exactly as it looks there.
 *
 * Browsers refuse fonts and modules of another website, many hosts refuse to
 * show their pictures elsewhere, and a style sheet names its files relative to
 * itself. So everything a page needs is brought here, in the folders it had
 * there, and the page points at these copies. It works in small steps, so no
 * web host stops it half way; what cannot be fetched keeps its old address.
 */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Copier {

    const SOURCE = '_ai_site_importer_source_url';
    const TODO   = '_smwp_copy_todo';   // Files still to fetch for a page.
    const COPY   = '_smwp_copy';        // This page is an exact copy.
    const TYPES  = array(
        'css' => 'css', 'js' => 'js', 'mjs' => 'js', 'json' => 'json', 'png' => 'img', 'jpg' => 'img', 'jpeg' => 'img', 'jfif' => 'img', 'gif' => 'img', 'webp' => 'img', 'avif' => 'img', 'svg' => 'img', 'ico' => 'img', 'bmp' => 'img', 'cur' => 'img',
        'woff2' => 'font', 'woff' => 'font', 'ttf' => 'font', 'otf' => 'font', 'eot' => 'font', 'mp4' => 'media', 'webm' => 'media', 'm4v' => 'media', 'mov' => 'media', 'ogv' => 'media', 'mp3' => 'media', 'ogg' => 'media', 'wav' => 'media', 'm4a' => 'media', 'lottie' => 'json',
    );
    const MIME   = array( 'text/css' => 'css', 'application/javascript' => 'js', 'text/javascript' => 'js', 'application/x-javascript' => 'js', 'application/json' => 'json', 'image/png' => 'png', 'image/jpeg' => 'jpg', 'image/gif' => 'gif', 'image/webp' => 'webp', 'image/avif' => 'avif', 'image/svg+xml' => 'svg', 'image/x-icon' => 'ico', 'image/vnd.microsoft.icon' => 'ico', 'font/woff2' => 'woff2', 'font/woff' => 'woff', 'application/font-woff2' => 'woff2', 'application/font-woff' => 'woff', 'font/ttf' => 'ttf', 'font/otf' => 'otf', 'video/mp4' => 'mp4', 'video/webm' => 'webm', 'audio/mpeg' => 'mp3' );
    const MOST   = 80 * MB_IN_BYTES;
    const FILES  = 1500;

    public static function register() {
        add_action( 'wp_ajax_smwp_copy_step', AI_Site_Importer_Trouble::safe( array( __CLASS__, 'ajax' ), 'wp_ajax_smwp_copy_step' ) );
        add_action( 'template_redirect', array( __CLASS__, 'missing' ), 0 );
        add_action( 'before_delete_post', array( __CLASS__, 'gone' ) );
    }

    /* ---- Addresses ------------------------------------------------------------------- */

    /** A complete address, the way a browser works it out. */
    public static function abs( $url, $base ) {
        $url = trim( (string) $url );
        if ( '' === $url || '#' === $url[0] || preg_match( '#^(?!https?:)[a-z][a-z0-9+.-]*:#i', $url ) ) {
            return $url;
        }
        if ( preg_match( '#^https?://#i', $url ) ) {
            return $url;
        }
        $b    = wp_parse_url( $base );
        $root = ( $b['scheme'] ?? 'https' ) . '://' . ( $b['host'] ?? '' ) . ( isset( $b['port'] ) ? ':' . $b['port'] : '' );
        if ( 0 === strpos( $url, '//' ) ) {
            return ( $b['scheme'] ?? 'https' ) . ':' . $url;
        }
        $path = $b['path'] ?? '/';
        if ( '?' === $url[0] ) {
            return $root . $path . $url;
        }
        preg_match( '/^([^?#]*)(.*)$/s', $url, $m );
        $full = '/' === $m[1][0] ? $m[1] : substr( $path, 0, strrpos( $path, '/' ) + 1 ) . $m[1];
        $out  = array();
        foreach ( explode( '/', $full ) as $s ) {
            if ( '..' === $s ) {
                count( $out ) > 1 && array_pop( $out );
            } elseif ( '.' !== $s ) {
                $out[] = $s;
            }
        }
        $end = preg_match( '#/\.{1,2}$#', $full ) ? '/' : '';
        return $root . implode( '/', $out ) . $end . $m[2];
    }

    private static function ext( $url ) {
        return strtolower( pathinfo( rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) ), PATHINFO_EXTENSION ) );
    }

    public static function folder( $url = false ) {
        return self::dir( $url );
    }

    /** The address of a kept file. */
    public static function address( $file ) {
        return self::dir( true ) . implode( '/', array_map( 'rawurlencode', explode( '/', $file ) ) );
    }

    /** Fetches a single file now, without cookies. @return string its place, '' = no. */
    public static function one( $url, $site ) {
        for ( $i = 0; $i < 4; $i++ ) {
            if ( ! self::allowed( $url ) ) {
                return '';
            }
            $r = wp_remote_get( self::encode( $url ), array( 'timeout' => 20, 'redirection' => 0, 'headers' => self::headers( $site . '/' ), 'limit_response_size' => 40 * MB_IN_BYTES ) );
            if ( is_wp_error( $r ) ) {
                return '';
            }
            $code = (int) wp_remote_retrieve_response_code( $r );
            $to   = wp_remote_retrieve_header( $r, 'location' );
            if ( $code >= 300 && $code < 400 && $to ) {
                $url = self::abs( is_array( $to ) ? end( $to ) : $to, $url );
                continue;
            }
            $body = (string) wp_remote_retrieve_body( $r );
            $type = strtolower( trim( explode( ';', (string) wp_remote_retrieve_header( $r, 'content-type' ) )[0] ) );
            $ext  = self::ext( $url );
            $real = self::MIME[ $type ] ?? '';
            $ext  = isset( self::TYPES[ $ext ] ) && ( ! $real || self::TYPES[ $real ] === self::TYPES[ $ext ] || 'text/plain' === $type ) ? $ext : $real;
            if ( 200 !== $code || '' === $body || strlen( $body ) >= 40 * MB_IN_BYTES || ! $ext || 'text/html' === $type ) {
                return '';
            }
            // Data often differs only behind the question mark.
            $file = self::place( $url, $ext );
            $q    = (string) wp_parse_url( $url, PHP_URL_QUERY );
            if ( 'json' === $ext && '' !== $q && false === strpos( $file, substr( md5( $q ), 0, 8 ) ) ) {
                $file = substr( $file, 0, -5 ) . '-' . substr( md5( $q ), 0, 8 ) . '.json';
            }
            if ( 'css' === $ext ) {
                $body = '/*smwp*/' . self::css( $body, static fn( $u ) => preg_match( '#^/(?!/)#', $u ) ? self::abs( $u, $url ) : $u );
            }
            $full = self::dir() . $file;
            wp_mkdir_p( dirname( $full ) );
            return false !== file_put_contents( $full, $body, LOCK_EX ) ? $file : '';
        }
        return '';
    }

    private static function dir( $url = false ) {
        $u = wp_upload_dir( null, false );
        return trailingslashit( $url ? set_url_scheme( $u['baseurl'], wp_parse_url( home_url(), PHP_URL_SCHEME ) ) : $u['basedir'] ) . 'sitemirror-copies/';
    }

    /** Where a file is kept: host/folders/name, so that files which name each other relatively still find each other. */
    private static function place( $url, $ext ) {
        $p    = wp_parse_url( $url );
        $host = strtolower( preg_replace( '/[^a-z0-9.-]/i', '', $p['host'] ?? 'site' ) ) . ( isset( $p['port'] ) ? '-' . (int) $p['port'] : '' );
        $bits = array();
        foreach ( explode( '/', rawurldecode( $p['path'] ?? '' ) ) as $s ) {
            $s = trim( preg_replace( '/[^\w.@+=,~-]+/u', '-', $s ), ' ' );
            if ( '' !== $s && ! preg_match( '/^\.+$/', $s ) ) {
                $bits[] = mb_substr( $s, -120 );
            }
        }
        $name = $bits ? array_pop( $bits ) : 'file';
        $own  = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
        $q    = $p['query'] ?? '';
        if ( $own !== $ext ) { // css2?family=…, picture?id=7, bundle.php
            $name = str_replace( '.', '-', $name ) . ( '' !== $q ? '-' . substr( md5( $q ), 0, 10 ) : '' ) . '.' . $ext;
        } elseif ( '' !== $q && 'img' === ( self::TYPES[ $ext ] ?? '' ) && preg_match( '/(?:^|&)(?:w|h|width|height|size|resize|fit|crop|format|fm|url|id|src)=/i', $q ) ) {
            $name = substr( $name, 0, -strlen( $ext ) - 1 ) . '-' . substr( md5( $q ), 0, 8 ) . '.' . $ext; // One picture in several sizes.
        }
        return implode( '/', array_merge( array( $host ), array_slice( $bits, -12 ), array( ltrim( $name, '.' ) ) ) );
    }

    /* ---- The page --------------------------------------------------------------------- */

    /** Words in another encoding become UTF-8. */
    private static function utf8( $html, $type ) {
        $set = preg_match( '/charset=["\']?([\w-]+)/i', (string) $type, $m ) ? $m[1] : ( preg_match( '/<meta[^>]+charset=["\']?([\w-]+)/i', substr( $html, 0, 4096 ), $m ) ? $m[1] : '' );
        if ( $set && ! preg_match( '/^utf-?8$/i', $set ) && function_exists( 'mb_convert_encoding' ) ) {
            try {
                $new  = @mb_convert_encoding( $html, 'UTF-8', $set ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
                $html = is_string( $new ) && '' !== $new ? $new : $html;
            } catch ( ValueError $e ) {
                $html = $html; // An encoding nobody knows.
            }
        } elseif ( ! $set && function_exists( 'mb_check_encoding' ) && ! mb_check_encoding( $html, 'UTF-8' ) ) {
            $html = mb_convert_encoding( $html, 'UTF-8', 'Windows-1252' );
        }
        return preg_replace( '/^\xEF\xBB\xBF/', '', $html );
    }

    private static function allowed( $url ) {
        return apply_filters( 'ais_allow_private_fetch', false, $url ) ? (bool) preg_match( '#^https?://#i', $url ) : (bool) wp_http_validate_url( $url );
    }

    private static function headers( $from = '' ) {
        return array( 'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', 'Accept-Language' => 'en-US,en;q=0.8' ) + ( $from ? array( 'Referer' => $from ) : array() );
    }

    /** @return array{html:string,url:string}|WP_Error The page and the address it was found at after all redirects. */
    public static function fetch( $url, $timeout = 45 ) {
        for ( $i = 0; $i < 6; $i++ ) {
            if ( ! self::allowed( $url ) ) {
                return new WP_Error( 'bad_url', __( 'This address cannot be opened from here.', 'ai-site-importer' ) );
            }
            $r = wp_remote_get( $url, array( 'timeout' => (int) $timeout, 'redirection' => 0, 'headers' => array( 'Accept' => 'text/html,application/xhtml+xml,*/*;q=0.8' ) + self::headers(), 'limit_response_size' => 12 * MB_IN_BYTES ) );
            if ( is_wp_error( $r ) ) {
                /* translators: %s: reason */
                return new WP_Error( 'fetch_failed', sprintf( __( 'Could not fetch the URL: %s', 'ai-site-importer' ), $r->get_error_message() ) );
            }
            $code = (int) wp_remote_retrieve_response_code( $r );
            $to   = wp_remote_retrieve_header( $r, 'location' );
            if ( $code >= 300 && $code < 400 && $to ) {
                $url = self::abs( is_array( $to ) ? end( $to ) : $to, $url );
                continue;
            }
            $body = (string) wp_remote_retrieve_body( $r );
            $wall = preg_match( '/cf-chl|challenge-platform|Just a moment|captcha-delivery|_Incapsula_|Attention Required/i', substr( $body, 0, 20000 ) );
            if ( in_array( $code, array( 401, 403, 429, 503 ), true ) || $wall && strlen( $body ) < 60000 ) {
                return new WP_Error( 'wall', __( 'This website lets only people in, no programs. Export it with SiteMirror on that website, or save the page in your browser and import the ZIP.', 'ai-site-importer' ) );
            }
            if ( $code < 200 || $code >= 400 ) {
                /* translators: %d: HTTP status code */
                return new WP_Error( 'bad_status', sprintf( __( 'The URL returned HTTP %d.', 'ai-site-importer' ), $code ) );
            }
            if ( strlen( trim( $body ) ) < 60 || false === strpos( $body, '<' ) ) {
                return new WP_Error( 'not_html', __( 'The URL did not return an HTML page.', 'ai-site-importer' ) );
            }
            return array( 'html' => self::utf8( $body, wp_remote_retrieve_header( $r, 'content-type' ) ), 'url' => preg_replace( '/#.*$/s', '', $url ) );
        }
        return new WP_Error( 'loop', __( 'This address keeps sending us on to another one.', 'ai-site-importer' ) );
    }

    /** Every address in the page becomes complete. Scripts keep their text. */
    private static function complete( $html, $base ) {
        $hold = array();
        $html = preg_replace_callback( '#(<script\b[^>]*>)(.*?)(</script\s*>)#is', static function ( $m ) use ( &$hold ) {
            $k          = '%%smwpkeep' . count( $hold ) . '%%';
            $hold[ $k ] = $m[2];
            return $m[1] . $k . $m[3];
        }, $html ) ?? $html;
        $html = preg_replace_callback( '#(<style\b[^>]*>)(.*?)(</style\s*>)#is', static fn( $m ) => $m[1] . self::css( $m[2], static fn( $u ) => self::abs( $u, $base ) ) . $m[3], $html ) ?? $html;
        $html = preg_replace_callback( '/<[a-z][^\s>\/]*(?:\s(?:[^>"\']++|"[^"]*"|\'[^\']*\')*)?>/i', static function ( $t ) use ( $base ) {
            return preg_replace_callback( '/(\s)([\w:.@-]+)(\s*=\s*)(?|"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))/', static function ( $m ) use ( $base ) {
                $name = strtolower( $m[2] );
                $raw  = $m[4];
                $v    = html_entity_decode( $raw, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
                if ( 'style' === $name ) {
                    if ( false === stripos( $v, 'url(' ) ) {
                        return $m[0];
                    }
                    $new = self::css( $v, static fn( $u ) => self::abs( $u, $base ) );
                } elseif ( preg_match( '/srcset$/', $name ) ) {
                    $new = self::srcset( $v, static fn( $u ) => self::abs( $u, $base ) );
                } elseif ( in_array( $name, array( 'href', 'src', 'poster', 'action', 'formaction', 'xlink:href', 'background', 'data' ), true ) || 0 === strpos( $name, 'data-' ) && preg_match( '#^(?:\.{0,2}/)?[^\s{}\[\]<>"]+\.(?:' . implode( '|', array_keys( self::TYPES ) ) . ')(?:[?\#][^\s]*)?$#i', $v ) ) {
                    $new = self::abs( $v, $base );
                } else {
                    return $m[0];
                }
                return $new === $v ? $m[0] : $m[1] . $m[2] . '="' . esc_attr( $new ) . '"';
            }, $t[0] ) ?? $t[0];
        }, $html ) ?? $html;
        // A shop made with this plugin on the other website shows its own products, not ours.
        $html = preg_replace( '/\sdata-smx=(?=["\'](?:shop|loop)["\'])/', ' data-smx-was=', $html ) ?? $html;
        return strtr( $html, $hold );
    }

    public static function srcset( $v, $do ) {
        // An address may hold a comma; the next candidate starts after a comma with a space, or after a size.
        preg_match_all( '/\s*([^\s,]\S*[^\s,]|[^\s,])(?:\s+([\d.]+[wxh]))?\s*(?:,|$)/', $v, $m, PREG_SET_ORDER );
        return implode( ', ', array_map( static fn( $x ) => $do( $x[1] ) . ( empty( $x[2] ) ? '' : ' ' . $x[2] ), $m ) );
    }

    /** Runs $do over every address in a style sheet. */
    public static function css( $css, $do ) {
        $css = preg_replace_callback( '/@import\s+(["\'])([^"\']+)\1/i', static fn( $m ) => '@import ' . $m[1] . $do( $m[2] ) . $m[1], $css ) ?? $css;
        return preg_replace_callback( '/url\(\s*(?|"([^"]*)"|\'([^\']*)\'|([^\s"\')]*))\s*\)/i', static function ( $m ) use ( $do ) {
            $u = $m[1];
            if ( '' === $u || '#' === $u[0] || preg_match( '/^(?:data|blob|about):/i', $u ) ) {
                return $m[0];
            }
            $n = $do( $u );
            return $n === $u ? $m[0] : 'url("' . str_replace( array( '"', "\n" ), array( '%22', '' ), $n ) . '")';
        }, $css ) ?? $css;
    }

    /** Counters and advertising of the other website do not come along: they would report your visitors there. */
    private static function untrack( $html ) {
        $who = 'googletagmanager\.com|google-analytics\.com|gtag/js|connect\.facebook\.net|static\.hotjar\.com|clarity\.ms|analytics\.tiktok\.com|snap\.licdn\.com|googlesyndication\.com|doubleclick\.net|bat\.bing\.com|mc\.yandex|cdn\.segment\.com|plausible\.io|matomo\.js|/_vercel/(?:insights|speed-insights)';
        $html = preg_replace( '#<script\b[^>]*\bsrc=["\'][^"\']*(?:' . $who . ')[^"\']*["\'][^>]*>.*?</script\s*>#is', '', $html ) ?? $html;
        $html = preg_replace_callback( '#<script\b(?![^>]*\bsrc=)[^>]*>(.*?)</script\s*>#is', static fn( $m ) => strlen( $m[1] ) < 6000 && preg_match( '~' . $who . '|\bfbq\s*\(\s*["\']init|\bgtag\s*\(\s*["\']config~i', $m[1] ) ? '' : $m[0], $html ) ?? $html;
        return preg_replace( '#<noscript>\s*<(?:iframe|img)\b[^>]*(?:' . $who . '|facebook\.com/tr)[^>]*>(?:\s*</iframe>)?\s*</noscript>#is', '', $html ) ?? $html;
    }

    private static function attributes( $tag ) {
        $out = array();
        preg_match_all( '/\s([\w:.@-]+)(?:\s*=\s*(?|"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+)))?/', $tag, $m, PREG_SET_ORDER );
        foreach ( $m as $a ) {
            $n = strtolower( $a[1] );
            if ( preg_match( '/^(?:class|id|lang|dir|style|data-[a-z0-9_.:-]+)$/D', $n ) && ! isset( $out[ $n ] ) ) {
                $out[ $n ] = html_entity_decode( $a[2] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8' );
            }
        }
        return $out;
    }

    /**
     * Makes the page. Its files follow with step().
     *
     * @return int|WP_Error
     */
    public static function page( $html, $url, array $args = array() ) {
        $parser = new AI_Site_Importer_Parser();
        $base   = preg_match( '#<base\b[^>]*\bhref\s*=\s*["\']?([^"\'\s>]+)#i', $html, $m ) ? self::abs( html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' ), $url ) : $url;
        $html   = preg_replace( '#<base\b[^>]*>#i', '', $html );
        $next   = (bool) preg_match( '#/_next/static/|id=["\']__NEXT_DATA__#', $html );
        $html   = self::complete( self::untrack( $html ), $base );
        $root   = preg_match( '~<html\b(?:[^>"\']++|"[^"]*"|\'[^\']*\')*>~i', $html, $m ) ? self::attributes( $m[0] ) : array();
        $head   = preg_match( '#<head\b[^>]*>(.*?)</head\s*>#is', $html, $m ) ? $m[1] : '';
        $attrs  = preg_match( '~<body\b((?:[^>"\']++|"[^"]*"|\'[^\']*\')*)>~i', $html, $m ) ? trim( $m[1] ) : '';
        $body   = preg_match( '~<body\b(?:[^>"\']++|"[^"]*"|\'[^\']*\')*>(.*)</body\s*>~is', $html, $m ) ? $m[1] : ( preg_match( '~<body\b(?:[^>"\']++|"[^"]*"|\'[^\']*\')*>(.*)$~is', $html, $m ) ? $m[1] : preg_replace( '#^.*?</head\s*>#is', '', $html ) );
        $head   = preg_replace( '#<meta\b[^>]*(?:http-equiv=["\']?(?:content-security-policy|refresh|x-frame-options)|charset=)[^>]*>#i', '', $head ) ?? $head;
        $body = trim( $body );
        $two  = null;
        // A page that is drawn by its own program: that program must see its old address.
        $shell = ! $next && mb_strlen( trim( wp_strip_all_tags( preg_replace( '#<(script|style|noscript)\b.*?</\1\s*>#is', '', $body ) ) ) ) < 80 && preg_match( '#<script\b[^>]*\btype=["\']module["\']|<div\b[^>]*\bid=["\'](?:root|app|__nuxt|svelte)["\']#i', $head . $body );
        if ( $shell || $next || AI_Site_Importer_Living::needed( $head . $body ) ) {
            // The list of its parts names them from the top of the website.
            $list = static fn( $h ) => preg_replace_callback( '#(<script\b[^>]*\btype=["\']importmap["\'][^>]*>)(.*?)(</script\s*>)#is', static fn( $m ) => $m[1] . preg_replace_callback( '~:\s*"(\.{0,2}/[^"]+)"~', static fn( $x ) => ':"' . self::abs( $x[1], $base ) . '"', $m[2] ) . $m[3], $h ) ?? $h;
            $two  = AI_Site_Importer_Living::split( $list( $head ), $list( $body ) );
            $all  = $two['live'][0] . $two['live'][1];
            $head = $next ? $parser->strip_nextjs_payloads( $two['head'] ) : $two['head'];
            $body = $next ? $parser->strip_nextjs_payloads( $two['body'] ) : $two['body'];
        }
        $title = trim( (string) ( $args['page_title'] ?? '' ) );
        if ( '' === $title ) {
            $title = preg_match( '#<title\b[^>]*>(.*?)</title#is', $head, $m ) ? trim( html_entity_decode( wp_strip_all_tags( $m[1] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) : '';
        }
        $status = in_array( $args['post_status'] ?? '', array( 'draft', 'publish', 'pending', 'private' ), true ) ? $args['post_status'] : 'draft';
        $slug   = sanitize_title( basename( untrailingslashit( (string) wp_parse_url( $url, PHP_URL_PATH ) ) ) );
        kses_remove_filters();
        $id = wp_insert_post( array( 'post_title' => wp_slash( '' !== $title ? $title : __( 'Imported Page', 'ai-site-importer' ) ), 'post_name' => preg_replace( '/-(?:html?|php|aspx?)$/', '', $slug ), 'post_status' => $status, 'post_type' => 'page', 'post_content' => wp_slash( "<!-- wp:html -->\n" . $body . "\n<!-- /wp:html -->" ) ), true );
        kses_init();
        if ( is_wp_error( $id ) || ! $id ) {
            return new WP_Error( 'create_failed', __( 'Could not create the page.', 'ai-site-importer' ) );
        }
        update_post_meta( $id, '_ai_site_importer_page', 1 );
        update_post_meta( $id, '_ai_site_importer_head', wp_slash( $head ) );
        update_post_meta( $id, '_ai_site_importer_body_attrs', wp_slash( $attrs ) );
        update_post_meta( $id, self::SOURCE, esc_url_raw( $url ) );
        update_post_meta( $id, '_smwp_keep_layout', '1' );
        update_post_meta( $id, '_smwp_html_attributes', wp_slash( $root ) );
        update_post_meta( $id, self::COPY, 1 );
        update_post_meta( $id, AI_Site_Importer_Chrome::HIDDEN, 1 ); // It has a header and footer of its own.
        update_post_meta( $id, self::TODO, wp_slash( array( 'todo' => self::needs( ( $two ? $all : $head . $body ) . ' style="' . ( $root['style'] ?? '' ) . '"' ), 'have' => array(), 'no' => array(), 'bytes' => 0 ) ) );
        $two && AI_Site_Importer_Living::keep( $id, $two['live'] );
        return (int) $id;
    }

    /** Files a page asks for: address => kind. */
    private static function needs( $html ) {
        $out = array();
        $add = static function ( $u, $kind = '' ) use ( &$out ) {
            $u = trim( html_entity_decode( $u, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
            if ( preg_match( '#^https?://#i', $u ) && ! self::here( $u ) ) {
                $u         = preg_replace( '/#.*$/s', '', $u );
                $out[ $u ] = $kind ?: ( self::TYPES[ self::ext( $u ) ] ?? '' );
            }
        };
        preg_match_all( '#<link\b[^>]*>#i', $html, $m );
        foreach ( $m[0] as $t ) {
            if ( preg_match( '/\srel=["\']?([^"\'>]+)/i', $t, $r ) && preg_match( '/\shref="([^"]*)"|\shref=\'([^\']*)\'/i', $t, $h ) ) {
                $u = $h[1] ?: ( $h[2] ?? '' );
                if ( preg_match( '/stylesheet/i', $r[1] ) || preg_match( '/\sas=["\']style/i', $t ) ) {
                    $add( $u, 'css' );
                } elseif ( preg_match( '/icon/i', $r[1] ) ) {
                    $add( $u, 'img' );
                } elseif ( preg_match( '/modulepreload/i', $r[1] ) ) {
                    $add( $u, 'js' );
                } elseif ( preg_match( '/preload|prefetch/i', $r[1] ) && isset( self::TYPES[ self::ext( $u ) ] ) ) {
                    $add( $u );
                }
            }
        }
        preg_match_all( '#<script\b[^>]*\ssrc=["\']([^"\']+)#i', $html, $m );
        array_map( static fn( $u ) => $add( $u, 'js' ), $m[1] );
        preg_match_all( '#<(img|source|video|audio|input|embed|image|use)\b((?:[^>"\']++|"[^"]*"|\'[^\']*\')*)>#i', $html, $m, PREG_SET_ORDER );
        foreach ( $m as $t ) {
            preg_match_all( '/\s([\w:-]+)\s*=\s*(?|"([^"]*)"|\'([^\']*)\')/', $t[2], $a, PREG_SET_ORDER );
            foreach ( $a as $x ) {
                $n = strtolower( $x[1] );
                if ( preg_match( '/srcset$/', $n ) ) {
                    self::srcset( html_entity_decode( $x[2], ENT_QUOTES | ENT_HTML5, 'UTF-8' ), static function ( $u ) use ( $add ) {
                        $add( $u, isset( self::TYPES[ self::ext( $u ) ] ) ? '' : 'img' );
                        return $u;
                    } );
                } elseif ( in_array( $n, array( 'src', 'poster', 'href', 'xlink:href', 'data-src', 'data-lazy-src', 'data-original' ), true ) ) {
                    $add( $x[2], isset( self::TYPES[ self::ext( $x[2] ) ] ) ? '' : ( in_array( strtolower( $t[1] ), array( 'video', 'audio' ), true ) && 'src' === $n ? 'media' : 'img' ) );
                }
            }
        }
        // Everything else that ends like a file: styles, data for sliders, settings in scripts.
        $text = str_replace( '\\/', '/', html_entity_decode( $html, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
        preg_match_all( '#https?://[^\s"\'<>()\\\\]+?\.(?:' . implode( '|', array_keys( array_diff_key( self::TYPES, array( 'json' => 1, 'js' => 1, 'mjs' => 1 ) ) ) ) . ')(?:\?[^\s"\'<>()\\\\]*)?(?=["\'\s<>()\\\\,]|$)#i', $text, $m );
        array_map( $add, $m[0] );
        self::css( implode( ' ', preg_match_all( '/url\([^)]*\)/i', $text, $m ) ? $m[0] : array() ), static function ( $u ) use ( $add ) {
            $add( $u, isset( self::TYPES[ self::ext( $u ) ] ) ? '' : 'img' );
            return $u;
        } );
        return array_slice( array_filter( $out, static fn( $k, $u ) => ! preg_match( '#^https?://(?:www\.)?(?:youtube|youtu|vimeo|google|maps\.google|facebook|instagram|twitter|x)\.[a-z]+/#i', $u ), ARRAY_FILTER_USE_BOTH ), 0, self::FILES, true );
    }

    private static function here( $url ) {
        return 0 === strcasecmp( (string) wp_parse_url( $url, PHP_URL_HOST ) . wp_parse_url( $url, PHP_URL_PORT ), (string) wp_parse_url( home_url(), PHP_URL_HOST ) . wp_parse_url( home_url(), PHP_URL_PORT ) );
    }

    /* ---- The files -------------------------------------------------------------------- */

    /**
     * Fetches for some seconds, several files at once.
     *
     * @return array left, have, no
     */
    public static function step( $id, $seconds = 18 ) {
        $s = get_post_meta( $id, self::TODO, true );
        if ( ! is_array( $s ) ) {
            return array( 'left' => 0, 'have' => 0, 'no' => 0 );
        }
        $end  = microtime( true ) + $seconds;
        $from = (string) get_post_meta( $id, self::SOURCE, true );
        $tmp  = trailingslashit( get_temp_dir() );
        while ( $s['todo'] && microtime( true ) < $end ) {
            uasort( $s['todo'], static fn( $a, $b ) => array_search( $a, array( 'css', 'font', 'js', 'img', 'json', '', 'media' ), true ) <=> array_search( $b, array( 'css', 'font', 'js', 'img', 'json', '', 'media' ), true ) );
            $ask = array();
            foreach ( $s['todo'] as $url => $kind ) {
                unset( $s['todo'][ $url ] );
                $ext  = self::ext( $url );
                $file = isset( self::TYPES[ $ext ] ) ? self::place( $url, $ext ) : '';
                // Fetched for another page of the same website already.
                if ( $file && is_file( self::dir() . $file ) && filemtime( self::dir() . $file ) > time() - DAY_IN_SECONDS ) {
                    self::took( $s, $url, $file );
                    continue;
                }
                if ( ! self::allowed( $url ) || $s['bytes'] > 600 * MB_IN_BYTES ) {
                    $s['no'][] = $url;
                    continue;
                }
                $ask[ $url ] = array( 'url' => self::encode( $url ), 'type' => 'GET', 'headers' => self::headers( $from ), 'options' => array( 'filename' => $tmp . 'smwp-' . md5( $url . $id ), 'timeout' => 'media' === $kind ? 90 : 25, 'connect_timeout' => 10, 'follow_redirects' => false, 'max_bytes' => self::MOST, 'verify' => ABSPATH . WPINC . '/certificates/ca-bundle.crt' ) );
                if ( count( $ask ) >= ( 'media' === $kind ? 2 : 8 ) ) {
                    break;
                }
            }
            if ( ! $ask ) {
                continue;
            }
            $got = \WpOrg\Requests\Requests::request_multiple( $ask );
            foreach ( $ask as $url => $a ) {
                $r    = $got[ $url ] ?? null;
                $path = $a['options']['filename'];
                $ok   = $r instanceof \WpOrg\Requests\Response;
                $to   = $ok ? $r->headers['location'] : '';
                if ( $ok && $r->status_code >= 300 && $r->status_code < 400 && $to && ( $s['hops'][ $url ] ?? 0 ) < 4 ) {
                    $to                = self::abs( $to, $url );
                    $s['also'][ $to ][] = $url; // The page knows it under its first address.
                    $s['hops'][ $to ]  = ( $s['hops'][ $url ] ?? 0 ) + 1;
                    $s['todo'][ $to ]  = self::TYPES[ self::ext( $to ) ] ?? ( self::TYPES[ self::ext( $url ) ] ?? '' );
                } elseif ( $ok && 200 === (int) $r->status_code && is_file( $path ) && filesize( $path ) && filesize( $path ) < self::MOST ) {
                    $type = strtolower( trim( explode( ';', (string) $r->headers['content-type'] )[0] ) );
                    $ext  = self::ext( $url );
                    // The server knows best, except where it does not say.
                    $real = self::MIME[ $type ] ?? '';
                    $ext  = isset( self::TYPES[ $ext ] ) && ( ! $real || self::TYPES[ $real ] === self::TYPES[ $ext ] || 'text/plain' === $type ) ? $ext : $real;
                    if ( ! $ext || 'text/html' === $type ) {
                        $s['no'][] = $url;
                    } else {
                        $file = self::place( $url, $ext );
                        $full = self::dir() . $file;
                        wp_mkdir_p( dirname( $full ) );
                        $s['bytes'] += filesize( $path );
                        if ( @rename( $path, $full ) || @copy( $path, $full ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
                            chmod( $full, 0644 );
                            self::took( $s, $url, $file );
                        } else {
                            $s['no'][] = $url;
                        }
                    }
                } else {
                    $s['no'][] = $url;
                }
                is_file( $path ) && wp_delete_file( $path );
            }
            update_post_meta( $id, self::TODO, wp_slash( $s ) );
        }
        update_post_meta( $id, self::TODO, wp_slash( $s ) );
        if ( ! $s['todo'] ) {
            self::settle( $id, $s );
        }
        return array( 'left' => count( $s['todo'] ), 'have' => count( $s['have'] ), 'no' => count( $s['no'] ) );
    }

    private static function encode( $url ) {
        return preg_replace_callback( '/[^\x21-\x7e]+/', static fn( $m ) => rawurlencode( $m[0] ), str_replace( ' ', '%20', $url ) );
    }

    /** A file is here. Style sheets and programs name further files. */
    private static function took( array &$s, $url, $file ) {
        $s['have'][ $url ] = $file;
        foreach ( $s['also'][ $url ] ?? array() as $first ) {
            $s['have'][ $first ] = $file;
            foreach ( $s['also'][ $first ] ?? array() as $f ) {
                $s['have'][ $f ] = $file;
            }
        }
        $kind = self::TYPES[ strtolower( pathinfo( $file, PATHINFO_EXTENSION ) ) ] ?? '';
        $new  = array();
        if ( 'css' === $kind ) {
            $text = (string) file_get_contents( self::source( $file ) );
            self::css( $text, static function ( $u ) use ( $url, &$new ) {
                $a = preg_replace( '/#.*$/s', '', self::abs( $u, $url ) );
                if ( preg_match( '#^https?://#i', $a ) ) {
                    $new[ $a ] = self::TYPES[ self::ext( $a ) ] ?? '';
                }
                return $u;
            } );
        } elseif ( 'js' === $kind && filesize( self::dir() . $file ) < 4 * MB_IN_BYTES ) {
            $text = (string) file_get_contents( self::source( $file ) );
            // import "./part.js", import("./part.js"), and files a program names from the top of the website.
            preg_match_all( '~(?:\bfrom\s*|\bimport\s*\(?\s*)(["\'`])((?:\.{1,2}/|/|https?://)[^"\'`\s]+?\.(?:m?js|css|json)(?:\?[^"\'`\s]*)?)\1~', $text, $m );
            preg_match_all( '~(["\'`])((?:/|\./|https?://)[\w./@%+=\~-]+\.(?:png|jpe?g|webp|avif|gif|svg|ico|woff2?|ttf|mp4|webm|css|js|json|lottie))\1~i', $text, $n );
            preg_match_all( '~["\'`]((?:assets|static|images|img|fonts)/[\w./@%+=\~-]+\.(?:png|jpe?g|webp|avif|gif|svg|woff2?|mp4|webm|css|js))["\'`]~i', $text, $v );
            foreach ( array_slice( array_unique( array_merge( $m[2], $n[2], array_map( static fn( $x ) => '/' . $x, $v[1] ) ) ), 0, 400 ) as $u ) {
                $a = self::abs( $u, $url );
                if ( wp_parse_url( $a, PHP_URL_HOST ) === wp_parse_url( $url, PHP_URL_HOST ) ) {
                    $new[ $a ] = self::TYPES[ self::ext( $a ) ] ?? '';
                }
            }
        }
        foreach ( $new as $a => $k ) {
            if ( ! isset( $s['have'][ $a ], $s['todo'][ $a ] ) && ! isset( $s['have'][ $a ] ) && ! in_array( $a, $s['no'], true ) && ! self::here( $a ) && count( $s['have'] ) + count( $s['todo'] ) < self::FILES ) {
                $s['todo'][ $a ] = $k;
            }
        }
    }

    /** The untouched text of a style sheet or program; the one in use has new addresses. */
    private static function source( $file ) {
        $full = self::dir() . $file;
        $keep = $full . '.orig.txt';
        if ( ! is_file( $keep ) || filemtime( $keep ) < filemtime( $full ) - 1 && false === strpos( (string) file_get_contents( $full, false, null, 0, 40 ), '/*smwp*/' ) ) {
            copy( $full, $keep );
        }
        return $keep;
    }

    /** Everything is here: style sheets, programs and the page get the new addresses. */
    private static function settle( $id, array $s ) {
        $url  = self::dir( true );
        $dir  = self::dir();
        $at   = static fn( $file ) => $url . implode( '/', array_map( 'rawurlencode', explode( '/', $file ) ) );
        $find = static function ( $a ) use ( $s, $at ) {
            $hash = strstr( $a, '#' );
            $k    = false === $hash ? $a : substr( $a, 0, -strlen( $hash ) );
            return isset( $s['have'][ $k ] ) ? $at( $s['have'][ $k ] ) . ( $hash ?: '' ) : $a;
        };
        foreach ( $s['have'] as $from => $file ) {
            $kind = self::TYPES[ strtolower( pathinfo( $file, PATHINFO_EXTENSION ) ) ] ?? '';
            if ( 'css' === $kind ) {
                file_put_contents( $dir . $file, '/*smwp*/' . self::css( (string) file_get_contents( self::source( $file ) ), static fn( $u ) => $find( self::abs( $u, $from ) ) ) );
            } elseif ( 'js' === $kind && filesize( $dir . $file ) < 4 * MB_IN_BYTES ) {
                $text = (string) file_get_contents( self::source( $file ) );
                $new  = preg_replace_callback( '~(["\'`])((?:/|https?://)[\w./@%+=\~-]+\.(?:png|jpe?g|webp|avif|gif|svg|ico|woff2?|ttf|mp4|webm|css|js|mjs|json|lottie))\1~i', static function ( $m ) use ( $find, $from ) {
                    $a = self::abs( $m[2], $from );
                    $n = $find( $a );
                    return $n === $a ? $m[0] : $m[1] . $n . $m[1];
                }, $text );
                // Vite puts "/" in front of these names by itself.
                if ( null !== $new && false !== strpos( $new, '__vite' ) ) {
                    $new = preg_replace_callback( '~(["\'])((?:[\w-]+/)+[\w.@-]+\.(?:js|css))\1~', static function ( $m ) use ( $find, $from ) {
                        $a = self::abs( '/' . $m[2], $from );
                        $n = $find( $a );
                        return $n === $a ? $m[0] : $m[1] . ltrim( (string) wp_parse_url( $n, PHP_URL_PATH ), '/' ) . $m[1];
                    }, $new );
                }
                if ( null !== $new && $new !== $text ) {
                    file_put_contents( $dir . $file, '/*smwp*/' . $new );
                }
            }
        }
        // In the page an address stands plain, with &amp;, or with \/ inside a script.
        $map = array();
        foreach ( $s['have'] as $from => $file ) {
            foreach ( array( $from, str_replace( ' ', '%20', $from ) ) as $f ) {
                $map[ $f ]                              = $at( $file );
                $map[ esc_attr( $f ) ]                  = $at( $file );
                $map[ str_replace( '&', '&#038;', $f ) ] = $at( $file );
                $map[ str_replace( '/', '\\/', $f ) ]    = str_replace( '/', '\\/', $at( $file ) );
            }
        }
        // Longest first, and only where the address ends: /a.js must not touch /a.json.
        $swap = static function ( $text ) use ( $map ) {
            return preg_replace_callback( '~https?:(?:\\\\?/){2}[^\s"\'<>()]+~i', static function ( $m ) use ( $map ) {
                $u = $m[0];
                if ( isset( $map[ $u ] ) ) {
                    return $map[ $u ];
                }
                foreach ( array( ',', '&quot;', '&#039;', '&#34;', '#', '\\', ';', '&#39;' ) as $stop ) {
                    $p = strpos( $u, $stop );
                    if ( $p && isset( $map[ substr( $u, 0, $p ) ] ) ) {
                        return $map[ substr( $u, 0, $p ) ] . substr( $u, $p );
                    }
                }
                return $u;
            }, $text ) ?? $text;
        };
        $head = $swap( (string) get_post_meta( $id, '_ai_site_importer_head', true ) );
        // The fingerprint belongs to the untouched file; a preconnect to the old place is of no use.
        $clean = static fn( $h ) => preg_replace_callback( '#<(?:link|script)\b[^>]*>#i', static fn( $m ) => false !== strpos( $m[0], 'sitemirror-copies' ) ? preg_replace( '/\s(?:integrity|crossorigin|nonce)(?:=(?:"[^"]*"|\'[^\']*\'|[^\s>]+))?/i', '', $m[0] ) : $m[0], $h ) ?? $h;
        kses_remove_filters();
        wp_update_post( array( 'ID' => $id, 'post_content' => wp_slash( $clean( $swap( get_post_field( 'post_content', $id, 'raw' ) ) ) ) ) );
        kses_init();
        update_post_meta( $id, '_ai_site_importer_head', wp_slash( $clean( $head ) ) );
        update_post_meta( $id, '_ai_site_importer_body_attrs', wp_slash( $swap( (string) get_post_meta( $id, '_ai_site_importer_body_attrs', true ) ) ) );
        $root = get_post_meta( $id, '_smwp_html_attributes', true );
        update_post_meta( $id, '_smwp_html_attributes', wp_slash( array_map( $swap, is_array( $root ) ? $root : array() ) ) );
        if ( '' !== (string) get_post_meta( $id, AI_Site_Importer_Living::OF, true ) ) {
            AI_Site_Importer_Living::keep( $id, array( $clean( $swap( (string) get_post_meta( $id, AI_Site_Importer_Living::HEAD, true ) ) ), $clean( $swap( (string) get_post_meta( $id, AI_Site_Importer_Living::BODY, true ) ) ) ) );
            AI_Site_Importer_Living::files( $id, $s['have'] );
        }
        delete_post_meta( $id, self::TODO );
        AI_Site_Importer_Cache::later();
    }

    /** Links between the pages that were copied lead to the copies. */
    public static function relink( array $ids ) {
        $map  = array();
        $same = static fn( $u, $q = true ) => strtolower( preg_replace( array( '#^https?://(?:www\.)?#i', $q ? '~\#.*$~s' : '~[?\#].*$~s', '~/(?:index\.(?:html?|php))?(?=\?|$)~i' ), '', $u ) );
        foreach ( get_posts( array( 'post_type' => 'page', 'post_status' => array( 'publish', 'draft', 'pending', 'private' ), 'numberposts' => 500, 'meta_key' => self::COPY, 'orderby' => 'ID', 'order' => 'ASC' ) ) as $p ) {
            $map[ $same( get_post_meta( $p->ID, self::SOURCE, true ) ) ] = $p->ID;
        }
        foreach ( array_map( 'absint', $ids ) as $id ) {
            if ( ! get_post_meta( $id, self::COPY, true ) ) {
                continue;
            }
            $html = get_post_field( 'post_content', $id, 'raw' );
            $new  = preg_replace_callback( '#(<a\b(?:[^>"\']++|"[^"]*"|\'[^\']*\')*?\shref=")(https?://[^"]+)"#i', static function ( $m ) use ( $map, $same ) {
                $u = html_entity_decode( $m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
                $k = isset( $map[ $same( $u ) ] ) ? $same( $u ) : $same( $u, false );
                return isset( $map[ $k ] ) ? $m[1] . esc_url( get_permalink( $map[ $k ] ) . strstr( $u, '#' ) ) . '"' : $m[0];
            }, $html );
            if ( null !== $new && $new !== $html ) {
                $alive = AI_Site_Importer_Living::alive( $id );
                kses_remove_filters();
                wp_update_post( array( 'ID' => $id, 'post_content' => wp_slash( $new ) ) );
                kses_init();
                $alive && AI_Site_Importer_Living::same( $id );
            }
        }
    }

    public static function ajax() {
        check_ajax_referer( 'ai_site_importer_site_import', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Not allowed.', 'ai-site-importer' ) ), 403 );
        }
        function_exists( 'set_time_limit' ) && @set_time_limit( 180 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
        $ids  = array_slice( array_filter( array_map( 'absint', explode( ',', sanitize_text_field( wp_unslash( $_POST['ids'] ?? '' ) ) ) ) ), 0, 200 );
        $all  = array( 'left' => 0, 'have' => 0, 'no' => 0 );
        $time = microtime( true );
        foreach ( $ids as $id ) {
            if ( ! get_post_meta( $id, self::COPY, true ) ) {
                continue;
            }
            $left = 18 - ( microtime( true ) - $time );
            $s    = $left > 1 ? self::step( $id, $left ) : array( 'left' => count( get_post_meta( $id, self::TODO, true )['todo'] ?? array() ), 'have' => 0, 'no' => 0 );
            foreach ( $all as $k => $v ) {
                $all[ $k ] = $v + $s[ $k ];
            }
        }
        if ( ! $all['left'] ) {
            self::relink( $ids );
            AI_Site_Importer_Living::pages();
            $all['live'] = AI_Site_Importer_Living::trials( $ids );
        }
        // On request the first page becomes the front page.
        $front = absint( $_POST['front'] ?? 0 );
        if ( ! $all['left'] && $front && 'publish' === get_post_status( $front ) && get_post_meta( $front, self::COPY, true ) ) {
            update_option( 'show_on_front', 'page' );
            update_option( 'page_on_front', $front );
            AI_Site_Importer_Cache::later();
        }
        wp_send_json_success( $all );
    }

    /** Styles and programs of the plugins of this website stay out of an exact copy. */
    public static function alone( $page_id ) {
        if ( ! get_post_meta( $page_id, self::COPY, true ) || preg_match( '/\[[a-z][\w-]+[^\]]*\]/i', wp_strip_all_tags( preg_replace( '#<(script|style)\b.*?</\1\s*>#is', '', get_post_field( 'post_content', $page_id, 'raw' ) ) ) ) ) {
            return false;
        }
        $out = static function () {
            foreach ( array( wp_scripts(), wp_styles() ) as $all ) {
                foreach ( $all->queue as $h ) {
                    preg_match( '/^(?:admin-bar|dashicons|smwp|ais|ai-site|query-monitor)/', $h ) || $all->dequeue( $h );
                }
            }
        };
        foreach ( array( array( 'wp_enqueue_scripts', PHP_INT_MAX ), array( 'wp_head', 7 ), array( 'wp_footer', 19 ) ) as $h ) {
            add_action( $h[0], $out, $h[1] );
        }
        foreach ( array( 'woocommerce_output_all_notices', 'wc_no_js' ) as $f ) {
            remove_action( 'wp_footer', $f );
        }
        return true;
    }

    /* ---- While the copy is shown -------------------------------------------------------- */

    /** A program of a copied page asks for a file under its old path: it gets the copy. */
    public static function missing() {
        if ( ! is_404() ) {
            return;
        }
        $path = rawurldecode( (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
        $ext  = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
        if ( ( '' === $ext || 'html' === $ext ) && is_dir( self::dir() ) && ( $to = AI_Site_Importer_Living::route( $path ) ) ) {
            wp_safe_redirect( $to, 302 );
            exit;
        }
        $from = (string) ( $_SERVER['HTTP_REFERER'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
        if ( ! isset( self::TYPES[ $ext ] ) || false !== strpos( $path, '..' ) || ! $from || ! self::here( $from ) || ! is_dir( self::dir() ) ) {
            return;
        }
        foreach ( (array) glob( self::dir() . '*', GLOB_ONLYDIR ) as $host ) {
            $file = self::place( 'http://' . basename( $host ) . $path, $ext );
            if ( is_file( self::dir() . $file ) ) {
                wp_safe_redirect( self::dir( true ) . implode( '/', array_map( 'rawurlencode', explode( '/', $file ) ) ), 302 );
                exit;
            }
        }
    }

    /** The last page of a copied website was deleted for good: its files go too. */
    public static function gone( $id ) {
        if ( ! get_post_meta( $id, self::COPY, true ) ) {
            return;
        }
        $others = get_posts( array( 'post_type' => 'page', 'post_status' => array( 'publish', 'draft', 'pending', 'private', 'trash' ), 'numberposts' => 1, 'exclude' => array( $id ), 'meta_key' => self::COPY, 'fields' => 'ids' ) );
        if ( $others || ! is_dir( self::dir() ) ) {
            return;
        }
        // Somebody may have used a picture elsewhere.
        global $wpdb;
        if ( $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE ID <> %d AND post_status <> 'inherit' AND post_content LIKE %s LIMIT 1", $id, '%sitemirror-copies/%' ) ) ) {
            return;
        }
        require_once ABSPATH . 'wp-admin/includes/file.php';
        if ( WP_Filesystem() ) {
            $GLOBALS['wp_filesystem']->delete( self::dir(), true );
        }
    }
}
