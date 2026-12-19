<?php

if ( ! defined( 'ABSPATH' ) ) exit; 

if( !is_plugin_active( 'groups/groups.php' ) ){
	return;	
}

class ACUI_Groups{
	function __construct(){
		add_filter( 'acui_restricted_fields', array( $this, 'restricted_fields' ), 10, 1 );
		add_action( 'acui_documentation_after_plugins_activated', array( $this, 'documentation' ) );
		add_action( 'acui_post_import_single_user', array( $this, 'import_single_user' ), 10, 10 );
		add_action( 'acui_post_import_single_user', array( $this, 'import_single_user_by_name' ), 11, 10 );
	}

	function restricted_fields( $acui_restricted_fields ){
		return array_merge( $acui_restricted_fields, array( 'group_id' ) );
	}
	
	function documentation(){
		?>
		<tr valign="top">
			<th scope="row"><?php _e( "Groups is activated", 'import-users-from-csv-with-meta' ); ?></th>
			<td>
				<?php _e( "You can import user and assign them to the users groups using the next format", 'import-users-from-csv-with-meta' ); ?>.
				<ul style="list-style:disc outside none; margin-left:2em;">
					<li><?php _e( "group_id as the column title", 'import-users-from-csv-with-meta' ); ?></li>
					<li><?php _e( "The value of each cell will be the ID of the group that you want to assign to this user", 'import-users-from-csv-with-meta' ); ?></li>
					<li><?php _e( "Another option is to use group_name as the column title", 'import-users-from-csv-with-meta' ); ?></li>
					<li><?php _e( "The value of each cell will be the name of the group that you want to assign to this user", 'import-users-from-csv-with-meta' ); ?></li>
					<li><?php _e( "If you want to import multiple values, you can use a list using commas to separate items", 'import-users-from-csv-with-meta' ); ?></li>
				</ul>
			</td>
		</tr>
		<?php
	}
	
	function can_manage_groups( $user_id, $created ){
		if( !current_user_can( 'groups_admin_groups' ) && !current_user_can( 'promote_users' ) )
			return false;

		if( $created )
			return true;

		return !$this->is_protected_user( $user_id );
	}

	function is_protected_user( $user_id ){
		if( is_multisite() && is_super_admin( $user_id ) && !is_super_admin() )
			return true;

		$user = get_userdata( $user_id );
		if( !$user )
			return false;

		if( current_user_can( 'administrator' ) )
			return false;

		$protected_roles = array_intersect( (array) apply_filters( 'acui_protected_roles', array( 'administrator' ) ), (array) $user->roles );
		$current_roles = (array) wp_get_current_user()->roles;

		foreach( $protected_roles as $protected_role ){
			if( !in_array( $protected_role, $current_roles, true ) )
				return true;
		}

		return false;
	}

	function get_list( $value ){
		$list = is_array( $value ) ? $value : explode( ',', (string) $value );
		$list = array_map( 'trim', array_filter( $list, 'is_scalar' ) );
		return array_filter( $list, function( $value ){ return $value !== ''; } );
	}

	function import_single_user( $headers, $row, $user_id, $role = '', $positions = array(), $form_data = array(), $is_frontend = false, $is_cron = false, $password_changed = false, $created = false ){
		$pos = array_search( 'group_id', $headers );
	
		if( $pos === FALSE )
			return;

		if( !$this->can_manage_groups( $user_id, $created ) )
			return;
	
		// groups that appears in the CSV
		$user_groups_csv = array_map( 'intval', $this->get_list( $row[ $pos ] ) );
		$user_groups_csv = array_filter( $user_groups_csv );
	
		$this->add_groups_user( $user_id, $user_groups_csv );
	}
	
	function import_single_user_by_name( $headers, $row, $user_id, $role = '', $positions = array(), $form_data = array(), $is_frontend = false, $is_cron = false, $password_changed = false, $created = false ){
		$pos = array_search( 'group_name', $headers );
	
		if( $pos === FALSE )
			return;

		if( !$this->can_manage_groups( $user_id, $created ) )
			return;
	
		// groups that appears in the CSV
		$user_groups_name_csv = $this->get_list( $row[ $pos ] );
		$user_groups_csv = array();
	
		foreach ( $user_groups_name_csv as $user_group_name_csv ) {
			$group = Groups_Group::read_by_name( $user_group_name_csv );
			if( $group && !empty( $group->group_id ) )
				$user_groups_csv[] = $group->group_id;
		}
	
		$this->add_groups_user( $user_id, $user_groups_csv );	
	}
	
	function add_groups_user( $user_id, $user_groups_csv ){
		// groups that user belongs to
		$groups_user = new Groups_User( $user_id );
		$user_group_ids = empty( $groups_user->group_ids ) ? array() : $groups_user->group_ids;
	
		// first we look into all current user groups, if they do not appear in CSV it will be removed
		foreach ( $user_group_ids as $user_group_id ) {
			if( !in_array( $user_group_id, $user_groups_csv ) )
				Groups_User_Group::delete( $user_id, $user_group_id );
		}
			
		// finally we loop into groups that are present in CSV data, if they already exists, we do nothing, if not, we add it
		foreach ( $user_groups_csv as $user_group_csv ) {
			if( !in_array( $user_group_csv, $user_group_ids ) )
				Groups_User_Group::create( array( 'user_id' => $user_id, 'group_id' => $user_group_csv ) );
		}
	}
}

new ACUI_Groups();