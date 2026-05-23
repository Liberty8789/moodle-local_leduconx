<?php
// This file is part of Moodle - http://moodle.org/

/**
 * Scheduled task: compute engagement scores for all users.
 *
 * @package   local_leduconx
 * @copyright 2024 Liberty Education Resources
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_leduconx\task;

defined('MOODLE_INTERNAL') || die();

class compute_engagement extends \core\task\scheduled_task {

    public function get_name(): string {
        return get_string('task_compute_engagement', 'local_leduconx');
    }

    public function execute(): void {
        $count = \local_leduconx\analytics\engagement_scorer::compute_all();
        mtrace("Computed engagement scores for {$count} users.");
    }
}
