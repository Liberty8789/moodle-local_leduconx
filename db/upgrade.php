<?php
// This file is part of Moodle - http://moodle.org/

/**
 * Upgrade steps for local_leduconx.
 *
 * @package   local_leduconx
 * @copyright 2024 Liberty Education Resources
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

function xmldb_local_leduconx_upgrade($oldversion) {
    global $DB;

    $dbman = $DB->get_manager();

    // 2026052300: Add client-side tracking table.
    if ($oldversion < 2026052300) {
        $table = new xmldb_table('local_leduconx_tracking');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id',          XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('userid',      XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('courseid',    XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('page',        XMLDB_TYPE_CHAR,    '255', null, XMLDB_NOTNULL, null, '');
            $table->add_field('param',       XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('visits',      XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('timespend',   XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('firstaccess', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('lastaccess',  XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_index('userid_courseid_page', XMLDB_INDEX_NOTUNIQUE, ['userid', 'courseid', 'page']);
            $table->add_index('userid',     XMLDB_INDEX_NOTUNIQUE, ['userid']);
            $table->add_index('courseid',   XMLDB_INDEX_NOTUNIQUE, ['courseid']);
            $table->add_index('lastaccess', XMLDB_INDEX_NOTUNIQUE, ['lastaccess']);
            $dbman->create_table($table);
        }

        upgrade_plugin_savepoint(true, 2026052300, 'local', 'leduconx');
    }

    return true;
}
