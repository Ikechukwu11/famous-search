<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
/**
 * Plugin Name: Famous Search Plugin
 * Description: Tracks and displays famous search terms on your WordPress site
 * Version: 1.1.0
 * Author: Ikechukwu11
 * Author URI: https://github.com/Ikechkwu11
 * Requires at least: 5.8
 * Tested up to: 6.8
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

class FamousSearchPlugin
{

    private $table_name;

    public function __construct()
    {
        global $wpdb;
        $this->table_name = $wpdb->prefix . 'famous_searches';

        // Register activation hook
        register_activation_hook(__FILE__, array($this, 'activate'));

        // Register deactivation hook
        register_deactivation_hook(__FILE__, array($this, 'deactivate'));

        // Initialize plugin
        add_action('plugins_loaded', array($this, 'init'));
    }

    public function activate()
    {
        $this->create_table();
    }

    public function deactivate()
    {
        // Clean up if needed
    }

    private function create_table()
    {
        global $wpdb;

        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE {$this->table_name} (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            keyword varchar(255) NOT NULL,
            search_count mediumint(9) NOT NULL DEFAULT 0,
            last_searched datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY keyword (keyword)
        ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
    }

    public function init()
    {
        // Track searches
        add_action('template_redirect', array($this, 'track_search'));

        // Track AJAX searches from JetSmartFilters
        add_action('wp_ajax_jet_smart_filters', array($this, 'track_search'));

        add_action('wp_ajax_nopriv_jet_smart_filters', array($this, 'track_search'));

        //add_filter( 'jet-smart-filters/query/final-query',array($this, 'track_search'));

        // Register shortcode
        add_shortcode('famous_searches', array($this, 'famous_searches_shortcode'));

        // Admin menu
        add_action('admin_menu', array($this, 'add_admin_menu'));

        // Admin styles and scripts
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_assets'));
    }

    public function track_search()
    {
        if (is_admin()) {
            return;
        }

        $search_query = $this->detect_search_query();

        if (!empty($search_query)) {
            $this->update_search_count($search_query);
        }
    }

    private function detect_search_query()
    {
        // 1. Check WordPress default search
        if (is_search()) {
            $query = get_search_query();
            if (!empty($query)) {
                return $query;
            }
        }

        // 2. Check common search query parameters
        $search_params = array(
            's',
            '_s',
            'search',
            'q',
            'keyword',
            'searchterm',
            'query'
        );

        $search_params = apply_filters('famous_searches_query_params', $search_params);

        foreach ($search_params as $param) {
            if (isset($_GET[$param]) && !empty($_GET[$param])) {
                $query = sanitize_text_field($_GET[$param]);
                if (!empty($query)) {
                    return $query;
                }
            }
        }

        // 2b. Check JetSmartFilters AJAX POST query
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['query']) && is_array($_POST['query'])) {
            foreach ($_POST['query'] as $key => $value) {
                // JetSmartFilters search key usually contains "__s_query" or "search"
                if ((strpos($key, '__s_query') !== false || strpos($key, 'search') !== false) && !empty($value)) {
                    $query = sanitize_text_field($value);
                    if (!empty($query)) {
                        return $query;
                    }
                }
            }
        }

        // 3. Check custom query vars
        global $wp_query;
        $query_vars = $wp_query->query_vars;

        $custom_search_vars = apply_filters('famous_searches_query_vars', array(
            'search_keyword',
            'search_term',
            'search_query'
        ));

        foreach ($custom_search_vars as $var) {
            if (isset($query_vars[$var]) && !empty($query_vars[$var])) {
                $query = sanitize_text_field($query_vars[$var]);
                if (!empty($query)) {
                    return $query;
                }
            }
        }

        // 4. Check POST requests
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            foreach ($search_params as $param) {
                if (isset($_POST[$param]) && !empty($_POST[$param])) {
                    $query = sanitize_text_field($_POST[$param]);
                    if (!empty($query)) {
                        return $query;
                    }
                }
            }
        }

        return '';
    }

    private function update_search_count($keyword)
    {
        global $wpdb;

        // Sanitize keyword
        $keyword = sanitize_text_field($keyword);
        $keyword = trim($keyword);

        if (empty($keyword)) {
            return;
        }

        // Check if keyword exists
        $existing = $wpdb->get_var(
            $wpdb->prepare("SELECT id FROM {$this->table_name} WHERE keyword = %s", $keyword)
        );

        if ($existing) {
            // Update count
            $wpdb->query(
                $wpdb->prepare(
                    "UPDATE {$this->table_name} SET search_count = search_count + 1, last_searched = NOW() WHERE keyword = %s",
                    $keyword
                )
            );
        } else {
            // Insert new keyword
            $wpdb->insert(
                $this->table_name,
                array(
                    'keyword' => $keyword,
                    'search_count' => 1,
                    'last_searched' => current_time('mysql')
                ),
                array('%s', '%d', '%s')
            );
        }
    }

    public function famous_searches_shortcode($atts)
    {
        $atts = shortcode_atts(array(
            'limit' => 10,
            'orderby' => 'search_count',
            'order' => 'DESC',
            'show_count' => false,
            'min_count' => 1,
            'css_class' => 'famous-searches'
        ), $atts, 'famous_searches');

        $searches = $this->get_famous_searches(
            intval($atts['limit']),
            $atts['orderby'],
            $atts['order'],
            intval($atts['min_count'])
        );

        if (empty($searches)) {
            return;
            //return '<p>No famous searches yet.</p>';
        }
        $output = '<div class="famous-search-wrapper" style="display:flex;flex-direction:row;flex-wrap:wrap;align-items:center;">';
        $output .= '<strong>Popular Search: </strong>';
        $output .= '<ul class="' . esc_attr($atts['css_class']) . '">';
        $output .= '<style>

        ul.famous-searches {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            list-style: none;
            margin:0;
			margin-left: -30px;
        }
        ul.famous-searches li {
            padding: 6px;
            cursor:pointer;
            background-color: #f1f2f3!important;
            font-family: "DM Sans", Sans-serif;
            font-size: 14px;
            font-weight: 500;
            border-radius: 6px;
        }

        .famous-searches li a
        {
            color: #6a6e74!important;
        }

		@media(max-width:767px){
			.famous-search-wrapper {
				flex-direction:column;
				justify-content:center;
			}
		}
        </style>';
        foreach ($searches as $search) {
            $search_url = home_url('/?page_id=19275&_s=' . urlencode($search->keyword));
            $output .= '<li>';
            //$output .= '<a onclick="return document.querySelector(`.search-filter-input-text__input`).value=`' . esc_attr($search->keyword) . '`" href="' . esc_url($search_url) . '" title="Search for: ' . esc_attr($search->keyword) . '">';
            $output .= '<a style="cursor:pointer;" onclick="
                (function() {
                    // 1. Define list of possible provider keys
                    const potentialKeys = [\'epro-loop-builder/default\', \'epro-loop-builder/my-loop-grid\'];

                    // 2. Find the first key that actually exists in the current page state
                    const activeKey = potentialKeys.find(key =>
                        window.JetSmartFilters &&
                        window.JetSmartFilters.filterGroups &&
                        window.JetSmartFilters.filterGroups[key]
                    );

                    if (!activeKey) return;

                    const filterGroup = window.JetSmartFilters.filterGroups[activeKey];
                    if (!filterGroup || !filterGroup.filters) return;

                    // 3. Find the search filter instance
                    const searchFilter = filterGroup.filters.find(f => f.name === \'search\');

                    if (searchFilter) {
                        const newVal = \'' . esc_js($search->keyword) . '\';

                        // 4. Update the visual input field
                        if (searchFilter.$searchInput && searchFilter.$searchInput.length) {
                            searchFilter.$searchInput.val(newVal);
                        }

                        // 5. Update state and trigger AJAX
                        searchFilter.setData(newVal);
                        searchFilter.wasChanged();
                        filterGroup.apply(\'ajax\');
                    }
                })();
            ">';
            $output .= esc_html($search->keyword);
            $output .= '</a>';



            if ($atts['show_count']) {
                $output .= ' <span class="search-count">(' . intval($search->search_count) . ')</span>';
            }

            $output .= '</li>';
        }

        $output .= '</ul>';
        $output .= '</div>';

        return $output;
    }

    private function get_famous_searches($limit = 6, $orderby = 'search_count', $order = 'DESC', $min_count = 1)
    {
        global $wpdb;

        $allowed_orderby = array('search_count', 'last_searched', 'keyword');
        $allowed_order = array('ASC', 'DESC');

        $orderby = in_array($orderby, $allowed_orderby) ? $orderby : 'search_count';
        $order = in_array(strtoupper($order), $allowed_order) ? strtoupper($order) : 'DESC';

        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$this->table_name}
                WHERE search_count >= %d
                ORDER BY {$orderby} {$order}
                LIMIT %d",
                $min_count,
                $limit
            )
        );
    }

    public function add_admin_menu()
    {
        add_menu_page(
            'Famous Searches',
            'Famous Searches',
            'manage_options',
            'famous-searches',
            array($this, 'admin_page'),
            'dashicons-search',
            100.23244
        );
    }

    public function admin_page()
    {
?>
        <div class="wrap">
            <h1>Famous Searches</h1>
            <button type="button" class="page-title-action" id="famous-searches-help-btn">
                <span class="dashicons dashicons-editor-help"></span>
                Shortcode
            </button>

            <!-- Help Modal -->
            <div id="famous-searches-modal" class="famous-searches-modal" style="display:none;">
                <div class="famous-searches-modal-content">
                    <div class="famous-searches-modal-header">
                        <h2>Shortcode Usage Examples</h2>
                        <span class="famous-searches-close">&times;</span>
                    </div>
                    <div class="famous-searches-modal-body">
                        <div class="famous-searches-tabs">
                            <button class="famous-searches-tablink active" data-tab="basic">Basic Usage</button>
                            <button class="famous-searches-tablink" data-tab="advanced">Advanced</button>
                        </div>

                        <div class="famous-searches-tabcontent active" id="basic-tab">
                            <h3>Basic Shortcode Examples</h3>
                            <div class="example-box">
                                <h4>Default Usage (Top 6 searches)</h4>
                                <code>[famous_searches]</code>
                                <p>Displays the top 6 most searched keywords.</p>
                            </div>

                            <div class="example-box">
                                <h4>Show Search Counts</h4>
                                <code>[famous_searches show_count="true"]</code>
                                <p>Shows the number of times each keyword was searched.</p>
                            </div>

                            <div class="example-box">
                                <h4>Custom Number of Results</h4>
                                <code>[famous_searches limit="5"]</code>
                                <p>Displays the top 5 most popular searches.</p>
                            </div>
                        </div>

                        <div class="famous-searches-tabcontent" id="advanced-tab">
                            <h3>Advanced Options</h3>
                            <div class="example-box">
                                <h4>Order by Recent Searches</h4>
                                <code>[famous_searches orderby="last_searched" order="DESC"]</code>
                                <p>Shows the most recently searched terms first.</p>
                            </div>

                            <div class="example-box">
                                <h4>Minimum Search Count</h4>
                                <code>[famous_searches min_count="3"]</code>
                                <p>Only shows keywords that were searched at least 3 times.</p>
                            </div>

                            <div class="example-box">
                                <h4>Alphabetical Order</h4>
                                <code>[famous_searches orderby="keyword" order="ASC"]</code>
                                <p>Displays keywords in alphabetical order.</p>
                            </div>

                            <div class="example-box">
                                <h4>Combination Example</h4>
                                <code>[famous_searches limit="8" show_count="true" min_count="2" orderby="search_count" order="DESC"]</code>
                                <p>Shows top 8 keywords with counts, minimum 2 searches, ordered by popularity.</p>
                            </div>
                        </div>
                    </div>
                    <!-- <div class="famous-searches-modal-footer">
                        <button class="button button-primary famous-searches-close-btn">Got it!</button>
                    </div> -->
                </div>
            </div>

            <?php
            // Handle bulk actions
            if (isset($_POST['action']) || isset($_POST['action2'])) {
                $this->handle_bulk_actions();
            }

            // Handle single delete
            if (isset($_GET['delete'])) {
                $this->delete_search(intval($_GET['delete']));
                $_SESSION['famous_notice'] = [
                    'type' => 'success',
                    'message' => 'Search term deleted successfully.',
                ];
                wp_redirect(remove_query_arg(['delete', '_wpnonce']));
                exit;
                // echo '<div class="notice notice-success"><p>Search term deleted successfully.</p></div>';
            }

            // Handle single reset
            if (isset($_GET['reset'])) {
                $this->reset_counts(intval($_GET['reset']));
                $_SESSION['famous_notice'] = [
                    'type' => 'success',
                    'message' => 'Search term count reset successfully.',
                ];
                wp_redirect(remove_query_arg(['reset', '_wpnonce']));
                exit;
                //echo '<div class="notice notice-success"><p>Search term count reset successfully.</p></div>';
            }

            if (!empty($_SESSION['famous_notice'])) {
                $notice = $_SESSION['famous_notice'];
                $type = esc_attr($notice['type']); // success, error, warning, info
                $message = esc_html($notice['message']);

                echo "<div class='notice notice-{$type} is-dismissible'><p>{$message}</p></div>";

                unset($_SESSION['famous_notice']); // clear it after showing
            }
            ?>

            <form method="post" action="">
                <?php wp_nonce_field('bulk-famous-searches'); ?>
                <?php
                $famous_searches_list = new Famous_Searches_List_Table();
                $famous_searches_list->prepare_items();
                $famous_searches_list->display();
                ?>
            </form>
        </div>
<?php
    }

    private function handle_bulk_actions()
    {
        if (!current_user_can('manage_options')
            //|| !check_admin_referer('bulk-famous-searches')
        ) {
            return;
        }

        $action = isset($_POST['action']) ? $_POST['action'] : (isset($_POST['action2']) ? $_POST['action2'] : '');
        $search_ids = isset($_POST['search_ids']) ? array_map('intval', $_POST['search_ids']) : array();

        if (empty($search_ids) || $action === '-1') {
            return;
        }

        switch ($action) {
            case 'delete':
                $this->bulk_delete_searches($search_ids);
                echo '<div class="notice notice-success"><p>Selected search terms deleted successfully.</p></div>';
                break;
            case 'reset':
                $this->bulk_reset_counts($search_ids);
                echo '<div class="notice notice-success"><p>Search counts reset successfully.</p></div>';
                break;
        }
    }

    private function bulk_delete_searches($ids)
    {
        global $wpdb;
        if (empty($ids)) return;

        $placeholders = implode(',', array_fill(0, count($ids), '%d'));
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$this->table_name} WHERE id IN ($placeholders)",
                $ids
            )
        );
    }

    private function bulk_reset_counts($ids)
    {
        global $wpdb;
        if (empty($ids)) return;

        $placeholders = implode(',', array_fill(0, count($ids), '%d'));
        $wpdb->query(
            $wpdb->prepare(
                "UPDATE {$this->table_name} SET search_count = 0 WHERE id IN ($placeholders)",
                $ids
            )
        );
    }

    private function delete_search($id)
    {
        global $wpdb;
        $wpdb->delete($this->table_name, array('id' => $id), array('%d'));
    }

    private function reset_counts($id)
    {
        global $wpdb;

        $table = $this->table_name;

        $wpdb->query(
            $wpdb->prepare(
                "UPDATE {$table} SET search_count = 0 WHERE id = %d",
                $id
            )
        );
    }


    public function enqueue_admin_assets($hook)
    {
        if ($hook !== 'toplevel_page_famous-searches') {
            return;
        }
        wp_enqueue_script('famous-searches-admin', plugin_dir_url(__FILE__) . 'admin.js', array('jquery'), '1.0.0', true);
        wp_enqueue_style('famous-searches-admin', plugin_dir_url(__FILE__) . 'admin.css');
    }
}

// Include list table class
if (!class_exists('WP_List_Table')) {
    require_once(ABSPATH . 'wp-admin/includes/class-wp-list-table.php');
}

class Famous_Searches_List_Table extends WP_List_Table
{

    public function __construct()
    {
        parent::__construct(array(
            'singular' => 'search',
            'plural' => 'searches',
            'ajax' => false
        ));
    }

    public function get_columns()
    {
        return array(
            'cb' => '<input type="checkbox" />',
            'keyword' => 'Keyword',
            'search_count' => 'Search Count',
            'last_searched' => 'Last Searched'
        );
    }

    public function get_sortable_columns()
    {
        return array(
            'keyword' => array('keyword', false),
            'search_count' => array('search_count', true),
            'last_searched' => array('last_searched', true)
        );
    }

    public function prepare_items()
    {
        global $wpdb;

        $per_page = 20;
        $current_page = $this->get_pagenum();
        $offset = ($current_page - 1) * $per_page;

        // Handle search
        $search = isset($_REQUEST['s']) ? sanitize_text_field($_REQUEST['s']) : '';

        // Build query
        $where = '';
        if (!empty($search)) {
            $where = $wpdb->prepare(" WHERE keyword LIKE %s", '%' . $wpdb->esc_like($search) . '%');
        }

        // Get orderby and order
        $orderby = isset($_GET['orderby']) ? $_GET['orderby'] : 'search_count';
        $order = isset($_GET['order']) ? $_GET['order'] : 'DESC';

        $allowed_orderby = array('keyword', 'search_count', 'last_searched');
        $orderby = in_array($orderby, $allowed_orderby) ? $orderby : 'search_count';
        $order = in_array(strtoupper($order), array('ASC', 'DESC')) ? $order : 'DESC';

        // Get total items
        $total_items = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}famous_searches" . $where);

        // Get items
        $this->items = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}famous_searches
                {$where}
                ORDER BY {$orderby} {$order}
                LIMIT %d OFFSET %d",
                $per_page,
                $offset
            )
        );

        $this->set_pagination_args(array(
            'total_items' => $total_items,
            'per_page' => $per_page,
            'total_pages' => ceil($total_items / $per_page)
        ));

        $this->_column_headers = array($this->get_columns(), array(), $this->get_sortable_columns());
    }

    public function column_default($item, $column_name)
    {
        switch ($column_name) {
            case 'keyword':
                return esc_html($item->keyword);
            case 'search_count':
                return number_format($item->search_count);
            case 'last_searched':
                return date_i18n(get_option('date_format') . ' ' . get_option('time_format'), strtotime($item->last_searched));
            default:
                return print_r($item, true);
        }
    }

    public function column_cb($item)
    {
        return sprintf(
            '<input type="checkbox" name="search_ids[]" value="%s" />',
            $item->id
        );
    }

    public function column_keyword($item)
    {
        $delete_url = wp_nonce_url(
            add_query_arg(array('delete' => $item->id)),
            'delete_search_' . $item->id
        );

        $reset_url = wp_nonce_url(
            add_query_arg(array('reset' => $item->id)),
            'reset_counts_' . $item->id
        );

        $actions = array(
            'delete' => sprintf('<a href="%s" onclick="return confirm(\'Are you sure you want to delete this search term?\')">Delete</a>', $delete_url),
            'reset' => sprintf('<a href="%s" onclick="return confirm(\'Are you sure you want to reset the count for this search term?\')">Reset Count</a>', $reset_url)
        );

        return sprintf(
            '%s %s',
            esc_html($item->keyword),
            $this->row_actions($actions)
        );
    }

    public function get_bulk_actions()
    {
        return array(
            'delete' => 'Delete',
            'reset' => 'Reset Count'
        );
    }
}

// Initialize plugin
new FamousSearchPlugin();
