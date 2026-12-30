<?php
/*
Plugin Name:	Import and export users and customers
Plugin URI:		https://www.codection.com
Description:	Using this plugin you will be able to import and export users or customers choosing many options and interacting with lots of other plugins
Version:		3.4.1
Author:			codection
Author URI: 	https://codection.com
License:     	GPLv2 or later
License URI: 	https://www.gnu.org/licenses/gpl-2.0.html
Text Domain: import-users-from-csv-with-meta
Domain Path: /languages
*/
if ( ! defined( 'ABSPATH' ) ) 
	exit;

define( 'ACUI_VERSION', '3.4.1' );

if( !defined( 'ACUI_IMPORT_BATCH_SIZE' ) )
	define( 'ACUI_IMPORT_BATCH_SIZE', 100 );

if( !defined( 'ACUI_IMPORT_TIME_LIMIT' ) )
	define( 'ACUI_IMPORT_TIME_LIMIT', 29 );

class ImportExportUsersCustomers{
	function __construct(){
	}

	function on_init(){
		include_once( ABSPATH . 'wp-admin/includes/plugin.php' );

		$this->purge_unmasked_logs();

		$this->remove_old_notice_data();

		$this->loader();

		load_plugin_textdomain( 'import-users-from-csv-with-meta', false, plugin_basename( dirname( __FILE__ ) ) . '/languages' );
	}
	
	function purge_unmasked_logs(){
		if( get_option( 'acui_logs_masked' ) === '1' )
			return;

		delete_option( 'acui_last_import_log' );
		delete_option( 'acui_last_cron_import_log' );
		delete_option( 'acui_cron_log' );
		delete_transient( 'acui_import_log_accumulate' );
		update_option( 'acui_logs_masked', '1', true );
	}

	function remove_old_notice_data(){
		if( get_option( 'acui_old_notice_data_removed' ) === '1' )
			return;

		delete_metadata( 'user', 0, 'acui_black_friday_2026', '', true );
		update_option( 'acui_old_notice_data_removed', '1', true );
	}

