<?php

class ACUI_Helper{
    private static $instance;

    function __construct(){
    }

    private static function is_instantiated() {
		if ( ! empty( self::$instance ) && ( self::$instance instanceof ACUI_Helper ) ) {
			return true;
		}

		return false;
	}

    private static function setup_instance() {
		self::$instance = new ACUI_Helper;
	}

    static function instance() {
		if ( self::is_instantiated() ) {
			return self::$instance;
		}

		self::setup_instance();

		return self::$instance;
	}

    function get_csv_escape(){
        return version_compare( PHP_VERSION, '7.4', '>=' ) ? '' : "\0";
    }

    function detect_delimiter( $file ) {
        $delimiters = array( ';' => 0, ',' => 0, "\t" => 0, "|" => 0 );
    
        $handle = @fopen( $file, "r" );
        $firstLine = fgets( $handle );
        fclose( $handle );

        foreach( $delimiters as $delimiter => &$count ) {
            $count = count( str_getcsv( $firstLine, $delimiter, '"', $this->get_csv_escape() ) );
        }
    
        return array_search( max( $delimiters ), $delimiters );
    }

    function user_id_exists( $user_id ){
        if ( get_userdata( $user_id ) === false )
            return false;
        else
            return true;
    }

    function get_roles_by_user_id( $user_id ){
        $roles = array();
        $user = new WP_User( $user_id );
    
        if ( !empty( $user->roles ) && is_array( $user->roles ) ) {
            foreach ( $user->roles as $role )
                $roles[] = $role;
        }
    
        return $roles;
    }

    static function get_editable_roles( $include_no_role = true ){
        $all_roles = wp_roles()->roles;
        $editable_roles = apply_filters('editable_roles', $all_roles);
        $list_editable_roles = array();
    
        foreach ($editable_roles as $key => $editable_role)
            $list_editable_roles[$key] = translate_user_role( $editable_role["name"] );

        if( $include_no_role )
            $list_editable_roles['no_role'] = __( 'No role', 'import-users-from-csv-with-meta' );

        return $list_editable_roles;
    }

    static function check_roles( $roles ){
        $result = array( 'roles' => array(), 'empty' => false, 'not_existing' => array(), 'not_editable' => array(), 'suggestions' => array() );

        $all_roles = wp_roles()->roles;
        $slugs = array();
        $names = array();

        foreach( $all_roles as $slug => $role_data ){
            $slugs[ strtolower( $slug ) ] = $slug;
            $name = isset( $role_data['name'] ) ? $role_data['name'] : '';

            if( !empty( $name ) ){
                $names[ strtolower( $name ) ] = $slug;
                $names[ strtolower( translate_user_role( $name ) ) ] = $slug;
            }
        }

        $editable_slugs = array();
        foreach( array_keys( self::get_editable_roles() ) as $editable_slug )
            $editable_slugs[ strtolower( $editable_slug ) ] = $editable_slug;

        foreach( (array) $roles as $role ){
            $role = strtolower( trim( $role ) );

            if( $role === '' ){
                $result['empty'] = true;
                continue;
            }

            if( !isset( $slugs[ $role ] ) && $role != 'no_role' ){
                $result['not_existing'][] = $role;

                if( isset( $names[ $role ] ) )
                    $result['suggestions'][ $role ] = $names[ $role ];

                continue;
            }

            if( !isset( $editable_slugs[ $role ] ) ){
                $result['not_editable'][] = $role;
                continue;
            }

            $result['roles'][] = $editable_slugs[ $role ];
        }

        return $result;
    }

    static function get_csv_delimiters_titles(){
        return array(
            'COMMA' => __( 'Comma', 'import-users-from-csv-with-meta' ),
            'COLON' => __( 'Colon', 'import-users-from-csv-with-meta' ),
            'SEMICOLON' => __( 'Semicolon', 'import-users-from-csv-with-meta' ),
            'TAB' => __( 'Tab', 'import-users-from-csv-with-meta' ),
        );
    }

    static function get_list_users_with_display_name(){
        $blogusers = get_users( array( 'fields' => array( 'ID', 'display_name' ) ) );
        $result = array();
									
        foreach ( $blogusers as $bloguser )
            $result[ $bloguser->ID ] = $bloguser->display_name;

        return $result;
    }

    static function get_loaded_periods(){
        $loaded_periods = wp_get_schedules();
        $result = array();

        foreach ( $loaded_periods as $key => $value )
            $result[ $key ] = $value['display'];

        return $result;
    }

    function get_seconds_by_period( $period ){
        $loaded_periods = wp_get_schedules();
        return isset( $loaded_periods[ $period ] ) ? $loaded_periods[ $period ]['interval'] : 0;
    }

    static function get_errors_by_row( $errors, $row, $type = 'error' ){
        $errors_found = array();

        foreach( $errors as $error ){
            if( $error['row'] == $row && ( $error['type'] == $type || 'any' == $type ) ){
                $errors_found[] = $error['message'];
            }
        }

        return $errors_found;
    }

