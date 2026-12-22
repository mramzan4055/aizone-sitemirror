<?php
/**
 * How pages behave in the editor canvas and on narrow screens (v13.0.0):
 * safe mode (the page's own scripts paused) and the layout guard.
 */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Canvas {

    public static function register() {
        add_action( 'wp_head', array( __CLASS__, 'guard' ), 32 );
    }

    public static function safe_mode( $editing ) {
        return $editing && isset( $_GET['ais_safe'] ) && '1' === $_GET['ais_safe'];
    }

    /** Stop scripts from running without removing them, so a save keeps them. */
    public static function pause( $html ) {
        $out = preg_replace_callback(
            '#<script\b((?:\s+[^\s"\'<>/=]+(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s"\'>]+))?)*)\s*>#i',
            static function ( $m ) {
                $attrs = $m[1];
                $type  = '';
                if ( preg_match( '#\stype\s*=\s*(["\']?)([^"\'\s>]*)\1#i', $attrs, $t ) ) {
                    $type  = $t[2];
                    $attrs = str_replace( $t[0], '', $attrs );
                }
                if ( preg_match( '#json|template|html|smwp-off#i', $type ) ) {
                    return $m[0];
                }
                return '<script type="text/smwp-off" data-smwp-type="' . esc_attr( $type ) . '"' . $attrs . '>';
            },
            $html
        );
        return null === $out ? $html : $out;
    }

    /** Undo pause() and drop layout guard marks before anything is stored. */
    public static function restore( $html ) {
        $out = preg_replace_callback(
            '#(<script\b[^>]*?)\stype="text/smwp-off" data-smwp-type="([^"]*)"#i',
            static function ( $m ) {
                return $m[1] . ( '' === $m[2] ? '' : ' type="' . $m[2] . '"' );
            },
            $html
        );
        $html = null === $out ? $html : $out;
        if ( false === strpos( $html, 'data-sm-fit=' ) ) {
            return $html;
        }
        $out = preg_replace( '#\sdata-sm-fit="[a-z ]*"#', '', $html );
        return null === $out ? $html : $out;
    }

    /**
     * Editor only: remembers containers the page's own scripts redraw. The
     * public page redraws them again, so edits made inside cannot survive.
     */
    const BUILT_JS = <<<'JS'
(function(){var found=window.smwpBuilt=[];var watch=new MutationObserver(function(list){list.forEach(function(m){var t=m.target,size=0,i,n;
if(!m.removedNodes.length||t.nodeType!==1||t===document.documentElement||t.closest('[data-smx],[data-ais-global],[data-ais-component],[data-ais-loop],.ai-editor-ui'))return;
for(i=0;i<m.addedNodes.length;i++){n=m.addedNodes[i];if(n.nodeType===1)size+=n.textContent.length}
if(size>600&&found.indexOf(t)<0)found.push(t)})});
watch.observe(document.documentElement,{childList:true,subtree:true});
addEventListener('load',function(){setTimeout(function(){watch.disconnect();if(found.length&&window.parent!==window)window.parent.postMessage({type:'ai-editor-script-built'},location.origin)},2500)})})();
JS;

    public static function guard() {
        $page_id = $GLOBALS['ai_site_importer_rendering_page_id'] ?? 0;
        if ( ! $page_id ) {
            return;
        }
        if ( isset( $_GET['ai_site_edit_mode'] ) && current_user_can( 'manage_options' ) ) {
            // Whatever the design or its scripts do, the canvas must scroll and
            // a loading screen must not cover what is being edited.
            echo '<style id="smwp-edit-scroll">html{overflow-y:auto!important}body{overflow:visible!important}'
                . 'body :is(#preloader,#loader,.preloader,.page-preloader,.site-preloader,.page-loader,.site-loader,.loading-screen,.loader-wrapper,.splash-screen){display:none!important}</style>' . "\n";
            echo '<script id="smwp-edit-scroll-js">window.smwpEditing=1;["wheel","mousewheel","touchmove"].forEach(function(t){window.addEventListener(t,function(e){e.stopImmediatePropagation()},{capture:true,passive:true})});</script>' . "\n";
        }
        if ( isset( $_GET['ai_site_edit_mode'] ) && current_user_can( 'manage_options' ) ) {
            echo '<script id="smwp-built-js">' . self::BUILT_JS . "</script>\n";
        }
        if ( isset( $_GET['ais_safe'], $_GET['ai_site_edit_mode'] ) ) {
            // With scripts paused, nothing will reveal these.
            echo '<style id="smwp-safe">[data-aos]{opacity:1!important;transform:none!important}body [class*="preloader" i]{display:none!important}</style>' . "\n";
        }
        // A configured site is an exact copy of a finished design: nothing to correct.
        if ( '0' === get_option( 'smwp_layout_guard', '1' ) || AI_Site_Importer_Auto_SEO::managed( $page_id ) ) {
            return;
        }
        echo '<style id="smwp-guard">body{overflow-x:clip}:where(img,video,iframe,embed,object){max-width:100%}:where(img[width][height]){height:auto}body{overflow-wrap:break-word}:where(pre){max-width:100%;overflow-x:auto}'
            . '[data-sm-fit]{max-width:100%!important;min-width:0!important;box-sizing:border-box!important}[data-sm-fit~="wrap"]{flex-wrap:wrap!important}'
            . '[data-sm-fit~="grid"]{grid-template-columns:repeat(auto-fit,minmax(min(240px,100%),1fr))!important}[data-sm-fit~="margin"]{margin-left:0!important;margin-right:0!important}'
            . '[data-sm-fit~="width"]{width:100%!important}[data-sm-fit~="scroll"]{display:block!important;overflow-x:auto!important}[data-sm-fit~="text"]{white-space:normal!important;overflow-wrap:anywhere!important}</style>' . "\n";
        // Inline and tiny: no extra request, and it runs as soon as the page is parsed.
        $js = file_get_contents( AI_SITE_IMPORTER_PATH . 'assets/js/layout-guard.js' );
        echo '<script id="smwp-guard-js">' . $js . "</script>\n";
    }

    /** Start the editor frame, falling back to safe mode after a load that never finished. */
    public static function loader( $page_id, $safe ) {
        ?>
        <script>
        (function () {
            var frame = document.getElementById('ai-editor-iframe');
            var key = 'smwp_loading_<?php echo (int) $page_id; ?>';
            var chosen = '<?php echo esc_js( $safe ); ?>';
            var stuck = false;
            try { stuck = chosen === '' && !!localStorage.getItem(key); localStorage.setItem(key, '1'); } catch (e) {}
            var done = function () { try { localStorage.removeItem(key); } catch (e) {} };
            var url = frame.getAttribute('data-src');
            if (chosen === '1' || stuck) url += (url.indexOf('?') < 0 ? '?' : '&') + 'ais_safe=1';
            if (stuck) {
                var link = document.getElementById('smwp-safe');
                link.classList.add('is-on');
                link.textContent = 'Safe mode on';
                link.href = link.href.replace(/safe=1$/, 'safe=0');
                link.title = 'The last load did not finish, so page scripts are off. Click to turn them on.';
            }
            // A hung page never gets as far as these.
            window.addEventListener('message', function (e) {
                if (e.data && e.data.type === 'ai-editor-ready') setTimeout(done, 3000);
            });
            window.addEventListener('pagehide', done);
            frame.src = url;
        })();
        </script>
        <?php
    }
}
