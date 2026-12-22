<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'AI_Site_Importer_Responsive_Optimizer' ) ) {
class AI_Site_Importer_Responsive_Optimizer {

    /**
     * v6.5.1: the auto-optimizer's CSS lives under its own meta key. It used
     * to share _ai_site_importer_responsive_css with the visual editor's
     * managed per-element CSS, so enabling the optimizer wiped the user's
     * deliberate device styles (and saving from the editor wiped the
     * optimizer's). The two are now stored - and emitted - separately.
     */
    const OPTIMIZER_CSS_META = '_ai_site_importer_optimizer_css';

    private $page_id;
    private $head_content;
    private $body_content;

    public function __construct( $page_id = 0 ) {
        $this->page_id      = $page_id;
        $this->head_content = '';
        $this->body_content = '';
    }

    public function set_contents( $head, $body ) {
        $this->head_content = $head;
        $this->body_content = $body;
    }

    public function generate_responsive_css() {
        $css = array();

        $css[] = '/* AI to WordPress Converter - Responsive Optimizer */';
        $css[] = '/* Auto-generated responsive rules for page #' . $this->page_id . ' */';

        $css[] = $this->get_global_responsive_base();
        $css[] = $this->get_image_responsive_rules();
        $css[] = $this->get_existing_layout_overrides();
        $css[] = $this->get_tablet_media_query();
        $css[] = $this->get_mobile_media_query();
        $css[] = $this->get_small_mobile_media_query();
        $css[] = $this->get_navigation_responsive();
        $css[] = $this->get_table_responsive();
        $css[] = $this->get_font_scaling();
        $css[] = $this->get_video_iframe_responsive();
        $css[] = $this->get_touch_enhancements();
        $css[] = $this->get_horizontal_scroll_fix();

        $combined = implode( "\n\n", array_filter( $css ) );

        // v6.5.1: the optimizer fixes unmanaged content only - its generic
        // rules must not clobber the deliberate per-element styles the
        // visual editor stores for [data-ais-id] elements. The viewport
        // <meta> is prepended after guarding; it is not a selector.
        return $this->get_viewport_meta_tag() . "\n\n" . $this->guard_managed_elements( $combined );
    }

    /**
     * v6.5.1: append :not([data-ais-id]) to the subject of every generic
     * optimizer selector, so auto-generated rules only touch unmanaged
     * content. Elements the visual editor manages carry data-ais-id and
     * keep their deliberate per-element styles; page-level selectors
     * (html, body) are left alone.
     */
    private function guard_managed_elements( $css ) {
        $out = '';
        $len = strlen( $css );
        $i   = 0;

        while ( $i < $len ) {
            $brace = strpos( $css, '{', $i );
            if ( false === $brace ) {
                $out .= substr( $css, $i );
                break;
            }
            $header = substr( $css, $i, $brace - $i );

            $depth = 1;
            $j     = $brace + 1;
            while ( $j < $len && $depth > 0 ) {
                if ( '{' === $css[ $j ] ) {
                    $depth++;
                } elseif ( '}' === $css[ $j ] ) {
                    $depth--;
                }
                $j++;
            }
            $inner   = substr( $css, $brace + 1, $j - $brace - 2 );
            $trimmed = trim( $header );

            if ( 0 === strpos( $trimmed, '@media' ) ) {
                $out .= $header . '{' . $this->guard_managed_elements( $inner ) . '}';
            } elseif ( 0 === strpos( $trimmed, '@' ) ) {
                $out .= $header . '{' . $inner . '}';
            } else {
                $out .= $this->guard_selector_list( $header ) . '{' . $inner . '}';
            }
            $i = $j;
        }

        return $out;
    }

    /**
     * Guard one comma-separated selector list. Leading comments/whitespace
     * are passed through untouched - only the selector list itself changes.
     */
    private function guard_selector_list( $header ) {
        $trivia = '';
        $sel    = $header;
        $pos    = strrpos( $header, '*/' );
        if ( false !== $pos ) {
            $trivia = substr( $header, 0, $pos + 2 );
            $sel    = substr( $header, $pos + 2 );
        }

        $guarded = array();
        foreach ( $this->split_selector_list( $sel ) as $part ) {
            $guarded[] = $this->guard_one_selector( $part );
        }

        return $trivia . implode( ',', $guarded );
    }

    /**
     * Split a selector list on commas, ignoring commas inside attribute
     * selectors and functional notation.
     */
    private function split_selector_list( $sel ) {
        $parts   = array();
        $current = '';
        $depth   = 0;
        $len     = strlen( $sel );

        for ( $i = 0; $i < $len; $i++ ) {
            $ch = $sel[ $i ];
            if ( '[' === $ch || '(' === $ch ) {
                $depth++;
            } elseif ( ']' === $ch || ')' === $ch ) {
                $depth = max( 0, $depth - 1 );
            }
            if ( ',' === $ch && 0 === $depth ) {
                $parts[] = $current;
                $current = '';
                continue;
            }
            $current .= $ch;
        }
        $parts[] = $current;

        return $parts;
    }

    /**
     * Append :not([data-ais-id]) to a single selector's subject, unless it
     * is already guarded or is a page-level selector (html, body).
     */
    private function guard_one_selector( $sel ) {
        $sel = trim( $sel );
        if ( '' === $sel ) {
            return $sel;
        }
        if ( false !== strpos( $sel, '[data-ais-id]' ) || false !== strpos( $sel, ':not(' ) ) {
            return $sel;
        }

        // The subject is the last compound selector - everything after the
        // final combinator outside brackets/parens.
        $subject = $sel;
        $depth   = 0;
        for ( $i = strlen( $sel ) - 1; $i >= 0; $i-- ) {
            $ch = $sel[ $i ];
            if ( ']' === $ch || ')' === $ch ) {
                $depth++;
            } elseif ( '[' === $ch || '(' === $ch ) {
                $depth = max( 0, $depth - 1 );
            } elseif ( 0 === $depth && ( ' ' === $ch || '>' === $ch || '+' === $ch || '~' === $ch ) ) {
                $subject = trim( substr( $sel, $i + 1 ) );
                break;
            }
        }

        $lower = strtolower( $subject );
        if ( in_array( $lower, array( 'html', 'body', '*' ), true ) ) {
            // Page-level selectors stay global; the bare universal selector
            // too (box-sizing must remain consistent for managed elements).
            return $sel;
        }
        if ( false !== strpos( $lower, '::' ) ) {
            // A pseudo-element must stay last in its selector - :not()
            // after it would be invalid CSS.
            return $sel;
        }

        // Appending after pseudo-classes is valid CSS:
        // a:hover -> a:hover:not([data-ais-id]).
        return $sel . ':not([data-ais-id])';
    }

    private function get_viewport_meta_tag() {
        return '<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0, user-scalable=yes">';
    }

    private function get_global_responsive_base() {
        return <<<CSS
*, *::before, *::after {
  box-sizing: border-box;
}
html {
  -webkit-text-size-adjust: 100%;
  -ms-text-size-adjust: 100%;
  text-size-adjust: 100%;
}
body {
  overflow-x: hidden;
  max-width: 100vw;
  width: 100%;
  margin: 0;
  padding: 0;
}
img, picture, video, canvas, svg {
  display: block;
  max-width: 100%;
  height: auto;
}
input, button, textarea, select {
  font: inherit;
  max-width: 100%;
}
table {
  width: 100%;
  border-collapse: collapse;
  overflow-x: auto;
  display: block;
}
CSS;
    }

    private function get_image_responsive_rules() {
        return <<<CSS
img {
  max-width: 100% !important;
  height: auto !important;
  width: auto !important;
  min-width: 0 !important;
}
picture {
  max-width: 100%;
  overflow: hidden;
}
figure {
  margin-left: 0;
  margin-right: 0;
  max-width: 100%;
}
figure img {
  width: 100%;
  height: auto;
}
CSS;
    }

    private function get_existing_layout_overrides() {
        $head_css = $this->extract_css_from_head();
        $body_styles = $this->extract_inline_styles_from_body();

        $fixed_width_elements = $this->find_fixed_width_elements( $head_css . $body_styles );
        $column_containers   = $this->find_column_containers( $head_css . $body_styles );
        $flex_containers     = $this->find_flex_containers( $head_css . $body_styles );
        $grid_containers     = $this->find_grid_containers( $head_css . $body_styles );

        $css = '';

        foreach ( $fixed_width_elements as $selector ) {
            $safe = $this->sanitize_selector( $selector );
            if ( ! empty( $safe ) ) {
                $css .= $safe . ' { max-width: 100% !important; width: 100% !important; overflow: hidden; }' . "\n";
            }
        }

        foreach ( $column_containers as $selector ) {
            $safe = $this->sanitize_selector( $selector );
            if ( ! empty( $safe ) ) {
                $css .= $safe . ' { display: flex; flex-wrap: wrap; gap: 1rem; }' . "\n";
                $css .= $safe . ' > *, ' . $safe . ' > div, ' . $safe . ' > section, ' . $safe . ' > article { flex: 1 1 100%; min-width: 0; }' . "\n";
            }
        }

        foreach ( $flex_containers as $selector ) {
            $safe = $this->sanitize_selector( $selector );
            if ( ! empty( $safe ) ) {
                $css .= $safe . ' { flex-wrap: wrap !important; }' . "\n";
            }
        }

        foreach ( $grid_containers as $selector ) {
            $safe = $this->sanitize_selector( $selector );
            if ( ! empty( $safe ) ) {
                $css .= $safe . ' { grid-template-columns: 1fr !important; }' . "\n";
            }
        }

        return $css;
    }

    private function get_tablet_media_query() {
        return <<<CSS
@media screen and (max-width: 1024px) {
  body {
    font-size: 15px;
    line-height: 1.6;
  }
  .wp-block-columns,
  [class*="columns"],
  [class*="col-"],
  [class*="grid"],
  [class*="row"],
  [class*="flex"] {
    flex-wrap: wrap !important;
  }
  .wp-block-columns > .wp-block-column,
  [class*="col-"] > div,
  [class*="column"] > div {
    flex: 1 1 48% !important;
    max-width: 100% !important;
    min-width: 0 !important;
  }
  h1 { font-size: clamp(1.8rem, 4vw, 2.5rem) !important; }
  h2 { font-size: clamp(1.5rem, 3vw, 2rem) !important; }
  h3 { font-size: clamp(1.2rem, 2.5vw, 1.5rem) !important; }
  h4 { font-size: clamp(1rem, 2vw, 1.25rem) !important; }
}
CSS;
    }

    private function get_mobile_media_query() {
        return <<<CSS
@media screen and (max-width: 768px) {
  body {
    font-size: 15px;
    line-height: 1.6;
    padding: 0 !important;
    margin: 0 !important;
  }
  .wp-block-columns,
  [class*="columns"],
  [class*="col-"],
  [class*="grid"],
  [class*="row"],
  [class*="flex"],
  [class*="container"],
  [class*="wrapper"],
  [class*="section"],
  [class*="content"] {
    flex-direction: column !important;
    flex-wrap: wrap !important;
    width: 100% !important;
    max-width: 100% !important;
    padding-left: 15px !important;
    padding-right: 15px !important;
    margin-left: 0 !important;
    margin-right: 0 !important;
  }
  .wp-block-columns > .wp-block-column,
  [class*="col-"] > div,
  [class*="column"] > div,
  [class*="grid"] > div {
    flex: 0 0 100% !important;
    max-width: 100% !important;
    width: 100% !important;
    margin-bottom: 1rem !important;
  }
  [style*="width:"],
  [style*="width :"],
  [style*="max-width:"],
  [style*="max-width :"] {
    max-width: 100% !important;
    width: 100% !important;
  }
  h1 { font-size: clamp(1.5rem, 5vw, 2rem) !important; margin: 0.5em 0 !important; }
  h2 { font-size: clamp(1.3rem, 4vw, 1.75rem) !important; margin: 0.5em 0 !important; }
  h3 { font-size: clamp(1.1rem, 3.5vw, 1.4rem) !important; margin: 0.4em 0 !important; }
  h4 { font-size: clamp(1rem, 3vw, 1.2rem) !important; }
  h5 { font-size: clamp(0.875rem, 2.5vw, 1rem) !important; }
  h6 { font-size: clamp(0.8rem, 2vw, 0.9rem) !important; }
  p, li, span, td, th {
    font-size: 15px !important;
    line-height: 1.6 !important;
  }
  img {
    width: 100% !important;
    max-width: 100% !important;
    height: auto !important;
  }
  [class*="hero"],
  [class*="banner"],
  [class*="header"],
  [class*="footer"],
  [class*="nav"],
  [class*="menu"] {
    width: 100% !important;
    max-width: 100% !important;
    padding-left: 15px !important;
    padding-right: 15px !important;
  }
  [class*="card"],
  [class*="item"],
  [class*="box"],
  [class*="block"] {
    width: 100% !important;
    max-width: 100% !important;
    margin-left: 0 !important;
    margin-right: 0 !important;
    padding-left: 15px !important;
    padding-right: 15px !important;
  }
}
CSS;
    }

    private function get_small_mobile_media_query() {
        return <<<CSS
@media screen and (max-width: 480px) {
  body {
    font-size: 14px;
    line-height: 1.55;
  }
  .wp-block-columns > .wp-block-column,
  [class*="col-"] > div,
  [class*="column"] > div {
    flex: 0 0 100% !important;
    max-width: 100% !important;
    width: 100% !important;
  }
  h1 { font-size: 1.5rem !important; }
  h2 { font-size: 1.3rem !important; }
  h3 { font-size: 1.15rem !important; }
  p, li, span, td, th {
    font-size: 14px !important;
  }
  a {
    min-height: 44px;
    min-width: 44px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
  }
  button, [class*="btn"], [class*="button"] {
    min-height: 44px;
    padding: 12px 20px !important;
    font-size: 15px !important;
    width: 100% !important;
    text-align: center !important;
  }
}
CSS;
    }

    private function get_navigation_responsive() {
        return <<<CSS
@media screen and (max-width: 768px) {
  nav, [class*="nav"], [class*="menu"], [class*="navigation"] {
    width: 100% !important;
    max-width: 100% !important;
  }
  nav ul, [class*="nav"] ul, [class*="menu"] ul {
    display: flex !important;
    flex-direction: column !important;
    width: 100% !important;
    padding: 0 !important;
    margin: 0 !important;
  }
  nav ul li, [class*="nav"] ul li, [class*="menu"] ul li {
    display: block !important;
    width: 100% !important;
    padding: 0 !important;
    margin: 0 !important;
  }
  nav ul li a, [class*="nav"] ul li a, [class*="menu"] ul li a {
    display: block !important;
    width: 100% !important;
    padding: 12px 15px !important;
    text-align: left !important;
    min-height: 44px;
    line-height: 44px;
  }
}
CSS;
    }

    private function get_table_responsive() {
        return <<<CSS
@media screen and (max-width: 768px) {
  table {
    display: block !important;
    overflow-x: auto !important;
    -webkit-overflow-scrolling: touch !important;
    white-space: nowrap !important;
    width: 100% !important;
  }
  thead {
    display: none !important;
  }
  tr {
    display: block !important;
    width: 100% !important;
    border: 1px solid #e5e7eb !important;
    border-radius: 8px !important;
    margin-bottom: 12px !important;
    padding: 0 !important;
    overflow: hidden !important;
  }
  td, th {
    display: flex !important;
    justify-content: space-between !important;
    align-items: center !important;
    padding: 10px 15px !important;
    border-bottom: 1px solid #f1f5f9 !important;
    width: 100% !important;
    text-align: left !important;
    white-space: normal !important;
    word-wrap: break-word !important;
  }
}
CSS;
    }

    private function get_font_scaling() {
        return <<<CSS
@media screen and (max-width: 768px) {
  [style*="font-size:"],
  [style*="font-size :"] {
    font-size: min(calc(var(--ai-fs, 16px) * 0.9), 18px) !important;
  }
  [style*="font-size: clamp"] {
    font-size: clamp(0.9rem, 3vw, 1.2rem) !important;
  }
}
CSS;
    }

    private function get_video_iframe_responsive() {
        return <<<CSS
@media screen and (max-width: 768px) {
  iframe {
    width: 100% !important;
    height: auto !important;
    min-height: 200px !important;
    aspect-ratio: 16 / 9 !important;
  }
  embed, object {
    max-width: 100% !important;
  }
  video {
    width: 100% !important;
    height: auto !important;
  }
}
CSS;
    }

    private function get_touch_enhancements() {
        return <<<CSS
@media (hover: none) and (pointer: coarse) {
  a, button, [role="button"], input, select, textarea {
    touch-action: manipulation;
  }
  a, [role="button"] {
    min-height: 44px;
    min-width: 44px;
  }
  [class*="hover"]:hover {
    transform: none !important;
  }
}
@media screen and (max-width: 768px) {
  a, button, [role="button"], input, select, textarea {
    touch-action: manipulation;
  }
  a {
    min-height: 44px;
    display: inline-flex;
    align-items: center;
  }
  [class*="btn"], [class*="button"], button[type] {
    min-height: 44px;
    min-width: 44px;
  }
  [class*="modal"], [class*="popup"], [class*="overlay"] {
    max-height: 90vh !important;
    overflow-y: auto !important;
    -webkit-overflow-scrolling: touch !important;
  }
}
CSS;
    }

    private function get_horizontal_scroll_fix() {
        return <<<CSS
@media screen and (max-width: 768px) {
  html, body {
    overflow-x: hidden !important;
    max-width: 100vw !important;
  }
  * {
    max-width: 100% !important;
    word-wrap: break-word !important;
    overflow-wrap: break-word !important;
  }
  pre, code {
    white-space: pre-wrap !important;
    overflow-x: auto !important;
    max-width: 100% !important;
  }
  blockquote {
    max-width: 100% !important;
    overflow: hidden !important;
  }
  [class*="absolute"], [style*="position: absolute"], [style*="position:absolute"] {
    position: relative !important;
  }
  [style*="left:"], [style*="right:"],
  [style*="left :"], [style*="right :"] {
    left: auto !important;
    right: auto !important;
  }
  [style*="transform:"],
  [style*="transform :"] {
    transform: none !important;
  }
  [class*="parallax"] {
    transform: none !important;
  }
}
CSS;
    }

    private function extract_css_from_head() {
        $css = '';
        if ( preg_match_all( '/<style[^>]*>(.*?)<\/style>/is', $this->head_content, $matches ) ) {
            foreach ( $matches[1] as $style ) {
                $css .= $style . "\n";
            }
        }
        return $css;
    }

    private function extract_inline_styles_from_body() {
        $css = '';
        if ( preg_match_all( '/style\s*=\s*(["\'])(.*?)\1/is', $this->body_content, $matches ) ) {
            foreach ( $matches[2] as $style ) {
                $css .= 'placeholder { ' . $style . ' }' . "\n";
            }
        }
        return $css;
    }

    private function find_fixed_width_elements( $css ) {
        $selectors = array();

        preg_match_all( '/([.#][\w\-\s,.>+~:()\[\]="\*]+)\s*\{[^}]*width\s*:\s*(\d{3,})px[^}]*\}/is', $css, $matches );
        foreach ( $matches[1] as $i => $selector ) {
            $width = intval( $matches[2][$i] );
            if ( $width > 300 ) {
                $selectors[] = trim( $selector );
            }
        }

        preg_match_all( '/([.#][\w\-\s,.>+~:()\[\]="\*]+)\s*\{[^}]*max-width\s*:\s*(\d{3,})px[^}]*\}/is', $css, $matches );
        foreach ( $matches[1] as $i => $selector ) {
            $width = intval( $matches[2][$i] );
            if ( $width > 400 ) {
                $selectors[] = trim( $selector );
            }
        }

        return array_unique( $selectors );
    }

    private function find_column_containers( $css ) {
        $selectors = array();
        $patterns = array(
            '/([.#][\w\-]+(?:[\s,.>+~]+[#.\w\-]+)*)\s*\{[^}]*display\s*:\s*(?:flex|inline-flex)[^}]*\}/is',
            '/([.#][\w\-]+(?:[\s,.>+~]+[#.\w\-]+)*)\s*\{[^}]*display\s*:\s*grid[^}]*\}/is',
        );

        foreach ( $patterns as $pattern ) {
            if ( preg_match_all( $pattern, $css, $matches ) ) {
                foreach ( $matches[1] as $selector ) {
                    $selectors[] = trim( $selector );
                }
            }
        }

        return array_unique( $selectors );
    }

    private function find_flex_containers( $css ) {
        $selectors = array();
        if ( preg_match_all( '/([.#][\w\-]+(?:[\s,.>+~]+[#.\w\-]+)*)\s*\{[^}]*display\s*:\s*flex[^}]*\}/is', $css, $matches ) ) {
            foreach ( $matches[1] as $selector ) {
                $selectors[] = trim( $selector );
            }
        }
        return array_unique( $selectors );
    }

    private function find_grid_containers( $css ) {
        $selectors = array();
        if ( preg_match_all( '/([.#][\w\-]+(?:[\s,.>+~]+[#.\w\-]+)*)\s*\{[^}]*display\s*:\s*grid[^}]*\}/is', $css, $matches ) ) {
            foreach ( $matches[1] as $selector ) {
                $selectors[] = trim( $selector );
            }
        }
        return array_unique( $selectors );
    }

    private function sanitize_selector( $selector ) {
        $selector = trim( $selector );
        $selector = preg_replace( '/[^\w\s.,>+~\-#:()\[\]="\*]/', '', $selector );
        $selector = preg_replace( '/\s+/', ' ', $selector );
        if ( preg_match( '/^[.\s#]/', $selector ) && strlen( $selector ) > 2 ) {
            return $selector;
        }
        if ( preg_match( '/^[a-zA-Z]/', $selector ) ) {
            return $selector;
        }
        return '';
    }

    public static function ensure_viewport_meta( $head_content ) {
        if ( strpos( $head_content, 'viewport' ) !== false ) {
            return $head_content;
        }
        $viewport = '<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0, user-scalable=yes">';
        return $viewport . "\n" . $head_content;
    }

    public static function is_responsive_enabled( $page_id ) {
        return get_post_meta( $page_id, '_ai_site_importer_responsive_enabled', true ) === '1';
    }

    public static function set_responsive_enabled( $page_id, $enabled ) {
        update_post_meta( $page_id, '_ai_site_importer_responsive_enabled', $enabled ? '1' : '0' );
    }

    public static function get_responsive_css_for_page( $page_id ) {
        $css = get_post_meta( $page_id, self::OPTIMIZER_CSS_META, true );
        if ( $css ) {
            return $css;
        }
        // v6.5.1 back-compat: before the split, the optimizer stored its CSS
        // in the editor's key. Only honour it there when it is recognisably
        // optimizer output (its header comment), never the editor's CSS.
        $legacy = get_post_meta( $page_id, '_ai_site_importer_responsive_css', true );
        if ( $legacy && false !== strpos( $legacy, 'Responsive Optimizer' ) ) {
            return $legacy;
        }
        return '';
    }

    public static function store_responsive_css( $page_id, $css ) {
        update_post_meta( $page_id, self::OPTIMIZER_CSS_META, wp_slash( $css ) );
    }

    public static function apply_responsive_to_all_pages( $session_id ) {
        $history = get_option( '_ai_site_importer_history', array() );
        if ( empty( $history[ $session_id ]['pages'] ) ) {
            return false;
        }
        foreach ( $history[ $session_id ]['pages'] as $page_id => $title ) {
            self::enable_responsive_for_page( $page_id );
        }
        return true;
    }

    public static function remove_responsive_from_all_pages( $session_id ) {
        $history = get_option( '_ai_site_importer_history', array() );
        if ( empty( $history[ $session_id ]['pages'] ) ) {
            return false;
        }
        foreach ( $history[ $session_id ]['pages'] as $page_id => $title ) {
            self::set_responsive_enabled( $page_id, false );
        }
        return true;
    }

    public static function enable_responsive_for_page( $page_id ) {
        $head  = get_post_meta( $page_id, '_ai_site_importer_head', true );
        $post  = get_post( $page_id );
        if ( ! $post ) {
            return false;
        }
        $body = preg_replace( '/^<!-- wp:html -->\s*|\s*<!-- \/wp:html -->$/s', '', $post->post_content );

        $optimizer = new self( $page_id );
        $optimizer->set_contents( $head, $body );
        $css = $optimizer->generate_responsive_css();

        self::store_responsive_css( $page_id, $css );
        self::set_responsive_enabled( $page_id, true );

        $head = self::ensure_viewport_meta( $head );
        update_post_meta( $page_id, '_ai_site_importer_head', wp_slash( $head ) );

        return true;
    }

    public static function build_responsive_injection( $page_id ) {
        if ( ! self::is_responsive_enabled( $page_id ) ) {
            return '';
        }

        $css = self::get_responsive_css_for_page( $page_id );
        if ( empty( $css ) ) {
            return '';
        }

        return '<style id="ai-site-responsive-' . esc_attr( $page_id ) . '">' . "\n" . $css . "\n" . '</style>';
    }
}
}
