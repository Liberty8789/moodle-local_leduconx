/**
 * Client-side time tracking module for Leducon Advanced Analytics.
 *
 * Pings the server periodically to record actual time spent on each page.
 * Detects user inactivity and pauses tracking automatically.
 *
 * @module     local_leduconx/tracking
 * @copyright  2024 Liberty Education Resources
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define(['jquery', 'core/ajax', 'core/log'], function($, Ajax, Log) {

    /** @var {number} Ping interval in milliseconds */
    var PING_INTERVAL = 30000; // 30 seconds.

    /** @var {number} Inactivity timeout in milliseconds */
    var INACTIVITY_TIMEOUT = 300000; // 5 minutes.

    /** @var {number} Accumulated seconds since last ping */
    var accumulatedSeconds = 0;

    /** @var {number} Last activity timestamp */
    var lastActivity = Date.now();

    /** @var {boolean} Whether user is currently active */
    var isActive = true;

    /** @var {number} Timer ID */
    var timerId = null;

    /** @var {number} Counter ID */
    var counterId = null;

    /** @var {object} Page info */
    var pageInfo = {};

    /**
     * Initialize tracking.
     *
     * @param {object} config - {courseid, page, param, ajax_interval, inactivity}
     */
    function init(config) {
        pageInfo = {
            courseid: config.courseid || 0,
            page: config.page || window.location.pathname,
            param: config.param || 0
        };

        if (config.ajax_interval) {
            PING_INTERVAL = config.ajax_interval * 1000;
        }
        if (config.inactivity) {
            INACTIVITY_TIMEOUT = config.inactivity * 1000;
        }

        // Track user activity events.
        var activityEvents = 'mousemove keydown scroll click touchstart';
        $(document).on(activityEvents, function() {
            lastActivity = Date.now();
            if (!isActive) {
                isActive = true;
                Log.debug('[LeduconX Tracking] User became active again');
            }
        });

        // Count seconds every second.
        counterId = setInterval(function() {
            if (isActive) {
                accumulatedSeconds++;
            }
            // Check inactivity.
            if (Date.now() - lastActivity > INACTIVITY_TIMEOUT) {
                if (isActive) {
                    isActive = false;
                    Log.debug('[LeduconX Tracking] User inactive, pausing');
                }
            }
        }, 1000);

        // Ping server at interval.
        timerId = setInterval(sendPing, PING_INTERVAL);

        // Send final ping on page unload.
        $(window).on('beforeunload', function() {
            sendPing();
        });

        // Also use sendBeacon for reliable final ping.
        if (navigator.sendBeacon) {
            window.addEventListener('visibilitychange', function() {
                if (document.visibilityState === 'hidden') {
                    var data = new FormData();
                    data.append('sesskey', M.cfg.sesskey);
                    data.append('courseid', pageInfo.courseid);
                    data.append('page', pageInfo.page);
                    data.append('param', pageInfo.param);
                    data.append('time', accumulatedSeconds);
                    navigator.sendBeacon(
                        M.cfg.wwwroot + '/local/leduconx/ajax.php?action=track',
                        data
                    );
                    accumulatedSeconds = 0;
                }
            });
        }

        Log.debug('[LeduconX Tracking] Initialized for course ' + pageInfo.courseid);
    }

    /**
     * Send accumulated time to server.
     */
    function sendPing() {
        if (accumulatedSeconds < 1) {
            return;
        }

        var timeToSend = accumulatedSeconds;
        accumulatedSeconds = 0;

        $.ajax({
            url: M.cfg.wwwroot + '/local/leduconx/ajax.php',
            method: 'POST',
            data: {
                action: 'track',
                sesskey: M.cfg.sesskey,
                courseid: pageInfo.courseid,
                page: pageInfo.page,
                param: pageInfo.param,
                time: timeToSend
            },
            dataType: 'json'
        }).fail(function() {
            // Re-add the time if ping failed.
            accumulatedSeconds += timeToSend;
            Log.debug('[LeduconX Tracking] Ping failed, will retry');
        });
    }

    return {
        init: init
    };
});
