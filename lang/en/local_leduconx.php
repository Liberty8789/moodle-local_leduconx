<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Language strings for local_leduconx.
 *
 * @package   local_leduconx
 * @copyright 2024 Liberty Education Resources
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

// =================================================================
// PLUGIN META
// =================================================================
$string['pluginname']  = 'Leducon Advanced Analytics';
$string['plugindesc']  = 'Advanced learning analytics extension for Leducon: funnels, engagement scoring, cohort retention, predictive at-risk, real-time dashboard, and course benchmarking.';

// =================================================================
// CAPABILITIES
// =================================================================
$string['leduconx:viewanalytics']  = 'View advanced analytics dashboards';
$string['leduconx:viewrealtime']   = 'View real-time active learners';
$string['leduconx:viewpredictive'] = 'View predictive at-risk scoring';

// =================================================================
// NAVIGATION
// =================================================================
$string['nav_advanced']     = 'Advanced Analytics';
$string['nav_funnel']       = 'Completion Funnel';
$string['nav_engagement']   = 'Engagement Scores';
$string['nav_cohort']       = 'Cohort Retention';
$string['nav_predictive']   = 'Predictive At-Risk';
$string['nav_realtime']     = 'Real-Time';
$string['nav_benchmark']    = 'Course Benchmarks';

// =================================================================
// FUNNEL
// =================================================================
$string['funnel_title']       = 'Completion Funnel';
$string['funnel_desc']        = 'Shows where learners drop off between enrollment and completion.';
$string['funnel_enrolled']    = 'Enrolled';
$string['funnel_started']     = 'Started (first activity)';
$string['funnel_halfway']     = 'Reached 50%';
$string['funnel_completed']   = 'Completed';
$string['funnel_dropoff']     = 'Drop-off';
$string['funnel_conversion']  = 'Conversion rate';
$string['funnel_allcourses']  = 'All courses';

// =================================================================
// ENGAGEMENT SCORING
// =================================================================
$string['engagement_title']      = 'Engagement Scores';
$string['engagement_desc']       = 'Composite engagement score (0-100) for each learner based on login frequency, time spent, activity diversity, recency, and progress velocity.';
$string['engagement_score']      = 'Engagement Score';
$string['engagement_high']       = 'Highly Engaged';
$string['engagement_medium']     = 'Moderately Engaged';
$string['engagement_low']        = 'Low Engagement';
$string['engagement_dormant']    = 'Dormant';
$string['engagement_factor_login']     = 'Login Frequency';
$string['engagement_factor_recency']   = 'Recency';
$string['engagement_factor_diversity'] = 'Activity Diversity';
$string['engagement_factor_progress']  = 'Progress Velocity';
$string['engagement_factor_streak']    = 'Streak Days';

// =================================================================
// COHORT RETENTION
// =================================================================
$string['cohort_title']       = 'Cohort Retention';
$string['cohort_desc']        = 'Track how engagement decays over time for learners grouped by enrollment month.';
$string['cohort_period']      = 'Enrollment Month';
$string['cohort_size']        = 'Cohort Size';
$string['cohort_week']        = 'Week {$a}';
$string['cohort_active']      = 'Active';
$string['cohort_retained']    = '% Retained';

// =================================================================
// PREDICTIVE AT-RISK
// =================================================================
$string['predictive_title']    = 'Predictive At-Risk';
$string['predictive_desc']     = 'Weighted probability of non-completion for each learner, based on multiple behavioral factors.';
$string['predictive_risk']     = 'Risk Score';
$string['predictive_critical'] = 'Critical';
$string['predictive_high']     = 'High Risk';
$string['predictive_medium']   = 'Medium Risk';
$string['predictive_low']      = 'Low Risk';
$string['predictive_factor_inactive']   = 'Days inactive';
$string['predictive_factor_behind']     = 'Behind peers';
$string['predictive_factor_velocity']   = 'Progress stalled';
$string['predictive_factor_failrate']   = 'Quiz fail rate';
$string['predictive_factor_nostart']    = 'Never started';

