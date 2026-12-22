<?php
/** The Elementor widget "SiteMirror section". Loaded only when Elementor asks for widgets. */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Elementor_Widget extends \Elementor\Widget_Base {

    public function get_name() {
        return 'smwp-section';
    }

    public function get_title() {
        return __( 'SiteMirror section', 'ai-site-importer' );
    }

    public function get_icon() {
        return 'eicon-section';
    }

    public function get_categories() {
        return array( 'general' );
    }

    public function get_keywords() {
        return array( 'sitemirror', 'section', 'shared' );
    }

    protected function register_controls() {
        $list = array( '' => __( 'Choose a shared section', 'ai-site-importer' ) );
        foreach ( AI_Site_Importer_Globals::list_all() as $id => $name ) {
            $list[ $id ] = $name;
        }
        $this->start_controls_section( 'smwp', array( 'label' => __( 'Section', 'ai-site-importer' ) ) );
        $this->add_control( 'section', array( 'label' => __( 'Shared section', 'ai-site-importer' ), 'type' => \Elementor\Controls_Manager::SELECT, 'options' => $list, 'default' => '' ) );
        $this->add_control( 'about', array( 'type' => \Elementor\Controls_Manager::RAW_HTML, 'raw' => esc_html__( 'Words, pictures and colours are changed in the SiteMirror editor. The change then shows here too.', 'ai-site-importer' ) . ' <a target="_blank" href="' . esc_url( admin_url( 'admin.php?page=ai-site-editor' ) ) . '">' . esc_html__( 'Edit in SiteMirror', 'ai-site-importer' ) . '</a>' ) );
        $this->end_controls_section();
    }

    protected function render() {
        $id  = (int) $this->get_settings_for_display( 'section' );
        $out = AI_Site_Importer_Together::section( $id );
        if ( '' === $out && \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
            $out = '<p style="padding:30px;text-align:center;background:#eef1f7">' . esc_html__( 'Choose a shared section on the left.', 'ai-site-importer' ) . '</p>';
        }
        echo $out; // phpcs:ignore WordPress.Security.EscapeOutput
    }
}
