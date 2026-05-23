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

    // ── Tracking Settings ─────────────────────────────────────────
    $settings->add(new admin_setting_heading(
        'local_leduconx/tracking_heading',
        get_string('settings_tracking_heading', 'local_leduconx'),
        ''
    ));

    // Enable client-side time tracking.
    $settings->add(new admin_setting_configcheckbox(
        'local_leduconx/tracking_enabled',
        get_string('settings_tracking_enabled', 'local_leduconx'),
        get_string('settings_tracking_enabled_desc', 'local_leduconx'),
        '1'
    ));

    // Tracking AJAX ping interval (seconds).
    $settings->add(new admin_setting_configtext(
        'local_leduconx/tracking_interval',
        get_string('settings_tracking_interval', 'local_leduconx'),
        get_string('settings_tracking_interval_desc', 'local_leduconx'),
        '30',
        PARAM_INT
    ));

    // Inactivity timeout (seconds).
    $settings->add(new admin_setting_configtext(
        'local_leduconx/tracking_inactivity',
        get_string('settings_tracking_inactivity', 'local_leduconx'),
        get_string('settings_tracking_inactivity_desc', 'local_leduconx'),
        '300',
        PARAM_INT
    ));

    // ── Column Visibility ─────────────────────────────────────────
    $settings->add(new admin_setting_heading(
        'local_leduconx/columns_heading',
        get_string('settings_columns_heading', 'local_leduconx'),
        get_string('settings_columns_heading_desc', 'local_leduconx')
    ));

    // Engagement table columns.
    $engcols = [
        'login_freq'   => get_string('engagement_factor_login', 'local_leduconx'),
        'recency'      => get_string('engagement_factor_recency', 'local_leduconx'),
        'diversity'    => get_string('engagement_factor_diversity', 'local_leduconx'),
        'progress_vel' => get_string('engagement_factor_progress', 'local_leduconx'),
        'streak'       => get_string('engagement_factor_streak', 'local_leduconx'),
    ];
    $settings->add(new admin_setting_configmulticheckbox(
        'local_leduconx/engagement_columns',
        get_string('settings_engagement_columns', 'local_leduconx'),
        get_string('settings_engagement_columns_desc', 'local_leduconx'),
        array_fill_keys(array_keys($engcols), 1),
        $engcols
    ));

    // Risk table columns.
    $riskcols = [
        'factor_inactive' => get_string('predictive_factor_inactive', 'local_leduconx'),
        'factor_behind'   => get_string('predictive_factor_behind', 'local_leduconx'),
        'factor_velocity' => get_string('predictive_factor_velocity', 'local_leduconx'),
        'factor_failrate' => get_string('predictive_factor_failrate', 'local_leduconx'),
        'factor_nostart'  => get_string('predictive_factor_nostart', 'local_leduconx'),
    ];
    $settings->add(new admin_setting_configmulticheckbox(
        'local_leduconx/risk_columns',
        get_string('settings_risk_columns', 'local_leduconx'),
        get_string('settings_risk_columns_desc', 'local_leduconx'),
        array_fill_keys(array_keys($riskcols), 1),
        $riskcols
    ));

    $ADMIN->add('localplugins', $settings);
}
