<?php
/**
 * v15.25.0: the font of a brand. The owner adds its files once and chooses it
 * like any other font. It is sent from the own website.
 */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Own_Fonts {

    const OPTION = 'smwp_own_fonts';
    const MAX    = 3145728;

    public static function register() {
        add_action( 'wp_ajax_smwp_font', AI_Site_Importer_Trouble::safe( array( __CLASS__, 'ajax' ), 'wp_ajax_smwp_font' ) );
    }

    /** @return array key => array( name, files => array( array( file, weight, style ) ) ) */
    public static function all() {
        $all = get_option( self::OPTION, array() );
        return is_array( $all ) ? $all : array();
    }

    /** For the list of fonts: key => array( name, css ). */
    public static function choices() {
        $out = array();
        foreach ( self::all() as $k => $f ) {
            $out[ $k ] = array( $f['name'], '"' . self::family( $k ) . '",system-ui,"Segoe UI",Roboto,sans-serif' );
        }
        return $out;
    }

    private static function family( $key ) {
        return 'Own ' . preg_replace( '/[^a-z0-9]+/', ' ', substr( $key, 4 ) );
    }

    private static function dir( $url = false ) {
        $u = wp_upload_dir( null, false );
        return ( $url ? set_url_scheme( $u['baseurl'] ) : $u['basedir'] ) . '/smwp-fonts/';
    }

    /** The files, only for a font that is in use. */
    public static function faces( $key ) {
        $f   = self::all()[ $key ] ?? null;
        $out = '';
        foreach ( $f['files'] ?? array() as $x ) {
            if ( preg_match( '/^[a-z0-9-]+\.(woff2|woff|ttf|otf)$/D', $x[0], $m ) ) {
                $out .= '@font-face{font-family:"' . self::family( $key ) . '";font-display:swap;font-style:' . ( 'italic' === $x[2] ? 'italic' : 'normal' ) . ';font-weight:' . preg_replace( '/[^0-9 ]/', '', $x[1] ) . ';src:url(' . esc_url_raw( self::dir( true ) . $x[0] ) . ') format("' . array( 'woff2' => 'woff2', 'woff' => 'woff', 'ttf' => 'truetype', 'otf' => 'opentype' )[ $m[1] ] . '")}';
            }
        }
        return $out;
    }

    /** “Gilroy-ExtraBoldItalic.woff2” says what it is. @return array( name, weight, style ) */
    public static function read_name( $file ) {
        $n     = preg_replace( '/\.[a-z0-9]+$/i', '', $file );
        // A word counts only when it stands for itself: “-Bold” or “…Bold”, not the “Black” of Blackout.
        $alone = static fn( $words ) => '/(?:(?<=[-_ ])|(?<=[a-z0-9])(?=[A-Z]))(?i:' . $words . ')(?![a-z])/';
        $style = preg_match( $alone( '(?:[a-z]+)?(?:italic|oblique)|[1-9]00i(?:talic)?' ), $n ) ? 'italic' : 'normal';
        $w     = '400';
        $kinds = array( '100 900' => 'variable(?:[-_ ]?font)?|vf', '200' => '(?:extra|ultra)[-_ ]?light', '800' => '(?:extra|ultra)[-_ ]?bold', '600' => '(?:semi|demi)[-_ ]?(?:bold)?', '900' => 'black|heavy', '700' => 'bold', '100' => 'thin|hairline', '300' => 'light', '500' => 'medium' );
        if ( preg_match( '/\[[^\]]*wght[^\]]*\]/i', $n ) ) {
            $w = '100 900';
        } elseif ( preg_match( '/(?<=[-_ ])([1-9]00)i?(?:talic)?(?![0-9a-z])/i', $n, $m ) ) {
            $w = $m[1];
        } else {
            foreach ( $kinds as $weight => $words ) {
                if ( preg_match( $alone( '(?:' . $words . ')(?:italic|oblique)?' ), $n ) ) {
                    $w = (string) $weight;
                    break;
                }
            }
        }
        $name = preg_replace( '/\[[^\]]*\]/', '', $n );
        $name = preg_replace( $alone( '(?:' . implode( '|', $kinds ) . '|regular|normal|book|roman|web(?:font)?|latin|subset|v\d+|[1-9]00i?)?(?:italic|oblique)?' ), '', $name );
        $name = trim( preg_replace( '/[-_ ]+/', ' ', preg_replace( '/(?<=[a-z])(?=[A-Z])/', ' ', $name ) ) );
        return array( '' === $name ? 'My font' : mb_substr( $name, 0, 40 ), $w, $style );
    }

    private static function add() {
        if ( empty( $_FILES['fonts']['tmp_name'] ) || ! is_array( $_FILES['fonts']['tmp_name'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
            throw new RuntimeException( __( 'No file arrived.', 'ai-site-importer' ) );
        }
        $dir = self::dir();
        if ( ! wp_mkdir_p( $dir ) ) {
            throw new RuntimeException( __( 'The folder for uploads cannot be written.', 'ai-site-importer' ) );
        }
        $all  = self::all();
        $last = '';
        foreach ( array_slice( $_FILES['fonts']['tmp_name'], 0, 20, true ) as $i => $tmp ) { // phpcs:ignore
            $file = sanitize_text_field( wp_unslash( $_FILES['fonts']['name'][ $i ] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
            if ( UPLOAD_ERR_OK !== (int) $_FILES['fonts']['error'][ $i ] || ! is_uploaded_file( $tmp ) || filesize( $tmp ) > self::MAX ) { // phpcs:ignore
                /* translators: %s: file name */
                throw new RuntimeException( sprintf( __( '%s did not arrive, or it is larger than 3 MB.', 'ai-site-importer' ), $file ) );
            }
            // The first bytes decide, not the name: only a real font is stored.
            $sign = (string) file_get_contents( $tmp, false, null, 0, 4 );
            $ext  = array( 'wOF2' => 'woff2', 'wOFF' => 'woff', "\0\1\0\0" => 'ttf', 'true' => 'ttf', 'OTTO' => 'otf' )[ $sign ] ?? '';
            if ( ! $ext ) {
                /* translators: %s: file name */
                throw new RuntimeException( sprintf( __( '%s is not a font for websites. Use files that end in .woff2, .woff, .ttf or .otf.', 'ai-site-importer' ), $file ) );
            }
            list( $name, $weight, $style ) = self::read_name( $file );
            $slug = substr( sanitize_key( str_replace( ' ', '-', remove_accents( $name ) ) ), 0, 30 );
            $key  = 'own-' . ( '' === $slug ? substr( md5( $name ), 0, 8 ) : $slug );
            $put  = substr( $key, 4 ) . '-' . str_replace( ' ', '-', $weight ) . ( 'italic' === $style ? 'i' : '' ) . '-' . substr( md5_file( $tmp ), 0, 8 ) . '.' . $ext;
            if ( ! move_uploaded_file( $tmp, $dir . $put ) ) {
                throw new RuntimeException( __( 'The font could not be stored.', 'ai-site-importer' ) );
            }
            chmod( $dir . $put, 0644 );
            $files = array_values( array_filter( $all[ $key ]['files'] ?? array(), static fn( $x ) => $x[1] !== $weight || $x[2] !== $style ) );
            $files[] = array( $put, $weight, $style );
            $all[ $key ] = array( 'name' => $name, 'files' => $files );
            $last        = $key;
        }
        update_option( self::OPTION, $all );
        return $last;
    }

    public static function ajax() {
        check_ajax_referer( 'ai_site_editor_save', 'nonce' );
        if ( ! AI_Site_Importer_Access::full() || ! current_user_can( 'upload_files' ) ) {
            wp_send_json_error( array( 'message' => __( 'Not allowed.', 'ai-site-importer' ) ), 403 );
        }
        $new = '';
        try {
            if ( 'remove' === ( $_POST['do'] ?? '' ) ) {
                $key = sanitize_key( $_POST['key'] ?? '' );
                $all = self::all();
                $now = AI_Site_Importer_Builder::design();
                if ( in_array( $key, array( $now['body'], $now['heading'] ), true ) ) {
                    throw new RuntimeException( __( 'This font is in use. Choose another one and save, then take it out.', 'ai-site-importer' ) );
                }
                foreach ( $all[ $key ]['files'] ?? array() as $x ) {
                    preg_match( '/^[a-z0-9-]+\.(?:woff2|woff|ttf|otf)$/D', $x[0] ) && wp_delete_file( self::dir() . $x[0] );
                }
                unset( $all[ $key ] );
                update_option( self::OPTION, $all );
            } else {
                $new = self::add();
            }
        } catch ( RuntimeException $e ) {
            wp_send_json_error( array( 'message' => $e->getMessage() ), 400 );
        }
        wp_send_json_success( array( 'new' => $new, 'fonts' => AI_Site_Importer_Site_Style::editor_data()['fonts'] ) );
    }
}
