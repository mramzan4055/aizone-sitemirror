<?php
/**
 * Performance Pack - v6.7.0.
 *
 * A small set of conservative, opt-in performance wins for imported pages:
 * lazy-loading images, minifying the plugin's own CSS output, preconnecting
 * Google Fonts when a page uses them, and disabling WordPress emoji assets.
 * Defaults are safe: nothing here can break an imported design.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'AI_Site_Importer_Performance' ) ) :

class AI_Site_Importer_Performance {

    const OPTION = 'ai_site_importer_performance';

    public static function register() {
        add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ), 31 );
        add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
        add_action( 'init', array( __CLASS__, 'apply' ) );
    }

    /**
     * @return array
     */
    public static function defaults() {
        return array(
            'lazy_images'     => 1,
            'minify_css'      => 0,
            'font_preconnect' => 1,
            'disable_emojis'  => 1,
            'defer_scripts'   => 0,
        );
    }

    /**
     * @return array
     */
    public static function get() {
        $saved = get_option( self::OPTION, array() );
        if ( ! is_array( $saved ) ) {
            $saved = array();
        }
        return wp_parse_args( $saved, self::defaults() );
    }

    /**
     * Attach the enabled optimizations.
     */
    public static function apply() {
        $opts = self::get();

        if ( ! empty( $opts['lazy_images'] ) ) {
            // Late priority: runs after globals/forms so their markup is
            // covered too.
            add_filter( 'the_content', array( __CLASS__, 'lazy_load_images' ), 99 );
        }

        if ( ! empty( $opts['font_preconnect'] ) ) {
            add_action( 'wp_head', array( __CLASS__, 'print_font_preconnect' ), 1 );
        }

        if ( ! empty( $opts['disable_emojis'] ) ) {
            remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
            remove_action( 'wp_print_styles', 'print_emoji_styles' );
            remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
            remove_action( 'admin_print_styles', 'print_emoji_styles' );
            add_filter( 'emoji_svg_url', '__return_false' );
        }

        if ( ! empty( $opts['defer_scripts'] ) ) {
            add_filter( 'script_loader_tag', array( __CLASS__, 'defer_script_tag' ), 10, 3 );
        }
    }

    /**
     * Add defer to frontend script tags, with explicit exclusions:
     * - wp-admin and the visual editor (edit mode) are never touched
     * - jQuery and anything depending on it keep their execution order
     * - scripts already async/defer, inline scripts, and anything marked
     *   data-no-defer are left alone
     *
     * @param string $tag
     * @param string $handle
     * @param string $src
     * @return string
     */
    public static function defer_script_tag( $tag, $handle, $src ) {
        if ( is_admin() || ( isset( $_GET['ai_site_edit_mode'] ) && '1' === $_GET['ai_site_edit_mode'] ) ) {
            return $tag;
        }
        if ( false === strpos( $tag, ' src=' ) ) {
            return $tag; // Inline script: nothing to defer.
        }
        if ( false !== strpos( $tag, ' defer' ) || false !== strpos( $tag, ' async' ) || false !== strpos( $tag, 'data-no-defer' ) ) {
            return $tag;
        }
        static $jquery_family = array( 'jquery', 'jquery-core', 'jquery-migrate' );
        if ( in_array( $handle, $jquery_family, true ) ) {
            return $tag;
        }
        global $wp_scripts;
        if ( isset( $wp_scripts->registered[ $handle ] ) && ! empty( $wp_scripts->registered[ $handle ]->deps ) ) {
            if ( array_intersect( (array) $wp_scripts->registered[ $handle ]->deps, $jquery_family ) ) {
                return $tag;
            }
        }
        return str_replace( '<script ', '<script defer ', $tag );
    }

    /**
     * Add loading="lazy" + decoding="async" to content images that do not
     * already declare a loading strategy. Skipped with data-no-lazy.
     *
     * @param string $content
     * @return string
     */
    public static function lazy_load_images( $content ) {
        if ( false === stripos( $content, '<img' ) ) {
            return $content;
        }
        $seen = 0;
        return preg_replace_callback(
            '#<img\b([^>]*?)>#i',
            function ( $m ) use ( &$seen ) {
                $attrs = $m[1];
                $seen++;
                // The first images are the logo and the hero: delaying those delays the page.
                if ( $seen <= 2 || false !== stripos( $attrs, 'loading=' ) || false !== stripos( $attrs, 'data-no-lazy' ) || preg_match( '#fetchpriority=["\']high#i', $attrs ) ) {
                    return $m[0];
                }
                $decoding = false === stripos( $attrs, 'decoding=' ) ? ' decoding="async"' : '';
                return '<img loading="lazy"' . $decoding . $attrs . '>';
            },
            $content
        );
    }

    /**
     * Minify a CSS string. Only applied to CSS the plugin itself emits.
     *
     * @param string $css
     * @return string
     */
    public static function minify( $css ) {
        $css = (string) $css;
        if ( '' === trim( $css ) ) {
            return '';
        }
        // Keep the section/global UID markers out of the minified output:
        // they are editor bookkeeping, not needed on the live page.
        $css = preg_replace( '#/\*/?ais-s:[^*]*\*/#', '', $css );
        $css = preg_replace( '#/\*\s*ais-global:[^*]*\*/#', '', $css );
        $css = preg_replace( '#/\*[^!][\s\S]*?\*/#', '', $css );
        $css = preg_replace( '#\s*([{}:;,>+~])\s*#', '$1', $css );
        $css = preg_replace( '#;+#', ';', $css );
        $css = preg_replace( '#;(?=\})#', '', $css );
        $css = preg_replace( '#\s+#', ' ', $css );
        return trim( $css );
    }

    /**
     * @param string $css
     * @return string Minified when the setting is on, otherwise untouched.
     */
    public static function maybe_minify( $css ) {
        $opts = self::get();
        return ! empty( $opts['minify_css'] ) ? self::minify( $css ) : $css;
    }

    /**
     * Preconnect Google Fonts when the current page's stored head uses them.
     */
    public static function print_font_preconnect() {
        if ( ! is_singular( array( 'page', 'post' ) ) ) {
            return;
        }
        $page_id = get_queried_object_id();
        if ( ! $page_id || ! get_post_meta( $page_id, '_ai_site_importer_page', true ) ) {
            return;
        }
        $head = (string) get_post_meta( $page_id, '_ai_site_importer_head', true );
        if ( false === strpos( $head, 'fonts.g' ) ) {
            return;
        }
        echo '<link rel="preconnect" href="https://fonts.googleapis.com">' . "\n";
        echo '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>' . "\n";
    }

    /* ======================================================================
       Settings screen
       ====================================================================== */

    public static function admin_menu() {
        add_submenu_page(
            'ai-site-importer',
            __( 'Performance', 'ai-site-importer' ),
            __( 'Performance', 'ai-site-importer' ),
            'manage_options',
            'ai-site-performance',
            array( __CLASS__, 'render_screen' )
        );
    }

    public static function register_settings() {
        register_setting(
            'ai_site_importer_performance',
            self::OPTION,
            array(
                'type'              => 'array',
                'sanitize_callback' => array( __CLASS__, 'sanitize' ),
                'default'           => self::defaults(),
            )
        );
    }

    public static function sanitize( $input ) {
        $out = self::defaults();
        foreach ( $out as $key => $default ) {
            $out[ $key ] = ! empty( $input[ $key ] ) ? 1 : 0;
        }
        return $out;
    }

    public static function render_screen() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Not allowed.', 'ai-site-importer' ), '', array( 'response' => 403 ) );
        }
        $opts = self::get();
        $fields = array(
            'lazy_images'     => array(
                __( 'Load pictures when they are needed', 'ai-site-importer' ),
                __( 'Pictures further down load when the visitor gets there. The first picture always loads at once.', 'ai-site-importer' ),
            ),
            'minify_css'      => array(
                __( 'Send smaller style files', 'ai-site-importer' ),
                __( 'Takes empty space out of the styles before they are sent. What you saved stays as it is.', 'ai-site-importer' ),
            ),
            'font_preconnect' => array(
                __( 'Load Google fonts earlier', 'ai-site-importer' ),
                __( 'Pages with Google fonts connect to Google sooner, so words appear faster.', 'ai-site-importer' ),
            ),
            'disable_emojis'  => array(
                __( 'Leave out the old emoji files of WordPress', 'ai-site-importer' ),
                __( 'Phones and computers show emojis by themselves. This saves one file on every page.', 'ai-site-importer' ),
            ),
            'defer_scripts'   => array(
                __( 'Show the page before its scripts', 'ai-site-importer' ),
                __( 'Your page appears first and its scripts follow. Off at the start: after switching it on, look at your pages once.', 'ai-site-importer' ),
            ),
        );
        ?>
        <?php AI_Site_Importer_Desk::open( __( 'Performance', 'ai-site-importer' ), __( 'Small things that make your website faster. None of them changes how it looks.', 'ai-site-importer' ) ); ?>
            <?php if ( isset( $_GET['settings-updated'] ) ) : ?><div class="smf-say" role="status"><span><?php esc_html_e( 'Saved.', 'ai-site-importer' ); ?></span></div><?php endif; ?>
            <form method="post" action="options.php" class="importer-card">
                <?php settings_fields( 'ai_site_importer_performance' ); ?>
                <?php foreach ( $fields as $key => $f ) : ?>
                    <label class="smf-tick"><input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( 1, ! empty( $opts[ $key ] ) ); ?>><span><b><?php echo esc_html( $f[0] ); ?></b><small><?php echo esc_html( $f[1] ); ?></small></span></label>
                <?php endforeach; ?>
                <div class="smf-line"><button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'ai-site-importer' ); ?></button></div>
            </form>
        </div>
        <?php
    }
}

endif;
