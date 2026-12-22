<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'AI_Site_Importer_Import_Handler' ) ) {
class AI_Site_Importer_Import_Handler {

    private $parser;
    private $css_isolator;

    public function __construct( AI_Site_Importer_Block_Parser $parser, AI_Site_Importer_CSS_Isolator $css_isolator ) {
        $this->parser       = $parser;
        $this->css_isolator = $css_isolator;

        add_action( 'plugins_loaded', array( $this, 'create_history_table' ) );
    }

    public function create_history_table() {
        global $wpdb;
        $table   = $wpdb->prefix . 'ai_site_importer_history';
        $charset = $wpdb->get_charset_collate();

        if ( get_option( 'ai_site_importer_table_version' ) === AI_SITE_IMPORTER_VERSION ) {
            return;
        }

        $sql = "CREATE TABLE IF NOT EXISTS {$table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            source_url TEXT NOT NULL,
            post_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            block_count INT UNSIGNED NOT NULL DEFAULT 0,
            css_injected TINYINT(1) NOT NULL DEFAULT 0,
            status VARCHAR(50) NOT NULL DEFAULT 'completed',
            imported_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY post_id (post_id),
            KEY imported_at (imported_at)
        ) {$charset};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( $sql );
        update_option( 'ai_site_importer_table_version', AI_SITE_IMPORTER_VERSION );
    }

    public function ajax_fetch_url() {
        check_ajax_referer( 'ai_site_importer_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'ai-site-importer' ) ) );
        }

        $url = isset( $_POST['url'] ) ? esc_url_raw( sanitize_text_field( wp_unslash( $_POST['url'] ) ) ) : '';
        if ( empty( $url ) ) {
            wp_send_json_error( array( 'message' => __( 'Invalid URL.', 'ai-site-importer' ) ) );
        }

        $response = ( apply_filters( 'ais_allow_private_fetch', false, $url ) ? 'wp_remote_get' : 'wp_safe_remote_get' )( $url, array(
            'timeout'    => 30,
            'user-agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
            'sslverify'  => true,
            'headers'    => array(
                'Accept'          => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                'Accept-Language'  => 'en-US,en;q=0.5',
                'Accept-Encoding'  => 'identity',
            ),
        ) );

        if ( is_wp_error( $response ) ) {
            wp_send_json_error( array(
                'message' => sprintf(
                    __( 'Failed to fetch URL: %s', 'ai-site-importer' ),
                    $response->get_error_message()
                ),
            ) );
        }

        $status_code = wp_remote_retrieve_response_code( $response );
        if ( $status_code < 200 || $status_code >= 400 ) {
            wp_send_json_error( array(
                'message' => sprintf( __( 'HTTP %d error.', 'ai-site-importer' ), $status_code ),
            ) );
        }

        $html = wp_remote_retrieve_body( $response );

        wp_send_json_success( array(
            'html'       => $html,
            'title'      => $this->parser->extract_title( $html ),
            'url'        => $url,
            'length'     => strlen( $html ),
        ) );
    }

    public function ajax_upload_file() {
        check_ajax_referer( 'ai_site_importer_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'ai-site-importer' ) ) );
        }

        if ( empty( $_FILES['html_file'] ) ) {
            wp_send_json_error( array( 'message' => __( 'No file uploaded.', 'ai-site-importer' ) ) );
        }

        $file = $_FILES['html_file'];
        if ( $file['error'] !== UPLOAD_ERR_OK ) {
            wp_send_json_error( array( 'message' => __( 'Upload error.', 'ai-site-importer' ) ) );
        }

        $ext = strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) );
        if ( ! in_array( $ext, array( 'html', 'htm' ), true ) ) {
            wp_send_json_error( array( 'message' => __( 'Only .html and .htm files are allowed.', 'ai-site-importer' ) ) );
        }

        if ( $file['size'] > 10 * 1048576 ) {
            wp_send_json_error( array( 'message' => __( 'File is too large (max 10MB).', 'ai-site-importer' ) ) );
        }

        $tmp = isset( $file['tmp_name'] ) ? $file['tmp_name'] : '';
        if ( empty( $tmp ) || ! is_readable( $tmp ) ) {
            wp_send_json_error( array( 'message' => __( 'Uploaded file is not readable.', 'ai-site-importer' ) ) );
        }
        $html = file_get_contents( $tmp );
        if ( $html === false ) {
            wp_send_json_error( array( 'message' => __( 'Failed to read file.', 'ai-site-importer' ) ) );
        }

        wp_send_json_success( array(
            'html'   => $html,
            'title'  => $this->parser->extract_title( $html ),
            'length' => strlen( $html ),
        ) );
    }

    public function ajax_process_import() {
        check_ajax_referer( 'ai_site_importer_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'ai-site-importer' ) ) );
        }

        $html       = isset( $_POST['html'] ) ? wp_unslash( $_POST['html'] ) : '';
        $page_title = isset( $_POST['page_title'] ) ? sanitize_text_field( wp_unslash( $_POST['page_title'] ) ) : '';
        $post_status = isset( $_POST['post_status'] ) ? sanitize_text_field( $_POST['post_status'] ) : 'draft';
        $post_author = isset( $_POST['post_author'] ) ? (int) $_POST['post_author'] : get_current_user_id();
        $source_url  = isset( $_POST['source_url'] ) ? esc_url_raw( sanitize_text_field( wp_unslash( $_POST['source_url'] ) ) ) : '';
        $css_isolation = isset( $_POST['css_isolation'] ) && $_POST['css_isolation'] === '1';
        $update_id    = isset( $_POST['update_id'] ) ? (int) $_POST['update_id'] : 0;

        if ( empty( $html ) ) {
            wp_send_json_error( array( 'message' => __( 'No HTML content to process.', 'ai-site-importer' ) ) );
        }

        $valid_statuses = array( 'draft', 'publish', 'pending', 'private' );
        if ( ! in_array( $post_status, $valid_statuses, true ) ) {
            $post_status = 'draft';
        }

        if ( empty( $page_title ) ) {
            $page_title = $this->parser->extract_title( $html );
        }
        if ( empty( $page_title ) ) {
            $page_title = sprintf(
                __( 'Imported Page %s', 'ai-site-importer' ),
                gmdate( 'Y-m-d H:i:s' )
            );
        }

        $options = $this->get_parser_options();

        if ( class_exists( 'AI_Site_Importer_Image_Anchor' ) ) {
            $image_anchor = new AI_Site_Importer_Image_Anchor();
            $anchor_res   = $image_anchor->process_html( $html, $source_url );
            if ( ! empty( $anchor_res['html'] ) ) {
                $html = $anchor_res['html'];
            }
        }

        $this->parser->reset();
        $this->parser->set_option( 'source_base_url', $source_url );

        $block_content = $this->parser->parse( $html );
        $block_count   = $this->parser->get_block_count();
        $media_map     = $this->parser->get_media_map();

        if ( empty( $block_content ) ) {
            wp_send_json_error( array(
                'message' => __( 'Failed to generate block content from HTML.', 'ai-site-importer' ),
            ) );
        }

        if ( $css_isolation ) {
            $styles_data = $this->css_isolator->extract_styles( $html, $source_url );
        } else {
            $styles_data = array(
                'external' => array(),
                'inline'   => array(),
                'fonts'    => array(),
                'colors'   => array(),
            );
        }

        if ( $update_id > 0 ) {
            $post_id = $this->update_existing_post( $update_id, $block_content, $page_title, $post_status, $post_author );
        } else {
            $post_id = $this->create_new_post( $block_content, $page_title, $post_status, $post_author );
        }

        if ( is_wp_error( $post_id ) ) {
            wp_send_json_error( array(
                'message' => $post_id->get_error_message(),
            ) );
        }

        if ( $css_isolation && ! empty( $styles_data ) ) {
            $this->css_isolator->store_import_styles( $post_id, $styles_data );
        }

        update_post_meta( $post_id, '_ai_importer_source_url', $source_url );
        update_post_meta( $post_id, '_ai_importer_block_count', $block_count );
        update_post_meta( $post_id, '_ai_importer_media_map', $media_map );
        update_post_meta( $post_id, '_ai_importer_original_html', wp_slash( $html ) );

        $this->record_history( $source_url, $post_id, $block_count, $css_isolation );

        wp_send_json_success( array(
            'post_id'     => $post_id,
            'post_title'  => $page_title,
            'edit_url'    => get_edit_post_link( $post_id, 'raw' ),
            'view_url'    => get_permalink( $post_id ),
            'block_count' => $block_count,
            'message'     => sprintf(
                __( 'Successfully imported as %d native Gutenberg blocks.', 'ai-site-importer' ),
                $block_count
            ),
        ) );
    }

    private function create_new_post( $block_content, $title, $status, $author ) {
        $post_type = get_option( 'ai_site_importer_post_type', 'page' );
        $valid_types = array( 'page', 'post' );
        if ( ! in_array( $post_type, $valid_types, true ) ) {
            $post_type = 'page';
        }

        $post_data = array(
            'post_title'   => $title,
            'post_name'    => sanitize_title( $title ),
            'post_content' => $block_content,
            'post_status'  => ( $status && $status !== 'draft' ) ? $status : 'publish',
            'post_type'    => $post_type,
            'post_author'  => $author,
            'meta_input'   => array(
                '_ai_importer_block_content' => $block_content,
                '_ai_site_importer_page'     => 1,
            ),
        );

        $post_id = wp_insert_post( $post_data, true );

        if ( ! is_wp_error( $post_id ) ) {
            flush_rewrite_rules();
        }

        return $post_id;
    }

    private function update_existing_post( $post_id, $block_content, $title, $status, $author ) {
        $existing = get_post( $post_id );
        if ( ! $existing ) {
            return new WP_Error( 'not_found', __( 'Post not found.', 'ai-site-importer' ) );
        }

        $post_data = array(
            'ID'           => $post_id,
            'post_title'   => $title,
            'post_content' => $block_content,
            'post_status'  => $status,
            'post_author'  => $author,
        );

        $result = wp_update_post( $post_data, true );

        if ( is_wp_error( $result ) ) {
            return $result;
        }

        update_post_meta( $post_id, '_ai_importer_block_content', wp_slash( $block_content ) );

        return $post_id;
    }

    private function record_history( $source_url, $post_id, $block_count, $css_injected ) {
        global $wpdb;
        $table = $wpdb->prefix . 'ai_site_importer_history';

        $wpdb->insert( $table, array(
            'source_url'   => $source_url,
            'post_id'      => $post_id,
            'block_count'  => $block_count,
            'css_injected' => $css_injected ? 1 : 0,
            'status'       => 'completed',
        ) );

        $count = $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}ai_site_importer_history" );
        update_option( 'ai_site_importer_import_count', $count );
    }

    private function get_parser_options() {
        return array(
            'preserve_inline_styles' => get_option( 'ai_site_importer_preserve_inline', true ),
            'download_images'        => get_option( 'ai_site_importer_download_images', true ),
            'max_image_width'        => (int) get_option( 'ai_site_importer_max_image_width', 1200 ),
        );
    }

    public function import_from_url( $url, $args = array() ) {
        $defaults = array(
            'page_title'   => '',
            'post_status'  => 'draft',
            'post_author'  => get_current_user_id(),
            'css_isolation' => true,
        );
        $args = wp_parse_args( $args, $defaults );

        $response = ( apply_filters( 'ais_allow_private_fetch', false, $url ) ? 'wp_remote_get' : 'wp_safe_remote_get' )( $url, array(
            'timeout'    => 30,
            'user-agent' => 'Mozilla/5.0 (compatible; AI to WordPress Converter)',
            'sslverify'  => true,
        ) );

        if ( is_wp_error( $response ) ) {
            return $response;
        }

        $html = wp_remote_retrieve_body( $response );

        return $this->process_html( $html, array(
            'source_url'   => $url,
            'page_title'   => $args['page_title'],
            'post_status'  => $args['post_status'],
            'post_author'  => $args['post_author'],
            'css_isolation' => $args['css_isolation'],
        ) );
    }

    public function import_from_file( $file_path, $args = array() ) {
        $defaults = array(
            'page_title'   => '',
            'post_status'  => 'draft',
            'post_author'  => get_current_user_id(),
            'css_isolation' => true,
            'source_url'   => '',
        );
        $args = wp_parse_args( $args, $defaults );

        if ( ! file_exists( $file_path ) ) {
            return new WP_Error( 'file_not_found', __( 'File not found.', 'ai-site-importer' ) );
        }

        $html = file_get_contents( $file_path );
        if ( $html === false ) {
            return new WP_Error( 'read_failed', __( 'Failed to read file.', 'ai-site-importer' ) );
        }

        return $this->process_html( $html, $args );
    }

    public function process_html( $html, $args = array() ) {
        $defaults = array(
            'source_url'    => '',
            'page_title'    => '',
            'post_status'   => 'draft',
            'post_author'   => get_current_user_id(),
            'css_isolation' => true,
            'update_id'     => 0,
        );
        $args = wp_parse_args( $args, $defaults );

        $options = $this->get_parser_options();
        $this->parser->reset();
        $this->parser->set_option( 'source_base_url', $args['source_url'] );

        $block_content = $this->parser->parse( $html );
        $block_count   = $this->parser->get_block_count();
        $media_map     = $this->parser->get_media_map();

        if ( empty( $block_content ) ) {
            return new WP_Error( 'empty_content', __( 'Failed to generate block content.', 'ai-site-importer' ) );
        }

        $page_title = $args['page_title'];
        if ( empty( $page_title ) ) {
            $page_title = $this->parser->extract_title( $html );
        }
        if ( empty( $page_title ) ) {
            $page_title = sprintf( __( 'Imported Page %s', 'ai-site-importer' ), gmdate( 'Y-m-d H:i:s' ) );
        }

        $post_id = 0;
        if ( $args['update_id'] > 0 ) {
            $post_id = $this->update_existing_post(
                $args['update_id'],
                $block_content,
                $page_title,
                $args['post_status'],
                $args['post_author']
            );
        } else {
            $post_id = $this->create_new_post(
                $block_content,
                $page_title,
                $args['post_status'],
                $args['post_author']
            );
        }

        if ( is_wp_error( $post_id ) ) {
            return $post_id;
        }

        if ( $args['css_isolation'] ) {
            $styles_data = $this->css_isolator->extract_styles( $html, $args['source_url'] );
            $this->css_isolator->store_import_styles( $post_id, $styles_data );
        }

        update_post_meta( $post_id, '_ai_importer_source_url', $args['source_url'] );
        update_post_meta( $post_id, '_ai_importer_block_count', $block_count );
        update_post_meta( $post_id, '_ai_importer_media_map', $media_map );
        update_post_meta( $post_id, '_ai_importer_original_html', $html );

        $this->record_history( $args['source_url'], $post_id, $block_count, $args['css_isolation'] );

        return array(
            'post_id'      => $post_id,
            'post_title'   => $page_title,
            'edit_url'     => get_edit_post_link( $post_id, 'raw' ),
            'view_url'     => get_permalink( $post_id ),
            'block_count'  => $block_count,
        );
    }
}
}