    function string_conversion( $string ){
        $use_mb = function_exists( 'mb_convert_encoding' );
		if ( $use_mb && mb_check_encoding( $string, 'UTF-8' ) ) {
			return $string;
		}

		if ( $use_mb ) {
			$encoding = mb_detect_encoding( $string, mb_detect_order(), true );
			if ( $encoding ) {
				$string = mb_convert_encoding( $string, 'UTF-8', $encoding );
			} else {
				$string = mb_convert_encoding( $string, 'UTF-8', 'UTF-8' );
			}
		} else {
			$string = wp_check_invalid_utf8( $string, true );
		}

        return $string;
    }

    function get_wp_users_fields(){
        return array( "id", "user_email", "user_nicename", "user_url", "display_name", "nickname", "first_name", "last_name", "description", "jabber", "aim", "yim", "user_registered", "password", "user_pass", "locale", "show_admin_bar_front", "user_login" );
    }

    function get_restricted_fields(){
        global $wpdb;

        $wp_users_fields = $this->get_wp_users_fields();
        $wp_min_fields = array( "Username", "Email", "role", $wpdb->prefix . 'capabilities', $wpdb->prefix . 'user_level' );
        $acui_restricted_fields = array_merge( $wp_users_fields, $wp_min_fields );

        return apply_filters( 'acui_restricted_fields', $acui_restricted_fields );
    }

    function get_forbidden_meta_fields(){
        global $wpdb;

        $acui_forbidden_meta_fields = array( "Username", "Email", "role", $wpdb->prefix . 'capabilities', $wpdb->prefix . 'user_level', 'session_tokens' );

        return apply_filters( 'acui_forbidden_meta_fields', $acui_forbidden_meta_fields );
    }

    function is_forbidden_meta_key_name( $meta_key ){
        global $wpdb;

        $meta_key = strtolower( trim( (string) $meta_key, " \t\n\r\0\x0B" ) );

        $candidates = array( $meta_key );

        if( preg_match( '/[^\x20-\x7E]/', $meta_key ) ){
            $folded = $meta_key;

            if( class_exists( 'Normalizer' ) ){
                $normalized = Normalizer::normalize( $folded, Normalizer::FORM_KC );
                if( is_string( $normalized ) )
                    $folded = $normalized;
            }

            $folded = strtolower( remove_accents( str_replace( array( "\u{017F}", "\u{0131}", "\u{212A}" ), array( 's', 'i', 'k' ), $folded ) ) );
            $folded = preg_replace( '/[^\x20-\x7E]/', '', $folded );
            $candidates[] = $folded;
        }

        foreach( $candidates as $candidate ){
            if( in_array( $candidate, array_map( 'strtolower', $this->get_forbidden_meta_fields() ), true ) )
                return true;

            if( preg_match( '/^' . preg_quote( strtolower( $wpdb->base_prefix ), '/' ) . '(\d+_)?(capabilities|user_level)$/', $candidate ) )
                return true;
        }

        return false;
    }

    function is_forbidden_meta_key( $meta_key, $user_id = 0 ){
        global $wpdb;

        if( !is_string( $meta_key ) || $meta_key === '' || $this->is_forbidden_meta_key_name( $meta_key ) )
            return true;

        if( preg_match( '/[\x00-\x1F\x7F]/', $meta_key ) )
            return true;

        if( empty( $user_id ) )
            return false;

        $stored_keys = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key = %s", $user_id, wp_unslash( $meta_key ) ) );

        foreach( $stored_keys as $stored_key ){
            if( $stored_key !== $meta_key && $this->is_forbidden_meta_key_name( $stored_key ) )
                return true;
        }

        return false;
    }

    function get_not_meta_fields(){
        return apply_filters( 'acui_not_meta_fields', array() );
    }

    function get_random_unique_username( $prefix = '' ){
        do {
            $rnd_str = sprintf("%06d", mt_rand(1, 999999));
        } while( username_exists( $prefix . $rnd_str ) );

        return $prefix . $rnd_str;
    }

    function get_username_from_name( $first_name, $last_name ){
        $base = remove_accents( trim( $first_name ) . ' ' . trim( $last_name ) );
        $base = sanitize_user( $base, true );
        $base = ucwords( strtolower( trim( $base ) ) );
        $base = preg_replace( '/[^a-zA-Z0-9]/', '', $base );

        if( empty( $base ) )
            return $this->get_random_unique_username( 'duplicated_username_' );

        if( !username_exists( $base ) )
            return $base;

        $suffix = 2;
        do {
            $candidate = $base . $suffix;
            $suffix++;
        } while( username_exists( $candidate ) );

        return $candidate;
    }

    function array_one_dimension($array) {
        $one_dimension = true;
    
        array_walk_recursive($array, function ($value) use (&$one_dimension) {
            if( is_array( $value ) ) {
                $one_dimension = false;
            }
        });
    
        return $one_dimension;
    }

