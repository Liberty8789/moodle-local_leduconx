<?php
// This file is part of Moodle - http://moodle.org/

/**
 * Scheduled task: compute predictive at-risk scores.
 *
 * @package   local_leduconx
 * @copyright 2024 Liberty Education Resources
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_leduconx\task;

defined('MOODLE_INTERNAL') || die();

class compute_predictions extends \core\task\scheduled_task {

    public function get_name(): string {
        return get_string('task_compute_predictions', 'local_leduconx');
    }

    public function execute(): void {
        $count = \local_leduconx\analytics\predictive_risk::compute_all();
        mtrace("Computed at-risk scores for {$count} user-course pairs.");
    }
}