// =================================================================
// REAL-TIME
// =================================================================
$string['realtime_title']         = 'Real-Time Dashboard';
$string['realtime_desc']          = 'Live view of currently active learners and recent events.';
$string['realtime_active_now']    = 'Active Right Now';
$string['realtime_last5min']      = 'Last 5 minutes';
$string['realtime_last15min']     = 'Last 15 minutes';
$string['realtime_last60min']     = 'Last hour';
$string['realtime_activity_feed'] = 'Live Activity Feed';
$string['realtime_topcourses']    = 'Top Active Courses';
$string['realtime_event_login']   = 'logged in';
$string['realtime_event_quiz']    = 'submitted a quiz';
$string['realtime_event_scorm']   = 'completed a SCORM';
$string['realtime_event_assign']  = 'submitted an assignment';
$string['realtime_event_forum']   = 'posted in a forum';
$string['realtime_event_complete'] = 'completed a course';

// =================================================================
// BENCHMARKING
// =================================================================
$string['benchmark_title']        = 'Course Benchmarks';
$string['benchmark_desc']         = 'Compare each course against the site-wide average to find outliers.';
$string['benchmark_course']       = 'Course';
$string['benchmark_enrolled']     = 'Enrolled';
$string['benchmark_completion']   = 'Completion %';
$string['benchmark_avggrade']     = 'Avg Grade %';
$string['benchmark_siteavg']      = 'Site Average';
$string['benchmark_delta']        = 'vs Average';
$string['benchmark_above']        = 'Above Average';
$string['benchmark_below']        = 'Below Average';

// =================================================================
// SETTINGS
// =================================================================
$string['settings_heading']           = 'Advanced Analytics Settings';
$string['settings_engagement_weights'] = 'Engagement score weights';
$string['settings_engagement_weights_desc'] = 'Comma-separated weights for: login frequency, recency, activity diversity, progress velocity, streak. Must sum to 100.';
$string['settings_risk_threshold_critical'] = 'Critical risk threshold';
$string['settings_risk_threshold_critical_desc'] = 'Risk score above this value is marked Critical (0-100).';
$string['settings_risk_threshold_high'] = 'High risk threshold';
$string['settings_risk_threshold_high_desc'] = 'Risk score above this value is marked High (0-100).';
$string['settings_realtime_refresh']  = 'Real-time refresh interval (seconds)';
$string['settings_realtime_refresh_desc'] = 'How often the real-time dashboard auto-refreshes. Lower = more server load.';

// =================================================================
// TRACKING SETTINGS
// =================================================================
$string['settings_tracking_heading']         = 'Time Tracking';
$string['settings_tracking_enabled']         = 'Enable client-side time tracking';
$string['settings_tracking_enabled_desc']    = 'Track actual time spent per page via JavaScript pings. Provides accurate engagement data.';
$string['settings_tracking_interval']        = 'Tracking ping interval (seconds)';
$string['settings_tracking_interval_desc']   = 'How often the browser sends time data to the server. Lower = more accurate but more server load. Default: 30.';
$string['settings_tracking_inactivity']      = 'Inactivity timeout (seconds)';
$string['settings_tracking_inactivity_desc'] = 'Pause tracking after this many seconds of no mouse/keyboard activity. Default: 300 (5 minutes).';

// =================================================================
// COLUMN VISIBILITY SETTINGS
// =================================================================
$string['settings_columns_heading']        = 'Table Column Visibility';
$string['settings_columns_heading_desc']   = 'Choose which factor columns to show in the engagement and risk tables.';
$string['settings_engagement_columns']     = 'Engagement table columns';
$string['settings_engagement_columns_desc'] = 'Select which factor columns to display on the Engagement Scores page.';
$string['settings_risk_columns']           = 'Risk table columns';
$string['settings_risk_columns_desc']      = 'Select which factor columns to display on the Predictive At-Risk page.';

// =================================================================
// MESSAGE PROVIDERS
// =================================================================
$string['messageprovider:atrisk_alert']     = 'At-risk learner alerts';
$string['messageprovider:engagement_drop']  = 'Engagement drop notifications';
$string['messageprovider:analytics_digest'] = 'Analytics digest summary';

// =================================================================
// TASKS
// =================================================================
$string['task_compute_engagement'] = 'Compute engagement scores';
$string['task_compute_predictions'] = 'Compute predictive at-risk scores';
$string['task_snapshot_funnels']   = 'Snapshot funnel data for trend tracking';
