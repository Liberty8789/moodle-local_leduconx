<?php
// This file is part of Moodle - http://moodle.org/

/**
 * Course benchmarking engine.
 *
 * Compares each course's metrics (completion rate, average grade,
 * engagement, activity) against site-wide averages to identify
 * over-performing and under-performing courses.
 *
 * @package   local_leduconx
 * @copyright 2024 Liberty Education Resources
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_leduconx\analytics;

defined('MOODLE_INTERNAL') || die();

class benchmarker {

    /**
     * Get benchmark data for all visible courses.
     *
     * @return object {courses: array, site_avg: object}
     */
    public static function get_all_benchmarks(): object {
        global $DB;

        // Cache heavy benchmark queries for 30 minutes.
        $cache = \cache::make('local_leduconx', 'benchmark_data');
        $cached = $cache->get('all_benchmarks');
        if ($cached !== false) {
            return $cached;
        }

        $courses = $DB->get_records_select(
            'course',
            'id > 1 AND visible = 1',
            null,
            'fullname ASC',
            'id, fullname, shortname, category'
        );

        $coursemetrics = [];
        foreach ($courses as $c) {
            $metrics = self::get_course_metrics((int)$c->id);
            if ($metrics->enrolled === 0) {
                continue; // Skip empty courses.
            }
            $metrics->courseid  = (int)$c->id;
            $metrics->fullname  = $c->fullname;
            $metrics->shortname = $c->shortname;
            $coursemetrics[] = $metrics;
        }

        // Compute site-wide averages.
        $siteavg = self::compute_site_averages($coursemetrics);

        // Add delta columns.
        foreach ($coursemetrics as $m) {
            $m->delta_completion = round($m->completion_rate - $siteavg->completion_rate, 1);
            $m->delta_avggrade   = round($m->avg_grade - $siteavg->avg_grade, 1);
            $m->delta_engagement = round($m->avg_engagement - $siteavg->avg_engagement, 1);
            $m->status = $m->delta_completion >= 0 ? 'above' : 'below';
        }

        // Sort by delta (worst first for easy identification).
        usort($coursemetrics, function($a, $b) {
            return $a->delta_completion <=> $b->delta_completion;
        });

        $result = new \stdClass();
        $result->courses  = $coursemetrics;
        $result->site_avg = $siteavg;

        $cache->set('all_benchmarks', $result);
        return $result;
    }

    /**
     * Get benchmark for a single course.
     *
     * @param int $courseid
     * @return object Course metrics + delta against site avg
     */
    public static function get_course_benchmark(int $courseid): object {
        $all = self::get_all_benchmarks();

        foreach ($all->courses as $c) {
            if ($c->courseid === $courseid) {
                $c->site_avg = $all->site_avg;
                return $c;
            }
        }

        // Course not in benchmarks (empty or hidden).
        $metrics = self::get_course_metrics($courseid);
        $metrics->courseid = $courseid;
        $metrics->delta_completion = 0;
        $metrics->delta_avggrade = 0;
        $metrics->delta_engagement = 0;
        $metrics->status = 'neutral';
        $metrics->site_avg = $all->site_avg;
        return $metrics;
    }

    /**
     * Get top and bottom performers.
     *
     * @param int $count  How many from each end
     * @return object {top: array, bottom: array}
     */
    public static function get_outliers(int $count = 5): object {
        $all = self::get_all_benchmarks();

        $sorted = $all->courses;
        usort($sorted, function($a, $b) {
            return $b->delta_completion <=> $a->delta_completion;
        });

        $result = new \stdClass();
        $result->top    = array_slice($sorted, 0, $count);
        $result->bottom = array_slice($sorted, -$count);
        return $result;
    }

    // =========================================================================
    // METRICS COMPUTATION
    // =========================================================================

    /**
     * Compute all metrics for a single course.
     */
    protected static function get_course_metrics(int $courseid): object {
        $m = new \stdClass();
        $m->enrolled        = self::count_enrolled($courseid);
        $m->completed       = self::count_completed($courseid);
        $m->completion_rate = $m->enrolled > 0 ? round($m->completed / $m->enrolled * 100, 1) : 0;
        $m->avg_grade       = self::get_avg_grade($courseid);
        $m->avg_engagement  = self::get_avg_engagement($courseid);
        $m->activity_count  = self::count_activities($courseid);
        return $m;
    }

    protected static function count_enrolled(int $courseid): int {
        global $DB;

        return (int)$DB->count_records_sql(
            "SELECT COUNT(DISTINCT ue.userid)
               FROM {user_enrolments} ue
               JOIN {enrol} e ON e.id = ue.enrolid
               JOIN {user} u ON u.id = ue.userid
              WHERE e.courseid = :cid
                AND ue.status = 0 AND e.status = 0
                AND u.deleted = 0 AND u.suspended = 0",
            ['cid' => $courseid]
        );
    }

    protected static function count_completed(int $courseid): int {
        global $DB;

        $native = (int)$DB->count_records_sql(
            "SELECT COUNT(DISTINCT cc.userid)
               FROM {course_completions} cc
               JOIN {user} u ON u.id = cc.userid
              WHERE cc.course = :cid
                AND cc.timecompleted IS NOT NULL
                AND cc.timecompleted > 0
                AND u.deleted = 0 AND u.suspended = 0",
            ['cid' => $courseid]
        );

        $custom = 0;
        try {
            $custom = (int)$DB->count_records_sql(
                "SELECT COUNT(DISTINCT lc.userid)
                   FROM {local_leducon_completions} lc
                   JOIN {user} u ON u.id = lc.userid
                  WHERE lc.courseid = :cid
                    AND u.deleted = 0 AND u.suspended = 0
                    AND NOT EXISTS (
                        SELECT 1 FROM {course_completions} cc2
                         WHERE cc2.userid = lc.userid AND cc2.course = :cid2
                           AND cc2.timecompleted IS NOT NULL AND cc2.timecompleted > 0
                    )",
                ['cid' => $courseid, 'cid2' => $courseid]
            );
        } catch (\Throwable $e) {
            $custom = 0;
        }

        return $native + $custom;
    }

    /**
     * Get average final grade for a course.
     */
    protected static function get_avg_grade(int $courseid): float {
        global $DB;

        $avg = $DB->get_field_sql(
            "SELECT AVG(gg.finalgrade / gi.grademax * 100)
               FROM {grade_grades} gg
               JOIN {grade_items} gi ON gi.id = gg.itemid
               JOIN {user} u ON u.id = gg.userid
              WHERE gi.courseid = :cid
                AND gi.itemtype = 'course'
                AND gg.finalgrade IS NOT NULL
                AND gi.grademax > 0
                AND u.deleted = 0 AND u.suspended = 0",
            ['cid' => $courseid]
        );

        return $avg ? round((float)$avg, 1) : 0.0;
    }

    /**
     * Get average engagement score for enrolled users (from leduconx engagement table).
     */
    protected static function get_avg_engagement(int $courseid): float {
        global $DB;

        try {
            $avg = $DB->get_field_sql(
                "SELECT AVG(le.score)
                   FROM {local_leduconx_engagement} le
                   JOIN {user_enrolments} ue ON ue.userid = le.userid
                   JOIN {enrol} e ON e.id = ue.enrolid
                  WHERE e.courseid = :cid
                    AND ue.status = 0 AND e.status = 0",
                ['cid' => $courseid]
            );
            return $avg ? round((float)$avg, 1) : 0.0;
        } catch (\Throwable $e) {
            return 0.0;
        }
    }

    /**
     * Count visible activities in a course.
     */
    protected static function count_activities(int $courseid): int {
        global $DB;
        return (int)$DB->count_records_select(
            'course_modules',
            'course = :cid AND visible = 1',
            ['cid' => $courseid]
        );
    }

    /**
     * Compute site-wide averages from course metrics.
     */
    protected static function compute_site_averages(array $coursemetrics): object {
        $avg = new \stdClass();

        if (empty($coursemetrics)) {
            $avg->completion_rate = 0;
            $avg->avg_grade       = 0;
            $avg->avg_engagement  = 0;
            $avg->total_enrolled  = 0;
            $avg->total_completed = 0;
            $avg->course_count    = 0;
            return $avg;
        }

        $n = count($coursemetrics);
        $avg->completion_rate = round(array_sum(array_column($coursemetrics, 'completion_rate')) / $n, 1);
        $avg->avg_grade       = round(array_sum(array_column($coursemetrics, 'avg_grade')) / $n, 1);
        $avg->avg_engagement  = round(array_sum(array_column($coursemetrics, 'avg_engagement')) / $n, 1);
        $avg->total_enrolled  = array_sum(array_column($coursemetrics, 'enrolled'));
        $avg->total_completed = array_sum(array_column($coursemetrics, 'completed'));
        $avg->course_count    = $n;

        return $avg;
    }
}
