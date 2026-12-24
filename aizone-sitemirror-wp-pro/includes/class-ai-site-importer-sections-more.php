<?php
/**
 * v15.25.0: a real map by address, a picture with points to press, a list of
 * videos and blog rows. All of them read correctly with no script.
 */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Sections_More {

    public static function all() {
        return array(
            'map-live'       => array( 'name' => 'Map: type your address', 'category' => 'Conversion', 'description' => 'A real Google map of your address, with a button for the way there. The map loads only when a visitor scrolls to it.' ),
            'picture-points' => array( 'name' => 'Picture with points to press', 'category' => 'Interactive', 'description' => 'Numbers on a photo; a press opens a short text. For a product, a room or a plan. Also works with the keyboard and with no script.' ),
            'video-list'     => array( 'name' => 'Several videos side by side', 'category' => 'Interactive', 'description' => 'Pictures with a play button. Each player loads only after the press, so the page stays fast. Paste a YouTube or Vimeo link on each.' ),
            'blog-rows'      => array( 'name' => 'Blog: newest posts in rows', 'category' => 'Blog', 'description' => 'Your newest posts by themselves: a small picture, category, title and date in each row.' ),
        );
    }

    public static function get( $id ) {
        $map = array( 'map-live' => 'map_live', 'picture-points' => 'picture_points', 'video-list' => 'video_list', 'blog-rows' => 'blog_rows' );
        return isset( $map[ $id ] ) ? self::{$map[ $id ]}() : null;
    }

    private static function head( $c, $eyebrow, $title, $sub = '' ) {
        return '<div class="' . $c . '__head"><span>' . $eyebrow . '</span><h2>' . $title . '</h2>' . ( $sub ? '<p>' . $sub . '</p>' : '' ) . '</div>';
    }

    private static function head_css( $c ) {
        return '.' . $c . '{background:#fff;color:var(--ais-ink,#0f172a);padding:96px 24px}.' . $c . ' *{box-sizing:border-box}.' . $c . '__in{max-width:1120px;margin:0 auto}'
            . '.' . $c . '__head{max-width:640px;margin:0 0 36px}.' . $c . '__head span{font-size:14px;font-weight:700;color:var(--ais-accent-dark,#c2410c)}.' . $c . '__head h2{margin:8px 0 10px;font-size:clamp(28px,3.8vw,46px);line-height:1.1;letter-spacing:-.03em;font-weight:750}.' . $c . '__head p{margin:0;font-size:17px;line-height:1.6;color:#475569}'
            . '@media(max-width:640px){.' . $c . '{padding:68px 18px}}';
    }

    /** The address the frame and the button use. Also in editor-iframe-section.js. */
    public static function map_url( $address ) {
        return 'https://www.google.com/maps?q=' . rawurlencode( $address ) . '&output=embed';
    }

    private static function map_live() {
        $a    = 'Badshahi Mosque, Lahore';
        $html = '<section class="ais-mp" data-ais-section="map-live" id="map"><div class="ais-mp__in">'
            . '<div class="ais-mp__copy"><span>Find us</span><h2>Here we are</h2><p class="ais-mp__addr">Write your street, house number and city here.</p><a class="ais-mp__btn" href="https://www.google.com/maps/dir/?api=1&amp;destination=' . rawurlencode( $a ) . '" target="_blank" rel="noopener" data-ais-route>Show me the way</a></div>'
            . '<div class="ais-mp__map"><iframe data-ais-map="' . $a . '" src="' . esc_url( self::map_url( $a ) ) . '" title="Map" loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen></iframe></div></div></section>';
        $css  = '.ais-mp{background:#f8fafc;color:var(--ais-ink,#0f172a);padding:96px 24px}.ais-mp *{box-sizing:border-box}.ais-mp__in{max-width:1120px;margin:0 auto;display:grid;grid-template-columns:1fr 1.7fr;gap:48px;align-items:center}'
            . '.ais-mp__copy>span{font-size:14px;font-weight:700;color:var(--ais-accent-dark,#c2410c)}.ais-mp h2{margin:8px 0 14px;font-size:clamp(28px,3.8vw,46px);line-height:1.1;letter-spacing:-.03em;font-weight:750}.ais-mp__addr{margin:0 0 26px;font-size:18px;line-height:1.6;color:#475569}'
            . '.ais-mp__btn{display:inline-flex;align-items:center;min-height:50px;padding:0 26px;border-radius:12px;background:var(--ais-ink,#0f172a);color:#fff;font-weight:700;text-decoration:none}.ais-mp__btn:hover{opacity:.88}.ais-mp__btn:focus-visible{outline:3px solid var(--ais-accent,#ea580c);outline-offset:3px}'
            . '.ais-mp__map{position:relative;height:440px;border-radius:22px;overflow:hidden;background:#e2e8f0}.ais-mp__map iframe{position:absolute;inset:0;width:100%;height:100%;border:0}'
            . '@media(max-width:860px){.ais-mp{padding:68px 18px}.ais-mp__in{grid-template-columns:1fr;gap:28px}.ais-mp__map{height:360px}}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function picture_points() {
        $p = array( array( 26, 38, 'Solid wood', 'Oak from one tree, oiled by hand. It gets nicer with every year.' ), array( 58, 62, 'Washable cover', 'Take it off, wash it at 30 degrees, put it back on.' ), array( 79, 27, 'Quiet light', 'Bright enough for reading, soft enough for the evening.' ) );
        $o = '';
        foreach ( $p as $x ) {
            $o .= '<details class="ais-pp__p" name="ais-pp" style="left:' . $x[0] . '%;top:' . $x[1] . '%"><summary aria-label="' . $x[2] . '"></summary><div><b>' . $x[2] . '</b><p>' . $x[3] . '</p></div></details>';
        }
        $html = '<section class="ais-pp" data-ais-section="picture-points"><div class="ais-pp__in">' . self::head( 'ais-pp', 'Look closer', 'Good down to the details', 'Press a point in the picture.' ) . '<div class="ais-pp__pic"><img src="' . esc_attr( AI_Site_Importer_Sections::ph( 1280, 760, 'Your picture', '#e2e8f0', '#94a3b8' ) ) . '" alt="" loading="lazy">' . $o . '</div></div></section>';
        $css  = self::head_css( 'ais-pp' ) . '.ais-pp__pic{position:relative;border-radius:22px;background:#e2e8f0;counter-reset:pp}.ais-pp__pic>img{display:block;width:100%;height:auto;min-height:320px;object-fit:cover;border-radius:22px}'
            . '.ais-pp__p{position:absolute;margin:-22px 0 0 -22px;counter-increment:pp}.ais-pp__p[open]{z-index:3}.ais-pp__p summary{display:grid;place-items:center;width:44px;height:44px;border-radius:50%;background:#fff;color:var(--ais-ink,#0f172a);font-weight:800;font-size:16px;cursor:pointer;list-style:none;box-shadow:0 0 0 8px rgba(255,255,255,.35),0 10px 26px -8px rgba(15,23,42,.6);transition:background .2s,color .2s}.ais-pp__p summary::-webkit-details-marker{display:none}.ais-pp__p summary::before{content:counter(pp)}'
            . '.ais-pp__p:is([open],:hover)>summary{background:var(--ais-accent,#ea580c);color:#fff}.ais-pp__p summary:focus-visible{outline:3px solid var(--ais-ink,#0f172a);outline-offset:4px}'
            . '.ais-pp__p>div{position:absolute;top:58px;left:50%;width:270px;transform:translateX(-50%);padding:18px 20px;border-radius:16px;background:#fff;box-shadow:0 24px 60px -20px rgba(15,23,42,.5)}.ais-pp__p b{display:block;font-size:17px;font-weight:700}.ais-pp__p p{margin:6px 0 0;font-size:15.5px;line-height:1.55;color:#475569}'
            . '@media(max-width:700px){.ais-pp__pic,.ais-pp__pic>img{border-radius:16px}.ais-pp__p>div{position:fixed;inset:auto 14px 14px;width:auto;transform:none;z-index:60}}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function video_list() {
        $v = '';
        foreach ( array( 'How we work', 'A day with us', 'Questions, answered' ) as $n => $t ) {
            $v .= '<article class="ais-vl__v"><div class="ais-vl__box"><a href="#" data-ais-lite data-title="' . $t . '" aria-label="Play: ' . $t . '"><img src="' . esc_attr( AI_Site_Importer_Sections::ph( 640, 360, 'Video picture', array( '#334155', '#1e3a5f', '#3f3a5a' )[ $n ], '#64748b' ) ) . '" alt="" loading="lazy"><i aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M8 5.500v13l11-6.500z" fill="currentColor"/></svg></i></a></div><h3>' . $t . '</h3><p>One line about this film.</p></article>';
        }
        $html = '<section class="ais-vl" data-ais-section="video-list"><div class="ais-vl__in">' . self::head( 'ais-vl', 'Films', 'See for yourself' ) . '<div class="ais-vl__all">' . $v . '</div></div></section>';
        $css  = self::head_css( 'ais-vl' ) . '.ais-vl__all{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(300px,100%),1fr));gap:28px}.ais-vl__box{position:relative;aspect-ratio:16/9;border-radius:16px;overflow:hidden;background:#0f172a}.ais-vl__box a{position:absolute;inset:0;color:#fff}.ais-vl__box img{width:100%;height:100%;object-fit:cover;transition:scale .5s}.ais-vl__box a:hover img{scale:1.04}.ais-vl__box a:focus-visible{outline:4px solid var(--ais-accent,#ea580c);outline-offset:-4px}.ais-vl__box iframe{position:absolute;inset:0;width:100%;height:100%;border:0}'
            . '.ais-vl__box i{position:absolute;left:50%;top:50%;width:62px;height:62px;margin:-31px 0 0 -31px;border-radius:50%;background:var(--ais-accent,#ea580c);display:grid;place-items:center}.ais-vl__box svg{width:26px;height:26px;margin-left:3px}.ais-vl h3{margin:16px 0 4px;font-size:19px;line-height:1.3;font-weight:700}.ais-vl__v p{margin:0;font-size:16px;line-height:1.55;color:#475569}@media(prefers-reduced-motion:reduce){.ais-vl__box img{transition:none}}';
        return array( 'html' => $html, 'css' => $css );
    }

    private static function blog_rows() {
        $r = '';
        foreach ( array( array( 'Guides', 'Your first headline goes here' ), array( 'News', 'A second title, short and clear' ), array( 'Ideas', 'A third one, written for your readers' ), array( 'Guides', 'A fourth, about a question you hear often' ) ) as $x ) {
            $r .= '<article><a class="ais-br__img" href="#"><img src="' . esc_attr( AI_Site_Importer_Sections::ph( 320, 220, $x[0], '#e2e8f0', '#94a3b8' ) ) . '" alt="" loading="lazy"></a><div><span>' . $x[0] . '</span><h3><a href="#">' . $x[1] . '</a></h3></div><time>Sep 28, 2026</time></article>';
        }
        $html = '<section class="ais-br" data-ais-section="blog-rows" data-posts="live"><div class="ais-br__in"><div class="ais-br__top"><h2>News and stories</h2><a class="ais-s-blog__all" href="#">View all posts</a></div>' . $r . '</div></section>';
        $css  = '.ais-br{background:#fff;color:var(--ais-ink,#0f172a);padding:96px 24px}.ais-br *{box-sizing:border-box}.ais-br__in{max-width:1000px;margin:0 auto}.ais-br__top{display:flex;flex-wrap:wrap;align-items:end;justify-content:space-between;gap:10px 24px;margin-bottom:26px}.ais-br h2{margin:0;font-size:clamp(28px,3.8vw,46px);line-height:1.1;letter-spacing:-.03em;font-weight:750}.ais-br .ais-s-blog__all{display:inline-flex;align-items:center;min-height:44px;font-weight:700;color:var(--ais-accent-dark,#c2410c)}'
            . '.ais-br article{display:grid;grid-template-columns:150px minmax(0,1fr) auto;gap:26px;align-items:center;padding:20px 0;border-top:1px solid #e2e8f0}.ais-br article:last-child{border-bottom:1px solid #e2e8f0}.ais-br__img{display:block;overflow:hidden;border-radius:12px}.ais-br img{display:block;width:100%;height:100px;object-fit:cover;transition:scale .4s}.ais-br article:hover img{scale:1.05}'
            . '.ais-br span{font-size:14px;font-weight:700;color:var(--ais-accent-dark,#c2410c)}.ais-br h3{margin:4px 0 0;font-size:clamp(19px,2.2vw,25px);line-height:1.25;letter-spacing:-.015em;font-weight:700}.ais-br h3 a{color:inherit;text-decoration:none}.ais-br h3 a:hover{text-decoration:underline;text-underline-offset:4px}.ais-br time{font-size:15px;color:#64748b;white-space:nowrap}'
            . '@media(max-width:700px){.ais-br{padding:68px 18px}.ais-br article{grid-template-columns:104px minmax(0,1fr);gap:6px 16px}.ais-br__img{grid-row:1/3}.ais-br img{height:88px}.ais-br time{grid-column:2}}@media(prefers-reduced-motion:reduce){.ais-br img{transition:none}}';
        return array( 'html' => $html, 'css' => $css );
    }
}