    function array_correlative_index( $array ) {
        if( !is_array( $array ) ) {
            return false;
        }
    
        $expectedKey = 0;
    
        foreach( $array as $key => $value ) {
            if ($key !== $expectedKey) {
                return false;
            }
            $expectedKey++;
        }
    
        return true;
    }

    function array_contains_wp_error( $array ) {
        foreach( $array as $key => $value ){
            if( is_wp_error( $value ) )
                return true;
        }

        return false;
    }

    function new_error( $row, $message = '', $type = 'error' ){
        global $errors_totals;

        switch( $type ){
            case 'error':
                $errors_totals['errors']++;
                break;

            case 'warning':
                $errors_totals['warnings']++;
                break;
            
            case 'notice':
                $errors_totals['notices']++;
                break;
        }
        return array( 'row' => $row, 'message' => $message, 'type' => $type );
    }

    static function clean_login_url( $method ){
        if( !class_exists( 'CleanLogin_Controller' ) || !method_exists( 'CleanLogin_Controller', $method ) )
            return '';

        $url = call_user_func( array( 'CleanLogin_Controller', $method ) );
        if( empty( $url ) )
            return '';

        $post_id = url_to_postid( $url );
        return ( !empty( $post_id ) && get_post_status( $post_id ) === 'publish' ) ? $url : '';
    }

    static function login_url(){
        $url = self::clean_login_url( 'get_login_url' );
        return apply_filters( 'acui_login_url', empty( $url ) ? wp_login_url() : $url );
    }

    static function lostpassword_url(){
        $url = self::clean_login_url( 'get_restore_password_url' );
        return apply_filters( 'acui_lostpassword_url', empty( $url ) ? wp_lostpassword_url() : $url );
    }

    static function clean_login_note(){
        if( self::clean_login_url( 'get_login_url' ) !== '' ){
            echo '<p class="description">' . __( 'The login link of the email (<code>**loginurl**</code>) takes your users to the login page of Clean Login.', 'import-users-from-csv-with-meta' ) . '</p>';
            return;
        }

        if( class_exists( 'CleanLogin_Controller' ) || !current_user_can( 'install_plugins' ) )
            return;

        add_thickbox();
        printf(
            '<p class="description">%s</p>',
            sprintf(
                __( 'The login link of the email takes your users to wp-login.php. To welcome them on a login page with the look of your site, use <a href="%s" class="thickbox open-plugin-details-modal">Clean Login</a>, our free plugin.', 'import-users-from-csv-with-meta' ),
                esc_url( admin_url( 'plugin-install.php?tab=plugin-information&plugin=clean-login&TB_iframe=true&width=772&height=700' ) )
            )
        );
    }

    static function orders_plugin_button( $tab, $mode = '' ){
        if( !class_exists( 'WooCommerce' ) )
            return '';

        if( class_exists( 'IEOW_Admin' ) ){
            if( !current_user_can( IEOW_Admin::capability() ) )
                return '';

            return '<a href="' . esc_url( IEOW_Admin::url( $tab, $mode === '' ? array() : array( 'mode' => $mode ) ) ) . '" class="button button-primary">' . esc_html__( 'Move the orders', 'import-users-from-csv-with-meta' ) . '</a>';
        }

        if( !current_user_can( 'install_plugins' ) )
            return '';

        return '<a href="' . esc_url( admin_url( 'plugin-install.php?tab=plugin-information&plugin=codection-import-and-export-orders-for-woocommerce&TB_iframe=true&width=772&height=700' ) ) . '" class="button button-primary thickbox open-plugin-details-modal">' . esc_html__( 'See the free plugin', 'import-users-from-csv-with-meta' ) . '</a>';
    }

    static function orders_import_notice( $platform, $results ){
        if( (int) $results['created'] + (int) $results['updated'] === 0 )
            return '';

        if( $platform === 'shopify' ){
            $mode = 'shopify';
            $text = __( '<strong>Do you want to move the orders of Shopify too?</strong> Export them in Shopify and import that CSV as it is with our free plugin <em>Codection Import and Export Orders for WooCommerce</em>. Each order is linked to its customer by email.', 'import-users-from-csv-with-meta' );
        }
        elseif( $platform === 'wordpress' ){
            $mode = 'migrate';
            $text = __( '<strong>Do you want to move the WooCommerce orders too?</strong> Export them in the old store and import them here with our free plugin <em>Codection Import and Export Orders for WooCommerce</em>. Each order is linked to its customer, even if the user IDs have changed.', 'import-users-from-csv-with-meta' );
        }
        else{
            return '';
        }

        $button = self::orders_notice_dismissed() ? '' : self::orders_plugin_button( 'import', $mode );

        if( $button === '' )
            return '';

        return '<div class="acui-recurring-notice acui-orders-notice"><span class="dashicons dashicons-cart" aria-hidden="true"></span><div class="acui-recurring-notice__text">' . $text . '</div><div class="acui-recurring-notice__actions">' . $button . '</div>' . self::orders_notice_close() . '</div>';
    }

    static function orders_notice_dismissed(){
        return time() < (int) get_user_meta( get_current_user_id(), 'acui_orders_notice_hidden_until', true );
    }

