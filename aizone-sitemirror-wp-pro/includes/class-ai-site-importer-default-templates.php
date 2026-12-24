<?php
/**
 * Built-in template designs
 *
 * The template-slot system routes 404s, searches and archives at an imported
 * page - but only once the user has one to point at. Until then the route
 * falls straight back to the active theme, which is exactly the problem the
 * feature exists to solve: one mistyped URL and the visitor is looking at
 * Kadence's header, Kadence's footer and Kadence's colours on a site that has
 * nothing else to do with Kadence.
 *
 * So the plugin ships its own design for every slot. It is deliberately not a
 * generic "Oops" page: it pulls the imported site's stylesheets, its shared
 * header and footer, and the Global Colors & Fonts, so it reads as part of
 * the site from the first page load with nothing configured at all. Assigning
 * a custom page later simply overrides it.
 *
 * By Imran Khadim - https://imrankhadim.com
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'AI_Site_Importer_Default_Templates' ) ) {

class AI_Site_Importer_Default_Templates {

    /**
     * Slots that have a built-in design behind them.
     */
    public static function slots() {
        return array( '404', 'search', 'archive', 'maintenance', 'coming_soon', 'thank_you' );
    }

    public static function has_design( $slot ) {
        return in_array( $slot, self::slots(), true );
    }

    /**
     * Prints the built-in design for a slot as a complete document.
     *
     * @param string $slot
     * @param int    $status HTTP status to send.
     * @param bool   $exit   Stop the request afterwards.
     */
    public static function render( $slot, $status = 200, $exit = true ) {
        if ( ! self::has_design( $slot ) ) {
            return false;
        }

        $tokens = class_exists( 'AI_Site_Importer_Templates' )
            ? AI_Site_Importer_Templates::tokens_for( $slot )
            : array();

        $chrome_id = self::chrome_source_id();

        // The whole point is that this page belongs to the imported site, so
        // it is printed through the same renderer as any imported page, using
        // a real page's head and <body> tag verbatim. Rebuilding the shell by
        // hand - picking out the stylesheet tags and leaving the rest - is
        // what left the header unstyled: an imported design's look lives in
        // far more than its <link> tags.
        if ( $chrome_id ) {
            // v6.6.0: the archive slot also carries the selected blog
            // template's stylesheet.
            $extra_head = self::borrowed_styles( $chrome_id )
                . '<style id="ais-builtin-template">' . self::css() . '</style>';
            if ( 'archive' === $slot && class_exists( 'AI_Site_Importer_Blog_Templates' ) ) {
                $extra_head .= '<style id="ais-blog-template">' . AI_Site_Importer_Blog_Templates::css() . '</style>';
            }
            return ai_site_importer_output_page_document( $chrome_id, array(
                'status'     => 'archive' === $slot && 200 === $status ? 0 : $status,
                'tokens'     => $tokens,
                'content'    => self::chrome_content( $slot ),
                'extra_head' => $extra_head,
                'title'      => 'archive' === $slot ? wp_get_document_title() : self::title( $slot ) . ' - ' . get_bloginfo( 'name' ),
                // The blog and its categories are pages to be found; a wrong address or a search is not.
                'noindex'    => 'archive' !== $slot,
                'about'      => 'archive' === $slot ? AI_Site_Importer_Templates::about() : null,
                'cache'      => 'archive' === $slot,
                'exit'       => $exit,
            ) );
        }

        return self::render_standalone( $slot, $status, $exit, $tokens );
    }

    /**
     * The built-in design wrapped in the site's shared header and footer.
     *
     * The placeholders are left for the_content to swap, which is the same
     * path every imported page takes - so the header here is byte-identical
     * to the header everywhere else.
     */
    /** The styles of the built-in designs, in the colours and letters of the website. */
    public static function own_css() {
        return self::css();
    }

    /** Any content between the shared header and footer. */
    public static function framed( $html ) {
        $top = AI_Site_Importer_Parts::is_active( 'header' ) ? AI_Site_Importer_Parts::placeholder( 'header' ) . "\n" : '';
        return $top . $html . ( AI_Site_Importer_Parts::is_active( 'footer' ) ? "\n" . AI_Site_Importer_Parts::placeholder( 'footer' ) : '' );
    }

    private static function chrome_content( $slot ) {
        $content = '';

        if ( class_exists( 'AI_Site_Importer_Parts' ) ) {
            if ( AI_Site_Importer_Parts::is_active( 'header' ) ) {
                $content .= AI_Site_Importer_Parts::placeholder( 'header' ) . "\n";
            }
            $content .= self::body( $slot );
            if ( AI_Site_Importer_Parts::is_active( 'footer' ) ) {
                $content .= "\n" . AI_Site_Importer_Parts::placeholder( 'footer' );
            }
            return $content;
        }

        return self::body( $slot );
    }

    /**
     * Last resort: a self-contained document.
     *
     * Only reached when there is no imported page to borrow a shell from, in
     * which case there is no site design to match anyway.
     */
    private static function render_standalone( $slot, $status, $exit, $tokens ) {
        show_admin_bar( false );

        if ( $status ) {
            status_header( (int) $status );
            nocache_headers();
        }

        $global_css = ai_site_importer_render_global_styles_css( ai_site_importer_get_global_styles() );

        echo "<!DOCTYPE html>\n";
        echo '<html ' . get_language_attributes() . ">\n<head>\n";
        echo "<meta charset=\"UTF-8\">\n";
        echo "<meta name=\"viewport\" content=\"width=device-width, initial-scale=1\">\n";
        echo '<title>' . esc_html( self::title( $slot ) . ' - ' . get_bloginfo( 'name' ) ) . "</title>\n";
        echo ( function_exists( 'ai_site_importer_robots_noindex_tag' ) ? ai_site_importer_robots_noindex_tag() : '<meta name="robots" content="noindex, follow, max-image-preview:large" />' ) . "\n";
        if ( $global_css ) {
            echo '<style id="ais-global-vars">' . $global_css . "</style>\n";
        }
        $chrome_id = self::chrome_source_id();
        if ( $chrome_id ) {
            echo self::borrowed_styles( $chrome_id ) . "\n";
        }
        echo '<style id="ais-builtin-template">' . self::css() . "</style>\n";
        if ( 'archive' === $slot && class_exists( 'AI_Site_Importer_Blog_Templates' ) ) {
            echo '<style id="ais-blog-template">' . AI_Site_Importer_Blog_Templates::css() . "</style>\n";
        }
        echo "</head>\n<body class=\"ais-builtin-body ais-builtin-{$slot}\">\n";

        $header = self::chrome_html( 'header' );
        if ( $header ) {
            echo $header . "\n";
        }

        echo $tokens ? strtr( self::body( $slot ), $tokens ) : self::body( $slot );

        $footer = self::chrome_html( 'footer' );
        if ( $footer ) {
            echo $footer . "\n";
        }

        if ( class_exists( 'AI_Site_Importer_Popups' ) ) {
            AI_Site_Importer_Popups::render_for_request( 0 );
        }

        echo "\n</body>\n</html>\n";

        if ( $exit ) {
            exit;
        }

        return true;
    }

    /* ======================================================================
       BORROWING THE SITE'S OWN LOOK
       ====================================================================== */

    /**
     * The imported page whose stylesheets this design should borrow.
     *
     * The front page first, because that is the page whose CSS is most
     * likely to cover the header and footer; any imported page otherwise.
     */
    public static function chrome_source_id() {
        $settings = class_exists( 'AI_Site_Importer_Templates' ) ? AI_Site_Importer_Templates::get_settings() : array();

        if ( ! empty( $settings['builtin_chrome'] ) ) {
            $chosen = (int) $settings['builtin_chrome'];
            if ( get_post( $chosen ) ) {
                return $chosen;
            }
        }

        $candidates = array();

        $front_id = (int) get_option( 'page_on_front' );
        if ( $front_id && get_post_meta( $front_id, '_ai_site_importer_page', true ) ) {
            // v15.25.0: with one header and footer for the whole website the home page is the right shell. They bring
            // their own styles, so nothing in the stored head is needed.
            if ( 'publish' === get_post_status( $front_id ) && class_exists( 'AI_Site_Importer_Chrome' ) && 'on' === AI_Site_Importer_Chrome::mode() && AI_Site_Importer_Parts::is_active( 'header', AI_Site_Importer_Chrome::SESSION ) ) {
                return $front_id;
            }
            $candidates[] = $front_id;
        }

        if ( class_exists( 'AI_Site_Importer_Parts' ) ) {
            foreach ( AI_Site_Importer_Parts::imported_page_ids() as $id ) {
                $candidates[] = (int) $id;
            }
        }

        // A page whose stored head has no CSS in it lends no design at all -
        // that is exactly how a template ends up rendering its markup with
        // the browser's default styling. Prefer any page that has some.
        $fallback = 0;
        foreach ( array_unique( $candidates ) as $id ) {
            // A page copied from another website never lends its look to this one, unless it is the home page.
            if ( ! $id || ! get_post( $id ) || ( $id !== $front_id && get_post_meta( $id, '_smwp_copy', true ) ) ) {
                continue;
            }
            if ( self::page_has_styles( $id ) ) {
                return (int) $id;
            }
            if ( ! $fallback ) {
                $fallback = (int) $id;
            }
        }

        return $fallback;
    }

    /**
     * Whether a page carries styling at all, in its head or in its body.
     *
     * Plenty of AI-generated pages keep their entire stylesheet in a <style>
     * block inside the document body rather than in <head>, and the importer
     * stores that markup exactly as written. A template that only ever looked
     * at the stored head therefore borrowed nothing from those pages and
     * rendered with no design - while the page itself looked perfectly fine,
     * because its CSS travels with its own content.
     */
    public static function page_has_styles( $page_id ) {
        return '' !== trim( self::borrowed_styles( $page_id ) );
    }

    /**
     * The style tags of a page, gathered from its head and its content.
     *
     * @return string
     */
    public static function borrowed_styles( $page_id ) {
        $sources = array(
            (string) get_post_meta( $page_id, '_ai_site_importer_head', true ),
            (string) get_post_field( 'post_content', $page_id ),
        );

        $out  = '';
        $seen = array();

        foreach ( $sources as $markup ) {
            if ( '' === trim( $markup ) ) {
                continue;
            }

            if ( preg_match_all( '#<link\b[^>]*>#is', $markup, $links ) ) {
                foreach ( $links[0] as $tag ) {
                    if ( ! preg_match( '/rel=["\']?(stylesheet|preconnect|dns-prefetch)/i', $tag ) ) {
                        continue;
                    }
                    $key = md5( $tag );
                    if ( isset( $seen[ $key ] ) ) {
                        continue;
                    }
                    $seen[ $key ] = true;
                    $out         .= $tag . "\n";
                }
            }

            if ( preg_match_all( '#<style\b[^>]*>.*?</style\s*>#is', $markup, $styles ) ) {
                foreach ( $styles[0] as $tag ) {
                    // The plugin's own blocks are added separately and would
                    // otherwise be emitted twice.
                    if ( false !== strpos( $tag, 'id="ais-' ) ) {
                        continue;
                    }
                    $key = md5( $tag );
                    if ( isset( $seen[ $key ] ) ) {
                        continue;
                    }
                    $seen[ $key ] = true;
                    $out         .= $tag . "\n";
                }
            }
        }

        return $out;
    }

    /**
     * Imported pages whose head was lost, which is what an unstyled template
     * or page looks like from the outside.
     *
     * @return int[]
     */
    public static function pages_missing_styles() {
        if ( ! class_exists( 'AI_Site_Importer_Parts' ) ) {
            return array();
        }

        $broken = array();
        foreach ( AI_Site_Importer_Parts::imported_page_ids() as $id ) {
            // A page made here carries its look in its own sections. It has no imported style sheet to lose.
            if ( ! get_post_meta( $id, '_smwp_native', true ) && ! self::page_has_styles( $id ) ) {
                $broken[] = (int) $id;
            }
        }

        return $broken;
    }

    /* ======================================================================
       COLOUR
       ====================================================================== */

    /**
     * The colours and type the built-in designs should wear.
     *
     * A fixed palette here is simply wrong on someone else's site - an orange
     * 404 on a blue site reads as a different website, which is the problem
     * these templates exist to avoid.
     *
     * AI page builders almost always declare a design token block, so the
     * first place to look is the site's own :root custom properties. Their
     * names are conventional enough to map (--accent, --brand, --primary all
     * mean the same thing), and reading them gives an exact match rather than
     * a guess. Only when a site declares none does this fall back to counting
     * colours in the stylesheet.
     *
     * @return array accent, heading, text, muted, background, border, font
     */
    public static function palette() {
        $palette = array(
            'accent'     => '#1f2937',
            'heading'    => '#111827',
            'text'       => '#374151',
            'muted'      => '#6b7280',
            'background' => '#ffffff',
            'border'     => '#e5e7eb',
            'font'       => '-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif',
        );

        $chrome_id = self::chrome_source_id();
        if ( $chrome_id ) {
            $cache_key = 'ais_palette_' . $chrome_id;
            $derived   = get_transient( $cache_key );

            if ( ! is_array( $derived ) ) {
                $derived = self::derive_palette( $chrome_id );
                set_transient( $cache_key, $derived, DAY_IN_SECONDS );
            }

            foreach ( $derived as $key => $value ) {
                if ( '' !== $value && isset( $palette[ $key ] ) ) {
                    $palette[ $key ] = $value;
                }
            }
        }

        // Global Colors win over anything read from the CSS, but only where
        // the user actually moved them off the plugin's own defaults.
        $defaults = ai_site_importer_default_global_styles();
        $stock    = array();
        foreach ( $defaults['colors'] as $color ) {
            $stock[ $color['id'] ] = strtolower( $color['hex'] );
        }

        $map     = array( 'primary' => 'accent', 'secondary' => 'heading', 'text' => 'text', 'muted' => 'muted', 'background' => 'background', 'border' => 'border' );
        $globals = ai_site_importer_get_global_styles();

        if ( ! empty( $globals['colors'] ) && is_array( $globals['colors'] ) ) {
            foreach ( $globals['colors'] as $color ) {
                if ( empty( $color['id'] ) || empty( $color['hex'] ) || ! isset( $map[ $color['id'] ] ) ) {
                    continue;
                }
                $hex = sanitize_hex_color( $color['hex'] );
                if ( ! $hex ) {
                    continue;
                }
                if ( isset( $stock[ $color['id'] ] ) && strtolower( $hex ) === $stock[ $color['id'] ] ) {
                    continue;
                }
                $palette[ $map[ $color['id'] ] ] = $hex;
            }
        }

        // An accent typed in by hand beats every kind of detection.
        $settings = class_exists( 'AI_Site_Importer_Templates' ) ? AI_Site_Importer_Templates::get_settings() : array();
        if ( ! empty( $settings['builtin_accent'] ) ) {
            $chosen = sanitize_hex_color( $settings['builtin_accent'] );
            if ( $chosen ) {
                $palette['accent'] = $chosen;
            }
        }

        return $palette;
    }

    /**
     * Kept for the settings screen, which shows the accent on its own.
     */
    public static function accent_color() {
        $palette = self::palette();
        return $palette['accent'];
    }

    /**
     * Reads a palette out of one page's stylesheet.
     */
    private static function derive_palette( $page_id ) {
        $css = self::stylesheet_text( $page_id );
        if ( '' === $css ) {
            return array();
        }

        $tokens  = self::root_tokens( $css );
        $palette = array();

        $names = array(
            'accent'     => array( 'accent', 'primary', 'brand', 'brand-primary', 'color-primary', 'theme', 'theme-color', 'main', 'cta' ),
            'heading'    => array( 'heading', 'headings', 'title', 'headline', 'color-heading', 'navy', 'dark', 'ink' ),
            'text'       => array( 'text', 'body-color', 'color-text', 'foreground', 'fg', 'copy' ),
            'muted'      => array( 'muted', 'secondary-text', 'subtle', 'gray', 'grey', 'dim', 'meta' ),
            'background' => array( 'bg', 'background', 'surface', 'color-bg', 'page-bg', 'paper' ),
            'border'     => array( 'line', 'border', 'rule', 'divider', 'stroke', 'hairline' ),
        );

        foreach ( $names as $slot => $candidates ) {
            foreach ( $candidates as $candidate ) {
                if ( ! isset( $tokens[ $candidate ] ) ) {
                    continue;
                }
                $hex = sanitize_hex_color( trim( $tokens[ $candidate ] ) );
                if ( $hex ) {
                    $palette[ $slot ] = $hex;
                    break;
                }
            }
        }

        foreach ( array( 'sans', 'font', 'font-body', 'body-font', 'font-family', 'font-sans', 'font-base', 'font-primary' ) as $candidate ) {
            if ( empty( $tokens[ $candidate ] ) ) {
                continue;
            }
            $family = ai_site_importer_sanitize_font_family( $tokens[ $candidate ] );
            if ( $family ) {
                $palette['font'] = $family;
                break;
            }
        }

        if ( empty( $palette['font'] ) && preg_match( '/\bbody\s*\{[^}]*font-family\s*:\s*([^;}]+)/is', $css, $body_font ) ) {
            $family = ai_site_importer_sanitize_font_family( self::resolve_value( trim( $body_font[1] ), $tokens ) );
            if ( $family ) {
                $palette['font'] = $family;
            }
        }

        // No token block: fall back to whichever colour the stylesheet leans
        // on most, ignoring greys, near-blacks and near-whites - those are
        // text and background, never the accent.
        if ( empty( $palette['accent'] ) ) {
            $palette['accent'] = self::most_used_colour( $css );
        }

        return array_filter( $palette );
    }

    /**
     * Every custom property declared on :root or html, with one level of
     * var() indirection resolved.
     *
     * @return array name (without the leading dashes) => value
     */
    private static function root_tokens( $css ) {
        $tokens = array();

        if ( preg_match_all( '/(?::root|\bhtml)[^{]*\{([^}]*)\}/is', $css, $blocks ) ) {
            foreach ( $blocks[1] as $block ) {
                if ( preg_match_all( '/--([A-Za-z0-9_-]+)\s*:\s*([^;]+)/', $block, $pairs, PREG_SET_ORDER ) ) {
                    foreach ( $pairs as $pair ) {
                        $name = strtolower( trim( $pair[1] ) );
                        if ( ! isset( $tokens[ $name ] ) ) {
                            $tokens[ $name ] = trim( $pair[2] );
                        }
                    }
                }
            }
        }

        foreach ( $tokens as $name => $value ) {
            $tokens[ $name ] = self::resolve_value( $value, $tokens, 0 );
        }

        return $tokens;
    }

    /**
     * Turns "var(--sans)" into the value --sans holds.
     */
    private static function resolve_value( $value, $tokens, $depth = 0 ) {
        if ( $depth > 3 || false === strpos( $value, 'var(' ) ) {
            return $value;
        }

        return preg_replace_callback(
            '/var\(\s*--([A-Za-z0-9_-]+)\s*(?:,([^()]*))?\)/',
            function ( $m ) use ( $tokens, $depth ) {
                $name = strtolower( $m[1] );
                if ( isset( $tokens[ $name ] ) ) {
                    return self::resolve_value( $tokens[ $name ], $tokens, $depth + 1 );
                }
                return isset( $m[2] ) ? trim( $m[2] ) : '';
            },
            $value
        );
    }

    private static function most_used_colour( $css ) {
        if ( ! preg_match_all( '/#([0-9a-f]{6}|[0-9a-f]{3})\b/i', $css, $hits ) ) {
            return '';
        }

        $counts = array();
        foreach ( $hits[1] as $hex ) {
            if ( 3 === strlen( $hex ) ) {
                $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
            }
            $hex = strtolower( $hex );

            $r = hexdec( substr( $hex, 0, 2 ) );
            $g = hexdec( substr( $hex, 2, 2 ) );
            $b = hexdec( substr( $hex, 4, 2 ) );

            if ( max( $r, $g, $b ) - min( $r, $g, $b ) < 40 ) {
                continue;
            }
            $luma = ( 0.2126 * $r ) + ( 0.7152 * $g ) + ( 0.0722 * $b );
            if ( $luma > 225 || $luma < 25 ) {
                continue;
            }

            $key            = '#' . $hex;
            $counts[ $key ] = isset( $counts[ $key ] ) ? $counts[ $key ] + 1 : 1;
        }

        if ( empty( $counts ) ) {
            return '';
        }

        arsort( $counts );

        return key( $counts );
    }

    /**
     * All of a page's CSS as plain text: its inline blocks plus its first
     * local stylesheet file.
     */
    private static function stylesheet_text( $page_id ) {
        $markup = self::borrowed_styles( $page_id );
        $css    = '';

        if ( preg_match_all( '#<style\b[^>]*>(.*?)</style\s*>#is', $markup, $inline ) ) {
            $css .= implode( "\n", $inline[1] );
        }

        if ( preg_match( '#<link\b[^>]*rel=["\']?stylesheet[^>]*href=["\']([^"\']+)["\']#i', $markup, $href ) ) {
            $file = self::local_stylesheet_path( $href[1] );
            if ( $file && is_readable( $file ) && filesize( $file ) < 2097152 ) {
                $css .= "\n" . (string) file_get_contents( $file );
            }
        }

        return $css;
    }

    private static function local_stylesheet_path( $url ) {
        $upload = wp_upload_dir();
        if ( ! empty( $upload['error'] ) ) {
            return '';
        }

        $base = set_url_scheme( trailingslashit( $upload['baseurl'] ), 'https' );
        $url  = set_url_scheme( strtok( $url, '?' ), 'https' );

        if ( 0 !== strpos( $url, $base ) ) {
            return '';
        }

        return trailingslashit( $upload['basedir'] ) . substr( $url, strlen( $base ) );
    }
    /* ======================================================================
       THE DESIGNS
       ====================================================================== */

    public static function title( $slot ) {
        $titles = array(
            '404'         => __( 'Page not found', 'ai-site-importer' ),
            'search'      => __( 'Search results', 'ai-site-importer' ),
            'archive'     => __( 'Articles', 'ai-site-importer' ),
            'maintenance' => __( 'Back shortly', 'ai-site-importer' ),
            'coming_soon' => __( 'Coming soon', 'ai-site-importer' ),
            'thank_you'   => __( 'Thank you', 'ai-site-importer' ),
        );

        return isset( $titles[ $slot ] ) ? $titles[ $slot ] : get_bloginfo( 'name' );
    }

    /**
     * The built-in markup for a slot, tokens left in place.
     *
     * They are substituted by whichever renderer prints it, after the shared
     * header and footer have gone in - so a {{ais_search_form}} sitting in
     * someone's header is filled too.
     */
    private static function body( $slot ) {
        switch ( $slot ) {
            case '404':
                $html = self::body_404();
                break;
            case 'search':
                $html = self::body_search();
                break;
            case 'archive':
                $html = self::body_archive();
                break;
            case 'maintenance':
                $html = self::body_notice(
                    self::icon( 'wrench' ),
                    __( 'We will be back very soon', 'ai-site-importer' ),
                    __( 'The site is down for a short while for maintenance. Thanks for your patience - please try again in a few minutes.', 'ai-site-importer' ),
                    false
                );
                break;
            case 'coming_soon':
                $html = self::body_notice(
                    self::icon( 'rocket' ),
                    /* translators: %s: site name */
                    sprintf( __( '%s is launching soon', 'ai-site-importer' ), get_bloginfo( 'name' ) ),
                    __( 'We are putting the finishing touches to the new site. Come back shortly.', 'ai-site-importer' ),
                    false
                );
                break;
            case 'thank_you':
                $html = self::body_notice(
                    self::icon( 'check' ),
                    __( 'Thank you', 'ai-site-importer' ),
                    __( 'We have received your message and will get back to you shortly.', 'ai-site-importer' ),
                    true
                );
                break;
            default:
                return '';
        }

        return $html;
    }

    private static function body_404() {
        $links = self::popular_links();

        $html  = '<main class="ais-tpl"><div class="ais-tpl__inner ais-tpl__inner--center">';
        $html .= '<p class="ais-tpl__code">404</p>';
        $html .= '<h1 class="ais-tpl__title">' . esc_html__( 'We cannot find that page', 'ai-site-importer' ) . '</h1>';
        $html .= '<p class="ais-tpl__lead">' . esc_html__( 'The link may be out of date, or the address may have a typo in it. Try a search, or pick up from one of the pages below.', 'ai-site-importer' ) . '</p>';
        $html .= '<div class="ais-tpl__search">{{ais_search_form}}</div>';
        $html .= '<p class="ais-tpl__actions"><a class="ais-tpl__button" href="' . esc_url( home_url( '/' ) ) . '">' . esc_html__( 'Back to the homepage', 'ai-site-importer' ) . '</a></p>';

        if ( $links ) {
            $html .= '<div class="ais-tpl__links"><p class="ais-tpl__links-label">' . esc_html__( 'Popular pages', 'ai-site-importer' ) . '</p><ul>';
            foreach ( $links as $link ) {
                $html .= '<li><a href="' . esc_url( $link['url'] ) . '">' . esc_html( $link['title'] ) . '</a></li>';
            }
            $html .= '</ul></div>';
        }

        $html .= '</div></main>';

        return $html;
    }

    private static function body_search() {
        $html  = '<main class="ais-tpl"><div class="ais-tpl__inner">';
        $html .= '<h1 class="ais-tpl__title">' . esc_html__( 'Search results', 'ai-site-importer' ) . '</h1>';
        $html .= '<p class="ais-tpl__lead">{{ais_search_count}} ' . esc_html__( 'result(s) for', 'ai-site-importer' ) . ' &ldquo;{{ais_search_query}}&rdquo;</p>';
        $html .= '<div class="ais-tpl__search">{{ais_search_form}}</div>';
        $html .= '{{ais_search_results}}';
        $html .= '</div></main>';

        return $html;
    }

    private static function body_archive() {
        // v6.6.0: the archive design is now one of four selectable blog
        // templates (see AI_Site_Importer_Blog_Templates). The old static
        // markup stays as the fallback if that class is unavailable.
        if ( class_exists( 'AI_Site_Importer_Blog_Templates' ) ) {
            return AI_Site_Importer_Blog_Templates::archive_body();
        }

        $html  = '<main class="ais-tpl"><div class="ais-tpl__inner">';
        $html .= '<h1 class="ais-tpl__title">{{ais_archive_title}}</h1>';
        $html .= '{{ais_post_list}}';
        $html .= '{{ais_pagination}}';
        $html .= '</div></main>';

        return $html;
    }

    private static function body_notice( $icon, $title, $text, $show_home ) {
        $html  = '<main class="ais-tpl"><div class="ais-tpl__inner ais-tpl__inner--center">';
        $html .= '<div class="ais-tpl__icon">' . $icon . '</div>';
        $html .= '<h1 class="ais-tpl__title">' . esc_html( $title ) . '</h1>';
        $html .= '<p class="ais-tpl__lead">' . esc_html( $text ) . '</p>';
        if ( $show_home ) {
            $html .= '<p class="ais-tpl__actions"><a class="ais-tpl__button" href="' . esc_url( home_url( '/' ) ) . '">' . esc_html__( 'Back to the homepage', 'ai-site-importer' ) . '</a></p>';
        }
        $html .= '</div></main>';

        return $html;
    }

    /**
     * A handful of real pages to offer instead of the missing one.
     *
     * A 404 that only says "not found" wastes the visit; the imported site's
     * own top-level pages are the cheapest recovery route there is.
     */
    private static function popular_links( $limit = 6 ) {
        $pages = get_posts( array(
            'post_type'      => 'page',
            'post_status'    => 'publish',
            'posts_per_page' => $limit,
            'orderby'        => 'menu_order title',
            'order'          => 'ASC',
            'meta_query'     => array(
                array(
                    'key'   => '_ai_site_importer_page',
                    'value' => '1',
                ),
                array(
                    'key'     => '_ais_popup',
                    'compare' => 'NOT EXISTS',
                ),
            ),
        ) );

        $front_id  = (int) get_option( 'page_on_front' );
        $slot_ids  = array();
        if ( class_exists( 'AI_Site_Importer_Templates' ) ) {
            foreach ( array_keys( AI_Site_Importer_Templates::slots() ) as $slot ) {
                $slot_ids[] = AI_Site_Importer_Templates::get_slot_page( $slot );
            }
        }

        $links = array();
        foreach ( $pages as $page ) {
            // Offering the homepage twice, or offering the 404 page itself,
            // is worse than offering nothing.
            if ( (int) $page->ID === $front_id || in_array( (int) $page->ID, array_map( 'intval', $slot_ids ), true ) ) {
                continue;
            }
            $links[] = array(
                'title' => $page->post_title,
                'url'   => get_permalink( $page->ID ),
            );
        }

        return $links;
    }

    private static function icon( $name ) {
        $icons = array(
            'wrench' => '<svg viewBox="0 0 24 24" width="40" height="40" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/></svg>',
            'rocket' => '<svg viewBox="0 0 24 24" width="40" height="40" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M4.5 16.5c-1.5 1.26-2 5-2 5s3.74-.5 5-2c.71-.84.7-2.13-.09-2.91a2.18 2.18 0 0 0-2.91-.09z"/><path d="M12 15l-3-3a22 22 0 0 1 2-3.95A12.88 12.88 0 0 1 22 2c0 2.72-.78 7.5-6 11a22.35 22.35 0 0 1-4 2z"/><path d="M9 12H4s.55-3.03 2-4c1.62-1.08 5 0 5 0"/><path d="M12 15v5s3.03-.55 4-2c1.08-1.62 0-5 0-5"/></svg>',
            'check'  => '<svg viewBox="0 0 24 24" width="40" height="40" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>',
        );

        return isset( $icons[ $name ] ) ? $icons[ $name ] : '';
    }

    /**
     * Styling for the built-in body only.
     *
     * Everything is namespaced under .ais-tpl and every value falls back to
     * a sane default, so it looks right whether the site has set its Global
     * Colors & Fonts or not - and never fights the imported stylesheet that
     * is dressing the header and footer above and below it.
     */
    /** Exposes the generated CSS so a test can assert on it. */
    public static function render_css_probe() {
        return self::css();
    }

    private static function css() {
        $p = self::palette();

        // These land inside a <style> block, where HTML entities are never
        // decoded - so esc_attr() here would turn font-family:"Poppins" into
        // font-family:&quot;Poppins&quot; and silently break the typeface.
        // Each value is validated for CSS instead.
        $safe = function ( $hex, $fallback ) {
            $hex = sanitize_hex_color( $hex );
            return $hex ? $hex : $fallback;
        };
        $font = ai_site_importer_sanitize_font_family( $p['font'] );
        if ( '' === $font ) {
            $font = '-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif';
        }

        return '.ais-tpl,.ais-blog,.smb-post,.smb-talk,.smb-read,[class^=ais-post--],.ais-builtin-body{'
            . '--ais-tpl-accent:' . $safe( $p['accent'], '#1f2937' ) . ';'
            . '--ais-tpl-heading:' . $safe( $p['heading'], '#111827' ) . ';'
            . '--ais-tpl-text:' . $safe( $p['text'], '#374151' ) . ';'
            . '--ais-tpl-muted:' . $safe( $p['muted'], '#6b7280' ) . ';'
            . '--ais-tpl-bg:' . $safe( $p['background'], '#ffffff' ) . ';'
            . '--ais-tpl-line:' . $safe( $p['border'], '#e5e7eb' ) . ';'
            . '--ais-tpl-font:' . $font . ';'
            . '}'
            . '.ais-builtin-body{margin:0;background:var(--ais-tpl-bg);color:var(--ais-tpl-text);font-family:var(--ais-tpl-font);-webkit-font-smoothing:antialiased;}'
            . '.ais-tpl{display:block;padding:clamp(48px,9vw,110px) 20px;}'
            . '.ais-tpl__inner{max-width:760px;margin:0 auto;}'
            . '.ais-tpl__inner--center{text-align:center;}'
            . '.ais-tpl__code{margin:0 0 4px;font-family:var(--ais-tpl-font);font-size:clamp(72px,16vw,150px);font-weight:800;line-height:1;letter-spacing:-.04em;color:var(--ais-tpl-accent);opacity:.92;}'
            . '.ais-tpl__icon{color:var(--ais-tpl-accent);margin-bottom:18px;}'
            . '.ais-tpl__title{margin:0 0 14px;font-family:var(--ais-tpl-font);font-size:clamp(26px,4.2vw,42px);font-weight:700;line-height:1.18;letter-spacing:-.02em;color:var(--ais-tpl-heading);}'
            . '.ais-tpl__lead{margin:0 auto 26px;max-width:56ch;font-size:clamp(15px,1.6vw,17px);line-height:1.7;color:var(--ais-tpl-muted);}'
            . '.ais-tpl__search{margin:0 auto 26px;max-width:460px;}'
            . '.ais-template-search{display:flex;gap:8px;}'
            . '.ais-template-search-field{flex:1;min-width:0;padding:13px 16px;font:inherit;font-size:15px;color:inherit;background:#fff;border:1px solid var(--ais-tpl-line);border-radius:10px;}'
            . '.ais-template-search-field:focus{outline:2px solid var(--ais-tpl-accent);outline-offset:1px;border-color:transparent;}'
            . '.ais-template-search-submit,.ais-tpl__button{display:inline-block;padding:13px 24px;font:inherit;font-family:var(--ais-tpl-font);font-size:15px;font-weight:600;line-height:1.2;color:#fff;background:var(--ais-tpl-accent);border:0;border-radius:10px;cursor:pointer;text-decoration:none;transition:filter .15s ease;}'
            . '.ais-template-search-submit:hover,.ais-tpl__button:hover{filter:brightness(.92);}'
            . '.ais-tpl__actions{margin:0 0 34px;}'
            . '.ais-tpl__links{margin-top:34px;padding-top:26px;border-top:1px solid var(--ais-tpl-line);}'
            . '.ais-tpl__links-label{margin:0 0 12px;font-size:12px;font-weight:700;letter-spacing:.09em;text-transform:uppercase;color:var(--ais-tpl-muted);}'
            . '.ais-tpl__links ul{display:flex;flex-wrap:wrap;justify-content:center;gap:8px 10px;margin:0;padding:0;list-style:none;}'
            . '.ais-tpl__links a{display:inline-block;padding:8px 15px;font-size:14px;text-decoration:none;color:var(--ais-tpl-heading);background:rgba(0,0,0,.035);border:1px solid var(--ais-tpl-line);border-radius:999px;transition:background .15s ease;}'
            . '.ais-tpl__links a:hover{background:rgba(0,0,0,.07);}'
            . '.ais-template-results{display:grid;gap:26px;margin-top:8px;text-align:left;}'
            . '.ais-template-result{display:flex;gap:18px;align-items:flex-start;padding-bottom:26px;border-bottom:1px solid var(--ais-tpl-line);}'
            . '.ais-template-result:last-child{border-bottom:0;padding-bottom:0;}'
            . '.ais-template-result-thumb{flex:0 0 150px;}'
            . '.ais-template-result-image{width:100%;height:auto;border-radius:10px;display:block;}'
            . '.ais-template-result-title{margin:0 0 6px;font-family:var(--ais-font-h2,inherit);font-size:19px;font-weight:700;line-height:1.35;}'
            . '.ais-template-result-title a{color:var(--ais-tpl-heading);text-decoration:none;}'
            . '.ais-template-result-title a:hover{color:var(--ais-tpl-accent);}'
            . '.ais-template-result-meta{margin:0 0 8px;font-size:13px;color:var(--ais-tpl-muted);}'
            . '.ais-template-result-excerpt{margin:0 0 10px;font-size:15px;line-height:1.7;color:var(--ais-tpl-text);}'
            . '.ais-template-result-link{font-size:14px;font-weight:600;color:var(--ais-tpl-accent);text-decoration:none;}'
            . '.ais-template-empty{margin:0;padding:34px 0;font-size:16px;color:var(--ais-tpl-muted);}'
            . '.ais-template-pagination{margin-top:34px;}'
            . '.ais-template-pagination ul{display:flex;flex-wrap:wrap;gap:6px;margin:0;padding:0;list-style:none;justify-content:center;}'
            . '.ais-template-pagination a,.ais-template-pagination span{display:inline-block;min-width:38px;padding:9px 12px;text-align:center;font-size:14px;text-decoration:none;color:var(--ais-tpl-heading);border:1px solid var(--ais-tpl-line);border-radius:8px;}'
            . '.ais-template-pagination .current{background:var(--ais-tpl-accent);border-color:var(--ais-tpl-accent);color:#fff;}'
            . '@media (max-width:600px){.ais-template-result{flex-direction:column;gap:12px;}.ais-template-result-thumb{flex:none;width:100%;}.ais-template-search{flex-direction:column;}}';
    }
}

}
