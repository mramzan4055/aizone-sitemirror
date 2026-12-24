<?php
/**
 * AI to WordPress Converter - Blog template designs
 *
 * Four ready-made designs for the built-in Blog / Archive Listing template.
 * The archive route lists real posts through the {{ais_post_list}} token,
 * which always renders the same neutral markup (see
 * AI_Site_Importer_Templates::result_list()); each design here is a wrapper
 * plus a stylesheet that dresses that markup differently. Picking a design
 * therefore never touches the post loop - it only changes the look.
 *
 * The four designs:
 *   classic   - card grid with featured images (the imrankhadim.com look)
 *   magazine  - first post featured large, the rest in a two-column grid
 *   minimal   - text-first list, no images, quiet dividers
 *   editorial - numbered rows with alternating image placement
 *
 * By Imran Khadim - https://imrankhadim.com
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'AI_Site_Importer_Blog_Templates' ) ) {

class AI_Site_Importer_Blog_Templates {

    const OPTION = 'ai_site_importer_blog_template';

    /**
     * The available designs, in display order.
     *
     * @return array id => array( name, description )
     */
    public static function templates() {
        return array(
            'classic'   => array(
                'name'        => __( 'Classic Cards', 'ai-site-importer' ),
                'description' => __( 'A clean three-column card grid with featured images, date meta and excerpts. The safe all-rounder.', 'ai-site-importer' ),
            ),
            'magazine'  => array(
                'name'        => __( 'Magazine', 'ai-site-importer' ),
                'description' => __( 'The latest post featured large up top, the rest in a two-column grid. Built for sites that publish often.', 'ai-site-importer' ),
            ),
            'minimal'   => array(
                'name'        => __( 'Minimal List', 'ai-site-importer' ),
                'description' => __( 'Text-first rows with quiet dividers and no images. Fast, calm, and easy to scan.', 'ai-site-importer' ),
            ),
            'editorial' => array(
                'name'        => __( 'Editorial', 'ai-site-importer' ),
                'description' => __( 'Numbered rows with alternating image placement and oversized headlines. For a bolder, magazine voice.', 'ai-site-importer' ),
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
     * The archive slot body: hero plus the post-list and pagination tokens,
     * wrapped in the selected design's scope class.
     *
     * The tokens are substituted later by the template renderer, exactly
     * like the other built-in designs.
     *
     * @return string
     */
    public static function archive_body() {
        $id = self::get_selected();

        $html  = '<main class="ais-blog ais-blog--' . esc_attr( $id ) . '">';
        $html .= '<div class="ais-blog__hero"><div class="ais-blog__hero-inner">';
        $html .= '<h1 class="ais-blog__title">{{ais_archive_title}}</h1>';
        $html .= '<p class="ais-blog__sub">{{ais_archive_text}}</p>{{ais_blog_chips}}';
        $html .= '</div></div>';
        $html .= '<div class="ais-blog__body">{{ais_post_list}}{{ais_pagination}}</div>';
        $html .= '</main>';

        return $html;
    }

    /**
     * The stylesheet for one design (or the selected one).
     *
     * Scoped under .ais-blog--{id} so it can never leak into the shared
     * header/footer or the rest of the page. Colours follow the built-in
     * template palette variables when they exist and fall back to sane
     * defaults when the archive renders inside borrowed chrome.
     *
     * @param string|null $id
     * @return string
     */
    public static function css( $id = null ) {
        if ( null === $id ) {
            $id = self::get_selected();
        }
        $method = 'css_' . preg_replace( '/[^a-z]/', '', (string) $id );
        if ( ! method_exists( __CLASS__, $method ) ) {
            $method = 'css_classic';
        }
        return self::css_base() . self::{$method}();
    }

    /**
     * Shared scaffolding: palette variables, hero, pagination, empty state.
     */
    private static function css_base() {
        return ''
        . '.ais-blog{'
        . '--ab-accent:var(--ais-tpl-accent,#ea580c);'
        . '--ab-heading:var(--ais-tpl-heading,#111827);'
        . '--ab-text:var(--ais-tpl-text,#374151);'
        . '--ab-muted:var(--ais-tpl-muted,#6b7280);'
        . '--ab-bg:var(--ais-tpl-bg,#ffffff);'
        . '--ab-line:var(--ais-tpl-line,#e5e7eb);'
        . '--ab-font:var(--ais-tpl-font,-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif);'
        . 'display:block;background:var(--ab-bg);color:var(--ab-text);'
        . 'font-family:var(--ab-font);-webkit-font-smoothing:antialiased;}'
        . '.ais-blog__hero{padding:clamp(44px,7vw,88px) 20px 38px;text-align:center;border-bottom:1px solid var(--ab-line);}'
        . '.ais-blog__hero-inner{max-width:780px;margin:0 auto;}'
        . '.ais-blog__eyebrow{margin:0 0 12px;font-size:12px;font-weight:700;letter-spacing:.16em;text-transform:uppercase;color:var(--ab-accent);}'
        . '.ais-blog__title{margin:0 0 12px;font-size:clamp(30px,5vw,52px);font-weight:800;line-height:1.08;letter-spacing:-.02em;color:var(--ab-heading);}'
        . '.ais-blog__sub{margin:0;font-size:16px;line-height:1.6;color:var(--ab-muted);}'
        . '.ais-blog__body{max-width:1140px;margin:0 auto;padding:44px 20px 76px;}'
        . '.ais-blog .ais-template-empty{margin:0;padding:48px 0;text-align:center;font-size:16px;color:var(--ab-muted);}'
        . '.ais-blog .ais-blog__sub:empty{display:none;}'
        . '.ais-blog .ais-template-results{margin:0;}.ais-blog .ais-template-result{align-items:stretch;}'
        . '.ais-blog .ais-template-result-thumb{flex:none;}.ais-blog .ais-template-result-thumb img{display:block;width:100%;max-width:none;height:100%;border-radius:0;object-fit:cover;transition:scale .35s;}'
        . '.ais-blog .ais-template-result:hover .ais-template-result-thumb img{scale:1.03;}'
        . '.ais-blog .ais-template-result-meta{display:flex;flex-wrap:wrap;align-items:center;gap:4px 12px;}'
        . '.ais-blog .ais-template-result-cat{display:inline-block;padding:4px 0;font-weight:700;color:var(--ab-accent);text-decoration:none;}'
        . '.ais-blog__cats{display:flex;flex-wrap:wrap;justify-content:center;gap:8px;margin-top:26px;}'
        . '.ais-blog__cats a{display:inline-flex;align-items:center;min-height:42px;box-sizing:border-box;padding:0 18px;border:1px solid var(--ab-line);border-radius:99px;font-size:14.5px;font-weight:600;color:var(--ab-heading);text-decoration:none;background:var(--ab-bg);}'
        . '.ais-blog__cats a:hover{border-color:var(--ab-heading);}.ais-blog__cats a[aria-current]{background:var(--ab-heading);border-color:var(--ab-heading);color:var(--ab-bg);}'
        . '.ais-blog a:focus-visible{outline:2px solid var(--ab-accent);outline-offset:3px;}'
        . '@media(prefers-reduced-motion:reduce){.ais-blog .ais-template-result,.ais-blog .ais-template-result-thumb img{transition:none!important;scale:none!important;transform:none!important;}}'
        . '.ais-blog .ais-template-pagination{margin-top:52px;}'
        . '.ais-blog .ais-template-pagination ul.page-numbers{display:flex;flex-wrap:wrap;gap:8px;justify-content:center;list-style:none;margin:0;padding:0;}'
        . '.ais-blog .ais-template-pagination a,.ais-blog .ais-template-pagination span.page-numbers{display:inline-block;min-width:42px;padding:10px 14px;text-align:center;font-size:14px;font-weight:600;line-height:1.2;color:var(--ab-text);text-decoration:none;background:#fff;border:1px solid var(--ab-line);border-radius:10px;}'
        . '.ais-blog .ais-template-pagination a:hover{border-color:var(--ab-accent);color:var(--ab-accent);}'
        . '.ais-blog .ais-template-pagination span.page-numbers.current{background:var(--ab-accent);border-color:var(--ab-accent);color:#fff;}'
        . '.ais-blog .ais-template-pagination span.page-numbers.dots{border:0;background:none;}';
    }

    /**
     * Shared card pieces used by the classic and magazine grids.
     */
    private static function css_card_bits( $scope ) {
        return ''
        . $scope . ' .ais-template-result{display:flex;flex-direction:column;background:#fff;border:1px solid var(--ab-line);border-radius:16px;overflow:hidden;transition:transform .18s ease,box-shadow .18s ease;}'
        . $scope . ' .ais-template-result:hover{transform:translateY(-4px);box-shadow:0 18px 40px -18px rgba(17,24,39,.28);}'
        . $scope . ' .ais-template-result-thumb{display:block;aspect-ratio:16/10;overflow:hidden;background:#f3f4f6;}'
        . $scope . ' .ais-template-result-body{display:flex;flex-direction:column;gap:10px;padding:22px;flex:1;}'
        . $scope . ' .ais-template-result-meta{margin:0;font-size:12.5px;letter-spacing:.03em;color:var(--ab-muted);}'
        . $scope . ' .ais-template-result-title{margin:0;font-size:19px;line-height:1.35;font-weight:700;color:var(--ab-heading);}'
        . $scope . ' .ais-template-result-title a{color:inherit;text-decoration:none;}'
        . $scope . ' .ais-template-result-title a:hover{color:var(--ab-accent);}'
        . $scope . ' .ais-template-result-excerpt{margin:0;font-size:14.5px;line-height:1.65;color:var(--ab-text);display:-webkit-box;-webkit-line-clamp:3;-webkit-box-orient:vertical;overflow:hidden;}'
        . $scope . ' .ais-template-result-link{margin-top:auto;padding-top:8px;font-size:14px;font-weight:700;color:var(--ab-accent);text-decoration:none;}'
        . $scope . ' .ais-template-result-link:hover{text-decoration:underline;}';
    }

    private static function css_classic() {
        $s = '.ais-blog--classic';
        return self::css_card_bits( $s )
        . $s . ' .ais-template-results{display:grid;grid-template-columns:repeat(3,1fr);gap:28px;}'
        . '@media(max-width:960px){' . $s . ' .ais-template-results{grid-template-columns:repeat(2,1fr);}}'
        . '@media(max-width:620px){' . $s . ' .ais-template-results{grid-template-columns:1fr;}}';
    }

    private static function css_magazine() {
        $s = '.ais-blog--magazine';
        return self::css_card_bits( $s )
        . $s . ' .ais-template-results{display:grid;grid-template-columns:repeat(2,1fr);gap:30px;}'
        // The latest post becomes the cover story.
        . $s . ' .ais-template-result:first-child{grid-column:1/-1;display:grid;grid-template-columns:1.15fr 1fr;padding:0;background:#111827;border-color:#111827;}'
        . $s . ' .ais-template-result:first-child .ais-template-result-thumb{aspect-ratio:auto;min-height:340px;height:100%;}'
        . $s . ' .ais-template-result:first-child .ais-template-result-body{padding:44px;justify-content:center;}'
        . $s . ' .ais-template-result:first-child .ais-template-result-title{font-size:clamp(24px,3vw,36px);line-height:1.15;}'
        . $s . ' .ais-template-result:first-child .ais-template-result-title a{color:#fff;}'
        . $s . ' .ais-template-result:first-child .ais-template-result-title a:hover{color:var(--ab-accent);}'
        . $s . ' .ais-template-result:first-child :is(.ais-template-result-meta,.ais-template-result-cat){color:#cbd5e1;}'
        . $s . ' .ais-template-result:first-child .ais-template-result-link{color:#fff;}'
        . $s . ' .ais-template-result:first-child .ais-template-result-excerpt{color:#d1d5db;-webkit-line-clamp:4;}'
        . $s . ' .ais-template-result:first-child:hover{transform:none;}'
        . '@media(max-width:860px){'
        . $s . ' .ais-template-results{grid-template-columns:1fr;}'
        . $s . ' .ais-template-result:first-child{grid-template-columns:1fr;}'
        . $s . ' .ais-template-result:first-child .ais-template-result-thumb{aspect-ratio:16/9;min-height:0;}'
        . $s . ' .ais-template-result:first-child .ais-template-result-body{padding:28px;}'
        . '}';
    }

    private static function css_minimal() {
        $s = '.ais-blog--minimal';
        return ''
        . $s . ' .ais-blog__hero{text-align:left;}'
        . $s . ' .ais-blog__hero-inner{max-width:720px;margin:0 auto;}' . $s . ' .ais-blog__cats{justify-content:flex-start;}' . $s . ' .ais-template-result-cat{letter-spacing:0;text-transform:none;}'
        . $s . ' .ais-blog__body{max-width:720px;}'
        . $s . ' .ais-template-results{display:block;}'
        . $s . ' .ais-template-result{display:block;padding:32px 0;border-bottom:1px solid var(--ab-line);}'
        . $s . ' .ais-template-result:first-child{border-top:1px solid var(--ab-line);}'
        . $s . ' .ais-template-result-thumb{display:none;}'
        . $s . ' .ais-template-result-meta{margin:0 0 8px;font-size:12px;font-weight:700;letter-spacing:.12em;text-transform:uppercase;color:var(--ab-accent);}'
        . $s . ' .ais-template-result-title{margin:0 0 10px;font-size:clamp(21px,2.6vw,27px);line-height:1.3;font-weight:700;letter-spacing:-.01em;color:var(--ab-heading);}'
        . $s . ' .ais-template-result-title a{color:inherit;text-decoration:none;}'
        . $s . ' .ais-template-result-title a:hover{color:var(--ab-accent);}'
        . $s . ' .ais-template-result-excerpt{margin:0 0 12px;font-size:15.5px;line-height:1.7;color:var(--ab-text);}'
        . $s . ' .ais-template-result-link{font-size:14px;font-weight:700;color:var(--ab-heading);text-decoration:none;}'
        . $s . ' .ais-template-result-link::after{content:" \\2192";color:var(--ab-accent);}'
        . $s . ' .ais-template-result-link:hover{color:var(--ab-accent);}';
    }

    private static function css_editorial() {
        $s = '.ais-blog--editorial';
        return ''
        . $s . ' .ais-blog__body{max-width:1080px;}'
        . $s . ' .ais-template-results{display:flex;flex-direction:column;gap:64px;counter-reset:ais-post;}'
        . $s . ' .ais-template-result{position:relative;display:grid;grid-template-columns:1fr 1fr;gap:48px;align-items:center;counter-increment:ais-post;}'
        . $s . ' .ais-template-result:nth-child(even) .ais-template-result-thumb{order:2;}'
        . $s . ' .ais-template-result-thumb{display:block;border-radius:14px;overflow:hidden;aspect-ratio:4/3;background:#f3f4f6;}'
        . $s . ' .ais-template-result-body{position:relative;padding-top:44px;}'
        . $s . ' .ais-template-result-body::before{content:counter(ais-post,decimal-leading-zero);position:absolute;top:0;left:0;font-size:15px;font-weight:800;letter-spacing:.2em;color:var(--ab-accent);}'
        . $s . ' .ais-template-result-meta{margin:0 0 10px;font-size:13px;color:var(--ab-muted);}'
        . $s . ' .ais-template-result-title{margin:0 0 14px;font-size:clamp(24px,3.2vw,38px);line-height:1.12;font-weight:800;letter-spacing:-.02em;color:var(--ab-heading);}'
        . $s . ' .ais-template-result-title a{color:inherit;text-decoration:none;}'
        . $s . ' .ais-template-result-title a:hover{color:var(--ab-accent);}'
        . $s . ' .ais-template-result-excerpt{margin:0 0 18px;font-size:16px;line-height:1.7;color:var(--ab-text);}'
        . $s . ' .ais-template-result-link{display:inline-block;padding:12px 22px;font-size:14px;font-weight:700;color:#fff;background:var(--ab-heading);border-radius:999px;text-decoration:none;}'
        . $s . ' .ais-template-result-link:hover{background:var(--ab-accent);}'
        . '@media(max-width:760px){'
        . $s . ' .ais-template-results{gap:44px;}'
        . $s . ' .ais-template-result{grid-template-columns:1fr;gap:20px;}'
        . $s . ' .ais-template-result:nth-child(even) .ais-template-result-thumb{order:0;}'
        . '}';
    }

    /**
     * A live schematic preview for the Templates screen: the real design
     * stylesheet plus placeholder blocks standing in for real posts.
     *
     * @param string $id
     * @return string
     */
    public static function preview_html( $id ) {
        $templates = self::templates();
        if ( ! isset( $templates[ $id ] ) ) {
            $id = 'classic';
        }

        $post = '<article class="ais-template-result">'
            . '<a class="ais-template-result-thumb" tabindex="-1"><span class="ais-blogpv__img"></span></a>'
            . '<div class="ais-template-result-body">'
            . '<p class="ais-template-result-meta"><time>Sep 29, 2026</time></p>'
            . '<h2 class="ais-template-result-title"><a tabindex="-1">Five ideas for a small garden</a></h2>'
            . '<p class="ais-template-result-excerpt">What grows in the shade, what needs little water, and how three pots change a balcony.</p>'
            . '<a class="ais-template-result-link" tabindex="-1">' . esc_html__( 'Read more', 'ai-site-importer' ) . '</a>'
            . '</div></article>';

        $count = ( 'classic' === $id || 'magazine' === $id ) ? 4 : 3;

        $html  = '<div class="ais-blogpv">';
        $html .= '<style>' . self::css( $id )
            . '.ais-blogpv{border:1px solid #e5e7eb;border-radius:10px;overflow:hidden;background:#fff;}'
            . '.ais-blogpv .ais-blog__hero{padding:22px 14px 16px;}'
            . '.ais-blogpv .ais-blog__eyebrow{font-size:9px;margin-bottom:6px;}'
            . '.ais-blogpv .ais-blog__title{font-size:22px;margin-bottom:6px;}'
            . '.ais-blogpv .ais-blog__sub{font-size:11px;}'
            . '.ais-blogpv .ais-blog__body{padding:16px 14px 20px;}'
            . '.ais-blogpv__img{display:block;width:100%;height:100%;background:linear-gradient(135deg,#e5e7eb 0%,#cbd5e1 100%);}'
            . '.ais-blogpv .ais-template-results{gap:12px !important;}'
            . '.ais-blogpv .ais-template-result{gap:0 !important;}'
            . '.ais-blogpv .ais-template-result-body{padding:12px !important;gap:6px !important;}'
            . '.ais-blogpv .ais-template-result-title{font-size:13px !important;line-height:1.3 !important;margin:0 !important;}'
            . '.ais-blogpv .ais-template-result-meta{font-size:10px !important;margin:0 !important;}'
            . '.ais-blogpv .ais-template-result-excerpt{font-size:10.5px !important;line-height:1.45 !important;-webkit-line-clamp:2 !important;margin:0 !important;}'
            . '.ais-blogpv .ais-template-result-link{font-size:10.5px !important;padding-top:2px !important;margin:0 !important;}'
            . '.ais-blogpv .ais-template-pagination,.ais-blogpv .ais-blog__sub{display:none;}'
            . '</style>';
        $html .= '<div class="ais-blog ais-blog--' . esc_attr( $id ) . '">';
        $html .= '<div class="ais-blog__hero"><div class="ais-blog__hero-inner">';
        $html .= '<p class="ais-blog__eyebrow">' . esc_html__( 'Blog', 'ai-site-importer' ) . '</p>';
        $html .= '<h1 class="ais-blog__title">' . esc_html__( 'Articles', 'ai-site-importer' ) . '</h1>';
        $html .= '<p class="ais-blog__sub">' . esc_html__( 'Insights, guides and notes from our team.', 'ai-site-importer' ) . '</p>';
        $html .= '</div></div>';
        $html .= '<div class="ais-blog__body"><div class="ais-template-results">';
        for ( $i = 0; $i < $count; $i++ ) {
            $html .= $post;
        }
        $html .= '</div></div></div></div>';

        return $html;
    }
}

}