    static function orders_notice_close(){
        return '<button type="button" class="acui-orders-notice__close" data-nonce="' . esc_attr( wp_create_nonce( 'acui_orders_notice' ) ) . '"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span><span class="screen-reader-text">' . esc_html__( 'Dismiss this notice.', 'import-users-from-csv-with-meta' ) . '</span></button>';
    }

    static function ajax_dismiss_orders_notice(){
        check_ajax_referer( 'acui_orders_notice', 'security' );

        if( !current_user_can( apply_filters( 'acui_capability', 'create_users' ) ) && !current_user_can( apply_filters( 'acui_export_capability', 'edit_users' ) ) )
            wp_send_json_error();

        update_user_meta( get_current_user_id(), 'acui_orders_notice_hidden_until', time() + YEAR_IN_SECONDS );

        wp_send_json_success();
    }

    static function premium_url( $slug, $campaign ){
        $url = empty( $slug ) ? 'https://import-wp.com/' : 'https://import-wp.com/plugins/' . $slug . '/';

        return add_query_arg( array(
            'utm_source'   => 'wp-free-dashboard',
            'utm_medium'   => 'import-users-from-csv-with-meta',
            'utm_campaign' => $campaign,
        ), $url );
    }

    static function codection_url( $url, $campaign ){
        return add_query_arg( array(
            'utm_source'   => 'wp-free-dashboard',
            'utm_medium'   => 'import-users-from-csv-with-meta',
            'utm_campaign' => $campaign,
        ), $url );
    }

    static function count_errors_with_message( $errors, $message ){
        $count = 0;

        foreach( (array) $errors as $error ){
            if( isset( $error['message'] ) && $error['message'] === $message )
                $count++;
        }

        return $count;
    }

    static function has_control_characters( $value ){
        return is_array( $value ) || is_object( $value ) || preg_match( '/[\x00-\x1F\x7F]/', (string) $value ) === 1;
    }

    static function get_identity_error( $username, $email ){
        if( self::has_control_characters( $username ) )
            return __( 'The username contains line breaks, tabs or other characters that are not allowed, so this row is ignored', 'import-users-from-csv-with-meta' );

        if( self::has_control_characters( $email ) )
            return __( 'The email contains line breaks, tabs or other characters that are not allowed, so this row is ignored', 'import-users-from-csv-with-meta' );

        return '';
    }

    static function normalize_login( $login ){
        $login = remove_accents( trim( preg_replace( '/\s+/', ' ', (string) $login ) ) );

        return function_exists( 'mb_strtolower' ) ? mb_strtolower( $login, 'UTF-8' ) : strtolower( $login );
    }

    static function get_match_error( $user, $username ){
        if( self::normalize_login( $user->user_login ) === self::normalize_login( $username ) )
            return '';

        return sprintf( __( 'The username "%1$s" is not the same as the one of the existing user "%2$s", so this row is ignored', 'import-users-from-csv-with-meta' ), $username, $user->user_login );
    }

    static function get_email_match_error( $user, $email ){
        if( strtolower( trim( $user->user_email ) ) === strtolower( trim( $email ) ) )
            return '';

        return sprintf( __( 'The email "%1$s" is not the same as the one of the existing user "%2$s", so this row is ignored', 'import-users-from-csv-with-meta' ), $email, $user->user_login );
    }

    function maybe_update_email( $user_id, $email, $password, $update_emails_existing_users, $original_email, $first_name = '', $last_name = '' ){
        $user_object = get_user_by( 'id', $user_id );

        $normalized_existing_email = strtolower( trim( $user_object->user_email, ' ' ) );
        $normalized_new_email = strtolower( trim( $email, ' ' ) );

        if( ( !empty( $normalized_existing_email ) && !empty( $normalized_new_email ) && $normalized_existing_email === $normalized_new_email ) || ( apply_filters( 'acui_allow_no_email', false ) && empty( $original_email ) ) )
            return $user_id;

        switch( $update_emails_existing_users ){
            case 'yes':
                if( !current_user_can( 'edit_user', $user_id ) || ( $user_id == get_current_user_id() && !current_user_can( 'edit_users' ) ) )
                    break;

                $user_id = wp_update_user( array( 'ID' => $user_id, 'user_email' => $email ) );
            break;

            case 'no':
                $user_id = 0;
            break;

            case 'create':
                $user_id = wp_insert_user( array(
                    'user_login'  =>  $this->get_username_from_name( $first_name, $last_name ),
                    'user_email'  =>  $email,
                    'user_pass'   =>  $password
                ) );
            break;
        }

        return $user_id;
    }

