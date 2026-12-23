<?php
/**
 * Global classes (v12.0.0).
 *
 * A class is a named set of styles that any number of elements on any page can
 * share. Editing the class restyles all of them. Stored once, in one option.
 */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Design {

    const OPTION = 'smwp_classes';
    const MAX    = 200;
    const MEDIA  = array( 'tablet' => 1024, 'mobile' => 767 );
    const PARTS  = array( 'desktop', 'hover', 'tablet', 'mobile' );

    public static function register() {
        add_action( 'wp_head', array( __CLASS__, 'print_css' ), 30 );
        add_action( 'wp_ajax_smwp_class_save', AI_Site_Importer_Trouble::safe( array( __CLASS__, 'ajax_save' ), 'wp_ajax_smwp_class_save' ) );
        add_action( 'wp_ajax_smwp_class_delete', AI_Site_Importer_Trouble::safe( array( __CLASS__, 'ajax_delete' ), 'wp_ajax_smwp_class_delete' ) );
    }

    public static function all() {
        $all = get_option( self::OPTION, array() );
        return is_array( $all ) ? $all : array();
    }

    /**
     * A value is kept only if it cannot break out of its declaration.
     */
    public static function value_ok( $value ) {
        if ( '' === $value || strlen( $value ) > 500 ) {
            return false;
        }
        if ( preg_match( '~url\s*\(|expression\s*\(|javascript:|/\*~i', $value ) ) {
            return false;
        }
        if ( ! preg_match( '~^[a-zA-Z0-9#%.,()\-\s/!\'"_*+]*$~', $value ) ) {
            return false;
        }
        // An unbalanced quote or bracket would swallow the rules that follow.
        return 0 === substr_count( $value, '"' ) % 2
            && 0 === substr_count( $value, "'" ) % 2
            && substr_count( $value, '(' ) === substr_count( $value, ')' );
    }

    private static function clean_declarations( $declarations ) {
        $out = array();
        if ( ! is_array( $declarations ) ) {
            return $out;
        }
        foreach ( $declarations as $prop => $value ) {
            if ( ! is_string( $value ) || ! preg_match( '/^-?[a-z][a-z-]*$/', (string) $prop ) ) {
                continue;
            }
            // Never !important: an element's own style has to be able to win.
            $value = trim( preg_replace( '/\s*!\s*important\s*$/i', '', $value ) );
            if ( self::value_ok( $value ) && count( $out ) < 80 ) {
                $out[ $prop ] = $value;
            }
        }
        return $out;
    }

    /**
     * Create a class, or merge new declarations into an existing one.
     *
     * @return string|WP_Error Class slug.
     */
    public static function save( $name, $styles, $slug = '' ) {
        $all  = self::all();
        $slug = sanitize_title( $slug );
        if ( '' === $slug || ! isset( $all[ $slug ] ) ) {
            $name = sanitize_text_field( $name );
            $slug = trim( preg_replace( '/[^a-z0-9-]+/', '-', strtolower( remove_accents( $name ) ) ), '-' );
            if ( '' === $slug ) {
                return new WP_Error( 'smwp_class_name', 'Give the class a name using English letters or numbers.' );
            }
            if ( isset( $all[ $slug ] ) ) {
                return new WP_Error( 'smwp_class_exists', 'A class with this name already exists. Pick another name.' );
            }
            if ( count( $all ) >= self::MAX ) {
                return new WP_Error( 'smwp_class_limit', 'Class limit reached.' );
            }
            $all[ $slug ] = array( 'name' => $name, 'css' => array() );
        }
        $changed = false;
        foreach ( self::PARTS as $part ) {
            $new = self::clean_declarations( $styles[ $part ] ?? array() );
            if ( $new ) {
                $old                          = $all[ $slug ]['css'][ $part ] ?? array();
                $all[ $slug ]['css'][ $part ] = array_merge( array_diff_key( $old, $new ), $new );
                $changed                      = true;
            }
        }
        if ( ! $changed ) {
            return new WP_Error( 'smwp_class_empty', 'This element has no own styles to put in a class. Style it first, then try again.' );
        }
        update_option( self::OPTION, $all, true );
        return $slug;
    }

    public static function delete( $slug ) {
        $all  = self::all();
        $slug = sanitize_title( $slug );
        if ( ! isset( $all[ $slug ] ) ) {
            return false;
        }
        unset( $all[ $slug ] );
        update_option( self::OPTION, $all, true );
        return true;
    }

    public static function render_css( $classes = null ) {
        $classes = null === $classes ? self::all() : $classes;
        $blocks  = array( 'base' => '', 'tablet' => '', 'mobile' => '' );
        foreach ( $classes as $slug => $class ) {
            // Three class-level selectors: stronger than imported theme CSS,
            // weaker than anything set on one element.
            $selector = ':root .smg-' . sanitize_html_class( $slug ) . '.smg-' . sanitize_html_class( $slug );
            foreach ( self::PARTS as $part ) {
                $declarations = self::clean_declarations( $class['css'][ $part ] ?? array() );
                if ( ! $declarations ) {
                    continue;
                }
                $body = '';
                foreach ( $declarations as $prop => $value ) {
                    $body .= $prop . ':' . $value . ';';
                }
                if ( 'hover' === $part ) {
                    $blocks['base'] .= $selector . ':hover{' . $body . '}';
                } elseif ( 'desktop' === $part ) {
                    $blocks['base'] .= $selector . '{' . $body . '}';
                } else {
                    $blocks[ $part ] .= $selector . '{' . $body . '}';
                }
            }
        }
        $css = $blocks['base'];
        foreach ( self::MEDIA as $part => $width ) {
            if ( '' !== $blocks[ $part ] ) {
                $css .= '@media (max-width:' . $width . 'px){' . $blocks[ $part ] . '}';
            }
        }
        return AI_Site_Importer_Screens::css( $css );
    }

    public static function print_css() {
        $css = self::render_css();
        if ( '' !== $css ) {
            echo '<style id="smwp-classes">' . $css . "</style>\n"; // Every value passed value_ok().
        }
    }

    /**
     * What the editor panel needs: names, which properties each class sets,
     * and the compiled stylesheet for the canvas.
     */
    public static function editor_data() {
        $classes = self::all();
        return array(
            'classes' => (object) $classes,
            'css'     => self::render_css( $classes ),
        );
    }

    private static function guard() {
        check_ajax_referer( 'ai_site_editor_save', 'nonce' );
        if ( ! AI_Site_Importer_Access::full() ) {
            wp_send_json_error( array( 'message' => 'Not allowed.' ), 403 );
        }
    }

    public static function ajax_save() {
        self::guard();
        $styles = isset( $_POST['styles'] ) ? json_decode( wp_unslash( $_POST['styles'] ), true ) : null;
        $result = self::save(
            isset( $_POST['name'] ) ? wp_unslash( $_POST['name'] ) : '',
            is_array( $styles ) ? $styles : array(),
            isset( $_POST['slug'] ) ? wp_unslash( $_POST['slug'] ) : ''
        );
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'message' => $result->get_error_message() ) );
        }
        wp_send_json_success( array( 'slug' => $result ) + self::editor_data() );
    }

    public static function ajax_delete() {
        self::guard();
        if ( ! self::delete( isset( $_POST['slug'] ) ? wp_unslash( $_POST['slug'] ) : '' ) ) {
            wp_send_json_error( array( 'message' => 'Class not found.' ) );
        }
        wp_send_json_success( self::editor_data() );
    }
}
