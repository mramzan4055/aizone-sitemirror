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
                __( 'Lazy-load images', 'ai-site-importer' ),
                __( 'Adds loading="lazy" to images in page content. Above-the-fold images keep their explicit loading attribute; add data-no-lazy to any image to exclude it.', 'ai-site-importer' ),
            ),
            'minify_css'      => array(
                __( 'Minify plugin CSS output', 'ai-site-importer' ),
                __( 'Strips whitespace and comments from the CSS this plugin prints (page styles, section and global-section styles). Your stored CSS is never altered.', 'ai-site-importer' ),
            ),
            'font_preconnect' => array(
                __( 'Preconnect Google Fonts', 'ai-site-importer' ),
                __( 'When a page loads Google Fonts, print preconnect hints so the font files start downloading earlier.', 'ai-site-importer' ),
            ),
            'disable_emojis'  => array(
                __( 'Disable WordPress emoji scripts', 'ai-site-importer' ),
                __( 'Removes the emoji detection script and styles WordPress loads on every page. Native emoji rendering is unaffected in modern browsers.', 'ai-site-importer' ),
            ),
            'defer_scripts'   => array(
                __( 'Defer non-critical scripts', 'ai-site-importer' ),
                __( 'Adds defer to frontend scripts so they load after the page renders. jQuery, its dependents, the admin area and the visual editor are always excluded. Off by default - enable it and check your pages still behave.', 'ai-site-importer' ),
            ),
        );
        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'Performance', 'ai-site-importer' ); ?></h1>
            <p style="color:#6b7280;max-width:44rem;"><?php esc_html_e( 'Conservative speed wins for your imported pages. Everything here is safe to leave on: none of these change how a design looks.', 'ai-site-importer' ); ?></p>
            <form method="post" action="options.php">
                <?php settings_fields( 'ai_site_importer_performance' ); ?>
                <table class="form-table">
                    <?php foreach ( $fields as $key => $f ) : ?>
                        <tr>
                            <th scope="row"><?php echo esc_html( $f[0] ); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( 1, ! empty( $opts[ $key ] ) ); ?>>
                                    <?php echo esc_html( $f[1] ); ?>
                                </label>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </table>
                <?php submit_button(); ?>
            </form>
        </div>
        <?php
    }
}

endif;
