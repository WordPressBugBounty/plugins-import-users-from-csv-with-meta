<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class ACUI_Platforms{
    static function get_platforms(){
        $platforms = array(
            'wordpress' => array(
                'name' => __( 'another WordPress with this plugin', 'import-users-from-csv-with-meta' ),
                'signature' => array( 'user_login', 'user_email', 'source_user_id' ),
                'map' => array(),
                'notice' => __( 'Users keep their passwords if the user_pass column has the encrypted passwords. Their IDs in the old site are saved in the source_user_id field, because WordPress gives them new IDs here.', 'import-users-from-csv-with-meta' ),
            ),
            'shopify' => array(
                'name' => 'Shopify',
                'customers' => true,
                'signature' => array( 'accepts email marketing', 'default address address1' ),
                'map' => array(
                    'customer id' => 'meta:shopify_customer_id',
                    'first name' => 'first_name',
                    'last name' => 'last_name',
                    'email' => 'user_email',
                    'accepts email marketing' => 'meta:shopify_accepts_email_marketing',
                    'default address company' => 'billing_company',
                    'default address address1' => 'billing_address_1',
                    'default address address2' => 'billing_address_2',
                    'default address city' => 'billing_city',
                    'default address province code' => 'billing_state',
                    'default address country code' => 'billing_country',
                    'default address zip' => 'billing_postcode',
                    'default address phone' => 'meta:shipping_phone',
                    'phone' => 'billing_phone',
                    'accepts sms marketing' => 'meta:shopify_accepts_sms_marketing',
                    'accepts whatsapp marketing' => 'meta:shopify_accepts_whatsapp_marketing',
                    'total spent' => 'meta:shopify_total_spent',
                    'total orders' => 'meta:shopify_total_orders',
                    'note' => 'description',
                    'tax exempt' => 'meta:shopify_tax_exempt',
                    'tags' => 'meta:shopify_tags',
                ),
                'copy' => array(
                    'first_name' => array( 'billing_first_name', 'shipping_first_name' ),
                    'last_name' => array( 'billing_last_name', 'shipping_last_name' ),
                    'billing_company' => 'shipping_company',
                    'billing_address_1' => 'shipping_address_1',
                    'billing_address_2' => 'shipping_address_2',
                    'billing_city' => 'shipping_city',
                    'billing_state' => 'shipping_state',
                    'billing_country' => 'shipping_country',
                    'billing_postcode' => 'shipping_postcode',
                ),
                'notice' => __( 'Shopify does not export passwords, so customers will need to set a new one with "Lost your password?" or the welcome email.', 'import-users-from-csv-with-meta' ),
            ),
            'magento' => array(
                'name' => 'Magento / Adobe Commerce',
                'customers' => true,
                'signature' => array( '_website', '_store', 'firstname', 'lastname' ),
                'map' => array(
                    'email' => 'user_email',
                    'firstname' => 'first_name',
                    'lastname' => 'last_name',
                    'middlename' => 'meta:middle_name',
                    'prefix' => 'meta:name_prefix',
                    'suffix' => 'meta:name_suffix',
                    'created_at' => 'user_registered',
                    'dob' => 'meta:birth_date',
                    'gender' => 'meta:magento_gender',
                    'taxvat' => 'meta:billing_vat',
                    'group_id' => 'meta:magento_group_id',
                    'entity_id' => 'meta:magento_customer_id',
                    '_website' => 'skip',
                    '_store' => 'skip',
                    'website_id' => 'skip',
                    'store_id' => 'skip',
                    'created_in' => 'skip',
                    'confirmation' => 'skip',
                    'disable_auto_group_change' => 'skip',
                    'password_hash' => 'skip',
                    'password' => 'skip',
                    'rp_token' => 'skip',
                    'rp_token_created_at' => 'skip',
                ),
                'copy' => array(
                    'first_name' => 'billing_first_name',
                    'last_name' => 'billing_last_name',
                ),
                'notice' => __( 'Magento passwords are encrypted in a way that WordPress cannot read, so they are not imported: customers will need to set a new one with "Lost your password?" or the welcome email. Addresses are in a separate Magento file.', 'import-users-from-csv-with-meta' ),
            ),
            'ghost' => array(
                'name' => 'Ghost',
                'signature' => array( 'email', 'subscribed_to_emails', 'complimentary_plan' ),
                'map' => array(
                    'id' => 'meta:ghost_member_id',
                    'email' => 'user_email',
                    'name' => 'display_name',
                    'note' => 'description',
                    'subscribed_to_emails' => 'meta:ghost_subscribed_to_emails',
                    'stripe_customer_id' => 'meta:ghost_stripe_customer_id',
                    'complimentary_plan' => 'meta:ghost_complimentary_plan',
                    'labels' => 'meta:ghost_labels',
                    'tiers' => 'meta:ghost_tiers',
                    'created_at' => 'user_registered',
                    'deleted_at' => 'skip',
                ),
                'notice' => __( 'Ghost members log in with a link sent by email and have no password: they will get a random one and can change it with "Lost your password?".', 'import-users-from-csv-with-meta' ),
            ),
            'mailchimp' => array(
                'name' => 'Mailchimp',
                'signature' => array( 'email address', 'member_rating', 'optin_time' ),
                'map' => array(
                    'email address' => 'user_email',
                    'first name' => 'first_name',
                    'last name' => 'last_name',
                    'phone number' => 'billing_phone',
                    'address' => 'meta:mailchimp_address',
                    'birthday' => 'meta:birth_date',
                    'optin_time' => 'user_registered',
                    'tags' => 'meta:mailchimp_tags',
                    'notes' => 'description',
                    'member_rating' => 'skip',
                    'optin_ip' => 'skip',
                    'confirm_time' => 'skip',
                    'confirm_ip' => 'skip',
                    'latitude' => 'skip',
                    'longitude' => 'skip',
                    'gmtoff' => 'skip',
                    'dstoff' => 'skip',
                    'timezone' => 'skip',
                    'cc' => 'skip',
                    'region' => 'skip',
                    'last_changed' => 'skip',
                    'leid' => 'skip',
                    'euid' => 'skip',
                    'unsub_time' => 'skip',
                    'unsub_campaign_title' => 'skip',
                    'unsub_campaign_id' => 'skip',
                    'unsub_reason' => 'skip',
                    'unsub_reason_other' => 'skip',
                    'clean_time' => 'skip',
                    'clean_campaign_title' => 'skip',
                    'clean_campaign_id' => 'skip',
                ),
                'notice' => __( 'Mailchimp contacts have no password: they will get a random one and can set their own with "Lost your password?" or the welcome email.', 'import-users-from-csv-with-meta' ),
            ),
        );

        return apply_filters( 'acui_wizard_platforms', $platforms );
    }

    static function key( $header ){
        return strtolower( trim( preg_replace( array( '/^\xEF\xBB\xBF/', '/\s+/' ), array( '', ' ' ), (string) $header ) ) );
    }

    static function detect( $headers ){
        $keys = array_map( array( __CLASS__, 'key' ), $headers );

        foreach( self::get_platforms() as $id => $platform ){
            if( empty( $platform['signature'] ) )
                continue;

            if( count( array_intersect( $platform['signature'], $keys ) ) === count( $platform['signature'] ) )
                return $id;
        }

        return '';
    }

    static function detect_file( $file ){
        $handle = @fopen( $file, 'r' );

        if( !$handle )
            return '';

        $line = (string) fgets( $handle );
        fclose( $handle );

        if( strncmp( $line, "\xEF\xBB\xBF", 3 ) === 0 )
            $line = substr( $line, 3 );

        if( trim( $line ) === '' )
            return '';

        return self::detect( str_getcsv( trim( $line ), ACUIHelper()->detect_delimiter( $file ), '"', ACUIHelper()->get_csv_escape() ) );
    }

    static function get( $id ){
        $platforms = self::get_platforms();

        return isset( $platforms[ $id ] ) ? $platforms[ $id ] : false;
    }

    static function get_copies( $id, $names ){
        $platform = self::get( $id );

        if( !$platform || empty( $platform['copy'] ) || !class_exists( 'WooCommerce' ) )
            return array();

        $names = array_map( 'strtolower', $names );
        $present = array_values( $names );
        $copies = array();

        foreach( $platform['copy'] as $from => $targets ){
            $source = array_search( $from, $names, true );

            if( $source === false )
                continue;

            foreach( (array) $targets as $target ){
                if( in_array( $target, $present, true ) )
                    continue;

                $present[] = $target;
                $copies[] = array( 'source' => $source, 'name' => $target );
            }
        }

        return $copies;
    }

    static function apply( $headers, $columns, $target_keys ){
        $platform = self::get( self::detect( $headers ) );

        if( !$platform )
            return $columns;

        $used = array();

        foreach( $headers as $i => $header ){
            $key = self::key( $header );

            if( !isset( $platform['map'][ $key ] ) )
                continue;

            $target = $platform['map'][ $key ];

            if( $target === 'skip' ){
                $columns[ $i ] = array( 'target' => '__skip', 'match' => 'platform', 'meta_key' => '' );
                continue;
            }

            if( strpos( $target, 'meta:' ) === 0 ){
                $columns[ $i ] = array( 'target' => '__meta', 'match' => 'platform', 'meta_key' => substr( $target, 5 ) );
                continue;
            }

            if( isset( $used[ $target ] ) )
                continue;

            $used[ $target ] = true;

            if( in_array( $target, $target_keys, true ) )
                $columns[ $i ] = array( 'target' => $target, 'match' => 'platform', 'meta_key' => '' );
            else
                $columns[ $i ] = array( 'target' => '__meta', 'match' => 'platform', 'meta_key' => $target );
        }

        foreach( $columns as $i => $column ){
            if( $column['match'] === 'platform' || $column['target'] === '__meta' || $column['target'] === '__skip' )
                continue;

            if( isset( $used[ $column['target'] ] ) )
                $columns[ $i ] = array( 'target' => '__meta', 'match' => 'meta', 'meta_key' => $headers[ $i ] );
        }

        return $columns;
    }
}
