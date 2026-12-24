<?php
/**
 * Template Slots
 *
 * An imported site is a set of standalone HTML pages, but WordPress still
 * owns the routes that have no page behind them: a mistyped URL, a search
 * request, an archive listing. Those fall through to the active theme, so a
 * visitor who fat-fingers a URL on a site built entirely from imported HTML
 * suddenly gets Kadence's (or whatever theme's) header, footer and colours -
 * a completely different website.
 *
 * This maps those routes onto imported pages instead. Import a page called
 * "404" or "Page Not Found" and it is picked up automatically; everything
 * else can be assigned by hand. The page is printed through the plugin's own
 * standalone renderer, so the theme never gets a chance to wrap it.
 *
 * By Imran Khadim - https://imrankhadim.com
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'AI_Site_Importer_Templates' ) ) {

class AI_Site_Importer_Templates {

    const OPTION_KEY = 'ai_site_importer_templates';

    /**
     * Every route this plugin can take over.
     *
     * 'auto' lists the slug/title fragments that claim the slot during an
     * import. Only unambiguous names are listed - "blog" or "news" would
     * grab an ordinary page, so the archive slot is assigned by hand.
     */
    public static function slots() {
        $slots = self::core_slots();
        if ( AI_Site_Importer_Shop::on() ) {
            $slots['product'] = array(
                'label'       => __( 'Product page (WooCommerce)', 'ai-site-importer' ),
                'description' => __( 'The design every product wears. "Shop pages" below makes a ready one for you.', 'ai-site-importer' ),
                'auto'        => array(),
                'tokens'      => array(),
            );
            $slots['product_archive'] = array(
                'label'       => __( 'Shop and categories (WooCommerce)', 'ai-site-importer' ),
                'description' => __( 'The shop page and every product category and tag.', 'ai-site-importer' ),
                'auto'        => array(),
                'tokens'      => array(),
            );
        }
        /**
         * Add routes of your own: key => array( label, description, auto, tokens, "is" => callable that returns true on the route ).
         */
        return (array) apply_filters( 'smwp_template_slots', $slots );
    }

    private static function core_slots() {
        return array(
            '404' => array(
                'label'       => __( 'Page Not Found (404)', 'ai-site-importer' ),
                'description' => __( 'Shown whenever a visitor hits a URL that does not exist. Without it your theme takes over and the whole site changes design.', 'ai-site-importer' ),
                'auto'        => array( '404', 'error-404', '404-error', 'page-not-found', 'not-found', 'pagenotfound', 'error-page' ),
                'tokens'      => array( 'ais_home_url', 'ais_search_form', 'ais_requested_url' ),
            ),
            'search' => array(
                'label'       => __( 'Search Results', 'ai-site-importer' ),
                'description' => __( 'Shown for /?s=... searches. Drop the result tokens into your design to list the matches.', 'ai-site-importer' ),
                'auto'        => array( 'search', 'search-results', 'searchresults' ),
                'tokens'      => array( 'ais_search_query', 'ais_search_count', 'ais_search_results', 'ais_search_form' ),
            ),
            'single_post' => array(
                'label'       => __( 'Blog Post', 'ai-site-importer' ),
                'description' => __( 'The design every individual post wears. A downloaded template usually ships this as "blog-single-post.html" - drop the tokens into it where the demo title and body are and every post uses it.', 'ai-site-importer' ),
                'auto'        => array( 'single-post', 'blog-single-post', 'post-single', 'single', 'blog-single', 'blog-details', 'post-details', 'single-blog' ),
                'tokens'      => array( 'ais_post_title', 'ais_post_content', 'ais_post_date', 'ais_post_author', 'ais_post_image', 'ais_post_excerpt' ),
            ),
            'archive' => array(
                'label'       => __( 'Blog / Archive Listing', 'ai-site-importer' ),
                'description' => __( 'Shown for the posts page, categories, tags, authors and date archives.', 'ai-site-importer' ),
                'auto'        => array( 'blog', 'blog-archive', 'archive', 'news', 'articles', 'blog-list', 'blog-grid' ),
                'tokens'      => array( 'ais_archive_title', 'ais_post_list', 'ais_pagination' ),
            ),
            'maintenance' => array(
                'label'       => __( 'Maintenance Mode', 'ai-site-importer' ),
                'description' => __( 'Shown to every visitor while maintenance mode is on. Logged-in administrators always see the real site.', 'ai-site-importer' ),
                'auto'        => array( 'maintenance', 'under-maintenance', 'under-construction' ),
                'tokens'      => array(),
                'toggle'      => 'maintenance_enabled',
            ),
            'coming_soon' => array(
                'label'       => __( 'Coming Soon', 'ai-site-importer' ),
                'description' => __( 'Locks the whole site behind a launch page. Administrators still browse normally.', 'ai-site-importer' ),
                'auto'        => array( 'coming-soon', 'comingsoon', 'launching-soon', 'launch' ),
                'tokens'      => array(),
                'toggle'      => 'coming_soon_enabled',
            ),
            'thank_you' => array(
                'label'       => __( 'Thank You', 'ai-site-importer' ),
                'description' => __( 'A destination page for form and checkout redirects. Its URL is /?ais_template=thank_you or the page\'s own permalink.', 'ai-site-importer' ),
                'auto'        => array( 'thank-you', 'thankyou', 'thanks', 'order-confirmed', 'order-received' ),
                'tokens'      => array( 'ais_home_url' ),
            ),
        );
    }

    public static function defaults() {
        $defaults = array(
            'maintenance_enabled' => 0,
            'coming_soon_enabled' => 0,
            'auto_detect'         => 1,
            // On by default and deliberately so. An empty slot used to mean
            // "let the theme have it", which is the one outcome this whole
            // feature exists to prevent.
            'use_builtin'         => 1,
            'builtin_chrome'      => 0,
            'builtin_accent'      => '',
        );
        foreach ( array_keys( self::slots() ) as $slot ) {
            $defaults[ 'slot_' . $slot ] = 0;
        }
        return $defaults;
    }

    public static function get_settings() {
        $stored = get_option( self::OPTION_KEY, array() );
        if ( ! is_array( $stored ) ) {
            $stored = array();
        }
        return array_merge( self::defaults(), $stored );
    }

    public static function save_settings( $input ) {
        // Designs of a switched-off plugin, such as WooCommerce, wait for it to come back.
        $stored    = get_option( self::OPTION_KEY, array() );
        $sanitized = array_filter( array_diff_key( is_array( $stored ) ? $stored : array(), self::defaults() ), 'is_scalar' );
        foreach ( self::defaults() as $key => $default ) {
            if ( 0 === strpos( $key, 'slot_' ) || 'builtin_chrome' === $key ) {
                $sanitized[ $key ] = isset( $input[ $key ] ) ? absint( $input[ $key ] ) : 0;
                continue;
            }
            if ( 'builtin_accent' === $key ) {
                $hex = isset( $input[ $key ] ) ? sanitize_hex_color( trim( (string) $input[ $key ] ) ) : '';
                $sanitized[ $key ] = $hex ? $hex : '';
                continue;
            }
            $sanitized[ $key ] = ( isset( $input[ $key ] ) && $input[ $key ] ) ? 1 : 0;
        }
        update_option( self::OPTION_KEY, $sanitized, false );
        return $sanitized;
    }

    /**
     * The page assigned to a slot, or 0 when the slot is empty or its page
     * has since been deleted.
     */
    public static function get_slot_page( $slot ) {
        $settings = self::get_settings();
        $page_id  = isset( $settings[ 'slot_' . $slot ] ) ? (int) $settings[ 'slot_' . $slot ] : 0;
        if ( ! $page_id ) {
            return 0;
        }
        $post = get_post( $page_id );
        if ( ! $post || 'trash' === $post->post_status ) {
            return 0;
        }
        return $page_id;
    }

    public static function set_slot_page( $slot, $page_id ) {
        $slots = self::slots();
        if ( ! isset( $slots[ $slot ] ) ) {
            return false;
        }
        $settings = self::get_settings();
        $settings[ 'slot_' . $slot ] = (int) $page_id;
        update_option( self::OPTION_KEY, $settings, false );
        return true;
    }

    /**
     * Which slot, if any, a page currently fills.
     */
    public static function slot_for_page( $page_id ) {
        $settings = self::get_settings();
        foreach ( array_keys( self::slots() ) as $slot ) {
            if ( (int) $settings[ 'slot_' . $slot ] === (int) $page_id ) {
                return $slot;
            }
        }
        return '';
    }

    /**
     * Clears any slot pointing at a page that no longer exists.
     *
     * Deleting an import used to leave its 404 or its post template still
     * assigned, so the route kept trying to render a page that had been
     * removed.
     *
     * @param array $page_ids
     * @return int Slots cleared.
     */
    public static function forget_pages( $page_ids ) {
        $page_ids = array_map( 'intval', (array) $page_ids );
        if ( empty( $page_ids ) ) {
            return 0;
        }

        $settings = self::get_settings();
        $cleared  = 0;

        foreach ( array_keys( self::slots() ) as $slot ) {
            $assigned = (int) $settings[ 'slot_' . $slot ];
            if ( $assigned && in_array( $assigned, $page_ids, true ) ) {
                $settings[ 'slot_' . $slot ] = 0;
                $cleared++;
            }
        }

        if ( $cleared ) {
            update_option( self::OPTION_KEY, $settings, false );
        }

        return $cleared;
    }

    /**
     * Pages currently serving as a template.
     *
     * @return int[]
     */
    public static function assigned_page_ids() {
        $settings = self::get_settings();
        $ids      = array();

        foreach ( array_keys( self::slots() ) as $slot ) {
            $id = (int) $settings[ 'slot_' . $slot ];
            if ( $id ) {
                $ids[] = $id;
            }
        }

        return array_values( array_unique( $ids ) );
    }

    /* ======================================================================
       AUTO-DETECTION
       ====================================================================== */

    /**
     * Claims empty slots from freshly imported pages by slug and title.
     *
     * Only fills slots that are still empty, so re-importing never silently
     * moves a slot the user has already pointed somewhere by hand.
     *
     * @param array $page_ids Post IDs to consider.
     * @return array slot => page_id for everything that was assigned.
     */
    public static function auto_assign( $page_ids ) {
        $settings = self::get_settings();
        if ( empty( $settings['auto_detect'] ) || empty( $page_ids ) ) {
            return array();
        }

        $assigned = array();

        foreach ( self::slots() as $slot => $config ) {
            if ( empty( $config['auto'] ) ) {
                continue;
            }
            if ( self::get_slot_page( $slot ) ) {
                continue;
            }

            foreach ( (array) $page_ids as $page_id ) {
                $post = get_post( $page_id );
                if ( ! $post ) {
                    continue;
                }
                // v6.5.1: pages made by "New Page from Code" are user content
                // (often literally named "blog"), not site templates. Letting
                // auto-assign claim them is what noindexed them at their own
                // URL, so they are never candidates.
                if ( 'created-from-code' === get_post_meta( $page_id, '_ai_site_importer_source_file', true ) ) {
                    continue;
                }
                if ( ! self::name_matches( $post, $config['auto'] ) ) {
                    continue;
                }

                self::set_slot_page( $slot, $page_id );
                $assigned[ $slot ] = (int) $page_id;
                break;
            }
        }

        return $assigned;
    }

    /**
     * Whether a page's slug, title or source filename looks like one of the
     * given names. Punctuation is flattened so "Page Not Found", "page_not
     * _found" and "404.html" all reduce to the same comparable string.
     */
    private static function name_matches( $post, $names ) {
        $candidates = array(
            $post->post_name,
            $post->post_title,
            pathinfo( (string) get_post_meta( $post->ID, '_ai_site_importer_source_file', true ), PATHINFO_FILENAME ),
        );

        $haystack = array();
        foreach ( $candidates as $candidate ) {
            $flat = strtolower( trim( preg_replace( '/[^a-z0-9]+/i', '-', (string) $candidate ), '-' ) );
            if ( '' !== $flat ) {
                $haystack[] = $flat;
            }
        }

        foreach ( (array) $names as $name ) {
            if ( in_array( $name, $haystack, true ) ) {
                return true;
            }
        }

        return false;
    }

    /* ======================================================================
       FRONT-END ROUTING
       ====================================================================== */

    public static function init() {
        add_action( 'pre_get_posts', array( __CLASS__, 'hide_templates_from_page_list' ) );
        add_action( 'template_redirect', array( __CLASS__, 'maybe_render_site_lock' ), 0 );
        add_action( 'template_redirect', array( __CLASS__, 'maybe_render_preview' ), 0 );
        add_action( 'template_redirect', array( __CLASS__, 'maybe_render_route' ), 2 );
    }

    /**
     * Keeps template pages out of the Pages list.
     *
     * A downloaded HTML template ships files like blog-single-post.html and
     * 404.html. They are designs, not pages anybody browses to, and leaving
     * them in the list next to About and Contact is what makes an import look
     * like it went wrong. They stay fully editable from the Templates screen.
     */
    public static function hide_templates_from_page_list( $query ) {
        if ( ! is_admin() || ! $query->is_main_query() ) {
            return;
        }

        global $pagenow;
        if ( 'edit.php' !== $pagenow || 'page' !== $query->get( 'post_type' ) ) {
            return;
        }

        $assigned = self::assigned_page_ids();
        if ( empty( $assigned ) ) {
            return;
        }

        // WP_Query::get() returns '' for a query var that was never set, and
        // casting that to an array yields array('') - one empty element that
        // then travels into the SQL as a post ID of nothing.
        $existing = array_filter( (array) $query->get( 'post__not_in' ) );

        $query->set( 'post__not_in', array_values( array_unique( array_merge( $existing, $assigned ) ) ) );
    }

    /**
     * Lets an administrator look at a template without breaking the site.
     *
     * Checking a 404 design otherwise means typing a bad URL and hoping, and
     * checking maintenance mode means switching it on for real visitors.
     */
    public static function maybe_render_preview() {
        if ( empty( $_GET['ais_preview_template'] ) || ! AI_Site_Importer_Access::full() ) {
            return;
        }

        $slot  = sanitize_key( wp_unslash( $_GET['ais_preview_template'] ) );
        $slots = self::slots();
        if ( ! isset( $slots[ $slot ] ) ) {
            return;
        }

        $page_id = self::get_slot_page( $slot );
        if ( $page_id ) {
            ai_site_importer_output_page_document( $page_id, array(
                'status' => 0,
                'tokens' => self::tokens_for( $slot ),
            ) );
            return;
        }

        if ( self::builtin_available( $slot ) ) {
            AI_Site_Importer_Default_Templates::render( $slot, 0 );
        }
    }

    public static function preview_url( $slot ) {
        return add_query_arg( 'ais_preview_template', $slot, home_url( '/' ) );
    }

    /**
     * What a visitor actually gets for a slot right now.
     *
     * @return array {state: custom|builtin|theme, label: string}
     */
    public static function active_source( $slot ) {
        $page_id = self::get_slot_page( $slot );
        if ( $page_id ) {
            return array(
                'state' => 'custom',
                'label' => sprintf(
                    /* translators: %s: page title */
                    __( 'Your page: %s', 'ai-site-importer' ),
                    get_the_title( $page_id )
                ),
            );
        }

        if ( self::builtin_available( $slot ) ) {
            return array(
                'state' => 'builtin',
                'label' => __( 'Built-in design, matched to your site', 'ai-site-importer' ),
            );
        }

        return array(
            'state' => 'theme',
            'label' => __( 'Your theme handles it', 'ai-site-importer' ),
        );
    }

    /**
     * Maintenance mode / coming soon - these swallow the entire site.
     */
    public static function maybe_render_site_lock() {
        if ( self::viewer_bypasses_lock() ) {
            return;
        }

        $settings = self::get_settings();

        foreach ( array( 'maintenance' => 503, 'coming_soon' => 200 ) as $slot => $status ) {
            $slots  = self::slots();
            $toggle = isset( $slots[ $slot ]['toggle'] ) ? $slots[ $slot ]['toggle'] : '';
            if ( ! $toggle || empty( $settings[ $toggle ] ) ) {
                continue;
            }

            if ( 503 === $status ) {
                header( 'Retry-After: 3600' );
            }

            $page_id = self::get_slot_page( $slot );
            if ( $page_id ) {
                // A site lock is never an indexable view. An unpublished
                // template page is never served - fall through to the
                // built-in design instead of leaking a draft.
                if ( ai_site_importer_output_page_document( $page_id, array(
                    'status'  => $status,
                    'noindex' => true,
                ) ) ) {
                    return;
                }
            }

            if ( self::builtin_available( $slot ) ) {
                AI_Site_Importer_Default_Templates::render( $slot, $status );
                return;
            }

            // The switch is on but there is nothing to show, so let the
            // request through rather than serving a blank page.
            return;
        }
    }

    /**
     * Administrators, and the login screen, must always stay reachable or a
     * site can lock its own owner out.
     */
    private static function viewer_bypasses_lock() {
        // The owner's own export reads the real pages.
        if ( apply_filters( 'ai_site_importer_open_for_export', false ) ) {
            return true;
        }
        if ( is_user_logged_in() && current_user_can( 'edit_posts' ) ) {
            return true;
        }
        if ( ( defined( 'DOING_CRON' ) && DOING_CRON ) || ( defined( 'DOING_AJAX' ) && DOING_AJAX ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
            return true;
        }
        if ( is_admin() || is_feed() || is_robots() || is_preview() ) {
            return true;
        }
        return false;
    }

    /**
     * 404, search and archive routes.
     */
    public static function maybe_render_route() {
        if ( is_admin() || is_feed() || is_robots() || is_embed() ) {
            return;
        }

        $slot   = '';
        $status = 200;

        foreach ( self::slots() as $key => $config ) {
            if ( isset( $config['is'] ) && is_callable( $config['is'] ) && call_user_func( $config['is'] ) ) {
                $slot = sanitize_key( $key );
                break;
            }
        }

        if ( $slot ) {
            // A route of another plugin was recognised.
            $status = 200;
        } elseif ( is_404() ) {
            // First WordPress and other plugins may send an old address to the new one.
            if ( 20 !== $GLOBALS['wp_filter']['template_redirect']->current_priority() ) {
                add_action( 'template_redirect', array( __CLASS__, 'maybe_render_route' ), 20 );
                return;
            }
            $slot   = '404';
            $status = 404;
        } elseif ( AI_Site_Importer_Shop::on() && ( is_product() || ( ( is_shop() || is_product_taxonomy() ) && ! ( is_search() && ! self::get_slot_page( 'product_archive' ) ) ) ) ) {
            // Without a design of yours WooCommerce and the theme show it. The
            // blog list used to answer here, without prices or a cart button.
            $slot = is_product() ? 'product' : 'product_archive';
            if ( ! self::get_slot_page( $slot ) ) {
                return;
            }
            AI_Site_Importer_Shop::prepare();
        } elseif ( is_singular( 'post' ) ) {
            // An imported post renders itself; only a post written in
            // WordPress needs a design borrowed from the template.
            if ( get_post_meta( get_queried_object_id(), '_ai_site_importer_page', true ) ) {
                return;
            }
            $slot = 'single_post';
            if ( ! self::get_slot_page( $slot ) && AI_Site_Importer_Blog::show() ) {
                return;
            }
        } elseif ( is_search() ) {
            $slot = 'search';
        } elseif ( is_home() || is_archive() ) {
            $slot = 'archive';
        }

        if ( ! $slot ) {
            return;
        }

        // The archive slot must never fight the front page, which is a real
        // imported page rendered by the singular renderer.
        if ( 'archive' === $slot && is_front_page() ) {
            return;
        }

        $page_id = self::get_slot_page( $slot );
        if ( $page_id ) {
            // 404 and search are never indexable views; archive and single
            // post routes must stay indexable, so noindex is explicit per
            // route rather than inherited from the template assignment. An
            // unpublished slot page is never served publicly - fall through
            // to the built-in design below instead of leaking it.
            if ( ai_site_importer_output_page_document( $page_id, array(
                // A product is an ordinary page: only the odd routes send their own status.
                'status'  => in_array( $slot, array( 'product', 'product_archive' ), true ) ? 0 : $status,
                'tokens'  => self::tokens_for( $slot ),
                'about'   => in_array( $slot, array( 'product', 'product_archive', 'single_post' ), true ) ? self::about() : null,
                'title'   => in_array( $slot, array( 'product', 'product_archive', 'single_post' ), true ) ? wp_get_document_title() : '',
                'noindex' => in_array( $slot, array( '404', 'search' ), true ),
            ) ) ) {
                return;
            }
        }

        // Nothing assigned. The theme must still not get this route, or one
        // mistyped URL undoes the whole imported design.
        if ( self::builtin_available( $slot ) ) {
            AI_Site_Importer_Default_Templates::render( $slot, $status );
        }
    }

    /**
     * Whether the plugin's own design should cover a slot.
     *
     * Only when the site actually has imported content - on a normal
     * WordPress site the theme's own 404 is the right answer, and hijacking
     * it would be the plugin overstepping.
     */
    public static function builtin_available( $slot ) {
        if ( ! class_exists( 'AI_Site_Importer_Default_Templates' ) ) {
            return false;
        }
        if ( ! AI_Site_Importer_Default_Templates::has_design( $slot ) ) {
            return false;
        }

        $settings = self::get_settings();
        if ( empty( $settings['use_builtin'] ) ) {
            return false;
        }

        // The archive design lists posts; on a site with no posts it would
        // replace the theme's archive with an empty page for no gain.
        if ( 'archive' === $slot && ! wp_count_posts( 'post' )->publish ) {
            return false;
        }

        // There is no sensible built-in design for a blog post: the whole
        // point is the one the user imported. Without a page assigned, the
        // theme's own single.php is the right answer.
        if ( 'single_post' === $slot ) {
            return false;
        }

        return (bool) AI_Site_Importer_Default_Templates::chrome_source_id();
    }

    /* ======================================================================
       TOKENS
       ====================================================================== */

    /**
     * Placeholders a designer can drop anywhere in the imported markup.
     *
     * They are plain text ({{ais_post_list}}), so they survive the visual
     * editor, the HTML code view and any AI tool that generated the page.
     */
    public static function tokens_for( $slot ) {
        $tokens = array(
            '{{ais_home_url}}'      => esc_url( home_url( '/' ) ),
            '{{ais_site_name}}'     => esc_html( get_bloginfo( 'name' ) ),
            '{{ais_search_form}}'   => self::search_form(),
            '{{ais_requested_url}}' => esc_html( self::requested_path() ),
        );

        if ( 'search' === $slot ) {
            global $wp_query;
            $tokens['{{ais_search_query}}']   = esc_html( get_search_query() );
            $tokens['{{ais_search_count}}']   = (string) (int) ( isset( $wp_query->found_posts ) ? $wp_query->found_posts : 0 );
            $tokens['{{ais_search_results}}'] = self::result_list( __( 'Nothing matched that search.', 'ai-site-importer' ) );
        }

        if ( 'single_post' === $slot ) {
            $post_id = get_queried_object_id();
            $tokens['{{ais_post_title}}']   = esc_html( get_the_title( $post_id ) );
            $tokens['{{ais_post_content}}'] = apply_filters( 'the_content', get_post_field( 'post_content', $post_id ) );
            $tokens['{{ais_post_date}}']    = esc_html( get_the_date( '', $post_id ) );
            $tokens['{{ais_post_author}}']  = esc_html( get_the_author_meta( 'display_name', (int) get_post_field( 'post_author', $post_id ) ) );
            $tokens['{{ais_post_excerpt}}'] = esc_html( get_the_excerpt( $post_id ) );
            $tokens['{{ais_post_image}}']   = (string) get_the_post_thumbnail( $post_id, 'large', array( 'class' => 'ais-post-image' ) );
        }

        if ( 'archive' === $slot ) {
            // “Guides”, not “Category: Guides”; the blog itself has the name of its page.
            add_filter( 'get_the_archive_title_prefix', '__return_empty_string' );
            $tokens['{{ais_archive_title}}'] = esc_html( is_home() && get_option( 'page_for_posts' ) ? get_the_title( (int) get_option( 'page_for_posts' ) ) : wp_strip_all_tags( get_the_archive_title() ) );
            remove_filter( 'get_the_archive_title_prefix', '__return_empty_string' );
            $about = is_category() || is_tag() ? trim( wp_strip_all_tags( (string) term_description() ) ) : '';
            $tokens['{{ais_archive_text}}']  = esc_html( '' === $about && is_home() ? AI_Site_Importer_Blog::get()['intro'] : $about );
            $tokens['{{ais_blog_chips}}']    = AI_Site_Importer_Blog::chips();
            $tokens['{{ais_post_list}}']     = self::result_list( __( 'No posts here yet.', 'ai-site-importer' ), true );
            $tokens['{{ais_pagination}}']    = self::pagination();
        }

        return $tokens;
    }

    /** The product, article or category a design is showing, for search engines and shared links. */
    public static function about() {
        $id = is_singular() ? get_queried_object_id() : 0;
        if ( $id ) {
            $text = get_post_field( 'post_excerpt', $id ) ?: excerpt_remove_blocks( strip_shortcodes( get_post_field( 'post_content', $id ) ) );
            return array( 'url' => get_permalink( $id ), 'title' => get_the_title( $id ), 'type' => 'product' === get_post_type( $id ) ? 'product' : 'article', 'image' => (string) get_the_post_thumbnail_url( $id, 'large' ), 'description' => post_password_required( $id ) ? '' : $text );
        }
        $term = get_queried_object();
        $link = $term instanceof WP_Term ? get_term_link( $term ) : ( function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' ) );
        $page = max( 1, (int) get_query_var( 'paged' ) );
        return array( 'url' => 1 < $page ? get_pagenum_link( $page, false ) : ( is_string( $link ) ? $link : home_url( '/' ) ), 'title' => AI_Site_Importer_Live::archive_title(), 'type' => 'website', 'image' => '', 'description' => $term instanceof WP_Term ? $term->description : '' );
    }

    public static function about_tags( array $a ) {
        $text = wp_html_excerpt( trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $a['description'] ) ) ), 155, '…' );
        $out  = '<link rel="canonical" href="' . esc_url( $a['url'] ) . '">' . "\n" . ( '' === $text ? '' : '<meta name="description" content="' . esc_attr( $text ) . '">' . "\n" );
        foreach ( array( 'og:type' => $a['type'], 'og:site_name' => get_bloginfo( 'name' ), 'og:title' => wp_strip_all_tags( $a['title'] ), 'og:description' => $text, 'og:url' => $a['url'], 'og:image' => $a['image'] ) as $name => $value ) {
            $out .= '' === (string) $value ? '' : '<meta property="' . $name . '" content="' . esc_attr( $value ) . '">' . "\n";
        }
        return $out;
    }

    private static function requested_path() {
        $uri  = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
        $path = wp_parse_url( $uri, PHP_URL_PATH );

        return is_string( $path ) ? $path : '';
    }

    private static function search_form() {
        return '<form role="search" method="get" class="ais-template-search" action="' . esc_url( home_url( '/' ) ) . '">'
            . '<input type="search" class="ais-template-search-field" name="s" value="' . esc_attr( get_search_query() ) . '" placeholder="' . esc_attr__( 'Search this site...', 'ai-site-importer' ) . '" />'
            . '<button type="submit" class="ais-template-search-submit">' . esc_html__( 'Search', 'ai-site-importer' ) . '</button>'
            . '</form>';
    }

    /**
     * The main query rendered as a neutral, class-hooked list so the
     * imported design can style it however it likes.
     */
    private static function result_list( $empty_text, $blog = false ) {
        global $wp_query;

        if ( empty( $wp_query ) || ! $wp_query->have_posts() ) {
            return '<p class="ais-template-empty">' . esc_html( $empty_text ) . '</p>';
        }

        $out = '<div class="ais-template-results">';

        while ( $wp_query->have_posts() ) {
            $wp_query->the_post();
            if ( $blog && 'post' === get_post_type() ) {
                $out .= AI_Site_Importer_Blog::card( get_post(), 'h2', 0 === $wp_query->current_post );
                continue;
            }

            $thumb = get_the_post_thumbnail( get_the_ID(), 'medium_large', array( 'class' => 'ais-template-result-image', 'loading' => 'lazy' ) );

            $out .= '<article class="ais-template-result">';
            if ( $thumb ) {
                $out .= '<a class="ais-template-result-thumb" href="' . esc_url( get_permalink() ) . '">' . $thumb . '</a>';
            }
            $out .= '<div class="ais-template-result-body">';
            $out .= '<h2 class="ais-template-result-title"><a href="' . esc_url( get_permalink() ) . '">' . esc_html( get_the_title() ) . '</a></h2>';
            $out .= '<p class="ais-template-result-meta"><time datetime="' . esc_attr( get_the_date( 'c' ) ) . '">' . esc_html( get_the_date() ) . '</time></p>';
            $out .= '<p class="ais-template-result-excerpt">' . esc_html( wp_trim_words( get_the_excerpt(), 28 ) ) . '</p>';
            $out .= '<a class="ais-template-result-link" href="' . esc_url( get_permalink() ) . '">' . esc_html__( 'Read more', 'ai-site-importer' ) . '</a>';
            $out .= '</div></article>';
        }

        $out .= '</div>';
        wp_reset_postdata();

        return $out;
    }

    private static function pagination() {
        $links = paginate_links( array(
            'type'      => 'list',
            'prev_text' => __( 'Previous', 'ai-site-importer' ),
            'next_text' => __( 'Next', 'ai-site-importer' ),
        ) );

        if ( ! $links ) {
            return '';
        }

        return '<nav class="ais-template-pagination">' . $links . '</nav>';
    }
}

}
