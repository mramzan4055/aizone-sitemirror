<?php
/**
 * v15.19.0: keeps robots out of the forms, accounts, reviews and the log-in,
 * without a puzzle for people and without an outside service.
 *
 * Nothing a person wrote is thrown away: a doubtful message waits under
 * Messages > Spam, a doubtful review waits for the owner.
 */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Guard {

    const TRIES = 8;  // Wrong passwords for one name from one place…
    const WAIT  = 15; // …in this many minutes.

    public static function on() {
        return ! empty( AI_Site_Importer_Mail::settings()['guard'] );
    }

    public static function register() {
        if ( ! self::on() ) {
            return;
        }
        foreach ( array( 'woocommerce_register_form', 'register_form', 'comment_form_after_fields', 'comment_form_logged_in_after' ) as $form ) {
            add_action( $form, array( __CLASS__, 'fields' ) );
        }
        add_filter( 'woocommerce_process_registration_errors', array( __CLASS__, 'account' ), 5 );
        add_filter( 'registration_errors', array( __CLASS__, 'account' ), 5 );
        add_filter( 'pre_comment_approved', array( __CLASS__, 'comment' ), 20, 2 );
        add_filter( 'authenticate', array( __CLASS__, 'login' ), 99, 2 );
        add_action( 'wp_login_failed', array( __CLASS__, 'wrong' ) );
        add_action( 'wp_login', array( __CLASS__, 'known' ), 10, 2 );
    }

    /** Cloudflare's own addresses, from its published list. */
    const CLOUD = array( '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22', '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32' );

    private static function within( $ip, $range ) {
        list( $net, $bits ) = explode( '/', $range );
        $a = inet_pton( $ip );
        $b = inet_pton( $net );
        if ( ! $a || ! $b || strlen( $a ) !== strlen( $b ) ) {
            return false;
        }
        $full = intdiv( (int) $bits, 8 );
        $rest = (int) $bits % 8;
        return substr( $a, 0, $full ) === substr( $b, 0, $full ) && ( ! $rest || ( ord( $a[ $full ] ) >> ( 8 - $rest ) ) === ( ord( $b[ $full ] ) >> ( 8 - $rest ) ) );
    }

    /**
     * The visitor's address. Behind Cloudflare or a proxy of the host everybody
     * seems to come from one address, and one robot would lock out all customers.
     * What a visitor writes in a header himself is believed only from those two.
     */
    public static function ip() {
        $ip = static fn( $k ) => is_string( $_SERVER[ $k ] ?? null ) ? trim( sanitize_text_field( wp_unslash( $_SERVER[ $k ] ) ) ) : '';
        $me = $ip( 'REMOTE_ADDR' );
        if ( ! filter_var( $me, FILTER_VALIDATE_IP ) ) {
            return '';
        }
        $cloud = static function ( $a ) {
            foreach ( self::CLOUD as $r ) {
                if ( self::within( $a, $r ) ) {
                    return true;
                }
            }
            return false;
        };
        if ( ! filter_var( $me, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
            // A proxy on the same machine or network adds the address it saw at the end.
            $hops = array_map( 'trim', explode( ',', $ip( 'HTTP_X_FORWARDED_FOR' ) ) );
            $last = (string) end( $hops );
            $last = filter_var( $last, FILTER_VALIDATE_IP ) ? $last : $ip( 'HTTP_X_REAL_IP' );
            $me   = filter_var( $last, FILTER_VALIDATE_IP ) ? $last : $me;
        }
        $real = $ip( 'HTTP_CF_CONNECTING_IP' );
        return filter_var( $real, FILTER_VALIDATE_IP ) && $cloud( $me ) ? $real : $me;
    }

    private static function place() {
        return md5( wp_salt( 'nonce' ) . self::ip() );
    }

    private static function stamp( $t ) {
        return $t . '.' . substr( hash_hmac( 'sha256', 'smwp-form-' . $t, wp_salt( 'nonce' ) ), 0, 20 );
    }

    /** A box people never see and the time the form was printed. */
    public static function fields() {
        echo '<span style="position:absolute!important;width:1px;height:1px;overflow:hidden;clip-path:inset(50%);white-space:nowrap" aria-hidden="true"><label>' . esc_html__( 'Leave this empty', 'ai-site-importer' ) . '<input type="text" name="smwp_url" value="" tabindex="-1" autocomplete="off"></label></span><input type="hidden" name="smwp_t" value="' . esc_attr( self::stamp( time() ) ) . '">';
    }

    /** Why this submission looks like a robot: '', 'trap' or 'fast'. */
    private static function robot() {
        // phpcs:disable WordPress.Security.NonceVerification
        if ( '' !== trim( (string) wp_unslash( is_string( $_POST['smwp_url'] ?? '' ) ? $_POST['smwp_url'] ?? '' : 'x' ) ) ) {
            return 'trap';
        }
        $t = explode( '.', is_string( $_POST['smwp_t'] ?? '' ) ? (string) ( $_POST['smwp_t'] ?? '' ) : '' );
        // phpcs:enable
        return 2 === count( $t ) && hash_equals( self::stamp( $t[0] ), implode( '.', $t ) ) && time() - (int) $t[0] < 2 ? 'fast' : '';
    }

    /** Counts something for this place. True when it is too much. */
    private static function much( $what, $most, $minutes ) {
        $key = 'smwp_g_' . substr( md5( $what . self::place() ), 0, 24 );
        $n   = (int) get_transient( $key );
        if ( $n < $most ) {
            set_transient( $key, $n + 1, $minutes * MINUTE_IN_SECONDS );
        }
        return $n >= $most;
    }

    /** A new account. */
    public static function account( $errors ) {
        if ( ! $errors instanceof WP_Error || is_user_logged_in() ) {
            return $errors;
        }
        $why = self::robot();
        if ( 'trap' === $why ) {
            $errors->add( 'smwp_guard', __( 'The account could not be made. Please try again.', 'ai-site-importer' ) );
        } elseif ( 'fast' === $why ) {
            $errors->add( 'smwp_guard', __( 'That was very quick. Please press the button once more.', 'ai-site-importer' ) );
        } elseif ( ! $errors->has_errors() && self::much( 'account', (int) apply_filters( 'smwp_accounts_per_hour', 20 ), 60 ) ) {
            $errors->add( 'smwp_guard', __( 'Many accounts were made from here. Please try again in an hour.', 'ai-site-importer' ) );
        }
        return $errors;
    }

    /** Does this text look like advertising? */
    public static function advert( $text, $links = 3 ) {
        $text = (string) $text;
        if ( preg_match_all( '~https?://|www\.~i', $text ) >= $links || preg_match( '~\[url[=\]]|<a\s+href|\[link=~i', $text ) ) {
            return true;
        }
        return function_exists( 'wp_check_comment_disallowed_list' ) && wp_check_comment_disallowed_list( '', '', '', $text, self::ip(), '' );
    }

    /** Reviews and comments. */
    public static function comment( $approved, $data ) {
        if ( is_wp_error( $approved ) || 'spam' === $approved || 'trash' === $approved || current_user_can( 'moderate_comments' ) || in_array( $data['comment_type'] ?? '', array( 'order_note', 'webhook_delivery', 'pingback', 'trackback' ), true ) ) {
            return $approved;
        }
        if ( 'trap' === self::robot() ) {
            return 'spam';
        }
        return self::advert( ( $data['comment_content'] ?? '' ) . ' ' . ( $data['comment_author_url'] ?? '' ), 2 ) ? 0 : $approved;
    }

    /* ---- Log-in ---------------------------------------------------------------------- */

    private static function door( $name ) {
        return 'smwp_l_' . substr( md5( strtolower( trim( (string) $name ) ) . self::place() ), 0, 24 );
    }

    private static function mark( $user ) {
        return $user->ID . '.' . substr( hash_hmac( 'sha256', $user->ID . '|' . substr( $user->user_pass, -12 ), wp_salt( 'auth' ) ), 0, 32 );
    }

    /** A browser that was logged in before is never kept out by the wrong guesses of others. */
    public static function known( $name, $user = null ) {
        if ( (int) get_transient( self::door( $name ) ) < self::TRIES ) { // Else the guessing of a stranger would start anew.
            delete_transient( self::door( $name ) );
        }
        if ( $user instanceof WP_User && ! headers_sent() ) {
            setcookie( 'smwp_known', self::mark( $user ), array( 'expires' => time() + YEAR_IN_SECONDS, 'path' => COOKIEPATH ?: '/', 'domain' => COOKIE_DOMAIN ?: '', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax' ) );
        }
    }

    public static function wrong( $name ) {
        $key = self::door( $name );
        set_transient( $key, (int) get_transient( $key ) + 1, self::WAIT * MINUTE_IN_SECONDS );
    }

    public static function login( $user, $name ) {
        if ( '' === (string) $name || (int) get_transient( self::door( $name ) ) < self::TRIES ) {
            return $user;
        }
        $who  = get_user_by( 'login', $name ) ?: get_user_by( 'email', $name );
        $have = is_string( $_COOKIE['smwp_known'] ?? null ) ? $_COOKIE['smwp_known'] : '';
        if ( $who && hash_equals( self::mark( $who ), $have ) ) {
            return $user;
        }
        /* translators: %d: minutes */
        return new WP_Error( 'smwp_guard', sprintf( __( 'Too many wrong passwords. Wait %d minutes, or press “Lost your password?” to set a new one now.', 'ai-site-importer' ), self::WAIT ) );
    }
}