    static function get_attachment_id_by_url( $url ) {
        $wp_upload_dir = wp_upload_dir();
        $dir = set_url_scheme( trailingslashit( $wp_upload_dir['baseurl'] ), 'relative' );

        if( !is_string( $url ) )
            return false;
    
        if ( false !== strpos( $url, $dir ) ) {    
            $file = basename( $url );
    
            $query_args = array(
                'post_type'   => 'attachment',
                'post_status' => 'inherit',
                'fields'      => 'ids',
                'meta_query'  => array(
                    array(
                        'key'     => '_wp_attachment_metadata',
                        'compare' => 'LIKE',
                        'value'   => $file,
                    ),
                ),
            );
    
            $query = new WP_Query( $query_args );
    
            if ( $query->have_posts() ) {
                foreach ( $query->posts as $attachment_id ) {
                    $meta          = wp_get_attachment_metadata( $attachment_id );
                    $original_file = basename( $meta['file'] );
                    $cropped_files = wp_list_pluck( $meta['sizes'], 'file' );
    
                    if ( $original_file === $file || in_array( $file, $cropped_files ) ) {
                        return (int) $attachment_id;
                    }
                }
            }
        }
    
        return false;
    }

    static function get_post_id_by_slug( $slug ){
		global $wpdb;

		$page_path     = rawurlencode( urldecode( $slug ) );
		$page_path     = str_replace( '%2F', '/', $page_path );
		$page_path     = str_replace( '%20', ' ', $page_path );
		$parts         = explode( '/', trim( $page_path, '/' ) );
		$parts         = array_map( 'sanitize_title_for_query', $parts );
		$escaped_parts = esc_sql( $parts );

		$in_string = "'" . implode( "','", $escaped_parts ) . "'";

		$pages = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_name, post_parent, post_type FROM $wpdb->posts WHERE post_name IN (%s)", $in_string ), OBJECT_K );
		$revparts = array_reverse( $parts );

		$foundid = 0;

		foreach ( (array) $pages as $page ) {
			if ( $page->post_name == $revparts[0] ) {
				$count = 0;
				$p     = $page;

				while ( 0 != $p->post_parent && isset( $pages[ $p->post_parent ] ) ) {
					$count++;
					$parent = $pages[ $p->post_parent ];
					if ( ! isset( $revparts[ $count ] ) || $parent->post_name != $revparts[ $count ] ) {
						break;
					}
					$p = $parent;
				}

				if ( 0 == $p->post_parent && count( $revparts ) == $count + 1 && $p->post_name == $revparts[ $count ] ) {
					$foundid = $page->ID;
					if ( $page->post_type == $p->post_type ) {
						break;
					}
				}
			}
		}

		return $foundid;
	}

    function print_table_header_footer( $headers, $show_header = true ){
        if( $show_header ):
        ?>
        <h3><?php echo apply_filters( 'acui_log_inserting_updating_data_title', __( 'Inserting and updating data', 'import-users-from-csv-with-meta' ) ); ?></h3>
        <?php endif; ?>
        <table class="acui-import-rows">
            <thead <?php if( !$show_header ) echo 'style="display:none;"'; ?>>
                <tr>
                    <th><?php _e( 'Row', 'import-users-from-csv-with-meta' ); ?></th>
                    <?php foreach( $headers as $element ): 
                        echo "<th>" . esc_html( $element ) . "</th>"; 
                    endforeach; ?>
                    <?php do_action( 'acui_header_table_extra_rows' ); ?>
                </tr>
            </thead>
            <tbody>
        <?php
    }

    function print_table_end( $show_footer = false, $headers = array() ){
        ?>
            </tbody>
            <?php if( $show_footer ): ?>
            <tfoot>
                <tr>
                    <th><?php _e( 'Row', 'import-users-from-csv-with-meta' ); ?></th>
                    <?php foreach( $headers as $element ): 
                        echo "<th>" . esc_html( $element ) . "</th>"; 
                    endforeach; ?>
                    <?php do_action( 'acui_header_table_extra_rows' ); ?>
                </tr>
            </tfoot>
            <?php endif; ?>
        </table>
        <?php
    }

    function contains_incomplete_class( $value ){
        if( is_object( $value ) )
            return $value instanceof __PHP_Incomplete_Class;

        if( is_array( $value ) ){
            foreach( $value as $element ){
                if( $this->contains_incomplete_class( $element ) )
                    return true;
            }
        }

        return false;
    }

    static function force_ipv4_curl( $handle ){
        if( defined( 'CURLOPT_IPRESOLVE' ) && defined( 'CURL_IPRESOLVE_V4' ) )
            curl_setopt( $handle, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4 );
    }

    static function sideload_image( $url, $description ){
        if( !function_exists( 'media_sideload_image' ) ){
            require_once ABSPATH . 'wp-admin/includes/media.php';
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/image.php';
        }

        add_action( 'http_api_curl', array( 'ACUI_Helper', 'force_ipv4_curl' ), PHP_INT_MAX );
        $attachment_id = media_sideload_image( $url, 0, $description, 'id' );
        remove_action( 'http_api_curl', array( 'ACUI_Helper', 'force_ipv4_curl' ), PHP_INT_MAX );

        return $attachment_id;
    }

