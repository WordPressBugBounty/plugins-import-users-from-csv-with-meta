<?php
if ( ! defined( 'ABSPATH' ) ) exit; 

if( !is_multisite() )
	return;

class ACUI_Multisite{
	var $sites;

	function __construct(){
		$this->sites = get_sites();

		add_filter( 'acui_restricted_fields', array( $this, 'restricted_fields' ), 10, 1 );
		add_filter( 'acui_forbidden_meta_fields', array( $this, 'forbidden_meta_fields' ), 10, 1 );
		add_filter( 'acui_not_meta_fields', array( $this, 'not_meta_fields' ), 10, 1 );
		add_action( 'acui_documentation_after_plugins_activated', array( $this, 'documentation' ) );
		add_action( 'acui_post_import_single_user', array( $this, 'assign' ), 10, 10 );
		add_filter( 'acui_email_apply_wildcards', array( $this, 'email_apply_wildcards' ), 10, 2 );
		add_action( 'acui_email_wildcards_list_elements', array( $this, 'email_wildcards_list_elements' ) );
	}

	function restricted_fields( $acui_restricted_fields ){
		global $wpdb;
		foreach ( $this->sites as $site ) {
			$prefix = $wpdb->get_blog_prefix( $site->blog_id );
			$acui_restricted_fields[] = $prefix . 'capabilities';
			$acui_restricted_fields[] = $prefix . 'user_level';
		}
		return array_merge( $acui_restricted_fields, array( 'blogs' ) );
	}

	function forbidden_meta_fields( $acui_forbidden_meta_fields ){
		global $wpdb;
		foreach ( $this->sites as $site ) {
			$prefix = $wpdb->get_blog_prefix( $site->blog_id );
			$acui_forbidden_meta_fields[] = $prefix . 'capabilities';
			$acui_forbidden_meta_fields[] = $prefix . 'user_level';
		}
		return $acui_forbidden_meta_fields;
	}

	function not_meta_fields( $acui_not_meta_fields ){
		$acui_not_meta_fields[] = 'blogs';
		return $acui_not_meta_fields;
	}

	function documentation(){
		?>
		<tr valign="top">
			<th scope="row"><?php _e( "Multisite is activated", 'import-users-from-csv-with-meta' ); ?></th>
			<td><?php _e( "Plugin can assign users to blogs after importing their roles. This is how it works:", 'import-users-from-csv-with-meta' ); ?>
				<ul style="list-style:disc outside none; margin-left:2em;">
					<li><?php _e( "You have to <strong>create a column called 'blogs'</strong>: if the cell is empty, it won't assign users to any blog; if the cell has a value, it will be used. You have to fill it with blog_id.", 'import-users-from-csv-with-meta' ); ?></li>
					<li><?php _e( "Multiple blogs can be assigned creating <strong>a list of blog IDs</strong> using commas to separate values.", 'import-users-from-csv-with-meta' ); ?></li>
					<li><?php _e( "You can also use the word 'all' and it will be added to all the blogs in the network.", 'import-users-from-csv-with-meta' ); ?></li>
				</ul>
			</td>
		</tr>
		<?php
	}

	function assign( $headers, $row, $user_id, $role, $positions = array(), $form_data = array(), $is_frontend = false, $is_cron = false, $password_changed = false, $created = false ){
		$pos = array_search( 'blogs', $headers );

		if( $pos === FALSE )
			return;

		if( empty( $role ) )
			$role = 'subscriber';

		if( !is_array( $role ) )
			$role = array( $role );

		$user_blogs_csv = array();

		if( $row[ $pos ] == 'all' ){
			foreach ( $this->sites as $site ) {
				$user_blogs_csv[] = $site->blog_id;
			}
		}
		else{
			$user_blogs_csv = explode( ',', $row[ $pos ] );
			$user_blogs_csv = array_filter( $user_blogs_csv, function( $value ){ return $value !== ''; } );
		}
		
		foreach ( $user_blogs_csv as $blog_id ) {
			$blog_id = (int) $blog_id;

			if ( $blog_id <= 0 || ! get_site( $blog_id ) )
				continue;

			if ( ! is_super_admin() && ! current_user_can_for_blog( $blog_id, 'promote_users' ) )
				continue;

			if ( ! $created && ! is_user_member_of_blog( $user_id, $blog_id ) && ! current_user_can( 'manage_network_users' ) )
				continue;

			switch_to_blog( $blog_id );

			$editable_roles = ACUIHelper()->get_editable_roles( true );
			$blog_roles = array_filter( $role, function( $current_role ) use ( $editable_roles ){
				return is_string( $current_role ) && array_key_exists( $current_role, $editable_roles );
			} );

			if ( empty( $blog_roles ) && ! is_user_member_of_blog( $user_id, $blog_id ) && array_key_exists( get_option( 'default_role', 'subscriber' ), $editable_roles ) )
				$blog_roles = array( get_option( 'default_role', 'subscriber' ) );

			foreach( $blog_roles as $current_role ){
				$this->add_user_to_blog_modified( $blog_id, $user_id, $current_role );
				do_action( 'add_user_to_blog', $user_id, $role, $blog_id );
			}

			clean_user_cache( $user_id );
			wp_cache_delete( $blog_id . '_user_count', 'blog-details' );

			restore_current_blog();
		}
	}

	function add_user_to_blog_modified( $blog_id, $user_id, $role ) {
		$user = get_userdata( $user_id );
	
		if ( !get_user_meta( $user_id, 'primary_blog', true ) ) {
			update_user_meta( $user_id, 'primary_blog', $blog_id );
			$site = get_site( $blog_id );
			update_user_meta( $user_id, 'source_domain', $site->domain );
		}
	
		$user->add_role( $role );
	}

	function email_apply_wildcards( $string, $args ){
		foreach( $this->sites as $subsite ) {
			$subsite_id = get_object_vars( $subsite )["blog_id"];
			$passwordreseturl_subsite = get_site_url( $subsite_id, 'wp-login.php?action=rp&key=' . $args['key'] . '&login=' . rawurlencode( $args['user_login'] ), 'login' );

			$string = str_replace( "**passwordreseturl_" . $subsite_id . "**", $passwordreseturl_subsite, $string );
		}

		
		return $string;
	}

	function email_wildcards_list_elements(){
		?>
		<?php _e( 'Multisite activated', 'import-users-from-csv-with-meta' ); ?>
		<ul style="list-style-type:disc; margin-left:2em;">
			<li>**passwordreseturl** = <?php _e( "It will work as follows: if there is only one site in the network, the URL will be that site's URL; if there is more than one site, it will lead to the login of the main site in the network of sites.", 'import-users-from-csv-with-meta' ); ?></li>
			<li>**passwordreseturllink** = <?php _e( "same behavior as above", 'import-users-from-csv-with-meta' ); ?></li>
			<?php foreach( $this->sites as $subsite ): ?>
			<li>**passwordreseturl_<?php echo get_object_vars( $subsite )["blog_id"]; ?>**: <?php _e( 'password reset URL for the sub-site', 'import-users-from-csv-with-meta' ); ?> <?php echo get_object_vars( $subsite )["path"]; ?></li>
			<?php endforeach; ?>
		</ul>
		<?php
	}
}

new ACUI_Multisite();