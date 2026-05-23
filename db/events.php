<?php
// This file is part of Moodle - http://moodle.org/

/**
 * Event observer definitions for local_leduconx.
 *
 * @package   local_leduconx
 * @copyright 2024 Liberty Education Resources
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$observers = [
    // Track course completion for immediate risk removal.
    [
        'eventname' => '\core\event\course_completed',
        'callback'  => 'local_leduconx\event\observer::course_completed',
    ],
    // Track enrolment for funnel updates.
    [
        'eventname' => '\core\event\user_enrolment_created',
        'callback'  => 'local_leduconx\event\observer::user_enrolled',
    ],
    // Clean up on unenrolment.
    [
        'eventname' => '\core\event\user_enrolment_deleted',
        'callback'  => 'local_leduconx\event\observer::user_unenrolled',
    ],
    // Track login for engagement recency.
    [
        'eventname' => '\core\event\user_loggedin',
        'callback'  => 'local_leduconx\event\observer::user_loggedin',
    ],
    // Track quiz submission for risk scoring.
    [
        'eventname' => '\mod_quiz\event\attempt_submitted',
        'callback'  => 'local_leduconx\event\observer::quiz_submitted',
    ],
    // Track assignment submission.
    [
        'eventname' => '\mod_assign\event\assessable_submitted',
        'callback'  => 'local_leduconx\event\observer::assign_submitted',
    ],
    // Track grading events.
    [
        'eventname' => '\core\event\user_graded',
        'callback'  => 'local_leduconx\event\observer::user_graded',
    ],
    // Track activity completion.
    [
        'eventname' => '\core\event\course_module_completion_updated',
        'callback'  => 'local_leduconx\event\observer::module_completed',
    ],
    // Track resource views.
    [
        'eventname' => '\mod_resource\event\course_module_viewed',
        'callback'  => 'local_leduconx\event\observer::resource_viewed',
    ],
    // Track forum posts.
    [
        'eventname' => '\mod_forum\event\post_created',
        'callback'  => 'local_leduconx\event\observer::forum_posted',
    ],
];
