<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class ACUI_Whats_New{
    const VERSION = '3.4.0';
    const FIRST_VERSION = 'acui_first_version';
    const SEEN_META = 'acui_whats_new_seen';
    const OPENED_META = 'acui_manage_opened';
    const NONCE = 'acui_whats_new';

    function hooks(){
        add_action( 'admin_notices', array( $this, 'notice' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
        add_action( 'wp_ajax_acui_dismiss_whats_new', array( $this, 'ajax_dismiss' ) );
    }

    static function manage_url(){
        return admin_url( 'tools.php?page=acui&tab=manage' );
    }

    static function current_user_can_open(){
        return current_user_can( apply_filters( 'acui_capability', 'create_users' ) ) && ACUI_Manage::current_user_can_manage();
    }

    static function is_new_install(){
        $first = get_option( self::FIRST_VERSION );

        if( empty( $first ) && is_multisite() )
            $first = get_site_option( self::FIRST_VERSION );

        return !empty( $first ) && version_compare( $first, self::VERSION, '>=' );
    }

    static function is_manage_new(){
        return !self::is_new_install() && self::current_user_can_open() && !get_user_meta( get_current_user_id(), self::OPENED_META, true );
    }

    static function should_show_notice(){
        $screen = get_current_screen();

        if( !$screen || !in_array( $screen->id, array( 'users', 'tools_page_acui' ), true ) )
            return false;

        if( isset( $_GET['tab'] ) && $_GET['tab'] === 'manage' )
            return false;

        $show = self::is_manage_new() && version_compare( (string) get_user_meta( get_current_user_id(), self::SEEN_META, true ), self::VERSION, '<' );

        return (bool) apply_filters( 'acui_show_whats_new', $show );
    }

    static function mark_opened(){
        if( !get_user_meta( get_current_user_id(), self::OPENED_META, true ) )
            update_user_meta( get_current_user_id(), self::OPENED_META, self::VERSION );
    }

    function enqueue(){
        if( !self::should_show_notice() )
            return;

        $path = plugin_dir_path( dirname( __FILE__ ) );
        wp_enqueue_script( 'acui_whats_new', plugin_dir_url( dirname( __FILE__ ) ) . 'assets/whats-new.js', array(), filemtime( $path . 'assets/whats-new.js' ), true );
    }

    function notice(){
        if( !self::should_show_notice() )
            return;
        ?>
        <div class="notice notice-info is-dismissible acui-whats-new<?php echo get_current_screen()->id === 'users' ? '' : ' inline'; ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( self::NONCE ) ); ?>">
            <p>
                <strong><?php esc_html_e( 'New: your users in a spreadsheet', 'import-users-from-csv-with-meta' ); ?></strong><br>
                <?php esc_html_e( 'Edit names, roles, billing details and custom fields in a table like Excel. You can also import and export Excel files now, without any addon.', 'import-users-from-csv-with-meta' ); ?>
            </p>
            <p><a class="button button-primary" href="<?php echo esc_url( self::manage_url() ); ?>"><?php esc_html_e( 'Try it', 'import-users-from-csv-with-meta' ); ?></a></p>
        </div>
        <?php
    }

    function ajax_dismiss(){
        check_ajax_referer( self::NONCE, 'security' );

        if( !self::current_user_can_open() )
            wp_send_json_error();

        update_user_meta( get_current_user_id(), self::SEEN_META, self::VERSION );

        wp_send_json_success();
    }
}

$acui_whats_new = new ACUI_Whats_New();
$acui_whats_new->hooks();
