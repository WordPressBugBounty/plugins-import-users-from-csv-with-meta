<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class ACUI_Examples{
    const HIDDEN_META = 'acui_examples_hidden';

    function hooks(){
        add_action( 'admin_post_acui_example', array( $this, 'download' ) );
        add_action( 'wp_ajax_acui_examples_visibility', array( $this, 'ajax_visibility' ) );
    }

    static function allow_import(){
        return (bool) apply_filters( 'acui_examples_allow_import', false );
    }

    static function is_hidden(){
        return (bool) get_user_meta( get_current_user_id(), self::HIDDEN_META, true );
    }

    static function hide_after_import(){
        if( !get_user_meta( get_current_user_id(), self::HIDDEN_META, true ) )
            update_user_meta( get_current_user_id(), self::HIDDEN_META, 'imported' );
    }

    static function role( $role ){
        return ACUI_CSV_Templates::role_or_default( $role );
    }

    static function get_examples(){
        $xlsx = class_exists( 'ZipArchive' ) && class_exists( 'XMLReader' );
        $examples = array(
            'spreadsheet' => array(
                'title' => __( 'Users from a spreadsheet', 'import-users-from-csv-with-meta' ),
                'description' => __( 'Columns with any name ("Email", "First name", "Company"...) and one row with a wrong email, to see how the preview catches it.', 'import-users-from-csv-with-meta' ),
                'filename' => $xlsx ? 'example-spreadsheet-users.xlsx' : 'example-spreadsheet-users.csv',
                'tag' => $xlsx ? 'Excel (XLSX)' : 'CSV',
                'build' => array( __CLASS__, 'build_spreadsheet' ),
            ),
        );

        if( class_exists( 'WooCommerce' ) ){
            $examples['woocommerce'] = array(
                'title' => __( 'WooCommerce customers', 'import-users-from-csv-with-meta' ),
                'description' => __( 'Billing and shipping addresses, phone and company, ready for the checkout and My account.', 'import-users-from-csv-with-meta' ),
                'filename' => 'example-woocommerce-customers.csv',
                'tag' => 'WooCommerce',
                'build' => array( __CLASS__, 'build_woocommerce' ),
            );
        }

        $examples['migration'] = array(
            'title' => __( 'Move users from another WordPress', 'import-users-from-csv-with-meta' ),
            'description' => __( 'Encrypted passwords, roles, registration date and a custom field. Users keep their passwords: in this file all of them use demo1234.', 'import-users-from-csv-with-meta' ),
            'filename' => 'example-migrate-from-another-wordpress.csv',
            'build' => array( __CLASS__, 'build_migration' ),
        );

        $examples['excel'] = array(
            'title' => __( 'CSV in another language', 'import-users-from-csv-with-meta' ),
            'description' => __( 'Saved by Excel in Spanish: separated by semicolons, Windows-1252 encoding and headers like "Correo electrónico". Detected automatically.', 'import-users-from-csv-with-meta' ),
            'filename' => 'example-excel-spanish.csv',
            'build' => array( __CLASS__, 'build_excel' ),
        );

        if( self::get_users_to_update( 1 ) )
            $examples['update'] = array(
                'title' => __( 'Update existing users', 'import-users-from-csv-with-meta' ),
                'description' => __( 'Some users of this site matched by email, with a new phone number. Only the columns in the file change.', 'import-users-from-csv-with-meta' ),
                'filename' => 'example-update-existing-users.csv',
                'build' => array( __CLASS__, 'build_update' ),
                'settings' => array( 'update_existing_users' => 'yes' ),
            );

        return apply_filters( 'acui_examples', $examples );
    }

    static function get_addon_cards(){
        $cards = array();

        if( class_exists( 'SFWD_LMS' ) && !defined( 'ACUI_LD_VERSION' ) )
            $cards['learndash'] = array(
                'title' => __( 'LearnDash students', 'import-users-from-csv-with-meta' ),
                'description' => __( 'Courses, groups, progress and quiz results, with course titles instead of IDs.', 'import-users-from-csv-with-meta' ),
                'url' => ACUIHelper()->premium_url( 'learndash-addon', 'examples-learndash' ),
            );

        if( defined( 'TUTOR_VERSION' ) && !defined( 'ACUI_TUTOR_VERSION' ) )
            $cards['tutor'] = array(
                'title' => __( 'Tutor LMS students', 'import-users-from-csv-with-meta' ),
                'description' => __( 'Enrolled courses, lessons completed, quiz results and completion dates.', 'import-users-from-csv-with-meta' ),
                'url' => ACUIHelper()->premium_url( 'tutor-lms-addon', 'examples-tutor-lms' ),
            );

        if( function_exists( 'UM' ) && !defined( 'ACUI_UM_VERSION' ) )
            $cards['ultimate-member'] = array(
                'title' => __( 'Ultimate Member profiles', 'import-users-from-csv-with-meta' ),
                'description' => __( 'Profile fields, account status, profile photos and member directories.', 'import-users-from-csv-with-meta' ),
                'url' => ACUIHelper()->premium_url( 'ultimate-member-addon', 'examples-ultimate-member' ),
            );

        if( function_exists( 'bp_is_active' ) && !defined( 'ACUI_BP_VERSION' ) )
            $cards['buddypress'] = array(
                'title' => defined( 'BP_PLATFORM_VERSION' ) ? __( 'BuddyBoss members', 'import-users-from-csv-with-meta' ) : __( 'BuddyPress members', 'import-users-from-csv-with-meta' ),
                'description' => __( 'Groups with their roles, connections, profile fields with their visibility and cover images.', 'import-users-from-csv-with-meta' ),
                'url' => ACUIHelper()->premium_url( 'buddypress-addon', 'examples-buddypress' ),
            );

        return apply_filters( 'acui_example_addon_cards', $cards );
    }

    static function to_csv( $rows, $delimiter = ',' ){
        $handle = fopen( 'php://temp', 'r+' );
        $escape = ACUIHelper()->get_csv_escape();

        foreach( $rows as $row )
            fputcsv( $handle, $row, $delimiter, '"', $escape );

        rewind( $handle );
        $content = stream_get_contents( $handle );
        fclose( $handle );

        return $content;
    }

    static function build_spreadsheet(){
        $subscriber = self::role( 'subscriber' );

        return self::to_csv( array(
            array( 'Email', 'First name', 'Last name', 'Company', 'Phone', 'City', 'Country', 'Role' ),
            array( 'jane.doe@example.com', 'Jane', 'Doe', 'Acme Inc', '+1 555 0100', 'Boston', 'US', $subscriber ),
            array( 'john.smith@example.com', 'John', 'Smith', 'Acme Inc', '+1 555 0101', 'Chicago', 'US', self::role( 'author' ) ),
            array( 'maria.garcia@example.com', 'María', 'García', 'Tienda Sol', '+34 600 000 001', 'Sevilla', 'ES', $subscriber ),
            array( 'luca.rossi@example.com', 'Luca', 'Rossi', 'Rossi Srl', '+39 333 000 0002', 'Milano', 'IT', self::role( 'editor' ) ),
            array( 'anna.schmidt@example.com', 'Anna', 'Schmidt', '', '+49 151 0000003', 'Berlin', 'DE', $subscriber ),
            array( 'pierre.martin@example.com', 'Pierre', 'Martin', 'Martin SARL', '+33 6 00 00 00 04', 'Lyon', 'FR', self::role( 'contributor' ) ),
            array( 'sofia.silva@example.com', 'Sofia', 'Silva', '', '+351 910 000 005', 'Porto', 'PT', $subscriber ),
            array( 'not-an-email', 'Broken', 'Row', '', '', '', '', $subscriber ),
        ) );
    }

    static function build_woocommerce(){
        $templates = ACUI_CSV_Templates::get_templates();

        if( empty( $templates['woocommerce'] ) )
            return '';

        return self::to_csv( array_merge( array( $templates['woocommerce']['headers'] ), $templates['woocommerce']['rows'] ) );
    }

    static function build_migration(){
        $hash = wp_hash_password( 'demo1234' );

        return self::to_csv( array(
            array( 'user_login', 'user_email', 'user_pass', 'role', 'display_name', 'user_registered', 'membership_level' ),
            array( 'alice.walker', 'alice.walker@example.com', $hash, self::role( 'editor' ), 'Alice Walker', '2019-03-14 10:21:00', 'gold' ),
            array( 'bob.turner', 'bob.turner@example.com', $hash, self::role( 'author' ), 'Bob Turner', '2020-07-02 18:05:00', 'silver' ),
            array( 'carol.diaz', 'carol.diaz@example.com', $hash, self::role( 'subscriber' ), 'Carol Diaz', '2021-11-23 09:47:00', 'silver' ),
            array( 'dave.kim', 'dave.kim@example.com', $hash, self::role( 'subscriber' ), 'Dave Kim', '2023-01-08 16:30:00', 'bronze' ),
        ) );
    }

    static function build_excel(){
        $subscriber = self::role( 'subscriber' );

        $content = self::to_csv( array(
            array( 'Correo electrónico', 'Nombre', 'Apellidos', 'Teléfono', 'Población', 'Rol' ),
            array( 'lucia.martinez@example.com', 'Lucía', 'Martínez Ruiz', '600 111 222', 'Córdoba', $subscriber ),
            array( 'jose.nunez@example.com', 'José', 'Núñez Peña', '600 333 444', 'Logroño', $subscriber ),
            array( 'begona.ibanez@example.com', 'Begoña', 'Ibáñez', '600 555 666', 'Cádiz', self::role( 'author' ) ),
            array( 'inaki.zubiria@example.com', 'Iñaki', 'Zubiría', '600 777 888', 'Getxo', $subscriber ),
        ), ';' );
        $content = str_replace( "\n", "\r\n", $content );

        if( function_exists( 'mb_convert_encoding' ) )
            return mb_convert_encoding( $content, 'Windows-1252', 'UTF-8' );

        if( function_exists( 'iconv' ) )
            return iconv( 'UTF-8', 'Windows-1252//TRANSLIT', $content );

        return $content;
    }

    static function get_users_to_update( $number ){
        if( !current_user_can( 'list_users' ) )
            return array();

        return get_users( array( 'number' => $number, 'orderby' => 'ID', 'order' => 'ASC', 'role__not_in' => array( 'administrator' ), 'exclude' => array( get_current_user_id() ), 'fields' => array( 'ID', 'user_email' ) ) );
    }

    static function build_update(){
        $rows = array( array( 'Email', 'First name', 'Last name', 'Phone' ) );
        $users = self::get_users_to_update( 3 );

        foreach( $users as $i => $user ){
            if( empty( $user->user_email ) )
                continue;

            $rows[] = array( $user->user_email, get_user_meta( $user->ID, 'first_name', true ), get_user_meta( $user->ID, 'last_name', true ), '+1 555 02' . str_pad( (string) ( $i + 1 ), 2, '0', STR_PAD_LEFT ) );
        }

        return self::to_csv( $rows );
    }

    static function get_extension( $example ){
        return strtolower( pathinfo( (string) $example['filename'], PATHINFO_EXTENSION ) ) === 'xlsx' ? 'xlsx' : 'csv';
    }

    static function get_content( $id ){
        $examples = self::get_examples();

        if( !isset( $examples[ $id ] ) || !is_callable( $examples[ $id ]['build'] ) )
            return false;

        $content = call_user_func( $examples[ $id ]['build'] );

        if( !is_string( $content ) || $content === '' )
            return false;

        return self::get_extension( $examples[ $id ] ) === 'xlsx' ? ACUI_File_Formats::csv_to_xlsx( $content ) : $content;
    }

    static function write( $id ){
        $content = self::get_content( $id );

        if( $content === false )
            return new WP_Error( 'acui_example_missing', __( 'This example does not exist.', 'import-users-from-csv-with-meta' ) );

        $examples = self::get_examples();
        $path = ACUI_Private_Files::get_path( 'acui-example-' . get_current_user_id() . '-' . ACUI_Private_Files::random_token() . '.' . self::get_extension( $examples[ $id ] ) );

        if( @file_put_contents( $path, $content ) === false )
            return new WP_Error( 'acui_example_not_saved', ACUI_Private_Files::save_error( $path ) );

        return $path;
    }

    static function download_url( $id ){
        return wp_nonce_url( add_query_arg( array( 'action' => 'acui_example', 'example' => $id ), admin_url( 'admin-post.php' ) ), 'acui_example' );
    }

    function download(){
        check_admin_referer( 'acui_example' );

        if( !current_user_can( apply_filters( 'acui_capability', 'create_users' ) ) )
            wp_die( __( 'You are not allowed to see this content.', 'import-users-from-csv-with-meta' ) );

        $id = isset( $_GET['example'] ) ? sanitize_key( $_GET['example'] ) : '';
        $examples = self::get_examples();
        $content = self::get_content( $id );

        if( $content === false )
            wp_die( __( 'This example does not exist.', 'import-users-from-csv-with-meta' ) );

        nocache_headers();
        header( 'Content-Type: ' . ( self::get_extension( $examples[ $id ] ) === 'xlsx' ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' : 'text/csv' ) );
        header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $examples[ $id ]['filename'] ) . '"' );
        echo $content;
        exit;
    }

    function ajax_visibility(){
        check_ajax_referer( 'acui_examples', 'security' );

        if( !current_user_can( apply_filters( 'acui_capability', 'create_users' ) ) )
            wp_send_json_error();

        if( !empty( $_POST['hidden'] ) )
            update_user_meta( get_current_user_id(), self::HIDDEN_META, 'closed' );
        else
            delete_user_meta( get_current_user_id(), self::HIDDEN_META );

        wp_send_json_success();
    }

    static function render(){
        $examples = self::get_examples();
        $addons = self::get_addon_cards();
        $total = count( $examples ) + count( $addons );

        if( $total === 0 )
            return;

        $hidden = self::is_hidden();
        ?>
        <div class="acui-examples-row">
                <div class="acui-examples" id="acui_examples"<?php echo $hidden ? ' hidden' : ''; ?> data-nonce="<?php echo esc_attr( wp_create_nonce( 'acui_examples' ) ); ?>">
                    <button type="button" class="acui-examples__close" aria-label="<?php esc_attr_e( 'Hide examples', 'import-users-from-csv-with-meta' ); ?>"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button>
                    <h3><?php _e( 'Start with an example', 'import-users-from-csv-with-meta' ); ?></h3>
                    <p><?php echo self::allow_import() ? __( 'Try the importer with a ready-made file: column matching, preview and import.', 'import-users-from-csv-with-meta' ) : __( 'Try the importer with a ready-made file. You will see the column matching and the preview, and nothing is saved.', 'import-users-from-csv-with-meta' ); ?></p>
                    <div class="acui-examples__cards">
                        <?php foreach( $examples as $id => $example ): ?>
                        <div class="acui-examples__card">
                            <strong><?php echo esc_html( $example['title'] ); ?><?php if( !empty( $example['tag'] ) ): ?> <span class="acui-examples__tag"><?php echo esc_html( $example['tag'] ); ?></span><?php endif; ?></strong>
                            <span><?php echo esc_html( $example['description'] ); ?></span>
                            <p>
                                <button type="button" class="button button-primary acui-examples__try" data-example="<?php echo esc_attr( $id ); ?>" data-title="<?php echo esc_attr( $example['title'] ); ?>"><?php _e( 'Try it', 'import-users-from-csv-with-meta' ); ?></button>
                                <a href="<?php echo esc_url( self::download_url( $id ) ); ?>"><?php _e( 'Download', 'import-users-from-csv-with-meta' ); ?></a>
                            </p>
                        </div>
                        <?php endforeach; ?>
                        <?php foreach( $addons as $addon ): ?>
                        <div class="acui-examples__card acui-examples__card--addon">
                            <strong><?php echo esc_html( $addon['title'] ); ?> <span class="acui-examples__tag acui-examples__tag--addon"><?php _e( 'Add-on', 'import-users-from-csv-with-meta' ); ?></span></strong>
                            <span><?php echo esc_html( $addon['description'] ); ?></span>
                            <p><a class="button" href="<?php echo esc_url( $addon['url'] ); ?>" target="_blank"><?php _e( 'See the add-on', 'import-users-from-csv-with-meta' ); ?></a></p>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <p class="acui-examples-reopen"<?php echo $hidden ? '' : ' hidden'; ?>><span class="dashicons dashicons-media-spreadsheet" aria-hidden="true"></span> <?php _e( 'Need a sample file?', 'import-users-from-csv-with-meta' ); ?> <a href="#" class="acui-examples__show"><?php printf( __( 'Show examples (%s)', 'import-users-from-csv-with-meta' ), number_format_i18n( $total ) ); ?></a></p>
        </div>
        <?php
    }
}

$acui_examples = new ACUI_Examples();
$acui_examples->hooks();
