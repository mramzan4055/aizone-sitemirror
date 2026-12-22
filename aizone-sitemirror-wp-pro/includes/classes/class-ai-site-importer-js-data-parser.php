<?php
/* ==========================================================================
   CLASS: AI_Site_Importer_JS_Data_Parser (parse menu-data.js / data arrays)
   ========================================================================== */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_JS_Data_Parser {

    private $js_files = array();
    private $menu_data = array();

    public function scan_and_parse( $dir_path ) {
        $this->js_files = $this->find_js_files( $dir_path );
        $this->menu_data = array();

        foreach ( $this->js_files as $js_file ) {
            $content = file_get_contents( $js_file );
            if ( $content === false ) {
                continue;
            }
            $data = $this->extract_data_from_js( $content );
            if ( ! empty( $data ) && is_array( $data ) ) {
                $this->menu_data = $this->normalize_items( $data );
                if ( ! empty( $this->menu_data ) ) {
                    break;
                }
            }
        }

        return $this->menu_data;
    }

    private function find_js_files( $dir_path ) {
        $js_files = array();
        $dir_path = trailingslashit( $dir_path );
        if ( ! is_dir( $dir_path ) ) {
            return $js_files;
        }
        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator( $dir_path, RecursiveDirectoryIterator::SKIP_DOTS )
            );
            foreach ( $iterator as $file ) {
                if ( $file->isFile() && strtolower( $file->getExtension() ) === 'js' ) {
                    $js_files[] = $file->getPathname();
                }
            }
        } catch ( Exception $e ) {}
        return $js_files;
    }

    private function extract_data_from_js( $content ) {
        $cleaned = preg_replace( '/\/\/[^\n]*/', '', $content );
        $cleaned = preg_replace( '/\/\*[\s\S]*?\*\//', '', $cleaned );

        $array_literal = $this->extract_largest_array( $cleaned );
        if ( ! empty( $array_literal ) ) {
            $data = $this->decode_js_to_json( $array_literal );
            if ( ! empty( $data ) && is_array( $data ) ) {
                return $data;
            }
        }

        $object_literal = $this->extract_largest_object( $cleaned );
        if ( ! empty( $object_literal ) ) {
            $data = $this->decode_js_to_json( $object_literal );
            if ( ! empty( $data ) && is_array( $data ) ) {
                foreach ( $data as $value ) {
                    if ( is_array( $value ) && count( $value ) > 1 ) {
                        $first = reset( $value );
                        if ( is_array( $first ) && $this->looks_like_menu_item( $first ) ) {
                            return $value;
                        }
                    }
                }
                return $data;
            }
        }

        return array();
    }

    private function extract_largest_array( $content ) {
        $max_depth = 0;
        $start = -1;
        $best_start = -1;
        $best_end = -1;
        $len = strlen( $content );

        for ( $i = 0; $i < $len; $i++ ) {
            $char = $content[ $i ];
            if ( $char === '[' && $max_depth === 0 ) {
                $start = $i;
                $max_depth = 1;
            } elseif ( $char === '[' && $max_depth > 0 ) {
                $max_depth++;
            } elseif ( $char === ']' && $max_depth > 0 ) {
                $max_depth--;
                if ( $max_depth === 0 && $start >= 0 ) {
                    $current_len = $i - $start;
                    if ( $current_len > ( $best_end - $best_start ) ) {
                        $best_start = $start;
                        $best_end = $i;
                    }
                    $start = -1;
                }
            }
        }

        if ( $best_start >= 0 && $best_end > $best_start ) {
            return substr( $content, $best_start, $best_end - $best_start + 1 );
        }
        return '';
    }

    private function extract_largest_object( $content ) {
        $max_depth = 0;
        $start = -1;
        $best_start = -1;
        $best_end = -1;
        $len = strlen( $content );

        for ( $i = 0; $i < $len; $i++ ) {
            $char = $content[ $i ];
            if ( $char === '{' && $max_depth === 0 ) {
                $start = $i;
                $max_depth = 1;
            } elseif ( $char === '{' && $max_depth > 0 ) {
                $max_depth++;
            } elseif ( $char === '}' && $max_depth > 0 ) {
                $max_depth--;
                if ( $max_depth === 0 && $start >= 0 ) {
                    $current_len = $i - $start;
                    if ( $current_len > ( $best_end - $best_start ) ) {
                        $best_start = $start;
                        $best_end = $i;
                    }
                    $start = -1;
                }
            }
        }

        if ( $best_start >= 0 && $best_end > $best_start ) {
            return substr( $content, $best_start, $best_end - $best_start + 1 );
        }
        return '';
    }

    private function decode_js_to_json( $str ) {
        $str = trim( $str, ';' . " \t\n\r\0\x0B" );

        $data = json_decode( $str, true );
        if ( json_last_error() === JSON_ERROR_NONE && is_array( $data ) ) {
            return $data;
        }

        $str = preg_replace( '/`([^`]*)`/', '"$1"', $str );
        $str = preg_replace( "/'([^']*?)'/", '"$1"', $str );
        $str = preg_replace( '/(\{|,)\s*(\w+)\s*:/', '$1"$2":', $str );
        $str = preg_replace( '/,(\s*[\]}])/', '$1', $str );

        $data = json_decode( $str, true );
        if ( json_last_error() === JSON_ERROR_NONE && is_array( $data ) ) {
            return $data;
        }

        return array();
    }

    private function normalize_items( $data ) {
        if ( isset( $data[0] ) && is_array( $data[0] ) && $this->looks_like_menu_item( $data[0] ) ) {
            return $data;
        }

        foreach ( array( 'items', 'menu', 'menuItems', 'menu_items', 'products', 'data', 'entries' ) as $key ) {
            if ( isset( $data[ $key ] ) && is_array( $data[ $key ] ) ) {
                $first = reset( $data[ $key ] );
                if ( is_array( $first ) && $this->looks_like_menu_item( $first ) ) {
                    return $data[ $key ];
                }
            }
        }

        foreach ( $data as $value ) {
            if ( is_array( $value ) && ! empty( $value ) ) {
                $first = reset( $value );
                if ( is_array( $first ) && $this->looks_like_menu_item( $first ) ) {
                    return $value;
                }
            }
        }

        return $data;
    }

    private function looks_like_menu_item( $item ) {
        $menu_keys = array( 'name', 'title', 'item_name', 'itemName', 'price', 'cost', 'amount',
            'image', 'img', 'photo', 'thumbnail', 'thumb', 'src',
            'category', 'type', 'cat', 'group',
            'description', 'desc', 'details', 'about', 'info',
            'id', 'itemId', 'item_id' );
        $matches = 0;
        foreach ( array_keys( $item ) as $key ) {
            if ( in_array( strtolower( $key ), $menu_keys, true ) ) {
                $matches++;
            }
        }
        return $matches >= 2;
    }

    public function get_js_files() {
        return $this->js_files;
    }

    public function get_menu_data() {
        return $this->menu_data;
    }

    public function has_menu_data() {
        return ! empty( $this->menu_data );
    }
}
