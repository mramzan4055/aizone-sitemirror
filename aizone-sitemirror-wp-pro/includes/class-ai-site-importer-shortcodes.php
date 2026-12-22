<?php
/**
 * Shortcode support
 *
 * An imported page is printed as a standalone document that never calls
 * wp_head() or wp_footer(). That is deliberate - it is what keeps the active
 * theme's CSS off the page - but it also means wp_enqueue_scripts never runs,
 * so a plugin asked to render a contact form or a reviews widget gets its
 * markup onto the page with none of the CSS or JavaScript that makes it work.
 * The form appears unstyled and submits nowhere.
 *
 * So the asset pipeline is run by hand here, and only what plugins put in the
 * queue is printed - the theme's own handles are already dequeued by the
 * existing filter. The whole thing is gated on the page actually containing a
 * registered shortcode, which means a page without one renders byte for byte
 * as it did before. That gate matters more than it looks: it is the promise
 * that adding this feature cannot change a single existing page.
 *
 * By Imran Khadim - https://imrankhadim.com
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'AI_Site_Importer_Shortcodes' ) ) {

class AI_Site_Importer_Shortcodes {

    /**
     * The class the editor's Shortcode element carries.
     */
    const ELEMENT_CLASS = 'ais-el-shortcode';

    private static $primed = false;

    /**
     * Whether a chunk of markup contains a shortcode some plugin has
     * registered.
     *
     * Only registered tags count. "[" appears in ordinary copy all the time,
     * and treating "[see below]" as a shortcode would switch the asset
     * pipeline on for a page that has no need of it.
     */
    public static function has_shortcode( $content ) {
        global $shortcode_tags;

        $content = (string) $content;
        if ( '' === $content || false === strpos( $content, '[' ) || empty( $shortcode_tags ) || ! is_array( $shortcode_tags ) ) {
            return false;
        }

        foreach ( array_keys( $shortcode_tags ) as $tag ) {
            if ( false !== strpos( $content, '[' . $tag ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Everything that could carry a shortcode on one page.
     *
     * The shared header and footer are stored outside the page, so a booking
     * button or a phone widget living in the header would be missed by
     * looking at post content alone.
     */
    public static function page_has_shortcode( $page_id, $extra = '' ) {
        if ( self::has_shortcode( $extra ) ) {
            return true;
        }
        if ( $page_id && self::has_shortcode( get_post_field( 'post_content', $page_id ) ) ) {
            return true;
        }

        if ( class_exists( 'AI_Site_Importer_Parts' ) ) {
            foreach ( AI_Site_Importer_Parts::names() as $which ) {
                $part = AI_Site_Importer_Parts::get( $which );
                if ( ! empty( $part['enabled'] ) && self::has_shortcode( $part['html'] ) ) {
                    return true;
                }
            }
        }

        return false;
    }

    /* ======================================================================
       THE ASSET PIPELINE
       ====================================================================== */

    /**
     * Lets plugins register and enqueue what their shortcodes need.
     *
     * Normally wp_head() fires this. On an imported page nothing does, so it
     * is fired once by hand - after which the plugin's own dequeue filter, at
     * priority 99999 on the same hook, strips the theme's handles back out.
     */
    public static function prime() {
        if ( self::$primed ) {
            return;
        }
        self::$primed = true;

        if ( ! did_action( 'wp_enqueue_scripts' ) ) {
            do_action( 'wp_enqueue_scripts' );
        }

        // Everything the theme just added comes straight back out. The hook
        // that normally does this only fires on singular pages, and a 404 or
        // a maintenance screen is not one.
        if ( function_exists( 'ai_site_importer_strip_theme_assets' ) ) {
            ai_site_importer_strip_theme_assets();
        }
    }

    /**
     * Styles and head scripts belonging to whatever is now in the queue.
     */
    public static function head_assets() {
        if ( ! self::$primed ) {
            return '';
        }

        ob_start();
        wp_print_styles();
        wp_print_head_scripts();

        return (string) ob_get_clean();
    }

    /**
     * The footer half.
     *
     * wp_footer() rather than wp_print_footer_scripts() alone, because form
     * and review plugins routinely print templates and modals on that hook
     * and their JavaScript expects to find them.
     */
    public static function footer_assets() {
        if ( ! self::$primed ) {
            return '';
        }

        ob_start();
        wp_footer();

        return (string) ob_get_clean();
    }

    /* ======================================================================
       THE EDITOR'S SHORTCODE ELEMENT
       ====================================================================== */

    /**
     * Makes the Shortcode element's text usable as an actual shortcode.
     *
     * Its text is typed into a contenteditable box, which leaves behind the
     * things contenteditable always leaves behind: curly quotes turned into
     * entities, a stray <br>, a wrapping <div>. do_shortcode() matches none
     * of that, so the text is cleaned back to what the user meant before the
     * shortcode parser ever sees it.
     */
    public static function normalise_elements( $html ) {
        $html = (string) $html;
        if ( false === strpos( $html, self::ELEMENT_CLASS ) ) {
            return $html;
        }

        $result = preg_replace_callback(
            '#(<div\b[^>]*class="[^"]*' . preg_quote( self::ELEMENT_CLASS, '#' ) . '[^"]*"[^>]*>)(.*?)(</div>)#is',
            function ( $m ) {
                $inner = preg_replace( '#<br\s*/?>#i', "\n", $m[2] );
                $inner = wp_strip_all_tags( (string) $inner );
                $inner = html_entity_decode( $inner, ENT_QUOTES, 'UTF-8' );
                // Curly quotes are what an editor gives you and what a
                // shortcode attribute can never be written with.
                $inner = str_replace(
                    array( "\xe2\x80\x9c", "\xe2\x80\x9d", "\xe2\x80\x98", "\xe2\x80\x99" ),
                    array( '"', '"', "'", "'" ),
                    $inner
                );

                return $m[1] . trim( $inner ) . $m[3];
            },
            $html
        );

        return null === $result ? $html : $result;
    }

    /**
     * Shows the shortcode as text instead of running it.
     *
     * Inside the visual editor a rendered contact form cannot be edited or
     * even selected reliably, and the thing the user came to change - the
     * shortcode itself - is nowhere on screen. So the editor shows the text.
     */
    public static function placeholder_for_editor( $html ) {
        $html = (string) $html;
        if ( false === strpos( $html, self::ELEMENT_CLASS ) ) {
            return $html;
        }

        $result = preg_replace_callback(
            '#(<div\b[^>]*class="[^"]*' . preg_quote( self::ELEMENT_CLASS, '#' ) . '[^"]*"[^>]*>)(.*?)(</div>)#is',
            function ( $m ) {
                $label = trim( wp_strip_all_tags( $m[2] ) );
                if ( '' === $label ) {
                    return $m[0];
                }

                return $m[1]
                    . '<span class="ais-shortcode-tag" style="display:block;font:600 12px/1.6 Consolas,Monaco,monospace;color:#6b7280;">'
                    . esc_html( $label ) . '</span>'
                    . $m[3];
            },
            $html
        );

        return null === $result ? $html : $result;
    }

    /* ======================================================================
       ADMIN HELP
       ====================================================================== */

    /**
     * Shortcodes this site actually has, so the user can copy one rather
     * than remember it.
     *
     * WordPress's own structural tags are filtered out - nobody drops
     * [embed] into a page by hand.
     */
    public static function available() {
        global $shortcode_tags;

        if ( empty( $shortcode_tags ) || ! is_array( $shortcode_tags ) ) {
            return array();
        }

        $skip = array( 'embed', 'wp_caption', 'caption', 'gallery', 'playlist', 'audio', 'video', 'block' );
        $tags = array();

        foreach ( array_keys( $shortcode_tags ) as $tag ) {
            if ( in_array( $tag, $skip, true ) ) {
                continue;
            }
            $tags[] = $tag;
        }

        sort( $tags );

        return $tags;
    }
}

}
