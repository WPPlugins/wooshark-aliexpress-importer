<?php
/**
 * Admin functionality for Sharkdropship for AliExpress
 *
 * @package Sharkdropship_AliExpress_WooCommerce
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Admin class
 */
class Sharkdropship_Admin {
    
    /**
     * Constructor
     */
    public function __construct() {
        add_action( 'admin_menu', array( $this, 'add_sharkdropship_admin_menu' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_sharkdropship_admin_scripts' ) );
        add_action( 'admin_notices', array( $this, 'sharkdropship_extension_onboarding_notice' ) );
        add_action( 'wp_ajax_sharkdropship_get_products', array( $this, 'sharkdropship_ajax_get_products' ) );
        add_action( 'wp_ajax_sharkdropship_update_views', array( $this, 'sharkdropship_ajax_update_views' ) );
        add_action( 'wp_ajax_sharkdropship_dismiss_notice', array( $this, 'sharkdropship_ajax_dismiss_notice' ) );
    }
    
    /**
     * Add admin menu
     */
    public function add_sharkdropship_admin_menu() {
        add_menu_page(
            esc_html__( 'Sharkdropship for AliExpress', 'sharkdropship-aliexpress-woocommerce' ),
            esc_html__( 'Sharkdropship for AliExpress', 'sharkdropship-aliexpress-woocommerce' ),
            'manage_options',
            'sharkdropship',
            array( $this, 'sharkdropship_admin_page' ),
            SHARKDROPSHIP_PLUGIN_URL . 'images/aliexpress-icon.svg',
            30
        );
    }
    
    /**
     * Enqueue admin scripts and styles
     */
    public function enqueue_sharkdropship_admin_scripts( $hook ) {
        if ( 'toplevel_page_sharkdropship' !== $hook ) {
            return;
        }
        
        wp_enqueue_script(
            'sharkdropship-admin',
            SHARKDROPSHIP_PLUGIN_URL . 'assets/js/admin.js',
            array( 'jquery' ),
            SHARKDROPSHIP_VERSION,
            true
        );
        
        wp_enqueue_style(
            'sharkdropship-admin',
            SHARKDROPSHIP_PLUGIN_URL . 'assets/css/admin.css',
            array(),
            SHARKDROPSHIP_VERSION
        );
        
        wp_localize_script( 'sharkdropship-admin', 'sharkdropship_ajax', array(
            'ajax_url' => admin_url( 'admin-ajax.php' ),
            'nonce'    => wp_create_nonce( 'sharkdropship_nonce' ),
            'currency_symbol' => get_woocommerce_currency_symbol(),
            'strings'  => array(
                'loading' => esc_html__( 'Loading...', 'sharkdropship-aliexpress-woocommerce' ),
                'error'   => esc_html__( 'An error occurred. Please try again.', 'sharkdropship-aliexpress-woocommerce' ),
            ),
        ) );
    }
    
    /**
     * Admin onboarding notice: this plugin works together with the Chrome extension
     *
     * Shown on admin screens until dismissed. Dismissal is stored in the same
     * user meta as the dashboard extension notice and saved through the same
     * AJAX handler (sharkdropship_ajax_dismiss_notice, notice "chrome_extension").
     */
    public function sharkdropship_extension_onboarding_notice() {
        // Only show to users who can manage the plugin
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        // Do not show once dismissed (same user meta as the dashboard notice)
        if ( get_user_meta( get_current_user_id(), 'sharkdropship_extension_notice_dismissed', true ) ) {
            return;
        }
        ?>
        <div class="notice notice-info is-dismissible sharkdropship-extension-onboarding-notice">
            <p>
                <?php esc_html_e( 'This plugin works together with the free SharkDropship Chrome extension: the extension imports products from AliExpress, this plugin manages them in your WooCommerce store.', 'sharkdropship-aliexpress-woocommerce' ); ?>
                <a href="https://chromewebstore.google.com/detail/djllcpoailebhlpeligendbbhommfnin" target="_blank" rel="noopener" class="button button-primary" style="margin-left: 10px;"><?php esc_html_e( 'Install the Chrome extension', 'sharkdropship-aliexpress-woocommerce' ); ?></a>
            </p>
            <script>
            jQuery( function( $ ) {
                $( '.sharkdropship-extension-onboarding-notice' ).on( 'click', '.notice-dismiss', function() {
                    $.post( ajaxurl, {
                        action: 'sharkdropship_dismiss_notice',
                        nonce: '<?php echo esc_js( wp_create_nonce( 'sharkdropship_nonce' ) ); ?>',
                        notice: 'chrome_extension'
                    } );
                } );
            } );
            </script>
        </div>
        <?php
    }

    /**
     * Admin page content
     */
    public function sharkdropship_admin_page() {
        // Check user capabilities
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'sharkdropship-aliexpress-woocommerce' ) );
        }
        
        $current_page = isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1;
        $search_query = isset( $_GET['search'] ) ? sanitize_text_field( wp_unslash( $_GET['search'] ) ) : '';
        
        // Validate sort_by parameter
        $allowed_sort_fields = array( 'title', 'date', 'views', 'sales', 'revenue' );
        $sort_by = isset( $_GET['sort'] ) ? sanitize_text_field( wp_unslash( $_GET['sort'] ) ) : 'title';
        if ( ! in_array( $sort_by, $allowed_sort_fields, true ) ) {
            $sort_by = 'title';
        }
        
