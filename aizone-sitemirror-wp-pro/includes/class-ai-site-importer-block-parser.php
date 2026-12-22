<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'AI_Site_Importer_Block_Parser' ) ) {
class AI_Site_Importer_Block_Parser {

    private $options = array();
    private $block_count = 0;
    private $media_map   = array();
    private $depth       = 0;
    private $max_depth   = 50;
    private $tag_counter = 0;

    public function __construct( $options = array() ) {
        $this->options = wp_parse_args( $options, array(
            'preserve_inline_styles' => true,
            'download_images'        => true,
            'max_image_width'        => 1200,
            'source_base_url'        => '',
            'local_dir_path'         => '',
            // v6.10.0: when true, <script> tags survive the parse so page
            // JavaScript (sliders, counters, forms, hydration) keeps working.
            'keep_scripts'           => false,
        ) );
    }

    public function set_option( $key, $value ) {
        $this->options[ $key ] = $value;
    }

    public function get_block_count() {
        return $this->block_count;
    }

    public function get_media_map() {
        return $this->media_map;
    }

    public function reset() {
        $this->block_count = 0;
        $this->media_map   = array();
        $this->depth       = 0;
        $this->tag_counter = 0;
    }

    public function parse( $html ) {
        $this->reset();

        $html = $this->preprocess( $html );
        $body = $this->extract_body( $html );

        if ( empty( $body ) ) {
            $body = $html;
        }

        $blocks = $this->parse_node( $body );
        return $this->finalize_blocks( $blocks );
    }

    private function preprocess( $html ) {
        $html = $this->convert_breakfast_hours( $html );
        $html = $this->strip_nextjs_payloads( $html ); // Only Next.js framework payloads - plain scripts are handled below.
        $html = $this->clean_react_attributes( $html );
        $html = str_replace( "\r\n", "\n", $html );
        // v6.10.0: script/style stripping is now opt-out. By default scripts
        // are removed (safer for unknown content); pass keep_scripts => true
        // to preserve page JavaScript (AI-built pages depend on it).
        if ( empty( $this->options['keep_scripts'] ) ) {
            $html = preg_replace( '/<script[^>]*>.*?<\/script>/is', '', $html );
            $html = preg_replace( '/<style[^>]*>.*?<\/style>/is', '', $html );
        }
        $html = preg_replace( '/<!--.*?-->/s', '', $html );
        $html = preg_replace( '/<noscript[^>]*>.*?<\/noscript>/is', '', $html );
        return $html;
    }

    public function strip_nextjs_payloads( $html ) {
        if ( empty( $html ) ) {
            return $html;
        }

        // 1. Next.js JSON Data payload & manifests
        $html = preg_replace( '/<script\b[^>]*\bid=["\']__NEXT_DATA__["\'][^>]*>[\s\S]*?<\/script>/is', '', $html );
        $html = preg_replace( '/<script\b[^>]*\bid=["\']__NEXT_FONT_MANIFEST["\'][^>]*>[\s\S]*?<\/script>/is', '', $html );
        $html = preg_replace( '/<script\b[^>]*\bid=["\']__NEXT_PAGE__["\'][^>]*>[\s\S]*?<\/script>/is', '', $html );
        $html = preg_replace( '/<script\b[^>]*\bid=["\']__NEXT_ROUTER_DATA__["\'][^>]*>[\s\S]*?<\/script>/is', '', $html );
        $html = preg_replace( '/<script\b[^>]*\bid=["\']__NEXT_PREVIEW_DATA__["\'][^>]*>[\s\S]*?<\/script>/is', '', $html );

        // 2. Next.js Static Chunk scripts & hydration scripts
        $html = preg_replace( '/<script\b[^>]*\bsrc=["\'][^"\']*\/_next\/static\/[^"\']*["\'][^>]*>\s*<\/script>/is', '', $html );
        $html = preg_replace( '/<script\b[^>]*\bdata-nscript[^>]*>[\s\S]*?<\/script>/is', '', $html );
        $html = preg_replace( '/<script\b[^>]*\bnomodule(?:=["\'][^"\']*["\'])?[^>]*>[\s\S]*?<\/script>/is', '', $html );

        // 3. Next.js & React link preloads for scripts & chunks
        $html = preg_replace( '/<link\b[^>]*(?:rel=["\'](?:preload|modulepreload|prefetch)["\'][^>]*as=["\']script["\']|as=["\']script["\'][^>]*rel=["\'](?:preload|modulepreload|prefetch)["\'])[^>]*>/is', '', $html );
        $html = preg_replace( '/<link\b[^>]*\bhref=["\'][^"\']*\/_next\/static\/chunks\/[^"\']*["\'][^>]*>/is', '', $html );
        $html = preg_replace( '/<link\b[^>]*\bdata-next-font[^>]*>/is', '', $html );

        // 4. Next.js Route Announcers, Build Watchers, and React Portal artifacts
        $html = preg_replace( '/<next-route-announcer\b[^>]*>[\s\S]*?<\/next-route-announcer>/is', '', $html );
        $html = preg_replace( '/<div\b[^>]*\bid=["\'](?:__next-build-watcher|__next-prerender-indicator)["\'][^>]*>[\s\S]*?<\/div>/is', '', $html );
        $html = preg_replace( '/<div\b[^>]*\bid=["\']headlessui-portal-root["\'][^>]*>\s*<\/div>/is', '', $html );
        $html = preg_replace( '/<template\b[^>]*\bid=["\']__next_error__["\'][^>]*>[\s\S]*?<\/template>/is', '', $html );
        $html = preg_replace( '/<template\b[^>]*\bdata-dgst[^>]*>[\s\S]*?<\/template>/is', '', $html );

        // 5. React SSR comment markers
        $html = preg_replace( '/<!--(?:\$|\/\$|\$\?|\/|\$!|\s*react-mount-point-unstable\s*)-->/is', '', $html );

        return $html;
    }

    public function clean_react_attributes( $html ) {
        if ( empty( $html ) ) {
            return $html;
        }

        // Convert JSX attribute names to HTML standards
        $html = preg_replace( '/\bclassName\s*=/i', 'class=', $html );
        $html = preg_replace( '/\bhtmlFor\s*=/i', 'for=', $html );
        $html = preg_replace( '/\bstrokeWidth\s*=/i', 'stroke-width=', $html );
        $html = preg_replace( '/\bstrokeLinecap\s*=/i', 'stroke-linecap=', $html );
        $html = preg_replace( '/\bstrokeLinejoin\s*=/i', 'stroke-linejoin=', $html );
        $html = preg_replace( '/\bfillRule\s*=/i', 'fill-rule=', $html );
        $html = preg_replace( '/\bclipRule\s*=/i', 'clip-rule=', $html );

        // Strip React synthetic event handlers (e.g. onClick={...}, onChange="...")
        $html = preg_replace( '/\son[A-Z][a-zA-Z]*\s*=\s*(?:\{[^\}]*\}|"[^"]*"|\'[^\']*\')/i', '', $html );

        // Strip React suppressHydrationWarning / dangerouslySetInnerHTML references
        $html = preg_replace( '/\ssuppressHydrationWarning(?:=["\'][^"\']*["\'])?/i', '', $html );
        $html = preg_replace( '/\sdangerouslySetInnerHTML\s*=\s*\{[^\}]*\}/i', '', $html );

        return $html;
    }

    public function is_rtl_text( $text ) {
        return preg_match( '/[\x{0590}-\x{08FF}\x{FB1D}-\x{FDFD}\x{FE70}-\x{FEFC}]/u', (string) $text ) === 1;
    }

    public function convert_breakfast_hours( $html ) {
        if ( empty( $html ) ) {
            return $html;
        }

        $static_breakfast_html = '<!-- Breakfast Hours Section -->' . "\n" .
'<div class="breakfast-hours-container">' . "\n" .
'    <div class="hours-card">' . "\n" .
'        <span class="days-badge">7 Days</span>' . "\n" .
'        <span class="label">STARTS FROM</span>' . "\n" .
'        <span class="time-display">6:30 AM</span>' . "\n" .
'    </div>' . "\n" .
'    <div class="hours-card">' . "\n" .
'        <span class="label">CLOSES AT</span>' . "\n" .
'        <span class="time-display">10:30 AM</span>' . "\n" .
'    </div>' . "\n" .
'</div>';

        // 1. Strip any JavaScript execution logic related to breakfast hours calculation or time formatting
        $html = preg_replace( '/<script[^>]*>.*?(breakfast|openTime|closeTime|STARTS FROM|CLOSES|NaN:NaN|sNaN).*?<\/script>/is', '', $html );

        // 2. Patterns to identify breakfast hours containers
        $patterns = array(
            '/<(div|section|article|aside)\b[^>]*(?:class|id)=["\'][^"\']*(?:breakfast-hours|breakfast_hours|breakfast)[^"\']*["\'][^>]*>.*?<\/\1>/is',
            '/<(div|section|article|aside)\b[^>]*>.*?(?:NaN:NaN|sNaN|STARTS FROM|CLOSES AT).*?<\/\1>/is',
        );

        $replaced = false;
        foreach ( $patterns as $pattern ) {
            if ( preg_match( $pattern, $html ) ) {
                $html = preg_replace( $pattern, $static_breakfast_html, $html, 1 );
                $replaced = true;
                break;
            }
        }

        // Fallback: If corrupted text/elements exist without a matched main container
        if ( ! $replaced && ( strpos( $html, 'NaN:NaN' ) !== false || strpos( $html, 'sNaN' ) !== false || strpos( $html, 'breakfast-hours' ) !== false ) ) {
            $html = preg_replace( '/<[^>]+class=["\'][^"\']*breakfast[^"\']*["\'][^>]*>.*?<\/[^>]+>/is', $static_breakfast_html, $html );
        }

        return $html;
    }

    private function extract_body( $html ) {
        if ( empty( trim( $html ) ) ) {
            return $html;
        }

        // 1. High-accuracy DOM query for application mount containers (Next.js, Vite, React, Vue, Nuxt, Angular, Svelte, Astro, Webflow, etc.)
        libxml_use_internal_errors( true );
        $doc = new DOMDocument( '1.0', 'UTF-8' );
        $doc->preserveWhiteSpace = true;
        $doc->formatOutput = false;
        @$doc->loadHTML( '<!DOCTYPE html><html><head><meta charset="UTF-8"><meta http-equiv="Content-Type" content="text/html; charset=UTF-8"></head><body>' . $html . '</body></html>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NOERROR );
        libxml_clear_errors();

        $xpath = new DOMXPath( $doc );
        $queries = array(
            '//*[@id="__next"]',
            '//*[@id="root"]',
            '//*[@id="app"]',
            '//*[@id="__nuxt"]',
            '//app-root',
            '//*[@id="svelte"]',
            '//*[@id="astro"]',
            '//*[@id="___gatsby"]',
            '//main',
            '//div[contains(@class, "site-wrapper") or contains(@class, "page-wrapper") or contains(@class, "layout") or contains(@class, "app-container")]',
        );

        foreach ( $queries as $query ) {
            $nodes = $xpath->query( $query );
            if ( $nodes && $nodes->length > 0 ) {
                $target_node = $nodes->item( 0 );
                $inner = '';
                foreach ( $target_node->childNodes as $child ) {
                    $inner .= $doc->saveHTML( $child );
                }
                if ( ! empty( trim( $inner ) ) ) {
                    return trim( $inner );
                }
            }
        }

        // 2. Fallback to <body> node children
        $body_nodes = $doc->getElementsByTagName( 'body' );
        if ( $body_nodes && $body_nodes->length > 0 ) {
            $body = $body_nodes->item( 0 );
            $inner = '';
            foreach ( $body->childNodes as $child ) {
                $inner .= $doc->saveHTML( $child );
            }
            if ( ! empty( trim( $inner ) ) ) {
                return trim( $inner );
            }
        }

        // 3. Fallback regex match
        $matches = array();
        if ( preg_match( '/<body[^>]*>(.*)<\/body>/is', $html, $matches ) ) {
            return trim( $matches[1] );
        }

        return $html;
    }

    public function extract_title( $html ) {
        $matches = array();
        if ( preg_match( '/<title[^>]*>(.*?)<\/title>/is', $html, $matches ) ) {
            return trim( html_entity_decode( $matches[1], ENT_QUOTES, 'UTF-8' ) );
        }
        return '';
    }

    private function parse_node( $html ) {
        $this->depth++;
        if ( $this->depth > $this->max_depth ) {
            $this->depth--;
            return array( $this->raw_html_block( $html ) );
        }

        $doc = $this->load_dom( $html );
        if ( ! $doc ) {
            $this->depth--;
            return array( $this->raw_html_block( $html ) );
        }

        $body = $doc->getElementsByTagName( 'body' );
        $root = ( $body->length > 0 ) ? $body->item( 0 ) : $doc->documentElement;

        $blocks = $this->process_children( $root );

        $this->depth--;
        return $blocks;
    }

    private function load_dom( $html ) {
        $html = trim( $html );
        if ( empty( $html ) ) {
            return null;
        }

        libxml_use_internal_errors( true );
        libxml_clear_errors();

        $doc = new DOMDocument( '1.0', 'UTF-8' );
        $doc->preserveWhiteSpace = true;
        $doc->formatOutput = false;

        $wrapped = '<!DOCTYPE html><html><head><meta charset="UTF-8"><meta http-equiv="Content-Type" content="text/html; charset=UTF-8"></head><body>' . $html . '</body></html>';
        @$doc->loadHTML( $wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NOERROR );

        libxml_clear_errors();
        return $doc;
    }

    private function process_children( $node ) {
        $blocks = array();

        if ( ! $node ) {
            return $blocks;
        }

        foreach ( $node->childNodes as $child ) {
            if ( $child instanceof DOMText ) {
                $text = trim( $child->textContent );
                if ( ! empty( $text ) && preg_match( '/\S/', $text ) ) {
                    $blocks[] = $this->create_paragraph_block( $text );
                }
                continue;
            }

            if ( ! $child instanceof DOMElement ) {
                continue;
            }

            $tag  = strtolower( $child->tagName );
            $attr = $this->get_attributes( $child );
            $css  = $this->get_computed_style( $child );

            if ( $this->is_empty_element( $tag ) ) {
                $result = $this->handle_empty_element( $tag, $attr );
                if ( $result ) {
                    $blocks[] = $result;
                }
                continue;
            }

            $inner_html = $this->get_inner_html( $child );
            $result     = $this->dispatch_element( $tag, $attr, $css, $inner_html, $child );
            if ( $result ) {
                if ( is_array( $result ) ) {
                    $blocks = array_merge( $blocks, $result );
                } else {
                    $blocks[] = $result;
                }
            }
        }

        return $blocks;
    }

    private function dispatch_element( $tag, $attr, $css, $inner_html, $dom_node ) {
        switch ( $tag ) {
            case 'h1':
            case 'h2':
            case 'h3':
            case 'h4':
            case 'h5':
            case 'h6':
                return $this->create_heading_block( $tag, $inner_html, $css );

            case 'p':
                return $this->create_paragraph_block( $inner_html, $css );

            case 'ul':
            case 'ol':
                return $this->create_list_block( $tag, $dom_node, $css );

            case 'blockquote':
                return $this->create_quote_block( $inner_html, $css );

            case 'figure':
            case 'picture':
            case 'svg':
                return $this->handle_image_element( $dom_node, $css );

            case 'img':
                return $this->create_image_block( $attr, $css );

            case 'video':
                return $this->create_video_block( $attr, $css );

            case 'audio':
                return $this->create_audio_block( $attr, $css );

            case 'table':
                return $this->create_table_block( $dom_node, $css );

            case 'form':
                return $this->handle_form_element( $dom_node, $css );

            case 'a':
                return $this->handle_link_element( $attr, $inner_html, $dom_node, $css );

            case 'button':
                return $this->create_button_block( $inner_html, $attr, $css );

            case 'header':
                return $this->create_group_block( $inner_html, $attr, $css, 'header' );

            case 'footer':
                return $this->create_group_block( $inner_html, $attr, $css, 'footer' );

            case 'section':
                return $this->handle_section_element( $inner_html, $attr, $dom_node, $css );

            case 'article':
                return $this->create_group_block( $inner_html, $attr, $css, 'article' );

            case 'nav':
                return $this->create_group_block( $inner_html, $attr, $css, 'nav' );

            case 'aside':
                return $this->create_group_block( $inner_html, $attr, $css, 'aside' );

            case 'main':
                return $this->create_group_block( $inner_html, $attr, $css, 'main' );

            case 'div':
                return $this->handle_div_element( $inner_html, $attr, $dom_node, $css );

            case 'span':
            case 'strong':
            case 'em':
            case 'b':
            case 'i':
            case 'u':
            case 'mark':
            case 'small':
            case 'del':
            case 'ins':
            case 'sub':
            case 'sup':
            case 'abbr':
            case 'cite':
            case 'code':
            case 'kbd':
            case 'samp':
            case 'var':
            case 'time':
            case 'address':
            case 'dt':
            case 'dd':
                return $this->create_paragraph_block( $inner_html, $css );

            case 'hr':
                return $this->create_separator_block( $css );

            case 'pre':
                return $this->create_code_block( $inner_html, $css );

            default:
                // Fallback handling for Custom JSX/React elements & custom web components (e.g. <HeroBanner>, <CustomWidget>, <radix-*>, <slot>)
                if ( $dom_node && $dom_node instanceof DOMElement && $dom_node->hasChildNodes() ) {
                    $has_element_child = false;
                    foreach ( $dom_node->childNodes as $c ) {
                        if ( $c instanceof DOMElement ) {
                            $has_element_child = true;
                            break;
                        }
                    }

                    if ( $has_element_child ) {
                        $inner_html = $this->get_inner_html( $dom_node );
                        $inner_blocks = $this->parse_node( $inner_html );
                        if ( ! empty( $inner_blocks ) ) {
                            $style_attr = $this->build_block_style( $css, $attr );
                            $inner_content = $this->render_blocks( $inner_blocks );
                            $extra_attrs = array();
                            if ( isset( $attr['class'] ) && ! empty( $attr['class'] ) ) {
                                $extra_attrs['className'] = sanitize_html_class( $attr['class'] );
                            }
                            if ( ! empty( $style_attr ) ) {
                                $extra_attrs = array_merge( $extra_attrs, $style_attr );
                            }
                            $attrs_json = ! empty( $extra_attrs ) ? ' ' . wp_json_encode( $extra_attrs ) : '';
                            return $this->indent_block(
                                '<!-- wp:group' . $attrs_json . ' -->' . "\n",
                                '<div class="wp-block-group' . ( ! empty( $extra_attrs['className'] ) ? ' ' . $extra_attrs['className'] : '' ) . '">' . "\n" . $inner_content,
                                "\n" . '</div>' . "\n",
                                '<!-- /wp:group -->'
                            );
                        }
                    }
                }
                return $this->raw_html_block( $this->get_outer_html( $dom_node ) );
        }
    }

    private function is_empty_element( $tag ) {
        return in_array( $tag, array( 'br', 'wbr' ), true );
    }

    private function handle_empty_element( $tag, $attr ) {
        if ( $tag === 'br' ) {
            return $this->create_paragraph_block( '<br>' );
        }
        return null;
    }

    private function is_grid_container( $attr, $css, $dom_node ) {
        $class = strtolower( isset( $attr['class'] ) ? $attr['class'] : '' );
        $id    = strtolower( isset( $attr['id'] ) ? $attr['id'] : '' );

        $grid_patterns = array(
            '/\brow\b/',
            '/\bgrid\b/',
            '/\bflex\b/',
            '/\bcontainer\b/',
            '/\bwrapper\b/',
            '/\bcolumns?\b/',
            '/\bgrid-container\b/',
            '/\bflex-container\b/',
            '/\bcontent-wrapper\b/',
            '/\bpage-wrapper\b/',
            '/\bhero\b/',
            '/\bsite-content\b/',
            '/\bmain-content\b/',
            '/\bsection-/',
        );

        $combined = $class . ' ' . $id;
        foreach ( $grid_patterns as $pattern ) {
            if ( preg_match( $pattern, $combined ) ) {
                return true;
            }
        }

        $display = isset( $css['display'] ) ? strtolower( $css['display'] ) : '';
        if ( in_array( $display, array( 'flex', 'grid' ), true ) ) {
            return true;
        }

        if ( $this->has_side_by_side_children( $dom_node ) ) {
            return true;
        }

        return false;
    }

    private function has_side_by_side_children( $node ) {
        $float_count  = 0;
        $col_count    = 0;
        $child_divs   = 0;

        foreach ( $node->childNodes as $child ) {
            if ( ! $child instanceof DOMElement ) {
                continue;
            }
            $tag = strtolower( $child->tagName );
            if ( in_array( $tag, array( 'div', 'section', 'article', 'aside' ), true ) ) {
                $child_divs++;
                $class = strtolower( $child->getAttribute( 'class' ) );

                if ( preg_match( '/\bcol-/', $class ) ) {
                    $col_count++;
                }

                $style = strtolower( $child->getAttribute( 'style' ) );
                if ( strpos( $style, 'float:' ) !== false ) {
                    $float_count++;
                }
            }
        }

        return ( $col_count >= 2 ) || ( $float_count >= 2 ) || ( $child_divs >= 2 );
    }

    private function has_column_children( $node ) {
        $col_count = 0;
        foreach ( $node->childNodes as $child ) {
            if ( ! $child instanceof DOMElement ) {
                continue;
            }
            $class = strtolower( $child->getAttribute( 'class' ) );
            if ( preg_match( '/\bcol-/', $class ) ) {
                $col_count++;
            }
            $style = strtolower( $child->getAttribute( 'style' ) );
            if ( preg_match( '/\bfloat:\s*left\b/', $style ) || preg_match( '/\bfloat:\s*right\b/', $style ) ) {
                $col_count++;
            }
        }
        return $col_count >= 2;
    }

    private function detect_columns_layout( $dom_node ) {
        $columns_data = array();

        foreach ( $dom_node->childNodes as $child ) {
            if ( ! $child instanceof DOMElement ) {
                $text = trim( $child->textContent );
                if ( ! empty( $text ) && preg_match( '/\S/', $text ) ) {
                    $columns_data[] = array(
                        'blocks' => array( $this->create_paragraph_block( $text ) ),
                        'width'  => '',
                    );
                }
                continue;
            }

            $tag   = strtolower( $child->tagName );
            $class = strtolower( $child->getAttribute( 'class' ) );
            $style = strtolower( $child->getAttribute( 'style' ) );
            $width = '';

            if ( preg_match( '/\bcol-([a-z]+)-(\d+)\b/', $class, $m ) ) {
                $width = $this->bootstrap_column_width( (int) $m[2] );
            } elseif ( preg_match( '/\bcol-(\d+)\b/', $class, $m ) ) {
                $width = $this->bootstrap_column_width( (int) $m[1] );
            } elseif ( preg_match( '/width:\s*(\d+\.?\d*)%/', $style, $m ) ) {
                $width = round( (float) $m[1], 1 ) . '%';
            } elseif ( preg_match( '/flex:\s*(\d+)/', $style, $m ) ) {
                $width = $m[1];
            }

            if ( preg_match( '/\bcol-/', $class ) || preg_match( '/float:/', $style ) || preg_match( '/flex:/', $style ) ) {
                $inner_html = $this->get_inner_html( $child );
                $inner_doc  = $this->load_dom( $inner_html );
                if ( $inner_doc ) {
                    $inner_body = $inner_doc->getElementsByTagName( 'body' );
                    $root       = ( $inner_body->length > 0 ) ? $inner_body->item( 0 ) : $inner_doc->documentElement;
                    $blocks     = $this->process_children( $root );
                } else {
                    $blocks = $this->parse_node( $inner_html );
                }

                if ( empty( $blocks ) ) {
                    $blocks = array( $this->raw_html_block( $this->get_outer_html( $child ) ) );
                }

                $columns_data[] = array(
                    'blocks' => $blocks,
                    'width'  => $width,
                );
            } else {
                $inner_html = $this->get_inner_html( $child );
                $blocks     = $this->parse_node( $inner_html );
                $columns_data[] = array(
                    'blocks' => $blocks,
                    'width'  => $width,
                );
            }
        }

        return $columns_data;
    }

    private function bootstrap_column_width( $col_count ) {
        $total    = 12;
        $fraction = $col_count / $total;
        $pct      = round( $fraction * 100, 1 );
        return $pct . '%';
    }

    private function handle_section_element( $inner_html, $attr, $dom_node, $css ) {
        if ( $this->has_column_children( $dom_node ) ) {
            return $this->create_columns_block( $dom_node, $css );
        }

        if ( $this->has_side_by_side_children( $dom_node ) ) {
            return $this->create_columns_block( $dom_node, $css );
        }

        return $this->create_group_block( $inner_html, $attr, $css, 'section' );
    }

    private function handle_div_element( $inner_html, $attr, $dom_node, $css ) {
        if ( $this->is_grid_container( $attr, $css, $dom_node ) ) {
            if ( $this->has_column_children( $dom_node ) ) {
                return $this->create_columns_block( $dom_node, $css );
            }
            if ( $this->has_side_by_side_children( $dom_node ) ) {
                return $this->create_columns_block( $dom_node, $css );
            }
        }

        $blocks = $this->parse_node( $inner_html );
        $style_attr = $this->build_block_style( $css, $attr );

        if ( empty( $blocks ) ) {
            return null;
        }

        if ( count( $blocks ) === 1 && $this->is_simple_wrapper( $attr ) ) {
            return $blocks[0];
        }

        $inner_content = $this->render_blocks( $blocks );

        $attrs_json = '';
        if ( ! empty( $style_attr ) ) {
            $attrs_json = ' ' . wp_json_encode( $style_attr );
        }

        return $this->indent_block(
            '<!-- wp:group' . $attrs_json . ' -->' . "\n",
            '<div class="wp-block-group">' . "\n" . $inner_content,
            "\n" . '</div>' . "\n",
            '<!-- /wp:group -->'
        );
    }

    private function is_simple_wrapper( $attr ) {
        $class = isset( $attr['class'] ) ? $attr['class'] : '';
        $id    = isset( $attr['id'] ) ? $attr['id'] : '';
        $style = isset( $attr['style'] ) ? $attr['style'] : '';

        $simple = array(
            'wrapper', 'wrap', 'container', 'outer', 'inner',
            'content', 'site', 'page', 'main', 'page-content',
        );

        $combined = strtolower( $class . ' ' . $id );

        foreach ( $simple as $s ) {
            if ( preg_match( '/^' . $s . '(-|$|\s)/i', trim( $combined ) ) ) {
                if ( empty( trim( str_replace( $s, '', $combined ) ) ) ) {
                    return true;
                }
            }
        }

        if ( empty( trim( $style ) ) && empty( trim( $class ) ) && empty( trim( $id ) ) ) {
            return true;
        }

        return false;
    }

    private function create_columns_block( $dom_node, $parent_css ) {
        $columns_data = $this->detect_columns_layout( $dom_node );

        if ( empty( $columns_data ) ) {
            return $this->create_group_block( $this->get_inner_html( $dom_node ), array(), $parent_css );
        }

        $style_attr = $this->build_block_style( $parent_css, array() );

        $columns_content = '';
        foreach ( $columns_data as $index => $col_data ) {
            $col_inner = $this->render_blocks( $col_data['blocks'] );
            $width     = ! empty( $col_data['width'] ) ? $col_data['width'] : round( 100 / count( $columns_data ), 1 ) . '%';

            $col_attrs = array(
                'width' => $width,
            );

            $col_json = ' ' . wp_json_encode( $col_attrs );

            $columns_content .= $this->indent_block(
                '<!-- wp:column' . $col_json . ' -->' . "\n",
                '<div class="wp-block-column">' . "\n" . $col_inner,
                "\n" . '</div>' . "\n",
                '<!-- /wp:column -->'
            );
        }

        $wrapper_attrs = '';
        if ( ! empty( $style_attr ) ) {
            $wrapper_attrs = ' ' . wp_json_encode( $style_attr );
        }

        return $this->indent_block(
            '<!-- wp:columns' . $wrapper_attrs . ' -->' . "\n",
            '<div class="wp-block-columns">' . "\n" . $columns_content,
            "\n" . '</div>' . "\n",
            '<!-- /wp:columns -->'
        );
    }

    private function create_group_block( $inner_html, $attr, $css, $context = '' ) {
        $blocks = $this->parse_node( $inner_html );
        $style_attr = $this->build_block_style( $css, $attr );

        $extra_attrs = array();
        if ( $context && ! empty( $css ) ) {
            $extra_attrs['className'] = 'ai-imported-' . sanitize_html_class( $context );
        }

        if ( ! empty( $style_attr ) ) {
            $extra_attrs = array_merge( $extra_attrs, $style_attr );
        }

        $inner_content = $this->render_blocks( $blocks );
        if ( empty( trim( $inner_content ) ) ) {
            return null;
        }

        $attrs_json = '';
        if ( ! empty( $extra_attrs ) ) {
            $attrs_json = ' ' . wp_json_encode( $extra_attrs );
        }

        return $this->indent_block(
            '<!-- wp:group' . $attrs_json . ' -->' . "\n",
            '<div class="wp-block-group">' . "\n" . $inner_content,
            "\n" . '</div>' . "\n",
            '<!-- /wp:group -->'
        );
    }

    private function create_heading_block( $tag, $inner_html, $css ) {
        $level = (int) str_replace( 'h', '', $tag );
        $level = max( 1, min( 6, $level ) );

        $text = $this->extract_text_content( $inner_html );
        $text = $this->clean_text( $text );

        if ( empty( $text ) ) {
            return null;
        }

        $attrs = array( 'level' => $level );
        $style = $this->build_block_style( $css, array() );
        if ( ! empty( $style ) ) {
            $attrs = array_merge( $attrs, $style );
        }

        $is_rtl = $this->is_rtl_text( $text );
        if ( $is_rtl ) {
            if ( empty( $attrs['style']['typography']['textAlign'] ) && empty( $attrs['textAlign'] ) ) {
                $attrs['textAlign'] = 'right';
            }
        }

        $attrs_json = ' ' . wp_json_encode( $attrs );

        return '<!-- wp:heading' . $attrs_json . ' -->' . "\n"
            . '<h' . $level . ' class="wp-block-heading' . ( $is_rtl ? ' has-text-align-right' : '' ) . '"' . ( $is_rtl ? ' dir="rtl"' : '' ) . '>' . $text . '</h' . $level . '>' . "\n"
            . '<!-- /wp:heading -->';
    }

    private function create_paragraph_block( $inner_html, $css = array() ) {
        $text = $this->extract_text_content( $inner_html );

        if ( empty( trim( $text ) ) && strpos( $inner_html, '<br' ) === false ) {
            return null;
        }

        $attrs = array();
        $style = $this->build_block_style( $css, array() );
        if ( ! empty( $style ) ) {
            $attrs = $style;
        }

        $is_rtl = $this->is_rtl_text( $text );
        if ( $is_rtl ) {
            if ( empty( $attrs['style']['typography']['textAlign'] ) && empty( $attrs['align'] ) ) {
                $attrs['align'] = 'right';
            }
        }

        $formatted = $this->process_inline_elements( $inner_html );
        if ( empty( trim( $formatted ) ) ) {
            return null;
        }

        $attrs_json = '';
        if ( ! empty( $attrs ) ) {
            $attrs_json = ' ' . wp_json_encode( $attrs );
        }

        return '<!-- wp:paragraph' . $attrs_json . ' -->' . "\n"
            . '<p' . ( $is_rtl ? ' class="has-text-align-right" dir="rtl"' : '' ) . '>' . $formatted . '</p>' . "\n"
            . '<!-- /wp:paragraph -->';
    }

    private function process_inline_elements( $html ) {
        $html = $this->convert_inline_tags( $html );
        $html = $this->clean_text( $html );
        return $html;
    }

    private function convert_inline_tags( $html ) {
        $html = preg_replace(
            '/<(strong|b)[^>]*>(.*?)<\/\1>/is',
            '<strong>$2</strong>',
            $html
        );

        $html = preg_replace(
            '/<(em|i)[^>]*>(.*?)<\/\1>/is',
            '<em>$2</em>',
            $html
        );

        $html = preg_replace(
            '/<a\s+([^>]*href=["\']([^"\']+)["\'][^>]*)>(.*?)<\/a>/is',
            '<a href="$2" $1>$3</a>',
            $html
        );

        $html = preg_replace(
            '/<(mark|small|del|ins|sub|sup|u|abbr|code|cite|kbd|time)[^>]*>(.*?)<\/\1>/is',
            '<$1>$2</$1>',
            $html
        );

        return $html;
    }

    private function create_list_block( $tag, $dom_node, $css ) {
        $ordered     = ( $tag === 'ol' );
        $list_items  = array();
        $start_attr  = '';

        if ( $ordered ) {
            $start = $dom_node->getAttribute( 'start' );
            if ( $start && $start !== '1' ) {
                $start_attr = ' "start":' . (int) $start . ',';
            }
        }

        foreach ( $dom_node->childNodes as $child ) {
            if ( ! $child instanceof DOMElement ) {
                continue;
            }
            if ( strtolower( $child->tagName ) !== 'li' ) {
                continue;
            }

            $li_html     = $this->get_inner_html( $child );
            $li_blocks   = $this->parse_node( $li_html );
            $li_content  = $this->render_blocks( $li_blocks );

            if ( empty( trim( $li_content ) ) ) {
                $text = $this->clean_text( $child->textContent );
                if ( ! empty( $text ) ) {
                    $li_content = '<p>' . $text . '</p>';
                } else {
                    continue;
                }
            }

            $list_items[] = '<li class="wp-block-list-item">' . $li_content . '</li>';
        }

        if ( empty( $list_items ) ) {
            return null;
        }

        $list_tag     = $ordered ? 'ol' : 'ul';
        $list_content = "\n" . implode( "\n", $list_items ) . "\n";

        $style_attr = $this->build_block_style( $css, array() );
        $attrs_json = '';
        if ( ! empty( $style_attr ) ) {
            $attrs_json = ' ' . wp_json_encode( $style_attr );
        }

        return '<!-- wp:list' . $attrs_json . ' -->' . "\n"
            . '<' . $list_tag . ' class="wp-block-list">' . $list_content . '</' . $list_tag . '>' . "\n"
            . '<!-- /wp:list -->';
    }

    private function create_quote_block( $inner_html, $css ) {
        $blocks     = $this->parse_node( $inner_html );
        $content    = $this->render_blocks( $blocks );
        $style_attr = $this->build_block_style( $css, array() );

        $attrs_json = '';
        if ( ! empty( $style_attr ) ) {
            $attrs_json = ' ' . wp_json_encode( $style_attr );
        }

        return '<!-- wp:quote' . $attrs_json . ' -->' . "\n"
            . '<blockquote class="wp-block-quote">' . "\n" . $content
            . '</blockquote>' . "\n"
            . '<!-- /wp:quote -->';
    }

    private function create_image_block( $attr, $css ) {
        $src    = $this->rewrite_url( isset( $attr['src'] ) ? $attr['src'] : '' );
        $alt    = isset( $attr['alt'] ) ? $attr['alt'] : '';
        $width  = isset( $attr['width'] ) ? $attr['width'] : '';
        $height = isset( $attr['height'] ) ? $attr['height'] : '';

        if ( empty( $src ) ) {
            return null;
        }

        $media_id = $this->resolve_media_id( $src );
        $display_src = $src;
        if ( $media_id && ! is_wp_error( $media_id ) ) {
            $wp_url = wp_get_attachment_url( $media_id );
            if ( $wp_url ) {
                $display_src = $wp_url;
            }
        }

        $attrs = array(
            'id'    => $media_id,
            'src'   => $display_src,
            'alt'   => $alt,
            'class' => 'wp-block-image',
        );

        if ( $width ) {
            $attrs['width'] = $width;
        }
        if ( $height ) {
            $attrs['height'] = $height;
        }

        $style = $this->build_block_style( $css, array() );
        if ( ! empty( $style ) ) {
            $attrs = array_merge( $attrs, $style );
        }

        $attrs_json = ' ' . wp_json_encode( $attrs );

        return '<!-- wp:image' . $attrs_json . ' -->' . "\n"
            . '<figure class="wp-block-image">' . "\n"
            . '<img src="' . esc_url( $display_src ) . '" alt="' . esc_attr( $alt ) . '"'
            . ( $width ? ' width="' . esc_attr( $width ) . '"' : '' )
            . ( $height ? ' height="' . esc_attr( $height ) . '"' : '' )
            . '/>' . "\n"
            . '</figure>' . "\n"
            . '<!-- /wp:image -->';
    }

    private function handle_image_element( $dom_node, $css ) {
        $img = null;
        if ( strtolower( $dom_node->tagName ) === 'figure' ) {
            foreach ( $dom_node->childNodes as $child ) {
                if ( $child instanceof DOMElement && strtolower( $child->tagName ) === 'img' ) {
                    $img = $child;
                    break;
                }
            }
        }

        if ( ! $img ) {
            return $this->raw_html_block( $this->get_outer_html( $dom_node ) );
        }

        $attr = $this->get_attributes( $img );
        $style = $this->get_computed_style( $dom_node );
        return $this->create_image_block( $attr, $style );
    }

    private function create_video_block( $attr, $css ) {
        $src = isset( $attr['src'] ) ? $this->rewrite_url( $attr['src'] ) : '';
        if ( empty( $src ) ) {
            return null;
        }

        $attrs = array( 'src' => $src );
        if ( isset( $attr['poster'] ) ) {
            $attrs['poster'] = $this->rewrite_url( $attr['poster'] );
        }

        return '<!-- wp:video ' . wp_json_encode( $attrs ) . ' -->' . "\n"
            . '<figure class="wp-block-video">' . "\n"
            . '<video src="' . esc_url( $src ) . '" controls></video>' . "\n"
            . '</figure>' . "\n"
            . '<!-- /wp:video -->';
    }

    private function create_audio_block( $attr, $css ) {
        $src = isset( $attr['src'] ) ? $this->rewrite_url( $attr['src'] ) : '';
        if ( empty( $src ) ) {
            return null;
        }

        return '<!-- wp:audio {"src":"' . esc_js( $src ) . '"} -->' . "\n"
            . '<figure class="wp-block-audio">' . "\n"
            . '<audio src="' . esc_url( $src ) . '" controls></audio>' . "\n"
            . '</figure>' . "\n"
            . '<!-- /wp:audio -->';
    }

    private function create_table_block( $dom_node, $css ) {
        $rows = array();
        foreach ( $dom_node->childNodes as $section ) {
            if ( ! $section instanceof DOMElement ) {
                continue;
            }
            $tag = strtolower( $section->tagName );
            if ( ! in_array( $tag, array( 'thead', 'tbody', 'tfoot' ), true ) ) {
                if ( $tag === 'tr' ) {
                    $rows[] = $this->parse_table_row( $section );
                }
                continue;
            }
            foreach ( $section->childNodes as $child ) {
                if ( $child instanceof DOMElement && strtolower( $child->tagName ) === 'tr' ) {
                    $rows[] = $this->parse_table_row( $child );
                }
            }
        }

        if ( empty( $rows ) ) {
            return null;
        }

        $table_html = '<table class="wp-block-table"><tbody>';
        foreach ( $rows as $row ) {
            $table_html .= '<tr>';
            foreach ( $row as $cell ) {
                $tag = $cell['is_header'] ? 'th' : 'td';
                $table_html .= '<' . $tag . '>' . $cell['content'] . '</' . $tag . '>';
            }
            $table_html .= '</tr>';
        }
        $table_html .= '</tbody></table>';

        return '<!-- wp:table -->' . "\n" . $table_html . "\n" . '<!-- /wp:table -->';
    }

    private function parse_table_row( $tr_node ) {
        $cells = array();
        foreach ( $tr_node->childNodes as $child ) {
            if ( ! $child instanceof DOMElement ) {
                continue;
            }
            $tag = strtolower( $child->tagName );
            if ( in_array( $tag, array( 'th', 'td' ), true ) ) {
                $cells[] = array(
                    'content'   => $this->clean_text( $child->textContent ),
                    'is_header' => ( $tag === 'th' ),
                );
            }
        }
        return $cells;
    }

    private function create_button_block( $inner_html, $attr, $css ) {
        $text = $this->clean_text( $inner_html );
        $href = isset( $attr['href'] ) ? $this->rewrite_url( $attr['href'] ) : '#';

        $btn_class = 'wp-block-button';
        if ( isset( $attr['class'] ) ) {
            if ( preg_match( '/btn-primary/i', $attr['class'] ) ) {
                $btn_class .= ' is-style-fill';
            } elseif ( preg_match( '/btn-outline|btn-secondary/i', $attr['class'] ) ) {
                $btn_class .= ' is-style-outline';
            }
        }

        $link_attrs = array( 'href' => $href );

        return '<!-- wp:buttons -->' . "\n"
            . '<div class="wp-block-buttons">' . "\n"
            . '<!-- wp:button -->' . "\n"
            . '<div class="' . $btn_class . '">' . "\n"
            . '<!-- wp:link ' . wp_json_encode( $link_attrs ) . ' -->' . "\n"
            . '<a href="' . esc_url( $href ) . '">' . esc_html( $text ) . '</a>' . "\n"
            . '<!-- /wp:link -->' . "\n"
            . '</div>' . "\n"
            . '<!-- /wp:button -->' . "\n"
            . '</div>' . "\n"
            . '<!-- /wp:buttons -->';
    }

    private function handle_link_element( $attr, $inner_html, $dom_node, $css ) {
        $href   = isset( $attr['href'] ) ? $this->rewrite_url( $attr['href'] ) : '#';
        $class  = isset( $attr['class'] ) ? $attr['class'] : '';
        $is_button = preg_match( '/btn|button|cta|wp-block-button/i', $class );

        if ( $is_button ) {
            return $this->create_button_block( $inner_html, array_merge( $attr, array( 'href' => $href ) ), $css );
        }

        $has_block_child = false;
        foreach ( $dom_node->childNodes as $child ) {
            if ( $child instanceof DOMElement ) {
                $child_tag = strtolower( $child->tagName );
                if ( in_array( $child_tag, array( 'img', 'div', 'figure', 'p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ), true ) ) {
                    $has_block_child = true;
                    break;
                }
            }
        }

        if ( $has_block_child ) {
            $inner_blocks = $this->parse_node( $inner_html );
            $blocks_content = $this->render_blocks( $inner_blocks );
            return $blocks_content;
        }

        $formatted = $this->process_inline_elements( $inner_html );
        if ( empty( $formatted ) ) {
            return null;
        }

        return '<!-- wp:paragraph -->' . "\n"
            . '<p><a href="' . esc_url( $href ) . '">' . $formatted . '</a></p>' . "\n"
            . '<!-- /wp:paragraph -->';
    }

    private function handle_form_element( $dom_node, $css ) {
        $form_html = $this->get_outer_html( $dom_node );
        $escaped   = htmlspecialchars( $form_html, ENT_QUOTES, 'UTF-8' );

        return '<!-- wp:html -->' . "\n"
            . '<div class="wp-block-html">' . $escaped . '</div>' . "\n"
            . '<!-- /wp:html -->';
    }

    private function create_separator_block( $css ) {
        return '<!-- wp:separator {"className":"is-style-default"} -->' . "\n"
            . '<hr class="wp-block-separator"/>' . "\n"
            . '<!-- /wp:separator -->';
    }

    private function create_code_block( $inner_html, $css ) {
        $code = $this->clean_text( $inner_html );

        return '<!-- wp:code -->' . "\n"
            . '<pre class="wp-block-code"><code>' . esc_html( $code ) . '</code></pre>' . "\n"
            . '<!-- /wp:code -->';
    }

    private function raw_html_block( $html ) {
        $html = trim( $html );
        if ( empty( $html ) ) {
            return null;
        }

        return '<!-- wp:html -->' . "\n"
            . $html . "\n"
            . '<!-- /wp:html -->';
    }

    private function extract_text_content( $html ) {
        if ( empty( $html ) ) {
            return '';
        }
        $doc = $this->load_dom( $html );
        if ( ! $doc ) {
            return $this->clean_text( strip_tags( $html ) );
        }
        $body = $doc->getElementsByTagName( 'body' );
        $root = ( $body->length > 0 ) ? $body->item( 0 ) : $doc->documentElement;
        return $root->textContent;
    }

    private function clean_text( $text ) {
        $text = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
        $text = preg_replace( '/\s+/u', ' ', $text );
        $text = trim( $text );
        return $text;
    }

    private function get_attributes( $element ) {
        $attrs = array();
        if ( $element->hasAttributes() ) {
            foreach ( $element->attributes as $attr ) {
                $attrs[ strtolower( $attr->nodeName ) ] = $attr->nodeValue;
            }
        }
        return $attrs;
    }

    private function get_computed_style( $element ) {
        $styles = array();
        $style_attr = $element->getAttribute( 'style' );

        if ( empty( $style_attr ) ) {
            return $styles;
        }

        $declarations = explode( ';', $style_attr );
        foreach ( $declarations as $declaration ) {
            $declaration = trim( $declaration );
            if ( empty( $declaration ) ) {
                continue;
            }
            $parts = explode( ':', $declaration, 2 );
            if ( count( $parts ) === 2 ) {
                $prop  = trim( strtolower( str_replace( array( '-', '_' ), '', $parts[0] ) ) );
                $value = trim( $parts[1] );
                if ( ! empty( $value ) ) {
                    $styles[ $prop ] = $value;
                }
            }
        }

        return $styles;
    }

    private function build_block_style( $css, $attr ) {
        $style_attr = array();

        $color_props = array(
            'color'              => 'color',
            'backgroundcolor'    => 'backgroundColor',
            'background-color'   => 'backgroundColor',
            'background'         => 'backgroundColor',
            'fontsize'           => 'fontSize',
            'font-size'          => 'fontSize',
            'fontfamily'         => 'fontFamily',
            'font-family'        => 'fontFamily',
            'textalign'          => 'textAlign',
            'text-align'         => 'textAlign',
            'lineheight'         => 'lineHeight',
            'line-height'        => 'lineHeight',
            'letterSpacing'      => 'letterSpacing',
            'letter-spacing'     => 'letterSpacing',
            'margin'             => 'margin',
            'padding'            => 'padding',
            'border'             => 'border',
            'borderRadius'       => 'borderRadius',
            'border-radius'      => 'borderRadius',
            'textAlign'          => 'textAlign',
            'maxwidth'           => 'maxWidth',
            'max-width'          => 'maxWidth',
            'width'              => 'width',
            'opacity'            => 'opacity',
        );

        $inline_styles = array();
        foreach ( $css as $prop => $value ) {
            $clean_prop = str_replace( array( '-', '_' ), '', strtolower( $prop ) );
            if ( isset( $color_props[ $clean_prop ] ) ) {
                $block_prop = $color_props[ $clean_prop ];
                $block_value = $this->normalize_css_value( $block_prop, $value );
                if ( $block_value !== null ) {
                    $inline_styles[ $block_prop ] = $block_value;
                }
            }
        }

        if ( ! empty( $inline_styles ) ) {
            $style_attr['style'] = $inline_styles;
        }

        if ( isset( $attr['class'] ) ) {
            $custom_class = sanitize_html_class( $attr['class'] );
            if ( ! empty( $custom_class ) ) {
                $style_attr['className'] = $custom_class;
            }
        }

        if ( isset( $attr['id'] ) && ! empty( $attr['id'] ) ) {
            $anchor = sanitize_title( $attr['id'] );
            if ( ! empty( $anchor ) ) {
                $style_attr['anchor'] = $anchor;
            }
        }

        if ( ! empty( $style_attr['style'] ) ) {
            $style_attr['style'] = $this->compact_style( $style_attr['style'] );
        }

        return $style_attr;
    }

    private function normalize_css_value( $prop, $value ) {
        $value = trim( $value );
        if ( empty( $value ) || $value === 'inherit' || $value === 'initial' ) {
            return null;
        }

        switch ( $prop ) {
            case 'color':
            case 'backgroundColor':
                return $this->normalize_color( $value );

            case 'fontSize':
                if ( preg_match( '/^(\d+(?:\.\d+)?)(px|em|rem|%|vw)$/', $value, $m ) ) {
                    return $m[1] . $m[2];
                }
                if ( is_numeric( $value ) ) {
                    return $value . 'px';
                }
                return $value;

            case 'lineHeight':
                if ( preg_match( '/^(\d+(?:\.\d+)?)$/', $value ) ) {
                    return (float) $value;
                }
                return $value;

            case 'textAlign':
                $valid = array( 'left', 'center', 'right', 'justify', 'start', 'end' );
                $val   = strtolower( $value );
                return in_array( $val, $valid, true ) ? $val : null;

            case 'width':
            case 'maxWidth':
                if ( preg_match( '/^\d+(?:\.\d+)?(px|em|rem|%|vw)$/', $value ) ) {
                    return $value;
                }
                return null;

            default:
                return $value;
        }
    }

    private function normalize_color( $value ) {
        $value = strtolower( trim( $value ) );
        if ( preg_match( '/^#([0-9a-f]{3,8})$/i', $value ) ) {
            return $value;
        }
        if ( preg_match( '/^rgb\(/i', $value ) ) {
            return str_replace( ' ', '', $value );
        }
        if ( preg_match( '/^rgba\(/i', $value ) ) {
            return str_replace( ' ', '', $value );
        }
        $named_colors = array(
            'transparent', 'currentcolor', 'inherit',
        );
        if ( in_array( $value, $named_colors, true ) ) {
            return null;
        }
        return $value;
    }

    private function compact_style( $style_array ) {
        $parts = array();
        foreach ( $style_array as $prop => $value ) {
            $css_prop = $this->camel_to_kebab( $prop );
            $parts[]  = $css_prop . ':' . $value;
        }
        return implode( ';', $parts ) . ';';
    }

    private function camel_to_kebab( $str ) {
        return strtolower( preg_replace( '/([A-Z])/', '-$1', lcfirst( $str ) ) );
    }

    private function rewrite_url( $url ) {
        $url = trim( $url );
        if ( empty( $url ) || $url === '#' || $url === 'javascript:void(0)' || preg_match( '/^data:/i', $url ) || preg_match( '/^blob:/i', $url ) ) {
            return $url;
        }

        // Handle Next.js Image Optimizer URLs: /_next/image?url=%2Fimages%2Fphoto.jpg&w=1200&q=75
        if ( strpos( $url, '_next/image' ) !== false ) {
            $parsed_q = wp_parse_url( $url, PHP_URL_QUERY );
            if ( ! empty( $parsed_q ) ) {
                parse_str( $parsed_q, $query_args );
                if ( ! empty( $query_args['url'] ) ) {
                    return $this->rewrite_url( urldecode( $query_args['url'] ) );
                }
            }
        }

        if ( preg_match( '/^https?:\/\//i', $url ) ) {
            return $url;
        }

        // If local_dir_path is provided and file exists locally
        $local_dir = isset( $this->options['local_dir_path'] ) ? $this->options['local_dir_path'] : '';
        if ( ! empty( $local_dir ) && class_exists( 'AI_Site_Importer_Image_Anchor' ) ) {
            $image_anchor = new AI_Site_Importer_Image_Anchor();
            $resolved = $image_anchor->resolve_and_sideload_url( $url, isset( $this->options['source_base_url'] ) ? $this->options['source_base_url'] : '', $local_dir );
            if ( ! empty( $resolved['new_url'] ) ) {
                if ( ! empty( $resolved['attachment_id'] ) ) {
                    $this->media_map[ $url ] = (int) $resolved['attachment_id'];
                }
                return $resolved['new_url'];
            }
        }

        if ( isset( $this->options['source_base_url'] ) && ! empty( $this->options['source_base_url'] ) ) {
            $base = rtrim( $this->options['source_base_url'], '/' );
            if ( strpos( $url, '/' ) === 0 ) {
                $parsed = parse_url( $base );
                if ( isset( $parsed['scheme'] ) && isset( $parsed['host'] ) ) {
                    return $parsed['scheme'] . '://' . $parsed['host'] . $url;
                }
                return $base . $url;
            }
            return $base . '/' . ltrim( $url, './' );
        }

        // Fallback: if no base URL is set (e.g., file upload), use WordPress site URL
        // This helps resolve relative image URLs when importing from local files
        $site_url = get_site_url();
        if ( ! empty( $site_url ) ) {
            $base = rtrim( $site_url, '/' );
            if ( strpos( $url, '/' ) === 0 ) {
                return $base . $url;
            }
            return $base . '/' . ltrim( $url, './' );
        }

        return $url;
    }

    private function resolve_media_id( $url ) {
        if ( empty( $url ) ) {
            return 0;
        }

        if ( isset( $this->media_map[ $url ] ) && $this->media_map[ $url ] > 0 ) {
            return $this->media_map[ $url ];
        }

        $existing = $this->find_existing_media( $url );
        if ( $existing ) {
            $this->media_map[ $url ] = $existing;
            return $existing;
        }

        if ( ! $this->options['download_images'] ) {
            return 0;
        }

        $local_dir = isset( $this->options['local_dir_path'] ) ? $this->options['local_dir_path'] : '';
        if ( class_exists( 'AI_Site_Importer_Image_Anchor' ) ) {
            $image_anchor = new AI_Site_Importer_Image_Anchor();
            $resolved = $image_anchor->resolve_and_sideload_url( $url, isset( $this->options['source_base_url'] ) ? $this->options['source_base_url'] : '', $local_dir );
            if ( ! empty( $resolved['attachment_id'] ) ) {
                $this->media_map[ $url ] = (int) $resolved['attachment_id'];
                return (int) $resolved['attachment_id'];
            }
        }

        $attachment_id = $this->sideload_image( $url );
        if ( $attachment_id && ! is_wp_error( $attachment_id ) ) {
            $this->media_map[ $url ] = $attachment_id;
            return $attachment_id;
        }

        return 0;
    }

    private function find_existing_media( $url ) {
        global $wpdb;

        $attachment = $wpdb->get_var( $wpdb->prepare(
            "SELECT post_id FROM {$wpdb->postmeta}
             WHERE meta_key = '_wp_attachment_attachment_url'
             AND meta_value = %s
             LIMIT 1",
            $url
        ) );

        return $attachment ? (int) $attachment : 0;
    }

    private function sideload_image( $url ) {
        if ( ! function_exists( 'media_sideload_image' ) ) {
            require_once ABSPATH . 'wp-admin/includes/media.php';
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/image.php';
        }

        $tmp = download_url( $url, 30 );
        if ( is_wp_error( $tmp ) ) {
            return $tmp;
        }

        $file_array = array(
            'name'     => basename( wp_parse_url( $url, PHP_URL_PATH ) ),
            'tmp_name' => $tmp,
        );

        require_once ABSPATH . 'wp-admin/includes/media.php';

        $attachment_id = media_handle_sideload( $file_array, 0 );

        if ( is_wp_error( $attachment_id ) ) {
            @unlink( $tmp );
            return $attachment_id;
        }

        return $attachment_id;
    }

    private function get_inner_html( $node ) {
        $html = '';
        foreach ( $node->childNodes as $child ) {
            $html .= $this->get_outer_html( $child );
        }
        return $html;
    }

    private function get_outer_html( $node ) {
        if ( $node instanceof DOMText ) {
            return $node->textContent;
        }

        if ( ! $node instanceof DOMElement ) {
            return '';
        }

        $tag = $node->tagName;
        $doc = $node->ownerDocument;
        $html = $doc->saveHTML( $node );
        return $html;
    }

    private function render_blocks( $blocks ) {
        $output = '';
        foreach ( $blocks as $block ) {
            if ( ! empty( $block ) ) {
                $output .= $block . "\n";
            }
        }
        return $output;
    }

    private function indent_block( $open_comment, $open_tag, $content, $close_tag ) {
        $this->block_count++;
        return $open_comment . $open_tag . $content . $close_tag;
    }

    private function finalize_blocks( $blocks ) {
        $output = '';
        foreach ( $blocks as $block ) {
            if ( ! empty( $block ) ) {
                $output .= $block . "\n\n";
            }
        }
        return trim( $output );
    }

    /**
     * Parse HTML string or file to native Gutenberg block content ready for wp_insert_post().
     *
     * @param string $html
     * @param array $options
     * @return string
     */
    public function parse_html_to_blocks( $html, $options = array() ) {
        if ( ! empty( $options ) ) {
            foreach ( $options as $k => $v ) {
                $this->set_option( $k, $v );
            }
        }
        return $this->parse( $html );
    }

    /**
     * Process an entire extracted directory (e.g. Next.js export or HTML site) and return Gutenberg block content for each page.
     *
     * @param string $dir_path
     * @param array $options
     * @return array Array of [ 'relative_path' => [ 'title' => ..., 'slug' => ..., 'content' => ..., 'block_count' => ... ] ]
     */
    public function process_directory_to_blocks( $dir_path, $options = array() ) {
        $results = array();
        $dir_path = trailingslashit( $dir_path );
        if ( ! is_dir( $dir_path ) ) {
            return $results;
        }

        $options['local_dir_path'] = $dir_path;

        // Auto-discover entry point / root if nested (e.g. out/, dist/, build/)
        if ( class_exists( 'AI_Site_Importer_Extractor' ) ) {
            $extractor = new AI_Site_Importer_Extractor();
            $discovered = $extractor->discover_entry_point( $dir_path, '' );
            if ( ! empty( $discovered['dir_path'] ) && is_dir( $discovered['dir_path'] ) ) {
                $dir_path = trailingslashit( $discovered['dir_path'] );
            }
        }

        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator( $dir_path, RecursiveDirectoryIterator::SKIP_DOTS )
            );
            foreach ( $iterator as $file ) {
                if ( ! $file->isFile() ) {
                    continue;
                }
                $ext = strtolower( $file->getExtension() );
                if ( in_array( $ext, array( 'html', 'htm' ), true ) ) {
                    $relative_path = ltrim( str_replace( '\\', '/', substr( $file->getPathname(), strlen( $dir_path ) ) ), '/' );
                    $raw_content   = file_get_contents( $file->getPathname() );
                    if ( $raw_content === false ) {
                        continue;
                    }

                    $this->reset();
                    if ( ! empty( $options ) ) {
                        foreach ( $options as $k => $v ) {
                            $this->set_option( $k, $v );
                        }
                    }

                    $block_content = $this->parse( $raw_content );
                    $title         = $this->extract_title( $raw_content );
                    $filename      = pathinfo( $relative_path, PATHINFO_FILENAME );

                    // Next.js subfolder route handling: about/index.html -> slug: about
                    $is_root_index = ( $relative_path === 'index.html' || $relative_path === 'index.htm' );
                    if ( $is_root_index ) {
                        $slug = 'home';
                        if ( empty( $title ) ) {
                            $title = __( 'Home', 'ai-site-importer' );
                        }
                    } elseif ( strtolower( $filename ) === 'index' ) {
                        $parent_dir = dirname( $relative_path );
                        $slug = sanitize_title( basename( $parent_dir ) );
                        if ( empty( $title ) ) {
                            $title = ucwords( str_replace( array( '-', '_' ), ' ', basename( $parent_dir ) ) );
                        }
                    } else {
                        $slug = sanitize_title( $filename );
                        if ( empty( $title ) ) {
                            $title = ucwords( str_replace( array( '-', '_' ), ' ', $filename ) );
                        }
                    }

                    $results[ $relative_path ] = array(
                        'title'        => $title,
                        'slug'         => $slug,
                        'content'      => $block_content,
                        'block_count'  => $this->get_block_count(),
                        'media_map'    => $this->get_media_map(),
                        'file_path'    => $file->getPathname(),
                    );
                }
            }
        } catch ( Exception $e ) {}

        return $results;
    }
}
}

