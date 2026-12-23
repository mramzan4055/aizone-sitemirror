<?php
/**
 * v15.19.0: emails and forms, set in one place (Messages > Email settings).
 *
 * Where messages go, how the website sends its emails, an answer to the
 * writer, the news about new customers, spam, and Contact Form 7.
 */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Mail {

    const OPTION = 'smwp_mail';
    const FAIL   = 'smwp_mail_fail';

    /** Mailboxes people use, so that nobody has to look up a server name. */
    public static function boxes() {
        return array(
            'gmail'     => array( 'Gmail', 'smtp.gmail.com', 587, 'tls' ),
            'hostinger' => array( 'Hostinger', 'smtp.hostinger.com', 465, 'ssl' ),
            'titan'     => array( 'Titan', 'smtp.titan.email', 465, 'ssl' ),
            'zoho'      => array( 'Zoho', 'smtp.zoho.com', 465, 'ssl' ),
            'outlook'   => array( 'Microsoft 365', 'smtp.office365.com', 587, 'tls' ),
            'other'     => array( __( 'Another one', 'ai-site-importer' ), '', 587, 'tls' ),
        );
    }

    public static function settings() {
        static $blog = 0, $set = null;
        if ( null === $set || get_current_blog_id() !== $blog || did_action( 'smwp_mail_saved' ) ) {
            $blog = get_current_blog_id();
            $set  = array_merge( array( 'to' => '', 'name' => '', 'way' => '', 'box' => 'gmail', 'host' => '', 'port' => 587, 'safe' => 'tls', 'user' => '', 'pass' => '', 'reply' => 0, 'words' => '', 'customer' => 0, 'guard' => 1, 'cf7' => 0 ), array_filter( (array) get_option( self::OPTION, array() ), static fn( $v ) => null !== $v ) );
        }
        return $set;
    }

    /** Messages of the forms go here. */
    public static function to() {
        $to = self::settings()['to'] ?: ( get_option( 'smwp_seo_settings', array() )['form_to'] ?? '' );
        return $to ?: (string) get_option( 'admin_email' );
    }

    public static function register() {
        add_action( 'admin_post_smwp_mail', array( __CLASS__, 'save' ) );
        add_action( 'wp_mail_failed', array( __CLASS__, 'failed' ) );
        add_action( 'wp_mail_succeeded', static function () {
            get_option( self::FAIL ) && delete_option( self::FAIL );
        } );
        $set = self::settings();
        if ( $set['name'] ) {
            add_filter( 'wp_mail_from_name', static fn( $n ) => 'WordPress' === $n ? $set['name'] : $n, 20 );
        }
        if ( 'smtp' === $set['way'] && ! self::other() ) {
            add_action( 'phpmailer_init', array( __CLASS__, 'through' ), 20 );
            // A mailbox sends only under its own name.
            add_filter( 'wp_mail_from', static fn( $from ) => is_email( $set['user'] ) ? $set['user'] : $from, 20 );
        }
        if ( $set['customer'] ) {
            add_action( 'woocommerce_created_customer', array( __CLASS__, 'customer' ), 20 );
        }
        add_action( 'wpcf7_submit', array( __CLASS__, 'cf7' ), 20, 2 );
        add_filter( 'the_content', array( __CLASS__, 'swap' ), 11 );
    }

    /* ---- Sending --------------------------------------------------------------------- */

    /** Another plugin already takes care of the emails. */
    public static function other() {
        foreach ( array( 'WPMS_PLUGIN_VER' => 'WP Mail SMTP', 'FLUENTMAIL' => 'FluentSMTP', 'POST_SMTP_VER' => 'Post SMTP', 'EASY_WP_SMTP_PLUGIN_VERSION' => 'Easy WP SMTP', 'SMTP_MAILER_VERSION' => 'SMTP Mailer' ) as $sign => $name ) {
            if ( defined( $sign ) ) {
                return $name;
            }
        }
        return '';
    }

    private static function hide( $text ) {
        if ( '' === $text || ! function_exists( 'openssl_encrypt' ) ) {
            return $text;
        }
        $iv = random_bytes( 16 );
        return 'x1:' . base64_encode( $iv . openssl_encrypt( $text, 'aes-256-cbc', hash( 'sha256', wp_salt( 'auth' ), true ), OPENSSL_RAW_DATA, $iv ) );
    }

    private static function show( $text ) {
        if ( 0 !== strpos( (string) $text, 'x1:' ) ) {
            return (string) $text;
        }
        $raw = base64_decode( substr( $text, 3 ), true );
        return function_exists( 'openssl_decrypt' ) && strlen( (string) $raw ) > 16 ? (string) openssl_decrypt( substr( $raw, 16 ), 'aes-256-cbc', hash( 'sha256', wp_salt( 'auth' ), true ), OPENSSL_RAW_DATA, substr( $raw, 0, 16 ) ) : '';
    }

    public static function through( $mailer ) {
        $set = self::settings();
        $mailer->isSMTP();
        $mailer->Host        = $set['host'];
        $mailer->Port        = (int) $set['port'];
        $mailer->SMTPSecure  = 'none' === $set['safe'] ? '' : $set['safe'];
        $mailer->SMTPAutoTLS = 'none' !== $set['safe'];
        $mailer->SMTPAuth    = '' !== $set['user'];
        $mailer->Username    = $set['user'];
        $mailer->Password    = self::show( $set['pass'] );
        $mailer->Timeout     = 15;
        $mailer->getSMTPInstance()->Timelimit = 20; // A server that never answers must not hold up an order.
    }

    public static function failed( $error ) {
        update_option( self::FAIL, array( 'time' => time(), 'why' => self::plain( $error->get_error_message() ), 'raw' => mb_substr( wp_strip_all_tags( $error->get_error_message() ), 0, 200 ) ), false );
    }

    /** What went wrong, in words that say what to do. */
    private static function plain( $m ) {
        if ( preg_match( '/authenticat|535|credentials|password/i', $m ) ) {
            return __( 'The mailbox did not accept the user name or the password. Gmail wants an “app password”, not your normal one.', 'ai-site-importer' );
        }
        if ( preg_match( '/connect|timed? ?out|refused|network/i', $m ) ) {
            return __( 'The mail server did not answer. Look at the server name and the port. Some hosts close these ports: then ask your host.', 'ai-site-importer' );
        }
        if ( preg_match( '/instantiate|mail function/i', $m ) ) {
            return __( 'Your host does not send emails by itself. Choose “Through my mailbox” below.', 'ai-site-importer' );
        }
        return __( 'The email could not be sent.', 'ai-site-importer' ) . ' ' . mb_substr( wp_strip_all_tags( $m ), 0, 160 );
    }

    /** An answer to somebody who filled in a form: once a day for one address, and never with the words of the writer. */
    public static function thank( $mail ) {
        $set = self::settings();
        $key = 'smwp_t_' . substr( md5( strtolower( (string) $mail ) ), 0, 24 );
        if ( ! $set['reply'] || ! is_email( $mail ) || get_transient( $key ) ) {
            return;
        }
        set_transient( $key, 1, DAY_IN_SECONDS );
        $site = html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' );
        /* translators: %s: name of the website */
        wp_mail( $mail, sprintf( __( 'We have your message – %s', 'ai-site-importer' ), $site ), ( $set['words'] ?: self::words() ) . "\n\n" . $site . "\n" . home_url( '/' ), array( 'Content-Type: text/plain; charset=UTF-8', 'Reply-To: <' . self::to() . '>' ) );
    }

    public static function words() {
        return __( "Thank you for writing to us.\n\nWe have your message and will answer as soon as we can.", 'ai-site-importer' );
    }

    /** The owner hears about a new customer. */
    public static function customer( $id ) {
        $u = get_userdata( $id );
        if ( ! $u ) {
            return;
        }
        $name = trim( $u->first_name . ' ' . $u->last_name );
        /* translators: %s: name of the website */
        wp_mail( self::to(), sprintf( __( 'A new customer made an account – %s', 'ai-site-importer' ), html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ) ), ( $name ? __( 'Name', 'ai-site-importer' ) . ': ' . $name . "\n" : '' ) . __( 'Email', 'ai-site-importer' ) . ': ' . $u->user_email . "\n\n" . __( 'All customers:', 'ai-site-importer' ) . ' ' . admin_url( 'users.php?role=customer' ), array( 'Content-Type: text/plain; charset=UTF-8' ) );
    }

    /* ---- Contact Form 7 -------------------------------------------------------------- */

    /** Its messages are kept with the others. Contact Form 7 itself only sends them by email. */
    public static function cf7( $form, $result ) {
        $status = $result['status'] ?? '';
        $sent   = class_exists( 'WPCF7_Submission' ) ? WPCF7_Submission::get_instance() : null;
        if ( ! $sent || ! in_array( $status, array( 'mail_sent', 'mail_failed', 'spam' ), true ) || ! empty( $result['demo_mode'] ) ) {
            return;
        }
        $data = array(); $labels = array(); $text = (string) $form->prop( 'form' );
        foreach ( $form->scan_form_tags() as $tag ) {
            $v = '' === (string) $tag->name ? null : $sent->get_posted_data( $tag->name );
            if ( null === $v || in_array( $tag->basetype, array( 'submit', 'acceptance', 'quiz', 'file', 'hidden' ), true ) ) {
                continue;
            }
            $v = trim( is_array( $v ) ? implode( ', ', array_filter( $v, 'is_scalar' ) ) : (string) $v );
            if ( '' === $v ) {
                continue;
            }
            $data[ $tag->name ]   = 'textarea' === $tag->basetype ? sanitize_textarea_field( $v ) : sanitize_text_field( $v );
            $label                = preg_match( '~([^<>\[\]\n]{2,60})(?:<br\s*/?>)?\s*(?:<span[^>]*>\s*)?\[' . preg_quote( $tag->type, '~' ) . '\s+' . preg_quote( $tag->name, '~' ) . '\b~i', $text, $m ) ? trim( preg_replace( '/\s*\([^)]*\)\s*$/', '', $m[1] ), " \t:*" ) : '';
            $labels[ $tag->name ] = array( 'label' => $label ?: ucfirst( str_replace( array( '-', '_' ), ' ', preg_replace( '/^your-/', '', $tag->name ) ) ), 'type' => $tag->basetype );
        }
        if ( $data ) {
            AI_Site_Importer_Messages::keep( 'cf7-' . (int) $form->id(), $form->title(), $labels, $data, 'spam' === $status, (string) $sent->get_meta( 'url' ) );
        }
    }

    /** The contact form of the pages can be one made with Contact Form 7. */
    public static function swap( $content ) {
        $id = (int) self::settings()['cf7'];
        if ( ! $id || false === strpos( $content, 'data-ais-form-id="contact"' ) || ! function_exists( 'wpcf7_contact_form' ) || AI_Site_Importer_Access::canvas() || ! wpcf7_contact_form( $id ) ) {
            return $content;
        }
        wp_enqueue_style( 'ais-forms', AI_SITE_IMPORTER_URL . 'assets/css/ais-forms.css', array(), AI_SITE_IMPORTER_VERSION );
        return preg_replace_callback( '#<form\b([^>]*)\bdata-ais-form-id="contact"[^>]*>.*?</form\s*>#is', static fn( $m ) => '<div class="smwp-cf7 ' . esc_attr( preg_match( '#class="([^"]*)"#', $m[1], $c ) ? $c[1] : '' ) . '">' . self::button( do_shortcode( '[contact-form-7 id="' . $id . '"]' ) ) . '</div>', $content ) ?? $content;
    }

    /** Its send button becomes a real button, so it wears the design's own style. */
    private static function button( $html ) {
        return preg_replace_callback( '#<input\b[^>]*\btype="submit"[^>]*>#i', static fn( $m ) => '<button type="submit" class="wpcf7-form-control wpcf7-submit">' . ( preg_match( '#\bvalue="([^"]*)"#i', $m[0], $v ) ? $v[1] : esc_html__( 'Send', 'ai-site-importer' ) ) . '</button>', $html ) ?? $html;
    }

    /* ---- The screen ------------------------------------------------------------------ */

    public static function save() {
        check_admin_referer( 'smwp_mail' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Not allowed.', 'ai-site-importer' ), '', array( 'response' => 403 ) );
        }
        $w    = static fn( $k ) => is_string( $_POST[ $k ] ?? null ) ? trim( sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) ) : '';
        $set  = self::settings();
        $box  = isset( self::boxes()[ $w( 'box' ) ] ) ? $w( 'box' ) : 'other';
        $b    = self::boxes()[ $box ];
        $pass = is_string( $_POST['pass'] ?? null ) ? trim( (string) wp_unslash( $_POST['pass'] ) ) : '';
        $new  = array(
            'to' => sanitize_email( $w( 'to' ) ), 'name' => mb_substr( $w( 'name' ), 0, 80 ), 'way' => 'smtp' === $w( 'way' ) ? 'smtp' : '', 'box' => $box,
            'host' => 'other' === $box ? strtolower( preg_replace( '/[^a-z0-9.\-]/i', '', $w( 'host' ) ) ) : $b[1], 'port' => 'other' === $box ? max( 1, min( 65535, absint( $w( 'port' ) ) ?: 587 ) ) : $b[2], 'safe' => 'other' === $box ? ( in_array( $w( 'safe' ), array( 'tls', 'ssl', 'none' ), true ) ? $w( 'safe' ) : 'tls' ) : $b[3],
            'user' => mb_substr( $w( 'user' ), 0, 190 ),
            // Google shows its app password in four groups with spaces.
            'pass' => '' === $pass ? $set['pass'] : self::hide( 'gmail' === $box ? str_replace( ' ', '', $pass ) : $pass ),
            'reply' => empty( $_POST['reply'] ) ? 0 : 1, 'words' => mb_substr( sanitize_textarea_field( wp_unslash( is_string( $_POST['words'] ?? null ) ? $_POST['words'] : '' ) ), 0, 2000 ),
            'customer' => empty( $_POST['customer'] ) ? 0 : 1, 'guard' => empty( $_POST['guard'] ) ? 0 : 1, 'cf7' => absint( $_POST['cf7'] ?? 0 ),
        );
        if ( $new['words'] === self::words() ) {
            $new['words'] = '';
        }
        update_option( self::OPTION, $new );
        do_action( 'smwp_mail_saved' );
        if ( AI_Site_Importer_Shop::on() && isset( $_POST['shop'] ) ) {
            $mail = WC()->mailer()->get_emails()['WC_Email_Customer_New_Account'] ?? null;
            $mail && $mail->update_option( 'enabled', empty( $_POST['welcome'] ) ? 'no' : 'yes' );
        }
        $say = 'saved';
        if ( isset( $_POST['test'] ) ) {
            remove_all_actions( 'phpmailer_init', 20 );
            if ( 'smtp' === $new['way'] && ! self::other() ) {
                add_action( 'phpmailer_init', array( __CLASS__, 'through' ), 20 );
                add_filter( 'wp_mail_from', static fn( $from ) => is_email( $new['user'] ) ? $new['user'] : $from, 21 );
            }
            /* translators: %s: name of the website */
            $say = wp_mail( self::to(), sprintf( __( 'Test email from %s', 'ai-site-importer' ), html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ) ), __( 'It works. Your website can send emails.', 'ai-site-importer' ) ) ? 'sent' : 'fail';
        }
        AI_Site_Importer_Sections::fresh();
        wp_safe_redirect( AI_Site_Importer_Messages::url( array( 'view' => 'settings', 'say' => $say ) ) );
        exit;
    }

    /** Red card when the last email did not leave. */
    public static function trouble( $link = true ) {
        $f = get_option( self::FAIL );
        if ( is_array( $f ) && ! empty( $f['why'] ) ) {
            echo '<div class="smf-say smf-bad" role="alert"><span><b>' . esc_html( sprintf( /* translators: %s: date and time */ __( 'An email could not be sent (%s).', 'ai-site-importer' ), wp_date( get_option( 'date_format' ) . ', H:i', (int) $f['time'] ) ) ) . '</b> ' . esc_html( $f['why'] ) . '</span>' . ( $link ? '<a class="button" href="' . esc_url( AI_Site_Importer_Messages::url( array( 'view' => 'settings' ) ) ) . '">' . esc_html__( 'Repair it', 'ai-site-importer' ) . '</a>' : '' ) . '</div>';
        }
    }

    public static function screen() {
        $set  = self::settings();
        $say  = sanitize_key( $_GET['say'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification
        $f    = static function ( $id, $label, $input, $hint = '' ) {
            echo '<div class="smf-f"><label for="smm-' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>' . $input . ( $hint ? '<small>' . wp_kses( $hint, array( 'a' => array( 'href' => array(), 'target' => array(), 'rel' => array() ) ) ) . '</small>' : '' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
        };
        $in   = static fn( $id, $value, $more = '' ) => '<input id="smm-' . esc_attr( $id ) . '" name="' . esc_attr( $id ) . '" value="' . esc_attr( $value ) . '" ' . $more . '>';
        $tick = static function ( $id, $on, $label, $hint ) {
            echo '<label class="smf-tick"><input type="checkbox" name="' . esc_attr( $id ) . '" value="1"' . checked( (bool) $on, true, false ) . '><span><b>' . esc_html( $label ) . '</b><small>' . esc_html( $hint ) . '</small></span></label>';
        };
        AI_Site_Importer_Desk::open( __( 'Email settings', 'ai-site-importer' ), __( 'Where messages go, how your website sends its emails, and how robots stay out.', 'ai-site-importer' ) );
        echo '<p><a href="' . esc_url( AI_Site_Importer_Messages::url() ) . '">‹ ' . esc_html__( 'Messages', 'ai-site-importer' ) . '</a></p>';
        if ( 'saved' === $say || 'sent' === $say ) {
            /* translators: %s: email address */
            echo '<div class="smf-say" role="status"><span>' . esc_html( 'sent' === $say ? sprintf( __( 'Saved, and a test email is on its way to %s. Look in the inbox, and in the spam folder too.', 'ai-site-importer' ), self::to() ) : __( 'Saved.', 'ai-site-importer' ) ) . '</span></div>';
        }
        self::trouble( false );
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="smf-set"><input type="hidden" name="action" value="smwp_mail">';
        wp_nonce_field( 'smwp_mail' );
        echo '<div class="importer-card"><h2>' . esc_html__( 'Your address', 'ai-site-importer' ) . '</h2>';
        $f( 'to', __( 'Messages from your website go to', 'ai-site-importer' ), $in( 'to', self::settings()['to'] ?: ( get_option( 'smwp_seo_settings', array() )['form_to'] ?? '' ), 'type="email" placeholder="' . esc_attr( get_option( 'admin_email' ) ) . '"' ) );
        $f( 'name', __( 'Emails come from', 'ai-site-importer' ), $in( 'name', $set['name'], 'type="text" placeholder="' . esc_attr( get_bloginfo( 'name' ) ) . '"' ), __( 'The name people see in their inbox.', 'ai-site-importer' ) );
        echo '</div><div class="importer-card"><h2>' . esc_html__( 'How emails leave your website', 'ai-site-importer' ) . '</h2>';
        if ( self::other() ) {
            /* translators: %s: name of a plugin */
            echo '<p>' . esc_html( sprintf( __( '%s takes care of this. Nothing to do here.', 'ai-site-importer' ), self::other() ) ) . '</p><input type="hidden" name="way" value="' . esc_attr( $set['way'] ) . '"><input type="hidden" name="box" value="' . esc_attr( $set['box'] ) . '"><input type="hidden" name="host" value="' . esc_attr( $set['host'] ) . '"><input type="hidden" name="port" value="' . esc_attr( $set['port'] ) . '"><input type="hidden" name="safe" value="' . esc_attr( $set['safe'] ) . '"><input type="hidden" name="user" value="' . esc_attr( $set['user'] ) . '">';
        } else {
            echo '<div class="smf-pick" role="radiogroup" aria-label="' . esc_attr__( 'How emails leave your website', 'ai-site-importer' ) . '"><label><input type="radio" name="way" value=""' . checked( $set['way'], '', false ) . '><span><b>' . esc_html__( 'By itself', 'ai-site-importer' ) . '</b><small>' . esc_html__( 'Your host sends them. Simple, but on many hosts they end in the spam folder.', 'ai-site-importer' ) . '</small></span></label><label><input type="radio" name="way" value="smtp"' . checked( $set['way'], 'smtp', false ) . '><span><b>' . esc_html__( 'Through my mailbox', 'ai-site-importer' ) . '</b><small>' . esc_html__( 'Gmail or the mailbox of your domain. Emails arrive much more surely.', 'ai-site-importer' ) . '</small></span></label></div><div data-if="way=smtp">';
            $o = '';
            foreach ( self::boxes() as $k => $b ) {
                $o .= '<option value="' . esc_attr( $k ) . '"' . selected( $set['box'], $k, false ) . '>' . esc_html( $b[0] ) . '</option>';
            }
            $f( 'box', __( 'Which mailbox', 'ai-site-importer' ), '<select id="smm-box" name="box">' . $o . '</select>' );
            echo '<div data-if="box=other" class="smf-three">';
            $f( 'host', __( 'Mail server', 'ai-site-importer' ), $in( 'host', $set['host'], 'type="text" placeholder="mail.yourdomain.com" autocapitalize="off" spellcheck="false"' ) );
            $f( 'port', __( 'Port', 'ai-site-importer' ), $in( 'port', $set['port'], 'type="number" min="1" max="65535" inputmode="numeric"' ) );
            $f( 'safe', __( 'Security', 'ai-site-importer' ), '<select id="smm-safe" name="safe"><option value="tls"' . selected( $set['safe'], 'tls', false ) . '>TLS (587)</option><option value="ssl"' . selected( $set['safe'], 'ssl', false ) . '>SSL (465)</option><option value="none"' . selected( $set['safe'], 'none', false ) . '>' . esc_html__( 'None', 'ai-site-importer' ) . '</option></select>' );
            echo '</div>';
            $f( 'user', __( 'Email address of the mailbox', 'ai-site-importer' ), $in( 'user', $set['user'], 'type="text" inputmode="email" autocomplete="off" autocapitalize="off" spellcheck="false" placeholder="shop@yourdomain.com"' ) );
            $f( 'pass', __( 'Its password', 'ai-site-importer' ), $in( 'pass', '', 'type="password" autocomplete="new-password" placeholder="' . esc_attr( $set['pass'] ? __( 'Saved. Write a new one to change it.', 'ai-site-importer' ) : '' ) . '"' ), '<a href="https://myaccount.google.com/apppasswords" target="_blank" rel="noopener">' . esc_html__( 'Gmail: make an app password here', 'ai-site-importer' ) . '</a>. ' . esc_html__( 'Your normal Gmail password does not work.', 'ai-site-importer' ) );
            echo '</div>';
        }
        echo '</div><div class="importer-card"><h2>' . esc_html__( 'Which emails', 'ai-site-importer' ) . '</h2>';
        $tick( 'reply', $set['reply'], __( 'Thank people who write to you', 'ai-site-importer' ), __( 'They get a short email at once, so they know that their message arrived.', 'ai-site-importer' ) );
        echo '<div data-if="reply" class="smf-in">';
        $f( 'words', __( 'What it says', 'ai-site-importer' ), '<textarea id="smm-words" name="words" rows="4">' . esc_textarea( $set['words'] ?: self::words() ) . '</textarea>', __( 'The name of your website is added below.', 'ai-site-importer' ) );
        echo '</div>';
        if ( AI_Site_Importer_Shop::on() ) {
            $w = (array) get_option( 'woocommerce_customer_new_account_settings', array() );
            echo '<input type="hidden" name="shop" value="1">';
            $tick( 'welcome', 'no' !== ( $w['enabled'] ?? 'yes' ), __( 'Welcome a new customer', 'ai-site-importer' ), __( 'Sent when somebody makes an account, with the link to the account.', 'ai-site-importer' ) );
            $tick( 'customer', $set['customer'], __( 'Tell me about a new customer', 'ai-site-importer' ), __( 'You get an email when somebody makes an account.', 'ai-site-importer' ) );
            echo '<p class="smf-note"><a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=email' ) ) . '">' . esc_html__( 'Emails about orders are under WooCommerce, Emails', 'ai-site-importer' ) . '</a></p>';
        }
        echo '</div><div class="importer-card"><h2>' . esc_html__( 'Forms', 'ai-site-importer' ) . '</h2>';
        $tick( 'guard', $set['guard'], __( 'Keep robots out', 'ai-site-importer' ), __( 'Watches forms, new accounts, reviews and the log-in. People notice nothing. Doubtful messages wait under Spam, nothing is lost.', 'ai-site-importer' ) );
        $forms = function_exists( 'wpcf7_contact_form' ) ? get_posts( array( 'post_type' => 'wpcf7_contact_form', 'numberposts' => 100, 'orderby' => 'title', 'order' => 'ASC' ) ) : array();
        if ( $forms ) {
            $o = '<option value="0">' . esc_html__( 'The form of the design', 'ai-site-importer' ) . '</option>';
            foreach ( $forms as $p ) {
                $o .= '<option value="' . (int) $p->ID . '"' . selected( (int) $set['cf7'], $p->ID, false ) . '>Contact Form 7: ' . esc_html( $p->post_title ) . '</option>';
            }
            $f( 'cf7', __( 'Contact form on your pages', 'ai-site-importer' ), '<select id="smm-cf7" name="cf7">' . $o . '</select>', esc_html__( 'Messages from Contact Form 7 are kept under Messages too, whichever you choose.', 'ai-site-importer' ) );
        }
        echo '</div><div class="smf-line smf-save"><button class="button button-primary button-hero">' . esc_html__( 'Save', 'ai-site-importer' ) . '</button><button class="button button-hero" name="test" value="1">' . esc_html__( 'Save and send me a test', 'ai-site-importer' ) . '</button></div></form>';
        AI_Site_Importer_Desk::close();
    }
}
