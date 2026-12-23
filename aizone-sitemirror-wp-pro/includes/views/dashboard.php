<?php
defined('ABSPATH') || exit;
$published = (int)(wp_count_posts('page')->publish ?? 0);
$posts = (int)(wp_count_posts('post')->publish ?? 0);
$imports = count($importLog);
$to = static fn($slug)=>esc_url(admin_url('admin.php?page='.$slug));
$manage = [
    'ai-site-editor'=>['edit','Edit pages'], 'ai-site-pages'=>['plus','Add a page'], 'ai-site-menus'=>['menus','Menus'],
    'ai-site-templates'=>['layout','Templates'], 'ai-site-popups'=>['popup','Popups'], 'ai-site-form-entries'=>['forms','Form entries'],
    'ai-site-performance'=>['speed','Performance'], 'ai-site-tools'=>['tune','Site status & tools'], 'ai-site-guide'=>['help','Getting started']
];
require __DIR__ . '/board.php';
if ('shop' === $show) wp_enqueue_script('smwp-board', AI_SITE_IMPORTER_URL . 'assets/js/board.js', [AI_Site_Importer_Trouble::script()], AI_SITE_IMPORTER_VERSION, true);
?>
<details class="smb-old" id="smwp-old" <?php if (!$shop && !$mine) echo 'open'; ?>><summary><?php esc_html_e('Export, import and all tools','ai-site-importer'); $icon('right'); ?></summary></details>
<div class="sm-board" id="smwp-dashboard">
    <div class="sm-overview">
        <div><h2 class="smb-h"><?php esc_html_e('Your website in numbers','ai-site-importer'); ?></h2><a class="sm-address" target="_blank" rel="noopener" href="<?php echo esc_url(home_url('/')); ?>"><?php $icon('globe');echo esc_html($site); ?></a></div>
        <dl class="sm-stats" aria-label="WordPress totals">
            <?php foreach (['Published pages'=>$published,'Published posts'=>$posts,'Imports'=>$imports] as $label=>$count) : ?>
            <div><dt><?php echo esc_html($label); ?></dt><dd><?php echo esc_html(number_format_i18n($count)); ?></dd></div>
            <?php endforeach; ?>
        </dl>
    </div>
    <section class="sm-shortcuts" aria-label="Website actions">
        <a id="smwp-quick" href="<?php echo esc_url(add_query_arg(['page'=>'aizone-sitemirror-export','smwp_format'=>'static'],admin_url('admin.php'))); ?>" class="sm-short sm-main">
            <span><?php $icon('down'); ?></span><strong>Export HTML</strong><small>For static hosting</small><?php $icon('arrow'); ?>
        </a>
        <a id="smwp-quick-wp" href="<?php echo esc_url(add_query_arg(['page'=>'aizone-sitemirror-export','smwp_format'=>'migration'],admin_url('admin.php'))); ?>" class="sm-short sm-wp-quick">
            <span><?php $icon('zip'); ?></span><strong>Export for WP</strong><small>For WordPress import</small><?php $icon('arrow'); ?>
        </a>
        <a class="sm-short" href="<?php echo $to('ai-site-import'); ?>">
            <span><?php $icon('import'); ?></span><strong>Import ZIP</strong><small>From a website ZIP</small><?php $icon('arrow'); ?>
        </a>
        <a class="sm-short" href="<?php echo $to('ai-site-clone'); ?>">
            <span><?php $icon('globe'); ?></span><strong>Copy a website</strong><small>From a public site</small><?php $icon('arrow'); ?>
        </a>
    </section>
    <div class="sm-board-options">
        <?php if(!empty($pref['destination'])) : ?><span>SEO links use <?php echo esc_html($pref['destination']); ?></span><?php endif; ?>
        <a class="sm-link" href="<?php echo $to('aizone-sitemirror-export'); ?>"><?php $icon('tune'); ?> Export settings</a>
    </div>
    <h2>Manage website</h2>
    <div class="sm-manage">
        <?php foreach($manage as $slug=>[$key,$title]): ?>
          <a href="<?php echo $to($slug); ?>"><?php $icon($key); ?><span><?php echo esc_html($title); ?></span><?php $icon('right'); ?></a>
        <?php endforeach; ?>
    </div>
</div>
