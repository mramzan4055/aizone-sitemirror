<?php
/**
 * v15.15.0: what happens to the plugin's own data when the plugin is deleted.
 * Off by default: many people delete a plugin only to install a newer copy.
 */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Erase {

    const OPTION = 'smwp_erase';

    public static function register() {
        add_action( 'admin_post_smwp_erase', array( __CLASS__, 'save' ) );
    }

    public static function save() {
        check_admin_referer( 'smwp_erase' );
        if ( ! current_user_can( 'delete_plugins' ) ) {
            wp_die( esc_html__( 'Not allowed.', 'ai-site-importer' ), '', array( 'response' => 403 ) );
        }
        if ( empty( $_POST['erase'] ) ) {
            delete_option( self::OPTION );
        } else {
            update_option( self::OPTION, 1, false );
        }
        wp_safe_redirect( admin_url( 'admin.php?page=ai-site-tools&erase=saved#smwp-erase' ) );
        exit;
    }

    public static function card() {
        if ( ! current_user_can( 'delete_plugins' ) ) {
            return;
        }
        ?>
        <div class="importer-card" id="smwp-erase" style="margin-bottom:20px;">
            <div class="card-header"><h2><?php esc_html_e( 'When you delete this plugin', 'ai-site-importer' ); ?></h2></div>
            <?php if ( isset( $_GET['erase'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?><p role="status" style="color:#166534;font-weight:600"><?php esc_html_e( 'Saved.', 'ai-site-importer' ); ?></p><?php endif; ?>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <input type="hidden" name="action" value="smwp_erase"><?php wp_nonce_field( 'smwp_erase' ); ?>
                <label style="display:flex;gap:10px;align-items:flex-start;font-weight:600"><input type="checkbox" name="erase" value="1" <?php checked( (bool) get_option( self::OPTION ) ); ?> style="margin-top:3px"> <?php esc_html_e( 'Also delete its settings, saved designs, drafts and the messages from your forms', 'ai-site-importer' ); ?></label>
                <p style="color:#566176"><?php esc_html_e( 'This cannot be undone. Leave it off when you only want to install a newer version. Your products, orders, customers, pages and pictures always stay. Pages made with this plugin need it to look right.', 'ai-site-importer' ); ?></p>
                <button type="submit" class="button"><?php esc_html_e( 'Save', 'ai-site-importer' ); ?></button>
            </form>
        </div>
        <?php
    }
}
