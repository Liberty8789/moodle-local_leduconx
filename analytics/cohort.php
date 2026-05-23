<?php
// This file is part of Moodle - http://moodle.org/

/**
 * Cohort retention analysis page.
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
$months   = optional_param('months', 6, PARAM_INT);

$PAGE->set_context($ctx);
$pageurl = new moodle_url('/local/leduconx/analytics/cohort.php', [
    'courseid' => $courseid, 'months' => $months,
]);
$PAGE->set_url($pageurl);
$PAGE->set_title(get_string('cohort_title', 'local_leduconx'));
$PAGE->set_heading(get_string('cohort_title', 'local_leduconx'));
$PAGE->set_pagelayout('report');

// Handle export.
$exportformat = \local_leduconx\export_helper::check_export();
if ($exportformat) {
    $weekspan = 12;
    $grid = \local_leduconx\analytics\cohort_retention::get_retention_grid($courseid, $months, $weekspan);
    $headers = ['Period', 'Size'];
    for ($w = 0; $w < $weekspan; $w++) { $headers[] = 'Week ' . $w; }
    $rows = [];
    foreach ($grid as $row) {
        $r = [$row->period, $row->size];
        foreach ($row->weeks as $pct) { $r[] = ($pct === null ? '' : $pct . '%'); }
        $rows[] = $r;
    }
    if ($exportformat === 'csv') {
        \local_leduconx\export_helper::export_csv('cohort_retention', $headers, $rows);
    } else {
        \local_leduconx\export_helper::export_excel('cohort_retention', 'Retention', $headers, $rows);
    }
}

echo $OUTPUT->header();

local_leduconx_render_subnav('x_cohort');

echo html_writer::tag('p', get_string('cohort_desc', 'local_leduconx'), ['class' => 'text-muted mb-3']);

// Export buttons.
echo \local_leduconx\export_helper::render_export_buttons($pageurl, ['courseid' => $courseid, 'months' => $months]);

// Filters.
$courses = $DB->get_records_select('course', 'id > 1 AND visible = 1', null, 'fullname ASC', 'id, fullname');
echo '<form method="get" class="form-inline mb-4">';
echo '<select name="courseid" class="form-control mr-2">';
echo '<option value="0">All Courses</option>';
foreach ($courses as $c) {
    $sel = ($c->id == $courseid) ? ' selected' : '';
    echo '<option value="' . $c->id . '"' . $sel . '>' . s($c->fullname) . '</option>';
}
echo '</select>';
echo '<select name="months" class="form-control mr-2">';
foreach ([3, 6, 9, 12] as $m) {
    $sel = ($months == $m) ? ' selected' : '';
    echo '<option value="' . $m . '"' . $sel . '>' . $m . ' months</option>';
}
echo '</select>';
echo '<button type="submit" class="btn btn-primary">' . get_string('filter') . '</button>';
echo '</form>';

// Summary stats.
$summary = \local_leduconx\analytics\cohort_retention::get_summary($courseid);
echo '<div class="row mb-4">';
$stats = [
    ['Week 1', $summary->avg_week1 . '%'],
    ['Week 4', $summary->avg_week4 . '%'],
    ['Week 8', $summary->avg_week8 . '%'],
    ['Week 12', $summary->avg_week12 . '%'],
    ['Trend', ucfirst($summary->trend)],
];
foreach ($stats as $s) {
    echo '<div class="col"><div class="card"><div class="card-body text-center">';
    echo '<div class="text-muted small">' . s($s[0]) . '</div>';
    echo '<div style="font-size:1.5rem;font-weight:700;">' . s($s[1]) . '</div>';
    echo '</div></div></div>';
}
echo '</div>';

// Retention grid.
$weekspan = 12;
$grid = \local_leduconx\analytics\cohort_retention::get_retention_grid($courseid, $months, $weekspan);

if (empty($grid)) {
    echo '<div class="alert alert-info">No enrollment data for the selected period.</div>';
} else {
    echo '<div class="table-responsive">';
    echo '<table class="table table-bordered table-sm">';

    // Header.
    echo '<thead><tr>';
    echo '<th>' . get_string('cohort_period', 'local_leduconx') . '</th>';
    echo '<th>' . get_string('cohort_size', 'local_leduconx') . '</th>';
    for ($w = 0; $w < $weekspan; $w++) {
        echo '<th class="text-center">' . get_string('cohort_week', 'local_leduconx', $w) . '</th>';
    }
    echo '</tr></thead>';

    // Rows.
    echo '<tbody>';
    foreach ($grid as $row) {
        echo '<tr>';
        echo '<td><strong>' . s($row->period) . '</strong></td>';
        echo '<td>' . number_format($row->size) . '</td>';
        foreach ($row->weeks as $w => $pct) {
            if ($pct === null) {
                echo '<td class="text-center text-muted">—</td>';
            } else {
                // Color gradient: green (high) to red (low).
                $hue = (int)($pct * 1.2); // 0-120 hue range.
                $bg = "hsl({$hue}, 70%, 85%)";
                echo '<td class="text-center" style="background:' . $bg . ';">'
                    . $pct . '%</td>';
            }
        }
        echo '</tr>';
    }
    echo '</tbody></table></div>';
}

echo $OUTPUT->footer();
