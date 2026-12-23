<?php
/**
 * v15.9.0: who may edit what.
 *
 *   smwp_edit          the whole editor
 *   smwp_edit_content  words, pictures and link addresses only
 *
 * Administrators have both. Other roles get one on the "Who can edit" screen;
 * a role plugin may hand out the same capabilities. A person with content
 * rights never loads the full editor. Their changes are sent as a list of
 * numbered pieces, and the server puts those into the stored page itself, so
 * layout, code and settings cannot be changed even by a hand-made request.
 */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Access {

    const OPTION = 'smwp_roles';
    /** Elements whose words may be changed. */
    const TEXT   = array( 'h1' => 1, 'h2' => 1, 'h3' => 1, 'h4' => 1, 'h5' => 1, 'h6' => 1, 'p' => 1, 'span' => 1, 'strong' => 1, 'b' => 1, 'em' => 1, 'i' => 1, 'a' => 1, 'small' => 1, 'button' => 1, 'label' => 1, 'li' => 1, 'div' => 1, 'blockquote' => 1, 'cite' => 1, 'figcaption' => 1, 'td' => 1, 'th' => 1, 'dt' => 1, 'dd' => 1, 'summary' => 1, 'legend' => 1, 'time' => 1 );
    /** Tags that may sit inside such words. */
    const INLINE = array( 'a' => 1, 'b' => 1, 'strong' => 1, 'em' => 1, 'i' => 1, 'u' => 1, 's' => 1, 'small' => 1, 'span' => 1, 'br' => 1, 'sub' => 1, 'sup' => 1, 'mark' => 1, 'code' => 1 );
    /** Nothing inside these is a private part of the page. */
    const CLOSED = '~\sdata-(?:ais-global|ais-part|sm-field|smx="(?:loop|posts|shop|toc|search)")~';

    public static function register() {
        add_filter( 'user_has_cap', array( __CLASS__, 'grant' ), 10, 4 );
        add_filter( 'the_content', array( __CLASS__, 'number' ), 1 );
        add_action( 'wp_ajax_smwp_content_save', AI_Site_Importer_Trouble::safe( array( __CLASS__, 'ajax_save' ), 'wp_ajax_smwp_content_save' ) );
        // WooCommerce sends people without posts of their own away from the dashboard.
        add_filter( 'woocommerce_prevent_admin_access', static fn( $no ) => self::any() ? false : $no );
        add_action( 'admin_post_smwp_roles', array( __CLASS__, 'save_roles' ) );
    }

    public static function roles() {
        $saved = get_option( self::OPTION, array() );
        return array_filter( is_array( $saved ) ? $saved : array(), static fn( $v ) => in_array( $v, array( 'full', 'content' ), true ) );
    }

    public static function grant( $all, $caps, $args, $user ) {
        if ( ! empty( $all['manage_options'] ) ) {
            $all['smwp_edit'] = $all['smwp_edit_content'] = true;
            return $all;
        }
        if ( ! in_array( 'smwp_edit', $caps, true ) && ! in_array( 'smwp_edit_content', $caps, true ) ) {
            return $all;
        }
        $given = self::roles();
        foreach ( (array) $user->roles as $role ) {
            if ( isset( $given[ $role ] ) ) {
                $all['smwp_edit_content'] = true;
                if ( 'full' === $given[ $role ] ) {
                    $all['smwp_edit'] = true;
                }
            }
        }
        if ( ! empty( $all['smwp_edit'] ) ) {
            $all['smwp_edit_content'] = true;
        }
        return $all;
    }

    /** The whole editor. WordPress must also trust the person with page code, or saving would damage the design. */
    public static function full( $post_id = 0 ) {
        if ( current_user_can( 'manage_options' ) ) {
            return true;
        }
        return current_user_can( 'smwp_edit' ) && current_user_can( 'unfiltered_html' ) && current_user_can( 'edit_pages' )
            && ( ! $post_id || current_user_can( 'edit_post', $post_id ) );
    }

    /** Words and pictures at least. */
    public static function any() {
        return current_user_can( 'manage_options' ) || current_user_can( 'smwp_edit_content' );
    }

    private static $canvas = null;

    /** Is this request the page inside the editor, for somebody who may edit it? */
    public static function canvas() {
        if ( ! isset( $_GET['ai_site_edit_mode'] ) || '1' !== $_GET['ai_site_edit_mode'] || ! did_action( 'init' ) && ! doing_action( 'init' ) ) {
            return false;
        }
        // A no is only final once every module has started: roles are read in register().
        if ( ! self::$canvas ) {
            self::$canvas = self::any();
        }
        return self::$canvas;
    }

    /** The page is open for words and pictures only. An administrator can look at it too. */
    public static function content_only() {
        return self::any() && ( ! self::full() || ! empty( $_GET['ais_words'] ) );
    }

    public static function content_canvas() {
        return self::canvas() && self::content_only();
    }

    /* ---- The numbered pieces of a page ---------------------------------- */

    /**
     * What a person with content rights may change, in the order of the page.
     *
     * @return array number => element (see AI_Site_Importer_Html) plus "kind": text, pic, link
     */
    public static function pieces( $html ) {
        $all    = AI_Site_Importer_Html::elements( $html );
        $closed = array();
        $inline = array();
        // Children come after their parents, so walking back settles them first.
        for ( $i = count( $all ) - 1; $i >= 0; $i-- ) {
            $inline[ $i ] = $inline[ $i ] ?? true;
            $up           = $all[ $i ]['parent'];
            if ( $up >= 0 && ( ! isset( self::INLINE[ $all[ $i ]['name'] ] ) || ! $inline[ $i ] ) ) {
                $inline[ $up ] = false;
            }
        }
        $out   = array();
        $taken = array();
        foreach ( $all as $i => $el ) {
            $up           = $el['parent'];
            $closed[ $i ] = ( $up >= 0 && $closed[ $up ] ) || in_array( $el['name'], array( 'svg', 'select', 'iframe', 'object', 'video', 'audio', 'head', 'canvas' ), true ) || preg_match( self::CLOSED, $el['attrs'] );
            $taken[ $i ]  = $up >= 0 && $taken[ $up ];
            if ( $closed[ $i ] ) {
                continue;
            }
            if ( 'img' === $el['name'] ) {
                if ( false === strpos( $el['attrs'], 'data-sm-pic' ) ) {
                    $out[ $i ] = $el + array( 'kind' => 'pic' );
                }
                continue;
            }
            if ( ! $taken[ $i ] && isset( self::TEXT[ $el['name'] ] ) && $inline[ $i ] && '' !== trim( html_entity_decode( strip_tags( substr( $html, $el['start'], $el['end'] - $el['start'] ) ), ENT_QUOTES, 'UTF-8' ), " \t\n\r\0\x0B\xC2\xA0" ) ) {
                $out[ $i ]   = $el + array( 'kind' => 'text' );
                $taken[ $i ] = true;
            } elseif ( 'a' === $el['name'] && ! $taken[ $i ] ) {
                $out[ $i ] = $el + array( 'kind' => 'link' );
            }
        }
        return $out;
    }

    /** In the content editor every piece carries its number. */
    public static function number( $content ) {
        if ( ! self::content_canvas() || get_the_ID() !== (int) ( $GLOBALS['ai_site_importer_rendering_page_id'] ?? 0 ) || get_post_field( 'post_content', get_the_ID() ) !== $content ) {
            return $content;
        }
        $cuts = array();
        foreach ( self::pieces( $content ) as $n => $el ) {
            $at     = $el['open'] + 1 + strlen( $el['name'] );
            $cuts[] = array( $at, $at, ' data-smc="' . $n . '" data-smk="' . $el['kind'] . '"' );
        }
        return AI_Site_Importer_Html::splice( $content, $cuts );
    }

    /** New words for a piece: plain inline tags, and only styling that was already there. */
    private static function words( $new, $old ) {
        $sign = static function ( $name, $attrs ) {
            $list = array();
            foreach ( array( 'class', 'style', 'id' ) as $a ) {
                $v = AI_Site_Importer_Html::attr( $attrs, $a );
                if ( null !== $v && '' !== trim( $v ) ) {
                    $list[] = $a . '=' . preg_replace( '/[\s;]+/', '', $v );
                }
            }
            return $name . '|' . implode( '|', $list );
        };
        $known = array();
        foreach ( AI_Site_Importer_Html::elements( $old ) as $el ) {
            $known[ $sign( $el['name'], $el['attrs'] ) ] = $el['attrs'];
        }
        $new  = wp_check_invalid_utf8( (string) $new );
        $new  = preg_replace( '~<(script|style|textarea|template|noscript|svg|iframe)\b.*?(?:</\1\s*>|$)|<!--.*?(?:-->|$)~is', '', $new );
        $tag  = array( 'class' => true, 'style' => true, 'id' => true );
        $new  = wp_kses( $new, array_fill_keys( array_keys( self::INLINE ), $tag + array( 'href' => true, 'target' => true ) ), array( 'http', 'https', 'mailto', 'tel' ) );
        $cuts = array();
        foreach ( AI_Site_Importer_Html::elements( $new ) as $el ) {
            $keep = $known[ $sign( $el['name'], $el['attrs'] ) ] ?? '';
            if ( 'a' === $el['name'] ) {
                $href = AI_Site_Importer_Html::attr( $el['attrs'], 'href' );
                $keep = AI_Site_Importer_Html::with( $keep, array( 'href' => esc_url( (string) $href, array( 'http', 'https', 'mailto', 'tel' ) ), 'target' => '_blank' === AI_Site_Importer_Html::attr( $el['attrs'], 'target' ) ? '_blank' : null, 'rel' => '_blank' === AI_Site_Importer_Html::attr( $el['attrs'], 'target' ) ? 'noopener' : AI_Site_Importer_Html::attr( $keep, 'rel' ) ) );
            }
            $cuts[] = array( $el['open'], $el['start'], '<' . $el['name'] . ( '' === trim( $keep ) ? '' : ' ' . trim( $keep ) ) . '>' );
        }
        return trim( AI_Site_Importer_Html::splice( $new, $cuts ) );
    }

    /**
     * Put a list of changes into a page.
     *
     * @param array $changes number => array( h: words ) | array( id: picture, alt: text ) | array( u: address, t: new tab )
     * @return array( html, number of pieces changed )
     */
    public static function apply( $html, array $changes ) {
        $pieces = self::pieces( $html );
        $cuts   = array();
        foreach ( $changes as $n => $c ) {
            $el = $pieces[ $n ] ?? null;
            if ( ! $el || ! is_array( $c ) ) {
                continue;
            }
            $attrs = $el['attrs'];
            $inner = substr( $html, $el['start'], $el['end'] - $el['start'] );
            if ( 'pic' === $el['kind'] ) {
                $set = array();
                if ( ! empty( $c['id'] ) && wp_attachment_is_image( (int) $c['id'] ) ) {
                    $src = wp_get_attachment_image_src( (int) $c['id'], 'large' );
                    if ( $src ) {
                        $srcset = (string) wp_get_attachment_image_srcset( (int) $c['id'], 'large' );
                        $class  = trim( preg_replace( '/\bwp-image-\d+\b/', '', (string) AI_Site_Importer_Html::attr( $attrs, 'class' ) ) . ' wp-image-' . (int) $c['id'] );
                        $set    = array( 'src' => $src[0], 'srcset' => $srcset ?: null, 'sizes' => $srcset ? '(max-width: 767px) 100vw, 1024px' : null, 'class' => $class, 'data-attachment-id' => (string) (int) $c['id'], 'data-ais-orig-src' => null, 'data-ais-phone' => null, 'data-ais-phone-set' => null, 'data-ais-phone-id' => null, 'data-src' => null );
                        if ( null !== AI_Site_Importer_Html::attr( $attrs, 'width' ) && null !== AI_Site_Importer_Html::attr( $attrs, 'height' ) ) {
                            $set += array( 'width' => $src[1], 'height' => $src[2] );
                        }
                    }
                }
                if ( isset( $c['alt'] ) && is_string( $c['alt'] ) ) {
                    $set['alt'] = sanitize_text_field( $c['alt'] );
                }
                if ( ! $set ) {
                    continue;
                }
                $attrs = AI_Site_Importer_Html::with( $attrs, $set );
            } else {
                if ( 'text' === $el['kind'] && isset( $c['h'] ) && is_string( $c['h'] ) ) {
                    $new = self::words( $c['h'], $inner );
                    if ( '' === trim( strip_tags( $new ) ) ) {
                        continue; // An emptied piece could never be clicked again.
                    }
                    $inner = $new;
                }
                if ( 'a' === $el['name'] && isset( $c['u'] ) && is_string( $c['u'] ) && false === strpos( $attrs, 'data-sm-link' ) ) {
                    $attrs = AI_Site_Importer_Html::with( $attrs, array( 'href' => esc_url( trim( $c['u'] ), array( 'http', 'https', 'mailto', 'tel' ) ) ) );
                }
            }
            $cuts[] = 'text' === $el['kind']
                ? array( $el['open'], $el['end'], '<' . $el['name'] . $attrs . '>' . $inner )
                : array( $el['open'], $el['start'], '<' . $el['name'] . $attrs . '>' );
        }
        return array( AI_Site_Importer_Html::splice( $html, $cuts ), count( $cuts ) );
    }

    public static function ajax_save() {
        check_ajax_referer( 'ai_site_editor_save', 'nonce' );
        $id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
        if ( ! self::any() || ! $id || ! get_post_meta( $id, '_ai_site_importer_page', true ) || ! in_array( get_post_type( $id ), array( 'page', 'post' ), true ) ) {
            wp_send_json_error( array( 'code' => 'forbidden', 'message' => __( 'You cannot edit this page.', 'ai-site-importer' ) ), 403 );
        }
        $changes = json_decode( isset( $_POST['changes'] ) ? wp_unslash( $_POST['changes'] ) : '', true );
        if ( ! is_array( $changes ) || count( $changes ) > 2000 ) {
            wp_send_json_error( array( 'message' => __( 'Nothing to save.', 'ai-site-importer' ) ) );
        }
        AI_Site_Importer_Drafts::guard( $id );
        $old = get_post_field( 'post_content', $id );
        list( $new, $count ) = self::apply( $old, $changes );
        if ( $new !== $old ) {
            // WordPress would clean the whole page as if this person had written it.
            // Every changed piece was cleaned above; the rest is the stored design.
            $filtered = false !== has_filter( 'content_save_pre', 'wp_filter_post_kses' );
            if ( $filtered ) {
                kses_remove_filters();
            }
            AI_Site_Importer_History::snapshot( $id );
            $saved = wp_update_post( array( 'ID' => $id, 'post_content' => wp_slash( $new ) ), true );
            if ( $filtered ) {
                kses_init_filters();
            }
            if ( is_wp_error( $saved ) ) {
                wp_send_json_error( array( 'message' => $saved->get_error_message() ) );
            }
            AI_Site_Importer_History::snapshot( $id );
        }
        wp_send_json_success( array( 'message' => __( 'Saved. The changes are live.', 'ai-site-importer' ), 'count' => $count, 'token' => AI_Site_Importer_Drafts::saved( $id ) ) );
    }

    /* ---- The screens ---------------------------------------------------- */

    /** The content editor: the page, a small bar, and nothing that moves or restyles. */
    public static function render_words( $post_id, array $pages ) {
        $url = static fn( $id ) => admin_url( 'admin.php?page=ai-site-editor&post_id=' . (int) $id . ( self::full() ? '&ais_words=1' : '' ) );
        $src = add_query_arg( array( 'ai_site_edit_mode' => '1', 'ais_words' => '1' ), get_permalink( $post_id ) );
        ?>
        <div class="smc-app" data-post="<?php echo (int) $post_id; ?>">
            <header class="smc-bar">
                <a class="smc-back" href="<?php echo esc_url( self::full() ? admin_url( 'admin.php?page=ai-site-editor&post_id=' . (int) $post_id ) : admin_url() ); ?>"><?php echo self::full() ? esc_html__( 'Back to the full editor', 'ai-site-importer' ) : esc_html__( 'Dashboard', 'ai-site-importer' ); ?></a>
                <label class="smc-page"><span class="screen-reader-text"><?php esc_html_e( 'Switch page', 'ai-site-importer' ); ?></span>
                    <select id="smc-page"><?php foreach ( $pages as $p ) : ?><option value="<?php echo esc_url( $url( $p->ID ) ); ?>" <?php selected( $p->ID, $post_id ); ?>><?php echo esc_html( $p->post_title ?: '#' . $p->ID ); ?></option><?php endforeach; ?></select></label>
                <div class="smc-views" role="group" aria-label="<?php esc_attr_e( 'Screen size', 'ai-site-importer' ); ?>">
                    <button type="button" data-w="" class="is-on" aria-pressed="true"><?php esc_html_e( 'Computer', 'ai-site-importer' ); ?></button><button type="button" data-w="768" aria-pressed="false"><?php esc_html_e( 'Tablet', 'ai-site-importer' ); ?></button><button type="button" data-w="390" aria-pressed="false"><?php esc_html_e( 'Phone', 'ai-site-importer' ); ?></button>
                </div>
                <span id="smc-state" role="status"></span>
                <button type="button" id="smc-undo" disabled><?php esc_html_e( 'Undo', 'ai-site-importer' ); ?></button>
                <a class="smc-live" href="<?php echo esc_url( get_permalink( $post_id ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View live', 'ai-site-importer' ); ?></a>
                <button type="button" id="smc-save" disabled><?php esc_html_e( 'Save', 'ai-site-importer' ); ?></button>
            </header>
            <p class="smc-hint" id="smc-hint"><?php esc_html_e( 'Click any text to type. Click a picture to change it. Colors, layout and the shared header and footer are kept as they are.', 'ai-site-importer' ); ?></p>
            <div class="smc-stage"><iframe id="smc-frame" title="<?php esc_attr_e( 'The page', 'ai-site-importer' ); ?>" src="<?php echo esc_url( $src ); ?>"></iframe></div>
        </div>
        <?php
    }

    public static function enqueue_words( $post_id ) {
        if ( current_user_can( 'upload_files' ) ) {
            wp_enqueue_media();
        }
        wp_enqueue_style( 'smwp-words', AI_SITE_IMPORTER_URL . 'assets/css/words.css', array(), AI_SITE_IMPORTER_VERSION );
        wp_enqueue_script( 'ai-site-editor-ui', AI_SITE_IMPORTER_URL . 'assets/js/editor-ui.js', array(), AI_SITE_IMPORTER_VERSION, true );
        wp_enqueue_script( 'smwp-words', AI_SITE_IMPORTER_URL . 'assets/js/words.js', array( 'ai-site-editor-ui' ), AI_SITE_IMPORTER_VERSION, true );
        wp_localize_script( 'smwp-words', 'smwpWords', array(
            'ajax'   => admin_url( 'admin-ajax.php' ),
            'nonce'  => wp_create_nonce( 'ai_site_editor_save' ),
            'post'   => (int) $post_id,
            'user'   => get_current_user_id(),
            'token'  => AI_Site_Importer_Drafts::token( $post_id ),
            'upload' => current_user_can( 'upload_files' ),
        ) );
    }

    public static function save_roles() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Not allowed.', 'ai-site-importer' ), '', array( 'response' => 403 ) );
        }
        check_admin_referer( 'smwp_roles' );
        $in  = isset( $_POST['roles'] ) && is_array( $_POST['roles'] ) ? wp_unslash( $_POST['roles'] ) : array();
        $out = array();
        foreach ( wp_roles()->get_names() as $key => $name ) {
            if ( isset( $in[ $key ] ) && in_array( $in[ $key ], array( 'full', 'content' ), true ) ) {
                $role = get_role( $key );
                // Full editing changes page code, which only trusted roles may do in WordPress.
                $out[ $key ] = 'full' === $in[ $key ] && ! self::may_be_full( $role ) ? 'content' : $in[ $key ];
            }
        }
        update_option( self::OPTION, $out );
        wp_safe_redirect( add_query_arg( 'smwp_roles', 'saved', wp_get_referer() ?: admin_url( 'admin.php?page=ai-site-importer' ) ) );
        exit;
    }

    private static function may_be_full( $role ) {
        return $role && $role->has_cap( 'unfiltered_html' ) && $role->has_cap( 'edit_pages' ) && ! is_multisite();
    }

    public static function card() {
        $given = self::roles();
        ?>
        <div class="importer-card" id="smwp-roles">
            <div class="card-header"><h2><?php esc_html_e( 'Who can edit', 'ai-site-importer' ); ?></h2><span class="badge"><?php esc_html_e( 'Roles', 'ai-site-importer' ); ?></span></div>
            <p style="color:#64748b;margin-top:0;"><?php esc_html_e( 'Administrators can always do everything. Give your client or staff "Text and pictures only": they can change words, pictures and links on every SiteMirror page, but not the design.', 'ai-site-importer' ); ?></p>
            <?php if ( 'saved' === ( $_GET['smwp_roles'] ?? '' ) ) : ?><p role="status" style="color:#047857;font-weight:600"><?php esc_html_e( 'Saved.', 'ai-site-importer' ); ?></p><?php endif; ?>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <?php wp_nonce_field( 'smwp_roles' ); ?><input type="hidden" name="action" value="smwp_roles">
                <table class="widefat striped" style="max-width:640px;margin-bottom:14px"><tbody>
                <?php foreach ( wp_roles()->get_names() as $key => $name ) :
                    $role = get_role( $key );
                    if ( ! $role || $role->has_cap( 'manage_options' ) ) { continue; } ?>
                    <tr><td><label for="smwp-role-<?php echo esc_attr( $key ); ?>"><strong><?php echo esc_html( translate_user_role( $name ) ); ?></strong></label></td>
                    <td><select id="smwp-role-<?php echo esc_attr( $key ); ?>" name="roles[<?php echo esc_attr( $key ); ?>]">
                        <option value=""><?php esc_html_e( 'No editing', 'ai-site-importer' ); ?></option>
                        <option value="content" <?php selected( $given[ $key ] ?? '', 'content' ); ?>><?php esc_html_e( 'Text and pictures only', 'ai-site-importer' ); ?></option>
                        <?php if ( self::may_be_full( $role ) ) : ?><option value="full" <?php selected( $given[ $key ] ?? '', 'full' ); ?>><?php esc_html_e( 'Full editing', 'ai-site-importer' ); ?></option><?php endif; ?>
                    </select></td></tr>
                <?php endforeach; ?>
                </tbody></table>
                <p class="description"><?php esc_html_e( 'Full editing is offered only for roles that WordPress allows to write page code, such as Editor.', 'ai-site-importer' ); ?></p>
                <button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'ai-site-importer' ); ?></button>
            </form>
        </div>
        <?php
    }
}
