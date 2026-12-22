<?php
/**
 * Popups & Modals
 *
 * A popup is just another imported design, so it is stored as a private page
 * carrying the same meta as any other import: the same visual editor opens
 * it, the same media handling applies, the same code view edits it. What
 * this class adds is the part a static HTML file cannot have on its own -
 * when it appears, where it appears, and how often a visitor sees it.
 *
 * The markup is mounted inside a shadow root. An imported popup drags in the
 * stylesheet of the site it came from, and pouring that into a live page
 * would restyle everything around it; a shadow root keeps both sides intact
 * without rewriting a single selector.
 *
 * By Imran Khadim - https://imrankhadim.com
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'AI_Site_Importer_Popups' ) ) {

class AI_Site_Importer_Popups {

    const META_FLAG     = '_ais_popup';
    const META_SETTINGS = '_ais_popup_settings';

    private static $printed = false;

    public static function init() {
        add_action( 'wp_footer', array( __CLASS__, 'render_footer' ), 99 );
        add_action( 'pre_get_posts', array( __CLASS__, 'hide_from_admin_lists' ) );
    }

    /* ======================================================================
       SETTINGS
       ====================================================================== */

    public static function defaults() {
        return array(
            'enabled'       => 1,
            'trigger'       => 'delay',
            'delay'         => 3,
            'scroll'        => 50,
            'selector'      => '',
            'frequency'     => 'session',
            'display'       => 'all',
            'pages'         => array(),
            'devices'       => 'all',
            'position'      => 'center',
            'width'         => 640,
            'overlay'       => 1,
            'overlay_close' => 1,
            'close_button'  => 1,
            'esc_close'     => 1,
            'animation'     => 'fade',
            'auto_close'    => 0,
            'priority'      => 10,
        );
    }

    public static function triggers() {
        return array(
            'load'   => __( 'Immediately on page load', 'ai-site-importer' ),
            'delay'  => __( 'After a delay', 'ai-site-importer' ),
            'scroll' => __( 'After scrolling down the page', 'ai-site-importer' ),
            'exit'   => __( 'On exit intent (mouse leaves the window)', 'ai-site-importer' ),
            'click'  => __( 'When a element is clicked', 'ai-site-importer' ),
        );
    }

    public static function frequencies() {
        return array(
            'always'  => __( 'Every time the page loads', 'ai-site-importer' ),
            'session' => __( 'Once per browsing session', 'ai-site-importer' ),
            'daily'   => __( 'Once every 24 hours', 'ai-site-importer' ),
            'once'    => __( 'Once, ever', 'ai-site-importer' ),
        );
    }

    public static function positions() {
        return array(
            'center'       => __( 'Centred', 'ai-site-importer' ),
            'top'          => __( 'Top bar', 'ai-site-importer' ),
            'bottom'       => __( 'Bottom bar', 'ai-site-importer' ),
            'top-left'     => __( 'Top left corner', 'ai-site-importer' ),
            'top-right'    => __( 'Top right corner', 'ai-site-importer' ),
            'bottom-left'  => __( 'Bottom left corner', 'ai-site-importer' ),
            'bottom-right' => __( 'Bottom right corner', 'ai-site-importer' ),
            'full'         => __( 'Full screen', 'ai-site-importer' ),
        );
    }

    public static function display_rules() {
        return array(
            'all'     => __( 'Everywhere on the site', 'ai-site-importer' ),
            'front'   => __( 'Front page only', 'ai-site-importer' ),
            'include' => __( 'Only on the pages I pick', 'ai-site-importer' ),
            'exclude' => __( 'Everywhere except the pages I pick', 'ai-site-importer' ),
        );
    }

    public static function get_settings( $popup_id ) {
        $stored = get_post_meta( $popup_id, self::META_SETTINGS, true );
        if ( ! is_array( $stored ) ) {
            $stored = array();
        }
        return array_merge( self::defaults(), $stored );
    }

    public static function save_settings( $popup_id, $input ) {
        $defaults  = self::defaults();
        $sanitized = array();

        foreach ( $defaults as $key => $default ) {
            $value = isset( $input[ $key ] ) ? $input[ $key ] : null;

            switch ( $key ) {
                case 'trigger':
                    $sanitized[ $key ] = array_key_exists( $value, self::triggers() ) ? $value : $default;
                    break;
                case 'frequency':
                    $sanitized[ $key ] = array_key_exists( $value, self::frequencies() ) ? $value : $default;
                    break;
                case 'position':
                    $sanitized[ $key ] = array_key_exists( $value, self::positions() ) ? $value : $default;
                    break;
                case 'display':
                    $sanitized[ $key ] = array_key_exists( $value, self::display_rules() ) ? $value : $default;
                    break;
                case 'devices':
                    $sanitized[ $key ] = in_array( $value, array( 'all', 'desktop', 'mobile' ), true ) ? $value : $default;
                    break;
                case 'animation':
                    $sanitized[ $key ] = in_array( $value, array( 'fade', 'slide-up', 'slide-down', 'zoom', 'none' ), true ) ? $value : $default;
                    break;
                case 'selector':
                    // Kept as a raw CSS selector, so strip anything that
                    // could break out of the attribute it is printed into.
                    $sanitized[ $key ] = trim( preg_replace( '/[^A-Za-z0-9 .#_\-\[\]="\':>,()]/', '', (string) $value ) );
                    break;
                case 'pages':
                    $sanitized[ $key ] = array_values( array_filter( array_map( 'absint', (array) $value ) ) );
                    break;
                case 'delay':
                    $sanitized[ $key ] = max( 0, min( 300, (int) $value ) );
                    break;
                case 'scroll':
                    $sanitized[ $key ] = max( 1, min( 100, (int) $value ) );
                    break;
                case 'width':
                    $sanitized[ $key ] = max( 200, min( 2000, (int) $value ) );
                    break;
                case 'auto_close':
                    $sanitized[ $key ] = max( 0, min( 300, (int) $value ) );
                    break;
                case 'priority':
                    $sanitized[ $key ] = max( 0, min( 100, (int) $value ) );
                    break;
                default:
                    $sanitized[ $key ] = ( null !== $value && $value ) ? 1 : 0;
            }
        }

        update_post_meta( $popup_id, self::META_SETTINGS, $sanitized );

        return $sanitized;
    }

    /* ======================================================================
       CRUD
       ====================================================================== */

    /**
     * Stores a popup exactly the way an imported page is stored, so every
     * existing feature - visual editor, code view, media sync, responsive
     * controls - keeps working on it untouched.
     *
     * @param string $title
     * @param string $html         Body markup (a full document is accepted).
     * @param int    $style_source Imported page whose stylesheets to inherit.
     * @param array  $settings
     * @return int|WP_Error
     */
    public static function create( $title, $html, $style_source = 0, $settings = array() ) {
        $title = trim( $title );
        if ( '' === $title ) {
            return new WP_Error( 'ais_popup_title', __( 'Give the popup a name.', 'ai-site-importer' ) );
        }
        if ( '' === trim( $html ) ) {
            return new WP_Error( 'ais_popup_html', __( 'The popup has no HTML.', 'ai-site-importer' ) );
        }

        $head_extra = '';
        if ( preg_match( '/<body[^>]*>(.*?)<\/body>/is', $html, $body_match ) ) {
            if ( preg_match( '/<head[^>]*>(.*?)<\/head>/is', $html, $head_match ) ) {
                $head_extra = $head_match[1];
            }
            $html = $body_match[1];
        }

        $popup_id = wp_insert_post( array(
            'post_title'   => $title,
            'post_name'    => 'ais-popup-' . sanitize_title( $title ),
            'post_status'  => 'private',
            'post_type'    => 'page',
            'post_content' => wp_slash( "<!-- wp:html -->\n" . $html . "\n<!-- /wp:html -->" ),
        ) );

        if ( is_wp_error( $popup_id ) || ! $popup_id ) {
            return is_wp_error( $popup_id ) ? $popup_id : new WP_Error( 'ais_popup_insert', __( 'Could not create the popup.', 'ai-site-importer' ) );
        }

        update_post_meta( $popup_id, '_ai_site_importer_page', 1 );
        update_post_meta( $popup_id, '_ai_site_importer_session', 'popup_' . uniqid() );
        update_post_meta( $popup_id, '_ai_site_importer_source_file', 'popup' );
        update_post_meta( $popup_id, self::META_FLAG, 1 );

        $head = $head_extra;
        if ( $style_source ) {
            $source_head = (string) get_post_meta( $style_source, '_ai_site_importer_head', true );
            if ( $source_head ) {
                $head = $source_head . "\n" . $head_extra;
            }
        }
        if ( '' !== trim( $head ) ) {
            update_post_meta( $popup_id, '_ai_site_importer_head', wp_slash( $head ) );
        }

        self::save_settings( $popup_id, array_merge( self::defaults(), $settings ) );

        return (int) $popup_id;
    }

    public static function is_popup( $post_id ) {
        return (bool) get_post_meta( $post_id, self::META_FLAG, true );
    }

    /**
     * @param bool $only_enabled Skip popups whose master switch is off.
     * @return WP_Post[]
     */
    public static function all( $only_enabled = false ) {
        $popups = get_posts( array(
            'post_type'      => 'page',
            'post_status'    => array( 'private', 'publish', 'draft' ),
            'posts_per_page' => 100,
            'meta_key'       => self::META_FLAG,
            'meta_value'     => '1',
            'orderby'        => 'date',
            'order'          => 'DESC',
            'suppress_filters' => false,
        ) );

        if ( ! $only_enabled ) {
            return $popups;
        }

        $active = array();
        foreach ( $popups as $popup ) {
            $settings = self::get_settings( $popup->ID );
            if ( ! empty( $settings['enabled'] ) ) {
                $active[] = $popup;
            }
        }

        return $active;
    }

    public static function delete( $popup_id ) {
        if ( ! self::is_popup( $popup_id ) ) {
            return false;
        }
        return (bool) wp_delete_post( $popup_id, true );
    }

    /**
     * Popups are pages, so without this they clutter the Pages list with
     * entries whose permalink nobody should ever visit.
     */
    public static function hide_from_admin_lists( $query ) {
        if ( ! is_admin() || ! $query->is_main_query() ) {
            return;
        }
        global $pagenow;
        if ( 'edit.php' !== $pagenow || 'page' !== $query->get( 'post_type' ) ) {
            return;
        }

        // Same trap as above: an unset meta_query casts to array(''), and an
        // empty string is not a clause the meta parser can make sense of.
        $meta_query   = array_filter( (array) $query->get( 'meta_query' ), 'is_array' );
        $meta_query[] = array(
            'key'     => self::META_FLAG,
            'compare' => 'NOT EXISTS',
        );
        $query->set( 'meta_query', $meta_query );
    }

    /* ======================================================================
       DISPLAY RULES
       ====================================================================== */

    /**
     * @param int $popup_id
     * @param int $context_page_id The page currently being printed.
     */
    public static function should_display( $popup_id, $context_page_id = 0 ) {
        $settings = self::get_settings( $popup_id );

        if ( empty( $settings['enabled'] ) ) {
            return false;
        }
        // A popup must never appear inside itself, or inside the editor
        // iframe that is being used to design it.
        if ( $context_page_id && (int) $context_page_id === (int) $popup_id ) {
            return false;
        }
        if ( isset( $_GET['ai_site_edit_mode'] ) && '1' === $_GET['ai_site_edit_mode'] ) {
            return false;
        }

        switch ( $settings['display'] ) {
            case 'front':
                return is_front_page();

            case 'include':
                return in_array( (int) $context_page_id, array_map( 'intval', $settings['pages'] ), true );

            case 'exclude':
                return ! in_array( (int) $context_page_id, array_map( 'intval', $settings['pages'] ), true );
        }

        return true;
    }

    /* ======================================================================
       RENDERING
       ====================================================================== */

    /**
     * wp_footer entry point - covers pages rendered by the active theme.
     */
    public static function render_footer() {
        if ( is_admin() ) {
            return;
        }
        self::render_for_request( get_queried_object_id() );
    }

    /**
     * Prints every popup that qualifies for this request.
     *
     * Called directly by the standalone renderer too, because an imported
     * page is printed without wp_footer().
     *
     * @param int $context_page_id The page being printed.
     */
    public static function render_for_request( $context_page_id = 0 ) {
        if ( self::$printed ) {
            return;
        }

        $popups = self::all( true );
        if ( empty( $popups ) ) {
            return;
        }

        $payload = array();

        foreach ( $popups as $popup ) {
            if ( ! self::should_display( $popup->ID, $context_page_id ) ) {
                continue;
            }
            $payload[] = $popup;
        }

        if ( empty( $payload ) ) {
            return;
        }

        self::$printed = true;

        usort( $payload, function ( $a, $b ) {
            $pa = (int) self::get_settings( $a->ID )['priority'];
            $pb = (int) self::get_settings( $b->ID )['priority'];
            return $pa === $pb ? 0 : ( $pa < $pb ? -1 : 1 );
        } );

        echo "\n<!-- AI to WordPress Converter: popups -->\n";
        echo '<div id="ais-popup-defs" style="display:none !important;" aria-hidden="true">' . "\n";

        foreach ( $payload as $popup ) {
            self::print_definition( $popup );
        }

        echo "</div>\n";
        echo '<style id="ais-popup-host-css">' . self::host_css() . '</style>' . "\n";
        echo '<script id="ais-popup-runtime">' . self::runtime_js() . '</script>' . "\n";
    }

    private static function print_definition( $popup ) {
        $settings = self::get_settings( $popup->ID );

        $config = array(
            'id'           => (int) $popup->ID,
            'trigger'      => $settings['trigger'],
            'delay'        => (int) $settings['delay'],
            'scroll'       => (int) $settings['scroll'],
            'selector'     => $settings['selector'],
            'frequency'    => $settings['frequency'],
            'devices'      => $settings['devices'],
            'position'     => $settings['position'],
            'width'        => (int) $settings['width'],
            'overlay'      => (int) $settings['overlay'],
            'overlayClose' => (int) $settings['overlay_close'],
            'closeButton'  => (int) $settings['close_button'],
            'escClose'     => (int) $settings['esc_close'],
            'animation'    => $settings['animation'],
            'autoClose'    => (int) $settings['auto_close'],
            'label'        => $popup->post_title,
        );

        $content = self::popup_content( $popup );
        $styles  = self::popup_styles( $popup->ID );
        if ( class_exists( 'AI_Site_Importer_Forms' ) && false !== strpos( $content, 'ais' ) ) {
            $content = AI_Site_Importer_Forms::enhance_forms( do_shortcode( $content ) );
            if ( false !== strpos( $content, 'data-ais-form=' ) ) {
                // A popup is a shadow tree: the page's form styles do not reach into it.
                $styles .= '<link rel="stylesheet" href="' . esc_url( AI_SITE_IMPORTER_URL . 'assets/css/ais-forms.css?ver=' . AI_SITE_IMPORTER_VERSION ) . '">';
            }
        }

        // A literal </template> inside user markup would close the wrapper
        // early and spill the popup into the page.
        $content = preg_replace( '#</\s*template#i', '<\\/template', $content );
        $styles  = preg_replace( '#</\s*template#i', '<\\/template', $styles );

        echo '<template class="ais-popup-def" data-ais-popup="' . esc_attr( wp_json_encode( $config ) ) . '">';
        echo $styles;
        echo '<div class="ais-popup-source">' . $content . '</div>';
        echo "</template>\n";
    }

    /**
     * The popup body, run through the same content filters as any imported
     * page so shared header/footer placeholders and editor-state stripping
     * behave identically.
     */
    private static function popup_content( $popup ) {
        $previous = isset( $GLOBALS['ai_site_importer_rendering_page_id'] ) ? $GLOBALS['ai_site_importer_rendering_page_id'] : null;
        $GLOBALS['ai_site_importer_rendering_page_id'] = $popup->ID;

        $content = AI_Site_Importer_Screens::pictures( $popup->post_content );
        $content = str_replace( array( '<!-- wp:html -->', '<!-- /wp:html -->' ), '', $content );

        if ( class_exists( 'AI_Site_Importer_Parts' ) ) {
            $content = AI_Site_Importer_Parts::strip_editor_attributes( $content );
            $content = AI_Site_Importer_Parts::restore_boolean_data_attributes( $content );
        }

        if ( null === $previous ) {
            unset( $GLOBALS['ai_site_importer_rendering_page_id'] );
        } else {
            $GLOBALS['ai_site_importer_rendering_page_id'] = $previous;
        }

        return $content;
    }

    /**
     * Only the stylesheet parts of the popup's stored <head>.
     *
     * Everything else - title, meta, analytics scripts, preloads - belongs
     * to the page it was imported from and has no business being cloned
     * into a shadow root on every page of the site.
     */
    private static function popup_styles( $popup_id ) {
        $head = (string) get_post_meta( $popup_id, '_ai_site_importer_head', true );
        if ( '' === trim( $head ) ) {
            return '';
        }

        $out = '';

        if ( preg_match_all( '#<style\b[^>]*>(.*?)</style\s*>#is', $head, $style_tags ) ) {
            foreach ( $style_tags[1] as $css ) {
                $out .= '<style>' . self::scope_root_selectors( $css ) . '</style>' . "\n";
            }
        }

        if ( preg_match_all( '#<link\b[^>]*>#is', $head, $link_tags ) ) {
            foreach ( $link_tags[0] as $tag ) {
                if ( preg_match( '/rel=["\']?stylesheet/i', $tag ) ) {
                    $out .= "\n" . $tag;
                }
            }
        }

        return $out;
    }

    /**
     * Retargets html/body selectors at the shadow root.
     *
     * An imported design sets its typography on body. Inside a shadow root
     * there is no body, so those rules would simply never fire and the popup
     * would render in the browser's default serif. Pointing them at :host
     * keeps the design's own intent without touching anything else.
     */
    private static function scope_root_selectors( $css ) {
        $scoped = preg_replace_callback(
            '/([{}]|^)([^{}@]+)\{/m',
            function ( $matches ) {
                $selector = preg_replace( '/(^|[\s,>+~])(html|body)\b/i', '$1:host', $matches[2] );
                // "html body" collapses to one host, and :host .x stays as is.
                $selector = preg_replace( '/:host(\s*:host)+/', ':host', $selector );
                return $matches[1] . $selector . '{';
            },
            $css
        );

        return null === $scoped ? $css : $scoped;
    }

    /**
     * Styling for the host element only. Everything inside the popup is the
     * imported design's own business.
     */
    private static function host_css() {
        return '.ais-popup{position:fixed;inset:0;z-index:2147483000;display:none;}'
            . '.ais-popup[data-open="1"]{display:block;}'
            . 'html.ais-popup-lock,body.ais-popup-lock{overflow:hidden !important;}';
    }

    /**
     * Styles injected into each shadow root. Scoped by construction, so they
     * can never reach the page around them.
     */
    private static function shadow_css() {
        // Deliberately not `all: initial`. A shadow root already blocks the
        // page's selectors; blocking inherited font and colour as well would
        // leave any popup whose typography lives in a linked stylesheet
        // rendering in the browser's default serif.
        return ':host{display:block;}'
            . '*,*::before,*::after{box-sizing:border-box;}'
            . '.ais-p-overlay{position:fixed;inset:0;background:rgba(15,23,42,.62);backdrop-filter:blur(2px);}'
            . '.ais-p-wrap{position:fixed;inset:0;display:flex;padding:20px;pointer-events:none;}'
            . '.ais-p-box{position:relative;pointer-events:auto;max-width:100%;max-height:calc(100vh - 40px);overflow:auto;background:#fff;border-radius:14px;box-shadow:0 24px 70px rgba(0,0,0,.28);-webkit-overflow-scrolling:touch;}'
            . '.ais-p-pos-center .ais-p-wrap{align-items:center;justify-content:center;}'
            . '.ais-p-pos-top .ais-p-wrap{align-items:flex-start;justify-content:center;padding:0;}'
            . '.ais-p-pos-top .ais-p-box{max-width:100% !important;width:100%;border-radius:0;}'
            . '.ais-p-pos-bottom .ais-p-wrap{align-items:flex-end;justify-content:center;padding:0;}'
            . '.ais-p-pos-bottom .ais-p-box{max-width:100% !important;width:100%;border-radius:0;}'
            . '.ais-p-pos-top-left .ais-p-wrap{align-items:flex-start;justify-content:flex-start;}'
            . '.ais-p-pos-top-right .ais-p-wrap{align-items:flex-start;justify-content:flex-end;}'
            . '.ais-p-pos-bottom-left .ais-p-wrap{align-items:flex-end;justify-content:flex-start;}'
            . '.ais-p-pos-bottom-right .ais-p-wrap{align-items:flex-end;justify-content:flex-end;}'
            . '.ais-p-pos-full .ais-p-wrap{padding:0;}'
            . '.ais-p-pos-full .ais-p-box{max-width:100% !important;width:100%;height:100vh;max-height:100vh;border-radius:0;}'
            . '.ais-p-close{position:absolute;top:10px;right:10px;z-index:9;width:34px;height:34px;display:flex;align-items:center;justify-content:center;border:0;border-radius:50%;background:rgba(17,24,39,.72);color:#fff;font:700 20px/1 system-ui,sans-serif;cursor:pointer;padding:0;}'
            . '.ais-p-close:hover{background:rgba(17,24,39,.92);}'
            . '.ais-p-anim-fade .ais-p-box{animation:ais-p-fade .28s ease both;}'
            . '.ais-p-anim-zoom .ais-p-box{animation:ais-p-zoom .28s cubic-bezier(.22,1,.36,1) both;}'
            . '.ais-p-anim-slide-up .ais-p-box{animation:ais-p-up .32s cubic-bezier(.22,1,.36,1) both;}'
            . '.ais-p-anim-slide-down .ais-p-box{animation:ais-p-down .32s cubic-bezier(.22,1,.36,1) both;}'
            . '@keyframes ais-p-fade{from{opacity:0}to{opacity:1}}'
            . '@keyframes ais-p-zoom{from{opacity:0;transform:scale(.92)}to{opacity:1;transform:none}}'
            . '@keyframes ais-p-up{from{opacity:0;transform:translateY(28px)}to{opacity:1;transform:none}}'
            . '@keyframes ais-p-down{from{opacity:0;transform:translateY(-28px)}to{opacity:1;transform:none}}'
            . '@media (max-width:600px){.ais-p-wrap{padding:12px;}.ais-p-box{max-width:100% !important;}}'
            . '@media (prefers-reduced-motion:reduce){.ais-p-box{animation:none !important;}}';
    }

    /**
     * The whole client runtime, printed inline.
     *
     * Inline rather than enqueued because the standalone renderer that
     * prints imported pages never calls wp_footer(), so an enqueued file
     * would simply never arrive on the pages that need it most.
     */
    private static function runtime_js() {
        $shadow_css = wp_json_encode( self::shadow_css() );

        return <<<JS
(function(){
"use strict";
var SHADOW_CSS = {$shadow_css};
var defs = document.querySelectorAll('#ais-popup-defs .ais-popup-def');
if (!defs.length) { return; }

function store(){ try { return window.localStorage; } catch(e){ return null; } }
function sess(){ try { return window.sessionStorage; } catch(e){ return null; } }

function seen(cfg){
    var key = 'ais_popup_' + cfg.id;
    if (cfg.frequency === 'always') { return false; }
    if (cfg.frequency === 'session'){
        var ss = sess();
        return !!(ss && ss.getItem(key));
    }
    var ls = store();
    if (!ls) { return false; }
    var raw = ls.getItem(key);
    if (!raw) { return false; }
    if (cfg.frequency === 'once') { return true; }
    var then = parseInt(raw, 10);
    return !isNaN(then) && (Date.now() - then) < 86400000;
}

function remember(cfg){
    var key = 'ais_popup_' + cfg.id;
    if (cfg.frequency === 'session'){
        var ss = sess();
        if (ss) { try { ss.setItem(key, '1'); } catch(e){} }
        return;
    }
    if (cfg.frequency === 'always') { return; }
    var ls = store();
    if (ls) { try { ls.setItem(key, String(Date.now())); } catch(e){} }
}

function deviceAllowed(cfg){
    if (cfg.devices === 'desktop') { return window.matchMedia('(min-width: 782px)').matches; }
    if (cfg.devices === 'mobile')  { return window.matchMedia('(max-width: 781px)').matches; }
    return true;
}

// Scripts cloned through a DocumentFragment are inert; recreating them is
// the only way an imported popup's own behaviour survives the move.
function runScripts(root){
    var scripts = root.querySelectorAll('script');
    for (var i = 0; i < scripts.length; i++){
        var old = scripts[i];
        var fresh = document.createElement('script');
        for (var a = 0; a < old.attributes.length; a++){
            fresh.setAttribute(old.attributes[a].name, old.attributes[a].value);
        }
        fresh.text = old.textContent;
        old.parentNode.replaceChild(fresh, old);
    }
}

function build(tpl, cfg){
    var host = document.createElement('div');
    host.className = 'ais-popup';
    host.setAttribute('data-ais-popup-id', String(cfg.id));
    host.setAttribute('role', 'dialog');
    host.setAttribute('aria-modal', 'true');
    if (cfg.label) { host.setAttribute('aria-label', cfg.label); }
    document.body.appendChild(host);

    var root = host.attachShadow ? host.attachShadow({ mode: 'open' }) : host;
    // Submit events stop at a shadow boundary, so the form script listens here too.
    if (root !== host) {
        (window.aisShadowRoots = window.aisShadowRoots || []).push(root);
        document.dispatchEvent(new CustomEvent('ais-shadow-root', { detail: root }));
    }

    var base = document.createElement('style');
    base.textContent = SHADOW_CSS;
    root.appendChild(base);

    var shell = document.createElement('div');
    shell.className = 'ais-p-shell ais-p-pos-' + cfg.position + ' ais-p-anim-' + cfg.animation;

    if (cfg.overlay){
        var ov = document.createElement('div');
        ov.className = 'ais-p-overlay';
        if (cfg.overlayClose){ ov.addEventListener('click', function(){ close(host, cfg); }); }
        shell.appendChild(ov);
    }

    var wrap = document.createElement('div');
    wrap.className = 'ais-p-wrap';

    var box = document.createElement('div');
    box.className = 'ais-p-box';
    if (cfg.width && cfg.position !== 'full'){ box.style.width = cfg.width + 'px'; }

    if (cfg.closeButton){
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'ais-p-close';
        btn.setAttribute('aria-label', 'Close');
        btn.innerHTML = '&times;';
        btn.addEventListener('click', function(){ close(host, cfg); });
        box.appendChild(btn);
    }

    box.appendChild(tpl.content.cloneNode(true));
    wrap.appendChild(box);
    shell.appendChild(wrap);
    root.appendChild(shell);

    // Anything the designer marked as a closer, plus the conventions the
    // AI-generated markup tends to use already.
    var closers = root.querySelectorAll('[data-ais-close],.ais-close,.popup-close,.modal-close,[data-close-popup]');
    for (var c = 0; c < closers.length; c++){
        closers[c].addEventListener('click', function(e){ e.preventDefault(); close(host, cfg); });
    }

    runScripts(root);

    return host;
}

function open(host, cfg){
    if (host.getAttribute('data-open') === '1') { return; }
    host.setAttribute('data-open', '1');
    if (cfg.overlay && cfg.position !== 'top' && cfg.position !== 'bottom'){
        document.documentElement.classList.add('ais-popup-lock');
    }
    remember(cfg);
    if (cfg.autoClose > 0){
        window.setTimeout(function(){ close(host, cfg); }, cfg.autoClose * 1000);
    }
    document.dispatchEvent(new CustomEvent('ais-popup:open', { detail: { id: cfg.id } }));
}

function close(host, cfg){
    host.removeAttribute('data-open');
    document.documentElement.classList.remove('ais-popup-lock');
    document.dispatchEvent(new CustomEvent('ais-popup:close', { detail: { id: cfg.id } }));
}

for (var i = 0; i < defs.length; i++){
    (function(tpl){
        var cfg;
        try { cfg = JSON.parse(tpl.getAttribute('data-ais-popup')); } catch(e){ return; }
        if (!cfg || !deviceAllowed(cfg)) { return; }

        var manual = (cfg.trigger === 'click');
        if (!manual && seen(cfg)) { return; }

        var host = build(tpl, cfg);

        // A popup can always be opened on demand, whatever its own trigger.
        document.addEventListener('ais-popup:trigger', function(e){
            if (e.detail && parseInt(e.detail.id, 10) === cfg.id){ open(host, cfg); }
        });

        if (cfg.trigger === 'load'){
            open(host, cfg);
        } else if (cfg.trigger === 'delay'){
            window.setTimeout(function(){ open(host, cfg); }, cfg.delay * 1000);
        } else if (cfg.trigger === 'scroll'){
            var fired = false;
            var onScroll = function(){
                if (fired) { return; }
                var doc = document.documentElement;
                var max = (doc.scrollHeight - window.innerHeight) || 1;
                if ((window.pageYOffset / max) * 100 >= cfg.scroll){
                    fired = true;
                    window.removeEventListener('scroll', onScroll);
                    open(host, cfg);
                }
            };
            window.addEventListener('scroll', onScroll, { passive: true });
            onScroll();
        } else if (cfg.trigger === 'exit'){
            var exited = false;
            document.addEventListener('mouseout', function(e){
                if (exited || e.relatedTarget || e.clientY > 8) { return; }
                exited = true;
                open(host, cfg);
            });
        } else if (cfg.trigger === 'click' && cfg.selector){
            document.addEventListener('click', function(e){
                var target = e.target && e.target.closest ? e.target.closest(cfg.selector) : null;
                if (!target) { return; }
                e.preventDefault();
                open(host, cfg);
            });
        }

        if (cfg.escClose){
            document.addEventListener('keydown', function(e){
                if (e.key === 'Escape' || e.keyCode === 27){ close(host, cfg); }
            });
        }
    })(defs[i]);
}
})();
JS;
    }
}

}
