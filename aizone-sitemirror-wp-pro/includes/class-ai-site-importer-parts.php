<?php
/**
 * Global header and footer.
 *
 * An imported site carries its own copy of the header and footer inside every
 * single page, so changing a phone number meant editing it twenty times. This
 * lifts those two regions out into one shared copy: each page keeps a
 * placeholder comment where its header used to be, and the shared markup is
 * injected back in when the page renders.
 *
 * Two rules shape the implementation:
 *
 *  - The page HTML is never round-tripped through DOMDocument. Imported pages
 *    are served byte-for-byte as the AI wrote them ("Exact Copy Mode"), and a
 *    parse/re-serialize cycle quietly rewrites markup. Regions are located by
 *    matching tags and swapped with substr_replace, so every byte outside the
 *    region is untouched.
 *
 *  - The shared markup is stored and injected exactly as it was, with only a
 *    data-ais-part attribute added to its root at render time. No wrapper
 *    element, because a wrapper would break CSS like "body > header".
 *
 * @package AI_Site_Importer
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'AI_Site_Importer_Parts' ) ) {

class AI_Site_Importer_Parts {

    const OPTION          = 'ai_site_importer_parts';
    const OPTION_SESSIONS = 'ai_site_importer_parts_sessions';
    // v6.5.1: one-level undo for shared parts (see save()).
    const OPTION_PREVIOUS = 'ai_site_importer_parts_previous';

    /**
     * The two regions this handles.
     */
    public static function names() {
        return array( 'header', 'footer' );
    }

    public static function placeholder( $which ) {
        return '<!--ais-part:' . $which . '-->';
    }

    /* ---------------------------------------------------------------------
     * Which site's header?
     *
     * A header used to be stored once for the whole WordPress install. Import
     * a second site and the first site's header was injected into every page
     * of the new one - replacing the header those pages arrived with - and
     * deleting the first import left its markup behind, now pointing at a
     * folder that no longer existed. Parts belong to the import they came
     * from, so that is how they are stored.
     * ------------------------------------------------------------------- */

    public static function session_for_page( $page_id ) {
        $session = get_post_meta( (int) $page_id, '_ai_site_importer_session', true );
        return is_string( $session ) ? $session : '';
    }

    /**
     * The import whose header the admin screens should edit: whichever site
     * is actually the front of this install, or the most recent import.
     */
    public static function primary_session() {
        $front_id = (int) get_option( 'page_on_front' );
        if ( $front_id ) {
            $session = self::session_for_page( $front_id );
            if ( '' !== $session ) {
                return $session;
            }
        }

        $history = get_option( '_ai_site_importer_history', array() );
        if ( is_array( $history ) && ! empty( $history ) ) {
            $newest = '';
            $latest = 0;
            foreach ( $history as $session_id => $data ) {
                $when = isset( $data['import_date'] ) ? strtotime( $data['import_date'] ) : 0;
                if ( $when >= $latest ) {
                    $latest = $when;
                    $newest = $session_id;
                }
            }
            if ( '' !== $newest ) {
                return $newest;
            }
        }

        return '';
    }

    /**
     * The chrome a page should wear.
     *
     * Its own import's, when that import has one. Otherwise the site's -
     * because a header is a property of the website, not of the file a page
     * happened to arrive in. A page created from pasted code, or one whose
     * source file simply had no <header> in it, would otherwise render with
     * no header at all and the theme would answer for it.
     */
    public static function effective_session( $page_id ) {
        if ( self::site_chrome() ) {
            return AI_Site_Importer_Chrome::SESSION;
        }

        $session = self::session_for_page( $page_id );

        if ( '' !== $session ) {
            foreach ( self::names() as $which ) {
                if ( self::is_active( $which, $session ) ) {
                    return $session;
                }
            }
        }

        return self::primary_session();
    }

    /**
     * The import being rendered right now, falling back to the primary one.
     */
    private static function site_chrome() {
        return class_exists( 'AI_Site_Importer_Chrome' ) && 'on' === AI_Site_Importer_Chrome::mode();
    }

    public static function current_session() {
        if ( self::site_chrome() ) {
            return AI_Site_Importer_Chrome::SESSION;
        }

        if ( ! empty( $GLOBALS['ai_site_importer_rendering_page_id'] ) ) {
            return self::effective_session( $GLOBALS['ai_site_importer_rendering_page_id'] );
        }

        return self::primary_session();
    }

    /**
     * Whether a page with no header of its own should still get the shared
     * one. On by default: the alternative is one page in a site silently
     * losing its navigation.
     */
    public static function applies_everywhere() {
        return (bool) get_option( 'ai_site_importer_parts_everywhere', 1 );
    }

    private static function all_sessions() {
        $stored = get_option( self::OPTION_SESSIONS, array() );
        if ( ! is_array( $stored ) ) {
            $stored = array();
        }

        // One-time carry-over: an install that predates per-import parts has
        // its single header sitting in the old option. It belongs to whatever
        // site is currently the primary one.
        if ( empty( $stored ) ) {
            $legacy = get_option( self::OPTION, array() );
            if ( is_array( $legacy ) && ( ! empty( $legacy['header']['html'] ) || ! empty( $legacy['footer']['html'] ) ) ) {
                // Only if it still belongs to a site that is here. On an
                // install where a second site was imported over the first,
                // that single stored header is the *old* site's - and handing
                // it to the current one would cement the very bug this split
                // exists to undo.
                foreach ( self::names() as $which ) {
                    if ( ! empty( $legacy[ $which ]['html'] ) && self::markup_is_stale( $legacy[ $which ]['html'] ) ) {
                        unset( $legacy[ $which ] );
                    }
                }

                if ( ! empty( $legacy['header']['html'] ) || ! empty( $legacy['footer']['html'] ) ) {
                    $stored[ self::primary_session() ] = $legacy;
                }
                update_option( self::OPTION_SESSIONS, $stored, false );
            }
        }

        return $stored;
    }

    /**
     * Whether stored markup points at an import folder that is gone.
     *
     * A header left behind by a deleted import renders as unstyled links on
     * every page, because the stylesheet and the logo it names went with the
     * folder.
     */
    public static function markup_is_stale( $html ) {
        if ( ! preg_match_all( '#/imported-sites/([^/"\'\s]+)/#i', (string) $html, $m ) ) {
            return false;
        }

        $upload = wp_upload_dir();
        if ( ! empty( $upload['error'] ) ) {
            return false;
        }

        $base = trailingslashit( $upload['basedir'] ) . 'imported-sites/';

        foreach ( array_unique( $m[1] ) as $folder ) {
            if ( is_dir( $base . $folder ) ) {
                return false;
            }
        }

        return true;
    }

    /**
     * Stored parts for one import, always with both keys present.
     */
    public static function get_all( $session = null ) {
        if ( null === $session ) {
            $session = self::current_session();
        }

        $sessions = self::all_sessions();
        $stored   = isset( $sessions[ $session ] ) ? $sessions[ $session ] : array();
        $parts    = array();

        foreach ( self::names() as $which ) {
            $parts[ $which ] = array(
                'html'    => isset( $stored[ $which ]['html'] ) ? (string) $stored[ $which ]['html'] : '',
                'enabled' => ! empty( $stored[ $which ]['enabled'] ),
                'css'     => isset( $stored[ $which ]['css'] ) ? (string) $stored[ $which ]['css'] : '',
                'links'   => isset( $stored[ $which ]['links'] ) && is_array( $stored[ $which ]['links'] ) ? $stored[ $which ]['links'] : array(),
                'probe'   => isset( $stored[ $which ]['probe'] ) ? (string) $stored[ $which ]['probe'] : '',
                'js'      => isset( $stored[ $which ]['js'] ) && is_array( $stored[ $which ]['js'] ) ? $stored[ $which ]['js'] : array(),
            );
        }

        return $parts;
    }

    public static function get( $which, $session = null ) {
        $all      = self::get_all( $session );
        $defaults = array( 'html' => '', 'enabled' => false, 'css' => '', 'links' => array(), 'probe' => '', 'js' => array() );

        return isset( $all[ $which ] ) ? array_merge( $defaults, $all[ $which ] ) : $defaults;
    }

    public static function is_active( $which, $session = null ) {
        $part = self::get( $which, $session );
        return $part['enabled'] && '' !== trim( $part['html'] );
    }

    /**
     * Store one part. Passing an empty string turns it off.
     */
    public static function save( $which, $html, $enabled = true, $session = null, $styles = null ) {
        if ( ! in_array( $which, self::names(), true ) ) {
            return false;
        }
        if ( null === $session ) {
            $session = self::current_session();
        }

        $sessions = self::all_sessions();
        if ( ! isset( $sessions[ $session ] ) || ! is_array( $sessions[ $session ] ) ) {
            $sessions[ $session ] = array();
        }

        $html = (string) $html;
        if ( ! current_user_can( 'unfiltered_html' ) ) {
            $html = wp_kses_post( $html );
        }
        // v6.5.1: editor assets must never be stored in a shared part - a
        // saved copy of the editor scripts would boot the editor on every
        // public page rendering this header/footer.
        $html = (string) preg_replace( '#<script\b[^>]*\bsrc\s*=\s*["\'][^"\']*ai-site-importer-pro/assets/[^"\']*["\'][^>]*>.*?</script\s*>#is', '', $html );
        $html = (string) preg_replace( '#<link\b[^>]*\bhref\s*=\s*["\'][^"\']*ai-site-importer-pro/assets/[^"\']*["\'][^>]*>#i', '', $html );

        $record = array(
            'html'    => $html,
            'enabled' => ( $enabled && '' !== trim( $html ) ),
        );

        // The rules that dress this part. Passing null leaves whatever is
        // already stored alone, so saving an edited header from the menu
        // screen does not throw its styling away.
        if ( null === $styles && isset( $sessions[ $session ][ $which ] ) ) {
            foreach ( array( 'css', 'links', 'probe', 'js' ) as $key ) {
                if ( isset( $sessions[ $session ][ $which ][ $key ] ) ) {
                    $record[ $key ] = $sessions[ $session ][ $which ][ $key ];
                }
            }
        } elseif ( is_array( $styles ) ) {
            $record['css']   = isset( $styles['css'] ) ? (string) $styles['css'] : '';
            $record['links'] = isset( $styles['links'] ) && is_array( $styles['links'] ) ? $styles['links'] : array();
            $record['probe'] = isset( $styles['probe'] ) ? (string) $styles['probe'] : '';
            $record['js']    = isset( $styles['js'] ) && is_array( $styles['js'] ) ? $styles['js'] : array();
        }

        // v6.5.1: one-level undo. A bad auto-adoption (a breadcrumb saved as
        // the header) or a bad edit used to destroy the good copy with no
        // way back. The previous record is stashed only when the markup
        // actually changed, so routine saves don't churn the option.
        // restore_previous() brings it back.
        if ( isset( $sessions[ $session ][ $which ]['html'] )
            && $sessions[ $session ][ $which ]['html'] !== $record['html'] ) {
            $prev = get_option( self::OPTION_PREVIOUS, array() );
            if ( ! is_array( $prev ) ) {
                $prev = array();
            }
            if ( ! isset( $prev[ $session ] ) || ! is_array( $prev[ $session ] ) ) {
                $prev[ $session ] = array();
            }
            $prev[ $session ][ $which ] = $sessions[ $session ][ $which ];
            update_option( self::OPTION_PREVIOUS, $prev, false );
        }

        $sessions[ $session ][ $which ] = $record;

        return update_option( self::OPTION_SESSIONS, $sessions, false );
    }

    /**
     * v6.5.1: restore the previous revision of a shared part, stashed by
     * save(). Returns false when there is nothing to restore.
     */
    public static function restore_previous( $which, $session = null ) {
        if ( ! in_array( $which, self::names(), true ) ) {
            return false;
        }
        if ( null === $session ) {
            $session = self::current_session();
        }
        $prev = get_option( self::OPTION_PREVIOUS, array() );
        if ( ! is_array( $prev ) || ! isset( $prev[ $session ][ $which ] ) || ! is_array( $prev[ $session ][ $which ] ) ) {
            return false;
        }
        $sessions = self::all_sessions();
        if ( ! isset( $sessions[ $session ] ) || ! is_array( $sessions[ $session ] ) ) {
            $sessions[ $session ] = array();
        }
        $sessions[ $session ][ $which ] = $prev[ $session ][ $which ];
        unset( $prev[ $session ][ $which ] );
        update_option( self::OPTION_PREVIOUS, $prev, false );

        return (bool) update_option( self::OPTION_SESSIONS, $sessions, false );
    }

    /**
     * v6.5.1: health check for the shared-parts linkage. Returns a list of
     * human-readable issue strings; an empty list means nothing was found.
     */
    public static function diagnostics() {
        $issues = array();

        // Pages stranded in an isolated manual_* session: nothing can borrow
        // a header from them and Rebuild cannot see them.
        $isolated = array();
        foreach ( self::imported_page_ids() as $page_id ) {
            $session = self::session_for_page( $page_id );
            if ( 0 === strpos( $session, 'manual_' ) ) {
                $isolated[] = (int) $page_id;
            }
        }
        if ( ! empty( $isolated ) ) {
            $issues[] = sprintf(
                /* translators: %d: number of pages */
                __( '%d page(s) sit in isolated one-page sessions and cannot share the global header/footer. Run the repair below to link them to the site.', 'ai-site-importer' ),
                count( $isolated )
            );
        }

        // Stored parts that look like page furniture rather than chrome.
        foreach ( self::all_sessions() as $session => $parts ) {
            if ( ! is_array( $parts ) ) {
                continue;
            }
            foreach ( self::names() as $which ) {
                if ( 'header' !== $which || empty( $parts[ $which ]['html'] ) ) {
                    continue;
                }
                if ( self::looks_like_page_furniture( (string) $parts[ $which ]['html'] ) ) {
                    $issues[] = __( 'The stored shared header looks like a breadcrumb or pagination nav, not a site header. Reset the linkage below to adopt a real one.', 'ai-site-importer' );
                    break;
                }
            }
        }

        // Sessions with parts but no pages left behind them.
        $live_sessions = array();
        foreach ( self::imported_page_ids() as $page_id ) {
            $live_sessions[ self::session_for_page( $page_id ) ] = true;
        }
        foreach ( self::all_sessions() as $session => $parts ) {
            if ( '' !== $session && AI_Site_Importer_Chrome::SESSION !== $session && ! isset( $live_sessions[ $session ] ) && is_array( $parts ) && ! empty( $parts ) ) {
                $issues[] = sprintf(
                    /* translators: %s: session id */
                    __( 'Stored header/footer data exists for a session (%s) that no longer has any pages.', 'ai-site-importer' ),
                    $session
                );
            }
        }

        return $issues;
    }

    /**
     * v6.5.1: move pages stranded in isolated manual_* sessions into the
     * primary session, then re-run the shared-parts adoption.
     *
     * @return array counts and any error code.
     */
    public static function repair_isolated_sessions() {
        $primary = self::primary_session();
        if ( '' === $primary ) {
            return array( 'pages_moved' => 0, 'error' => 'no-primary-session' );
        }

        $moved = 0;
        foreach ( self::imported_page_ids() as $page_id ) {
            if ( 0 === strpos( self::session_for_page( $page_id ), 'manual_' ) ) {
                update_post_meta( $page_id, '_ai_site_importer_session', $primary );
                $moved++;
            }
        }

        if ( $moved ) {
            self::ensure_global_header();
        }

        return array( 'pages_moved' => $moved );
    }

    /**
     * v6.5.1: drop every stored shared part and adopt fresh ones with the
     * current (fixed) detection. The removed records are backed up as the
     * previous revision first; if nothing can be adopted, the backup is put
     * back rather than leaving every page headerless.
     *
     * @return array result flags.
     */
    public static function reset_linkage() {
        $sessions = self::all_sessions();
        $removed  = array();

        foreach ( $sessions as $session => $parts ) {
            if ( ! is_array( $parts ) ) {
                continue;
            }
            foreach ( self::names() as $which ) {
                if ( isset( $parts[ $which ] ) ) {
                    $removed[ $session ][ $which ] = $parts[ $which ];
                    unset( $sessions[ $session ][ $which ] );
                }
            }
        }

        if ( ! empty( $removed ) ) {
            $prev = get_option( self::OPTION_PREVIOUS, array() );
            if ( ! is_array( $prev ) ) {
                $prev = array();
            }
            foreach ( $removed as $session => $parts ) {
                foreach ( $parts as $which => $record ) {
                    $prev[ $session ][ $which ] = $record;
                }
            }
            update_option( self::OPTION_PREVIOUS, $prev, false );
        }
        update_option( self::OPTION_SESSIONS, $sessions, false );

        $adopted_something = self::ensure_global_header();

        if ( ! $adopted_something && ! empty( $removed ) ) {
            $sessions = self::all_sessions();
            foreach ( $removed as $session => $parts ) {
                foreach ( $parts as $which => $record ) {
                    if ( ! isset( $sessions[ $session ] ) || ! is_array( $sessions[ $session ] ) ) {
                        $sessions[ $session ] = array();
                    }
                    $sessions[ $session ][ $which ] = $record;
                }
            }
            update_option( self::OPTION_SESSIONS, $sessions, false );

            return array( 'reset' => false, 'reason' => 'nothing-adopted' );
        }

        return array( 'reset' => true );
    }

    /**
     * v6.5.1: is there a previous revision available to restore?
     */
    public static function has_previous() {
        $prev = get_option( self::OPTION_PREVIOUS, array() );
        if ( ! is_array( $prev ) ) {
            return false;
        }
        foreach ( $prev as $parts ) {
            if ( is_array( $parts ) && ! empty( $parts ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Drops an import's header and footer.
     *
     * Called when that import is deleted. Without it the markup outlives the
     * files it points at, and every page of whatever site is left renders a
     * header whose stylesheet and logo are gone.
     */
    public static function forget_session( $session ) {
        $sessions = self::all_sessions();
        if ( ! isset( $sessions[ $session ] ) ) {
            return false;
        }

        unset( $sessions[ $session ] );

        return update_option( self::OPTION_SESSIONS, $sessions, false );
    }

    /* ---------------------------------------------------------------------
     * Rendering
     * ------------------------------------------------------------------- */

    /**
     * Swap the placeholders in a page for the shared markup.
     */
    public static function inject( $content ) {
        $session = self::current_session();
        $page_id = ! empty( $GLOBALS['ai_site_importer_rendering_page_id'] )
            ? (int) $GLOBALS['ai_site_importer_rendering_page_id']
            : (int) get_the_ID();
        $mode    = AI_Site_Importer_Chrome::mode();

        foreach ( self::names() as $which ) {
            $token = self::placeholder( $which );
            if ( false === strpos( $content, $token ) ) {
                continue;
            }

            if ( 'off' === $mode ) {
                $html = AI_Site_Importer_Chrome::own_markup( $page_id, $which );
            } elseif ( 'on' === $mode && AI_Site_Importer_Chrome::hidden( $page_id ) ) {
                $html = '';
            } else {
                $part = self::get( $which, $session );
                $html = ( $part['enabled'] && '' !== trim( $part['html'] ) )
                    ? self::mark_root( $part['html'], $which )
                    : '';
            }

            $content = str_replace( $token, $html, $content );
        }

        return $content;
    }

    /**
     * Add data-ais-part to the root element so the visual editor can tell
     * which region is shared. Added at render time only - never stored.
     */
    public static function mark_root( $html, $which ) {
        $trimmed = ltrim( $html );
        if ( '' === $trimmed || '<' !== $trimmed[0] ) {
            return $html;
        }

        $html = self::strip_editor_attributes( $html );

        return preg_replace(
            '/^(\s*<[a-z0-9]+)(\s|>)/i',
            '$1 data-ais-part="' . esc_attr( $which ) . '"$2',
            $html,
            1
        );
    }

    /**
     * preg_replace that returns the subject unchanged when PCRE gives up.
     *
     * These helpers run on stored markup that is then written back to the
     * database. PCRE signals failure on a large subject by returning null,
     * and writing that null back is how a page silently loses its whole head
     * or its header markup, with nothing logged anywhere.
     */
    private static function safe_replace( $pattern, $replacement, $subject ) {
        $result = preg_replace( $pattern, $replacement, (string) $subject );

        if ( null === $result || PREG_NO_ERROR !== preg_last_error() ) {
            return (string) $subject;
        }

        return $result;
    }

    /**
     * Editor interaction attributes must never be present on a public page.
     */
    public static function strip_editor_attributes( $html ) {
        return self::safe_replace(
            '/\s+(?:contenteditable|draggable)\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i',
            '',
            $html
        );
    }

    /**
     * Earlier imports treated all data-* values as URLs. Restore boolean UI
     * state values so mobile menus and sticky controls can work again.
     */
    public static function restore_boolean_data_attributes( $html ) {
        $state_names = 'open|sticky|active|expanded|state';

        $html = self::safe_replace(
            '/(data-(?:' . $state_names . ')\s*=\s*["\'])https?:\/\/[^"\']*\/(true|false)(["\'])/i',
            '$1$2$3',
            $html
        );

        return self::safe_replace(
            '/(\[\s*data-(?:' . $state_names . ')\s*=\s*["\'])https?:\/\/[^"\']*\/(true|false)(["\']\s*\])/i',
            '$1$2$3',
            $html
        );
    }

    /**
     * Does this page use the shared parts?
     */
    public static function page_uses_parts( $page_id ) {
        $content = get_post_field( 'post_content', $page_id );
        foreach ( self::names() as $which ) {
            if ( false !== strpos( (string) $content, self::placeholder( $which ) ) ) {
                return true;
            }
        }
        return false;
    }

    /* ---------------------------------------------------------------------
     * Detection
     * ------------------------------------------------------------------- */

    /**
     * The page's header and footer as they were in the file it was imported
     * from.
     *
     * Rebuilding used to read the page's own content, expanding its
     * placeholders first so there was something to detect. On a site where
     * the stored header belongs to a different import that is circular: the
     * placeholder is filled with the wrong header, the wrong header is
     * detected, and the wrong header is saved back. The button appears to do
     * nothing, forever.
     *
     * The page's original markup is gone - linking replaced it - but the file
     * it came from is still in the uploads folder, and that is the one copy
     * nothing has rewritten.
     *
     * @return string Body markup, or '' when the file cannot be read.
     */
    public static function source_markup( $page_id ) {
        $html = self::source_document( $page_id );
        if ( '' === $html ) {
            return '';
        }

        if ( preg_match( '/<body[^>]*>(.*?)<\/body>/is', $html, $m ) ) {
            return $m[1];
        }

        return $html;
    }

    /**
     * The whole file a page was imported from, head included.
     *
     * The head is what the style capture needs: a template that links a real
     * stylesheet keeps nothing in the body at all.
     */
    public static function source_document( $page_id ) {
        $source_file = (string) get_post_meta( $page_id, '_ai_site_importer_source_file', true );
        if ( '' === $source_file || ! preg_match( '/\.html?$/i', $source_file ) ) {
            return '';
        }

        $session = self::session_for_page( $page_id );
        if ( '' === $session || ! class_exists( 'AI_Site_Importer_Page_Upload' ) ) {
            return '';
        }

        $location = AI_Site_Importer_Page_Upload::session_location( $session );
        if ( is_wp_error( $location ) ) {
            return '';
        }

        $path = trailingslashit( $location['dir'] ) . ltrim( str_replace( '\\', '/', $source_file ), '/' );
        if ( ! is_readable( $path ) ) {
            return '';
        }

        return (string) file_get_contents( $path );
    }

    /**
     * Find the header or footer region in a chunk of page HTML.
     *
     * @return array|null array( 'start' => int, 'length' => int, 'html' => string )
     */
    public static function detect( $html, $which ) {
        foreach ( self::candidate_patterns( $which ) as $pattern ) {
            $span = self::match_span( $html, $pattern );
            if ( $span ) {
                $span['html'] = substr( $html, $span['start'], $span['length'] );
                return $span;
            }
        }

        return null;
    }

    /**
     * Ordered guesses, most reliable first: the semantic element, then the
     * usual id/class names, then a bare <nav> as a last resort for a header.
     */
    private static function candidate_patterns( $which ) {
        // A class is matched as a whole token, never as a substring: \b would
        // treat "header-icon" as a header, because a hyphen is a word
        // boundary. An id must be the whole value for the same reason.
        if ( 'header' === $which ) {
            $names = 'site-header|main-header|page-header|top-header|masthead|navbar|topbar|header';

            return array(
                '#<header\b[^>]*>#i',
                '#<[a-z0-9]+\b[^>]*\bid\s*=\s*(["\'])\s*(?:' . $names . ')\s*\1[^>]*>#i',
                '#<[a-z0-9]+\b[^>]*\bclass\s*=\s*(["\'])(?:[^"\']*\s)?(?:' . $names . ')(?:\s[^"\']*)?\1[^>]*>#i',
                // v6.5.1: a bare <nav> is a last resort, and it must never be
                // a breadcrumb, pagination, or table-of-contents nav - those
                // are page furniture, not the site header. The lookaheads
                // keep them out: adopting a breadcrumb as the shared header
                // is what broke header injection site-wide.
                '#<nav\b(?![^>]*breadcrumb)(?![^>]*pagination)(?![^>]*table-of-contents)[^>]*>#i',
            );
        }

        $names = 'site-footer|main-footer|page-footer|colophon|footer';

        return array(
            '#<footer\b[^>]*>#i',
            '#<[a-z0-9]+\b[^>]*\bid\s*=\s*(["\'])\s*(?:' . $names . ')\s*\1[^>]*>#i',
            '#<[a-z0-9]+\b[^>]*\bclass\s*=\s*(["\'])(?:[^"\']*\s)?(?:' . $names . ')(?:\s[^"\']*)?\1[^>]*>#i',
        );
    }

    /**
     * Locate a complete element, counting nested tags of the same name so a
     * <footer> inside a <footer> cannot end the match early.
     *
     * @return array|null array( 'start' => int, 'length' => int )
     */
    private static function match_span( $html, $open_pattern ) {
        if ( ! preg_match( $open_pattern, $html, $m, PREG_OFFSET_CAPTURE ) ) {
            return null;
        }

        $start = $m[0][1];
        if ( ! preg_match( '/^<([a-z0-9]+)/i', $m[0][0], $tag_match ) ) {
            return null;
        }

        $tag     = strtolower( $tag_match[1] );
        $pattern = '#<(/?)' . preg_quote( $tag, '#' ) . '(?=[\s/>])#i';
        $depth   = 0;
        $offset  = $start;

        while ( preg_match( $pattern, $html, $mm, PREG_OFFSET_CAPTURE, $offset ) ) {
            $pos = $mm[0][1];
            $gt  = strpos( $html, '>', $pos );
            if ( false === $gt ) {
                return null;
            }

            $is_close     = ( '/' === $mm[1][0] );
            $self_closing = ( ! $is_close && '/' === substr( $html, $gt - 1, 1 ) );

            if ( $is_close ) {
                $depth--;
                if ( $depth <= 0 ) {
                    return array(
                        'start'  => $start,
                        'length' => $gt + 1 - $start,
                    );
                }
            } elseif ( ! $self_closing ) {
                $depth++;
            }

            $offset = $gt + 1;
        }

        return null;
    }

    /* ---------------------------------------------------------------------
     * Linking pages to the shared parts
     * ------------------------------------------------------------------- */

    /**
     * Replace a page's own header/footer with the placeholder.
     *
     * @return array which parts were linked, e.g. array( 'header', 'footer' )
     */
    public static function link_page( $page_id ) {
        if ( '' !== AI_Site_Importer_Chrome::mode() ) {
            return array();
        }

        $post = get_post( $page_id );
        if ( ! $post ) {
            return array();
        }

        $content = $post->post_content;
        $linked  = array();
        $session = self::effective_session( $page_id );

        foreach ( self::names() as $which ) {
            if ( ! self::is_active( $which, $session ) ) {
                continue;
            }
            if ( false !== strpos( $content, self::placeholder( $which ) ) ) {
                $linked[] = $which;
                continue;
            }

            $span = self::detect( $content, $which );

            if ( $span ) {
                $content  = substr_replace( $content, self::placeholder( $which ), $span['start'], $span['length'] );
                $linked[] = $which;
                continue;
            }

            if ( ! self::applies_everywhere() ) {
                continue;
            }

            // Nothing to replace, so add it. A header belongs at the top of
            // the page and a footer at the bottom - and a page that arrived
            // without either is exactly the page that needs them supplied.
            $content = ( 'header' === $which )
                ? self::placeholder( $which ) . "\n" . $content
                : $content . "\n" . self::placeholder( $which );

            $linked[] = $which;
        }

        if ( $content !== $post->post_content ) {
            // Slashed, because wp_update_post() unslashes - otherwise every
            // CSS escape in the page would lose its backslash.
            wp_update_post( array(
                'ID'           => $page_id,
                'post_content' => wp_slash( $content ),
            ) );
        }

        return $linked;
    }

    /**
     * Put a real copy of the shared markup back into a page and remove the
     * placeholder, so the page stands on its own again.
     */
    public static function unlink_page( $page_id ) {
        $post = get_post( $page_id );
        if ( ! $post ) {
            return false;
        }

        $content = $post->post_content;
        $changed = false;

        foreach ( self::names() as $which ) {
            $token = self::placeholder( $which );
            if ( false === strpos( $content, $token ) ) {
                continue;
            }

            $part    = self::get( $which );
            $content = str_replace( $token, $part['html'], $content );
            $changed = true;
        }

        if ( $changed ) {
            wp_update_post( array(
                'ID'           => $page_id,
                'post_content' => wp_slash( $content ),
            ) );
        }

        return $changed;
    }

    /**
     * Every imported page and post.
     */
    public static function imported_page_ids( $session = null ) {
        $meta_query = array(
            array(
                'key'   => '_ai_site_importer_page',
                'value' => '1',
            ),
        );

        if ( null !== $session && '' !== $session ) {
            $meta_query[] = array(
                'key'   => '_ai_site_importer_session',
                'value' => $session,
            );
        }

        return get_posts( array(
            'post_type'      => array( 'page', 'post' ),
            'posts_per_page' => -1,
            'post_status'    => array( 'publish', 'draft', 'private', 'pending' ),
            'fields'         => 'ids',
            'meta_query'     => array_merge( $meta_query, array(
                // A popup is stored as an imported page but is never part of
                // the site's chrome, so it must neither supply the shared
                // header and footer nor have them injected into it.
                array(
                    'key'     => '_ais_popup',
                    'compare' => 'NOT EXISTS',
                ),
            ) ),
        ) );
    }

    /**
     * How many imported pages currently use the shared parts.
     */
    public static function linked_count() {
        $count = 0;
        foreach ( self::imported_page_ids() as $pid ) {
            if ( self::page_uses_parts( $pid ) ) {
                $count++;
            }
        }
        return $count;
    }

    /**
     * Create the shared header from one imported page when needed, then link
     * every imported page to that one canonical copy.
     *
     * @return bool Whether a shared header is active after this operation.
     */
    public static function ensure_global_header( $source_id = 0 ) {
        if ( '' !== AI_Site_Importer_Chrome::mode() ) {
            return 'on' === AI_Site_Importer_Chrome::mode();
        }

        $source_id = (int) $source_id;
        if ( ! $source_id ) {
            $page_ids  = self::imported_page_ids();
            $source_id = ! empty( $page_ids ) ? (int) reset( $page_ids ) : 0;
        }
        if ( ! $source_id || ! get_post( $source_id ) ) {
            return false;
        }

        // One header cannot serve two languages: each page keeps its own.
        $langs = array();
        foreach ( self::imported_page_ids( self::session_for_page( $source_id ) ) as $pid ) {
            $langs[ (string) get_post_meta( $pid, '_smwp_lang', true ) ] = true;
        }
        unset( $langs[''] );
        if ( count( $langs ) > 1 ) {
            return false;
        }

        // The header belongs to the import this page came from. Asking "is a
        // header already set" without naming an import was the bug that put
        // one site's header on top of every page of the next site imported.
        $session = self::session_for_page( $source_id );
        $pages   = self::imported_page_ids( $session );

        // Look at the named page first, then at every other page of the same
        // import. A downloaded template often carries its header on the
        // homepage and nowhere else, or on an inner page and not the
        // homepage - and one page having it is enough for the whole site.
        $candidates = array_merge( array( $source_id ), $pages );
        $candidates = array_values( array_unique( array_map( 'intval', $candidates ) ) );

        foreach ( self::names() as $which ) {
            if ( self::is_active( $which, $session ) ) {
                continue;
            }

            foreach ( $candidates as $candidate ) {
                if ( self::adopt( $which, $candidate, $session ) ) {
                    break;
                }
            }

            // v6.5.1: a page from an isolated session (older "New Page from
            // Code" pages each got their own manual_* session) has no
            // siblings to borrow from. If the own-import search found
            // nothing, widen to every imported page on the site before
            // giving up - the shared chrome belongs to the website, not to
            // the import batch.
            if ( ! self::is_active( $which, $session ) ) {
                foreach ( self::imported_page_ids() as $fallback_candidate ) {
                    $fallback_candidate = (int) $fallback_candidate;
                    if ( in_array( $fallback_candidate, $candidates, true ) ) {
                        continue;
                    }
                    if ( self::adopt( $which, $fallback_candidate, $session ) ) {
                        break;
                    }
                }
            }
        }

        if ( ! self::is_active( 'header', $session ) && ! self::is_active( 'footer', $session ) ) {
            return false;
        }

        foreach ( $pages as $page_id ) {
            self::link_page( $page_id );
        }

        return true;
    }

    /**
     * Take a part from one page, with the CSS that styles it, and store it.
     *
     * @return bool Whether anything was found on that page.
     */
    public static function adopt( $which, $page_id, $session = null ) {
        $markup = self::region_from_page( $page_id, $which );
        if ( '' === $markup ) {
            return false;
        }

        // v6.5.1: never adopt page furniture as the site header, even if a
        // pattern matched it. A breadcrumb, pagination or table-of-contents
        // nav is not a header no matter what matched it.
        if ( 'header' === $which && self::looks_like_page_furniture( $markup ) ) {
            return false;
        }

        if ( null === $session ) {
            $session = self::session_for_page( $page_id );
        }

        return (bool) self::save( $which, $markup, true, $session, self::styles_from_page( $page_id, $markup ) );
    }

    /**
     * v6.5.1: does this markup open with a nav that is really page furniture
     * (breadcrumb, pagination, table of contents) rather than a site header?
     * Public so the upgrade routine can spot bad stored headers too.
     */
    public static function looks_like_page_furniture( $markup ) {
        $head = strtolower( substr( ltrim( $markup ), 0, 1200 ) );
        if ( 0 !== strpos( $head, '<nav' ) ) {
            return false;
        }
        return ( false !== strpos( $head, 'breadcrumb' )
            || false !== strpos( $head, 'pagination' )
            || false !== strpos( $head, 'table-of-contents' ) );
    }

    /**
     * The rules a part needs, read from the page it was taken from.
     */
    public static function styles_from_page( $page_id, $markup ) {
        if ( ! class_exists( 'AI_Site_Importer_Part_Styles' ) ) {
            return null;
        }

        $document = self::source_document( $page_id );
        if ( '' === $document ) {
            $post     = get_post( $page_id );
            $document = (string) get_post_meta( $page_id, '_ai_site_importer_head', true )
                . ( $post ? $post->post_content : '' );
        }

        return AI_Site_Importer_Part_Styles::extract( $document, $markup );
    }

    /**
     * The <link> and <style> tags a page needs before it can show the shared
     * parts properly - and nothing at all for a page that already has them.
     *
     * A page that came with its own header still carries its own copy of
     * those rules, so it is left byte for byte as it was.
     */
    public static function style_tags( $page_id ) {
        $session = self::effective_session( $page_id );
        if ( '' === $session ) {
            return '';
        }

        $own  = null;
        $css  = '';
        $tags = array();

        foreach ( self::names() as $which ) {
            if ( ! self::is_active( $which, $session ) ) {
                continue;
            }

            $part = self::get( $which, $session );
            if ( '' === trim( (string) $part['css'] ) && empty( $part['links'] ) ) {
                continue;
            }

            // Already styled? Then this page wrote these rules itself and
            // borrowing another page's copy could only fight with it.
            if ( '' !== (string) $part['probe'] ) {
                if ( null === $own ) {
                    $own = self::page_stylesheet( $page_id );
                }
                if ( false !== strpos( $own, (string) $part['probe'] ) ) {
                    continue;
                }
            }

            foreach ( (array) $part['links'] as $tag ) {
                $tags[ md5( $tag ) ] = $tag;
            }
            $css .= (string) $part['css'];
        }

        if ( '' === $css && empty( $tags ) ) {
            return '';
        }

        $out = implode( "\n", $tags );
        if ( '' !== $css ) {
            // A cascade layer, so these can never outrank the page's own
            // rules. Unlayered CSS always wins over layered CSS whatever the
            // specificity or the order, which means a page that styles
            // something itself keeps its own values and only genuine gaps -
            // a header on a page that never had one - are filled.
            $out .= "\n" . '<style id="ais-part-styles">@layer ais-imported-parts{' . $css . '}</style>';
        }

        return trim( $out );
    }

    /**
     * The scripts a shared part needs, for pages that did not come with them.
     *
     * The menu button in a shared header is inert without the few lines that
     * open it, and those lived in the page the header was taken from. Held
     * back on any page that already has them, the same way the CSS is, so the
     * page that supplied the part is never given a second copy.
     */
    public static function script_tags( $page_id ) {
        $session = self::effective_session( $page_id );
        if ( '' === $session ) {
            return '';
        }

        $own = null;
        $out = '';

        foreach ( self::names() as $which ) {
            if ( ! self::is_active( $which, $session ) ) {
                continue;
            }

            $part = self::get( $which, $session );
            if ( empty( $part['js'] ) ) {
                continue;
            }

            if ( null === $own ) {
                $own = self::page_stylesheet( $page_id );
            }

            foreach ( (array) $part['js'] as $code ) {
                $code = (string) $code;
                if ( '' === trim( $code ) ) {
                    continue;
                }
                // Already on the page - this is the page it came from.
                if ( false !== strpos( $own, $code ) ) {
                    continue;
                }
                $out .= '<script id="ais-part-script">' . $code . '</script>' . "\n";
            }
        }

        return trim( $out );
    }

    /**
     * Everything this page already styles itself with.
     */
    private static function page_stylesheet( $page_id ) {
        $post = get_post( $page_id );

        return (string) get_post_meta( $page_id, '_ai_site_importer_head', true )
            . ( $post ? $post->post_content : '' );
    }

    /**
     * One page's header or footer markup, or '' when it has none.
     *
     * The file the page was imported from is read first: a page that has
     * already been linked no longer holds its own header, only a placeholder,
     * and expanding that would hand back whatever is stored rather than what
     * the page actually came with.
     */
    public static function region_from_page( $page_id, $which ) {
        $html = self::source_markup( $page_id );

        if ( '' === $html ) {
            $post = get_post( $page_id );
            if ( ! $post ) {
                return '';
            }
            $html = (string) $post->post_content;
            if ( false !== strpos( $html, self::placeholder( $which ) ) ) {
                return '';
            }
        }

        $span = self::detect( $html, $which );
        if ( ! $span ) {
            return '';
        }

        $markup = preg_replace( '/\s+data-ais-part=(["\'])[^"\']*\1/i', '', $span['html'] );

        return ( null === $markup ) ? $span['html'] : $markup;
    }
}

}
