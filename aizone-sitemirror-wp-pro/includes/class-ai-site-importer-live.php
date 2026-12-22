<?php
/**
 * v15.9.0: what the server decides for each visit.
 *
 * Dynamic content: data-sm-field (text), data-sm-pic (picture), data-sm-link
 * (address). The value comes from the page being shown; data-sm-else is the
 * text for an empty value, and a picture or address keeps the one chosen by hand.
 *
 * Conditions: data-sm-if="login:in;role:editor;page:12,15;lang:ur". All parts
 * must be true. What a visitor may not see is cut out of the HTML here, it is
 * never sent and hidden with CSS.
 */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Live {

    const KEY  = '[a-z]+(?::[A-Za-z0-9_-]{1,64})?';
    const TEXT = 'h[1-6]|p|span|strong|em|a|small|button|label|li|div';

    public static function register() {
        // After shared parts (9) and shared sections (12), so theirs count too.
        add_filter( 'the_content', array( __CLASS__, 'filter_content' ), 13 );
    }

    /** Feeds, the REST API and excerpts take the same content; they get the same answer. */
    public static function filter_content( $html ) {
        return self::editing() ? $html : self::conditions( $html );
    }

    private static function editing() {
        return AI_Site_Importer_Access::canvas();
    }

    /** The post the page is about: the product or article on a template, otherwise the page itself. */
    public static function context( $page_id ) {
        return is_singular() && get_queried_object_id() ? (int) get_queried_object_id() : (int) $page_id;
    }

    /* ---- Dynamic content ---------------------------------------------- */

    /**
     * What can be chosen in the editor.
     *
     * @return array { text|pic|link: array of array( key, label, group, value ) }
     */
    public static function choices( $post_id ) {
        $page = __( 'This page', 'ai-site-importer' );
        $site = __( 'Website', 'ai-site-importer' );
        $own  = __( 'Custom fields', 'ai-site-importer' );
        $list = array(
            'text' => array(
                array( 'title', __( 'Page title', 'ai-site-importer' ), $page ),
                array( 'excerpt', __( 'Short description', 'ai-site-importer' ), $page ),
                array( 'author', __( 'Author name', 'ai-site-importer' ), $page ),
                array( 'category', __( 'Category', 'ai-site-importer' ), $page ),
                array( 'date', __( 'Publish date', 'ai-site-importer' ), $page ),
                array( 'modified', __( 'Last updated', 'ai-site-importer' ), $page ),
                array( 'site', __( 'Site name', 'ai-site-importer' ), $site ),
                array( 'tagline', __( 'Tagline', 'ai-site-importer' ), $site ),
                array( 'year', __( 'Current year', 'ai-site-importer' ), $site ),
            ),
            'pic'  => array(
                array( 'featured', __( 'Featured picture', 'ai-site-importer' ), $page ),
                array( 'author', __( 'Author picture', 'ai-site-importer' ), $page ),
                array( 'logo', __( 'Site logo', 'ai-site-importer' ), $site ),
            ),
            'link' => array(
                array( 'post', __( 'This page', 'ai-site-importer' ), $page ),
                array( 'author', __( 'All articles by the author', 'ai-site-importer' ), $page ),
                array( 'category', __( 'Its category', 'ai-site-importer' ), $page ),
                array( 'home', __( 'Home page', 'ai-site-importer' ), $site ),
                array( 'blog', __( 'Blog page', 'ai-site-importer' ), $site ),
            ),
        );
        foreach ( self::own_fields( $post_id ) as $f ) {
            foreach ( $f['use'] as $use ) {
                $list[ $use ][] = array( $f['key'], $f['label'], $f['acf'] ? 'ACF' : $own );
            }
        }
        /**
         * Add your own dynamic fields. Each entry: array( key, label, group ).
         * Keys look like "myplugin:name". Give the value with smwp_dynamic_value.
         */
        $list = (array) apply_filters( 'smwp_dynamic_fields', $list, $post_id );
        $out  = array();
        foreach ( array( 'text', 'pic', 'link' ) as $use ) {
            $out[ $use ] = array();
            foreach ( isset( $list[ $use ] ) && is_array( $list[ $use ] ) ? $list[ $use ] : array() as $f ) {
                if ( is_array( $f ) && isset( $f[0], $f[1] ) && preg_match( '~^' . self::KEY . '$~', $f[0] ) ) {
                    $value         = 'pic' === $use ? self::picture( $f[0], $post_id ) : ( 'link' === $use ? self::link( $f[0], $post_id ) : self::text( $f[0], $post_id ) );
                    $out[ $use ][] = array( $f[0], (string) $f[1], (string) ( $f[2] ?? '' ), 'pic' === $use ? ( $value['src'] ?? '' ) : $value );
                }
            }
        }
        return $out;
    }

    /** Custom fields that hold something on this page, and ACF fields meant for it. */
    private static function own_fields( $post_id ) {
        $out = array();
        if ( function_exists( 'acf_get_field_groups' ) && function_exists( 'acf_get_fields' ) ) {
            foreach ( (array) acf_get_field_groups( array( 'post_id' => $post_id ) ) as $group ) {
                foreach ( (array) acf_get_fields( $group ) as $f ) {
                    if ( empty( $f['name'] ) || ! preg_match( '/^[A-Za-z0-9_-]{1,64}$/', $f['name'] ) ) {
                        continue;
                    }
                    $type = $f['type'] ?? 'text';
                    if ( in_array( $type, array( 'repeater', 'group', 'flexible_content', 'gallery', 'relationship', 'tab', 'message', 'accordion', 'password', 'clone' ), true ) ) {
                        continue;
                    }
                    $use = 'image' === $type ? array( 'pic' ) : ( in_array( $type, array( 'link', 'file', 'page_link' ), true ) ? array( 'link' ) : ( in_array( $type, array( 'url', 'email', 'text' ), true ) ? array( 'text', 'link' ) : array( 'text' ) ) );
                    $out[ $f['name'] ] = array( 'key' => 'acf:' . $f['name'], 'label' => $f['label'] ?: $f['name'], 'use' => $use, 'acf' => true );
                }
            }
        }
        foreach ( (array) get_post_custom_keys( $post_id ) as $key ) {
            if ( isset( $out[ $key ] ) || ! self::open_key( $key ) ) {
                continue;
            }
            $v = get_post_meta( $post_id, $key, true );
            if ( ! is_scalar( $v ) || '' === (string) $v ) {
                continue;
            }
            $use = array( 'text' );
            if ( preg_match( '~^(https?://|/|mailto:|tel:)~i', $v ) || is_email( $v ) || preg_match( '~^\+?[\d ()-]{7,20}$~', $v ) ) {
                $use[] = 'link';
            }
            if ( preg_match( '~\.(jpe?g|png|webp|gif|avif|svg)($|\?)~i', $v ) || ( ctype_digit( (string) $v ) && wp_attachment_is_image( (int) $v ) ) ) {
                $use[] = 'pic';
            }
            $out[ $key ] = array( 'key' => 'meta:' . $key, 'label' => ucfirst( str_replace( array( '_', '-' ), ' ', $key ) ), 'use' => $use, 'acf' => false );
        }
        return $out;
    }

    /** Fields starting with an underscore belong to WordPress and plugins; they are never shown. */
    private static function open_key( $key ) {
        return is_string( $key ) && preg_match( '/^[A-Za-z0-9-][A-Za-z0-9_-]{0,63}$/', $key ) && ! is_protected_meta( $key, 'post' );
    }

    /** The stored value behind "meta:x", "acf:x" or a key of another plugin. */
    private static function own_value( $key, $post_id, $use ) {
        list( $from, $name ) = array_pad( explode( ':', $key, 2 ), 2, '' );
        $value = null;
        if ( in_array( $from, array( 'meta', 'acf' ), true ) && self::open_key( $name ) ) {
            $value = 'acf' === $from && function_exists( 'get_field' ) ? get_field( $name, $post_id ) : get_post_meta( $post_id, $name, true );
        }
        /** Give the value of your own field. Text, a picture address or attachment id, or a link address. */
        return apply_filters( 'smwp_dynamic_value', $value, $key, $post_id, $use );
    }

    public static function text( $key, $post_id ) {
        switch ( $key ) {
            case 'title':
                $v = is_archive() ? self::archive_title() : get_the_title( $post_id );
                break;
            case 'site':
                $v = get_bloginfo( 'name' );
                break;
            case 'tagline':
                $v = get_bloginfo( 'description' );
                break;
            case 'date':
                $v = get_the_date( '', $post_id );
                break;
            case 'modified':
                $v = get_the_modified_date( '', $post_id );
                break;
            case 'year':
                $v = wp_date( 'Y' );
                break;
            case 'excerpt':
                // Only one written by hand: an automatic one would repeat the page.
                $v = get_post_field( 'post_excerpt', $post_id );
                break;
            case 'author':
                $v = get_the_author_meta( 'display_name', (int) get_post_field( 'post_author', $post_id ) );
                break;
            case 'category':
                $term = self::term( $post_id );
                $v    = $term ? $term->name : '';
                break;
            default:
                $v = self::own_value( $key, $post_id, 'text' );
        }
        if ( is_array( $v ) ) {
            $v = isset( $v['title'] ) ? $v['title'] : ( isset( $v['label'] ) ? $v['label'] : implode( ', ', array_filter( $v, 'is_scalar' ) ) );
        }
        return is_scalar( $v ) ? trim( html_entity_decode( wp_strip_all_tags( (string) $v ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) : '';
    }

    /** "Mugs", not "Category: Mugs". */
    public static function archive_title() {
        if ( function_exists( 'is_shop' ) && is_shop() ) {
            return get_the_title( wc_get_page_id( 'shop' ) );
        }
        add_filter( 'get_the_archive_title_prefix', '__return_empty_string' );
        $title = wp_strip_all_tags( get_the_archive_title() );
        remove_filter( 'get_the_archive_title_prefix', '__return_empty_string' );
        return $title;
    }

    private static function term( $post_id ) {
        $tax   = 'product' === get_post_type( $post_id ) ? 'product_cat' : 'category';
        $terms = taxonomy_exists( $tax ) ? get_the_terms( $post_id, $tax ) : false;
        return is_array( $terms ) && $terms ? reset( $terms ) : null;
    }

    /** @return array src, srcset, w, h, alt; empty when there is none */
    public static function picture( $key, $post_id ) {
        $alt = '';
        if ( 'featured' === $key ) {
            $v = get_post_thumbnail_id( $post_id );
        } elseif ( 'logo' === $key ) {
            $v   = (int) get_theme_mod( 'custom_logo' ) ?: (int) get_option( 'site_logo' );
            $alt = get_bloginfo( 'name' );
        } elseif ( 'author' === $key ) {
            $id = (int) get_post_field( 'post_author', $post_id );
            // A small round picture from the profile. Off in WordPress settings means off here.
            $v   = get_option( 'show_avatars' ) ? get_avatar_url( $id, array( 'size' => 192 ) ) : '';
            $alt = get_the_author_meta( 'display_name', $id );
        } else {
            $v = self::own_value( $key, $post_id, 'pic' );
            $v = is_array( $v ) ? ( $v['ID'] ?? $v['id'] ?? $v['url'] ?? '' ) : $v;
        }
        if ( is_numeric( $v ) && (int) $v > 0 ) {
            $src = wp_get_attachment_image_src( (int) $v, 'large' );
            if ( ! $src ) {
                return array();
            }
            return array( 'src' => $src[0], 'w' => $src[1], 'h' => $src[2], 'srcset' => (string) wp_get_attachment_image_srcset( (int) $v, 'large' ), 'alt' => (string) get_post_meta( (int) $v, '_wp_attachment_image_alt', true ) ?: $alt );
        }
        $v = is_string( $v ) ? esc_url_raw( $v, array( 'http', 'https' ) ) : '';
        return '' === $v ? array() : array( 'src' => $v, 'w' => 0, 'h' => 0, 'srcset' => '', 'alt' => $alt );
    }

    public static function link( $key, $post_id ) {
        switch ( $key ) {
            case 'post':
                return (string) get_permalink( $post_id );
            case 'home':
                return home_url( '/' );
            case 'blog':
                return get_option( 'page_for_posts' ) ? (string) get_permalink( get_option( 'page_for_posts' ) ) : '';
            case 'author':
                return get_author_posts_url( (int) get_post_field( 'post_author', $post_id ) );
            case 'category':
                $term = self::term( $post_id );
                $url  = $term ? get_term_link( $term ) : '';
                return is_string( $url ) ? $url : '';
        }
        $v = self::own_value( $key, $post_id, 'link' );
        $v = is_array( $v ) ? ( $v['url'] ?? '' ) : $v;
        $v = is_scalar( $v ) ? trim( (string) $v ) : '';
        if ( is_email( $v ) ) {
            return 'mailto:' . $v;
        }
        if ( preg_match( '~^\+?[\d ()-]{7,20}$~', $v ) ) {
            return 'tel:' . preg_replace( '~[^\d+]~', '', $v );
        }
        return esc_url_raw( $v );
    }

    /** Put the values into a finished page body. */
    public static function fill( $html, $post_id ) {
        if ( false !== strpos( $html, 'data-sm-field=' ) ) {
            $html = preg_replace_callback(
                '~(<(' . self::TEXT . ')\b[^<>]*?\sdata-sm-field="(' . self::KEY . ')"[^<>]*>)([^<]*)(</\2\s*>)~i',
                static function ( $m ) use ( $post_id ) {
                    $v = self::text( $m[3], $post_id );
                    if ( '' === $v ) {
                        $else = AI_Site_Importer_Html::attr( rtrim( $m[1], '>' ), 'data-sm-else' );
                        if ( null === $else ) {
                            // Set before 15.9.0: the element stays, as it always did.
                            return $m[1] . $m[5];
                        }
                        if ( '' === $else ) {
                            return '';
                        }
                        $v = $else;
                    }
                    return $m[1] . esc_html( $v ) . $m[5];
                },
                $html
            ) ?? $html;
        }
        if ( false !== strpos( $html, 'data-sm-pic=' ) ) {
            $html = preg_replace_callback(
                '~<img\b((?:[^"\'>]++|"[^"]*+"|\'[^\']*+\')*?\sdata-sm-pic="(' . self::KEY . ')"(?:[^"\'>]++|"[^"]*+"|\'[^\']*+\')*+)>~i',
                static function ( $m ) use ( $post_id ) {
                    $p = self::picture( $m[2], $post_id );
                    if ( ! $p ) {
                        return $m[0];
                    }
                    $set = array( 'src' => $p['src'], 'srcset' => $p['srcset'] ?: null, 'width' => $p['w'] ?: null, 'height' => $p['h'] ?: null, 'alt' => $p['alt'], 'data-ais-phone' => null, 'data-ais-phone-set' => null );
                    if ( ! $p['srcset'] ) {
                        $set['sizes'] = null;
                    } elseif ( null === AI_Site_Importer_Html::attr( $m[1], 'sizes' ) ) {
                        $set['sizes'] = '(max-width: 767px) 100vw, 1024px';
                    }
                    return '<img' . AI_Site_Importer_Html::with( $m[1], $set ) . '>';
                },
                $html
            ) ?? $html;
        }
        if ( false !== strpos( $html, 'data-sm-link=' ) ) {
            $html = preg_replace_callback(
                '~<a\b((?:[^"\'>]++|"[^"]*+"|\'[^\']*+\')*?\sdata-sm-link="(' . self::KEY . ')"(?:[^"\'>]++|"[^"]*+"|\'[^\']*+\')*+)>~i',
                static function ( $m ) use ( $post_id ) {
                    $v = self::link( $m[2], $post_id );
                    return '' === $v ? $m[0] : '<a' . AI_Site_Importer_Html::with( $m[1], array( 'href' => esc_url( $v, array( 'http', 'https', 'mailto', 'tel' ) ) ) ) . '>';
                },
                $html
            ) ?? $html;
        }
        return $html;
    }

    /* ---- Conditions ---------------------------------------------------- */

    /** Whether one data-sm-if value is true for this visit. Something unknown is never shown. */
    public static function allowed( $rule, $guest = false ) {
        foreach ( array_filter( array_map( 'trim', explode( ';', $rule ) ) ) as $part ) {
            list( $what, $value ) = array_pad( explode( ':', $part, 2 ), 2, '' );
            $list = array_filter( array_map( 'trim', explode( ',', $value ) ), 'strlen' );
            switch ( $what ) {
                case 'login':
                    $ok = ( 'in' === $value ) === ( ! $guest && is_user_logged_in() ) && in_array( $value, array( 'in', 'out' ), true );
                    break;
                case 'role':
                    $ok = ! $guest && is_user_logged_in() && array_intersect( $list, (array) wp_get_current_user()->roles );
                    break;
                case 'page':
                    $ok = in_array( (string) self::shown_id(), $list, true );
                    break;
                case 'notpage':
                    $ok = ! in_array( (string) self::shown_id(), $list, true );
                    break;
                case 'lang':
                    $ok = in_array( self::language(), $list, true );
                    break;
                default:
                    /** Answer your own condition: return true to show. Written in the page as "name:value". */
                    $ok = true === apply_filters( 'smwp_condition', false, $what, $value );
            }
            if ( ! $ok ) {
                return false;
            }
        }
        return true;
    }

    private static function shown_id() {
        return (int) ( is_singular() ? get_queried_object_id() : ( $GLOBALS['ai_site_importer_rendering_page_id'] ?? 0 ) );
    }

    public static function language() {
        $code = function_exists( 'pll_current_language' ) ? pll_current_language( 'slug' ) : apply_filters( 'wpml_current_language', null );
        return is_string( $code ) && '' !== $code ? $code : strtolower( strtok( determine_locale(), '_-' ) );
    }

    /** code => name, from Polylang, WPML or the languages installed in WordPress. */
    public static function languages() {
        $out = array();
        if ( function_exists( 'pll_languages_list' ) ) {
            $out = array_combine( pll_languages_list( array( 'fields' => 'slug' ) ), pll_languages_list( array( 'fields' => 'name' ) ) );
        } else {
            $wpml = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) );
            foreach ( is_array( $wpml ) ? $wpml : array() as $code => $l ) {
                $out[ $code ] = $l['native_name'] ?? $code;
            }
        }
        if ( ! $out ) {
            foreach ( array_merge( array( get_locale(), 'en_US' ), get_available_languages() ) as $locale ) {
                $code         = strtolower( strtok( $locale, '_-' ) );
                $out[ $code ] = class_exists( 'Locale' ) ? ucfirst( (string) Locale::getDisplayLanguage( $code, $code ) ) : strtoupper( $code );
            }
        }
        return $out;
    }

    public static function editor_conditions() {
        $roles = array();
        foreach ( wp_roles()->get_names() as $key => $name ) {
            $roles[] = array( $key, translate_user_role( $name ) );
        }
        $langs = array();
        foreach ( self::languages() as $code => $name ) {
            $langs[] = array( (string) $code, (string) $name );
        }
        $pages = array();
        foreach ( get_posts( array( 'post_type' => array( 'page', 'post' ), 'posts_per_page' => 300, 'post_status' => array( 'publish', 'draft', 'private' ), 'orderby' => 'title', 'order' => 'ASC', 'update_post_meta_cache' => false, 'update_post_term_cache' => false ) ) as $p ) {
            $pages[] = array( (string) $p->ID, $p->post_title ?: '#' . $p->ID );
        }
        /** Add your own conditions: array( name, label, array( array( value, label ), ... ) ). */
        $extra = array_values( array_filter( (array) apply_filters( 'smwp_conditions', array() ), static fn( $c ) => is_array( $c ) && isset( $c[0], $c[1], $c[2] ) && preg_match( '/^[a-z_]{2,30}$/', $c[0] ) && is_array( $c[2] ) ) );
        return array( 'roles' => $roles, 'langs' => $langs, 'pages' => $pages, 'extra' => $extra );
    }

    /** Cut out everything this visitor may not see. */
    public static function conditions( $html, $guest = false ) {
        if ( false === strpos( (string) $html, 'data-sm-if=' ) ) {
            return $html;
        }
        $cuts = array();
        foreach ( AI_Site_Importer_Html::elements( $html ) as $el ) {
            if ( false === strpos( $el['attrs'], 'data-sm-if' ) ) {
                continue;
            }
            $rule = AI_Site_Importer_Html::attr( $el['attrs'], 'data-sm-if' );
            if ( null !== $rule && ! self::allowed( $rule, $guest ) ) {
                $cuts[] = array( $el['open'], $el['close'], '' );
            } else {
                // The rule itself is nobody's business either.
                $cuts[] = array( $el['open'], $el['start'], '<' . $el['name'] . AI_Site_Importer_Html::with( $el['attrs'], array( 'data-sm-if' => null ) ) . '>' );
            }
        }
        return AI_Site_Importer_Html::splice( $html, $cuts );
    }

    /** What a stranger sees, for descriptions and other places outside the page. */
    public static function for_guests( $html ) {
        return self::conditions( $html, true );
    }
}
