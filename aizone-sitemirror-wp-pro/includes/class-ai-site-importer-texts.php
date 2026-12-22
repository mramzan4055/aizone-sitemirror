<?php
/**
 * v15.9.0: translations.
 *
 * PHP texts go through gettext as usual. The editor's JavaScript texts are
 * listed in includes/js-texts.php (made by tests/tools/make-pot.php), so the
 * same .po file covers both. When a translation is loaded, a small script puts
 * the translated words in the editor; in English nothing extra is loaded.
 */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Texts {

    public static function register() {
        // Runs on init: WordPress 6.7 and later complain about anything earlier.
        load_plugin_textdomain( 'ai-site-importer', false, dirname( plugin_basename( AI_SITE_IMPORTER_PATH . 'ai-site-importer-pro.php' ) ) . '/languages' );
        add_action( 'admin_enqueue_scripts', array( __CLASS__, 'editor' ), 99 );
        add_action( 'wp_enqueue_scripts', array( __CLASS__, 'canvas' ), 99 );
    }

    /** English => translated, only what really differs. */
    public static function map() {
        if ( ! is_textdomain_loaded( 'ai-site-importer' ) ) {
            return array();
        }
        $out = array();
        foreach ( require AI_SITE_IMPORTER_PATH . 'includes/js-texts.php' as $en => $text ) {
            if ( $en !== $text && '' !== $text ) {
                $out[ $en ] = $text;
            }
        }
        return $out;
    }

    private static function print_for( $handle ) {
        $map = self::map();
        if ( $map ) {
            wp_enqueue_script( 'smwp-texts', AI_SITE_IMPORTER_URL . 'assets/js/editor-texts.js', array( $handle ), AI_SITE_IMPORTER_VERSION, true );
            wp_add_inline_script( 'smwp-texts', 'window.smwpTexts=' . wp_json_encode( $map ) . ';', 'before' );
        }
    }

    public static function editor() {
        foreach ( array( 'ai-site-editor-js', 'smwp-words' ) as $handle ) {
            if ( wp_script_is( $handle, 'enqueued' ) ) {
                self::print_for( $handle );
                return;
            }
        }
        // The other SiteMirror screens.
        if ( 0 === strpos( (string) ( $_GET['page'] ?? '' ), 'ai-site-' ) ) {
            self::print_for( 'jquery-core' );
        }
    }

    public static function canvas() {
        foreach ( array( 'ai-site-editor-iframe-js', 'smwp-words-frame' ) as $handle ) {
            if ( wp_script_is( $handle, 'enqueued' ) ) {
                self::print_for( $handle );
            }
        }
    }
}
