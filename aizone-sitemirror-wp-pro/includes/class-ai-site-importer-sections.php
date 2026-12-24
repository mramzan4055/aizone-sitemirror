<?php
/**
 * Section Library - premium insertable sections (v6.7.0).
 *
 * Fifteen hand-designed, fully responsive sections covering the parts
 * nearly every website needs: heroes, trust builders, content blocks and
 * conversion sections. Each section ships its own scoped stylesheet, so
 * it looks right on any imported design without touching the page's CSS.
 *
 * Sections are inserted from the editor's Sections tab. Their CSS is
 * appended to the page's #ais-page-css block with a UID marker, so it
 * saves, undoes and exports exactly like hand-written page CSS.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'AI_Site_Importer_Sections' ) ) :

class AI_Site_Importer_Sections {

    /** Every section: the original library plus the 15.0.0 additions. */
    public static function all() {
        $extra  = class_exists( 'AI_Site_Importer_Sections_Extra' ) ? AI_Site_Importer_Sections_Extra::all() : array();
        $motion = class_exists( 'AI_Site_Importer_Sections_Motion' ) ? AI_Site_Importer_Sections_Motion::all() : array();
        $fx     = class_exists( 'AI_Site_Importer_Sections_Effects' ) ? AI_Site_Importer_Sections_Effects::all() : array();
        $ix     = class_exists( 'AI_Site_Importer_Sections_Interact' ) ? AI_Site_Importer_Sections_Interact::all() : array();
        $tl     = class_exists( 'AI_Site_Importer_Sections_Tools' ) ? AI_Site_Importer_Sections_Tools::all() : array();
        return array_merge( $extra, $motion, $fx, $ix, $tl, AI_Site_Importer_Sections_More::all(), self::core_all(), array_map( static fn( $s ) => array( 'name' => $s['name'], 'category' => $s['group'], 'description' => $s['description'] ), self::added() ) );
    }

    private static $added = null;

    /** Read the added sections anew, for example after the pages they link to were made. */
    public static function fresh() {
        self::$added = null;
    }

    /** Sections of WooCommerce, other plugins and themes. A broken entry is left out, not shown broken. */
    public static function added() {
        if ( null === self::$added ) {
            self::$added = array();
            /**
             * Register your own sections. id => array( name, group, description, html, css, items, slots ).
             * See DEVELOPERS.md.
             */
            foreach ( (array) apply_filters( 'smwp_sections', array() ) as $id => $s ) {
                if ( is_array( $s ) && preg_match( '/^[a-z0-9][a-z0-9-]{1,40}$/', (string) $id ) && ! empty( $s['name'] ) && ! empty( $s['html'] ) ) {
                    $s += array( 'group' => __( 'More', 'ai-site-importer' ), 'description' => '', 'css' => '' );
                    if ( false === strpos( $s['html'], 'data-ais-section="' . $id . '"' ) ) {
                        $s['html'] = preg_replace( '~<([a-z][a-z0-9-]*)~i', '<$1 data-ais-section="' . $id . '"', $s['html'], 1 );
                    }
                    self::$added[ $id ] = $s;
                }
            }
        }
        return self::$added;
    }

    /** Items and picture places of added sections, for the canvas. */
    public static function added_rules() {
        $out = array( 'items' => array(), 'slots' => array() );
        foreach ( self::added() as $id => $s ) {
            if ( isset( $s['items'][0], $s['items'][1] ) ) {
                $out['items'][ $id ] = array( (string) $s['items'][0], (string) $s['items'][1], (object) ( $s['items'][2] ?? array() ) );
            }
            foreach ( isset( $s['slots'] ) && is_array( $s['slots'] ) ? $s['slots'] : array() as $slot ) {
                if ( isset( $slot['sel'] ) && in_array( $slot['kind'] ?? '', array( 'face', 'logo', 'icon', 'fill' ), true ) ) {
                    $out['slots'][] = array( 'kind' => $slot['kind'], 'label' => (string) ( $slot['label'] ?? 'Picture' ), 'sel' => (string) $slot['sel'] );
                }
            }
        }
        return $out;
    }

    public static function get( $id ) {
        $section = class_exists( 'AI_Site_Importer_Sections_Extra' ) ? AI_Site_Importer_Sections_Extra::get( $id ) : null;
        if ( ! $section && class_exists( 'AI_Site_Importer_Sections_Motion' ) ) {
            $section = AI_Site_Importer_Sections_Motion::get( $id );
        }
        if ( ! $section && class_exists( 'AI_Site_Importer_Sections_Effects' ) ) {
            $section = AI_Site_Importer_Sections_Effects::get( $id );
        }
        if ( ! $section && class_exists( 'AI_Site_Importer_Sections_Interact' ) ) {
            $section = AI_Site_Importer_Sections_Interact::get( $id );
        }
        if ( ! $section && class_exists( 'AI_Site_Importer_Sections_Tools' ) ) {
            $section = AI_Site_Importer_Sections_Tools::get( $id );
        }
        if ( ! $section ) {
            $section = AI_Site_Importer_Sections_More::get( $id );
        }
        if ( ! $section ) {
            $section = self::core_get( $id );
        }
        if ( ! $section && isset( self::added()[ $id ] ) ) {
            $section = array( 'category' => self::added()[ $id ]['group'] ) + self::added()[ $id ];
        }
        if ( ! $section ) {
            return null;
        }
        // Balanced headings: no single word left alone on the last line.
        $section['css'] = self::tokenize( $section['css'] ) . self::touch_css( $id )
            . '[data-ais-section="' . sanitize_key( $id ) . '"] :is(h1,h2){text-wrap:balance}';
        return $section;
    }

    /**
     * Phone-sized tap targets: links that are text only get enough height to
     * press with a thumb (about 44px), without changing how they look.
     */
    private static function touch_css( $id ) {
        $link = array(
            'footer-mega'   => '[data-ais-section="footer-mega"] a{display:inline-block;padding:12px 0;min-height:44px;min-width:44px;box-sizing:border-box}[data-ais-section="footer-mega"] form :is(input,button){min-height:44px}',
            'footer-simple' => '[data-ais-section="footer-simple"] a:not([aria-label]){display:inline-block;padding:12px 4px;min-height:44px;min-width:44px;box-sizing:border-box}[data-ais-section="footer-simple"] a[aria-label]{min-width:44px;min-height:44px;box-sizing:border-box}',
            'footer-cta'    => '[data-ais-section="footer-cta"] a:not([class*="btn"]){display:inline-flex;align-items:center;min-height:44px;min-width:44px}',
            'page-title'    => '[data-ais-section="page-title"] a{display:inline-flex;align-items:center;min-height:44px;min-width:44px}[data-ais-section="page-title"] nav{align-items:center}',
            'cards-image'   => '[data-ais-section="cards-image"] a{display:inline-flex;align-items:center;min-height:44px}',
            'faq'           => '[data-ais-section="faq"] a{display:inline-flex;align-items:center;min-height:44px}',
            'hero-full'     => '[data-ais-section="hero-full"] a{min-height:44px;display:inline-flex;align-items:center}',
            'blog-grid'     => '[data-ais-section="blog-grid"] a:not([class*="img"]){display:inline-flex;align-items:center;min-height:44px}',
            'features'      => '[data-ais-section="features"] a{display:inline-flex;align-items:center;min-height:44px}',
            'announcement-bar' => '[data-ais-section="announcement-bar"] :is(a,button){display:inline-flex;align-items:center;justify-content:center;min-height:44px;min-width:44px}',
            'blog-featured' => '[data-ais-section="blog-featured"] a:not([class*="img"]){display:inline-flex;align-items:center;min-height:44px}',
            'nav-dark'      => '[data-ais-section="nav-dark"] .ais-s-ndark__brand{display:inline-flex;align-items:center;min-height:44px}',
            'nav-floating'  => '[data-ais-section="nav-floating"] .ais-pn__brand{display:inline-flex;align-items:center;min-height:44px}',
            'reveal-rows'   => '[data-ais-section="reveal-rows"] a{display:inline-flex;align-items:center;min-height:44px}',
            'style-kit'     => '[data-ais-section="style-kit"] a{min-height:44px;box-sizing:border-box}[data-ais-section="style-kit"] p a{display:inline-block;padding-block:6px}',
            'split-about'   => '[data-ais-section="split-about"] a{min-height:44px;box-sizing:border-box}',
            'newsletter'    => '[data-ais-section="newsletter"] form :is(input,button){min-height:44px}',
            'download'      => '[data-ais-section="download"] form :is(input,button){min-height:44px}',
            'booking'       => '[data-ais-section="booking"] :is(input,button){min-height:44px}',
            'hero-video'    => '[data-ais-section="hero-video"] .ais-s-hero-video__scroll{position:absolute}[data-ais-section="hero-video"] .ais-s-hero-video__scroll::after{content:"";position:absolute;inset:0 -13px}',
            'nav-simple'    => '[data-ais-section="nav-simple"] .ais-s-nav__brand{display:inline-flex;align-items:center;min-height:44px}',
            'cookie-bar'    => '[data-ais-section="cookie-bar"] a{display:inline-flex;align-items:center;min-height:44px}',
            'accordion-slider' => '[data-ais-section="accordion-slider"] .ais-fxacc__h{min-height:44px}',
            'pricing-toggle' => '[data-ais-section="pricing-toggle"] .ais-fxp__tog button{position:relative}[data-ais-section="pricing-toggle"] .ais-fxp__tog button::after{content:"";position:absolute;inset:-7px 0}',
            'price-estimator' => '[data-ais-section="price-estimator"] input[type=range]{min-height:44px}',
            'hero-minimal'  => '[data-ais-section="hero-minimal"] .ais-s-hero-minimal__btn{display:inline-flex;align-items:center;min-height:44px}',
        );
        return isset( $link[ $id ] ) ? '@media(max-width:760px){' . $link[ $id ] . '}' : '';
    }

    /**
     * Brand colours become variables with the original colour as fallback.
     * A page with no site design looks exactly as before; a page with one
     * restyles every section when the accent or dark colour is changed.
     */
    public static function tokenize( $css ) {
        $map = array(
            '#ea580c' => 'var(--ais-accent,#ea580c)',
            '#c2410c' => 'var(--ais-accent-dark,#c2410c)',
            '#fff7ed' => 'var(--ais-accent-soft,#fff7ed)',
            '#fed7aa' => 'var(--ais-accent-line,#fed7aa)',
            '#9a3412' => 'var(--ais-accent-ink,#9a3412)',
            '#0f172a' => 'var(--ais-ink,#0f172a)',
            '#fb923c' => 'var(--ais-accent-bright,#fb923c)',
        );
        foreach ( $map as $hex => $var ) {
            $css = preg_replace( '/(?<![0-9a-fA-F#])' . preg_quote( $hex, '/' ) . '(?![0-9a-fA-F])/i', $var, $css );
        }
        $css = preg_replace( '/rgba\(\s*234\s*,\s*88\s*,\s*12\s*,/', 'rgba(var(--ais-accent-rgb,234,88,12),', $css );
        $css = preg_replace( '/rgba\(\s*15\s*,\s*23\s*,\s*42\s*,/', 'rgba(var(--ais-ink-rgb,15,23,42),', $css );
        return $css;
    }

    /**
     * Registry: id => name / category / description.
     *
     * @return array
     */
    private static function core_all() {
        return array(
            'hero-split'    => array(
                'name'        => 'Split Hero',
                'category'    => 'Heroes',
                'description' => 'Headline, dual call-to-action and review trust row beside an image collage with floating stat cards.',
            ),
            'hero-center'   => array(
                'name'        => 'Centered Hero',
                'category'    => 'Heroes',
                'description' => 'Centered headline over a gradient mesh, with CTAs and a browser-framed product visual.',
            ),
            'logos'         => array(
                'name'        => 'Logo Strip',
                'category'    => 'Trust',
                'description' => '"Trusted by" wordmark row that turns grayscale logos to colour on hover.',
            ),
            'features'      => array(
                'name'        => 'Features Grid',
                'category'    => 'Content',
                'description' => 'Four feature cards with icons, hover lift and a learn-more link.',
            ),
            'services'      => array(
                'name'        => 'Services List',
                'category'    => 'Content',
                'description' => 'Numbered service rows with dividers, tags and an animated arrow link.',
            ),
            'split-about'   => array(
                'name'        => 'Image + Text Split',
                'category'    => 'Content',
                'description' => 'Photo collage with an experience badge beside copy, a checklist and a call CTA.',
            ),
            'stats'         => array(
                'name'        => 'Stats Band',
                'category'    => 'Trust',
                'description' => 'Dark results band with four headline numbers separated by hairlines.',
            ),
            'process'       => array(
                'name'        => 'How It Works',
                'category'    => 'Content',
                'description' => 'Four connected steps with numbered markers and a dashed progress line.',
            ),
            'testimonials'  => array(
                'name'        => 'Testimonials',
                'category'    => 'Trust',
                'description' => 'Three review cards with stars and avatars; the middle card is highlighted.',
            ),
            'team'          => array(
                'name'        => 'Team Grid',
                'category'    => 'Content',
                'description' => 'Four team members with photos, roles and social links.',
            ),
            'pricing'       => array(
                'name'        => 'Pricing Tiers',
                'category'    => 'Conversion',
                'description' => 'Three pricing cards with a highlighted "most popular" plan and feature checklists.',
            ),
            'faq'           => array(
                'name'        => 'FAQ Accordion',
                'category'    => 'Conversion',
                'description' => 'Sticky intro beside five accessible accordion questions.',
            ),
            'cta'           => array(
                'name'        => 'CTA Banner',
                'category'    => 'Conversion',
                'description' => 'Gradient call-to-action panel with dual buttons and reassurance microcopy.',
            ),
            'contact'       => array(
                'name'        => 'Contact Split',
                'category'    => 'Conversion',
                'description' => 'Contact details and info cards beside a working enquiry form.',
            ),
            'newsletter'    => array(
                'name'        => 'Newsletter Band',
                'category'    => 'Conversion',
                'description' => 'Compact email capture band with an inline working signup form.',
            ),
            'hero-video'    => array(
                'name'        => 'Video Hero',
                'category'    => 'Heroes',
                'description' => 'Full-bleed cinematic hero with a dark overlay, headline and dual CTAs over a video backdrop.',
            ),
            'hero-minimal'  => array(
                'name'        => 'Minimal Hero',
                'category'    => 'Heroes',
                'description' => 'Ultra-clean centered hero with an eyebrow, large serif headline and a single call-to-action.',
            ),
            'hero-lead-form' => array(
                'name'        => 'Hero with Lead Form',
                'category'    => 'Heroes',
                'description' => 'Split hero pairing persuasive copy with a lead-capture form card that converts visitors on the spot.',
            ),
            'hero-app'      => array(
                'name'        => 'App Hero',
                'category'    => 'Heroes',
                'description' => 'App download hero with a CSS-built phone mockup and store badges beside benefit copy.',
            ),
            'reviews-wall'  => array(
                'name'        => 'Reviews Wall',
                'category'    => 'Trust',
                'description' => 'Masonry-style wall of six short customer reviews with stars, names and roles.',
            ),
            'client-grid'   => array(
                'name'        => 'Client Grid',
                'category'    => 'Trust',
                'description' => 'Eight client wordmarks in a bordered grid that lift and colour on hover.',
            ),
            'awards-strip'  => array(
                'name'        => 'Awards Strip',
                'category'    => 'Trust',
                'description' => 'Horizontal strip of four award badges with icons, titles and years.',
            ),
            'bento-features' => array(
                'name'        => 'Bento Features',
                'category'    => 'Content',
                'description' => 'Modern bento grid with two large and three small feature cards, icons and hover lift.',
            ),
            'gallery'       => array(
                'name'        => 'Image Gallery',
                'category'    => 'Content',
                'description' => 'Six-image gallery grid with hover zoom captions, ready for your photography.',
            ),
            'tabs'          => array(
                'name'        => 'Content Tabs',
                'category'    => 'Content',
                'description' => 'CSS-only tabbed content with three panels - no JavaScript needed.',
            ),
            'timeline'      => array(
                'name'        => 'Timeline',
                'category'    => 'Content',
                'description' => 'Vertical timeline with four milestones, markers and a connecting line.',
            ),
            'split-reverse' => array(
                'name'        => 'Split Reverse',
                'category'    => 'Content',
                'description' => 'Text-left, image-right split with animated-style stat counters and a checklist.',
            ),
            'checklist'     => array(
                'name'        => 'Checklist Section',
                'category'    => 'Content',
                'description' => 'Centered copy with six checkmark benefits in two columns and a CTA.',
            ),
            'pricing-compare' => array(
                'name'        => 'Pricing Comparison',
                'category'    => 'Conversion',
                'description' => 'Three-tier comparison table with checkmark rows and a highlighted plan.',
            ),
            'guarantee'     => array(
                'name'        => 'Guarantee Band',
                'category'    => 'Conversion',
                'description' => 'Risk-reversal band with a shield icon, guarantee promise and CTA.',
            ),
            'booking'       => array(
                'name'        => 'Book a Call',
                'category'    => 'Conversion',
                'description' => 'Calendar-style booking card with time slots beside a contact form.',
            ),
            'testimonial-slider' => array(
                'name'        => 'Testimonial Spotlight',
                'category'    => 'Conversion',
                'description' => 'Single large customer quote with avatar, stars and slider dots.',
            ),
            'download'      => array(
                'name'        => 'Download CTA',
                'category'    => 'Conversion',
                'description' => 'Lead-magnet section with a CSS ebook cover and email capture form.',
            ),
            'footer-simple' => array(
                'name'        => 'Simple Footer',
                'category'    => 'Footers',
                'description' => 'Clean footer with logo, nav links, socials and copyright bar.',
            ),
            'footer-mega'   => array(
                'name'        => 'Mega Footer',
                'category'    => 'Footers',
                'description' => 'Four link columns, newsletter signup and a bottom legal bar.',
            ),
            'footer-cta'    => array(
                'name'        => 'Footer with CTA',
                'category'    => 'Footers',
                'description' => 'Gradient CTA band sitting on top of a simple footer.',
            ),
            'blog-grid'     => array(
                'name'        => 'Blog Grid',
                'category'    => 'Blog',
                'description' => 'Three blog cards with images, category tags and dates.',
            ),
            'blog-featured' => array(
                'name'        => 'Featured Post',
                'category'    => 'Blog',
                'description' => 'Large featured article beside two smaller posts.',
            ),
            'wire-hero'     => array(
                'name'        => 'Wireframe Hero',
                'category'    => 'Wireframes',
                'description' => 'Grayscale wireframe hero with dashed placeholders for rapid prototyping.',
            ),
            'wire-features' => array(
                'name'        => 'Wireframe Features',
                'category'    => 'Wireframes',
                'description' => 'Three wireframe feature cards in sketch style.',
            ),
            'wire-cta'      => array(
                'name'        => 'Wireframe CTA',
                'category'    => 'Wireframes',
                'description' => 'Wireframe call-to-action band with placeholder blocks.',
            ),
        );
    }

    /**
     * Category order for the library panel.
     *
     * @return array
     */
    public static function categories() {
        return array( 'Headers', 'Heroes', 'Motion', 'Effects', 'Interactive', 'Trust', 'Content', 'Conversion', 'Footers', 'Blog', 'Wireframes' );
    }


    /**
     * How the Library groups sections for people (not how they are stored).
     * Ordered; every section lands in exactly one group.
     */
    public static function groups() {
        $groups = array( 'Headers and menus', 'Heroes', 'Features and services', 'About and story', 'Pricing and offers', 'Reviews and trust', 'Galleries and media', 'Team, FAQ and tabs', 'Contact, forms and CTA', 'Blog', 'Footers', 'Dividers and extras', 'Wireframes' );
        // New groups go before the last two, which are for finishing touches.
        array_splice( $groups, -2, 0, array_values( array_unique( array_diff( array_column( self::added(), 'group' ), $groups ) ) ) );
        return $groups;
    }

    private static function group_map() {
        $m = array(
            'Headers and menus'      => 'nav-simple nav-dark nav-floating announcement-bar announcement-rotate',
            'Heroes'                 => 'hero-split hero-center hero-video hero-minimal hero-lead-form hero-app hero-scene hero-full hero-slider hero-lamp hero-grid aurora-hero',
            'Features and services'  => 'features services bento-features cards-image cards-slider spotlight-cards tilt-cards flip-cards focus-cards card-stack process checklist orbit tabs-showcase',
            'About and story'        => 'split-about split-reverse timeline beam-timeline scroll-story big-statement page-title reveal-rows drift-columns clip-reveal container-scroll',
            'Pricing and offers'     => 'pricing pricing-compare pricing-toggle price-estimator countdown guarantee',
            'Reviews and trust'      => 'testimonials testimonial-slider testimonial-carousel testimonial-stack reviews-wall avatar-trust logos client-grid awards-strip stats counters progress-rings moving-cards',
            'Galleries and media'    => 'gallery gallery-lightbox masonry hscroll-gallery coverflow before-after filter-grid video-modal video-lite video-list picture-points accordion-slider marquee',
            'Team, FAQ and tabs'     => 'team faq tabs tabs-slide toc-spy tag-cloud',
            'Contact, forms and CTA' => 'contact newsletter cta booking quote-wizard download location map-live circular-badge floating-contact cookie-bar',
            'Blog'                   => 'blog-grid blog-featured blog-rows',
            'Footers'                => 'footer-simple footer-mega footer-cta',
            'Dividers and extras'    => 'divider-wave divider-curve divider-slant style-kit calm-toggle',
            'Wireframes'             => 'wire-hero wire-features wire-cta',
        );
        $out = array();
        foreach ( $m as $g => $ids ) {
            foreach ( explode( ' ', $ids ) as $id ) {
                $out[ $id ] = $g;
            }
        }
        return $out;
    }

    /** Clear display names for the older, generic ones. */
    private static function name_map() {
        return array(
            'hero-split'   => 'Hero: text beside a photo collage',
            'hero-center'  => 'Hero: centred headline over a soft gradient',
            'hero-video'   => 'Hero: full-screen video background',
            'hero-minimal' => 'Hero: simple and clean',
            'hero-lead-form' => 'Hero: pitch with a lead form',
            'hero-app'     => 'Hero: app with phone and store buttons',
            'logos'        => 'Logos: trusted-by strip',
            'features'     => 'Features: four cards with icons',
            'services'     => 'Services: numbered list',
            'split-about'  => 'About: photos beside text',
            'stats'        => 'Numbers: dark results band',
            'process'      => 'Steps: how it works',
            'testimonials' => 'Reviews: three cards',
            'team'         => 'Team: four people',
            'pricing'      => 'Pricing: three plans',
            'faq'          => 'FAQ: questions that open',
            'cta'          => 'Call to action: banner with two buttons',
            'contact'      => 'Contact: details beside a form',
            'newsletter'   => 'Newsletter: email sign-up band',
            'reviews-wall' => 'Reviews: wall of short quotes',
            'client-grid'  => 'Clients: logo grid',
            'awards-strip' => 'Awards: badge strip',
            'bento-features' => 'Features: bento grid',
            'gallery'      => 'Gallery: six photos',
            'tabs'         => 'Tabs: three panels',
            'timeline'     => 'Timeline: four milestones',
            'split-reverse' => 'About: text beside a photo with numbers',
            'checklist'    => 'Benefits: checklist with button',
            'pricing-compare' => 'Pricing: comparison table',
            'guarantee'    => 'Guarantee: promise band',
            'booking'      => 'Booking: time slots and form',
            'testimonial-slider' => 'Review: one large quote',
            'download'     => 'Download: ebook with email form',
            'footer-simple' => 'Footer: simple',
            'footer-mega'  => 'Footer: four columns and sign-up',
            'footer-cta'   => 'Footer: call-to-action band above',
            'blog-grid'    => 'Blog: three post cards',
            'blog-featured' => 'Blog: one big post and two small',
            'wire-hero'    => 'Wireframe: hero',
            'wire-features' => 'Wireframe: features',
            'wire-cta'     => 'Wireframe: call to action',
        );
    }

    /**
     * Light index for the editor Library: id, name, group, short text and
     * the ready-made thumbnail (assets/thumbs/ID.webp) when it exists.
     */
    public static function library_index() {
        $groups = self::group_map();
        $names  = self::name_map();
        $out    = array();
        foreach ( self::all() as $id => $s ) {
            $thumb = '';
            if ( file_exists( dirname( __DIR__ ) . '/assets/thumbs/' . $id . '.webp' ) ) {
                $thumb = AI_SITE_IMPORTER_URL . 'assets/thumbs/' . $id . '.webp';
            }
            $out[] = array(
                'id'          => $id,
                'name'        => isset( $names[ $id ] ) ? $names[ $id ] : $s['name'],
                'category'    => isset( $groups[ $id ] ) ? $groups[ $id ] : $s['category'],
                'description' => isset( $s['description'] ) ? $s['description'] : '',
                'thumb'       => $thumb,
                'animated'    => in_array( $s['category'], array( 'Motion', 'Effects', 'Interactive' ), true ),
            );
        }
        return $out;
    }

    /**
     * Standalone preview document for one section (used in the editor's
     * preview modal via srcdoc).
     *
     * @param string $id
     * @return string Empty when the section does not exist.
     */
    public static function preview_html( $id ) {
        $section = self::get( $id );
        if ( ! $section ) {
            return '';
        }
        $name = '';
        $all  = self::all();
        if ( isset( $all[ $id ] ) ) {
            $name = $all[ $id ]['name'];
        }
        // Show the same wording that inserting the section would give this site.
        if ( class_exists( 'AI_Site_Importer_Builder' ) ) {
            $section['html'] = AI_Site_Importer_Builder::localize( $section['html'] );
        }
        // The preview must behave like the real page: sliders, tabs, counters and
        // scroll effects need the same small runtimes the live site prints.
        $runtime = '';
        foreach ( array( 'AI_Site_Importer_Motion', 'AI_Site_Importer_Effects', 'AI_Site_Importer_Interact', 'AI_Site_Importer_Tools' ) as $rt ) {
            if ( class_exists( $rt ) && is_callable( array( $rt, 'head' ) ) ) {
                $runtime .= (string) call_user_func( array( $rt, 'head' ), $section['html'], false );
            }
        }
        return '<!DOCTYPE html><html><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>' . esc_html( $name ) . '</title>'
            . '<style>body{margin:0;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;background:#fff;color:#111;}img{max-width:100%;height:auto;}</style>'
            . '<style>' . $section['css'] . '</style>'
            . AI_Site_Importer_Sites::head( $section['html'] )
            . $runtime
            . '</head><body>' . $section['html'] . '</body></html>';
    }

    /**
     * Fetch one section's markup + stylesheet.
     *
     * @param string $id
     * @return array|null Array with 'html' and 'css', or null.
     */
    private static function core_get( $id ) {
        $map = array(
            'hero-split'   => 'section_hero_split',
            'hero-center'  => 'section_hero_center',
            'logos'        => 'section_logos',
            'features'     => 'section_features',
            'services'     => 'section_services',
            'split-about'  => 'section_split_about',
            'stats'        => 'section_stats',
            'process'      => 'section_process',
            'testimonials' => 'section_testimonials',
            'team'         => 'section_team',
            'pricing'      => 'section_pricing',
            'faq'          => 'section_faq',
            'cta'          => 'section_cta',
            'contact'      => 'section_contact',
            'newsletter'   => 'section_newsletter',
            'hero-video'   => 'section_hero_video',
            'hero-minimal' => 'section_hero_minimal',
            'hero-lead-form' => 'section_hero_lead_form',
            'hero-app'     => 'section_hero_app',
            'reviews-wall' => 'section_reviews_wall',
            'client-grid'  => 'section_client_grid',
            'awards-strip' => 'section_awards_strip',
            'bento-features' => 'section_bento_features',
            'gallery'      => 'section_gallery',
            'tabs'         => 'section_tabs',
            'timeline'     => 'section_timeline',
            'split-reverse' => 'section_split_reverse',
            'checklist'    => 'section_checklist',
            'pricing-compare' => 'section_pricing_compare',
            'guarantee'    => 'section_guarantee',
            'booking'      => 'section_booking',
            'testimonial-slider' => 'section_testimonial_slider',
            'download'     => 'section_download',
            'footer-simple' => 'section_footer_simple',
            'footer-mega'  => 'section_footer_mega',
            'footer-cta'   => 'section_footer_cta',
            'blog-grid'    => 'section_blog_grid',
            'blog-featured' => 'section_blog_featured',
            'wire-hero'    => 'section_wire_hero',
            'wire-features' => 'section_wire_features',
            'wire-cta'     => 'section_wire_cta',
        );
        if ( ! isset( $map[ $id ] ) ) {
            return null;
        }
        $method = $map[ $id ];
        return self::$method();
    }

    /**
     * Gradient placeholder image as a data URI, so sections look finished
     * before the user swaps in real photography. Replace the src in the
     * visual editor with your own image.
     *
     * @param int    $w
     * @param int    $h
     * @param string $label
     * @param string $c1 Hex colour without #.
     * @param string $c2 Hex colour without #.
     * @return string
     */
    public static function ph( $w, $h, $label = '', $c1 = 'dbe4f0', $c2 = 'b9c9e2' ) {
        $c1 = ltrim( $c1, '#' );
        $c2 = ltrim( $c2, '#' );
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' . (int) $w . '" height="' . (int) $h . '">'
            . '<defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1">'
            . '<stop offset="0" stop-color="#' . $c1 . '"/><stop offset="1" stop-color="#' . $c2 . '"/>'
            . '</linearGradient></defs>'
            . '<rect width="100%" height="100%" fill="url(#g)"/>'
            . '<circle cx="88%" cy="12%" r="26%" fill="#ffffff" opacity="0.18"/>'
            . '<circle cx="8%" cy="90%" r="20%" fill="#ffffff" opacity="0.14"/>';
        if ( '' !== $label ) {
            $svg .= '<text x="50%" y="52%" text-anchor="middle" dominant-baseline="middle" font-family="Arial,Helvetica,sans-serif" font-size="26" fill="#3f4c63" opacity="0.75">' . esc_html( $label ) . '</text>';
        }
        $svg .= '</svg>';
        return 'data:image/svg+xml;utf8,' . rawurlencode( $svg );
    }

    /**
     * Small inline SVG icons (currentColor), shared by the sections.
     *
     * @param string $name
     * @return string
     */
    public static function ic( $name ) {
        $icons = array(
            'check'  => '<svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M4 10.5l4 4 8-9" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>',
            'star'   => '<svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M10 1.6l2.6 5.3 5.8.8-4.2 4.1 1 5.8L10 14.9l-5.2 2.7 1-5.8L1.6 7.7l5.8-.8z"/></svg>',
            'arrow'  => '<svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M3 10h13M12 5l5 5-5 5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>',
            'plus'   => '<svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M10 4v12M4 10h12" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>',
            'phone'  => '<svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M5 3h3l1.5 4.5L7 9.5a12 12 0 004.5 4.5l2-2.5L18 13v3a2 2 0 01-2 2A14 14 0 013 5a2 2 0 012-2z" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>',
            'mail'   => '<svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><rect x="2.5" y="4.5" width="15" height="11" rx="2" stroke="currentColor" stroke-width="1.8"/><path d="M3.5 6.5L10 11l6.5-4.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>',
            'pin'    => '<svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M10 18s6-5.3 6-10a6 6 0 10-12 0c0 4.7 6 10 6 10z" stroke="currentColor" stroke-width="1.8"/><circle cx="10" cy="8" r="2.2" stroke="currentColor" stroke-width="1.8"/></svg>',
            'quote'  => '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M10 7H6a3 3 0 00-3 3v7h7v-7H6.5A1.5 1.5 0 018 8.5V8a1 1 0 012-1zm11 0h-4a3 3 0 00-3 3v7h7v-7h-3.5a1.5 1.5 0 011.5-1.5V8a1 1 0 012-1z" opacity="0.9"/></svg>',
            'clock'  => '<svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><circle cx="10" cy="10" r="7.5" stroke="currentColor" stroke-width="1.8"/><path d="M10 6v4.2l3 1.8" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>',
            'play'   => '<svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M7 4.8v10.4c0 .8.9 1.3 1.6.9l8-5.2c.6-.4.6-1.4 0-1.8l-8-5.2c-.7-.4-1.6.1-1.6.9z"/></svg>',
        );
        return isset( $icons[ $name ] ) ? $icons[ $name ] : '';
    }

    /* ======================================================================
       HEROES
       ====================================================================== */

    private static function section_hero_split() {
        $img  = self::ph( 880, 980, 'Your photo', 'dbe4f0', 'b9c9e2' );
        $star = self::ic( 'star' );
        $play = self::ic( 'play' );
        $html = '<section class="ais-s-hero-split" data-ais-section="hero-split">'
            . '<div class="ais-s-hero-split__inner">'
            . '<div class="ais-s-hero-split__copy">'
            . '<span class="ais-s-hero-split__pill"><span class="ais-s-hero-split__dot"></span>Now welcoming new customers</span>'
            . '<h1>Good work for people who want it done right</h1>'
            . '<p class="ais-s-hero-split__sub">Say in two short sentences what you do and who you help. Replace this text with your own words.</p>'
            . '<div class="ais-s-hero-split__ctas">'
            . '<a class="ais-s-hero-split__btn ais-s-hero-split__btn--solid" href="#">Get in touch</a>'
            . '<a class="ais-s-hero-split__btn ais-s-hero-split__btn--ghost" href="#"><span class="ais-s-hero-split__play">' . $play . '</span>Our services</a>'
            . '</div>'
            . '<div class="ais-s-hero-split__trust">'
            . '<ul class="ais-s-hero-split__plus"><li>' . self::ic( 'check' ) . 'Clear prices</li><li>' . self::ic( 'check' ) . 'Honest advice</li><li>' . self::ic( 'check' ) . 'Quick replies</li></ul>'
            . '</div>'
            . '</div>'
            . '<div class="ais-s-hero-split__media">'
            . '<img src="' . esc_attr( $img ) . '" alt="Product preview">'
            . '<div class="ais-s-hero-split__float ais-s-hero-split__float--a"><strong>1 day</strong><span>and you have our answer</span></div>'
            . '<div class="ais-s-hero-split__float ais-s-hero-split__float--b"><span class="ais-s-hero-split__tick">' . self::ic( 'check' ) . '</span><div><strong>Price agreed first</strong><span>No surprises later</span></div></div>'
            . '</div>'
            . '</div>'
            . '</section>';

        $css = '.ais-s-hero-split{--acc:#ea580c;--ink:#0f172a;--mut:#526179;background:radial-gradient(900px 480px at 85% 10%,rgba(234,88,12,.08),transparent 60%),#fff;padding:104px 0;overflow:hidden;}'
            . '.ais-s-hero-split__inner{max-width:1200px;margin:0 auto;padding:0 24px;display:grid;grid-template-columns:1.02fr .98fr;gap:72px;align-items:center;}'
            . '.ais-s-hero-split__pill{display:inline-flex;align-items:center;gap:8px;font-size:12.5px;font-weight:700;letter-spacing:.02em;color:#9a3412;background:#fff7ed;border:1px solid #fed7aa;border-radius:999px;padding:7px 14px;margin-bottom:22px;}'
            . '.ais-s-hero-split__dot{width:8px;height:8px;border-radius:50%;background:var(--acc);box-shadow:0 0 0 4px rgba(234,88,12,.15);}'
            . '.ais-s-hero-split h1{font-size:clamp(38px,4.6vw,60px);line-height:1.04;letter-spacing:-.03em;color:var(--ink);margin:0 0 20px;font-weight:800;}'
            . '.ais-s-hero-split__sub{font-size:18px;line-height:1.65;color:var(--mut);margin:0 0 32px;max-width:34rem;}'
            . '.ais-s-hero-split__ctas{display:flex;gap:14px;flex-wrap:wrap;margin-bottom:36px;}'
            . '.ais-s-hero-split__btn{display:inline-flex;align-items:center;gap:10px;font-size:15.5px;font-weight:700;border-radius:14px;padding:15px 26px;text-decoration:none;transition:transform .18s ease,box-shadow .18s ease;}'
            . '.ais-s-hero-split__btn--solid{background:var(--acc);color:#fff;box-shadow:0 12px 28px -10px rgba(234,88,12,.55);}'
            . '.ais-s-hero-split__btn--solid:hover{transform:translateY(-2px);box-shadow:0 18px 34px -10px rgba(234,88,12,.6);}'
            . '.ais-s-hero-split__btn--ghost{background:#fff;color:var(--ink);border:1px solid #e2e8f0;}'
            . '.ais-s-hero-split__btn--ghost:hover{border-color:#cbd5e1;transform:translateY(-2px);}'
            . '.ais-s-hero-split__play{display:inline-flex;width:30px;height:30px;border-radius:50%;background:#fff7ed;color:var(--acc);align-items:center;justify-content:center;}'
            . '.ais-s-hero-split__play svg{width:14px;height:14px;margin-left:2px;}'
            . '.ais-s-hero-split__trust{display:flex;align-items:center;gap:16px;}'
            . '.ais-s-hero-split__avatars{display:flex;}'
            . '.ais-s-hero-split__avatars span{width:40px;height:40px;border-radius:50%;border:3px solid #fff;display:inline-flex;align-items:center;justify-content:center;font-size:12px;font-weight:800;color:#fff;margin-left:-12px;}'
            . '.ais-s-hero-split__avatars span:first-child{margin-left:0;}'
            . '.ais-s-hero-split__avatars span:nth-child(1){background:linear-gradient(135deg,#f97316,#c2410c);}'
            . '.ais-s-hero-split__avatars span:nth-child(2){background:linear-gradient(135deg,#0ea5e9,#0369a1);}'
            . '.ais-s-hero-split__avatars span:nth-child(3){background:linear-gradient(135deg,#8b5cf6,#5b21b6);}'
            . '.ais-s-hero-split__avatars span:nth-child(4){background:#0f172a;}'
            . '.ais-s-hero-split__stars{display:flex;align-items:center;gap:2px;color:#f59e0b;}'
            . '.ais-s-hero-split__stars svg{width:15px;height:15px;}'
            . '.ais-s-hero-split__stars strong{color:var(--ink);font-size:14px;margin-left:6px;}'
            . '.ais-s-hero-split__trust p{margin:2px 0 0;font-size:13.5px;color:var(--mut);}'
            . '.ais-s-hero-split__media{position:relative;}'
            . '.ais-s-hero-split__media img{width:100%;height:auto;display:block;border-radius:26px;box-shadow:0 40px 80px -30px rgba(15,23,42,.35);}'
            . '.ais-s-hero-split__float{position:absolute;background:#fff;border:1px solid #eef2f7;border-radius:16px;box-shadow:0 20px 44px -18px rgba(15,23,42,.28);padding:14px 18px;display:flex;align-items:center;gap:12px;}'
            . '.ais-s-hero-split__float strong{display:block;font-size:22px;color:var(--ink);letter-spacing:-.02em;}'
            . '.ais-s-hero-split__float span{font-size:12.5px;color:var(--mut);}'
            . '.ais-s-hero-split__float--a{top:34px;right:-18px;flex-direction:column;align-items:flex-start;gap:2px;}'
            . '.ais-s-hero-split__float--a strong{color:var(--acc);font-size:26px;}'
            . '.ais-s-hero-split__float--b{bottom:34px;left:-18px;}'
            . '.ais-s-hero-split__tick{width:36px;height:36px;border-radius:50%;background:#ecfdf5;color:#059669;display:inline-flex;align-items:center;justify-content:center;flex:none;}'
            . '.ais-s-hero-split__tick svg{width:18px;height:18px;}'
            . '@media(max-width:960px){.ais-s-hero-split{padding:72px 0;}.ais-s-hero-split__inner{grid-template-columns:1fr;gap:52px;}.ais-s-hero-split__float--a{right:8px;}.ais-s-hero-split__float--b{left:8px;}}';

        return array( 'html' => $html, 'css' => $css );
    }

    private static function section_hero_center() {
        $img = self::ph( 1120, 640, 'Your picture', 'e0e9f7', 'c3d4ef' );
        $html = '<section class="ais-s-hero-center" data-ais-section="hero-center">'
            . '<div class="ais-s-hero-center__inner">'
            . '<span class="ais-s-hero-center__pill">Welcome</span>'
            . '<h1>One clear promise that makes people want to know more</h1>'
            . '<p class="ais-s-hero-center__sub">Say in two short lines what you do and who it is for. Replace this text with your own words.</p>'
            . '<div class="ais-s-hero-center__ctas">'
            . '<a class="ais-s-hero-center__btn ais-s-hero-center__btn--solid" href="#">Get started</a>'
            . '<a class="ais-s-hero-center__btn ais-s-hero-center__btn--ghost" href="#">See how it works</a>'
            . '</div>'
            . '<p class="ais-s-hero-center__micro">No obligation &middot; Honest advice &middot; Quick reply</p>'
            . '<div class="ais-s-hero-center__browser"><div class="ais-s-hero-center__bar"><span></span><span></span><span></span></div>'
            . '<img src="' . esc_attr( $img ) . '" alt="Product dashboard preview">'
            . '</div>'
            . '</div>'
            . '</section>';

        $css = '.ais-s-hero-center{--acc:#ea580c;--ink:#0f172a;--mut:#526179;background:radial-gradient(720px 380px at 20% 0%,rgba(14,165,233,.12),transparent 60%),radial-gradient(820px 420px at 85% 10%,rgba(234,88,12,.12),transparent 60%),#fbfdff;padding:110px 0 0;overflow:hidden;}'
            . '.ais-s-hero-center__inner{max-width:960px;margin:0 auto;padding:0 24px;text-align:center;}'
            . '.ais-s-hero-center__pill{display:inline-block;font-size:12.5px;font-weight:700;letter-spacing:.14em;text-transform:uppercase;color:#0369a1;background:#e0f2fe;border:1px solid #bae6fd;border-radius:999px;padding:8px 18px;margin-bottom:24px;}'
            . '.ais-s-hero-center h1{font-size:clamp(40px,5.4vw,68px);line-height:1.03;letter-spacing:-.035em;color:var(--ink);margin:0 0 22px;font-weight:800;}'
            . '.ais-s-hero-center__sub{font-size:19px;line-height:1.65;color:var(--mut);margin:0 auto 34px;max-width:42rem;}'
            . '.ais-s-hero-center__ctas{display:flex;gap:14px;justify-content:center;flex-wrap:wrap;margin-bottom:16px;}'
            . '.ais-s-hero-center__btn{display:inline-flex;align-items:center;font-size:15.5px;font-weight:700;border-radius:14px;padding:15px 30px;text-decoration:none;transition:transform .18s ease,box-shadow .18s ease;}'
            . '.ais-s-hero-center__btn--solid{background:var(--ink);color:#fff;}'
            . '.ais-s-hero-center__btn--solid:hover{transform:translateY(-2px);box-shadow:0 16px 30px -12px rgba(15,23,42,.5);}'
            . '.ais-s-hero-center__btn--ghost{background:#fff;color:var(--ink);border:1px solid #e2e8f0;}'
            . '.ais-s-hero-center__btn--ghost:hover{transform:translateY(-2px);border-color:#cbd5e1;}'
            . '.ais-s-hero-center__micro{font-size:13.5px;color:#8a94a6;margin:0 0 56px;}'
            . '.ais-s-hero-center__browser{max-width:920px;margin:0 auto;border-radius:20px 20px 0 0;overflow:hidden;box-shadow:0 -20px 70px -30px rgba(15,23,42,.35);border:1px solid #e2e8f0;border-bottom:0;background:#fff;}'
            . '.ais-s-hero-center__bar{display:flex;gap:7px;padding:13px 18px;background:#f1f5f9;border-bottom:1px solid #e2e8f0;}'
            . '.ais-s-hero-center__bar span{width:11px;height:11px;border-radius:50%;background:#cbd5e1;}'
            . '.ais-s-hero-center__bar span:first-child{background:#f87171;}'
            . '.ais-s-hero-center__bar span:nth-child(2){background:#fbbf24;}'
            . '.ais-s-hero-center__bar span:nth-child(3){background:#34d399;}'
            . '.ais-s-hero-center__browser img{width:100%;height:auto;display:block;}'
            . '@media(max-width:640px){.ais-s-hero-center{padding:76px 0 0;}}';

        return array( 'html' => $html, 'css' => $css );
    }

    private static function section_logos() {
        $html = '<section class="ais-s-logos" data-ais-section="logos">'
            . '<div class="ais-s-logos__inner">'
            . '<p class="ais-s-logos__label">Our partners and recognitions</p>'
            . '<div class="ais-s-logos__row">'
            . '<span class="ais-s-logos__logo" style="font-weight:800;letter-spacing:-.02em;">Partner One</span>'
            . '<span class="ais-s-logos__logo" style="font-weight:300;letter-spacing:.28em;text-transform:uppercase;font-size:15px;">Partner Two</span>'
            . '<span class="ais-s-logos__logo" style="font-weight:700;font-style:italic;">Partner Three</span>'
            . '<span class="ais-s-logos__logo" style="font-weight:600;letter-spacing:.06em;">PARTNER·FOUR</span>'
            . '<span class="ais-s-logos__logo" style="font-weight:800;text-transform:lowercase;">partner five</span>'
            . '<span class="ais-s-logos__logo" style="font-weight:500;letter-spacing:-.01em;">Partner Six</span>'
            . '</div>'
            . '</div>'
            . '</section>';

        $css = '.ais-s-logos{background:#fff;padding:56px 0;border-top:1px solid #f1f5f9;border-bottom:1px solid #f1f5f9;}'
            . '.ais-s-logos__inner{max-width:1200px;margin:0 auto;padding:0 24px;text-align:center;}'
            . '.ais-s-logos__label{font-size:12px;font-weight:700;letter-spacing:.22em;text-transform:uppercase;color:#94a3b8;margin:0 0 28px;}'
            . '.ais-s-logos__row{display:flex;align-items:center;justify-content:center;gap:56px;flex-wrap:wrap;}'
            . '.ais-s-logos__logo{font-size:21px;color:#9aa7bb;white-space:nowrap;transition:color .2s ease,transform .2s ease;cursor:default;}'
            . '.ais-s-logos__logo:hover{color:#0f172a;transform:translateY(-2px);}'
            . '@media(max-width:640px){.ais-s-logos__row{gap:28px 36px;}.ais-s-logos__logo{font-size:17px;}}';

        return array( 'html' => $html, 'css' => $css );
    }

    /* ======================================================================
       CONTENT
       ====================================================================== */

    private static function section_features() {
        $cards = array(
            array( 'Clear advice', 'We listen first, then explain your options in plain words.', '#fff7ed', '#ea580c', '<svg viewBox="0 0 24 24" fill="none"><path d="M4 20l4-1 11-11-3-3L5 16l-1 4z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><path d="M13.5 6.5l3 3" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>' ),
            array( 'Fair prices', 'You know what it costs before any work starts.', '#eff6ff', '#0284c7', '<svg viewBox="0 0 24 24" fill="none"><path d="M12 3v12m0 0l-4.5-4.5M12 15l4.5-4.5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><path d="M4 17v2a1 1 0 001 1h14a1 1 0 001-1v-2" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>' ),
            array( 'Quick replies', 'Send a message and hear back from a real person.', '#ecfdf5', '#059669', '<svg viewBox="0 0 24 24" fill="none"><path d="M13 2L4.5 13.5H11L10 22l8.5-11.5H12L13 2z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>' ),
            array( 'Careful work', 'Every detail is checked before we call it done.', '#faf5ff', '#7c3aed', '<svg viewBox="0 0 24 24" fill="none"><circle cx="11" cy="11" r="7" stroke="currentColor" stroke-width="2"/><path d="M20 20l-3.8-3.8" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>' ),
        );
        $cards_html = '';
        foreach ( $cards as $c ) {
            $cards_html .= '<div class="ais-s-features__card">'
                . '<span class="ais-s-features__icon" style="background:' . esc_attr( $c[2] ) . ';color:' . esc_attr( $c[3] ) . ';">' . $c[4] . '</span>'
                . '<h3>' . esc_html( $c[0] ) . '</h3>'
                . '<p>' . esc_html( $c[1] ) . '</p>'
                . '<a href="#">Learn more ' . self::ic( 'arrow' ) . '</a>'
                . '</div>';
        }
        $html = '<section class="ais-s-features" data-ais-section="features">'
            . '<div class="ais-s-features__inner">'
            . '<div class="ais-s-features__head">'
            . '<div><p class="ais-s-features__eyebrow">Why us</p><h2>Everything you need, in one place</h2></div>'
            . '<p class="ais-s-features__lede">Four clear reasons customers choose you. Replace each one with your own.</p>'
            . '</div>'
            . '<div class="ais-s-features__grid">' . $cards_html . '</div>'
            . '</div>'
            . '</section>';

        $css = '.ais-s-features{--ink:#0f172a;--mut:#526179;background:#fff;padding:104px 0;}'
            . '.ais-s-features__inner{max-width:1200px;margin:0 auto;padding:0 24px;}'
            . '.ais-s-features__head{display:grid;grid-template-columns:1.2fr .8fr;gap:40px;align-items:end;margin-bottom:56px;}'
            . '.ais-s-features__eyebrow{font-size:12.5px;font-weight:800;letter-spacing:.18em;text-transform:uppercase;color:#ea580c;margin:0 0 14px;}'
            . '.ais-s-features h2{font-size:clamp(30px,3.4vw,44px);line-height:1.12;letter-spacing:-.025em;color:var(--ink);margin:0;font-weight:800;}'
            . '.ais-s-features__lede{font-size:17px;line-height:1.65;color:var(--mut);margin:0;}'
            . '.ais-s-features__grid{display:grid;grid-template-columns:repeat(4,1fr);gap:22px;}'
            . '.ais-s-features__card{background:#fff;border:1px solid #e8eef5;border-radius:20px;padding:30px 26px;transition:transform .2s ease,box-shadow .2s ease,border-color .2s ease;display:flex;flex-direction:column;}'
            . '.ais-s-features__card:hover{transform:translateY(-6px);box-shadow:0 24px 48px -20px rgba(15,23,42,.18);border-color:#fed7aa;}'
            . '.ais-s-features__icon{width:52px;height:52px;border-radius:15px;display:inline-flex;align-items:center;justify-content:center;margin-bottom:20px;}'
            . '.ais-s-features__icon svg{width:26px;height:26px;}'
            . '.ais-s-features__card h3{font-size:18px;color:var(--ink);margin:0 0 10px;font-weight:700;letter-spacing:-.01em;}'
            . '.ais-s-features__card p{font-size:14.5px;line-height:1.65;color:var(--mut);margin:0 0 18px;flex:1;}'
            . '.ais-s-features__card a{display:inline-flex;align-items:center;gap:8px;font-size:14px;font-weight:700;color:#ea580c;text-decoration:none;}'
            . '.ais-s-features__card a svg{width:16px;height:16px;transition:transform .2s ease;}'
            . '.ais-s-features__card a:hover svg{transform:translateX(4px);}'
            . '@media(max-width:1024px){.ais-s-features__grid{grid-template-columns:repeat(2,1fr);}.ais-s-features__head{grid-template-columns:1fr;gap:18px;}}'
            . '@media(max-width:600px){.ais-s-features{padding:72px 0;}.ais-s-features__grid{grid-template-columns:1fr;}}';

        return array( 'html' => $html, 'css' => $css );
    }

    private static function section_services() {
        $rows = array(
            array( '01', 'Our main service', 'Describe your main service here in one or two plain sentences.', array( 'Popular', 'Fast' ) ),
            array( '02', 'Second service', 'Describe another service people often ask about.', array( 'Reliable', 'Fair price' ) ),
            array( '03', 'Third service', 'Say who this service is for and what they get.', array( 'Tailored', 'Friendly' ) ),
            array( '04', 'Fourth service', 'Add the details people want to know before they call.', array( 'Advice', 'Support' ) ),
        );
        $rows_html = '';
        foreach ( $rows as $r ) {
            $tags = '';
            foreach ( $r[3] as $t ) {
                $tags .= '<span>' . esc_html( $t ) . '</span>';
            }
            $rows_html .= '<a class="ais-s-services__row" href="#">'
                . '<span class="ais-s-services__num">' . esc_html( $r[0] ) . '</span>'
                . '<span class="ais-s-services__body"><strong>' . esc_html( $r[1] ) . '</strong><p>' . esc_html( $r[2] ) . '</p>'
                . '<span class="ais-s-services__tags">' . $tags . '</span></span>'
                . '<span class="ais-s-services__go">' . self::ic( 'arrow' ) . '</span>'
                . '</a>';
        }
        $html = '<section class="ais-s-services" data-ais-section="services">'
            . '<div class="ais-s-services__inner">'
            . '<p class="ais-s-services__eyebrow">Services</p>'
            . '<h2>What we can do for you</h2>'
            . '<div class="ais-s-services__list">' . $rows_html . '</div>'
            . '</div>'
            . '</section>';

        $css = '.ais-s-services{--ink:#0f172a;--mut:#526179;background:#fbfdff;padding:104px 0;}'
            . '.ais-s-services__inner{max-width:960px;margin:0 auto;padding:0 24px;}'
            . '.ais-s-services__eyebrow{font-size:12.5px;font-weight:800;letter-spacing:.18em;text-transform:uppercase;color:#ea580c;margin:0 0 14px;}'
            . '.ais-s-services h2{font-size:clamp(30px,3.4vw,44px);letter-spacing:-.025em;color:var(--ink);margin:0 0 48px;font-weight:800;}'
            . '.ais-s-services__row{display:grid;grid-template-columns:64px 1fr 56px;gap:24px;align-items:center;padding:30px 12px;border-top:1px solid #e5eaf1;text-decoration:none;transition:background .2s ease,padding .2s ease;}'
            . '.ais-s-services__row:last-child{border-bottom:1px solid #e5eaf1;}'
            . '.ais-s-services__row:hover{background:#fff;padding-left:24px;padding-right:24px;border-radius:16px;border-top-color:transparent;box-shadow:0 18px 40px -22px rgba(15,23,42,.18);}'
            . '.ais-s-services__row:hover + .ais-s-services__row{border-top-color:transparent;}'
            . '.ais-s-services__num{font-size:15px;font-weight:800;color:#b6c2d4;letter-spacing:.08em;}'
            . '.ais-s-services__body strong{display:block;font-size:22px;letter-spacing:-.02em;color:var(--ink);margin-bottom:8px;}'
            . '.ais-s-services__body p{font-size:15.5px;line-height:1.6;color:var(--mut);margin:0 0 12px;max-width:36rem;}'
            . '.ais-s-services__tags{display:flex;gap:8px;flex-wrap:wrap;}'
            . '.ais-s-services__tags span{font-size:12px;font-weight:700;color:#475569;background:#eef2f7;border-radius:999px;padding:5px 12px;}'
            . '.ais-s-services__go{width:52px;height:52px;border-radius:50%;border:1px solid #dbe3ee;display:inline-flex;align-items:center;justify-content:center;color:var(--ink);transition:all .2s ease;}'
            . '.ais-s-services__go svg{width:22px;height:22px;}'
            . '.ais-s-services__row:hover .ais-s-services__go{background:#ea580c;border-color:#ea580c;color:#fff;transform:rotate(-45deg);}'
            . '@media(max-width:640px){.ais-s-services{padding:72px 0;}.ais-s-services__row{grid-template-columns:44px 1fr 44px;gap:14px;}.ais-s-services__body strong{font-size:18px;}}';

        return array( 'html' => $html, 'css' => $css );
    }

    private static function section_split_about() {
        $img_big   = self::ph( 760, 900, 'Team photo', 'e2e8f5', 'c2cfe8' );
        $img_small = self::ph( 420, 420, 'Office', 'fdf0e4', 'f5d9b8' );
        $checks = array(
            'Friendly advice from people who know the work',
            'Careful work, checked before we finish',
            'Replies within one business day',
            'Clear prices agreed up front',
        );
        $checks_html = '';
        foreach ( $checks as $c ) {
            $checks_html .= '<li><span>' . self::ic( 'check' ) . '</span>' . esc_html( $c ) . '</li>';
        }
        $html = '<section class="ais-s-about" data-ais-section="split-about">'
            . '<div class="ais-s-about__inner">'
            . '<div class="ais-s-about__media">'
            . '<img class="ais-s-about__big" src="' . esc_attr( $img_big ) . '" alt="Our team at work">'
            . '<img class="ais-s-about__small" src="' . esc_attr( $img_small ) . '" alt="Our office">'
            . '<div class="ais-s-about__badge"><strong>6 days</strong><span>a week,<br>open for you</span></div>'
            . '</div>'
            . '<div class="ais-s-about__copy">'
            . '<p class="ais-s-about__eyebrow">About us</p>'
            . '<h2>Built by people who care about the job</h2>'
            . '<p>Tell your story here: how you started, what you learned and why customers come back.</p>'
            . '<p>Add one line about where your business is today.</p>'
            . '<ul class="ais-s-about__checks">' . $checks_html . '</ul>'
            . '<div class="ais-s-about__ctas"><a class="ais-s-about__btn" href="#">Meet the team</a>'
            . '<a class="ais-s-about__phone" href="tel:+10000000000"><span>' . self::ic( 'phone' ) . '</span>+1 (000) 000-0000</a></div>'
            . '</div>'
            . '</div>'
            . '</section>';

        $css = '.ais-s-about{--ink:#0f172a;--mut:#526179;background:#fff;padding:110px 0;overflow:hidden;}'
            . '.ais-s-about__inner{max-width:1200px;margin:0 auto;padding:0 24px;display:grid;grid-template-columns:1fr 1fr;gap:80px;align-items:center;}'
            . '.ais-s-about__media{position:relative;padding-bottom:64px;}'
            . '.ais-s-about__big{width:88%;height:auto;display:block;border-radius:24px;box-shadow:0 36px 70px -30px rgba(15,23,42,.3);}'
            . '.ais-s-about__small{position:absolute;right:0;bottom:0;width:46%;height:auto;border-radius:20px;border:8px solid #fff;box-shadow:0 24px 50px -20px rgba(15,23,42,.3);}'
            . '.ais-s-about__badge{position:absolute;top:28px;left:-14px;background:#0f172a;color:#fff;border-radius:18px;padding:18px 22px;display:flex;align-items:center;gap:12px;box-shadow:0 20px 40px -16px rgba(15,23,42,.5);}'
            . '.ais-s-about__badge strong{font-size:34px;letter-spacing:-.03em;color:#fb923c;}'
            . '.ais-s-about__badge span{font-size:12.5px;line-height:1.5;color:#cbd5e1;}'
            . '.ais-s-about__eyebrow{font-size:12.5px;font-weight:800;letter-spacing:.18em;text-transform:uppercase;color:#ea580c;margin:0 0 14px;}'
            . '.ais-s-about h2{font-size:clamp(30px,3.4vw,44px);line-height:1.12;letter-spacing:-.025em;color:var(--ink);margin:0 0 20px;font-weight:800;}'
            . '.ais-s-about__copy p{font-size:16.5px;line-height:1.7;color:var(--mut);margin:0 0 16px;}'
            . '.ais-s-about__checks{list-style:none;margin:26px 0 32px;padding:0;display:grid;gap:14px;}'
            . '.ais-s-about__checks li{display:flex;gap:12px;align-items:flex-start;font-size:15.5px;color:var(--ink);font-weight:600;}'
            . '.ais-s-about__checks span{width:26px;height:26px;flex:none;border-radius:50%;background:#fff7ed;color:#ea580c;display:inline-flex;align-items:center;justify-content:center;margin-top:1px;}'
            . '.ais-s-about__checks span svg{width:14px;height:14px;}'
            . '.ais-s-about__ctas{display:flex;align-items:center;gap:26px;flex-wrap:wrap;}'
            . '.ais-s-about__btn{display:inline-flex;font-size:15.5px;font-weight:700;color:#fff;background:#0f172a;border-radius:14px;padding:15px 28px;text-decoration:none;transition:transform .18s ease;}'
            . '.ais-s-about__btn:hover{transform:translateY(-2px);}'
            . '.ais-s-about__phone{display:inline-flex;align-items:center;gap:10px;font-size:16px;font-weight:800;color:var(--ink);text-decoration:none;}'
            . '.ais-s-about__phone span{width:40px;height:40px;border-radius:50%;background:#ecfdf5;color:#059669;display:inline-flex;align-items:center;justify-content:center;}'
            . '.ais-s-about__phone svg{width:19px;height:19px;}'
            . '@media(max-width:960px){.ais-s-about{padding:76px 0;}.ais-s-about__inner{grid-template-columns:1fr;gap:64px;}.ais-s-about__badge{left:8px;}}';

        return array( 'html' => $html, 'css' => $css );
    }

    private static function section_stats() {
        $stats = array(
            array( '1,200+', 'Happy customers' ),
            array( '10+', 'Years of experience' ),
            array( '4.9/5', 'Average rating' ),
            array( '12', 'Services offered' ),
        );
        $stats_html = '';
        foreach ( $stats as $s ) {
            $stats_html .= '<div class="ais-s-stats__item"><strong>' . esc_html( $s[0] ) . '</strong><span>' . esc_html( $s[1] ) . '</span></div>';
        }
        $html = '<section class="ais-s-stats" data-ais-section="stats">'
            . '<div class="ais-s-stats__inner">' . $stats_html . '</div>'
            . '</section>';

        $css = '.ais-s-stats{background:radial-gradient(800px 300px at 50% 0%,rgba(234,88,12,.16),transparent 65%),#0b1220;padding:88px 0;}'
            . '.ais-s-stats__inner{max-width:1200px;margin:0 auto;padding:0 24px;display:grid;grid-template-columns:repeat(4,1fr);gap:32px;}'
            . '.ais-s-stats__item{text-align:center;padding:8px 16px;position:relative;}'
            . '.ais-s-stats__item + .ais-s-stats__item::before{content:"";position:absolute;left:-16px;top:15%;bottom:15%;width:1px;background:rgba(255,255,255,.12);}'
            . '.ais-s-stats__item strong{display:block;font-size:clamp(38px,4vw,54px);font-weight:800;letter-spacing:-.03em;color:#fff;margin-bottom:8px;}'
            . '.ais-s-stats__item strong::first-letter{color:#fb923c;}'
            . '.ais-s-stats__item span{font-size:14px;color:#94a3b8;letter-spacing:.04em;}'
            . '@media(max-width:820px){.ais-s-stats{padding:64px 0;}.ais-s-stats__inner{grid-template-columns:repeat(2,1fr);gap:40px 16px;}.ais-s-stats__item:nth-child(3)::before{display:none;}}';

        return array( 'html' => $html, 'css' => $css );
    }

    private static function section_process() {
        $steps = array(
            array( 'Tell us about your project', 'A short call or a quick form. We learn what you need.' ),
            array( 'We plan the work', 'You get a clear plan and price, and we adjust it together.' ),
            array( 'You review everything', 'See the result, ask for changes and approve it.' ),
            array( 'We finish and follow up', 'We hand over, check back and help with anything that comes up.' ),
        );
        $steps_html = '';
        $n = 1;
        foreach ( $steps as $s ) {
            $steps_html .= '<div class="ais-s-process__step">'
                . '<span class="ais-s-process__num">' . $n . '</span>'
                . '<h3>' . esc_html( $s[0] ) . '</h3>'
                . '<p>' . esc_html( $s[1] ) . '</p>'
                . '</div>';
            $n++;
        }
        $html = '<section class="ais-s-process" data-ais-section="process">'
            . '<div class="ais-s-process__inner">'
            . '<div class="ais-s-process__head"><p class="ais-s-process__eyebrow">How it works</p>'
            . '<h2>From first call to finished job in four steps</h2>'
            . '<p>No jargon and no long meetings. A simple way of working.</p></div>'
            . '<div class="ais-s-process__grid">' . $steps_html . '</div>'
            . '</div>'
            . '</section>';

        $css = '.ais-s-process{--ink:#0f172a;--mut:#526179;background:#fff;padding:104px 0;}'
            . '.ais-s-process__inner{max-width:1200px;margin:0 auto;padding:0 24px;}'
            . '.ais-s-process__head{text-align:center;max-width:40rem;margin:0 auto 64px;}'
            . '.ais-s-process__eyebrow{font-size:12.5px;font-weight:800;letter-spacing:.18em;text-transform:uppercase;color:#ea580c;margin:0 0 14px;}'
            . '.ais-s-process h2{font-size:clamp(30px,3.4vw,44px);letter-spacing:-.025em;color:var(--ink);margin:0 0 14px;font-weight:800;}'
            . '.ais-s-process__head p{font-size:16.5px;color:var(--mut);margin:0;line-height:1.65;}'
            . '.ais-s-process__grid{display:grid;grid-template-columns:repeat(4,1fr);gap:28px;position:relative;}'
            . '.ais-s-process__grid::before{content:"";position:absolute;top:31px;left:6%;right:6%;border-top:2px dashed #e2e8f0;}'
            . '.ais-s-process__step{position:relative;text-align:center;padding:0 8px;}'
            . '.ais-s-process__num{width:62px;height:62px;border-radius:50%;background:#fff;border:2px solid #fed7aa;color:#ea580c;font-size:20px;font-weight:800;display:inline-flex;align-items:center;justify-content:center;margin-bottom:22px;position:relative;box-shadow:0 10px 24px -12px rgba(234,88,12,.4);}'
            . '.ais-s-process__step h3{font-size:17.5px;color:var(--ink);margin:0 0 10px;font-weight:700;letter-spacing:-.01em;}'
            . '.ais-s-process__step p{font-size:14.5px;line-height:1.65;color:var(--mut);margin:0;}'
            . '@media(max-width:900px){.ais-s-process{padding:76px 0;}.ais-s-process__grid{grid-template-columns:1fr;gap:36px;max-width:26rem;margin:0 auto;}.ais-s-process__grid::before{top:6%;bottom:6%;left:31px;right:auto;border-top:0;border-left:2px dashed #e2e8f0;}.ais-s-process__step{text-align:left;display:grid;grid-template-columns:62px 1fr;column-gap:20px;row-gap:6px;align-items:start;}.ais-s-process__num{margin-bottom:0;grid-row:1/span 2;}.ais-s-process__step h3,.ais-s-process__step p{grid-column:2;}.ais-s-process__step h3{margin:0;padding-top:4px;}}';

        return array( 'html' => $html, 'css' => $css );
    }

    private static function section_testimonials() {
        $t = array(
            array( 'Customer name', 'Their town or business', 'SM', 'linear-gradient(135deg,#f97316,#c2410c)', 'Paste a real customer review here. Two short sentences work best.', false ),
            array( 'Second customer', 'Their town or business', 'DO', 'linear-gradient(135deg,#0ea5e9,#0369a1)', 'Add what a happy customer said about your work, in their own words.', true ),
            array( 'Third customer', 'Their town or business', 'AH', 'linear-gradient(135deg,#8b5cf6,#5b21b6)', 'Show a third review here, ideally about a different service.', false ),
        );
        $cards = '';
        $star = self::ic( 'star' );
        foreach ( $t as $x ) {
            $cards .= '<figure class="ais-s-testimonials__card' . ( $x[5] ? ' ais-s-testimonials__card--dark' : '' ) . '">'
                . '<div class="ais-s-testimonials__stars">' . $star . $star . $star . $star . $star . '</div>'
                . '<blockquote>' . esc_html( $x[4] ) . '</blockquote>'
                . '<figcaption><span class="ais-s-testimonials__avatar" style="background:' . esc_attr( $x[3] ) . '">' . esc_html( $x[2] ) . '</span>'
                . '<span><strong>' . esc_html( $x[0] ) . '</strong><em>' . esc_html( $x[1] ) . '</em></span></figcaption>'
                . '</figure>';
        }
        $html = '<section class="ais-s-testimonials" data-ais-section="testimonials">'
            . '<div class="ais-s-testimonials__inner">'
            . '<div class="ais-s-testimonials__head"><p class="ais-s-testimonials__eyebrow">Testimonials</p>'
            . '<h2>What our customers say</h2></div>'
            . '<div class="ais-s-testimonials__grid">' . $cards . '</div>'
            . '</div>'
            . '</section>';

        $css = '.ais-s-testimonials{--ink:#0f172a;--mut:#526179;background:#fbfdff;padding:104px 0;}'
            . '.ais-s-testimonials__inner{max-width:1200px;margin:0 auto;padding:0 24px;}'
            . '.ais-s-testimonials__head{text-align:center;margin-bottom:56px;}'
            . '.ais-s-testimonials__eyebrow{font-size:12.5px;font-weight:800;letter-spacing:.18em;text-transform:uppercase;color:#ea580c;margin:0 0 14px;}'
            . '.ais-s-testimonials h2{font-size:clamp(30px,3.4vw,44px);letter-spacing:-.025em;color:var(--ink);margin:0;font-weight:800;}'
            . '.ais-s-testimonials__grid{display:grid;grid-template-columns:repeat(3,1fr);gap:24px;align-items:stretch;}'
            . '.ais-s-testimonials__card{background:#fff;border:1px solid #e8eef5;border-radius:22px;padding:34px 30px;margin:0;display:flex;flex-direction:column;transition:transform .2s ease,box-shadow .2s ease;}'
            . '.ais-s-testimonials__card:hover{transform:translateY(-6px);box-shadow:0 26px 52px -24px rgba(15,23,42,.22);}'
            . '.ais-s-testimonials__card--dark{background:#0f172a;border-color:#0f172a;}'
            . '.ais-s-testimonials__stars{display:flex;gap:3px;color:#f59e0b;margin-bottom:18px;}'
            . '.ais-s-testimonials__stars svg{width:16px;height:16px;}'
            . '.ais-s-testimonials__card blockquote{font-size:16.5px;line-height:1.7;color:var(--ink);margin:0 0 26px;flex:1;font-weight:500;}'
            . '.ais-s-testimonials__card--dark blockquote{color:#e2e8f0;}'
            . '.ais-s-testimonials__card figcaption{display:flex;align-items:center;gap:14px;}'
            . '.ais-s-testimonials__avatar{width:48px;height:48px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;color:#fff;font-size:14px;font-weight:800;flex:none;}'
            . '.ais-s-testimonials__card figcaption strong{display:block;font-size:15px;color:var(--ink);}'
            . '.ais-s-testimonials__card--dark figcaption strong{color:#fff;}'
            . '.ais-s-testimonials__card figcaption em{font-style:normal;font-size:13px;color:var(--mut);}'
            . '.ais-s-testimonials__card--dark figcaption em{color:#94a3b8;}'
            . '@media(max-width:900px){.ais-s-testimonials{padding:76px 0;}.ais-s-testimonials__grid{grid-template-columns:1fr;max-width:26rem;margin:0 auto;}}';

        return array( 'html' => $html, 'css' => $css );
    }

    private static function section_team() {
        $members = array(
            array( 'Alex Carter', 'Founder & CEO', 'AC', 'dbe4f0', 'a9bedd' ),
            array( 'Maya Singh', 'Team lead', 'MS', 'fdebd9', 'f2c89b' ),
            array( 'Jonas Weber', 'Specialist', 'JW', 'dcf5e9', 'a8dfc2' ),
            array( 'Lena Fischer', 'Customer care', 'LF', 'ede4fb', 'c9b3ec' ),
        );
        $cards = '';
        foreach ( $members as $m ) {
            $cards .= '<div class="ais-s-team__card">'
                . '<div class="ais-s-team__photo"><img src="' . esc_attr( self::ph( 520, 620, $m[2], $m[3], $m[4] ) ) . '" alt="' . esc_attr( $m[0] ) . '"></div>'
                . '<strong>' . esc_html( $m[0] ) . '</strong><span>' . esc_html( $m[1] ) . '</span>'
                . '</div>';
        }
        $html = '<section class="ais-s-team" data-ais-section="team">'
            . '<div class="ais-s-team__inner">'
            . '<div class="ais-s-team__head"><p class="ais-s-team__eyebrow">Our team</p>'
            . '<h2>The people behind your project</h2>'
            . '<p>A small team of experienced people. You always speak to someone who can help.</p></div>'
            . '<div class="ais-s-team__grid">' . $cards . '</div>'
            . '</div>'
            . '</section>';

        $css = '.ais-s-team{--ink:#0f172a;--mut:#526179;background:#fff;padding:104px 0;}'
            . '.ais-s-team__inner{max-width:1200px;margin:0 auto;padding:0 24px;}'
            . '.ais-s-team__head{text-align:center;max-width:38rem;margin:0 auto 56px;}'
            . '.ais-s-team__eyebrow{font-size:12.5px;font-weight:800;letter-spacing:.18em;text-transform:uppercase;color:#ea580c;margin:0 0 14px;}'
            . '.ais-s-team h2{font-size:clamp(30px,3.4vw,44px);letter-spacing:-.025em;color:var(--ink);margin:0 0 14px;font-weight:800;}'
            . '.ais-s-team__head p{font-size:16.5px;color:var(--mut);margin:0;line-height:1.65;}'
            . '.ais-s-team__grid{display:grid;grid-template-columns:repeat(4,1fr);gap:24px;}'
            . '.ais-s-team__card{text-align:center;}'
            . '.ais-s-team__photo{border-radius:22px;overflow:hidden;margin-bottom:18px;aspect-ratio:5/6;background:#f1f5f9;}'
            . '.ais-s-team__photo img{width:100%;height:100%;object-fit:cover;display:block;transition:transform .35s ease;}'
            . '.ais-s-team__card:hover .ais-s-team__photo img{transform:scale(1.05);}'
            . '.ais-s-team__card strong{display:block;font-size:17px;color:var(--ink);margin-bottom:4px;}'
            . '.ais-s-team__card span{font-size:13.5px;color:var(--mut);}'
            . '@media(max-width:900px){.ais-s-team{padding:76px 0;}.ais-s-team__grid{grid-template-columns:repeat(2,1fr);}}'
            . '@media(max-width:480px){.ais-s-team__grid{grid-template-columns:1fr;max-width:17rem;margin:0 auto;}}';

        return array( 'html' => $html, 'css' => $css );
    }

    /* ======================================================================
       CONVERSION
       ====================================================================== */

    private static function section_pricing() {
        $plans = array(
            array( 'Starter', 'For a single, simple job.', '49', array( 'One visit', 'Written quote', 'Standard service', 'Email support' ), false, 'Choose Starter' ),
            array( 'Growth', 'Our most popular choice.', '99', array( 'Up to five visits', 'Everything in Starter', 'Priority booking', 'Free follow-up', 'Priority support' ), true, 'Choose Growth' ),
            array( 'Scale', 'For regular, ongoing work.', '199', array( 'Unlimited visits', 'Everything in Growth', 'Yearly review', 'One point of contact' ), false, 'Choose Scale' ),
        );
        $cards = '';
        foreach ( $plans as $p ) {
            $feats = '';
            foreach ( $p[3] as $f ) {
                $feats .= '<li><span>' . self::ic( 'check' ) . '</span>' . esc_html( $f ) . '</li>';
            }
            $cards .= '<div class="ais-s-pricing__card' . ( $p[4] ? ' ais-s-pricing__card--hot' : '' ) . '">'
                . ( $p[4] ? '<span class="ais-s-pricing__badge">Most popular</span>' : '' )
                . '<h3>' . esc_html( $p[0] ) . '</h3>'
                . '<p class="ais-s-pricing__for">' . esc_html( $p[1] ) . '</p>'
                . '<p class="ais-s-pricing__price"><span>$</span>' . esc_html( $p[2] ) . '<em>/month</em></p>'
                . '<ul>' . $feats . '</ul>'
                . '<a href="#" class="ais-s-pricing__btn' . ( $p[4] ? ' ais-s-pricing__btn--hot' : '' ) . '">' . esc_html( $p[5] ) . '</a>'
                . '</div>';
        }
        $html = '<section class="ais-s-pricing" data-ais-section="pricing">'
            . '<div class="ais-s-pricing__inner">'
            . '<div class="ais-s-pricing__head"><p class="ais-s-pricing__eyebrow">Pricing</p>'
            . '<h2>Simple pricing that scales with you</h2>'
            . '<p>Sample plans. Replace the names, prices and features with your own.</p></div>'
            . '<div class="ais-s-pricing__grid">' . $cards . '</div>'
            . '</div>'
            . '</section>';

        $css = '.ais-s-pricing{--ink:#0f172a;--mut:#526179;background:#fbfdff;padding:104px 0;}'
            . '.ais-s-pricing__inner{max-width:1120px;margin:0 auto;padding:0 24px;}'
            . '.ais-s-pricing__head{text-align:center;max-width:38rem;margin:0 auto 56px;}'
            . '.ais-s-pricing__eyebrow{font-size:12.5px;font-weight:800;letter-spacing:.18em;text-transform:uppercase;color:#ea580c;margin:0 0 14px;}'
            . '.ais-s-pricing h2{font-size:clamp(30px,3.4vw,44px);letter-spacing:-.025em;color:var(--ink);margin:0 0 14px;font-weight:800;}'
            . '.ais-s-pricing__head p{font-size:16.5px;color:var(--mut);margin:0;}'
            . '.ais-s-pricing__grid{display:grid;grid-template-columns:repeat(3,1fr);gap:24px;align-items:stretch;}'
            . '.ais-s-pricing__card{background:#fff;border:1px solid #e8eef5;border-radius:24px;padding:38px 34px;display:flex;flex-direction:column;position:relative;transition:transform .2s ease,box-shadow .2s ease;}'
            . '.ais-s-pricing__card:hover{transform:translateY(-6px);box-shadow:0 28px 56px -26px rgba(15,23,42,.22);}'
            . '.ais-s-pricing__card--hot{background:#0f172a;border-color:#0f172a;transform:scale(1.04);box-shadow:0 32px 64px -28px rgba(15,23,42,.5);}'
            . '.ais-s-pricing__card--hot:hover{transform:scale(1.04) translateY(-6px);}'
            . '.ais-s-pricing__badge{position:absolute;top:-15px;left:50%;transform:translateX(-50%);background:#ea580c;color:#fff;font-size:12px;font-weight:800;letter-spacing:.06em;text-transform:uppercase;border-radius:999px;padding:7px 18px;white-space:nowrap;}'
            . '.ais-s-pricing__card h3{font-size:19px;color:var(--ink);margin:0 0 6px;}'
            . '.ais-s-pricing__card--hot h3{color:#fff;}'
            . '.ais-s-pricing__for{font-size:14px;line-height:1.5;color:var(--mut);margin:0 0 24px;min-height:2.6em;}'
            . '.ais-s-pricing__card--hot .ais-s-pricing__for{color:#94a3b8;}'
            . '.ais-s-pricing__price{margin:0 0 28px;color:var(--ink);font-size:52px;font-weight:800;letter-spacing:-.04em;line-height:1;}'
            . '.ais-s-pricing__card--hot .ais-s-pricing__price{color:#fff;}'
            . '.ais-s-pricing__price span{font-size:24px;vertical-align:super;font-weight:700;}'
            . '.ais-s-pricing__price em{font-style:normal;font-size:14px;font-weight:500;color:var(--mut);letter-spacing:0;}'
            . '.ais-s-pricing__card--hot .ais-s-pricing__price em{color:#94a3b8;}'
            . '.ais-s-pricing__card ul{list-style:none;margin:0 0 32px;padding:0;display:grid;gap:13px;align-content:start;flex:1;}'
            . '.ais-s-pricing__card li{display:flex;gap:11px;align-items:flex-start;font-size:14.5px;color:var(--ink);font-weight:500;}'
            . '.ais-s-pricing__card--hot li{color:#e2e8f0;}'
            . '.ais-s-pricing__card li span{width:22px;height:22px;flex:none;border-radius:50%;background:#ecfdf5;color:#059669;display:inline-flex;align-items:center;justify-content:center;margin-top:1px;}'
            . '.ais-s-pricing__card--hot li span{background:rgba(234,88,12,.18);color:#fb923c;}'
            . '.ais-s-pricing__card li svg{width:12px;height:12px;}'
            . '.ais-s-pricing__btn{display:block;text-align:center;font-size:15px;font-weight:700;border-radius:14px;padding:15px;text-decoration:none;background:#f1f5f9;color:var(--ink);transition:all .18s ease;}'
            . '.ais-s-pricing__btn:hover{background:#e2e8f0;}'
            . '.ais-s-pricing__btn--hot{background:#ea580c;color:#fff;}'
            . '.ais-s-pricing__btn--hot:hover{background:#c2410c;}'
            . '@media(min-width:901px){@supports(grid-template-rows:subgrid){.ais-s-pricing__card{display:grid;grid-template-rows:subgrid;grid-row:span 5;row-gap:0}.ais-s-pricing__for{min-height:0}.ais-s-pricing__card ul{flex:none}}}'
            . '@media(max-width:900px){.ais-s-pricing{padding:76px 0;}.ais-s-pricing__grid{grid-template-columns:1fr;max-width:26rem;margin:0 auto;}.ais-s-pricing__for{min-height:0;}.ais-s-pricing__card--hot{transform:none;}.ais-s-pricing__card--hot:hover{transform:translateY(-6px);}}';

        return array( 'html' => $html, 'css' => $css );
    }

    private static function section_faq() {
        $faqs = array(
            array( 'How long does a job take?', 'Most jobs are finished within two weeks of the first call. Small ones can be ready in days. Replace this with your own timing.' ),
            array( 'How much will it cost?', 'You get a clear written price before any work starts. Replace this with how you charge.' ),
            array( 'Which areas do you cover?', 'List the towns or areas you serve here, and say what happens outside them.' ),
            array( 'What happens after the job?', 'We check back with you and fix anything that was missed. Replace this with your own aftercare.' ),
            array( 'Can you help with urgent work?', 'Call us and we will tell you the earliest time we can come. Replace this with your own answer.' ),
        );
        $items = '';
        foreach ( $faqs as $i => $f ) {
            $items .= '<details class="ais-s-faq__item"' . ( 0 === $i ? ' open' : '' ) . '>'
                . '<summary><span>' . esc_html( $f[0] ) . '</span><span class="ais-s-faq__plus">' . self::ic( 'plus' ) . '</span></summary>'
                . '<div class="ais-s-faq__answer"><p>' . esc_html( $f[1] ) . '</p></div>'
                . '</details>';
        }
        $html = '<section class="ais-s-faq" data-ais-section="faq">'
            . '<div class="ais-s-faq__inner">'
            . '<div class="ais-s-faq__side"><p class="ais-s-faq__eyebrow">FAQ</p>'
            . '<h2>Questions, answered</h2>'
            . '<p>The questions people usually ask first. Something else on your mind?</p>'
            . '<a href="#">Talk to us ' . self::ic( 'arrow' ) . '</a></div>'
            . '<div class="ais-s-faq__list">' . $items . '</div>'
            . '</div>'
            . '</section>';

        $css = '.ais-s-faq{--ink:#0f172a;--mut:#526179;background:#fff;padding:104px 0;}'
            . '.ais-s-faq__inner{max-width:1120px;margin:0 auto;padding:0 24px;display:grid;grid-template-columns:.85fr 1.15fr;gap:72px;align-items:start;}'
            . '.ais-s-faq__side{position:sticky;top:32px;}'
            . '.ais-s-faq__eyebrow{font-size:12.5px;font-weight:800;letter-spacing:.18em;text-transform:uppercase;color:#ea580c;margin:0 0 14px;}'
            . '.ais-s-faq h2{font-size:clamp(30px,3.4vw,42px);letter-spacing:-.025em;color:var(--ink);margin:0 0 16px;font-weight:800;}'
            . '.ais-s-faq__side p{font-size:16px;line-height:1.65;color:var(--mut);margin:0 0 22px;}'
            . '.ais-s-faq__side a{display:inline-flex;align-items:center;gap:8px;font-size:15px;font-weight:700;color:#ea580c;text-decoration:none;}'
            . '.ais-s-faq__side a svg{width:17px;height:17px;}'
            . '.ais-s-faq__item{border:1px solid #e8eef5;border-radius:16px;margin-bottom:14px;background:#fff;transition:border-color .2s ease,box-shadow .2s ease;overflow:hidden;}'
            . '.ais-s-faq__item[open]{border-color:#fed7aa;box-shadow:0 16px 34px -20px rgba(234,88,12,.25);}'
            . '.ais-s-faq__item summary{list-style:none;display:flex;align-items:center;justify-content:space-between;gap:16px;padding:21px 24px;cursor:pointer;font-size:16.5px;font-weight:700;color:var(--ink);}'
            . '.ais-s-faq__item summary::-webkit-details-marker{display:none;}'
            . '.ais-s-faq__plus{width:32px;height:32px;flex:none;border-radius:50%;background:#f1f5f9;color:var(--ink);display:inline-flex;align-items:center;justify-content:center;transition:all .25s ease;}'
            . '.ais-s-faq__plus svg{width:15px;height:15px;}'
            . '.ais-s-faq__item[open] .ais-s-faq__plus{background:#ea580c;color:#fff;transform:rotate(45deg);}'
            . '.ais-s-faq__answer{padding:0 24px;}'
            . '.ais-s-faq__answer p{font-size:15.5px;line-height:1.7;color:var(--mut);margin:0;padding:0 0 24px;}'
            . '@media(max-width:900px){.ais-s-faq{padding:76px 0;}.ais-s-faq__inner{grid-template-columns:1fr;gap:40px;}.ais-s-faq__side{position:static;}}';

        return array( 'html' => $html, 'css' => $css );
    }

    private static function section_cta() {
        $html = '<section class="ais-s-cta" data-ais-section="cta">'
            . '<div class="ais-s-cta__inner">'
            . '<div class="ais-s-cta__panel">'
            . '<p class="ais-s-cta__eyebrow">Limited offer</p>'
            . '<h2>Ready to get started?</h2>'
            . '<p>Tell us what you need and we will get back to you today.</p>'
            . '<div class="ais-s-cta__btns">'
            . '<a class="ais-s-cta__btn ais-s-cta__btn--light" href="#">Get in touch</a>'
            . '<a class="ais-s-cta__btn ais-s-cta__btn--outline" href="#">Call us</a>'
            . '</div>'
            . '<p class="ais-s-cta__micro">No obligation &middot; Honest advice &middot; Quick reply</p>'
            . '</div>'
            . '</div>'
            . '</section>';

        $css = '.ais-s-cta{background:#fff;padding:104px 0;}'
            . '.ais-s-cta__inner{max-width:1200px;margin:0 auto;padding:0 24px;}'
            . '.ais-s-cta__panel{position:relative;overflow:hidden;border-radius:30px;background:linear-gradient(120deg,#c2410c,#ea580c 55%,#f59e0b);padding:88px 32px;text-align:center;}'
            . '.ais-s-cta__panel::before{content:"";position:absolute;inset:0;background:radial-gradient(600px 300px at 15% 20%,rgba(255,255,255,.22),transparent 60%),radial-gradient(500px 260px at 85% 85%,rgba(0,0,0,.18),transparent 60%);pointer-events:none;}'
            . '.ais-s-cta__panel > *{position:relative;}'
            . '.ais-s-cta__eyebrow{display:inline-block;font-size:12px;font-weight:800;letter-spacing:.2em;text-transform:uppercase;color:#fff;background:rgba(255,255,255,.18);border:1px solid rgba(255,255,255,.3);border-radius:999px;padding:8px 18px;margin:0 0 22px;}'
            . '.ais-s-cta h2{font-size:clamp(32px,4vw,52px);line-height:1.08;letter-spacing:-.03em;color:#fff;margin:0 auto 16px;max-width:20ch;font-weight:800;}'
            . '.ais-s-cta__panel > p{font-size:17.5px;color:rgba(255,255,255,.88);margin:0 auto 34px;max-width:34rem;line-height:1.6;}'
            . '.ais-s-cta__btns{display:flex;gap:14px;justify-content:center;flex-wrap:wrap;margin-bottom:20px;}'
            . '.ais-s-cta__btn{display:inline-flex;font-size:15.5px;font-weight:700;border-radius:14px;padding:15px 30px;text-decoration:none;transition:transform .18s ease;}'
            . '.ais-s-cta__btn--light{background:#fff;color:#9a3412;}'
            . '.ais-s-cta__btn--light:hover{transform:translateY(-2px);box-shadow:0 16px 30px -12px rgba(0,0,0,.35);}'
            . '.ais-s-cta__btn--outline{border:1.5px solid rgba(255,255,255,.65);color:#fff;}'
            . '.ais-s-cta__btn--outline:hover{background:rgba(255,255,255,.12);transform:translateY(-2px);}'
            . '.ais-s-cta__micro{font-size:13px;color:rgba(255,255,255,.75);margin:0;}'
            . '@media(max-width:640px){.ais-s-cta{padding:72px 0;}.ais-s-cta__panel{padding:64px 24px;border-radius:24px;}}';

        return array( 'html' => $html, 'css' => $css );
    }

    private static function section_contact() {
        $infos = array(
            array( 'phone', 'Call us', '+1 (000) 000-0000' ),
            array( 'mail', 'Email us', 'hello@example.com' ),
            array( 'pin', 'Visit us', '12 Main Street, Suite 400' ),
        );
        $infos_html = '';
        foreach ( $infos as $in ) {
            $infos_html .= '<div class="ais-s-contact__info"><span>' . self::ic( $in[0] ) . '</span><div><strong>' . esc_html( $in[1] ) . '</strong><p>' . esc_html( $in[2] ) . '</p></div></div>';
        }
        $html = '<section class="ais-s-contact" data-ais-section="contact">'
            . '<div class="ais-s-contact__inner">'
            . '<div class="ais-s-contact__copy">'
            . '<p class="ais-s-contact__eyebrow">Contact</p>'
            . '<h2>Let us talk about your project</h2>'
            . '<p>Tell us what you are trying to build. We reply within one business day with honest advice and a fixed quote.</p>'
            . '<div class="ais-s-contact__infos">' . $infos_html . '</div>'
            . '<div class="ais-s-contact__hours"><span>' . self::ic( 'clock' ) . '</span><p><strong>Open hours:</strong> Mon - Fri, 9:00 - 18:00</p></div>'
            . '</div>'
            . '<div class="ais-s-contact__formwrap">'
            . '<form class="ais-s-contact__form" data-ais-form-id="contact">'
            . '<h3>Send us a message</h3>'
            . '<div class="ais-s-contact__row"><label>Your name<input type="text" name="ais_name" placeholder="Jane Smith" required></label>'
            . '<label>Email address<input type="email" name="ais_email" placeholder="jane@company.com" required></label></div>'
            . '<label>What do you need?<input type="text" name="ais_subject" placeholder="A new website for my business"></label>'
            . '<label>Project details<textarea name="ais_message" rows="4" placeholder="Tell us about your goals, timeline and budget..." required></textarea></label>'
            . '<button type="submit">Send message ' . self::ic( 'arrow' ) . '</button>'
            . '<p class="ais-s-contact__note">We never share your details. Read our privacy policy.</p>'
            . '</form>'
            . '</div>'
            . '</div>'
            . '</section>';

        $css = '.ais-s-contact{--ink:#0f172a;--mut:#526179;background:#fbfdff;padding:104px 0;}'
            . '.ais-s-contact__inner{max-width:1200px;margin:0 auto;padding:0 24px;display:grid;grid-template-columns:1fr 1fr;gap:72px;align-items:start;}'
            . '.ais-s-contact__eyebrow{font-size:12.5px;font-weight:800;letter-spacing:.18em;text-transform:uppercase;color:#ea580c;margin:0 0 14px;}'
            . '.ais-s-contact h2{font-size:clamp(30px,3.4vw,44px);line-height:1.12;letter-spacing:-.025em;color:var(--ink);margin:0 0 18px;font-weight:800;}'
            . '.ais-s-contact__copy > p{font-size:16.5px;line-height:1.7;color:var(--mut);margin:0 0 32px;}'
            . '.ais-s-contact__infos{display:grid;gap:16px;margin-bottom:28px;}'
            . '.ais-s-contact__info{display:flex;gap:16px;align-items:center;background:#fff;border:1px solid #e8eef5;border-radius:16px;padding:18px 20px;transition:transform .18s ease,box-shadow .18s ease;}'
            . '.ais-s-contact__info:hover{transform:translateX(6px);box-shadow:0 16px 34px -20px rgba(15,23,42,.2);}'
            . '.ais-s-contact__info > span{width:48px;height:48px;flex:none;border-radius:14px;background:#fff7ed;color:#ea580c;display:inline-flex;align-items:center;justify-content:center;}'
            . '.ais-s-contact__info > span svg{width:22px;height:22px;}'
            . '.ais-s-contact__info strong{display:block;font-size:13px;text-transform:uppercase;letter-spacing:.1em;color:#94a3b8;margin-bottom:3px;}'
            . '.ais-s-contact__info p{margin:0;font-size:16px;font-weight:700;color:var(--ink);}'
            . '.ais-s-contact__hours{display:flex;gap:10px;align-items:center;font-size:14.5px;color:var(--mut);}'
            . '.ais-s-contact__hours span{color:#059669;display:inline-flex;}'
            . '.ais-s-contact__hours svg{width:18px;height:18px;}'
            . '.ais-s-contact__hours p{margin:0;}'
            . '.ais-s-contact__formwrap{position:sticky;top:32px;}'
            . '.ais-s-contact__form{background:#fff;border:1px solid #e8eef5;border-radius:24px;padding:40px 36px;box-shadow:0 30px 60px -30px rgba(15,23,42,.22);}'
            . '.ais-s-contact__form h3{font-size:22px;color:var(--ink);margin:0 0 24px;letter-spacing:-.02em;}'
            . '.ais-s-contact__row{display:grid;grid-template-columns:1fr 1fr;gap:16px;}'
            . '.ais-s-contact__form label{display:block;font-size:13.5px;font-weight:700;color:var(--ink);margin-bottom:16px;}'
            . '.ais-s-contact__form input,.ais-s-contact__form textarea{width:100%;box-sizing:border-box;margin-top:8px;font-size:15px;color:var(--ink);border:1.5px solid #e2e8f0;border-radius:12px;padding:13px 15px;background:#fbfdff;font-family:inherit;transition:border-color .18s ease,box-shadow .18s ease;}'
            . '.ais-s-contact__form input:focus,.ais-s-contact__form textarea:focus{outline:none;border-color:#ea580c;box-shadow:0 0 0 4px rgba(234,88,12,.12);background:#fff;}'
            . '.ais-s-contact__form textarea{resize:vertical;}'
            . '.ais-s-contact__form button{display:inline-flex;align-items:center;gap:10px;width:100%;justify-content:center;font-size:15.5px;font-weight:700;color:#fff;background:#ea580c;border:0;border-radius:14px;padding:16px;cursor:pointer;transition:transform .18s ease,background .18s ease;}'
            . '.ais-s-contact__form button:hover{background:#c2410c;transform:translateY(-2px);}'
            . '.ais-s-contact__form button svg{width:18px;height:18px;}'
            . '.ais-s-contact__note{font-size:12.5px;color:#94a3b8;text-align:center;margin:14px 0 0;}'
            . '@media(max-width:960px){.ais-s-contact{padding:76px 0;}.ais-s-contact__inner{grid-template-columns:1fr;gap:48px;}.ais-s-contact__formwrap{position:static;}}'
            . '@media(max-width:560px){.ais-s-contact__row{grid-template-columns:1fr;}.ais-s-contact__form{padding:30px 24px;}}';

        return array( 'html' => $html, 'css' => $css );
    }

    /* ======================================================================
       HEROES - batch 2 (v7.0.0)
       ====================================================================== */

    private static function section_hero_video() {
        $play = self::ic( 'play' );
        $html = '<section class="ais-s-hero-video" data-ais-section="hero-video">'
            . '<div class="ais-s-hero-video__bg" aria-hidden="true"></div>'
            . '<div class="ais-s-hero-video__overlay" aria-hidden="true"></div>'
            . '<div class="ais-s-hero-video__inner">'
            . '<span class="ais-s-hero-video__pill">Watch the film</span>'
            . '<h1>Show what you do.<br>Make it easy to call.</h1>'
            . '<p class="ais-s-hero-video__sub">Add a short line about your business here and upload your own video behind it.</p>'
            . '<div class="ais-s-hero-video__ctas">'
            . '<a class="ais-s-hero-video__btn ais-s-hero-video__btn--solid" href="#">Get in touch</a>'
            . '<a class="ais-s-hero-video__btn ais-s-hero-video__btn--ghost" href="#"><span class="ais-s-hero-video__play">' . $play . '</span>Play video</a>'
            . '</div>'
            . '</div>'
            . '<a class="ais-s-hero-video__scroll" href="#" aria-label="Scroll down"><span></span></a>'
            . '</section>';

        $css = '.ais-s-hero-video{position:relative;min-height:92vh;display:flex;align-items:center;justify-content:center;overflow:hidden;background:#0b0f1a;}'
            . '.ais-s-hero-video__bg{position:absolute;inset:0;background:radial-gradient(1000px 520px at 20% 15%,rgba(234,88,12,.35),transparent 60%),radial-gradient(900px 500px at 85% 80%,rgba(14,165,233,.28),transparent 60%),linear-gradient(135deg,#1e1b4b,#0f172a 55%,#431407);}'
            . '.ais-s-hero-video__bg::after{content:"";position:absolute;inset:0;background:repeating-linear-gradient(115deg,transparent 0 46px,rgba(255,255,255,.025) 46px 48px);}'
            . '.ais-s-hero-video__overlay{position:absolute;inset:0;background:linear-gradient(180deg,rgba(5,8,18,.55),rgba(5,8,18,.35) 45%,rgba(5,8,18,.75));}'
            . '.ais-s-hero-video__inner{position:relative;z-index:2;text-align:center;max-width:880px;padding:120px 24px;}'
            . '.ais-s-hero-video__pill{display:inline-block;font-size:12px;font-weight:800;letter-spacing:.22em;text-transform:uppercase;color:#fdba74;border:1px solid rgba(253,186,116,.4);border-radius:999px;padding:9px 20px;margin-bottom:28px;background:rgba(234,88,12,.12);}'
            . '.ais-s-hero-video h1{font-size:clamp(42px,6.4vw,84px);line-height:1.02;letter-spacing:-.035em;color:#fff;margin:0 0 24px;font-weight:800;}'
            . '.ais-s-hero-video__sub{font-size:clamp(16px,2vw,20px);line-height:1.65;color:#cbd5e1;margin:0 auto 40px;max-width:36rem;}'
            . '.ais-s-hero-video__ctas{display:flex;gap:14px;justify-content:center;flex-wrap:wrap;}'
            . '.ais-s-hero-video__btn{display:inline-flex;align-items:center;gap:10px;font-size:16px;font-weight:700;border-radius:999px;padding:16px 34px;text-decoration:none;transition:transform .2s ease,box-shadow .2s ease;}'
            . '.ais-s-hero-video__btn--solid{background:#ea580c;color:#fff;box-shadow:0 16px 40px -12px rgba(234,88,12,.7);}'
            . '.ais-s-hero-video__btn--solid:hover{transform:translateY(-3px);box-shadow:0 22px 48px -12px rgba(234,88,12,.8);}'
            . '.ais-s-hero-video__btn--ghost{color:#fff;border:1px solid rgba(255,255,255,.3);background:rgba(255,255,255,.06);backdrop-filter:blur(8px);}'
            . '.ais-s-hero-video__btn--ghost:hover{border-color:rgba(255,255,255,.6);transform:translateY(-3px);}'
            . '.ais-s-hero-video__play{display:inline-flex;width:30px;height:30px;border-radius:50%;background:#fff;color:#0f172a;align-items:center;justify-content:center;}'
            . '.ais-s-hero-video__play svg{width:13px;height:13px;margin-left:2px;}'
            . '.ais-s-hero-video__scroll{position:absolute;bottom:28px;left:50%;transform:translateX(-50%);z-index:2;width:26px;height:44px;border:2px solid rgba(255,255,255,.4);border-radius:999px;display:flex;justify-content:center;padding-top:8px;}'
            . '.ais-s-hero-video__scroll span{width:4px;height:9px;border-radius:4px;background:#fdba74;animation:ais-sv-scroll 1.8s ease-in-out infinite;}'
            . '@keyframes ais-sv-scroll{0%{transform:translateY(0);opacity:1;}70%{transform:translateY(14px);opacity:0;}100%{opacity:0;}}'
            . '@media(max-width:640px){.ais-s-hero-video__inner{padding:96px 20px;}.ais-s-hero-video__btn{width:100%;justify-content:center;}}';

        return array( 'html' => $html, 'css' => $css );
    }

    private static function section_hero_minimal() {
        $arrow = self::ic( 'arrow' );
        $html = '<section class="ais-s-hero-minimal" data-ais-section="hero-minimal">'
            . '<div class="ais-s-hero-minimal__inner">'
            . '<p class="ais-s-hero-minimal__eyebrow">Welcome</p>'
            . '<h1>Say it <em>simply.</em></h1>'
            . '<p class="ais-s-hero-minimal__sub">Add two short lines about what you do and who it is for. Replace this text with your own.</p>'
            . '<a class="ais-s-hero-minimal__btn" href="#">Learn more' . $arrow . '</a>'
            . '</div>'
            . '</section>';

        $css = '.ais-s-hero-minimal{background:#faf9f7;padding:150px 0 140px;text-align:center;}'
            . '.ais-s-hero-minimal__inner{max-width:760px;margin:0 auto;padding:0 24px;}'
            . '.ais-s-hero-minimal__eyebrow{font-size:12.5px;font-weight:700;letter-spacing:.28em;text-transform:uppercase;color:#a8a29e;margin:0 0 30px;}'
            . '.ais-s-hero-minimal h1{font-family:Georgia,"Times New Roman",serif;font-size:clamp(52px,8vw,104px);line-height:1.02;letter-spacing:-.02em;color:#1c1917;margin:0 0 28px;font-weight:400;}'
            . '.ais-s-hero-minimal h1 em{font-style:italic;color:#b45309;}'
            . '.ais-s-hero-minimal__sub{font-size:19px;line-height:1.7;color:#78716c;margin:0 auto 44px;max-width:30rem;}'
            . '.ais-s-hero-minimal__btn{display:inline-flex;align-items:center;gap:12px;font-size:16px;font-weight:600;color:#1c1917;text-decoration:none;border-bottom:2px solid #b45309;padding-bottom:6px;transition:gap .2s ease,color .2s ease;}'
            . '.ais-s-hero-minimal__btn:hover{color:#b45309;gap:18px;}'
            . '.ais-s-hero-minimal__btn svg{width:20px;height:20px;}'
            . '@media(max-width:640px){.ais-s-hero-minimal{padding:104px 0 96px;}}';

        return array( 'html' => $html, 'css' => $css );
    }

    private static function section_hero_lead_form() {
        $check = self::ic( 'check' );
        $html = '<section class="ais-s-hero-lead" data-ais-section="hero-lead-form">'
            . '<div class="ais-s-hero-lead__inner">'
            . '<div class="ais-s-hero-lead__copy">'
            . '<span class="ais-s-hero-lead__pill">Free first consultation</span>'
            . '<h1>Tell us what you need and we will call you back</h1>'
            . '<p class="ais-s-hero-lead__sub">Leave your details and we will reply with honest advice and a clear price.</p>'
            . '<ul class="ais-s-hero-lead__points">'
            . '<li>' . $check . 'A clear written price</li>'
            . '<li>' . $check . 'Honest advice with no pressure</li>'
            . '<li>' . $check . 'A reply within one working day</li>'
            . '</ul>'
            . '</div>'
            . '<div class="ais-s-hero-lead__cardwrap">'
            . '<form class="ais-s-hero-lead__form" data-ais-form-id="lead">'
            . '<h2>Request a call back</h2>'
            . '<p>We reply within one business day.</p>'
            . '<label>Your name<input type="text" name="ais_name" placeholder="Jane Smith" required></label>'
            . '<label>Email<input type="email" name="ais_email" placeholder="you@example.com" required></label>'
            . '<label>Phone (optional)<input type="tel" name="ais_phone" placeholder="Your number"></label>'
            . '<button type="submit">Send request</button>'
            . '<small>We never share your details.</small>'
            . '</form>'
            . '</div>'
            . '</div>'
            . '</section>';

        $css = '.ais-s-hero-lead{background:linear-gradient(135deg,#0f172a 0%,#1e293b 60%,#0f172a 100%);padding:110px 0;overflow:hidden;}'
            . '.ais-s-hero-lead__inner{max-width:1180px;margin:0 auto;padding:0 24px;display:grid;grid-template-columns:1.05fr .95fr;gap:72px;align-items:center;}'
            . '.ais-s-hero-lead__pill{display:inline-block;font-size:12.5px;font-weight:800;letter-spacing:.14em;text-transform:uppercase;color:#5eead4;background:rgba(94,234,212,.1);border:1px solid rgba(94,234,212,.3);border-radius:999px;padding:8px 18px;margin-bottom:24px;}'
            . '.ais-s-hero-lead h1{font-size:clamp(36px,4.4vw,58px);line-height:1.06;letter-spacing:-.03em;color:#fff;margin:0 0 20px;font-weight:800;}'
            . '.ais-s-hero-lead__sub{font-size:18px;line-height:1.65;color:#94a3b8;margin:0 0 30px;}'
            . '.ais-s-hero-lead__points{list-style:none;margin:0;padding:0;display:grid;gap:14px;}'
            . '.ais-s-hero-lead__points li{display:flex;align-items:center;gap:12px;font-size:15.5px;color:#e2e8f0;font-weight:500;}'
            . '.ais-s-hero-lead__points svg{width:20px;height:20px;color:#5eead4;flex:none;}'
            . '.ais-s-hero-lead__form{background:#fff;border-radius:22px;padding:40px 36px;box-shadow:0 32px 80px -20px rgba(0,0,0,.5);}'
            . '.ais-s-hero-lead__form h2{font-size:26px;letter-spacing:-.02em;color:#0f172a;margin:0 0 6px;font-weight:800;}'
            . '.ais-s-hero-lead__form p{font-size:14.5px;color:#64748b;margin:0 0 26px;}'
            . '.ais-s-hero-lead__form label{display:block;font-size:13.5px;font-weight:700;color:#334155;margin-bottom:16px;}'
            . '.ais-s-hero-lead__form input{display:block;width:100%;box-sizing:border-box;margin-top:7px;font-size:15.5px;font-family:inherit;border:1.5px solid #e2e8f0;border-radius:12px;padding:13px 15px;background:#f8fafc;color:#0f172a;}'
            . '.ais-s-hero-lead__form input:focus{outline:none;border-color:#0d9488;box-shadow:0 0 0 4px rgba(13,148,136,.12);background:#fff;}'
            . '.ais-s-hero-lead__form button{width:100%;font-size:16px;font-weight:800;color:#fff;background:#0d9488;border:0;border-radius:12px;padding:16px;cursor:pointer;margin-top:6px;transition:background .18s ease,transform .18s ease;}'
            . '.ais-s-hero-lead__form button:hover{background:#0f766e;transform:translateY(-2px);}'
            . '.ais-s-hero-lead__form small{display:block;text-align:center;font-size:12px;color:#94a3b8;margin-top:14px;}'
            . '@media(max-width:960px){.ais-s-hero-lead{padding:80px 0;}.ais-s-hero-lead__inner{grid-template-columns:1fr;gap:52px;}}'
            . '@media(max-width:480px){.ais-s-hero-lead__form{padding:30px 24px;}}';

        return array( 'html' => $html, 'css' => $css );
    }

    private static function section_hero_app() {
        $star = self::ic( 'star' );
        $html = '<section class="ais-s-hero-app" data-ais-section="hero-app">'
            . '<div class="ais-s-hero-app__inner">'
            . '<div class="ais-s-hero-app__copy">'
            . '<div class="ais-s-hero-app__stars">' . $star . $star . $star . $star . $star . '<span>4.9 average rating</span></div>'
            . '<h1>Your money,<br>beautifully organized.</h1>'
            . '<p class="ais-s-hero-app__sub">Track spending, save smarter and hit your goals with the finance app that feels like a breeze to use.</p>'
            . '<div class="ais-s-hero-app__badges">'
            . '<a class="ais-s-hero-app__badge" href="#"><span class="ais-s-hero-app__badge-top">Download on the</span><span class="ais-s-hero-app__badge-bottom">App Store</span></a>'
            . '<a class="ais-s-hero-app__badge" href="#"><span class="ais-s-hero-app__badge-top">Get it on</span><span class="ais-s-hero-app__badge-bottom">Google Play</span></a>'
            . '</div>'
            . '</div>'
            . '<div class="ais-s-hero-app__phonewrap">'
            . '<div class="ais-s-hero-app__phone">'
            . '<div class="ais-s-hero-app__notch"></div>'
            . '<div class="ais-s-hero-app__screen">'
            . '<p class="ais-s-hero-app__greet">Good morning</p>'
            . '<p class="ais-s-hero-app__balance">$12,480</p>'
            . '<div class="ais-s-hero-app__bar"><span style="width:72%"></span></div>'
            . '<div class="ais-s-hero-app__row"><span>Groceries</span><b>$320</b></div>'
            . '<div class="ais-s-hero-app__row"><span>Transport</span><b>$145</b></div>'
            . '<div class="ais-s-hero-app__row"><span>Savings</span><b class="ais-s-hero-app__up">+$800</b></div>'
            . '</div>'
            . '</div>'
            . '<div class="ais-s-hero-app__blob" aria-hidden="true"></div>'
            . '</div>'
            . '</div>'
            . '</section>';

        $css = '.ais-s-hero-app{background:#f0fdf4;padding:110px 0;overflow:hidden;}'
            . '.ais-s-hero-app__inner{max-width:1180px;margin:0 auto;padding:0 24px;display:grid;grid-template-columns:1fr 1fr;gap:64px;align-items:center;}'
            . '.ais-s-hero-app__stars{display:flex;align-items:center;gap:3px;color:#f59e0b;margin-bottom:22px;}'
            . '.ais-s-hero-app__stars svg{width:17px;height:17px;}'
            . '.ais-s-hero-app__stars span{font-size:13.5px;font-weight:700;color:#166534;margin-left:8px;}'
            . '.ais-s-hero-app h1{font-size:clamp(40px,5vw,66px);line-height:1.03;letter-spacing:-.035em;color:#052e16;margin:0 0 20px;font-weight:800;}'
            . '.ais-s-hero-app__sub{font-size:18px;line-height:1.65;color:#3f6212;margin:0 0 34px;max-width:28rem;}'
            . '.ais-s-hero-app__badges{display:flex;gap:12px;flex-wrap:wrap;}'
            . '.ais-s-hero-app__badge{display:block;text-decoration:none;background:#052e16;color:#fff;border-radius:14px;padding:11px 22px;transition:transform .18s ease;}'
            . '.ais-s-hero-app__badge:hover{transform:translateY(-3px);}'
            . '.ais-s-hero-app__badge-top{display:block;font-size:12px;letter-spacing:.08em;text-transform:uppercase;color:#a3e635;}'
            . '.ais-s-hero-app__badge-bottom{display:block;font-size:19px;font-weight:800;}'
            . '.ais-s-hero-app__phonewrap{position:relative;display:flex;justify-content:center;}'
            . '.ais-s-hero-app__blob{position:absolute;width:420px;height:420px;border-radius:50%;background:radial-gradient(circle,rgba(132,204,22,.35),transparent 65%);z-index:0;}'
            . '.ais-s-hero-app__phone{position:relative;z-index:1;width:270px;background:#052e16;border-radius:44px;padding:12px;box-shadow:0 40px 90px -20px rgba(5,46,22,.45);transform:rotate(-4deg);}'
            . '.ais-s-hero-app__notch{width:110px;height:26px;background:#052e16;border-radius:999px;margin:0 auto 8px;position:relative;z-index:2;}'
            . '.ais-s-hero-app__screen{background:#fff;border-radius:34px;padding:26px 20px;min-height:420px;}'
            . '.ais-s-hero-app__greet{font-size:13px;color:#65a30d;margin:0 0 4px;font-weight:600;}'
            . '.ais-s-hero-app__balance{font-size:38px;font-weight:800;color:#052e16;margin:0 0 16px;letter-spacing:-.02em;}'
            . '.ais-s-hero-app__bar{height:10px;background:#ecfccb;border-radius:99px;margin-bottom:22px;overflow:hidden;}'
            . '.ais-s-hero-app__bar span{display:block;height:100%;background:linear-gradient(90deg,#84cc16,#4d7c0f);border-radius:99px;}'
            . '.ais-s-hero-app__row{display:flex;justify-content:space-between;align-items:center;font-size:14px;color:#3f6212;padding:12px 4px;border-top:1px solid #f0fdf4;}'
            . '.ais-s-hero-app__row b{color:#052e16;}'
            . '.ais-s-hero-app__up{color:#4d7c0f !important;}'
            . '@media(max-width:960px){.ais-s-hero-app{padding:80px 0;}.ais-s-hero-app__inner{grid-template-columns:1fr;gap:56px;}.ais-s-hero-app__phone{transform:none;}}';

        return array( 'html' => $html, 'css' => $css );
    }

    /* ======================================================================
       TRUST - batch 2 (v7.0.0)
       ====================================================================== */

    private static function section_reviews_wall() {
        $star = self::ic( 'star' );
        $make = function( $name, $role, $text, $init, $bg ) use ( $star ) {
            return '<div class="ais-s-reviews-wall__card">'
                . '<div class="ais-s-reviews-wall__stars">' . $star . $star . $star . $star . $star . '</div>'
                . '<p>' . $text . '</p>'
                . '<div class="ais-s-reviews-wall__who"><span class="ais-s-reviews-wall__avatar" style="background:' . $bg . '">' . $init . '</span>'
                . '<div><strong>' . $name . '</strong><span>' . $role . '</span></div></div>'
                . '</div>';
        };
        $html = '<section class="ais-s-reviews-wall" data-ais-section="reviews-wall">'
            . '<div class="ais-s-reviews-wall__inner">'
            . '<div class="ais-s-reviews-wall__head">'
            . '<p class="ais-s-reviews-wall__eyebrow">Wall of love</p>'
            . '<h2>Kind words from customers</h2>'
            . '<p class="ais-s-reviews-wall__sub">Replace these samples with real reviews from your own customers.</p>'
            . '</div>'
            . '<div class="ais-s-reviews-wall__grid">'
            . $make( 'Customer name', 'Their town or business', 'Replace this with a real review from one of your customers.', 'SM', 'linear-gradient(135deg,#f97316,#c2410c)' )
            . $make( 'Second customer', 'Their town or business', 'Add a second customer review here, in their own words.', 'DR', 'linear-gradient(135deg,#0ea5e9,#0369a1)' )
            . $make( 'Third customer', 'Their town or business', 'A short review about one service works well in this card.', 'AT', 'linear-gradient(135deg,#8b5cf6,#5b21b6)' )
            . $make( 'Fourth customer', 'Their town or business', 'Quote a happy customer here. Keep it to a sentence or two.', 'BA', 'linear-gradient(135deg,#10b981,#047857)' )
            . $make( 'Fifth customer', 'Their town or business', 'Use this card for praise about how quickly you reply.', 'HK', 'linear-gradient(135deg,#ec4899,#be185d)' )
            . $make( 'Sixth customer', 'Their town or business', 'Use the last card for praise about the quality of your work.', 'UA', 'linear-gradient(135deg,#f59e0b,#b45309)' )
            . '</div>'
            . '</div>'
            . '</section>';

        $css = '.ais-s-reviews-wall{background:#fff;padding:104px 0;}'
            . '.ais-s-reviews-wall__inner{max-width:1200px;margin:0 auto;padding:0 24px;}'
            . '.ais-s-reviews-wall__head{text-align:center;max-width:640px;margin:0 auto 56px;}'
            . '.ais-s-reviews-wall__eyebrow{font-size:12.5px;font-weight:800;letter-spacing:.22em;text-transform:uppercase;color:#ea580c;margin:0 0 14px;}'
            . '.ais-s-reviews-wall h2{font-size:clamp(32px,4vw,48px);letter-spacing:-.03em;color:#0f172a;margin:0 0 14px;font-weight:800;}'
            . '.ais-s-reviews-wall__sub{font-size:17px;color:#64748b;margin:0;line-height:1.6;}'
            . '.ais-s-reviews-wall__grid{display:grid;grid-template-columns:repeat(3,1fr);gap:22px;}'
            . '.ais-s-reviews-wall__card{background:#f8fafc;border:1px solid #eef2f7;border-radius:20px;padding:30px 28px;display:flex;flex-direction:column;transition:transform .2s ease,box-shadow .2s ease;}'
            . '.ais-s-reviews-wall__card:hover{transform:translateY(-5px);box-shadow:0 20px 44px -18px rgba(15,23,42,.18);background:#fff;}'
            . '.ais-s-reviews-wall__stars{display:flex;gap:3px;color:#f59e0b;margin-bottom:16px;}'
            . '.ais-s-reviews-wall__stars svg{width:16px;height:16px;}'
            . '.ais-s-reviews-wall__card p{font-size:15.5px;line-height:1.65;color:#334155;margin:0 0 22px;flex:1;}'
            . '.ais-s-reviews-wall__who{display:flex;align-items:center;gap:12px;}'
            . '.ais-s-reviews-wall__avatar{width:44px;height:44px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;color:#fff;font-size:13px;font-weight:800;flex:none;}'
            . '.ais-s-reviews-wall__who strong{display:block;font-size:14.5px;color:#0f172a;}'
            . '.ais-s-reviews-wall__who span{font-size:13px;color:#94a3b8;}'
            . '@media(max-width:960px){.ais-s-reviews-wall__grid{grid-template-columns:repeat(2,1fr);}}'
            . '@media(max-width:640px){.ais-s-reviews-wall{padding:76px 0;}.ais-s-reviews-wall__grid{grid-template-columns:1fr;}}';

        return array( 'html' => $html, 'css' => $css );
    }

    private static function section_client_grid() {
        $names = array( 'CLIENT ONE', 'Client Two', 'CLIENT THREE', 'Client Four', 'CLIENT FIVE', 'Client Six', 'CLIENT SEVEN', 'Client Eight' );
        $cells = '';
        foreach ( $names as $n ) {
            $cells .= '<div class="ais-s-client-grid__cell"><span>' . $n . '</span></div>';
        }
        $html = '<section class="ais-s-client-grid" data-ais-section="client-grid">'
            . '<div class="ais-s-client-grid__inner">'
            . '<p class="ais-s-client-grid__eyebrow">Trusted by</p>'
            . '<div class="ais-s-client-grid__grid">' . $cells . '</div>'
            . '</div>'
            . '</section>';

        $css = '.ais-s-client-grid{background:#f8fafc;padding:88px 0;border-top:1px solid #eef2f7;border-bottom:1px solid #eef2f7;}'
            . '.ais-s-client-grid__inner{max-width:1120px;margin:0 auto;padding:0 24px;}'
            . '.ais-s-client-grid__eyebrow{text-align:center;font-size:12.5px;font-weight:800;letter-spacing:.24em;text-transform:uppercase;color:#94a3b8;margin:0 0 36px;}'
            . '.ais-s-client-grid__grid{display:grid;grid-template-columns:repeat(4,1fr);border:1px solid #e2e8f0;border-radius:18px;overflow:hidden;background:#fff;}'
            . '.ais-s-client-grid__cell{display:flex;align-items:center;justify-content:center;padding:38px 16px;border-right:1px solid #eef2f7;border-bottom:1px solid #eef2f7;transition:background .2s ease;}'
            . '.ais-s-client-grid__cell:nth-child(4n){border-right:0;}'
            . '.ais-s-client-grid__cell:nth-child(n+5){border-bottom:0;}'
            . '.ais-s-client-grid__cell span{font-size:19px;font-weight:800;letter-spacing:.06em;color:#b6c2d2;transition:color .2s ease,transform .2s ease;}'
            . '.ais-s-client-grid__cell:hover{background:#fff7ed;}'
            . '.ais-s-client-grid__cell:hover span{color:#ea580c;transform:scale(1.06);}'
            . '@media(max-width:760px){.ais-s-client-grid__grid{grid-template-columns:repeat(2,1fr);}.ais-s-client-grid__cell:nth-child(4n){border-right:1px solid #eef2f7;}.ais-s-client-grid__cell:nth-child(2n){border-right:0;}.ais-s-client-grid__cell:nth-child(n+5){border-bottom:1px solid #eef2f7;}.ais-s-client-grid__cell:nth-child(n+7){border-bottom:0;}}';

        return array( 'html' => $html, 'css' => $css );
    }

    private static function section_awards_strip() {
        $awards = array(
            array( 'Year', 'Award name', 'Awarding body' ),
            array( 'Year', 'Certification', 'Who issued it' ),
            array( 'Year', 'Membership', 'Trade association' ),
            array( 'Year', 'Recognition', 'Source' ),
        );
        $items = '';
        foreach ( $awards as $a ) {
            $items .= '<div class="ais-s-awards-strip__item">'
                . '<span class="ais-s-awards-strip__medal"><svg viewBox="0 0 20 20" fill="none"><circle cx="10" cy="8" r="5.5" stroke="currentColor" stroke-width="1.8"/><path d="M7.5 12.5L6 18l4-2.4L14 18l-1.5-5.5" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg></span>'
                . '<div><strong>' . $a[1] . '</strong><span>' . $a[2] . ' - ' . $a[0] . '</span></div>'
                . '</div>';
        }
        $html = '<section class="ais-s-awards-strip" data-ais-section="awards-strip">'
            . '<div class="ais-s-awards-strip__inner">' . $items . '</div>'
            . '</section>';

        $css = '.ais-s-awards-strip{background:#0f172a;padding:56px 0;}'
            . '.ais-s-awards-strip__inner{max-width:1200px;margin:0 auto;padding:0 24px;display:grid;grid-template-columns:repeat(4,1fr);gap:32px;}'
            . '.ais-s-awards-strip__item{display:flex;align-items:center;gap:16px;}'
            . '.ais-s-awards-strip__medal{width:56px;height:56px;flex:none;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;color:#fbbf24;background:rgba(251,191,36,.1);border:1px solid rgba(251,191,36,.3);}'
            . '.ais-s-awards-strip__medal svg{width:28px;height:28px;}'
            . '.ais-s-awards-strip__item strong{display:block;font-size:15.5px;color:#fff;font-weight:700;}'
            . '.ais-s-awards-strip__item span{font-size:13px;color:#64748b;}'
            . '@media(max-width:960px){.ais-s-awards-strip__inner{grid-template-columns:repeat(2,1fr);}}'
            . '@media(max-width:520px){.ais-s-awards-strip__inner{grid-template-columns:1fr;gap:24px;}}';

        return array( 'html' => $html, 'css' => $css );
    }

    /* ======================================================================
       CONTENT - batch 2 (v7.0.0)
       ====================================================================== */

    private static function section_bento_features() {
        $mk = function( $icon, $title, $text, $cls = '' ) {
            return '<div class="ais-s-bento__card ' . $cls . '">'
                . '<span class="ais-s-bento__icon">' . $icon . '</span>'
                . '<h3>' . $title . '</h3><p>' . $text . '</p></div>';
        };
        $html = '<section class="ais-s-bento" data-ais-section="bento-features">'
            . '<div class="ais-s-bento__inner">'
            . '<div class="ais-s-bento__head"><p class="ais-s-bento__eyebrow">Features</p>'
            . '<h2>Everything you need, nothing you don\'t</h2></div>'
            . '<div class="ais-s-bento__grid">'
            . $mk( self::ic( 'star' ), 'Clear advice', 'We listen first, then explain your options in plain words.', 'ais-s-bento__card--wide' )
            . $mk( self::ic( 'check' ), 'Fair prices', 'You know what it costs before any work starts.', 'ais-s-bento__card--tall' )
            . $mk( self::ic( 'arrow' ), 'Quick replies', 'Send a message and hear back from a real person.' )
            . $mk( self::ic( 'clock' ), 'Careful work', 'Every detail is checked before we call it done.' )
            . $mk( self::ic( 'play' ), 'Local team', 'People who know the area and turn up when they say they will.' )
            . '</div></div></section>';

        $css = '.ais-s-bento{background:#fff;padding:104px 0;}'
            . '.ais-s-bento__inner{max-width:1200px;margin:0 auto;padding:0 24px;}'
            . '.ais-s-bento__head{text-align:center;margin-bottom:56px;}'
            . '.ais-s-bento__eyebrow{font-size:12.5px;font-weight:800;letter-spacing:.22em;text-transform:uppercase;color:#7c3aed;margin:0 0 14px;}'
            . '.ais-s-bento h2{font-size:clamp(32px,4vw,48px);letter-spacing:-.03em;color:#0f172a;margin:0;font-weight:800;}'
            . '.ais-s-bento__grid{display:grid;grid-template-columns:repeat(3,1fr);grid-auto-rows:minmax(210px,auto);gap:20px;}'
            . '.ais-s-bento__card{background:#f8fafc;border:1px solid #eef2f7;border-radius:22px;padding:32px 30px;transition:transform .2s ease,box-shadow .2s ease,background .2s ease;}'
            . '.ais-s-bento__card:hover{transform:translateY(-5px);box-shadow:0 24px 48px -20px rgba(124,58,237,.22);background:#fff;}'
            . '.ais-s-bento__card--wide{grid-column:span 2;background:linear-gradient(135deg,#7c3aed,#4c1d95);border:0;}'
            . '.ais-s-bento__card--wide h3,.ais-s-bento__card--wide p{color:#fff !important;}'
            . '.ais-s-bento__card--wide .ais-s-bento__icon{background:rgba(255,255,255,.16);color:#fff;}'
            . '.ais-s-bento__card--tall{grid-row:span 2;}'
            . '.ais-s-bento__icon{width:52px;height:52px;border-radius:16px;display:inline-flex;align-items:center;justify-content:center;background:#ede9fe;color:#7c3aed;margin-bottom:20px;}'
            . '.ais-s-bento__icon svg{width:26px;height:26px;}'
            . '.ais-s-bento__card h3{font-size:20px;letter-spacing:-.02em;color:#0f172a;margin:0 0 10px;font-weight:800;}'
            . '.ais-s-bento__card p{font-size:15px;line-height:1.65;color:#64748b;margin:0;}'
            . '@media(max-width:900px){.ais-s-bento__grid{grid-template-columns:repeat(2,1fr);}.ais-s-bento__card--wide{grid-column:span 2;}.ais-s-bento__card--tall{grid-row:auto;}}'
            . '@media(max-width:600px){.ais-s-bento{padding:76px 0;}.ais-s-bento__grid{grid-template-columns:1fr;}.ais-s-bento__card--wide{grid-column:auto;}}';

        return array( 'html' => $html, 'css' => $css );
    }

    private static function section_gallery() {
        $imgs = '';
        $labels = array( 'Studio', 'Workspace', 'Team', 'Product', 'Office', 'Event' );
        $cols = array( array( 'e0e7ff', 'a5b4fc' ), array( 'fce7f3', 'f9a8d4' ), array( 'd1fae5', '6ee7b7' ), array( 'fef3c7', 'fcd34d' ), array( 'e0f2fe', '7dd3fc' ), array( 'ede9fe', 'c4b5fd' ) );
        foreach ( $labels as $i => $l ) {
            $imgs .= '<figure class="ais-s-gallery__item"><img src="' . esc_attr( self::ph( 640, 480, $l, $cols[ $i ][0], $cols[ $i ][1] ) ) . '" alt="' . esc_attr( $l ) . '">'
                . '<figcaption>' . $l . '</figcaption></figure>';
        }
        $html = '<section class="ais-s-gallery" data-ais-section="gallery">'
            . '<div class="ais-s-gallery__inner">'
            . '<div class="ais-s-gallery__head"><h2>From the studio</h2><p>A glimpse behind the scenes.</p></div>'
            . '<div class="ais-s-gallery__grid">' . $imgs . '</div>'
            . '</div></section>';

        $css = '.ais-s-gallery{background:#fff;padding:104px 0;}'
            . '.ais-s-gallery__inner{max-width:1200px;margin:0 auto;padding:0 24px;}'
            . '.ais-s-gallery__head{text-align:center;margin-bottom:52px;}'
            . '.ais-s-gallery h2{font-size:clamp(32px,4vw,46px);letter-spacing:-.03em;color:#0f172a;margin:0 0 10px;font-weight:800;}'
            . '.ais-s-gallery__head p{font-size:16.5px;color:#64748b;margin:0;}'
            . '.ais-s-gallery__grid{display:grid;grid-template-columns:repeat(3,1fr);gap:18px;}'
            . '.ais-s-gallery__item{position:relative;margin:0;border-radius:18px;overflow:hidden;cursor:pointer;}'
            . '.ais-s-gallery__item img{display:block;width:100%;height:260px;object-fit:cover;transition:transform .45s ease;}'
            . '.ais-s-gallery__item:hover img{transform:scale(1.07);}'
            . '.ais-s-gallery__item figcaption{position:absolute;left:0;right:0;bottom:0;padding:44px 20px 18px;font-size:15px;font-weight:700;color:#fff;background:linear-gradient(transparent,rgba(0,0,0,.65));opacity:0;transform:translateY(10px);transition:opacity .3s ease,transform .3s ease;}'
            . '.ais-s-gallery__item:hover figcaption{opacity:1;transform:none;}'
            . '@media(max-width:900px){.ais-s-gallery__grid{grid-template-columns:repeat(2,1fr);}}'
            . '@media(max-width:600px){.ais-s-gallery{padding:76px 0;}.ais-s-gallery__grid{grid-template-columns:1fr;}.ais-s-gallery__item img{height:230px;}}';

        return array( 'html' => $html, 'css' => $css );
    }

    private static function section_tabs() {
        $html = '<section class="ais-s-ptabs" data-ais-section="tabs">'
            . '<div class="ais-s-ptabs__inner">'
            . '<div class="ais-s-ptabs__head"><h2>How we help, in three parts</h2></div>'
            . '<div class="ais-s-ptabs__wrap">'
            . '<input type="radio" name="ais-s-ptabs" id="ais-s-ptab-1" checked>'
            . '<input type="radio" name="ais-s-ptabs" id="ais-s-ptab-2">'
            . '<input type="radio" name="ais-s-ptabs" id="ais-s-ptab-3">'
            . '<div class="ais-s-ptabs__labels">'
            . '<label for="ais-s-ptab-1">Plan</label>'
            . '<label for="ais-s-ptab-2">Work</label>'
            . '<label for="ais-s-ptab-3">Follow up</label>'
            . '</div>'
            . '<div class="ais-s-ptabs__panels">'
            . '<div class="ais-s-ptabs__panel"><h3>We plan it with you</h3><p>Tell us what you need. We explain the options and give you a clear price.</p></div>'
            . '<div class="ais-s-ptabs__panel"><h3>We do the work</h3><p>Careful, tidy work by people who do this every day.</p></div>'
            . '<div class="ais-s-ptabs__panel"><h3>We check back</h3><p>After the job we make sure you are happy and fix anything that was missed.</p></div>'
            . '</div>'
            . '</div>'
            . '</div></section>';

        $css = '.ais-s-ptabs{background:#f8fafc;padding:104px 0;}'
            . '.ais-s-ptabs__inner{max-width:860px;margin:0 auto;padding:0 24px;}'
            . '.ais-s-ptabs__head{text-align:center;margin-bottom:44px;}'
            . '.ais-s-ptabs h2{font-size:clamp(30px,3.8vw,44px);letter-spacing:-.03em;color:#0f172a;margin:0;font-weight:800;}'
            . '.ais-s-ptabs__wrap{position:relative;}.ais-s-ptabs__wrap>input{position:absolute;opacity:0;width:1px;height:1px;pointer-events:none;}'
            . '.ais-s-ptabs__labels{display:flex;gap:8px;justify-content:center;background:#fff;border:1px solid #e2e8f0;border-radius:999px;padding:8px;margin-bottom:36px;}'
            . '.ais-s-ptabs__labels label{flex:1;text-align:center;font-size:15px;font-weight:700;color:#64748b;border-radius:999px;padding:13px 10px;cursor:pointer;transition:all .2s ease;}'
            . '.ais-s-ptabs__labels label:hover{color:#0f172a;}'
            . '.ais-s-ptabs__panel{display:none;background:#fff;border:1px solid #eef2f7;border-radius:22px;padding:44px 42px;text-align:center;animation:ais-s-ptabs-in .35s ease;}'
            . '.ais-s-ptabs__panel h3{font-size:24px;letter-spacing:-.02em;color:#0f172a;margin:0 0 12px;font-weight:800;}'
            . '.ais-s-ptabs__panel p{font-size:16.5px;line-height:1.7;color:#64748b;margin:0;max-width:36rem;margin-left:auto;margin-right:auto;}'
            . '@keyframes ais-s-ptabs-in{from{opacity:0;transform:translateY(10px);}to{opacity:1;transform:none;}}'
            . '.ais-s-ptabs__wrap>input:nth-of-type(1):checked~.ais-s-ptabs__labels label:nth-child(1),.ais-s-ptabs__wrap>input:nth-of-type(2):checked~.ais-s-ptabs__labels label:nth-child(2),.ais-s-ptabs__wrap>input:nth-of-type(3):checked~.ais-s-ptabs__labels label:nth-child(3),.ais-s-ptabs__wrap>input:nth-of-type(4):checked~.ais-s-ptabs__labels label:nth-child(4),.ais-s-ptabs__wrap>input:nth-of-type(5):checked~.ais-s-ptabs__labels label:nth-child(5),.ais-s-ptabs__wrap>input:nth-of-type(6):checked~.ais-s-ptabs__labels label:nth-child(6),.ais-s-ptabs__wrap>input:nth-of-type(7):checked~.ais-s-ptabs__labels label:nth-child(7),.ais-s-ptabs__wrap>input:nth-of-type(8):checked~.ais-s-ptabs__labels label:nth-child(8){background:#0f172a;color:#fff;}'
            . '.ais-s-ptabs__wrap>input:nth-of-type(1):focus-visible~.ais-s-ptabs__labels label:nth-child(1),.ais-s-ptabs__wrap>input:nth-of-type(2):focus-visible~.ais-s-ptabs__labels label:nth-child(2),.ais-s-ptabs__wrap>input:nth-of-type(3):focus-visible~.ais-s-ptabs__labels label:nth-child(3),.ais-s-ptabs__wrap>input:nth-of-type(4):focus-visible~.ais-s-ptabs__labels label:nth-child(4),.ais-s-ptabs__wrap>input:nth-of-type(5):focus-visible~.ais-s-ptabs__labels label:nth-child(5),.ais-s-ptabs__wrap>input:nth-of-type(6):focus-visible~.ais-s-ptabs__labels label:nth-child(6),.ais-s-ptabs__wrap>input:nth-of-type(7):focus-visible~.ais-s-ptabs__labels label:nth-child(7),.ais-s-ptabs__wrap>input:nth-of-type(8):focus-visible~.ais-s-ptabs__labels label:nth-child(8){outline:3px solid #93c5fd;outline-offset:2px;}'
            . '.ais-s-ptabs__wrap>input:nth-of-type(1):checked~.ais-s-ptabs__panels .ais-s-ptabs__panel:nth-child(1),.ais-s-ptabs__wrap>input:nth-of-type(2):checked~.ais-s-ptabs__panels .ais-s-ptabs__panel:nth-child(2),.ais-s-ptabs__wrap>input:nth-of-type(3):checked~.ais-s-ptabs__panels .ais-s-ptabs__panel:nth-child(3),.ais-s-ptabs__wrap>input:nth-of-type(4):checked~.ais-s-ptabs__panels .ais-s-ptabs__panel:nth-child(4),.ais-s-ptabs__wrap>input:nth-of-type(5):checked~.ais-s-ptabs__panels .ais-s-ptabs__panel:nth-child(5),.ais-s-ptabs__wrap>input:nth-of-type(6):checked~.ais-s-ptabs__panels .ais-s-ptabs__panel:nth-child(6),.ais-s-ptabs__wrap>input:nth-of-type(7):checked~.ais-s-ptabs__panels .ais-s-ptabs__panel:nth-child(7),.ais-s-ptabs__wrap>input:nth-of-type(8):checked~.ais-s-ptabs__panels .ais-s-ptabs__panel:nth-child(8){display:block;}'
            . '@media(max-width:600px){.ais-s-ptabs{padding:76px 0;}.ais-s-ptabs__labels{flex-direction:column;border-radius:20px;}.ais-s-ptabs__panel{padding:34px 26px;}}';

        return array( 'html' => $html, 'css' => $css );
    }

    private static function section_timeline() {
        $steps = array(
            array( 'Week 1', 'Discovery', 'We listen first, so we understand exactly what you need.' ),
            array( 'Week 2', 'Plan', 'You get a clear plan and price, and we adjust it together.' ),
            array( 'Week 3', 'Work', 'We do the work carefully and keep you updated.' ),
            array( 'Week 4', 'Finish', 'We walk you through the result and check back later.' ),
        );
        $items = '';
        foreach ( $steps as $s ) {
            $items .= '<div class="ais-s-timeline__item"><span class="ais-s-timeline__dot"></span>'
                . '<div class="ais-s-timeline__card"><span class="ais-s-timeline__when">' . $s[0] . '</span>'
                . '<h3>' . $s[1] . '</h3><p>' . $s[2] . '</p></div></div>';
        }
        $html = '<section class="ais-s-timeline" data-ais-section="timeline">'
            . '<div class="ais-s-timeline__inner">'
            . '<div class="ais-s-timeline__head"><p class="ais-s-timeline__eyebrow">How it works</p><h2>From first call to finished in four weeks</h2></div>'
            . '<div class="ais-s-timeline__list">' . $items . '</div>'
            . '</div></section>';

        $css = '.ais-s-timeline{background:#fff;padding:104px 0;}'
            . '.ais-s-timeline__inner{max-width:760px;margin:0 auto;padding:0 24px;}'
            . '.ais-s-timeline__head{text-align:center;margin-bottom:60px;}'
            . '.ais-s-timeline__eyebrow{font-size:12.5px;font-weight:800;letter-spacing:.22em;text-transform:uppercase;color:#0d9488;margin:0 0 14px;}'
            . '.ais-s-timeline h2{font-size:clamp(30px,3.8vw,44px);letter-spacing:-.03em;color:#0f172a;margin:0;font-weight:800;}'
            . '.ais-s-timeline__list{position:relative;padding-left:38px;}'
            . '.ais-s-timeline__list::before{content:"";position:absolute;left:11px;top:8px;bottom:8px;width:2px;background:linear-gradient(#0d9488,#99f6e4);border-radius:2px;}'
            . '.ais-s-timeline__item{position:relative;padding-bottom:36px;}'
            . '.ais-s-timeline__item:last-child{padding-bottom:0;}'
            . '.ais-s-timeline__dot{position:absolute;left:-38px;top:4px;width:24px;height:24px;border-radius:50%;background:#fff;border:3px solid #0d9488;box-shadow:0 0 0 6px rgba(13,148,136,.12);}'
            . '.ais-s-timeline__card{background:#f8fafc;border:1px solid #eef2f7;border-radius:18px;padding:26px 28px;transition:transform .2s ease,box-shadow .2s ease;}'
            . '.ais-s-timeline__card:hover{transform:translateX(6px);box-shadow:0 16px 36px -16px rgba(13,148,136,.25);background:#fff;}'
            . '.ais-s-timeline__when{display:inline-block;font-size:12px;font-weight:800;letter-spacing:.14em;text-transform:uppercase;color:#0d9488;background:#ccfbf1;border-radius:999px;padding:5px 14px;margin-bottom:12px;}'
            . '.ais-s-timeline__card h3{font-size:20px;letter-spacing:-.02em;color:#0f172a;margin:0 0 8px;font-weight:800;}'
            . '.ais-s-timeline__card p{font-size:15.5px;line-height:1.65;color:#64748b;margin:0;}'
            . '@media(max-width:600px){.ais-s-timeline{padding:76px 0;}.ais-s-timeline__list{padding-left:32px;}.ais-s-timeline__dot{left:-32px;}}';

        return array( 'html' => $html, 'css' => $css );
    }

    private static function section_split_reverse() {
        $check = self::ic( 'check' );
        $img = self::ph( 880, 720, 'Your image', 'ede9fe', 'c4b5fd' );
        $html = '<section class="ais-s-split-rev" data-ais-section="split-reverse">'
            . '<div class="ais-s-split-rev__inner">'
            . '<div class="ais-s-split-rev__copy">'
            . '<p class="ais-s-split-rev__eyebrow">Why choose us</p>'
            . '<h2>Numbers we are proud of</h2>'
            . '<p class="ais-s-split-rev__sub">Replace these figures with your own real numbers.</p>'
            . '<div class="ais-s-split-rev__stats">'
            . '<div><strong>12k+</strong><span>Jobs completed</span></div>'
            . '<div><strong>98%</strong><span>Client retention</span></div>'
            . '<div><strong>4.9</strong><span>Average rating</span></div>'
            . '</div>'
            . '<ul class="ais-s-split-rev__list">'
            . '<li>' . $check . 'One point of contact</li>'
            . '<li>' . $check . 'Clear updates as we go</li>'
            . '</ul>'
            . '<a class="ais-s-split-rev__btn" href="#">Start your project</a>'
            . '</div>'
            . '<div class="ais-s-split-rev__media"><img src="' . esc_attr( $img ) . '" alt="Team at work"></div>'
            . '</div>'
            . '</section>';

        $css = '.ais-s-split-rev{background:#faf5ff;padding:104px 0;overflow:hidden;}'
            . '.ais-s-split-rev__inner{max-width:1200px;margin:0 auto;padding:0 24px;display:grid;grid-template-columns:1fr 1fr;gap:72px;align-items:center;}'
            . '.ais-s-split-rev__eyebrow{font-size:12.5px;font-weight:800;letter-spacing:.22em;text-transform:uppercase;color:#7c3aed;margin:0 0 16px;}'
            . '.ais-s-split-rev h2{font-size:clamp(32px,4vw,48px);line-height:1.08;letter-spacing:-.03em;color:#0f172a;margin:0 0 18px;font-weight:800;}'
            . '.ais-s-split-rev__sub{font-size:17px;line-height:1.65;color:#64748b;margin:0 0 34px;}'
            . '.ais-s-split-rev__stats{display:grid;grid-template-columns:repeat(3,1fr);gap:20px;margin-bottom:30px;}'
            . '.ais-s-split-rev__stats strong{display:block;font-size:34px;letter-spacing:-.03em;color:#7c3aed;font-weight:800;}'
            . '.ais-s-split-rev__stats span{font-size:13.5px;color:#64748b;}'
            . '.ais-s-split-rev__list{list-style:none;margin:0 0 34px;padding:0;display:grid;gap:12px;}'
            . '.ais-s-split-rev__list li{display:flex;align-items:center;gap:10px;font-size:15.5px;color:#334155;font-weight:500;}'
            . '.ais-s-split-rev__list svg{width:20px;height:20px;color:#7c3aed;flex:none;}'
            . '.ais-s-split-rev__btn{display:inline-block;font-size:16px;font-weight:700;color:#fff;background:#7c3aed;border-radius:14px;padding:15px 32px;text-decoration:none;transition:transform .18s ease,background .18s ease;}'
            . '.ais-s-split-rev__btn:hover{background:#6d28d9;transform:translateY(-2px);}'
            . '.ais-s-split-rev__media img{width:100%;height:auto;border-radius:24px;box-shadow:0 32px 70px -24px rgba(124,58,237,.35);display:block;}'
            . '@media(max-width:960px){.ais-s-split-rev{padding:80px 0;}.ais-s-split-rev__inner{grid-template-columns:1fr;gap:52px;}}'
            . '@media(max-width:520px){.ais-s-split-rev__stats{grid-template-columns:1fr 1fr;}}';

        return array( 'html' => $html, 'css' => $css );
    }

    private static function section_checklist() {
        $check = self::ic( 'check' );
        $items = array(
            'Clear written quote',
            'Friendly and tidy team',
            'Work checked before we finish',
            'Quick replies to your questions',
            'Aftercare if anything is not right',
            'Help by phone or email',
        );
        $lis = '';
        foreach ( $items as $t ) {
            $lis .= '<li>' . $check . '<span>' . $t . '</span></li>';
        }
        $html = '<section class="ais-s-checklist" data-ais-section="checklist">'
            . '<div class="ais-s-checklist__inner">'
            . '<p class="ais-s-checklist__eyebrow">What\'s included</p>'
            . '<h2>Every job comes with this</h2>'
            . '<p class="ais-s-checklist__sub">The basics you get every time, whichever option you choose.</p>'
            . '<ul class="ais-s-checklist__grid">' . $lis . '</ul>'
            . '<a class="ais-s-checklist__btn" href="#">Compare plans</a>'
            . '</div>'
            . '</section>';

        $css = '.ais-s-checklist{background:#0f172a;padding:104px 0;text-align:center;}'
            . '.ais-s-checklist__inner{max-width:880px;margin:0 auto;padding:0 24px;}'
            . '.ais-s-checklist__eyebrow{font-size:12.5px;font-weight:800;letter-spacing:.22em;text-transform:uppercase;color:#fbbf24;margin:0 0 16px;}'
            . '.ais-s-checklist h2{font-size:clamp(32px,4vw,48px);letter-spacing:-.03em;color:#fff;margin:0 0 14px;font-weight:800;}'
            . '.ais-s-checklist__sub{font-size:17px;color:#94a3b8;margin:0 0 44px;}'
            . '.ais-s-checklist__grid{list-style:none;margin:0 0 44px;padding:0;display:grid;grid-template-columns:1fr 1fr;gap:16px;text-align:left;}'
            . '.ais-s-checklist__grid li{display:flex;align-items:flex-start;gap:14px;background:rgba(255,255,255,.05);border:1px solid rgba(255,255,255,.1);border-radius:16px;padding:20px 22px;}'
            . '.ais-s-checklist__grid svg{width:24px;height:24px;color:#4ade80;flex:none;margin-top:1px;}'
            . '.ais-s-checklist__grid span{font-size:15.5px;color:#e2e8f0;font-weight:500;line-height:1.5;}'
            . '.ais-s-checklist__btn{display:inline-block;font-size:16px;font-weight:700;color:#0f172a;background:#fbbf24;border-radius:14px;padding:16px 40px;text-decoration:none;transition:transform .18s ease;}'
            . '.ais-s-checklist__btn:hover{transform:translateY(-2px);}'
            . '@media(max-width:640px){.ais-s-checklist{padding:80px 0;}.ais-s-checklist__grid{grid-template-columns:1fr;}}';

        return array( 'html' => $html, 'css' => $css );
    }

    /* ======================================================================
       CONVERSION - batch 2 (v7.0.0)
       ====================================================================== */

    private static function section_pricing_compare() {
        $check = self::ic( 'check' );
        $rows = array(
            array( 'Visits', '1', '5', 'Unlimited' ),
            array( 'Written quote', $check, $check, $check ),
            array( 'Free follow-up', '-', $check, $check ),
            array( 'Priority support', '-', '-', $check ),
            array( 'People on your job', '1', '2', '3' ),
        );
        $thead = '<thead><tr><th></th><th>Starter</th><th class="ais-s-pcompare__hl-head">Growth</th><th>Scale</th></tr></thead>';
        $tbody = '<tbody>';
        foreach ( $rows as $r ) {
            $tbody .= '<tr><td>' . $r[0] . '</td>';
            for ( $i = 1; $i <= 3; $i++ ) {
                $cell = $r[ $i ];
                $cls = ( $i === 2 ) ? ' class="ais-s-pcompare__hl"' : '';
                if ( $cell === $check ) {
                    $tbody .= '<td' . $cls . '><span class="ais-s-pcompare__yes">' . $check . '</span></td>';
                } elseif ( $cell === '-' ) {
                    $tbody .= '<td' . $cls . '><span class="ais-s-pcompare__no">-</span></td>';
                } else {
                    $tbody .= '<td' . $cls . '>' . $cell . '</td>';
                }
            }
            $tbody .= '</tr>';
        }
        $tbody .= '</tbody>';
        $html = '<section class="ais-s-pcompare" data-ais-section="pricing-compare">'
            . '<div class="ais-s-pcompare__inner">'
            . '<div class="ais-s-pcompare__head"><p class="ais-s-pcompare__eyebrow">Pricing</p>'
            . '<h2>Compare plans side by side</h2></div>'
            . '<div class="ais-s-pcompare__tablewrap"><table class="ais-s-pcompare__table">' . $thead . $tbody . '</table></div>'
            . '<div class="ais-s-pcompare__ctas"><a class="ais-s-pcompare__btn" href="#">Get in touch</a></div>'
            . '</div></section>';

        $css = '.ais-s-pcompare{background:#fff;padding:104px 0;}'
            . '.ais-s-pcompare__inner{max-width:960px;margin:0 auto;padding:0 24px;}'
            . '.ais-s-pcompare__head{text-align:center;margin-bottom:48px;}'
            . '.ais-s-pcompare__eyebrow{font-size:12.5px;font-weight:800;letter-spacing:.22em;text-transform:uppercase;color:#ea580c;margin:0 0 14px;}'
            . '.ais-s-pcompare h2{font-size:clamp(30px,3.8vw,44px);letter-spacing:-.03em;color:#0f172a;margin:0;font-weight:800;}'
            . '.ais-s-pcompare__tablewrap{overflow-x:auto;border:1px solid #e2e8f0;border-radius:20px;}'
            . '.ais-s-pcompare__table{width:100%;border-collapse:collapse;min-width:560px;}'
            . '.ais-s-pcompare__table th,.ais-s-pcompare__table td{padding:18px 20px;text-align:center;font-size:15px;border-bottom:1px solid #f1f5f9;}'
            . '.ais-s-pcompare__table thead th{font-size:17px;font-weight:800;color:#0f172a;background:#f8fafc;}'
            . '.ais-s-pcompare__table tbody td:first-child,.ais-s-pcompare__table thead th:first-child{text-align:left;font-weight:600;color:#334155;}'
            . '.ais-s-pcompare__table tbody tr:last-child td{border-bottom:0;}'
            . '.ais-s-pcompare__hl{background:#fff7ed !important;}'
            . '.ais-s-pcompare__hl-head{background:#ffedd5 !important;color:#9a3412 !important;}'
            . '.ais-s-pcompare__yes{display:inline-flex;color:#16a34a;}'
            . '.ais-s-pcompare__yes svg{width:22px;height:22px;}'
            . '.ais-s-pcompare__no{color:#cbd5e1;}'
            . '.ais-s-pcompare__ctas{text-align:center;margin-top:40px;}'
            . '.ais-s-pcompare__btn{display:inline-block;font-size:16px;font-weight:700;color:#fff;background:#ea580c;border-radius:14px;padding:16px 44px;text-decoration:none;transition:transform .18s ease,background .18s ease;}'
            . '.ais-s-pcompare__btn:hover{background:#c2410c;transform:translateY(-2px);}'
            . '@media(max-width:640px){.ais-s-pcompare{padding:76px 0;}.ais-s-pcompare__table{min-width:0;table-layout:fixed;}.ais-s-pcompare__table th,.ais-s-pcompare__table td{padding:12px 6px;font-size:13px;overflow-wrap:anywhere;}.ais-s-pcompare__table thead th{font-size:14px;}.ais-s-pcompare__table th:first-child,.ais-s-pcompare__table td:first-child{width:32%;padding-left:12px;}}';

        return array( 'html' => $html, 'css' => $css );
    }

    private static function section_guarantee() {
        $html = '<section class="ais-s-guarantee" data-ais-section="guarantee">'
            . '<div class="ais-s-guarantee__inner">'
            . '<span class="ais-s-guarantee__shield"><svg viewBox="0 0 24 24" fill="none"><path d="M12 2l8 3v6c0 5-3.5 9.3-8 11-4.5-1.7-8-6-8-11V5l8-3z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><path d="M8.5 12l2.5 2.5 4.5-5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg></span>'
            . '<h2>Our promise to you</h2>'
            . '<p>Say here, in one or two plain sentences, what you promise every customer. Replace this with your own words.</p>'
            . '<a class="ais-s-guarantee__btn" href="#">Get in touch</a>'
            . '</div>'
            . '</section>';

        $css = '.ais-s-guarantee{background:linear-gradient(135deg,#064e3b,#065f46 55%,#047857);padding:96px 0;text-align:center;position:relative;overflow:hidden;}'
            . '.ais-s-guarantee::before{content:"";position:absolute;inset:0;background:radial-gradient(700px 320px at 50% 0%,rgba(255,255,255,.09),transparent 65%);}'
            . '.ais-s-guarantee__inner{position:relative;max-width:720px;margin:0 auto;padding:0 24px;}'
            . '.ais-s-guarantee__shield{width:88px;height:88px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;background:rgba(255,255,255,.12);border:2px solid rgba(255,255,255,.3);color:#a7f3d0;margin-bottom:28px;}'
            . '.ais-s-guarantee__shield svg{width:44px;height:44px;}'
            . '.ais-s-guarantee h2{font-size:clamp(30px,4vw,46px);letter-spacing:-.03em;color:#fff;margin:0 0 16px;font-weight:800;}'
            . '.ais-s-guarantee p{font-size:17.5px;line-height:1.7;color:#d1fae5;margin:0 0 36px;}'
            . '.ais-s-guarantee__btn{display:inline-block;font-size:16px;font-weight:800;color:#064e3b;background:#fff;border-radius:999px;padding:16px 46px;text-decoration:none;transition:transform .18s ease,box-shadow .18s ease;}'
            . '.ais-s-guarantee__btn:hover{transform:translateY(-2px);box-shadow:0 18px 40px -12px rgba(0,0,0,.35);}'
            . '@media(max-width:640px){.ais-s-guarantee{padding:72px 0;}}';

        return array( 'html' => $html, 'css' => $css );
    }

    private static function section_booking() {
        $slots = array( '9:00', '10:30', '12:00', '14:00', '15:30', '17:00' );
        $slotHtml = '';
        foreach ( $slots as $i => $s ) {
            $slotHtml .= '<button type="button" class="ais-s-booking__slot' . ( $i === 2 ? ' ais-s-booking__slot--sel' : '' ) . '">' . $s . '</button>';
        }
        $html = '<section class="ais-s-booking" data-ais-section="booking">'
            . '<div class="ais-s-booking__inner">'
            . '<div class="ais-s-booking__copy">'
            . '<p class="ais-s-booking__eyebrow">Book a visit</p>'
            . '<h2>Book your visit</h2>'
            . '<p class="ais-s-booking__sub">Pick a time that suits you and we will be ready for you.</p>'
            . '<ul class="ais-s-booking__meta">'
            . '<li>' . self::ic( 'clock' ) . 'Quick and easy</li>'
            . '<li>' . self::ic( 'check' ) . 'No pressure, no obligation</li>'
            . '</ul>'
            . '</div>'
            . '<div class="ais-s-booking__card">'
            . '<p class="ais-s-booking__date">Choose a time</p>'
            . '<div class="ais-s-booking__slots">' . $slotHtml . '</div>'
            . '<form class="ais-s-booking__form" data-ais-form-id="booking">'
            . '<input type="text" name="ais_name" placeholder="Your name" required aria-label="Your name">'
            . '<input type="email" name="ais_email" placeholder="Email address" required aria-label="Email address">'
            . '<button type="submit">Confirm booking</button>'
            . '</form>'
            . '</div>'
            . '</div>'
            . '</section>';

        $css = '.ais-s-booking{background:#eff6ff;padding:104px 0;}'
            . '.ais-s-booking__inner{max-width:1120px;margin:0 auto;padding:0 24px;display:grid;grid-template-columns:1fr 1fr;gap:64px;align-items:center;}'
            . '.ais-s-booking__eyebrow{font-size:12.5px;font-weight:800;letter-spacing:.22em;text-transform:uppercase;color:#2563eb;margin:0 0 16px;}'
            . '.ais-s-booking h2{font-size:clamp(32px,4vw,48px);line-height:1.08;letter-spacing:-.03em;color:#0f172a;margin:0 0 18px;font-weight:800;}'
            . '.ais-s-booking__sub{font-size:17px;line-height:1.65;color:#475569;margin:0 0 30px;}'
            . '.ais-s-booking__meta{list-style:none;margin:0;padding:0;display:grid;gap:12px;}'
            . '.ais-s-booking__meta li{display:flex;align-items:center;gap:10px;font-size:15px;color:#334155;font-weight:500;}'
            . '.ais-s-booking__meta svg{width:20px;height:20px;color:#2563eb;}'
            . '.ais-s-booking__card{background:#fff;border-radius:24px;padding:36px 32px;box-shadow:0 30px 70px -24px rgba(37,99,235,.3);}'
            . '.ais-s-booking__date{font-size:16px;font-weight:800;color:#0f172a;margin:0 0 18px;}'
            . '.ais-s-booking__slots{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin-bottom:24px;}'
            . '.ais-s-booking__slot{font-size:14.5px;font-weight:700;color:#334155;background:#f1f5f9;border:1.5px solid transparent;border-radius:12px;padding:12px 6px;cursor:pointer;font-family:inherit;transition:all .15s ease;}'
            . '.ais-s-booking__slot:hover{border-color:#93c5fd;}'
            . '.ais-s-booking__slot--sel{background:#dbeafe;border-color:#2563eb;color:#1d4ed8;}'
            . '.ais-s-booking__form{display:grid;gap:12px;}'
            . '.ais-s-booking__form input{font-size:15px;font-family:inherit;border:1.5px solid #e2e8f0;border-radius:12px;padding:13px 15px;background:#f8fafc;color:#0f172a;}'
            . '.ais-s-booking__form input:focus{outline:none;border-color:#2563eb;box-shadow:0 0 0 4px rgba(37,99,235,.12);background:#fff;}'
            . '.ais-s-booking__form button{font-size:16px;font-weight:800;color:#fff;background:#2563eb;border:0;border-radius:12px;padding:15px;cursor:pointer;transition:background .18s ease,transform .18s ease;}'
            . '.ais-s-booking__form button:hover{background:#1d4ed8;transform:translateY(-2px);}'
            . '@media(max-width:960px){.ais-s-booking{padding:80px 0;}.ais-s-booking__inner{grid-template-columns:1fr;gap:48px;}}'
            . '@media(max-width:480px){.ais-s-booking__slots{grid-template-columns:repeat(2,1fr);}.ais-s-booking__card{padding:28px 22px;}}';

        return array( 'html' => $html, 'css' => $css );
    }

    private static function section_testimonial_slider() {
        $star = self::ic( 'star' );
        $img = self::ph( 160, 160, 'Photo', 'e0e7ff', 'a5b4fc' );
        $html = '<section class="ais-s-tspot" data-ais-section="testimonial-slider">'
            . '<div class="ais-s-tspot__inner">'
            . '<span class="ais-s-tspot__quote">' . self::ic( 'quote' ) . '</span>'
            . '<blockquote>Replace this with your best customer review. One or two sentences is plenty.</blockquote>'
            . '<div class="ais-s-tspot__who">'
            . '<img src="' . esc_attr( $img ) . '" alt="Customer photo">'
            . '<div><strong>Customer name</strong><span>Their role and business</span></div>'
            . '</div>'
            . '<div class="ais-s-tspot__stars">' . $star . $star . $star . $star . $star . '</div>'
            . '<div class="ais-s-tspot__dots"><span class="ais-s-tspot__dot ais-s-tspot__dot--on"></span><span class="ais-s-tspot__dot"></span><span class="ais-s-tspot__dot"></span></div>'
            . '</div>'
            . '</section>';

        $css = '.ais-s-tspot{background:#fffbeb;padding:110px 0;text-align:center;}'
            . '.ais-s-tspot__inner{max-width:800px;margin:0 auto;padding:0 24px;}'
            . '.ais-s-tspot__quote{display:inline-flex;width:72px;height:72px;border-radius:50%;background:#fef3c7;color:#d97706;align-items:center;justify-content:center;margin-bottom:30px;}'
            . '.ais-s-tspot__quote svg{width:34px;height:34px;}'
            . '.ais-s-tspot blockquote{font-family:Georgia,"Times New Roman",serif;font-size:clamp(24px,3.4vw,36px);line-height:1.45;color:#451a03;margin:0 0 36px;font-style:italic;}'
            . '.ais-s-tspot__who{display:flex;align-items:center;justify-content:center;gap:14px;margin-bottom:18px;}'
            . '.ais-s-tspot__who img{width:58px;height:58px;border-radius:50%;object-fit:cover;border:3px solid #fde68a;}'
            . '.ais-s-tspot__who strong{display:block;font-size:16px;color:#451a03;text-align:left;}'
            . '.ais-s-tspot__who span{font-size:13.5px;color:#b45309;}'
            . '.ais-s-tspot__stars{display:flex;justify-content:center;gap:4px;color:#f59e0b;margin-bottom:28px;}'
            . '.ais-s-tspot__stars svg{width:19px;height:19px;}'
            . '.ais-s-tspot__dots{display:flex;justify-content:center;gap:10px;}'
            . '.ais-s-tspot__dot{width:10px;height:10px;border-radius:50%;background:#fcd34d;opacity:.45;}'
            . '.ais-s-tspot__dot--on{opacity:1;transform:scale(1.25);}'
            . '@media(max-width:640px){.ais-s-tspot{padding:80px 0;}}';

        return array( 'html' => $html, 'css' => $css );
    }

    private static function section_download() {
        $html = '<section class="ais-s-download" data-ais-section="download">'
            . '<div class="ais-s-download__inner">'
            . '<div class="ais-s-download__coverwrap">'
            . '<div class="ais-s-download__cover"><span class="ais-s-download__cover-kicker">Free guide</span><strong>Your guide title</strong><span class="ais-s-download__cover-pages">PDF</span></div>'
            . '</div>'
            . '<div class="ais-s-download__copy">'
            . '<p class="ais-s-download__eyebrow">Free download</p>'
            . '<h2>A short guide for your customers</h2>'
            . '<p class="ais-s-download__sub">Say in one or two sentences what is inside your guide and why it helps.</p>'
            . '<form class="ais-s-download__form" data-ais-form-id="download">'
            . '<input type="email" name="ais_email" placeholder="you@company.com" required aria-label="Email address">'
            . '<button type="submit">Send me the guide</button>'
            . '</form>'
            . '<p class="ais-s-download__note">No spam. Unsubscribe any time.</p>'
            . '</div>'
            . '</div>'
            . '</section>';

        $css = '.ais-s-download{background:#111827;padding:110px 0;overflow:hidden;}'
            . '.ais-s-download__inner{max-width:1080px;margin:0 auto;padding:0 24px;display:grid;grid-template-columns:.85fr 1.15fr;gap:72px;align-items:center;}'
            . '.ais-s-download__coverwrap{display:flex;justify-content:center;perspective:900px;}'
            . '.ais-s-download__cover{width:250px;height:340px;background:linear-gradient(150deg,#ea580c,#9a3412);border-radius:8px 18px 18px 8px;padding:34px 28px;display:flex;flex-direction:column;box-shadow:30px 40px 80px -20px rgba(0,0,0,.6);transform:rotateY(-14deg);position:relative;}'
            . '.ais-s-download__cover::before{content:"";position:absolute;left:12px;top:0;bottom:0;width:2px;background:rgba(255,255,255,.25);}'
            . '.ais-s-download__cover-kicker{font-size:12px;font-weight:800;letter-spacing:.24em;text-transform:uppercase;color:#fed7aa;}'
            . '.ais-s-download__cover strong{font-size:31px;line-height:1.15;letter-spacing:-.02em;color:#fff;margin:auto 0;font-weight:800;}'
            . '.ais-s-download__cover-pages{font-size:13px;color:#fed7aa;font-weight:600;}'
            . '.ais-s-download__eyebrow{font-size:12.5px;font-weight:800;letter-spacing:.22em;text-transform:uppercase;color:#fdba74;margin:0 0 16px;}'
            . '.ais-s-download h2{font-size:clamp(32px,4vw,48px);line-height:1.08;letter-spacing:-.03em;color:#fff;margin:0 0 18px;font-weight:800;}'
            . '.ais-s-download__sub{font-size:17px;line-height:1.65;color:#5b6474;margin:0 0 32px;}'
            . '.ais-s-download__form{display:flex;gap:10px;background:rgba(255,255,255,.07);border:1px solid rgba(255,255,255,.14);border-radius:16px;padding:8px;margin-bottom:16px;}'
            . '.ais-s-download__form input{flex:1;min-width:0;background:transparent;border:0;color:#fff;font-size:15.5px;padding:12px 14px;font-family:inherit;}'
            . '.ais-s-download__form input::placeholder{color:#6b7280;}'
            . '.ais-s-download__form input:focus{outline:none;}'
            . '.ais-s-download__form button{flex:none;font-size:15px;font-weight:800;color:#fff;background:#ea580c;border:0;border-radius:12px;padding:14px 26px;cursor:pointer;transition:background .18s ease;}'
            . '.ais-s-download__form button:hover{background:#c2410c;}'
            . '.ais-s-download__note{font-size:13.5px;color:#6b7280;margin:0;}'
            . '@media(max-width:900px){.ais-s-download{padding:84px 0;}.ais-s-download__inner{grid-template-columns:1fr;gap:60px;}.ais-s-download__cover{transform:none;}}'
            . '@media(max-width:520px){.ais-s-download__form{flex-direction:column;}.ais-s-download__form input{background:rgba(255,255,255,.07);border-radius:10px;}}';

        return array( 'html' => $html, 'css' => $css );
    }

    /* ======================================================================
       FOOTERS (v7.0.0)
       ====================================================================== */

    private static function section_footer_simple() {
        $html = '<footer class="ais-s-ffoot" data-ais-section="footer-simple">'
            . '<div class="ais-s-ffoot__inner">'
            . '<a class="ais-s-ffoot__logo" href="#">YourBrand</a>'
            . '<nav class="ais-s-ffoot__nav"><a href="#">Home</a><a href="#">Features</a><a href="#">Pricing</a><a href="#">Blog</a><a href="#">Contact</a></nav>'
            . '<div class="ais-s-ffoot__socials"><a href="#" aria-label="X">X</a><a href="#" aria-label="LinkedIn">in</a><a href="#" aria-label="YouTube">Yt</a></div>'
            . '</div>'
            . '<div class="ais-s-ffoot__bar"><p>(c) 2026 YourBrand. All rights reserved.</p><p><a href="#">Privacy</a> - <a href="#">Terms</a></p></div>'
            . '</footer>';

        $css = '.ais-s-ffoot{background:#fff;border-top:1px solid #eef2f7;padding:56px 0 0;}'
            . '.ais-s-ffoot__inner{max-width:1120px;margin:0 auto;padding:0 24px 44px;display:flex;align-items:center;justify-content:space-between;gap:28px;flex-wrap:wrap;}'
            . '.ais-s-ffoot__logo{font-size:22px;font-weight:800;letter-spacing:-.02em;color:#0f172a;text-decoration:none;}'
            . '.ais-s-ffoot__nav{display:flex;gap:26px;flex-wrap:wrap;}'
            . '.ais-s-ffoot__nav a{font-size:14.5px;font-weight:500;color:#64748b;text-decoration:none;}'
            . '.ais-s-ffoot__nav a:hover{color:#0f172a;}'
            . '.ais-s-ffoot__socials{display:flex;gap:10px;}'
            . '.ais-s-ffoot__socials a{width:38px;height:38px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;background:#f1f5f9;color:#475569;font-size:13px;font-weight:800;text-decoration:none;transition:all .18s ease;}'
            . '.ais-s-ffoot__socials a:hover{background:#0f172a;color:#fff;}'
            . '.ais-s-ffoot__bar{border-top:1px solid #f1f5f9;padding:22px 24px;display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;max-width:1120px;margin:0 auto;}'
            . '.ais-s-ffoot__bar p{font-size:13px;color:#94a3b8;margin:0;}'
            . '.ais-s-ffoot__bar a{color:#64748b;text-decoration:none;}'
            . '.ais-s-ffoot__bar a:hover{color:#0f172a;}'
            . '@media(max-width:700px){.ais-s-ffoot__inner{flex-direction:column;text-align:center;}.ais-s-ffoot__bar{flex-direction:column;text-align:center;}}';

        return array( 'html' => $html, 'css' => $css );
    }

    private static function section_footer_mega() {
        $col = function( $title, $links ) {
            $lis = '';
            foreach ( $links as $l ) {
                $lis .= '<li><a href="#">' . $l . '</a></li>';
            }
            return '<div class="ais-s-mfoot__col"><h4>' . $title . '</h4><ul>' . $lis . '</ul></div>';
        };
        $html = '<footer class="ais-s-mfoot" data-ais-section="footer-mega">'
            . '<div class="ais-s-mfoot__inner">'
            . '<div class="ais-s-mfoot__brand">'
            . '<a class="ais-s-mfoot__logo" href="#">YourBrand</a>'
            . '<p>One line that says what you do and where you do it.</p>'
            . '<form class="ais-s-mfoot__news" data-ais-form-id="footer-news">'
            . '<input type="email" name="ais_email" placeholder="Email for updates" required aria-label="Email">'
            . '<button type="submit">Join</button>'
            . '</form>'
            . '</div>'
            . $col( 'Services', array( 'What we do', 'Prices', 'Our work', 'Reviews' ) )
            . $col( 'Information', array( 'Questions', 'Guides', 'News', 'Areas we cover' ) )
            . $col( 'Company', array( 'About', 'Contact', 'Careers', 'Press' ) )
            . '</div>'
            . '<div class="ais-s-mfoot__bar"><p>&copy; ' . gmdate( 'Y' ) . ' YourBrand</p><p><a href="#">Privacy</a><a href="#">Terms</a><a href="#">Cookies</a></p></div>'
            . '</footer>';

        $css = '.ais-s-mfoot{background:#0f172a;padding:80px 0 0;}'
            . '.ais-s-mfoot__inner{max-width:1200px;margin:0 auto;padding:0 24px 56px;display:grid;grid-template-columns:1.4fr 1fr 1fr 1fr;gap:44px;}'
            . '.ais-s-mfoot__logo{font-size:24px;font-weight:800;letter-spacing:-.02em;color:#fff;text-decoration:none;}'
            . '.ais-s-mfoot__brand p{font-size:14.5px;line-height:1.65;color:#94a3b8;margin:16px 0 24px;}'
            . '.ais-s-mfoot__news{display:flex;background:rgba(255,255,255,.07);border:1px solid rgba(255,255,255,.12);border-radius:12px;padding:6px;}'
            . '.ais-s-mfoot__news input{flex:1;min-width:0;background:transparent;border:0;color:#fff;font-size:14px;padding:10px 12px;font-family:inherit;}'
            . '.ais-s-mfoot__news input::placeholder{color:#64748b;}'
            . '.ais-s-mfoot__news input:focus{outline:none;}'
            . '.ais-s-mfoot__news button{flex:none;font-size:14px;font-weight:700;color:#fff;background:#ea580c;border:0;border-radius:8px;padding:10px 20px;cursor:pointer;}'
            . '.ais-s-mfoot__news button:hover{background:#c2410c;}'
            . '.ais-s-mfoot__col h4{font-size:13px;font-weight:800;letter-spacing:.14em;text-transform:uppercase;color:#e2e8f0;margin:0 0 20px;}'
            . '.ais-s-mfoot__col ul{list-style:none;margin:0;padding:0;display:grid;gap:13px;}'
            . '.ais-s-mfoot__col a{font-size:14.5px;color:#94a3b8;text-decoration:none;}'
            . '.ais-s-mfoot__col a:hover{color:#fff;}'
            . '.ais-s-mfoot__bar{border-top:1px solid rgba(255,255,255,.09);padding:24px;display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;max-width:1200px;margin:0 auto;}'
            . '.ais-s-mfoot__bar p{font-size:13px;color:#64748b;margin:0;display:flex;gap:20px;}'
            . '.ais-s-mfoot__bar a{color:#94a3b8;text-decoration:none;}'
            . '.ais-s-mfoot__bar a:hover{color:#fff;}'
            . '@media(max-width:960px){.ais-s-mfoot__inner{grid-template-columns:1fr 1fr;}}'
            . '@media(max-width:560px){.ais-s-mfoot__inner{grid-template-columns:1fr;gap:36px;}.ais-s-mfoot__bar{flex-direction:column;}}';

        return array( 'html' => $html, 'css' => $css );
    }

    private static function section_footer_cta() {
        $html = '<footer class="ais-s-cfoot" data-ais-section="footer-cta">'
            . '<div class="ais-s-cfoot__cta"><div class="ais-s-cfoot__cta-inner">'
            . '<div><h2>Ready when you are</h2><p>Tell us what you need and we will reply within one working day.</p></div>'
            . '<a class="ais-s-cfoot__btn" href="#">Get started</a>'
            . '</div></div>'
            . '<div class="ais-s-cfoot__inner">'
            . '<a class="ais-s-cfoot__logo" href="#">YourBrand</a>'
            . '<nav class="ais-s-cfoot__nav"><a href="#">Services</a><a href="#">Prices</a><a href="#">About</a><a href="#">Contact</a></nav>'
            . '<p class="ais-s-cfoot__copy">(c) 2026 YourBrand. All rights reserved.</p>'
            . '</div>'
            . '</footer>';

        $css = '.ais-s-cfoot{background:#fff;padding:0;}'
            . '.ais-s-cfoot__cta{background:linear-gradient(135deg,#ea580c,#c2410c);margin:0;}'
            . '.ais-s-cfoot__cta-inner{max-width:1120px;margin:0 auto;padding:64px 24px;display:flex;align-items:center;justify-content:space-between;gap:32px;flex-wrap:wrap;}'
            . '.ais-s-cfoot__cta h2{font-size:clamp(26px,3.4vw,40px);letter-spacing:-.03em;color:#fff;margin:0 0 10px;font-weight:800;}'
            . '.ais-s-cfoot__cta p{font-size:16.5px;color:#ffedd5;margin:0;}'
            . '.ais-s-cfoot__btn{flex:none;font-size:16px;font-weight:800;color:#9a3412;background:#fff;border-radius:999px;padding:17px 44px;text-decoration:none;transition:transform .18s ease,box-shadow .18s ease;}'
            . '.ais-s-cfoot__btn:hover{transform:translateY(-3px);box-shadow:0 18px 40px -12px rgba(0,0,0,.35);}'
            . '.ais-s-cfoot__inner{max-width:1120px;margin:0 auto;padding:44px 24px;display:flex;align-items:center;justify-content:space-between;gap:20px;flex-wrap:wrap;}'
            . '.ais-s-cfoot__logo{font-size:20px;font-weight:800;color:#0f172a;text-decoration:none;}'
            . '.ais-s-cfoot__nav{flex-wrap:wrap;display:flex;gap:24px;}'
            . '.ais-s-cfoot__nav a{font-size:14px;color:#64748b;text-decoration:none;font-weight:500;}'
            . '.ais-s-cfoot__nav a:hover{color:#0f172a;}'
            . '.ais-s-cfoot__copy{font-size:13px;color:#94a3b8;margin:0;}'
            . '@media(max-width:700px){.ais-s-cfoot__inner{flex-direction:column;text-align:center;}}';

        return array( 'html' => $html, 'css' => $css );
    }


    /* ======================================================================
       BLOG (v7.0.0)
       ====================================================================== */

    private static function section_blog_grid() {
        $posts = array(
            array( 'SEO', 'Your first headline goes here', 'Sep 28, 2026', 'e0e7ff', 'a5b4fc' ),
            array( 'Speed', 'A second post title, short and clear', 'Sep 21, 2026', 'd1fae5', '6ee7b7' ),
            array( 'Design', 'A third post, written for your readers', 'Sep 14, 2026', 'fef3c7', 'fcd34d' ),
        );
        $cards = '';
        foreach ( $posts as $p ) {
            $cards .= '<article class="ais-s-blog__card">'
                . '<a class="ais-s-blog__img" href="#"><img src="' . esc_attr( self::ph( 640, 400, $p[0], $p[3], $p[4] ) ) . '" alt="' . esc_attr( $p[1] ) . '"></a>'
                . '<div class="ais-s-blog__body"><span class="ais-s-blog__cat">' . $p[0] . '</span>'
                . '<h3><a href="#">' . $p[1] . '</a></h3>'
                . '<time>' . $p[2] . '</time></div>'
                . '</article>';
        }
        $html = '<section class="ais-s-blog" data-ais-section="blog-grid" data-posts="live">'
            . '<div class="ais-s-blog__inner">'
            . '<div class="ais-s-blog__head"><h2>Latest from the blog</h2><a class="ais-s-blog__all" href="#">View all posts</a></div>'
            . '<div class="ais-s-blog__grid">' . $cards . '</div>'
            . '</div></section>';

        $css = '.ais-s-blog{background:#fff;padding:104px 0;}'
            . '.ais-s-blog__inner{max-width:1200px;margin:0 auto;padding:0 24px;}'
            . '.ais-s-blog__head{display:flex;align-items:center;justify-content:space-between;gap:20px;margin-bottom:48px;}'
            . '.ais-s-blog h2{font-size:clamp(30px,3.8vw,44px);letter-spacing:-.03em;color:#0f172a;margin:0;font-weight:800;}'
            . '.ais-s-blog__all{font-size:15px;font-weight:700;color:#ea580c;text-decoration:none;flex:none;}'
            . '.ais-s-blog__all:hover{text-decoration:underline;}'
            . '.ais-s-blog__grid{display:grid;grid-template-columns:repeat(3,1fr);gap:26px;}'
            . '.ais-s-blog__card{background:#fff;border:1px solid #eef2f7;border-radius:20px;overflow:hidden;transition:transform .2s ease,box-shadow .2s ease;}'
            . '.ais-s-blog__card:hover{transform:translateY(-6px);box-shadow:0 24px 50px -20px rgba(15,23,42,.18);}'
            . '.ais-s-blog__img{display:block;overflow:hidden;}'
            . '.ais-s-blog__img img{display:block;width:100%;height:210px;object-fit:cover;transition:transform .45s ease;}'
            . '.ais-s-blog__card:hover .ais-s-blog__img img{transform:scale(1.06);}'
            . '.ais-s-blog__body{padding:26px 26px 30px;}'
            . '.ais-s-blog__cat{display:inline-block;font-size:12px;font-weight:800;letter-spacing:.14em;text-transform:uppercase;color:#ea580c;background:#fff7ed;border-radius:999px;padding:6px 14px;margin-bottom:14px;}'
            . '.ais-s-blog__body h3{font-size:20px;line-height:1.35;letter-spacing:-.02em;margin:0 0 12px;font-weight:800;}'
            . '.ais-s-blog__body h3 a{color:#0f172a;text-decoration:none;}'
            . '.ais-s-blog__body h3 a:hover{color:#ea580c;}'
            . '.ais-s-blog__body time{font-size:13.5px;color:#94a3b8;}'
            . '@media(max-width:900px){.ais-s-blog__grid{grid-template-columns:1fr 1fr;}}'
            . '@media(max-width:620px){.ais-s-blog{padding:76px 0;}.ais-s-blog__grid{grid-template-columns:1fr;}.ais-s-blog__head{flex-direction:column;align-items:flex-start;}}';

        return array( 'html' => $html, 'css' => $css );
    }

    private static function section_blog_featured() {
        $img1 = self::ph( 900, 600, 'Featured', 'dbe4f0', '93c5fd' );
        $img2 = self::ph( 400, 280, 'Post', 'fce7f3', 'f9a8d4' );
        $img3 = self::ph( 400, 280, 'Post', 'd1fae5', '6ee7b7' );
        $html = '<section class="ais-s-bfeat" data-ais-section="blog-featured" data-posts="live">'
            . '<div class="ais-s-bfeat__inner">'
            . '<article class="ais-s-bfeat__main">'
            . '<a class="ais-s-bfeat__mainimg" href="#"><img src="' . esc_attr( $img1 ) . '" alt="Featured post"></a>'
            . '<div class="ais-s-bfeat__mainbody"><span class="ais-s-bfeat__cat">Featured</span>'
            . '<h2><a href="#">Your featured story title goes here</a></h2>'
            . '<p>Two plain sentences that tell readers why this story is worth their time. Replace this with your own words.</p>'
            . '<time>Sep 30, 2026 - 12 min read</time></div>'
            . '</article>'
            . '<div class="ais-s-bfeat__side">'
            . '<article><a href="#"><img src="' . esc_attr( $img2 ) . '" alt="Post"></a><div><span>Tutorial</span><h3><a href="#">Another useful post title</a></h3></div></article>'
            . '<article><a href="#"><img src="' . esc_attr( $img3 ) . '" alt="Post"></a><div><span>News</span><h3><a href="#">Latest news from us</a></h3></div></article>'
            . '</div>'
            . '</div></section>';

        $css = '.ais-s-bfeat{background:#f8fafc;padding:104px 0;}'
            . '.ais-s-bfeat__inner{max-width:1200px;margin:0 auto;padding:0 24px;display:grid;grid-template-columns:1.5fr 1fr;gap:28px;}'
            . '.ais-s-bfeat__main{background:#fff;border-radius:24px;overflow:hidden;border:1px solid #eef2f7;}'
            . '.ais-s-bfeat__mainimg{display:block;overflow:hidden;}'
            . '.ais-s-bfeat__mainimg img{display:block;width:100%;height:340px;object-fit:cover;transition:transform .45s ease;}'
            . '.ais-s-bfeat__main:hover .ais-s-bfeat__mainimg img{transform:scale(1.04);}'
            . '.ais-s-bfeat__mainbody{padding:36px 38px 40px;}'
            . '.ais-s-bfeat__cat{display:inline-block;font-size:12px;font-weight:800;letter-spacing:.14em;text-transform:uppercase;color:#fff;background:#0f172a;border-radius:999px;padding:7px 16px;margin-bottom:18px;}'
            . '.ais-s-bfeat__mainbody h2{font-size:clamp(26px,3vw,38px);line-height:1.2;letter-spacing:-.03em;margin:0 0 14px;font-weight:800;}'
            . '.ais-s-bfeat__mainbody h2 a{color:#0f172a;text-decoration:none;}'
            . '.ais-s-bfeat__mainbody h2 a:hover{color:#ea580c;}'
            . '.ais-s-bfeat__mainbody p{font-size:16.5px;line-height:1.65;color:#64748b;margin:0 0 18px;}'
            . '.ais-s-bfeat__mainbody time,.ais-s-bfeat__side time{font-size:13.5px;color:#94a3b8;}'
            . '.ais-s-bfeat__side{display:grid;gap:28px;align-content:start;}'
            . '.ais-s-bfeat__side article{background:#fff;border:1px solid #eef2f7;border-radius:20px;overflow:hidden;display:grid;grid-template-columns:170px 1fr;}'
            . '.ais-s-bfeat__side img{display:block;width:100%;height:100%;min-height:150px;object-fit:cover;}'
            . '.ais-s-bfeat__side article>div{padding:22px 24px;}'
            . '.ais-s-bfeat__side span{font-size:12px;font-weight:800;letter-spacing:.14em;text-transform:uppercase;color:#ea580c;}'
            . '.ais-s-bfeat__side h3{font-size:17px;line-height:1.4;letter-spacing:-.015em;margin:8px 0 0;font-weight:800;}'
            . '.ais-s-bfeat__side h3 a{color:#0f172a;text-decoration:none;}'
            . '.ais-s-bfeat__side h3 a:hover{color:#ea580c;}'
            . '@media(max-width:960px){.ais-s-bfeat__inner{grid-template-columns:1fr;}}'
            . '@media(max-width:560px){.ais-s-bfeat{padding:76px 0;}.ais-s-bfeat__side article{grid-template-columns:1fr;}.ais-s-bfeat__side img{min-height:0;height:170px;}}';

        return array( 'html' => $html, 'css' => $css );
    }

    /* ======================================================================
       WIREFRAMES (v7.0.0) - grayscale sketch style for rapid prototyping
       ====================================================================== */

    /** Shared wireframe rules, so each wireframe section looks right on its own. */
    private static function wire_base() {
        return '.ais-s-wire{background:#fff;padding:96px 0;border:2px dashed #e2e8f0;}'
            . '.ais-s-wire__inner{max-width:1120px;margin:0 auto;padding:0 24px;}'
            . '.ais-s-wire__bar{height:18px;border-radius:6px;background:#e2e8f0;margin-bottom:14px;}'
            . '.ais-s-wire__bar--sm{width:34%;height:14px;background:#cbd5e1;}'
            . '.ais-s-wire__bar--md{width:72%;}'
            . '.ais-s-wire__bar--xl{width:100%;height:30px;background:#cbd5e1;}'
            . '.ais-s-wire__btns{display:flex;gap:12px;margin-top:26px;}'
            . '.ais-s-wire__btn{display:block;width:150px;max-width:100%;flex:0 1 150px;height:48px;border-radius:10px;background:#94a3b8;}'
            . '.ais-s-wire__btn--ghost{background:transparent;border:2px dashed #94a3b8;}';
    }

    private static function section_wire_hero() {
        $html = '<section class="ais-s-wire" data-ais-section="wire-hero">'
            . '<div class="ais-s-wire__inner ais-s-wire__hero">'
            . '<div class="ais-s-wire__col">'
            . '<div class="ais-s-wire__bar ais-s-wire__bar--sm"></div>'
            . '<div class="ais-s-wire__bar ais-s-wire__bar--xl"></div>'
            . '<div class="ais-s-wire__bar ais-s-wire__bar--xl"></div>'
            . '<div class="ais-s-wire__bar ais-s-wire__bar--md"></div>'
            . '<div class="ais-s-wire__btns"><span class="ais-s-wire__btn"></span><span class="ais-s-wire__btn ais-s-wire__btn--ghost"></span></div>'
            . '</div>'
            . '<div class="ais-s-wire__media"><span>Image</span></div>'
            . '</div>'
            . '</section>';

        $css = '.ais-s-wire{background:#fff;padding:96px 0;border:2px dashed #e2e8f0;}'
            . '.ais-s-wire__inner{max-width:1120px;margin:0 auto;padding:0 24px;}'
            . '.ais-s-wire__hero{display:grid;grid-template-columns:1fr 1fr;gap:56px;align-items:center;}'
            . '.ais-s-wire__bar{height:18px;border-radius:6px;background:#e2e8f0;margin-bottom:14px;}'
            . '.ais-s-wire__bar--sm{width:34%;height:14px;background:#cbd5e1;}'
            . '.ais-s-wire__bar--md{width:72%;}'
            . '.ais-s-wire__bar--xl{width:100%;height:30px;background:#cbd5e1;}'
            . '.ais-s-wire__btns{display:flex;gap:12px;margin-top:26px;}'
            . '.ais-s-wire__btn{display:block;width:150px;max-width:100%;flex:0 1 150px;height:48px;border-radius:10px;background:#94a3b8;}'
            . '.ais-s-wire__btn--ghost{background:transparent;border:2px dashed #94a3b8;}'
            . '.ais-s-wire__media{min-height:340px;border:2px dashed #94a3b8;border-radius:20px;background:#f1f5f9;display:flex;align-items:center;justify-content:center;color:#94a3b8;font-size:15px;font-weight:700;}'
            . '@media(max-width:860px){.ais-s-wire__hero{grid-template-columns:minmax(0,1fr);}}';

        return array( 'html' => $html, 'css' => $css );
    }

    private static function section_wire_features() {
        $cards = '';
        for ( $i = 0; $i < 3; $i++ ) {
            $cards .= '<div class="ais-s-wire__card"><span class="ais-s-wire__icon"></span>'
                . '<div class="ais-s-wire__bar ais-s-wire__bar--md"></div>'
                . '<div class="ais-s-wire__bar"></div><div class="ais-s-wire__bar"></div></div>';
        }
        $html = '<section class="ais-s-wire" data-ais-section="wire-features">'
            . '<div class="ais-s-wire__inner">'
            . '<div class="ais-s-wire__center"><div class="ais-s-wire__bar ais-s-wire__bar--md" style="margin-left:auto;margin-right:auto;"></div></div>'
            . '<div class="ais-s-wire__cards">' . $cards . '</div>'
            . '</div>'
            . '</section>';

        $css = self::wire_base() . '.ais-s-wire__center{max-width:420px;margin:0 auto 48px;text-align:center;}'
            . '.ais-s-wire__cards{display:grid;grid-template-columns:repeat(3,1fr);gap:22px;}'
            . '.ais-s-wire__card{border:2px dashed #cbd5e1;border-radius:18px;padding:34px 28px;background:#f8fafc;}'
            . '.ais-s-wire__icon{display:block;width:52px;height:52px;border-radius:14px;background:#e2e8f0;margin-bottom:22px;}'
            . '@media(max-width:860px){.ais-s-wire__cards{grid-template-columns:1fr;}}';

        return array( 'html' => $html, 'css' => $css );
    }

    private static function section_wire_cta() {
        $html = '<section class="ais-s-wire" data-ais-section="wire-cta">'
            . '<div class="ais-s-wire__inner ais-s-wire__ctabox">'
            . '<div class="ais-s-wire__bar ais-s-wire__bar--xl" style="max-width:520px;margin-left:auto;margin-right:auto;"></div>'
            . '<div class="ais-s-wire__bar ais-s-wire__bar--md" style="max-width:380px;margin-left:auto;margin-right:auto;"></div>'
            . '<div class="ais-s-wire__btns" style="justify-content:center;"><span class="ais-s-wire__btn"></span></div>'
            . '</div>'
            . '</section>';

        $css = self::wire_base() . '.ais-s-wire__ctabox{text-align:center;border:2px dashed #94a3b8;border-radius:26px;background:#f8fafc;padding:72px 32px;}'
            . '@media(max-width:640px){.ais-s-wire{padding:72px 0;}.ais-s-wire__ctabox{padding:52px 22px;}}';

        return array( 'html' => $html, 'css' => $css );
    }

    private static function section_newsletter() {
        $html = '<section class="ais-s-newsletter" data-ais-section="newsletter">'
            . '<div class="ais-s-newsletter__inner">'
            . '<div class="ais-s-newsletter__copy">'
            . '<h2>Get our news and tips by email</h2>'
            . '<p>Get one short, useful email now and then. No spam, unsubscribe anytime.</p>'
            . '</div>'
            . '<form class="ais-s-newsletter__form" data-ais-form-id="newsletter">'
            . '<input type="email" name="ais_email" placeholder="you@company.com" required aria-label="Email address">'
            . '<button type="submit">Subscribe</button>'
            . '</form>'
            . '</div>'
            . '</section>';

        $css = '.ais-s-newsletter{background:#0f172a;padding:72px 0;}'
            . '.ais-s-newsletter__inner{max-width:1120px;margin:0 auto;padding:0 24px;display:grid;grid-template-columns:1.1fr .9fr;gap:48px;align-items:center;}'
            . '.ais-s-newsletter h2{font-size:clamp(26px,3vw,36px);line-height:1.15;letter-spacing:-.025em;color:#fff;margin:0 0 12px;font-weight:800;}'
            . '.ais-s-newsletter__copy p{font-size:16px;color:#94a3b8;margin:0;line-height:1.6;}'
            . '.ais-s-newsletter__form{display:flex;gap:10px;background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.14);border-radius:18px;padding:10px;}'
            . '.ais-s-newsletter__form input{flex:1;min-width:0;background:transparent;border:0;color:#fff;font-size:15.5px;padding:12px 14px;font-family:inherit;}'
            . '.ais-s-newsletter__form input::placeholder{color:#64748b;}'
            . '.ais-s-newsletter__form input:focus{outline:none;}'
            . '.ais-s-newsletter__form button{flex:none;font-size:15px;font-weight:700;color:#fff;background:#ea580c;border:0;border-radius:12px;padding:14px 28px;cursor:pointer;transition:background .18s ease,transform .18s ease;}'
            . '.ais-s-newsletter__form button:hover{background:#c2410c;transform:translateY(-1px);}'
            . '@media(max-width:860px){.ais-s-newsletter__inner{grid-template-columns:1fr;gap:28px;}}'
            . '@media(max-width:480px){.ais-s-newsletter__form{flex-direction:column;}.ais-s-newsletter__form input{background:rgba(255,255,255,.06);border-radius:12px;}}';

        return array( 'html' => $html, 'css' => $css );
    }
}

endif;
