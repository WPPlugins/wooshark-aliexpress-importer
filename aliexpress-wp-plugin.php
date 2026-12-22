<?php
/**
 * Plugin Name: Sharkdropship for AliExpress – Dropshipping & Product Importer for WooCommerce
 * Plugin URI: https://sharkdropship.com
 * Description: AliExpress dropshipping for WooCommerce. Import products in one click with the free SharkDropship Chrome extension and manage them in WordPress.
 * Version: 3.1.0
 * Author: Sharkdropship Team
 * Author URI: https://sharkdropship.com
 * Contributors: sharkdropship
 * Text Domain: sharkdropship-aliexpress-woocommerce
 * Domain Path: /languages
 * Requires at least: 5.0
 * Tested up to: 7.0
 * Requires PHP: 7.4
 * WC requires at least: 5.0
 * WC tested up to: 11.3
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Network: false
 * Donate link: https://sharkdropship.com/donate
 *
 * @package Sharkdropship_AliExpress_WooCommerce
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Define plugin constants
define( 'SHARKDROPSHIP_VERSION', '3.1.0' );
define( 'SHARKDROPSHIP_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SHARKDROPSHIP_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'SHARKDROPSHIP_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

// Main plugin class
class Sharkdropship_AliExpress_WooCommerce {
    
    /**
     * Constructor
     */
    public function __construct() {
        add_action( 'init', array( $this, 'init' ) );
        add_action( 'plugins_loaded', array( $this, 'load_textdomain' ) );
    }
    
    /**
     * Initialize the plugin
     */
    public function init() {
        // Check if WooCommerce is active
        if ( ! class_exists( 'WooCommerce' ) ) {
            add_action( 'admin_notices', array( $this, 'woocommerce_missing_notice' ) );
            return;
        }
        
        // Load admin functionality
        if ( is_admin() ) {
            require_once SHARKDROPSHIP_PLUGIN_DIR . 'includes/class-admin.php';
            new Sharkdropship_Admin();
        }
        
        // Load frontend functionality
        require_once SHARKDROPSHIP_PLUGIN_DIR . 'includes/class-frontend.php';
        new Sharkdropship_Frontend();
        
        // Load AJAX handlers
        require_once SHARKDROPSHIP_PLUGIN_DIR . 'includes/class-ajax.php';
        new Sharkdropship_Ajax();
    }
    
    /**
     * Load plugin textdomain
     */
    public function load_textdomain() {
        load_plugin_textdomain( 'sharkdropship-aliexpress-woocommerce', false, dirname( SHARKDROPSHIP_PLUGIN_BASENAME ) . '/languages' );
    }
    
    /**
     * WooCommerce missing notice
     */
    public function woocommerce_missing_notice() {
        ?>
        <div class="notice notice-error">
            <p><?php esc_html_e( 'Sharkdropship for AliExpress requires WooCommerce to be installed and activated.', 'sharkdropship-aliexpress-woocommerce' ); ?></p>
        </div>
        <?php
    }
}

// Initialize the plugin
new Sharkdropship_AliExpress_WooCommerce();

// Activation hook
register_activation_hook( __FILE__, 'sharkdropship_activate' );

/**
 * Plugin activation function
 */
function sharkdropship_activate() {
    // Check if WooCommerce is active
    if ( ! class_exists( 'WooCommerce' ) ) {
        deactivate_plugins( SHARKDROPSHIP_PLUGIN_BASENAME );
        wp_die( esc_html__( 'This plugin requires WooCommerce to be installed and activated.', 'sharkdropship-aliexpress-woocommerce' ) );
    }
    
    // Flush rewrite rules
    flush_rewrite_rules();
}

// Deactivation hook
register_deactivation_hook( __FILE__, 'sharkdropship_deactivate' );

/**
 * Plugin deactivation function
 */
function sharkdropship_deactivate() {
    flush_rewrite_rules();
} 