    function is_sensitive_column( $header ){
        $words = trim( preg_replace( '/[^a-z0-9]+/', '_', strtolower( preg_replace( '/([a-z0-9])([A-Z])/', '$1_$2', (string) $header ) ) ), '_' );
        $header = strtolower( (string) $header );

        if( in_array( $header, array( 'user_pass', 'password', 'pass', 'pwd' ), true ) )
            return true;

        foreach( array( 'password', 'passwd', 'token', 'secret', 'session', 'api_key', 'apikey', 'totp', '2fa', 'two_factor', 'activation_key', 'googleauthenticator', 'oauth', 'passcode', 'passphrase', 'passkey', 'yubikey', 'webauthn' ) as $fragment ){
            if( strpos( $header, $fragment ) !== false )
                return true;
        }

        foreach( array( 'recoverycode', 'backupcode', 'privatekey', 'authkey', 'accesskey', 'encryptionkey', 'apikey', 'twofactor', 'activationkey', 'securityanswer' ) as $fragment ){
            if( strpos( str_replace( '_', '', $words ), $fragment ) !== false )
                return true;
        }

        if( preg_match( '/(^|_)pin_?code(_|$)/', $words ) )
            return false;

        return count( array_intersect( explode( '_', $words ), array( 'otp', 'hotp', 'mfa', 'tfa', 'u2f', 'fido', 'fido2', 'pin' ) ) ) > 0;
    }

    function print_row_imported( $row, $data, $errors, $headers = array() ){
        $styles = "";
        
        if( !empty( ACUI_Helper::get_errors_by_row( $errors, $row, 'any' ) ) )
            $styles = "background-color:red; color:white;";

        echo "<tr style='$styles' ><td>" . ($row - 1) . "</td>";
        foreach ( $data as $position => $element ){
            if( isset( $headers[ $position ] ) && $this->is_sensitive_column( $headers[ $position ] ) && $element !== '' && !is_wp_error( $element ) )
                $element = '********';

            if( is_wp_error( $element ) )
                $element = $element->get_error_message();
            elseif( is_object( $element ) ){
                $element = serialize( $element );
            }
            elseif( is_array( $element ) ){
                $element_string = '';
                $i = 0;

                foreach( $element as $it => $el ){
                    if( is_wp_error( $el ) )
                        $element_string .= $el->get_error_message();
                    elseif( is_array( $el ) || is_object( $el ) )
                        $element_string .= serialize( $el );
                    elseif( !is_int( $it ) )
                        $element_string .= $it . "=>" . $el;
                    else
                        $element_string .= $el;

                    if(++$i !== count( $element ) ){
                        $element_string .= ',';
                    }
                }

                $element = $element_string;
            }

            $element = esc_html( $element );
            echo "<td>$element</td>";
        }

        do_action( 'acui_row_table_extra_rows', $row, $data );

        echo "</tr>\n";
    
        if( ob_get_level() === 0 )
            flush();
    }

    function print_errors( $errors ){
        if( empty( $errors ) )
            return;

        $type_labels = array(
            'error'   => __( 'Error',   'import-users-from-csv-with-meta' ),
            'warning' => __( 'Warning', 'import-users-from-csv-with-meta' ),
            'notice'  => __( 'Notice',  'import-users-from-csv-with-meta' ),
        );
        ?>
        <table id="acui_errors">
            <thead>
                <tr>
                    <th><?php _e( 'Row', 'import-users-from-csv-with-meta' ); ?></th>
                    <th><?php _e( 'Details', 'import-users-from-csv-with-meta' ); ?></th>
                    <th><?php _e( 'Type', 'import-users-from-csv-with-meta' ); ?></th>
                </tr>
            </thead>
            <tfoot>
                <tr>
                    <th><?php _e( 'Row', 'import-users-from-csv-with-meta' ); ?></th>
                    <th><?php _e( 'Details', 'import-users-from-csv-with-meta' ); ?></th>
                    <th><?php _e( 'Type', 'import-users-from-csv-with-meta' ); ?></th>
                </tr>
            </tfoot>
            <tbody>
                <?php foreach( $errors as $error ):
                    $type  = isset( $error['type'] ) ? $error['type'] : 'error';
                    $label = isset( $type_labels[ $type ] ) ? $type_labels[ $type ] : esc_html( $type );
                ?>
                <tr>
                    <td><?php echo intval( $error['row'] ); ?></td>
                    <td><?php echo esc_html( $error['message'] ); ?></td>
                    <td><span class="acui-log-badge acui-log-badge--<?php echo esc_attr( $type ); ?>"><?php echo esc_html( $label ); ?></span></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php
    }

