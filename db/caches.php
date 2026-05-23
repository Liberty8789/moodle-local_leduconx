<?php
// This file is part of Moodle - http://moodle.org/

/**
 * Cache definitions for local_leduconx.
 *
 * @package   local_leduconx
 * @copyright 2024 Liberty Education Resources
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$definitions = [
    // Engagement scores — invalidated every 6 hours by cron.
    'engagement_scores' => [
        'mode'       => cache_store::MODE_APPLICATION,
        'simplekeys' => true,
        'simpledata' => false,
        'ttl'        => 21600, // 6 hours.
    ],
    // At-risk scores — invalidated every 6 hours by cron.
    'atrisk_scores' => [
        'mode'       => cache_store::MODE_APPLICATION,
        'simplekeys' => true,
        'simpledata' => false,
        'ttl'        => 21600,
    ],
    // Funnel data — live queries, cached 15 minutes.
    'funnel_data' => [
        'mode'       => cache_store::MODE_APPLICATION,
        'simplekeys' => true,
        'simpledata' => false,
        'ttl'        => 900,
    ],
    // Benchmark data — heavy queries, cached 30 minutes.
    'benchmark_data' => [
        'mode'       => cache_store::MODE_APPLICATION,
        'simplekeys' => true,
        'simpledata' => false,
        'ttl'        => 1800,
    ],
    // Real-time counts — very short TTL.
    'realtime_counts' => [
        'mode'       => cache_store::MODE_APPLICATION,
        'simplekeys' => true,
        'simpledata' => false,
        'ttl'        => 30,
    ],
    // Tracking config — rarely changes.
    'tracking_config' => [
        'mode'       => cache_store::MODE_APPLICATION,
        'simplekeys' => true,
        'simpledata' => true,
        'ttl'        => 3600,
    ],
];
