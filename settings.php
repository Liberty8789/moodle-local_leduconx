<?php
// This file is part of Moodle - http://moodle.org/

/**
 * Plugin settings for local_leduconx.
 *
 * @package   local_leduconx
 * @copyright 2024 Liberty Education Resources
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {

    $settings = new admin_settingpage('local_leduconx', get_string('pluginname', 'local_leduconx'));

    // Heading.
    $settings->add(new admin_setting_heading(
        'local_leduconx/heading',
        get_string('settings_heading', 'local_leduconx'),
        ''
    ));

    // Engagement score weights.
    $settings->add(new admin_setting_configtext(
        'local_leduconx/engagement_weights',
        get_string('settings_engagement_weights', 'local_leduconx'),
        get_string('settings_engagement_weights_desc', 'local_leduconx'),
        '25,25,15,20,15',
        PARAM_TEXT
    ));

    // Critical risk threshold.
    $settings->add(new admin_setting_configtext(
        'local_leduconx/risk_threshold_critical',
        get_string('settings_risk_threshold_critical', 'local_leduconx'),
        get_string('settings_risk_threshold_critical_desc', 'local_leduconx'),
        '80',
        PARAM_INT
    ));

    // High risk threshold.
    $settings->add(new admin_setting_configtext(
        'local_leduconx/risk_threshold_high',
        get_string('settings_risk_threshold_high', 'local_leduconx'),
        get_string('settings_risk_threshold_high_desc', 'local_leduconx'),
        '60',
        PARAM_INT
    ));

    // Real-time refresh interval.
    $settings->add(new admin_setting_configtext(
        'local_leduconx/realtime_refresh',
        get_string('settings_realtime_refresh', 'local_leduconx'),
        get_string('settings_realtime_refresh_desc', 'local_leduconx'),
        '30',
        PARAM_INT
    ));

    $ADMIN->add('localplugins', $settings);
}
