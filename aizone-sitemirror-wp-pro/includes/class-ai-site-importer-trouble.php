<?php
/**
 * v15.18.0: when something goes wrong.
 *
 * One broken part never takes the page, the shop or the screen down with it.
 * The visitor sees the rest of the page, the owner reads what happened in plain
 * words, and the technical line is kept for whoever helps them.
 */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Trouble {

    const LOG = 'smwp_trouble';

    /** What each kind of request is signed with. */
    const KEYS = array( 'smwp_products' => 'smwp_products', 'smwp_bulk' => 'smwp_products', 'smwp_deals' => 'smwp_products', 'smwp_orders' => 'smwp_orders', 'smwp_setup' => 'smwp_setup', 'smwp_golive' => 'smwp_golive', 'smwp_store_step' => 'smwp_store', 'smwp_make_site' => 'smwp_preview', 'smwp_go_back' => 'smwp_preview' );

    public static function register() {
        add_action( 'wp_ajax_smwp_key', array( __CLASS__, 'key' ) );
        add_action( 'admin_post_smwp_trouble', array( __CLASS__, 'clear' ) );
    }

    public static function note( Throwable $e, $where = '' ) {
        $file = str_replace( array( wp_normalize_path( AI_SITE_IMPORTER_PATH ), wp_normalize_path( ABSPATH ) ), '', wp_normalize_path( $e->getFile() ) );
        $log  = get_option( self::LOG, array() );
        $log  = is_array( $log ) ? $log : array();
        $id   = md5( $file . $e->getLine() . $where );
        // The same trouble on a busy page is written down once in ten minutes.
        if ( isset( $log[ $id ] ) && time() - $log[ $id ]['t'] < 600 ) {
            return;
        }
        error_log( 'SiteMirror (' . $where . '): ' . $e->getMessage() . ' in ' . $file . ':' . $e->getLine() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
        $n = (int) ( $log[ $id ]['n'] ?? 0 ) + 1;
        unset( $log[ $id ] );
        $log = array( $id => array( 't' => time(), 'n' => $n, 'where' => (string) $where, 'say' => mb_substr( wp_strip_all_tags( $e->getMessage() ), 0, 300 ), 'at' => $file . ':' . $e->getLine() ) ) + $log;
        update_option( self::LOG, array_slice( $log, 0, 20, true ), false );
    }

    /** A handler of a request: an unexpected fault is answered in words, not with a blank page. */
    public static function safe( $fn, $where ) {
        return static function () use ( $fn, $where ) {
            $level = ob_get_level();
            try {
                return call_user_func( $fn );
            } catch ( Throwable $e ) {
                while ( ob_get_level() > $level ) {
                    ob_end_clean();
                }
                // A plain Exception is a sentence for the owner. Everything else is a fault.
                $plain = 'Exception' === get_class( $e );
                $plain || self::note( $e, $where );
                wp_send_json_error( array( 'message' => $plain ? wp_strip_all_tags( $e->getMessage() ) : __( 'Something went wrong on the server. Please try again. The details are under All tools, More Tools.', 'ai-site-importer' ) ), $plain ? 200 : 500 );
            }
        };
    }

    /** A part of a page: when it breaks, the rest of the page is shown without it. */
    public static function shown( $fn, $where, $editing = false ) {
        $level = ob_get_level();
        try {
            return $fn();
        } catch ( Throwable $e ) {
            while ( ob_get_level() > $level ) {
                ob_end_clean();
            }
            self::note( $e, $where );
            /* translators: %s: name of a part of the page */
            return $editing ? '<p class="smx-placeholder">' . esc_html( sprintf( __( 'This part could not be shown (%s). Visitors see the page without it.', 'ai-site-importer' ), $where ) ) . '</p>' : '';
        }
    }

    /** Starts one feature. A broken one is left out; the website stays up. */
    public static function start( $class ) {
        try {
            $class::register();
        } catch ( Throwable $e ) {
            self::note( $e, $class );
        }
    }

    /** Logged in again in another window: the open screen gets a new key and goes on. */
    public static function key() {
        $for = sanitize_key( $_POST['for'] ?? '' );
        if ( ! isset( self::KEYS[ $for ] ) || ! ( current_user_can( 'edit_products' ) || current_user_can( 'manage_options' ) ) ) {
            wp_send_json_error( null, 403 );
        }
        nocache_headers();
        wp_send_json_success( array( 'nonce' => wp_create_nonce( self::KEYS[ $for ] ), 'rest' => wp_create_nonce( 'wp_rest' ) ) );
    }

    public static function script() {
        if ( wp_script_is( 'smwp-ask', 'registered' ) ) {
            return 'smwp-ask';
        }
        wp_register_script( 'smwp-ask', AI_SITE_IMPORTER_URL . 'assets/js/ask.js', array(), AI_SITE_IMPORTER_VERSION, true );
        wp_localize_script( 'smwp-ask', 'smwpAskText', array(
            'yes'     => __( 'Continue', 'ai-site-importer' ),
            'no'      => __( 'Cancel', 'ai-site-importer' ),
            'login'   => wp_login_url( admin_url( 'admin.php?page=ai-site-importer' ) ),
            'offline' => __( 'No internet connection. Nothing is lost: try again when it is back.', 'ai-site-importer' ),
            'slow'    => __( 'The server did not answer in time. Reload to see whether it worked before you try again.', 'ai-site-importer' ),
            'out'     => __( 'You were logged out. What you typed is still here.', 'ai-site-importer' ),
            'again'   => __( 'Log in again', 'ai-site-importer' ),
            'then'    => __( 'Not saved yet. Log in again, then press once more.', 'ai-site-importer' ),
            'back'    => __( 'You are logged in again. Press once more.', 'ai-site-importer' ),
            /* translators: %d: a number for the technician */
            'code'    => __( '(code %d)', 'ai-site-importer' ),
            'block'   => __( 'The security filter of your web host stopped this. Ask them to allow admin-ajax.php for your account.', 'ai-site-importer' ),
        ) );
        return 'smwp-ask';
    }

    /* ---- For the owner ---------------------------------------------------------------- */

    /** Troubles of the last seven days. */
    public static function recent() {
        $log = get_option( self::LOG, array() );
        return array_filter( is_array( $log ) ? $log : array(), static fn( $r ) => ( $r['t'] ?? 0 ) > time() - WEEK_IN_SECONDS );
    }

    public static function card() {
        $log = get_option( self::LOG, array() );
        if ( ! $log || ! is_array( $log ) ) {
            return;
        }
        $copy = AI_Site_Importer_Brand::name() . ' ' . AI_SITE_IMPORTER_VERSION . ', WordPress ' . get_bloginfo( 'version' ) . ', WooCommerce ' . ( defined( 'WC_VERSION' ) ? WC_VERSION : '-' ) . ', PHP ' . PHP_VERSION . "\n";
        echo '<div class="importer-card is-open" id="trouble"><div class="card-header"><h2>' . esc_html__( 'What went wrong', 'ai-site-importer' ) . '</h2><span class="badge">' . count( $log ) . '</span></div><p class="description">' . esc_html__( 'Your website kept working without these parts. Send this text to whoever helps you with the site.', 'ai-site-importer' ) . '</p><ul class="smf-log">';
        foreach ( $log as $r ) {
            $copy .= wp_date( 'Y-m-d H:i', $r['t'] ) . ' x' . $r['n'] . ' [' . $r['where'] . '] ' . $r['say'] . ' (' . $r['at'] . ")\n";
            echo '<li><b>' . esc_html( $r['where'] ) . '</b><span>' . esc_html( $r['say'] ) . '</span><small>' . esc_html( sprintf( /* translators: %s: time, such as 5 minutes */ __( '%s ago', 'ai-site-importer' ), human_time_diff( $r['t'] ) ) . ' · ' . $r['at'] ) . '</small></li>';
        }
        echo '</ul><div class="smf-line"><button type="button" class="button button-primary" data-copy="' . esc_attr( $copy ) . '" data-done="' . esc_attr__( 'Copied', 'ai-site-importer' ) . '">' . esc_html__( 'Copy the text', 'ai-site-importer' ) . '</button><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="smwp_trouble">';
        wp_nonce_field( 'smwp_trouble' );
        echo '<button class="button">' . esc_html__( 'Clear this list', 'ai-site-importer' ) . '</button></form></div></div>';
    }

    public static function clear() {
        check_admin_referer( 'smwp_trouble' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Not allowed.', 'ai-site-importer' ), '', array( 'response' => 403 ) );
        }
        delete_option( self::LOG );
        wp_safe_redirect( admin_url( 'admin.php?page=ai-site-tools' ) );
        exit;
    }
}
