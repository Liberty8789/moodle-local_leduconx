<?php
// This file is part of Moodle - http://moodle.org/

/**
 * Real-time dashboard page.
 *
 * @package   local_leduconx
 * @copyright 2024 Liberty Education Resources
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->dirroot . '/local/leduconx/lib.php');

require_login();
$ctx = context_system::instance();
require_capability('local/leduconx:viewrealtime', $ctx);

$PAGE->set_context($ctx);
$PAGE->set_url(new moodle_url('/local/leduconx/analytics/realtime.php'));
$PAGE->set_title(get_string('realtime_title', 'local_leduconx'));
$PAGE->set_heading(get_string('realtime_title', 'local_leduconx'));
$PAGE->set_pagelayout('report');

$refreshinterval = (int)get_config('local_leduconx', 'realtime_refresh') ?: 30;

echo $OUTPUT->header();

local_leduconx_render_subnav('x_realtime');

echo html_writer::tag('p', get_string('realtime_desc', 'local_leduconx'), ['class' => 'text-muted mb-3']);

// Get data.
$counts    = \local_leduconx\analytics\realtime_data::get_active_counts();
$feed      = \local_leduconx\analytics\realtime_data::get_activity_feed(30);
$topcourses = \local_leduconx\analytics\realtime_data::get_top_courses(5);

// Active users cards.
echo '<div class="row mb-4">';
$windows = [
    ['label' => get_string('realtime_last5min', 'local_leduconx'),  'count' => $counts->last5min,  'color' => '#34a853'],
    ['label' => get_string('realtime_last15min', 'local_leduconx'), 'count' => $counts->last15min, 'color' => '#4285f4'],
    ['label' => get_string('realtime_last60min', 'local_leduconx'), 'count' => $counts->last60min, 'color' => '#9c27b0'],
];
foreach ($windows as $w) {
    echo '<div class="col-md-4 mb-2">';
    echo '<div class="card"><div class="card-body text-center">';
    echo '<div style="font-size:2.5rem;font-weight:700;color:' . $w['color'] . ';">'
        . number_format($w['count']) . '</div>';
    echo '<div class="text-muted">' . s($w['label']) . '</div>';
    echo '</div></div></div>';
}
echo '</div>';

echo '<div class="row">';

// Live activity feed.
echo '<div class="col-md-7">';
echo '<div class="card mb-4"><div class="card-body">';
echo '<h5>' . get_string('realtime_activity_feed', 'local_leduconx') . '</h5>';
echo '<div id="realtime-feed" style="max-height:500px;overflow-y:auto;">';

if (empty($feed)) {
    echo '<div class="text-muted text-center py-3">No recent activity.</div>';
} else {
    $eventicons = [
        'login'    => '🔑',
        'quiz'     => '📝',
        'scorm'    => '🎓',
        'assign'   => '📤',
        'forum'    => '💬',
        'complete' => '✅',
        'view'     => '👁️',
        'other'    => '📌',
    ];
    $eventlabels = [
        'login'    => get_string('realtime_event_login', 'local_leduconx'),
        'quiz'     => get_string('realtime_event_quiz', 'local_leduconx'),
        'scorm'    => get_string('realtime_event_scorm', 'local_leduconx'),
        'assign'   => get_string('realtime_event_assign', 'local_leduconx'),
        'forum'    => get_string('realtime_event_forum', 'local_leduconx'),
        'complete' => get_string('realtime_event_complete', 'local_leduconx'),
    ];

    foreach ($feed as $event) {
        $icon = $eventicons[$event->eventtype] ?? $eventicons['other'];
        $label = $eventlabels[$event->eventtype] ?? $event->action;
        $timeago = format_time(time() - $event->timecreated);

        echo '<div class="d-flex align-items-start border-bottom py-2">';
        echo '<div class="mr-2" style="font-size:1.2rem;">' . $icon . '</div>';
        echo '<div class="flex-grow-1">';
        echo '<strong>' . s($event->fullname) . '</strong> ' . s($label);
        if (!empty($event->coursename)) {
            echo ' <span class="text-muted">in ' . s($event->coursename) . '</span>';
        }
        echo '<div class="text-muted small">' . s($timeago) . ' ago</div>';
        echo '</div></div>';
    }
}

echo '</div></div></div></div>';

// Top active courses.
echo '<div class="col-md-5">';
echo '<div class="card mb-4"><div class="card-body">';
echo '<h5>' . get_string('realtime_topcourses', 'local_leduconx') . '</h5>';

if (empty($topcourses)) {
    echo '<div class="text-muted text-center py-3">No active courses.</div>';
} else {
    echo '<table class="table table-sm">';
    echo '<thead><tr><th>Course</th><th class="text-center">Users</th><th class="text-center">Events</th></tr></thead>';
    echo '<tbody>';
    foreach ($topcourses as $tc) {
        echo '<tr>';
        echo '<td>' . s($tc->coursename) . '</td>';
        echo '<td class="text-center"><span class="badge badge-primary">' . $tc->active_users . '</span></td>';
        echo '<td class="text-center">' . $tc->events . '</td>';
        echo '</tr>';
    }
    echo '</tbody></table>';
}

echo '</div></div></div>';
echo '</div>'; // End row.

// Auto-refresh meta tag.
echo '<div class="text-muted text-center small mt-3">';
echo 'Auto-refreshes every ' . $refreshinterval . ' seconds';
echo '</div>';

// Auto-refresh script.
echo '<script>
setTimeout(function() {
    window.location.reload();
}, ' . ($refreshinterval * 1000) . ');
</script>';

echo $OUTPUT->footer();