	function loader(){
		global $acui_import, $acui_exporter, $acui_frontend;
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'admin_enqueue_scripts' ), 10, 1 );
		add_action( 'wp_login', array( $this, 'record_login' ), 10, 2 );
		add_filter( 'plugin_action_links', array( $this, 'action_links' ), 10, 2 );
		add_filter( 'plugin_row_meta', array( $this, 'plugin_row_meta' ), 10, 2 );
		add_filter( 'wp_check_filetype_and_ext', array( $this, 'wp_check_filetype_and_ext' ), PHP_INT_MAX, 4 );

		spl_autoload_register( array( $this, 'autoload' ) );

		if( $this->load_all_files() ){
			$this->load_everything();
		}
		else{
			foreach ( $this->frontend_files() as $file ) {
				include_once( plugin_dir_path( __FILE__ ) . $file );
			}

			if( !is_object( $acui_import ) )
				$acui_import = new ACUI_Lazy_Global( $this, 'acui_import' );

			if( !is_object( $acui_exporter ) )
				$acui_exporter = new ACUI_Lazy_Global( $this, 'acui_exporter' );

			foreach ( $this->deferred_hooks() as $hook ) {
				add_filter( $hook, array( $this, 'load_everything_on_hook' ), PHP_INT_MIN );
			}
		}

		// libs
		if( get_option( "acui_cron_activated" ) == true )
			include_once( plugin_dir_path( __FILE__ ) . "lib/action-scheduler/action-scheduler.php" );
	}
	
	function record_login( $user_login, $user = null ){
		if( get_option( 'acui_record_last_login' ) === 'yes' )
			ACUI_Manage::record_login( $user_login, $user );
	}

	function load_all_files(){
		$all = is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) || $this->is_rest_request();

		if( !$all ){
			$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( $_SERVER['REQUEST_METHOD'] ) : 'GET';
			$all = !in_array( $method, array( 'GET', 'HEAD' ), true ) || isset( $_GET['doing_wp_cron'] ) || ( isset( $_GET['action'] ) && 'download_user_csv' === $_GET['action'] );
		}

		return (bool) apply_filters( 'acui_load_all_files', $all );
	}

	function is_rest_request(){
		if( defined( 'REST_REQUEST' ) && REST_REQUEST )
			return true;

		if( isset( $_GET['rest_route'] ) )
			return true;

		$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '';

		return (bool) preg_match( '#/' . preg_quote( trim( rest_get_url_prefix(), '/' ), '#' ) . '(/|\?|$)#', $uri );
	}

	function frontend_files(){
		return apply_filters( 'acui_frontend_files', array(
			'classes/helper.php',
			'classes/settings.php',
			'classes/html.php',
			'classes/frontend.php',
			'classes/force-reset-password.php',
			'addons/woocommerce.php',
			'addons/bbpress.php',
			'addons/buddypress.php',
			'addons/wp-user-manager.php',
		) );
	}

	function deferred_hooks(){
		return array(
			'acui_columns_save_settings',
			'acui_cron_log_action',
			'acui_cron_process',
			'acui_cron_process_step',
			'acui_cron_save_settings',
			'acui_cron_start',
			'acui_documentation_after_plugins_activated',
			'acui_email_apply_wildcards',
			'acui_email_options_after_editor',
			'acui_email_wildcards_list_elements',
			'acui_export_columns',
			'acui_export_data',
			'acui_export_start',
			'acui_forbidden_meta_fields',
			'acui_header_table_extra_rows',
			'acui_homepage_sidebar_info',
			'acui_homepage_start',
			'acui_import_email_body_source',
			'acui_import_email_subject_source',
			'acui_import_result_addon_notice',
			'acui_mail_options_save_settings',
			'acui_not_meta_fields',
			'acui_post_import_single_user',
			'acui_restricted_fields',
			'acui_row_table_extra_rows',
			'acui_tab_action_sync',
			'acui_tab_cron_before_log',
			'acui_tab_frontend_before_save_button',
			'acui_tab_import_before_import_button',
			'acui_tabs',
			'after_acui_import_users',
			'pre_acui_import_single_user_single_data',
			'pre_acui_import_single_user_username',
		);
	}

	function load_everything_on_hook( $value = null ){
		$this->load_everything();
		return $value;
	}

	function autoload( $class ){
		if( strpos( $class, 'ACUI_' ) !== 0 )
			return;

		$standalone = array(
			'ACUI_Doc' => 'doc.php',
			'ACUI_Donate' => 'donate.php',
			'ACUI_Help' => 'help.php',
			'ACUI_Log' => 'log.php',
			'ACUI_NewFeatures' => 'new_features.php',
			'ACUI_Options' => 'options.php',
			'ACUI_Platforms' => 'platforms.php',
		);

		$standalone = array_change_key_case( $standalone, CASE_LOWER );
		$key = strtolower( $class );

		if( isset( $standalone[ $key ] ) ){
			include_once( plugin_dir_path( __FILE__ ) . 'classes/' . $standalone[ $key ] );
			return;
		}

		$core = array(
			'acui_acf',
			'acui_actions',
			'acui_allowmultipleaccounts',
			'acui_batch_exporter',
			'acui_buddypress',
			'acui_cli',
			'acui_csv_templates',
			'acui_columns',
			'acui_cron',
			'acui_customerarea',
			'acui_email_options',
			'acui_email_template',
			'acui_examples',
			'acui_exclude_from_export',
			'acui_exporter',
			'acui_file_formats',
			'acui_file_formats_reader',
			'acui_file_formats_writer',
			'acui_force_reset_password',
			'acui_frontend',
			'acui_groups',
			'acui_html',
			'acui_helper',
			'acui_history',
			'acui_homepage',
			'acui_import',
			'acui_import_filters',
			'acui_indeedmembershippro',
			'acui_learndash',
			'acui_mcp_card',
			'acui_manage',
			'acui_users_sheet',
			'acui_melapressloginsecurity',
			'acui_metakeys',
			'acui_metakeys_table',
			'acui_multisite',
			'acui_multisite_promo',
			'acui_pmpro',
			'acui_paidmembersubscriptions',
			'acui_private_files',
			'acui_rest_api',
			'acui_review_notice',
			'acui_settings',
			'acui_sync_promo',
			'acui_tools',
			'acui_tutor_lms',
			'acui_ultimate_member',
			'acui_wcf',
			'acui_whats_new',
			'acui_wpml',
			'acui_wpua',
			'acui_wpum_groups',
			'acui_wp_access_area',
			'acui_wp_importer_gui',
			'acui_wp_private_content_plus',
			'acui_wp_user_manager',
			'acui_wizard',
			'acui_woocommerce',
			'acui_woocommercesubscriptions',
			'acui_bbpress',
		);

		if( in_array( $key, $core, true ) )
			$this->load_everything();
	}

	function load_everything(){
		global $acui_import, $acui_exporter, $acui_frontend;
		static $loaded = false;

		if( $loaded )
			return;

		if( $acui_import instanceof ACUI_Lazy_Global )
			$acui_import = null;

		if( $acui_exporter instanceof ACUI_Lazy_Global )
			$acui_exporter = null;

		foreach ( glob( plugin_dir_path( __FILE__ ) . "classes/*.php" ) as $file ) {
			include_once( $file );
		}

		foreach ( glob( plugin_dir_path( __FILE__ ) . "addons/*.php" ) as $file ) {
			include_once( $file );
		}

		$loaded = true;
	}

	static function activate( $network_wide = false ){
		include_once( 'classes/options.php' );

		if( get_option( 'acui_columns' ) === false ){
			if( is_multisite() && $network_wide )
				add_site_option( 'acui_first_version', ACUI_VERSION );
			else
				add_option( 'acui_first_version', ACUI_VERSION, '', false );
		}

		$acui_default_options_list = ACUI_Options::get_default_list();
			
		foreach ( $acui_default_options_list as $key => $value) {
			add_option( $key, $value, '', false );		
		}
	}

	static function deactivate(){
		if( !function_exists( 'as_unschedule_all_actions' ) )
			include_once( plugin_dir_path( __FILE__ ) . "lib/action-scheduler/action-scheduler.php" );
	
		as_unschedule_all_actions( 'acui_cron_process');
		wp_clear_scheduled_hook( 'action_scheduler_run_queue', array( 'WP Cron' ) );

		if( class_exists( 'ACUI_Private_Files' ) )
			ACUI_Private_Files::deactivate();
		else
			wp_clear_scheduled_hook( 'acui_private_files_cleanup' );
	}

	function menu() {
		global $acui_import;
		add_submenu_page( 'tools.php', __( 'Import and export users and customers', 'import-users-from-csv-with-meta' ), __( 'Import and export users and customers', 'import-users-from-csv-with-meta' ), apply_filters( 'acui_capability', 'create_users' ), 'acui', array( $acui_import, 'show' ) );
	}
	
	function admin_enqueue_scripts( $hook ) {
		if( 'tools_page_acui' == $hook ){
			wp_enqueue_style( 'acui_css', plugins_url( 'assets/style.css', __FILE__ ), false, filemtime( plugin_dir_path( __FILE__ ) . 'assets/style.css' ) );
			wp_enqueue_style( 'datatable', plugins_url( 'assets/dataTables.dataTables.min.css', __FILE__ ), false, '2.3.7' );
			wp_enqueue_script( 'datatable', plugins_url( 'assets/dataTables.min.js', __FILE__ ), array( 'jquery' ), '2.3.7' );

			if( isset( $_GET['tab'] ) && $_GET['tab'] == 'export' ){
				ACUI_Exporter::enqueue();
			}

			if( isset( $_GET['tab'] ) && $_GET['tab'] == 'manage' ){
				ACUI_Manage::enqueue();
			}

			if( !isset( $_GET['tab'] ) || $_GET['tab'] == 'homepage' ){
				ACUI_Import::enqueue();
				ACUI_Wizard::enqueue();
			}
		}

		if( 'users.php' == $hook ){
			wp_register_script( 'acui_js', esc_url( plugins_url( 'assets/script.js', __FILE__ ) ), array( 'jquery' ), filemtime( plugin_dir_path( __FILE__ ) . 'assets/script.js' ) );
			wp_localize_script( 'acui_js', 'acui_js_object',
				array(
					'import_url' => get_admin_url( null, 'tools.php?page=acui&tab=homepage' ),
					'import_title' => __( 'Import users using Import and Export Users and Customers', 'import-users-from-csv-with-meta' ),
					'import_label' => __( 'Import', 'import-users-from-csv-with-meta' ),
					'export_url' => get_admin_url( null, 'tools.php?page=acui&tab=export' ),
					'export_title' => __( 'Export users using Import and Export Users and Customers', 'import-users-from-csv-with-meta' ),
					'export_label' => __( 'Export', 'import-users-from-csv-with-meta' ),
					'manage_url' => ACUI_Whats_New::current_user_can_open() ? ACUI_Whats_New::manage_url() : '',
					'manage_title' => __( 'Edit your users in a spreadsheet using Import and Export Users and Customers', 'import-users-from-csv-with-meta' ),
					'manage_label' => __( 'Manage', 'import-users-from-csv-with-meta' ),
				)
			);
			wp_enqueue_script( 'acui_js' );
		}
	}

	function action_links( $links, $file ) {
		if ($file == 'import-users-from-csv-with-meta/import-users-from-csv-with-meta.php') {
			$new_links = array();

			if( current_user_can( apply_filters( 'acui_capability', 'create_users' ) ) )
				$new_links[] = sprintf( __( '<a href="%s">Import</a>', 'import-users-from-csv-with-meta' ), esc_url( get_admin_url( null, 'tools.php?page=acui&tab=homepage' ) ) );

			if( current_user_can( apply_filters( 'acui_export_capability', 'edit_users' ) ) )
				$new_links[] = sprintf( __( '<a href="%s">Export</a>', 'import-users-from-csv-with-meta' ), esc_url( get_admin_url( null, 'tools.php?page=acui&tab=export' ) ) );

			if( ACUI_Whats_New::current_user_can_open() )
				$new_links[] = '<a href="' . esc_url( ACUI_Whats_New::manage_url() ) . '">' . esc_html__( 'Manage users', 'import-users-from-csv-with-meta' ) . '</a>';

			return array_merge( $new_links, $links );
		}
		
		return $links; 
	}

	function plugin_row_meta( $links, $file ){
		if ( strpos( $file, basename( __FILE__ ) ) !== false ) {
			$new_links = array();

			if( strpos( get_locale(), 'es_' ) === 0 || strpos( get_option( 'woocommerce_default_country', '' ), 'ES' ) === 0 )
				$new_links[] = '<a href="' . esc_url( ACUI_Helper::codection_url( 'https://codection.com/', 'plugin-row-gateways' ) ) . '" target="_blank">' . __( 'RedSys and Ceca Gateways', 'import-users-from-csv-with-meta' ) . '</a>';

			$new_links[] = '<a href="' . esc_url( ACUIHelper()->premium_url( '', 'plugin-row' ) ) . '" target="_blank" style="color:#d54e21;font-weight:bold">' . __( 'Premium addons and plugins', 'import-users-from-csv-with-meta' ) . '</a>';
			
			$links = array_merge( $links, $new_links );
		}
		
		return $links;
	}

	function is_acui_request(){
		if ( wp_doing_ajax() ){
			$action = filter_input( INPUT_POST, 'action', FILTER_SANITIZE_SPECIAL_CHARS );

			if ( empty( $action ) )
				$action = filter_input( INPUT_GET, 'action', FILTER_SANITIZE_SPECIAL_CHARS );

			return is_string( $action ) && strpos( sanitize_key( $action ), 'acui_' ) === 0;
		}

		return is_admin() && filter_input( INPUT_GET, 'page', FILTER_SANITIZE_SPECIAL_CHARS ) === 'acui';
	}

	function wp_check_filetype_and_ext( $values, $file, $filename, $mimes ) {
		if ( !$this->is_acui_request() || !current_user_can( apply_filters( 'acui_capability', 'create_users' ) ) )
			return apply_filters( 'acui_check_filetype_and_ext', $values, $file, $filename );

		if ( !in_array( 'text/csv', is_array( $mimes ) && !empty( $mimes ) ? $mimes : get_allowed_mime_types(), true ) )
			return apply_filters( 'acui_check_filetype_and_ext', $values, $file, $filename );

		if ( extension_loaded( 'fileinfo' ) ) {
			$finfo     = finfo_open( FILEINFO_MIME_TYPE );
			$real_mime = finfo_file( $finfo, $file );
			if ( $real_mime === 'text/plain' && preg_match( '/\.(csv)$/i', $filename ) ) {
				$values['ext']  = 'csv';
				$values['type'] = 'text/csv';
			}
		} else {
			if ( preg_match( '/\.(csv)$/i', $filename ) ) {
				$values['ext']  = 'csv';
				$values['type'] = 'text/csv';
			}
		}
		$values = apply_filters( 'acui_check_filetype_and_ext', $values, $file, $filename );
		return $values;
	}	
}

