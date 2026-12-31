<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class ACUI_Users_Sheet{
    const LAYOUT_META = 'acui_manage_layout';
    const CUSTOM = 'meta:';

    static function get_columns(){
        $general = __( 'User', 'import-users-from-csv-with-meta' );
        $columns = array(
            'id' => array( 'label' => 'ID', 'group' => $general, 'type' => 'number', 'width' => 70, 'readonly' => true, 'sort' => 'id' ),
            'user_login' => array( 'label' => __( 'Username', 'import-users-from-csv-with-meta' ), 'group' => $general, 'type' => 'text', 'width' => 170, 'readonly' => true, 'sort' => 'user_login' ),
            'user_email' => array( 'label' => __( 'Email', 'import-users-from-csv-with-meta' ), 'group' => $general, 'type' => 'text', 'width' => 230, 'required' => true, 'sort' => 'user_email' ),
            'first_name' => array( 'label' => __( 'First name', 'import-users-from-csv-with-meta' ), 'group' => $general, 'type' => 'text', 'width' => 130 ),
            'last_name' => array( 'label' => __( 'Last name', 'import-users-from-csv-with-meta' ), 'group' => $general, 'type' => 'text', 'width' => 150 ),
            'display_name' => array( 'label' => __( 'Display name', 'import-users-from-csv-with-meta' ), 'group' => $general, 'type' => 'text', 'width' => 170, 'required' => true, 'sort' => 'display_name' ),
            'nickname' => array( 'label' => __( 'Nickname', 'import-users-from-csv-with-meta' ), 'group' => $general, 'type' => 'text', 'width' => 140, 'required' => true ),
            'user_nicename' => array( 'label' => __( 'URL name', 'import-users-from-csv-with-meta' ), 'group' => $general, 'type' => 'text', 'width' => 150, 'readonly' => true ),
            'role' => array( 'label' => __( 'Role', 'import-users-from-csv-with-meta' ), 'group' => $general, 'type' => 'select', 'width' => 150, 'options' => self::role_options(), 'readonly' => !current_user_can( 'promote_users' ) ),
            'user_url' => array( 'label' => __( 'Website', 'import-users-from-csv-with-meta' ), 'group' => $general, 'type' => 'text', 'width' => 180 ),
            'description' => array( 'label' => __( 'Biographical info', 'import-users-from-csv-with-meta' ), 'group' => $general, 'type' => 'longtext', 'width' => 220 ),
            'registered' => array( 'label' => __( 'Registered', 'import-users-from-csv-with-meta' ), 'group' => $general, 'type' => 'date', 'width' => 125, 'readonly' => true, 'sort' => 'registered' ),
            'last_activity' => array( 'label' => __( 'Last activity', 'import-users-from-csv-with-meta' ), 'group' => $general, 'type' => 'date', 'width' => 125, 'readonly' => true ),
        );

        if( ACUI_Manage::has_woocommerce() ){
            $columns['orders'] = array( 'label' => __( 'Orders', 'import-users-from-csv-with-meta' ), 'group' => 'WooCommerce', 'type' => 'number', 'width' => 90, 'readonly' => true, 'sort' => 'orders', 'sort_first' => 'desc' );

            foreach( self::get_woocommerce_fields() as $key => $label )
                $columns[ self::CUSTOM . $key ] = array( 'label' => $label, 'group' => 'WooCommerce', 'type' => 'text', 'width' => 160 );

            foreach( array( 'billing', 'shipping' ) as $type ){
                $columns[ self::CUSTOM . $type . '_country' ] = array( 'type' => 'select', 'options' => self::country_options( $type ), 'names' => self::get_countries() ) + $columns[ self::CUSTOM . $type . '_country' ];
                $columns[ self::CUSTOM . $type . '_state' ] = array( 'type' => 'state', 'country' => self::CUSTOM . $type . '_country' ) + $columns[ self::CUSTOM . $type . '_state' ];
            }

            $columns[ self::CUSTOM . 'paying_customer' ] = array( 'label' => __( 'Paying customer', 'import-users-from-csv-with-meta' ), 'group' => 'WooCommerce', 'type' => 'text', 'width' => 140, 'readonly' => true, 'sort' => 'paying_customer', 'sort_first' => 'desc' );
        }

        $columns[ self::CUSTOM . 'locale' ] = array( 'label' => __( 'Language', 'import-users-from-csv-with-meta' ), 'group' => $general, 'type' => 'select', 'width' => 130, 'options' => self::language_options() );

        foreach( self::get_custom_keys() as $key ){
            if( !isset( $columns[ self::CUSTOM . $key ] ) )
                $columns[ self::CUSTOM . $key ] = array( 'label' => $key, 'group' => __( 'Custom fields', 'import-users-from-csv-with-meta' ), 'type' => 'text', 'width' => 160 );
        }

        return (array) apply_filters( 'acui_manage_columns', $columns );
    }

    static function get_default_columns(){
        $columns = array( 'user_login', 'user_email', 'first_name', 'last_name', 'display_name', 'role', 'registered', 'last_activity' );
        $used = self::get_used_keys();

        if( ACUI_Manage::has_woocommerce() )
            $columns[] = 'orders';

        foreach( self::get_columns() as $key => $column ){
            if( in_array( $key, $columns, true ) || in_array( $key, array( 'id', 'user_nicename', 'nickname' ), true ) )
                continue;

            if( $key === 'user_url' || preg_match( '/^meta:(billing|shipping)_/', $key ) || in_array( self::meta_key( $key ), $used, true ) )
                $columns[] = $key;
        }

        return $columns;
    }

    static function get_used_keys(){
        global $wpdb;

        $keys = (array) $wpdb->get_col( "SELECT DISTINCT meta_key FROM {$wpdb->usermeta} LIMIT 5000" );
        $name = 'acui_manage_used_' . md5( ACUI_VERSION . get_current_blog_id() . implode( '|', $keys ) );
        $used = get_transient( $name );

        if( is_array( $used ) )
            return $used;

        $roles = array();

        foreach( ACUI_Manage::get_protected_roles() as $role )
            $roles[] = $wpdb->prepare( 'meta_value LIKE %s', '%' . $wpdb->esc_like( '"' . $role . '"' ) . '%' );

        $protected = $wpdb->get_col( $wpdb->prepare( "SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s", $wpdb->get_blog_prefix() . 'capabilities' ) . ' AND ( ' . implode( ' OR ', $roles ) . ' )' );
        $protected = implode( ',', array_merge( array( 0 ), ACUI_Manage::get_protected_ids(), array_map( 'absint', $protected ) ) );
        $used = $wpdb->get_col( "SELECT meta_key FROM {$wpdb->usermeta} WHERE meta_value <> '' AND meta_key NOT LIKE '\\_%' AND user_id NOT IN ( $protected ) GROUP BY meta_key HAVING MIN( meta_value REGEXP '^(a|O):[0-9]+:' ) = 0" );
        set_transient( $name, $used, HOUR_IN_SECONDS );

        return $used;
    }

    static function role_options(){
        $options = array();

        foreach( array_diff_key( ACUI_Helper::get_editable_roles( false ), array_flip( ACUI_Manage::get_protected_roles() ) ) as $role => $name )
            $options[] = array( (string) $role, $name );

        $options[] = array( '', __( 'No role', 'import-users-from-csv-with-meta' ) );

        return $options;
    }

    static function language_options(){
        $options = array( array( '', __( 'Site default', 'import-users-from-csv-with-meta' ) ) );

        foreach( array_unique( array_merge( array( 'en_US' ), get_available_languages() ) ) as $language )
            $options[] = array( $language, $language );

        return $options;
    }

    static function get_countries(){
        return array_map( array( __CLASS__, 'plain_text' ), (array) WC()->countries->get_countries() );
    }

    static function country_options( $type ){
        $countries = WC()->countries->get_allowed_countries();

        if( $type === 'shipping' && WC()->countries->get_shipping_countries() )
            $countries += WC()->countries->get_shipping_countries();

        $options = array( array( '', '—' ) );

        foreach( (array) $countries as $code => $name )
            $options[] = array( (string) $code, self::plain_text( $name ) );

        return $options;
    }

    static function get_states(){
        $states = array();

        if( !ACUI_Manage::has_woocommerce() )
            return $states;

        foreach( (array) WC()->countries->get_states() as $country => $list ){
            if( is_array( $list ) )
                $states[ $country ] = (object) array_map( array( __CLASS__, 'plain_text' ), $list );
        }

        return $states;
    }

    static function plain_text( $text ){
        return html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, 'UTF-8' );
    }

    static function check_state( $country, $state ){
        if( $state === '' )
            return true;

        if( $country === '' )
            return new WP_Error( 'acui_manage_state', __( 'Choose the country first.', 'import-users-from-csv-with-meta' ) );

        $states = WC()->countries->get_states( $country );

        if( !is_array( $states ) )
            return true;

        return array_key_exists( $state, $states ) ? true : new WP_Error( 'acui_manage_state', __( 'This state does not belong to the country of the user.', 'import-users-from-csv-with-meta' ) );
    }

    static function get_woocommerce_fields(){
        $fields = array();
        $labels = array(
            'first_name' => __( 'First name', 'import-users-from-csv-with-meta' ),
            'last_name' => __( 'Last name', 'import-users-from-csv-with-meta' ),
            'company' => __( 'Company', 'import-users-from-csv-with-meta' ),
            'address_1' => __( 'Address', 'import-users-from-csv-with-meta' ),
            'address_2' => __( 'Address 2', 'import-users-from-csv-with-meta' ),
            'city' => __( 'City', 'import-users-from-csv-with-meta' ),
            'postcode' => __( 'Postcode', 'import-users-from-csv-with-meta' ),
            'state' => __( 'State', 'import-users-from-csv-with-meta' ),
            'country' => __( 'Country', 'import-users-from-csv-with-meta' ),
            'phone' => __( 'Phone', 'import-users-from-csv-with-meta' ),
            'email' => __( 'Email', 'import-users-from-csv-with-meta' ),
        );

        foreach( $labels as $key => $label )
            /* translators: %s: name of a billing field */
            $fields[ 'billing_' . $key ] = sprintf( __( 'Billing: %s', 'import-users-from-csv-with-meta' ), $label );

        unset( $labels['email'] );

        foreach( $labels as $key => $label )
            /* translators: %s: name of a shipping field */
            $fields[ 'shipping_' . $key ] = sprintf( __( 'Shipping: %s', 'import-users-from-csv-with-meta' ), $label );

        return $fields;
    }

    static function get_custom_keys(){
        global $wpdb;

        $keys = array_merge( (array) get_option( 'acui_columns' ), (array) $wpdb->get_col( "SELECT DISTINCT meta_key FROM {$wpdb->usermeta} ORDER BY meta_key LIMIT 5000" ) );
        $keys = array_filter( array_unique( array_filter( $keys, 'is_string' ) ), array( __CLASS__, 'is_custom_key' ) );

        return array_slice( array_values( $keys ), 0, 1000 );
    }

    static function is_custom_key( $key ){
        $hidden = array( 'first_name', 'last_name', 'nickname', 'description', 'rich_editing', 'syntax_highlighting', 'comment_shortcuts', 'admin_color', 'use_ssl', 'show_admin_bar_front', 'show_welcome_panel', 'dismissed_wp_pointers', 'default_password_nag', 'community-events-location', 'wc_last_active', 'last_update', 'infinite_scrolling', 'enable_custom_fields' );

        if( $key === '' || $key !== trim( $key ) || strlen( $key ) > 255 || in_array( $key, $hidden, true ) )
            return false;

        if( preg_match( '/^(_?acui_|_woocommerce_|_wc_|_yoast_|closedpostboxes_|metaboxhidden_|meta-box-order_|screen_layout_|edit_.+_per_page$|manage.+columnshidden$)|(capabilities|user_level|user-settings|user-settings-time|dashboard_quick_press_last_post_id|persisted_preferences|media_library_mode)$/i', $key ) )
            return false;

        return !ACUIHelper()->is_sensitive_column( $key ) && !ACUIHelper()->is_forbidden_meta_key( $key );
    }

    static function get_column( $key ){
        static $columns = null;

        if( $columns === null )
            $columns = self::get_columns();

        if( !is_string( $key ) )
            return false;

        if( isset( $columns[ $key ] ) )
            return $columns[ $key ];

        $custom = strpos( $key, self::CUSTOM ) === 0 ? substr( $key, strlen( self::CUSTOM ) ) : '';

        return ( $custom !== '' && self::is_custom_key( $custom ) ) ? array( 'label' => $custom, 'type' => 'text' ) : false;
    }

    static function sanitize_keys( $keys ){
        return array_values( array_filter( array_unique( array_filter( array_slice( (array) $keys, 0, 1200 ), 'is_string' ) ), array( __CLASS__, 'get_column' ) ) );
    }

    static function sanitize_ids( $ids, $limit ){
        return array_slice( array_values( array_unique( array_filter( array_map( 'absint', array_filter( (array) $ids, 'is_scalar' ) ) ) ) ), 0, $limit );
    }

    static function get_rows( $ids, $keys ){
        cache_users( $ids );
        update_meta_cache( 'user', $ids );

        $orders = in_array( 'orders', $keys, true ) ? self::count_orders( $ids ) : array();
        $rows = array();

        foreach( $ids as $id ){
            $user = get_userdata( $id );

            if( $user )
                $rows[] = self::get_row( $user, $keys, $orders );
        }

        return $rows;
    }

    static function get_row( $user, $keys, $orders ){
        $row = array( 'id' => $user->ID, 'edit' => get_edit_user_link( $user->ID ), 'locked' => !current_user_can( 'edit_user', $user->ID ), 'fixed' => array(), 'values' => array() );

        foreach( $keys as $key ){
            $value = $key === 'orders' ? (string) ( isset( $orders[ $user->ID ] ) ? $orders[ $user->ID ] : 0 ) : self::read( $user, $key );

            if( $value === null ){
                $row['fixed'][] = $key;
                $value = self::describe( $user->ID, $key );
            }

            $row['values'][ $key ] = $value;
        }

        if( !current_user_can( 'promote_user', $user->ID ) )
            $row['fixed'][] = 'role';

        return $row;
    }

    static function read( $user, $key ){
        switch( $key ){
            case 'id':
                return (string) $user->ID;

            case 'role':
                return implode( ',', array_diff( $user->roles, ACUI_Manage::get_forum_roles() ) );

            case 'registered':
                return get_date_from_gmt( $user->user_registered, 'Y-m-d' );

            case 'last_activity':
                $activity = ACUI_Manage::get_last_activity( $user->ID );
                return $activity ? wp_date( 'Y-m-d', $activity ) : '';

            case 'user_login':
            case 'user_email':
            case 'user_nicename':
                return (string) $user->data->$key;

            case 'user_url':
            case 'display_name':
                return str_replace( '&amp;', '&', (string) $user->data->$key );
        }

        $values = get_user_meta( $user->ID, self::meta_key( $key ), false );

        if( count( $values ) > 1 )
            return null;

        if( empty( $values ) )
            return '';

        if( !is_scalar( $values[0] ) || is_bool( $values[0] ) )
            return null;

        return in_array( $key, array( 'first_name', 'last_name', 'nickname', 'description' ), true ) ? str_replace( '&amp;', '&', (string) $values[0] ) : (string) $values[0];
    }

    static function describe( $id, $key ){
        $text = wp_json_encode( get_user_meta( $id, self::meta_key( $key ), false ) );

        return function_exists( 'mb_substr' ) ? mb_substr( (string) $text, 0, 200, 'UTF-8' ) : '';
    }

    static function meta_key( $key ){
        return strpos( $key, self::CUSTOM ) === 0 ? substr( $key, strlen( self::CUSTOM ) ) : $key;
    }

    static function get_orders_queries( $ids = null ){
        global $wpdb;

        $list = $ids === null ? '' : implode( ',', array_merge( array( 0 ), array_map( 'absint', $ids ) ) );
        $posts = $ids === null ? "pm.meta_value REGEXP '^[1-9][0-9]*$'" : "pm.meta_value IN ( '" . str_replace( ',', "','", $list ) . "' )";
        $table = $ids === null ? 'customer_id > 0' : "customer_id IN ( $list )";
        $queries = array( "SELECT CAST( pm.meta_value AS UNSIGNED ) AS id, COUNT(*) AS total FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = '_customer_user' AND $posts AND p.post_type = 'shop_order' AND p.post_status NOT IN ( 'trash', 'auto-draft', 'wc-checkout-draft' ) GROUP BY CAST( pm.meta_value AS UNSIGNED )" );

        if( ACUI_Manage::has_orders_table() )
            $queries[] = "SELECT customer_id AS id, COUNT(*) AS total FROM {$wpdb->prefix}wc_orders WHERE $table AND type = 'shop_order' AND status NOT IN ( 'trash', 'auto-draft', 'wc-checkout-draft' ) GROUP BY customer_id";

        return $queries;
    }

    static function count_orders( $ids ){
        global $wpdb;

        $counts = array();

        foreach( self::get_orders_queries( $ids ) as $query ){
            foreach( (array) $wpdb->get_results( $query ) as $result )
                $counts[ (int) $result->id ] = max( isset( $counts[ (int) $result->id ] ) ? $counts[ (int) $result->id ] : 0, (int) $result->total );
        }

        return $counts;
    }

    static function save( $id, $changes, $keys ){
        $result = array( 'id' => $id, 'saved' => array(), 'changed' => array(), 'errors' => array(), 'conflicts' => array() );
        $user = get_userdata( $id );

        if( !$user || !current_user_can( 'edit_user', $id ) ){
            $result['errors'] = array_fill_keys( array_keys( $changes ), __( 'You are not allowed to edit this user.', 'import-users-from-csv-with-meta' ) );

            return $result;
        }

        $writes = array();
        $changes = self::countries_first( $changes );

        foreach( $changes as $key => $change ){
            $current = self::read( $user, $key );
            $value = $current === null ? null : self::sanitize( $key, $change['v'] );

            if( $current === null )
                $result['errors'][ $key ] = __( 'This field has more than one value and cannot be edited here.', 'import-users-from-csv-with-meta' );
            elseif( strpos( $key, self::CUSTOM ) === 0 && ACUIHelper()->is_forbidden_meta_key( self::meta_key( $key ), $id ) )
                $result['errors'][ $key ] = __( 'This field cannot be edited here.', 'import-users-from-csv-with-meta' );
            elseif( is_wp_error( $value ) )
                $result['errors'][ $key ] = $value->get_error_message();
            elseif( $key === 'role' && !current_user_can( 'promote_user', $id ) )
                $result['errors'][ $key ] = __( 'You are not allowed to change the role of this user.', 'import-users-from-csv-with-meta' );
            elseif( $current !== $value && is_wp_error( $valid = self::check_state_change( $user, $key, $value, $writes ) ) )
                $result['errors'][ $key ] = $valid->get_error_message();
            elseif( $current === $value )
                $result['saved'][] = $key;
            elseif( $current !== $change['o'] )
                $result['conflicts'][ $key ] = $current;
            else
                $writes[ $key ] = $value;
        }

        $requested = array_keys( $writes );
        $writes += self::invalid_states( $user, $writes );

        if( !empty( $writes ) ){
            ACUIHelper()->maybe_disable_wordpress_core_emails();

            try{
                foreach( self::write( $user, $writes ) as $key => $message )
                    $result['errors'][ $key ] = $message;
            }
            finally{
                ACUIHelper()->maybe_enable_wordpress_core_emails();
            }

            $result['changed'] = array_values( array_diff( $requested, array_keys( $result['errors'] ) ) );
            $result['saved'] = array_merge( $result['saved'], $result['changed'] );
            clean_user_cache( $id );

            if( $result['changed'] )
                do_action( 'acui_manage_user_saved', $id, array_intersect_key( $writes, array_flip( $result['changed'] ) ) );
        }

        $rows = self::get_rows( array( $id ), $keys );
        $result['row'] = $rows ? $rows[0] : null;

        return $result;
    }

    static function countries_first( $changes ){
        $countries = array();

        foreach( $changes as $key => $change ){
            if( substr( $key, -8 ) === '_country' )
                $countries[ $key ] = $change;
        }

        return $countries + $changes;
    }

    static function get_state_columns(){
        return ACUI_Manage::has_woocommerce() ? array( self::CUSTOM . 'billing_state' => self::CUSTOM . 'billing_country', self::CUSTOM . 'shipping_state' => self::CUSTOM . 'shipping_country' ) : array();
    }

    static function check_state_change( $user, $key, $value, $writes ){
        $columns = self::get_state_columns();

        if( !isset( $columns[ $key ] ) )
            return true;

        return self::check_state( isset( $writes[ $columns[ $key ] ] ) ? $writes[ $columns[ $key ] ] : (string) self::read( $user, $columns[ $key ] ), $value );
    }

    static function invalid_states( $user, $writes ){
        $invalid = array();

        foreach( self::get_state_columns() as $state => $country ){
            if( isset( $writes[ $country ] ) && !isset( $writes[ $state ] ) && is_wp_error( self::check_state( $writes[ $country ], (string) self::read( $user, $state ) ) ) )
                $invalid[ $state ] = '';
        }

        return $invalid;
    }

    static function sanitize( $key, $value ){
        $column = self::get_column( $key );
        $value = wp_check_invalid_utf8( (string) $value );

        if( !$column || !empty( $column['readonly'] ) )
            return new WP_Error( 'acui_manage_readonly', __( 'This field cannot be edited here.', 'import-users-from-csv-with-meta' ) );

        if( !empty( $column['required'] ) && trim( $value ) === '' )
            return new WP_Error( 'acui_manage_required', __( 'This field cannot be empty.', 'import-users-from-csv-with-meta' ) );

        if( $key === 'role' )
            return in_array( $value, wp_list_pluck( self::role_options(), 0 ), true ) ? $value : new WP_Error( 'acui_manage_role', __( 'This role does not exist or you are not allowed to manage it.', 'import-users-from-csv-with-meta' ) );

        if( $key === 'user_email' )
            return is_email( $value ) ? $value : new WP_Error( 'acui_manage_email', __( 'The email is not valid.', 'import-users-from-csv-with-meta' ) );

        if( $key !== 'role' && isset( $column['options'] ) )
            return in_array( $value, wp_list_pluck( $column['options'], 0 ), true ) ? $value : new WP_Error( 'acui_manage_option', __( 'This value is not one of the options allowed for this field.', 'import-users-from-csv-with-meta' ) );

        if( $key === self::CUSTOM . 'billing_email' && $value !== '' && !is_email( $value ) )
            return new WP_Error( 'acui_manage_email', __( 'The email is not valid.', 'import-users-from-csv-with-meta' ) );

        if( $key === 'user_url' )
            return esc_url_raw( $value );

        if( is_serialized( $value ) )
            return new WP_Error( 'acui_manage_value', __( 'The value is not valid.', 'import-users-from-csv-with-meta' ) );

        if( strpos( $value, '<' ) !== false && !current_user_can( 'unfiltered_html' ) )
            $value = wp_strip_all_tags( $value );

        return $value;
    }

    static function write( $user, $writes ){
        $errors = array();
        $data = array_intersect_key( $writes, array_flip( array( 'user_email', 'user_url', 'display_name', 'first_name', 'last_name', 'nickname', 'description' ) ) );

        foreach( $writes as $key => $value ){
            if( isset( $data[ $key ] ) || $key === 'role' )
                continue;

            update_user_meta( $user->ID, wp_slash( self::meta_key( $key ) ), wp_slash( $value ) );
        }

        if( isset( $data['user_email'] ) ){
            $owner = email_exists( $data['user_email'] );

            if( $owner && (int) $owner !== $user->ID ){
                $errors['user_email'] = __( 'Another user has this email.', 'import-users-from-csv-with-meta' );
                unset( $data['user_email'] );
            }
        }

        $updated = wp_update_user( wp_slash( array_merge( array( 'ID' => $user->ID ), $data ) ) );

        if( is_wp_error( $updated ) ){
            foreach( array_keys( $data ) as $key )
                $errors[ $key ] = wp_strip_all_tags( $updated->get_error_message() );
        }

        if( isset( $writes['role'] ) ){
            $fresh = new WP_User( $user->ID );
            $forum_roles = array_intersect( $fresh->roles, ACUI_Manage::get_forum_roles() );
            $fresh->set_role( $writes['role'] );

            foreach( $forum_roles as $role )
                $fresh->add_role( $role );
        }

        return $errors;
    }

    static function get_layout(){
        $layout = get_user_meta( get_current_user_id(), self::LAYOUT_META, true );

        return is_array( $layout ) ? $layout : null;
    }

    static function save_layout( $layout ){
        $layout = is_array( $layout ) ? $layout : array();
        $columns = self::sanitize_keys( isset( $layout['columns'] ) ? $layout['columns'] : array() );
        $widths = array();

        foreach( isset( $layout['widths'] ) ? (array) $layout['widths'] : array() as $key => $width ){
            if( in_array( (string) $key, $columns, true ) && is_numeric( $width ) )
                $widths[ $key ] = min( 900, max( 50, (int) $width ) );
        }

        update_user_meta( get_current_user_id(), self::LAYOUT_META, wp_slash( array(
            'columns' => $columns,
            'widths' => $widths,
            'sort' => ( isset( $layout['sort'] ) && is_string( $layout['sort'] ) ) ? sanitize_key( $layout['sort'] ) : 'id',
            'order' => ( isset( $layout['order'] ) && $layout['order'] === 'asc' ) ? 'asc' : 'desc',
        ) ) );
    }
}
