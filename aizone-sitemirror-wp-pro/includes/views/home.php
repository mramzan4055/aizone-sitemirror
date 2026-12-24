<?php
/** SiteMirror home and export workspace. Only the optional sheet contains settings. */
defined('ABSPATH') || exit;
$site = preg_replace('~^https?://~i', '', untrailingslashit(home_url('/')));
$icons = [
    'forms' => '<rect x="5" y="4" width="14" height="17" rx="3"/><path d="M9 9h6M9 13h6M9 17h3"/>',
    'speed' => '<path d="M4 18a9 9 0 1 1 16 0H4Zm8-4 4-5"/><circle cx="12" cy="14" r="1"/>',
    'history' => '<path d="M3 4v5h5M3.6 9a9 9 0 1 1 .9 8M12 7v5l3.5 2"/>',
    'tools' => '<rect x="3" y="3" width="7" height="7" rx="2"/><rect x="14" y="3" width="7" height="7" rx="2"/><rect x="3" y="14" width="7" height="7" rx="2"/><rect x="14" y="14" width="7" height="7" rx="2"/>',
    'down' => '<path d="M12 3v12m-5-5 5 5 5-5M4 15v3a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-3"/>',
    'tune' => '<path d="M3 7h4m5 0h9M3 17h9m5 0h4"/><circle cx="9.5" cy="7" r="2.5"/><circle cx="14.5" cy="17" r="2.5"/>',
    'globe' => '<circle cx="12" cy="12" r="9"/><ellipse cx="12" cy="12" rx="4" ry="9"/><path d="M3 12h18"/>',
    'right' => '<path d="m9 5 7 7-7 7"/>',
    'close' => '<path d="M6 6l12 12M18 6 6 18"/>',
    'check' => '<path d="m5 12 5 5 9-10"/>',
    'alert' => '<path d="M12 5v8m0 5v.15" stroke-width="2.7"/>',
    'refresh' => '<path d="M20.5 4v6h-6m5.6 0a8.5 8.5 0 1 0-.5 6"/>',
    'zip' => '<path d="M5 5h14v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2ZM4 3h16v4H4zM11 10h2m-2 3h2m-2 3h2"/>',
    'import' => '<path d="M4 14v4a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-4M12 15V3m-5 5 5-5 5 5"/>',
    'edit' => '<path d="m4 16-1 5 5-1L21 7l-4-4L4 16Zm10-10 4 4"/>',
    'plus' => '<rect x="3" y="3" width="18" height="18" rx="4"/><path d="M7 12h10M12 7v10"/>',
    'menus' => '<path d="M4 6h16M4 12h16M4 18h12"/>',
    'layout' => '<rect x="3" y="4" width="18" height="16" rx="3"/><path d="M3 10h18M10 10v10"/>',
    'popup' => '<rect x="3" y="4" width="18" height="16" rx="3"/><rect x="8" y="9" width="8" height="6" rx="1.5"/>',
    'help' => '<circle cx="12" cy="12" r="9"/><path d="M9.5 9a2.5 2.5 0 1 1 4.3 1.8c-1 .9-1.8 1-1.8 2.7m0 3v.1"/>',
    'trash' => '<path d="M3 6h18M9 6V3h6v3M5.5 6l1 14h11l1-14M10 10v6m4-6v6"/>',
    'arrow' => '<path d="M5 12h14m-6-6 6 6-6 6"/>',
];
$icon = static function($key) use ($icons) {
    // Only fixed local SVG paths from the list above are used.
    echo '<svg aria-hidden="true" focusable="false" class="sm-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">'.$icons[$key].'</svg>';
};
$close = static function() use ($icon) { ?>
    <button type="button" class="sm-icon-btn" data-close aria-label="Close"><?php $icon('close'); ?></button>
<?php };
$tools = [
    'ai-site-import'=>['import','Import a ZIP'], 'ai-site-clone'=>['globe','Copy a website'],
    'ai-site-editor'=>['edit','Edit pages'], 'ai-site-pages'=>['plus','Add a page'],
    'ai-site-menus'=>['menus','Menus'], 'ai-site-templates'=>['layout','Templates'],
    'ai-site-popups'=>['popup','Popups'], 'ai-site-tools'=>['tune','Site status and tools'],
    'ai-site-guide'=>['help','Getting started'],
];
?>
<div class="wrap sm-studio" id="smwp-app" data-review="<?php echo !empty($review) ? 1 : 0; ?>" data-home="<?php echo esc_url(home_url('/')); ?>">
    <header class="sm-top">
        <a class="sm-wordmark" href="<?php echo esc_url(admin_url('admin.php?page=ai-site-importer')); ?>" aria-label="<?php echo esc_attr(AI_Site_Importer_Brand::name()); ?> dashboard">
            <?php echo AI_Site_Importer_Brand::svg(34); // phpcs:ignore WordPress.Security.EscapeOutput ?>
            <span><?php echo esc_html(AI_Site_Importer_Brand::name()); ?></span>
        </a>
        <nav aria-label="<?php echo esc_attr(AI_Site_Importer_Brand::name()); ?>">
            <?php if (!$dashboard) : ?><a class="sm-nav" href="<?php echo esc_url(admin_url('admin.php?page=ai-site-importer')); ?>" aria-label="Dashboard"><?php $icon('layout'); ?><span>Dashboard</span></a><?php endif; ?>
            <button id="smwp-history-open" type="button" class="sm-nav" aria-label="Export history" aria-haspopup="dialog"><?php $icon('history'); ?><span>History</span></button>
            <button <?php if ($dashboard) echo 'hidden'; ?> id="smwp-tools-open" type="button" class="sm-nav" aria-label="More tools" aria-haspopup="dialog"><?php $icon('tools'); ?><span>Tools</span></button>
        </nav>
    </header>
    <?php if (!empty($notice['message'])) : ?>
        <div class="sm-info" role="status"><?php echo wp_kses($notice['message'],['a'=>['href'=>[], 'target'=>[], 'rel'=>[]], 'strong'=>[], 'em'=>[]]); ?></div>
    <?php endif; ?>
    <div id="smwp-error" class="sm-message" role="alert" hidden></div>
    <noscript><p>Enable JavaScript to export this website.</p></noscript>
    <?php if ($dashboard) {
        $importLog = array_filter((array)get_option('_ai_site_importer_history',[]),'is_array');
        uasort($importLog,static fn($a,$b)=>strcmp((string)($b['import_date']??''),(string)($a['import_date']??'')));
        require __DIR__ . '/dashboard.php';
    } ?>
    <section <?php if ($dashboard) echo 'hidden'; ?> class="sm-sheet" id="smwp-sheet" data-state="idle" aria-labelledby="smwp-title">
        <div class="sm-feature">
            <div class="sm-art" aria-hidden="true">
                <?php require __DIR__ . '/folder.php'; ?>
                <span class="sm-stamp"><?php $icon('check');$icon('alert'); ?></span>
            </div>
            <h1 id="smwp-title" tabindex="-1">Export your website</h1>
            <p id="smwp-subtitle">Save public pages, images and SEO metadata in one ZIP.</p>
            <div id="smwp-live" class="sm-sr" aria-live="polite" aria-atomic="true"></div>
            <div id="smwp-ready">
                <p class="sm-hint" id="smwp-pending" hidden>An export is already running. Choose Resume in Export history below.</p>
                <div class="sm-segment sm-format" role="radiogroup" aria-label="Export format" aria-describedby="smwp-subtitle">
                    <label><input type="radio" name="smwp-output" value="static" <?php checked(($pref['format']??'static')!=='migration'); ?>><span>Static HTML</span></label>
                    <label><input type="radio" name="smwp-output" value="migration" <?php checked($pref['format']??'static','migration'); ?>><span>WordPress</span></label>
                </div>
                <div class="sm-which" id="smwp-which" role="radiogroup" aria-label="Which pages" aria-describedby="smwp-which-note">
                    <label><input type="radio" name="smwp-which" value="published" <?php checked(($pref['which']??'published')!=='all'); ?>><span><strong>Published</strong><b data-n="published">…</b><small>Live pages, posts and products. Faster.</small></span></label>
                    <label><input type="radio" name="smwp-which" value="all" <?php checked($pref['which']??'published','all'); ?>><span><strong>All</strong><b data-n="all">…</b><small>Also every category, tag and author list</small></span></label>
                </div>
                <p class="sm-hint" id="smwp-which-note"></p>
                <div class="sm-actions">
                    <button class="sm-button sm-primary" type="button" id="smwp-start" disabled><?php $icon('down'); ?><span>Export HTML</span></button>
                    <button class="sm-button" type="button" id="smwp-customize" aria-haspopup="dialog"><?php $icon('tune'); ?>Customize</button>
                </div>
                <p class="sm-hint" id="smwp-target" hidden></p>
                <p class="sm-hint" id="smwp-limit" hidden></p>
            </div>
            <div id="smwp-current" hidden>
                <div id="smwp-meter" hidden>
                    <div class="sm-bar" role="progressbar" aria-label="Export progress" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><span></span></div>
                    <div class="sm-meter-label"><span id="smwp-stage"></span><strong id="smwp-percent"></strong></div>
                </div>
                <div id="smwp-job-actions" class="sm-actions"></div>
            </div>
        </div>
        <div class="sm-site" id="smwp-site">
            <span class="sm-host"><?php $icon('globe'); ?><span><?php echo esc_html($site); ?></span></span>
            <button type="button" id="smwp-pages-open" class="sm-link" aria-haspopup="dialog" disabled><span id="smwp-count">Finding pages…</span><?php $icon('right'); ?></button>
        </div>
        <div id="smwp-results" hidden></div>
    </section>
    <section id="smwp-last" class="sm-log" aria-labelledby="smwp-log-title">
        <div class="sm-log-top">
            <h2 id="smwp-log-title">Export history</h2>
            <button type="button" class="sm-link" id="smwp-all" aria-haspopup="dialog" hidden>View all</button>
        </div>
        <div id="smwp-recent"><p class="sm-log-empty">Loading exports…</p></div>
    </section>
    <?php if($dashboard): ?>
    <section id="smwp-import-log" class="sm-log" aria-labelledby="smwp-import-log-title">
        <div class="sm-log-top">
            <h2 id="smwp-import-log-title">Import history</h2>
            <a class="sm-link" href="<?php echo $to('ai-site-import'); ?>#sm-import-history">View all</a>
        </div>
        <?php if(!$importLog): ?><p class="sm-log-empty">No imports yet.</p><?php endif; ?>
        <?php foreach (array_slice($importLog,0,3,true) as $sid=>$entry):
            $name = $entry['source_name'] ?? preg_replace('/-[a-f0-9]{13}$/i','',(string)($entry['folder_name']??''));
            $date = !empty($entry['import_date']) ? mysql2date(get_option('date_format').' '.get_option('time_format'),$entry['import_date']) : '';
            $count = count((array)($entry['pages']??[]));
            ?>
            <div class="sm-row">
                <div class="sm-file"><?php $icon('import'); ?><div><strong><?php echo esc_html($name ?: 'Website import'); ?></strong>
                    <small><?php echo esc_html(($date ? $date.' · ' : '').sprintf(_n('%d page','%d pages',$count,'ai-site-importer'),$count)); ?></small></div>
                </div>
                <a class="sm-link" href="<?php echo $to('ai-site-import'); ?>#import-row-<?php echo esc_attr(rawurlencode((string)$sid)); ?>">Manage</a>
            </div>
        <?php endforeach; ?>
    </section>
    <?php endif; ?>
    <footer class="sm-signature"><?php echo esc_attr(AI_Site_Importer_Brand::name()); ?> <span>·</span> <?php echo esc_html(SMWP_VERSION); ?></footer>

    <dialog id="smwp-options" aria-labelledby="smwp-options-title">
        <form id="smwp-form" novalidate>
            <div class="sm-dialog-head"><h2 id="smwp-options-title">Customize export</h2><?php $close(); ?></div>
            <div class="sm-dialog-body">
                <fieldset><legend>Format</legend>
                    <div class="sm-segment">
                        <label><input type="radio" name="format" value="static" <?php checked(($pref['format']??'static')!=='migration'); ?>><span>HTML website</span></label>
                        <label><input type="radio" name="format" value="migration" <?php checked($pref['format']??'static','migration'); ?>><span>WordPress migration</span></label>
                    </div>
                    <p id="smwp-format-note" class="sm-hint"></p>
                </fieldset>
                <fieldset><legend>Pages</legend>
                    <div class="sm-segment sm-three">
                        <label><input type="radio" name="scope" value="published" <?php checked(($pref['which']??'published')!=='all'); ?>><span>Published</span></label>
                        <label><input type="radio" name="scope" value="all" <?php checked($pref['which']??'published','all'); ?>><span>All</span></label>
                        <label><input type="radio" name="scope" value="selected"><span>Choose pages</span></label>
                    </div>
                    <div id="smwp-selection" hidden>
                        <input type="search" id="smwp-filter" placeholder="Search pages" aria-label="Search pages to export">
                        <div class="sm-kinds" id="smwp-post-kinds" role="radiogroup" aria-label="Kind of page"></div>
                        <div class="sm-picker-top"><span id="smwp-selected-count" aria-live="polite"></span><span class="sm-both"><button type="button" class="sm-link" id="smwp-shown">Select these</button><button type="button" class="sm-link" id="smwp-clear">Clear</button></span></div>
                        <div class="sm-list sm-select" id="smwp-posts"></div>
                        <p class="sm-hint">Only the pages you tick are exported, with the pictures they show.</p>
                    </div>
                </fieldset>
                <label class="sm-switch">Copy pictures from other websites into the ZIP<input type="checkbox" name="outside" <?php checked($pref['outside'] ?? true); ?> role="switch"></label>
                <label class="sm-switch">Include site search<input type="checkbox" name="local_search" <?php checked($pref['local_search'] ?? true); ?> role="switch"></label>
                <details id="smwp-advanced">
                    <summary>Advanced settings<?php $icon('right'); ?></summary>
                    <label class="sm-field">Capture method
                        <select id="smwp-capture" name="capture" aria-describedby="smwp-method-note"><?php foreach (['auto'=>'Automatic','browser'=>'Browser only','server'=>'Server only'] as $value=>$title): ?><option value="<?php echo esc_attr($value); ?>" <?php selected($pref['capture'] ?? 'auto',$value); ?>><?php echo esc_html($title); ?></option><?php endforeach; ?></select>
                    </label>
                    <p class="sm-hint" id="smwp-method-note"></p>
                    <label class="sm-field">Publish URL <span>(optional)</span>
                        <input id="smwp-destination" name="destination" type="url" placeholder="<?php echo esc_attr(home_url('/')); ?>" value="<?php echo esc_attr($pref['destination']??''); ?>">
                    </label>
                    <p class="sm-hint">Leave blank to keep this domain in SEO links.</p>
                    <label class="sm-field">Copy all files from these websites <span>(rarely needed)</span>
                        <input id="smwp-hosts" name="asset_hosts" type="text" placeholder="cdn.example.com" value="<?php echo esc_attr($pref['asset_hosts'] ?? ''); ?>">
                    </label>
                    <p class="sm-hint">Pictures, fonts and styles are copied without this. Enter names separated by commas, only from websites you trust. Reviews, chat and maps stay live.</p>
                    <label class="sm-field">Previous website addresses
                        <input id="smwp-legacy" name="legacy_sites" type="text" placeholder="https://old.example.com/" value="<?php echo esc_attr($pref['legacy_sites'] ?? ''); ?>">
                    </label>
                    <label class="sm-field">Capture limit in MB
                        <input id="smwp-budget" name="max_mb" type="number" min="20" max="3900" required value="<?php echo esc_attr(in_array((int)($pref['max_mb'] ?? 0), [0, 1000], true) ? 3000 : (int)$pref['max_mb']); ?>">
                    </label>
                    <p class="sm-hint">Allowed range is 20–1,000 MB. The ZIP size may differ.</p>
                    <div id="smwp-checks" class="sm-hint"></div>
                </details>
                <p class="sm-hint">Bookings, payments and form submissions still need a live service.</p>
                <div role="alert" class="sm-message" id="smwp-invalid" hidden></div>
            </div>
            <div class="sm-dialog-foot"><button type="button" class="sm-link" id="smwp-reset">Reset defaults</button><button class="sm-button sm-primary" type="submit">Apply</button></div>
        </form>
    </dialog>
    <dialog id="smwp-pages" aria-labelledby="smwp-page-title">
        <div class="sm-dialog-head"><h2 id="smwp-page-title">Pages to export</h2><?php $close(); ?></div>
        <div class="sm-dialog-body">
            <input type="search" id="smwp-page-search" aria-label="Find a page" placeholder="Find a page" autofocus>
            <div class="sm-kinds" id="smwp-page-kinds" role="radiogroup" aria-label="Kind of page"></div>
            <div class="sm-picker-top"><span id="smwp-page-total" aria-live="polite"></span><button type="button" id="smwp-refresh" class="sm-link"><?php $icon('refresh'); ?>Refresh</button></div>
            <div class="sm-list" id="smwp-discovery"></div>
            <div class="sm-hint" id="smwp-excluded"></div>
        </div>
        <div class="sm-dialog-foot"><button type="button" class="sm-link" id="smwp-pick">Change selection</button><button type="button" class="sm-button sm-primary" data-close>Done</button></div>
    </dialog>
    <dialog id="smwp-library" aria-labelledby="smwp-library-title">
        <div class="sm-dialog-head"><h2 id="smwp-library-title">Export history</h2><?php $close(); ?></div>
        <div class="sm-dialog-body"><div id="smwp-history-error" class="sm-message" role="alert" hidden></div><div id="smwp-history"></div><p class="sm-hint">Download a ZIP as often as you like. Each one is kept for 60 days.</p></div>
    </dialog>
    <dialog id="smwp-tools" aria-labelledby="smwp-tools-title">
        <div class="sm-dialog-head"><h2 id="smwp-tools-title">More tools</h2><?php $close(); ?></div>
        <div class="sm-dialog-body"><?php foreach ($tools as $slug=>[$key,$title]) : ?>
            <a class="sm-tool" href="<?php echo esc_url(admin_url('admin.php?page='.$slug)); ?>"><?php $icon($key); ?><span><?php echo esc_html($title); ?></span><?php $icon('right'); ?></a>
        <?php endforeach; ?></div>
    </dialog>
    <dialog id="smwp-repair" aria-labelledby="smwp-repair-title">
        <div class="sm-dialog-head"><h2 id="smwp-repair-title">Refresh pages</h2><?php $close(); ?></div>
        <div class="sm-dialog-body">
            <p>Choose pages to capture again. The original ZIP stays in History.</p>
            <input type="search" id="smwp-repair-filter" aria-label="Search pages to refresh" placeholder="Search pages">
            <div class="sm-list sm-select" id="smwp-repair-list"></div>
            <div role="alert" id="smwp-repair-error" class="sm-message" hidden></div>
        </div>
        <div class="sm-dialog-foot"><span id="smwp-repair-count"></span><button type="button" id="smwp-repair-start" class="sm-button sm-primary">Create new ZIP</button></div>
    </dialog>
    <template id="smwp-icons"><?php foreach(['down','right','zip','refresh','trash','arrow'] as $key): ?><span data-icon="<?php echo esc_attr($key); ?>"><?php $icon($key); ?></span><?php endforeach; ?></template>
</div>
