<?php
// This file is part of Moodle - http://moodle.org/

/**
 * Engagement scores dashboard page.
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

$band  = optional_param('band', '', PARAM_ALPHA);
$page  = optional_param('page', 0, PARAM_INT);
$perpage = 50;

$PAGE->set_context($ctx);
$pageurl = new moodle_url('/local/leduconx/analytics/engagement.php', ['band' => $band]);
$PAGE->set_url($pageurl);
$PAGE->set_title(get_string('engagement_title', 'local_leduconx'));
$PAGE->set_heading(get_string('engagement_title', 'local_leduconx'));
$PAGE->set_pagelayout('report');

// Handle export before any output.
$exportformat = \local_leduconx\export_helper::check_export();
if ($exportformat) {
    $allscores = \local_leduconx\analytics\engagement_scorer::get_all($band);
    $headers = ['#', 'User', 'Score', 'Login Freq', 'Recency', 'Diversity', 'Progress Vel', 'Streak', 'Band'];
    $rows = [];
    $rank = 1;
    foreach ($allscores as $s) {
        $user = $DB->get_record('user', ['id' => $s->userid], 'id, firstname, lastname');
        $rows[] = [$rank++, $user ? fullname($user) : 'User #' . $s->userid,
            $s->score, $s->login_freq, $s->recency, $s->diversity, $s->progress_vel, $s->streak, $s->band];
    }
    if ($exportformat === 'csv') {
        \local_leduconx\export_helper::export_csv('engagement_scores', $headers, $rows);
    } else {
        \local_leduconx\export_helper::export_excel('engagement_scores', 'Engagement', $headers, $rows);
    }
}

echo $OUTPUT->header();

local_leduconx_render_subnav('x_engagement');

echo html_writer::tag('p', get_string('engagement_desc', 'local_leduconx'), ['class' => 'text-muted mb-3']);

// Distribution overview cards.
$dist = \local_leduconx\analytics\engagement_scorer::get_distribution();
$total = array_sum($dist);

$bandcolors = [
    'high'    => '#34a853',
    'medium'  => '#fbbc05',
    'low'     => '#ff6d01',
    'dormant' => '#ea4335',
];
$bandlabels = [
    'high'    => get_string('engagement_high', 'local_leduconx'),
    'medium'  => get_string('engagement_medium', 'local_leduconx'),
    'low'     => get_string('engagement_low', 'local_leduconx'),
    'dormant' => get_string('engagement_dormant', 'local_leduconx'),
];

echo '<div class="row mb-4">';
foreach ($dist as $b => $count) {
    $pct = $total > 0 ? round($count / $total * 100, 1) : 0;
    $active = ($band === $b) ? 'border-primary' : '';
    echo '<div class="col-md-3 mb-2">';
    echo '<a href="?band=' . $b . '" class="text-decoration-none">';
    echo '<div class="card ' . $active . '">';
    echo '<div class="card-body text-center">';
    echo '<div style="font-size:2rem;font-weight:700;color:' . $bandcolors[$b] . ';">' . number_format($count) . '</div>';
    echo '<div class="text-muted">' . s($bandlabels[$b]) . ' (' . $pct . '%)</div>';
    echo '</div></div></a></div>';
}
echo '</div>';

// Filter.
echo '<form method="get" class="form-inline mb-3">';
echo '<select name="band" class="form-control mr-2">';
echo '<option value="">All Bands</option>';
foreach ($bandlabels as $b => $label) {
    $sel = ($band === $b) ? ' selected' : '';
    echo '<option value="' . $b . '"' . $sel . '>' . s($label) . '</option>';
}
echo '</select>';
echo '<button type="submit" class="btn btn-primary">' . get_string('filter') . '</button>';
echo '</form>';

// Export buttons.
echo \local_leduconx\export_helper::render_export_buttons($pageurl, ['band' => $band]);

// Data table.
$scores = \local_leduconx\analytics\engagement_scorer::get_all($band);
$scorelist = array_values($scores);
$totalscores = count($scorelist);
$pagescores = array_slice($scorelist, $page * $perpage, $perpage);

if (empty($pagescores)) {
    echo '<div class="alert alert-info">No engagement data available. Run the scheduled task first.</div>';
} else {
    $table = new html_table();
    $table->head = [
        '#',
        get_string('user'),
        get_string('engagement_score', 'local_leduconx'),
        get_string('engagement_factor_login', 'local_leduconx'),
        get_string('engagement_factor_recency', 'local_leduconx'),
        get_string('engagement_factor_diversity', 'local_leduconx'),
        get_string('engagement_factor_progress', 'local_leduconx'),
        get_string('engagement_factor_streak', 'local_leduconx'),
        'Band',
    ];
    $table->attributes['class'] = 'table table-striped table-hover';

    $rank = ($page * $perpage) + 1;
    foreach ($pagescores as $s) {
        $user = $DB->get_record('user', ['id' => $s->userid], 'id, firstname, lastname, email');
        $fullname = $user ? fullname($user) : 'User #' . $s->userid;

        $badgeclass = [
            'high'    => 'badge-success',
            'medium'  => 'badge-warning',
            'low'     => 'badge-secondary',
            'dormant' => 'badge-danger',
        ][$s->band] ?? 'badge-secondary';

        $table->data[] = [
            $rank++,
            s($fullname),
            '<strong>' . $s->score . '</strong>',
            $s->login_freq,
            $s->recency,
            $s->diversity,
            $s->progress_vel,
            $s->streak,
            '<span class="badge ' . $badgeclass . '">' . s($bandlabels[$s->band] ?? $s->band) . '</span>',
        ];
    }

    echo html_writer::table($table);

    // Pagination.
    if ($totalscores > $perpage) {
        $baseurl = new moodle_url('/local/leduconx/analytics/engagement.php', ['band' => $band]);
        echo $OUTPUT->paging_bar($totalscores, $page, $perpage, $baseurl);
    }
}

echo $OUTPUT->footer();
