<?php
// This file is part of Moodle - http://moodle.org/

/**
 * Library functions for local_leduconx.
 *
 * Hooks into the leducon nav bar to add Advanced Analytics items.
 *
 * @package   local_leduconx
 * @copyright 2024 Liberty Education Resources
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Hook called before every page render — initializes client-side time tracking.
 */
function local_leduconx_before_standard_html_head(): string {
    global $PAGE, $COURSE, $USER;

    if (!isloggedin() || isguestuser()) {
        return '';
    }

    // Check if tracking is enabled.
    $enabled = get_config('local_leduconx', 'tracking_enabled');
    if ($enabled === '0') {
        return '';
    }

    $courseid = isset($COURSE->id) ? (int)$COURSE->id : 0;
    $page = $PAGE->url ? $PAGE->url->get_path() : '';

    $ajaxinterval = (int)get_config('local_leduconx', 'tracking_interval') ?: 30;
    $inactivity   = (int)get_config('local_leduconx', 'tracking_inactivity') ?: 300;

    $PAGE->requires->js_call_amd('local_leduconx/tracking', 'init', [[
        'courseid'      => $courseid,
        'page'          => $page,
        'param'         => 0,
        'ajax_interval' => $ajaxinterval,
        'inactivity'    => $inactivity,
    ]]);

    return '';
}

/**
 * Add Advanced Analytics node to Moodle's global navigation.
 */
function local_leduconx_extend_navigation(global_navigation $nav) {
    global $USER;

    if (!isloggedin() || isguestuser()) {
        return;
    }

    $ctx = context_system::instance();
    if (!has_capability('local/leduconx:viewanalytics', $ctx)) {
        return;
    }

    $node = navigation_node::create(
        get_string('nav_advanced', 'local_leduconx'),
        new moodle_url('/local/leduconx/analytics/engagement.php'),
        navigation_node::TYPE_CUSTOM, null,
        'local_leduconx_analytics',
        new pix_icon('i/report', '')
    );

    // Try to add under the leducon dashboard node.
    $leducon = $nav->find('local_leducon_dashboard', navigation_node::TYPE_CUSTOM);
    if ($leducon) {
        $leducon->add_node($node);
    } else {
        $home = $nav->find('home', navigation_node::TYPE_SYSTEM);
        if ($home) {
            $home->add_node($node);
        } else {
            $nav->add_node($node);
        }
    }
}

/**
 * Build the Advanced Analytics nav items for the leducon nav bar.
 *
 * Called by leducon's nav renderer to inject additional dropdown items.
 * If leducon doesn't call this, the pages render their own nav.
 *
 * @return array Nav items for the Advanced Analytics dropdown
 */
function local_leduconx_get_nav_items(): array {
    $ctx = context_system::instance();
    $items = [];

    if (has_capability('local/leduconx:viewanalytics', $ctx)) {
        $items[] = [
            'url'   => new moodle_url('/local/leduconx/analytics/funnel.php'),
            'label' => get_string('nav_funnel', 'local_leduconx'),
            'key'   => 'x_funnel',
        ];
        $items[] = [
            'url'   => new moodle_url('/local/leduconx/analytics/engagement.php'),
            'label' => get_string('nav_engagement', 'local_leduconx'),
            'key'   => 'x_engagement',
        ];
        $items[] = [
            'url'   => new moodle_url('/local/leduconx/analytics/cohort.php'),
            'label' => get_string('nav_cohort', 'local_leduconx'),
            'key'   => 'x_cohort',
        ];
        $items[] = [
            'url'   => new moodle_url('/local/leduconx/analytics/benchmark.php'),
            'label' => get_string('nav_benchmark', 'local_leduconx'),
            'key'   => 'x_benchmark',
        ];
    }

    if (has_capability('local/leduconx:viewpredictive', $ctx)) {
        $items[] = [
            'url'   => new moodle_url('/local/leduconx/analytics/predictive.php'),
            'label' => get_string('nav_predictive', 'local_leduconx'),
            'key'   => 'x_predictive',
        ];
    }

    if (has_capability('local/leduconx:viewrealtime', $ctx)) {
        $items[] = [
            'url'   => new moodle_url('/local/leduconx/analytics/realtime.php'),
            'label' => get_string('nav_realtime', 'local_leduconx'),
            'key'   => 'x_realtime',
        ];
    }

    return $items;
}

/**
 * Render the Advanced Analytics sub-navigation bar.
 *
 * Standalone nav for leduconx pages — used when leducon's nav bar
 * doesn't natively support extension dropdowns.
 *
 * @param string $activepage  Active page key (e.g. 'x_funnel')
 */
function local_leduconx_render_subnav(string $activepage = ''): void {
    $items = local_leduconx_get_nav_items();
    if (empty($items)) {
        return;
    }

    echo '<div class="leduconx-subnav mb-3">';
    echo '<nav class="nav nav-pills">';
    foreach ($items as $item) {
        $active = ($item['key'] === $activepage) ? ' active' : '';
        $url = $item['url']->out(false);
        echo '<a class="nav-link' . $active . '" href="' . s($url) . '">'
            . s($item['label']) . '</a>';
    }
    echo '</nav>';
    echo '</div>';
}
