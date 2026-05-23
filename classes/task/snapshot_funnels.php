<?php
// This file is part of Moodle - http://moodle.org/

/**
 * Scheduled task: snapshot daily funnel data for trend tracking.
 *
 * @package   local_leduconx
 * @copyright 2024 Liberty Education Resources
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_leduconx\task;

defined('MOODLE_INTERNAL') || die();

class snapshot_funnels extends \core\task\scheduled_task {

    public function get_name(): string {
        return get_string('task_snapshot_funnels', 'local_leduconx');
    }

    public function execute(): void {
        $count = \local_leduconx\analytics\funnel_analyzer::snapshot_all();
        mtrace("Snapshotted funnel data for {$count} courses.");
    }
}
