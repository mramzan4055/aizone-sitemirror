<?php
/**
 * v15.15.0: the emails about a parcel say what really happened.
 *
 * WooCommerce knows no "sent". It calls our news about the parcel "a note",
 * and says "on its way" when the owner marks the parcel as delivered.
 * Words that the owner wrote under WooCommerce, Settings, Emails always stay.
 */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Emails {

    /** What the owner just did: sent, done, cancel or nothing. */
    private static $now = '';

    public static function register() {
        // WooCommerce 10 and 11 print a raw "\u2019" in the welcome email.
        add_filter( 'woocommerce_mail_content', static fn( $html ) => str_replace( '\\u2019', '’', (string) $html ) );
        foreach ( array( 'customer_note', 'customer_completed_order' ) as $id ) {
            add_filter( "woocommerce_email_subject_$id", array( __CLASS__, 'subject' ), 20, 3 );
            add_filter( "woocommerce_email_heading_$id", array( __CLASS__, 'heading' ), 20, 3 );
        }
        add_action( 'woocommerce_email_header', array( __CLASS__, 'open' ), 1, 2 );
        add_action( 'woocommerce_email_footer', array( __CLASS__, 'close' ), 99 );
        add_action( 'woocommerce_email_order_details', array( __CLASS__, 'follow' ), 5, 4 );
        add_filter( 'woocommerce_email_enabled_customer_cancelled_order', static fn( $on ) => $on || 'cancel' === self::$now );
        add_filter( 'option_woocommerce_email_header_image', array( __CLASS__, 'logo' ) );
        add_filter( 'default_option_woocommerce_email_header_image', array( __CLASS__, 'logo' ) );
    }

    /** Runs the change and lets the emails that leave with it know the reason. */
    public static function during( $what, callable $do ) {
        self::$now = $what;
        try {
            $do();
        } finally {
            self::$now = '';
        }
    }

    /** Which news this email carries. */
    private static function news( $email, $order ) {
        if ( ! $email instanceof WC_Email || ! $order instanceof WC_Order ) {
            return '';
        }
        if ( 'customer_note' === $email->id ) {
            return 'sent' === self::$now ? 'sent' : '';
        }
        return 'customer_completed_order' === $email->id && ( 'done' === self::$now || $order->get_meta( AI_Site_Importer_Orders::SENT ) ) ? 'done' : '';
    }

    /** Words of the owner. Asked in the database: WooCommerce puts its default in place of an empty setting while it works. */
    private static function own( $email, $what ) {
        $set = (array) get_option( $email->get_option_key(), array() );
        return ! empty( $set[ $what ] );
    }

    public static function subject( $text, $order, $email = null ) {
        $news = self::news( $email, $order );
        if ( ! $news || self::own( $email, 'subject' ) ) {
            return $text;
        }
        /* translators: 1: order number 2: name of the shop */
        return sprintf( 'sent' === $news ? __( 'Your order #%1$s from %2$s is on its way', 'ai-site-importer' ) : /* translators: 1: order number 2: name of the shop */ __( 'Your order #%1$s from %2$s was delivered', 'ai-site-importer' ), $order->get_order_number(), $email->get_blogname() );
    }

    public static function heading( $text, $order, $email = null ) {
        $news = self::news( $email, $order );
        if ( ! $news || self::own( $email, 'heading' ) ) {
            return $text;
        }
        return 'sent' === $news ? __( 'Your order is on its way', 'ai-site-importer' ) : __( 'Your order was delivered', 'ai-site-importer' );
    }

    /* ---- Two sentences in WooCommerce's own template ---------------------------------- */

    private static $swap = array();

    public static function open( $heading, $email = null ) {
        $news       = $email instanceof WC_Email ? self::news( $email, $email->object ) : '';
        self::$swap = 'sent' === $news ? array( 'The following note has been added to your order:' => __( 'Good news about your order:', 'ai-site-importer' ) )
            : ( 'done' === $news ? array( 'We have finished processing your order.' => __( 'Your order was delivered. We hope you like it. Is something wrong with it? Just answer this email.', 'ai-site-importer' ) ) : array() );
        if ( self::$swap ) {
            add_filter( 'gettext_woocommerce', array( __CLASS__, 'words' ), 20, 2 );
        }
    }

    public static function close() {
        self::$swap = array();
        remove_filter( 'gettext_woocommerce', array( __CLASS__, 'words' ), 20 );
    }

    public static function words( $said, $source ) {
        return self::$swap[ $source ] ?? $said;
    }

    /** A button to the tracking page, in the emails that come before the parcel does. */
    public static function follow( $order, $admin = false, $plain = false, $email = null ) {
        if ( $admin || ! $email instanceof WC_Email || ! $order instanceof WC_Order ) {
            return;
        }
        if ( ! in_array( $email->id, array( 'customer_processing_order', 'customer_on_hold_order' ), true ) && 'sent' !== self::news( $email, $order ) ) {
            return;
        }
        $page = AI_Site_Importer_Store::live_page( 'track' );
        if ( ! $page ) {
            return;
        }
        $url = add_query_arg( 'order', rawurlencode( $order->get_order_number() ), $page );
        if ( $plain ) {
            echo esc_html__( 'Follow your order', 'ai-site-importer' ) . ': ' . esc_url_raw( $url ) . "\n\n";
            return;
        }
        echo '<p style="margin:0 0 24px"><a href="' . esc_url( $url ) . '" style="display:inline-block;padding:13px 24px;border-radius:8px;background:#111111;color:#ffffff;font-weight:bold;text-decoration:none">' . esc_html__( 'Follow your order', 'ai-site-importer' ) . '</a></p>';
    }

    /** The shop's logo, when WooCommerce has none. Mail programs show only these three kinds. */
    public static function logo( $url ) {
        if ( $url || ( is_admin() && ! wp_doing_ajax() ) ) {
            return $url;
        }
        $logo = (array) get_option( 'smwp_logo', array() );
        $src  = empty( $logo['id'] ) ? '' : (string) wp_get_attachment_image_url( (int) $logo['id'], 'medium' );
        return preg_match( '/\.(png|jpe?g|gif)$/i', $src ) ? $src : $url;
    }

    /** The owner cancels: the customer hears it. Older WooCommerce has no such email, there a note does it. */
    public static function cancel( $order, $tell ) {
        $has = isset( WC()->mailer()->get_emails()['WC_Email_Customer_Cancelled_Order'] );
        self::during( $tell ? 'cancel' : '', static function () use ( $order ) {
            $order->update_status( 'cancelled', '', true );
        } );
        if ( $tell && ! $has ) {
            /* translators: %s: order number */
            $order->add_order_note( esc_html( sprintf( __( 'Order %s was cancelled.', 'ai-site-importer' ), $order->get_order_number() ) ), 1, true );
        }
    }
}
