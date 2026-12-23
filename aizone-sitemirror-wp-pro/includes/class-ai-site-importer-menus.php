<?php
/**
 * Menu manager
 *
 * An imported header is a block of markup nobody wrote a UI for, and a site
 * usually carries the same menu twice - once as a desktop mega panel and once
 * as a mobile accordion. Adding a page therefore means hand-editing HTML in
 * two places, and the two drift apart: on the site this was built against,
 * the desktop menu already points at /services/on-page-seo/ while the mobile
 * one points at /services/one-page-seo/, which is a dead link nobody noticed.
 *
 * The way out is not to author markup. It is to copy an item that already
 * works and change its text and link: a clone inherits every class, every
 * hover state and every breakpoint rule of whatever design it came from,
 * without this plugin knowing a single thing about that design.
 *
 * So this file is a tag scanner, not a parser. It never rebuilds the header -
 * it locates byte ranges inside it and splices, leaving every other byte of
 * the imported markup exactly as the AI wrote it.
 *
 * By Imran Khadim - https://imrankhadim.com
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'AI_Site_Importer_Menus' ) ) {

class AI_Site_Importer_Menus {

    const BACKUP_OPTION = 'ai_site_importer_parts_backup';
    const MAX_BACKUPS   = 8;

    /**
     * Elements that never have a closing tag.
     */
    private static $void = array(
        'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link',
        'meta', 'param', 'source', 'track', 'wbr', 'path', 'circle', 'rect',
        'use', 'stop', 'polygon', 'polyline', 'ellipse', 'line',
    );

    /* ======================================================================
       SCANNING
       ====================================================================== */

    /**
     * Builds an element tree with byte offsets.
     *
     * DOMDocument is deliberately not used: it cannot report offsets, and
     * re-serialising through it rewrites imported markup, which this plugin
     * promises never to do.
     *
     * @return array List of elements: tag, attrs, class, start, inner_start,
     *               inner_end, end, parent, children.
     */
    public static function elements( $html ) {
        $html = (string) $html;

        // Comments and raw-text elements must not contribute tags.
        $masked = preg_replace_callback(
            '#<!--.*?-->|<(script|style|textarea)\b[^>]*>.*?</\1\s*>#is',
            function ( $m ) {
                return str_repeat( ' ', strlen( $m[0] ) );
            },
            $html
        );
        if ( null === $masked ) {
            $masked = $html;
        }

        $pattern = '/<(\/?)([a-zA-Z][a-zA-Z0-9:-]*)((?:"[^"]*"|\'[^\']*\'|[^>"\'])*)(\/?)>/s';
        if ( ! preg_match_all( $pattern, $masked, $matches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER ) ) {
            return array();
        }

        $elements = array();
        $stack    = array();

        foreach ( $matches as $m ) {
            $offset   = $m[0][1];
            $length   = strlen( $m[0][0] );
            $is_close = ( '/' === $m[1][0] );
            $tag      = strtolower( $m[2][0] );
            $attrs    = $m[3][0];
            $self     = ( '/' === $m[4][0] ) || in_array( $tag, self::$void, true );

            if ( $is_close ) {
                for ( $i = count( $stack ) - 1; $i >= 0; $i-- ) {
                    if ( $elements[ $stack[ $i ] ]['tag'] === $tag ) {
                        $elements[ $stack[ $i ] ]['inner_end'] = $offset;
                        $elements[ $stack[ $i ] ]['end']       = $offset + $length;
                        $stack = array_slice( $stack, 0, $i );
                        break;
                    }
                }
                continue;
            }

            $parent = empty( $stack ) ? -1 : $stack[ count( $stack ) - 1 ];
            $class  = '';
            if ( preg_match( '/\bclass\s*=\s*"([^"]*)"|\bclass\s*=\s*\'([^\']*)\'/i', $attrs, $cm ) ) {
                $class = trim( '' !== $cm[1] ? $cm[1] : ( isset( $cm[2] ) ? $cm[2] : '' ) );
            }

            $elements[] = array(
                'tag'         => $tag,
                'attrs'       => $attrs,
                'class'       => $class,
                'start'       => $offset,
                'inner_start' => $offset + $length,
                'inner_end'   => $offset + $length,
                'end'         => $offset + $length,
                'parent'      => $parent,
                'children'    => array(),
            );

            $index = count( $elements ) - 1;
            if ( $parent >= 0 ) {
                $elements[ $parent ]['children'][] = $index;
            }
            if ( ! $self ) {
                $stack[] = $index;
            }
        }

        return $elements;
    }

    /**
     * The repeated link lists inside a chunk of markup.
     *
     * A menu is recognised structurally rather than by class name, so it
     * works on markup this plugin has never seen: a parent whose element
     * children repeat the same signature, where each of those children is a
     * link or directly contains one.
     *
     * @return array Groups: label, parent, items[], signature.
     */
    public static function groups( $html ) {
        $elements = self::elements( $html );
        $groups   = array();

        foreach ( $elements as $parent_index => $parent ) {
            if ( count( $parent['children'] ) < 2 ) {
                continue;
            }

            $by_signature = array();
            foreach ( $parent['children'] as $child_index ) {
                $child                              = $elements[ $child_index ];
                $signature                          = $child['tag'] . '.' . self::first_class( $child['class'] );
                $by_signature[ $signature ][]       = $child_index;
            }

            foreach ( $by_signature as $signature => $child_indexes ) {
                if ( count( $child_indexes ) < 2 ) {
                    continue;
                }

                $items = array();
                foreach ( $child_indexes as $child_index ) {
                    $link_index = self::item_link( $elements, $child_index );
                    if ( $link_index < 0 ) {
                        $items = array();
                        break;
                    }
                    $items[] = self::describe_item( $html, $elements, $child_index, $link_index );
                }

                if ( count( $items ) < 2 ) {
                    continue;
                }

                // A row of buttons that all point at the same place is not a
                // menu; a menu goes to different pages.
                $targets = array_unique( wp_list_pluck( $items, 'href' ) );
                if ( count( $targets ) < 2 ) {
                    continue;
                }

                $groups[] = array(
                    'signature' => $signature,
                    'label'     => self::label_for( $html, $elements, $parent_index, $items ),
                    'context'   => self::context_for( $elements, $parent_index ),
                    'parent'    => $parent_index,
                    'start'     => $parent['inner_start'],
                    'end'       => $parent['inner_end'],
                    'items'     => $items,
                );
            }
        }

        return $groups;
    }

    /**
     * Whether a menu belongs to the desktop bar or the mobile drawer.
     *
     * A design carries the same menu twice and the two look identical in a
     * list, which is exactly how one of them ends up edited and the other
     * forgotten. The class names on the wrappers are the only reliable clue,
     * and by convention they say so plainly.
     *
     * @return string desktop, mobile, or '' when it cannot tell.
     */
    private static function context_for( $elements, $index ) {
        $classes = '';
        $current = $index;
        $depth   = 0;

        while ( $current >= 0 && $depth < 8 ) {
            $classes .= ' ' . $elements[ $current ]['class'] . ' ' . $elements[ $current ]['tag'];
            $current  = $elements[ $current ]['parent'];
            $depth++;
        }

        if ( preg_match( '/(^|[\s_-])(mnav|mobile|mob|offcanvas|off-canvas|drawer|burger|hamburger|slide-menu|side-menu)/i', $classes ) ) {
            return 'mobile';
        }
        if ( preg_match( '/(^|[\s_-])(desktop|mega|main-nav|primary|navbar|topbar)/i', $classes ) ) {
            return 'desktop';
        }

        return '';
    }

    private static function first_class( $class ) {
        $class = trim( (string) $class );
        if ( '' === $class ) {
            return '';
        }
        $parts = preg_split( '/\s+/', $class );
        return isset( $parts[0] ) ? $parts[0] : '';
    }

    /**
     * The link that gives an item its label, or -1.
     *
     * Only the item itself or one of its direct children counts. A link
     * buried deeper belongs to something nested inside the item - a whole
     * mega panel, say - and using it would label the item wrongly.
     */
    private static function item_link( $elements, $item_index ) {
        if ( 'a' === $elements[ $item_index ]['tag'] ) {
            return $item_index;
        }

        foreach ( $elements[ $item_index ]['children'] as $child_index ) {
            if ( 'a' === $elements[ $child_index ]['tag'] ) {
                return $child_index;
            }
        }

        return -1;
    }

    /**
     * Pulls the editable fields out of one menu item.
     */
    private static function describe_item( $html, $elements, $item_index, $link_index ) {
        $link  = $elements[ $link_index ];
        $inner = substr( $html, $link['inner_start'], $link['inner_end'] - $link['inner_start'] );

        $href = '';
        if ( preg_match( '/\bhref\s*=\s*"([^"]*)"|\bhref\s*=\s*\'([^\']*)\'/i', $link['attrs'], $hm ) ) {
            $href = '' !== $hm[1] ? $hm[1] : ( isset( $hm[2] ) ? $hm[2] : '' );
        }

        // Designs put the title and the one-line description in two separate
        // elements inside the link; simpler menus have neither.
        $text_children = array();
        foreach ( $link['children'] as $child_index ) {
            $child = $elements[ $child_index ];
            $text  = trim( wp_strip_all_tags( substr( $html, $child['inner_start'], $child['inner_end'] - $child['inner_start'] ) ) );
            if ( '' !== $text ) {
                $text_children[] = array( 'index' => $child_index, 'text' => $text );
            }
        }

        $label = '';
        $desc  = '';
        if ( ! empty( $text_children ) ) {
            $label = $text_children[0]['text'];
            if ( isset( $text_children[1] ) ) {
                $desc = $text_children[1]['text'];
            }
        } else {
            $label = trim( wp_strip_all_tags( $inner ) );
        }

        return array(
            'item'       => $item_index,
            'link'       => $link_index,
            'start'      => $elements[ $item_index ]['start'],
            'end'        => $elements[ $item_index ]['end'],
            'href'       => html_entity_decode( $href, ENT_QUOTES ),
            'label'      => html_entity_decode( $label, ENT_QUOTES ),
            'desc'       => html_entity_decode( $desc, ENT_QUOTES ),
            'label_node' => isset( $text_children[0] ) ? $text_children[0]['index'] : -1,
            'desc_node'  => isset( $text_children[1] ) ? $text_children[1]['index'] : -1,
        );
    }

    /**
     * A name a human will recognise for a group.
     *
     * The trigger that opens a mega panel sits immediately before it in the
     * markup, and an accordion's title sits in the <summary> before it - so
     * the nearest piece of link or summary text above the group is almost
     * always the right name for it.
     */
    private static function label_for( $html, $elements, $parent_index, array $items = array() ) {
        $parent = $elements[ $parent_index ];
        $before = substr( $html, 0, $parent['start'] );

        // A heading or the link that opens the group stands right in front of it.
        $near = substr( $before, -2000 );
        if ( preg_match( '#<(summary|h[1-6]|strong|b)\b[^>]*>\s*([^<>]{2,40}?)\s*</\1>\s*(?:</?(?:div|nav|ul|section|details|summary|li|span)\b[^>]*>\s*)*$#is', $near, $m )
            || preg_match( '#<(button|a)\b[^>]*>\s*([^<>]{2,40}?)\s*(?:<svg\b.{0,900}?</svg>\s*)?</\1>\s*(?:<(?:div|nav|ul|section)\b[^>]*>\s*)*$#is', $near, $m ) ) {
            return trim( $m[2] );
        }
        // Without one it is known by what is in it: "Cart, My account, Track an order".
        $names = array_filter( array_map( static fn( $i ) => trim( (string) ( $i['label'] ?? '' ) ), $items ) );
        if ( $names ) {
            return implode( ', ', array_slice( $names, 0, 3 ) ) . ( count( $names ) > 3 ? '…' : '' );
        }

        $class = self::first_class( $parent['class'] );

        return $class ? ucwords( str_replace( array( '-', '_' ), ' ', $class ) ) : ucfirst( $parent['tag'] );
    }

    /* ======================================================================
       READING THE SITE'S MENUS
       ====================================================================== */

    /**
     * Every menu group in the shared header and footer.
     *
     * @return array part => groups
     */
    public static function all_groups() {
        $found = array();

        if ( ! class_exists( 'AI_Site_Importer_Parts' ) ) {
            return $found;
        }

        foreach ( AI_Site_Importer_Parts::names() as $which ) {
            $part = AI_Site_Importer_Parts::get( $which );
            $html = (string) $part['html'];
            if ( '' === trim( $html ) ) {
                continue;
            }
            $groups = self::groups( $html );
            if ( ! empty( $groups ) ) {
                $found[ $which ] = $groups;
            }
        }

        return $found;
    }

    /* ======================================================================
       EDITING
       ====================================================================== */

    /**
     * Replaces one item's text and link, in place.
     *
     * @return string|WP_Error The rewritten markup.
     */
    public static function write_item( $html, $group_index, $item_index, $fields ) {
        $located = self::locate( $html, $group_index, $item_index );
        if ( is_wp_error( $located ) ) {
            return $located;
        }

        list( $elements, $item ) = $located;

        $edits = array();

        if ( isset( $fields['href'] ) ) {
            $link  = $elements[ $item['link'] ];
            $attrs = $link['attrs'];
            $new   = preg_replace(
                '/(\bhref\s*=\s*")[^"]*(")|(\bhref\s*=\s*\')[^\']*(\')/i',
                '${1}${3}' . esc_url( $fields['href'] ) . '${2}${4}',
                $attrs,
                1,
                $count
            );
            if ( ! $count ) {
                $new = $attrs . ' href="' . esc_url( $fields['href'] ) . '"';
            }
            if ( null !== $new ) {
                $edits[] = array(
                    'start' => $link['start'] + 1 + strlen( $link['tag'] ),
                    'end'   => $link['inner_start'] - ( self::ends_self_closing( $html, $link ) ? 2 : 1 ),
                    'text'  => $new,
                );
            }
        }

        foreach ( array( 'label' => 'label_node', 'desc' => 'desc_node' ) as $field => $node_key ) {
            if ( ! isset( $fields[ $field ] ) ) {
                continue;
            }

            $node_index = $item[ $node_key ];
            if ( $node_index < 0 ) {
                // Simple menus have no inner element; the link's own text is
                // the label, and there is nowhere to put a description.
                if ( 'label' === $field ) {
                    $link    = $elements[ $item['link'] ];
                    $edits[] = array(
                        'start' => $link['inner_start'],
                        'end'   => $link['inner_end'],
                        'text'  => esc_html( $fields[ $field ] ),
                    );
                }
                continue;
            }

            $node    = $elements[ $node_index ];
            $edits[] = array(
                'start' => $node['inner_start'],
                'end'   => $node['inner_end'],
                'text'  => esc_html( $fields[ $field ] ),
            );
        }

        return self::splice( $html, $edits );
    }

    /**
     * Copies an item and drops the copy in after it.
     *
     * The copy is a byte-for-byte duplicate, so it keeps the classes and the
     * structure of whatever design it came from - which is the whole reason
     * this is done by cloning rather than by writing new markup.
     */
    public static function duplicate_item( $html, $group_index, $item_index, $fields = array() ) {
        $located = self::locate( $html, $group_index, $item_index );
        if ( is_wp_error( $located ) ) {
            return $located;
        }

        list( $elements, $item ) = $located;

        $markup = substr( $html, $item['start'], $item['end'] - $item['start'] );
        $markup = self::strip_editor_ids( $markup );

        $with_copy = substr( $html, 0, $item['end'] ) . "\n" . $markup . substr( $html, $item['end'] );

        if ( empty( $fields ) ) {
            return $with_copy;
        }

        // The copy is the item straight after the one it came from.
        $groups = self::groups( $with_copy );
        if ( ! isset( $groups[ $group_index ]['items'][ $item_index + 1 ] ) ) {
            return $with_copy;
        }

        return self::write_item( $with_copy, $group_index, $item_index + 1, $fields );
    }

    public static function delete_item( $html, $group_index, $item_index ) {
        $located = self::locate( $html, $group_index, $item_index );
        if ( is_wp_error( $located ) ) {
            return $located;
        }

        list( $elements, $item ) = $located;

        $groups = self::groups( $html );
        if ( count( $groups[ $group_index ]['items'] ) < 2 ) {
            return new WP_Error( 'ais_menu_last_item', __( 'A menu needs at least one item left in it.', 'ai-site-importer' ) );
        }

        return self::splice( $html, array( array( 'start' => $item['start'], 'end' => $item['end'], 'text' => '' ) ) );
    }

    /**
     * Swaps an item with its neighbour.
     */
    public static function move_item( $html, $group_index, $item_index, $direction ) {
        $groups = self::groups( $html );
        if ( ! isset( $groups[ $group_index ] ) ) {
            return new WP_Error( 'ais_menu_group', __( 'That menu is no longer there.', 'ai-site-importer' ) );
        }

        $items = $groups[ $group_index ]['items'];
        $other = ( 'up' === $direction ) ? $item_index - 1 : $item_index + 1;

        if ( ! isset( $items[ $item_index ], $items[ $other ] ) ) {
            return $html;
        }

        $first  = $items[ min( $item_index, $other ) ];
        $second = $items[ max( $item_index, $other ) ];

        $first_html  = substr( $html, $first['start'], $first['end'] - $first['start'] );
        $second_html = substr( $html, $second['start'], $second['end'] - $second['start'] );
        $between     = substr( $html, $first['end'], $second['start'] - $first['end'] );

        return substr( $html, 0, $first['start'] )
            . $second_html . $between . $first_html
            . substr( $html, $second['end'] );
    }

    /**
     * Copies the whole block a menu lives in - trigger and panel together.
     *
     * Duplicating only the list would give a second set of links with nothing
     * to open them. The unit a user means by "another column" is the nav item
     * that owns the panel, so that is what gets cloned.
     */
    public static function duplicate_column( $html, $group_index, $new_label = '' ) {
        $groups = self::groups( $html );
        if ( ! isset( $groups[ $group_index ] ) ) {
            return new WP_Error( 'ais_menu_group', __( 'That menu is no longer there.', 'ai-site-importer' ) );
        }

        $elements = self::elements( $html );
        $block    = self::owning_block( $elements, $groups[ $group_index ]['parent'] );

        if ( $block < 0 ) {
            return new WP_Error( 'ais_menu_column', __( 'This menu is not inside a block that can be copied on its own.', 'ai-site-importer' ) );
        }

        $element = $elements[ $block ];
        $markup  = self::strip_editor_ids( substr( $html, $element['start'], $element['end'] - $element['start'] ) );

        if ( '' !== $new_label ) {
            // Rename only the trigger, which is the first link or summary in
            // the copy - the items inside keep their own names.
            $markup = preg_replace_callback(
                '#(<(?:a|summary)\b[^>]*>)(.*?)(</(?:a|summary)\s*>)#is',
                function ( $m ) use ( &$new_label ) {
                    if ( '' === $new_label ) {
                        return $m[0];
                    }
                    $inner = preg_replace( '#(^|>)[^<>]+#', '${1}' . esc_html( $new_label ), $m[2], 1 );
                    $new_label = '';
                    return $m[1] . $inner . $m[3];
                },
                $markup,
                1
            );
        }

        return substr( $html, 0, $element['end'] ) . "\n" . $markup . substr( $html, $element['end'] );
    }

    /**
     * The ancestor that is itself one item of a bigger menu.
     */
    private static function owning_block( $elements, $index ) {
        $current = $index;

        while ( $current >= 0 ) {
            $parent = $elements[ $current ]['parent'];
            if ( $parent < 0 ) {
                return $current;
            }

            $siblings = 0;
            $signature = $elements[ $current ]['tag'] . '.' . self::first_class( $elements[ $current ]['class'] );
            foreach ( $elements[ $parent ]['children'] as $sibling ) {
                if ( $elements[ $sibling ]['tag'] . '.' . self::first_class( $elements[ $sibling ]['class'] ) === $signature ) {
                    $siblings++;
                }
            }

            if ( $siblings >= 2 ) {
                return $current;
            }

            $current = $parent;
        }

        return -1;
    }

    /* ======================================================================
       HELPERS
       ====================================================================== */

    private static function locate( $html, $group_index, $item_index ) {
        $groups = self::groups( $html );
        if ( ! isset( $groups[ $group_index ]['items'][ $item_index ] ) ) {
            return new WP_Error( 'ais_menu_item', __( 'That menu item is no longer there - reload the page and try again.', 'ai-site-importer' ) );
        }

        return array( self::elements( $html ), $groups[ $group_index ]['items'][ $item_index ] );
    }

    private static function ends_self_closing( $html, $element ) {
        return '/>' === substr( $html, $element['inner_start'] - 2, 2 );
    }

    /**
     * Applies replacements back to front, so earlier offsets stay valid.
     */
    private static function splice( $html, $edits ) {
        usort( $edits, function ( $a, $b ) {
            return $b['start'] - $a['start'];
        } );

        foreach ( $edits as $edit ) {
            $html = substr( $html, 0, $edit['start'] ) . $edit['text'] . substr( $html, $edit['end'] );
        }

        return $html;
    }

    /**
     * A clone must not inherit the original's editor ids, or the visual
     * editor would address two elements by the same name.
     */
    private static function strip_editor_ids( $markup ) {
        $stripped = preg_replace( '/\s+data-ais-id\s*=\s*("[^"]*"|\'[^\']*\')/i', '', $markup );
        if ( null !== $stripped ) {
            $markup = $stripped;
        }

        $stripped = preg_replace( '/\s+id\s*=\s*("ais-[^"]*"|\'ais-[^\']*\')/i', '', $markup );

        return null === $stripped ? $markup : $stripped;
    }

    /* ======================================================================
       SAVING, WITH A WAY BACK
       ====================================================================== */

    /**
     * Stores the current header and footer before anything overwrites them.
     */
    public static function snapshot( $note = '' ) {
        if ( ! class_exists( 'AI_Site_Importer_Parts' ) ) {
            return;
        }

        $backups = get_option( self::BACKUP_OPTION, array() );
        if ( ! is_array( $backups ) ) {
            $backups = array();
        }

        array_unshift( $backups, array(
            'time'  => current_time( 'mysql' ),
            'note'  => $note,
            'parts' => AI_Site_Importer_Parts::get_all(),
        ) );

        update_option( self::BACKUP_OPTION, array_slice( $backups, 0, self::MAX_BACKUPS ), false );
    }

    public static function backups() {
        $backups = get_option( self::BACKUP_OPTION, array() );
        return is_array( $backups ) ? $backups : array();
    }

    public static function restore( $index ) {
        $backups = self::backups();
        if ( ! isset( $backups[ $index ]['parts'] ) || ! class_exists( 'AI_Site_Importer_Parts' ) ) {
            return false;
        }

        self::snapshot( __( 'before restoring', 'ai-site-importer' ) );

        foreach ( $backups[ $index ]['parts'] as $which => $part ) {
            AI_Site_Importer_Parts::save( $which, $part['html'], $part['enabled'] );
        }

        return true;
    }

    /**
     * Writes a part back, keeping a copy of what was there.
     */
    public static function save_part( $which, $html, $note = '' ) {
        if ( ! class_exists( 'AI_Site_Importer_Parts' ) ) {
            return false;
        }

        $part = AI_Site_Importer_Parts::get( $which );
        if ( (string) $part['html'] === (string) $html ) {
            return true;
        }

        self::snapshot( $note );

        return AI_Site_Importer_Parts::save( $which, $html, $part['enabled'] );
    }
}

}
