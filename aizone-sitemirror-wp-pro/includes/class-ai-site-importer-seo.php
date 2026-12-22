<?php
/**
 * SEO plugin integrations - READ ONLY
 *
 * This plugin is not an SEO plugin and owns no SEO data. Rank Math, Yoast or
 * whichever plugin is installed is the single source of truth: it stores the
 * values, it provides the interface, it saves them. Nothing here writes an
 * SEO meta key, and there is deliberately no method that could.
 *
 * Two jobs only:
 *
 *   1. Detection and naming, so the editor can offer a link to that plugin's
 *      own screen - and offer nothing at all when none is installed.
 *
 *   2. Reading those values on the front end. An imported page is printed as
 *      a standalone document and never calls wp_head(), which is where every
 *      SEO plugin writes its tags. Without this, a title Rank Math holds
 *      would never reach the page and the site would ship with whatever
 *      <title> the original HTML file happened to carry. This reads what
 *      Rank Math already stored and prints it. It does not own it, does not
 *      copy it, and does not change it.
 *
 * Adding another SEO plugin is one row in integrations(): how to detect it,
 * its product name, and the meta keys it reads from. Nothing else.
 *
 * By Imran Khadim - https://imrankhadim.com
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'AI_Site_Importer_SEO' ) ) {

class AI_Site_Importer_SEO {

    /**
     * The SEO plugins this integrates with, in the order they are looked for.
     *
     * Each row is only what is needed: how to tell the plugin is active, the
     * name to show, and the meta keys to READ. No writing, ever.
     */
    private static function integrations() {
        return array(
            'rankmath' => array(
                'label'       => 'Rank Math SEO',
                'detect'      => 'RankMath',
                'title'       => 'rank_math_title',
                'description' => 'rank_math_description',
                'keyword'     => 'rank_math_focus_keyword',
                'canonical'   => 'rank_math_canonical_url',
                'noindex'     => 'rank_math_robots',
                'image'       => 'rank_math_facebook_image',
            ),
            'yoast' => array(
                'label'       => 'Yoast SEO',
                'detect'      => 'WPSEO_Options',
                'title'       => '_yoast_wpseo_title',
                'description' => '_yoast_wpseo_metadesc',
                'keyword'     => '_yoast_wpseo_focuskw',
                'canonical'   => '_yoast_wpseo_canonical',
                'noindex'     => '_yoast_wpseo_meta-robots-noindex',
                'image'       => '_yoast_wpseo_opengraph-image',
            ),
            'seopress' => array(
                'label'       => 'SEOPress',
                'detect'      => 'SEOPRESS_VERSION',
                'title'       => '_seopress_titles_title',
                'description' => '_seopress_titles_desc',
                'keyword'     => '_seopress_analysis_target_kw',
                'canonical'   => '_seopress_robots_canonical',
                'noindex'     => '_seopress_robots_index',
                'image'       => '_seopress_social_fb_img',
            ),
        );
    }

    /**
     * Which SEO plugin this site runs, if any.
     *
     * @return array {key, schema}
     */
    public static function active() {
        foreach ( self::integrations() as $key => $schema ) {
            $detect = $schema['detect'];
            // Rank Math stays silent until its setup was finished or skipped. Until then our own tags are needed.
            if ( 'rankmath' === $key && function_exists( 'rank_math' ) && isset( rank_math()->registration ) && ! empty( rank_math()->registration->invalid ) ) {
                continue;
            }
            if ( class_exists( $detect ) || defined( $detect ) ) {
                return array( 'key' => $key, 'schema' => $schema );
            }
        }

        // No supported plugin: no keys to read, and nothing of our own to
        // read instead. This plugin keeps no SEO values anywhere.
        return array( 'key' => '', 'schema' => array() );
    }

    /**
     * The active SEO plugin's own name, or '' when there is none.
     *
     * Empty is what suppresses the editor entry entirely. Falling back to a
     * generic "SEO" label would put a tab there with nothing behind it.
     */
    public static function plugin_label() {
        $active = self::active();
        if ( '' === $active['key'] ) {
            return '';
        }

        return $active['schema']['label'];
    }

    /* ======================================================================
       READING AND WRITING
       ====================================================================== */

    /**
     * The values as the active SEO plugin holds them.
     *
     * Read straight from that plugin's own meta keys on this same post, so
     * there is one copy of every value and this plugin is not it.
     */
    public static function get( $page_id ) {
        $active = self::active();
        $schema = $active['schema'];

        $empty = array(
            'title' => '', 'description' => '', 'keyword' => '',
            'canonical' => '', 'image' => '', 'noindex' => false,
        );

        if ( '' === $active['key'] ) {
            return $empty;
        }

        $values = array();
        foreach ( array( 'title', 'description', 'keyword', 'canonical', 'image' ) as $field ) {
            $values[ $field ] = (string) get_post_meta( $page_id, $schema[ $field ], true );
        }

        $values['noindex'] = self::read_noindex( $page_id, $active );

        // Nothing stored yet: offer what the imported file already declared,
        // so the panel opens with the page's real title rather than blank.
        $head = (string) get_post_meta( $page_id, '_ai_site_importer_head', true );
        if ( '' === $values['title'] && preg_match( '#<title[^>]*>(.*?)</title\s*>#is', $head, $m ) ) {
            $values['title'] = trim( html_entity_decode( wp_strip_all_tags( $m[1] ), ENT_QUOTES ) );
        }
        if ( '' === $values['description'] && preg_match( '#<meta[^>]+name=["\']description["\'][^>]*content=["\']([^"\']*)["\']#i', $head, $m ) ) {
            $values['description'] = trim( html_entity_decode( $m[1], ENT_QUOTES ) );
        }

        return $values;
    }

    private static function read_noindex( $page_id, $active ) {
        $raw = get_post_meta( $page_id, $active['schema']['noindex'], true );

        if ( 'rankmath' === $active['key'] ) {
            return is_array( $raw ) && in_array( 'noindex', $raw, true );
        }
        if ( 'yoast' === $active['key'] ) {
            return '1' === (string) $raw;
        }
        if ( 'seopress' === $active['key'] ) {
            return 'yes' === (string) $raw;
        }

        return (bool) $raw;
    }

    /**
     * WordPress's own editor for this page, where the SEO plugin already works.
     *
     * Rank Math and the others decide they are in an editing context by
     * reading the global $pagenow, and expose no filter to say otherwise, so
     * this is the one place their interface can run unmodified.
     */
    public static function native_editor_url( $page_id ) {
        return add_query_arg(
            array(
                'post'       => (int) $page_id,
                'action'     => 'edit',
                'ais_native' => 1,
            ),
            admin_url( 'post.php' )
        );
    }

    /**
     * The tags the active SEO plugin would have printed on wp_head().
     *
     * READ ONLY. Every value here was written by that plugin, through its own
     * interface, against this same post id. This only prints them, because a
     * standalone imported document never runs wp_head().
     */
    public static function head_tags( $page_id ) {
        if ( '' === self::active()['key'] ) {
            return '';
        }

        $values = self::get( $page_id );

        $title = self::expand( $values['title'], $page_id );
        $out   = '';

        if ( '' !== $title ) {
            $out .= '<title>' . esc_html( $title ) . '</title>' . "\n";
        }
        if ( '' !== $values['description'] ) {
            $out .= '<meta name="description" content="' . esc_attr( $values['description'] ) . '">' . "\n";
        }

        $canonical = '' !== $values['canonical'] ? $values['canonical'] : get_permalink( $page_id );
        if ( $canonical ) {
            $out .= '<link rel="canonical" href="' . esc_url( $canonical ) . '">' . "\n";
        }

        $out .= '<meta name="robots" content="' . ( $values['noindex'] ? 'noindex, follow' : 'index, follow' ) . '">' . "\n";

        // Open Graph and Twitter, because a shared link with no card is the
        // most visible way an imported page looks unfinished.
        $og_title = '' !== $title ? $title : get_the_title( $page_id );
        $out .= '<meta property="og:type" content="website">' . "\n";
        $out .= '<meta property="og:title" content="' . esc_attr( $og_title ) . '">' . "\n";
        if ( '' !== $values['description'] ) {
            $out .= '<meta property="og:description" content="' . esc_attr( $values['description'] ) . '">' . "\n";
        }
        if ( $canonical ) {
            $out .= '<meta property="og:url" content="' . esc_url( $canonical ) . '">' . "\n";
        }

        $image = '' !== $values['image'] ? $values['image'] : (string) get_the_post_thumbnail_url( $page_id, 'full' );
        if ( $image ) {
            $out .= '<meta property="og:image" content="' . esc_url( $image ) . '">' . "\n";
            $out .= '<meta name="twitter:card" content="summary_large_image">' . "\n";
            $out .= '<meta name="twitter:image" content="' . esc_url( $image ) . '">' . "\n";
        } else {
            $out .= '<meta name="twitter:card" content="summary">' . "\n";
        }
        $out .= '<meta name="twitter:title" content="' . esc_attr( $og_title ) . '">' . "\n";

        return $out;
    }

    /**
     * Resolves the placeholders SEO plugins allow in a title template.
     */
    public static function expand( $title, $page_id ) {
        $title = (string) $title;
        if ( '' === $title ) {
            return '';
        }

        $map = array(
            '%title%'     => get_the_title( $page_id ),
            '%%title%%'   => get_the_title( $page_id ),
            '%sitename%'  => get_bloginfo( 'name' ),
            '%%sitename%%' => get_bloginfo( 'name' ),
            '%sitedesc%'  => get_bloginfo( 'description' ),
            '%sep%'       => '-',
            '%%sep%%'     => '-',
            '%page%'      => '',
            '%%page%%'    => '',
        );

        $title = strtr( $title, $map );

        return trim( preg_replace( '/\s{2,}/', ' ', $title ) );
    }

    /**
     * Removes the tags the imported file brought, so ours do not end up as a
     * second <title> and a second description on the same page.
     */
    public static function strip_existing( $head ) {
        $patterns = array(
            '#<title[^>]*>.*?</title\s*>#is',
            '#<meta[^>]+name=["\']description["\'][^>]*>#i',
            '#<meta[^>]+name=["\']robots["\'][^>]*>#i',
            '#<link[^>]+rel=["\']canonical["\'][^>]*>#i',
            '#<meta[^>]+property=["\']og:(title|description|url|image|type)["\'][^>]*>#i',
            '#<meta[^>]+name=["\']twitter:(card|title|image|description)["\'][^>]*>#i',
        );

        foreach ( $patterns as $pattern ) {
            $stripped = preg_replace( $pattern, '', $head );
            if ( null !== $stripped ) {
                $head = $stripped;
            }
        }

        return $head;
    }

    /**
     * Whether this page has anything worth printing.
     */
    public static function has_data( $page_id ) {
        $values = self::get( $page_id );

        return ( '' !== $values['title'] || '' !== $values['description'] || '' !== $values['canonical'] || $values['noindex'] );
    }
}

}
