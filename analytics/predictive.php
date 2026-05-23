<?php
// This file is part of Moodle - http://moodle.org/

/**
 * Predictive at-risk dashboard page.
 *
 * @package   local_leduconx
 * @copyright 2024 Liberty Education Resources
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->dirroot . '/local/leduconx/lib.php');

require_login();
$ctx = context_system::instance();
require_capability('local/leduconx:viewpredictive', $ctx);

$courseid = optional_param('courseid', 0, PARAM_INT);
$band     = optional_param('band', '', PARAM_ALPHA);
$page     = optional_param('page', 0, PARAM_INT);
$perpage  = 50;

$PAGE->set_context($ctx);
$pageurl = new moodle_url('/local/leduconx/analytics/predictive.php', [
    'courseid' => $courseid, 'band' => $band,
]);
$PAGE->set_url($pageurl);
$PAGE->set_title(get_string('predictive_title', 'local_leduconx'));
$PAGE->set_heading(get_string('predictive_title', 'local_leduconx'));
$PAGE->set_pagelayout('report');

// Handle export before output.
$exportformat = \local_leduconx\export_helper::check_export();
if ($exportformat) {
    if ($courseid > 0) {
        $allrisks = \local_leduconx\analytics\predictive_risk::get_course_risks($courseid, $band);
    } else {
        $where = '1=1';
        $params = [];
        if ($band !== '') { $where = 'band = :band'; $params['band'] = $band; }
        $allrisks = $DB->get_records_select('local_leduconx_atrisk', $where, $params, 'riskscore DESC');
    }
    $headers = ['#', 'User', 'Course', 'Risk Score', 'Inactive', 'Behind', 'Velocity', 'Fail Rate', 'No Start', 'Level'];
    $rows = [];
    $rank = 1;
    foreach ($allrisks as $r) {
        $user = $DB->get_record('user', ['id' => $r->userid], 'id, firstname, lastname');
        $cname = $DB->get_field('course', 'fullname', ['id' => $r->courseid]) ?: '';
        $rows[] = [$rank++, $user ? fullname($user) : '', $cname, $r->riskscore,
            $r->factor_inactive, $r->factor_behind, $r->factor_velocity, $r->factor_failrate, $r->factor_nostart, $r->band];
    }
    if ($exportformat === 'csv') {
        \local_leduconx\export_helper::export_csv('predictive_atrisk', $headers, $rows);
    } else {
        \local_leduconx\export_helper::export_excel('predictive_atrisk', 'At-Risk', $headers, $rows);
    }
}

echo $OUTPUT->header();

local_leduconx_render_subnav('x_predictive');

echo html_writer::tag('p', get_string('predictive_desc', 'local_leduconx'), ['class' => 'text-muted mb-3']);

// Distribution cards.
$dist = \local_leduconx\analytics\predictive_risk::get_distribution($courseid);
$bandcolors = [
    'critical' => '#dc3545',
    'high'     => '#fd7e14',
    'medium'   => '#ffc107',
    'low'      => '#28a745',
];
$bandlabels = [
    'critical' => get_string('predictive_critical', 'local_leduconx'),
    'high'     => get_string('predictive_high', 'local_leduconx'),
    'medium'   => get_string('predictive_medium', 'local_leduconx'),
    'low'      => get_string('predictive_low', 'local_leduconx'),
];

echo '<div class="row mb-4">';
foreach ($dist as $b => $count) {
    $active = ($band === $b) ? 'border-primary' : '';
    echo '<div class="col-md-3 mb-2">';
    echo '<a href="?courseid=' . $courseid . '&band=' . $b . '" class="text-decoration-none">';
    echo '<div class="card ' . $active . '"><div class="card-body text-center">';
    echo '<div style="font-size:2rem;font-weight:700;color:' . $bandcolors[$b] . ';">'
        . number_format($count) . '</div>';
    echo '<div class="text-muted">' . s($bandlabels[$b]) . '</div>';
    echo '</div></div></a></div>';
}
echo '</div>';

// Filters.
$courses = $DB->get_records_select('course', 'id > 1 AND visible = 1', null, 'fullname ASC', 'id, fullname');
echo '<form method="get" class="form-inline mb-3">';
echo '<select name="courseid" class="form-control mr-2">';
echo '<option value="0">All Courses</option>';
foreach ($courses as $c) {
    $sel = ($c->id == $courseid) ? ' selected' : '';
    echo '<option value="' . $c->id . '"' . $sel . '>' . s($c->fullname) . '</option>';
}
echo '</select>';
echo '<select name="band" class="form-control mr-2">';
echo '<option value="">All Risk Levels</option>';
foreach ($bandlabels as $b => $label) {
    $sel = ($band === $b) ? ' selected' : '';
    echo '<option value="' . $b . '"' . $sel . '>' . s($label) . '</option>';
}
echo '</select>';
echo '<button type="submit" class="btn btn-primary">' . get_string('filter') . '</button>';
echo '</form>';

// Export buttons.
echo \local_leduconx\export_helper::render_export_buttons($pageurl, ['courseid' => $courseid, 'band' => $band]);

// Data table.
if ($courseid > 0) {
    $risks = \local_leduconx\analytics\predictive_risk::get_course_risks($courseid, $band);
} else {
    // Site-wide: show top at-risk.
    $where = '1=1';
    $params = [];
    if ($band !== '') {
        $where = 'band = :band';
        $params['band'] = $band;
    }
    $risks = $DB->get_records_select('local_leduconx_atrisk', $where, $params, 'riskscore DESC', '*', 0, 200);
}

$risklist = array_values($risks);
$totalrisks = count($risklist);
$pagerisks = array_slice($risklist, $page * $perpage, $perpage);

if (empty($pagerisks)) {
    echo '<div class="alert alert-info">No at-risk data available. Run the scheduled task first.</div>';
} else {
    $table = new html_table();
    $table->head = [
        '#',
        get_string('user'),
        get_string('course'),
        get_string('predictive_risk', 'local_leduconx'),
        get_string('predictive_factor_inactive', 'local_leduconx'),
        get_string('predictive_factor_behind', 'local_leduconx'),
        get_string('predictive_factor_velocity', 'local_leduconx'),
        get_string('predictive_factor_failrate', 'local_leduconx'),
        get_string('predictive_factor_nostart', 'local_leduconx'),
        'Level',
    ];
    $table->attributes['class'] = 'table table-striped table-hover';

    $rank = ($page * $perpage) + 1;
    $coursecache = [];

    foreach ($pagerisks as $r) {
        $user = $DB->get_record('user', ['id' => $r->userid], 'id, firstname, lastname');
        $fullname = $user ? fullname($user) : 'User #' . $r->userid;

        if (!isset($coursecache[$r->courseid])) {
            $coursecache[$r->courseid] = $DB->get_field('course', 'fullname', ['id' => $r->courseid]) ?: 'Course #' . $r->courseid;
        }

        $badgeclass = [
            'critical' => 'badge-danger',
            'high'     => 'badge-warning',
            'medium'   => 'badge-info',
            'low'      => 'badge-success',
        ][$r->band] ?? 'badge-secondary';

        $table->data[] = [
            $rank++,
            s($fullname),
            s($coursecache[$r->courseid]),
            '<strong>' . $r->riskscore . '</strong>',
            $r->factor_inactive,
            $r->factor_behind,
            $r->factor_velocity,
            $r->factor_failrate,
            $r->factor_nostart,
            '<span class="badge ' . $badgeclass . '">' . s($bandlabels[$r->band] ?? $r->band) . '</span>',
        ];
    }

    echo html_writer::table($table);

    if ($totalrisks > $perpage) {
        $baseurl = new moodle_url('/local/leduconx/analytics/predictive.php', [
            'courseid' => $courseid, 'band' => $band,
        ]);
        echo $OUTPUT->paging_bar($totalrisks, $page, $perpage, $baseurl);
    }
}

echo $OUTPUT->footer();
