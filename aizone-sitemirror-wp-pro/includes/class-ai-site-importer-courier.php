<?php
/**
 * v15.14.0: the file for the courier, in the courier's own columns.
 *
 * Every courier has its own table for many parcels. The owner gives its
 * heading row once; from then on "File for the courier" fits.
 */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Courier {

    const OPTION = 'smwp_courier'; // name, cols: list of [ heading, field, own text ]

    /** What a column can hold. The words are for the shop owner. */
    public static function fields() {
        return array(
            'text' => __( 'Always the same text', 'ai-site-importer' ), 'none' => __( 'Leave empty', 'ai-site-importer' ), 'no' => __( 'Order number', 'ai-site-importer' ), 'date' => __( 'Date of the order', 'ai-site-importer' ),
            'name' => __( 'Customer: name', 'ai-site-importer' ), 'phone' => __( 'Customer: phone', 'ai-site-importer' ), 'local' => __( 'Customer: phone without country code', 'ai-site-importer' ), 'email' => __( 'Customer: email', 'ai-site-importer' ), 'street' => __( 'Customer: address', 'ai-site-importer' ), 'city' => __( 'Customer: city', 'ai-site-importer' ), 'state' => __( 'Customer: province', 'ai-site-importer' ), 'zip' => __( 'Customer: postcode', 'ai-site-importer' ),
            'cash' => __( 'Amount to collect', 'ai-site-importer' ), 'total' => __( 'Total of the order', 'ai-site-importer' ), 'n' => __( 'Number of pieces', 'ai-site-importer' ), 'items' => __( 'Products', 'ai-site-importer' ), 'weight' => __( 'Weight in kg', 'ai-site-importer' ), 'note' => __( 'Message from the customer', 'ai-site-importer' ),
            'shop' => __( 'Your shop: name', 'ai-site-importer' ), 'shopphone' => __( 'Your shop: phone', 'ai-site-importer' ), 'shopaddress' => __( 'Your shop: address', 'ai-site-importer' ), 'shopemail' => __( 'Your shop: email', 'ai-site-importer' ),
        );
    }

    public static function get() {
        $o = get_option( self::OPTION );
        return is_array( $o ) && ! empty( $o['cols'] ) ? $o : array( 'name' => '', 'cols' => array() );
    }

    /** @return bool Whether it could be stored. No columns: back to our own table. */
    public static function save( $name, $json ) {
        $in   = json_decode( (string) $json, true );
        $cols = array();
        foreach ( array_slice( is_array( $in ) ? $in : array(), 0, 60 ) as $c ) {
            if ( ! is_array( $c ) || ! isset( $c[0], $c[1] ) || ! is_string( $c[0] ) || ! isset( self::fields()[ $c[1] ] ) ) {
                return false;
            }
            $cols[] = array( mb_substr( sanitize_text_field( $c[0] ), 0, 120 ), $c[1], 'text' === $c[1] ? mb_substr( sanitize_text_field( (string) ( $c[2] ?? '' ) ), 0, 200 ) : '' );
        }
        if ( $cols ) {
            update_option( self::OPTION, array( 'name' => mb_substr( sanitize_text_field( $name ), 0, 60 ), 'cols' => $cols ), false );
        } else {
            delete_option( self::OPTION );
        }
        return true;
    }

    /** The same for every parcel. */
    public static function shop() {
        $c = AI_Site_Importer_Store_Setup::contact();
        return array( 'shop' => html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ), 'shopphone' => $c['phone'] ?: $c['whatsapp'], 'shopaddress' => $c['address'], 'shopemail' => $c['email'] );
    }

    /** 0092 300 1234567 and +92 300 1234567 become 03001234567, where the country writes numbers with a 0. */
    public static function local( $phone, $country ) {
        $plus = preg_match( '/^\s*(\+|00)/', (string) $phone );
        $n    = preg_replace( '/\D+/', '', (string) $phone );
        $n    = $plus ? preg_replace( '/^00/', '', $n ) : $n;
        $code = WC()->countries->get_country_calling_code( $country );
        $code = preg_replace( '/\D+/', '', (string) ( is_array( $code ) ? reset( $code ) : $code ) );
        if ( '' === $code || 0 !== strpos( $n, $code ) || ( ! $plus && strlen( $n ) < strlen( $code ) + 9 ) ) {
            return $n;
        }
        $rest = substr( $n, strlen( $code ) );
        return ( in_array( $country, array( 'US', 'CA', 'ES', 'IT', 'PT', 'NO', 'DK', 'PL', 'CZ', 'GR', 'SG', 'HK', 'QA', 'KW', 'BH', 'OM' ), true ) || 0 === strpos( $rest, '0' ) ? '' : '0' ) . $rest;
    }

    /** Kilograms, or nothing when a product has no weight: a wrong weight costs money. */
    public static function weight( $o ) {
        $sum   = 0;
        $deals = AI_Site_Importer_Deals::holders( $o ); // Their products are weighed one by one.
        foreach ( $o->get_items() as $id => $i ) {
            $p = $i->get_product();
            if ( isset( $deals[ $id ] ) || ! $p || $p->is_virtual() ) {
                continue;
            }
            if ( ! (float) $p->get_weight() ) {
                return '';
            }
            $sum += (float) wc_get_weight( $p->get_weight(), 'kg' ) * $i->get_quantity();
        }
        return $sum ? (string) round( $sum, 3 ) : '';
    }

    public static function script() {
        wp_enqueue_script( 'smwp-courier', AI_SITE_IMPORTER_URL . 'assets/js/courier.js', array(), AI_SITE_IMPORTER_VERSION, true );
        wp_localize_script( 'smwp-courier', 'smwpCourierData', array(
            'fields' => self::fields(), 'shop' => self::shop(), 'saved' => self::get(),
            'text' => array(
                'title' => __( 'File for the courier', 'ai-site-importer' ), 'own' => __( 'Our own table', 'ai-site-importer' ), 'yours' => __( 'Your courier', 'ai-site-importer' ),
                'how' => __( 'Your courier has a sample file for many parcels. Open it, copy the row with the headings and paste it here. You can also choose the file if it is a CSV.', 'ai-site-importer' ), 'paste' => __( 'Row with the headings', 'ai-site-importer' ), 'pick' => __( 'Choose a CSV file', 'ai-site-importer' ), 'demo' => __( 'Try it with an example', 'ai-site-importer' ), 'demoname' => __( 'Example, not a real courier', 'ai-site-importer' ),
                'excel' => __( 'This is an Excel file. Open it, copy the row with the headings and paste it here.', 'ai-site-importer' ), 'few' => __( 'No headings found. The row needs at least three columns.', 'ai-site-importer' ), 'name' => __( 'Name of the courier', 'ai-site-importer' ),
                'col' => __( 'Column in the file', 'ai-site-importer' ), 'goes' => __( 'What goes in', 'ai-site-importer' ), 'sample' => __( 'Example', 'ai-site-importer' ), 'textph' => __( 'Your text', 'ai-site-importer' ), /* translators: %d: number of columns */ 'open' => __( 'Not chosen yet: %d. Look at the marked columns.', 'ai-site-importer' ), 'try' => __( 'Download with an example order', 'ai-site-importer' ), 'reset' => __( 'Back to our own table', 'ai-site-importer' ), 'cities' => __( 'Some couriers accept only their own spelling of a city. Upload one parcel first and look whether all is right.', 'ai-site-importer' ),
                'cols' => array( __( 'Order', 'ai-site-importer' ), __( 'Name', 'ai-site-importer' ), __( 'Phone', 'ai-site-importer' ), __( 'Address', 'ai-site-importer' ), __( 'City', 'ai-site-importer' ), __( 'Province', 'ai-site-importer' ), __( 'Postcode', 'ai-site-importer' ), __( 'To collect', 'ai-site-importer' ), __( 'Pieces', 'ai-site-importer' ), __( 'Products', 'ai-site-importer' ), __( 'Note', 'ai-site-importer' ), __( 'Email', 'ai-site-importer' ) ),
            ),
        ) );
    }
}
