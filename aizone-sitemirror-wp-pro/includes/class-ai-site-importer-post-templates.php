<?php
/**
 * AI to WordPress Converter - Single post template designs
 *
 * Four ready-made designs for the Blog Article Template
 * (AI_Site_Importer_Article_Template). The article renderer keeps its
 * document shell - head, site chrome, reading progress, wp_head/footer -
 * and this class owns the article itself: its layout per design plus the
 * stylesheet that dresses it.
 *
 * The four designs:
 *   classic  - the original reading-optimised article (keeps the existing
 *              article-template.css untouched, zero regression risk)
 *   magazine - full-bleed cover hero with the title overlaid, drop cap,
 *              pull-quote styling
 *   minimal  - narrow centred column, serif headlines, quiet and calm
 *   split    - sticky sidebar carrying the table of contents, share links
 *              and author card next to the article body
 *
 * Picking a design never touches the post content - it only changes how
 * the same title, meta, featured image and body are presented.
 *
 * By Imran Khadim - https://imrankhadim.com
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'AI_Site_Importer_Post_Templates' ) ) {

class AI_Site_Importer_Post_Templates {

    const OPTION = 'ai_site_importer_post_template';

    /**
     * The available designs, in display order.
     *
     * @return array id => array( name, description )
     */
    public static function templates() {
        return array(
            'classic'  => array(
                'name'        => __( 'Classic Article', 'ai-site-importer' ),
                'description' => __( 'The original clean reading layout: title block, meta row, featured image, comfortable measure. The safe all-rounder.', 'ai-site-importer' ),
            ),
            'magazine' => array(
                'name'        => __( 'Magazine Cover', 'ai-site-importer' ),
                'description' => __( 'Full-bleed cover image with the headline overlaid, drop cap opening and pull-quote styling. For stories that deserve drama.', 'ai-site-importer' ),
            ),
            'minimal'  => array(
                'name'        => __( 'Minimal Reader', 'ai-site-importer' ),
                'description' => __( 'A narrow centred column with serif headlines and generous line height. Nothing between the reader and the words.', 'ai-site-importer' ),
            ),
            'split'    => array(
                'name'        => __( 'Sidebar Editorial', 'ai-site-importer' ),
                'description' => __( 'Sticky sidebar with table of contents, share links and author card beside the article. Built for long guides.', 'ai-site-importer' ),
            ),
        );
    }

    /**
     * The currently selected design id.
     *
     * @return string
     */
    public static function get_selected() {
        $templates = self::templates();
        $id        = get_option( self::OPTION, 'classic' );
        return isset( $templates[ $id ] ) ? $id : 'classic';
    }

    /**
     * Persist the selected design.
     *
     * @param string $id
     * @return string The id that was actually stored.
     */
    public static function save_selected( $id ) {
        $id        = sanitize_key( (string) $id );
        $templates = self::templates();
        if ( ! isset( $templates[ $id ] ) ) {
            $id = 'classic';
        }
        update_option( self::OPTION, $id, false );
        return $id;
    }

    /**
     * Whether a design is rendered by this class (classic keeps the legacy
     * article-template.css path inside the article template renderer).
     *
     * @param string|null $id
     * @return bool
     */
    public static function is_custom_design( $id = null ) {
        if ( null === $id ) {
            $id = self::get_selected();
        }
        return 'classic' !== $id && array_key_exists( $id, self::templates() );
    }

    /**
     * The stylesheet for one of the custom designs.
     *
     * Scoped under .ais-post--{id} so it can never leak into the shared
     * header/footer. Colours follow the Global Styles palette variables
     * when they exist and fall back to sane defaults otherwise.
     *
     * @param string|null $id
     * @return string
     */
    public static function css( $id = null ) {
        if ( null === $id ) {
            $id = self::get_selected();
        }
        $method = 'css_' . preg_replace( '/[^a-z]/', '', (string) $id );
        if ( ! method_exists( __CLASS__, $method ) || 'classic' === $id ) {
            return '';
        }
        return self::css_base( $id ) . self::{$method}();
    }

    /**
     * Shared palette variables per design scope.
     */
    private static function css_base( $id ) {
        $s = '.ais-post--' . $id;
        return ''
        . $s . '{'
        . '--ap-accent:var(--ais-tpl-accent,#ea580c);'
        . '--ap-heading:var(--ais-tpl-heading,#111827);'
        . '--ap-text:var(--ais-tpl-text,#374151);'
        . '--ap-muted:var(--ais-tpl-muted,#6b7280);'
        . '--ap-bg:var(--ais-tpl-bg,#ffffff);'
        . '--ap-line:var(--ais-tpl-line,#e5e7eb);'
        . '--ap-font:var(--ais-tpl-font,-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif);'
        . 'display:block;background:var(--ap-bg);color:var(--ap-text);'
        . 'font-family:var(--ap-font);-webkit-font-smoothing:antialiased;}'
        // Shared article typography pieces every design reuses.
        . $s . ' .ais-post-body{color:var(--ap-text);}'
        . $s . ' .ais-post-body img{max-width:100%;height:auto;border-radius:12px;}'
        . $s . ' .ais-post-body figure{margin:2em 0;}'
        . $s . ' .ais-post-body figcaption{font-size:13px;color:var(--ap-muted);text-align:center;margin-top:10px;}'
        . $s . ' .ais-post-body a{color:var(--ap-accent);text-decoration:underline;text-underline-offset:3px;}'
        . $s . ' .ais-post-body a:hover{color:var(--ap-heading);}'
        . $s . ' .ais-post-toc{background:#f9fafb;border:1px solid var(--ap-line);border-radius:14px;padding:22px 26px;margin:0 0 2.4em;}'
        . $s . ' .ais-post-toc-title{font-size:12px;font-weight:800;letter-spacing:.14em;text-transform:uppercase;color:var(--ap-heading);margin-bottom:12px;}'
        . $s . ' .ais-post-toc ol{margin:0;padding:0;list-style:none;display:flex;flex-direction:column;gap:8px;}'
        . $s . ' .ais-post-toc li{font-size:14.5px;line-height:1.5;}'
        . $s . ' .ais-post-toc li.is-sub{padding-left:18px;}'
        . $s . ' .ais-post-toc a{color:var(--ap-text);text-decoration:none;}'
        . $s . ' .ais-post-toc a:hover{color:var(--ap-accent);}';
    }

    /**
     * Magazine Cover: full-bleed hero, overlaid headline, drop cap.
     */
    private static function css_magazine() {
        $s = '.ais-post--magazine';
        return ''
        . $s . ' .ais-post-hero{position:relative;display:flex;align-items:flex-end;min-height:min(72vh,640px);background:#111827;color:#fff;overflow:hidden;}'
        . $s . ' .ais-post-hero-media{position:absolute;inset:0;}'
        . $s . ' .ais-post-hero-media img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;border-radius:0;}'
        . $s . ' .ais-post-hero::after{content:"";position:absolute;inset:0;background:linear-gradient(180deg,rgba(17,24,39,.25) 0%,rgba(17,24,39,.55) 55%,rgba(17,24,39,.92) 100%);}'
        . $s . ' .ais-post-hero-inner{position:relative;z-index:1;width:100%;max-width:900px;margin:0 auto;padding:96px 24px 60px;}'
        . $s . ' .ais-post-eyebrow{display:inline-block;font-size:12px;font-weight:800;letter-spacing:.18em;text-transform:uppercase;color:#fff;background:var(--ap-accent);padding:7px 14px;border-radius:999px;margin:0 0 20px;}'
        . $s . ' .ais-post-title{margin:0 0 18px;font-size:clamp(34px,5.6vw,64px);line-height:1.04;font-weight:800;letter-spacing:-.025em;color:#fff;max-width:16ch;}'
        . $s . ' .ais-post-excerpt{margin:0 0 26px;font-size:clamp(16px,2vw,20px);line-height:1.6;color:rgba(255,255,255,.82);max-width:56ch;}'
        . $s . ' .ais-post-meta{display:flex;flex-wrap:wrap;align-items:center;gap:10px 22px;font-size:14px;color:rgba(255,255,255,.78);}'
        . $s . ' .ais-post-meta .avatar{border-radius:50%;display:block;}'
        . $s . ' .ais-post-meta-item{display:inline-flex;align-items:center;gap:8px;}'
        . $s . ' .ais-post-meta-item strong{color:#fff;font-weight:700;}'
        . $s . ' .ais-post-body{max-width:780px;margin:0 auto;padding:60px 24px 20px;font-size:18.5px;line-height:1.9;}'
        . $s . ' .ais-post-body>p:first-of-type::first-letter{float:left;font-size:64px;line-height:.82;font-weight:800;color:var(--ap-heading);padding:6px 12px 0 0;}'
        . $s . ' .ais-post-body h2{font-size:clamp(24px,3vw,32px);line-height:1.2;font-weight:800;letter-spacing:-.02em;color:var(--ap-heading);margin:2.2em 0 .8em;}'
        . $s . ' .ais-post-body h3{font-size:21px;font-weight:700;color:var(--ap-heading);margin:1.8em 0 .7em;}'
        . $s . ' .ais-post-body p{margin:0 0 1.6em;}'
        . $s . ' .ais-post-body ul,.ais-post-body ol{margin:0 0 1.6em;padding-left:1.4em;}'
        . $s . ' .ais-post-body li{margin-bottom:.55em;}'
        . $s . ' .ais-post-body blockquote{position:relative;margin:2.4em 0;padding:8px 0 8px 32px;border-left:4px solid var(--ap-accent);font-size:22px;line-height:1.55;font-weight:600;color:var(--ap-heading);}'
        . $s . ' .ais-post-footer{max-width:780px;margin:0 auto;padding:10px 24px 80px;}'
        . $s . ' .ais-post-author{display:flex;gap:18px;align-items:flex-start;background:#f9fafb;border:1px solid var(--ap-line);border-radius:18px;padding:26px;margin:0 0 26px;}'
        . $s . ' .ais-post-author img{border-radius:50%;flex:none;}'
        . $s . ' .ais-post-author-name{font-size:16px;font-weight:800;color:var(--ap-heading);margin-bottom:6px;}'
        . $s . ' .ais-post-author-bio{margin:0;font-size:14.5px;line-height:1.7;color:var(--ap-muted);}'
        . $s . ' .ais-post-share{display:flex;align-items:center;gap:10px;}'
        . $s . ' .ais-post-share-label{font-size:12px;font-weight:800;letter-spacing:.14em;text-transform:uppercase;color:var(--ap-muted);margin-right:6px;}'
        . $s . ' .ais-post-share a{display:inline-flex;align-items:center;justify-content:center;width:40px;height:40px;border-radius:50%;border:1px solid var(--ap-line);color:var(--ap-text);text-decoration:none;transition:all .18s ease;}'
        . $s . ' .ais-post-share a:hover{background:var(--ap-heading);border-color:var(--ap-heading);color:#fff;}'
        . '@media(max-width:640px){'
        . $s . ' .ais-post-hero{min-height:78vh;}'
        . $s . ' .ais-post-body{font-size:17px;padding-top:44px;}'
        . $s . ' .ais-post-body>p:first-of-type::first-letter{font-size:52px;}'
        . '}';
    }

    /**
     * Minimal Reader: narrow centred serif column.
     */
    private static function css_minimal() {
        $s = '.ais-post--minimal';
        return ''
        . $s . ' .ais-post-head{max-width:700px;margin:0 auto;padding:72px 24px 0;text-align:center;}'
        . $s . ' .ais-post-eyebrow{margin:0 0 18px;font-size:12px;font-weight:700;letter-spacing:.22em;text-transform:uppercase;color:var(--ap-accent);}'
        . $s . ' .ais-post-title{margin:0 0 20px;font-family:Georgia,"Times New Roman",serif;font-size:clamp(34px,5.4vw,56px);line-height:1.12;font-weight:700;letter-spacing:-.01em;color:var(--ap-heading);}'
        . $s . ' .ais-post-excerpt{margin:0 0 28px;font-size:18px;line-height:1.65;color:var(--ap-muted);font-style:italic;}'
        . $s . ' .ais-post-meta{display:flex;flex-wrap:wrap;justify-content:center;align-items:center;gap:8px 20px;font-size:13.5px;color:var(--ap-muted);}'
        . $s . ' .ais-post-meta .avatar{border-radius:50%;}'
        . $s . ' .ais-post-meta-item{display:inline-flex;align-items:center;gap:7px;}'
        . $s . ' .ais-post-featured{max-width:920px;margin:44px auto 0;padding:0 24px;}'
        . $s . ' .ais-post-featured img{width:100%;height:auto;border-radius:18px;display:block;}'
        . $s . ' .ais-post-body{max-width:700px;margin:0 auto;padding:52px 24px 16px;font-size:19.5px;line-height:1.95;color:#292524;}'
        . $s . ' .ais-post-body h2{font-family:Georgia,"Times New Roman",serif;font-size:30px;font-weight:700;color:var(--ap-heading);margin:2.4em 0 .9em;line-height:1.25;}'
        . $s . ' .ais-post-body h3{font-family:Georgia,"Times New Roman",serif;font-size:23px;color:var(--ap-heading);margin:2em 0 .8em;}'
        . $s . ' .ais-post-body p{margin:0 0 1.7em;}'
        . $s . ' .ais-post-body ul,.ais-post-body ol{margin:0 0 1.7em;padding-left:1.3em;}'
        . $s . ' .ais-post-body li{margin-bottom:.6em;}'
        . $s . ' .ais-post-body blockquote{margin:2.4em 0;padding:0;font-family:Georgia,"Times New Roman",serif;font-size:24px;line-height:1.5;font-style:italic;color:var(--ap-heading);text-align:center;}'
        . $s . ' .ais-post-body hr{border:0;border-top:1px solid var(--ap-line);margin:3em auto;width:120px;}'
        . $s . ' .ais-post-footer{max-width:700px;margin:0 auto;padding:8px 24px 90px;text-align:center;}'
        . $s . ' .ais-post-author{border-top:1px solid var(--ap-line);padding-top:36px;margin-bottom:30px;}'
        . $s . ' .ais-post-author img{border-radius:50%;margin-bottom:14px;}'
        . $s . ' .ais-post-author-name{font-size:15px;font-weight:800;color:var(--ap-heading);letter-spacing:.02em;}'
        . $s . ' .ais-post-author-bio{margin:8px auto 0;font-size:14.5px;line-height:1.7;color:var(--ap-muted);max-width:52ch;}'
        . $s . ' .ais-post-share{display:inline-flex;align-items:center;gap:10px;}'
        . $s . ' .ais-post-share-label{font-size:12px;font-weight:700;letter-spacing:.16em;text-transform:uppercase;color:var(--ap-muted);margin-right:4px;}'
        . $s . ' .ais-post-share a{color:var(--ap-muted);text-decoration:none;display:inline-flex;}'
        . $s . ' .ais-post-share a:hover{color:var(--ap-accent);}'
        . '@media(max-width:640px){'
        . $s . ' .ais-post-head{padding-top:52px;}'
        . $s . ' .ais-post-body{font-size:17.5px;}'
        . '}';
    }

    /**
     * Sidebar Editorial: sticky sidebar with TOC, share and author.
     */
    private static function css_split() {
        $s = '.ais-post--split';
        return ''
        . $s . ' .ais-post-head{border-bottom:1px solid var(--ap-line);background:#fafafa;}'
        . $s . ' .ais-post-head-inner{max-width:1180px;margin:0 auto;padding:64px 24px 48px;}'
        . $s . ' .ais-post-eyebrow{margin:0 0 16px;font-size:12px;font-weight:800;letter-spacing:.18em;text-transform:uppercase;color:var(--ap-accent);}'
        . $s . ' .ais-post-title{margin:0 0 16px;font-size:clamp(30px,4.4vw,50px);line-height:1.08;font-weight:800;letter-spacing:-.025em;color:var(--ap-heading);max-width:20ch;}'
        . $s . ' .ais-post-excerpt{margin:0 0 24px;font-size:17px;line-height:1.65;color:var(--ap-muted);max-width:62ch;}'
        . $s . ' .ais-post-meta{display:flex;flex-wrap:wrap;align-items:center;gap:10px 22px;font-size:14px;color:var(--ap-muted);}'
        . $s . ' .ais-post-meta .avatar{border-radius:50%;}'
        . $s . ' .ais-post-meta-item{display:inline-flex;align-items:center;gap:8px;}'
        . $s . ' .ais-post-meta-item strong{color:var(--ap-heading);}'
        . $s . ' .ais-post-layout{display:grid;grid-template-columns:300px minmax(0,1fr);gap:64px;max-width:1180px;margin:0 auto;padding:52px 24px 90px;align-items:start;}'
        . $s . ' .ais-post-side{position:sticky;top:28px;display:flex;flex-direction:column;gap:26px;}'
        . $s . ' .ais-post-toc{margin:0;}'
        . $s . ' .ais-post-sharebox{border:1px solid var(--ap-line);border-radius:14px;padding:20px 22px;}'
        . $s . ' .ais-post-share-label{display:block;font-size:11px;font-weight:800;letter-spacing:.16em;text-transform:uppercase;color:var(--ap-muted);margin-bottom:12px;}'
        . $s . ' .ais-post-share{display:flex;gap:8px;}'
        . $s . ' .ais-post-share a{display:inline-flex;align-items:center;justify-content:center;width:38px;height:38px;border-radius:10px;background:#f3f4f6;color:var(--ap-text);text-decoration:none;}'
        . $s . ' .ais-post-share a:hover{background:var(--ap-accent);color:#fff;}'
        . $s . ' .ais-post-author{border:1px solid var(--ap-line);border-radius:14px;padding:22px;}'
        . $s . ' .ais-post-author img{border-radius:50%;margin-bottom:12px;}'
        . $s . ' .ais-post-author-name{font-size:15px;font-weight:800;color:var(--ap-heading);margin-bottom:6px;}'
        . $s . ' .ais-post-author-bio{margin:0;font-size:13.5px;line-height:1.65;color:var(--ap-muted);}'
        . $s . ' .ais-post-featured{margin:0 0 12px;}'
        . $s . ' .ais-post-featured img{width:100%;height:auto;border-radius:14px;display:block;}'
        . $s . ' .ais-post-body{font-size:17.5px;line-height:1.85;}'
        . $s . ' .ais-post-body h2{font-size:27px;font-weight:800;letter-spacing:-.02em;color:var(--ap-heading);margin:2.2em 0 .8em;line-height:1.25;}'
        . $s . ' .ais-post-body h3{font-size:21px;font-weight:700;color:var(--ap-heading);margin:1.8em 0 .7em;}'
        . $s . ' .ais-post-body p{margin:0 0 1.6em;}'
        . $s . ' .ais-post-body ul,.ais-post-body ol{margin:0 0 1.6em;padding-left:1.4em;}'
        . $s . ' .ais-post-body li{margin-bottom:.55em;}'
        . $s . ' .ais-post-body blockquote{margin:2.2em 0;padding:20px 26px;background:#fafafa;border-radius:0 14px 14px 0;border-left:4px solid var(--ap-accent);font-size:18px;line-height:1.6;color:var(--ap-heading);}'
        . '@media(max-width:900px){'
        . $s . ' .ais-post-layout{grid-template-columns:1fr;gap:40px;}'
        . $s . ' .ais-post-side{position:static;display:grid;grid-template-columns:1fr 1fr;gap:18px;}'
        . $s . ' .ais-post-sharebox{grid-column:1/-1;}'
        . '}'
        . '@media(max-width:560px){'
        . $s . ' .ais-post-side{grid-template-columns:1fr;}'
        . '}';
    }

    /* ======================================================================
       Article markup builders
       ====================================================================== */

    /**
     * Build the <article> inner markup for a custom design.
     *
     * @param int   $post_id
     * @param array $settings Article template settings.
     * @return string
     */
    public static function article_html( $post_id, $settings ) {
        $design = self::get_selected();
        if ( ! self::is_custom_design( $design ) ) {
            return '';
        }

        $post = get_post( $post_id );
        if ( ! $post ) {
            return '';
        }

        remove_filter( 'the_content', 'wpautop' );
        remove_filter( 'the_content', 'wptexturize' );

        $content  = apply_filters( 'the_content', $post->post_content );
        $headings = array();
        if ( ! empty( $settings['show_toc'] ) ) {
            $content = self::add_heading_anchors( $content, $headings );
        }

        $data = array(
            'post_id'  => $post_id,
            'post'     => $post,
            'settings' => $settings,
            'content'  => $content,
            'headings' => $headings,
            'minutes'  => self::reading_time( $post->post_content ),
        );

        $method = 'build_' . $design;
        if ( ! method_exists( __CLASS__, $method ) ) {
            return '';
        }

        return self::{$method}( $data );
    }

    /**
     * Shared bits used by every custom design.
     */
    private static function eyebrow( $data ) {
        $categories = get_the_category( $data['post_id'] );
        if ( empty( $categories ) ) {
            return '';
        }
        return '<div class="ais-post-eyebrow">' . esc_html( $categories[0]->name ) . '</div>';
    }

    private static function meta_row( $data, $with_author = true ) {
        $settings = $data['settings'];
        $post     = $data['post'];

        $html = '<div class="ais-post-meta">';
        if ( $with_author && ! empty( $settings['show_author'] ) ) {
            $html .= '<span class="ais-post-meta-item">' . get_avatar( $post->post_author, 32 ) . '<strong>' . esc_html( get_the_author_meta( 'display_name', $post->post_author ) ) . '</strong></span>';
        }
        $html .= '<span class="ais-post-meta-item">' . esc_html( get_the_date( '', $data['post_id'] ) ) . '</span>';
        if ( ! empty( $settings['show_reading_time'] ) ) {
            $html .= '<span class="ais-post-meta-item">' . sprintf(
                /* translators: %d: estimated minutes to read the article */
                esc_html( _n( '%d min read', '%d min read', $data['minutes'], 'ai-site-importer' ) ),
                (int) $data['minutes']
            ) . '</span>';
        }
        $html .= '</div>';

        return $html;
    }

    private static function share_row( $data, $bare = false ) {
        if ( empty( $data['settings']['show_share'] ) ) {
            return '';
        }

        $url   = rawurlencode( get_permalink( $data['post_id'] ) );
        $title = rawurlencode( get_the_title( $data['post_id'] ) );

        $links = array(
            array(
                'label' => 'Share on X',
                'href'  => 'https://twitter.com/intent/tweet?url=' . $url . '&text=' . $title,
                'svg'   => '<path d="M18.9 2H22l-7.1 8.1L23 22h-6.6l-5.2-6.8L5.3 22H2.2l7.6-8.7L1.7 2h6.8l4.7 6.2L18.9 2zm-1.1 18h1.7L7.3 3.8H5.5L17.8 20z"/>',
            ),
            array(
                'label' => 'Share on LinkedIn',
                'href'  => 'https://www.linkedin.com/sharing/share-offsite/?url=' . $url,
                'svg'   => '<path d="M4.98 3.5A2.5 2.5 0 1 1 0 3.5a2.5 2.5 0 0 1 4.98 0zM.2 8.3h4.6V24H.2zM8.3 8.3h4.4v2.1h.1c.6-1.1 2.1-2.3 4.3-2.3 4.6 0 5.5 3 5.5 7V24h-4.6v-7.9c0-1.9 0-4.3-2.6-4.3s-3 2-3 4.1V24H8.3z"/>',
            ),
            array(
                'label' => 'Share on Facebook',
                'href'  => 'https://www.facebook.com/sharer/sharer.php?u=' . $url,
                'svg'   => '<path d="M24 12.07C24 5.4 18.63 0 12 0S0 5.4 0 12.07C0 18.1 4.39 23.1 10.13 24v-8.44H7.08v-3.49h3.05V9.41c0-3.02 1.79-4.69 4.53-4.69 1.31 0 2.68.24 2.68.24v2.96h-1.51c-1.49 0-1.96.93-1.96 1.89v2.26h3.33l-.53 3.49h-2.8V24C19.61 23.1 24 18.1 24 12.07z"/>',
            ),
            array(
                'label' => 'Share on WhatsApp',
                'href'  => 'https://api.whatsapp.com/send?text=' . $title . '%20' . $url,
                'svg'   => '<path d="M17.5 14.4c-.3-.1-1.8-.9-2-1s-.5-.1-.7.1-.8 1-.9 1.2-.3.2-.6.1a8 8 0 0 1-2.4-1.5 9 9 0 0 1-1.6-2c-.2-.3 0-.5.1-.6l.5-.6.3-.5v-.5l-.9-2.2c-.2-.6-.5-.5-.7-.5h-.6a1.2 1.2 0 0 0-.8.4A3.4 3.4 0 0 0 6 9c0 1.5 1.1 3 1.2 3.2A12 12 0 0 0 12 16.9c2.8 1 2.8.7 3.3.7a3 3 0 0 0 2-1.4 2.5 2.5 0 0 0 .2-1.4l-.5-.3M12 22a10 10 0 0 1-5.1-1.4L2 22l1.4-4.8A10 10 0 1 1 12 22z"/>',
            ),
        );

        $html = '<div class="ais-post-share">';
        if ( ! $bare ) {
            $html .= '<span class="ais-post-share-label">' . esc_html__( 'Share', 'ai-site-importer' ) . '</span>';
        }
        foreach ( $links as $link ) {
            $html .= '<a target="_blank" rel="noopener noreferrer" href="' . esc_url( $link['href'] ) . '" aria-label="' . esc_attr( $link['label'] ) . '">'
                . '<svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor">' . $link['svg'] . '</svg></a>';
        }
        $html .= '</div>';

        return $html;
    }

    private static function author_box( $data ) {
        if ( empty( $data['settings']['show_author'] ) ) {
            return '';
        }

        $post = $data['post'];
        $bio  = get_the_author_meta( 'description', $post->post_author );

        $html = '<div class="ais-post-author">' . get_avatar( $post->post_author, 56 ) . '<div>';
        $html .= '<div class="ais-post-author-name">' . esc_html( get_the_author_meta( 'display_name', $post->post_author ) ) . '</div>';
        if ( $bio ) {
            $html .= '<p class="ais-post-author-bio">' . esc_html( $bio ) . '</p>';
        }
        $html .= '</div></div>';

        return $html;
    }

    private static function toc_nav( $data ) {
        if ( empty( $data['settings']['show_toc'] ) || count( $data['headings'] ) < 2 ) {
            return '';
        }

        $html = '<nav class="ais-post-toc" aria-label="' . esc_attr__( 'Table of contents', 'ai-site-importer' ) . '">';
        $html .= '<div class="ais-post-toc-title">' . esc_html__( 'In this article', 'ai-site-importer' ) . '</div><ol>';
        foreach ( $data['headings'] as $heading ) {
            $class = ( 'h3' === $heading['level'] ) ? ' class="is-sub"' : '';
            $html .= '<li' . $class . '><a href="#' . esc_attr( $heading['id'] ) . '">' . esc_html( $heading['text'] ) . '</a></li>';
        }
        $html .= '</ol></nav>';

        return $html;
    }

    private static function excerpt_block( $data ) {
        $excerpt = has_excerpt( $data['post_id'] ) ? get_the_excerpt( $data['post_id'] ) : '';
        if ( '' === $excerpt ) {
            return '';
        }
        return '<p class="ais-post-excerpt">' . esc_html( $excerpt ) . '</p>';
    }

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
        $words = str_word_count( wp_strip_all_tags( $content ) );
        return max( 1, (int) ceil( $words / 220 ) );
    }

    /* ------------------------------------------------------------------
       Magazine Cover
       ------------------------------------------------------------------ */

    private static function build_magazine( $data ) {
        $title = esc_html( get_the_title( $data['post_id'] ) );

        $hero_media = '';
        if ( has_post_thumbnail( $data['post_id'] ) ) {
            $hero_media = '<div class="ais-post-hero-media">' . get_the_post_thumbnail( $data['post_id'], 'full' ) . '</div>';
        }

        $html = '<article class="ais-post-article">';
        $html .= '<header class="ais-post-hero">' . $hero_media;
        $html .= '<div class="ais-post-hero-inner">';
        $html .= self::eyebrow( $data );
        $html .= '<h1 class="ais-post-title">' . $title . '</h1>';
        $html .= self::excerpt_block( $data );
        $html .= self::meta_row( $data );
        $html .= '</div></header>';

        $html .= '<div class="ais-post-body">';
        $html .= self::toc_nav( $data );
        $html .= $data['content'];
        $html .= '</div>';

        $html .= '<footer class="ais-post-footer">';
        $html .= self::author_box( $data );
        $html .= self::share_row( $data );
        $html .= '</footer></article>';

        return $html;
    }

    /* ------------------------------------------------------------------
       Minimal Reader
       ------------------------------------------------------------------ */

    private static function build_minimal( $data ) {
        $title = esc_html( get_the_title( $data['post_id'] ) );

        $html = '<article class="ais-post-article">';
        $html .= '<header class="ais-post-head">';
        $html .= self::eyebrow( $data );
        $html .= '<h1 class="ais-post-title">' . $title . '</h1>';
        $html .= self::excerpt_block( $data );
        $html .= self::meta_row( $data );
        $html .= '</header>';

        if ( has_post_thumbnail( $data['post_id'] ) ) {
            $html .= '<div class="ais-post-featured">' . get_the_post_thumbnail( $data['post_id'], 'large' ) . '</div>';
        }

        $html .= '<div class="ais-post-body">';
        $html .= self::toc_nav( $data );
        $html .= $data['content'];
        $html .= '</div>';

        $html .= '<footer class="ais-post-footer">';
        $html .= self::author_box( $data );
        $html .= self::share_row( $data );
        $html .= '</footer></article>';

        return $html;
    }

    /* ------------------------------------------------------------------
       Sidebar Editorial
       ------------------------------------------------------------------ */

    private static function build_split( $data ) {
        $title = esc_html( get_the_title( $data['post_id'] ) );

        $html = '<article class="ais-post-article">';
        $html .= '<header class="ais-post-head"><div class="ais-post-head-inner">';
        $html .= self::eyebrow( $data );
        $html .= '<h1 class="ais-post-title">' . $title . '</h1>';
        $html .= self::excerpt_block( $data );
        $html .= self::meta_row( $data );
        $html .= '</div></header>';

        $html .= '<div class="ais-post-layout">';

        // Sticky sidebar: contents, share, author.
        $html .= '<aside class="ais-post-side">';
        $html .= self::toc_nav( $data );
        $share = self::share_row( $data, true );
        if ( '' !== $share ) {
            $html .= '<div class="ais-post-sharebox"><span class="ais-post-share-label">' . esc_html__( 'Share this article', 'ai-site-importer' ) . '</span>' . $share . '</div>';
        }
        $html .= self::author_box( $data );
        $html .= '</aside>';

        $html .= '<div class="ais-post-main">';
        if ( has_post_thumbnail( $data['post_id'] ) ) {
            $html .= '<div class="ais-post-featured">' . get_the_post_thumbnail( $data['post_id'], 'large' ) . '</div>';
        }
        $html .= '<div class="ais-post-body">' . $data['content'] . '</div>';
        $html .= '</div>';

        $html .= '</div></article>';

        return $html;
    }

    /* ======================================================================
       Admin preview
       ====================================================================== */

    /**
     * A live schematic preview for the Templates screen: the real design
     * stylesheet plus placeholder blocks standing in for a real post.
     *
     * @param string $id
     * @return string
     */
    public static function preview_html( $id ) {
        $templates = self::templates();
        if ( ! isset( $templates[ $id ] ) ) {
            $id = 'classic';
        }

        if ( 'classic' === $id ) {
            return '<div class="ais-postpv ais-postpv--classic"><style>'
                . '.ais-postpv{border:1px solid #e5e7eb;border-radius:10px;overflow:hidden;background:#fff;padding:18px 16px;}'
                . '.ais-postpv-bar{height:8px;width:64px;border-radius:99px;background:#f97316;margin-bottom:12px;}'
                . '.ais-postpv-title{height:16px;border-radius:6px;background:#111827;margin-bottom:10px;}'
                . '.ais-postpv-meta{height:9px;width:45%;border-radius:6px;background:#d1d5db;margin-bottom:14px;}'
                . '.ais-postpv-img{height:74px;border-radius:10px;background:linear-gradient(135deg,#e5e7eb 0%,#cbd5e1 100%);margin-bottom:14px;}'
                . '.ais-postpv-line{height:9px;border-radius:6px;background:#e5e7eb;margin-bottom:8px;}'
                . '.ais-postpv-line.short{width:60%;margin-bottom:0;}'
                . '</style>'
                . '<div class="ais-postpv-bar"></div>'
                . '<div class="ais-postpv-title"></div>'
                . '<div class="ais-postpv-meta"></div>'
                . '<div class="ais-postpv-img"></div>'
                . '<div class="ais-postpv-line"></div><div class="ais-postpv-line"></div><div class="ais-postpv-line short"></div>'
                . '</div>';
        }

        $css = self::css( $id )
            // Card-scale overrides: the real stylesheet, shrunk to preview.
            . '.ais-postpv{border:1px solid #e5e7eb;border-radius:10px;overflow:hidden;background:#fff;}'
            . '.ais-postpv .pvimg{display:block;width:100%;height:100%;min-height:70px;background:linear-gradient(135deg,#e5e7eb 0%,#cbd5e1 100%);}'
            . '.ais-postpv .ais-post-hero{min-height:230px !important;}'
            . '.ais-postpv .ais-post-hero-inner{padding:60px 14px 18px !important;}'
            . '.ais-postpv .ais-post-eyebrow{font-size:8px !important;margin-bottom:8px !important;}'
            . '.ais-postpv .ais-post-title{font-size:19px !important;margin-bottom:8px !important;}'
            . '.ais-postpv .ais-post-excerpt{display:none;}'
            . '.ais-postpv .ais-post-meta{font-size:10px !important;gap:6px 10px !important;}'
            . '.ais-postpv .ais-post-head{padding:20px 14px 0 !important;}'
            . '.ais-postpv .ais-post-head-inner{padding:0 !important;}'
            . '.ais-postpv .ais-post-featured{margin:12px 0 0 !important;padding:0 14px !important;}'
            . '.ais-postpv .ais-post-body{font-size:11px !important;padding:16px 14px 8px !important;}'
            . '.ais-postpv .ais-post-body h2{font-size:14px !important;margin:1.2em 0 .5em !important;}'
            . '.ais-postpv .ais-post-body p{margin-bottom:1em !important;}'
            . '.ais-postpv .ais-post-body>p:first-of-type::first-letter{font-size:30px !important;}'
            . '.ais-postpv .ais-post-layout{display:block !important;padding:0 !important;}'
            . '.ais-postpv .ais-post-side{display:none !important;}';

        $hero = '';
        if ( 'magazine' === $id ) {
            $hero = '<header class="ais-post-hero"><div class="ais-post-hero-media"><span class="pvimg"></span></div>'
                . '<div class="ais-post-hero-inner"><div class="ais-post-eyebrow">Guides</div>'
                . '<h1 class="ais-post-title">How to choose the right SEO consultant</h1>'
                . '<div class="ais-post-meta"><span class="ais-post-meta-item"><strong>Imran Khadim</strong></span>'
                . '<span class="ais-post-meta-item">Sep 29, 2026</span></div>'
                . '</div></header>';
        } elseif ( 'minimal' === $id ) {
            $hero = '<header class="ais-post-head"><div class="ais-post-eyebrow">Guides</div>'
                . '<h1 class="ais-post-title">How to choose the right SEO consultant</h1>'
                . '<div class="ais-post-meta"><span class="ais-post-meta-item"><strong>Imran Khadim</strong></span>'
                . '<span class="ais-post-meta-item">Sep 29, 2026</span></div></header>'
                . '<div class="ais-post-featured"><span class="pvimg"></span></div>';
        } else {
            $hero = '<header class="ais-post-head"><div class="ais-post-head-inner"><div class="ais-post-eyebrow">Guides</div>'
                . '<h1 class="ais-post-title">How to choose the right SEO consultant</h1>'
                . '<div class="ais-post-meta"><span class="ais-post-meta-item"><strong>Imran Khadim</strong></span>'
                . '<span class="ais-post-meta-item">Sep 29, 2026</span></div>'
                . '</div></header>';
        }

        $side = '';
        if ( 'split' === $id ) {
            $side = '<aside class="ais-post-side"><nav class="ais-post-toc"><div class="ais-post-toc-title">In this article</div>'
                . '<ol><li><a>Ask the right questions</a></li><li><a>Warning signs</a></li></ol></nav></aside>';
        }

        $body_inner = '<div class="ais-post-body"><p>What to ask on the first call, the warning signs that tell you to walk away, and why the cheapest quote usually costs the most in the end.</p>'
            . '<h2>Ask the right questions</h2><p>A good consultant answers with specifics: which pages they will touch, what changes they will make, and how you will know it worked.</p></div>';

        if ( 'split' === $id ) {
            $main = '<div class="ais-post-layout">' . $side . '<div class="ais-post-main">' . $body_inner . '</div></div>';
        } else {
            $main = $body_inner;
        }

        return '<div class="ais-postpv"><style>' . $css . '</style>'
            . '<div class="ais-post--' . esc_attr( $id ) . '"><article class="ais-post-article">'
            . $hero . $main
            . '</article></div></div>';
    }
}

}
