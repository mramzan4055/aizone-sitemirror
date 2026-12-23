<?php
/**
 * Search and sharing tags for imported sites when no SEO plugin is installed.
 *
 * Every address is worked out while the page is printed, so moving the site to
 * another domain changes canonical, hreflang, sitemap and schema with it.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class AI_Site_Importer_Auto_SEO {

    const OPTION = 'smwp_seo_settings';

    public static function register() {
        add_filter( 'smwp_document_head', array( __CLASS__, 'head' ), 10, 3 );
        add_filter( 'wp_robots', array( __CLASS__, 'robots' ), 20 );
        add_filter( 'wp_sitemaps_posts_query_args', array( __CLASS__, 'sitemap_args' ), 11, 2 );
        add_filter( 'wp_sitemaps_add_provider', array( __CLASS__, 'sitemap_provider' ), 10, 2 );
        add_action( 'template_redirect', array( __CLASS__, 'redirects' ), -5 );
        add_action( 'template_redirect', array( __CLASS__, 'llms' ), -4 );
        add_action( 'send_headers', array( __CLASS__, 'headers' ) );
        add_action( 'pre_post_update', array( __CLASS__, 'remember_address' ) );
        add_action( 'post_updated', array( __CLASS__, 'record_address_change' ), 10, 3 );
        add_action( 'add_meta_boxes_page', array( __CLASS__, 'meta_box' ) );
        add_action( 'save_post_page', array( __CLASS__, 'save_meta' ) );
        add_action( 'admin_menu', array( __CLASS__, 'menu' ), 40 );
        add_action( 'admin_init', array( __CLASS__, 'follow_domain' ) );
        add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
    }

    /* ------------------------------------------------------------------ */

    public static function managed( $page_id ) {
        return $page_id && '' !== (string) get_post_meta( $page_id, '_smwp_lang', true );
    }

    private static function seo_plugin_active() {
        return class_exists( 'AI_Site_Importer_SEO' ) && '' !== AI_Site_Importer_SEO::active()['key'];
    }

    private static function is_404_page( $page_id ) {
        return class_exists( 'AI_Site_Importer_Templates' ) && (int) AI_Site_Importer_Templates::get_slot_page( '404' ) === (int) $page_id;
    }

    public static function indexable( $page_id ) {
        return 'publish' === get_post_status( $page_id )
            && '1' !== (string) get_post_meta( $page_id, '_smwp_noindex', true )
            && ! self::is_404_page( $page_id );
    }

    private static function url( $page_id ) {
        if ( 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === (int) $page_id ) {
            return home_url( '/' );
        }
        return (string) get_permalink( $page_id );
    }

    private static function tag_value( $head, $pattern ) {
        return preg_match( $pattern, $head, $m ) ? trim( html_entity_decode( wp_strip_all_tags( $m[2] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) : '';
    }

    private static function meta_in( $head, $attr, $name ) {
        return self::tag_value( $head, '#<meta\b[^>]*\b' . $attr . '=["\']' . preg_quote( $name, '#' ) . '["\'][^>]*\bcontent=(["\'])(.*?)\1#is' );
    }

    /** What this page says about itself: owner's settings first, then the imported file. */
    private static function values( $page_id, $head ) {
        $post  = get_post( $page_id );
        $title = trim( (string) get_post_meta( $page_id, '_smwp_seo_title', true ) );
        if ( '' === $title ) {
            $title = self::tag_value( $head, '#<title\b([^>]*)>(.*?)</title\s*>#is' );
        }
        if ( '' === $title ) {
            $title = wp_strip_all_tags( get_the_title( $page_id ) ) . ' | ' . get_bloginfo( 'name' );
        }
        $description = trim( (string) get_post_meta( $page_id, '_smwp_seo_description', true ) );
        if ( '' === $description ) {
            $description = self::meta_in( $head, 'name', 'description' );
        }
        if ( '' === $description && $post && preg_match( '#<p\b[^>]*>(.{40,}?)</p>#su', AI_Site_Importer_Live::for_guests( $post->post_content ), $m ) ) {
            $description = wp_html_excerpt( trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $m[1] ) ) ), 155, '…' );
        }
        $image = (string) get_post_meta( $page_id, '_smwp_seo_image', true );
        if ( '' === $image ) {
            $image = self::meta_in( $head, 'property', 'og:image' );
        }
        if ( '' === $image ) {
            $image = (string) get_the_post_thumbnail_url( $page_id, 'full' );
        }
        if ( '' === $image ) {
            $settings = get_option( self::OPTION, array() );
            $image    = (string) ( $settings['image'] ?? '' );
        }
        if ( ! preg_match( '#^https?://#i', $image ) ) {
            $image = '';
        }
        return compact( 'title', 'description', 'image' );
    }

    /** Width and height of an image that lives in this site's uploads. */
    private static function image_size( $url ) {
        $uploads = wp_get_upload_dir();
        $url     = strtok( $url, '?' );
        if ( 0 !== strpos( $url, $uploads['baseurl'] ) ) {
            return null;
        }
        $file = $uploads['basedir'] . rawurldecode( substr( $url, strlen( $uploads['baseurl'] ) ) );
        $size = is_file( $file ) ? @getimagesize( $file ) : false;
        return $size ? array( $size[0], $size[1] ) : null;
    }

    private static function alternates( $page_id ) {
        $out = array();
        foreach ( array_filter( (array) get_post_meta( $page_id, '_smwp_alt', true ) ) as $lang => $id ) {
            if ( self::indexable( (int) $id ) ) {
                $out[ $lang ] = (int) $id;
            }
        }
        return count( $out ) > 1 ? $out : array();
    }

    /** Replaces the imported file's frozen tags with ones that are true here and now. */
    public static function head( $head, $page_id, $args ) {
        if ( ! empty( $args['about'] ) || ! self::managed( $page_id ) || self::seo_plugin_active() ) {
            return $head;
        }
        remove_action( 'wp_head', 'rel_canonical' );
        remove_action( 'wp_head', 'wp_shortlink_wp_head' );
        remove_action( 'wp_head', '_wp_render_title_tag', 1 );
        remove_action( 'wp_head', '_block_template_render_title_tag', 1 );
        remove_action( 'wp_head', 'feed_links', 2 );
        remove_action( 'wp_head', 'feed_links_extra', 3 );

        $error_page = ! empty( $args['noindex'] ) || self::is_404_page( $page_id );
        $values     = self::values( $page_id, $head );

        // The imported Organization block is folded into the schema printed below.
        $organization = array();
        $head = preg_replace_callback(
            '#<script\b[^>]*type=["\']application/ld\+json["\'][^>]*>(.*?)</script\s*>#is',
            static function ( $m ) use ( &$organization ) {
                $data = json_decode( trim( $m[1] ), true );
                if ( is_array( $data ) && in_array( $data['@type'] ?? '', array( 'Organization', 'NGO', 'LocalBusiness' ), true ) ) {
                    $organization = $data;
                    return '';
                }
                return $m[0];
            },
            $head
        ) ?? $head;
        foreach ( array(
            '#<title\b[^>]*>.*?</title\s*>#is',
            '#<meta\b[^>]*\bname=["\'](?:description|robots|twitter:[a-z:]+)["\'][^>]*>#i',
            '#<meta\b[^>]*\bproperty=["\']og:[a-z_:]+["\'][^>]*>#i',
            '#<link\b[^>]*\brel=["\']canonical["\'][^>]*>#i',
        ) as $pattern ) {
            $head = preg_replace( $pattern, '', $head ) ?? $head;
        }

        $out = '<title>' . esc_html( $values['title'] ) . "</title>\n";
        if ( '' !== $values['description'] ) {
            $out .= '<meta name="description" content="' . esc_attr( $values['description'] ) . '">' . "\n";
        }
        if ( $error_page ) {
            return $head . "\n" . $out;
        }

        $url  = self::url( $page_id );
        $lang = (string) get_post_meta( $page_id, '_smwp_lang', true );
        $out .= '<link rel="canonical" href="' . esc_url( $url ) . '">' . "\n";

        $alternates = self::alternates( $page_id );
        foreach ( $alternates as $code => $id ) {
            $out .= '<link rel="alternate" hreflang="' . esc_attr( $code ) . '" href="' . esc_url( self::url( $id ) ) . '">' . "\n";
        }
        if ( $alternates ) {
            $default = $alternates['en'] ?? reset( $alternates );
            $out    .= '<link rel="alternate" hreflang="x-default" href="' . esc_url( self::url( $default ) ) . '">' . "\n";
        }

        $locales = array( 'en' => 'en_US', 'ur' => 'ur_PK', 'ar' => 'ar_AE', 'fr' => 'fr_FR', 'de' => 'de_DE' );
        $og      = array(
            'og:type'        => 'website',
            'og:site_name'   => get_bloginfo( 'name' ),
            'og:title'       => $values['title'],
            'og:description' => $values['description'],
            'og:url'         => $url,
            'og:locale'      => $locales[ substr( $lang, 0, 2 ) ] ?? str_replace( '-', '_', $lang ),
        );
        if ( '' !== $values['image'] ) {
            $og['og:image'] = $values['image'];
            $size           = self::image_size( $values['image'] );
            if ( $size ) {
                $og['og:image:width']  = $size[0];
                $og['og:image:height'] = $size[1];
            }
        }
        foreach ( $og as $property => $content ) {
            if ( '' !== (string) $content ) {
                $out .= '<meta property="' . $property . '" content="' . esc_attr( $content ) . '">' . "\n";
            }
        }
        $out .= '<meta name="twitter:card" content="' . ( '' !== $values['image'] ? 'summary_large_image' : 'summary' ) . '">' . "\n";

        $settings = get_option( self::OPTION, array() );
        if ( ! empty( $settings['google'] ) && (int) get_option( 'page_on_front' ) === (int) $page_id ) {
            $out .= '<meta name="google-site-verification" content="' . esc_attr( $settings['google'] ) . '">' . "\n";
        }

        $out .= '<script type="application/ld+json">' . wp_json_encode(
            array( '@context' => 'https://schema.org', '@graph' => self::graph( $page_id, $values, $url, $lang, $organization, $head ) ),
            JSON_UNESCAPED_UNICODE | JSON_HEX_TAG
        ) . "</script>\n";

        return $head . "\n" . $out;
    }

    private static function graph( $page_id, $values, $url, $lang, $organization, $head ) {
        $home = home_url( '/' );
        unset( $organization['@context'] );
        $organization = array_merge( array( '@type' => 'Organization', 'name' => get_bloginfo( 'name' ) ), $organization );
        $organization['@id'] = $home . '#organization';
        $organization['url'] = $home;
        if ( empty( $organization['logo'] ) && preg_match( '#<link\b[^>]*rel=["\'](?:apple-touch-icon|icon)["\'][^>]*href=["\']([^"\']+\.(?:png|jpe?g|webp))#i', $head, $m ) ) {
            $organization['logo'] = $m[1];
        }
        $graph = array(
            $organization,
            array( '@type' => 'WebSite', '@id' => $home . '#website', 'url' => $home, 'name' => get_bloginfo( 'name' ), 'publisher' => array( '@id' => $home . '#organization' ) ),
        );
        $webpage = array(
            '@type'      => 'WebPage',
            '@id'        => $url . '#webpage',
            'url'        => $url,
            'name'       => $values['title'],
            'inLanguage' => $lang,
            'isPartOf'   => array( '@id' => $home . '#website' ),
        );
        if ( '' !== $values['description'] ) {
            $webpage['description'] = $values['description'];
        }

        $content = AI_Site_Importer_Live::for_guests( (string) get_post_field( 'post_content', $page_id ) );
        $clean   = static function ( $html ) {
            return trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
        };
        // Breadcrumbs: only what the visitor can actually see on the page.
        if ( preg_match( '#<nav\b[^>]*class="[^"]*\bcrumbs\b[^"]*"[^>]*>(.*?)</nav>#su', $content, $nav )
            && preg_match_all( '#<a\b[^>]*href="([^"]+)"[^>]*>(.*?)</a>|<span[^>]*aria-current="page"[^>]*>(.*?)</span>#su', $nav[1], $links, PREG_SET_ORDER ) ) {
            $items = array();
            foreach ( $links as $i => $link ) {
                $items[] = array(
                    '@type'    => 'ListItem',
                    'position' => $i + 1,
                    'name'     => $clean( $link[3] ?? $link[2] ),
                    'item'     => ! empty( $link[1] ) ? $link[1] : $url,
                );
            }
            $graph[]               = array( '@type' => 'BreadcrumbList', '@id' => $url . '#breadcrumb', 'itemListElement' => $items );
            $webpage['breadcrumb'] = array( '@id' => $url . '#breadcrumb' );
        }
        // Questions and answers written as <details>.
        if ( preg_match_all( '#<details\b[^>]*>\s*<summary\b[^>]*>(.*?)</summary>(.*?)</details>#su', $content, $qa, PREG_SET_ORDER ) && count( $qa ) >= 3 ) {
            $questions = array();
            foreach ( $qa as $pair ) {
                $question = $clean( $pair[1] );
                if ( preg_match( '/[?؟]\s*$/u', $question ) ) {
                    $questions[] = array( '@type' => 'Question', 'name' => $question, 'acceptedAnswer' => array( '@type' => 'Answer', 'text' => $clean( $pair[2] ) ) );
                }
            }
            if ( count( $questions ) >= 3 ) {
                $webpage['@type']      = 'FAQPage';
                $webpage['mainEntity'] = $questions;
            }
        }
        $graph[] = $webpage;
        return $graph;
    }

    public static function robots( $robots ) {
        $page_id = (int) ( $GLOBALS['ai_site_importer_rendering_page_id'] ?? 0 );
        if ( ! $page_id && is_page() ) {
            $page_id = (int) get_queried_object_id();
        }
        if ( self::managed( $page_id ) && ! self::seo_plugin_active() && ! self::indexable( $page_id ) ) {
            $robots['noindex'] = true;
        }
        return $robots;
    }

    public static function sitemap_args( $args, $post_type ) {
        if ( 'page' !== $post_type || self::seo_plugin_active() ) {
            return $args;
        }
        $exclude = array( 'key' => '_smwp_noindex', 'compare' => 'NOT EXISTS' );
        $args['meta_query'] = empty( $args['meta_query'] ) ? array( $exclude ) : array( 'relation' => 'AND', $args['meta_query'], $exclude );
        if ( class_exists( 'AI_Site_Importer_Templates' ) ) {
            $error = (int) AI_Site_Importer_Templates::get_slot_page( '404' );
            if ( $error ) {
                $args['post__not_in'] = array_merge( (array) ( $args['post__not_in'] ?? array() ), array( $error ) );
            }
        }
        return $args;
    }

    /** Author addresses expose login names and are not content. */
    public static function sitemap_provider( $provider, $name ) {
        return ( 'users' === $name && get_option( 'smwp_site_setup' ) ) ? false : $provider;
    }

    /* ------------------------------------------------------------------
     * Addresses
     * ------------------------------------------------------------------ */

    private static function request_path() {
        $path = (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '/' ), PHP_URL_PATH );
        $home = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
        if ( '' !== $home && 0 === strpos( $path, $home . '/' ) ) {
            $path = substr( $path, strlen( $home ) );
        }
        return rawurldecode( $path );
    }

    /** Old file names and old page addresses keep working with a permanent redirect. */
    public static function redirects() {
        $map = (array) get_option( 'smwp_redirects', array() );
        if ( ! $map ) {
            return;
        }
        self::force_https();
        $path = self::request_path();
        $key  = preg_match( '/\.html?$/i', $path ) ? $path : ( is_404() ? '/' . trim( $path, '/' ) . '/' : '' );
        if ( '' === $key || empty( $map[ $key ] ) || 'publish' !== get_post_status( (int) $map[ $key ] ) ) {
            return;
        }
        $target = self::url( (int) $map[ $key ] );
        $query  = (string) ( $_SERVER['QUERY_STRING'] ?? '' );
        wp_safe_redirect( '' !== $query ? $target . '?' . $query : $target, 301 );
        exit;
    }

    /**
     * Redirects to HTTPS only once this server has been seen answering over
     * HTTPS, so a proxy that hides it can never cause a redirect loop.
     */
    private static function force_https() {
        if ( is_ssl() ) {
            if ( ! get_option( 'smwp_https_seen' ) ) {
                update_option( 'smwp_https_seen', 1 );
            }
            return;
        }
        $proxied = 'https' === strtolower( (string) ( $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '' ) )
            || false !== strpos( (string) ( $_SERVER['HTTP_CF_VISITOR'] ?? '' ), '"https"' )
            || 'on' === strtolower( (string) ( $_SERVER['HTTP_X_FORWARDED_SSL'] ?? '' ) );
        if ( ! $proxied && get_option( 'smwp_https_seen' ) && 0 === strpos( home_url(), 'https://' )
            && in_array( $_SERVER['REQUEST_METHOD'] ?? '', array( 'GET', 'HEAD' ), true ) && ! empty( $_SERVER['HTTP_HOST'] ) ) {
            wp_redirect( 'https://' . sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) . esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ?? '/' ) ), 301 );
            exit;
        }
    }

    public static function headers() {
        if ( is_admin() || headers_sent() || ! get_option( 'smwp_site_setup' ) ) {
            return;
        }
        header( 'X-Content-Type-Options: nosniff' );
        header( 'Referrer-Policy: strict-origin-when-cross-origin' );
        header( 'X-Frame-Options: SAMEORIGIN' );
    }

    public static function remember_address( $post_id ) {
        if ( 'publish' === get_post_status( $post_id ) && self::managed( $post_id ) ) {
            $GLOBALS['smwp_old_address'][ $post_id ] = get_permalink( $post_id );
        }
    }

    public static function record_address_change( $post_id, $after, $before ) {
        $old = $GLOBALS['smwp_old_address'][ $post_id ] ?? '';
        if ( ! $old || 'publish' !== $after->post_status || $old === get_permalink( $post_id ) ) {
            return;
        }
        $home = home_url( '/' );
        if ( 0 !== strpos( $old, $home ) || false !== strpos( $old, '?' ) ) {
            return;
        }
        $path = '/' . trim( rawurldecode( substr( $old, strlen( $home ) ) ), '/' ) . '/';
        if ( '//' !== $path ) {
            $map          = (array) get_option( 'smwp_redirects', array() );
            $map[ $path ] = (int) $post_id;
            update_option( 'smwp_redirects', $map, false );
        }
    }

    /** A short plain-text map of the site for AI answer engines. */
    public static function llms() {
        if ( ! is_404() || '/llms.txt' !== self::request_path() || ! get_option( 'blog_public' ) || ! get_option( 'smwp_site_setup' ) ) {
            return;
        }
        $pages = get_posts( array( 'post_type' => 'page', 'numberposts' => 500, 'orderby' => 'menu_order ID', 'order' => 'ASC', 'meta_key' => '_smwp_lang' ) );
        if ( ! $pages ) {
            return;
        }
        $out = '# ' . get_bloginfo( 'name' ) . "\n\n## Pages\n";
        foreach ( $pages as $page ) {
            if ( ! self::indexable( $page->ID ) ) {
                continue;
            }
            $values = self::values( $page->ID, (string) get_post_meta( $page->ID, '_ai_site_importer_head', true ) );
            $out   .= '- [' . str_replace( array( '[', ']' ), '', $values['title'] ) . '](' . self::url( $page->ID ) . ')'
                . ( '' !== $values['description'] ? ': ' . $values['description'] : '' ) . "\n";
        }
        status_header( 200 );
        header( 'Content-Type: text/plain; charset=UTF-8' );
        echo $out; // Plain text response, not HTML.
        exit;
    }

    /* ------------------------------------------------------------------
     * Admin: per page fields, site settings, domain changes
     * ------------------------------------------------------------------ */

    public static function meta_box( $post ) {
        if ( ! self::managed( $post->ID ) || self::seo_plugin_active() ) {
            return;
        }
        add_meta_box( 'smwp-seo', __( 'SiteMirror SEO', 'ai-site-importer' ), array( __CLASS__, 'render_meta_box' ), 'page', 'normal' );
    }

    public static function render_meta_box( $post ) {
        wp_nonce_field( 'smwp_seo_meta', 'smwp_seo_nonce' );
        $values = self::values( $post->ID, (string) get_post_meta( $post->ID, '_ai_site_importer_head', true ) );
        $fields = array(
            '_smwp_seo_title'       => array( __( 'Search title', 'ai-site-importer' ), $values['title'] ),
            '_smwp_seo_description' => array( __( 'Search description', 'ai-site-importer' ), $values['description'] ),
            '_smwp_seo_image'       => array( __( 'Share image address', 'ai-site-importer' ), $values['image'] ),
        );
        foreach ( $fields as $key => $field ) {
            echo '<p><label><strong>' . esc_html( $field[0] ) . '</strong><br><input type="text" class="widefat" name="' . esc_attr( $key ) . '" value="'
                . esc_attr( get_post_meta( $post->ID, $key, true ) ) . '" placeholder="' . esc_attr( $field[1] ) . '" dir="auto"></label></p>';
        }
        echo '<p><label><input type="checkbox" name="_smwp_noindex" value="1"' . checked( get_post_meta( $post->ID, '_smwp_noindex', true ), '1', false ) . '> '
            . esc_html__( 'Hide this page from search engines', 'ai-site-importer' ) . '</label></p>';
    }

    public static function save_meta( $post_id ) {
        if ( ! isset( $_POST['smwp_seo_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['smwp_seo_nonce'] ) ), 'smwp_seo_meta' )
            || ! current_user_can( 'edit_post', $post_id ) || wp_is_post_revision( $post_id ) ) {
            return;
        }
        foreach ( array( '_smwp_seo_title', '_smwp_seo_description', '_smwp_seo_image', '_smwp_noindex' ) as $key ) {
            $value = isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
            if ( '' === $value ) {
                delete_post_meta( $post_id, $key );
            } else {
                update_post_meta( $post_id, $key, wp_slash( $value ) );
            }
        }
    }

    public static function menu() {
        add_submenu_page( 'ai-site-importer', __( 'Site SEO', 'ai-site-importer' ), __( 'Site SEO', 'ai-site-importer' ), 'manage_options', 'ai-site-seo', array( __CLASS__, 'render_settings' ) );
    }

    public static function render_settings() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $settings = get_option( self::OPTION, array() );
        if ( isset( $_POST['smwp_seo_settings_nonce'] ) && check_admin_referer( 'smwp_seo_settings', 'smwp_seo_settings_nonce' ) ) {
            $google = trim( wp_unslash( $_POST['google'] ?? '' ) );
            // Accept either the code or the whole tag Google hands out.
            if ( preg_match( '#content=["\']([^"\']+)#', $google, $m ) ) {
                $google = $m[1];
            }
            $settings = array(
                'google'  => sanitize_text_field( $google ),
                'image'   => esc_url_raw( wp_unslash( $_POST['image'] ?? '' ) ),
                'form_to' => sanitize_email( wp_unslash( $_POST['form_to'] ?? '' ) ),
            );
            update_option( self::OPTION, $settings );
            $saved = true;
        }
        AI_Site_Importer_Desk::open( __( 'Site SEO', 'ai-site-importer' ), __( 'Page titles, descriptions and the sitemap are made by themselves. Here is the little that only you know.', 'ai-site-importer' ) );
        if ( ! empty( $saved ) ) {
            echo '<div class="smf-say" role="status"><span>' . esc_html__( 'Saved.', 'ai-site-importer' ) . '</span></div>';
        }
        if ( self::seo_plugin_active() ) {
            echo '<p>' . esc_html( sprintf( __( '%s is active, so it prints the SEO tags. SiteMirror stays out of its way.', 'ai-site-importer' ), AI_Site_Importer_SEO::plugin_label() ) ) . '</p>';
        }
        echo '<form method="post">';
        wp_nonce_field( 'smwp_seo_settings', 'smwp_seo_settings_nonce' );
        $line = static function ( $id, $name, $label, $hint, $value, $more = '' ) {
            echo '<div class="smf-f"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label><input id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" ' . $more . '><small>' . esc_html( $hint ) . '</small></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
        };
        echo '<div class="importer-card">';
        $line( 'smwp-google', 'google', __( 'Google Search Console verification', 'ai-site-importer' ), __( 'Paste the code or the whole line that Google gives you.', 'ai-site-importer' ), $settings['google'] ?? '', 'type="text"' );
        $line( 'smwp-image', 'image', __( 'Default share image address', 'ai-site-importer' ), __( 'Shown when a page without its own picture is shared on WhatsApp or Facebook.', 'ai-site-importer' ), $settings['image'] ?? '', 'type="url" placeholder="https://"' );
        $line( 'smwp-form-to', 'form_to', __( 'Send form messages to', 'ai-site-importer' ), __( 'Messages from your forms go to this address. Empty: the address of the website.', 'ai-site-importer' ), $settings['form_to'] ?? '', 'type="email" placeholder="' . esc_attr( get_option( 'admin_email' ) ) . '"' );
        echo '<div class="smf-line"><button type="submit" class="button button-primary">' . esc_html__( 'Save', 'ai-site-importer' ) . '</button><a class="button" target="_blank" rel="noopener" href="' . esc_url( home_url( '/wp-sitemap.xml' ) ) . '">' . esc_html__( 'Sitemap', 'ai-site-importer' ) . '</a><a class="button" target="_blank" rel="noopener" href="' . esc_url( home_url( '/robots.txt' ) ) . '">robots.txt</a></div></div></form>';
        AI_Site_Importer_Desk::close();
    }

    public static function notices() {
        if ( current_user_can( 'manage_options' ) && get_option( 'smwp_site_setup' ) && ! get_option( 'blog_public' ) ) {
            echo '<div class="notice notice-warning"><p>' . esc_html__( 'Search engines are being asked to stay away from this site. When it is on its real domain, untick "Discourage search engines" under Settings, Reading.', 'ai-site-importer' )
                . ' <a href="' . esc_url( admin_url( 'options-reading.php' ) ) . '">' . esc_html__( 'Open the setting', 'ai-site-importer' ) . '</a></p></div>';
        }
    }

    /**
     * When the site moves to another address, rewrites the old one inside the
     * imported pages and their shared parts.
     */
    public static function follow_domain() {
        if ( ! current_user_can( 'manage_options' ) || wp_doing_ajax() ) {
            return;
        }
        $new = untrailingslashit( home_url() );
        $old = untrailingslashit( (string) get_option( 'smwp_site_url', '' ) );
        if ( '' === $old || $old === $new || ! get_option( 'smwp_site_setup' ) ) {
            return;
        }
        self::replace_address( $old, $new );
        update_option( 'smwp_site_url', $new );
    }

    public static function replace_address( $old, $new ) {
        global $wpdb;
        $pairs = array( $old => $new, str_replace( '/', '\\/', $old ) => str_replace( '/', '\\/', $new ) );
        $swap  = static function ( $value ) use ( &$swap, $pairs ) {
            if ( is_array( $value ) ) {
                return array_map( $swap, $value );
            }
            if ( ! is_string( $value ) ) {
                return $value;
            }
            // Only whole addresses: "//old.com" must not match "//old.company".
            foreach ( $pairs as $from => $to ) {
                $value = preg_replace( '#' . preg_quote( $from, '#' ) . '(?![a-z0-9.\-:])#i', addcslashes( $to, '\\$' ), $value ) ?? $value;
            }
            return $value;
        };
        $like  = '%' . $wpdb->esc_like( (string) wp_parse_url( $old, PHP_URL_HOST ) ) . '%';
        $posts = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_content FROM {$wpdb->posts} WHERE post_type NOT IN ('revision','ais_form_entry') AND post_content LIKE %s", $like ) );
        foreach ( $posts as $post ) {
            $content = $swap( $post->post_content );
            if ( $content !== $post->post_content ) {
                $wpdb->update( $wpdb->posts, array( 'post_content' => $content ), array( 'ID' => $post->ID ) );
                clean_post_cache( (int) $post->ID );
            }
        }
        $metas = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_key FROM {$wpdb->postmeta} WHERE meta_value LIKE %s AND (meta_key LIKE %s OR meta_key LIKE %s)", $like, $wpdb->esc_like( '_ai_site' ) . '%', $wpdb->esc_like( '_smwp' ) . '%' ) );
        foreach ( $metas as $meta ) {
            $value = get_post_meta( $meta->post_id, $meta->meta_key, true );
            update_post_meta( $meta->post_id, $meta->meta_key, wp_slash( $swap( $value ) ) );
        }
        $options = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_value LIKE %s AND (option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s)", $like, $wpdb->esc_like( 'smwp' ) . '%', $wpdb->esc_like( 'ai_site' ) . '%', $wpdb->esc_like( '_ai_site' ) . '%' ) );
        foreach ( $options as $name ) {
            if ( 'smwp_site_url' !== $name ) {
                update_option( $name, $swap( get_option( $name ) ) );
            }
        }
    }
}
