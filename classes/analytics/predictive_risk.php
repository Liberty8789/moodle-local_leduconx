<?php
// This file is part of Moodle - http://moodle.org/

/**
 * Predictive at-risk scoring engine.
 *
 * Computes a risk score (0-100) per learner per course from 5 factors:
 *  1. Days inactive in the course
 *  2. Behind peers (progress vs course average)
 *  3. Progress velocity stalled (declining or zero velocity)
 *  4. Quiz fail rate (failed attempts / total attempts)
 *  5. Never started (enrolled but zero activity)
 *
 * Higher score = higher risk of non-completion.
 *
 * @package   local_leduconx
 * @copyright 2024 Liberty Education Resources
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_leduconx\analytics;

defined('MOODLE_INTERNAL') || die();

class predictive_risk {

    /** @var array Default weights (must sum to 100) */
    protected const DEFAULT_WEIGHTS = [
        'inactive'  => 25,
        'behind'    => 25,
        'velocity'  => 20,
        'failrate'  => 15,
        'nostart'   => 15,
    ];

    /** @var array Default band thresholds */
    protected const DEFAULT_THRESHOLDS = [
        'critical' => 80,
        'high'     => 60,
        'medium'   => 35,
    ];

    /**
     * Compute and store at-risk scores for all enrolled users in all courses.
     *
     * @return int Number of scores computed
     */
    public static function compute_all(): int {
        global $DB;

        $courses = $DB->get_records_select('course', 'id > 1 AND visible = 1', null, '', 'id');
        $weights = self::get_weights();
        $thresholds = self::get_thresholds();
        $now = time();
        $count = 0;

        foreach ($courses as $course) {
            $cid = (int)$course->id;
            $avgprogress = self::get_course_avg_progress($cid);

            $enrolled = $DB->get_records_sql(
                "SELECT DISTINCT ue.userid
                   FROM {user_enrolments} ue
                   JOIN {enrol} e ON e.id = ue.enrolid
                   JOIN {user} u ON u.id = ue.userid
                  WHERE e.courseid = :cid
                    AND ue.status = 0
                    AND e.status = 0
                    AND u.deleted = 0
                    AND u.suspended = 0",
                ['cid' => $cid]
            );

            foreach ($enrolled as $u) {
                $uid = (int)$u->userid;

                // Skip already completed users.
                if (self::is_completed($uid, $cid)) {
                    // Remove any existing risk record.
                    $DB->delete_records('local_leduconx_atrisk', [
                        'userid'   => $uid,
                        'courseid' => $cid,
                    ]);
                    continue;
                }

                $factors = self::compute_factors($uid, $cid, $now, $avgprogress);
                $riskscore = self::weighted_score($factors, $weights);
                $band = self::score_to_band($riskscore, $thresholds);

                $existing = $DB->get_record('local_leduconx_atrisk', [
                    'userid'   => $uid,
                    'courseid' => $cid,
                ]);

                $rec = $existing ?: new \stdClass();
                $rec->userid          = $uid;
                $rec->courseid        = $cid;
                $rec->riskscore       = $riskscore;
                $rec->factor_inactive = $factors['inactive'];
                $rec->factor_behind   = $factors['behind'];
                $rec->factor_velocity = $factors['velocity'];
                $rec->factor_failrate = $factors['failrate'];
                $rec->factor_nostart  = $factors['nostart'];
                $rec->band            = $band;
                $rec->timecomputed    = $now;

                if ($existing) {
                    $DB->update_record('local_leduconx_atrisk', $rec);
                } else {
                    $DB->insert_record('local_leduconx_atrisk', $rec);
                }
                $count++;
            }
        }

        return $count;
    }

    /**
     * Get at-risk data for a specific course.
     *
     * @param int    $courseid
     * @param string $band     Filter by band ('' = all)
     * @param int    $limit    0 = no limit
     * @return array
     */
    public static function get_course_risks(int $courseid, string $band = '', int $limit = 0): array {
        global $DB;

        $where = 'courseid = :cid';
        $params = ['cid' => $courseid];
        if ($band !== '') {
            $where .= ' AND band = :band';
            $params['band'] = $band;
        }

        return $DB->get_records_select(
            'local_leduconx_atrisk',
            $where,
            $params,
            'riskscore DESC',
            '*',
            0,
            $limit ?: 0
        );
    }

    /**
     * Get at-risk data for a specific user across all courses.
     */
    public static function get_user_risks(int $userid): array {
        global $DB;
        return $DB->get_records('local_leduconx_atrisk', ['userid' => $userid], 'riskscore DESC');
    }

    /**
     * Get distribution counts by band for a course (or site-wide).
     */
    public static function get_distribution(int $courseid = 0): array {
        global $DB;

        $bands = ['critical', 'high', 'medium', 'low'];
        $result = [];

        foreach ($bands as $b) {
            $conditions = ['band' => $b];
            if ($courseid > 0) {
                $conditions['courseid'] = $courseid;
            }
            $result[$b] = (int)$DB->count_records('local_leduconx_atrisk', $conditions);
        }
        return $result;
    }

    /**
     * Get the top N at-risk learners across the site.
     */
    public static function get_top_atrisk(int $limit = 20): array {
        global $DB;
        return $DB->get_records_select(
            'local_leduconx_atrisk',
            'band IN (:b1, :b2)',
            ['b1' => 'critical', 'b2' => 'high'],
            'riskscore DESC',
            '*',
            0,
            $limit
        );
    }

    // =========================================================================
    // FACTOR COMPUTATION
    // =========================================================================

    protected static function compute_factors(int $userid, int $courseid, int $now, float $avgprogress): array {
        return [
            'inactive'  => self::factor_inactive($userid, $courseid, $now),
            'behind'    => self::factor_behind($userid, $courseid, $avgprogress),
            'velocity'  => self::factor_velocity_stalled($userid, $courseid, $now),
            'failrate'  => self::factor_quiz_failrate($userid, $courseid),
            'nostart'   => self::factor_never_started($userid, $courseid),
        ];
    }

    /**
     * Factor 1: Days inactive in course.
     * 0 days = 0 risk, 7 days = 50, 30+ days = 100.
     */
    protected static function factor_inactive(int $userid, int $courseid, int $now): float {
        global $DB;

        $lastaccess = (int)$DB->get_field_sql(
            "SELECT MAX(timecreated)
               FROM {logstore_standard_log}
              WHERE userid = :uid AND courseid = :cid",
            ['uid' => $userid, 'cid' => $courseid]
        );

        if ($lastaccess <= 0) {
            return 100.0; // Never accessed this course.
        }

        $daysago = ($now - $lastaccess) / DAYSECS;
        if ($daysago < 1) {
            return 0.0;
        }

        // Linear scale: 30+ days = 100.
        return min(100, round($daysago / 30 * 100, 1));
    }

    /**
     * Factor 2: Behind peers — how far below the course average progress.
     * At or above average = 0 risk. 50%+ below average = 100 risk.
     */
    protected static function factor_behind(int $userid, int $courseid, float $avgprogress): float {
        $userprogress = self::get_user_progress($userid, $courseid);

        if ($avgprogress <= 0) {
            return 0.0; // No baseline to compare.
        }

        $gap = $avgprogress - $userprogress;
        if ($gap <= 0) {
            return 0.0; // At or above average.
        }

        // 50+ percentage points behind = 100 risk.
        return min(100, round($gap / 50 * 100, 1));
    }

    /**
     * Factor 3: Progress velocity stalled.
     * Compares recent 14 days' completions vs prior 14 days.
     * Declining or zero = high risk.
     */
    protected static function factor_velocity_stalled(int $userid, int $courseid, int $now): float {
        global $DB;

        $twoweeksago = $now - (14 * DAYSECS);
        $fourweeksago = $now - (28 * DAYSECS);

        // Recent period completions.
        $recent = (int)$DB->count_records_sql(
            "SELECT COUNT(DISTINCT cmc.coursemoduleid)
               FROM {course_modules_completion} cmc
               JOIN {course_modules} cm ON cm.id = cmc.coursemoduleid
              WHERE cm.course = :cid
                AND cmc.userid = :uid
                AND cmc.completionstate > 0
                AND cmc.timemodified >= :from",
            ['cid' => $courseid, 'uid' => $userid, 'from' => $twoweeksago]
        );

        // Prior period completions.
        $prior = (int)$DB->count_records_sql(
            "SELECT COUNT(DISTINCT cmc.coursemoduleid)
               FROM {course_modules_completion} cmc
               JOIN {course_modules} cm ON cm.id = cmc.coursemoduleid
              WHERE cm.course = :cid
                AND cmc.userid = :uid
                AND cmc.completionstate > 0
                AND cmc.timemodified >= :from
                AND cmc.timemodified < :to",
            ['cid' => $courseid, 'uid' => $userid, 'from' => $fourweeksago, 'to' => $twoweeksago]
        );

        if ($recent === 0 && $prior === 0) {
            return 80.0; // No activity at all = high risk.
        }

        if ($recent === 0) {
            return 100.0; // Was active, now stopped.
        }

        if ($prior === 0) {
            return 0.0; // Just started recently, no slowdown.
        }

        // Velocity ratio: recent / prior.
        $ratio = $recent / $prior;
        if ($ratio >= 1.0) {
            return 0.0; // Maintaining or increasing pace.
        }

        // Below 1.0 = slowing. 0.0 = stopped.
        return round((1.0 - $ratio) * 100, 1);
    }

    /**
     * Factor 4: Quiz fail rate.
     * Percentage of quiz attempts that were failures.
     */
    protected static function factor_quiz_failrate(int $userid, int $courseid): float {
        global $DB;

        $attempts = $DB->get_records_sql(
            "SELECT qa.id, qa.sumgrades, q.sumgrades AS maxgrade, q.id AS quizid
               FROM {quiz_attempts} qa
               JOIN {quiz} q ON q.id = qa.quiz
              WHERE q.course = :cid
                AND qa.userid = :uid
                AND qa.state = 'finished'",
            ['cid' => $courseid, 'uid' => $userid]
        );

        if (empty($attempts)) {
            return 0.0; // No quiz attempts — neutral.
        }

        $total = count($attempts);
        $failed = 0;
        foreach ($attempts as $a) {
            $maxgrade = (float)$a->maxgrade;
            if ($maxgrade <= 0) {
                continue;
            }
            $pct = ((float)$a->sumgrades / $maxgrade) * 100;
            if ($pct < 50) {
                $failed++;
            }
        }

        return round($failed / $total * 100, 1);
    }

    /**
     * Factor 5: Never started — enrolled but has zero course activity.
     * Binary: 0 or 100.
     */
    protected static function factor_never_started(int $userid, int $courseid): float {
        global $DB;

        $hasactivity = $DB->record_exists_sql(
            "SELECT 1 FROM {logstore_standard_log}
              WHERE userid = :uid AND courseid = :cid
                AND (action = 'viewed' OR action = 'submitted' OR action = 'graded')
              LIMIT 1",
            ['uid' => $userid, 'cid' => $courseid]
        );

        return $hasactivity ? 0.0 : 100.0;
    }

    // =========================================================================
    // HELPERS
    // =========================================================================

    protected static function get_weights(): array {
        return self::DEFAULT_WEIGHTS;
    }

    protected static function get_thresholds(): array {
        $critical = (int)get_config('local_leduconx', 'risk_threshold_critical');
        $high     = (int)get_config('local_leduconx', 'risk_threshold_high');

        return [
            'critical' => $critical > 0 ? $critical : self::DEFAULT_THRESHOLDS['critical'],
            'high'     => $high > 0 ? $high : self::DEFAULT_THRESHOLDS['high'],
            'medium'   => self::DEFAULT_THRESHOLDS['medium'],
        ];
    }

    protected static function weighted_score(array $factors, array $weights): float {
        $score = 0;
        foreach ($weights as $key => $weight) {
            $score += ($factors[$key] ?? 0) * ($weight / 100);
        }
        return round($score, 1);
    }

    protected static function score_to_band(float $score, array $thresholds): string {
        if ($score >= $thresholds['critical']) {
            return 'critical';
        }
        if ($score >= $thresholds['high']) {
            return 'high';
        }
        if ($score >= $thresholds['medium']) {
            return 'medium';
        }
        return 'low';
    }

    /**
     * Check if user has completed the course.
     */
    protected static function is_completed(int $userid, int $courseid): bool {
        global $DB;

        // Check native Moodle completion.
        $native = $DB->get_field_sql(
            "SELECT timecompleted FROM {course_completions}
              WHERE userid = :uid AND course = :cid",
            ['uid' => $userid, 'cid' => $courseid]
        );

        if (!empty($native) && (int)$native > 0) {
            return true;
        }

        // Check leducon custom completion.
        try {
            return $DB->record_exists('local_leducon_completions', [
                'userid'   => $userid,
                'courseid' => $courseid,
            ]);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Get user's progress percentage in a course (0-100).
     */
    protected static function get_user_progress(int $userid, int $courseid): float {
        global $DB;

        $total = (int)$DB->count_records_select(
            'course_modules',
            'course = :cid AND visible = 1 AND completion > 0',
            ['cid' => $courseid]
        );

        if ($total === 0) {
            return 0.0;
        }

        $done = (int)$DB->count_records_sql(
            "SELECT COUNT(DISTINCT cmc.coursemoduleid)
               FROM {course_modules_completion} cmc
               JOIN {course_modules} cm ON cm.id = cmc.coursemoduleid
              WHERE cm.course = :cid
                AND cmc.userid = :uid
                AND cm.visible = 1
                AND cm.completion > 0
                AND cmc.completionstate > 0",
            ['cid' => $courseid, 'uid' => $userid]
        );

        return round($done / $total * 100, 1);
    }

    /**
     * Get average progress across all enrolled users in a course.
     */
    protected static function get_course_avg_progress(int $courseid): float {
        global $DB;

        $total = (int)$DB->count_records_select(
            'course_modules',
            'course = :cid AND visible = 1 AND completion > 0',
            ['cid' => $courseid]
        );

        if ($total === 0) {
            return 0.0;
        }

        $enrolled = $DB->get_records_sql(
            "SELECT DISTINCT ue.userid
               FROM {user_enrolments} ue
               JOIN {enrol} e ON e.id = ue.enrolid
               JOIN {user} u ON u.id = ue.userid
              WHERE e.courseid = :cid
                AND ue.status = 0 AND e.status = 0
                AND u.deleted = 0 AND u.suspended = 0",
            ['cid' => $courseid]
        );

        if (empty($enrolled)) {
            return 0.0;
        }

        $sumProgress = 0;
        foreach ($enrolled as $u) {
            $done = (int)$DB->count_records_sql(
                "SELECT COUNT(DISTINCT cmc.coursemoduleid)
                   FROM {course_modules_completion} cmc
                   JOIN {course_modules} cm ON cm.id = cmc.coursemoduleid
                  WHERE cm.course = :cid
                    AND cmc.userid = :uid
                    AND cm.visible = 1
                    AND cm.completion > 0
                    AND cmc.completionstate > 0",
                ['cid' => $courseid, 'uid' => (int)$u->userid]
            );
            $sumProgress += ($done / $total) * 100;
        }

        return round($sumProgress / count($enrolled), 1);
    }
}
