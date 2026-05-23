<?php
// This file is part of Moodle - http://moodle.org/

/**
 * Real-time dashboard data provider.
 *
 * Queries the logstore for recent activity to power a live dashboard.
 * All queries are lightweight and use indexed columns for speed.
 *
 * @package   local_leduconx
 * @copyright 2024 Liberty Education Resources
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_leduconx\analytics;

defined('MOODLE_INTERNAL') || die();

class realtime_data {

    /**
     * Get counts of active users in recent time windows.
     *
     * @return object {last5min, last15min, last60min}
     */
    public static function get_active_counts(): object {
        global $DB;

        // Short TTL cache (30s) to avoid hammering DB on dashboard refresh.
        $cache = \cache::make('local_leduconx', 'realtime_counts');
        $cached = $cache->get('active_counts');
        if ($cached !== false) {
            return $cached;
        }

        $now = time();

        $result = new \stdClass();
        $result->last5min  = self::count_active_since($now - 300);
        $result->last15min = self::count_active_since($now - 900);
        $result->last60min = self::count_active_since($now - 3600);

        $cache->set('active_counts', $result);
        return $result;
    }

    /**
     * Get the live activity feed — recent events with user and context info.
     *
     * @param int $limit  Number of events to return (default 50)
     * @return array [{userid, fullname, action, coursename, timecreated, eventtype}, ...]
     */
    public static function get_activity_feed(int $limit = 50): array {
        global $DB;

        $since = time() - 3600; // Last hour.

        $events = $DB->get_records_sql(
            "SELECT l.id, l.userid, l.action, l.target, l.component,
                    l.courseid, l.timecreated,
                    u.firstname, u.lastname
               FROM {logstore_standard_log} l
               JOIN {user} u ON u.id = l.userid
              WHERE l.timecreated >= :since
                AND l.userid > 1
                AND u.deleted = 0
                AND l.action IN ('loggedin', 'submitted', 'completed', 'created', 'viewed')
                AND (l.component LIKE 'mod_%' OR l.component = 'core')
           ORDER BY l.timecreated DESC",
            ['since' => $since],
            0,
            $limit
        );

        $coursecache = [];
        $feed = [];

        foreach ($events as $e) {
            // Cache course names.
            $cid = (int)$e->courseid;
            if ($cid > 1 && !isset($coursecache[$cid])) {
                $coursecache[$cid] = $DB->get_field('course', 'fullname', ['id' => $cid]);
            }

            $feed[] = (object)[
                'userid'      => (int)$e->userid,
                'fullname'    => trim($e->firstname . ' ' . $e->lastname),
                'action'      => $e->action,
                'target'      => $e->target,
                'component'   => $e->component,
                'courseid'    => $cid,
                'coursename'  => $coursecache[$cid] ?? '',
                'timecreated' => (int)$e->timecreated,
                'eventtype'   => self::classify_event($e->component, $e->action, $e->target),
            ];
        }

        return $feed;
    }

    /**
     * Get top active courses right now.
     *
     * @param int $limit   Number of courses to return
     * @param int $minutes Time window in minutes (default 60)
     * @return array [{courseid, coursename, active_users, events}, ...]
     */
    public static function get_top_courses(int $limit = 10, int $minutes = 60): array {
        global $DB;

        $since = time() - ($minutes * 60);

        $courses = $DB->get_records_sql(
            "SELECT l.courseid,
                    COUNT(DISTINCT l.userid) AS active_users,
                    COUNT(l.id) AS events
               FROM {logstore_standard_log} l
              WHERE l.timecreated >= :since
                AND l.courseid > 1
                AND l.userid > 1
           GROUP BY l.courseid
           ORDER BY active_users DESC, events DESC",
            ['since' => $since],
            0,
            $limit
        );

        $result = [];
        foreach ($courses as $c) {
            $coursename = $DB->get_field('course', 'fullname', ['id' => $c->courseid]);
            if (!$coursename) {
                continue;
            }
            $result[] = (object)[
                'courseid'     => (int)$c->courseid,
                'coursename'   => $coursename,
                'active_users' => (int)$c->active_users,
                'events'       => (int)$c->events,
            ];
        }

        return $result;
    }

    /**
     * Get currently online users (active in last N minutes).
     *
     * @param int $minutes  Time window (default 5)
     * @param int $limit    Max users to return
     * @return array [{userid, fullname, lastaccess, currentcourse}, ...]
     */
    public static function get_online_users(int $minutes = 5, int $limit = 100): array {
        global $DB;

        $since = time() - ($minutes * 60);

        $users = $DB->get_records_sql(
            "SELECT u.id AS userid, u.firstname, u.lastname, u.lastaccess
               FROM {user} u
              WHERE u.lastaccess >= :since
                AND u.deleted = 0
                AND u.suspended = 0
                AND u.id > 1
           ORDER BY u.lastaccess DESC",
            ['since' => $since],
            0,
            $limit
        );

        $result = [];
        foreach ($users as $u) {
            // Get current course via separate query (PostgreSQL-safe).
            $currentcourse = $DB->get_field_sql(
                "SELECT courseid FROM {logstore_standard_log}
                  WHERE userid = :uid AND courseid > 1
               ORDER BY timecreated DESC",
                ['uid' => (int)$u->userid],
                IGNORE_MULTIPLE
            );
            $coursename = '';
            if (!empty($currentcourse) && (int)$currentcourse > 1) {
                $coursename = $DB->get_field('course', 'fullname', ['id' => $currentcourse]) ?: '';
            }

            $result[] = (object)[
                'userid'        => (int)$u->userid,
                'fullname'      => trim($u->firstname . ' ' . $u->lastname),
                'lastaccess'    => (int)$u->lastaccess,
                'currentcourse' => $coursename,
            ];
        }

        return $result;
    }

    /**
     * Get AJAX-compatible data for dashboard refresh.
     * Single call returns everything the frontend needs.
     *
     * @return object {active_counts, feed, top_courses, timestamp}
     */
    public static function get_dashboard_data(): object {
        $data = new \stdClass();
        $data->active_counts = self::get_active_counts();
        $data->feed          = self::get_activity_feed(30);
        $data->top_courses   = self::get_top_courses(5);
        $data->timestamp     = time();
        return $data;
    }

    // =========================================================================
    // INTERNAL
    // =========================================================================

    /**
     * Count distinct active users since a given timestamp.
     */
    protected static function count_active_since(int $since): int {
        global $DB;

        return (int)$DB->count_records_sql(
            "SELECT COUNT(DISTINCT userid)
               FROM {logstore_standard_log}
              WHERE timecreated >= :since AND userid > 1",
            ['since' => $since]
        );
    }

    /**
     * Classify a log event into a human-readable event type.
     */
    protected static function classify_event(string $component, string $action, string $target): string {
        if ($component === 'core' && $action === 'loggedin') {
            return 'login';
        }
        if ($component === 'mod_quiz' && $action === 'submitted') {
            return 'quiz';
        }
        if ($component === 'mod_scorm' && $action === 'completed') {
            return 'scorm';
        }
        if ($component === 'mod_assign' && $action === 'submitted') {
            return 'assign';
        }
        if ($component === 'mod_forum' && $action === 'created') {
            return 'forum';
        }
        if ($target === 'course' && $action === 'completed') {
            return 'complete';
        }
        if ($action === 'viewed') {
            return 'view';
        }
        return 'other';
    }
}