class ACUI_Lazy_Global{
	private $plugin;
	private $name;

	function __construct( $plugin, $name ){
		$this->plugin = $plugin;
		$this->name = $name;
	}

	private function real(){
		$this->plugin->load_everything();
		return isset( $GLOBALS[ $this->name ] ) && !( $GLOBALS[ $this->name ] instanceof ACUI_Lazy_Global ) ? $GLOBALS[ $this->name ] : null;
	}

	function __call( $method, $args ){
		$real = $this->real();
		return is_object( $real ) ? call_user_func_array( array( $real, $method ), $args ) : null;
	}

	function __get( $property ){
		$real = $this->real();
		return is_object( $real ) ? $real->$property : null;
	}

	function __set( $property, $value ){
		$real = $this->real();
		if( is_object( $real ) )
			$real->$property = $value;
	}

	function __isset( $property ){
		$real = $this->real();
		return is_object( $real ) && isset( $real->$property );
	}
}

function acui_start(){
	$import_export_users_customers = new ImportExportUsersCustomers();
	add_action( 'init', array( $import_export_users_customers, 'on_init' ) );
}
add_action( 'plugins_loaded', 'acui_start', 8);

register_activation_hook( __FILE__, array( 'ImportExportUsersCustomers', 'activate' ) ); 
register_deactivation_hook( __FILE__, array( 'ImportExportUsersCustomers', 'deactivate' ) );