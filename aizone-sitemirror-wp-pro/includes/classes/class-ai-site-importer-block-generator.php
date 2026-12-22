<?php
/* ==========================================================================
   CLASS: AI_Site_Importer_Block_Generator (menu data → native WP blocks)
   ========================================================================== */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Block_Generator {

    private $dir_path;
    private $extracted_url;
    private $media_map = array();
    private $block_count = 0;

    public function __construct( $dir_path, $extracted_url ) {
        $this->dir_path = trailingslashit( $dir_path );
        $this->extracted_url = trailingslashit( $extracted_url );
    }

    public function generate_blocks( $menu_items, $filter_category = '' ) {
        if ( empty( $menu_items ) ) {
            return '';
        }

        $grouped = $this->group_by_category( $menu_items );

        if ( ! empty( $filter_category ) ) {
            $matched = array();
            foreach ( $grouped as $cat => $items ) {
                if ( strpos( $cat, $filter_category ) !== false || strpos( $filter_category, $cat ) !== false ) {
                    $matched[ $cat ] = $items;
                }
            }
            if ( ! empty( $matched ) ) {
                $grouped = $matched;
            }
        }

        $output = $this->build_heading_block( 'Our Menu', 2 );
        $output .= "\n\n";

        $cols_per_row = 3;
        $col_index = 0;

        foreach ( $grouped as $category => $items ) {
            if ( $category !== '_default' ) {
                $label = ucwords( str_replace( array( '-', '_' ), ' ', $category ) );
                $output .= $this->build_heading_block( $label, 3 );
                $output .= "\n\n";
            }

            $output .= "<!-- wp:columns -->\n<div class=\"wp-block-columns\">\n";

            foreach ( $items as $item ) {
                if ( $col_index > 0 && $col_index % $cols_per_row === 0 ) {
                    $output .= "</div>\n<!-- /wp:columns -->\n\n";
                    $output .= "<!-- wp:columns -->\n<div class=\"wp-block-columns\">\n";
                }
                $output .= $this->build_single_item_column( $item );
                $col_index++;
            }

            $remainder = $col_index % $cols_per_row;
            if ( $remainder !== 0 ) {
                for ( $i = $remainder; $i < $cols_per_row; $i++ ) {
                    $output .= "<!-- wp:column -->\n<div class=\"wp-block-column\"></div>\n<!-- /wp:column -->\n";
                }
            }

            $output .= "</div>\n<!-- /wp:columns -->\n";
            $col_index = 0;
        }

        return $output;
    }

    private function group_by_category( $items ) {
        $grouped = array();
        foreach ( $items as $item ) {
            $cat = '_default';
            foreach ( array( 'category', 'Category', 'type', 'Type', 'cat', 'group' ) as $key ) {
                if ( isset( $item[ $key ] ) && ! empty( $item[ $key ] ) ) {
                    $cat = sanitize_title( strtolower( $item[ $key ] ) );
                    break;
                }
            }
            if ( ! isset( $grouped[ $cat ] ) ) {
                $grouped[ $cat ] = array();
            }
            $grouped[ $cat ][] = $item;
        }
        return $grouped;
    }

    private function build_single_item_column( $item ) {
        $output = "<!-- wp:column -->\n<div class=\"wp-block-column\">\n";

        $image_url = $this->resolve_item_image( $item );
        if ( ! empty( $image_url ) ) {
            $alt = $this->get_item_field( $item, array( 'name', 'title', 'item_name', 'itemName' ) );
            $att_id = isset( $this->media_map[ $image_url ] ) ? $this->media_map[ $image_url ] : '';
            $output .= '<!-- wp:image {"sizeSlug":"medium","className":"menu-item-image"} -->' . "\n";
            $output .= '<figure class="wp-block-image size-medium menu-item-image">';
            $output .= '<img src="' . esc_url( $image_url ) . '" alt="' . esc_attr( $alt ) . '"';
            if ( $att_id ) {
                $output .= ' class="wp-image-' . esc_attr( $att_id ) . '"';
            }
            $output .= '/>';
            $output .= '</figure>' . "\n";
            $output .= '<!-- /wp:image -->' . "\n";
        }

        $title = $this->get_item_field( $item, array( 'name', 'title', 'item_name', 'itemName' ) );
        if ( ! empty( $title ) ) {
            $output .= $this->build_heading_block( $title, 3 ) . "\n";
        }

        $price = $this->get_item_field( $item, array( 'price', 'cost', 'amount', 'Price' ) );
        if ( ! empty( $price ) ) {
            $output .= '<!-- wp:paragraph {"className":"menu-item-price"} -->' . "\n";
            $output .= '<p class="menu-item-price"><strong>' . esc_html( $price ) . '</strong></p>' . "\n";
            $output .= '<!-- /wp:paragraph -->' . "\n";
        }

        $desc = $this->get_item_field( $item, array( 'description', 'desc', 'details', 'about', 'info' ) );
        if ( ! empty( $desc ) ) {
            $output .= '<!-- wp:paragraph {"className":"menu-item-description"} -->' . "\n";
            $output .= '<p class="menu-item-description">' . esc_html( $desc ) . '</p>' . "\n";
            $output .= '<!-- /wp:paragraph -->' . "\n";
        }

        $output .= "</div>\n<!-- /wp:column -->\n";
        $this->block_count++;
        return $output;
    }

    private function resolve_item_image( $item ) {
        $image_ref = $this->get_item_field( $item, array(
            'image', 'img', 'photo', 'image_url', 'imageUrl',
            'thumbnail', 'thumb', 'src', 'imageSrc', 'image_src'
        ) );
        if ( empty( $image_ref ) ) {
            return '';
        }

        $lookup_ref = $image_ref;
        if ( preg_match( '#^https?://#i', $image_ref ) ) {
            $parsed = wp_parse_url( $image_ref );
            if ( ! empty( $parsed['path'] ) ) {
                $lookup_ref = ltrim( $parsed['path'], '/' );
            }
        }

        $image_path = $this->find_image_file( $lookup_ref );
        if ( empty( $image_path ) && $lookup_ref !== $image_ref ) {
            $image_path = $this->find_image_file( $image_ref );
        }

        if ( ! empty( $image_path ) ) {
            $relative = ltrim( str_replace( '\\', '/', substr( $image_path, strlen( $this->dir_path ) ) ), '/' );
            return ai_site_importer_asset_scheme( $this->extracted_url . $relative );
        }

        if ( preg_match( '#^https?://#i', $image_ref ) ) {
            $attachment_id = $this->sideload_remote_image( $image_ref );
            if ( $attachment_id ) {
                $url = wp_get_attachment_url( $attachment_id );
                if ( $url ) {
                    $this->media_map[ $image_ref ] = $attachment_id;
                    return $url;
                }
            }
            return set_url_scheme( $image_ref, is_ssl() ? 'https' : 'http' );
        }

        return set_url_scheme( $this->extracted_url . ltrim( $image_ref, './' ), is_ssl() ? 'https' : 'http' );
    }

    private function find_image_file( $image_ref ) {
        $image_ref = ltrim( str_replace( '\\', '/', $image_ref ), './' );
        if ( empty( $image_ref ) ) {
            return '';
        }

        $search_paths = array(
            $image_ref,
            'images/' . $image_ref,
            'img/' . $image_ref,
            'assets/images/' . $image_ref,
            'assets/img/' . $image_ref,
            'static/images/' . $image_ref,
            'public/images/' . $image_ref,
            'media/' . $image_ref,
        );

        foreach ( array_unique( $search_paths ) as $relative ) {
            $full_path = $this->dir_path . $relative;
            if ( is_file( $full_path ) ) {
                return $full_path;
            }
        }

        $basename = basename( $image_ref );
        $image_dirs = array( 'images', 'img', 'assets/images', 'assets/img', 'static/images', 'public/images', 'media' );
        foreach ( $image_dirs as $dir ) {
            $img_dir = $this->dir_path . $dir . '/';
            if ( ! is_dir( $img_dir ) ) {
                continue;
            }
            $files = array_diff( scandir( $img_dir ), array( '.', '..' ) );
            foreach ( $files as $f ) {
                if ( strcasecmp( $f, $basename ) === 0 ) {
                    return $img_dir . $f;
                }
            }
        }

        return $this->find_image_file_recursive( $basename );
    }

    private function find_image_file_recursive( $basename ) {
        if ( empty( $basename ) ) {
            return '';
        }

        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator( $this->dir_path, RecursiveDirectoryIterator::SKIP_DOTS )
            );
            foreach ( $iterator as $file ) {
                if ( ! $file->isFile() ) {
                    continue;
                }
                if ( strcasecmp( $file->getFilename(), $basename ) !== 0 ) {
                    continue;
                }
                $ext = strtolower( $file->getExtension() );
                if ( ! in_array( $ext, array( 'jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'avif', 'ico', 'bmp' ), true ) ) {
                    continue;
                }
                return $file->getPathname();
            }
        } catch ( Exception $e ) {}

        return '';
    }

    private function sideload_remote_image( $url ) {
        if ( ! function_exists( 'media_sideload_image' ) ) {
            require_once ABSPATH . 'wp-admin/includes/media.php';
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/image.php';
        }

        $tmp = download_url( $url, 30 );
        if ( is_wp_error( $tmp ) ) {
            return 0;
        }

        $file_array = array(
            'name'     => basename( wp_parse_url( $url, PHP_URL_PATH ) ) ?: 'image.jpg',
            'tmp_name' => $tmp,
        );

        $attachment_id = media_handle_sideload( $file_array, 0 );
        if ( is_wp_error( $attachment_id ) ) {
            @unlink( $tmp );
            return 0;
        }

        return $attachment_id;
    }

    private function sideload_local_image( $file_path ) {
        if ( ! file_exists( $file_path ) ) {
            return 0;
        }

        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        $tmp = wp_tempnam( basename( $file_path ) );
        if ( ! $tmp || ! copy( $file_path, $tmp ) ) {
            return 0;
        }

        $file_array = array(
            'name'     => basename( $file_path ),
            'tmp_name' => $tmp,
        );

        $attachment_id = media_handle_sideload( $file_array, 0 );

        if ( is_wp_error( $attachment_id ) ) {
            @unlink( $tmp );
            return 0;
        }

        return $attachment_id;
    }

    private function get_item_field( $item, $possible_keys ) {
        foreach ( $possible_keys as $key ) {
            if ( isset( $item[ $key ] ) && ! empty( $item[ $key ] ) ) {
                return trim( (string) $item[ $key ] );
            }
        }
        foreach ( $possible_keys as $key ) {
            foreach ( $item as $k => $v ) {
                if ( strtolower( $k ) === strtolower( $key ) && ! empty( $v ) ) {
                    return trim( (string) $v );
                }
            }
        }
        return '';
    }

    private function build_heading_block( $text, $level = 2 ) {
        $level = max( 1, min( 6, $level ) );
        $tag = 'h' . $level;
        $this->block_count++;
        return '<!-- wp:heading {"level":' . $level . '} -->' . "\n"
             . '<' . $tag . '>' . esc_html( $text ) . '</' . $tag . '>' . "\n"
             . '<!-- /wp:heading -->';
    }

    public function get_block_count() {
        return $this->block_count;
    }

    public function get_media_map() {
        return $this->media_map;
    }
}
