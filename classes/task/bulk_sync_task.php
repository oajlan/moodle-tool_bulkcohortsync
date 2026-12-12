<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Ad hoc task for large bulk cohort sync operations.
 *
 * @package    tool_bulkcohortsync
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_bulkcohortsync\task;

use core\task\adhoc_task;
use tool_bulkcohortsync\helper;

/**
 * Ad hoc task that processes large batches of cohort-to-course synchronisations.
 *
 * @package    tool_bulkcohortsync
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class bulk_sync_task extends adhoc_task {

    /**
     * Execute the bulk cohort sync task.
     */
    public function execute(): void {
        global $USER;

        $data = $this->get_custom_data();
        if (empty($data->courseids) || empty($data->cohortids) || !isset($data->roleid)) {
            mtrace('tool_bulkcohortsync: Missing required custom data for bulk_sync_task.');
            return;
        }

        // Ensure an active user context is established if none was bound to the task.
        if (empty($USER->id)) {
            $admin = get_admin();
            if ($admin) {
                \core\session\manager::set_user($admin);
            }
        }

        $logs = helper::sync_cohorts_to_courses(
            (array) $data->courseids,
            (array) $data->cohortids,
            (int) $data->roleid,
            false
        );

        foreach ($logs as $log) {
            mtrace('[' . strtoupper($log['type']) . '] ' . $log['message']);
        }
    }
}
