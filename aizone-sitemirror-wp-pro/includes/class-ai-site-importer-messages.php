<?php
/**
 * v15.18.0: messages from the forms on the website. Read, answer, put away.
 */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Messages {

    const FRESH = '_smwp_new'; // On a message nobody has looked at.
    const PAGE  = 'ai-site-form-entries';

    const JUNK  = 'smwp_junk'; // Status of a message that looks like a robot's.

    /** Keeps one message, whichever form it came from. */
    public static function keep( $form, $title, array $labels, array $values, $junk, $from ) {
        $lines = array();
        foreach ( $labels as $k => $f ) {
            if ( '' !== (string) ( $values[ $k ] ?? '' ) ) {
                $lines[] = $f['label'] . ': ' . $values[ $k ];
            }
        }
        // WordPress takes backslashes out of what it saves.
        $id = wp_insert_post( wp_slash( array( 'post_type' => AI_Site_Importer_Forms::ENTRY_CPT, 'post_title' => $title . ' - ' . current_time( 'Y-m-d H:i' ), 'post_content' => implode( "\n", $lines ) . "\n\nURL: " . esc_url_raw( (string) $from ), 'post_status' => $junk ? self::JUNK : 'publish' ) ), true );
        if ( is_wp_error( $id ) || ! $id ) {
            return 0;
        }
        update_post_meta( $id, '_ais_entry_form', sanitize_key( $form ) );
        update_post_meta( $id, '_ais_entry_title', wp_slash( $title ) );
        update_post_meta( $id, '_ais_entry_labels', wp_slash( $labels ) );
        update_post_meta( $id, '_ais_entry_data', wp_slash( $values ) );
        $junk || update_post_meta( $id, self::FRESH, 1 );
        return (int) $id;
    }

    public static function register() {
        add_action( 'init', static function () {
            register_post_status( self::JUNK, array( 'public' => false, 'internal' => true, 'exclude_from_search' => true, 'show_in_admin_all_list' => false ) );
        } );
        add_action( 'admin_post_smwp_messages', array( __CLASS__, 'post' ) );
        add_action( 'admin_post_smwp_messages_file', array( __CLASS__, 'file' ) );
    }

    /** How many are new. */
    public static function fresh() {
        static $n = null;
        if ( null === $n ) {
            global $wpdb;
            $n = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT m.post_id) FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = %s AND p.post_type = %s AND p.post_status = 'publish'", self::FRESH, AI_Site_Importer_Forms::ENTRY_CPT ) );
        }
        return $n;
    }

    public static function url( array $more = array() ) {
        return add_query_arg( array( 'page' => self::PAGE ) + $more, admin_url( 'admin.php' ) );
    }

    /** Form => number of messages, only forms that brought any. */
    private static function forms() {
        global $wpdb;
        $out = array();
        foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT m.meta_value AS f, COUNT(*) AS n FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = '_ais_entry_form' AND p.post_type = %s AND p.post_status = 'publish' GROUP BY m.meta_value ORDER BY n DESC", AI_Site_Importer_Forms::ENTRY_CPT ) ) as $r ) {
            $out[ $r->f ] = (int) $r->n;
        }
        return $out;
    }

    /** One message, ready to be shown. */
    private static function read( $p ) {
        $form   = (string) get_post_meta( $p->ID, '_ais_entry_form', true );
        $config = AI_Site_Importer_Forms::configs()[ $form ] ?? null;
        $labels = get_post_meta( $p->ID, '_ais_entry_labels', true );
        if ( is_array( $labels ) && $labels ) {
            $config = array( 'title' => (string) get_post_meta( $p->ID, '_ais_entry_title', true ), 'fields' => $labels );
        }
        $data   = get_post_meta( $p->ID, '_ais_entry_data', true );
        $data   = array_filter( is_array( $data ) ? $data : array(), static fn( $v ) => is_scalar( $v ) && '' !== trim( (string) $v ) );
        $out    = array( 'id' => $p->ID, 'form' => $config['title'] ?? $form, 'fresh' => (bool) get_post_meta( $p->ID, self::FRESH, true ), 'name' => (string) ( $data['ais_name'] ?? $data['name'] ?? $data['your-name'] ?? '' ), 'mail' => '', 'phone' => '', 'lines' => array(), 'time' => get_post_timestamp( $p ), 'from' => preg_match( '~^URL: (https?://\S+)$~m', $p->post_content, $m ) ? $m[1] : '' );
        foreach ( $config['fields'] ?? array() as $key => $f ) {
            if ( ! isset( $data[ $key ] ) ) {
                continue;
            }
            $v    = (string) $data[ $key ];
            $kind = $f['type'] ?? 'text';
            if ( ! $out['mail'] && is_email( $v ) ) {
                $out['mail'] = $v;
            } elseif ( ! $out['phone'] && ( 'tel' === $kind || preg_match( '/phone|mobile|whats/i', $key ) ) && preg_match( '/\d{6}/', preg_replace( '/\D/', '', $v ) ) ) {
                $out['phone'] = $v;
            } elseif ( $v !== $out['name'] ) {
                $out['lines'][] = array( $f['label'], $v );
            }
        }
        if ( ! $config || ! $data ) { // A form that is gone, or a message from an old version.
            $out['lines'] = array( array( '', trim( preg_replace( '~^URL: .*$~m', '', $p->post_content ) ) ) );
        }
        return $out;
    }

    private static function whatsapp( $phone ) {
        $n = AI_Site_Importer_Orders::digits( $phone );
        // 0300… in a shop of Pakistan is 92300…
        if ( '0' === ( $n[0] ?? '' ) && AI_Site_Importer_Shop::on() ) {
            $code = WC()->countries->get_country_calling_code( WC()->countries->get_base_country() );
            $n    = preg_replace( '/\D/', '', is_array( $code ) ? (string) reset( $code ) : (string) $code ) . ltrim( $n, '0' );
        }
        return '0' === ( $n[0] ?? '0' ) ? '' : $n;
    }

    public static function screen() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Not allowed.', 'ai-site-importer' ), '', array( 'response' => 403 ) );
        }
        if ( 'settings' === ( $_GET['view'] ?? '' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
            AI_Site_Importer_Mail::screen();
            return;
        }
        $junk  = 'spam' === ( $_GET['form'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification
        $bin   = 'bin' === ( $_GET['form'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification
        $form  = $bin || $junk ? '' : sanitize_key( wp_unslash( $_GET['form'] ?? '' ) );
        $word  = trim( sanitize_text_field( wp_unslash( $_GET['word'] ?? '' ) ) );
        $page  = max( 1, absint( $_GET['paged'] ?? 1 ) );
        $forms = self::forms();
        $q     = new WP_Query( array( 'post_type' => AI_Site_Importer_Forms::ENTRY_CPT, 'post_status' => $junk ? self::JUNK : ( $bin ? 'trash' : 'publish' ), 'posts_per_page' => 20, 'paged' => $page, 's' => $word, 'orderby' => array( 'date' => 'DESC', 'ID' => 'DESC' ) ) + ( $form ? array( 'meta_query' => array( array( 'key' => '_ais_entry_form', 'value' => $form ) ) ) : array() ) );
        $all   = AI_Site_Importer_Forms::configs();
        /* translators: %s: email address */
        AI_Site_Importer_Desk::open( __( 'Messages', 'ai-site-importer' ), sprintf( __( 'From the forms on your website. Each one is also sent to %s.', 'ai-site-importer' ), AI_Site_Importer_Mail::to() ) );
        self::told();
        AI_Site_Importer_Mail::trouble();
        self::old_junk();
        $many = wp_count_posts( AI_Site_Importer_Forms::ENTRY_CPT );
        $bins = (int) ( $many->trash ?? 0 );
        $bad  = (int) ( $many->{self::JUNK} ?? 0 );
        $tab  = static function ( $key, $name, $n, $on ) {
            echo '<a href="' . esc_url( self::url( $key ? array( 'form' => $key ) : array() ) ) . '"' . ( $on ? ' aria-current="page"' : '' ) . '>' . esc_html( $name ) . ' <i>' . esc_html( number_format_i18n( $n ) ) . '</i></a>';
        };
        echo '<div class="smf-top"><nav class="smf-tabs" aria-label="' . esc_attr__( 'Forms', 'ai-site-importer' ) . '">';
        $tab( '', __( 'All messages', 'ai-site-importer' ), array_sum( $forms ), ! $bin && ! $junk && ! $form );
        foreach ( count( $forms ) > 1 ? $forms : array() as $key => $n ) {
            $tab( $key, $all[ $key ]['title'] ?? self::name( $key ), $n, $form === $key );
        }
        ( $bad || $junk ) && $tab( 'spam', __( 'Spam', 'ai-site-importer' ), $bad, $junk );
        $bins && $tab( 'bin', __( 'In the bin', 'ai-site-importer' ), $bins, $bin );
        echo '</nav><form class="smf-find" method="get"><input type="hidden" name="page" value="' . esc_attr( self::PAGE ) . '"><input type="search" name="word" value="' . esc_attr( $word ) . '" placeholder="' . esc_attr__( 'Search in messages', 'ai-site-importer' ) . '" aria-label="' . esc_attr__( 'Search in messages', 'ai-site-importer' ) . '"></form><a class="button" href="' . esc_url( self::url( array( 'view' => 'settings' ) ) ) . '">' . esc_html__( 'Email settings', 'ai-site-importer' ) . '</a></div>';
        if ( $junk ) {
            echo '<p class="smf-note">' . esc_html__( 'These look like advertising from robots. No email was sent about them. After 30 days they are deleted.', 'ai-site-importer' ) . '</p>';
        }
        if ( ! $q->posts ) {
            echo '<div class="smf-none"><h2>' . esc_html( '' !== $word ? __( 'Nothing found.', 'ai-site-importer' ) : ( $junk ? __( 'No spam.', 'ai-site-importer' ) : ( $bin ? __( 'The bin is empty.', 'ai-site-importer' ) : __( 'No messages yet.', 'ai-site-importer' ) ) ) ) . '</h2>' . ( '' === $word && ! $bin && ! $junk ? '<p>' . esc_html__( 'They appear here when somebody fills in a form on your website. Send one yourself to see how it works.', 'ai-site-importer' ) . '</p>' : '' ) . '</div>';
        } else {
            echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="smf-mails"><input type="hidden" name="action" value="smwp_messages">';
            wp_nonce_field( 'smwp_messages' );
            echo '<div class="smf-many"><label><input type="checkbox" data-all> ' . esc_html__( 'Choose all', 'ai-site-importer' ) . '</label><button class="button" name="do" value="' . ( $junk ? 'good' : ( $bin ? 'back' : 'bin' ) ) . '" hidden>' . esc_html( $junk ? __( 'Not spam', 'ai-site-importer' ) : ( $bin ? __( 'Put back', 'ai-site-importer' ) : __( 'Move to the bin', 'ai-site-importer' ) ) ) . '</button>'
                . ( $bin || $junk ? '' : '<a class="button smf-end" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=smwp_messages_file&form=' . $form ), 'smwp_messages' ) ) . '">' . esc_html__( 'Download for Excel', 'ai-site-importer' ) . '</a>' ) . '</div>';
            $seen = array();
            foreach ( $q->posts as $p ) {
                $m      = self::read( $p );
                $seen[] = $m['fresh'] && ! $bin ? $m['id'] : 0;
                $who    = $m['name'] ?: ( $m['mail'] ?: ( $m['phone'] ?: $m['form'] ) );
                $wa     = $m['phone'] ? self::whatsapp( $m['phone'] ) : '';
                echo '<article class="smf-mail' . ( $m['fresh'] ? ' is-new' : '' ) . '"><input type="checkbox" name="ids[]" value="' . (int) $m['id'] . '" aria-label="' . esc_attr( $who ) . '"><div><header><h2>' . esc_html( $who ) . ( $m['fresh'] ? ' <em>' . esc_html__( 'New', 'ai-site-importer' ) . '</em>' : '' ) . '</h2><small>' . esc_html( implode( ' · ', array_filter( array( $m['form'], wp_date( get_option( 'date_format' ) . ', H:i', $m['time'] ), $m['name'] ? $m['mail'] : '', $m['phone'] !== $who ? $m['phone'] : '' ) ) ) ) . '</small></header>';
                foreach ( $m['lines'] as $l ) {
                    echo '<p>' . ( '' !== $l[0] ? '<b>' . esc_html( $l[0] ) . ':</b> ' : '' ) . nl2br( esc_html( $l[1] ) ) . '</p>';
                }
                echo '<div class="smf-line">' . ( $m['mail'] ? '<a class="button" href="' . esc_url( 'mailto:' . $m['mail'] . '?subject=' . rawurlencode( sprintf( /* translators: %s: name of the website */ __( 'Your message to %s', 'ai-site-importer' ), html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ) ) ) ) . '">' . esc_html__( 'Answer by email', 'ai-site-importer' ) . '</a>' : '' )
                    . ( $wa ? '<a class="button" target="_blank" rel="noopener" href="' . esc_url( 'https://wa.me/' . $wa ) . '">WhatsApp</a>' : '' ) . ( $m['phone'] ? '<a class="button" href="' . esc_url( 'tel:' . preg_replace( '/[^\d+]/', '', $m['phone'] ) ) . '">' . esc_html__( 'Call', 'ai-site-importer' ) . '</a>' : '' )
                    . ( $m['from'] ? '<a class="smf-link" target="_blank" rel="noopener" href="' . esc_url( $m['from'] ) . '">' . esc_html__( 'Sent from this page', 'ai-site-importer' ) . '</a>' : '' ) . '</div></div></article>';
            }
            echo '</form>';
            foreach ( array_filter( $seen ) as $id ) {
                delete_post_meta( $id, self::FRESH ); // Looked at now.
            }
            $links = paginate_links( array( 'base' => add_query_arg( 'paged', '%#%' ), 'format' => '', 'current' => $page, 'total' => max( 1, (int) $q->max_num_pages ), 'prev_text' => '‹', 'next_text' => '›' ) );
            echo $links ? '<nav class="smf-pages">' . $links . '</nav>' : ''; // phpcs:ignore WordPress.Security.EscapeOutput
        }
        AI_Site_Importer_Desk::close();
    }

    /** The name of a form that this plugin did not make. */
    private static function name( $key ) {
        $p = get_posts( array( 'post_type' => AI_Site_Importer_Forms::ENTRY_CPT, 'numberposts' => 1, 'meta_key' => '_ais_entry_form', 'meta_value' => $key ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
        return $p ? ( (string) get_post_meta( $p[0]->ID, '_ais_entry_title', true ) ?: $key ) : $key;
    }

    private static function old_junk() {
        foreach ( get_posts( array( 'post_type' => AI_Site_Importer_Forms::ENTRY_CPT, 'post_status' => self::JUNK, 'numberposts' => 100, 'fields' => 'ids', 'date_query' => array( array( 'before' => '30 days ago' ) ) ) ) as $id ) {
            wp_delete_post( $id, true );
        }
    }

    /** What the last press did, with the way back. */
    private static function told() {
        $n = absint( $_GET['done'] ?? 0 );
        if ( ! $n ) {
            return;
        }
        $undo = get_transient( 'smwp_messages_' . get_current_user_id() );
        echo '<div class="smf-say" role="status"><span>' . esc_html( ! empty( $_GET['back'] ) ? sprintf( /* translators: %d: number of messages */ _n( '%d message is back.', '%d messages are back.', $n, 'ai-site-importer' ), $n ) : sprintf( /* translators: %d: number of messages */ _n( '%d message moved to the bin.', '%d messages moved to the bin.', $n, 'ai-site-importer' ), $n ) ) . '</span>';
        if ( empty( $_GET['back'] ) && $undo ) {
            echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="smwp_messages"><input type="hidden" name="do" value="undo">';
            wp_nonce_field( 'smwp_messages' );
            echo '<button class="button">' . esc_html__( 'Undo', 'ai-site-importer' ) . '</button></form>';
        }
        echo '</div>';
    }

    private static function may() {
        check_admin_referer( 'smwp_messages' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Not allowed.', 'ai-site-importer' ), '', array( 'response' => 403 ) );
        }
    }

    public static function post() {
        self::may();
        $do   = sanitize_key( $_POST['do'] ?? '' );
        $key  = 'smwp_messages_' . get_current_user_id();
        $ids  = 'undo' === $do ? (array) get_transient( $key ) : array_map( 'absint', (array) ( $_POST['ids'] ?? array() ) );
        $done = array();
        foreach ( array_slice( array_filter( $ids ), 0, 200 ) as $id ) {
            if ( AI_Site_Importer_Forms::ENTRY_CPT !== get_post_type( $id ) ) {
                continue;
            }
            if ( 'bin' === $do && wp_trash_post( $id ) ) {
                $done[] = $id;
            } elseif ( 'good' === $do && self::JUNK === get_post_status( $id ) ) {
                wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) );
                update_post_meta( $id, self::FRESH, 1 );
                $done[] = $id;
            } elseif ( in_array( $do, array( 'back', 'undo' ), true ) && wp_untrash_post( $id ) ) {
                wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) );
                $done[] = $id;
            }
        }
        'bin' === $do && EMPTY_TRASH_DAYS ? set_transient( $key, $done, HOUR_IN_SECONDS ) : delete_transient( $key );
        wp_safe_redirect( self::url( array_filter( array( 'done' => count( $done ), 'back' => 'bin' === $do ? 0 : 1 ) ) ) );
        exit;
    }

    /** A table for Excel or a newsletter service. */
    public static function file() {
        self::may();
        $form = sanitize_key( $_GET['form'] ?? '' );
        $list = get_posts( array( 'post_type' => AI_Site_Importer_Forms::ENTRY_CPT, 'post_status' => 'publish', 'numberposts' => 5000 ) + ( $form ? array( 'meta_query' => array( array( 'key' => '_ais_entry_form', 'value' => $form ) ) ) : array() ) );
        nocache_headers();
        header( 'Content-Type: text/csv; charset=UTF-8' );
        header( 'Content-Disposition: attachment; filename="messages-' . wp_date( 'Y-m-d' ) . '.csv"' );
        $f = fopen( 'php://output', 'w' );
        fwrite( $f, "\xEF\xBB\xBF" );
        // A cell that starts like a formula is kept as text, so that opening the file runs nothing.
        $cell = static fn( $v ) => preg_match( '/^[=+\-@\t\r]/', (string) $v ) && ! preg_match( '/^\+?[\d\s()-]+$/', (string) $v ) ? "'" . $v : (string) $v;
        fputcsv( $f, array( __( 'Date', 'ai-site-importer' ), __( 'Form', 'ai-site-importer' ), __( 'Name', 'ai-site-importer' ), __( 'Email', 'ai-site-importer' ), __( 'Phone', 'ai-site-importer' ), __( 'Message', 'ai-site-importer' ) ), ',', '"', '' );
        foreach ( $list as $p ) {
            $m = self::read( $p );
            fputcsv( $f, array_map( $cell, array( wp_date( 'Y-m-d H:i', $m['time'] ), $m['form'], $m['name'], $m['mail'], $m['phone'], implode( "\n", array_map( static fn( $l ) => ( '' !== $l[0] ? $l[0] . ': ' : '' ) . $l[1], $m['lines'] ) ) ) ), ',', '"', '' );
        }
        fclose( $f );
        exit;
    }
}
