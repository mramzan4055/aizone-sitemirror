<?php
/**
 * Safe editing (v15.6.0): automatic drafts, the editing lock and the check
 * that stops one save from silently replacing another.
 *
 * Drafts are private to one user and one page and never touch the live page.
 * They sit in their own options (not autoloaded) instead of posts or post
 * meta: public pages never load them, and saving one every few seconds does
 * not make cache or SEO plugins react.
 */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Drafts {

    const INDEX     = 'smwp_drafts';
    const LAST_SAVE = '_smwp_last_save';
    const LOCK_TTL  = 150;
    const KEEP_DAYS = 30;

    public static function register() {
        foreach ( array( 'open', 'beat', 'release', 'draft', 'draft_get', 'draft_drop', 'session', 'guide' ) as $name ) {
            add_action( 'wp_ajax_smwp_edit_' . $name, AI_Site_Importer_Trouble::safe( array( __CLASS__, 'ajax_' . $name ), 'wp_ajax_smwp_edit_' . $name ) );
        }
        add_action( 'wp_scheduled_delete', array( __CLASS__, 'clean_up' ) );
        add_action( 'deleted_post', array( __CLASS__, 'forget_page' ) );
    }

    /* ---- Small helpers ------------------------------------------------ */

    /** Checks the request and returns the page id, or ends with an error. */
    private static function page() {
        check_ajax_referer( 'ai_site_editor_save', 'nonce' );
        $post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
        if ( ! AI_Site_Importer_Access::full() || ! $post_id || ! current_user_can( 'edit_post', $post_id )
            || ! in_array( get_post_type( $post_id ), array( 'page', 'post' ), true ) ) {
            wp_send_json_error( array( 'code' => 'forbidden', 'message' => __( 'You cannot edit this page.', 'ai-site-importer' ) ), 403 );
        }
        return $post_id;
    }

    /** One open editor window. */
    private static function sid() {
        $sid = isset( $_POST['sid'] ) ? wp_unslash( $_POST['sid'] ) : '';
        return is_string( $sid ) && preg_match( '/^[a-z0-9]{8,40}$/', $sid ) ? $sid : '';
    }

    private static function name_of( $user_id ) {
        $user = get_userdata( $user_id );
        return $user ? $user->display_name : __( 'Someone', 'ai-site-importer' );
    }

    /** Fingerprint of what is stored for the page now. */
    public static function token( $post_id ) {
        clean_post_cache( $post_id );
        $post = get_post( $post_id );
        return md5( ( $post ? $post->post_content : '' ) . '|' . get_post_meta( $post_id, '_ai_site_importer_responsive_css', true ) );
    }

    /** Fresh keys for the editor, also after logging in again. */
    public static function nonces() {
        return array(
            'save'  => wp_create_nonce( 'ai_site_editor_save' ),
            'admin' => wp_create_nonce( 'ai_site_importer_admin' ),
        );
    }

    /* ---- Lock --------------------------------------------------------- */

    /** Who else has the page open, or null. */
    private static function holder( $post_id, $sid ) {
        $lock = get_transient( 'smwp_lock_' . $post_id );
        if ( is_array( $lock ) && ! empty( $lock['sid'] ) && $lock['sid'] !== $sid ) {
            $me = (int) $lock['user'] === get_current_user_id();
            return array( 'name' => self::name_of( $lock['user'] ), 'self' => $me, 'where' => 'here' );
        }
        // WordPress's own editor keeps its own lock on the same page.
        if ( ! function_exists( 'wp_check_post_lock' ) ) {
            require_once ABSPATH . 'wp-admin/includes/post.php';
        }
        $other = wp_check_post_lock( $post_id );
        return $other ? array( 'name' => self::name_of( $other ), 'self' => false, 'where' => 'wordpress' ) : null;
    }

    private static function take( $post_id, $sid ) {
        set_transient( 'smwp_lock_' . $post_id, array( 'user' => get_current_user_id(), 'sid' => $sid ), self::LOCK_TTL );
        wp_set_post_lock( $post_id );
    }

    /** The editor has loaded: lock, fingerprint and any draft, in one answer. */
    public static function ajax_open() {
        $post_id = self::page();
        $sid     = self::sid();
        $holder  = self::holder( $post_id, $sid );
        if ( $holder && empty( $_POST['take'] ) ) {
            $lock = $holder;
        } else {
            $lock = null;
            self::take( $post_id, $sid );
        }
        $draft = self::read( $post_id );
        $last  = self::last_save( $post_id );
        if ( $draft && self::is_saved( $draft, $last ) ) {
            self::drop( $post_id );
            $draft = null;
        }
        wp_send_json_success( array(
            'token' => self::token( $post_id ),
            'lock'  => $lock,
            'draft' => $draft ? array( 't' => $draft['t'], 'sid' => $draft['sid'], 'seq' => $draft['seq'] ) : null,
            'last'  => $last ? array( 'sid' => $last['sid'], 'seq' => $last['seq'], 'from' => (string) ( $last['from'] ?? '' ), 'time' => $last['time'] * 1000, 'name' => self::name_of( $last['user'] ) ) : null,
        ) );
    }

    /** "Still here": keeps the lock, or reports who took the page over. */
    public static function ajax_beat() {
        $post_id = self::page();
        $sid     = self::sid();
        $holder  = self::holder( $post_id, $sid );
        $out     = array( 'lost' => $holder );
        if ( ! $holder ) {
            self::take( $post_id, $sid );
        }
        // Halfway through its life a key still works, but is due for renewal.
        if ( 2 === wp_verify_nonce( isset( $_POST['nonce'] ) ? sanitize_key( $_POST['nonce'] ) : '', 'ai_site_editor_save' ) ) {
            $out['nonces'] = self::nonces();
        }
        wp_send_json_success( $out );
    }

    public static function ajax_release() {
        $post_id = self::page();
        $lock    = get_transient( 'smwp_lock_' . $post_id );
        if ( is_array( $lock ) && $lock['sid'] === self::sid() ) {
            delete_transient( 'smwp_lock_' . $post_id );
            $wp = explode( ':', (string) get_post_meta( $post_id, '_edit_lock', true ) );
            if ( isset( $wp[1] ) && (int) $wp[1] === get_current_user_id() ) {
                delete_post_meta( $post_id, '_edit_lock' );
            }
        }
        wp_send_json_success();
    }

    /**
     * New keys after the login ran out. Needs no key itself: it changes
     * nothing, and another website cannot read the answer.
     */
    public static function ajax_session() {
        if ( ! AI_Site_Importer_Access::full() ) {
            wp_send_json_error( array( 'code' => 'forbidden' ), 403 );
        }
        wp_send_json_success( array( 'nonces' => self::nonces() ) );
    }

    /* ---- Saving ------------------------------------------------------- */

    /** @return array|null sid, seq, user, time, token */
    private static function last_save( $post_id ) {
        $last = get_post_meta( $post_id, self::LAST_SAVE, true );
        return is_array( $last ) && isset( $last['sid'], $last['seq'], $last['user'], $last['time'], $last['token'] ) ? $last : null;
    }

    /** A draft that a later save from the same window already contains. */
    private static function is_saved( $draft, $last ) {
        if ( ! $last ) {
            return false;
        }
        $from = explode( ':', (string) ( $last['from'] ?? '' ) );
        return ( '' !== $last['sid'] && $last['sid'] === $draft['sid'] && (int) $draft['seq'] <= (int) $last['seq'] )
            || ( isset( $from[1] ) && $from[0] === $draft['sid'] && (int) $draft['seq'] <= (int) $from[1] );
    }

    /**
     * Before a save: is somebody else editing, or was the page saved elsewhere
     * after this window opened it? Older callers send no fingerprint and are
     * not stopped.
     */
    public static function guard( $post_id ) {
        $sid = self::sid();
        if ( '' === $sid ) {
            return;
        }
        $holder = self::holder( $post_id, $sid );
        if ( $holder ) {
            wp_send_json_error( array( 'code' => 'locked', 'lock' => $holder, 'message' => __( 'Someone else is editing this page now.', 'ai-site-importer' ) ) );
        }
        self::take( $post_id, $sid );
        $token = isset( $_POST['token'] ) ? sanitize_key( $_POST['token'] ) : '';
        $now   = self::token( $post_id );
        if ( '' === $token || $token === $now ) {
            return;
        }
        $last = self::last_save( $post_id );
        // Our own earlier save got through although its answer was lost.
        if ( $last && $last['sid'] === $sid && $last['token'] === $now ) {
            return;
        }
        if ( ! empty( $_POST['force'] ) ) {
            // What is about to be replaced stays available in Version history.
            if ( class_exists( 'AI_Site_Importer_History' ) ) {
                AI_Site_Importer_History::snapshot( $post_id, __( 'Before it was replaced', 'ai-site-importer' ) );
            }
            return;
        }
        $known = $last && $last['token'] === $now;
        wp_send_json_error( array(
            'code'    => 'conflict',
            'name'    => $known ? self::name_of( $last['user'] ) : '',
            'self'    => $known && (int) $last['user'] === get_current_user_id(),
            'time'    => ( $known ? $last['time'] : (int) get_post_modified_time( 'U', true, $post_id ) ) * 1000,
            'message' => __( 'This page was changed somewhere else after you opened it.', 'ai-site-importer' ),
        ) );
    }

    /** After a save. Returns the new fingerprint for the editor. */
    public static function saved( $post_id ) {
        $sid   = self::sid();
        $token = self::token( $post_id );
        $last  = array(
            'sid'   => $sid,
            'seq'   => isset( $_POST['seq'] ) ? absint( $_POST['seq'] ) : 0,
            'user'  => get_current_user_id(),
            'time'  => time(),
            'token' => $token,
            // The draft this save grew out of, so another device drops its copy.
            'from'  => isset( $_POST['from'] ) && is_string( $_POST['from'] ) && preg_match( '/^[a-z0-9]{8,40}:\d+$/', $_POST['from'] ) ? $_POST['from'] : '',
        );
        update_post_meta( $post_id, self::LAST_SAVE, $last );
        $draft = self::read( $post_id );
        if ( $draft && self::is_saved( $draft, $last ) ) {
            self::drop( $post_id );
        }
        return $token;
    }

    /* ---- Drafts ------------------------------------------------------- */

    private static function key( $post_id, $user_id = 0 ) {
        return 'smwp_draft_' . (int) $post_id . '_' . ( $user_id ? (int) $user_id : get_current_user_id() );
    }

    /** @return array|null t, sid, seq, data */
    private static function read( $post_id ) {
        $draft = get_option( self::key( $post_id ) );
        return is_array( $draft ) && isset( $draft['t'], $draft['sid'], $draft['seq'], $draft['data'] ) ? $draft : null;
    }

    private static function drop( $post_id, $user_id = 0 ) {
        $key   = self::key( $post_id, $user_id );
        $index = (array) get_option( self::INDEX, array() );
        delete_option( $key );
        if ( isset( $index[ $key ] ) ) {
            unset( $index[ $key ] );
            update_option( self::INDEX, $index, false );
        }
    }

    public static function ajax_draft() {
        $post_id = self::page();
        $data    = isset( $_POST['data'] ) ? wp_unslash( $_POST['data'] ) : '';
        $parsed  = is_string( $data ) ? json_decode( $data, true ) : null;
        if ( ! is_array( $parsed ) || ! isset( $parsed['html'] ) || ! is_string( $parsed['html'] ) ) {
            wp_send_json_error( array( 'code' => 'bad_draft' ) );
        }
        $draft = array(
            't'    => isset( $_POST['t'] ) ? (float) $_POST['t'] : microtime( true ) * 1000,
            'sid'  => self::sid(),
            'seq'  => isset( $_POST['seq'] ) ? absint( $_POST['seq'] ) : 0,
            // Packed: smaller, and safe on databases that cannot store emoji.
            'data' => base64_encode( gzcompress( $data, 5 ) ),
        );
        // A draft that was still travelling when the page was saved.
        if ( self::is_saved( $draft, self::last_save( $post_id ) ) ) {
            wp_send_json_success( array( 'kept' => false ) );
        }
        $key = self::key( $post_id );
        update_option( $key, $draft, false );
        $index         = (array) get_option( self::INDEX, array() );
        $index[ $key ] = time();
        update_option( self::INDEX, $index, false );
        wp_send_json_success( array( 'kept' => true ) );
    }

    public static function ajax_draft_get() {
        $draft = self::read( self::page() );
        $data  = $draft ? @gzuncompress( (string) base64_decode( $draft['data'], true ) ) : false;
        if ( false === $data ) {
            wp_send_json_error( array( 'code' => 'no_draft', 'message' => __( 'The draft could not be read.', 'ai-site-importer' ) ) );
        }
        wp_send_json_success( array( 'data' => $data ) );
    }

    public static function ajax_draft_drop() {
        self::drop( self::page() );
        wp_send_json_success();
    }

    public static function forget_page( $post_id ) {
        foreach ( array_keys( (array) get_option( self::INDEX, array() ) ) as $key ) {
            if ( preg_match( '/^smwp_draft_' . (int) $post_id . '_(\d+)$/', $key, $m ) ) {
                self::drop( $post_id, (int) $m[1] );
            }
        }
    }

    public static function clean_up() {
        foreach ( (array) get_option( self::INDEX, array() ) as $key => $time ) {
            if ( $time < time() - self::KEEP_DAYS * DAY_IN_SECONDS && preg_match( '/^smwp_draft_(\d+)_(\d+)$/', $key, $m ) ) {
                self::drop( (int) $m[1], (int) $m[2] );
            }
        }
    }

    /* ---- First-run guide ---------------------------------------------- */

    public static function ajax_guide() {
        check_ajax_referer( 'ai_site_editor_save', 'nonce' );
        if ( ! AI_Site_Importer_Access::full() ) {
            wp_send_json_error( array( 'code' => 'forbidden' ), 403 );
        }
        update_user_meta( get_current_user_id(), 'smwp_guide_seen', 1 );
        wp_send_json_success();
    }

    /** What the editor script needs to know at load. */
    public static function editor_data() {
        return array(
            'user'       => get_current_user_id(),
            'guide_seen' => (bool) get_user_meta( get_current_user_id(), 'smwp_guide_seen', true ),
            'max_bytes'  => (int) wp_convert_hr_to_bytes( (string) ini_get( 'post_max_size' ) ),
            'login_url'  => add_query_arg( 'interim-login', '1', wp_login_url() ),
            'dashboard'  => admin_url( 'admin.php?page=ai-site-importer' ),
        );
    }
}
