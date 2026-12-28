<?php

if ( ! defined( 'ABSPATH' ) ) exit; 

class ACUI_Tools{
    const UNINSTALL_OPTION = 'acui_delete_data_on_uninstall';

    function __construct(){
    }

    function hooks(){
        add_action( 'admin_post_acui_save_uninstall_setting', array( $this, 'save_uninstall_setting' ) );
        add_action( 'wp_ajax_acui_delete_attachment', array( $this, 'delete_attachment' ) );
		add_action( 'wp_ajax_acui_bulk_delete_attachment', array( $this, 'bulk_delete_attachment' ) );
    }

	static function uninstall_setting_gui(){
		if( !current_user_can( 'manage_options' ) )
			return;

		$delete_data = get_option( self::UNINSTALL_OPTION ) === 'yes';
		?>
		<div class="wrap" style="margin-top:20px;">
			<h3><?php esc_html_e( 'Plugin data', 'import-users-from-csv-with-meta' ); ?></h3>
			<?php if( get_transient( 'acui_uninstall_saved_' . get_current_user_id() ) ): ?>
			<?php delete_transient( 'acui_uninstall_saved_' . get_current_user_id() ); ?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'import-users-from-csv-with-meta' ); ?></p></div>
			<?php endif; ?>
			<form method="POST" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="acui_save_uninstall_setting" />
				<?php wp_nonce_field( 'acui_save_uninstall_setting' ); ?>
				<label for="acui_delete_data_on_uninstall">
					<input type="checkbox" name="acui_delete_data_on_uninstall" id="acui_delete_data_on_uninstall" value="yes" <?php checked( $delete_data ); ?> />
					<?php esc_html_e( 'Delete all the data of the plugin when it is deleted from the Plugins screen', 'import-users-from-csv-with-meta' ); ?>
				</label>
				<p class="description"><?php esc_html_e( 'Off by default, so your settings, logs and email templates are kept if you delete the plugin and install it again later. When it is on, deleting the plugin removes its settings, logs, history, email templates, recurring tasks, its private folder of temporary files and the data it saved for each user (for example the mark of the users created by an import and the forced password change). The users imported and their data are never deleted. Deactivating the plugin never deletes anything. In a multisite network, each site keeps or deletes its own data.', 'import-users-from-csv-with-meta' ); ?></p>
				<p><button type="submit" class="button button-secondary"><?php esc_html_e( 'Save', 'import-users-from-csv-with-meta' ); ?></button></p>
			</form>
		</div>
		<?php
	}

	function save_uninstall_setting(){
		check_admin_referer( 'acui_save_uninstall_setting' );

		if( !current_user_can( 'manage_options' ) )
			wp_die( esc_html__( 'You are not allowed to change these settings.', 'import-users-from-csv-with-meta' ) );

		$value = ( isset( $_POST['acui_delete_data_on_uninstall'] ) && sanitize_key( wp_unslash( $_POST['acui_delete_data_on_uninstall'] ) ) === 'yes' ) ? 'yes' : 'no';
		update_option( self::UNINSTALL_OPTION, $value, false );
		set_transient( 'acui_uninstall_saved_' . get_current_user_id(), 1, MINUTE_IN_SECONDS );

		wp_safe_redirect( admin_url( 'tools.php?page=acui&tab=tools' ) );
		exit;
	}

	static function admin_gui(){
		self::uninstall_setting_gui();

	    $args_old_csv = array( 'post_type'=> 'attachment', 'post_mime_type' => 'text/csv', 'post_status' => 'inherit', 'posts_per_page' => -1 );
		$old_csv_files = new WP_Query( $args_old_csv );

        echo '<div class="wrap" style="margin-top:20px;">';
        echo '<h3>' . __( 'CSV uploaded', 'import-users-from-csv-with-meta' ) . '</h3>';

        if( $old_csv_files->found_posts == 0 ){
            ?>
            <div class="notice notice-info">
                <p><?php _e( 'All correct, there is no file in the attachment library that is a CSV and therefore may contain sensitive information and could be found illicitly.', 'import-users-from-csv-with-meta' ); ?></p>
            </div>
            </div>
            <?php
            return;
        }
        ?>
        <p><?php _e( 'For security reasons you should delete these files, probably they would be visible on the Internet if a bot or someone discover the URL. You can delete each file or maybe you want to delete all CSV files you have uploaded:', 'import-users-from-csv-with-meta' ); ?></p>
        <input type="button" value="<?php _e( 'Delete all CSV files uploaded', 'import-users-from-csv-with-meta' ); ?>" id="bulk_delete_attachment" style="float:right;" />
        <ul>
            <?php while($old_csv_files->have_posts()) : 
                $old_csv_files->the_post();

                if( !current_user_can( 'delete_post', get_the_ID() ) )
                    continue;

                if( get_the_date() == "" )
                    $date = "undefined";
                else
                    $date = get_the_date();
            ?>
            <li><a href="<?php echo esc_url( wp_get_attachment_url( get_the_ID() ) ); ?>"><?php the_title(); ?></a> <?php echo __( 'uploaded on', 'import-users-from-csv-with-meta' ) . ' ' . $date; ?> <input type="button" value="<?php _e( 'Delete', 'import-users-from-csv-with-meta' ); ?>" class="delete_attachment" attach_id="<?php the_ID(); ?>" /></li>
            <?php endwhile; ?>
            <?php wp_reset_postdata(); ?>
        </ul>

        <script>
        jQuery( document ).ready( function( $ ){
            $( '.delete_attachment' ).click( function(){
                var answer = confirm( "<?php _e( 'Are you sure you want to delete this file?', 'import-users-from-csv-with-meta' ); ?>" );
                if( answer ){
                    var data = {
                        'action': 'acui_delete_attachment',
                        'attach_id': $( this ).attr( "attach_id" ),
                        'security': '<?php echo wp_create_nonce( "codection-security" ); ?>'
                    };

                    $.post(ajaxurl, data, function(response) {
                        if( response != 1 )
                            alert( response );
                        else{
                            alert( "<?php _e( 'File successfully deleted', 'import-users-from-csv-with-meta' ); ?>" );
                            document.location.reload();
                        }
                    });
                }
            });

            $( '#bulk_delete_attachment' ).click( function(){
                var answer = confirm( "<?php _e( 'Are you sure you want to delete ALL CSV files uploaded? There can be CSV files from other plugins.', 'import-users-from-csv-with-meta' ); ?>" );
                if( answer ){
                    var data = {
                        'action': 'acui_bulk_delete_attachment',
                        'security': '<?php echo wp_create_nonce( "codection-security" ); ?>'
                    };

                    $.post(ajaxurl, data, function(response) {
                        if( response != 1 )
                            alert( "<?php _e( 'There were problems deleting the files, please check file permissions', 'import-users-from-csv-with-meta' ); ?>" );
                        else{
                            alert( "<?php _e( 'Files successfully deleted', 'import-users-from-csv-with-meta' ); ?>" );
                            document.location.reload();
                        }
                    });
                }
            });
        } )
        </script>
        </div>
		<?php
	}

    function delete_attachment() {
		check_ajax_referer( 'codection-security', 'security' );
	
		if( ! current_user_can( apply_filters( 'acui_capability', 'create_users' ) ) )
            wp_die( __( 'Only users who are allowed to create users can delete CSV attachments.', 'import-users-from-csv-with-meta' ) );
	
		$attach_id = isset( $_POST['attach_id'] ) ? absint( $_POST['attach_id'] ) : 0;
		$mime_type  = (string) get_post_mime_type( $attach_id );

		if( $mime_type != 'text/csv' )
			wp_die( __( 'This plugin can only delete the type of file it manages, i.e. CSV files.', 'import-users-from-csv-with-meta' ) );

		if( !current_user_can( 'delete_post', $attach_id ) )
			wp_die( esc_html__( 'You are not allowed to delete this file.', 'import-users-from-csv-with-meta' ) );

		$result = wp_delete_attachment( $attach_id, true );
	
		if( $result === false )
			_e( 'There were problems deleting the file, please check file permissions', 'import-users-from-csv-with-meta' );
		else
			echo 1;
	
		wp_die();
	}

	function bulk_delete_attachment(){
		check_ajax_referer( 'codection-security', 'security' );
	
		if( ! current_user_can( apply_filters( 'acui_capability', 'create_users' ) ) )
        wp_die( __( 'Only users who are allowed to create users can bulk delete CSV attachments.', 'import-users-from-csv-with-meta' ) );
	
		$args_old_csv = array( 'post_type'=> 'attachment', 'post_mime_type' => 'text/csv', 'post_status' => 'inherit', 'posts_per_page' => -1 );
		$old_csv_files = new WP_Query( $args_old_csv );
		$result = 1;
	
		while($old_csv_files->have_posts()) : 
			$old_csv_files->the_post();
	
			$mime_type  = (string) get_post_mime_type( get_the_ID() );
			if( $mime_type != 'text/csv' )
				wp_die( __('This plugin can only delete the type of file it manages, i.e. CSV files.', 'import-users-from-csv-with-meta' ) );

			if( !current_user_can( 'delete_post', get_the_ID() ) )
				continue;
	
			if( wp_delete_attachment( get_the_ID(), true ) === false )
				$result = 0;
		endwhile;
		
		wp_reset_postdata();
	
		echo $result;
	
		wp_die();
	}
}

$acui_tools = new ACUI_Tools();
$acui_tools->hooks();
