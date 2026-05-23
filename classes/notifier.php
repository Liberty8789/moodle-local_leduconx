<?php
// This file is part of Moodle - http://moodle.org/

/**
 * Notification sender using Moodle's message API.
 *
 * Uses registered message providers so users can configure
 * their preferred notification channels (email, mobile, popup).
 *
 * @package   local_leduconx
 * @copyright 2024 Liberty Education Resources
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_leduconx;

defined('MOODLE_INTERNAL') || die();

class notifier {

    /**
     * Send an at-risk alert to a user's teachers/managers.
     *
     * @param int    $userid     The at-risk learner
     * @param int    $courseid   The course
     * @param float  $riskscore  The risk score
     * @param string $band       Risk band (critical, high, etc.)
     */
    public static function send_atrisk_alert(int $userid, int $courseid, float $riskscore, string $band): void {
        global $DB;

        $user = $DB->get_record('user', ['id' => $userid]);
        $course = $DB->get_record('course', ['id' => $courseid]);
        if (!$user || !$course) {
            return;
        }

        $learnername = fullname($user);
        $coursename = $course->fullname;

        // Find teachers/managers in this course context.
        $ctx = \context_course::instance($courseid);
        $teachers = get_enrolled_users($ctx, 'local/leduconx:viewpredictive');

        foreach ($teachers as $teacher) {
            $message = new \core\message\message();
            $message->component         = 'local_leduconx';
            $message->name              = 'atrisk_alert';
            $message->userfrom          = \core_user::get_noreply_user();
            $message->userto            = $teacher;
            $message->subject           = get_string('predictive_title', 'local_leduconx')
                . ': ' . $learnername . ' (' . strtoupper($band) . ')';
            $message->fullmessage       = "$learnername is at $band risk (score: $riskscore) "
                . "of not completing $coursename.";
            $message->fullmessageformat = FORMAT_PLAIN;
            $message->fullmessagehtml   = '<p><strong>' . s($learnername) . '</strong> is at '
                . '<span style="color:red;font-weight:bold;">' . strtoupper(s($band)) . '</span> '
                . 'risk (score: ' . $riskscore . ') of not completing '
                . '<em>' . s($coursename) . '</em>.</p>'
                . '<p><a href="' . (new \moodle_url('/local/leduconx/analytics/predictive.php', [
                    'courseid' => $courseid,
                ]))->out(false) . '">View Predictive Dashboard</a></p>';
            $message->smallmessage      = "$learnername: $band risk ($riskscore) in $coursename";
            $message->notification      = 1;
            $message->contexturl        = new \moodle_url('/local/leduconx/analytics/predictive.php', [
                'courseid' => $courseid,
            ]);
            $message->contexturlname    = get_string('predictive_title', 'local_leduconx');

            message_send($message);
        }
    }

    /**
     * Send engagement drop notification.
     *
     * @param int   $userid    The learner
     * @param float $oldscore  Previous engagement score
     * @param float $newscore  New engagement score
     * @param string $oldband  Previous band
     * @param string $newband  New band
     */
    public static function send_engagement_drop(int $userid, float $oldscore, float $newscore,
                                                  string $oldband, string $newband): void {
        global $DB;

        $user = $DB->get_record('user', ['id' => $userid]);
        if (!$user) {
            return;
        }

        $learnername = fullname($user);

        // Notify managers with viewanalytics capability.
        $ctx = \context_system::instance();
        $managers = get_users_by_capability($ctx, 'local/leduconx:viewanalytics', 'u.*');

        foreach ($managers as $manager) {
            $message = new \core\message\message();
            $message->component         = 'local_leduconx';
            $message->name              = 'engagement_drop';
            $message->userfrom          = \core_user::get_noreply_user();
            $message->userto            = $manager;
            $message->subject           = get_string('engagement_title', 'local_leduconx')
                . ': ' . $learnername . ' dropped to ' . $newband;
            $message->fullmessage       = "$learnername engagement dropped from $oldscore ($oldband) "
                . "to $newscore ($newband).";
            $message->fullmessageformat = FORMAT_PLAIN;
            $message->fullmessagehtml   = '<p><strong>' . s($learnername) . '</strong> engagement '
                . 'dropped from ' . $oldscore . ' (' . s($oldband) . ') to '
                . '<strong>' . $newscore . '</strong> (' . s($newband) . ').</p>';
            $message->smallmessage      = "$learnername: engagement $oldscore→$newscore";
            $message->notification      = 1;

            message_send($message);
        }
    }

    /**
     * Send analytics digest summary.
     *
     * @param object $recipient  User object
     * @param string $subject    Email subject
     * @param string $htmlbody   HTML content
     */
    public static function send_digest(object $recipient, string $subject, string $htmlbody): void {
        $message = new \core\message\message();
        $message->component         = 'local_leduconx';
        $message->name              = 'analytics_digest';
        $message->userfrom          = \core_user::get_noreply_user();
        $message->userto            = $recipient;
        $message->subject           = $subject;
        $message->fullmessage       = html_to_text($htmlbody);
        $message->fullmessageformat = FORMAT_HTML;
        $message->fullmessagehtml   = $htmlbody;
        $message->smallmessage      = $subject;
        $message->notification      = 1;

        message_send($message);
    }
}
