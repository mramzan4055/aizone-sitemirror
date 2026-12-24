<?php
/**
 * Cache purging
 *
 * Importing a site changes every page at once, and on a stack like Hostinger
 * that means three caches are now serving the old one: LiteSpeed on the
 * server, whatever caching plugin is installed, and Cloudflare in front of
 * both. Clearing them by hand after every import is not a workflow.
 *
 * So the plugin clears them itself whenever it changes what visitors see.
 * Each integration is guarded - a site with none of these installed simply
 * does nothing and costs nothing.
 *
 * By Imran Khadim - https://imrankhadim.com
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'AI_Site_Importer_Cache' ) ) {

class AI_Site_Importer_Cache {

    const OPTION_KEY = 'ai_site_importer_cache';

    private static $purged = false;

    public static function defaults() {
        return array(
            'auto_purge'         => 1,
            'cloudflare_zone'    => '',
            'cloudflare_token'   => '',
        );
    }

    public static function get_settings() {
        $stored = get_option( self::OPTION_KEY, array() );
        if ( ! is_array( $stored ) ) {
            $stored = array();
        }
        return array_merge( self::defaults(), $stored );
    }

    public static function save_settings( $input ) {
        $settings = array(
            'auto_purge'       => ( ! empty( $input['auto_purge'] ) ) ? 1 : 0,
            'cloudflare_zone'  => isset( $input['cloudflare_zone'] ) ? preg_replace( '/[^a-f0-9]/i', '', (string) $input['cloudflare_zone'] ) : '',
            'cloudflare_token' => isset( $input['cloudflare_token'] ) ? trim( preg_replace( '/[^A-Za-z0-9_\-\.]/', '', (string) $input['cloudflare_token'] ) ) : '',
        );

        update_option( self::OPTION_KEY, $settings, false );

        return $settings;
    }

    /* ======================================================================
       v15.13.0: CHANGES THAT SHOW ON MANY PAGES

       A cache plugin renews the page that was edited. It cannot know that a
       price, the shop's phone number or a header is on fifty others.
       ====================================================================== */

    /** Settings that are printed on pages visitors see. */
    const SEEN = array( 'blogname', 'blogdescription', 'woocommerce_currency', 'smwp_store_contact', 'smwp_store_rules', 'smwp_logo', 'smwp_site_chrome', 'smwp_scale', 'smwp_screens', 'smwp_design', 'smwp_classes', 'smwp_store_kit', 'smwp_store_parts', 'ai_site_importer_global_styles', 'ai_site_importer_parts', 'ai_site_importer_templates', 'ai_site_importer_post_template', 'ai_site_importer_blog_template', 'ai_site_importer_article_template' );

    private static $later = false;

    public static function register() {
        $option = static function ( $name ) {
            if ( in_array( $name, self::SEEN, true ) ) {
                self::later();
            }
        };
        add_action( 'updated_option', $option );
        add_action( 'added_option', $option );
        add_action( 'deleted_option', $option );
        add_action( 'wp_update_nav_menu', array( __CLASS__, 'later' ) );
        // By the people who run the shop. An order also saves its products; a busy shop would then never have a cache.
        $staff = static function () {
            if ( current_user_can( 'edit_products' ) || current_user_can( 'edit_pages' ) ) {
                self::later();
            }
        };
        foreach ( array( 'woocommerce_new_product', 'woocommerce_update_product', 'woocommerce_update_product_variation', 'edited_product_cat', 'created_product_cat', 'delete_product_cat' ) as $hook ) {
            add_action( $hook, $staff );
        }
        // Sold out, or back again: this visitors must see, whoever caused it.
        add_action( 'woocommerce_product_set_stock_status', array( __CLASS__, 'later' ) );
        add_action( 'woocommerce_variation_set_stock_status', array( __CLASS__, 'later' ) );
        add_action( 'transition_post_status', static function ( $new, $old, $post ) use ( $staff ) {
            if ( ( 'publish' === $new || 'publish' === $old ) && ( in_array( $post->post_type, array( 'page', 'product' ), true ) || 0 === strpos( $post->post_type, 'ai_site' ) || 0 === strpos( $post->post_type, 'smwp' ) ) ) {
                $staff();
            } elseif ( ( 'publish' === $new || 'publish' === $old ) && 'post' === $post->post_type ) {
                // Blog sections stand on any page, and a planned post appears without anybody pressing a button.
                self::later();
            }
        }, 10, 3 );
    }

    /** Once, when the work of this request is done. */
    public static function later() {
        if ( self::$later || empty( self::get_settings()['auto_purge'] ) ) {
            return;
        }
        self::$later = true;
        add_action( 'shutdown', static function () {
            if ( self::$purged ) {
                return;
            }
            foreach ( self::plugin_purges() as $purge ) {
                call_user_func( $purge );
            }
            self::purge_cloudflare();
        }, 5 );
    }

    /* ======================================================================
       PURGING
       ====================================================================== */

    /**
     * Clears every cache this site has.
     *
     * @param bool $force Run even when auto-purge is switched off.
     * @return array Names of what was actually cleared.
     */
    public static function purge_all( $force = false ) {
        $settings = self::get_settings();
        if ( ! $force && empty( $settings['auto_purge'] ) ) {
            return array();
        }

        // One purge per request. An import touches many pages and each of
        // them would otherwise ask for its own full flush.
        if ( self::$purged && ! $force ) {
            return array();
        }
        self::$purged = true;

        $cleared = array();

        if ( function_exists( 'wp_cache_flush' ) ) {
            wp_cache_flush();
            $cleared[] = __( 'object cache', 'ai-site-importer' );
        }

        foreach ( self::plugin_purges() as $label => $callback ) {
            if ( call_user_func( $callback ) ) {
                $cleared[] = $label;
            }
        }

        $cloudflare = self::purge_cloudflare( $settings );
        if ( true === $cloudflare ) {
            $cleared[] = 'Cloudflare';
        }

        // Browsers hold the old CSS and images too. Bumping this makes every
        // imported asset URL new, which is the only thing that reliably
        // shifts a stale file out of somebody's browser.
        self::bump_asset_version();

        return $cleared;
    }

    /**
     * Every caching plugin worth knowing about, each behind its own guard.
     *
     * @return array label => callable returning whether it did anything
     */
    private static function plugin_purges() {
        return array(
            'LiteSpeed Cache' => function () {
                if ( ! has_action( 'litespeed_purge_all' ) && ! class_exists( 'LiteSpeed\Purge' ) && ! defined( 'LSCWP_V' ) ) {
                    return false;
                }
                do_action( 'litespeed_purge_all' );
                return true;
            },
            'WP Rocket' => function () {
                if ( ! function_exists( 'rocket_clean_domain' ) ) {
                    return false;
                }
                rocket_clean_domain();
                if ( function_exists( 'rocket_clean_minify' ) ) {
                    rocket_clean_minify();
                }
                return true;
            },
            'W3 Total Cache' => function () {
                if ( ! function_exists( 'w3tc_flush_all' ) ) {
                    return false;
                }
                w3tc_flush_all();
                return true;
            },
            'WP Super Cache' => function () {
                if ( ! function_exists( 'wp_cache_clear_cache' ) ) {
                    return false;
                }
                wp_cache_clear_cache();
                return true;
            },
            'WP Fastest Cache' => function () {
                if ( ! isset( $GLOBALS['wp_fastest_cache'] ) || ! method_exists( $GLOBALS['wp_fastest_cache'], 'deleteCache' ) ) {
                    return false;
                }
                $GLOBALS['wp_fastest_cache']->deleteCache( true );
                return true;
            },
            'Autoptimize' => function () {
                if ( ! class_exists( 'autoptimizeCache' ) ) {
                    return false;
                }
                autoptimizeCache::clearall();
                return true;
            },
            'SiteGround Optimizer' => function () {
                if ( ! function_exists( 'sg_cachepress_purge_cache' ) ) {
                    return false;
                }
                sg_cachepress_purge_cache();
                return true;
            },
            'Cache Enabler' => function () {
                if ( ! class_exists( 'Cache_Enabler' ) || ! method_exists( 'Cache_Enabler', 'clear_complete_cache' ) ) {
                    return false;
                }
                Cache_Enabler::clear_complete_cache();
                return true;
            },
            'Breeze' => function () {
                if ( ! class_exists( 'Breeze_PurgeCache' ) || ! method_exists( 'Breeze_PurgeCache', 'breeze_cache_flush' ) ) {
                    return false;
                }
                Breeze_PurgeCache::breeze_cache_flush();
                return true;
            },
            'Hummingbird' => function () {
                if ( ! did_action( 'plugins_loaded' ) || ! class_exists( '\Hummingbird\Core\Utils' ) ) {
                    return false;
                }
                do_action( 'wphb_clear_page_cache' );
                return true;
            },
            'Hostinger' => function () {
                if ( ! has_action( 'hostinger_cache_purge' ) && ! class_exists( 'Hostinger_Cache' ) ) {
                    return false;
                }
                do_action( 'hostinger_cache_purge' );
                return true;
            },
        );
    }

    /**
     * Cloudflare sits in front of everything else, so a purge that stops at
     * the server still leaves the old page being served at the edge.
     *
     * @return bool|WP_Error
     */
    public static function purge_cloudflare( $settings = null ) {
        if ( null === $settings ) {
            $settings = self::get_settings();
        }

        $zone  = $settings['cloudflare_zone'];
        $token = $settings['cloudflare_token'];

        if ( '' === $zone || '' === $token ) {
            return false;
        }

        $response = wp_remote_post(
            'https://api.cloudflare.com/client/v4/zones/' . rawurlencode( $zone ) . '/purge_cache',
            array(
                'timeout' => 20,
                'headers' => array(
                    'Authorization' => 'Bearer ' . $token,
                    'Content-Type'  => 'application/json',
                ),
                'body'    => wp_json_encode( array( 'purge_everything' => true ) ),
            )
        );

        if ( is_wp_error( $response ) ) {
            return $response;
        }

        $body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
        if ( ! empty( $body['success'] ) ) {
            return true;
        }

        $message = __( 'Cloudflare refused the purge. Check the Zone ID and that the token has the Cache Purge permission.', 'ai-site-importer' );
        if ( ! empty( $body['errors'][0]['message'] ) ) {
            $message = 'Cloudflare: ' . $body['errors'][0]['message'];
        }

        return new WP_Error( 'ais_cloudflare', $message );
    }

    /* ======================================================================
       ASSET VERSION
       ====================================================================== */

    /**
     * A number appended to imported asset URLs.
     *
     * Server caches can be purged; a browser that already holds last week's
     * stylesheet cannot. Changing the URL is the only thing it listens to.
     */
    public static function asset_version() {
        return (int) get_option( 'ai_site_importer_asset_version', 0 );
    }

    public static function bump_asset_version() {
        $next = self::asset_version() + 1;
        update_option( 'ai_site_importer_asset_version', $next, false );
        return $next;
    }

    /**
     * Appends that number to every imported asset URL in a chunk of markup.
     */
    public static function version_assets( $html ) {
        $version = self::asset_version();
        if ( ! $version ) {
            return $html;
        }

        $result = preg_replace_callback(
            '#(/imported-sites/[^"\'\s>]+\.(?:css|js))(\?[^"\'\s>]*)?#i',
            function ( $m ) use ( $version ) {
                $query = isset( $m[2] ) ? $m[2] : '';
                if ( '' !== $query ) {
                    $query = preg_replace( '/[?&]aisv=\d+/', '', $query );
                }
                $joiner = ( '' === $query ) ? '?' : $query . '&';
                return $m[1] . $joiner . 'aisv=' . $version;
            },
            (string) $html
        );

        return null === $result ? $html : $result;
    }
}

}
