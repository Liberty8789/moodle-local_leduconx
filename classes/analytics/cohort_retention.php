<?php
// This file is part of Moodle - http://moodle.org/

/**
 * Cohort retention analyzer.
 *
 * Groups learners by enrollment month and tracks how engagement
 * decays over subsequent weeks. Produces a retention grid similar
 * to SaaS cohort analysis.
 *
 * @package   local_leduconx
 * @copyright 2024 Liberty Education Resources
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_leduconx\analytics;

defined('MOODLE_INTERNAL') || die();

class cohort_retention {

    /**
     * Build retention grid for a course (or all courses).
     *
     * Returns an array of cohort rows, each containing:
     *  - period: enrollment month label (e.g. "2026-04")
     *  - size: number of users enrolled that month
     *  - weeks: array of weekly retention percentages [week0 => 100%, week1 => 85%, ...]
     *
     * @param int $courseid  0 = all courses
     * @param int $months    How many months back to analyze (default 6)
     * @param int $weekspan  How many weeks to track (default 12)
     * @return array
     */
    public static function get_retention_grid(int $courseid = 0, int $months = 6, int $weekspan = 12): array {
        global $DB;

        $now = time();
        $grid = [];

        for ($m = $months - 1; $m >= 0; $m--) {
            $monthstart = self::month_start($now, $m);
            $monthend   = self::month_end($now, $m);
            $label      = date('Y-m', $monthstart);

            // Get users enrolled in this month.
            $users = self::get_cohort_users($courseid, $monthstart, $monthend);
            $size  = count($users);

            if ($size === 0) {
                $grid[] = (object)[
                    'period' => $label,
                    'size'   => 0,
                    'weeks'  => array_fill(0, $weekspan, 0),
                ];
                continue;
            }

            $userids = array_keys($users);

            // For each week after enrollment month, check how many were active.
            $weeks = [];
            for ($w = 0; $w < $weekspan; $w++) {
                $weekstart = $monthstart + ($w * 7 * DAYSECS);
                $weekend   = $weekstart + (7 * DAYSECS);

                if ($weekstart > $now) {
                    $weeks[$w] = null; // Future week — no data.
                    continue;
                }

                $active = self::count_active_users($userids, $courseid, $weekstart, min($weekend, $now));
                $weeks[$w] = round($active / $size * 100, 1);
            }

            $grid[] = (object)[
                'period' => $label,
                'size'   => $size,
                'weeks'  => $weeks,
            ];
        }

        return $grid;
    }

    /**
     * Get summary retention stats.
     *
     * @param int $courseid  0 = all courses
     * @return object {avg_week1, avg_week4, avg_week8, avg_week12, trend}
     */
    public static function get_summary(int $courseid = 0): object {
        $grid = self::get_retention_grid($courseid);

        $week1 = $week4 = $week8 = $week12 = [];

        foreach ($grid as $row) {
            if ($row->size === 0) {
                continue;
            }
            if (isset($row->weeks[1]) && $row->weeks[1] !== null) {
                $week1[] = $row->weeks[1];
            }
            if (isset($row->weeks[4]) && $row->weeks[4] !== null) {
                $week4[] = $row->weeks[4];
            }
            if (isset($row->weeks[8]) && $row->weeks[8] !== null) {
                $week8[] = $row->weeks[8];
            }
            if (isset($row->weeks[12]) && $row->weeks[12] !== null) {
                $week12[] = $row->weeks[12];
            }
        }

        $avg = function(array $arr): float {
            return empty($arr) ? 0 : round(array_sum($arr) / count($arr), 1);
        };

        $summary = new \stdClass();
        $summary->avg_week1  = $avg($week1);
        $summary->avg_week4  = $avg($week4);
        $summary->avg_week8  = $avg($week8);
        $summary->avg_week12 = $avg($week12);

        // Trend: compare most recent 3 months' week-4 vs older 3 months.
        $recentw4 = array_slice($week4, -3);
        $olderw4  = array_slice($week4, 0, max(0, count($week4) - 3));
        $summary->trend = ($avg($recentw4) > $avg($olderw4)) ? 'improving' : 'declining';

        return $summary;
    }

    // =========================================================================
    // INTERNAL
    // =========================================================================

    /**
     * Get users enrolled during a specific period.
     */
    protected static function get_cohort_users(int $courseid, int $from, int $to): array {
        global $DB;

        $coursewhere = '';
        $params = ['from' => $from, 'to' => $to];

        if ($courseid > 0) {
            $coursewhere = 'AND e.courseid = :cid';
            $params['cid'] = $courseid;
        }

        return $DB->get_records_sql(
            "SELECT DISTINCT ue.userid, MIN(ue.timecreated) AS enrolled
               FROM {user_enrolments} ue
               JOIN {enrol} e ON e.id = ue.enrolid
               JOIN {user} u ON u.id = ue.userid
              WHERE ue.timecreated >= :from
                AND ue.timecreated < :to
                AND u.deleted = 0
                AND u.suspended = 0
                {$coursewhere}
           GROUP BY ue.userid",
            $params
        );
    }

    /**
     * Count how many of the given users were active in the given period.
     */
    protected static function count_active_users(array $userids, int $courseid, int $from, int $to): int {
        global $DB;

        if (empty($userids)) {
            return 0;
        }

        list($insql, $params) = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'u');
        $params['from'] = $from;
        $params['to']   = $to;

        $coursewhere = '';
        if ($courseid > 0) {
            $coursewhere = 'AND l.courseid = :cid';
            $params['cid'] = $courseid;
        }

        return (int)$DB->count_records_sql(
            "SELECT COUNT(DISTINCT l.userid)
               FROM {logstore_standard_log} l
              WHERE l.userid {$insql}
                AND l.timecreated >= :from
                AND l.timecreated < :to
                {$coursewhere}",
            $params
        );
    }

    /**
     * Get the start of a month N months ago.
     */
    protected static function month_start(int $now, int $monthsago): int {
        $dt = new \DateTime('@' . $now);
        $dt->setTimezone(\core_date::get_server_timezone_object());
        $dt->modify("-{$monthsago} months");
        $dt->setDate((int)$dt->format('Y'), (int)$dt->format('m'), 1);
        $dt->setTime(0, 0, 0);
        return $dt->getTimestamp();
    }

    /**
     * Get the end of a month N months ago.
     */
    protected static function month_end(int $now, int $monthsago): int {
        $dt = new \DateTime('@' . $now);
        $dt->setTimezone(\core_date::get_server_timezone_object());
        $dt->modify("-{$monthsago} months");
        $dt->setDate((int)$dt->format('Y'), (int)$dt->format('m'), (int)$dt->format('t'));
        $dt->setTime(23, 59, 59);
        return $dt->getTimestamp();
    }
}
