<?php
/**
 * v15.25.0: the blog. Writing without the WordPress screens, a post page in
 * the look of the website, and blog sections that show the newest posts by
 * themselves. Everything is an ordinary WordPress post, so it also works in
 * WordPress itself and stays when this plugin goes.
 */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Blog {

    const OPTION = 'smwp_blog';
    const LIVE   = 'data-posts="live"';

    public static function register() {
        add_action( 'admin_menu', array( __CLASS__, 'menu' ), 31 );
        add_action( 'wp_ajax_smwp_blog', AI_Site_Importer_Trouble::safe( array( __CLASS__, 'ajax' ), 'wp_ajax_smwp_blog' ) );
    }

    public static function get() {
        $o = get_option( self::OPTION, array() );
        return ( is_array( $o ) ? $o : array() ) + array( 'on' => 0, 'author' => 1, 'share' => 1, 'more' => 1, 'toc' => 0, 'progress' => 1, 'intro' => '', 'menu' => 0 );
    }

    public static function on() {
        return (bool) self::get()['on'];
    }

    public static function url( $args = array() ) {
        return add_query_arg( array( 'page' => 'ai-site-blog' ) + $args, admin_url( 'admin.php' ) );
    }

    /** Where all posts stand. '' = nowhere yet. */
    public static function home() {
        if ( 'page' !== get_option( 'show_on_front' ) ) {
            return home_url( '/' );
        }
        $id = (int) get_option( 'page_for_posts' );
        return $id && 'publish' === get_post_status( $id ) ? (string) get_permalink( $id ) : '';
    }

    /* ---- The post, as a visitor sees it ------------------------------------------------ */

    /** @return bool false = the theme shows it, as before. */
    public static function show() {
        $id   = get_queried_object_id();
        $page = self::on() ? AI_Site_Importer_Default_Templates::chrome_source_id() : 0;
        if ( ! $page || post_password_required( $id ) ) {
            return false;
        }
        $look = AI_Site_Importer_Post_Templates::get_selected();
        $css  = AI_Site_Importer_Default_Templates::own_css();
        $css .= AI_Site_Importer_Blog_Templates::css( 'classic' ) . AI_Site_Importer_Post_Templates::css( $look ) . (string) file_get_contents( AI_SITE_IMPORTER_PATH . 'assets/css/blog.css' );
        if ( is_singular() && comments_open( $id ) && get_option( 'thread_comments' ) ) {
            wp_enqueue_script( 'comment-reply' );
        }
        return ai_site_importer_output_page_document( $page, array(
            'content'    => AI_Site_Importer_Default_Templates::framed( self::post( $id, $look ) ),
            'extra_head' => AI_Site_Importer_Default_Templates::borrowed_styles( $page ) . '<style id="smwp-blog">' . $css . '</style>',
            'title'      => wp_get_document_title(),
            'about'      => AI_Site_Importer_Templates::about(),
            'cache'      => true,
        ) );
    }

    private static function post( $id, $look ) {
        $set  = self::get();
        $home = self::home();
        $cat  = self::first_cat( $id );
        $p    = get_post( $id );
        if ( AI_Site_Importer_Post_Templates::is_custom_design( $look ) ) {
            $main = '<main class="ais-post--' . esc_attr( $look ) . '">' . AI_Site_Importer_Post_Templates::article_html( $id, array( 'show_toc' => $set['toc'], 'show_author' => $set['author'], 'show_share' => $set['share'], 'show_reading_time' => 1 ) + AI_Site_Importer_Article_Template::defaults() ) . '</main>';
        } else {
            $text = self::text( $id );
            $list = array();
            if ( $set['toc'] ) {
                $text = self::anchors( $text, $list );
            }
            $min  = max( 1, (int) round( count( preg_split( '/\s+/u', trim( wp_strip_all_tags( $text ) ) ) ) / 210 ) );
            $path = '<nav class="smb-path" aria-label="' . esc_attr__( 'You are here', 'ai-site-importer' ) . '"><a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html__( 'Home', 'ai-site-importer' ) . '</a>'
                . ( $home && home_url( '/' ) !== $home ? '<a href="' . esc_url( $home ) . '">' . esc_html( get_the_title( (int) get_option( 'page_for_posts' ) ) ) . '</a>' : '' )
                . ( $cat ? '<a href="' . esc_url( get_category_link( $cat ) ) . '">' . esc_html( $cat->name ) . '</a>' : '' ) . '</nav>';
            $who  = get_the_author_meta( 'display_name', $p->post_author );
            $main = '<main class="smb-post"><article><header>' . $path . '<h1>' . esc_html( get_the_title( $id ) ) . '</h1>'
                . ( has_excerpt( $id ) ? '<p class="smb-lead">' . esc_html( get_the_excerpt( $id ) ) . '</p>' : '' )
                . '<p class="smb-meta">' . ( $set['author'] && '' !== $who ? '<span>' . esc_html( $who ) . '</span>' : '' )
                . '<time datetime="' . esc_attr( get_the_date( 'c', $id ) ) . '">' . esc_html( get_the_date( '', $id ) ) . '</time>'
                /* translators: %d: minutes */
                . '<span>' . esc_html( sprintf( _n( '%d minute to read', '%d minutes to read', $min, 'ai-site-importer' ), $min ) ) . '</span></p></header>'
                . ( has_post_thumbnail( $id ) ? '<figure class="smb-pic">' . get_the_post_thumbnail( $id, '1536x1536', array( 'loading' => 'eager', 'fetchpriority' => 'high', 'sizes' => '(max-width:1100px) 100vw, 1060px' ) ) . '</figure>' : '' )
                . ( 1 < count( $list ) ? self::contents( $list ) : '' )
                . '<div class="smb-text">' . $text . '</div>' . self::foot( $id, $set ) . '</article></main>';
        }
        return ( $set['progress'] ? '<div class="smb-read" aria-hidden="true"></div>' : '' ) . $main . ( $set['more'] ? self::more( $id ) : '' ) . self::comments( $id );
    }

    private static function text( $id ) {
        $p = get_post( $id );
        setup_postdata( $GLOBALS['post'] = $p ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride
        // Words typed without the editor have empty lines instead of paragraphs.
        has_blocks( $p ) || has_filter( 'the_content', 'wpautop' ) || add_filter( 'the_content', 'wpautop' );
        $text = (string) apply_filters( 'the_content', $p->post_content );
        remove_filter( 'the_content', 'wpautop' );
        $text .= wp_link_pages( array( 'echo' => 0, 'before' => '<p class="smb-pages">', 'after' => '</p>' ) );
        wp_reset_postdata();
        return $text;
    }

    private static function anchors( $html, &$list ) {
        $used = array();
        return (string) preg_replace_callback( '~<h([23])\b([^>]*)>(.*?)</h\1>~is', static function ( $m ) use ( &$list, &$used ) {
            $words = trim( wp_strip_all_tags( $m[3] ) );
            if ( '' === $words ) {
                return $m[0];
            }
            $id = preg_match( '~\sid="([^"]+)"~', $m[2], $has ) ? $has[1] : ( sanitize_title( $words ) ?: 'part' );
            for ( $n = 2, $base = $id; isset( $used[ $id ] ); $n++ ) {
                $id = $base . '-' . $n;
            }
            $used[ $id ] = true;
            $list[]      = array( $id, $words, (int) $m[1] );
            return $has ? $m[0] : '<h' . $m[1] . ' id="' . esc_attr( $id ) . '"' . $m[2] . '>' . $m[3] . '</h' . $m[1] . '>';
        }, $html );
    }

    private static function contents( array $list ) {
        $out = '';
        foreach ( $list as $l ) {
            $out .= '<li' . ( 3 === $l[2] ? ' class="is-sub"' : '' ) . '><a href="#' . esc_attr( $l[0] ) . '">' . esc_html( $l[1] ) . '</a></li>';
        }
        return '<nav class="smb-toc" aria-label="' . esc_attr__( 'In this article', 'ai-site-importer' ) . '"><b>' . esc_html__( 'In this article', 'ai-site-importer' ) . '</b><ol>' . $out . '</ol></nav>';
    }

    private static function foot( $id, $set ) {
        $out  = '';
        $tags = get_the_tags( $id );
        if ( $tags && ! is_wp_error( $tags ) ) {
            $out .= '<p class="smb-tags">';
            foreach ( $tags as $t ) {
                $out .= '<a href="' . esc_url( get_tag_link( $t ) ) . '">' . esc_html( $t->name ) . '</a>';
            }
            $out .= '</p>';
        }
        if ( $set['share'] ) {
            $u    = rawurlencode( get_permalink( $id ) );
            $t    = rawurlencode( html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' ) );
            $out .= '<p class="smb-share"><b>' . esc_html__( 'Share', 'ai-site-importer' ) . '</b>';
            foreach ( array( 'WhatsApp' => 'https://api.whatsapp.com/send?text=' . $t . '%20' . $u, 'Facebook' => 'https://www.facebook.com/sharer/sharer.php?u=' . $u, 'X' => 'https://twitter.com/intent/tweet?url=' . $u . '&text=' . $t, 'LinkedIn' => 'https://www.linkedin.com/sharing/share-offsite/?url=' . $u ) as $name => $to ) {
                $out .= '<a href="' . esc_url( $to ) . '" target="_blank" rel="noopener nofollow">' . esc_html( $name ) . '</a>';
            }
            $out .= '</p>';
        }
        $who  = get_post_field( 'post_author', $id );
        $bio  = get_the_author_meta( 'description', $who );
        if ( $set['author'] && '' !== trim( (string) $bio ) ) {
            $out .= '<aside class="smb-who">' . get_avatar( $who, 64 ) . '<div><b>' . esc_html( get_the_author_meta( 'display_name', $who ) ) . '</b><p>' . wp_kses_post( $bio ) . '</p></div></aside>';
        }
        return '' === $out ? '' : '<footer class="smb-foot">' . $out . '</footer>';
    }

    /** Three others: of the same category first, then the newest. */
    private static function more( $id ) {
        $ask  = array( 'post_type' => 'post', 'post_status' => 'publish', 'has_password' => false, 'numberposts' => 3, 'exclude' => array( $id ), 'suppress_filters' => false );
        $cats = wp_get_post_categories( $id );
        $list = $cats ? get_posts( $ask + array( 'category__in' => $cats ) ) : array();
        if ( 3 > count( $list ) ) {
            $ask['exclude']     = array_merge( array( $id ), wp_list_pluck( $list, 'ID' ) );
            $ask['numberposts'] = 3 - count( $list );
            $list               = array_merge( $list, get_posts( $ask ) );
        }
        if ( ! $list ) {
            return '';
        }
        $out = '';
        foreach ( $list as $p ) {
            $out .= self::card( $p, 'h3' );
        }
        return '<section class="smb-more ais-blog ais-blog--classic"><div class="ais-blog__body"><h2>' . esc_html__( 'Read next', 'ai-site-importer' ) . '</h2><div class="ais-template-results">' . $out . '</div></div></section>';
    }

    /** A card of the blog list. */
    public static function card( $p, $tag = 'h2', $first = false ) {
        $url = esc_url( get_permalink( $p ) );
        $cat = self::first_cat( $p->ID );
        $has = self::picture( $p );
        $pic = is_string( $has ) ? '<img class="ais-template-result-image" src="' . esc_url( $has ) . '" alt="" loading="lazy" decoding="async">' : wp_get_attachment_image( $has, 'medium_large', false, array( 'class' => 'ais-template-result-image', 'alt' => '' ) + ( $first ? array( 'loading' => 'eager', 'fetchpriority' => 'high' ) : array( 'loading' => 'lazy' ) ) + array( 'decoding' => 'async', 'sizes' => $first ? '(max-width:960px) 100vw, 640px' : '(max-width:620px) 100vw, (max-width:960px) 50vw, 380px' ) );
        $pic = $pic ? $pic : '<img class="ais-template-result-image" src="' . esc_attr( self::blank( $p ) ) . '" alt="" width="640" height="400">';
        return '<article class="ais-template-result">'
            . '<a class="ais-template-result-thumb" href="' . $url . '" tabindex="-1" aria-hidden="true">' . $pic . '</a>'
            . '<div class="ais-template-result-body"><p class="ais-template-result-meta">' . ( $cat ? '<a class="ais-template-result-cat" href="' . esc_url( get_category_link( $cat ) ) . '">' . esc_html( $cat->name ) . '</a>' : '' )
            . '<time datetime="' . esc_attr( get_the_date( 'c', $p ) ) . '">' . esc_html( get_the_date( '', $p ) ) . '</time></p>'
            . '<' . $tag . ' class="ais-template-result-title"><a href="' . $url . '">' . esc_html( get_the_title( $p ) ) . '</a></' . $tag . '>'
            . '<p class="ais-template-result-excerpt">' . esc_html( self::brief( $p ) ) . '</p>'
            . '<a class="ais-template-result-link" href="' . $url . '" aria-label="' . esc_attr( get_the_title( $p ) ) . '">' . esc_html__( 'Read more', 'ai-site-importer' ) . '</a></div></article>';
    }

    /** The main picture, or else the first one in the text. @return int|string number in the Media Library, address or 0 */
    private static function picture( $p ) {
        $id = get_post_thumbnail_id( $p );
        if ( $id ) {
            return (int) $id;
        }
        if ( ! preg_match( '~<img\b[^>]*>~i', $p->post_content, $m ) ) {
            return 0;
        }
        if ( preg_match( '~\bwp-image-(\d+)~', $m[0], $n ) && wp_attachment_is_image( (int) $n[1] ) ) {
            return (int) $n[1];
        }
        return preg_match( '~\ssrc=["\'](https?://[^"\']+|/[^"\']+)~i', $m[0], $n ) ? html_entity_decode( $n[1], ENT_QUOTES, 'UTF-8' ) : 0;
    }

    private static function brief( $p, $words = 28 ) {
        $t = '' !== trim( $p->post_excerpt ) ? $p->post_excerpt : excerpt_remove_blocks( strip_shortcodes( $p->post_content ) );
        // Two paragraphs are not one word.
        $t = preg_replace( '~<(?=/?(?:address|article|br|div|figcaption|h[1-6]|li|p|section|td|th|blockquote)\b)~i', ' <', $t );
        return wp_trim_words( html_entity_decode( $t, ENT_QUOTES, 'UTF-8' ), $words );
    }

    /** The one a visitor should see: not “Uncategorized”. */
    private static function first_cat( $id ) {
        foreach ( (array) get_the_category( $id ) as $c ) {
            if ( 'uncategorized' !== $c->slug ) {
                return $c;
            }
        }
        return null;
    }

    private static function comments( $id ) {
        $list = get_comments( array( 'post_id' => $id, 'status' => 'approve', 'order' => 'ASC', 'include_unapproved' => array_filter( array( is_user_logged_in() ? get_current_user_id() : wp_get_unapproved_comment_author_email() ) ) ) );
        if ( ! $list && ! comments_open( $id ) ) {
            return '';
        }
        ob_start();
        echo '<section class="smb-talk" id="comments"><div class="smb-in">';
        if ( $list ) {
            /* translators: %d: number of comments */
            echo '<h2>' . esc_html( sprintf( _n( '%d comment', '%d comments', count( $list ), 'ai-site-importer' ), count( $list ) ) ) . '</h2><ol class="smb-said">';
            wp_list_comments( array( 'avatar_size' => 44, 'format' => 'html5', 'style' => 'ol', 'short_ping' => true, 'max_depth' => get_option( 'thread_comments' ) ? (int) get_option( 'thread_comments_depth' ) : 1, 'per_page' => 0 ), $list );
            echo '</ol>';
        }
        comment_form( array( 'format' => 'html5', 'title_reply_before' => '<h2 id="reply-title" class="comment-reply-title">', 'title_reply_after' => '</h2>', 'title_reply' => __( 'Write a comment', 'ai-site-importer' ), 'label_submit' => __( 'Send comment', 'ai-site-importer' ) ), $id );
        echo '</div></section>';
        return (string) ob_get_clean();
    }

    /** Categories above the list, only those with posts. */
    public static function chips() {
        $all  = get_categories( array( 'hide_empty' => true, 'number' => 14, 'orderby' => 'count', 'order' => 'DESC' ) );
        $all  = array_filter( $all, static fn( $c ) => 'uncategorized' !== $c->slug );
        $home = self::home();
        if ( 2 > count( $all ) || ! $home ) {
            return '';
        }
        $now = is_category() ? get_queried_object_id() : 0;
        $out = '<a href="' . esc_url( $home ) . '"' . ( is_home() ? ' aria-current="page"' : '' ) . '>' . esc_html__( 'All', 'ai-site-importer' ) . '</a>';
        foreach ( $all as $c ) {
            $out .= '<a href="' . esc_url( get_category_link( $c ) ) . '"' . ( $now === (int) $c->term_id ? ' aria-current="page"' : '' ) . '>' . esc_html( $c->name ) . '</a>';
        }
        return '<nav class="ais-blog__cats" aria-label="' . esc_attr__( 'Categories', 'ai-site-importer' ) . '">' . $out . '</nav>';
    }

    /* ---- Sections that show the newest posts ------------------------------------------- */

    /** Each card of the section stays as it was designed; only its words, picture and link are those of a post. */
    public static function fill( $html, $editing = false ) {
        if ( false === strpos( $html, self::LIVE ) ) {
            return $html;
        }
        return preg_replace_callback( '~<section\b(?=[^>]*\sdata-posts="live")[^>]*>.*?</section>~is', static function ( $m ) use ( $editing ) {
            $n = preg_match_all( '~<article\b~i', $m[0] );
            preg_match( '~\sdata-posts-cat="(\d+)"~', substr( $m[0], 0, 1200 ), $c );
            $list = get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 'has_password' => false, 'numberposts' => max( 1, min( 24, $n ) ), 'suppress_filters' => false ) + ( ! empty( $c[1] ) ? array( 'category' => (int) $c[1] ) : array() ) );
            if ( ! $list ) {
                // Examples are for the owner only.
                return $editing ? $m[0] : '';
            }
            $pics = array_filter( array_map( 'get_post_thumbnail_id', $list ) );
            $pics && _prime_post_caches( $pics, false, true );
            $i    = -1;
            $out  = (string) preg_replace_callback( '~<article\b.*?</article>~is', static function ( $a ) use ( $list, &$i ) {
                $i++;
                return isset( $list[ $i ] ) ? self::dress( $a[0], $list[ $i ] ) : '';
            }, $m[0] );
            $home = self::home();
            // “View all” leads to the blog, unless the owner chose another place.
            return $home ? (string) preg_replace( '~(<a\b[^>]*class="[^"]*-blog__all\b[^"]*"[^>]*\shref=")#(")~i', '${1}' . strtr( esc_url( $home ), array( '\\' => '\\\\', '$' => '\\$' ) ) . '$2', $out ) : $out;
        }, $html ) ?? $html;
    }

    private static function dress( $card, $p ) {
        $url = esc_url( get_permalink( $p ) );
        $put = static fn( $s ) => strtr( $s, array( '\\' => '\\\\', '$' => '\\$' ) );
        $cat = self::first_cat( $p->ID );
        $pic = self::picture( $p );
        $src = is_string( $pic ) ? array( $pic, 0, 0 ) : ( $pic ? wp_get_attachment_image_src( $pic, 'large' ) : null );
        $set = is_int( $pic ) && $pic ? (string) wp_get_attachment_image_srcset( $pic, 'large' ) : '';
        $card = preg_replace_callback( '~<img\b[^>]*>~i', static function ( $m ) use ( $src, $set, $p ) {
            $t = preg_replace( '~\s(?:src|srcset|sizes|alt|width|height)="[^"]*"~i', '', $m[0] );
            $t = rtrim( substr( $t, 0, -1 ), " /" );
            return $t . ' src="' . ( $src ? esc_url( $src[0] ) : esc_attr( self::blank( $p ) ) ) . '"' . ( $set ? ' srcset="' . esc_attr( $set ) . '" sizes="(max-width:700px) 100vw, 640px"' : '' ) . ( $src && $src[1] ? ' width="' . (int) $src[1] . '" height="' . (int) $src[2] . '"' : '' ) . ' alt="">';
        }, $card, 1 );
        $card = preg_replace( '~(<a\b[^>]*\shref=")[^"]*(")~i', '${1}' . $put( $url ) . '$2', $card );
        // The heading, with or without a link in it.
        $card = preg_replace_callback( '~(<h([2-5])\b[^>]*>)(.*?)(</h\2>)~is', static function ( $m ) use ( $p ) {
            $in = esc_html( get_the_title( $p ) );
            return $m[1] . ( preg_match( '~^\s*(<a\b[^>]*>).*(</a>)\s*$~is', $m[3], $a ) ? $a[1] . $in . $a[2] : $in ) . $m[4];
        }, $card, 1 );
        $card = preg_replace( '~(<time\b)[^>]*?((?:\s(?:class|style|data-[\w-]+)="[^"]*")*)(>).*?(</time>)~is', '$1 datetime="' . esc_attr( get_the_date( 'c', $p ) ) . '"$2$3' . $put( esc_html( get_the_date( '', $p ) ) ) . '$4', $card, 1 );
        $card = preg_replace( '~(<p\b[^>]*>).*?(</p>)~is', '${1}' . $put( esc_html( self::brief( $p, 24 ) ) ) . '$2', $card, 1 );
        return (string) ( $cat ? preg_replace( '~(<span\b[^>]*>)[^<]*(</span>)~i', '${1}' . $put( esc_html( $cat->name ) ) . '$2', $card, 1 ) : preg_replace( '~<span\b[^>]*>[^<]*</span>~i', '', $card, 1 ) );
    }

    /** A post without a picture gets a quiet one with its first letter. */
    private static function blank( $p ) {
        $c = AI_Site_Importer_Default_Templates::accent_color();
        $l = mb_strtoupper( mb_substr( wp_strip_all_tags( get_the_title( $p ) ), 0, 1 ) );
        return 'data:image/svg+xml,' . rawurlencode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 400"><rect width="640" height="400" fill="' . $c . '" opacity=".14"/><text x="320" y="245" font-family="sans-serif" font-size="130" font-weight="700" text-anchor="middle" fill="' . $c . '" opacity=".55">' . esc_html( $l ) . '</text></svg>' );
    }

    /* ---- The screen --------------------------------------------------------------------- */

    public static function menu() {
        $admin = current_user_can( 'manage_options' );
        $hook  = add_submenu_page( $admin ? 'ai-site-importer' : 'edit.php', __( 'Blog', 'ai-site-importer' ), $admin ? __( 'Blog', 'ai-site-importer' ) : __( 'Easy list', 'ai-site-importer' ), 'edit_posts', 'ai-site-blog', array( __CLASS__, 'screen' ) );
        add_action( 'load-' . $hook, array( __CLASS__, 'load' ) );
    }

    public static function load() {
        add_filter( 'admin_body_class', static fn( $c ) => $c . ' sm-ui' );
        add_action( 'admin_enqueue_scripts', static function () {
            wp_enqueue_media();
            wp_enqueue_editor();
            foreach ( array( 'sm-ui-css' => 'sm-ui', 'smwp-products' => 'products', 'smwp-blog' => 'blog-admin' ) as $h => $f ) {
                wp_enqueue_style( $h, AI_SITE_IMPORTER_URL . 'assets/css/' . $f . '.css', array(), AI_SITE_IMPORTER_VERSION );
            }
            wp_enqueue_script( 'smwp-blog', AI_SITE_IMPORTER_URL . 'assets/js/blog.js', array( 'jquery', AI_Site_Importer_Trouble::script() ), AI_SITE_IMPORTER_VERSION, true );
            wp_localize_script( 'smwp-blog', 'smwpBlog', array(
                'ajax'  => admin_url( 'admin-ajax.php' ),
                'nonce' => wp_create_nonce( 'smwp_blog' ),
                'cats'  => self::cats(),
                'pub'   => (int) current_user_can( 'publish_posts' ),
                'terms' => (int) current_user_can( 'manage_categories' ),
                'admin' => (int) current_user_can( 'manage_options' ),
                'media' => (int) current_user_can( 'upload_files' ),
                'write' => absint( $_GET['write'] ?? 0 ), // phpcs:ignore WordPress.Security.NonceVerification
                'fresh' => (int) isset( $_GET['new'] ), // phpcs:ignore WordPress.Security.NonceVerification
                'state' => self::state(),
                'look'  => current_user_can( 'manage_options' ) ? self::looks() : null,
                'zone'  => wp_timezone_string(),
                'text'  => self::texts(),
            ) );
        } );
    }

    public static function screen() {
        echo '<div class="wrap ai-site-importer-wrap smp-wrap">';
        AI_Site_Importer_Desk::bar( 'blog' );
        echo '<div class="importer-header"><h1>' . esc_html__( 'Blog', 'ai-site-importer' ) . '</h1><p class="subtitle">' . esc_html__( 'Write news, guides and stories. They appear on your website by themselves.', 'ai-site-importer' ) . '</p></div><div id="smp" class="smb"></div><noscript>' . esc_html__( 'Please switch on JavaScript.', 'ai-site-importer' ) . '</noscript></div>';
    }

    private static function state() {
        $front = 'page' === get_option( 'show_on_front' );
        return array(
            'on'     => (int) self::on(),
            'can'    => (int) (bool) AI_Site_Importer_Default_Templates::chrome_source_id(),
            'front'  => (int) ! $front,
            'home'   => self::home(),
            'name'   => $front && self::home() ? html_entity_decode( get_the_title( (int) get_option( 'page_for_posts' ) ), ENT_QUOTES, 'UTF-8' ) : '',
            'menu'   => current_user_can( 'manage_options' ) ? self::in_menu() : 1,
            'legacy' => (int) ( ! empty( AI_Site_Importer_Article_Template::get_settings()['enabled'] ) || AI_Site_Importer_Templates::get_slot_page( 'single_post' ) ),
            'old'    => self::examples(),
        );
    }

    /** Pages whose blog section still shows the examples it came with. */
    private static function examples() {
        global $wpdb;
        $out = array();
        foreach ( $wpdb->get_results( "SELECT ID, post_title, post_content FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status IN ('publish','draft') AND ( post_content LIKE '%data-ais-section=\"blog-grid\"%' OR post_content LIKE '%data-ais-section=\"blog-featured\"%' ) LIMIT 20" ) as $p ) {
            if ( current_user_can( 'edit_page', $p->ID ) && preg_match( '~<section\b(?=[^>]*\sdata-ais-section="blog-(?:grid|featured)")(?![^>]*\sdata-posts=)[^>]*>~i', $p->post_content ) ) {
                $out[] = array( (int) $p->ID, $p->post_title );
            }
        }
        return $out;
    }

    /** In a store the menu is the list of categories; the blog stands at its end. */
    public static function menu_link() {
        $set  = self::get();
        $home = $set['menu'] ? self::home() : '';
        return '' === $home ? '' : '<a href="' . esc_url( $home ) . '"><span>' . esc_html( get_the_title( (int) get_option( 'page_for_posts' ) ) ?: __( 'Blog', 'ai-site-importer' ) ) . '</span></a>';
    }

    private static function store_menu() {
        return (bool) preg_match( '~data-part="(?:links|menu)"~', (string) AI_Site_Importer_Parts::get( 'header' )['html'] );
    }

    /** 1 = there is a link to the blog, 0 = none, -1 = the menu cannot be read. */
    private static function in_menu() {
        $home = untrailingslashit( self::home() );
        $any  = false;
        if ( self::store_menu() ) {
            return self::get()['menu'] ? 1 : 0;
        }
        foreach ( AI_Site_Importer_Menus::all_groups()['header'] ?? array() as $g ) {
            foreach ( $g['items'] as $i ) {
                $any = true;
                if ( '' !== $home && untrailingslashit( (string) ( $i['href'] ?? '' ) ) === $home ) {
                    return 1;
                }
            }
        }
        return $any ? 0 : -1;
    }

    private static function add_to_menu( $name ) {
        $home   = self::home();
        $part   = AI_Site_Importer_Parts::get( 'header' );
        $groups = AI_Site_Importer_Menus::groups( (string) $part['html'] );
        if ( ! $home || 1 === self::in_menu() ) {
            return false;
        }
        if ( self::store_menu() ) {
            return update_option( self::OPTION, array( 'menu' => 1 ) + self::get() );
        }
        if ( ! $groups ) {
            return false;
        }
        // The main menu is the one with the most entries. The new one stands before the last, which is often “Contact”.
        $best = array_keys( $groups )[0];
        foreach ( $groups as $n => $g ) {
            count( $g['items'] ) > count( $groups[ $best ]['items'] ) && $best = $n;
        }
        $last = count( $groups[ $best ]['items'] ) - 1;
        $html = AI_Site_Importer_Menus::duplicate_item( $part['html'], $best, max( 0, $last - 1 ), array( 'label' => $name, 'href' => $home ) );
        return ! is_wp_error( $html ) && AI_Site_Importer_Menus::save_part( 'header', $html, __( 'Before “Blog” was added', 'ai-site-importer' ) );
    }

    private static function looks() {
        $all = array();
        foreach ( AI_Site_Importer_Blog_Templates::templates() as $k => $t ) {
            $all['list'][] = array( $k, $t['name'], $t['description'], AI_Site_Importer_Blog_Templates::preview_html( $k ) );
        }
        foreach ( AI_Site_Importer_Post_Templates::templates() as $k => $t ) {
            $all['post'][] = array( $k, $t['name'], $t['description'], 'classic' === $k ? self::sample() : AI_Site_Importer_Post_Templates::preview_html( $k ) );
        }
        $newest = get_posts( array( 'post_status' => 'publish', 'numberposts' => 1, 'fields' => 'ids' ) );
        return $all + array( 'now' => array( 'list' => AI_Site_Importer_Blog_Templates::get_selected(), 'post' => AI_Site_Importer_Post_Templates::get_selected() ), 'set' => self::get(), 'seen' => $newest ? get_permalink( $newest[0] ) : '' );
    }

    private static function sample() {
        return '<style>' . file_get_contents( AI_SITE_IMPORTER_PATH . 'assets/css/blog.css' ) . '.smb-post h1{font-size:30px}.smb-post>article{padding:22px 24px}.smb-pic{margin:18px 0 0;height:120px;border-radius:12px;background:linear-gradient(135deg,#e5e7eb,#cbd5e1)}.smb-text{margin-top:18px;font-size:14px}</style><div class="smb-post"><article><header><h1>Five ideas for a small garden</h1><p class="smb-meta" style="margin-top:12px;font-size:12px"><span>Sara</span><time>Sep 29, 2026</time><span>3 minutes to read</span></p></header><div class="smb-pic"></div><div class="smb-text"><p>What grows in the shade, what needs little water, and how three pots can change a balcony from one weekend to the next.</p></div></article></div>';
    }

    private static function cats() {
        $out = array();
        foreach ( get_categories( array( 'hide_empty' => false, 'number' => 300 ) ) as $c ) {
            $out[] = array( (int) $c->term_id, html_entity_decode( $c->name, ENT_QUOTES, 'UTF-8' ), (int) $c->count );
        }
        return $out;
    }

    private static function row( $p ) {
        $img = get_the_post_thumbnail_url( $p, 'thumbnail' );
        return array(
            'id'    => $p->ID,
            'name'  => html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' ),
            'img'   => $img ? $img : '',
            'cats'  => implode( ', ', array_map( static fn( $c ) => html_entity_decode( $c->name, ENT_QUOTES, 'UTF-8' ), array_filter( (array) get_the_category( $p->ID ), static fn( $c ) => 'uncategorized' !== $c->slug ) ) ),
            'state' => $p->post_status,
            'date'  => '0000-00-00 00:00:00' === $p->post_date || 'draft' === $p->post_status ? get_the_modified_date( '', $p ) : get_the_date( '', $p ) . ( 'future' === $p->post_status ? ', ' . get_the_time( '', $p ) : '' ),
            'link'  => 'publish' === $p->post_status ? get_permalink( $p ) : ( 'trash' === $p->post_status ? '' : get_preview_post_link( $p ) ),
            'talk'  => (int) $p->comment_count,
            'edit'  => (int) current_user_can( 'edit_post', $p->ID ),
            'bin'   => (int) current_user_can( 'delete_post', $p->ID ),
        );
    }

    private static function listing() {
        $state = sanitize_key( $_POST['state'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification
        $q     = new WP_Query( array(
            'post_type'      => 'post',
            'post_status'    => array( 'publish' => 'publish', 'draft' => array( 'draft', 'pending', 'private' ), 'future' => 'future', 'trash' => 'trash' )[ $state ] ?? array( 'publish', 'draft', 'pending', 'future', 'private' ),
            's'              => sanitize_text_field( wp_unslash( $_POST['word'] ?? '' ) ), // phpcs:ignore WordPress.Security.NonceVerification
            'cat'            => absint( $_POST['cat'] ?? 0 ), // phpcs:ignore WordPress.Security.NonceVerification
            'posts_per_page' => 20,
            'paged'          => max( 1, absint( $_POST['page'] ?? 1 ) ), // phpcs:ignore WordPress.Security.NonceVerification
            'orderby'        => 'date',
            'author'         => current_user_can( 'edit_others_posts' ) ? 0 : get_current_user_id(),
            'ignore_sticky_posts' => true,
        ) );
        return array( 'rows' => array_map( array( __CLASS__, 'row' ), $q->posts ), 'total' => (int) $q->found_posts, 'more' => (int) ( $q->max_num_pages > max( 1, absint( $_POST['page'] ?? 1 ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
    }

    /** Where the words are written: here, in WordPress, in Elementor, or in our page editor. */
    private static function place( $p ) {
        if ( get_post_meta( $p->ID, '_ai_site_importer_page', true ) ) {
            return array( 'page', admin_url( 'admin.php?page=ai-site-editor&post_id=' . $p->ID ) );
        }
        if ( 'builder' === get_post_meta( $p->ID, '_elementor_edit_mode', true ) && did_action( 'elementor/loaded' ) ) {
            return array( 'elementor', admin_url( 'post.php?action=elementor&post=' . $p->ID ) );
        }
        return has_blocks( $p ) ? array( 'blocks', get_edit_post_link( $p->ID, 'raw' ) ) : array( '', '' );
    }

    private static function read( $p ) {
        $img   = get_post_thumbnail_id( $p );
        $place = self::place( $p );
        return self::row( $p ) + array(
            'text'  => $place[0] ? '' : $p->post_content,
            'place' => $place,
            'lead'  => $p->post_excerpt,
            'pic'   => $img ? array( 'id' => $img, 'img' => wp_get_attachment_image_url( $img, 'large' ) ) : null,
            'in'    => array_map( 'intval', wp_get_post_categories( $p->ID ) ),
            'tags'  => implode( ', ', wp_get_post_tags( $p->ID, array( 'fields' => 'names' ) ) ),
            'when'  => in_array( $p->post_status, array( 'publish', 'future' ), true ) ? mysql2date( 'Y-m-d\TH:i', $p->post_date, false ) : '',
            'may'   => 'open' === $p->comment_status ? 1 : 0,
            'seen'  => $p->post_modified_gmt,
            'slug'  => $p->post_name,
        );
    }

    private static function save() {
        $in = json_decode( (string) wp_unslash( $_POST['post'] ?? '' ), true ); // phpcs:ignore WordPress.Security
        $id = absint( $in['id'] ?? 0 );
        $p  = $id ? get_post( $id ) : null;
        if ( ! is_array( $in ) || $id && ( ! $p || 'post' !== $p->post_type || ! current_user_can( 'edit_post', $id ) ) ) {
            throw new RuntimeException( __( 'You cannot edit this post.', 'ai-site-importer' ) );
        }
        if ( $p && ! empty( $in['seen'] ) && $in['seen'] !== $p->post_modified_gmt && empty( $in['over'] ) ) {
            wp_send_json_error( array( 'code' => 'newer', 'message' => __( 'Somebody else changed this post while you were writing.', 'ai-site-importer' ) ), 409 );
        }
        $name = sanitize_text_field( $in['name'] ?? '' );
        $live = ! empty( $in['live'] );
        if ( '' === $name && $live ) {
            throw new RuntimeException( __( 'Give the post a title.', 'ai-site-importer' ) );
        }
        if ( $live && ! current_user_can( 'publish_posts' ) ) {
            $live = $p && 'publish' === $p->post_status;
            $wait = ! $live;
        }
        $d = array(
            'ID'             => $id,
            'post_type'      => 'post',
            'post_title'     => '' === $name ? __( 'Untitled', 'ai-site-importer' ) : $name,
            'post_excerpt'   => sanitize_textarea_field( $in['lead'] ?? '' ),
            'post_status'    => $live ? 'publish' : ( empty( $wait ) ? 'draft' : 'pending' ),
            'comment_status' => empty( $in['may'] ) ? 'closed' : 'open',
        );
        if ( isset( $in['text'] ) && ( ! $p || ! self::place( $p )[0] ) ) {
            $d['post_content'] = current_user_can( 'unfiltered_html' ) ? (string) $in['text'] : wp_kses_post( (string) $in['text'] );
        }
        $when = preg_match( '/^(\d{4}-\d\d-\d\d)T(\d\d:\d\d)$/', (string) ( $in['when'] ?? '' ), $m ) && wp_checkdate( (int) substr( $m[1], 5, 2 ), (int) substr( $m[1], 8, 2 ), (int) substr( $m[1], 0, 4 ), $m[1] ) ? $m[1] . ' ' . $m[2] . ':00' : '';
        if ( $live && $when && ( ! $p || mysql2date( 'Y-m-d H:i', $p->post_date, false ) !== substr( $when, 0, 16 ) || 'publish' !== $p->post_status ) ) {
            $d['post_date']     = $when;
            $d['post_date_gmt'] = get_gmt_from_date( $when );
            $d['edit_date']     = true;
            strtotime( $d['post_date_gmt'] . ' UTC' ) > time() && $d['post_status'] = 'future';
        } elseif ( $live && $p && in_array( $p->post_status, array( 'draft', 'pending', 'future' ), true ) && ! $when ) {
            $d['post_date']     = current_time( 'mysql' );
            $d['post_date_gmt'] = current_time( 'mysql', true );
            $d['edit_date']     = true;
        }
        if ( ! empty( $in['slug'] ) ) {
            $d['post_name'] = sanitize_title( $in['slug'] );
        }
        if ( ! $id ) {
            unset( $d['ID'] );
            $d['post_author'] = get_current_user_id();
        }
        $done = $id ? wp_update_post( wp_slash( $d ), true ) : wp_insert_post( wp_slash( $d ), true );
        if ( is_wp_error( $done ) ) {
            throw new RuntimeException( $done->get_error_message() );
        }
        $cats = array_values( array_filter( array_map( 'absint', (array) ( $in['in'] ?? array() ) ), static fn( $c ) => (bool) term_exists( $c, 'category' ) ) );
        wp_set_post_categories( $done, $cats );
        wp_set_post_tags( $done, array_filter( array_map( 'sanitize_text_field', explode( ',', (string) ( $in['tags'] ?? '' ) ) ) ) );
        $pic = absint( $in['pic']['id'] ?? 0 );
        $pic && wp_attachment_is_image( $pic ) ? set_post_thumbnail( $done, $pic ) : delete_post_thumbnail( $done );
        clean_post_cache( $done );
        return self::read( get_post( $done ) );
    }

    /** One press: a page for all posts, the look of the website for each post, a link in the menu. */
    private static function start() {
        $name = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
        $name = '' === $name ? __( 'Blog', 'ai-site-importer' ) : $name;
        if ( 'page' === get_option( 'show_on_front' ) && ! self::home() ) {
            $id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => $name, 'comment_status' => 'closed' ), true );
            if ( is_wp_error( $id ) ) {
                throw new RuntimeException( $id->get_error_message() );
            }
            update_option( 'page_for_posts', $id );
        }
        update_option( self::OPTION, array( 'on' => 1 ) + self::get() );
        empty( $_POST['menu'] ) || self::add_to_menu( $name ); // phpcs:ignore WordPress.Security.NonceVerification
        AI_Site_Importer_Cache::purge_all( true );
        return self::state();
    }

    public static function ajax() {
        check_ajax_referer( 'smwp_blog', 'nonce' );
        if ( ! current_user_can( 'edit_posts' ) ) {
            wp_send_json_error( array( 'message' => __( 'Not allowed.', 'ai-site-importer' ) ), 403 );
        }
        $do = sanitize_key( $_POST['do'] ?? '' );
        $id = absint( $_POST['id'] ?? 0 );
        $p  = $id ? get_post( $id ) : null;
        if ( $id && ( ! $p || 'post' !== $p->post_type || ! current_user_can( 'edit_post', $id ) ) ) {
            wp_send_json_error( array( 'message' => __( 'You cannot edit this post.', 'ai-site-importer' ) ), 403 );
        }
        if ( in_array( $do, array( 'start', 'look', 'tomenu', 'live' ), true ) && ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Not allowed.', 'ai-site-importer' ) ), 403 );
        }
        try {
            switch ( $do ) {
                case 'list':
                    wp_send_json_success( self::listing() );
                    // no break
                case 'read':
                    $p && wp_send_json_success( self::read( $p ) );
                    break;
                case 'save':
                    wp_send_json_success( array( 'post' => self::save(), 'cats' => self::cats() ) );
                    // no break
                case 'bin':
                    if ( $p && current_user_can( 'delete_post', $id ) && wp_trash_post( $id ) ) {
                        wp_send_json_success();
                    }
                    break;
                case 'back':
                    if ( $p && 'trash' === $p->post_status && current_user_can( 'delete_post', $id ) ) {
                        // As it was: WordPress brings everything back as a draft.
                        add_filter( 'wp_untrash_post_status', static fn( $new, $i, $was ) => 'publish' === $was && ! current_user_can( 'publish_posts' ) ? $new : $was, 10, 3 );
                        wp_untrash_post( $id ) && wp_send_json_success();
                    }
                    break;
                case 'cat':
                    $name = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
                    if ( '' !== $name && current_user_can( 'manage_categories' ) ) {
                        $t = term_exists( $name, 'category' );
                        $t = $t ? $t : wp_insert_term( $name, 'category' );
                        if ( is_wp_error( $t ) ) {
                            throw new RuntimeException( $t->get_error_message() );
                        }
                        wp_send_json_success( array( 'id' => (int) $t['term_id'], 'cats' => self::cats() ) );
                    }
                    break;
                case 'start':
                    wp_send_json_success( self::start() );
                    // no break
                case 'tomenu':
                    if ( self::add_to_menu( self::state()['name'] ?: __( 'Blog', 'ai-site-importer' ) ) ) {
                        AI_Site_Importer_Cache::purge_all( true );
                        wp_send_json_success( self::state() );
                    }
                    break;
                case 'live':
                    $page = absint( $_POST['at'] ?? 0 );
                    if ( $page && current_user_can( 'edit_page', $page ) ) {
                        $html = preg_replace( '~<section\b(?=[^>]*\sdata-ais-section="blog-(?:grid|featured)")(?![^>]*\sdata-posts=)~i', '<section ' . self::LIVE, get_post_field( 'post_content', $page ) );
                        wp_update_post( wp_slash( array( 'ID' => $page, 'post_content' => $html ) ) );
                        AI_Site_Importer_Cache::purge_all( true );
                        wp_send_json_success( self::state() );
                    }
                    break;
                case 'look':
                    $set = self::get();
                    foreach ( array( 'on', 'author', 'share', 'more', 'toc', 'progress' ) as $k ) {
                        isset( $_POST[ $k ] ) && $set[ $k ] = empty( $_POST[ $k ] ) ? 0 : 1;
                    }
                    isset( $_POST['intro'] ) && $set['intro'] = sanitize_text_field( wp_unslash( $_POST['intro'] ) );
                    update_option( self::OPTION, $set );
                    empty( $_POST['list'] ) || AI_Site_Importer_Blog_Templates::save_selected( sanitize_key( $_POST['list'] ) );
                    empty( $_POST['post'] ) || AI_Site_Importer_Post_Templates::save_selected( sanitize_key( $_POST['post'] ) );
                    AI_Site_Importer_Cache::purge_all( true );
                    wp_send_json_success( self::state() );
            }
        } catch ( RuntimeException $e ) {
            wp_send_json_error( array( 'message' => $e->getMessage() ), 400 );
        }
        wp_send_json_error( array( 'message' => __( 'That did not work. Please try again.', 'ai-site-importer' ) ), 400 );
    }

    private static function texts() {
        return array(
            'write' => __( 'Write a post', 'ai-site-importer' ), 'search' => __( 'Search in your posts', 'ai-site-importer' ), 'allcats' => __( 'All categories', 'ai-site-importer' ),
            'all' => __( 'All posts', 'ai-site-importer' ), 'publish' => __( 'On the site', 'ai-site-importer' ), 'draft' => __( 'Drafts', 'ai-site-importer' ), 'future' => __( 'Planned', 'ai-site-importer' ), 'trash' => __( 'In the bin', 'ai-site-importer' ), 'look' => __( 'Look', 'ai-site-importer' ),
            'is_publish' => __( 'On the site', 'ai-site-importer' ), 'is_draft' => __( 'Draft', 'ai-site-importer' ), 'is_future' => __( 'Planned', 'ai-site-importer' ), 'is_pending' => __( 'Waiting for approval', 'ai-site-importer' ), 'is_private' => __( 'Only for you', 'ai-site-importer' ), 'is_trash' => __( 'In the bin', 'ai-site-importer' ),
            'one' => __( '1 post', 'ai-site-importer' ), 'many' => __( '%d posts', 'ai-site-importer' ), 'more' => __( 'Show more', 'ai-site-importer' ), 'none' => __( 'Nothing found.', 'ai-site-importer' ),
            'first' => __( 'Your first post', 'ai-site-importer' ), 'firsttext' => __( 'Tell customers what is new, answer a question you hear often, or show how something is made. Three paragraphs are enough.', 'ai-site-importer' ),
            'editb' => __( 'Edit', 'ai-site-importer' ), 'view' => __( 'View', 'ai-site-importer' ), 'binit' => __( 'Move to the bin', 'ai-site-importer' ), 'back' => __( 'Bring back', 'ai-site-importer' ), 'removed' => __( 'Moved to the bin.', 'ai-site-importer' ), 'undo' => __( 'Undo', 'ai-site-importer' ), 'isback' => __( 'It is back.', 'ai-site-importer' ),
            'title' => __( 'Title', 'ai-site-importer' ), 'titlehint' => __( 'Write a title', 'ai-site-importer' ), 'text' => __( 'Text', 'ai-site-importer' ), 'pic' => __( 'Main picture', 'ai-site-importer' ), 'pichint' => __( 'Shown above the post, in the blog list and when somebody shares the link.', 'ai-site-importer' ), 'choose' => __( 'Choose a picture', 'ai-site-importer' ), 'change' => __( 'Change', 'ai-site-importer' ), 'takeout' => __( 'Take out', 'ai-site-importer' ), 'use' => __( 'Use', 'ai-site-importer' ),
            'lead' => __( 'In one or two sentences', 'ai-site-importer' ), 'leadhint' => __( 'Stands in the blog list and in Google. Empty: the first words of your text.', 'ai-site-importer' ),
            'cat' => __( 'Category', 'ai-site-importer' ), 'newcat' => __( 'New category', 'ai-site-importer' ), 'addcat' => __( 'Add', 'ai-site-importer' ), 'tags' => __( 'Tags, with commas between them', 'ai-site-importer' ),
            'when' => __( 'When', 'ai-site-importer' ), 'whenhint' => __( 'Empty: right now. A later time: it appears by itself at that moment.', 'ai-site-importer' ), 'zone' => __( 'Time of your website: %s', 'ai-site-importer' ), 'may' => __( 'Visitors may comment', 'ai-site-importer' ), 'slug' => __( 'Address of the post', 'ai-site-importer' ),
            'savedraft' => __( 'Save as draft', 'ai-site-importer' ), 'todraft' => __( 'Take off the site', 'ai-site-importer' ), 'publishb' => __( 'Publish', 'ai-site-importer' ), 'update' => __( 'Save changes', 'ai-site-importer' ), 'plan' => __( 'Plan it', 'ai-site-importer' ), 'send' => __( 'Send for approval', 'ai-site-importer' ),
            'saved' => __( 'Saved.', 'ai-site-importer' ), 'live' => __( 'Published. It is on your website now.', 'ai-site-importer' ), 'planned' => __( 'Planned. It appears by itself.', 'ai-site-importer' ), 'open' => __( 'Open', 'ai-site-importer' ), 'preview' => __( 'Preview', 'ai-site-importer' ),
            'leave' => __( 'Leave without saving?', 'ai-site-importer' ), 'leavetext' => __( 'What you wrote since the last save is lost.', 'ai-site-importer' ), 'stay' => __( 'Keep writing', 'ai-site-importer' ), 'go' => __( 'Leave', 'ai-site-importer' ), 'close' => __( 'Back to all posts', 'ai-site-importer' ),
            'kept' => __( 'There is text of this post that was not saved. Bring it back?', 'ai-site-importer' ), 'bring' => __( 'Bring it back', 'ai-site-importer' ), 'drop' => __( 'No, thanks', 'ai-site-importer' ),
            'newer' => __( 'Somebody else changed this post while you were writing.', 'ai-site-importer' ), 'over' => __( 'Save mine anyway', 'ai-site-importer' ), 'failed' => __( 'It could not be saved. Check that you are still logged in and try again.', 'ai-site-importer' ),
            'blocks' => __( 'The text of this post was written in the WordPress editor. Change it there; everything else can be changed here.', 'ai-site-importer' ), 'elementor' => __( 'This post was built with Elementor. Change its text there; everything else can be changed here.', 'ai-site-importer' ), 'page' => __( 'This post is a designed page. Change it in the page editor; everything else can be changed here.', 'ai-site-importer' ), 'openit' => __( 'Open the text', 'ai-site-importer' ),
            'words' => __( '%1$d words, about %2$d min to read', 'ai-site-importer' ), 'more_set' => __( 'More settings', 'ai-site-importer' ),
            'start' => __( 'Start your blog', 'ai-site-importer' ), 'starttext' => __( 'One press makes a page with all your posts and shows each post with the header, footer and colours of your website.', 'ai-site-importer' ), 'startname' => __( 'Name of the page', 'ai-site-importer' ), 'startmenu' => __( 'Put it in my menu', 'ai-site-importer' ), 'startb' => __( 'Start', 'ai-site-importer' ), 'started' => __( 'Your blog is ready.', 'ai-site-importer' ), 'blog' => __( 'Blog', 'ai-site-importer' ),
            'nomenu' => __( 'Your menu has no link to the blog yet.', 'ai-site-importer' ), 'tomenu' => __( 'Put it in my menu', 'ai-site-importer' ), 'inmenu' => __( 'It is in your menu now.', 'ai-site-importer' ),
            'examples' => __( 'The blog section on “%s” still shows examples.', 'ai-site-importer' ), 'showreal' => __( 'Show my newest posts there', 'ai-site-importer' ),
            'openblog' => __( 'Open my blog', 'ai-site-importer' ), 'listlook' => __( 'All posts', 'ai-site-importer' ), 'postlook' => __( 'One post', 'ai-site-importer' ), 'chosen' => __( 'Chosen', 'ai-site-importer' ), 'choosel' => __( 'Choose', 'ai-site-importer' ),
            'intro' => __( 'Line under the title of the blog', 'ai-site-importer' ), 'on' => __( 'Show posts in the look of my website', 'ai-site-importer' ), 'onhint' => __( 'Off: the theme shows them.', 'ai-site-importer' ), 'author' => __( 'Show who wrote it', 'ai-site-importer' ), 'share' => __( 'Buttons to share it', 'ai-site-importer' ), 'morep' => __( 'Three more posts below', 'ai-site-importer' ), 'toc' => __( 'List of its parts at the top', 'ai-site-importer' ), 'progress' => __( 'Line that shows how far one has read', 'ai-site-importer' ),
            'legacy' => __( 'Your posts have a design of their own, chosen earlier under Designs & Pages. It stays in use.', 'ai-site-importer' ), 'para' => __( 'Paragraph', 'ai-site-importer' ), 'big' => __( 'Heading', 'ai-site-importer' ), 'small' => __( 'Small heading', 'ai-site-importer' ), 'addmedia' => __( 'Add a picture or video', 'ai-site-importer' ), 'tube' => __( 'A YouTube link on a line of its own becomes a player.', 'ai-site-importer' ),
        );
    }
}
