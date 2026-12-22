<?php
/**
 * Turns an imported multi-page HTML site into a configured WordPress site:
 * clean nested URLs, front page, language pairs, redirects from the old .html
 * addresses and sensible names. Nothing here depends on a particular domain.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class AI_Site_Importer_Site_Setup {

    const OPTION = 'smwp_site_setup';

    /** Importing the same website again updates its pages instead of duplicating them. */
    public static function session_for( $dir_path, $session_id, &$parser_options ) {
        $last = get_option( self::OPTION, array() );
        $name = self::site_name( $dir_path );
        if ( $name && ! empty( $last['session'] ) && isset( $last['name'] ) && $last['name'] === $name
            && AI_Site_Importer_Parser::session_pages( $last['session'] ) ) {
            $parser_options['reuse_existing'] = true;
            return $last['session'];
        }
        return $session_id;
    }

    /** Runs after the empty pages exist and before their links are written. */
    public static function prepare( $dir_path, $html_files, $file_mapping, $home_id, $set_front ) {
        global $wp_rewrite;
        // Plain ?page_id= addresses are the one setting search engines and visitors both suffer from.
        if ( '' === (string) get_option( 'permalink_structure' ) ) {
            $wp_rewrite->set_permalink_structure( '/%postname%/' );
            flush_rewrite_rules();
        }

        // A file in a folder becomes a child of that folder's index page.
        $slugs = array();
        foreach ( $html_files as $file ) {
            if ( empty( $file_mapping[ $file ] ) || 'page' !== get_post_type( $file_mapping[ $file ] ) ) {
                continue;
            }
            $id     = (int) $file_mapping[ $file ];
            $name   = strtolower( pathinfo( $file, PATHINFO_FILENAME ) );
            $folder = dirname( $file );
            if ( 'index.html' === $file || 'index.htm' === $file ) {
                continue;
            }
            $parent = 0;
            if ( 'index' === $name ) {
                $slug  = basename( $folder );
                $above = dirname( $folder );
            } else {
                // WordPress reserves numeric slugs for page numbers.
                $slug  = '404' === $name ? 'page-not-found' : $name;
                $above = $folder;
            }
            if ( '.' !== $above && ! empty( $file_mapping[ $above . '/index.html' ] ) ) {
                $parent = (int) $file_mapping[ $above . '/index.html' ];
            }
            $slugs[ $id ] = array( sanitize_title( $slug ), $parent );
        }
        // Move the children out first so top level pages can take their own names.
        uasort( $slugs, static function ( $a, $b ) {
            return ( $b[1] > 0 ) <=> ( $a[1] > 0 );
        } );
        foreach ( $slugs as $id => $want ) {
            wp_update_post( array( 'ID' => $id, 'post_name' => $want[0], 'post_parent' => $want[1] ) );
        }

        // Set before links are rewritten, so links to the home page are "/" and not "/home/".
        if ( $home_id && $set_front ) {
            update_option( 'show_on_front', 'page' );
            update_option( 'page_on_front', $home_id );
        }
    }

    /** Runs once every page has its content. */
    public static function finish( $dir_path, $file_mapping, $pages_created, $home_id, $session_id ) {
        $redirects = (array) get_option( 'smwp_redirects', array() );
        $root_lang = '';
        $pages     = array();
        foreach ( $file_mapping as $file => $id ) {
            if ( isset( $pages[ $id ] ) || ! is_file( trailingslashit( $dir_path ) . $file ) ) {
                continue;
            }
            $html          = (string) file_get_contents( trailingslashit( $dir_path ) . $file );
            $pages[ $id ]  = array( 'file' => $file, 'html' => $html, 'lang' => self::lang( $html ) );
            if ( 'index.html' === $file ) {
                $root_lang = $pages[ $id ]['lang'];
            }
        }

        foreach ( $pages as $id => $page ) {
            $file = $page['file'];
            $html = $page['html'];

            $label = self::label( $html );
            if ( 'index.html' === $file ) {
                $label = 'Home';
            } elseif ( 'index' === strtolower( pathinfo( $file, PATHINFO_FILENAME ) ) && $page['lang'] !== $root_lang ) {
                // The start page of a language folder is called what that language calls "Home".
                foreach ( $pages as $other ) {
                    if ( dirname( $other['file'] ) === dirname( $file ) && preg_match( '#class="crumbs"[^>]*>\s*<a[^>]*>([^<]+)</a>#u', $other['html'], $m ) ) {
                        $label = trim( html_entity_decode( $m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
                        break;
                    }
                }
            }
            if ( '' !== $label ) {
                wp_update_post( array( 'ID' => $id, 'post_title' => wp_slash( $label ) ) );
            }
            update_post_meta( $id, '_smwp_lang', $page['lang'] );

            // The source's own noindex is kept as a setting the owner can switch off.
            if ( preg_match( '#<meta[^>]+name=["\']robots["\'][^>]*content=["\'][^"\']*noindex#i', $html ) ) {
                update_post_meta( $id, '_smwp_noindex', '1' );
            } else {
                delete_post_meta( $id, '_smwp_noindex' );
            }

            $redirects[ '/' . $file ] = (int) $id;

            // "ur/about.html" and "about.html" are the same page in two languages.
            $parts = explode( '/', $file, 2 );
            if ( 2 === count( $parts ) && $page['lang'] && $page['lang'] !== $root_lang && ! empty( $file_mapping[ $parts[1] ] ) ) {
                $base = (int) $file_mapping[ $parts[1] ];
                $alts = (array) get_post_meta( $base, '_smwp_alt', true );
                $alts = array_filter( $alts );
                $alts[ $root_lang ]    = $base;
                $alts[ $page['lang'] ] = (int) $id;
                update_post_meta( $base, '_smwp_alt', $alts );
                update_post_meta( $id, '_smwp_alt', $alts );
            }
        }
        update_option( 'smwp_redirects', $redirects, false );
        update_option( 'smwp_site_url', untrailingslashit( home_url() ) );

        $name = self::site_name( $dir_path );
        update_option( self::OPTION, array( 'name' => $name, 'session' => $session_id ), false );
        if ( $home_id && $name && self::is_fresh( array_keys( $pages_created ) ) ) {
            update_option( 'blogname', $name );
            if ( 'Just another WordPress site' === get_option( 'blogdescription' ) ) {
                update_option( 'blogdescription', '' );
            }
            self::draft_default_content();
        }
        self::cache_rules( $dir_path );
    }

    private static function lang( $html ) {
        return preg_match( '#<html\b[^>]*\blang=["\']([a-zA-Z-]+)["\']#', $html, $m ) ? strtolower( $m[1] ) : '';
    }

    /** The short page name: its breadcrumb, otherwise the title without the site name. */
    private static function label( $html ) {
        if ( preg_match( '#class="crumbs".*?<span aria-current="page">([^<]+)</span>#su', $html, $m ) ) {
            $label = $m[1];
        } elseif ( preg_match( '#<title[^>]*>(.*?)</title>#is', $html, $m ) ) {
            $label = preg_split( '#\s+[|–—]\s+#u', wp_strip_all_tags( $m[1] ) )[0];
        } else {
            return '';
        }
        return trim( html_entity_decode( $label, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
    }

    private static function site_name( $dir_path ) {
        $index = trailingslashit( $dir_path ) . 'index.html';
        if ( ! is_file( $index ) ) {
            return '';
        }
        $html = (string) file_get_contents( $index );
        if ( ! preg_match( '#<meta[^>]+property=["\']og:site_name["\'][^>]*content=["\']([^"\']+)["\']#i', $html, $m ) ) {
            return '';
        }
        return sanitize_text_field( html_entity_decode( $m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
    }

    /** True when WordPress holds nothing but this import and its own samples. */
    private static function is_fresh( $imported ) {
        $others = get_posts( array(
            'post_type'   => array( 'page', 'post' ),
            'post_status' => 'publish',
            'numberposts' => 5,
            'exclude'     => $imported,
            'fields'      => 'ids',
        ) );
        foreach ( $others as $id ) {
            if ( ! self::is_sample( get_post( $id ) ) ) {
                return false;
            }
        }
        return true;
    }

    private static function is_sample( $post ) {
        return in_array( $post->post_name, array( 'sample-page', 'hello-world' ), true ) && $post->post_date === $post->post_modified;
    }

    /** "Hello world!" and "Sample Page" would otherwise be listed in the sitemap. */
    private static function draft_default_content() {
        foreach ( array( 'sample-page' => 'page', 'hello-world' => 'post' ) as $slug => $type ) {
            $found = get_posts( array( 'name' => $slug, 'post_type' => $type, 'post_status' => 'publish', 'numberposts' => 1 ) );
            if ( $found && self::is_sample( $found[0] ) ) {
                wp_update_post( array( 'ID' => $found[0]->ID, 'post_status' => 'draft' ) );
            }
        }
    }

    /** Lets browsers keep the imported images, styles and fonts for a week (Apache and LiteSpeed). */
    private static function cache_rules( $dir_path ) {
        $file = trailingslashit( $dir_path ) . '.htaccess';
        if ( ! file_exists( $file ) ) {
            file_put_contents( $file, "<IfModule mod_headers.c>\n<FilesMatch \"\\.(webp|avif|jpe?g|png|gif|svg|woff2?|css|js)$\">\nHeader set Cache-Control \"public, max-age=604800\"\n</FilesMatch>\n</IfModule>\n" );
        }
    }
}
