<?php
// This file is part of Moodle - http://moodle.org/

/**
 * Course benchmarking page.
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

$PAGE->set_context($ctx);
$pageurl = new moodle_url('/local/leduconx/analytics/benchmark.php');
$PAGE->set_url($pageurl);
$PAGE->set_title(get_string('benchmark_title', 'local_leduconx'));
$PAGE->set_heading(get_string('benchmark_title', 'local_leduconx'));
$PAGE->set_pagelayout('report');

// Handle export before output.
$exportformat = \local_leduconx\export_helper::check_export();
if ($exportformat) {
    $data = \local_leduconx\analytics\benchmarker::get_all_benchmarks();
    $headers = ['Course', 'Enrolled', 'Completion %', 'Avg Grade %', 'Delta Completion', 'Delta Grade', 'Status'];
    $rows = [];
    foreach ($data->courses as $c) {
        $rows[] = [$c->fullname, $c->enrolled, $c->completion_rate, $c->avg_grade,
            $c->delta_completion, $c->delta_avggrade, $c->status];
    }
    if ($exportformat === 'csv') {
        \local_leduconx\export_helper::export_csv('course_benchmarks', $headers, $rows);
    } else {
        \local_leduconx\export_helper::export_excel('course_benchmarks', 'Benchmarks', $headers, $rows);
    }
}

echo $OUTPUT->header();

local_leduconx_render_subnav('x_benchmark');

echo html_writer::tag('p', get_string('benchmark_desc', 'local_leduconx'), ['class' => 'text-muted mb-3']);

// Export buttons.
echo \local_leduconx\export_helper::render_export_buttons($pageurl);

// Get benchmark data.
$data = \local_leduconx\analytics\benchmarker::get_all_benchmarks();
$siteavg = $data->site_avg;

// Site average summary cards.
echo '<div class="row mb-4">';
$summaries = [
    [get_string('benchmark_siteavg', 'local_leduconx') . ' — Completion', $siteavg->completion_rate . '%'],
    [get_string('benchmark_siteavg', 'local_leduconx') . ' — Grade', $siteavg->avg_grade . '%'],
    ['Total Enrolled', number_format($siteavg->total_enrolled)],
    ['Courses Analyzed', number_format($siteavg->course_count)],
];
foreach ($summaries as $s) {
    echo '<div class="col-md-3 mb-2">';
    echo '<div class="card"><div class="card-body text-center">';
    echo '<div class="text-muted small">' . s($s[0]) . '</div>';
    echo '<div style="font-size:1.5rem;font-weight:700;">' . s($s[1]) . '</div>';
    echo '</div></div></div>';
}
echo '</div>';

// Course comparison table.
if (empty($data->courses)) {
    echo '<div class="alert alert-info">No courses with enrolled learners found.</div>';
} else {
    $table = new html_table();
    $table->head = [
        get_string('benchmark_course', 'local_leduconx'),
        get_string('benchmark_enrolled', 'local_leduconx'),
        get_string('benchmark_completion', 'local_leduconx'),
        get_string('benchmark_avggrade', 'local_leduconx'),
        get_string('benchmark_delta', 'local_leduconx') . ' (Completion)',
        get_string('benchmark_delta', 'local_leduconx') . ' (Grade)',
        'Status',
    ];
    $table->attributes['class'] = 'table table-striped table-hover';

    foreach ($data->courses as $c) {
        // Color-code deltas.
        $deltaComp = $c->delta_completion;
        $deltaGrade = $c->delta_avggrade;
        $compColor = $deltaComp >= 0 ? 'text-success' : 'text-danger';
        $gradeColor = $deltaGrade >= 0 ? 'text-success' : 'text-danger';
        $compSign = $deltaComp >= 0 ? '+' : '';
        $gradeSign = $deltaGrade >= 0 ? '+' : '';

        $statusBadge = $c->status === 'above'
            ? '<span class="badge badge-success">' . get_string('benchmark_above', 'local_leduconx') . '</span>'
            : '<span class="badge badge-danger">' . get_string('benchmark_below', 'local_leduconx') . '</span>';

        $table->data[] = [
            s($c->fullname),
            number_format($c->enrolled),
            $c->completion_rate . '%',
            $c->avg_grade . '%',
            '<span class="' . $compColor . ' font-weight-bold">' . $compSign . $deltaComp . '%</span>',
            '<span class="' . $gradeColor . ' font-weight-bold">' . $gradeSign . $deltaGrade . '%</span>',
            $statusBadge,
        ];
    }

    echo html_writer::table($table);
}

echo $OUTPUT->footer();
