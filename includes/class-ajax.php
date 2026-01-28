<?php
/**
 * AJAX functionality for Sharkdropship for AliExpress
 *
 * @package Sharkdropship_AliExpress_WooCommerce
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * AJAX class
 */
class Sharkdropship_Ajax {
    
    /**
     * Constructor
     */
    public function __construct() {
        add_action( 'wp_ajax_sharkdropship_frontend_track_view', array( $this, 'sharkdropship_frontend_track_view' ) );
        add_action( 'wp_ajax_nopriv_sharkdropship_frontend_track_view', array( $this, 'sharkdropship_frontend_track_view' ) );
    }
    
    /**
     * Frontend track view AJAX handler
     */
    public function sharkdropship_frontend_track_view() {
        // Verify nonce
        if ( ! wp_verify_nonce( $_POST['nonce'], 'sharkdropship_frontend_nonce' ) ) {
            wp_send_json_error( esc_html__( 'Security check failed.', 'sharkdropship-aliexpress-woocommerce' ) );
        }
        
        $product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
        
        if ( ! $product_id ) {
            wp_send_json_error( esc_html__( 'Invalid product ID.', 'sharkdropship-aliexpress-woocommerce' ) );
        }
        
        // Verify this is a valid product
        $product = get_post( $product_id );
        if ( ! $product || $product->post_type !== 'product' ) {
            wp_send_json_error( esc_html__( 'Invalid product.', 'sharkdropship-aliexpress-woocommerce' ) );
        }
        
        // Check if this is an AliExpress product
        $product_url = get_post_meta( $product_id, 'productUrl', true );
        if ( ! $product_url || stripos( $product_url, 'aliexpress' ) === false ) {
            wp_send_json_error( esc_html__( 'Not an AliExpress product.', 'sharkdropship-aliexpress-woocommerce' ) );
        }
        
        // Check if already viewed in this session
        $viewed_products = isset( $_SESSION['sharkdropship_viewed_products'] ) ? $_SESSION['sharkdropship_viewed_products'] : array();
        
        // Validate session data is an array
        if ( ! is_array( $viewed_products ) ) {
            $viewed_products = array();
        }
        
        // Sanitize product IDs in session
        $viewed_products = array_map( 'absint', $viewed_products );
        $viewed_products = array_filter( $viewed_products ); // Remove empty values
        
        if ( in_array( $product_id, $viewed_products, true ) ) {
            wp_send_json_success( array( 'message' => esc_html__( 'Already viewed in this session.', 'sharkdropship-aliexpress-woocommerce' ) ) );
        }
        
        // Increment view count
        $current_views = get_post_meta( $product_id, 'product_views', true );
        $new_views = $current_views ? absint( $current_views ) + 1 : 1;
        update_post_meta( $product_id, 'product_views', $new_views );
        
        // Mark as viewed in session
        $viewed_products[] = $product_id;
        $_SESSION['sharkdropship_viewed_products'] = $viewed_products;
        
        wp_send_json_success( array( 
            'views' => $new_views,
            'message' => esc_html__( 'View tracked successfully.', 'sharkdropship-aliexpress-woocommerce' )
        ) );
    }
} 