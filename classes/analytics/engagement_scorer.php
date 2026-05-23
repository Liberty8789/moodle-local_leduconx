<?php
// This file is part of Moodle - http://moodle.org/

/**
 * Engagement scoring engine.
 *
 * Computes a composite score (0-100) per learner from 5 factors:
 *  1. Login frequency (logins per week over last 30 days)
 *  2. Recency (days since last activity — exponential decay)
 *  3. Activity diversity (how many distinct activity types the learner uses)
 *  4. Progress velocity (completion progress per week)
 *  5. Streak (consecutive active days from leducon gamify)
 *
 * @package   local_leduconx
 * @copyright 2024 Liberty Education Resources
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_leduconx\analytics;

defined('MOODLE_INTERNAL') || die();

class engagement_scorer {

    /** @var array Default weights (must sum to 100) */
    protected const DEFAULT_WEIGHTS = [
        'login_freq'   => 25,
        'recency'      => 25,
        'diversity'    => 15,
        'progress_vel' => 20,
        'streak'       => 15,
    ];

    /**
     * Compute and store engagement scores for all active users.
     *
     * @return int Number of scores computed
     */
    public static function compute_all(): int {
        global $DB;

        $users = $DB->get_records_sql(
            "SELECT id FROM {user} WHERE deleted = 0 AND suspended = 0 AND id > 1"
        );

        $weights = self::get_weights();
        $now = time();
        $count = 0;

        foreach ($users as $u) {
            $factors = self::compute_factors((int)$u->id, $now);
            $score = self::weighted_score($factors, $weights);
            $band = self::score_to_band($score);

            $existing = $DB->get_record('local_leduconx_engagement', ['userid' => $u->id]);
            $rec = $existing ?: new \stdClass();
            $rec->userid       = $u->id;
            $rec->score        = $score;
            $rec->login_freq   = $factors['login_freq'];
            $rec->recency      = $factors['recency'];
            $rec->diversity    = $factors['diversity'];
            $rec->progress_vel = $factors['progress_vel'];
            $rec->streak       = $factors['streak'];
            $rec->band         = $band;
            $rec->timecomputed = $now;

            if ($existing) {
                $DB->update_record('local_leduconx_engagement', $rec);
            } else {
                $DB->insert_record('local_leduconx_engagement', $rec);
            }
            $count++;
        }

        return $count;
    }

    /**
     * Get engagement score for a single user (with MUC cache).
     */
    public static function get_score(int $userid): ?object {
        global $DB;

        $cache = \cache::make('local_leduconx', 'engagement_scores');
        $key = 'user_' . $userid;
        $cached = $cache->get($key);
        if ($cached !== false) {
            return $cached;
        }

        $record = $DB->get_record('local_leduconx_engagement', ['userid' => $userid]) ?: null;
        if ($record) {
            $cache->set($key, $record);
        }
        return $record;
    }

    /**
     * Get all engagement scores, ordered by score descending.
     */
    public static function get_all(string $band = '', int $limit = 0): array {
        global $DB;

        $where = '1=1';
        $params = [];
        if ($band !== '') {
            $where = 'band = :band';
            $params['band'] = $band;
        }

        return $DB->get_records_select(
            'local_leduconx_engagement',
            $where,
            $params,
            'score DESC',
            '*',
            0,
            $limit ?: 0
        );
    }

    /**
     * Get distribution counts by band.
     */
    public static function get_distribution(): array {
        global $DB;

        $bands = ['high', 'medium', 'low', 'dormant'];
        $result = [];
        foreach ($bands as $b) {
            $result[$b] = (int)$DB->count_records('local_leduconx_engagement', ['band' => $b]);
        }
        return $result;
    }

    // =========================================================================
    // FACTOR COMPUTATION
    // =========================================================================

    protected static function compute_factors(int $userid, int $now): array {
        return [
            'login_freq'   => self::factor_login_frequency($userid, $now),
            'recency'      => self::factor_recency($userid, $now),
            'diversity'    => self::factor_diversity($userid, $now),
            'progress_vel' => self::factor_progress_velocity($userid, $now),
            'streak'       => self::factor_streak($userid),
        ];
    }

    /**
     * Factor 1: Login frequency — logins per week over last 30 days.
     * 7+ per week = 100, 0 = 0.
     */
    protected static function factor_login_frequency(int $userid, int $now): float {
        global $DB;

        $thirtyago = $now - (30 * DAYSECS);
        $logins = (int)$DB->count_records_select(
            'logstore_standard_log',
            "userid = :uid AND action = 'loggedin' AND timecreated >= :from",
            ['uid' => $userid, 'from' => $thirtyago]
        );

        $weeks = 30 / 7;
        $perweek = $logins / $weeks;

        // 7+ per week = 100.
        return min(100, round($perweek / 7 * 100, 1));
    }

    /**
     * Factor 2: Recency — exponential decay from last activity.
     * Today = 100, 7 days = 50, 30 days = 10, 60+ days = 0.
     */
    protected static function factor_recency(int $userid, int $now): float {
        global $DB;

        $lastaccess = (int)$DB->get_field('user', 'lastaccess', ['id' => $userid]);
        if ($lastaccess <= 0) {
            return 0.0;
        }

        $daysago = ($now - $lastaccess) / DAYSECS;
        if ($daysago < 1) {
            return 100.0;
        }

        // Exponential decay: score = 100 * e^(-0.05 * days)
        $score = 100 * exp(-0.05 * $daysago);
        return max(0, round($score, 1));
    }

    /**
     * Factor 3: Activity diversity — how many distinct activity types used in 30 days.
     * Possible types: quiz, assign, forum, scorm, resource, url, page, etc.
     * 5+ types = 100, 1 type = 20.
     */
    protected static function factor_diversity(int $userid, int $now): float {
        global $DB;

        $thirtyago = $now - (30 * DAYSECS);
        $types = (int)$DB->count_records_sql(
            "SELECT COUNT(DISTINCT component)
               FROM {logstore_standard_log}
              WHERE userid = :uid
                AND timecreated >= :from
                AND component LIKE 'mod_%'",
            ['uid' => $userid, 'from' => $thirtyago]
        );

        if ($types === 0) {
            return 0.0;
        }
        // 5+ distinct activity types = 100.
        return min(100, round($types / 5 * 100, 1));
    }

    /**
     * Factor 4: Progress velocity — average weekly completion progress.
     * Based on courses enrolled in the last 90 days.
     */
    protected static function factor_progress_velocity(int $userid, int $now): float {
        global $DB;

        $ninetyago = $now - (90 * DAYSECS);

        // Get courses with activity completion data.
        $courses = $DB->get_records_sql(
            "SELECT DISTINCT e.courseid, MIN(ue.timecreated) AS enrolled
               FROM {user_enrolments} ue
               JOIN {enrol} e ON e.id = ue.enrolid
              WHERE ue.userid = :uid AND ue.timecreated >= :from
           GROUP BY e.courseid",
            ['uid' => $userid, 'from' => $ninetyago]
        );

        if (empty($courses)) {
            return 0.0;
        }

        $velocities = [];
        foreach ($courses as $c) {
            $total = (int)$DB->count_records_select(
                'course_modules',
                'course = :cid AND visible = 1 AND completion > 0',
                ['cid' => $c->courseid]
            );
            if ($total === 0) {
                continue;
            }
            $done = (int)$DB->count_records_sql(
                "SELECT COUNT(DISTINCT cmc.coursemoduleid)
                   FROM {course_modules_completion} cmc
                   JOIN {course_modules} cm ON cm.id = cmc.coursemoduleid
                  WHERE cm.course = :cid AND cm.visible = 1 AND cm.completion > 0
                    AND cmc.userid = :uid AND cmc.completionstate > 0",
                ['cid' => $c->courseid, 'uid' => $userid]
            );
            $pct = ($done / $total) * 100;
            $weeksenrolled = max(1, ($now - (int)$c->enrolled) / (7 * DAYSECS));
            $velocities[] = $pct / $weeksenrolled;
        }

        if (empty($velocities)) {
            return 0.0;
        }

        $avgvel = array_sum($velocities) / count($velocities);
        // 20% progress per week = 100 (would complete in 5 weeks).
        return min(100, round($avgvel / 20 * 100, 1));
    }

    /**
     * Factor 5: Streak — consecutive active days from leducon gamification.
     * 30+ days = 100.
     */
    protected static function factor_streak(int $userid): float {
        global $DB;

        try {
            $streak = (int)$DB->get_field('local_leducon_users', 'streak_days', ['userid' => $userid]);
        } catch (\Throwable $e) {
            $streak = 0;
        }

        // 30+ consecutive days = 100.
        return min(100, round($streak / 30 * 100, 1));
    }

    // =========================================================================
    // HELPERS
    // =========================================================================

    protected static function get_weights(): array {
        $config = get_config('local_leduconx', 'engagement_weights');
        if (empty($config)) {
            return self::DEFAULT_WEIGHTS;
        }

        $parts = array_map('trim', explode(',', $config));
        if (count($parts) !== 5) {
            return self::DEFAULT_WEIGHTS;
        }

        $keys = array_keys(self::DEFAULT_WEIGHTS);
        $weights = [];
        foreach ($keys as $i => $key) {
            $weights[$key] = (int)$parts[$i];
        }

        if (array_sum($weights) !== 100) {
            return self::DEFAULT_WEIGHTS;
        }

        return $weights;
    }

    protected static function weighted_score(array $factors, array $weights): float {
        $score = 0;
        foreach ($weights as $key => $weight) {
            $score += ($factors[$key] ?? 0) * ($weight / 100);
        }
        return round($score, 1);
    }

    protected static function score_to_band(float $score): string {
        if ($score >= 70) {
            return 'high';
        }
        if ($score >= 40) {
            return 'medium';
        }
        if ($score >= 15) {
            return 'low';
        }
        return 'dormant';
    }
}
