<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'AI_Site_Importer_CSS_Isolator' ) ) {
class AI_Site_Importer_CSS_Isolator {

    private $external_stylesheets = array();
    private $inline_styles        = array();
    private $font_urls            = array();
    private $color_palette        = array();

    public function extract_styles( $html, $source_url = '' ) {
        $this->external_stylesheets = array();
        $this->inline_styles        = array();
        $this->font_urls            = array();
        $this->color_palette        = array();

        $this->extract_link_stylesheets( $html, $source_url );
        $this->extract_inline_style_tags( $html );
        $this->extract_font_urls();
        $this->extract_colors();

        return array(
            'external'  => $this->external_stylesheets,
            'inline'    => $this->inline_styles,
            'fonts'     => $this->font_urls,
            'colors'    => $this->color_palette,
        );
    }

    private function extract_link_stylesheets( $html, $source_url ) {
        $matches = array();
        preg_match_all(
            '/<link\s[^>]*rel=["\']stylesheet["\'][^>]*href=["\']([^"\']+)["\'][^>]*>/is',
            $html,
            $matches
        );
        preg_match_all(
            '/<link\s[^>]*href=["\']([^"\']+)["\'][^>]*rel=["\']stylesheet["\'][^>]*>/is',
            $html,
            $matches
        );

        $base_url = $this->get_base_url( $source_url );

        foreach ( $matches[1] as $url ) {
            $url = trim( $url );
            if ( empty( $url ) ) {
                continue;
            }

            $full_url = $this->resolve_url( $url, $base_url );

            if ( $this->is_external_domain( $full_url ) ) {
                $this->external_stylesheets[] = $full_url;
            }
        }
    }

    private function extract_inline_style_tags( $html ) {
        $matches = array();
        preg_match_all( '/<style[^>]*>(.*?)<\/style>/is', $html, $matches );

        foreach ( $matches[1] as $css ) {
            $css = trim( $css );
            if ( empty( $css ) ) {
                continue;
            }
            $this->inline_styles[] = $this->minify_css( $css );
        }
    }

    private function extract_font_urls() {
        $all_css = implode( "\n", $this->inline_styles );

        $font_matches = array();
        preg_match_all(
            '/@import\s+(?:url\()?["\']?([^"\')\s]+)["\']?\)?/i',
            $all_css,
            $font_matches
        );
        $this->font_urls = array_merge( $this->font_urls, $font_matches[1] );

        $font_face_matches = array();
        preg_match_all(
            '/url\(["\']?([^"\')]+)["\']?\)/i',
            $all_css,
            $font_face_matches
        );
        foreach ( $font_face_matches[1] as $url ) {
            if ( preg_match( '/\.(woff2?|ttf|otf|eot)(\?.*)?$/i', $url ) ) {
                $this->font_urls[] = $url;
            }
        }
    }

    private function extract_colors() {
        $all_css = implode( "\n", $this->inline_styles );

        $color_matches = array();
        preg_match_all(
            '/#([0-9a-fA-F]{3,8})\b/',
            $all_css,
            $color_matches
        );
        foreach ( $color_matches[1] as $hex ) {
            $hex = '#' . $hex;
            if ( ! in_array( $hex, $this->color_palette, true ) ) {
                $this->color_palette[] = $hex;
            }
        }

        $rgb_matches = array();
        preg_match_all(
            '/rgba?\(\s*\d+\s*,\s*\d+\s*,\s*\d+(?:\s*,\s*[\d.]+)?\s*\)/i',
            $all_css,
            $rgb_matches
        );
        foreach ( $rgb_matches[0] as $rgb ) {
            if ( ! in_array( $rgb, $this->color_palette, true ) ) {
                $this->color_palette[] = $rgb;
            }
        }
    }

    public function generate_isolation_styles( $import_id, $styles_data ) {
        $css_parts = array();

        $css_parts[] = '/* AI to WordPress Converter - CSS Isolation for import #' . $import_id . ' */';
        $css_parts[] = '/* Generated: ' . gmdate( 'Y-m-d H:i:s' ) . ' */';

        $css_parts[] = $this->generate_scope_prefix( $import_id );

        if ( ! empty( $styles_data['inline'] ) ) {
            foreach ( $styles_data['inline'] as $css ) {
                $scoped = $this->scope_css( $css, $import_id );
                $css_parts[] = $scoped;
            }
        }

        if ( ! empty( $styles_data['external'] ) ) {
            foreach ( $styles_data['external'] as $url ) {
                $fetched = $this->fetch_stylesheet( $url );
                if ( $fetched ) {
                    $scoped = $this->scope_css( $fetched, $import_id );
                    $css_parts[] = $scoped;
                }
            }
        }

        $css_parts[] = $this->generate_block_overrides( $import_id );
        $css_parts[] = $this->generate_responsive_preservation( $import_id );

        return implode( "\n\n", $css_parts );
    }

    private function generate_scope_prefix( $import_id ) {
        return <<<CSS
.ai-imported-content-{$import_id} {
  all: initial;
  font-family: inherit;
  color: inherit;
  line-height: inherit;
}
.ai-imported-content-{$import_id} * {
  box-sizing: border-box;
}
CSS;
    }

    private function scope_css( $css, $import_id ) {
        $css = $this->strip_comments( $css );
        $css = $this->strip_media_queries( $css );
        $css = $this->strip_keyframes( $css );

        $rules = $this->split_css_rules( $css );
        $scoped_rules = array();

        foreach ( $rules as $rule ) {
            $rule = trim( $rule );
            if ( empty( $rule ) ) {
                continue;
            }

            $selectors_and_body = $this->split_selector_body( $rule );
            if ( ! $selectors_and_body ) {
                continue;
            }

            $selectors = $selectors_and_body['selectors'];
            $body      = $selectors_and_body['body'];

            $scoped_selectors = array();
            foreach ( $selectors as $sel ) {
                $sel = trim( $sel );
                if ( empty( $sel ) ) {
                    continue;
                }
                if ( $this->is_font_face_rule( $sel ) ) {
                    $scoped_selectors[] = $sel;
                    continue;
                }
                $scoped_selectors[] = $this->scope_selector( $sel, $import_id );
            }

            if ( ! empty( $scoped_selectors ) ) {
                $scoped_rules[] = implode( ', ', $scoped_selectors ) . ' { ' . trim( $body ) . ' }';
            }
        }

        return implode( "\n", $scoped_rules );
    }

    private function strip_comments( $css ) {
        return preg_replace( '/\/\*.*?\*\//s', '', $css );
    }

    private function strip_media_queries( $css ) {
        $result = '';
        $depth = 0;
        $current = '';

        $chars = str_split( $css );
        $len = count( $chars );

        for ( $i = 0; $i < $len; $i++ ) {
            $char = $chars[ $i ];

            if ( $char === '{' ) {
                if ( preg_match( '/@media\b/i', $current ) ) {
                    $depth++;
                } else {
                    $result .= $current . $char;
                }
                $current = '';
            } elseif ( $char === '}' ) {
                if ( $depth > 0 ) {
                    $depth--;
                } else {
                    $result .= $current . $char;
                }
                $current = '';
            } else {
                $current .= $char;
            }
        }

        $result .= $current;
        return $result;
    }

    private function strip_keyframes( $css ) {
        $result = '';
        $depth = 0;
        $in_keyframes = false;
        $current = '';

        $chars = str_split( $css );
        $len = count( $chars );

        for ( $i = 0; $i < $len; $i++ ) {
            $char = $chars[ $i ];

            if ( $char === '{' ) {
                if ( preg_match( '/@keyframes\b/i', $current ) ) {
                    $in_keyframes = true;
                    $depth = 1;
                } elseif ( $in_keyframes ) {
                    $depth++;
                } else {
                    $result .= $current . $char;
                }
                $current = '';
            } elseif ( $char === '}' ) {
                if ( $in_keyframes ) {
                    $depth--;
                    if ( $depth === 0 ) {
                        $in_keyframes = false;
                    }
                } else {
                    $result .= $current . $char;
                }
                $current = '';
            } else {
                $current .= $char;
            }
        }

        $result .= $current;
        return $result;
    }

    private function split_css_rules( $css ) {
        $rules = array();
        $depth = 0;
        $current = '';

        $chars = str_split( $css );
        $len = count( $chars );

        for ( $i = 0; $i < $len; $i++ ) {
            $char = $chars[ $i ];

            if ( $char === '{' ) {
                $depth++;
                $current .= $char;
            } elseif ( $char === '}' ) {
                $depth--;
                $current .= $char;
                if ( $depth === 0 ) {
                    $rules[] = $current;
                    $current = '';
                }
            } else {
                $current .= $char;
            }
        }

        if ( ! empty( trim( $current ) ) ) {
            $rules[] = $current;
        }

        return $rules;
    }

    private function split_selector_body( $rule ) {
        $last_brace = strrpos( $rule, '{' );
        if ( $last_brace === false ) {
            return null;
        }

        $selector_str = substr( $rule, 0, $last_brace );
        $body         = substr( $rule, $last_brace + 1, -1 );

        $selectors = explode( ',', $selector_str );
        $selectors = array_map( 'trim', $selectors );

        return array(
            'selectors' => $selectors,
            'body'      => trim( $body ),
        );
    }

    private function scope_selector( $selector, $import_id ) {
        $scope = '.ai-imported-content-' . $import_id;

        $selector = trim( $selector );

        if ( $selector === 'body' || $selector === 'html' || $selector === ':root' ) {
            return $scope;
        }

        if ( $selector === '*' ) {
            return $scope . ' > *';
        }

        if ( preg_match( '/^body\s+/', $selector ) ) {
            return $scope . ' ' . preg_replace( '/^body\s+/', '', $selector );
        }

        if ( $selector[0] === '.' || $selector[0] === '#' || $selector[0] === '[' ) {
            return $scope . ' ' . $selector;
        }

        if ( preg_match( '/^[a-zA-Z]/', $selector ) && ! preg_match( '/^[a-zA-Z]+$/', $selector ) ) {
            return $scope . ' ' . $selector;
        }

        if ( preg_match( '/^[a-zA-Z]+$/', $selector ) ) {
            return $scope . ' ' . $selector;
        }

        return $scope . ' ' . $selector;
    }

    private function is_font_face_rule( $selector ) {
        return stripos( $selector, '@font-face' ) !== false;
    }

    private function generate_block_overrides( $import_id ) {
        return <<<CSS
.ai-imported-content-{$import_id} .wp-block-group {
  all: unset;
  display: block;
}
.ai-imported-content-{$import_id} .wp-block-columns {
  display: flex;
  gap: 1em;
  flex-wrap: wrap;
}
.ai-imported-content-{$import_id} .wp-block-column {
  flex: 1;
  min-width: 0;
}
.ai-imported-content-{$import_id} .wp-block-heading {
  all: unset;
  display: block;
  font-weight: bold;
}
.ai-imported-content-{$import_id} h1 { font-size: 2em; margin: 0.67em 0; }
.ai-imported-content-{$import_id} h2 { font-size: 1.5em; margin: 0.83em 0; }
.ai-imported-content-{$import_id} h3 { font-size: 1.17em; margin: 1em 0; }
.ai-imported-content-{$import_id} h4 { font-size: 1em; margin: 1.33em 0; }
.ai-imported-content-{$import_id} h5 { font-size: 0.83em; margin: 1.67em 0; }
.ai-imported-content-{$import_id} h6 { font-size: 0.67em; margin: 2.33em 0; }
.ai-imported-content-{$import_id} .wp-block-image {
  display: block;
  max-width: 100%;
  margin: 0;
}
.ai-imported-content-{$import_id} .wp-block-image img {
  max-width: 100%;
  height: auto;
  display: block;
}
.ai-imported-content-{$import_id} .wp-block-buttons {
  display: flex;
  gap: 0.5em;
  flex-wrap: wrap;
}
.ai-imported-content-{$import_id} .wp-block-button a {
  display: inline-block;
  padding: 0.5em 1em;
  text-decoration: none;
}
.ai-imported-content-{$import_id} .wp-block-list {
  padding-left: 1.5em;
}
.ai-imported-content-{$import_id} .wp-block-list li {
  margin-bottom: 0.25em;
}
.ai-imported-content-{$import_id} .wp-block-quote {
  border-left: 4px solid;
  margin: 0;
  padding: 1em;
}
.ai-imported-content-{$import_id} .wp-block-separator {
  border-top: 1px solid currentColor;
  margin: 2em 0;
}
.ai-imported-content-{$import_id} .wp-block-code pre {
  background: #f5f5f5;
  padding: 1em;
  overflow-x: auto;
}
CSS;
    }

    private function generate_responsive_preservation( $import_id ) {
        return <<<CSS
@media (max-width: 782px) {
  .ai-imported-content-{$import_id} .wp-block-columns {
    flex-direction: column;
  }
  .ai-imported-content-{$import_id} .wp-block-column {
    width: 100% !important;
    flex: none !important;
  }
}
@media (max-width: 600px) {
  .ai-imported-content-{$import_id} {
    padding: 0.5em;
    font-size: 14px;
  }
  .ai-imported-content-{$import_id} .wp-block-buttons {
    flex-direction: column;
  }
  .ai-imported-content-{$import_id} .wp-block-button {
    width: 100%;
  }
}
CSS;
    }

    public function generate_frontend_css( $import_id ) {
        $css = $this->get_stored_styles( $import_id );
        if ( empty( $css ) ) {
            return '';
        }

        return '<style id="ai-importer-css-' . $import_id . '">'
            . $this->escape_for_html( $css )
            . '</style>';
    }

    public function store_import_styles( $import_id, $styles_data ) {
        $css = $this->generate_isolation_styles( $import_id, $styles_data );
        update_post_meta( $import_id, '_ai_importer_isolated_css', wp_slash( $css ) );
        update_post_meta( $import_id, '_ai_importer_external_fonts', $styles_data['fonts'] );
        update_post_meta( $import_id, '_ai_importer_color_palette', $styles_data['colors'] );

        return $css;
    }

    private function get_stored_styles( $import_id ) {
        return get_post_meta( $import_id, '_ai_importer_isolated_css', true );
    }

    public function inject_frontend_styles() {
        global $post;

        if ( ! $post || ! is_singular() ) {
            return;
        }

        $css = $this->get_stored_styles( $post->ID );
        if ( empty( $css ) ) {
            return;
        }

        echo '<style id="ai-importer-css-' . $post->ID . '">';
        echo $this->escape_for_html( $css );
        echo '</style>' . "\n";

        $fonts = get_post_meta( $post->ID, '_ai_importer_external_fonts', true );
        if ( ! empty( $fonts ) && is_array( $fonts ) ) {
            foreach ( $fonts as $font_url ) {
                $font_url = esc_url( $font_url );
                if ( ! empty( $font_url ) ) {
                    echo '<link rel="stylesheet" href="' . $font_url . '" />' . "\n";
                }
            }
        }
    }

    private function fetch_stylesheet( $url ) {
        $cached = get_transient( 'ai_importer_css_' . md5( $url ) );
        if ( $cached !== false ) {
            return $cached;
        }

        $response = ( apply_filters( 'ais_allow_private_fetch', false, $url ) ? 'wp_remote_get' : 'wp_safe_remote_get' )( $url, array(
            'timeout'    => 15,
            'user-agent' => 'Mozilla/5.0 (compatible; AI to WordPress Converter)',
            'sslverify'  => true,
        ) );

        if ( is_wp_error( $response ) ) {
            return '';
        }

        $status = wp_remote_retrieve_response_code( $response );
        if ( $status !== 200 ) {
            return '';
        }

        $body = wp_remote_retrieve_body( $response );
        $body = $this->minify_css( $body );

        set_transient( 'ai_importer_css_' . md5( $url ), $body, DAY_IN_SECONDS );

        return $body;
    }

    private function minify_css( $css ) {
        $css = $this->strip_comments( $css );
        $css = preg_replace( '/\s+/', ' ', $css );
        $css = preg_replace( '/\s*([{}:;,])\s*/', '$1', $css );
        $css = preg_replace( '/;}/', '}', $css );
        $css = preg_replace( '/:0(px|em|rem|%)/', ':0', $css );
        $css = preg_replace( '/\s*>\s*/', '>', $css );
        return trim( $css );
    }

    private function get_base_url( $url ) {
        $parsed = parse_url( $url );
        if ( ! $parsed ) {
            return '';
        }
        $scheme = isset( $parsed['scheme'] ) ? $parsed['scheme'] : 'https';
        $host   = isset( $parsed['host'] ) ? $parsed['host'] : '';
        return $scheme . '://' . $host;
    }

    private function resolve_url( $url, $base_url ) {
        if ( preg_match( '/^https?:\/\//i', $url ) ) {
            return $url;
        }
        if ( preg_match( '/^\/\//', $url ) ) {
            return 'https:' . $url;
        }
        if ( preg_match( '/^\//', $url ) ) {
            return $base_url . $url;
        }
        return rtrim( $base_url, '/' ) . '/' . ltrim( $url, './' );
    }

    private function is_external_domain( $url ) {
        $parsed_home = parse_url( home_url() );
        $parsed_url  = parse_url( $url );

        if ( ! $parsed_url || ! isset( $parsed_url['host'] ) ) {
            return false;
        }

        return strtolower( $parsed_url['host'] ) !== strtolower( $parsed_home['host'] );
    }

    private function escape_for_html( $css ) {
        $css = str_replace( array( '/*', '*/' ), array( '/*', '*/' ), $css );
        return esc_html( $css );
    }
}
}