    function print_results( $results, $errors ){
        $processed   = intval( $results['created'] ) + intval( $results['updated'] );
        $created     = intval( $results['created'] );
        $updated     = intval( $results['updated'] );
        $deleted     = intval( $results['deleted'] );
        $issue_count = count( $errors );
        ?>
        <div class="acui-log-summary">
            <h3><?php _e( 'Results', 'import-users-from-csv-with-meta' ); ?></h3>
            <div class="acui-log-cards">
                <div class="acui-log-card acui-log-card--processed">
                    <span class="acui-log-card__number"><?php echo $processed; ?></span>
                    <span class="acui-log-card__label"><?php _e( 'Processed', 'import-users-from-csv-with-meta' ); ?></span>
                </div>
                <div class="acui-log-card acui-log-card--created">
                    <span class="acui-log-card__number"><?php echo $created; ?></span>
                    <span class="acui-log-card__label"><?php _e( 'Created', 'import-users-from-csv-with-meta' ); ?></span>
                </div>
                <div class="acui-log-card acui-log-card--updated">
                    <span class="acui-log-card__number"><?php echo $updated; ?></span>
                    <span class="acui-log-card__label"><?php _e( 'Updated', 'import-users-from-csv-with-meta' ); ?></span>
                </div>
                <div class="acui-log-card acui-log-card--deleted">
                    <span class="acui-log-card__number"><?php echo $deleted; ?></span>
                    <span class="acui-log-card__label"><?php _e( 'Deleted', 'import-users-from-csv-with-meta' ); ?></span>
                </div>
                <div class="acui-log-card <?php echo $issue_count > 0 ? 'acui-log-card--errors' : 'acui-log-card--no-errors'; ?>">
                    <span class="acui-log-card__number"><?php echo $issue_count; ?></span>
                    <span class="acui-log-card__label"><?php _e( 'Issues', 'import-users-from-csv-with-meta' ); ?></span>
                </div>
            </div>
            <?php if( !empty( $results['not_present_skipped'] ) ) echo $this->not_present_skipped_html( $results['not_present_skipped'] ); ?>
        </div>
        <?php
    }

    function not_present_skipped_message( $skipped ){
        $problems = array();

        if( $skipped['errors'] > 0 )
            $problems[] = sprintf( _n( '%s error', '%s errors', $skipped['errors'], 'import-users-from-csv-with-meta' ), number_format_i18n( $skipped['errors'] ) );

        if( $skipped['warnings'] > 0 )
            $problems[] = sprintf( _n( '%s warning', '%s warnings', $skipped['warnings'], 'import-users-from-csv-with-meta' ), number_format_i18n( $skipped['warnings'] ) );

        $problems = implode( ' ' . __( 'and', 'import-users-from-csv-with-meta' ) . ' ', $problems );

        if( $skipped['action'] === 'delete' )
            return sprintf( __( 'Users not present in the file have not been deleted because the import had %s. To avoid removing users by mistake, nobody is deleted when there are errors or warnings. Fix the rows listed in the issues and import again.', 'import-users-from-csv-with-meta' ), $problems );

        return sprintf( __( 'Users not present in the file have not had their role changed because the import had %s. To avoid changing users by mistake, no role is changed when there are errors or warnings. Fix the rows listed in the issues and import again.', 'import-users-from-csv-with-meta' ), $problems );
    }

    function not_present_skipped_lines( $skipped, $limit = 10 ){
        $type_labels = array(
            'error'   => __( 'Error',   'import-users-from-csv-with-meta' ),
            'warning' => __( 'Warning', 'import-users-from-csv-with-meta' ),
        );

        $lines = array();
        foreach( array_slice( (array) $skipped['problems'], 0, $limit ) as $problem ){
            $type = isset( $type_labels[ $problem['type'] ] ) ? $type_labels[ $problem['type'] ] : $problem['type'];
            $lines[] = sprintf( __( 'Row %1$s (%2$s): %3$s', 'import-users-from-csv-with-meta' ), intval( $problem['row'] ), $type, $problem['message'] );
        }

        $more = count( (array) $skipped['problems'] ) - $limit;
        if( $more > 0 )
            $lines[] = sprintf( _n( 'And %s more, see the issues table.', 'And %s more, see the issues table.', $more, 'import-users-from-csv-with-meta' ), number_format_i18n( $more ) );

        return $lines;
    }

    function not_present_skipped_html( $skipped ){
        $html = '<div class="notice notice-warning inline acui-not-present-skipped"><p><strong>' . esc_html( $this->not_present_skipped_message( $skipped ) ) . '</strong></p><ul>';

        foreach( $this->not_present_skipped_lines( $skipped ) as $line )
            $html .= '<li>' . esc_html( $line ) . '</li>';

        return $html . '</ul></div>';
    }

    function print_end_of_process(){
        ?>
        <br/>
        <p><?php printf( __( 'Process finished you can go <a href="%s">here to see results</a> or you can do <a href="%s">a new import</a>.', 'import-users-from-csv-with-meta' ), get_admin_url( null, 'users.php' ), get_admin_url( null, 'tools.php?page=acui&tab=homepage' ) ); ?></p>
        <?php
    }

