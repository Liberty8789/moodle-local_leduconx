<?php
// This file is part of Moodle - http://moodle.org/

/**
 * Completion funnel analyzer.
 *
 * Computes per-course funnels showing learner progression:
 *   Enrolled → Started (first activity) → Halfway (50%) → Completed
 *
 * Also snapshots daily counts for trend tracking.
 *
 * @package   local_leduconx
 * @copyright 2024 Liberty Education Resources
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_leduconx\analytics;

defined('MOODLE_INTERNAL') || die();

class funnel_analyzer {

    /**
     * Get live funnel data for a single course.
     *
     * @param int $courseid
     * @return object {enrolled, started, halfway, completed, dropoffs[], rates[]}
     */
    public static function get_course_funnel(int $courseid): object {
        global $DB;

        $cache = \cache::make('local_leduconx', 'funnel_data');
        $key = 'course_' . $courseid;
        $cached = $cache->get($key);
        if ($cached !== false) {
            return $cached;
        }

        $enrolled = self::count_enrolled($courseid);
        $started  = self::count_started($courseid);
        $halfway  = self::count_halfway($courseid);
        $completed = self::count_completed($courseid);

        $result = self::build_funnel_object($enrolled, $started, $halfway, $completed);
        $cache->set($key, $result);
        return $result;
    }

    /**
     * Get live funnel data aggregated across all visible courses.
     *
     * @return object Same shape as get_course_funnel()
     */
    public static function get_site_funnel(): object {
        global $DB;

        $courses = $DB->get_records('course', ['visible' => 1], '', 'id');
        $enrolled = $started = $halfway = $completed = 0;

        foreach ($courses as $c) {
            if ((int)$c->id <= 1) {
                continue; // Skip site course.
            }
            $enrolled  += self::count_enrolled((int)$c->id);
            $started   += self::count_started((int)$c->id);
            $halfway   += self::count_halfway((int)$c->id);
            $completed += self::count_completed((int)$c->id);
        }

        return self::build_funnel_object($enrolled, $started, $halfway, $completed);
    }

    /**
     * Snapshot today's funnel data for all courses (called by scheduled task).
     *
     * @return int Number of snapshots saved
     */
    public static function snapshot_all(): int {
        global $DB;

        $today = self::today_midnight();
        $courses = $DB->get_records_select('course', 'id > 1 AND visible = 1', null, '', 'id');
        $count = 0;

        foreach ($courses as $c) {
            $cid = (int)$c->id;
            $enrolled  = self::count_enrolled($cid);
            $started   = self::count_started($cid);
            $halfway   = self::count_halfway($cid);
            $completed = self::count_completed($cid);

            $existing = $DB->get_record('local_leduconx_funnel', [
                'courseid'     => $cid,
                'snapshotdate' => $today,
            ]);

            $rec = $existing ?: new \stdClass();
            $rec->courseid     = $cid;
            $rec->snapshotdate = $today;
            $rec->enrolled     = $enrolled;
            $rec->started      = $started;
            $rec->halfway      = $halfway;
            $rec->completed    = $completed;

            if ($existing) {
                $DB->update_record('local_leduconx_funnel', $rec);
            } else {
                $DB->insert_record('local_leduconx_funnel', $rec);
            }
            $count++;
        }

        return $count;
    }

    /**
     * Get funnel trend data for a course over a date range.
     *
     * @param int $courseid  0 = all courses aggregated
     * @param int $from      Unix timestamp
     * @param int $to        Unix timestamp
     * @return array [{date, enrolled, started, halfway, completed}, ...]
     */
    public static function get_trend(int $courseid, int $from, int $to): array {
        global $DB;

        if ($courseid > 0) {
            $records = $DB->get_records_select(
                'local_leduconx_funnel',
                'courseid = :cid AND snapshotdate >= :from AND snapshotdate <= :to',
                ['cid' => $courseid, 'from' => $from, 'to' => $to],
                'snapshotdate ASC'
            );
        } else {
            // Aggregate all courses per date.
            $records = $DB->get_records_sql(
                "SELECT snapshotdate,
                        SUM(enrolled) AS enrolled,
                        SUM(started) AS started,
                        SUM(halfway) AS halfway,
                        SUM(completed) AS completed
                   FROM {local_leduconx_funnel}
                  WHERE snapshotdate >= :from AND snapshotdate <= :to
               GROUP BY snapshotdate
               ORDER BY snapshotdate ASC",
                ['from' => $from, 'to' => $to]
            );
        }

        $result = [];
        foreach ($records as $r) {
            $result[] = (object)[
                'date'      => (int)$r->snapshotdate,
                'enrolled'  => (int)$r->enrolled,
                'started'   => (int)$r->started,
                'halfway'   => (int)$r->halfway,
                'completed' => (int)$r->completed,
            ];
        }
        return $result;
    }

    // =========================================================================
    // COUNTING HELPERS
    // =========================================================================

    /**
     * Count active enrolled users in a course.
     */
    protected static function count_enrolled(int $courseid): int {
        global $DB;

        return (int)$DB->count_records_sql(
            "SELECT COUNT(DISTINCT ue.userid)
               FROM {user_enrolments} ue
               JOIN {enrol} e ON e.id = ue.enrolid
               JOIN {user} u ON u.id = ue.userid
              WHERE e.courseid = :cid
                AND ue.status = 0
                AND e.status = 0
                AND u.deleted = 0
                AND u.suspended = 0",
            ['cid' => $courseid]
        );
    }

    /**
     * Count users who started (have at least one activity completion or log entry).
     */
    protected static function count_started(int $courseid): int {
        global $DB;

        return (int)$DB->count_records_sql(
            "SELECT COUNT(DISTINCT ue.userid)
               FROM {user_enrolments} ue
               JOIN {enrol} e ON e.id = ue.enrolid
               JOIN {user} u ON u.id = ue.userid
              WHERE e.courseid = :cid
                AND ue.status = 0
                AND e.status = 0
                AND u.deleted = 0
                AND u.suspended = 0
                AND (
                    EXISTS (
                        SELECT 1 FROM {course_modules_completion} cmc
                          JOIN {course_modules} cm ON cm.id = cmc.coursemoduleid
                         WHERE cm.course = e.courseid AND cmc.userid = ue.userid
                    )
                    OR EXISTS (
                        SELECT 1 FROM {logstore_standard_log} l
                         WHERE l.courseid = e.courseid AND l.userid = ue.userid
                           AND l.action = 'viewed' AND l.target = 'course_module'
                    )
                )",
            ['cid' => $courseid]
        );
    }

    /**
     * Count users who reached 50% or more progress.
     * Uses activity completion ratio.
     */
    protected static function count_halfway(int $courseid): int {
        global $DB;

        $totalactivities = (int)$DB->count_records_select(
            'course_modules',
            'course = :cid AND visible = 1 AND completion > 0',
            ['cid' => $courseid]
        );

        if ($totalactivities === 0) {
            return 0;
        }

        $halfwaymin = (int)ceil($totalactivities / 2);

        return (int)$DB->count_records_sql(
            "SELECT COUNT(*)
               FROM (
                   SELECT cmc.userid, COUNT(DISTINCT cmc.coursemoduleid) AS done
                     FROM {course_modules_completion} cmc
                     JOIN {course_modules} cm ON cm.id = cmc.coursemoduleid
                     JOIN {user_enrolments} ue ON ue.userid = cmc.userid
                     JOIN {enrol} e2 ON e2.id = ue.enrolid AND e2.courseid = cm.course
                     JOIN {user} u ON u.id = cmc.userid
                    WHERE cm.course = :cid
                      AND cm.visible = 1
                      AND cm.completion > 0
                      AND cmc.completionstate > 0
                      AND ue.status = 0
                      AND e2.status = 0
                      AND u.deleted = 0
                      AND u.suspended = 0
                 GROUP BY cmc.userid
                   HAVING COUNT(DISTINCT cmc.coursemoduleid) >= :halfmin
               ) halfway_users",
            ['cid' => $courseid, 'halfmin' => $halfwaymin]
        );
    }

    /**
     * Count users who completed the course.
     * Uses course_completions table (Moodle native) + leducon custom completions.
     */
    protected static function count_completed(int $courseid): int {
        global $DB;

        // Moodle native completions.
        $native = (int)$DB->count_records_sql(
            "SELECT COUNT(DISTINCT cc.userid)
               FROM {course_completions} cc
               JOIN {user} u ON u.id = cc.userid
              WHERE cc.course = :cid
                AND cc.timecompleted IS NOT NULL
                AND cc.timecompleted > 0
                AND u.deleted = 0
                AND u.suspended = 0",
            ['cid' => $courseid]
        );

        // Leducon custom completions (for courses without native tracking).
        $custom = 0;
        try {
            $custom = (int)$DB->count_records_sql(
                "SELECT COUNT(DISTINCT lc.userid)
                   FROM {local_leducon_completions} lc
                   JOIN {user} u ON u.id = lc.userid
                  WHERE lc.courseid = :cid
                    AND u.deleted = 0
                    AND u.suspended = 0
                    AND NOT EXISTS (
                        SELECT 1 FROM {course_completions} cc2
                         WHERE cc2.userid = lc.userid
                           AND cc2.course = :cid2
                           AND cc2.timecompleted IS NOT NULL
                           AND cc2.timecompleted > 0
                    )",
                ['cid' => $courseid, 'cid2' => $courseid]
            );
        } catch (\Throwable $e) {
            // Table may not exist if leducon hasn't created it yet.
            $custom = 0;
        }

        return $native + $custom;
    }

    // =========================================================================
    // UTILITY
    // =========================================================================

    /**
     * Build a funnel object with drop-off and conversion calculations.
     */
    protected static function build_funnel_object(int $enrolled, int $started, int $halfway, int $completed): object {
        $funnel = new \stdClass();
        $funnel->enrolled  = $enrolled;
        $funnel->started   = $started;
        $funnel->halfway   = $halfway;
        $funnel->completed = $completed;

        // Drop-off at each stage.
        $funnel->dropoffs = (object)[
            'enrolled_to_started'  => max(0, $enrolled - $started),
            'started_to_halfway'   => max(0, $started - $halfway),
            'halfway_to_completed' => max(0, $halfway - $completed),
        ];

        // Conversion rates (percentage).
        $funnel->rates = (object)[
            'start_rate'      => $enrolled > 0 ? round($started / $enrolled * 100, 1) : 0,
            'halfway_rate'    => $enrolled > 0 ? round($halfway / $enrolled * 100, 1) : 0,
            'completion_rate' => $enrolled > 0 ? round($completed / $enrolled * 100, 1) : 0,
        ];

        return $funnel;
    }

    /**
     * Get today's midnight timestamp (server timezone).
     */
    protected static function today_midnight(): int {
        $dt = new \DateTime('today', \core_date::get_server_timezone_object());
        return $dt->getTimestamp();
    }
}
