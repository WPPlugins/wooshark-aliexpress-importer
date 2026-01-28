/**
 * Admin JavaScript for Sharkdropship for AliExpress and WooCommerce
 *
 * @package Sharkdropship_AliExpress_WooCommerce
 */

(function($) {
    'use strict';

    $(document).ready(function() {
        
        // Handle Chrome Extension Notice
        $('#dismiss-notice').on('click', function() {
            $('.aliexpress-extension-notice').fadeOut(300, function() {
                $(this).remove();
            });
            
            // Save dismissal preference
            $.ajax({
                url: sharkdropship_ajax.ajax_url,
                type: 'POST',
                data: {
                    action: 'sharkdropship_dismiss_notice',
                    nonce: sharkdropship_ajax.nonce,
                    notice: 'chrome_extension'
                }
            });
        });
        
        $('#download-extension').on('click', function(e) {
            e.preventDefault();
            // Open the actual Chrome Web Store extension page
            window.open('https://chromewebstore.google.com/detail/sharkdropship-affiliate-f/djllcpoailebhlpeligendbbhommfnin?authuser=5&hl=en', '_blank');
        });
        
        $('#download-extension-no-products').on('click', function(e) {
            e.preventDefault();
            // Open the actual Chrome Web Store extension page
            window.open('https://chromewebstore.google.com/detail/sharkdropship-affiliate-f/djllcpoailebhlpeligendbbhommfnin?authuser=5&hl=en', '_blank');
        });
        
        $('#watch-install-video-no-products').on('click', function(e) {
            e.preventDefault();
            // Open the installation tutorial video
            window.open('https://youtu.be/8OI6xsg43ys', '_blank');
        });
        
        $('#learn-more').on('click', function(e) {
            e.preventDefault();
            // Open the demo video
            window.open('https://youtu.be/8OI6xsg43ys', '_blank');
        });
        
        // Handle "Show Chrome Extension Notice" link
        $('#show-extension-notice').on('click', function(e) {
            e.preventDefault();
            
            // Reset the notice dismissal
            $.ajax({
                url: sharkdropship_ajax.ajax_url,
                type: 'POST',
                data: {
                    action: 'sharkdropship_dismiss_notice',
                    nonce: sharkdropship_ajax.nonce,
                    notice: 'reset_chrome_extension'
                },
                success: function(response) {
                    if (response.success) {
                        // Reload the page to show the notice
                        location.reload();
                    }
                }
            });
        });
        
        // Handle real-time search
        var searchTimeout;
        $('#search').on('input', function() {
            clearTimeout(searchTimeout);
            var searchQuery = $(this).val();
            
            searchTimeout = setTimeout(function() {
                updateProductsList();
            }, 500);
        });
        
        // Handle sort changes
        $('#sort, #views_filter').on('change', function() {
            updateProductsList();
        });
        
        // Handle order changes
        $('select[name="order"]').on('change', function() {
            updateProductsList();
        });
        
        // Function to update products list via AJAX
        function updateProductsList() {
            var searchQuery = $('#search').val();
            var sortBy = $('#sort').val();
            var sortOrder = $('select[name="order"]').val();
            var viewsFilter = $('#views_filter').val();
            
            // Show loading indicator
            $('.wp-list-table tbody').html('<tr><td colspan="5" class="loading">' + sharkdropship_ajax.strings.loading + '</td></tr>');
            
            $.ajax({
                url: sharkdropship_ajax.ajax_url,
                type: 'POST',
                data: {
                    action: 'sharkdropship_get_products',
                    nonce: sharkdropship_ajax.nonce,
                    search: searchQuery,
                    sort: sortBy,
                    order: sortOrder,
                    views_filter: viewsFilter,
                    page: 1
                },
                success: function(response) {
                    if (response.success) {
                        displayProducts(response.data);
                                    } else {
                    $('.wp-list-table tbody').html('<tr><td colspan="5" class="error">' + sharkdropship_ajax.strings.error + '</td></tr>');
                }
            },
            error: function() {
                $('.wp-list-table tbody').html('<tr><td colspan="5" class="error">' + sharkdropship_ajax.strings.error + '</td></tr>');
            }
            });
        }
        
        // Function to display products
        function displayProducts(products) {
            var tbody = $('.wp-list-table tbody');
            tbody.empty();
            
            if (products.length === 0) {
                tbody.html('<tr><td colspan="5">' + sharkdropship_ajax.strings.no_products + '</td></tr>');
                return;
            }
            
            $.each(products, function(index, product) {
                var productUrl = product.productUrl || '';
                var views = product.views || 0;
                var sales = product.sales || 0;
                var revenue = product.revenue || 0;
                var editUrl = ajaxurl + '?post=' + product.ID + '&action=edit';
                var previewUrl = product.guid;
                var status = product.post_status || 'publish';
                
                var row = '<tr>' +
                    '<td class="column-title">' +
                        '<div class="product-title-flex" style="display:flex;align-items:center;">' +
                            '<div class="product-thumb-admin-wrapper">' +
                                '<div class="product-thumb-admin-img product-thumb-admin-placeholder">?</div>' +
                            '</div>' +
                            '<div>' +
                                '<strong><a href="' + editUrl + '" class="row-title">' + product.post_title + '</a></strong>' +
                                '<div class="row-actions">' +
                                    '<span class="id">ID: ' + product.ID + '</span> | ' +
                                    '<span class="date">' + product.post_date + '</span>' +
                                '</div>' +
                            '</div>' +
                        '</div>' +
                    '</td>' +
                    '<td class="column-status">' +
                        '<span class="post-state">' + status.charAt(0).toUpperCase() + status.slice(1) + '</span>' +
                    '</td>' +
                    '<td class="column-views">' +
                        '<span class="views-count" data-product-id="' + product.ID + '">' + views + '</span>' +
                    '</td>' +
                    '<td class="column-sales">' +
                        '<div class="sales-info">' +
                            '<span class="sales-count" data-product-id="' + product.ID + '">' + sales + '</span>';
                
                if (revenue > 0) {
                    row += '<div class="sales-revenue"><small>' + sharkdropship_ajax.strings.currency_symbol + parseFloat(revenue).toFixed(2) + '</small></div>';
                }
                
                row += '</div></td>' +
                    '<td class="column-actions">';
                
                if (productUrl) {
                    row += '<a href="' + productUrl + '" target="_blank" class="button button-small button-aliexpress">' +
                           '<span class="dashicons dashicons-external"></span> ' + sharkdropship_ajax.strings.open_aliexpress + '</a>';
                }
                
                row += '<a href="' + editUrl + '" class="button button-small button-edit">' +
                       '<span class="dashicons dashicons-edit"></span> ' + sharkdropship_ajax.strings.edit + '</a>' +
                       '<a href="' + previewUrl + '" target="_blank" class="button button-small button-preview">' +
                       '<span class="dashicons dashicons-visibility"></span> ' + sharkdropship_ajax.strings.preview + '</a>' +
                       '</td></tr>';
                
                tbody.append(row);
            });
        }
        
        // Handle pagination clicks - let PHP handle pagination naturally
        $(document).on('click', '.tablenav-pages a', function(e) {
            // Allow normal navigation, don't prevent default
            // This ensures PHP pagination works correctly
        });
        
        // Add strings to localized data
        if (typeof sharkdropship_ajax !== 'undefined') {
            sharkdropship_ajax.strings = sharkdropship_ajax.strings || {};
            sharkdropship_ajax.strings.no_products = 'No products found.';
            sharkdropship_ajax.strings.open_aliexpress = 'Open AliExpress';
            sharkdropship_ajax.strings.edit = 'Edit';
            sharkdropship_ajax.strings.preview = 'Preview';
        }
        
    });

})(jQuery); 