        // Validate sort_order parameter
        $allowed_sort_orders = array( 'ASC', 'DESC' );
        $sort_order = isset( $_GET['order'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_GET['order'] ) ) ) : 'ASC';
        if ( ! in_array( $sort_order, $allowed_sort_orders, true ) ) {
            $sort_order = 'ASC';
        }
        
        // Validate views_filter parameter
        $allowed_views_filters = array( '', '0-10', '11-50', '51-100', '100+' );
        $views_filter = isset( $_GET['views_filter'] ) ? sanitize_text_field( wp_unslash( $_GET['views_filter'] ) ) : '';
        if ( ! in_array( $views_filter, $allowed_views_filters, true ) ) {
            $views_filter = '';
        }
        
        $products = $this->get_sharkdropship_products( $current_page, $search_query, $sort_by, $sort_order, $views_filter );
        $total_products = $this->get_total_sharkdropship_products( $search_query, $views_filter );
        $total_pages = ceil( $total_products / 20 );
        
        // Get metrics data
        $total_sales = $this->get_total_sharkdropship_sales();
        $total_revenue = $this->get_total_sharkdropship_revenue();
        
        ?>
        <div class="wrap">
            <h1 class="wp-heading-inline"><?php esc_html_e( 'Sharkdropship Dashboard', 'sharkdropship-aliexpress-woocommerce' ); ?></h1>

            <!-- Get started in 3 steps -->
            <div class="card sharkdropship-get-started" style="max-width: none; margin-top: 15px;">
                <h2><?php esc_html_e( 'Get started in 3 steps', 'sharkdropship-aliexpress-woocommerce' ); ?></h2>
                <div class="sharkdropship-get-started-steps" style="display: flex; gap: 20px; flex-wrap: wrap;">
                    <div class="sharkdropship-get-started-step" style="flex: 1; min-width: 220px;">
                        <h3><?php esc_html_e( '1. Install the Chrome extension', 'sharkdropship-aliexpress-woocommerce' ); ?></h3>
                        <p><?php esc_html_e( 'Sharkdropship imports products through its free Chrome extension. Install it first: importing is not possible without it.', 'sharkdropship-aliexpress-woocommerce' ); ?></p>
                        <a href="https://chromewebstore.google.com/detail/djllcpoailebhlpeligendbbhommfnin" target="_blank" rel="noopener" class="button button-primary"><?php esc_html_e( 'Install the Chrome extension', 'sharkdropship-aliexpress-woocommerce' ); ?></a>
                    </div>
                    <div class="sharkdropship-get-started-step" style="flex: 1; min-width: 220px;">
                        <h3><?php esc_html_e( '2. Watch the 2-minute tutorial', 'sharkdropship-aliexpress-woocommerce' ); ?></h3>
                        <p><?php esc_html_e( 'See how to import your first product, step by step, in the video tutorial.', 'sharkdropship-aliexpress-woocommerce' ); ?></p>
                        <a href="https://youtu.be/Ei33_N1QfjQ" target="_blank" rel="noopener" class="button button-secondary"><?php esc_html_e( 'Watch the tutorial', 'sharkdropship-aliexpress-woocommerce' ); ?></a>
                    </div>
                    <div class="sharkdropship-get-started-step" style="flex: 1; min-width: 220px;">
                        <h3><?php esc_html_e( '3. Import your first product from AliExpress', 'sharkdropship-aliexpress-woocommerce' ); ?></h3>
                        <p><?php esc_html_e( 'Open any AliExpress product page and click the Sharkdropship button: the product appears here, in your WooCommerce store.', 'sharkdropship-aliexpress-woocommerce' ); ?></p>
                    </div>
                </div>
            </div>

            <?php if ( $total_products === 0 && empty( $search_query ) ) : ?>
            <!-- Admin notice for no products -->
            <div class="notice notice-info is-dismissible">
                <p>
                    <strong><?php esc_html_e( 'Welcome to Sharkdropship!', 'sharkdropship-aliexpress-woocommerce' ); ?></strong>
                    <?php esc_html_e( 'You haven\'t imported any products yet. Install the Chrome extension to start importing products from AliExpress.', 'sharkdropship-aliexpress-woocommerce' ); ?>
                    <a href="#" id="show-extension-notice" style="margin-left: 10px;"><?php esc_html_e( 'Show Chrome Extension Notice', 'sharkdropship-aliexpress-woocommerce' ); ?></a>
                </p>
            </div>
            <?php endif; ?>
            
            <?php if ( ! get_user_meta( get_current_user_id(), 'sharkdropship_extension_notice_dismissed', true ) ) : ?>
            <!-- Chrome Extension Notice -->
            <div class="aliexpress-extension-notice">
                <div class="notice-header">
                    <div class="notice-badge">
                        <span class="dashicons dashicons-warning"></span>
                        <?php esc_html_e( 'REQUIRED', 'sharkdropship-aliexpress-woocommerce' ); ?>
                    </div>
                    <h2><?php esc_html_e( '🚀 Install Chrome Extension to Import Products', 'sharkdropship-aliexpress-woocommerce' ); ?></h2>
                </div>
                <div class="notice-content">
                    <div class="notice-icon">
                        <span class="dashicons dashicons-admin-plugins"></span>
                    </div>
                    <div class="notice-text">
                        <h3><?php esc_html_e( 'Chrome Extension Required for Product Import', 'sharkdropship-aliexpress-woocommerce' ); ?></h3>
                        <div class="notice-benefits">
                            <div class="benefit-item">
                                <span class="dashicons dashicons-yes-alt"></span>
                                <?php esc_html_e( 'One-click product import from AliExpress', 'sharkdropship-aliexpress-woocommerce' ); ?>
                            </div>
                            <div class="benefit-item">
                                <span class="dashicons dashicons-yes-alt"></span>
                                <?php esc_html_e( 'Automatic image and price extraction', 'sharkdropship-aliexpress-woocommerce' ); ?>
                            </div>
                            <div class="benefit-item">
                                <span class="dashicons dashicons-yes-alt"></span>
                                <?php esc_html_e( 'Bulk import multiple products', 'sharkdropship-aliexpress-woocommerce' ); ?>
                            </div>
                        </div>
                        <div class="notice-actions">
                            <a href="#" class="button button-primary button-large" id="download-extension">
                                <span class="dashicons dashicons-download"></span>
                                <?php esc_html_e( '📥 Install Chrome Extension Now', 'sharkdropship-aliexpress-woocommerce' ); ?>
                            </a>
                            <a href="#" class="button button-secondary" id="learn-more">
                                <span class="dashicons dashicons-video-alt3"></span>
                                <?php esc_html_e( 'Watch Demo Video', 'sharkdropship-aliexpress-woocommerce' ); ?>
                            </a>
                            <button type="button" class="notice-dismiss" id="dismiss-notice" title="<?php esc_attr_e( 'Dismiss this notice', 'sharkdropship-aliexpress-woocommerce' ); ?>">
                                <span class="dashicons dashicons-no-alt"></span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>
            
            <!-- Metrics Dashboard -->
            <div class="aliexpress-metrics-dashboard">
                <div class="metric-card">
                    <div class="metric-icon">
                        <span class="dashicons dashicons-products"></span>
                    </div>
                    <div class="metric-content">
                        <div class="metric-value"><?php echo esc_html( number_format( $total_products ) ); ?></div>
                        <div class="metric-label"><?php esc_html_e( 'Total Products', 'sharkdropship-aliexpress-woocommerce' ); ?></div>
                    </div>
                </div>
                
                <div class="metric-card">
                    <div class="metric-icon">
                        <span class="dashicons dashicons-cart"></span>
                    </div>
                    <div class="metric-content">
                        <div class="metric-value"><?php echo esc_html( number_format( $total_sales ) ); ?></div>
                        <div class="metric-label"><?php esc_html_e( 'Total Sales', 'sharkdropship-aliexpress-woocommerce' ); ?></div>
                    </div>
                </div>
                
                <div class="metric-card">
                    <div class="metric-icon">
                        <span class="dashicons dashicons-money-alt"></span>
                    </div>
                    <div class="metric-content">
                        <div class="metric-value"><?php echo esc_html( get_woocommerce_currency_symbol() . number_format( $total_revenue, 2 ) ); ?></div>
                        <div class="metric-label"><?php esc_html_e( 'Total Revenue', 'sharkdropship-aliexpress-woocommerce' ); ?></div>
                    </div>
                </div>
                
                <div class="metric-card">
                    <div class="metric-icon">
                        <span class="dashicons dashicons-chart-line"></span>
                    </div>
                    <div class="metric-content">
                        <div class="metric-value"><?php echo esc_html( $total_products > 0 ? number_format( $total_revenue / $total_products, 2 ) : '0.00' ); ?></div>
                        <div class="metric-label"><?php esc_html_e( 'Avg. Revenue/Product', 'sharkdropship-aliexpress-woocommerce' ); ?></div>
                    </div>
                </div>
            </div>
            
            <div class="sharkdropship-stats">
                <p>
                    <?php 
                    printf(
                        esc_html( _n( 'Showing %1$d of %2$d AliExpress product', 'Showing %1$d of %2$d AliExpress products', $total_products, 'sharkdropship-aliexpress-woocommerce' ) ),
                        min( 20, $total_products ),
                        $total_products
                    );
                    ?>
                </p>
            </div>
            
            <div class="tablenav top">
                <form method="get" action="">
                    <input type="hidden" name="page" value="sharkdropship">
                    
                    <div class="alignleft actions">
                        <input type="text" id="search" name="search" value="<?php echo esc_attr( $search_query ); ?>" placeholder="<?php esc_attr_e( 'Search products...', 'sharkdropship-aliexpress-woocommerce' ); ?>" style="width: 200px;">
                        
                        <select id="sort" name="sort">
                            <option value="title" <?php selected( $sort_by, 'title' ); ?>><?php esc_html_e( 'Sort by Title', 'sharkdropship-aliexpress-woocommerce' ); ?></option>
                            <option value="views" <?php selected( $sort_by, 'views' ); ?>><?php esc_html_e( 'Sort by Views', 'sharkdropship-aliexpress-woocommerce' ); ?></option>
                            <option value="date" <?php selected( $sort_by, 'date' ); ?>><?php esc_html_e( 'Sort by Date', 'sharkdropship-aliexpress-woocommerce' ); ?></option>
                        </select>
                        
                        <select name="order">
                            <option value="ASC" <?php selected( $sort_order, 'ASC' ); ?>><?php esc_html_e( 'Ascending', 'sharkdropship-aliexpress-woocommerce' ); ?></option>
                            <option value="DESC" <?php selected( $sort_order, 'DESC' ); ?>><?php esc_html_e( 'Descending', 'sharkdropship-aliexpress-woocommerce' ); ?></option>
                        </select>
                        
                        <select id="views_filter" name="views_filter">
                            <option value=""><?php esc_html_e( 'All Views', 'sharkdropship-aliexpress-woocommerce' ); ?></option>
                            <option value="0" <?php selected( $views_filter, '0' ); ?>><?php esc_html_e( '0 Views', 'sharkdropship-aliexpress-woocommerce' ); ?></option>
                            <option value="1-10" <?php selected( $views_filter, '1-10' ); ?>><?php esc_html_e( '1-10 Views', 'sharkdropship-aliexpress-woocommerce' ); ?></option>
                            <option value="11-50" <?php selected( $views_filter, '11-50' ); ?>><?php esc_html_e( '11-50 Views', 'sharkdropship-aliexpress-woocommerce' ); ?></option>
                            <option value="51-100" <?php selected( $views_filter, '51-100' ); ?>><?php esc_html_e( '51-100 Views', 'sharkdropship-aliexpress-woocommerce' ); ?></option>
                            <option value="100+" <?php selected( $views_filter, '100+' ); ?>><?php esc_html_e( '100+ Views', 'sharkdropship-aliexpress-woocommerce' ); ?></option>
                        </select>
                        
                        <input type="submit" class="button" value="<?php esc_attr_e( 'Filter', 'sharkdropship-aliexpress-woocommerce' ); ?>">
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=sharkdropship' ) ); ?>" class="button"><?php esc_html_e( 'Reset', 'sharkdropship-aliexpress-woocommerce' ); ?></a>
                    </div>
                </form>
            </div>
            
            <?php if ( empty( $products ) ) : ?>
                <!-- No Products State -->
                <div class="no-products-state" style="margin-top: 35px;">
                    <div class="no-products-content">
                        <div class="no-products-icon">
                            <span class="dashicons dashicons-products"></span>
                        </div>
                        <div class="no-products-text">
                            <h2><?php esc_html_e( 'No AliExpress Products Found', 'sharkdropship-aliexpress-woocommerce' ); ?></h2>
                            <p><?php esc_html_e( 'You haven\'t imported any products from AliExpress yet. To get started:', 'sharkdropship-aliexpress-woocommerce' ); ?></p>
                            <div class="no-products-steps">
                                <div class="step-item">
                                    <div class="step-number">1</div>
                                    <div class="step-content">
                                        <h4><?php esc_html_e( 'Install Chrome Extension', 'sharkdropship-aliexpress-woocommerce' ); ?></h4>
                                        <p><?php esc_html_e( 'Download and install the Sharkdropship Chrome extension to enable product importing.', 'sharkdropship-aliexpress-woocommerce' ); ?></p>
                                    </div>
                                </div>
                                <div class="step-item">
                                    <div class="step-number">2</div>
                                    <div class="step-content">
                                        <h4><?php esc_html_e( 'Browse AliExpress', 'sharkdropship-aliexpress-woocommerce' ); ?></h4>
                                        <p><?php esc_html_e( 'Visit AliExpress and find products you want to sell in your WooCommerce store.', 'sharkdropship-aliexpress-woocommerce' ); ?></p>
                                    </div>
                                </div>
                                <div class="step-item">
                                    <div class="step-number">3</div>
                                    <div class="step-content">
                                        <h4><?php esc_html_e( 'Import Products', 'sharkdropship-aliexpress-woocommerce' ); ?></h4>
                                        <p><?php esc_html_e( 'Click the Sharkdropship button on any AliExpress product page to import it to your store.', 'sharkdropship-aliexpress-woocommerce' ); ?></p>
                                    </div>
                                </div>
                            </div>
                            <div class="no-products-actions">
                                <a href="#" class="button button-primary button-large" id="download-extension-no-products">
                                    <span class="dashicons dashicons-download"></span>
                                    <?php esc_html_e( '📥 Install Chrome Extension', 'sharkdropship-aliexpress-woocommerce' ); ?>
                                </a>
                                <a href="#" class="button button-secondary" id="watch-install-video-no-products">
                                    <span class="dashicons dashicons-video-alt3"></span>
                                    <?php esc_html_e( 'Watch How to Install', 'sharkdropship-aliexpress-woocommerce' ); ?>
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            <?php else : ?>
                <table class="wp-list-table widefat fixed striped" style="margin-top: 35px;">
                    <thead>
                        <tr>
                            <th scope="col" class="manage-column column-title"><?php esc_html_e( 'Product', 'sharkdropship-aliexpress-woocommerce' ); ?></th>
                            <th scope="col" class="manage-column column-status"><?php esc_html_e( 'Status', 'sharkdropship-aliexpress-woocommerce' ); ?></th>
                            <th scope="col" class="manage-column column-views"><?php esc_html_e( 'Views', 'sharkdropship-aliexpress-woocommerce' ); ?></th>
                            <th scope="col" class="manage-column column-sales"><?php esc_html_e( 'Sales', 'sharkdropship-aliexpress-woocommerce' ); ?></th>
                            <th scope="col" class="manage-column column-actions"><?php esc_html_e( 'Actions', 'sharkdropship-aliexpress-woocommerce' ); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ( $products as $product ) : ?>
                            <tr>
                                <td class="column-title">
                                    <div class="product-title-flex" style="display:flex;align-items:center;">
                                        <div class="product-thumb-admin-wrapper">
                                            <?php if ( has_post_thumbnail( $product->ID ) ) {
                                                echo get_the_post_thumbnail( $product->ID, array(56,56), array('class'=>'product-thumb-admin-img') );
                                            } else {
                                                echo '<div class="product-thumb-admin-img product-thumb-admin-placeholder">?</div>';
                                            } ?>
                                        </div>
                                        <div>
                                            <strong><a href="<?php echo esc_url( admin_url( 'post.php?post=' . $product->ID . '&action=edit' ) ); ?>" class="row-title"><?php echo esc_html( $product->post_title ); ?></a></strong>
                                            <div class="row-actions">
                                                <span class="id"><?php printf( esc_html__( 'ID: %d', 'sharkdropship-aliexpress-woocommerce' ), $product->ID ); ?></span> |
                                                <span class="date"><?php echo esc_html( get_the_date( '', $product->ID ) ); ?></span>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td class="column-status">
                                    <span class="post-state"><?php echo esc_html( ucfirst( $product->post_status ) ); ?></span>
                                </td>
                                <td class="column-views">
                                    <span class="views-count" data-product-id="<?php echo esc_attr( $product->ID ); ?>">
                                        <?php echo esc_html( $this->get_sharkdropship_product_views( $product->ID ) ); ?>
                                    </span>
                                </td>
                                <td class="column-sales">
                                    <div class="sales-info">
                                        <span class="sales-count" data-product-id="<?php echo esc_attr( $product->ID ); ?>">
                                            <?php echo esc_html( $this->get_sharkdropship_product_sales( $product->ID ) ); ?>
                                        </span>
                                        <div class="sales-revenue">
                                            <?php 
                                            $revenue = $this->get_sharkdropship_product_revenue( $product->ID );
                                            if ( $revenue > 0 ) :
                                            ?>
                                                <small><?php echo esc_html( get_woocommerce_currency_symbol() . number_format( $revenue, 2 ) ); ?></small>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </td>
                                <td class="column-actions">
                                    <?php 
                                    $product_url = get_post_meta( $product->ID, 'productUrl', true );
                                    if ( $product_url ) :
                                    ?>
                                        <a href="<?php echo esc_url( $product_url ); ?>" target="_blank" class="button button-small button-aliexpress">
                                            <span class="dashicons dashicons-external"></span> <?php esc_html_e( 'AliExpress', 'sharkdropship-aliexpress-woocommerce' ); ?>
                                        </a>
                                    <?php endif; ?>
                                    
                                    <a href="<?php echo esc_url( admin_url( 'post.php?post=' . $product->ID . '&action=edit' ) ); ?>" class="button button-small button-edit">
                                        <span class="dashicons dashicons-edit"></span> <?php esc_html_e( 'Edit', 'sharkdropship-aliexpress-woocommerce' ); ?>
                                    </a>
                                    
                                    <a href="<?php echo esc_url( get_permalink( $product->ID ) ); ?>" target="_blank" class="button button-small button-preview">
                                        <span class="dashicons dashicons-visibility"></span> <?php esc_html_e( 'Preview', 'sharkdropship-aliexpress-woocommerce' ); ?>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                
                <?php if ( $total_pages > 1 ) : ?>
                    <div class="tablenav bottom">
                        <div class="tablenav-pages">
                            <?php
                            echo paginate_links( array(
                                'base'      => add_query_arg( 'paged', '%#%' ),
                                'format'    => '',
                                'prev_text' => esc_html__( '&laquo; Previous', 'sharkdropship-aliexpress-woocommerce' ),
                                'next_text' => esc_html__( 'Next &raquo;', 'sharkdropship-aliexpress-woocommerce' ),
                                'total'     => $total_pages,
                                'current'   => $current_page,
                            ) );
                            ?>
                        </div>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
        <?php
    }
    
    /**
     * Get AliExpress products
     */
    private function get_sharkdropship_products( $page = 1, $search = '', $sort_by = 'title', $sort_order = 'ASC', $views_filter = '' ) {
        global $wpdb;
        
        $offset = ( $page - 1 ) * 20;
        
        $where_conditions = array(
            "p.post_type = 'product'",
            "p.post_status NOT IN ('trash', 'auto-draft')",
            "pm.meta_key = 'productUrl'",
            "pm.meta_value LIKE '%aliexpress%'"
        );
        
        $join_clause = "LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id";
        
        if ( ! empty( $search ) ) {
            $search_term = '%' . $wpdb->esc_like( $search ) . '%';
            $where_conditions[] = $wpdb->prepare( "p.post_title LIKE %s", $search_term );
        }
        
        // Add views filter
        if ( ! empty( $views_filter ) ) {
            $views_join = "LEFT JOIN {$wpdb->postmeta} pm_views ON p.ID = pm_views.post_id AND pm_views.meta_key = 'product_views'";
            $join_clause .= " " . $views_join;
            
            switch ( $views_filter ) {
                case '0':
                    $where_conditions[] = "(pm_views.meta_value IS NULL OR pm_views.meta_value = '0')";
                    break;
                case '1-10':
                    $where_conditions[] = "CAST(pm_views.meta_value AS UNSIGNED) BETWEEN 1 AND 10";
                    break;
                case '11-50':
                    $where_conditions[] = "CAST(pm_views.meta_value AS UNSIGNED) BETWEEN 11 AND 50";
                    break;
                case '51-100':
                    $where_conditions[] = "CAST(pm_views.meta_value AS UNSIGNED) BETWEEN 51 AND 100";
                    break;
                case '100+':
                    $where_conditions[] = "CAST(pm_views.meta_value AS UNSIGNED) >= 100";
                    break;
            }
        }
        
        // Add views join for sorting
        if ( $sort_by === 'views' ) {
            $views_join = "LEFT JOIN {$wpdb->postmeta} pm_views ON p.ID = pm_views.post_id AND pm_views.meta_key = 'product_views'";
            if ( strpos( $join_clause, 'pm_views' ) === false ) {
                $join_clause .= " " . $views_join;
            }
        }
        
        $where_clause = implode( ' AND ', $where_conditions );
        
        // Build ORDER BY clause
        $order_by = 'p.post_title ASC';
        if ( $sort_by === 'views' ) {
            $order_by = "CAST(COALESCE(pm_views.meta_value, '0') AS UNSIGNED) " . $sort_order;
        } elseif ( $sort_by === 'date' ) {
            $order_by = "p.post_date " . $sort_order;
        } elseif ( $sort_by === 'title' ) {
            $order_by = "p.post_title " . $sort_order;
        }
        
        $query = "
            SELECT DISTINCT p.*
            FROM {$wpdb->posts} p
            {$join_clause}
            WHERE {$where_clause}
            ORDER BY {$order_by}
            LIMIT 20 OFFSET {$offset}
        ";
        
        return $wpdb->get_results( $query );
    }
    
    /**
     * Get total AliExpress products count
     */
    private function get_total_sharkdropship_products( $search = '', $views_filter = '' ) {
        global $wpdb;
        
        $where_conditions = array(
            "p.post_type = 'product'",
            "p.post_status NOT IN ('trash', 'auto-draft')",
            "pm.meta_key = 'productUrl'",
            "pm.meta_value LIKE '%aliexpress%'"
        );
        
        $join_clause = "LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id";
        
        if ( ! empty( $search ) ) {
            $search_term = '%' . $wpdb->esc_like( $search ) . '%';
            $where_conditions[] = $wpdb->prepare( "p.post_title LIKE %s", $search_term );
        }
        
        // Add views filter
        if ( ! empty( $views_filter ) ) {
            $views_join = "LEFT JOIN {$wpdb->postmeta} pm_views ON p.ID = pm_views.post_id AND pm_views.meta_key = 'product_views'";
            $join_clause .= " " . $views_join;
            
            switch ( $views_filter ) {
                case '0':
                    $where_conditions[] = "(pm_views.meta_value IS NULL OR pm_views.meta_value = '0')";
                    break;
                case '1-10':
                    $where_conditions[] = "CAST(pm_views.meta_value AS UNSIGNED) BETWEEN 1 AND 10";
                    break;
                case '11-50':
                    $where_conditions[] = "CAST(pm_views.meta_value AS UNSIGNED) BETWEEN 11 AND 50";
                    break;
                case '51-100':
                    $where_conditions[] = "CAST(pm_views.meta_value AS UNSIGNED) BETWEEN 51 AND 100";
                    break;
                case '100+':
                    $where_conditions[] = "CAST(pm_views.meta_value AS UNSIGNED) >= 100";
                    break;
            }
        }
        
        $where_clause = implode( ' AND ', $where_conditions );
        
        $query = "
            SELECT COUNT(DISTINCT p.ID)
            FROM {$wpdb->posts} p
            {$join_clause}
            WHERE {$where_clause}
        ";
        
        return $wpdb->get_var( $query );
    }
    
    /**
     * Get product views count
     */
    private function get_sharkdropship_product_views( $product_id ) {
        $views = get_post_meta( $product_id, 'product_views', true );
        return $views ? absint( $views ) : 0;
    }
    
    /**
     * Get product sales count
     */
    private function get_sharkdropship_product_sales( $product_id ) {
        global $wpdb;
        
        // First, let's debug what order statuses exist
        $debug_query = $wpdb->prepare( "
            SELECT DISTINCT p.post_status, COUNT(*) as count
            FROM {$wpdb->prefix}woocommerce_order_items oi
            JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim ON oi.order_item_id = oim.order_item_id
            JOIN {$wpdb->prefix}posts p ON oi.order_id = p.ID
            WHERE oi.order_item_type = 'line_item'
            AND oim.meta_key = '_product_id'
            AND oim.meta_value = %d
            GROUP BY p.post_status
        ", $product_id );
        
        $debug_results = $wpdb->get_results( $debug_query );
        
        // Log debug info
        error_log( 'AliExpress Plugin Debug - Product ' . $product_id . ' order statuses: ' . print_r( $debug_results, true ) );
        
        // Check for any orders with this product (regardless of status)
        $any_orders = $wpdb->get_var( $wpdb->prepare( "
            SELECT COUNT(*)
            FROM {$wpdb->prefix}woocommerce_order_items oi
            JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim ON oi.order_item_id = oim.order_item_id
            WHERE oi.order_item_type = 'line_item'
            AND oim.meta_key = '_product_id'
            AND oim.meta_value = %d
        ", $product_id ) );
        
        error_log( 'AliExpress Plugin Debug - Product ' . $product_id . ' total orders (any status): ' . $any_orders );
        
        // Check with a broader range of order statuses (including COD orders)
        $sales_count = $wpdb->get_var( $wpdb->prepare( "
            SELECT COUNT(*)
            FROM {$wpdb->prefix}woocommerce_order_items oi
            JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim ON oi.order_item_id = oim.order_item_id
            JOIN {$wpdb->prefix}posts p ON oi.order_id = p.ID
            WHERE oi.order_item_type = 'line_item'
            AND oim.meta_key = '_product_id'
            AND oim.meta_value = %d
            AND p.post_status NOT IN ('wc-cancelled', 'wc-refunded', 'wc-failed')
        ", $product_id ) );
        
        error_log( 'AliExpress Plugin Debug - Product ' . $product_id . ' orders excluding only cancelled/refunded/failed: ' . $sales_count );
        
        // Also check for any orders with this product regardless of status
        $any_orders_final = $wpdb->get_var( $wpdb->prepare( "
            SELECT COUNT(*)
            FROM {$wpdb->prefix}woocommerce_order_items oi
            JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim ON oi.order_item_id = oim.order_item_id
            WHERE oi.order_item_type = 'line_item'
            AND oim.meta_key = '_product_id'
            AND oim.meta_value = %d
        ", $product_id ) );
        
        error_log( 'AliExpress Plugin Debug - Product ' . $product_id . ' ANY orders found: ' . $any_orders_final );
        
        // If we found any orders, use that count instead
        if ( $any_orders_final > 0 ) {
            $sales_count = $any_orders_final;
        }
        
        return $sales_count ? intval( $sales_count ) : 0;
    }
    
    /**
     * Get product revenue
     */
    private function get_sharkdropship_product_revenue( $product_id ) {
        global $wpdb;
        
        $revenue = $wpdb->get_var( $wpdb->prepare( "
            SELECT SUM(CAST(oim_total.meta_value AS DECIMAL(10,2)))
            FROM {$wpdb->prefix}woocommerce_order_items oi
            JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim ON oi.order_item_id = oim.order_item_id
            JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim_total ON oi.order_item_id = oim_total.order_item_id
            JOIN {$wpdb->prefix}posts p ON oi.order_id = p.ID
            WHERE oi.order_item_type = 'line_item'
            AND oim.meta_key = '_product_id'
            AND oim.meta_value = %d
            AND oim_total.meta_key = '_line_total'
            AND p.post_status NOT IN ('wc-cancelled', 'wc-refunded', 'wc-failed')
        ", $product_id ) );
        
        return $revenue ? floatval( $revenue ) : 0.00;
    }
    
    /**
     * Get total AliExpress products sales count
     */
    private function get_total_sharkdropship_sales() {
        global $wpdb;
        
        $sales_count = $wpdb->get_var( "
            SELECT COUNT(*)
            FROM {$wpdb->prefix}woocommerce_order_items oi
            JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim ON oi.order_item_id = oim.order_item_id
            JOIN {$wpdb->prefix}postmeta pm ON oim.meta_value = pm.post_id
            JOIN {$wpdb->prefix}posts p ON oi.order_id = p.ID
            WHERE oi.order_item_type = 'line_item'
            AND oim.meta_key = '_product_id'
            AND pm.meta_key = 'productUrl'
            AND pm.meta_value LIKE '%aliexpress%'
            AND p.post_status NOT IN ('wc-cancelled', 'wc-refunded', 'wc-failed')
        " );
        
        return $sales_count ? intval( $sales_count ) : 0;
    }
    
    /**
     * Get total AliExpress products revenue
     */
    private function get_total_sharkdropship_revenue() {
        global $wpdb;
        
        $revenue = $wpdb->get_var( "
            SELECT SUM(CAST(oim_total.meta_value AS DECIMAL(10,2)))
            FROM {$wpdb->prefix}woocommerce_order_items oi
            JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim ON oi.order_item_id = oim.order_item_id
            JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim_total ON oi.order_item_id = oim_total.order_item_id
            JOIN {$wpdb->prefix}postmeta pm ON oim.meta_value = pm.post_id
            JOIN {$wpdb->prefix}posts p ON oi.order_id = p.ID
            WHERE oi.order_item_type = 'line_item'
            AND oim.meta_key = '_product_id'
            AND oim_total.meta_key = '_line_total'
            AND pm.meta_key = 'productUrl'
            AND pm.meta_value LIKE '%aliexpress%'
            AND p.post_status NOT IN ('wc-cancelled', 'wc-refunded', 'wc-failed')
        " );
        
        return $revenue ? floatval( $revenue ) : 0.00;
    }
    
    /**
     * AJAX handler for getting products
     */
    public function sharkdropship_ajax_get_products() {
        // Verify nonce
        if ( ! wp_verify_nonce( $_POST['nonce'], 'sharkdropship_nonce' ) ) {
            wp_die( esc_html__( 'Security check failed.', 'sharkdropship-aliexpress-woocommerce' ) );
        }
        
        // Check user capabilities
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have sufficient permissions.', 'sharkdropship-aliexpress-woocommerce' ) );
        }
        
        $page = isset( $_POST['page'] ) ? absint( $_POST['page'] ) : 1;
        $search = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';
        
        // Validate sort_by parameter
        $allowed_sort_fields = array( 'title', 'date', 'views', 'sales', 'revenue' );
        $sort_by = isset( $_POST['sort'] ) ? sanitize_text_field( wp_unslash( $_POST['sort'] ) ) : 'title';
        if ( ! in_array( $sort_by, $allowed_sort_fields, true ) ) {
            $sort_by = 'title';
        }
        
        // Validate sort_order parameter
        $allowed_sort_orders = array( 'ASC', 'DESC' );
        $sort_order = isset( $_POST['order'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_POST['order'] ) ) ) : 'ASC';
        if ( ! in_array( $sort_order, $allowed_sort_orders, true ) ) {
            $sort_order = 'ASC';
        }
        
        // Validate views_filter parameter
        $allowed_views_filters = array( '', '0-10', '11-50', '51-100', '100+' );
        $views_filter = isset( $_POST['views_filter'] ) ? sanitize_text_field( wp_unslash( $_POST['views_filter'] ) ) : '';
        if ( ! in_array( $views_filter, $allowed_views_filters, true ) ) {
            $views_filter = '';
        }
        
        $products = $this->get_sharkdropship_products( $page, $search, $sort_by, $sort_order, $views_filter );
        
        // Prepare products data for AJAX response
        $products_data = array();
        foreach ( $products as $product ) {
            $products_data[] = array(
                'ID' => $product->ID,
                'post_title' => $product->post_title,
                'post_date' => get_the_date( '', $product->ID ),
                'post_status' => $product->post_status,
                'guid' => get_permalink( $product->ID ),
                'productUrl' => get_post_meta( $product->ID, 'productUrl', true ),
                'views' => $this->get_sharkdropship_product_views( $product->ID ),
                'sales' => $this->get_sharkdropship_product_sales( $product->ID ),
                'revenue' => $this->get_sharkdropship_product_revenue( $product->ID )
            );
        }
        
        wp_send_json_success( $products_data );
    }
    
    /**
     * AJAX handler for updating views
     */
    public function sharkdropship_ajax_update_views() {
        // Verify nonce
        if ( ! wp_verify_nonce( $_POST['nonce'], 'sharkdropship_nonce' ) ) {
            wp_die( esc_html__( 'Security check failed.', 'sharkdropship-aliexpress-woocommerce' ) );
        }
        
        $product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
        
        if ( ! $product_id ) {
            wp_send_json_error( esc_html__( 'Invalid product ID.', 'sharkdropship-aliexpress-woocommerce' ) );
        }
        
        $current_views = get_post_meta( $product_id, 'product_views', true );
        $new_views = $current_views ? absint( $current_views ) + 1 : 1;
        
        update_post_meta( $product_id, 'product_views', $new_views );
        
        wp_send_json_success( array( 'views' => $new_views ) );
    }
    
    /**
     * AJAX handler for dismissing notices
     */
    public function sharkdropship_ajax_dismiss_notice() {
        // Verify nonce
        if ( ! wp_verify_nonce( $_POST['nonce'], 'sharkdropship_nonce' ) ) {
            wp_die( esc_html__( 'Security check failed.', 'sharkdropship-aliexpress-woocommerce' ) );
        }
        
        // Check user capabilities
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have sufficient permissions.', 'sharkdropship-aliexpress-woocommerce' ) );
        }
        
        $notice = isset( $_POST['notice'] ) ? sanitize_text_field( wp_unslash( $_POST['notice'] ) ) : '';
        
        // Validate notice parameter
        $allowed_notices = array( 'chrome_extension', 'reset_chrome_extension' );
        if ( ! in_array( $notice, $allowed_notices, true ) ) {
            wp_send_json_error( array( 'message' => 'Invalid notice type.' ) );
        }
        
        if ( $notice === 'chrome_extension' ) {
            update_user_meta( get_current_user_id(), 'sharkdropship_extension_notice_dismissed', true );
            wp_send_json_success( array( 'message' => 'Notice dismissed successfully.' ) );
        }
        
        if ( $notice === 'reset_chrome_extension' ) {
            delete_user_meta( get_current_user_id(), 'sharkdropship_extension_notice_dismissed' );
            wp_send_json_success( array( 'message' => 'Notice reset successfully.' ) );
        }
    }
} 