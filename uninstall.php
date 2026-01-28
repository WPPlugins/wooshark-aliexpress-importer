<?php
/**
 * Uninstall file for Sharkdropship for AliExpress
 *
 * This file is executed when the plugin is uninstalled.
 * It removes all plugin data from the database.
 *
 * @package Sharkdropship_AliExpress_WooCommerce
 */

// If uninstall not called from WordPress, exit
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

// Check if user has permissions to uninstall
if ( ! current_user_can( 'activate_plugins' ) ) {
    return;
}

// Delete plugin options
delete_option( 'sharkdropship_version' );
delete_option( 'sharkdropship_settings' );

// Note: We do NOT delete the custom meta fields (productUrl and product_views)
// as these might be used by other plugins or the user might want to keep them
// If you want to remove them, uncomment the following code:

/*
global $wpdb;

// Delete productUrl meta fields
$wpdb->delete(
    $wpdb->postmeta,
    array( 'meta_key' => 'productUrl' ),
    array( '%s' )
);

// Delete product_views meta fields
$wpdb->delete(
    $wpdb->postmeta,
    array( 'meta_key' => 'product_views' ),
    array( '%s' )
);
*/

// Clear any cached data that has been removed
wp_cache_flush(); 