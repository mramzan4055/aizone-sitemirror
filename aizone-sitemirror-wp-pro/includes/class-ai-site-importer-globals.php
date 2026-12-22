<?php
/**
 * Global (reusable) Sections - v6.7.0.
 *
 * Any section on a page can be saved as a global section, inserted on other
 * pages, and updated everywhere from one place. Globals are stored as a
 * private custom post type; pages reference them with an empty placeholder
 * (<div data-ais-global="123"></div>) so the live HTML is always rendered
 * from the single stored copy.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'AI_Site_Importer_Globals' ) ) :

class AI_Site_Importer_Globals {

    const CPT = 'ais_global';

    /**
     * Register hooks. Called from the plugin bootstrap.
     */
    public static function register() {
        add_action( 'init', array( __CLASS__, 'register_post_type' ) );
        // Runs after the shared header/footer parts (priority 9) so a
        // global section can also live inside imported chrome.
        add_filter( 'the_content', array( __CLASS__, 'render_globals' ), 12 );
    }

    public static function register_post_type() {
        register_post_type(
            self::CPT,
            array(
                'labels'              => array(
                    'name'          => __( 'Global Sections', 'ai-site-importer' ),
                    'singular_name' => __( 'Global Section', 'ai-site-importer' ),
                ),
                'public'              => false,
                'show_ui'             => false,
                'show_in_rest'        => false,
                'exclude_from_search' => true,
                'supports'            => array( 'title' ),
                'capability_type'     => 'page',
                'map_meta_cap'        => true,
            )
        );
    }

    /* ======================================================================
       CRUD
       ====================================================================== */

    /**
     * @return array id => title, newest first.
     */
    public static function list_all() {
        $posts = get_posts(
            array(
                'post_type'      => self::CPT,
                'post_status'    => 'publish',
                'posts_per_page' => 100,
                'orderby'        => 'modified',
                'order'          => 'DESC',
                'fields'         => 'ids',
            )
        );
        $out = array();
        foreach ( $posts as $id ) {
            $out[ $id ] = get_the_title( $id );
        }
        return $out;
    }

    const VARIANTS = '_ais_global_variants';

    /** Other versions of a shared section: id => array( name, html, css ). The main one is not in here. */
    public static function variants( $id ) {
        $all = get_post_meta( absint( $id ), self::VARIANTS, true );
        return is_array( $all ) ? $all : array();
    }

    public static function save_variant( $id, $name, $html, $css, $variant = '' ) {
        $all  = self::variants( $id );
        $html = self::clean_html( $html );
        if ( ! self::get( $id ) || '' === $html || ( '' === $variant && count( $all ) >= 20 ) ) {
            return '';
        }
        if ( '' === $variant || ! isset( $all[ $variant ] ) ) {
            $variant = 'v' . strtolower( wp_generate_password( 7, false ) );
        }
        $all[ $variant ] = array( 'name' => sanitize_text_field( $name ) ?: ( $all[ $variant ]['name'] ?? __( 'Version', 'ai-site-importer' ) ), 'html' => $html, 'css' => self::clean_css( $css ) );
        update_post_meta( $id, self::VARIANTS, wp_slash( $all ) );
        return $variant;
    }

    /** Pages, posts, popups and shared parts that show a section. */
    public static function used_on( $id ) {
        global $wpdb;
        $id   = absint( $id );
        $out  = array();
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT ID, post_title, post_status, post_content FROM {$wpdb->posts} WHERE post_type IN ('page','post') AND post_status IN ('publish','draft','private','pending','future') AND post_content LIKE %s ORDER BY post_title LIMIT 300",
            '%' . $wpdb->esc_like( 'data-ais-global="' . $id . '"' ) . '%'
        ) );
        $all = self::variants( $id );
        foreach ( $rows as $r ) {
            preg_match_all( '#<div\b[^>]*\bdata-ais-global="' . $id . '"[^>]*>#i', $r->post_content, $m );
            $names = array();
            foreach ( $m[0] as $tag ) {
                $v = (string) AI_Site_Importer_Html::attr( substr( $tag, 4, -1 ), 'data-ais-variant' );
                if ( isset( $all[ $v ] ) ) {
                    $names[ $v ] = $all[ $v ]['name'];
                }
            }
            $out[] = array( 'title' => $r->post_title ?: '#' . $r->ID, 'edit' => admin_url( 'admin.php?page=ai-site-editor&post_id=' . $r->ID ), 'draft' => 'publish' !== $r->post_status, 'popup' => (bool) get_post_meta( $r->ID, '_ais_popup', true ), 'version' => implode( ', ', $names ) );
        }
        if ( class_exists( 'AI_Site_Importer_Parts' ) ) {
            foreach ( AI_Site_Importer_Parts::names() as $which ) {
                $part = AI_Site_Importer_Parts::get( $which );
                if ( ! empty( $part['enabled'] ) && false !== strpos( (string) $part['html'], 'data-ais-global="' . $id . '"' ) ) {
                    $out[] = array( 'title' => 'header' === $which ? __( 'Shared header (every page)', 'ai-site-importer' ) : __( 'Shared footer (every page)', 'ai-site-importer' ), 'edit' => admin_url( 'admin.php?page=ai-site-chrome' ), 'draft' => false, 'popup' => false, 'version' => '' );
                }
            }
        }
        return $out;
    }

    /** @param string $variant Another version; an unknown one falls back to the main one. */
    public static function get( $id, $variant = '' ) {
        $id   = absint( $id );
        $post = get_post( $id );
        if ( ! $post || $post->post_type !== self::CPT || 'publish' !== $post->post_status ) {
            return null;
        }
        $out = array(
            'id'    => $id,
            'title' => get_the_title( $id ),
            'html'  => $post->post_content,
            'css'   => (string) get_post_meta( $id, '_ais_global_css', true ),
        );
        if ( '' !== $variant ) {
            $all = self::variants( $id );
            if ( isset( $all[ $variant ]['html'] ) ) {
                $out['html'] = $all[ $variant ]['html'];
                $out['css']  = $all[ $variant ]['css'];
            }
        }
        return $out;
    }

    /**
     * Create or update a global section.
     *
     * @param string $title
     * @param string $html  Clean section markup.
     * @param string $css   Scoped stylesheet for the section.
     * @param int    $id    0 to create.
     * @return int|WP_Error Post ID.
     */
    public static function save( $title, $html, $css, $id = 0 ) {
        $title = sanitize_text_field( $title );
        if ( '' === $title ) {
            $title = __( 'Untitled section', 'ai-site-importer' );
        }
        // The stored copy must be a plain section: strip any global
        // placeholder nesting and editor-only attributes.
        $html = self::clean_html( $html );
        $css  = self::clean_css( $css );

        $data = array(
            'post_type'    => self::CPT,
            'post_title'   => $title,
            'post_content' => $html,
            'post_status'  => 'publish',
        );
        if ( $id > 0 ) {
            $data['ID'] = absint( $id );
            $saved      = wp_update_post( $data, true );
        } else {
            $saved = wp_insert_post( $data, true );
        }
        if ( is_wp_error( $saved ) || ! $saved ) {
            return is_wp_error( $saved ) ? $saved : new WP_Error( 'ais_global_save_failed', __( 'Could not save the global section.', 'ai-site-importer' ) );
        }
        update_post_meta( $saved, '_ais_global_css', $css );
        return $saved;
    }

    public static function delete( $id ) {
        $id = absint( $id );
        $post = get_post( $id );
        if ( ! $post || $post->post_type !== self::CPT ) {
            return false;
        }
        return (bool) wp_delete_post( $id, true );
    }

    /**
     * Strip editor-only residue from extracted markup.
     *
     * @param string $html
     * @return string
     */
    public static function clean_html( $html ) {
        $html = (string) $html;
        // Never nest a global inside a global.
        $html = preg_replace( '#<div\b[^>]*\bdata-ais-global="[^"]*"[^>]*>#i', '<div>', $html );
        $html = str_replace( array( ' contenteditable="true"', " contenteditable='true'", ' contenteditable="false"', ' draggable="true"' ), '', $html );
        $html = preg_replace( '#\sdata-ai-editor-temp-id="[^"]*"#i', '', $html );
        $html = preg_replace( '#\sai-editor-[a-z-]*="[^"]*"#i', '', $html );
        return trim( $html );
    }

    /**
     * The CSS that ships with a global section. Markers and scripts are
     * stripped; only style rules survive.
     *
     * @param string $css
     * @return string
     */
    public static function clean_css( $css ) {
        $css = (string) $css;
        $css = preg_replace( '#/\*/?ais-s:[^*]*\*/#', '', $css );
        $css = preg_replace( '#<script\b.*?</script\s*>#is', '', $css );
        $css = preg_replace( '#</?(script|link|style)\b[^>]*>#i', '', $css );
        // A basic sanity cap: a section stylesheet should never be huge.
        if ( strlen( $css ) > 120000 ) {
            $css = substr( $css, 0, 120000 );
        }
        return trim( $css );
    }

    /* ======================================================================
       Rendering
       ====================================================================== */

    /**
     * Replace global placeholders with the live stored markup.
     *
     * The editor empties placeholder inners on save, so stored content is
     * <div data-ais-global="123"></div>. A deleted global renders nothing.
     *
     * @param string $content
     * @return string
     */
    public static function render_globals( $content ) {
        if ( false === strpos( $content, 'data-ais-global' ) ) {
            return $content;
        }
        $editing = AI_Site_Importer_Access::canvas();
        return preg_replace_callback(
            '#(<div\b[^>]*\bdata-ais-global="(\d+)"[^>]*)>\s*</div>#i',
            static function ( $m ) use ( $editing ) {
                $g = self::get( $m[2], preg_match( '#\sdata-ais-variant="([a-z0-9]{1,20})"#', $m[1], $v ) ? $v[1] : '' );
                if ( ! $g || '' === trim( $g['html'] ) ) {
                    return '<!-- ais-global ' . absint( $m[2] ) . ' missing -->';
                }
                $open = $m[1];
                $html = $g['html'];
                if ( $editing ) {
                    // The editor compares against these to work out which
                    // text, images and links are this page's own.
                    $open = preg_replace( '#\sdata-sm-defaults="[^"]*"#', '', $open );
                    $open .= ' data-sm-defaults="' . base64_encode( wp_json_encode( (object) self::read_props( $html ) ) ) . '"';
                    if ( false === strpos( $open, 'data-ais-global-title=' ) ) {
                        $open .= ' data-ais-global-title="' . esc_attr( $g['title'] ) . '"';
                    }
                }
                if ( preg_match( '#\sdata-sm-props="([A-Za-z0-9+/=]+)"#', $open, $p ) ) {
                    $values = json_decode( (string) base64_decode( $p[1] ), true );
                    if ( is_array( $values ) ) {
                        $html = self::apply_props( $html, $values );
                    }
                }
                return $open . '>' . $html . '</div>';
            },
            $content
        );
    }

    /* ======================================================================
       Per-page component content (v12.0.0)
       Elements marked data-sm-prop in a global may differ on each page: the
       placeholder keeps only the differences, the design stays shared.
       ====================================================================== */

    const TAG = '~<([a-zA-Z][a-zA-Z0-9-]*)((?:\s+[^\s"\'<>/=]+(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s"\'>]+))?)*)\s*/?>~';

    private static function parse_attrs( $source ) {
        $attrs = array();
        preg_match_all( '~([^\s"\'<>/=]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+)))?~', $source, $m, PREG_SET_ORDER );
        foreach ( $m as $a ) {
            $attrs[ strtolower( $a[1] ) ] = isset( $a[4] ) ? $a[4] : ( isset( $a[3] ) && '' !== $a[3] ? $a[3] : ( $a[2] ?? '' ) );
        }
        return $attrs;
    }

    /** @return array key => tag name, attributes, and the byte ranges of the element. */
    private static function find_props( $html ) {
        $found = array();
        if ( ! preg_match_all( self::TAG, $html, $tags, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
            return $found;
        }
        foreach ( $tags as $t ) {
            if ( false === strpos( $t[2][0], 'data-sm-prop' ) ) {
                continue;
            }
            $attrs = self::parse_attrs( $t[2][0] );
            $key   = $attrs['data-sm-prop'] ?? '';
            if ( ! preg_match( '/^[a-z0-9]{1,20}$/', $key ) || isset( $found[ $key ] ) ) {
                continue;
            }
            $name  = strtolower( $t[1][0] );
            $start = $t[0][1] + strlen( $t[0][0] );
            $end   = $start;
            if ( 'img' !== $name ) {
                // Walk to the matching close tag, counting same-name children.
                $depth = 1;
                preg_match_all( '~<(/?)' . $name . '(?![a-zA-Z0-9-])[^>]*>~i', $html, $same, PREG_SET_ORDER | PREG_OFFSET_CAPTURE, $start );
                foreach ( $same as $s ) {
                    $depth += '/' === $s[1][0] ? -1 : 1;
                    if ( 0 === $depth ) {
                        $end = $s[0][1];
                        break;
                    }
                }
                if ( $depth ) {
                    continue;
                }
            }
            $found[ $key ] = array( 'name' => $name, 'attrs' => $attrs, 'open' => $t[0][1], 'start' => $start, 'end' => $end );
        }
        return $found;
    }

    public static function read_props( $html ) {
        $out = array();
        foreach ( self::find_props( $html ) as $key => $el ) {
            $v = array();
            if ( 'img' === $el['name'] ) {
                $v['s'] = html_entity_decode( $el['attrs']['src'] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8' );
                $v['a'] = html_entity_decode( $el['attrs']['alt'] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8' );
            } else {
                $v['h'] = substr( $html, $el['start'], $el['end'] - $el['start'] );
                if ( 'a' === $el['name'] ) {
                    $v['u'] = html_entity_decode( $el['attrs']['href'] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8' );
                }
            }
            $out[ $key ] = $v;
        }
        return $out;
    }

    public static function apply_props( $html, array $values ) {
        foreach ( array_slice( $values, 0, 300, true ) as $key => $value ) {
            $found = self::find_props( $html );
            if ( ! is_array( $value ) || ! isset( $found[ $key ] ) ) {
                continue;
            }
            $el    = $found[ $key ];
            $attrs = $el['attrs'];
            if ( 'img' === $el['name'] ) {
                if ( isset( $value['s'] ) ) {
                    // The old responsive sources belong to the old picture.
                    unset( $attrs['srcset'], $attrs['sizes'], $attrs['width'], $attrs['height'] );
                    $attrs['src'] = esc_url( (string) $value['s'] );
                    if ( isset( $value['c'] ) && preg_match( '/^wp-image-\d+$/', (string) $value['c'] ) ) {
                        $attrs['class'] = trim( preg_replace( '/\bwp-image-\d+\b/', '', $attrs['class'] ?? '' ) . ' ' . $value['c'] );
                    }
                }
                if ( isset( $value['a'] ) ) {
                    $attrs['alt'] = esc_attr( (string) $value['a'] );
                }
            } elseif ( 'a' === $el['name'] && isset( $value['u'] ) ) {
                $attrs['href'] = esc_url( (string) $value['u'] );
            }
            $open = '<' . $el['name'];
            foreach ( $attrs as $name => $attr ) {
                $open .= ' ' . $name . '="' . str_replace( '"', '&quot;', $attr ) . '"';
            }
            $open .= '>';
            $inner = substr( $html, $el['start'], $el['end'] - $el['start'] );
            if ( 'img' !== $el['name'] && isset( $value['h'] ) ) {
                $inner = wp_kses_post( (string) $value['h'] );
            }
            $html = substr( $html, 0, $el['open'] ) . $open . $inner . substr( $html, $el['end'] );
        }
        return $html;
    }

    /**
     * Collect the stylesheets of every global used in a piece of content.
     * Printed in the document head by the renderer.
     *
     * @param string $content
     * @return string
     */
    public static function css_for_content( $content ) {
        if ( false === strpos( $content, 'data-ais-global' ) ) {
            return '';
        }
        preg_match_all( '#<div\b[^>]*\bdata-ais-global="(\d+)"[^>]*>#i', $content, $m, PREG_SET_ORDER );
        $done = array();
        $css  = '';
        foreach ( $m as $tag ) {
            $variant = preg_match( '#\sdata-ais-variant="([a-z0-9]{1,20})"#', $tag[0], $v ) ? $v[1] : '';
            $id      = absint( $tag[1] );
            if ( isset( $done[ $id . $variant ] ) ) {
                continue;
            }
            $done[ $id . $variant ] = 1;
            $g = self::get( $id, $variant );
            // Two versions often share one stylesheet.
            if ( $g && '' !== trim( $g['css'] ) && false === strpos( $css, trim( $g['css'] ) ) ) {
                $css .= "\n/* ais-global:" . $id . " */\n" . $g['css'] . "\n";
            }
        }
        return trim( $css );
    }

    /* ======================================================================
       AJAX
       ====================================================================== */

    public static function ajax_list() {
        check_ajax_referer( 'ai_site_importer_admin', 'nonce' );
        if ( ! AI_Site_Importer_Access::full() ) {
            wp_send_json_error( array( 'message' => __( 'Not allowed.', 'ai-site-importer' ) ), 403 );
        }
        $more = array();
        foreach ( array_keys( self::list_all() ) as $id ) {
            $more[ $id ] = array( 'used' => count( self::used_on( $id ) ), 'versions' => array_map( static fn( $v ) => $v['name'], self::variants( $id ) ) );
        }
        wp_send_json_success( array( 'globals' => self::list_all(), 'more' => $more ) );
    }

    public static function ajax_get() {
        check_ajax_referer( 'ai_site_importer_admin', 'nonce' );
        if ( ! AI_Site_Importer_Access::full() ) {
            wp_send_json_error( array( 'message' => __( 'Not allowed.', 'ai-site-importer' ) ), 403 );
        }
        if ( ! empty( $_POST['used'] ) ) {
            wp_send_json_success( array( 'used' => self::used_on( isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0 ) ) );
        }
        $g = self::get( isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0, isset( $_POST['variant'] ) ? sanitize_key( $_POST['variant'] ) : '' );
        if ( ! $g ) {
            wp_send_json_error( array( 'message' => __( 'Global section not found.', 'ai-site-importer' ) ), 404 );
        }
        wp_send_json_success( array( 'global' => $g ) );
    }

    public static function ajax_save() {
        check_ajax_referer( 'ai_site_importer_admin', 'nonce' );
        if ( ! AI_Site_Importer_Access::full() ) {
            wp_send_json_error( array( 'message' => __( 'Not allowed.', 'ai-site-importer' ) ), 403 );
        }
        $title = isset( $_POST['title'] ) ? wp_unslash( $_POST['title'] ) : '';
        $html  = isset( $_POST['html'] ) ? wp_unslash( $_POST['html'] ) : '';
        $css   = isset( $_POST['css'] ) ? wp_unslash( $_POST['css'] ) : '';
        $id    = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
        if ( '' === trim( $html ) ) {
            wp_send_json_error( array( 'message' => __( 'Nothing to save: the selected element is empty.', 'ai-site-importer' ) ) );
        }
        if ( $id && isset( $_POST['variant'] ) ) {
            // "new" makes another version, anything else replaces that one.
            $variant = sanitize_key( $_POST['variant'] );
            $made    = self::save_variant( $id, 'new' === $variant ? $title : '', $html, $css, 'new' === $variant ? '' : $variant );
            if ( '' === $made ) {
                wp_send_json_error( array( 'message' => __( 'Could not save this version.', 'ai-site-importer' ) ) );
            }
            wp_send_json_success( array( 'id' => $id, 'title' => get_the_title( $id ), 'variant' => $made ) );
        }
        $saved = self::save( $title, $html, $css, $id );
        if ( is_wp_error( $saved ) ) {
            wp_send_json_error( array( 'message' => $saved->get_error_message() ) );
        }
        wp_send_json_success(
            array(
                'id'    => $saved,
                'title' => get_the_title( $saved ),
            )
        );
    }

    public static function ajax_delete() {
        check_ajax_referer( 'ai_site_importer_admin', 'nonce' );
        if ( ! AI_Site_Importer_Access::full() ) {
            wp_send_json_error( array( 'message' => __( 'Not allowed.', 'ai-site-importer' ) ), 403 );
        }
        if ( ! empty( $_POST['variant'] ) ) {
            $id  = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
            $all = self::variants( $id );
            unset( $all[ sanitize_key( $_POST['variant'] ) ] );
            update_post_meta( $id, self::VARIANTS, wp_slash( $all ) );
            wp_send_json_success();
        }
        $ok = self::delete( isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0 );
        if ( ! $ok ) {
            wp_send_json_error( array( 'message' => __( 'Could not delete the global section.', 'ai-site-importer' ) ) );
        }
        wp_send_json_success();
    }
}

endif;
