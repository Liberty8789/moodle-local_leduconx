<?php
// This file is part of Moodle - http://moodle.org/

/**
 * Message provider definitions for local_leduconx.
 *
 * Allows users to configure notification channels (email, mobile, popup)
 * via Moodle's messaging preferences.
 *
 * @package   local_leduconx
 * @copyright 2024 Liberty Education Resources
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$messageproviders = [
    // At-risk alert: sent when a learner crosses into critical/high risk.
    'atrisk_alert' => [
        'capability' => 'local/leduconx:viewpredictive',
    ],
    // Engagement drop: sent when a learner's engagement drops significantly.
    'engagement_drop' => [
        'capability' => 'local/leduconx:viewanalytics',
    ],
    // Analytics digest: periodic summary for managers.
    'analytics_digest' => [
        'capability' => 'local/leduconx:viewanalytics',
    ],
];