    function execute_datatable(){
        ?>
        <script>
        jQuery( document ).ready( function( $ ){
            var $tables = $( '.acui-import-rows' );
            if ( $tables.length > 1 ) {
                var $first = $tables.first();
                $tables.not( ':first' ).each( function() {
                    $first.find( 'tbody' ).append( $( this ).find( 'tbody tr' ) );
                    $( this ).closest( '.wrap' ).remove();
                } );
            }
            if ( $tables.length && ! $.fn.DataTable.isDataTable( $tables.first()[0] ) ) {
                $tables.first().DataTable({ "scrollX": true });
            }
            if ( $( '#acui_errors' ).length && ! $.fn.DataTable.isDataTable( '#acui_errors' ) ) {
                $( '#acui_errors' ).DataTable({ "scrollX": true });
            }
        } )
        </script>
        <?php
    }
    
    function remove_specific_html_tags( $input, $tags_to_remove ){
        $tags_pattern = [];
        foreach ( $tags_to_remove as $tag ){
            $tags_pattern[] = sprintf( '#<%s.*?>.*?</%s>#is', preg_quote( $tag, '#' ), preg_quote( $tag, '#' ) );
            $tags_pattern[] = sprintf( '#<%s.*?/>#is', preg_quote( $tag, '#' ) );
        }
    
        $output = preg_replace( $tags_pattern, '', $input );
        return $output;
    }
    
    static function get_array_from_cell( $value ){
        if( strpos( $value, "=>" ) === false )
            return explode( "::", $value );
        
        $array_prepared = array();

        foreach( explode( "::", $value ) as $data ){
            $key_value = explode( "=>", $data );
            $array_prepared[ $key_value[0] ] = $key_value[1];
        }

        return $array_prepared;
    }

    static function get_value_from_row( $key, $headers, $row, $user_id = 0 ){
        $pos = array_search( $key, $headers );

        if( $pos === false ){
            return ( $user_id == 0 ) ? false : get_user_meta( $user_id, $key, true );
        }

        return $row[ $pos ];
    }

    static function show_meta( $user_id, $meta_key ){
        $user_meta = get_user_meta( $user_id, $meta_key, true );
        return is_array( $user_meta ) ? var_export( $user_meta, true ) : $user_meta;
    }

    static function _suppress_email_change(){ return false; }
    static function _suppress_password_change(){ return false; }

    function maybe_disable_wordpress_core_emails(){
        if( !get_option('acui_automatic_wordpress_email') ){
            add_filter( 'send_email_change_email', array( 'ACUI_Helper', '_suppress_email_change' ), PHP_INT_MAX );
            add_filter( 'send_password_change_email', array( 'ACUI_Helper', '_suppress_password_change' ), PHP_INT_MAX );
        }
    }

    function maybe_enable_wordpress_core_emails(){
        if( !get_option('acui_automatic_wordpress_email') ){
            remove_filter( 'send_email_change_email', array( 'ACUI_Helper', '_suppress_email_change' ), PHP_INT_MAX );
            remove_filter( 'send_password_change_email', array( 'ACUI_Helper', '_suppress_password_change' ), PHP_INT_MAX );
        }
    }

    // notices
    static function get_notices(){
        $notices = get_transient( 'acui_notices' );
        delete_transient( 'acui_notices' );
        return is_array( $notices ) ? $notices : array();
    }

    static function add_notice( $notice ){
        $notices = self::get_notices();
        $notices[] = $notice;
        set_transient( 'acui_notices', $notices, 120 );
    }

    function get_notice(){
        $notices = self::get_notices();
        
        if( count( $notices ) == 0 )
            return false;

        $return = '';
        foreach( $notices as $key => $notice ){
            $return = $notice;
            unset( $notices[ $key ] );
            set_transient( 'acui_notices', $notices );
            return $return;
        }

        return false;
    }
}

function ACUIHelper(){
    return ACUI_Helper::instance();
}
class ACUI_CSV_File{
    private $handle;
    private $empty_row_returned = false;

    function __construct( $path ){
        $handle = @fopen( $path, 'r' );

        if( $handle === false )
            throw new RuntimeException( sprintf( 'SplFileObject::__construct(%s): Failed to open stream', $path ) );

        $this->handle = $handle;
    }

    function __destruct(){
        if( is_resource( $this->handle ) )
            fclose( $this->handle );
    }

    function fgetcsv( $delimiter = ',', $enclosure = '"', $escape = '' ){
        $was_eof = feof( $this->handle );
        $row = fgetcsv( $this->handle, 0, $delimiter, $enclosure, $escape );

        if( $row === false && !$was_eof && !$this->empty_row_returned ){
            $this->empty_row_returned = true;
            return array( null );
        }

        return $row;
    }

    function eof(){
        return feof( $this->handle );
    }

    function has_more_content(){
        $position = ftell( $this->handle );
        $found = false;

        while( !$found && !feof( $this->handle ) )
            $found = trim( (string) fread( $this->handle, 8192 ), " \t\r\n\0,;|\"" ) !== '';

        fseek( $this->handle, $position );

        return $found;
    }

    function fseek( $offset, $whence = SEEK_SET ){
        $this->empty_row_returned = false;
        return fseek( $this->handle, $offset, $whence );
    }

    function ftell(){
        return ftell( $this->handle );
    }
}
