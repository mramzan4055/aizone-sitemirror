<?php
/**
 * Build a page or a whole website from components (v15.0.0).
 *
 * Until now a page could only start as an import. This adds the other way in:
 * choose a layout, get a real WordPress page made from library sections, and
 * open it in the visual editor. A website kit makes Home, About, Services and
 * Contact together, with one shared header and footer and the SEO set up.
 *
 * The site design (accent colour, dark colour, fonts) is printed as CSS
 * variables on pages made here, and every library section reads them, so one
 * colour change restyles the whole site.
 */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Builder {

    const DESIGN = 'smwp_design';
    const NATIVE = '_smwp_native';

    public static function register() {
        add_action( 'admin_post_smwp_build', array( __CLASS__, 'handle' ) );
        add_filter( 'smwp_document_head', array( __CLASS__, 'head' ), 5, 3 );
    }

    /* ---------------------------------------------------------------------
     * Site design
     * ------------------------------------------------------------------- */

    public static function fonts() {
        return array(
            'modern'    => array( 'Modern sans', 'system-ui,-apple-system,"Segoe UI",Roboto,"Helvetica Neue",Arial,sans-serif' ),
            'rounded'   => array( 'Friendly rounded', 'ui-rounded,"SF Pro Rounded","Hiragino Maru Gothic ProN",Quicksand,"Segoe UI",system-ui,sans-serif' ),
            'classic'   => array( 'Classic serif', 'Georgia,"Times New Roman",Times,serif' ),
            'editorial' => array( 'Editorial serif', '"Iowan Old Style","Palatino Linotype",Palatino,Georgia,serif' ),
            // v15.10.0: sent from your own website, and only when chosen.
            'bodoni'    => array( 'Bodoni, elegant', '"Bodoni Moda Variable","Didot","Bodoni MT",Georgia,serif' ),
            'onest'     => array( 'Onest, friendly', '"Onest Variable",system-ui,"Segoe UI",Roboto,sans-serif' ),
            'archivo'   => array( 'Archivo, solid', '"Archivo Variable",system-ui,"Segoe UI",Roboto,sans-serif' ),
            'sora'      => array( 'Sora, modern', '"Sora Variable",system-ui,"Segoe UI",Roboto,sans-serif' ),
        ) + AI_Site_Importer_Own_Fonts::choices();
    }

    /** The font files of the chosen fonts; nothing for fonts that every device has. */
    private static function font_faces( array $chosen ) {
        $have = array( 'bodoni' => array( 'Bodoni Moda Variable', 'bodoni-moda', '400 900' ), 'onest' => array( 'Onest Variable', 'onest', '100 900' ), 'archivo' => array( 'Archivo Variable', 'archivo', '100 900' ), 'sora' => array( 'Sora Variable', 'sora', '100 800' ) );
        $out  = '';
        foreach ( array_unique( $chosen ) as $f ) {
            $out .= 0 === strpos( $f, 'own-' ) ? AI_Site_Importer_Own_Fonts::faces( $f ) : '';
            foreach ( isset( $have[ $f ] ) ? array( 'latin-ext' => 'U+0100-02BA,U+02BD-02C5,U+02C7-02CC,U+1E00-1E9F,U+1EF2-1EFF,U+20A0-20A7,U+20A9-20C0,U+2C60-2C7F,U+A720-A7FF', 'latin' => 'U+0000-00FF,U+0131,U+0152-0153,U+02BB-02BC,U+02C6,U+02DA,U+02DC,U+2000-206F,U+20AC,U+2122,U+2191,U+2193,U+2212' ) : array() as $set => $range ) {
                $out .= '@font-face{font-family:"' . $have[ $f ][0] . '";font-display:swap;font-weight:' . $have[ $f ][2] . ';src:url(' . esc_url_raw( AI_SITE_IMPORTER_URL . 'assets/fonts/' . $have[ $f ][1] . '-' . $set . '.woff2' ) . ') format("woff2");unicode-range:' . $range . '}';
            }
        }
        return $out;
    }

    public static function design() {
        $saved = get_option( self::DESIGN, array() );
        $saved = is_array( $saved ) ? $saved : array();
        $out   = array_merge( array( 'accent' => '#ea580c', 'ink' => '#0f172a', 'body' => 'modern', 'heading' => 'modern', 'theme' => 'clean', 'motion' => 'fade-up' ), $saved );
        foreach ( array( 'accent', 'ink' ) as $key ) {
            if ( ! preg_match( '/^#[0-9a-f]{6}$/i', (string) $out[ $key ] ) ) {
                $out[ $key ] = 'accent' === $key ? '#ea580c' : '#0f172a';
            }
        }
        foreach ( array( 'body', 'heading' ) as $key ) {
            if ( ! isset( self::fonts()[ $out[ $key ] ] ) ) {
                $out[ $key ] = 'modern';
            }
        }
        if ( ! isset( self::themes()[ $out['theme'] ] ) ) {
            $out['theme'] = 'clean';
        }
        if ( ! isset( self::motions()[ $out['motion'] ] ) ) {
            $out['motion'] = 'fade-up';
        }
        return $out;
    }

    public static function themes() {
        return array( 'clean' => 'Clean and light', 'soft' => 'Soft and rounded', 'bold' => 'Bold with hard shadows', 'editorial' => 'Editorial, sharp corners' );
    }

    public static function motions() {
        return array( 'fade-up' => 'Fade up', 'blur-in' => 'Blur in', 'zoom-in' => 'Zoom in', 'rise' => 'Rise from below', 'slide' => 'Slide from the sides', 'flip' => 'Tilt up', 'none' => 'No entrance motion' );
    }

    private static function rgb( $hex ) {
        $hex = ltrim( $hex, '#' );
        return array( hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ) );
    }

    /** $share of $hex, the rest of $with. */
    private static function mix( $hex, $with, $share ) {
        $a = self::rgb( $hex );
        $b = self::rgb( $with );
        $c = array();
        foreach ( array( 0, 1, 2 ) as $i ) {
            $c[] = (int) round( $a[ $i ] * $share + $b[ $i ] * ( 1 - $share ) );
        }
        return sprintf( '#%02x%02x%02x', $c[0], $c[1], $c[2] );
    }

    public static function design_css( $d = null ) {
        $d      = $d ?: self::design();
        $accent = strtolower( $d['accent'] );
        $ink    = strtolower( $d['ink'] );
        if ( '#ea580c' === $accent ) {
            $tones = array( 'dark' => '#c2410c', 'soft' => '#fff7ed', 'line' => '#fed7aa', 'text' => '#9a3412', 'bright' => '#fb923c' );
        } else {
            $tones = array(
                'dark' => self::mix( $accent, '#000000', .78 ),
                'soft' => self::mix( $accent, '#ffffff', .08 ),
                'line' => self::mix( $accent, '#ffffff', .30 ),
                'text' => self::mix( $accent, '#000000', .62 ),
                'bright' => self::mix( $accent, '#ffffff', .42 ),
            );
        }
        return self::font_faces( array( $d['body'], $d['heading'] ) ) . ':root{--ais-accent:' . $accent . ';--ais-accent-dark:' . $tones['dark'] . ';--ais-accent-soft:' . $tones['soft']
            . ';--ais-accent-line:' . $tones['line'] . ';--ais-accent-ink:' . $tones['text'] . ';--ais-accent-bright:' . $tones['bright'] . ';--ais-ink:' . $ink
            . ';--ais-accent-rgb:' . implode( ',', self::rgb( $accent ) ) . ';--ais-ink-rgb:' . implode( ',', self::rgb( $ink ) )
            . ';--ais-font-body:' . self::fonts()[ $d['body'] ][1] . ';--ais-font-heading:' . self::fonts()[ $d['heading'] ][1] . '}'
            . '*,*::before,*::after{box-sizing:border-box}html{-webkit-text-size-adjust:100%;scroll-behavior:smooth}'
            . 'body{margin:0;background:#fff;color:var(--ais-ink);font-family:var(--ais-font-body);line-height:1.6;-webkit-font-smoothing:antialiased}'
            . 'img,video{max-width:100%;height:auto}h1,h2,h3,h4,h5,h6{font-family:var(--ais-font-heading)}'
            . '.screen-reader-text{position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden}'
            . self::theme_css( $d['theme'] )
            . '@media(prefers-reduced-motion:reduce){html{scroll-behavior:auto}*{animation-duration:.01ms!important;transition-duration:.01ms!important}}';
    }

    /** Shape and weight of the components, by theme. Colours stay with the accent. */
    public static function theme_css( $theme ) {
        $cards = '[class^="ais-s-"] [class*="__card"],[class^="ais-s-"] [class*="__plan"],[class^="ais-s-"] [class*="__tile"],[class^="ais-s-"] [class*="__quote"],[class^="ais-s-"] [class*="__post"],[class^="ais-s-"] [class*="__member"],[class^="ais-s-"] [class*="__review"]';
        $btn   = 'section[class^="ais-s-"]:not(.ais-s-hscene):not(.ais-s-hfull) a[class*="btn"]:not(.ais-s-hero-minimal__btn),section[class^="ais-s-"]:not(.ais-s-hscene):not(.ais-s-hfull) button[class*="btn"],section[class^="ais-s-"] button[type="submit"]';
        $media = '[class^="ais-s-"] [class*="__vis"],[class^="ais-s-"] [class*="__img"],[class^="ais-s-"] [class*="__media"],[class^="ais-s-"] [class*="__media"] img,[class^="ais-s-"] [class*="__card"] img';
        switch ( $theme ) {
            case 'soft':
                return $cards . '{border-radius:28px!important;border-color:transparent!important;box-shadow:0 20px 54px rgba(var(--ais-accent-rgb),.14)!important}'
                    . $btn . '{border-radius:999px!important}' . $media . '{border-radius:26px!important}'
                    . 'h1,h2,h3{font-weight:700!important;letter-spacing:-.02em!important}';
            case 'bold':
                return $cards . '{border:2px solid var(--ais-ink)!important;border-radius:16px!important;box-shadow:7px 7px 0 var(--ais-ink)!important}'
                    . $btn . '{border:2px solid var(--ais-ink)!important;box-shadow:4px 4px 0 var(--ais-ink)!important;transition:transform .15s ease,box-shadow .15s ease!important}'
                    . 'section[class^="ais-s-"]:not(.ais-s-hscene):not(.ais-s-hfull) a[class*="btn"]:not(.ais-s-hero-minimal__btn):hover,section[class^="ais-s-"]:not(.ais-s-hscene):not(.ais-s-hfull) button[class*="btn"]:hover,section[class^="ais-s-"] button[type="submit"]:hover{transform:translate(3px,3px)!important;box-shadow:1px 1px 0 var(--ais-ink)!important}'
                    . 'h1,h2,h3{font-weight:900!important;letter-spacing:-.045em!important}'
                    . $media . '{border-radius:16px!important}';
            case 'editorial':
                return $cards . '{border-radius:0!important;box-shadow:none!important;border:1px solid rgba(var(--ais-ink-rgb),.22)!important}'
                    . $btn . '{border-radius:0!important;text-transform:uppercase;letter-spacing:.1em;font-size:.82em!important}'
                    . $media . '{border-radius:0!important}'
                    . 'h1,h2,h3{font-weight:500!important;letter-spacing:-.025em!important}';
        }
        return '';
    }

    /** Pages made here carry the site design in their head. */
    public static function head( $head, $page_id, $args ) {
        if ( ! $page_id || ! get_post_meta( $page_id, self::NATIVE, true ) ) {
            return $head;
        }
        return '<style id="smwp-design">' . self::design_css() . '</style>' . $head;
    }

    /* ---------------------------------------------------------------------
     * Layouts
     * ------------------------------------------------------------------- */

    public static function layouts() {
        return array(
            'home'      => array( 'Home', 'Hero, trust strip, features, about, counting numbers, steps, reviews, questions and a call to action.', array( 'hero-split', 'avatar-trust', 'features', 'split-about', 'counters', 'process', 'testimonials', 'faq', 'cta' ), '' ),
            'about'     => array( 'About', 'Story, counting numbers, a timeline that draws as you scroll, team and reviews.', array( 'page-title', 'split-about', 'counters', 'beam-timeline', 'team', 'testimonials', 'cta' ), 'Who we are, what we believe and how we work.' ),
            'services'  => array( 'Services', 'What you offer, how it works, prices and questions.', array( 'page-title', 'services', 'process', 'cards-image', 'pricing-toggle', 'faq', 'cta' ), 'What we do and how we can help you.' ),
            'contact'   => array( 'Contact', 'Contact details with a working form, opening hours and questions.', array( 'page-title', 'contact', 'location', 'faq' ), 'Questions, quotes or a visit. We would love to hear from you.' ),
            'pricing'   => array( 'Pricing', 'Prices with a monthly / yearly switch, a comparison table, a guarantee and questions.', array( 'page-title', 'pricing-toggle', 'pricing-compare', 'guarantee', 'faq', 'cta' ), 'Simple prices with nothing hidden.' ),
            'portfolio' => array( 'Portfolio', 'Filterable projects, a picture wall and reviews.', array( 'page-title', 'filter-grid', 'masonry', 'testimonials', 'cta' ), 'A selection of our recent work.' ),
            'landing'   => array( 'Landing page', 'One long page that sells one thing.', array( 'hero-center', 'avatar-trust', 'features', 'process', 'testimonial-carousel', 'pricing-toggle', 'guarantee', 'faq', 'cta' ), '' ),
            'blog'      => array( 'Blog', 'Featured story, latest posts and an email signup.', array( 'page-title', 'blog-featured', 'blog-grid', 'newsletter' ), 'Notes, news and ideas.' ),
            'effects'   => array( 'Effects: mouse, scroll and 3D', 'Moving colour hero, light-follow cards, tilt, flip, expanding panels, stacking cards, scroll-tilt screen, clip reveal, orbit, moving reviews and a price switch.', array( 'aurora-hero', 'spotlight-cards', 'tilt-cards', 'flip-cards', 'accordion-slider', 'card-stack', 'container-scroll', 'clip-reveal', 'orbit', 'focus-cards', 'moving-cards', 'pricing-toggle', 'cta' ), '' ),
            'interactive' => array( 'Interactive: filter, coverflow, countdown and step form', 'Lamp hero, trust strip, filterable projects, drawing timeline, coverflow, drifting columns, masonry, countdown, three-step quote form, spinning badge, style kit and a pause-motion button.', array( 'hero-lamp', 'avatar-trust', 'filter-grid', 'beam-timeline', 'coverflow', 'drift-columns', 'masonry', 'countdown', 'quote-wizard', 'circular-badge', 'style-kit', 'calm-toggle' ), '' ),
            'toolkit'   => array( 'Toolkit: rings, tabs, estimator, video and more', 'Rotating announcements, sliding tabs, progress rings, review stack, tag cloud, price estimator, click-to-load video, contents list with long text, dividers and a notice bar.', array( 'announcement-rotate', 'tabs-slide', 'progress-rings', 'divider-wave', 'testimonial-stack', 'tag-cloud', 'divider-curve', 'toc-spy', 'price-estimator', 'video-lite', 'divider-slant', 'cookie-bar', 'footer-simple' ), '' ),
            'showcase'  => array( 'Showcase: every component', 'Slider hero, card slider, tabs, gallery viewer, before/after, scenes, counters, reviews, prices, questions and more on one page.', array( 'announcement-bar', 'hero-slider', 'marquee', 'cards-slider', 'counters', 'video-modal', 'tabs-showcase', 'reveal-rows', 'gallery-lightbox', 'before-after', 'scroll-story', 'hscroll-gallery', 'big-statement', 'testimonial-carousel', 'pricing', 'faq', 'booking', 'location', 'newsletter', 'cta', 'floating-contact' ), '' ),
            'empty'     => array( 'Empty page', 'Nothing on it. Open the editor and add components one by one.', array(), '' ),
            'blank'     => array( 'Blank', 'A single heading to start from.', array( 'hero-minimal' ), '' ),
        );
    }


    /**
     * Kinds of business. Each one gets its own look (colours, fonts, theme),
     * its own home page made of different components, its own motion and
     * plain-word copy, so two sites never come out looking the same.
     */
    public static function kinds() {
        $d = array(
            'general' => array(
                'label' => 'Any local business', 'words' => '', 'page' => 'Services', 'headline' => '{Offer} you can trust',
                'home' => array( 'hero-split', 'counters', 'features', 'split-about', 'testimonials', 'cta' ),
                'work' => 'Our work', 'marquee' => array( 'Quality', 'Care', 'Trust', 'Experience', 'Service' ), 'motion' => 'fade-up', 'theme' => 'clean',
                'accent' => '#ea580c', 'ink' => '#1c2436', 'body' => 'onest', 'heading' => 'onest',
                'steps' => array( array( 'Honest advice', 'We tell you what you need and what you do not.' ), array( 'Careful work', 'Every detail checked before we call it done.' ), array( 'Friendly people', 'The same familiar faces, every single time.' ) ),
            ),
            'food' => array(
                'work' => 'From our kitchen',
                'label' => 'Restaurant, cafe or bakery', 'words' => 'restaurant cafe food dining bakery kitchen catering biryani pizza burger coffee sweets', 'page' => 'Menu', 'headline' => '{Offer}, made fresh and served with care',
                'home' => array( 'hero-full', 'marquee', 'cards-image', 'reveal-rows', 'hscroll-gallery', 'testimonials', 'booking', 'location' ),
                'marquee' => array( 'Fresh', 'Flavour', 'Family', 'Tradition', 'Taste' ), 'motion' => 'blur-in', 'theme' => 'clean',
                'accent' => '#c2410c', 'ink' => '#23150c', 'body' => 'archivo', 'heading' => 'archivo',
            ),
            'health' => array(
                'work' => 'Our clinic',
                'label' => 'Clinic, dentist or health care', 'words' => 'dental dentist clinic doctor medical health care hospital therapy physio pharmacy skin', 'page' => 'Treatments', 'headline' => 'Gentle, caring {offer}',
                'home' => array( 'hero-split', 'counters', 'features', 'scroll-story', 'split-about', 'testimonials', 'booking', 'faq' ),
                'marquee' => array( 'Gentle', 'Caring', 'Modern', 'Trusted', 'Family' ), 'motion' => 'fade-up', 'theme' => 'soft',
                'accent' => '#0e7490', 'ink' => '#0f2f3a', 'body' => 'onest', 'heading' => 'onest',
            ),
            'beauty' => array(
                'label' => 'Salon, spa or gym', 'words' => 'salon beauty hair spa makeup gym fitness yoga training coaching barber nails', 'page' => 'Services', 'headline' => '{Offer} that makes you feel your best',
                'home' => array( 'hero-scene', 'marquee', 'services', 'hscroll-gallery', 'pricing', 'testimonials', 'cta' ),
                'marquee' => array( 'Style', 'Glow', 'Confidence', 'Care', 'Craft' ), 'motion' => 'zoom-in', 'theme' => 'soft',
                'accent' => '#c0266d', 'ink' => '#33101f', 'body' => 'onest', 'heading' => 'bodoni',
                'steps' => array( array( 'Your look, your way', 'We listen first, then we create.' ), array( 'Skilled hands', 'Trained people who love the details.' ), array( 'Feel your best', 'Leave happier than you arrived.' ) ),
            ),
            'professional' => array(
                'label' => 'Law, finance or consulting', 'words' => 'law legal lawyer advocate accounting tax finance consulting consultancy insurance audit', 'page' => 'Practice areas', 'headline' => 'Clear, confident {offer}',
                'home' => array( 'hero-full', 'big-statement', 'counters', 'services', 'team', 'faq', 'cta' ),
                'marquee' => array( 'Integrity', 'Clarity', 'Experience', 'Results', 'Trust' ), 'motion' => 'rise', 'theme' => 'editorial',
                'accent' => '#1e3a8a', 'ink' => '#0c1730', 'body' => 'onest', 'heading' => 'bodoni',
            ),
            'education' => array(
                'work' => 'Campus life',
                'label' => 'School, academy or courses', 'words' => 'school academy education course college tuition training learning kids', 'page' => 'Programs', 'headline' => '{Offer} where every learner can shine',
                'home' => array( 'hero-split', 'marquee', 'features', 'scroll-story', 'counters', 'team', 'testimonials', 'cta' ),
                'marquee' => array( 'Curious', 'Kind', 'Creative', 'Confident', 'Together' ), 'motion' => 'zoom-in', 'theme' => 'soft',
                'accent' => '#15803d', 'ink' => '#14291d', 'body' => 'onest', 'heading' => 'sora',
            ),
            'travel' => array(
                'work' => 'Our tours',
                'label' => 'Travel, tours or hotels', 'words' => 'travel tour tours trip hotel stay resort holiday umrah visa', 'page' => 'Tours', 'headline' => '{Offer} made simple',
                'home' => array( 'hero-scene', 'cards-image', 'big-statement', 'hscroll-gallery', 'counters', 'testimonials', 'cta' ),
                'marquee' => array( 'Explore', 'Discover', 'Wander', 'Relax', 'Enjoy' ), 'motion' => 'slide', 'theme' => 'clean',
                'accent' => '#0369a1', 'ink' => '#082f49', 'body' => 'onest', 'heading' => 'archivo',
                'steps' => array( array( 'Real places', 'Routes we have travelled ourselves.' ), array( 'Smooth planning', 'Hotels, transport and guides all sorted.' ), array( 'Memories made', 'Trips people talk about for years.' ) ),
            ),
            'creative' => array(
                'work' => 'Selected work',
                'label' => 'Photographer, designer or studio', 'words' => 'photo photography video film design designer studio agency creative artist wedding', 'page' => 'Work', 'headline' => '{Offer} that tells your story',
                'home' => array( 'hero-full', 'big-statement', 'hscroll-gallery', 'reveal-rows', 'pricing', 'testimonials', 'cta' ),
                'marquee' => array( 'Story', 'Light', 'Moment', 'Detail', 'Memory' ), 'motion' => 'blur-in', 'theme' => 'bold',
                'accent' => '#6d28d9', 'ink' => '#160b2b', 'body' => 'onest', 'heading' => 'sora',
            ),
        );
        foreach ( $d as $k => $v ) {
            $d[ $k ] = array_merge( $d['general'], $v );
        }
        return $d;
    }

    /** The kind to use: the one chosen, or the best match for the words. */
    public static function pick_kind( $kind, $offer ) {
        $kinds = self::kinds();
        if ( isset( $kinds[ $kind ] ) ) {
            return $kind;
        }
        $words = preg_split( '/[^a-z]+/', strtolower( $offer ), -1, PREG_SPLIT_NO_EMPTY );
        $best  = 'general';
        $score = 0;
        foreach ( $kinds as $key => $k ) {
            if ( '' === $k['words'] ) {
                continue;
            }
            $n = count( array_intersect( $words, explode( ' ', $k['words'] ) ) );
            if ( $n > $score ) {
                $score = $n;
                $best  = $key;
            }
        }
        return $best;
    }

    private static function profile() {
        $p = get_option( 'smwp_site_profile', array() );
        return is_array( $p ) ? $p : array();
    }

    /** Header and footer sections, used inside the page when the site has no shared ones. */
    private static function frame_sections() {
        return array( 'nav-simple', 'footer-mega' );
    }


    /**
     * Plain local-business wording for the sample text in the sections, so a
     * new site does not open with sentences about page builders. Names and
     * reviews stay as obvious samples to be replaced.
     */
    private static function copy( $offer, $city, $kind = 'general' ) {
        $kinds = self::kinds();
        $kd    = isset( $kinds[ $kind ] ) ? $kinds[ $kind ] : $kinds['general'];
        $offer = '' === trim( $offer ) ? AI_Site_Importer_Sites::offer( isset( $kinds[ $kind ] ) ? $kind : 'general' ) : trim( $offer );
        $cap   = ucfirst( $offer );
        $where = '' === trim( $city ) ? 'your area' : trim( $city );
        $q     = array(
            'Now welcoming new customers' => 'Now welcoming new customers',
            'Good work for people who want it done right' => str_replace( array( '{Offer}', '{offer}' ), array( $cap, $offer ), $kd['headline'] ),
            'Say in two short sentences what you do and who you help. Replace this text with your own words.' => 'Friendly, reliable service from a team that treats every customer like a neighbour. Get in touch today and see the difference.',
            'Get in touch' => 'Get in touch',
            'from happy customers' => 'from happy customers',
            'Our partners and recognitions' => 'Our partners and recognitions',
            'Everything you need, in one place' => 'Why people choose us',
            'Four clear reasons customers choose you. Replace each one with your own.' => 'What you can expect every time you deal with us.',
            'Clear advice' => 'Experienced team',
            'We listen first, then explain your options in plain words.' => 'Qualified people who have done this many times and take pride in doing it well.',
            'Fair prices' => 'Clear prices',
            'You know what it costs before any work starts.' => 'You know what it costs before we start. No surprises and nothing hidden.',
            'Quick replies' => 'Quick response',
            'Send a message and hear back from a real person.' => 'Send us a message and we reply the same working day.',
            'h3:Careful work' => 'Local and personal',
            'Every detail is checked before we call it done.' => 'Proudly serving ' . $where . ' with service you can walk in and talk about.',
            'Built by people who care about the job' => 'A local team that cares about the details',
            'Tell your story here: how you started, what you learned and why customers come back.' => 'We started small, with a simple idea: do the work properly and treat people fairly. That is still how we work today.',
            'Add one line about where your business is today.' => 'Today we look after customers across ' . $where . ' and many of them come back year after year.',
            'Friendly advice from people who know the work' => 'Clear advice with no pressure',
            'Careful work, checked before we finish' => 'Careful work, checked before we finish',
            'Replies within one business day' => 'We answer within one working day',
            'Clear prices agreed up front' => 'Fair prices, explained up front',
            'Meet the team' => 'Meet the team',
            'What our customers say' => 'What our customers say',
            'Paste a real customer review here. Two short sentences work best.' => 'Sample review: replace this with something a real customer has said about you.',
            'Add what a happy customer said about your work, in their own words.' => 'Sample review: replace this with something a real customer has said about you.',
            'Show a third review here, ideally about a different service.' => 'Sample review: replace this with something a real customer has said about you.',
            'Ready to get started?' => 'Ready to get started?',
            'Tell us what you need and we will get back to you today.' => 'Tell us what you need and we will get back to you today.',
            'Call us' => 'Call us',
            'Free 14-day trial · No credit card · Cancel anytime' => 'No obligation · Honest advice · Quick reply',
            'Limited offer' => 'Get in touch',
            'The people behind your project' => 'The people you will meet',
            'A small team of experienced people. You always speak to someone who can help.' => 'A small team of experienced people. You always speak to someone who can help.',
            'Founder & CEO' => 'Owner',
            'Team lead' => 'Team lead',
            'Specialist' => 'Specialist',
            'Customer care' => 'Customer care',
            'From first call to finished in four weeks' => 'How we work with you',
            'We listen first, so we understand exactly what you need.' => 'We listen first, so we understand exactly what you need.',
            'You get a clear plan and price, and we adjust it together.' => 'We agree a clear plan and a fair price before anything starts.',
            'We do the work carefully and keep you updated.' => 'We do the work carefully and keep you updated along the way.',
            'We walk you through the result and check back later.' => 'We check everything with you and stay in touch afterwards.',
            'SEO' => 'Second service',
            'Content' => 'Fourth service',
            'Blog' => 'Advice',
            'From first call to finished job in four steps' => 'How it works in four steps',
            'No jargon and no long meetings. A simple way of working.' => 'No jargon and no pressure, just a clear way of working.',
            'Tell us about your project' => 'Get in touch',
            'A short call or a quick form. We learn what you need.' => 'A short call or message. We learn what you need.',
            'We plan the work' => 'We agree a plan',
            'You get a clear plan and price, and we adjust it together.' => 'You get a clear proposal and price, with no obligation.',
            'You review everything' => 'We do the work',
            'See the result, ask for changes and approve it.' => 'Done carefully, on time, with updates as we go.',
            'We finish and follow up' => 'You are happy',
            'We hand over, check back and help with anything that comes up.' => 'We check you are satisfied and are here if you need anything else.',
            'Simple pricing that scales with you' => 'Clear prices, no surprises',
            'Sample plans. Replace the names, prices and features with your own.' => 'Sample prices: replace them with your own.',
            'For a single, simple job.' => 'For simple, one-off needs.',
            'Our most popular choice.' => 'Our most popular choice.',
            'For regular, ongoing work.' => 'For bigger or regular work.',
            'One visit' => 'Initial consultation',
            'Written quote' => 'Written quote',
            'Standard service' => 'Standard service',
            'Email support' => 'Phone and email help',
            'Up to five visits' => 'Extended service',
            'Priority booking' => 'Priority booking',
            'Free follow-up' => 'Follow-up check',
            'Priority support' => 'Extra attention',
            'Unlimited visits' => 'Regular visits',
            'Yearly review' => 'Written reports',
            'One point of contact' => 'A named contact',
            'Questions, answered' => 'Questions we hear often',
            'The questions people usually ask first. Something else on your mind?' => 'The things people usually ask before they get in touch. Something else on your mind?',
            'How long does a job take?' => 'How do I get started?',
            'Most jobs are finished within two weeks of the first call. Small ones can be ready in days. Replace this with your own timing.' => 'Call or send a message. We will ask a few questions, give you honest advice and agree the next step with you.',
            'How much will it cost?' => 'How much does it cost?',
            'You get a clear written price before any work starts. Replace this with how you charge.' => 'Prices depend on what you need. We always give you a clear price before any work starts.',
            'Which areas do you cover?' => 'Where are you based?',
            'List the towns or areas you serve here, and say what happens outside them.' => 'We are in ' . $where . ' and happy to help customers nearby.',
            'What happens after the job?' => 'When are you open?',
            'We check back with you and fix anything that was missed. Replace this with your own aftercare.' => 'Our opening hours are on the contact page. Outside those hours, leave a message and we will reply the next working day.',
            'Can you help with urgent work?' => 'Can I ask for something special?',
            'Call us and we will tell you the earliest time we can come. Replace this with your own answer.' => 'Yes. Tell us what you have in mind and we will do our best to make it work.',
            'Let us talk about your project' => 'Let us talk about what you need',
            'Tell us what you are trying to build. We reply within one business day with honest advice and a fixed quote.' => 'Tell us what you are looking for. We reply within one working day with honest advice.',
            'What do you need?' => 'What can we help with?',
            'Project details' => 'Your message',
            'One line that says what you do and where you do it.' => 'Friendly, reliable service you can count on.',
            'Product' => 'Services',
            'Features' => 'What we do',
            'Pricing' => 'Prices',
            'Changelog' => 'Our work',
            'Roadmap' => 'Reviews',
            'Resources' => 'Information',
            'Documentation' => 'Questions',
            'Tutorials' => 'Guides',
            'Community' => 'News',
            'Company' => 'Business',
            'Careers' => 'Jobs',
            'Press' => 'Press',
            'Terms' => 'Terms',
            'Services' => $kd['page'],
            'Our work' => $kd['work'],
            'Their town or business' => 'Customer', 'Their town or business' => 'Customer', 'Their town or business' => 'Customer',
            'What our customers say' => 'What our customers say',
            'Founder &amp; CEO' => 'Owner',
            'Free 14-day trial &middot; No credit card &middot; Cancel anytime' => 'No obligation &middot; Honest advice &middot; Quick reply',
            '12 Main Street, Your City' => '12 Main Street, ' . $where,
            'Quality' => $kd['marquee'][0], 'Care' => $kd['marquee'][1], 'Trust' => $kd['marquee'][2], 'Experience' => $kd['marquee'][3], 'Service' => $kd['marquee'][4],
            'h2:Honest advice' => $kd['steps'][0][0], 'We tell you what you need and what you do not.' => $kd['steps'][0][1],
            'h2:Careful work' => $kd['steps'][1][0], 'Every detail checked before we call it done.' => $kd['steps'][1][1],
            'h2:Friendly people' => $kd['steps'][2][0], 'The same familiar faces, every single time.' => $kd['steps'][2][1],
        );
        return array_merge( $q, AI_Site_Importer_Sites::copy( $kind ) );
    }

    /**
     * Sections inserted later from the editor get the same plain wording and
     * the site's brand, but only on sites that were built here.
     */
    public static function localize( $html ) {
        $profile = get_option( 'smwp_site_profile', null );
        if ( ! is_array( $profile ) ) {
            return $html;
        }
        $copy = self::copy( (string) ( $profile['offer'] ?? '' ), (string) ( $profile['city'] ?? '' ), (string) ( $profile['kind'] ?? 'general' ) );
        return self::fill( $html, (string) get_option( 'blogname', 'My Business' ), '', '', $copy );
    }

    /** Entrance motion for components that do not move by themselves. */
    private static function add_motion( $id, $html ) {
        $own = array( 'hero-scene', 'hero-full', 'scroll-story', 'hscroll-gallery', 'marquee', 'counters', 'reveal-rows', 'big-statement', 'hero-slider', 'cards-slider', 'testimonial-carousel', 'tabs-showcase', 'gallery-lightbox', 'before-after', 'video-modal', 'announcement-bar', 'floating-contact', 'aurora-hero', 'spotlight-cards', 'tilt-cards', 'flip-cards', 'accordion-slider', 'card-stack', 'container-scroll', 'clip-reveal', 'orbit', 'focus-cards', 'moving-cards', 'pricing-toggle', 'nav-floating', 'hero-lamp', 'hero-grid', 'beam-timeline', 'filter-grid', 'countdown', 'coverflow', 'quote-wizard', 'drift-columns', 'masonry', 'avatar-trust', 'circular-badge', 'style-kit', 'calm-toggle', 'cookie-bar', 'price-estimator', 'progress-rings', 'testimonial-stack', 'toc-spy', 'tag-cloud', 'divider-wave', 'divider-curve', 'divider-slant', 'video-lite', 'tabs-slide', 'announcement-rotate', 'nav-simple', 'nav-dark', 'footer-mega', 'footer-simple', 'footer-cta' );
        if ( in_array( $id, array( 'hero-split', 'hero-center', 'hero-minimal', 'hero-lead-form', 'page-title' ), true ) ) {
            return preg_replace( '/<h1(?![^>]*data-ais-)([^>]*)>/', '<h1$1 data-ais-split>', $html, 1 );
        }
        if ( in_array( $id, $own, true ) ) {
            return $html;
        }
        $style = self::design()['motion'];
        return 'none' === $style ? $html : AI_Site_Importer_Motion::motionize( $html, $style );
    }

    private static function fill( $html, $brand, $title, $intro = '', $copy = array() ) {
        foreach ( $copy as $from => $to ) {
            if ( preg_match( '/^h[23]:/', $from ) ) {
                $tag  = '<' . substr( $from, 0, 2 ) . '>';
                $html = str_replace( $tag . substr( $from, 3 ) . '<', $tag . esc_html( $to ) . '<', $html );
                continue;
            }
            $html = str_replace( '>' . $from . '<', '>' . esc_html( $to ) . '<', $html );
        }
        $html  = str_replace( array( '+1 (000) 000-0000', 'tel:+10000000000' ), array( 'Add your phone number', esc_url( AI_Site_Importer_Sites::url( 'contact' ) ) ), $html );
        $brand = esc_html( $brand );
        $html  = str_replace( array( 'YourBrand', 'Yourbrand', 'yourbrand' ), array( $brand, $brand, sanitize_title( $brand ) ), $html );
        if ( '' !== $title ) {
            $html = str_replace( 'Page title', esc_html( $title ), $html );
        }
        if ( '' !== $intro ) {
            $html = str_replace( 'One short line that tells visitors what they will find on this page.', esc_html( $intro ), $html );
        }
        return $html;
    }

    /**
     * The markup and styles of a layout, without storing anything. The page
     * maker and the preview both use this, so they always show the same.
     *
     * @return array html, css
     */
    public static function compose( $title, $layout, $brand, $with_frame ) {
        $profile = self::profile();
        $kind    = (string) ( $profile['kind'] ?? 'general' );
        $copy    = self::copy( (string) ( $profile['offer'] ?? '' ), (string) ( $profile['city'] ?? '' ), $kind );
        $layouts = self::layouts();
        // A single ready section, such as the product page.
        if ( ! isset( $layouts[ $layout ] ) && isset( AI_Site_Importer_Sections::added()[ $layout ] ) ) {
            $layouts[ $layout ] = array( $title, '', array( $layout ), '' );
        }
        if ( ! isset( $layouts[ $layout ] ) ) {
            $layout = 'blank';
        }
        list( , , $ids, $intro ) = $layouts[ $layout ];
        $kinds = self::kinds();
        if ( 'home' === $layout && isset( $kinds[ $kind ] ) ) {
            $ids = $kinds[ $kind ]['home'];
        }
        if ( $with_frame ) {
            $ids = array_merge( array( 'nav-simple' ), $ids, array( 'footer-mega' ) );
        }
        $html = '';
        $css  = '';
        $at   = 'home' === $layout ? 0 : 1 + (int) array_search( $layout, array_keys( $layouts ), true );
        foreach ( $ids as $id ) {
            $section = AI_Site_Importer_Sections::get( $id );
            if ( ! $section ) {
                continue;
            }
            $piece = self::fill( $section['html'], $brand, $title, $intro, $copy );
            if ( $profile ) {
                $piece = AI_Site_Importer_Sites::dress( $id, $piece, isset( $kinds[ $kind ] ) ? $kind : 'general', $at );
            }
            $piece = self::add_motion( $id, $piece );
            $html .= ( $profile ? AI_Site_Importer_Sites::write( $piece, AI_Site_Importer_Sites::details() ) : $piece ) . "\n";
            $css  .= '/*ais-s:' . $id . "*/\n" . $section['css'] . "\n";
        }
        return array( $html, $css );
    }

    /** What a page made here keeps in its head. */
    public static function page_head( $css ) {
        return '<meta name="viewport" content="width=device-width, initial-scale=1"><style id="ais-page-css">' . "\n" . $css . '</style>';
    }

    /**
     * Makes one page from a layout.
     *
     * @return int Page id, or 0.
     */
    public static function create_page( $title, $slug, $layout, $brand, $with_frame, $status = 'draft', $lang = 'en' ) {
        list( $html, $css ) = self::compose( $title, $layout, $brand, $with_frame );

        $post_id = wp_insert_post( array(
            'post_type'    => 'page',
            'post_status'  => $status,
            'post_title'   => $title,
            'post_name'    => $slug ? sanitize_title( $slug ) : sanitize_title( $title ),
            'post_content' => wp_slash( "<!-- wp:html -->\n" . $html . "<!-- /wp:html -->" ),
        ), true );
        if ( is_wp_error( $post_id ) || ! $post_id ) {
            return 0;
        }

        update_post_meta( $post_id, '_ai_site_importer_page', 1 );
        update_post_meta( $post_id, '_ai_site_importer_source_file', 'built-with-components' );
        update_post_meta( $post_id, self::NATIVE, 1 );
        // The theme's own styles must not repaint a page made from sections.
        update_post_meta( $post_id, '_smwp_keep_layout', 1 );
        update_post_meta( $post_id, '_smwp_lang', $lang );
        $session = class_exists( 'AI_Site_Importer_Parts' ) ? AI_Site_Importer_Parts::primary_session() : '';
        if ( '' !== $session ) {
            update_post_meta( $post_id, '_ai_site_importer_session', $session );
        }
        update_post_meta( $post_id, '_ai_site_importer_head', wp_slash( self::page_head( $css ) ) );
        return (int) $post_id;
    }

    public static function kind_design( $kind ) {
        return array_intersect_key( self::kinds()[ $kind ], array_flip( array( 'accent', 'ink', 'body', 'heading', 'theme', 'motion' ) ) );
    }

    /** Layout => title and address of the pages of a small website. */
    public static function site_pages( $kind ) {
        return array( 'home' => array( 'Home', 'home' ), 'about' => array( 'About', 'about' ), 'services' => array( self::kinds()[ $kind ]['page'], 'services' ), 'contact' => array( 'Contact', 'contact' ) );
    }

    public static function site_parts( $brand, $offer, $city, $kind, $details = null ) {
        $copy = self::copy( $offer, $city, $kind );
        $out  = array();
        foreach ( array( 'header' => 'nav-simple', 'footer' => 'footer-mega' ) as $which => $id ) {
            $s             = AI_Site_Importer_Sections::get( $id );
            $out[ $which ] = array( 'html' => AI_Site_Importer_Sites::write( AI_Site_Importer_Sites::$which( self::fill( $s['html'], $brand, '', '', $copy ), $brand, $city, $kind ), $details ?? AI_Site_Importer_Sites::details() ), 'css' => $s['css'] );
        }
        return $out;
    }

    /**
     * A small website: Home, About, Services and Contact, one shared header
     * and footer, the home page as the front page.
     *
     * @return int Home page id.
     */
    public static function create_site( $brand, $offer = '', $city = '', $kind = 'auto', $look = 'match', $details = null ) {
        $brand = trim( $brand ) ? trim( $brand ) : 'My Business';
        $kind  = self::pick_kind( $kind, $offer );
        // An address that a page of your own already has is left to it.
        $slugs = array();
        foreach ( self::site_pages( $kind ) as $layout => $meta ) {
            $there = get_page_by_path( $meta[1] );
            if ( 'home' !== $layout && $there && ! get_post_meta( $there->ID, self::NATIVE, true ) ) {
                $slugs[ $layout ] = $meta[1] . '-new';
            }
        }
        update_option( 'smwp_site_profile', array( 'offer' => $offer, 'city' => $city, 'kind' => $kind, 'slugs' => $slugs, 'details' => $details ? AI_Site_Importer_Sites::clean_details( $details ) : AI_Site_Importer_Sites::details() ) );
        if ( 'keep' !== $look ) {
            update_option( self::DESIGN, self::kind_design( $kind ) );
        }
        update_option( 'blogname', $brand );
        AI_Site_Importer_Sites::addresses();
        AI_Site_Importer_Sites::$making = true;

        foreach ( self::site_parts( $brand, $offer, $city, $kind ) as $which => $part ) {
            AI_Site_Importer_Parts::save( $which, $part['html'], true, AI_Site_Importer_Chrome::SESSION, array( 'css' => $part['css'] ) );
        }
        update_option( AI_Site_Importer_Chrome::MODE, 'on' );

        $made = array();
        foreach ( self::site_pages( $kind ) as $layout => $meta ) {
            $existing = get_page_by_path( $meta[1] );
            if ( $existing && ! get_post_meta( $existing->ID, self::NATIVE, true ) ) {
                $meta[1] .= '-new';
                $old      = get_page_by_path( $meta[1] );
                if ( $old && get_post_meta( $old->ID, self::NATIVE, true ) ) {
                    wp_trash_post( $old->ID );
                }
            } elseif ( $existing ) {
                wp_trash_post( $existing->ID ); // Can be brought back for 30 days.
            }
            $made[ $layout ] = self::create_page( $meta[0], $meta[1], $layout, $brand, false, 'publish' );
        }
        if ( ! empty( $made['home'] ) ) {
            update_option( 'show_on_front', 'page' );
            update_option( 'page_on_front', $made['home'] );
        }
        if ( ! AI_Site_Importer_Sites::nice() ) {
            AI_Site_Importer_Sites::relink( $made );
        }
        AI_Site_Importer_Sites::$making = false;
        update_option( 'smwp_site_setup', array( 'name' => $brand, 'session' => '' ) );
        update_option( 'smwp_site_url', untrailingslashit( home_url() ) );
        return (int) ( $made['home'] ?? 0 );
    }

    /* ---------------------------------------------------------------------
     * Form handling and screen
     * ------------------------------------------------------------------- */

    public static function handle() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Not allowed.', 'ai-site-importer' ), '', array( 'response' => 403 ) );
        }
        check_admin_referer( 'smwp_build' );
        $do   = sanitize_key( $_POST['do'] ?? '' );
        $back = array( 'page' => 'ai-site-build' );

        if ( 'design' === $do ) {
            $design = array(
                'accent'  => sanitize_hex_color( wp_unslash( $_POST['accent'] ?? '' ) ) ?: '#ea580c',
                'ink'     => sanitize_hex_color( wp_unslash( $_POST['ink'] ?? '' ) ) ?: '#0f172a',
                'body'    => sanitize_key( $_POST['body'] ?? 'modern' ),
                'heading' => sanitize_key( $_POST['heading'] ?? 'modern' ),
                'theme'   => sanitize_key( $_POST['theme'] ?? 'clean' ),
                'motion'  => sanitize_key( $_POST['motion'] ?? 'fade-up' ),
            );
            foreach ( array( 'accent', 'ink' ) as $key ) {
                if ( 4 === strlen( $design[ $key ] ) ) {
                    $c = ltrim( $design[ $key ], '#' );
                    $design[ $key ] = '#' . $c[0] . $c[0] . $c[1] . $c[1] . $c[2] . $c[2];
                }
            }
            update_option( self::DESIGN, $design );
            $back['built'] = 'design';
        } elseif ( 'site' === $do ) {
            $home = self::create_site( sanitize_text_field( wp_unslash( $_POST['brand'] ?? '' ) ), sanitize_text_field( wp_unslash( $_POST['offer'] ?? '' ) ), sanitize_text_field( wp_unslash( $_POST['city'] ?? '' ) ), sanitize_key( $_POST['kind'] ?? 'auto' ), sanitize_key( $_POST['look'] ?? 'match' ) );
            if ( $home ) {
                wp_safe_redirect( admin_url( 'admin.php?page=ai-site-editor&post_id=' . $home ) );
                exit;
            }
            $back['built'] = 'failed';
        } elseif ( 'page' === $do ) {
            $title = sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) );
            $title = '' === $title ? 'New page' : $title;
            $slug  = sanitize_title( wp_unslash( $_POST['slug'] ?? '' ) );
            $page  = self::create_page(
                $title,
                $slug,
                sanitize_key( $_POST['layout'] ?? 'empty' ),
                get_bloginfo( 'name' ),
                ! empty( $_POST['frame'] ) && 'on' !== AI_Site_Importer_Chrome::mode()
            );
            if ( $page ) {
                wp_safe_redirect( admin_url( 'admin.php?page=ai-site-editor&post_id=' . $page ) );
                exit;
            }
            $back['built'] = 'failed';
        }
        wp_safe_redirect( add_query_arg( $back, admin_url( 'admin.php' ) ) );
        exit;
    }

    public static function render() {
        $d     = self::design();
        $note  = sanitize_key( $_GET['built'] ?? '' );
        $own   = 'on' === AI_Site_Importer_Chrome::mode();
        $post  = static function ( $do ) {
            return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
                . wp_nonce_field( 'smwp_build', '_wpnonce', true, false )
                . '<input type="hidden" name="action" value="smwp_build"><input type="hidden" name="do" value="' . esc_attr( $do ) . '">';
        };
        if ( 'design' === $note ) {
            echo '<div class="notice notice-success"><p>' . esc_html__( 'Site design saved. Pages made here use it straight away.', 'ai-site-importer' ) . '</p></div>';
        } elseif ( 'failed' === $note ) {
            echo '<div class="notice notice-error"><p>' . esc_html__( 'The page could not be created.', 'ai-site-importer' ) . '</p></div>';
        }
        ?>
        <div class="importer-card" id="smwp-sites" style="margin-bottom:20px;">
            <div class="card-header"><h2><?php esc_html_e( 'Complete websites', 'ai-site-importer' ); ?></h2><span class="badge"><?php esc_html_e( 'Without a shop', 'ai-site-importer' ); ?></span></div>
            <p style="color:#64748b;margin-top:0;"><?php esc_html_e( 'Home, About, Services and Contact with one header and footer. Type your words, look at the design with them, then apply it.', 'ai-site-importer' ); ?></p>
            <div class="smv-words">
                <label><?php esc_html_e( 'Business name', 'ai-site-importer' ); ?><input type="text" data-smv-word="brand" value="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>"></label>
                <label><?php esc_html_e( 'What do you offer? (a few words)', 'ai-site-importer' ); ?><input type="text" data-smv-word="offer" placeholder="family dental care"></label>
                <label><?php esc_html_e( 'City or area (optional)', 'ai-site-importer' ); ?><input type="text" data-smv-word="city" placeholder="Lahore"></label>
                <?php $have = AI_Site_Importer_Sites::details(); ?>
                <label><?php esc_html_e( 'Phone (optional)', 'ai-site-importer' ); ?><input type="tel" data-smv-word="phone" value="<?php echo esc_attr( $have['phone'] ); ?>" placeholder="0300 1234567"></label>
                <label><?php esc_html_e( 'Email for customers (optional)', 'ai-site-importer' ); ?><input type="email" data-smv-word="email" value="<?php echo esc_attr( $have['email'] ); ?>"></label>
                <label><?php esc_html_e( 'Address (optional)', 'ai-site-importer' ); ?><input type="text" data-smv-word="address" value="<?php echo esc_attr( $have['address'] ); ?>"></label>
                <label><?php esc_html_e( 'Colours and fonts', 'ai-site-importer' ); ?><select data-smv-word="look"><option value="match"><?php esc_html_e( 'Those of the design', 'ai-site-importer' ); ?></option><option value="keep"><?php esc_html_e( 'Keep mine', 'ai-site-importer' ); ?></option></select></label>
            </div>
            <div class="smk">
            <?php foreach ( self::kinds() as $kk => $kv ) : ?>
                <article><figure><button type="button" tabindex="-1" aria-hidden="true" data-preview="site:<?php echo esc_attr( $kk ); ?>"><img src="<?php echo esc_url( AI_SITE_IMPORTER_URL . 'assets/store/site-' . $kk . '.webp' ); ?>" alt="" width="480" height="1100" loading="lazy"></button></figure><div><h3><?php echo esc_html( $kv['label'] ); ?></h3><div class="smk-acts"><button type="button" class="button button-primary" data-preview="site:<?php echo esc_attr( $kk ); ?>" aria-label="<?php echo esc_attr( __( 'Preview', 'ai-site-importer' ) . ': ' . $kv['label'] ); ?>"><?php esc_html_e( 'Preview', 'ai-site-importer' ); ?></button><button type="button" class="button" data-preview="site:<?php echo esc_attr( $kk ); ?>" data-apply aria-label="<?php echo esc_attr( __( 'Apply', 'ai-site-importer' ) . ': ' . $kv['label'] ); ?>"><?php esc_html_e( 'Apply', 'ai-site-importer' ); ?></button></div></div></article>
            <?php endforeach; ?>
            </div>
        </div>

        <div class="importer-card" id="smwp-one" style="margin-bottom:20px;">
            <div class="card-header"><h2><?php esc_html_e( 'Add one page', 'ai-site-importer' ); ?></h2><span class="badge"><?php esc_html_e( 'From components', 'ai-site-importer' ); ?></span></div>
            <?php echo str_replace( '<form ', '<form id="smv-page" ', $post( 'page' ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px;">
                    <p><label><strong><?php esc_html_e( 'Page title', 'ai-site-importer' ); ?></strong><br><input type="text" name="title" class="regular-text" style="width:100%" placeholder="Our menu" required></label></p>
                    <p><label><strong><?php esc_html_e( 'Address (optional)', 'ai-site-importer' ); ?></strong><br><input type="text" name="slug" class="regular-text" style="width:100%" placeholder="our-menu"></label></p>
                </div>
                <p><strong><?php esc_html_e( 'Start from', 'ai-site-importer' ); ?></strong></p>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:10px;margin-bottom:12px;">
                    <?php $all_layouts = self::layouts(); $all_layouts = array( 'empty' => $all_layouts['empty'] ) + $all_layouts; foreach ( $all_layouts as $key => $layout ) : ?>
                        <label style="display:block;border:1px solid #dbe4f0;border-radius:12px;padding:12px 14px;background:#fff;cursor:pointer;">
                            <input type="radio" name="layout" value="<?php echo esc_attr( $key ); ?>" <?php checked( 'empty' === $key ); ?>>
                            <strong><?php echo esc_html( $layout[0] ); ?></strong><br><span style="color:#64748b;font-size:12.5px;"><?php echo esc_html( $layout[1] ); ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
                <?php if ( ! $own ) : ?>
                    <p><label><input type="checkbox" name="frame" value="1" checked> <?php esc_html_e( 'Add a header and footer to this page', 'ai-site-importer' ); ?></label></p>
                <?php else : ?>
                    <p class="description"><?php esc_html_e( 'The site header and footer are added automatically.', 'ai-site-importer' ); ?></p>
                <?php endif; ?>
                <button type="button" class="button" data-preview="page:"><?php esc_html_e( 'Preview', 'ai-site-importer' ); ?></button> <button type="submit" class="button button-primary"><?php esc_html_e( 'Create and open in the editor', 'ai-site-importer' ); ?></button>
            </form>
        </div>

        <div class="importer-card" id="smwp-look">
            <div class="card-header"><h2><?php esc_html_e( 'Site design', 'ai-site-importer' ); ?></h2><span class="badge"><?php esc_html_e( 'Colours and fonts', 'ai-site-importer' ); ?></span></div>
            <p style="color:#64748b;margin-top:0;"><?php esc_html_e( 'Applies to every page made with components. Change the accent colour once and buttons, links, labels and highlights in every section follow it. Imported pages keep their own design.', 'ai-site-importer' ); ?></p>
            <?php echo $post( 'design' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
                <div style="display:flex;flex-wrap:wrap;gap:24px;align-items:end;margin-bottom:12px;">
                    <p><label><strong><?php esc_html_e( 'Accent colour', 'ai-site-importer' ); ?></strong><br><input type="color" name="accent" value="<?php echo esc_attr( $d['accent'] ); ?>"></label></p>
                    <p><label><strong><?php esc_html_e( 'Dark colour (text and dark bands)', 'ai-site-importer' ); ?></strong><br><input type="color" name="ink" value="<?php echo esc_attr( $d['ink'] ); ?>"></label></p>
                    <p><label><strong><?php esc_html_e( 'Body font', 'ai-site-importer' ); ?></strong><br><select name="body"><?php foreach ( self::fonts() as $k => $f ) { echo '<option value="' . esc_attr( $k ) . '"' . selected( $d['body'], $k, false ) . '>' . esc_html( $f[0] ) . '</option>'; } ?></select></label></p>
                    <p><label><strong><?php esc_html_e( 'Heading font', 'ai-site-importer' ); ?></strong><br><select name="heading"><?php foreach ( self::fonts() as $k => $f ) { echo '<option value="' . esc_attr( $k ) . '"' . selected( $d['heading'], $k, false ) . '>' . esc_html( $f[0] ) . '</option>'; } ?></select></label></p>
                    <p><label><strong><?php esc_html_e( 'Theme', 'ai-site-importer' ); ?></strong><br><select name="theme"><?php foreach ( self::themes() as $k => $label ) { echo '<option value="' . esc_attr( $k ) . '"' . selected( $d['theme'], $k, false ) . '>' . esc_html( $label ) . '</option>'; } ?></select></label></p>
                    <p><label><strong><?php esc_html_e( 'Entrance motion', 'ai-site-importer' ); ?></strong><br><select name="motion"><?php foreach ( self::motions() as $k => $label ) { echo '<option value="' . esc_attr( $k ) . '"' . selected( $d['motion'], $k, false ) . '>' . esc_html( $label ) . '</option>'; } ?></select></label></p>
                </div>
                <p class="description"><?php esc_html_e( 'Fonts are the ones already on the visitor\'s device, so nothing is downloaded and pages stay fast.', 'ai-site-importer' ); ?></p>
                <button type="submit" class="button button-primary"><?php esc_html_e( 'Save site design', 'ai-site-importer' ); ?></button>
            </form>
        </div>
        <?php
    }
}
