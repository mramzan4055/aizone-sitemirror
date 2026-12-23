<?php
/**
 * Connects the forms an imported site already has to WordPress: entries are
 * stored and emailed, with the site's own markup, styling and validation kept.
 *
 * The accepted fields are read from the stored page, never from the request.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class AI_Site_Importer_Site_Forms {

    public static function register() {
        // Before enhance_forms (13), which adds the nonce and the spam traps.
        add_filter( 'the_content', array( __CLASS__, 'connect' ), 12 );
        add_filter( 'ai_site_importer_form_configs', array( __CLASS__, 'configs' ) );
        add_filter( 'ais_forms_strings', array( __CLASS__, 'strings' ) );
        // Before WordPress reads the query: a field called "name" would otherwise look like a page address.
        add_action( 'wp_loaded', array( __CLASS__, 'plain_post' ) );
    }

    private static function current_page() {
        $id = (int) ( $GLOBALS['ai_site_importer_rendering_page_id'] ?? 0 );
        return $id ? $id : (int) get_queried_object_id();
    }

    private static function is_message_form( $attrs, $inner ) {
        if ( preg_match( '#\s(?:action|data-ais-form-id|data-gift)\b#i', $attrs ) || false !== stripos( $inner, 'type="password"' ) ) {
            return false;
        }
        return preg_match( '#\sdata-form\s*=#i', $attrs ) || false !== stripos( $inner, '<textarea' );
    }

    private static function key( $attrs, $index ) {
        $name = preg_match( '#\sdata-form\s*=\s*["\']([^"\']+)["\']#i', $attrs, $m ) ? sanitize_key( $m[1] ) : 'form' . $index;
        return 'site-' . $name;
    }

    public static function connect( $content ) {
        $page_id = self::current_page();
        if ( ! AI_Site_Importer_Auto_SEO::managed( $page_id ) || false === stripos( $content, '<form' )
            || ( AI_Site_Importer_Access::canvas() ) ) {
            return $content;
        }
        $index = 0;
        return preg_replace_callback(
            '#<form\b([^>]*)>(.*?)</form\s*>#is',
            static function ( $m ) use ( &$index, $page_id ) {
                $index++;
                if ( ! self::is_message_form( $m[1], $m[2] ) ) {
                    return $m[0];
                }
                return '<form' . $m[1] . ' data-ais-form-id="' . esc_attr( self::key( $m[1], $index ) ) . '" action="' . esc_url( get_permalink( $page_id ) ) . '">'
                    . '<input type="hidden" name="ais_page_id" value="' . (int) $page_id . '">'
                    . $m[2]
                    . '<div class="ais-form-status" role="status" aria-live="polite"></div></form>';
            },
            $content
        ) ?? $content;
    }

    /** Builds the field rules for the one site form being submitted. */
    public static function configs( $configs ) {
        $form_id = isset( $_POST['ais_form_id'] ) ? sanitize_key( wp_unslash( $_POST['ais_form_id'] ) ) : '';
        $page_id = isset( $_POST['ais_page_id'] ) ? absint( $_POST['ais_page_id'] ) : 0;
        if ( 0 !== strpos( $form_id, 'site-' ) ) {
            // While a page is printed only the ids need to be recognised.
            $content = (string) get_post_field( 'post_content', self::current_page() );
            if ( preg_match_all( '#<form\b([^>]*)>#i', $content, $forms ) ) {
                foreach ( $forms[1] as $i => $attrs ) {
                    $configs[ self::key( $attrs, $i + 1 ) ] = array( 'title' => '', 'email_subject' => '', 'success' => '', 'fields' => array() );
                }
            }
            return $configs;
        }
        if ( ! $page_id || 'publish' !== get_post_status( $page_id ) || ! AI_Site_Importer_Auto_SEO::managed( $page_id ) ) {
            return $configs;
        }
        if ( ! preg_match_all( '#<form\b([^>]*)>(.*?)</form\s*>#is', (string) get_post_field( 'post_content', $page_id ), $forms, PREG_SET_ORDER ) ) {
            return $configs;
        }
        foreach ( $forms as $i => $form ) {
            if ( self::key( $form[1], $i + 1 ) !== $form_id || ! self::is_message_form( $form[1], $form[2] ) ) {
                continue;
            }
            $fields = self::fields( $form[2] );
            if ( ! $fields ) {
                continue;
            }
            $lang  = substr( (string) get_post_meta( $page_id, '_smwp_lang', true ), 0, 2 );
            $title = ucfirst( substr( $form_id, 5 ) ) . ' form';
            $configs[ $form_id ] = array(
                'title'         => $title,
                'email_subject' => '[' . get_bloginfo( 'name' ) . '] ' . $title,
                'success'       => self::text( $lang, 'success' ),
                'fields'        => $fields,
            );
        }
        return $configs;
    }

    public static function fields( $html, $own = false ) {
        $fields = array();
        // Each label's words come before (or around) its control.
        preg_match_all( '#(?:<label\b[^>]*>(?P<label>[^<]*))?\s*<(?P<tag>input|select|textarea)\b(?P<attrs>[^>]*)>#i', $html, $controls, PREG_SET_ORDER );
        foreach ( $controls as $control ) {
            if ( ! preg_match( '#\bname\s*=\s*["\']([^"\']+)["\']#i', $control['attrs'], $name ) || ( ! $own && 0 === strpos( $name[1], 'ais_' ) ) || in_array( $name[1], array( 'ais_website', 'ais_form_id', 'ais_form_nonce', 'ais_rendered_at', 'ais_page_id' ), true ) ) {
                continue;
            }
            $type = preg_match( '#\btype\s*=\s*["\']([a-z]+)["\']#i', $control['attrs'], $m ) ? strtolower( $m[1] ) : 'text';
            if ( in_array( $type, array( 'hidden', 'submit', 'button', 'file', 'password' ), true ) ) {
                continue;
            }
            if ( 'textarea' === strtolower( $control['tag'] ) ) {
                $type = 'textarea';
            }
            $label = trim( html_entity_decode( $control['label'] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
            $fields[ $name[1] ] = array(
                'label'    => '' !== $label ? $label : ucfirst( $name[1] ),
                'required' => (bool) preg_match( '#(?:^|\s)required(?:\s|=|/|$)#i', $control['attrs'] ),
                'type'     => $type,
            );
            if ( count( $fields ) >= 30 ) {
                break;
            }
        }
        return $fields;
    }

    private static function text( $lang, $key ) {
        $text = array(
            'ur' => array(
                'success' => 'شکریہ۔ آپ کا پیغام ہمیں موصول ہو گیا ہے۔',
                'sending' => 'بھیجا جا رہا ہے…',
                'error'   => 'پیغام نہیں بھیجا جا سکا۔ براہِ کرم دوبارہ کوشش کریں۔',
            ),
            'ar' => array(
                'success' => 'شكرًا لك. تم استلام رسالتك.',
                'sending' => 'جارٍ الإرسال…',
                'error'   => 'تعذر إرسال الرسالة. يرجى المحاولة مرة أخرى.',
            ),
        );
        $english = array(
            'success' => __( 'Thank you. Your message has been received.', 'ai-site-importer' ),
            'sending' => __( 'Sending...', 'ai-site-importer' ),
            'error'   => __( 'Your message could not be sent. Please try again.', 'ai-site-importer' ),
        );
        return $text[ $lang ][ $key ] ?? $english[ $key ];
    }

    public static function strings( $strings ) {
        $page_id = self::current_page();
        if ( AI_Site_Importer_Auto_SEO::managed( $page_id ) ) {
            $lang             = substr( (string) get_post_meta( $page_id, '_smwp_lang', true ), 0, 2 );
            $strings['sending'] = self::text( $lang, 'sending' );
            $strings['error']   = self::text( $lang, 'error' );
        }
        return $strings;
    }

    /** A visitor without JavaScript still gets their message through. */
    public static function plain_post() {
        // Script submissions go through admin-ajax and want JSON, not a page.
        if ( wp_doing_ajax() || is_admin() || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['ais_form_id'] ) || 0 !== strpos( sanitize_key( wp_unslash( $_POST['ais_form_id'] ) ), 'site-' ) ) {
            return;
        }
        $result = AI_Site_Importer_Forms::process();
        wp_die(
            '<p>' . esc_html( $result['message'] ) . '</p>',
            esc_html( get_bloginfo( 'name' ) ),
            array( 'response' => $result['ok'] ? 200 : 400, 'back_link' => true )
        );
    }
}
