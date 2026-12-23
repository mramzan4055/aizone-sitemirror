<?php
/** v15.11.0: the top of the dashboard. A shop sees orders and stock, a website sees pages and messages. */
defined('ABSPATH') || exit;
$on    = AI_Site_Importer_Shop::on() && current_user_can('manage_woocommerce');
$kit   = $on && get_option(AI_Site_Importer_Store_Kits::OPTION);
$goods = $on ? (int)(wp_count_posts('product')->publish ?? 0) : 0;
$shop  = $on && ($kit || $goods);
$done  = 0;
if (isset($_GET['show']) && in_array($_GET['show'], ['shop','site'], true)) update_user_meta(get_current_user_id(), 'smwp_board', $_GET['show'], '');
$show  = $shop && 'site' !== get_user_meta(get_current_user_id(), 'smwp_board', true) ? 'shop' : 'site';
$go    = static fn($page, $more = []) => esc_url(add_query_arg(['page'=>$page] + $more, admin_url('admin.php')));
$front = 'page' === get_option('show_on_front') ? (int)get_option('page_on_front') : 0;
$mine  = $front && get_post_meta($front, '_ai_site_importer_page', true);
$edit  = $mine ? $go('ai-site-editor', ['post_id'=>$front]) : $go('ai-site-editor');
$new   = !$shop && !$mine && !$importLog;
$todo  = [];
if ('shop' === $show) {
    $b    = AI_Site_Importer_Orders::brief();
    $whole = static fn($v) => preg_replace('/[.,]0+(?=\D*$)/u', '', $v); // 1,500.00 is easier to read as 1,500
    $few  = AI_Site_Importer_Products::ending();
    $every = AI_Site_Importer_Store_Setup::checks();
    $todo = array_values(array_filter($every, static fn($c) => !$c['ok']));
    $done = count($every) - count($todo);
    foreach ($todo as &$c) if ('#' === $c['to'][0]) $c['to'] = AI_Site_Importer_Store_Setup::url(substr($c['to'], 1));
    unset($c);
    if ($letters = AI_Site_Importer_Messages::fresh()) array_unshift($todo, ['name'=>sprintf(/* translators: %d: number of messages */ _n('%d new message','%d new messages',$letters,'ai-site-importer'),$letters),'why'=>__('From the forms on your website.','ai-site-importer'),'to'=>AI_Site_Importer_Messages::url()]);
    $tiles = [
        [__('Sales today','ai-site-importer'), $whole($b['today'][1]), sprintf(_n('%d order','%d orders',$b['today'][0],'ai-site-importer'),$b['today'][0]), $go('ai-site-orders'), ''],
        [__('Last 7 days','ai-site-importer'), $whole($b['week'][1]), sprintf(_n('%d order','%d orders',$b['week'][0],'ai-site-importer'),$b['week'][0]), $go('ai-site-orders'), ''],
        [__('To send','ai-site-importer'), number_format_i18n($b['new']), $b['new'] ? __('Waiting for you','ai-site-importer') : __('All done','ai-site-importer'), $go('ai-site-orders'), $b['new'] ? 'is-do' : ''],
        [__('Running out','ai-site-importer'), number_format_i18n($few['n']), $few['n'] ? __('Fill up soon','ai-site-importer') : __('Enough of everything you count','ai-site-importer'), $go('ai-site-products',['view'=>'stock']), $few['n'] ? 'is-low' : ''],
    ];
$fast = [];
} else {
    $since = gmdate('Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS);
    $mail  = new WP_Query(['post_type'=>AI_Site_Importer_Forms::ENTRY_CPT,'post_status'=>'any','posts_per_page'=>5,'date_query'=>[['column'=>'post_date_gmt','after'=>$since]]]);
    if ('0' === (string)get_option('blog_public','1')) $todo[] = ['name'=>__('Hidden from Google','ai-site-importer'),'why'=>__('WordPress asks search engines to stay away. Switch that off when you are ready.','ai-site-importer'),'to'=>admin_url('options-reading.php')];
    if ($mine && !AI_Site_Importer_Chrome::logo_id()) $todo[] = ['name'=>__('Your logo','ai-site-importer'),'why'=>__('The header shows your name in words until you choose one.','ai-site-importer'),'to'=>$on ? AI_Site_Importer_Store_Setup::url('brand') : admin_url('admin.php?page=ai-site-chrome')];
    if (get_option('smwp_site_profile')) $todo = array_merge($todo, AI_Site_Importer_Sites::samples());
    $tiles = [
        [__('Pages','ai-site-importer'), number_format_i18n((int)(wp_count_posts('page')->publish ?? 0)), __('Visitors can see them','ai-site-importer'), $go('ai-site-editor'), ''],
        [__('Messages, last 30 days','ai-site-importer'), number_format_i18n($mail->found_posts), __('From your contact forms','ai-site-importer'), $go('ai-site-form-entries'), $mail->found_posts ? 'is-do' : ''],
        [__('Articles','ai-site-importer'), number_format_i18n((int)(wp_count_posts('post')->publish ?? 0)), __('In your blog','ai-site-importer'), esc_url(admin_url('edit.php')), ''],
    ];
    $fast = [['edit',__('Edit home page','ai-site-importer'),$edit],['plus',__('Add a page','ai-site-importer'),$go('ai-site-build').'#smv-page'],['menus',__('Menus','ai-site-importer'),$go('ai-site-menus')],['layout',__('Header & Footer','ai-site-importer'),$go('ai-site-chrome')],['globe',__('Site SEO','ai-site-importer'),$go('ai-site-seo')],['popup',__('Change design','ai-site-importer'),$go('ai-site-build')]];
}
if (!AI_Site_Importer_Shop::on() && get_option(AI_Site_Importer_Store_Kits::OPTION)) array_unshift($todo, ['name'=>__('WooCommerce is switched off','ai-site-importer'),'why'=>__('Your shop is asleep: customers cannot order. Your products and orders are safe. Switch it on under Plugins.','ai-site-importer'),'to'=>admin_url('plugins.php?s=woocommerce')]);
if (AI_Site_Importer_Trouble::recent()) array_unshift($todo, ['name'=>__('Something went wrong','ai-site-importer'),'why'=>__('Your website kept working. See what happened.','ai-site-importer'),'to'=>admin_url('admin.php?page=ai-site-tools#trouble')]);
?>
<?php if ('shop' === $show) AI_Site_Importer_Desk::bar('home'); else echo '<link rel="stylesheet" href="' . esc_url(AI_SITE_IMPORTER_URL . 'assets/css/desk.css?ver=' . AI_SITE_IMPORTER_VERSION) . '">'; ?>
<div class="smb" <?php if ('shop' === $show) : ?>data-ajax="<?php echo esc_url(admin_url('admin-ajax.php')); ?>" data-orders="<?php echo esc_attr(wp_create_nonce('smwp_orders')); ?>" data-products="<?php echo esc_attr(wp_create_nonce('smwp_products')); ?>" data-sent="<?php esc_attr_e('On the way','ai-site-importer'); ?>" data-undo="<?php esc_attr_e('Undo','ai-site-importer'); ?>" data-failed="<?php esc_attr_e('It did not work. Load this page again and try once more.','ai-site-importer'); ?>"<?php endif; ?>>
    <div class="smb-top">
        <div><h1><?php echo esc_html(html_entity_decode(get_bloginfo('name'), ENT_QUOTES, 'UTF-8') ?: $site); ?></h1><a class="sm-address" target="_blank" rel="noopener" href="<?php echo esc_url(home_url('/')); ?>"><?php $icon('globe'); echo esc_html($site); ?></a></div>
        <div class="smb-do"><?php if ('shop' === $show) : ?><a class="smb-btn" href="<?php echo $edit; ?>"><?php $icon('edit'); esc_html_e('Edit home page','ai-site-importer'); ?></a><a class="smb-btn is-main" href="<?php echo $go('ai-site-products',['new'=>1]); ?>"><?php $icon('plus'); esc_html_e('Add a product','ai-site-importer'); ?></a><?php endif; ?>
        <?php if ($shop) : ?><nav class="smb-seg" aria-label="<?php esc_attr_e('Show','ai-site-importer'); ?>"><a href="<?php echo $go('ai-site-importer',['show'=>'shop']); ?>" <?php if ('shop' === $show) echo 'aria-current="page"'; ?>><?php esc_html_e('Store','ai-site-importer'); ?></a><a href="<?php echo $go('ai-site-importer',['show'=>'site']); ?>" <?php if ('site' === $show) echo 'aria-current="page"'; ?>><?php esc_html_e('Website','ai-site-importer'); ?></a></nav><?php endif; ?></div>
    </div>
    <?php if ($new) : ?>
    <section class="smb-start"><h2><?php esc_html_e('What do you want to make?','ai-site-importer'); ?></h2>
        <a href="<?php echo $go('ai-site-build'); ?>"><?php $icon('zip'); ?><strong><?php esc_html_e('An online store','ai-site-importer'); ?></strong><small><?php esc_html_e('Seven designs with cart, checkout, orders and stock','ai-site-importer'); ?></small></a>
        <a href="<?php echo $go('ai-site-build'); ?>#smwp-sites"><?php $icon('layout'); ?><strong><?php esc_html_e('A website','ai-site-importer'); ?></strong><small><?php esc_html_e('Eight designs for a business, school, clinic and more','ai-site-importer'); ?></small></a>
        <a href="<?php echo $go('ai-site-import'); ?>"><?php $icon('import'); ?><strong><?php esc_html_e('Bring in a website I have','ai-site-importer'); ?></strong><small><?php esc_html_e('From a ZIP file or an address','ai-site-importer'); ?></small></a>
    </section>
    <?php else : ?>
    <div class="smb-tiles is-<?php echo count($tiles); ?>"><?php foreach ($tiles as $t) : ?>
        <a class="<?php echo esc_attr($t[4]); ?>" href="<?php echo $t[3]; ?>"><span class="smb-k"><?php echo esc_html($t[0]); ?></span><span class="smb-v"><span<?php echo 'is-do' === $t[4] ? ' data-wait' : ''; ?>><?php echo esc_html($t[1]); ?></span><small><?php echo esc_html($t[2]); ?></small></span></a>
    <?php endforeach; ?></div>
    <?php if ($fast) : ?><nav class="smb-fast" aria-label="<?php esc_attr_e('Quick actions','ai-site-importer'); ?>"><?php foreach ($fast as $f) : ?><a href="<?php echo $f[2]; ?>"><?php $icon($f[0]); ?><span><?php echo esc_html($f[1]); ?></span></a><?php endforeach; ?></nav><?php endif; ?>
    <?php if ('site' === $show && get_option('smwp_site_profile') && current_user_can('manage_options')) : $det = AI_Site_Importer_Sites::details(); $told = isset($_GET['details']); ?>
    <details class="smb-card smb-det" id="smwp-det" <?php if (!$told && !array_filter($det)) echo 'open'; ?>><summary><h2><?php esc_html_e('Phone, email and address','ai-site-importer'); ?></h2><small><?php echo $told ? esc_html__('Saved. Your website shows them now.','ai-site-importer') : esc_html(implode(' · ', array_filter($det)) ?: __('Write them once. They change on every page.','ai-site-importer')); ?></small></summary>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><?php wp_nonce_field('smwp_details'); ?><input type="hidden" name="action" value="smwp_details">
            <label><?php esc_html_e('Phone','ai-site-importer'); ?><input type="tel" name="phone" autocomplete="tel" value="<?php echo esc_attr($det['phone']); ?>" placeholder="0300 1234567"></label>
            <label><?php esc_html_e('Email','ai-site-importer'); ?><input type="email" name="email" autocomplete="email" value="<?php echo esc_attr($det['email']); ?>"></label>
            <label class="is-wide"><?php esc_html_e('Address','ai-site-importer'); ?><input type="text" name="address" autocomplete="street-address" value="<?php echo esc_attr($det['address']); ?>"></label>
            <button type="submit" class="smb-btn is-main"><?php esc_html_e('Save','ai-site-importer'); ?></button></form></details>
    <?php endif; ?>
    <div class="smb-two">
        <section class="smb-card"><?php if ('shop' === $show) : ?>
            <?php $wait = $b['wait']; $rows = $wait ?: $b['last']; $words = ['new'=>__('To send','ai-site-importer'),'sent'=>__('On the way','ai-site-importer'),'done'=>__('Delivered','ai-site-importer'),'pay'=>__('Not paid yet','ai-site-importer'),'off'=>__('Cancelled','ai-site-importer')]; ?>
            <h2><?php $wait ? esc_html_e('Send these orders','ai-site-importer') : esc_html_e('Latest orders','ai-site-importer'); ?><a href="<?php echo $go('ai-site-orders'); ?>"><?php echo esc_html($b['new'] > count($wait) && $wait ? sprintf(/* translators: %d: number of orders */ __('All %d','ai-site-importer'), $b['new']) : __('See all','ai-site-importer')); ?></a></h2>
            <?php if (!$rows) : ?><p class="smb-none"><?php esc_html_e('No orders yet. Order something yourself once to see how it works.','ai-site-importer'); ?></p><?php endif; ?>
            <ul><?php foreach ($rows as $o) : ?><li class="smb-order"><a href="<?php echo $go('ai-site-orders',['order'=>$o['id']]); ?>"><span><b><?php echo esc_html($o['name'] ?: '#'.$o['no']); ?></b><small><?php echo esc_html(implode(' · ', array_filter(['#'.$o['no'], $o['city'], $whole($o['total']), $wait ? '' : $o['when']]))); ?></small></span><?php if (!$wait) : ?><em class="is-<?php echo esc_attr($o['step']); ?>"><?php echo esc_html($words[$o['step']] ?? ''); ?></em><?php endif; ?></a>
                <?php if ($wait) : ?><details><summary class="smb-btn"><?php esc_html_e('Mark as sent','ai-site-importer'); ?></summary><form data-send="<?php echo (int)$o['id']; ?>"><label><?php esc_html_e('Tracking number (optional)','ai-site-importer'); ?><input type="text" name="number" autocomplete="off"></label><label class="is-tick"><input type="checkbox" name="tell" value="1" checked> <?php esc_html_e('Email the customer','ai-site-importer'); ?></label><button type="submit" class="smb-btn is-main"><?php esc_html_e('Yes, it is sent','ai-site-importer'); ?></button></form></details><?php endif; ?></li><?php endforeach; ?></ul>
            <?php if ($b['pay']) : ?><p class="smb-foot"><a href="<?php echo $go('ai-site-orders',['step'=>'pay']); ?>"><?php echo esc_html(sprintf(/* translators: %d: number of orders */ _n('%d order is not paid yet','%d orders are not paid yet',$b['pay'],'ai-site-importer'),$b['pay'])); ?></a></p><?php endif; ?>
        <?php else : ?>
            <h2><?php esc_html_e('Latest messages','ai-site-importer'); ?><a href="<?php echo $go('ai-site-form-entries'); ?>"><?php esc_html_e('See all','ai-site-importer'); ?></a></h2>
            <?php if (!$mail->posts) : ?><p class="smb-none"><?php esc_html_e('No messages in the last 30 days. They appear here when somebody fills in a form on your website.','ai-site-importer'); ?></p><?php endif; ?>
            <ul><?php foreach ($mail->posts as $m) : ?><li><a href="<?php echo $go('ai-site-form-entries'); ?>"><span><b><?php $v = array_filter((array)get_post_meta($m->ID,'_ais_entry_data',true),'is_scalar'); echo esc_html(wp_html_excerpt((string)(reset($v) ?: get_the_title($m)), 60, '…')); ?></b><small><?php echo esc_html(get_the_date('', $m)); ?></small></span></a></li><?php endforeach; ?></ul>
        <?php endif; ?></section>
        <section class="smb-card"><h2><?php esc_html_e('Needs your attention','ai-site-importer'); ?><?php if ('shop' === $show && $todo) : ?><a href="<?php echo $go('ai-site-store'); ?>"><?php echo esc_html(sprintf(/* translators: 1: done, 2: all */ __('Setup: %1$d of %2$d done','ai-site-importer'), $done, count($every))); ?></a><?php endif; ?></h2>
            <ul><?php if ('shop' === $show) : foreach ($few['list'] as $f) : ?><li class="smb-stock"><label><span><b><?php echo esc_html($f[0]); ?></b><small><?php echo esc_html($f[1] ? __('Running out','ai-site-importer') : __('Sold out','ai-site-importer')); ?></small></span><input type="number" min="0" value="<?php echo (int)$f[1]; ?>" data-stock="<?php echo (int)$f[2]; ?>" data-seen="<?php echo (int)$f[1]; ?>" class="<?php echo $f[1] ? 'is-low' : 'is-none'; ?>" aria-label="<?php echo esc_attr(sprintf(/* translators: %s: product */ __('How many you have: %s','ai-site-importer'), $f[0])); ?>"></label></li><?php endforeach; endif; ?>
            <?php foreach (array_slice($todo, 0, 'shop' === $show ? 3 : 8) as $c) : ?><li><a href="<?php echo esc_url($c['to']); ?>"><span><b><?php echo esc_html($c['name']); ?></b><small><?php echo esc_html($c['why']); ?></small></span><?php $icon('right'); ?></a></li><?php endforeach; ?></ul>
            <?php if (!$todo && ('shop' !== $show || !$few['list'])) : ?><p class="smb-none"><?php esc_html_e('Nothing. Everything is fine.','ai-site-importer'); ?></p><?php endif; ?>
        </section>
    </div>
    <?php endif; ?>
</div>
