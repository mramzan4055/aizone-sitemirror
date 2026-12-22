<?php
/**
 * Cloud Template Library - v6.7.0 (infrastructure).
 *
 * Fetches a template catalogue from a configurable remote JSON endpoint,
 * caches it, and lets the editor insert remote sections. The endpoint is
 * empty by default: until the site owner (or a template provider) points it
 * at a real catalogue, the library panel shows the built-in sections only.
 *
 * Expected catalogue shape:
 * {
 *   "templates": [
 *     { "id": "hero-x", "name": "...", "category": "Heroes",
 *       "description": "...", "html": "<section...>", "css": "..." }
 *   ]
 * }
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'AI_Site_Importer_Cloud' ) ) :

class AI_Site_Importer_Cloud {

    const OPTION_URL     = 'ai_site_importer_cloud_url';
    const OPTION_ENABLED = 'ai_site_importer_cloud_enabled';
    const TRANSIENT      = 'ai_site_importer_cloud_catalog';
    const CACHE_TTL      = 12 * HOUR_IN_SECONDS;

    public static function register() {
        // Nothing to hook globally; AJAX endpoints are registered by the
        // main admin class alongside the other section-library endpoints.
    }

    /**
     * @return string
     */
    public static function endpoint() {
        return trim( (string) get_option( self::OPTION_URL, '' ) );
    }

    /**
     * @return bool
     */
    public static function enabled() {
        return (bool) get_option( self::OPTION_ENABLED, false ) && '' !== self::endpoint();
    }

    /**
     * Fetch and validate the remote catalogue, cached for 12 hours.
     *
     * @param bool $force Bypass the cache.
     * @return array|WP_Error Array of validated templates.
     */
    public static function catalog( $force = false ) {
        if ( ! self::enabled() ) {
            return new WP_Error( 'ais_cloud_disabled', __( 'The cloud library is not configured. Add a catalogue URL in the Sections panel settings.', 'ai-site-importer' ) );
        }

        if ( ! $force ) {
            $cached = get_transient( self::TRANSIENT );
            if ( false !== $cached && is_array( $cached ) ) {
                return $cached;
            }
        }

        $response = wp_remote_get(
            self::endpoint(),
            array(
                'timeout' => 15,
                'headers' => array( 'Accept' => 'application/json' ),
            )
        );
        if ( is_wp_error( $response ) ) {
            return new WP_Error( 'ais_cloud_fetch_failed', sprintf( __( 'Could not reach the catalogue: %s', 'ai-site-importer' ), $response->get_error_message() ) );
        }

        $code = wp_remote_retrieve_response_code( $response );
        if ( 200 !== (int) $code ) {
            return new WP_Error( 'ais_cloud_bad_status', sprintf( __( 'The catalogue returned HTTP %d.', 'ai-site-importer' ), $code ) );
        }

        $data = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( ! is_array( $data ) || ! isset( $data['templates'] ) || ! is_array( $data['templates'] ) ) {
            return new WP_Error( 'ais_cloud_bad_format', __( 'The catalogue is not valid JSON or has no "templates" array.', 'ai-site-importer' ) );
        }

        $templates = array();
        foreach ( $data['templates'] as $t ) {
            if ( ! is_array( $t ) ) {
                continue;
            }
            $id   = isset( $t['id'] ) ? sanitize_key( $t['id'] ) : '';
            $html = isset( $t['html'] ) ? (string) $t['html'] : '';
            if ( '' === $id || '' === trim( $html ) ) {
                continue;
            }
            // No scripts, no iframes, no event handlers from the network.
            if ( preg_match( '#<\s*(script|iframe|object|embed)\b#i', $html ) ) {
                continue;
            }
            if ( preg_match( '#\son[a-z]+\s*=#i', $html ) ) {
                continue;
            }
            $templates[] = array(
                'id'          => $id,
                'name'        => isset( $t['name'] ) ? sanitize_text_field( $t['name'] ) : $id,
                'category'    => isset( $t['category'] ) ? sanitize_text_field( $t['category'] ) : __( 'Cloud', 'ai-site-importer' ),
                'description' => isset( $t['description'] ) ? sanitize_text_field( $t['description'] ) : '',
                'html'        => wp_kses_post( $html ),
                'css'         => isset( $t['css'] ) ? self::sanitize_css( (string) $t['css'] ) : '',
            );
            if ( count( $templates ) >= 200 ) {
                break;
            }
        }

        set_transient( self::TRANSIENT, $templates, self::CACHE_TTL );
        return $templates;
    }

    /**
     * @param string $css
     * @return string
     */
    public static function sanitize_css( $css ) {
        $css = preg_replace( '#</?(script|link|style)\b[^>]*>#i', '', (string) $css );
        $css = preg_replace( '#expression\s*\(#i', '', $css );
        if ( strlen( $css ) > 120000 ) {
            $css = substr( $css, 0, 120000 );
        }
        return trim( $css );
    }

    /* ======================================================================
       AJAX
       ====================================================================== */

    public static function ajax_save_settings() {
        check_ajax_referer( 'ai_site_importer_admin', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Not allowed.', 'ai-site-importer' ) ), 403 );
        }
        $url     = isset( $_POST['url'] ) ? esc_url_raw( trim( (string) wp_unslash( $_POST['url'] ) ) ) : '';
        $enabled = ! empty( $_POST['enabled'] );
        if ( '' !== $url && ! preg_match( '#^https?://#i', $url ) ) {
            wp_send_json_error( array( 'message' => __( 'The catalogue URL must start with http:// or https://.', 'ai-site-importer' ) ) );
        }
        update_option( self::OPTION_URL, $url );
        update_option( self::OPTION_ENABLED, $enabled ? 1 : 0 );
        delete_transient( self::TRANSIENT );
        wp_send_json_success( array( 'enabled' => self::enabled() ) );
    }

    public static function ajax_catalog() {
        check_ajax_referer( 'ai_site_importer_admin', 'nonce' );
        if ( ! current_user_can( 'edit_pages' ) ) {
            wp_send_json_error( array( 'message' => __( 'Not allowed.', 'ai-site-importer' ) ), 403 );
        }
        $force = ! empty( $_POST['refresh'] );
        $catalog = self::catalog( $force );
        if ( is_wp_error( $catalog ) ) {
            wp_send_json_error( array( 'message' => $catalog->get_error_message() ) );
        }
        // Summaries only; full markup is fetched per template on insert.
        $summary = array();
        foreach ( $catalog as $t ) {
            $summary[] = array(
                'id'          => $t['id'],
                'name'        => $t['name'],
                'category'    => $t['category'],
                'description' => $t['description'],
            );
        }
        wp_send_json_success( array( 'templates' => $summary, 'count' => count( $summary ) ) );
    }

    public static function ajax_get_template() {
        check_ajax_referer( 'ai_site_importer_admin', 'nonce' );
        if ( ! current_user_can( 'edit_pages' ) ) {
            wp_send_json_error( array( 'message' => __( 'Not allowed.', 'ai-site-importer' ) ), 403 );
        }
        $id = isset( $_POST['template_id'] ) ? sanitize_key( wp_unslash( $_POST['template_id'] ) ) : '';
        $catalog = self::catalog();
        if ( is_wp_error( $catalog ) ) {
            wp_send_json_error( array( 'message' => $catalog->get_error_message() ) );
        }
        foreach ( $catalog as $t ) {
            if ( $t['id'] === $id ) {
                wp_send_json_success( array( 'template' => $t ) );
            }
        }
        wp_send_json_error( array( 'message' => __( 'Template not found in the catalogue.', 'ai-site-importer' ) ), 404 );
    }
}

endif;
