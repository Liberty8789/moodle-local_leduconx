<?php
// This file is part of Moodle - http://moodle.org/

/**
 * AJAX endpoint for local_leduconx.
 *
 * Handles:
 *  - track: client-side time tracking pings
 *  - realtime: dashboard data refresh
 *
 * @package   local_leduconx
 * @copyright 2024 Liberty Education Resources
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('AJAX_SCRIPT', true);

require_once(__DIR__ . '/../../config.php');

$action = required_param('action', PARAM_ALPHA);

switch ($action) {
    case 'track':
        require_sesskey();
        require_login(null, false, null, false, true);

        $courseid = optional_param('courseid', 0, PARAM_INT);
        $page     = optional_param('page', '', PARAM_TEXT);
        $param    = optional_param('param', 0, PARAM_INT);
        $time     = optional_param('time', 0, PARAM_INT);

        if ($time < 1 || empty($page)) {
            echo json_encode(['status' => 'skipped']);
            die();
        }

        // Sanitize page path.
        $page = clean_param(substr($page, 0, 255), PARAM_TEXT);
        $userid = (int)$USER->id;
        $now = time();

        // Upsert tracking record.
        $existing = $DB->get_record('local_leduconx_tracking', [
            'userid'   => $userid,
            'courseid' => $courseid,
            'page'     => $page,
        ]);

        if ($existing) {
            $existing->visits     = $existing->visits + 1;
            $existing->timespend  = $existing->timespend + $time;
            $existing->lastaccess = $now;
            $DB->update_record('local_leduconx_tracking', $existing);
        } else {
            $rec = new stdClass();
            $rec->userid      = $userid;
            $rec->courseid    = $courseid;
            $rec->page        = $page;
            $rec->param       = $param;
            $rec->visits      = 1;
            $rec->timespend   = $time;
            $rec->firstaccess = $now;
            $rec->lastaccess  = $now;
            $DB->insert_record('local_leduconx_tracking', $rec);
        }

        echo json_encode(['status' => 'ok', 'recorded' => $time]);
        break;

    case 'realtime':
        require_sesskey();
        require_login();
        require_capability('local/leduconx:viewrealtime', context_system::instance());

        $data = \local_leduconx\analytics\realtime_data::get_dashboard_data();
        echo json_encode($data);
        break;

    default:
        echo json_encode(['error' => 'Unknown action']);
        break;
}
die();
