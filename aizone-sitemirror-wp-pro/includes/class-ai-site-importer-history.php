<?php
/**
 * Version History - v6.7.0.
 *
 * Every editor save snapshots the page's content, head (which carries the
 * page CSS) and responsive CSS. Versions list by date and author, and any
 * version can be restored. Restoring first snapshots the current state, so
 * a restore is itself undoable.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'AI_Site_Importer_History' ) ) :

class AI_Site_Importer_History {

    const CPT = 'ais_version';

    /** How many versions to keep per page. */
    const RETENTION = 25;

    public static function register() {
        add_action( 'init', array( __CLASS__, 'register_post_type' ) );
    }

    public static function register_post_type() {
        register_post_type(
            self::CPT,
            array(
                'labels'              => array(
                    'name'          => __( 'Page Versions', 'ai-site-importer' ),
                    'singular_name' => __( 'Page Version', 'ai-site-importer' ),
                ),
                'public'              => false,
                'show_ui'             => false,
                'show_in_rest'        => false,
                'exclude_from_search' => true,
                'supports'            => array( 'title', 'editor', 'author' ),
                'capability_type'     => 'page',
                'map_meta_cap'        => true,
            )
        );
    }

    /* ======================================================================
       Snapshots
       ====================================================================== */

    /**
     * Capture the page's current stored state.
     *
     * @param int    $post_id
     * @param string $note Human-readable label, e.g. "Before restore".
     * @return int|false Version post ID, or false when nothing changed.
     */
    public static function snapshot( $post_id, $note = '' ) {
        $post_id = absint( $post_id );
        $post    = get_post( $post_id );
        if ( ! $post || ! in_array( $post->post_type, array( 'page', 'post' ), true ) ) {
            return false;
        }

        $data = array(
            'content'        => $post->post_content,
            'head'           => (string) get_post_meta( $post_id, '_ai_site_importer_head', true ),
            'responsive_css' => (string) get_post_meta( $post_id, '_ai_site_importer_responsive_css', true ),
        );
        $hash = md5( wp_json_encode( $data ) );

        // Skip when nothing changed since the latest version.
        $latest = self::latest( $post_id );
        if ( $latest && $hash === (string) get_post_meta( $latest, '_ais_version_hash', true ) && null !== self::unpack( get_post( $latest )->post_content ) ) {
            return false;
        }

        $user      = wp_get_current_user();
        $author    = $user && $user->ID ? $user->display_name : __( 'System', 'ai-site-importer' );
        $version_id = wp_insert_post(
            array(
                'post_type'    => self::CPT,
                'post_parent'  => $post_id,
                'post_title'   => current_time( 'Y-m-d H:i:s' ) . ( '' !== $note ? ' - ' . $note : '' ),
                // Packed, because WordPress removes backslashes and may filter
                // HTML on the way in: plain JSON came back unreadable.
                'post_content' => self::pack( $data ),
                'post_status'  => 'publish',
                'post_author'  => $user && $user->ID ? $user->ID : 0,
            ),
            true
        );
        if ( is_wp_error( $version_id ) || ! $version_id ) {
            return false;
        }
        update_post_meta( $version_id, '_ais_version_hash', $hash );
        update_post_meta( $version_id, '_ais_version_author', $author );
        update_post_meta( $version_id, '_ais_version_note', sanitize_text_field( $note ) );

        self::enforce_retention( $post_id );

        return $version_id;
    }

    private static function pack( $data ) {
        return 'gz:' . base64_encode( gzcompress( wp_json_encode( $data ), 6 ) );
    }

    /** @return array|null The stored state, or null when it cannot be read. */
    private static function unpack( $stored ) {
        $stored = (string) $stored;
        if ( 0 === strpos( $stored, 'gz:' ) ) {
            $raw    = @gzuncompress( (string) base64_decode( substr( $stored, 3 ), true ) );
            $stored = false === $raw ? '' : $raw;
        }
        $data = json_decode( $stored, true );
        return is_array( $data ) && isset( $data['content'] ) ? $data : null;
    }

    /**
     * @param int $post_id
     * @return int|false Latest version ID.
     */
    public static function latest( $post_id ) {
        $ids = get_posts(
            array(
                'post_type'      => self::CPT,
                'post_parent'    => absint( $post_id ),
                'post_status'    => 'publish',
                'posts_per_page' => 1,
                'orderby'        => 'date',
                'order'          => 'DESC',
                'fields'         => 'ids',
            )
        );
        return $ids ? (int) $ids[0] : false;
    }

    /**
     * @param int $post_id
     * @return array Newest first: id, date, author, note, size.
     */
    public static function list_versions( $post_id ) {
        $posts = get_posts(
            array(
                'post_type'      => self::CPT,
                'post_parent'    => absint( $post_id ),
                'post_status'    => 'publish',
                'posts_per_page' => self::RETENTION,
                'orderby'        => 'date',
                'order'          => 'DESC',
            )
        );
        $out = array();
        foreach ( $posts as $p ) {
            $data = self::unpack( $p->post_content );
            $size = is_array( $data ) ? strlen( (string) ( $data['content'] ?? '' ) ) + strlen( (string) ( $data['head'] ?? '' ) ) : 0;
            $out[] = array(
                'id'     => $p->ID,
                'date'   => get_post_datetime( $p )->format( 'Y-m-d H:i:s' ),
                'when'   => wp_date( get_option( 'date_format' ) . ', ' . get_option( 'time_format' ), get_post_timestamp( $p ) ),
                'author' => (string) get_post_meta( $p->ID, '_ais_version_author', true ),
                'note'   => (string) get_post_meta( $p->ID, '_ais_version_note', true ),
                'bytes'  => $size,
                // Versions stored before 15.6.0 were damaged when they were written.
                'usable' => null !== $data,
            );
        }
        return $out;
    }

    /**
     * Restore a version. Snapshots the current state first so the restore
     * itself can be undone by restoring the auto-created version.
     *
     * @param int $version_id
     * @return true|WP_Error
     */
    public static function restore( $version_id ) {
        $version_id = absint( $version_id );
        $version    = get_post( $version_id );
        if ( ! $version || self::CPT !== $version->post_type ) {
            return new WP_Error( 'ais_version_missing', __( 'Version not found.', 'ai-site-importer' ) );
        }
        $post_id = (int) $version->post_parent;
        $post    = get_post( $post_id );
        if ( ! $post || ! in_array( $post->post_type, array( 'page', 'post' ), true ) ) {
            return new WP_Error( 'ais_version_orphan', __( 'The page this version belongs to no longer exists.', 'ai-site-importer' ) );
        }

        $data = self::unpack( $version->post_content );
        if ( null === $data ) {
            return new WP_Error( 'ais_version_corrupt', __( 'This version was stored by an older plugin version and cannot be read.', 'ai-site-importer' ) );
        }

        // Safety net first.
        self::snapshot( $post_id, __( 'Before restore', 'ai-site-importer' ) );

        $updated = wp_update_post(
            array(
                'ID'           => $post_id,
                'post_content' => wp_slash( $data['content'] ),
            ),
            true
        );
        if ( is_wp_error( $updated ) ) {
            return $updated;
        }
        update_post_meta( $post_id, '_ai_site_importer_head', wp_slash( (string) ( $data['head'] ?? '' ) ) );
        if ( '' !== (string) ( $data['responsive_css'] ?? '' ) ) {
            update_post_meta( $post_id, '_ai_site_importer_responsive_css', wp_slash( $data['responsive_css'] ) );
        } else {
            delete_post_meta( $post_id, '_ai_site_importer_responsive_css' );
        }

        return true;
    }

    /**
     * Return one version's rendered HTML for preview.
     *
     * @param int $version_id
     * @return string|null
     */
    public static function preview_html( $version_id ) {
        $version = get_post( absint( $version_id ) );
        if ( ! $version || self::CPT !== $version->post_type ) {
            return null;
        }
        $data = self::unpack( $version->post_content );
        if ( null === $data ) {
            return null;
        }
        $html = $data['content'];
        // Strip block delimiters for a clean preview.
        $html = preg_replace( '#<!--\s*/?wp:[^>]*-->#', '', $html );
        return trim( $html );
    }

    private static function enforce_retention( $post_id ) {
        $ids = get_posts(
            array(
                'post_type'      => self::CPT,
                'post_parent'    => absint( $post_id ),
                'post_status'    => 'publish',
                'posts_per_page' => -1,
                'orderby'        => 'date',
                'order'          => 'DESC',
                'fields'         => 'ids',
            )
        );
        $excess = array_slice( $ids, self::RETENTION );
        foreach ( $excess as $id ) {
            wp_delete_post( $id, true );
        }
    }

    /* ======================================================================
       AJAX
       ====================================================================== */

    public static function ajax_list() {
        check_ajax_referer( 'ai_site_editor_save', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Forbidden.', 'ai-site-importer' ) ), 403 );
        }
        $post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
        wp_send_json_success( array( 'versions' => self::list_versions( $post_id ) ) );
    }

    public static function ajax_preview() {
        check_ajax_referer( 'ai_site_editor_save', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Forbidden.', 'ai-site-importer' ) ), 403 );
        }
        $html = self::preview_html( isset( $_POST['version_id'] ) ? absint( $_POST['version_id'] ) : 0 );
        if ( null === $html ) {
            wp_send_json_error( array( 'message' => __( 'Version not found.', 'ai-site-importer' ) ), 404 );
        }
        wp_send_json_success( array( 'html' => $html ) );
    }

    public static function ajax_restore() {
        check_ajax_referer( 'ai_site_editor_save', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Forbidden.', 'ai-site-importer' ) ), 403 );
        }
        $result = self::restore( isset( $_POST['version_id'] ) ? absint( $_POST['version_id'] ) : 0 );
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'message' => $result->get_error_message() ) );
        }
        wp_send_json_success( array( 'message' => __( 'Version restored. The editor will reload with the restored content.', 'ai-site-importer' ) ) );
    }
}

endif;
