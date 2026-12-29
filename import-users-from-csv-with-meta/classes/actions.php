<?php
if ( ! defined( 'ABSPATH' ) ) exit; 

class ACUI_Actions{
	var $prefix;
	var $registered;
	
	function __construct(){
		$this->prefix = '#action_';
		$this->registered = array( 'assign_post' );
	}
	
	function hooks(){
		add_filter( 'acui_restricted_fields', array( $this, 'restricted_fields' ) );
		add_filter( 'acui_forbidden_meta_fields', array( $this, 'restricted_fields' ) );
		add_filter( 'acui_documentation_sections', array( $this, 'documentation' ) );

		foreach( $this->registered as $registered_action ){
			add_action( 'acui_action_' . $registered_action, array( $this, $registered_action ), 10, 6 );
		}

		add_action( 'acui_post_import_single_user', array( $this, 'run' ), 10, 8 );
	}

	function check_prefix( $header ){
		return ( substr( $header, 0, strlen( $this->prefix ) ) === $this->prefix );
	}

	function remove_prefix( $header ){
		return substr( $header, strlen( $this->prefix ) );
	}

	function restricted_fields( $fields ){
		$actions = array();
		foreach( $this->registered as $registered_action )
			$actions[] = $this->prefix . $registered_action;

		return array_merge( $fields, $actions );
	}

	function run( $headers, $data, $user_id, $role, $positions, $form_data, $is_frontend, $is_cron ){
		$actions = $this->get_actions_from_headers( $headers );

		if( empty( $actions ) )
			return;
		
		foreach( $actions as $pos => $action ){
			do_action( 'acui_action_' . $action, $user_id, $role, $data[ $pos ], $form_data, $is_frontend, $is_cron );
		}
	}

	function get_actions_from_headers( $headers ){
		$actions = array();

		foreach( $headers as $pos => $header ){
			if( $this->is_action( $header ) )
				$actions[ $pos ] = $this->remove_prefix( $header );
		}
		
		return $actions;
	}

	function is_action( $header ){
		if( !$this->check_prefix( $header ) )
			return false;

		return in_array( $this->remove_prefix( $header ), $this->registered );
	}

	function documentation( $sections ){
		$sections[] = array(
			'id' => 'actions',
			'group' => 'columns',
			'title' => __( 'Assign posts to a user', 'import-users-from-csv-with-meta' ),
			'content' => '<p>' . __( 'Use a column called <code>#action_assign_post</code> with the ID of the posts, pages or products that will belong to the user. Separate several IDs with commas.', 'import-users-from-csv-with-meta' ) . '</p>',
		);

		return $sections;
	}

	function assign_post( $user_id, $role, $data_cell, $form_data, $is_frontend, $is_cron ){
		$post_ids = explode( ',', $data_cell );

		foreach( $post_ids as $post_id ){
			$post_id = intval( $post_id );

			if( empty( $post_id ) || !current_user_can( 'edit_post', $post_id ) )
				continue;

			$post = get_post( $post_id );
			$post_type_object = $post ? get_post_type_object( $post->post_type ) : null;

			if( !$post || ( (int) $post->post_author !== (int) $user_id && ( !$post_type_object || !current_user_can( $post_type_object->cap->edit_others_posts ) ) ) )
				continue;

			wp_update_post( array(
				'ID' => $post_id,
				'post_author' => $user_id,
			) );
		}
	}
}

$acui_actions = new ACUI_Actions();
$acui_actions->hooks();