<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class ACUI_Manage{
    const NONCE = 'acui_manage';
    const LOGIN_META = 'acui_last_login';
    const LOGIN_OPTION = 'acui_record_last_login';

    function hooks(){
        add_action( 'wp_ajax_acui_manage_index', array( $this, 'ajax_index' ) );
        add_action( 'wp_ajax_acui_manage_rows', array( $this, 'ajax_rows' ) );
        add_action( 'wp_ajax_acui_manage_save', array( $this, 'ajax_save' ) );
        add_action( 'wp_ajax_acui_manage_layout', array( $this, 'ajax_layout' ) );
        add_action( 'wp_ajax_acui_manage_prepare', array( $this, 'ajax_prepare' ) );
        add_action( 'wp_ajax_acui_manage_step', array( $this, 'ajax_step' ) );
        add_action( 'wp_ajax_acui_manage_record_login', array( $this, 'ajax_record_login' ) );
        add_action( 'admin_post_acui_manage_download', array( $this, 'download' ) );
    }

    static function current_user_can_manage(){
        return current_user_can( 'list_users' ) && current_user_can( apply_filters( 'acui_export_capability', 'edit_users' ) ) && ( current_user_can( 'delete_users' ) || current_user_can( 'promote_users' ) );
    }

    static function enqueue(){
        $url = plugin_dir_url( dirname( __FILE__ ) );
        $path = plugin_dir_path( dirname( __FILE__ ) );
        $format = (string) get_option( 'date_format' );
        $columns = array();

        foreach( ACUI_Users_Sheet::get_columns() as $key => $column )
            $columns[] = array( 'key' => (string) $key ) + $column;

        wp_enqueue_style( 'acui_manage_css', $url . 'assets/manage.css', array( 'dashicons' ), filemtime( $path . 'assets/manage.css' ) );
        wp_enqueue_script( 'acui_manage_js', $url . 'assets/manage.js', array( 'wp-i18n' ), filemtime( $path . 'assets/manage.js' ), true );
        wp_set_script_translations( 'acui_manage_js', 'import-users-from-csv-with-meta' );
        wp_add_inline_script( 'acui_manage_js', 'window.acuiManage = ' . wp_json_encode( array(
            'ajaxurl' => admin_url( 'admin-ajax.php' ),
            'nonce' => wp_create_nonce( self::NONCE ),
            'columns' => $columns,
            'defaults' => ACUI_Users_Sheet::get_default_columns(),
            'layout' => ACUI_Users_Sheet::get_layout(),
            'states' => (object) ACUI_Users_Sheet::get_states(),
            'formats' => ACUI_Batch_Exporter::get_formats(),
            'canDelete' => current_user_can( 'delete_users' ),
            'multisite' => is_multisite(),
            'subscriptions' => class_exists( 'WC_Subscriptions' ),
            'dayFirst' => strcspn( $format, 'djDl' ) < strcspn( $format, 'mnMF' ),
        ), JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
    }

    static function record_login( $user_login, $user = null ){
        if( get_option( self::LOGIN_OPTION ) !== 'yes' )
            return;

        if( !$user instanceof WP_User )
            $user = get_user_by( 'login', $user_login );

        if( $user )
            update_user_meta( $user->ID, self::LOGIN_META, time() );
    }

    static function get_last_activity( $user_id ){
        return max( (int) get_user_meta( $user_id, self::LOGIN_META, true ), (int) get_user_meta( $user_id, 'wc_last_active', true ) );
    }

    static function has_woocommerce(){
        return class_exists( 'WooCommerce' );
    }

    static function prepare_date( $date, $end_of_day = false ){
        $date = is_string( $date ) ? trim( $date ) : '';

        if( !preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date, $matches ) || !checkdate( (int) $matches[2], (int) $matches[3], (int) $matches[1] ) )
            return '';

        return get_gmt_from_date( $date . ( $end_of_day ? ' 23:59:59' : ' 00:00:00' ) );
    }

    static function sanitize_filters( $data ){
        $text = function( $key ) use ( $data ){
            return ( isset( $data[ $key ] ) && is_scalar( $data[ $key ] ) ) ? trim( sanitize_text_field( (string) $data[ $key ] ) ) : '';
        };

        $compare = $text( 'meta_compare' );
        $filters = array(
            'role' => $text( 'role' ),
            'search' => $text( 'search' ),
            'from' => $text( 'from' ),
            'to' => $text( 'to' ),
            'inactive' => $text( 'inactive' ),
            'meta_key' => $text( 'meta_key' ),
            'meta_compare' => in_array( $compare, array( 'is', 'is_not', 'contains', 'empty', 'not_empty' ), true ) ? $compare : 'is',
            'meta_value' => $text( 'meta_value' ),
            'no_orders' => $text( 'no_orders' ) === 'yes' && self::has_woocommerce(),
            'no_content' => $text( 'no_content' ) === 'yes',
            'no_comments' => $text( 'no_comments' ) === 'yes',
            'imported' => $text( 'imported' ) === 'yes',
        );

        if( $filters['role'] !== '' && $filters['role'] !== 'no_role' && !array_key_exists( $filters['role'], ACUI_Helper::get_editable_roles( false ) ) )
            return new WP_Error( 'acui_manage_role', __( 'This role does not exist or you are not allowed to manage it.', 'import-users-from-csv-with-meta' ) );

        foreach( array( 'from', 'to', 'inactive' ) as $key ){
            if( $filters[ $key ] !== '' && self::prepare_date( $filters[ $key ] ) === '' )
                return new WP_Error( 'acui_manage_date', __( 'One of the dates is not valid.', 'import-users-from-csv-with-meta' ) );
        }

        return $filters;
    }

    static function get_forum_roles(){
        if( !function_exists( 'bbp_get_dynamic_roles' ) )
            return array();

        return array_map( 'strval', array_keys( bbp_get_dynamic_roles() ) );
    }

    static function get_protected_roles(){
        $visible = array_diff( self::get_forum_roles(), current_user_can( 'manage_options' ) || !function_exists( 'bbp_get_keymaster_role' ) ? array() : array( bbp_get_keymaster_role() ) );
        $not_editable = array_diff( array_keys( wp_roles()->roles ), array_keys( ACUI_Helper::get_editable_roles( false ) ), $visible );

        return array_unique( array_merge( array( 'administrator' ), (array) apply_filters( 'acui_protected_roles', array( 'administrator' ) ), $not_editable ) );
    }

    static function get_protected_ids(){
        $ids = array( get_current_user_id() );

        if( is_multisite() ){
            foreach( get_super_admins() as $login ){
                $user = get_user_by( 'login', $login );

                if( $user )
                    $ids[] = $user->ID;
            }
        }

        return array_filter( array_map( 'absint', (array) apply_filters( 'acui_manage_protected_users', $ids ) ) );
    }

    static function find( $filters, $include = null, $sort = 'id', $order = 'asc' ){
        global $wpdb;

        $where = array();
        $role_like = function( $role ) use ( $wpdb ){
            return '%' . $wpdb->esc_like( '"' . $role . '"' ) . '%';
        };
        $meta_exists = function( $key, $condition = '' ) use ( $wpdb ){
            return $wpdb->prepare( "EXISTS ( SELECT 1 FROM {$wpdb->usermeta} m WHERE m.user_id = u.ID AND m.meta_key = %s", $key ) . $condition . ' )';
        };

        foreach( self::get_protected_roles() as $role )
            $where[] = $wpdb->prepare( '( cap.meta_value IS NULL OR cap.meta_value NOT LIKE %s )', $role_like( $role ) );

        $where[] = 'u.ID NOT IN ( ' . implode( ',', array_merge( array( 0 ), self::get_protected_ids() ) ) . ' )';
        $where[] = 'NOT ' . $meta_exists( '_acui_exclude_from_export', " AND m.meta_value = '1'" );

        if( $include !== null )
            $where[] = 'u.ID IN ( ' . implode( ',', array_merge( array( 0 ), array_map( 'absint', $include ) ) ) . ' )';

        if( $filters['role'] === 'no_role' ){
            foreach( array_diff( array_keys( wp_roles()->roles ), self::get_forum_roles() ) as $role )
                $where[] = $wpdb->prepare( '( cap.meta_value IS NULL OR cap.meta_value NOT LIKE %s )', $role_like( $role ) );
        }
        elseif( $filters['role'] !== '' )
            $where[] = $wpdb->prepare( 'cap.meta_value LIKE %s', $role_like( $filters['role'] ) );

        if( $filters['search'] !== '' ){
            $like = '%' . $wpdb->esc_like( $filters['search'] ) . '%';
            $where[] = $wpdb->prepare( '( u.user_email LIKE %s OR u.user_login LIKE %s OR u.display_name LIKE %s )', $like, $like, $like );
        }

        if( $filters['from'] !== '' )
            $where[] = $wpdb->prepare( 'u.user_registered >= %s', self::prepare_date( $filters['from'] ) );

        if( $filters['to'] !== '' )
            $where[] = $wpdb->prepare( 'u.user_registered <= %s', self::prepare_date( $filters['to'], true ) );

        if( $filters['inactive'] !== '' ){
            $limit = (int) strtotime( self::prepare_date( $filters['inactive'] ) . ' UTC' );
            $activity = "m.user_id = u.ID AND m.meta_key IN ( '" . self::LOGIN_META . "', 'wc_last_active' ) AND m.meta_value REGEXP '^[0-9]+$'";
            $where[] = "EXISTS ( SELECT 1 FROM {$wpdb->usermeta} m WHERE $activity )";
            $where[] = "NOT EXISTS ( SELECT 1 FROM {$wpdb->usermeta} m WHERE $activity AND CAST( m.meta_value AS UNSIGNED ) >= $limit )";
        }

        if( $filters['meta_key'] !== '' ){
            $key = $filters['meta_key'];
            $equal = $wpdb->prepare( ' AND m.meta_value = %s', $filters['meta_value'] );

            switch( $filters['meta_compare'] ){
                case 'is_not':
                    $where[] = 'NOT ' . $meta_exists( $key, $equal );
                    break;

                case 'contains':
                    $where[] = $meta_exists( $key, $wpdb->prepare( ' AND m.meta_value LIKE %s', '%' . $wpdb->esc_like( $filters['meta_value'] ) . '%' ) );
                    break;

                case 'empty':
                    $where[] = 'NOT ' . $meta_exists( $key, " AND m.meta_value <> ''" );
                    break;

                case 'not_empty':
                    $where[] = $meta_exists( $key, " AND m.meta_value <> ''" );
                    break;

                default:
                    $where[] = $meta_exists( $key, $equal );
            }
        }

        if( $filters['imported'] )
            $where[] = $meta_exists( '_acui_imported', " AND m.meta_value = '1'" );

        if( $filters['no_content'] )
            $where[] = "NOT EXISTS ( SELECT 1 FROM {$wpdb->posts} p WHERE p.post_author = u.ID AND p.post_type NOT IN ( 'revision', 'customize_changeset' ) AND p.post_status <> 'auto-draft' )";

        if( $filters['no_comments'] )
            $where[] = "NOT EXISTS ( SELECT 1 FROM {$wpdb->comments} c WHERE c.user_id = u.ID )";

        if( $filters['no_orders'] )
            $where[] = self::no_orders_condition();

        $join = is_multisite() ? 'INNER JOIN' : 'LEFT JOIN';
        $sql = $wpdb->prepare( "SELECT u.ID FROM {$wpdb->users} u $join {$wpdb->usermeta} cap ON cap.user_id = u.ID AND cap.meta_key = %s", $wpdb->get_blog_prefix() . 'capabilities' );

        $sorts = array( 'id' => 'u.ID', 'user_login' => 'u.user_login', 'user_email' => 'u.user_email', 'display_name' => 'u.display_name', 'registered' => 'u.user_registered' );
        $direction = $order === 'desc' ? 'DESC' : 'ASC';

        if( self::has_woocommerce() && $sort === 'paying_customer' )
            $sorts['paying_customer'] = "EXISTS ( SELECT 1 FROM {$wpdb->usermeta} m WHERE m.user_id = u.ID AND m.meta_key = 'paying_customer' AND m.meta_value = '1' )";

        if( self::has_woocommerce() && $sort === 'orders' ){
            $totals = array( '0' );

            foreach( ACUI_Users_Sheet::get_orders_queries() as $number => $query ){
                $sql .= " LEFT JOIN ( $query ) orders_$number ON orders_$number.id = u.ID";
                $totals[] = "COALESCE( MAX( orders_$number.total ), 0 )";
            }

            $sorts['orders'] = 'GREATEST( ' . implode( ', ', $totals ) . ' )';
        }

        $sort = isset( $sorts[ $sort ] ) ? $sorts[ $sort ] : 'u.ID';

        $ids = $wpdb->get_col( $sql . ' WHERE ' . implode( ' AND ', $where ) . " GROUP BY u.ID ORDER BY $sort $direction, u.ID $direction" );

        if( $wpdb->last_error !== '' )
            return new WP_Error( 'acui_manage_query', __( 'The users could not be searched because the database returned an error.', 'import-users-from-csv-with-meta' ) );

        return array_map( 'intval', $ids );
    }

    static function has_orders_table(){
        global $wpdb;

        $table = $wpdb->prefix . 'wc_orders';

        return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table;
    }

    static function no_orders_condition(){
        global $wpdb;

        $condition = "u.ID NOT IN ( SELECT CAST( pm.meta_value AS UNSIGNED ) FROM {$wpdb->postmeta} pm WHERE pm.meta_key = '_customer_user' AND pm.meta_value REGEXP '^[1-9][0-9]*$' )";

        if( self::has_orders_table() )
            $condition .= " AND NOT EXISTS ( SELECT 1 FROM {$wpdb->prefix}wc_orders o WHERE o.customer_id = u.ID )";

        return $condition;
    }

    static function job_path( $token, $extension ){
        return ACUI_Private_Files::get_path( 'acui-manage-' . get_current_user_id() . '-' . $token . '.' . $extension );
    }

    static function get_token( $data ){
        $token = ( isset( $data['token'] ) && is_string( $data['token'] ) ) ? $data['token'] : '';

        return preg_match( '/^[a-z0-9]{32}$/', $token ) ? $token : '';
    }

    static function get_job( $token ){
        if( $token === '' || !is_readable( self::job_path( $token, 'json' ) ) )
            return false;

        $job = json_decode( (string) file_get_contents( self::job_path( $token, 'json' ) ), true );

        return ( is_array( $job ) && isset( $job['ids'], $job['filters'] ) ) ? $job : false;
    }

    static function save_job( $token, $job ){
        $path = self::job_path( $token, 'json' );
        $saved = file_put_contents( $path, wp_json_encode( $job ), LOCK_EX );
        ACUI_Private_Files::restrict_file( $path );

        return $saved !== false;
    }

    function check_request(){
        check_ajax_referer( self::NONCE, 'security' );

        if( !self::current_user_can_manage() )
            wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'import-users-from-csv-with-meta' ) ) );
    }

    static function get_data(){
        $data = json_decode( isset( $_POST['data'] ) && is_string( $_POST['data'] ) ? wp_unslash( $_POST['data'] ) : '', true );

        return ( is_array( $data ) ? $data : array() ) + array( 'filters' => array(), 'ids' => array(), 'columns' => array(), 'items' => array(), 'layout' => array(), 'sort' => 'id', 'order' => 'asc', 'batch' => '' );
    }

    static function send_if_error( $result ){
        if( is_wp_error( $result ) )
            wp_send_json_error( array( 'message' => $result->get_error_message() ) );
    }

    static function no_filters(){
        return self::sanitize_filters( array() );
    }

    function ajax_index(){
        $this->check_request();

        $data = self::get_data();
        $filters = self::sanitize_filters( (array) $data['filters'] );
        self::send_if_error( $filters );

        $ids = self::find( $filters, null, is_string( $data['sort'] ) ? $data['sort'] : 'id', $data['order'] === 'desc' ? 'desc' : 'asc' );
        self::send_if_error( $ids );

        wp_send_json_success( $ids );
    }

    function ajax_rows(){
        $this->check_request();

        $data = self::get_data();
        $ids = self::find( self::no_filters(), ACUI_Users_Sheet::sanitize_ids( $data['ids'], 200 ) );
        self::send_if_error( $ids );

        wp_send_json_success( ACUI_Users_Sheet::get_rows( $ids, ACUI_Users_Sheet::sanitize_keys( $data['columns'] ) ) );
    }

    function ajax_save(){
        $this->check_request();

        $data = self::get_data();
        $keys = ACUI_Users_Sheet::sanitize_keys( $data['columns'] );
        $items = array();

        foreach( array_slice( (array) $data['items'], 0, 50 ) as $item ){
            if( !is_array( $item ) || empty( $item['id'] ) || empty( $item['changes'] ) || !is_array( $item['changes'] ) )
                continue;

            $changes = array();

            foreach( $item['changes'] as $key => $change ){
                if( ACUI_Users_Sheet::get_column( (string) $key ) && isset( $change['v'], $change['o'] ) && is_string( $change['v'] ) && is_string( $change['o'] ) )
                    $changes[ (string) $key ] = array( 'v' => $change['v'], 'o' => $change['o'] );
            }

            if( $changes )
                $items[ absint( $item['id'] ) ] = $changes;
        }

        $allowed = self::find( self::no_filters(), array_keys( $items ) );
        self::send_if_error( $allowed );

        $results = array();
        $fields = array();
        $updated = 0;

        foreach( $items as $id => $changes ){
            if( !in_array( $id, $allowed, true ) ){
                $results[] = array( 'id' => $id, 'saved' => array(), 'changed' => array(), 'errors' => array_fill_keys( array_keys( $changes ), __( 'You are not allowed to edit this user.', 'import-users-from-csv-with-meta' ) ), 'conflicts' => (object) array(), 'row' => null );
                continue;
            }

            $result = ACUI_Users_Sheet::save( $id, $changes, $keys );
            $fields = array_merge( $fields, $result['changed'] );
            $updated += $result['changed'] ? 1 : 0;
            $result['errors'] = (object) $result['errors'];
            $result['conflicts'] = (object) $result['conflicts'];
            $results[] = $result;
        }

        if( $updated )
            self::add_edit_to_history( self::get_token( array( 'token' => $data['batch'] ) ), $updated, $fields );

        wp_send_json_success( $results );
    }

    static function add_edit_to_history( $batch, $updated, $fields ){
        $label = __( 'Fields', 'import-users-from-csv-with-meta' );
        $names = array();

        foreach( array_unique( $fields ) as $field ){
            $column = ACUI_Users_Sheet::get_column( $field );
            $names[] = $column['label'];
        }

        $previous = $batch === '' ? false : ACUI_History::take( $batch );

        if( $previous ){
            $updated += (int) $previous['updated'];
            $names = array_unique( array_merge( explode( ', ', $previous['details'][ $label ] ), $names ) );
        }

        ACUI_History::add( array( 'type' => 'manage', 'source' => 'manual', 'updated' => $updated, 'batch' => $batch, 'details' => array( $label => implode( ', ', $names ) ) ) );
    }

    function ajax_layout(){
        $this->check_request();

        $data = self::get_data();
        ACUI_Users_Sheet::save_layout( $data['layout'] );

        wp_send_json_success();
    }

    function ajax_prepare(){
        $this->check_request();

        $data = self::get_data();
        $filters = self::sanitize_filters( (array) $data['filters'] );
        self::send_if_error( $filters );

        $wanted = ACUI_Users_Sheet::sanitize_ids( $data['ids'], PHP_INT_MAX );
        $found = self::find( $filters );
        self::send_if_error( $found );
        $ids = array_values( array_intersect( $found, $wanted ) );

        if( empty( $ids ) )
            wp_send_json_error( array( 'message' => __( 'These users no longer match the filters. Load the table again.', 'import-users-from-csv-with-meta' ) ) );

        $token = ACUI_Private_Files::random_token();

        if( !self::save_job( $token, array( 'ids' => $ids, 'filters' => $filters, 'backup_page' => 0, 'downloaded' => false, 'operation' => '', 'cursor' => 0, 'done' => 0, 'skipped' => 0 ) ) )
            wp_send_json_error( array( 'message' => ACUI_Private_Files::save_error( self::job_path( $token, 'json' ) ) ) );

        wp_send_json_success( array( 'token' => $token, 'total' => count( $ids ) ) );
    }

    function ajax_step(){
        $this->check_request();

        $token = self::get_token( $_POST );
        $job = self::get_job( $token );

        if( !$job )
            wp_send_json_error( array( 'message' => __( 'This operation has expired. Start it again.', 'import-users-from-csv-with-meta' ) ) );

        $operation = isset( $_POST['operation'] ) ? sanitize_key( $_POST['operation'] ) : '';

        if( $operation === 'backup' )
            $this->step_backup( $token, $job );

        if( $operation === 'delete' )
            $this->step_delete( $token, $job );

        wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'import-users-from-csv-with-meta' ) ) );
    }

    function step_backup( $token, $job ){
        if( $job['operation'] !== '' )
            wp_send_json_error( array( 'message' => __( 'This operation has expired. Start it again.', 'import-users-from-csv-with-meta' ) ) );

        $page = isset( $_POST['restart'] ) ? 1 : $job['backup_page'] + 1;

        $exporter = new ACUI_Batch_Exporter();
        $exporter->set_limit( 200 );
        $exporter->set_path( self::job_path( $token, 'csv' ) );
        $exporter->set_users( $job['ids'] );
        $exporter->set_orderby( 'ID' );
        $exporter->set_order( 'ASC' );
        $exporter->set_for_migration( true );
        $exporter->fill_total_rows( true );
        $exporter->set_page( $page );

        if( $exporter->get_total_rows() < count( $job['ids'] ) )
            wp_send_json_error( array( 'message' => __( 'Some of these users no longer exist. Load the table again.', 'import-users-from-csv-with-meta' ) ) );

        if( $page === 1 && file_exists( self::job_path( $token, 'csv' ) . '.headers' ) )
            @unlink( self::job_path( $token, 'csv' ) . '.headers' );

        $exporter->load_columns();
        $exporter->generate_file();

        $job['backup_page'] = $page;
        $job['downloaded'] = false;
        self::save_job( $token, $job );

        $done = $exporter->get_percent_complete() >= 100;

        wp_send_json_success( array(
            'done' => $done,
            'percentage' => min( 100, (int) $exporter->get_percent_complete() ),
            'download' => $done ? add_query_arg( array( 'action' => 'acui_manage_download', 'token' => $token, 'nonce' => wp_create_nonce( self::NONCE ) ), admin_url( 'admin-post.php' ) ) : '',
        ) );
    }

    function download(){
        $token = self::get_token( $_GET );
        $job = self::get_job( $token );
        $path = $token === '' ? '' : self::job_path( $token, 'csv' );

        if( !isset( $_GET['nonce'] ) || !is_string( $_GET['nonce'] ) || !wp_verify_nonce( $_GET['nonce'], self::NONCE ) || !self::current_user_can_manage() || !$job || !is_readable( $path ) || !is_readable( $path . '.headers' ) )
            wp_die( esc_html__( 'The file is no longer available. Download it again from the table.', 'import-users-from-csv-with-meta' ) );

        $exporter = new ACUI_Batch_Exporter();
        $exporter->set_path( $path );
        $exporter->set_format( ( isset( $_GET['format'] ) && is_string( $_GET['format'] ) ) ? wp_unslash( $_GET['format'] ) : 'csv' );
        $file = $exporter->build_export_file();

        if( $file === false )
            wp_die( esc_html__( 'The file is no longer available. Download it again from the table.', 'import-users-from-csv-with-meta' ) );

        $job['downloaded'] = true;
        self::save_job( $token, $job );

        $exporter->send_headers( $file['mime'], 'users-backup-' . wp_date( 'Y-m-d-His' ) . '.' . $file['extension'] );

        while( ob_get_level() )
            ob_end_clean();

        header( 'Content-Length: ' . filesize( $file['path'] ) );
        readfile( $file['path'] );

        foreach( $file['temp_files'] as $temp_file )
            @unlink( $temp_file );

        exit;
    }

    function step_delete( $token, $job ){
        if( !current_user_can( 'delete_users' ) )
            wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'import-users-from-csv-with-meta' ) ) );

        if( $job['operation'] === '' ){
            $target = $this->check_delete( $job );
            self::send_if_error( $target );

            $job['operation'] = 'delete';
            $job['target'] = $target;
        }

        require_once ABSPATH . 'wp-admin/includes/user.php';

        $start = microtime( true );
        $total = count( $job['ids'] );

        do{
            $chunk = array_slice( $job['ids'], $job['cursor'], 20 );
            $valid = self::find( $job['filters'], $chunk );

            if( is_wp_error( $valid ) )
                wp_send_json_error( array( 'message' => $valid->get_error_message() ) );

            foreach( $chunk as $id ){
                if( in_array( $id, $valid, true ) && current_user_can( 'delete_user', $id ) && wp_delete_user( $id, $job['target'] ? (int) $job['target'] : null ) )
                    $job['done']++;
                else
                    $job['skipped']++;

                $job['cursor']++;
            }

            if( !self::save_job( $token, $job ) )
                wp_send_json_error( array( 'message' => ACUI_Private_Files::save_error( self::job_path( $token, 'json' ) ) ) );
        } while( $job['cursor'] < $total && microtime( true ) - $start < 8 );

        if( $job['cursor'] < $total )
            wp_send_json_success( array( 'done' => false, 'percentage' => (int) floor( $job['cursor'] * 100 / $total ) ) );

        self::add_to_history( $job );

        foreach( array( 'json', 'csv', 'csv.headers' ) as $extension ){
            if( file_exists( self::job_path( $token, $extension ) ) )
                wp_delete_file( self::job_path( $token, $extension ) );
        }

        $message = sprintf( _n( '%s user deleted.', '%s users deleted.', $job['done'], 'import-users-from-csv-with-meta' ), number_format_i18n( $job['done'] ) );

        if( $job['skipped'] )
            $message .= ' ' . sprintf( _n( '%s user was skipped because it no longer matches the filters or you are not allowed to delete it.', '%s users were skipped because they no longer match the filters or you are not allowed to delete them.', $job['skipped'], 'import-users-from-csv-with-meta' ), number_format_i18n( $job['skipped'] ) );

        wp_send_json_success( array( 'done' => true, 'percentage' => 100, 'message' => $message ) );
    }

    function check_delete( $job ){
        if( !isset( $_POST['confirm'] ) || !is_string( $_POST['confirm'] ) || trim( $_POST['confirm'] ) !== (string) count( $job['ids'] ) )
            return new WP_Error( 'acui_manage_confirm', __( 'The number does not match the number of users found.', 'import-users-from-csv-with-meta' ) );

        $content = isset( $_POST['content'] ) ? sanitize_key( $_POST['content'] ) : '';

        if( $content === 'delete' )
            return 0;

        return $content === 'reassign' ? get_current_user_id() : new WP_Error( 'acui_manage_content', __( 'Choose what to do with the content of these users.', 'import-users-from-csv-with-meta' ) );
    }

    static function add_to_history( $job ){
        $details = array();
        $labels = array(
            'role' => __( 'Role', 'import-users-from-csv-with-meta' ),
            'search' => __( 'Email, username or name contains', 'import-users-from-csv-with-meta' ),
            'from' => __( 'Registered from', 'import-users-from-csv-with-meta' ),
            'to' => __( 'Registered until', 'import-users-from-csv-with-meta' ),
            'inactive' => __( 'Last activity before', 'import-users-from-csv-with-meta' ),
            'meta_key' => __( 'Custom field', 'import-users-from-csv-with-meta' ),
            'no_orders' => __( 'Without orders', 'import-users-from-csv-with-meta' ),
            'no_content' => __( 'Without posts or other content', 'import-users-from-csv-with-meta' ),
            'no_comments' => __( 'Without comments', 'import-users-from-csv-with-meta' ),
            'imported' => __( 'Created by an import', 'import-users-from-csv-with-meta' ),
        );

        foreach( $labels as $key => $label ){
            $value = $job['filters'][ $key ];

            if( $value === '' || $value === false )
                continue;

            if( $key === 'meta_key' )
                $value .= ' ' . $job['filters']['meta_compare'] . ' ' . $job['filters']['meta_value'];

            $details[ $label ] = $value === true ? __( 'Yes', 'import-users-from-csv-with-meta' ) : $value;
        }

        $details[ __( 'Copy downloaded', 'import-users-from-csv-with-meta' ) ] = empty( $job['downloaded'] ) ? __( 'No', 'import-users-from-csv-with-meta' ) : __( 'Yes', 'import-users-from-csv-with-meta' );

        ACUI_History::add( array(
            'type' => 'manage',
            'source' => 'manual',
            'deleted' => $job['done'],
            'ignored' => $job['skipped'],
            'details' => $details,
        ) );
    }

    function ajax_record_login(){
        $this->check_request();

        if( !current_user_can( 'manage_options' ) )
            wp_send_json_error();

        update_option( self::LOGIN_OPTION, ( isset( $_POST['enabled'] ) && $_POST['enabled'] === 'yes' ) ? 'yes' : 'no', false );
        wp_send_json_success();
    }

    static function admin_gui(){
        if( !self::current_user_can_manage() )
            wp_die( esc_html__( 'You are not allowed to see this content.', 'import-users-from-csv-with-meta' ) );

        ACUI_Whats_New::mark_opened();

        $roles = array_diff_key( ACUI_Helper::get_editable_roles( false ), array_flip( self::get_protected_roles() ) );
        $checks = array(
            'no_content' => __( 'Without posts or other content', 'import-users-from-csv-with-meta' ),
            'no_comments' => __( 'Without comments', 'import-users-from-csv-with-meta' ),
            'imported' => __( 'Created by an import of this plugin', 'import-users-from-csv-with-meta' ),
        );

        if( self::has_woocommerce() )
            $checks = array( 'no_orders' => __( 'Without WooCommerce orders', 'import-users-from-csv-with-meta' ) ) + $checks;
        ?>
        <div class="acui-manage">
            <form id="acui_manage_filters" class="acui-manage__filters">
                <div class="acui-manage__bar">
                    <input type="search" name="search" placeholder="<?php esc_attr_e( 'Search by email, username or name', 'import-users-from-csv-with-meta' ); ?>" aria-label="<?php esc_attr_e( 'Search by email, username or name', 'import-users-from-csv-with-meta' ); ?>">
                    <select name="role" aria-label="<?php esc_attr_e( 'Role', 'import-users-from-csv-with-meta' ); ?>">
                        <option value=""><?php esc_html_e( 'All roles', 'import-users-from-csv-with-meta' ); ?></option>
                        <?php foreach( $roles as $role => $name ): ?>
                        <option value="<?php echo esc_attr( $role ); ?>"><?php echo esc_html( $name ); ?></option>
                        <?php endforeach; ?>
                        <option value="no_role"><?php esc_html_e( 'No role', 'import-users-from-csv-with-meta' ); ?></option>
                    </select>
                    <button type="button" class="button" id="acui_manage_more" aria-expanded="false" aria-controls="acui_manage_more_filters"><?php esc_html_e( 'More filters', 'import-users-from-csv-with-meta' ); ?></button>
                    <button type="reset" class="button-link" id="acui_manage_clear" hidden><?php esc_html_e( 'Clear filters', 'import-users-from-csv-with-meta' ); ?></button>
                    <span class="acui-manage__note"><?php esc_html_e( 'Administrators and your own user are never shown.', 'import-users-from-csv-with-meta' ); ?></span>
                </div>
                <div class="acui-manage__more" id="acui_manage_more_filters" hidden>
                    <div class="acui-manage__fields">
                        <label><span><?php esc_html_e( 'Registered from', 'import-users-from-csv-with-meta' ); ?></span><input type="date" name="from"></label>
                        <label><span><?php esc_html_e( 'Registered until', 'import-users-from-csv-with-meta' ); ?></span><input type="date" name="to"></label>
                        <label><span><?php esc_html_e( 'Last activity before', 'import-users-from-csv-with-meta' ); ?></span><input type="date" name="inactive"></label>
                        <fieldset>
                            <legend><?php esc_html_e( 'Custom field', 'import-users-from-csv-with-meta' ); ?></legend>
                            <input type="text" name="meta_key" list="acui_manage_keys" placeholder="billing_country" aria-label="<?php esc_attr_e( 'Name of the field', 'import-users-from-csv-with-meta' ); ?>">
                            <datalist id="acui_manage_keys"></datalist>
                            <select name="meta_compare" aria-label="<?php esc_attr_e( 'Comparison', 'import-users-from-csv-with-meta' ); ?>">
                                <option value="is"><?php esc_html_e( 'is', 'import-users-from-csv-with-meta' ); ?></option>
                                <option value="is_not"><?php esc_html_e( 'is not', 'import-users-from-csv-with-meta' ); ?></option>
                                <option value="contains"><?php esc_html_e( 'contains', 'import-users-from-csv-with-meta' ); ?></option>
                                <option value="empty"><?php esc_html_e( 'is empty', 'import-users-from-csv-with-meta' ); ?></option>
                                <option value="not_empty"><?php esc_html_e( 'is not empty', 'import-users-from-csv-with-meta' ); ?></option>
                            </select>
                            <input type="text" name="meta_value" aria-label="<?php esc_attr_e( 'Value', 'import-users-from-csv-with-meta' ); ?>">
                        </fieldset>
                    </div>
                    <div class="acui-manage__checks">
                        <?php foreach( $checks as $name => $label ): ?>
                        <label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>" value="yes"> <?php echo esc_html( $label ); ?></label>
                        <?php endforeach; ?>
                    </div>
                    <p class="description"><?php echo esc_html( self::has_woocommerce() ? __( 'WordPress does not save when users log in. "Last activity" uses the last visit saved by WooCommerce and the logins recorded with the option below. Users without any recorded activity are not included in that filter.', 'import-users-from-csv-with-meta' ) : __( 'WordPress does not save when users log in. "Last activity" uses the logins recorded with the option below. Users without any recorded login are not included in that filter.', 'import-users-from-csv-with-meta' ) ); ?></p>
                    <?php if( current_user_can( 'manage_options' ) ): ?>
                    <p><label><input type="checkbox" id="acui_record_last_login" <?php checked( get_option( self::LOGIN_OPTION ), 'yes' ); ?>> <?php esc_html_e( 'Record the date of the last login of each user from now on', 'import-users-from-csv-with-meta' ); ?></label></p>
                    <?php endif; ?>
                </div>
            </form>
            <div id="acui_sheet"></div>
        </div>
        <?php
    }
}

$acui_manage = new ACUI_Manage();
$acui_manage->hooks();
