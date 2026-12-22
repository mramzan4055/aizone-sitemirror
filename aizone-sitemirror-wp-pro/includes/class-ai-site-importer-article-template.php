<?php
/**
 * Article Template
 *
 * Gives every blog post ONE consistent design, whether the post came in
 * with an imported site or was written later in WordPress.
 *
 * Without this, the two render through completely different paths: imported
 * content is output by the plugin as a standalone document using the AI
 * design's own CSS, while a newly written post goes through the active
 * theme. Same site, two unrelated designs.
 *
 * This renders posts inside a shared shell whose colours and fonts come from
 * the plugin's Global Styles, so new articles match the imported brand.
 * Optionally it reuses the header/footer markup from an imported page, so
 * new posts sit inside the same site chrome as the rest of the site.
 *
 * By Imran Khadim - https://imrankhadim.com
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'AI_Site_Importer_Article_Template' ) ) {

class AI_Site_Importer_Article_Template {

    const OPTION_KEY = 'ai_site_importer_article_template';

    public static function defaults() {
        return array(
            'enabled'           => 0,
            'apply_to_imported' => 0,
            'chrome_source'     => 0,
            'show_reading_time' => 1,
            'show_progress'     => 1,
            'show_toc'          => 0,
            'show_author'       => 1,
            'show_share'        => 1,
        );
    }

    public static function get_settings() {
        $stored = get_option( self::OPTION_KEY, array() );
        if ( ! is_array( $stored ) ) {
            $stored = array();
        }
        return array_merge( self::defaults(), $stored );
    }

    public static function save_settings( $input ) {
        $defaults  = self::defaults();
        $sanitized = array();

        foreach ( $defaults as $key => $default ) {
            if ( 'chrome_source' === $key ) {
                $sanitized[ $key ] = isset( $input[ $key ] ) ? absint( $input[ $key ] ) : 0;
                continue;
            }
            $sanitized[ $key ] = ( isset( $input[ $key ] ) && $input[ $key ] ) ? 1 : 0;
        }

        update_option( self::OPTION_KEY, $sanitized, false );

        return $sanitized;
    }

    /**
     * Whether this request should be rendered with the article template.
     */
    public static function should_render() {
        if ( ! is_singular( 'post' ) ) {
            return false;
        }

        $settings = self::get_settings();
        if ( empty( $settings['enabled'] ) ) {
            return false;
        }

        // Imported posts already carry their own complete design. They're
        // only re-rendered through the template if explicitly asked for.
        $is_imported = get_post_meta( get_queried_object_id(), '_ai_site_importer_page', true );
        if ( $is_imported && empty( $settings['apply_to_imported'] ) ) {
            return false;
        }

        return true;
    }

    /**
     * Pulls the <header> and <footer> markup (plus the stylesheet links) out
     * of an imported page so new posts can sit inside the same site chrome.
     */
    public static function get_chrome( $source_id ) {
        $chrome = array( 'head' => '', 'header' => '', 'footer' => '' );

        $source_id = absint( $source_id );
        if ( ! $source_id ) {
            return $chrome;
        }

        $post = get_post( $source_id );
        if ( ! $post ) {
            return $chrome;
        }

        $chrome['head'] = (string) get_post_meta( $source_id, '_ai_site_importer_head', true );

        $body = preg_replace( '/^<!-- wp:html -->\s*|\s*<!-- \/wp:html -->$/s', '', $post->post_content );
        if ( ! $body || ! class_exists( 'DOMDocument' ) ) {
            return $chrome;
        }

        $previous = libxml_use_internal_errors( true );
        $dom      = new DOMDocument();
        $dom->loadHTML( '<?xml encoding="UTF-8"><div id="ais-chrome-root">' . $body . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
        libxml_clear_errors();
        libxml_use_internal_errors( $previous );

        $chrome['header'] = self::extract_first_tag( $dom, 'header' );
        $chrome['footer'] = self::extract_first_tag( $dom, 'footer' );

        return $chrome;
    }

    private static function extract_first_tag( $dom, $tag ) {
        $nodes = $dom->getElementsByTagName( $tag );
        if ( ! $nodes->length ) {
            return '';
        }
        return $dom->saveHTML( $nodes->item( 0 ) );
    }

    /**
     * Adds ids to the headings in the post body so the table of contents can
     * link to them, and returns the collected headings.
     */
    private static function add_heading_anchors( $html, &$headings ) {
        $headings = array();

        return preg_replace_callback(
            '/<(h2|h3)([^>]*)>(.*?)<\/\1>/is',
            function ( $matches ) use ( &$headings ) {
                $level = strtolower( $matches[1] );
                $attrs = $matches[2];
                $inner = $matches[3];
                $text  = trim( wp_strip_all_tags( $inner ) );

                if ( '' === $text ) {
                    return $matches[0];
                }

                if ( preg_match( '/\bid=["\']([^"\']+)["\']/i', $attrs, $id_match ) ) {
                    $anchor = $id_match[1];
                } else {
                    $anchor = 'ais-' . sanitize_title( $text );
                    if ( '' === trim( str_replace( 'ais-', '', $anchor ) ) ) {
                        $anchor = 'ais-section-' . ( count( $headings ) + 1 );
                    }
                    $attrs .= ' id="' . esc_attr( $anchor ) . '"';
                }

                $headings[] = array(
                    'level' => $level,
                    'text'  => $text,
                    'id'    => $anchor,
                );

                return '<' . $level . $attrs . '>' . $inner . '</' . $level . '>';
            },
            $html
        );
    }

    private static function reading_time( $content ) {
        $words   = str_word_count( wp_strip_all_tags( $content ) );
        $minutes = max( 1, (int) ceil( $words / 220 ) );
        return $minutes;
    }

    /**
     * Renders the full standalone document for a post.
     */
    public static function render() {
        $settings = self::get_settings();
        $post_id  = get_queried_object_id();
        $post     = get_post( $post_id );

        if ( ! $post ) {
            return;
        }

        remove_filter( 'the_content', 'wpautop' );
        remove_filter( 'the_content', 'wptexturize' );

        $chrome  = self::get_chrome( $settings['chrome_source'] );
        $content = apply_filters( 'the_content', $post->post_content );

        $headings = array();
        if ( ! empty( $settings['show_toc'] ) ) {
            $content = self::add_heading_anchors( $content, $headings );
        }

        $minutes = self::reading_time( $post->post_content );

        // v6.7.0: selectable single-post designs. Classic keeps the legacy
        // path below untouched; the custom designs are rendered by the post
        // templates class with their own stylesheet and article markup.
        $post_design   = class_exists( 'AI_Site_Importer_Post_Templates' ) ? AI_Site_Importer_Post_Templates::get_selected() : 'classic';
        $custom_design = class_exists( 'AI_Site_Importer_Post_Templates' ) && AI_Site_Importer_Post_Templates::is_custom_design( $post_design );

        echo "<!DOCTYPE html>\n";
        echo '<html ' . get_language_attributes() . ">\n<head>\n";
        echo '<meta charset="' . esc_attr( get_bloginfo( 'charset' ) ) . '">' . "\n";
        echo '<meta name="viewport" content="width=device-width, initial-scale=1">' . "\n";
        echo '<title>' . esc_html( wp_get_document_title() ) . "</title>\n";

        if ( function_exists( 'ai_site_importer_render_global_styles_css' ) ) {
            $global_css = ai_site_importer_render_global_styles_css( ai_site_importer_get_global_styles() );
            if ( ! empty( $global_css ) ) {
                echo '<style id="ais-global-vars">' . $global_css . "</style>\n";
            }
        }

        // Stylesheets/fonts from the imported design, so the reused header
        // and footer keep their original look.
        if ( ! empty( $chrome['head'] ) ) {
            echo self::filter_chrome_head( $chrome['head'] ) . "\n";
        }

        if ( $custom_design ) {
            $design_css = AI_Site_Importer_Post_Templates::css( $post_design );
            if ( '' !== $design_css ) {
                echo '<style id="ais-post-template">' . $design_css . "</style>\n";
            }
        } else {
            echo '<link rel="stylesheet" href="' . esc_url( AI_SITE_IMPORTER_URL . 'assets/css/article-template.css' ) . '?ver=' . esc_attr( AI_SITE_IMPORTER_VERSION ) . '">' . "\n";
        }

        wp_head();
        echo "</head>\n";

        $body_class = 'ais-article-root';
        if ( $custom_design ) {
            $body_class .= ' ais-post--' . $post_design;
        }
        echo '<body class="' . esc_attr( $body_class ) . ' ' . esc_attr( implode( ' ', get_body_class() ) ) . "\">\n";

        if ( ! empty( $settings['show_progress'] ) ) {
            echo '<div class="ais-reading-progress" id="ais-reading-progress"></div>' . "\n";
        }

        if ( ! empty( $chrome['header'] ) ) {
            echo $chrome['header'] . "\n";
        }

        if ( $custom_design ) {
            echo AI_Site_Importer_Post_Templates::article_html( $post_id, $settings );
        } else {
        echo '<div class="ais-article-shell">' . "\n";
        echo '<article>' . "\n";

        // ---- Title block -------------------------------------------------
        echo '<header class="ais-article-header">' . "\n";

        $categories = get_the_category( $post_id );
        if ( ! empty( $categories ) ) {
            echo '<div class="ais-article-eyebrow">' . esc_html( $categories[0]->name ) . "</div>\n";
        }

        echo '<h1 class="ais-article-title">' . esc_html( get_the_title( $post_id ) ) . "</h1>\n";

        $excerpt = has_excerpt( $post_id ) ? get_the_excerpt( $post_id ) : '';
        if ( $excerpt ) {
            echo '<p class="ais-article-excerpt">' . esc_html( $excerpt ) . "</p>\n";
        }

        echo '<div class="ais-article-meta">' . "\n";

        if ( ! empty( $settings['show_author'] ) ) {
            echo '<span class="ais-article-meta-item ais-article-author-avatar">' . get_avatar( $post->post_author, 36 ) . '</span>';
            echo '<span class="ais-article-meta-item">' . esc_html( get_the_author_meta( 'display_name', $post->post_author ) ) . '</span>';
        }

        echo '<span class="ais-article-meta-item">';
        echo '<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>';
        echo esc_html( get_the_date( '', $post_id ) );
        echo '</span>';

        if ( ! empty( $settings['show_reading_time'] ) ) {
            echo '<span class="ais-article-meta-item">';
            echo '<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>';
            printf(
                /* translators: %d: estimated minutes to read the article */
                esc_html( _n( '%d min read', '%d min read', $minutes, 'ai-site-importer' ) ),
                (int) $minutes
            );
            echo '</span>';
        }

        echo "\n</div>\n";

        if ( has_post_thumbnail( $post_id ) ) {
            echo '<div class="ais-article-featured">' . get_the_post_thumbnail( $post_id, 'large' ) . "</div>\n";
        }

        if ( ! empty( $settings['show_toc'] ) && count( $headings ) > 1 ) {
            echo '<nav class="ais-article-toc" aria-label="' . esc_attr__( 'Table of contents', 'ai-site-importer' ) . '">' . "\n";
            echo '<div class="ais-article-toc-title">' . esc_html__( 'In this article', 'ai-site-importer' ) . "</div>\n<ol>\n";
            foreach ( $headings as $heading ) {
                $class = ( 'h3' === $heading['level'] ) ? ' class="is-sub"' : '';
                echo '<li' . $class . '><a href="#' . esc_attr( $heading['id'] ) . '">' . esc_html( $heading['text'] ) . "</a></li>\n";
            }
            echo "</ol>\n</nav>\n";
        }

        echo "</header>\n";

        // ---- Body --------------------------------------------------------
        echo '<div class="ais-article-body">' . "\n";
        echo $content;
        echo "\n</div>\n";

        // ---- Footer ------------------------------------------------------
        echo '<footer class="ais-article-footer">' . "\n";

        if ( ! empty( $settings['show_author'] ) ) {
            $bio = get_the_author_meta( 'description', $post->post_author );
            echo '<div class="ais-author-box">' . get_avatar( $post->post_author, 56 ) . '<div>';
            echo '<div class="ais-author-name">' . esc_html( get_the_author_meta( 'display_name', $post->post_author ) ) . '</div>';
            if ( $bio ) {
                echo '<p class="ais-author-bio">' . esc_html( $bio ) . '</p>';
            }
            echo "</div></div>\n";
        }

        if ( ! empty( $settings['show_share'] ) ) {
            $url   = rawurlencode( get_permalink( $post_id ) );
            $title = rawurlencode( get_the_title( $post_id ) );

            echo '<div class="ais-share-row">' . "\n";
            echo '<span class="ais-share-label">' . esc_html__( 'Share', 'ai-site-importer' ) . '</span>';

            echo '<a class="ais-share-link" target="_blank" rel="noopener noreferrer" href="https://twitter.com/intent/tweet?url=' . $url . '&text=' . $title . '" aria-label="Share on X">';
            echo '<svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor"><path d="M18.9 2H22l-7.1 8.1L23 22h-6.6l-5.2-6.8L5.3 22H2.2l7.6-8.7L1.7 2h6.8l4.7 6.2L18.9 2zm-1.1 18h1.7L7.3 3.8H5.5L17.8 20z"/></svg></a>';

            echo '<a class="ais-share-link" target="_blank" rel="noopener noreferrer" href="https://www.linkedin.com/sharing/share-offsite/?url=' . $url . '" aria-label="Share on LinkedIn">';
            echo '<svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor"><path d="M4.98 3.5A2.5 2.5 0 1 1 0 3.5a2.5 2.5 0 0 1 4.98 0zM.2 8.3h4.6V24H.2zM8.3 8.3h4.4v2.1h.1c.6-1.1 2.1-2.3 4.3-2.3 4.6 0 5.5 3 5.5 7V24h-4.6v-7.9c0-1.9 0-4.3-2.6-4.3s-3 2-3 4.1V24H8.3z"/></svg></a>';

            echo '<a class="ais-share-link" target="_blank" rel="noopener noreferrer" href="https://www.facebook.com/sharer/sharer.php?u=' . $url . '" aria-label="Share on Facebook">';
            echo '<svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor"><path d="M24 12.07C24 5.4 18.63 0 12 0S0 5.4 0 12.07C0 18.1 4.39 23.1 10.13 24v-8.44H7.08v-3.49h3.05V9.41c0-3.02 1.79-4.69 4.53-4.69 1.31 0 2.68.24 2.68.24v2.96h-1.51c-1.49 0-1.96.93-1.96 1.89v2.26h3.33l-.53 3.49h-2.8V24C19.61 23.1 24 18.1 24 12.07z"/></svg></a>';

            echo '<a class="ais-share-link" target="_blank" rel="noopener noreferrer" href="https://api.whatsapp.com/send?text=' . $title . '%20' . $url . '" aria-label="Share on WhatsApp">';
            echo '<svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor"><path d="M17.5 14.4c-.3-.1-1.8-.9-2-1s-.5-.1-.7.1-.8 1-.9 1.2-.3.2-.6.1a8 8 0 0 1-2.4-1.5 9 9 0 0 1-1.6-2c-.2-.3 0-.5.1-.6l.5-.6.3-.5v-.5l-.9-2.2c-.2-.6-.5-.5-.7-.5h-.6a1.2 1.2 0 0 0-.8.4A3.4 3.4 0 0 0 6 9c0 1.5 1.1 3 1.2 3.2A12 12 0 0 0 12 16.9c2.8 1 2.8.7 3.3.7a3 3 0 0 0 2-1.4 2.5 2.5 0 0 0 .2-1.4l-.5-.3M12 22a10 10 0 0 1-5.1-1.4L2 22l1.4-4.8A10 10 0 1 1 12 22z"/></svg></a>';

            echo "\n</div>\n";
        }

        echo "</footer>\n";
        echo "</article>\n</div>\n";
        } // end classic design branch

        if ( ! empty( $chrome['footer'] ) ) {
            echo $chrome['footer'] . "\n";
        }

        if ( ! empty( $settings['show_progress'] ) ) {
            ?>
            <script>
            (function () {
                var bar = document.getElementById('ais-reading-progress');
                if (!bar) return;
                function update() {
                    var max = document.documentElement.scrollHeight - window.innerHeight;
                    var pct = max > 0 ? (window.scrollY / max) * 100 : 0;
                    bar.style.width = Math.min(100, Math.max(0, pct)) + '%';
                }
                window.addEventListener('scroll', update, { passive: true });
                window.addEventListener('resize', update);
                update();
            })();
            </script>
            <?php
        }

        wp_footer();
        echo "\n</body>\n</html>\n";

        exit;
    }

    /**
     * Keeps only stylesheet/font/style tags from an imported page's head.
     * Scripts and meta from the source page have no business running on a
     * different post.
     */
    private static function filter_chrome_head( $head ) {
        $kept = array();

        if ( preg_match_all( '/<link\b[^>]*rel=["\']stylesheet["\'][^>]*>/i', $head, $links ) ) {
            $kept = array_merge( $kept, $links[0] );
        }
        if ( preg_match_all( '/<link\b[^>]*rel=["\']preconnect["\'][^>]*>/i', $head, $pre ) ) {
            $kept = array_merge( $kept, $pre[0] );
        }
        if ( preg_match_all( '/<style\b[^>]*>.*?<\/style>/is', $head, $styles ) ) {
            $kept = array_merge( $kept, $styles[0] );
        }

        return implode( "\n", $kept );
    }
}

}
