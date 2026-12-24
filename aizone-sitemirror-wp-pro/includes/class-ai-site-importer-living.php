<?php
/**
 * v15.25.0: a copied page whose own program keeps running.
 *
 * Websites made with Nuxt, SvelteKit or a program like them build their menu, sliders and lower sections in the
 * browser. Without that program a copy is half a page. So such a page is kept twice: the living one, which visitors
 * see, and a still one in the page itself, which WordPress and the editor know. As soon as somebody changes the page,
 * the still one is shown, because the program would put its own words back.
 */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Living {

    const HEAD = '_smwp_live_head';
    const BODY = '_smwp_live_body';
    const OF   = '_smwp_live_of';     // Fingerprint of the still page. A change shows there.
    const CDN  = '%%SMWP-CDN%%';

    public static function register() {
        add_action( 'wp_ajax_smwp_copy_file', AI_Site_Importer_Trouble::safe( array( __CLASS__, 'file' ), 'wp_ajax_smwp_copy_file' ) );
        add_action( 'wp_ajax_smwp_copy_still', AI_Site_Importer_Trouble::safe( array( __CLASS__, 'still' ), 'wp_ajax_smwp_copy_still' ) );
        add_action( 'transition_post_status', array( __CLASS__, 'moved' ), 10, 3 );
        add_action( 'before_delete_post', array( __CLASS__, 'moved_away' ) );
    }

    /** Does this page need its own program? Next.js and empty pages are recognised by the copier. */
    public static function needed( $html ) {
        return (bool) preg_match( '~\sid=["\']__NUXT_DATA__|window\.__NUXT__\s*=|["\'(=/]_nuxt/|__sveltekit_\w+\s*=|\sid=["\']___gatsby|window\.__remixContext|\sng-version=~', $html );
    }

    /* ---- Two pages in one ------------------------------------------------------------- */

    /** Keeps the living page and returns what the still one starts with. */
    public static function split( $head, $body ) {
        $live = array(
            preg_replace_callback( '#(<script\b[^>]*>)(.*?)(</script\s*>)#is', static fn( $m ) => $m[1] . preg_replace( '/\bcdnURL\s*:\s*""/', 'cdnURL:"' . self::CDN . '"', $m[2] ) . $m[3], $head ) ?? $head,
            preg_replace_callback( '#(<script\b[^>]*>)(.*?)(</script\s*>)#is', static fn( $m ) => $m[1] . preg_replace( '/\bcdnURL\s*:\s*""/', 'cdnURL:"' . self::CDN . '"', $m[2] ) . $m[3], $body ) ?? $body,
        );
        return array( 'live' => $live, 'head' => self::quiet( $head ), 'body' => self::shown( self::quiet( $body ) ) );
    }

    /** Without its program: no scripts, except what search engines read. */
    private static function quiet( $html ) {
        $html = preg_replace( '#<script\b(?![^>]*application/ld\+json)[^>]*>.*?</script\s*>#is', '', $html ) ?? $html;
        return preg_replace( '#<link\b[^>]*\b(?:rel=["\']?(?:modulepreload|prefetch|dns-prefetch)|as=["\']?(?:script|fetch))[^>]*>#i', '', $html ) ?? $html;
    }

    /** What the program would have faded in is simply there. */
    private static function shown( $html ) {
        return preg_replace_callback( '/(\sstyle=")([^"]*\bopacity:\s*0(?:\.0+)?(?:;|")?[^"]*)"/i', static fn( $m ) => $m[1] . preg_replace( array( '/(?:^|;)\s*opacity:\s*0(?:\.0+)?\s*(?=;|$)/i', '/(?:^|;)\s*(?:transform|filter|-webkit-filter|will-change):[^;]*/i' ), '', $m[2] ) . '"', $html ) ?? $html;
    }

    public static function keep( $id, array $live ) {
        update_post_meta( $id, self::HEAD, wp_slash( $live[0] ) );
        update_post_meta( $id, self::BODY, wp_slash( $live[1] ) );
        self::same( $id );
    }

    /** The still page as it is now belongs to the living one. */
    public static function same( $id ) {
        clean_post_cache( $id );
        update_post_meta( $id, self::OF, md5( (string) get_post_field( 'post_content', $id, 'raw' ) ) );
    }

    /** Has a living page, and nobody has changed the still one. */
    public static function alive( $id ) {
        $of = (string) get_post_meta( $id, self::OF, true );
        return '' !== $of && md5( (string) get_post_field( 'post_content', $id, 'raw' ) ) === $of;
    }

    /* ---- The list of files and pages --------------------------------------------------- */

    private static function host( $id ) {
        $p = wp_parse_url( (string) get_post_meta( $id, AI_Site_Importer_Copier::SOURCE, true ) );
        return array( ( $p['scheme'] ?? 'https' ) . '://' . ( $p['host'] ?? '' ) . ( isset( $p['port'] ) ? ':' . $p['port'] : '' ), strtolower( preg_replace( '/[^a-z0-9.-]/i', '', $p['host'] ?? 'site' ) ) . ( isset( $p['port'] ) ? '-' . (int) $p['port'] : '' ), $p['path'] ?? '/', isset( $p['query'] ) ? '?' . $p['query'] : '' );
    }

    private static function key( $url, $site ) {
        return 0 === strpos( $url . '/', $site . '/' ) ? substr( $url, strlen( $site ) ) : $url;
    }

    /** Reads or adds to the list of a website. Several requests may do so at once. */
    private static function book( $folder, array $files = array(), $pages = null ) {
        $dir = AI_Site_Importer_Copier::folder() . $folder;
        if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
            return array( 'f' => array(), 'p' => array() );
        }
        $h = fopen( $dir . '/smwp-map.json', 'c+b' );
        if ( ! $h ) {
            return array( 'f' => array(), 'p' => array() );
        }
        flock( $h, LOCK_EX );
        $now = json_decode( (string) stream_get_contents( $h ), true );
        $now = array_merge( array( 'f' => array(), 'p' => array() ), is_array( $now ) ? $now : array() );
        if ( $files || null !== $pages ) {
            $now['f'] = $files + $now['f'];
            $now['p'] = null === $pages ? $now['p'] : $pages;
            ftruncate( $h, 0 );
            rewind( $h );
            fwrite( $h, (string) wp_json_encode( $now ) );
            fflush( $h );
            file_put_contents( $dir . '/smwp-map.js', '(function(c){c.f=' . wp_json_encode( (object) $now['f'], JSON_UNESCAPED_SLASHES ) . ';c.p=' . wp_json_encode( (object) $now['p'], JSON_UNESCAPED_SLASHES ) . '})(window.__smwpCopy=window.__smwpCopy||{});', LOCK_EX );
        }
        flock( $h, LOCK_UN );
        fclose( $h );
        return $now;
    }

    /** After the files came: [address => place in our folder]. */
    public static function files( $id, array $have ) {
        list( $site, $folder ) = self::host( $id );
        $list = array();
        foreach ( $have as $from => $file ) {
            $list[ self::key( $from, $site ) ] = AI_Site_Importer_Copier::address( $file );
        }
        self::book( $folder, $list );
    }

    /** Where each copied page is now. */
    public static function pages() {
        $all = array();
        foreach ( get_posts( array( 'post_type' => 'page', 'post_status' => array( 'publish', 'draft', 'pending', 'private' ), 'numberposts' => 500, 'meta_key' => AI_Site_Importer_Copier::COPY, 'orderby' => 'ID', 'order' => 'ASC' ) ) as $p ) {
            list( , $folder, $path ) = self::host( $p->ID );
            $path = preg_replace( '~/(?:index\.(?:html?|php))?$~i', '', $path );
            $all[ $folder ][ strtolower( '' === $path ? '/' : $path ) ] = get_permalink( $p );
        }
        foreach ( $all as $folder => $pages ) {
            is_dir( AI_Site_Importer_Copier::folder() . $folder ) && self::book( $folder, array(), $pages );
        }
        return $all;
    }

    public static function moved( $new, $old, $post ) {
        if ( $new !== $old && 'page' === $post->post_type && get_post_meta( $post->ID, AI_Site_Importer_Copier::COPY, true ) ) {
            self::moved_away( $post->ID );
        }
    }

    public static function moved_away( $id ) {
        static $told = false;
        if ( ! $told && get_post_meta( $id, AI_Site_Importer_Copier::COPY, true ) ) {
            $told = true;
            add_action( 'shutdown', array( __CLASS__, 'pages' ) );
        }
    }

    /** /products/one was typed, or a program led there: the copy of that page. */
    public static function route( $path ) {
        $path = strtolower( preg_replace( '~/(?:index\.(?:html?|php))?$~i', '', $path ) );
        foreach ( (array) glob( AI_Site_Importer_Copier::folder() . '*/smwp-map.json' ) as $file ) {
            $book = json_decode( (string) file_get_contents( $file ), true );
            if ( isset( $book['p'][ $path ] ) ) {
                return $book['p'][ $path ];
            }
        }
        return '';
    }

    /* ---- The living page --------------------------------------------------------------- */

    private static function learning( $id ) {
        return isset( $_GET['smwp_learn'] ) && current_user_can( 'manage_options' ) && wp_verify_nonce( sanitize_key( wp_unslash( $_GET['smwp_learn'] ) ), 'smwp_learn_' . $id );
    }

    public static function show( $id ) {
        // An export takes the still page: a program that was made for another address does not run from a folder of files.
        if ( AI_Site_Importer_Access::canvas() || 0 === strpos( (string) ( $_SERVER['HTTP_USER_AGENT'] ?? '' ), 'SiteMirror-WordPress/' ) || ! self::alive( $id ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
            return false;
        }
        $learn = self::learning( $id );
        list( $site, $folder, $path, $query ) = self::host( $id );
        $dir   = AI_Site_Importer_Copier::folder( true );
        $base  = $dir . rawurlencode( $folder );
        $fill  = static fn( $h ) => str_replace( self::CDN, $base, (string) $h );
        $head  = $fill( get_post_meta( $id, self::HEAD, true ) );
        $body  = $fill( get_post_meta( $id, self::BODY, true ) );
        $root  = get_post_meta( $id, '_smwp_html_attributes', true );
        $attrs = '';
        foreach ( ( is_array( $root ) ? $root : array() ) + array( 'lang' => get_bloginfo( 'language' ) ) as $name => $value ) {
            if ( is_string( $value ) && preg_match( '/^(?:class|id|lang|dir|style|data-[a-z0-9_.:-]+)$/D', $name ) ) {
                $attrs .= ' ' . $name . '="' . esc_attr( $value ) . '"';
            }
        }
        if ( $learn ) {
            show_admin_bar( false );
            nocache_headers();
        }
        if ( class_exists( 'AI_Site_Importer_SEO' ) && '' !== AI_Site_Importer_SEO::active()['key'] ) {
            $head = AI_Site_Importer_SEO::strip_existing( $head );
        } elseif ( false !== stripos( $head, '<title' ) ) {
            remove_action( 'wp_head', '_wp_render_title_tag', 1 );
            remove_action( 'wp_head', '_block_template_render_title_tag', 1 );
        }
        remove_action( 'wp_head', '_block_template_viewport_meta_tag', 0 );
        add_action( 'wp_head', 'ai_site_importer_strip_theme_assets', 7 );
        AI_Site_Importer_Copier::alone( $id );
        foreach ( array( 'wp_enqueue_global_styles', 'wp_enqueue_global_styles_custom_css', 'wp_enqueue_classic_theme_styles' ) as $f ) {
            remove_action( 'wp_enqueue_scripts', $f );
        }
        remove_action( 'wp_footer', 'wp_enqueue_global_styles', 1 );
        remove_action( 'wp_head', 'wp_print_font_faces', 50 );
        remove_action( 'wp_head', 'wp_custom_css_cb', 101 );
        remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
        remove_action( 'wp_footer', 'the_block_template_skip_link' );
        ob_start();
        wp_head();
        $wp  = (string) ob_get_clean();
        $map = AI_Site_Importer_Copier::folder() . $folder . '/smwp-map.js';
        $set = array( 'site' => $site, 'path' => $path, 'query' => $query, 'dir' => (string) wp_parse_url( $dir, PHP_URL_PATH ) );
        if ( $learn ) {
            $set['learn'] = admin_url( 'admin-ajax.php', wp_parse_url( home_url(), PHP_URL_SCHEME ) ) . '?action=smwp_copy_file&id=' . $id . '&n=' . wp_create_nonce( 'smwp_learn_' . $id ) . '&u=';
        }
        echo "<!DOCTYPE html>\n<html" . $attrs . ">\n<head>\n<meta charset=\"UTF-8\">\n"; // phpcs:ignore WordPress.Security.EscapeOutput
        echo '<script data-no-defer data-no-optimize="1" data-cfasync="false">window.__smwpCopy=' . wp_json_encode( $set, JSON_HEX_TAG ) . '</script>';
        is_file( $map ) && print( '<script data-no-defer data-no-optimize="1" data-cfasync="false" src="' . esc_url( $base . '/smwp-map.js?ver=' . filemtime( $map ) ) . '"></script>' ); // phpcs:ignore WordPress.WP.EnqueuedResources
        echo '<script data-no-defer data-no-optimize="1" data-cfasync="false" src="' . esc_url( plugins_url( 'assets/js/copy-live.js', AI_SITE_IMPORTER_PATH . 'x' ) . '?ver=' . filemtime( AI_SITE_IMPORTER_PATH . 'assets/js/copy-live.js' ) ) . "\"></script>\n"; // phpcs:ignore WordPress.WP.EnqueuedResources
        echo $head . "\n" . $wp . "</head>\n<body " . get_post_meta( $id, '_ai_site_importer_body_attrs', true ) . '>' . $body; // phpcs:ignore WordPress.Security.EscapeOutput -- The page as it was copied by an administrator.
        wp_footer();
        echo "\n</body>\n</html>";
        return true;
    }

    /* ---- Trying it out ------------------------------------------------------------------ */

    /** The pages the screen should open once, as a visitor would. */
    public static function trials( array $ids ) {
        $out = array();
        foreach ( $ids as $id ) {
            if ( self::alive( $id ) ) {
                $url   = 'publish' === get_post_status( $id ) ? get_permalink( $id ) : get_preview_post_link( $id );
                $out[] = array( 'id' => $id, 'title' => html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' ), 'n' => wp_create_nonce( 'smwp_learn_' . $id ), 'url' => add_query_arg( 'smwp_learn', wp_create_nonce( 'smwp_learn_' . $id ), $url ) );
            }
        }
        return $out;
    }

    private static function may( $id ) {
        if ( ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_REQUEST['n'] ?? '' ) ), 'smwp_learn_' . $id ) || ! get_post_meta( $id, AI_Site_Importer_Copier::COPY, true ) ) {
            status_header( 403 );
            exit;
        }
    }

    /** The program asked for something that is not here yet: a picture in another size, or words that come later. */
    public static function file() {
        $id = absint( $_GET['id'] ?? 0 );
        self::may( $id );
        $key = (string) wp_unslash( $_GET['u'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Only ever an address; checked below.
        list( $site, $folder ) = self::host( $id );
        $book = self::book( $folder );
        $have = $book['f'][ $key ] ?? '';
        if ( '' === $have ) {
            $url  = '/' === ( $key[0] ?? '' ) ? $site . $key : $key;
            $file = AI_Site_Importer_Copier::one( $url, $site );
            if ( '' === $file ) {
                status_header( 404 );
                exit;
            }
            $have = AI_Site_Importer_Copier::address( $file );
            self::book( $folder, array( $key => $have ) );
        }
        nocache_headers();
        wp_safe_redirect( $have, 302 );
        exit;
    }

    /** The page as it stands in the browser, with everything its program built, becomes the still one. */
    public static function still() {
        $id = absint( $_POST['id'] ?? 0 );
        self::may( $id );
        $html = (string) wp_unslash( $_POST['html'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- An administrator's own copy of a page.
        $css  = json_decode( (string) wp_unslash( $_POST['css'] ?? '' ), true ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
        if ( ! self::alive( $id ) || strlen( trim( wp_strip_all_tags( $html ) ) ) < 40 && false === stripos( $html, '<img' ) ) {
            wp_send_json_error( array( 'message' => 'nothing' ) );
        }
        list( $site, $folder ) = self::host( $id );
        $book = self::book( $folder );
        $home = static function ( $t ) use ( $book, $site ) {
            return preg_replace_callback( '~https?://[^\s"\'<>()]+?action=smwp_copy_file[^\s"\'<>()]*?(?:&amp;|&|\\\\u0026)u=([^\s"\'<>(),]+)~i', static function ( $m ) use ( $book, $site ) {
                $k = rawurldecode( $m[1] );
                return $book['f'][ $k ] ?? ( '/' === ( $k[0] ?? '' ) ? $site . $k : $k );
            }, $t ) ?? $t;
        };
        $html  = self::quiet( $home( $html ) );
        $sheet = '';
        foreach ( is_array( $css ) ? array_slice( $css, 0, 200 ) : array() as $x ) {
            if ( ! empty( $x['href'] ) && preg_match( '#^https?://#i', $x['href'] ) ) {
                $sheet .= '<link rel="stylesheet" href="' . esc_url( $home( $x['href'] ) ) . "\">\n";
            } elseif ( ! empty( $x['text'] ) ) {
                $sheet .= '<style>' . str_ireplace( '</style', '<\\/style', $home( (string) $x['text'] ) ) . "</style>\n";
            }
        }
        if ( '' !== $sheet ) {
            $head = (string) get_post_meta( $id, '_ai_site_importer_head', true );
            $head = preg_replace( array( '#<link\b[^>]*\brel=["\']?stylesheet[^>]*>#i', '#<style\b[^>]*>.*?</style\s*>#is' ), '', $head ) ?? $head;
            update_post_meta( $id, '_ai_site_importer_head', wp_slash( trim( $head ) . "\n" . $sheet ) );
        }
        kses_remove_filters();
        wp_update_post( array( 'ID' => $id, 'post_content' => wp_slash( "<!-- wp:html -->\n" . trim( $html ) . "\n<!-- /wp:html -->" ) ) );
        kses_init();
        self::same( $id );
        AI_Site_Importer_Cache::later();
        wp_send_json_success();
    }

    /** One line in the editor, so that nobody is surprised. */
    public static function notice( $id ) {
        return self::alive( $id ) ? __( 'Visitors see this page with its own moving menu and sliders. When you save a change here, the page shows your version instead, and those parts stand still.', 'ai-site-importer' ) : '';
    }
}
