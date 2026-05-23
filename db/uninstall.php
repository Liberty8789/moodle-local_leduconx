<?php
// This file is part of Moodle - http://moodle.org/

/**
 * Uninstall cleanup for local_leduconx.
 *
 * Removes all plugin tables and cached data on uninstall.
 *
 * @package   local_leduconx
 * @copyright 2024 Liberty Education Resources
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

function xmldb_local_leduconx_uninstall() {
    global $DB;

    $dbman = $DB->get_manager();

    // Drop all plugin tables.
    $tables = [
        'local_leduconx_engagement',
        'local_leduconx_atrisk',
        'local_leduconx_funnel',
        'local_leduconx_tracking',
    ];

    foreach ($tables as $tablename) {
        $table = new xmldb_table($tablename);
        if ($dbman->table_exists($table)) {
            $dbman->drop_table($table);
        }
    }

    // Purge all caches.
    $caches = [
        'engagement_scores',
        'atrisk_scores',
        'funnel_data',
        'benchmark_data',
        'realtime_counts',
        'tracking_config',
    ];
    foreach ($caches as $cachename) {
        try {
            $cache = cache::make('local_leduconx', $cachename);
            $cache->purge();
        } catch (\Throwable $e) {
            // Cache may not exist yet.
        }
    }

    // Remove plugin config.
    unset_all_config_for_plugin('local_leduconx');

    return true;
}
