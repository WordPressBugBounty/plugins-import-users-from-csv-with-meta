<?php

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) exit;

function acui_uninstall_wants_delete(){
	return get_option( 'acui_delete_data_on_uninstall' ) === 'yes';
}

function acui_uninstall_delete_dir( $dir ){
	global $wp_filesystem;

	if( empty( $dir ) || !is_dir( $dir ) )
		return;

	if( empty( $wp_filesystem ) ){
		require_once ABSPATH . 'wp-admin/includes/file.php';

		if( !WP_Filesystem() )
			return;
	}

	$wp_filesystem->rmdir( $dir, true );
}

function acui_uninstall_site(){
	global $wpdb;

	$suffix = get_option( 'acui_private_dir_suffix' );

	if( !empty( $suffix ) && preg_match( '/^[a-z0-9]{20,}$/', $suffix ) ){
		$upload_dir = wp_upload_dir( null, false );
		acui_uninstall_delete_dir( trailingslashit( $upload_dir['basedir'] ) . 'acui-private-' . $suffix );
		acui_uninstall_delete_dir( trailingslashit( get_temp_dir() ) . 'acui-private-' . $suffix );
	}

	$templates = get_posts( array(
		'post_type'      => 'acui_email_template',
		'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future', 'trash', 'auto-draft', 'inherit' ),
		'posts_per_page' => -1,
		'fields'         => 'ids',
	) );

	foreach( $templates as $template_id )
		wp_delete_post( $template_id, true );

	wp_clear_scheduled_hook( 'acui_private_files_cleanup' );

	$actions_table = $wpdb->prefix . 'actionscheduler_actions';
	$logs_table = $wpdb->prefix . 'actionscheduler_logs';

	if( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $actions_table ) ) ) === $actions_table ){
		$action_ids = $wpdb->get_col( $wpdb->prepare( "SELECT action_id FROM {$wpdb->prefix}actionscheduler_actions WHERE hook IN ( %s, %s )", 'acui_cron_process', 'acui_cron_process_step' ) );

		$has_logs = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $logs_table ) ) ) === $logs_table;

		foreach( $action_ids as $action_id ){
			if( $has_logs )
				$wpdb->delete( $logs_table, array( 'action_id' => absint( $action_id ) ), array( '%d' ) );

			$wpdb->delete( $actions_table, array( 'action_id' => absint( $action_id ) ), array( '%d' ) );
		}
	}

	$options = $wpdb->get_col( $wpdb->prepare(
		"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( 'acui' ) . '%',
		$wpdb->esc_like( '_transient_acui' ) . '%',
		$wpdb->esc_like( '_transient_timeout_acui' ) . '%'
	) );

	foreach( $options as $option )
		delete_option( $option );
}

function acui_uninstall_user_meta(){
	global $wpdb;

	$meta_keys = $wpdb->get_col( $wpdb->prepare(
		"SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE %s OR meta_key LIKE %s",
		$wpdb->esc_like( 'acui_' ) . '%',
		$wpdb->esc_like( '_acui_' ) . '%'
	) );

	foreach( $meta_keys as $meta_key )
		delete_metadata( 'user', 0, $meta_key, '', true );
}

if( is_multisite() ){
	$acui_uninstall_user_meta = false;

	foreach( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $acui_site_id ){
		switch_to_blog( $acui_site_id );

		if( acui_uninstall_wants_delete() ){
			if( is_main_site() )
				$acui_uninstall_user_meta = true;

			acui_uninstall_site();
		}

		restore_current_blog();
	}

	if( $acui_uninstall_user_meta ){
		acui_uninstall_user_meta();
		delete_site_option( 'acui_first_version' );
	}
}
elseif( acui_uninstall_wants_delete() ){
	acui_uninstall_site();
	acui_uninstall_user_meta();
}
