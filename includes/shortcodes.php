<?php

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Check if we should use minified assets
 * This checks if minified files exist (indicating we're using the dist version)
 * 
 * @return bool
 */
function cts_awards_use_minified_assets()
{
    $plugin_dir = defined('CTS_AWARDS_PLUGIN_DIR') ? CTS_AWARDS_PLUGIN_DIR : dirname(dirname(__FILE__)) . '/';
    $min_css_path = $plugin_dir . 'assets/css/cts-awards.min.css';
    $min_js_path = $plugin_dir . 'assets/js/cts-awards.min.js';

    $min_css_exists = file_exists($min_css_path);
    $min_js_exists = file_exists($min_js_path);

    // For debugging (can be removed in production)
    if (defined('WP_DEBUG') && WP_DEBUG) {
        error_log('CTS Awards: Checking for minified assets in ' . $plugin_dir . 'assets/');
        error_log('CTS Awards: CSS minified exists: ' . ($min_css_exists ? 'yes' : 'no'));
        error_log('CTS Awards: JS minified exists: ' . ($min_js_exists ? 'yes' : 'no'));
    }

    return $min_css_exists && $min_js_exists;
}

/**
 * Enqueue CTS Awards assets
 */
function cts_awards_enqueue_assets()
{
    // Determine if we should use minified assets
    $use_minified = cts_awards_use_minified_assets();
    $css_suffix = $use_minified ? '.min.css' : '.css';
    $js_suffix = $use_minified ? '.min.js' : '.js';

    // Enqueue dashicons for frontend use
    if (!wp_style_is('dashicons', 'enqueued')) {
        wp_enqueue_style('dashicons');
    }

    // Get plugin URL
    $plugin_url = defined('CTS_AWARDS_PLUGIN_URL') ? CTS_AWARDS_PLUGIN_URL : plugin_dir_url(dirname(__FILE__));
    $version = defined('CTS_AWARDS_VERSION') ? CTS_AWARDS_VERSION : '1.0.0';

    // Only enqueue if not already enqueued
    if (!wp_style_is('cts-awards-style', 'enqueued')) {
        wp_enqueue_style(
            'cts-awards-style',
            $plugin_url . 'assets/css/cts-awards' . $css_suffix,
            array('dashicons'),
            $version
        );
    }

    if (!wp_script_is('cts-awards-script', 'enqueued')) {
        wp_enqueue_script(
            'cts-awards-script',
            $plugin_url . 'assets/js/cts-awards' . $js_suffix,
            array('jquery'),
            $version,
            true
        );

        // Localize script with AJAX data and translatable strings
        wp_localize_script('cts-awards-script', 'ctsAwardsAjax', array(
            'restUrl' => rest_url('cts-awards/v1/awards'),
            'nonce' => wp_create_nonce('wp_rest'),
            'strings' => array(
                'loading' => __('Loading awards...', 'cts-awards'),
                'loadingMore' => __('Loading more awards...', 'cts-awards'),
                'noResults' => __('No awards found matching your criteria.', 'cts-awards'),
                'error' => __('Error loading awards. Please try again.', 'cts-awards'),
                'scrollToLoad' => __('Scroll down to load more awards...', 'cts-awards'),
                'showFilters' => __('Show Filters', 'cts-awards'),
                'hideFilters' => __('Hide Filters', 'cts-awards'),
                'recipient' => __('Recipient:', 'cts-awards'),
                'title' => __('Title:', 'cts-awards'),
                'organization' => __('Organization:', 'cts-awards'),
                'abstractTitle' => __('Abstract Title:', 'cts-awards'),
                'recipientPhoto' => __('Recipient photo', 'cts-awards'),
                'showMoreFor' => __('Show %d more recipients for %s', 'cts-awards'),
                'showLess' => __('Show less', 'cts-awards'),
                'moreRecipient' => __('more recipient', 'cts-awards'),
                'moreRecipients' => __('more recipients', 'cts-awards'),
                'awardRecipients' => __('Award Recipients', 'cts-awards'),
            )
        ));
    }
}

/**
 * Get available years from awards
 * 
 * @since 1.0.0
 * @return array Array of years
 */
function cts_awards_get_available_years()
{
    $years = array();

    // Check if ACF is available
    if (!function_exists('get_field')) {
        error_log('CTS Awards: ACF plugin is required but not available');
        return $years;
    }

    $awards = get_posts(array(
        'post_type' => 'awards',
        'post_status' => 'publish',
        'numberposts' => -1,
    ));

    foreach ($awards as $award) {
        $recipients = get_field('cts_awd_rcpts', $award->ID);
        if (is_array($recipients)) {
            foreach ($recipients as $recipient) {
                if (!empty($recipient['cts_awd_rcpt_year'])) {
                    $years[] = intval($recipient['cts_awd_rcpt_year']);
                }
            }
        }
    }

    $years = array_unique($years);
    rsort($years); // Sort years in descending order

    return $years;
}

/**
 * Get available award names
 * 
 * @return array Array of awards with ID and title
 */
function cts_awards_get_available_awards()
{
    $awards = get_posts(array(
        'post_type' => 'awards',
        'post_status' => 'publish',
        'numberposts' => -1,
        'orderby' => 'title',
        'order' => 'ASC',
    ));

    $award_data = array();
    foreach ($awards as $award) {
        $award_data[] = array(
            'id' => $award->ID,
            'title' => $award->post_title
        );
    }

    return $award_data;
}

/**
 * Get available award categories
 * 
 * @return array Array of categories with ID, name, and slug
 */
function cts_awards_get_available_categories()
{
    $terms = get_terms(array(
        'taxonomy' => 'award_category',
        'hide_empty' => true,
        'orderby' => 'name',
        'order' => 'ASC',
    ));

    $category_data = array();
    if (!is_wp_error($terms) && !empty($terms)) {
        foreach ($terms as $term) {
            $category_data[] = array(
                'id' => $term->term_id,
                'name' => $term->name,
                'slug' => $term->slug
            );
        }
    }

    return $category_data;
}

/**
 * CTS Awards Search Form Shortcode
 * 
 * Usage: [cts-awards form="true" year="all" post_id="" category="" search="" page="1" per_page="12" numberposts="-1"]
 * 
 * @param array $atts Shortcode attributes
 *   - form: true/false - Show form (true by default)
 *   - year: all by default, or specific year
 *   - post_id: none by default, or specific post ID to filter by
 *   - category: none by default, or specific category slug/ID to filter by
 *   - search: none by default, or specific search term
 *   - page: 1 by default, page number for pagination
 *   - per_page: 12 by default, number of posts per page (1-100)
 *   - numberposts: -1 by default, maximum number of posts to retrieve (-1 for all)
 */
function cts_awards_shortcode($atts)
{
    // Enqueue assets when shortcode is used
    cts_awards_enqueue_assets();

    // Set default attributes
    $atts = shortcode_atts(
        array(
            'form' => 'true',
            'year' => 'all',
            'post_id' => '',
            'category' => '',
            'search' => '',
            'page' => '1',
            'per_page' => '12',
            'numberposts' => '-1'
        ),
        $atts,
        'cts-awards'
    );

    // Convert form parameter to boolean
    $show_form = filter_var($atts['form'], FILTER_VALIDATE_BOOLEAN);

    // Process parameters (URL parameters override shortcode attributes)
    $year = !empty($_GET['year']) ? sanitize_text_field($_GET['year']) : sanitize_text_field($atts['year']);
    $post_id = !empty($_GET['post_id']) ? intval($_GET['post_id']) : (!empty($atts['post_id']) ? intval($atts['post_id']) : '');
    $category = !empty($_GET['category']) ? sanitize_text_field($_GET['category']) : sanitize_text_field($atts['category']);
    $search = !empty($_GET['search']) ? sanitize_text_field($_GET['search']) : sanitize_text_field($atts['search']);
    $page = max(1, !empty($_GET['page']) ? intval($_GET['page']) : intval($atts['page']));
    $per_page = max(1, min(100, !empty($_GET['per_page']) ? intval($_GET['per_page']) : intval($atts['per_page'])));
    $numberposts = !empty($_GET['numberposts']) ? intval($_GET['numberposts']) : intval($atts['numberposts']);

    // Generate API URL once for consistency
    $api_url = rest_url('cts-awards/v1/awards');

    // Start building output
    $output = '';

    // Add form if enabled
    if ($show_form) {
        $output .= '<div class="cts-awards-search-form">';
        $output .= '<form id="cts-awards-search" method="get" 
                        data-api-url="' . esc_url($api_url) . '"
                        data-current-year="' . esc_attr($year) . '"
                        data-current-post-id="' . esc_attr($post_id) . '"
                        data-current-category="' . esc_attr($category) . '"
                        data-current-search="' . esc_attr($search) . '"
                        data-current-page="' . esc_attr($page) . '"
                        data-current-per-page="' . esc_attr($per_page) . '"
                        data-current-numberposts="' . esc_attr($numberposts) . '">';

        // Search input field
        $output .= '<div class="form-group form-group-search">';
        $output .= '<label for="award-search" class="cts-awards-visually-hidden">' . esc_html__('Search Awards:', 'cts-awards') . '</label>';
        $output .= '<input type="text" id="award-search" name="search" 
                        value="' . esc_attr($search) . '" 
                        placeholder="' . esc_attr__('Search by name, organization, title, or keywords...', 'cts-awards') . '" 
                        class="form-control" />';
        // Toggle button for filters
        $output .= '<button type="button" id="toggle-filters" class="btn btn-toggle" aria-expanded="false">';
        $output .= '<span class="dashicons dashicons-arrow-down-alt2"></span>';
        $output .= '<span class="toggle-text">' . esc_html__('Show Filters', 'cts-awards') . '</span>';
        $output .= '</button>';
        $output .= '</div>';


        // Collapsible filters container
        $output .= '<div id="collapsible-filters" class="collapsible-filters" style="display: none;">';

        // Award dropdown
        $output .= '<div class="form-group">';
        $output .= '<label for="award-select">' . esc_html__('Filter by Award:', 'cts-awards') . '</label>';
        $output .= '<select id="award-select" name="post_id">';
        $output .= '<option value=""' . selected($post_id, '', false) . '>' . esc_html__('All Awards', 'cts-awards') . '</option>';

        // Get available awards
        $available_awards = cts_awards_get_available_awards();
        foreach ($available_awards as $award) {
            $output .= '<option value="' . esc_attr($award['id']) . '"' . selected($post_id, $award['id'], false) . '>' . esc_html($award['title']) . '</option>';
        }

        $output .= '</select>';
        $output .= '</div>';

        // Year dropdown
        $output .= '<div class="form-group">';
        $output .= '<label for="award-year">' . esc_html__('Filter by Year:', 'cts-awards') . '</label>';
        $output .= '<select id="award-year" name="year">';
        $output .= '<option value="all"' . selected($year, 'all', false) . '>' . esc_html__('All Years', 'cts-awards') . '</option>';

        // Get available years from awards
        $available_years = cts_awards_get_available_years();
        foreach ($available_years as $available_year) {
            $output .= '<option value="' . esc_attr($available_year) . '"' . selected($year, $available_year, false) . '>' . esc_html($available_year) . '</option>';
        }

        $output .= '</select>';
        $output .= '</div>';

        // Category dropdown
        $output .= '<div class="form-group">';
        $output .= '<label for="award-category">' . esc_html__('Filter by Category:', 'cts-awards') . '</label>';
        $output .= '<select id="award-category" name="category">';
        $output .= '<option value=""' . selected($category, '', false) . '>' . esc_html__('All Categories', 'cts-awards') . '</option>';

        // Get available categories
        $available_categories = cts_awards_get_available_categories();
        foreach ($available_categories as $cat) {
            $output .= '<option value="' . esc_attr($cat['slug']) . '"' . selected($category, $cat['slug'], false) . '>' . esc_html($cat['name']) . '</option>';
        }

        $output .= '</select>';
        $output .= '</div>';

        // Hidden page field for pagination
        $output .= '<input type="hidden" id="award-page" name="page" value="' . esc_attr($page) . '" />';

        // Close collapsible filters container
        $output .= '</div>';

        // Submit button
        $output .= '<div class="form-group">';
        $output .= '<button type="submit" class="btn btn-primary">' . esc_html__('Search Awards', 'cts-awards') . '</button>';
        $output .= '<button type="button" class="btn btn-secondary" id="reset-filters">' . esc_html__('Reset Filters', 'cts-awards') . '</button>';
        $output .= '</div>';

        $output .= '</form>';
        $output .= '</div>';
    }

    // Add awards display container - JavaScript will populate this via REST API
    $output .= '<div class="cts-awards-results"';

    // If form is not shown, add data attributes to results container for JavaScript to access
    if (!$show_form) {
        $output .= ' data-api-url="' . esc_url($api_url) . '"';
        $output .= ' data-current-year="' . esc_attr($year) . '"';
        $output .= ' data-current-post-id="' . esc_attr($post_id) . '"';
        $output .= ' data-current-category="' . esc_attr($category) . '"';
        $output .= ' data-current-search="' . esc_attr($search) . '"';
        $output .= ' data-current-page="' . esc_attr($page) . '"';
        $output .= ' data-current-per-page="' . esc_attr($per_page) . '"';
        $output .= ' data-current-numberposts="' . esc_attr($numberposts) . '"';
    }

    $output .= '>';
    $output .= '<div class="cts-loading"><p>' . esc_html__('Loading awards...', 'cts-awards') . '</p></div>';
    $output .= '</div>';

    return $output;
}

// Register the shortcode
add_shortcode('cts-awards', 'cts_awards_shortcode');
