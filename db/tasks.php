<?php
// This file is part of Moodle - http://moodle.org/

/**
 * Scheduled task definitions for local_leduconx.
 *
 * @package   local_leduconx
 * @copyright 2024 Liberty Education Resources
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$tasks = [
    // Compute engagement scores — runs every 6 hours.
    [
        'classname' => 'local_leduconx\task\compute_engagement',
        'blocking'  => 0,
        'minute'    => '15',
        'hour'      => '*/6',
        'day'       => '*',
        'month'     => '*',
        'dayofweek' => '*',
    ],
    // Compute predictive at-risk scores — runs every 6 hours (offset from engagement).
    [
        'classname' => 'local_leduconx\task\compute_predictions',
        'blocking'  => 0,
        'minute'    => '45',
        'hour'      => '*/6',
        'day'       => '*',
        'month'     => '*',
        'dayofweek' => '*',
    ],
    // Snapshot funnel data — runs once daily at 2:00 AM.
    [
        'classname' => 'local_leduconx\task\snapshot_funnels',
        'blocking'  => 0,
        'minute'    => '0',
        'hour'      => '2',
        'day'       => '*',
        'month'     => '*',
        'dayofweek' => '*',
    ],
];
