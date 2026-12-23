<?php
/**
 * One header and one footer for the whole website (v13.0.0).
 *
 * The markup lives in the shared parts store under its own key, and is put
 * onto pages while they are printed. Page content is not rewritten to do it,
 * so switching the feature off gives every page its own header back.
 */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Chrome {

    /** '' = the older automatic behaviour, 'on' = one for the site, 'off' = each page its own. */
    const MODE    = 'smwp_site_chrome';
    const SESSION = '__site';
    const LOGO    = 'smwp_logo';
    const HIDDEN  = '_smwp_hide_chrome';
    const OWN     = '_smwp_own_';

    public static function register() {
        add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 );
        add_action( 'admin_post_smwp_chrome', array( __CLASS__, 'handle' ) );
        add_action( 'wp_head', array( __CLASS__, 'preset_css' ), 31 );
        add_action( 'wp_footer', array( __CLASS__, 'preset_js' ), 31 );
    }

    public static function mode() {
        $mode = get_option( self::MODE, '' );
        return in_array( $mode, array( 'on', 'off' ), true ) ? $mode : '';
    }

    public static function hidden( $page_id ) {
        return (bool) get_post_meta( (int) $page_id, self::HIDDEN, true );
    }

    /* ---------------------------------------------------------------------
     * Putting the shared parts on a page
     * ------------------------------------------------------------------- */

    /**
     * The page's own header or footer, only when it is clearly one: a header
     * ahead of the content, a footer after it. A hero marked up as <header>
     * or the footer of a card must never be swapped out.
     *
     * @return array|null array( start, length )
     */
    public static function own_region( $html, $which ) {
        $names = 'header' === $which ? 'site-header|main-header|masthead|navbar|topbar' : 'site-footer|main-footer|colophon';
        $tag   = 'header' === $which ? 'header|nav' : 'footer';
        $open  = '#<(?:(?:' . $tag . ')\b[^>]*|[a-z0-9]+\b[^>]*\b(?:class|id)\s*=\s*["\'](?:[^"\']*\s)?(?:' . $names . ')(?:\s[^"\']*)?["\'][^>]*)>#i';
        if ( ! preg_match_all( $open, $html, $found, PREG_OFFSET_CAPTURE ) ) {
            return null;
        }

        if ( 'header' === $which ) {
            $at = $found[0][0][1];
            if ( preg_match( '#<(?:section|main|article|h1)\b#i', $html, $first, PREG_OFFSET_CAPTURE ) && $at > $first[0][1] ) {
                return null;
            }
        } else {
            $at = end( $found[0] )[1];
        }

        $length = self::element_length( $html, $at );
        if ( ! $length ) {
            return null;
        }
        $region = substr( $html, $at, $length );

        if ( 'header' === $which ) {
            if ( false !== stripos( $region, '<h1' ) || ! preg_match( '#<(?:a|nav)\b#i', $region )
                || AI_Site_Importer_Parts::looks_like_page_furniture( $region ) ) {
                return null;
            }
        } elseif ( preg_match( '#</(?:section|main|article)>#i', substr( $html, $at + $length ) ) ) {
            return null;
        }

        return array( $at, $length );
    }

    /** Length of the element starting at $at, counting nested tags of its name. */
    private static function element_length( $html, $at ) {
        if ( ! preg_match( '#\G<([a-z0-9]+)#i', $html, $m, 0, $at ) ) {
            return 0;
        }
        preg_match_all( '#<(/?)' . $m[1] . '(?=[\s/>])[^>]*>#i', $html, $tags, PREG_SET_ORDER | PREG_OFFSET_CAPTURE, $at );
        $depth = 0;
        foreach ( $tags as $t ) {
            $depth += '/' === $t[1][0] ? -1 : 1;
            if ( $depth <= 0 ) {
                return $t[0][1] + strlen( $t[0][0] ) - $at;
            }
        }
        return 0;
    }

    /** Called with the finished body of an imported page. */
    public static function apply( $body, $page_id ) {
        if ( 'on' !== self::mode() || self::hidden( $page_id ) || get_post_meta( $page_id, '_ais_popup', true ) ) {
            return $body;
        }
        foreach ( AI_Site_Importer_Parts::names() as $which ) {
            if ( ! AI_Site_Importer_Parts::is_active( $which, self::SESSION ) || false !== strpos( $body, 'data-ais-part="' . $which . '"' ) ) {
                continue;
            }
            $part = AI_Site_Importer_Parts::get( $which, self::SESSION );
            $html = AI_Site_Importer_Parts::mark_root( $part['html'], $which );
            // The shared part arrives after the content filters, so its forms are made live here.
            if ( class_exists( 'AI_Site_Importer_Forms' ) ) {
                $html = AI_Site_Importer_Forms::enhance_forms( $html );
            }
            $html = AI_Site_Importer_Sites::current( self::logo( $html ) );
            $own  = self::own_region( $body, $which );
            if ( $own ) {
                $body = substr_replace( $body, $html, $own[0], $own[1] );
            } else {
                $body = 'header' === $which ? $html . "\n" . $body : $body . "\n" . $html;
            }
        }
        return $body;
    }

    /**
     * Before a save overwrites a page: keep a copy of the header or footer it
     * had itself, for the day the shared one is switched off.
     */
    public static function remember_own( $page_id, $new_content ) {
        if ( 'on' !== self::mode() ) {
            return;
        }
        $old = (string) get_post_field( 'post_content', $page_id );
        foreach ( AI_Site_Importer_Parts::names() as $which ) {
            $token = AI_Site_Importer_Parts::placeholder( $which );
            if ( false === strpos( $new_content, $token ) || false !== strpos( $old, $token ) ) {
                continue;
            }
            $own = self::own_region( $old, $which );
            update_post_meta( $page_id, self::OWN . $which, wp_slash( $own ? substr( $old, $own[0], $own[1] ) : '' ) );
        }
    }

    /** What a placeholder shows while the shared parts are switched off. */
    public static function own_markup( $page_id, $which ) {
        if ( metadata_exists( 'post', $page_id, self::OWN . $which ) ) {
            return (string) get_post_meta( $page_id, self::OWN . $which, true );
        }
        $source = AI_Site_Importer_Parts::source_markup( $page_id );
        $own    = '' !== $source ? self::own_region( $source, $which ) : null;
        if ( $own ) {
            return substr( $source, $own[0], $own[1] );
        }
        $part = AI_Site_Importer_Parts::get( $which, AI_Site_Importer_Parts::session_for_page( $page_id ) );
        return $part['enabled'] ? $part['html'] : '';
    }

    /* ---------------------------------------------------------------------
     * Ready-made designs
     * ------------------------------------------------------------------- */

    public static function presets() {
        return array(
            'header' => array( 'h1' => 'Logo left, menu right', 'h2' => 'Centred logo, menu below', 'h3' => 'Dark bar with button' ),
            'footer' => array( 'f1' => 'Three columns', 'f2' => 'Simple, centred' ),
        );
    }

    private static function page_links() {
        $front = (int) get_option( 'page_on_front' );
        $out   = '<a href="' . esc_url( home_url( '/' ) ) . '">Home</a>';
        $ids   = get_posts( array(
            'post_type'      => 'page',
            'post_status'    => 'publish',
            'posts_per_page' => 5,
            'orderby'        => 'menu_order title',
            'order'          => 'ASC',
            'fields'         => 'ids',
            'post__not_in'   => $front ? array( $front ) : array(),
            'meta_query'     => array(
                array( 'key' => '_ai_site_importer_page', 'value' => '1' ),
                array( 'key' => '_ais_popup', 'compare' => 'NOT EXISTS' ),
                array( 'key' => self::HIDDEN, 'compare' => 'NOT EXISTS' ),
            ),
        ) );
        foreach ( $ids as $id ) {
            $out .= '<a href="' . esc_url( get_permalink( $id ) ) . '">' . esc_html( get_the_title( $id ) ) . '</a>';
        }
        return $out;
    }

    /** The logo from Store Settings, or else the one set in WordPress. */
    public static function logo_id() {
        $own = (array) get_option( self::LOGO, array() );
        foreach ( array( $own['id'] ?? 0, get_theme_mod( 'custom_logo' ), get_option( 'site_logo' ) ) as $id ) {
            if ( $id && wp_attachment_is_image( (int) $id ) ) {
                return (int) $id;
            }
        }
        return 0;
    }

    /** Puts the logo where a ready header shows the name of the website. */
    public static function logo( $html ) {
        return preg_replace_callback( '~(<a\b[^>]*class="[^"]*(?:-head__logo|-nav__brand|-ndark__brand|-pn__brand)\b[^"]*"[^>]*>)\s*(?:([^<]*)|<img\b[^>]*class="smx-logo"[^>]*>)\s*(</a>)~', static function ( $m ) {
            $name = esc_html( get_bloginfo( 'name' ) );
            $id   = self::logo_id();
            if ( ! $id ) {
                return '' === trim( $m[2] ) ? $m[1] . $name . $m[3] : $m[0];
            }
            $src = wp_get_attachment_image_src( $id, 'medium_large' );
            $own = (array) get_option( self::LOGO, array() );
            return $m[1] . '<img class="smx-logo" src="' . esc_url( $src[0] ) . '" width="' . (int) $src[1] . '" height="' . (int) $src[2] . '" alt="' . esc_attr( get_bloginfo( 'name' ) ) . '" style="--smx-logo:' . min( 90, max( 20, (int) ( $own['size'] ?? 40 ) ) ) . 'px" decoding="async">' . $m[3];
        }, $html ) ?? $html;
    }

    public static function preset_markup( $id ) {
        $name  = esc_html( get_bloginfo( 'name' ) );
        $about = esc_html( get_bloginfo( 'description' ) );
        $logo  = (int) get_theme_mod( 'custom_logo' );
        $brand = $logo ? wp_get_attachment_image( $logo, 'medium', false, array( 'alt' => get_bloginfo( 'name' ) ) ) : $name;
        $home  = esc_url( home_url( '/' ) );

        if ( 'h' === $id[0] ) {
            $cta = 'h3' === $id ? '<a class="smh-cta" href="#contact">Get in touch</a>' : '';
            return '<div class="smh smh-' . $id . '" data-smh="' . $id . '" role="banner"><div class="smh-in">'
                . '<a class="smh-brand" href="' . $home . '">' . $brand . '</a>'
                . '<button type="button" class="smh-toggle" aria-label="Menu" aria-expanded="false">&#9776;</button>'
                . '<nav class="smh-nav" aria-label="Main">' . self::page_links() . $cta . '</nav></div></div>';
        }

        $year = esc_html( wp_date( 'Y' ) );
        $copy = '<p class="smh-copy">&copy; ' . $year . ' ' . $name . '</p>';
        if ( 'f2' === $id ) {
            return '<div class="smh smh-f2" data-smh="f2" role="contentinfo"><div class="smh-in"><a class="smh-brand" href="' . $home . '">' . $brand . '</a>'
                . '<nav class="smh-nav" aria-label="Footer">' . self::page_links() . '</nav>' . $copy . '</div></div>';
        }
        return '<div class="smh smh-f1" data-smh="f1" role="contentinfo"><div class="smh-in">'
            . '<div><a class="smh-brand" href="' . $home . '">' . $brand . '</a><p>' . ( $about ? $about : 'A short line about your business.' ) . '</p></div>'
            . '<div><h4>Pages</h4><nav class="smh-nav" aria-label="Footer">' . self::page_links() . '</nav></div>'
            . '<div id="contact"><h4>Contact</h4><p>Your phone number</p><p>Your email address</p><p>Your city</p></div>'
            . $copy . '</div></div>';
    }

    private static function uses_presets() {
        if ( empty( $GLOBALS['ai_site_importer_rendering_page_id'] ) ) {
            return false;
        }
        $session = AI_Site_Importer_Parts::effective_session( $GLOBALS['ai_site_importer_rendering_page_id'] );
        foreach ( AI_Site_Importer_Parts::names() as $which ) {
            $part = AI_Site_Importer_Parts::get( $which, $session );
            if ( $part['enabled'] && false !== strpos( $part['html'], 'data-smh=' ) ) {
                return true;
            }
        }
        return false;
    }

    public static function preset_css() {
        if ( ! self::uses_presets() ) {
            return;
        }
        // Doubled class: an imported page's own element rules must not restyle these.
        echo '<style id="smwp-chrome">'
            . '.smh.smh{--smh-accent:#1763eb;box-sizing:border-box;width:100%;margin:0;background:#fff;color:#14233b;font:400 16px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;text-align:left}'
            . '.smh.smh *{box-sizing:border-box}.smh.smh .smh-in{max-width:1180px;margin:0 auto;padding:14px 20px;display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap}'
            . '.smh.smh a{color:inherit;text-decoration:none;margin:0}.smh.smh .smh-brand{font-size:1.3em;font-weight:700}.smh.smh .smh-brand img{display:block;max-height:48px;width:auto;max-width:200px}'
            . '.smh.smh .smh-nav{display:flex;flex-wrap:wrap;align-items:center;gap:22px;margin:0;padding:0;background:none;position:static}.smh.smh .smh-nav a:hover{color:var(--smh-accent)}'
            . '.smh.smh .smh-toggle{display:none;border:1px solid currentColor;background:none;color:inherit;border-radius:8px;width:44px;height:40px;padding:0;font-size:20px;cursor:pointer}'
            . '.smh-h1,.smh-h2{border-bottom:1px solid #e3e8f0}.smh.smh-h2 .smh-in{flex-direction:column}.smh.smh-h3{background:#101a2d;color:#fff}'
            . '.smh.smh .smh-cta{background:var(--smh-accent);color:#fff;border-radius:999px;padding:9px 20px}.smh.smh .smh-cta:hover{color:#fff;opacity:.9}'
            . '.smh.smh-f1,.smh.smh-f2{background:#101a2d;color:#d9e1ef}.smh.smh-f1 .smh-in{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(230px,100%),1fr));align-items:start;gap:32px;padding-top:48px}'
            . '.smh.smh-f1 .smh-nav{flex-direction:column;align-items:flex-start;gap:8px}.smh.smh h4{margin:0 0 12px;color:#fff;font-size:1.05em}.smh.smh p{margin:0 0 8px;color:inherit}'
            . '.smh.smh-f1 .smh-copy{grid-column:1/-1;border-top:1px solid #ffffff26;padding-top:18px;margin:0;font-size:.9em}'
            . '.smh.smh-f2 .smh-in{flex-direction:column;text-align:center;padding-top:36px;padding-bottom:28px}.smh.smh-f2 .smh-nav{justify-content:center}'
            . '@media(max-width:760px){.smh.smh .smh-toggle{display:block}.smh.smh-h2 .smh-in{flex-direction:row}'
            . '.smh.smh .smh-in>.smh-toggle~.smh-nav{width:100%;flex-direction:column;align-items:stretch;gap:12px}'
            . '.smh.smh.smh-js .smh-in>.smh-toggle~.smh-nav{display:none}.smh.smh.smh-js.smh-open .smh-in>.smh-toggle~.smh-nav{display:flex}}'
            . "</style>\n";
    }

    public static function preset_js() {
        if ( ! self::uses_presets() || isset( $_GET['ai_site_edit_mode'] ) ) {
            return;
        }
        // The menu is only collapsed once this runs, so it stays usable without scripts.
        echo "<script id=\"smwp-chrome-js\">document.querySelectorAll('.smh-toggle').forEach(function(b){var h=b.closest('.smh');h.classList.add('smh-js');b.addEventListener('click',function(){b.setAttribute('aria-expanded',h.classList.toggle('smh-open'))})})</script>\n";
    }

    /* ---------------------------------------------------------------------
     * Admin screen
     * ------------------------------------------------------------------- */

    public static function menu() {
        add_submenu_page( 'ai-site-importer', 'Header & Footer', 'Header & Footer', 'manage_options', 'ai-site-chrome', array( __CLASS__, 'screen' ) );
    }

    /** Switch to one header and footer, starting from whatever is shown now. */
    private static function turn_on() {
        if ( 'on' === self::mode() ) {
            return;
        }
        $from = AI_Site_Importer_Parts::primary_session();
        foreach ( AI_Site_Importer_Parts::names() as $which ) {
            $part = AI_Site_Importer_Parts::get( $which, $from );
            if ( $part['enabled'] && ! AI_Site_Importer_Parts::is_active( $which, self::SESSION ) ) {
                AI_Site_Importer_Parts::save( $which, $part['html'], true, self::SESSION, $part );
            }
        }
        update_option( self::MODE, 'on' );
    }

    public static function handle() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Not allowed.', 'ai-site-importer' ), '', array( 'response' => 403 ) );
        }
        check_admin_referer( 'smwp_chrome' );
        $do    = sanitize_key( $_POST['do'] ?? '' );
        $which = sanitize_key( $_POST['which'] ?? '' );
        $note  = 'saved';

        if ( 'preset' === $do ) {
            $id = sanitize_key( $_POST['preset'] ?? '' );
            if ( isset( self::presets()[ $which ][ $id ] ) ) {
                self::turn_on();
                AI_Site_Importer_Parts::save( $which, self::preset_markup( $id ), true, self::SESSION, array() );
            }
        } elseif ( 'from_page' === $do ) {
            $page = (int) ( $_POST['page_id'] ?? 0 );
            $got  = 0;
            $html = $page ? AI_Site_Importer_Parts::source_markup( $page ) : '';
            if ( '' === $html && $page ) {
                $html = (string) get_post_field( 'post_content', $page );
            }
            foreach ( AI_Site_Importer_Parts::names() as $name ) {
                // Same strict test as at print time, so a hero is never taken.
                $own = self::own_region( $html, $name );
                if ( $own ) {
                    $markup = substr( $html, $own[0], $own[1] );
                    AI_Site_Importer_Parts::save( $name, $markup, true, self::SESSION, AI_Site_Importer_Parts::styles_from_page( $page, $markup ) );
                    $got++;
                }
            }
            if ( $got ) {
                update_option( self::MODE, 'on' );
            } else {
                $note = 'nothing';
            }
        } elseif ( 'on' === $do ) {
            self::turn_on();
        } elseif ( 'off' === $do ) {
            update_option( self::MODE, 'off' );
        } elseif ( 'remove' === $do && in_array( $which, AI_Site_Importer_Parts::names(), true ) ) {
            AI_Site_Importer_Parts::save( $which, '', false, self::SESSION );
        } elseif ( 'pages' === $do ) {
            $hide = array_map( 'intval', (array) ( $_POST['hide'] ?? array() ) );
            foreach ( AI_Site_Importer_Parts::imported_page_ids() as $id ) {
                if ( in_array( (int) $id, $hide, true ) ) {
                    update_post_meta( $id, self::HIDDEN, '1' );
                } else {
                    delete_post_meta( $id, self::HIDDEN );
                }
            }
        } elseif ( 'guard' === $do ) {
            update_option( 'smwp_layout_guard', empty( $_POST['guard'] ) ? '0' : '1' );
        } elseif ( 'export' === $do ) {
            self::export();
        } elseif ( 'import' === $do ) {
            $note = self::import() ? 'saved' : 'badfile';
        }

        wp_safe_redirect( add_query_arg( array( 'page' => 'ai-site-chrome', 'smwp' => $note ), admin_url( 'admin.php' ) ) );
        exit;
    }

    private static function export() {
        $session = 'on' === self::mode() ? self::SESSION : AI_Site_Importer_Parts::primary_session();
        $data    = array( 'smwp_chrome' => 1, 'home' => untrailingslashit( home_url() ), 'parts' => array() );
        foreach ( AI_Site_Importer_Parts::names() as $which ) {
            $part = AI_Site_Importer_Parts::get( $which, $session );
            if ( $part['enabled'] ) {
                $data['parts'][ $which ] = array_intersect_key( $part, array_flip( array( 'html', 'css', 'links', 'js' ) ) );
            }
        }
        nocache_headers();
        header( 'Content-Type: application/json; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="header-footer.json"' );
        echo wp_json_encode( $data );
        exit;
    }

    private static function import() {
        // The file holds markup and scripts, so it needs the same trust as typing them.
        if ( ! current_user_can( 'unfiltered_html' ) || empty( $_FILES['file']['tmp_name'] ) || $_FILES['file']['size'] > 2 * MB_IN_BYTES ) {
            return false;
        }
        $data = json_decode( (string) file_get_contents( $_FILES['file']['tmp_name'] ), true );
        if ( empty( $data['smwp_chrome'] ) || empty( $data['parts'] ) || ! is_array( $data['parts'] ) ) {
            return false;
        }
        $done = 0;
        foreach ( AI_Site_Importer_Parts::names() as $which ) {
            $part = $data['parts'][ $which ] ?? null;
            if ( ! is_array( $part ) || empty( $part['html'] ) || ! is_string( $part['html'] ) ) {
                continue;
            }
            // Page links to the old website point at this one. Images and
            // files are not copied, so their addresses are left as they were.
            $html = $part['html'];
            if ( ! empty( $data['home'] ) && is_string( $data['home'] ) ) {
                $links = preg_replace( '#(\bhref=["\'])' . preg_quote( $data['home'], '#' ) . '(?=["\'/?\#])(?!/wp-content/)#i', '${1}' . untrailingslashit( home_url() ), $html );
                $html  = null === $links ? $html : $links;
            }
            AI_Site_Importer_Parts::save( $which, $html, true, self::SESSION, $part );
            $done++;
        }
        if ( $done ) {
            update_option( self::MODE, 'on' );
        }
        return $done > 0;
    }

    private static function form( $do, $inner, $extra = '' ) {
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin:0 8px 8px 0" ' . $extra . '>';
        wp_nonce_field( 'smwp_chrome' );
        echo '<input type="hidden" name="action" value="smwp_chrome"><input type="hidden" name="do" value="' . esc_attr( $do ) . '">' . $inner . '</form>';
    }

    public static function screen() {
        $mode  = self::mode();
        $pages = AI_Site_Importer_Parts::imported_page_ids();
        $front = (int) get_option( 'page_on_front' );
        $edit  = 0;
        foreach ( array_merge( $front ? array( $front ) : array(), $pages ) as $id ) {
            if ( in_array( (int) $id, array_map( 'intval', $pages ), true ) && ! self::hidden( $id ) ) {
                $edit = (int) $id;
                break;
            }
        }
        $notes = array( 'saved' => 'Saved.', 'nothing' => 'No header or footer was found on that page.', 'badfile' => 'That file could not be read.' );
        $note  = sanitize_key( $_GET['smwp'] ?? '' );

        AI_Site_Importer_Desk::open( __( 'Header & Footer', 'ai-site-importer' ), __( 'The top and the bottom of your website, the same on every page.', 'ai-site-importer' ) );
        if ( isset( $notes[ $note ] ) ) {
            echo '<div class="smf-say' . ( 'saved' === $note ? '' : ' is-bad' ) . '" role="status"><span>' . esc_html( $notes[ $note ] ) . '</span></div>';
        }
        echo '<div class="importer-card smf-state"><p><strong>Now:</strong> ' . esc_html( 'on' === $mode ? 'One header and footer on every page of this website.' : ( 'off' === $mode ? 'Off. Each page shows its own.' : 'Automatic: taken from your imported pages.' ) ) . '</p>';
        if ( 'on' !== $mode ) {
            self::form( 'on', '<button class="button button-primary">Use one for the whole website</button>' );
        }
        if ( 'off' !== $mode ) {
            self::form( 'off', '<button class="button">Let each page keep its own</button>' );
        }
        echo '</div><div class="smf-pair">';

        foreach ( self::presets() as $which => $list ) {
            $active = 'on' === $mode && AI_Site_Importer_Parts::is_active( $which, self::SESSION );
            echo '<div class="importer-card"><h2>' . esc_html( ucfirst( $which ) ) . ( $active ? ' <span style="color:#008a20">&#10003; in use</span>' : '' ) . '</h2>';
            if ( $active && $edit ) {
                echo '<p><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=ai-site-editor&post_id=' . $edit ) ) . '">Edit in the visual editor</a> Click the ' . esc_html( $which ) . ' there; saving changes every page.</p>';
            }
            // Show the design that is in use, not just the first in the list.
            $current = $active && preg_match( '#data-smh="([a-z0-9]+)"#', AI_Site_Importer_Parts::get( $which, self::SESSION )['html'], $m ) ? $m[1] : '';
            $options = '';
            foreach ( $list as $id => $label ) {
                $options .= '<option value="' . esc_attr( $id ) . '"' . selected( $current, $id, false ) . '>' . esc_html( $label ) . '</option>';
            }
            self::form( 'preset', '<input type="hidden" name="which" value="' . esc_attr( $which ) . '"><select name="preset">' . $options . '</select> <button class="button">Use this design</button>' );
            if ( $active ) {
                self::form( 'remove', '<input type="hidden" name="which" value="' . esc_attr( $which ) . '"><button class="button button-link-delete">Remove</button>' );
            }
            echo '</div>';
        }
        echo '</div>';

        $options = '';
        foreach ( $pages as $id ) {
            $options .= '<option value="' . (int) $id . '">' . esc_html( get_the_title( $id ) ) . '</option>';
        }
        echo '<div class="importer-card"><h2>Take them from an existing page</h2>';
        self::form( 'from_page', '<select name="page_id">' . $options . '</select> <button class="button">Use its header and footer</button>' );
        echo '</div><div class="importer-card"><h2>Pages without them</h2><p>Tick landing pages that should not get the shared header and footer.</p>';
        $boxes = '';
        foreach ( $pages as $id ) {
            $boxes .= '<label style="display:block"><input type="checkbox" name="hide[]" value="' . (int) $id . '"' . checked( self::hidden( $id ), true, false ) . '> ' . esc_html( get_the_title( $id ) ) . '</label>';
        }
        self::form( 'pages', '<div style="max-height:220px;overflow:auto;margin-bottom:10px">' . $boxes . '</div><button class="button">Save pages</button>' );
        echo '</div><div class="importer-card"><h2>Use them on another website</h2><p>Download from this site, then upload the file on the other one.</p>';
        self::form( 'export', '<button class="button">Download header and footer</button>' );
        self::form( 'import', '<input type="file" name="file" accept=".json" required> <button class="button">Upload</button>', 'enctype="multipart/form-data"' );
        echo '</div><div class="importer-card"><h2>Layout guard</h2><p>Pulls sections that stick out past the screen edge back inside, on phones and in the editor.</p>';
        self::form( 'guard', '<label><input type="checkbox" name="guard" value="1"' . checked( '0' !== get_option( 'smwp_layout_guard', '1' ), true, false ) . '> On</label> <button class="button">Save</button>' );
        echo '</div></div>';
    }
}
