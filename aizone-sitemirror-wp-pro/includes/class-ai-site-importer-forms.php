<?php
/**
 * Form Builder - v6.7.0.
 *
 * The Contact and Newsletter library sections ship with working forms.
 * Any <form data-ais-form-id="..."> in page content becomes a validated,
 * AJAX-submitted form: entries are stored (private CPT), emailed to the
 * site admin, and protected by a nonce, a honeypot and a submit-time trap.
 * No external service is required.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'AI_Site_Importer_Forms' ) ) :

class AI_Site_Importer_Forms {

    const ENTRY_CPT = 'ais_form_entry';

    public static function register() {
        add_action( 'init', array( __CLASS__, 'register_entry_post_type' ) );
        add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ), 30 );
        add_action( 'wp_enqueue_scripts', array( __CLASS__, 'maybe_enqueue_assets' ) );
        // After the globals (12) so a form inside a global section works.
        add_filter( 'the_content', array( __CLASS__, 'enhance_forms' ), 13 );
        add_shortcode( 'ais_form', array( __CLASS__, 'shortcode' ) );
        add_action( 'wp_ajax_ais_submit_form', AI_Site_Importer_Trouble::safe( array( __CLASS__, 'ajax_submit' ), 'wp_ajax_ais_submit_form' ) );
        add_action( 'wp_ajax_nopriv_ais_submit_form', AI_Site_Importer_Trouble::safe( array( __CLASS__, 'ajax_submit' ), 'wp_ajax_nopriv_ais_submit_form' ) );
    }

    /* ======================================================================
       Config
       ====================================================================== */

    /**
     * Built-in form definitions. Extend with the
     * 'ai_site_importer_form_config' filter.
     *
     * @return array
     */
    public static function configs() {
        $configs = array(
            'contact'    => array(
                'title'          => __( 'Contact form', 'ai-site-importer' ),
                'email_subject'  => __( 'New contact form message', 'ai-site-importer' ),
                'success'        => __( 'Thank you! Your message has been sent. We will get back to you soon.', 'ai-site-importer' ),
                'fields'         => array(
                    'ais_name'    => array( 'label' => __( 'Name', 'ai-site-importer' ), 'required' => true, 'type' => 'text' ),
                    'ais_email'   => array( 'label' => __( 'Email', 'ai-site-importer' ), 'required' => true, 'type' => 'email' ),
                    'ais_subject' => array( 'label' => __( 'Subject', 'ai-site-importer' ), 'required' => false, 'type' => 'text' ),
                    'ais_message' => array( 'label' => __( 'Message', 'ai-site-importer' ), 'required' => true, 'type' => 'textarea' ),
                ),
            ),
            'newsletter' => array(
                'title'          => __( 'Newsletter signup', 'ai-site-importer' ),
                'email_subject'  => __( 'New newsletter subscriber', 'ai-site-importer' ),
                'success'        => __( 'Thank you. Your signup was received.', 'ai-site-importer' ),
                'fields'         => array(
                    'ais_email' => array( 'label' => __( 'Email', 'ai-site-importer' ), 'required' => true, 'type' => 'email' ),
                ),
            ),
        );
        // Forms used by the ready-made sections. Without a definition a form is not live.
        $name  = array( 'label' => __( 'Name', 'ai-site-importer' ), 'required' => true, 'type' => 'text' );
        $email = array( 'label' => __( 'Email', 'ai-site-importer' ), 'required' => true, 'type' => 'email' );
        $extra = static function ( $label ) {
            return array( 'label' => $label, 'required' => false, 'type' => 'text' );
        };
        $configs['lead']        = array(
            'title'         => __( 'Call back request', 'ai-site-importer' ),
            'email_subject' => __( 'New call back request', 'ai-site-importer' ),
            'success'       => __( 'Thank you! We have your request and will be in touch.', 'ai-site-importer' ),
            'fields'        => array(
                'ais_name'  => $name,
                'ais_email' => $email,
                'ais_phone' => $extra( __( 'Phone', 'ai-site-importer' ) ),
                'ais_site'  => $extra( __( 'Website', 'ai-site-importer' ) ),
            ),
        );
        $configs['booking']     = array(
            'title'         => __( 'Booking request', 'ai-site-importer' ),
            'email_subject' => __( 'New booking request', 'ai-site-importer' ),
            'success'       => __( 'Thank you! We have your request and will confirm your time.', 'ai-site-importer' ),
            'fields'        => array(
                'ais_name'  => $name,
                'ais_email' => $email,
                'ais_time'  => $extra( __( 'Preferred time', 'ai-site-importer' ) ),
            ),
        );
        $configs['download']    = array(
            'title'         => __( 'Download request', 'ai-site-importer' ),
            'email_subject' => __( 'New download request', 'ai-site-importer' ),
            'success'       => __( 'Thank you! We have your email address and will send it to you.', 'ai-site-importer' ),
            'fields'        => array( 'ais_email' => $email ),
        );
        $configs['footer-news'] = $configs['newsletter'];
        return apply_filters( 'ai_site_importer_form_configs', $configs );
    }

    public static function get_config( $id ) {
        $configs = self::configs();
        $id      = sanitize_key( $id );
        return isset( $configs[ $id ] ) ? $configs[ $id ] : null;
    }

    /* ======================================================================
       Rendering
       ====================================================================== */

    public static function register_entry_post_type() {
        register_post_type(
            self::ENTRY_CPT,
            array(
                'labels'              => array(
                    'name'          => __( 'Messages', 'ai-site-importer' ),
                    'singular_name' => __( 'Message', 'ai-site-importer' ),
                ),
                'public'              => false,
                'show_ui'             => false,
                'show_in_rest'        => false,
                'exclude_from_search' => true,
                'supports'            => array( 'title', 'editor' ),
                'capability_type'     => 'page',
                'map_meta_cap'        => true,
            )
        );
    }

    /**
     * Turn every <form data-ais-form-id="..."> in the content into a live
     * form: inject the nonce, the timestamp trap and a status region.
     *
     * @param string $content
     * @return string
     */
    public static function enhance_forms( $content ) {
        // Do not persist transient submission fields when the canvas is saved.
        if (AI_Site_Importer_Access::canvas()) return $content;
        if ( false === strpos( $content, 'data-ais-form-id' ) ) {
            return $content;
        }
        // A field that was copied in the editor gets a name of its own, so both answers arrive.
        $content = preg_replace_callback( '#(<form\b[^>]*\bdata-ais-form-id="[a-z0-9_-]+"[^>]*>)(.*?)(</form\s*>)#is', static fn( $m ) => $m[1] . self::names( $m[2] ) . $m[3], $content ) ?? $content;
        return preg_replace_callback(
            '#<form\b([^>]*)\bdata-ais-form-id="([a-z0-9_-]+)"([^>]*)>#i',
            function ( $m ) {
                $form_id = sanitize_key( $m[2] );
                if ( ! self::get_config( $form_id ) || false !== strpos( $m[1] . $m[3], 'data-ais-form="1"' ) ) {
                    return $m[0];
                }
                // Wherever the form came from (page, popup, shared footer), it brings its script.
                self::enqueue_assets();
                $hidden = '<input type="hidden" name="ais_form_id" value="' . esc_attr( $form_id ) . '">'
                    . '<input type="hidden" name="ais_form_nonce" value="' . esc_attr( wp_create_nonce( 'ais_submit_form' ) ) . '">'
                    . '<input type="hidden" name="ais_rendered_at" value="' . esc_attr( time() ) . '">'
                    . ( 0 === strpos( $form_id, 'site-' ) ? '' : '<input type="hidden" name="ais_page_id" value="' . (int) ( $GLOBALS['ai_site_importer_rendering_page_id'] ?? 0 ?: get_queried_object_id() ) . '">' )
                    // Honeypot: invisible to humans, irresistible to bots.
                    . '<div class="ais-hp" aria-hidden="true"><label>Website<input type="text" name="ais_website" value="" tabindex="-1" autocomplete="off"></label></div>'
                    . '<div class="ais-form-status" role="status" aria-live="polite"></div>';
                // Without a method a script failure would put what was typed into the address bar.
                $method = preg_match( '#\smethod\s*=#i', $m[1] . $m[3] ) ? '' : ' method="post"';
                return '<form' . $m[1] . 'data-ais-form-id="' . esc_attr( $form_id ) . '"' . $m[3] . $method . ' data-ais-form="1">' . $hidden;
            },
            $content
        );
    }

    /** The second "ais_name" of a form becomes "ais_name_2". Choices that belong together keep their name. */
    public static function names( $html ) {
        $seen = array();
        return preg_replace_callback( '#<(input|select|textarea)\b[^>]*>#i', static function ( $m ) use ( &$seen ) {
            if ( ! preg_match( '#\sname="(ais_[a-z0-9_]+)"#i', $m[0], $n ) || preg_match( '#\stype="(?:radio|checkbox|hidden)"#i', $m[0] ) ) {
                return $m[0];
            }
            $k = $n[1];
            $seen[ $k ] = ( $seen[ $k ] ?? 0 ) + 1;
            return $seen[ $k ] > 1 ? str_replace( $n[0], ' name="' . $k . '_' . $seen[ $k ] . '"', $m[0] ) : $m[0];
        }, $html ) ?? $html;
    }

    /** Name of a field => the words of its label, wherever the design puts them. */
    private static function said( $html ) {
        $doc = new DOMDocument();
        $old = libxml_use_internal_errors( true );
        $doc->loadHTML( '<?xml encoding="UTF-8"><body>' . $html . '</body>' );
        libxml_clear_errors();
        libxml_use_internal_errors( $old );
        $x   = new DOMXPath( $doc );
        $out = array();
        foreach ( $x->query( '//input[@name]|//select[@name]|//textarea[@name]' ) as $f ) {
            $label = $x->query( 'ancestor::label[1]', $f )->item( 0 );
            if ( ! $label && $f->getAttribute( 'id' ) ) {
                foreach ( $x->query( '//label[@for]' ) as $l ) {
                    $label = $l->getAttribute( 'for' ) === $f->getAttribute( 'id' ) ? $l : $label;
                }
            }
            $text = '';
            foreach ( $label ? $x->query( './/text()[not(ancestor::select or ancestor::textarea)]', $label ) : array() as $t ) {
                $text .= ' ' . $t->nodeValue;
            }
            $text = trim( preg_replace( '/\s+/u', ' ', $text ), " \t:*" ) ?: trim( $f->getAttribute( 'aria-label' ) ?: $f->getAttribute( 'placeholder' ) );
            if ( '' !== $text ) {
                $out[ $f->getAttribute( 'name' ) ] = mb_substr( $text, 0, 80 );
            }
        }
        return $out;
    }

    /** Fields the owner added to a ready form, and the words of the labels, read from the saved page. */
    private static function with_page( $form_id, array $config ) {
        $page = absint( $_POST['ais_page_id'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification
        if ( ! $page || 'publish' !== get_post_status( $page ) ) {
            return $config;
        }
        $html = (string) get_post_field( 'post_content', $page );
        if ( false !== strpos( $html, 'data-ais-global' ) && class_exists( 'AI_Site_Importer_Globals' ) && preg_match_all( '#data-ais-global="(\d+)"#i', $html, $g ) ) {
            foreach ( array_unique( $g[1] ) as $id ) {
                $html .= (string) ( AI_Site_Importer_Globals::get( (int) $id )['html'] ?? '' );
            }
        }
        if ( ! preg_match( '#<form\b[^>]*\bdata-ais-form-id="' . preg_quote( $form_id, '#' ) . '"[^>]*>(.*?)</form\s*>#is', $html, $m ) ) {
            return $config;
        }
        $found = AI_Site_Importer_Site_Forms::fields( self::names( $m[1] ), true );
        if ( ! isset( $found['ais_email'] ) && isset( $config['fields']['ais_email'] ) && ! array_filter( $found, static fn( $f ) => in_array( $f['type'], array( 'email', 'tel' ), true ) ) ) {
            return $config; // Nothing to answer to: the ready form decides.
        }
        $said = self::said( self::names( $m[1] ) );
        foreach ( $found as $name => $f ) {
            $found[ $name ]['label'] = $said[ $name ] ?? ( $config['fields'][ $name ]['label'] ?? ucfirst( str_replace( '_', ' ', preg_replace( '/^ais_|_\d+$/', '', $name ) ) ) );
        }
        $found && $config['fields'] = $found;
        return $config;
    }

    /**
     * [ais_form id="contact"] - renders a default working form anywhere.
     *
     * @param array $atts
     * @return string
     */
    public static function shortcode( $atts ) {
        $atts    = shortcode_atts( array( 'id' => 'contact' ), $atts, 'ais_form' );
        $config  = self::get_config( $atts['id'] );
        if ( ! $config ) {
            return '';
        }
        $fields = '';
        foreach ( $config['fields'] as $name => $f ) {
            $req   = ! empty( $f['required'] ) ? ' required' : '';
            $label = esc_html( $f['label'] );
            if ( 'textarea' === $f['type'] ) {
                $fields .= '<label class="ais-sc__label">' . $label . '<textarea name="' . esc_attr( $name ) . '" rows="4"' . $req . '></textarea></label>';
            } else {
                $type    = 'email' === $f['type'] ? 'email' : 'text';
                $fields .= '<label class="ais-sc__label">' . $label . '<input type="' . $type . '" name="' . esc_attr( $name ) . '"' . $req . '></label>';
            }
        }
        $form = '<form class="ais-sc-form" data-ais-form-id="' . esc_attr( sanitize_key( $atts['id'] ) ) . '">'
            . $fields
            . '<button type="submit" class="ais-sc__btn">' . esc_html__( 'Send', 'ai-site-importer' ) . '</button>'
            . '</form>';
        return self::enhance_forms( $form );
    }

    /**
     * Enqueue the form behaviour + status styles only when the current
     * singular content actually contains a form.
     */
    public static function maybe_enqueue_assets() {
        if ( ! is_singular() ) {
            return;
        }
        $post = get_queried_object();
        if ( ! $post instanceof WP_Post ) {
            return;
        }
        $content = $post->post_content;
        $has_form = false !== strpos( $content, 'data-ais-form-id' ) || false !== has_shortcode( $content, 'ais_form' );
        if ( ! $has_form && false !== strpos( $content, 'data-ais-global' ) && class_exists( 'AI_Site_Importer_Globals' ) ) {
            // A form may live inside a global section referenced by this page.
            preg_match_all( '#data-ais-global="(\d+)"#i', $content, $m );
            foreach ( array_unique( array_map( 'absint', $m[1] ) ) as $gid ) {
                $g = AI_Site_Importer_Globals::get( $gid );
                if ( $g && false !== strpos( $g['html'], 'data-ais-form-id' ) ) {
                    $has_form = true;
                    break;
                }
            }
        }
        if ( $has_form ) {
            self::enqueue_assets();
        }
    }

    public static function enqueue_assets() {
        if ( wp_script_is( 'ais-forms', 'enqueued' ) || wp_script_is( 'ais-forms', 'done' ) ) {
            return;
        }
        wp_enqueue_style(
            'ais-forms',
            AI_SITE_IMPORTER_URL . 'assets/css/ais-forms.css',
            array(),
            AI_SITE_IMPORTER_VERSION
        );
        wp_enqueue_script(
            'ais-forms',
            AI_SITE_IMPORTER_URL . 'assets/js/ais-forms.js',
            array(),
            AI_SITE_IMPORTER_VERSION,
            true
        );
        wp_localize_script(
            'ais-forms',
            'AISForms',
            apply_filters(
                'ais_forms_strings',
                array(
                    'ajaxurl' => admin_url( 'admin-ajax.php' ),
                    'sending' => __( 'Sending...', 'ai-site-importer' ),
                    'error'   => __( 'Something went wrong. Please try again.', 'ai-site-importer' ),
                )
            )
        );
    }

    /* ======================================================================
       Submission
       ====================================================================== */

    public static function ajax_submit() {
        $result = self::process();
        $data   = array_diff_key( $result, array( 'ok' => 1 ) );
        if ( $result['ok'] ) {
            wp_send_json_success( $data );
        }
        wp_send_json_error( $data );
    }

    /** Validates, stores and emails one submission of the posted form. */
    public static function process() {
        $fail = function ( $message ) {
            return array( 'ok' => false, 'message' => $message );
        };
        $done = function ( $message ) {
            return array( 'ok' => true, 'message' => $message );
        };

        $nonce = isset( $_POST['ais_form_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['ais_form_nonce'] ) ) : '';
        if ( ! wp_verify_nonce( $nonce, 'ais_submit_form' ) ) {
            // A page served from a cache can carry an expired token; hand out a fresh one.
            return array( 'ok' => false, 'message' => __( 'Security check failed. Please reload the page and try again.', 'ai-site-importer' ), 'nonce' => wp_create_nonce( 'ais_submit_form' ) );
        }

        $form_id = isset( $_POST['ais_form_id'] ) ? sanitize_key( wp_unslash( $_POST['ais_form_id'] ) ) : '';
        $config  = self::get_config( $form_id );
        if ( ! $config ) {
            return $fail( __( 'Unknown form.', 'ai-site-importer' ) );
        }
        if ( 0 !== strpos( $form_id, 'site-' ) ) {
            $config = self::with_page( $form_id, $config );
        }

        // v8.3: per-IP rate limit (public endpoint -> entry-CPT spam / mail flood).
        $ip_key = 'ais_form_rl_' . md5( (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) );
        $hits   = (int) get_transient( $ip_key );
        if ( $hits >= (int) apply_filters( 'ais_form_rate_limit', 5 ) ) {
            return $fail( __( 'Too many submissions. Please try again in a few minutes.', 'ai-site-importer' ) );
        }
        set_transient( $ip_key, $hits + 1, 10 * MINUTE_IN_SECONDS );

        // A filled hidden box or an answer in under two seconds is a robot, most of the time. The message waits under Spam.
        $hp       = isset( $_POST['ais_website'] ) && is_string( $_POST['ais_website'] ) ? trim( wp_unslash( $_POST['ais_website'] ) ) : '';
        $rendered = isset( $_POST['ais_rendered_at'] ) ? absint( $_POST['ais_rendered_at'] ) : 0;
        $junk     = '' !== $hp || ( $rendered > 0 && ( time() - $rendered ) < 2 );

        $values = array();
        foreach ( $config['fields'] as $name => $f ) {
            $raw = isset( $_POST[ $name ] ) ? wp_unslash( $_POST[ $name ] ) : '';
            $val = is_string( $raw ) ? trim( $raw ) : '';
            if ( ! empty( $f['required'] ) && '' === $val ) {
                return $fail( sprintf( __( 'Please fill in: %s', 'ai-site-importer' ), $f['label'] ) );
            }
            if ( 'email' === $f['type'] && '' !== $val && ! is_email( $val ) ) {
                return $fail( __( 'Please enter a valid email address.', 'ai-site-importer' ) );
            }
            $val = ( 'textarea' === $f['type'] ) ? mb_substr( $val, 0, 5000 ) : mb_substr( $val, 0, 300 );
            $values[ $name ] = ( 'textarea' === $f['type'] ) ? sanitize_textarea_field( $val ) : sanitize_text_field( $val );
        }

        // The entries screen and Reply-To look for these two names.
        foreach ( $config['fields'] as $name => $f ) {
            if ( 'email' === $f['type'] && empty( $values['ais_email'] ) ) {
                $values['ais_email'] = $values[ $name ];
            }
            if ( 'name' === $name && empty( $values['ais_name'] ) ) {
                $values['ais_name'] = $values[ $name ];
            }
        }

        if ( ! $junk && AI_Site_Importer_Guard::on() ) {
            $junk = AI_Site_Importer_Guard::advert( implode( "\n", $values ) );
        }
        $labels = array();
        foreach ( $config['fields'] as $name => $f ) {
            $labels[ $name ] = array( 'label' => $f['label'], 'type' => $f['type'] );
        }
        $entry_id = AI_Site_Importer_Messages::keep( $form_id, $config['title'], $labels, $values, $junk, (string) wp_get_referer() );
        if ( ! $entry_id ) {
            return $fail( __( 'Could not save your message. Please try again later.', 'ai-site-importer' ) );
        }
        if ( $junk ) {
            return $done( $config['success'] ); // A robot learns nothing.
        }

        // Notify the admin.
        $admin_email = AI_Site_Importer_Mail::to();
        if ( $admin_email ) {
            $body    = array();
            $body[]  = sprintf( __( 'New submission via %s:', 'ai-site-importer' ), $config['title'] );
            $body[]  = '';
            foreach ( $config['fields'] as $name => $f ) {
                if ( '' === $values[ $name ] && empty( $f['required'] ) ) {
                    continue;
                }
                $body[] = $f['label'] . ': ' . $values[ $name ];
            }
            $body[] = '';
            $body[] = __( 'Page:', 'ai-site-importer' ) . ' ' . esc_url_raw( wp_get_referer() );
            $headers = array( 'Content-Type: text/plain; charset=UTF-8' );
            if ( ! empty( $values['ais_email'] ) && is_email( $values['ais_email'] ) ) {
                $reply_name = isset( $values['ais_name'] ) ? $values['ais_name'] : '';
                $headers[]  = 'Reply-To: ' . ( '' !== $reply_name ? $reply_name . ' ' : '' ) . '<' . $values['ais_email'] . '>';
            }
            wp_mail( $admin_email, $config['email_subject'], implode( "\n", $body ), $headers );
        }
        AI_Site_Importer_Mail::thank( $values['ais_email'] ?? '' );

        return $done( $config['success'] );
    }

    /* ======================================================================
       Entries admin screen
       ====================================================================== */

    public static function admin_menu() {
        add_submenu_page(
            'ai-site-importer',
            __( 'Messages', 'ai-site-importer' ),
            __( 'Messages', 'ai-site-importer' ) . ( ( $n = AI_Site_Importer_Messages::fresh() ) ? ' <span class="awaiting-mod smf-n">' . number_format_i18n( $n ) . '</span>' : '' ),
            'manage_options',
            'ai-site-form-entries',
            array( __CLASS__, 'render_entries_screen' )
        );
    }

    public static function render_entries_screen() {
        AI_Site_Importer_Messages::screen();
    }
}

endif;
