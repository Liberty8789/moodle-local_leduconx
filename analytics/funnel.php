<?php
// This file is part of Moodle - http://moodle.org/

/**
 * Completion funnel page.
 *
 * @package   local_leduconx
 * @copyright 2024 Liberty Education Resources
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->dirroot . '/local/leduconx/lib.php');

require_login();
$ctx = context_system::instance();
require_capability('local/leduconx:viewanalytics', $ctx);

$courseid = optional_param('courseid', 0, PARAM_INT);

$PAGE->set_context($ctx);
$pageurl = new moodle_url('/local/leduconx/analytics/funnel.php', ['courseid' => $courseid]);
$PAGE->set_url($pageurl);
$PAGE->set_title(get_string('funnel_title', 'local_leduconx'));
$PAGE->set_heading(get_string('funnel_title', 'local_leduconx'));
$PAGE->set_pagelayout('report');

// Handle export.
$exportformat = \local_leduconx\export_helper::check_export();
if ($exportformat) {
    $funnel = ($courseid > 0)
        ? \local_leduconx\analytics\funnel_analyzer::get_course_funnel($courseid)
        : \local_leduconx\analytics\funnel_analyzer::get_site_funnel();
    $headers = ['Stage', 'Count', '% of Enrolled'];
    $rows = [
        ['Enrolled', $funnel->enrolled, '100%'],
        ['Started', $funnel->started, $funnel->rates->start_rate . '%'],
        ['Halfway', $funnel->halfway, $funnel->rates->halfway_rate . '%'],
        ['Completed', $funnel->completed, $funnel->rates->completion_rate . '%'],
    ];
    if ($exportformat === 'csv') {
        \local_leduconx\export_helper::export_csv('completion_funnel', $headers, $rows);
    } else {
        \local_leduconx\export_helper::export_excel('completion_funnel', 'Funnel', $headers, $rows);
    }
}

echo $OUTPUT->header();

// Sub-navigation.
local_leduconx_render_subnav('x_funnel');

echo html_writer::tag('p', get_string('funnel_desc', 'local_leduconx'), ['class' => 'text-muted mb-3']);

// Export buttons.
echo \local_leduconx\export_helper::render_export_buttons($pageurl, ['courseid' => $courseid]);

// Course selector.
$courses = $DB->get_records_select('course', 'id > 1 AND visible = 1', null, 'fullname ASC', 'id, fullname');
echo '<form method="get" class="form-inline mb-4">';
echo '<select name="courseid" class="form-control mr-2">';
echo '<option value="0">' . s(get_string('funnel_allcourses', 'local_leduconx')) . '</option>';
foreach ($courses as $c) {
    $sel = ($c->id == $courseid) ? ' selected' : '';
    echo '<option value="' . $c->id . '"' . $sel . '>' . s($c->fullname) . '</option>';
}
echo '</select>';
echo '<button type="submit" class="btn btn-primary">' . get_string('filter') . '</button>';
echo '</form>';

// Get funnel data.
$funnel = ($courseid > 0)
    ? \local_leduconx\analytics\funnel_analyzer::get_course_funnel($courseid)
    : \local_leduconx\analytics\funnel_analyzer::get_site_funnel();

// Funnel visualization.
$stages = [
    ['label' => get_string('funnel_enrolled', 'local_leduconx'),  'count' => $funnel->enrolled,  'color' => '#4285f4'],
    ['label' => get_string('funnel_started', 'local_leduconx'),   'count' => $funnel->started,   'color' => '#34a853'],
    ['label' => get_string('funnel_halfway', 'local_leduconx'),   'count' => $funnel->halfway,   'color' => '#fbbc05'],
    ['label' => get_string('funnel_completed', 'local_leduconx'), 'count' => $funnel->completed, 'color' => '#ea4335'],
];

$maxcount = max(1, $funnel->enrolled);

echo '<div class="leduconx-funnel mb-4">';
foreach ($stages as $i => $stage) {
    $pct = round($stage['count'] / $maxcount * 100);
    $width = max(20, $pct); // Min 20% width for visibility.

    echo '<div class="funnel-stage mb-2">';
    echo '<div class="d-flex align-items-center">';
    echo '<div class="funnel-label" style="width:150px;font-weight:600;">' . s($stage['label']) . '</div>';
    echo '<div class="funnel-bar flex-grow-1">';
    echo '<div style="background:' . $stage['color'] . ';width:' . $width . '%;height:40px;'
        . 'border-radius:4px;display:flex;align-items:center;padding:0 12px;color:#fff;font-weight:600;">';
    echo number_format($stage['count']) . ' (' . $pct . '%)';
    echo '</div></div></div>';

    // Drop-off indicator.
    if ($i < count($stages) - 1) {
        $nextcount = $stages[$i + 1]['count'];
        $dropoff = $stage['count'] - $nextcount;
        $droppct = $stage['count'] > 0 ? round($dropoff / $stage['count'] * 100, 1) : 0;
        if ($dropoff > 0) {
            echo '<div class="funnel-dropoff text-muted small" style="margin-left:155px;">';
            echo '↓ ' . get_string('funnel_dropoff', 'local_leduconx') . ': '
                . number_format($dropoff) . ' (' . $droppct . '%)';
            echo '</div>';
        }
    }
    echo '</div>';
}
echo '</div>';

// Conversion rate summary.
echo '<div class="card mb-4"><div class="card-body">';
echo '<h5>' . get_string('funnel_conversion', 'local_leduconx') . '</h5>';
echo '<div class="row">';
echo '<div class="col-md-4"><strong>' . get_string('funnel_started', 'local_leduconx') . ':</strong> '
    . $funnel->rates->start_rate . '%</div>';
echo '<div class="col-md-4"><strong>' . get_string('funnel_halfway', 'local_leduconx') . ':</strong> '
    . $funnel->rates->halfway_rate . '%</div>';
echo '<div class="col-md-4"><strong>' . get_string('funnel_completed', 'local_leduconx') . ':</strong> '
    . $funnel->rates->completion_rate . '%</div>';
echo '</div></div></div>';

// Trend chart data (last 30 days).
if ($courseid > 0) {
    $from = time() - (30 * DAYSECS);
    $trend = \local_leduconx\analytics\funnel_analyzer::get_trend($courseid, $from, time());
    if (!empty($trend)) {
        echo '<div class="card"><div class="card-body">';
        echo '<h5>30-Day Trend</h5>';
        echo '<canvas id="funnel-trend-chart" height="200"></canvas>';

        $labels = json_encode(array_map(function($t) { return date('M j', $t->date); }, $trend));
        $enrolled = json_encode(array_column($trend, 'enrolled'));
        $started = json_encode(array_column($trend, 'started'));
        $halfway = json_encode(array_column($trend, 'halfway'));
        $completed = json_encode(array_column($trend, 'completed'));

        echo "<script>
        document.addEventListener('DOMContentLoaded', function() {
            if (typeof Chart === 'undefined') return;
            new Chart(document.getElementById('funnel-trend-chart'), {
                type: 'line',
                data: {
                    labels: {$labels},
                    datasets: [
                        {label: 'Enrolled', data: {$enrolled}, borderColor: '#4285f4', fill: false},
                        {label: 'Started', data: {$started}, borderColor: '#34a853', fill: false},
                        {label: 'Halfway', data: {$halfway}, borderColor: '#fbbc05', fill: false},
                        {label: 'Completed', data: {$completed}, borderColor: '#ea4335', fill: false}
                    ]
                },
                options: {responsive: true, maintainAspectRatio: false}
            });
        });
        </script>";
        echo '</div></div>';
    }
}

echo $OUTPUT->footer();
