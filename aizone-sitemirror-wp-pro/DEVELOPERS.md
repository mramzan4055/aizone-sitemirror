# For developers

Put your code in a small plugin of your own, never in this one: an update replaces the plugin folder. Every example here works as it stands. Load your code at any time before `init`.

## Your own ready-made section

It appears in the section library with its own group chip. The preview, Section look, "Check phone view", drafts and history work with it.

```php
add_filter( 'smwp_sections', function ( $list ) {
    $list['acme-team'] = array(
        'name'        => 'Team in a row',
        'group'       => 'Acme',
        'description' => 'Small round photos with a name and a role.',
        'html'        => '<section class="acme-team"><h2>Our team</h2><div class="acme-team__row">'
            . '<div class="acme-team__one"><i class="acme-team__face"></i><h3>Name</h3><p>Role</p></div>'
            . '<div class="acme-team__one"><i class="acme-team__face"></i><h3>Name</h3><p>Role</p></div>'
            . '</div></section>',
        'css'         => '.acme-team{padding:80px 24px;text-align:center}.acme-team__row{display:flex;flex-wrap:wrap;gap:32px;justify-content:center}'
            . '.acme-team__face{display:block;width:96px;height:96px;margin:0 auto 12px;border-radius:50%;background:#dbe4f0;overflow:hidden}',
        // The item list: selector of one item, and its name in the editor.
        'items'       => array( '.acme-team__one', 'Person' ),
        // Places that can take a picture. kind: face, logo, icon or fill.
        'slots'       => array( array( 'kind' => 'face', 'label' => 'Photo', 'sel' => '.acme-team__face' ) ),
    );
    return $list;
} );
```

- The id may hold a-z, 0-9 and dashes, and should start with your own prefix. Do not change it later: pages remember it.
- Prefix every class. The CSS is copied into the page when the section is added, so a later change of your CSS does not reach pages that already use it.
- Use the site's own colours and fonts: `var(--ais-accent, #1d4ed8)`, `var(--ais-font-heading, inherit)`, `var(--ais-font-body, inherit)`.
- Scripts in the HTML are not supported. Enqueue a script the WordPress way.

## Your own dynamic field

A field appears in the lists "Dynamic text", "Dynamic picture" or "Dynamic link". When it has no value on a page, the visitor sees what is written in the editor.

```php
add_filter( 'smwp_dynamic_fields', function ( $list, $post_id ) {
    $list['text'][] = array( 'acme:open', 'Open now?', 'Acme' ); // key, label, group. Also: pic, link.
    return $list;
}, 10, 2 );

add_filter( 'smwp_dynamic_value', function ( $value, $key, $post_id, $use ) {
    return 'acme:open' === $key ? ( current_time( 'G' ) < 18 ? 'Open today until 18:00' : 'Closed now' ) : $value;
}, 10, 4 );
```

- `$use` is `text`, `pic` or `link`. For `pic` return an attachment id or an address.
- Text is escaped and link addresses are checked by the plugin. Return plain values, not HTML.
- Return `null` or an empty text for "no value".
- Custom fields and ACF fields are listed by themselves. Fields starting with an underscore are never shown.

## Your own condition under "Who sees this"

The part is taken out of the page on the server, so visitors who may not see it do not receive it.

```php
add_filter( 'smwp_conditions', function ( $list ) {
    $list[] = array( 'acme_day', 'Day of the week', array( array( 'work', 'Monday to Friday' ), array( 'weekend', 'Weekend' ) ) );
    return $list;
} );

add_filter( 'smwp_condition', function ( $show, $name, $value ) {
    return 'acme_day' === $name ? ( current_time( 'N' ) < 6 ) === ( 'work' === $value ) : $show;
}, 10, 3 );
```

- The name may hold a-z and underscores.
- A condition nobody answers hides the part. If your plugin is switched off, nothing private appears.
- Page caches store one version for everybody. Tell your cache not to store pages whose content depends on the visitor.

## A design for a route of your own

The route appears on the Templates screen, where the owner chooses a page as its design.

```php
add_filter( 'smwp_template_slots', function ( $slots ) {
    $slots['acme_event'] = array(
        'label'       => 'Event page',
        'description' => 'The design of every event.',
        'auto'        => array(),
        'tokens'      => array(),
        'is'          => function () { return is_singular( 'acme_event' ); },
    );
    return $slots;
} );
```

## Something more on each card of a post or product grid

```php
add_filter( 'smwp_loop_card', function ( $html, $post, $settings ) {
    return $html . '<p class="acme-min">' . esc_html( ceil( str_word_count( wp_strip_all_tags( $post->post_content ) ) / 200 ) ) . ' min</p>';
}, 10, 3 );
```

This text is printed as it is. Escape it yourself.

## Who may edit

| Right | What it allows |
|---|---|
| `smwp_edit` | The whole editor. The person also needs `unfiltered_html` and `edit_pages`, because the design is page code. |
| `smwp_edit_content` | Text, pictures and link addresses only |

Administrators always have both. The owner gives them to roles under More Tools. A role plugin can give the same capabilities. On a multisite network only super admins have `unfiltered_html`, so others get the small editor at most.

## A shared section anywhere

`[smwp_section id="12"]` prints shared section 12 with its styles on any page, also outside SiteMirror. In PHP: `AI_Site_Importer_Together::section( 12 )`.

## The head of the page

`smwp_document_head` receives the finished head of an imported page: `( $head, $page_id, $args )`.

## Tests

The tests come in a separate ZIP and are not part of the installed plugin. See `tests/README.md` there. Run them on a test website only.

## Store previews (15.11.0)

`includes/previews/*.json` hold the pages of each ready store as visitors see them. After changing a store design, make them again on a test site: see the head of `tests/tools/make-previews.py`. Previews without sample products, of websites and of single pages are drawn live and need nothing.

Pages made here do not take over output, templates or styles from the active theme (`includes/class-ai-site-importer-quiet.php`). Functions in a theme's `functions.php` stay hooked.
