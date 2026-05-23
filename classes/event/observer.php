<?php
// This file is part of Moodle - http://moodle.org/

/**
 * Event observer for local_leduconx.
 *
 * Handles real-time event processing for analytics data freshness.
 * Keeps at-risk and engagement data up-to-date between cron runs.
 *
 * @package   local_leduconx
 * @copyright 2024 Liberty Education Resources
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_leduconx\event;

defined('MOODLE_INTERNAL') || die();

class observer {

    /**
     * User completed a course — remove from at-risk table.
     */
    public static function course_completed(\core\event\course_completed $event): void {
        global $DB;

        $data = $event->get_data();
        $userid = (int)$data['relateduserid'];
        $courseid = (int)$data['courseid'];

        // Remove at-risk record since they completed.
        $DB->delete_records('local_leduconx_atrisk', [
            'userid'   => $userid,
            'courseid' => $courseid,
        ]);

        // Invalidate caches.
        self::invalidate_cache('atrisk_scores');
        self::invalidate_cache('funnel_data');
    }

    /**
     * User enrolled — invalidate funnel cache.
     */
    public static function user_enrolled(\core\event\user_enrolment_created $event): void {
        self::invalidate_cache('funnel_data');
    }

    /**
     * User unenrolled — clean up at-risk data.
     */
    public static function user_unenrolled(\core\event\user_enrolment_deleted $event): void {
        global $DB;

        $data = $event->get_data();
        $userid = (int)$data['relateduserid'];
        $courseid = (int)$data['courseid'];

        // Remove at-risk data for this user-course pair.
        try {
            $DB->delete_records('local_leduconx_atrisk', [
                'userid'   => $userid,
                'courseid' => $courseid,
            ]);
        } catch (\Throwable $e) {
            // Table may not exist yet.
        }

        self::invalidate_cache('atrisk_scores');
        self::invalidate_cache('funnel_data');
    }

    /**
     * User logged in — update engagement recency.
     */
    public static function user_loggedin(\core\event\user_loggedin $event): void {
        // Just invalidate cache — actual score recompute happens on cron.
        self::invalidate_cache('engagement_scores');
        self::invalidate_cache('realtime_counts');
    }

    /**
     * Quiz submitted — invalidate risk caches.
     */
    public static function quiz_submitted(\mod_quiz\event\attempt_submitted $event): void {
        self::invalidate_cache('atrisk_scores');
        self::invalidate_cache('realtime_counts');
    }

    /**
     * Assignment submitted.
     */
    public static function assign_submitted(\mod_assign\event\assessable_submitted $event): void {
        self::invalidate_cache('atrisk_scores');
        self::invalidate_cache('realtime_counts');
    }

    /**
     * User graded — may affect risk scoring and benchmarks.
     */
    public static function user_graded(\core\event\user_graded $event): void {
        self::invalidate_cache('atrisk_scores');
        self::invalidate_cache('benchmark_data');
    }

    /**
     * Module completion updated — affects funnel and engagement.
     */
    public static function module_completed(\core\event\course_module_completion_updated $event): void {
        self::invalidate_cache('funnel_data');
        self::invalidate_cache('engagement_scores');
        self::invalidate_cache('atrisk_scores');
    }

    /**
     * Resource viewed — tracked for real-time feed.
     */
    public static function resource_viewed(\mod_resource\event\course_module_viewed $event): void {
        self::invalidate_cache('realtime_counts');
    }

    /**
     * Forum post created — tracked for engagement diversity.
     */
    public static function forum_posted(\mod_forum\event\post_created $event): void {
        self::invalidate_cache('realtime_counts');
        self::invalidate_cache('engagement_scores');
    }

    // =========================================================================
    // HELPERS
    // =========================================================================

    /**
     * Safely invalidate a cache definition.
     */
    protected static function invalidate_cache(string $cachename): void {
        try {
            $cache = \cache::make('local_leduconx', $cachename);
            $cache->purge();
        } catch (\Throwable $e) {
            // Cache may not be defined yet during install.
        }
    }
}
