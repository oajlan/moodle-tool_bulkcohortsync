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
 * CLI execution runner for bulk cohort synchronisation.
 *
 * @package    tool_bulkcohortsync
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_bulkcohortsync;

use core\session\manager;

/**
 * Testable CLI runner that resolves CLI options and runs cohort sync.
 *
 * @package    tool_bulkcohortsync
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cli_runner {
    /**
     * Execute bulk cohort sync using CLI option values.
     *
     * @param array $options CLI options ('courses', 'cohorts', 'role', 'user').
     * @return array Execution result with keys 'exitcode', 'fatal', 'warnings', 'logs', and 'messages'.
     */
    public static function run(array $options): array {
        global $DB;

        $warnings = [];
        $messages = [];
        $logs = [];

        $requesteduser = trim((string) ($options['user'] ?? ''));
        if ($requesteduser !== '') {
            $cliuser = $DB->get_record('user', [
                'username' => $requesteduser,
                'deleted' => 0,
                'suspended' => 0,
            ]);
            if (!$cliuser) {
                return [
                    'exitcode' => 1,
                    'fatal' => "Error: Active user '{$requesteduser}' not found.",
                    'warnings' => $warnings,
                    'logs' => $logs,
                    'messages' => $messages,
                ];
            }
        } else {
            $cliuser = get_admin();
            if (!$cliuser) {
                return [
                    'exitcode' => 1,
                    'fatal' => 'Error: Could not locate a site administrator account.',
                    'warnings' => $warnings,
                    'logs' => $logs,
                    'messages' => $messages,
                ];
            }
        }

        // Establish an authenticated CLI user context before capability and cohort availability checks.
        manager::init_empty_session();
        manager::set_user($cliuser);

        // Resolve role.
        $roleshortname = trim((string) ($options['role'] ?? 'student'));
        if ($roleshortname === '') {
            $roleshortname = 'student';
        }
        $role = $DB->get_record('role', ['shortname' => $roleshortname]);
        if (!$role) {
            return [
                'exitcode' => 1,
                'fatal' => "Error: Role '{$roleshortname}' not found.",
                'warnings' => $warnings,
                'logs' => $logs,
                'messages' => $messages,
            ];
        }

        // Resolve courses.
        $coursesinput = explode(',', (string) ($options['courses'] ?? ''));
        $courseids = [];
        foreach ($coursesinput as $ci) {
            $ci = trim($ci);
            if ($ci === '') {
                continue;
            }
            $course = is_numeric($ci)
                ? $DB->get_record('course', ['id' => (int) $ci])
                : $DB->get_record('course', ['shortname' => $ci]);
            if ($course) {
                $courseids[] = (int) $course->id;
            } else {
                $warnings[] = "Warning: Course '{$ci}' not found. Skipping.";
            }
        }

        // Resolve cohorts.
        $cohortsinput = explode(',', (string) ($options['cohorts'] ?? ''));
        $cohortids = [];
        foreach ($cohortsinput as $ch) {
            $ch = trim($ch);
            if ($ch === '') {
                continue;
            }
            if (is_numeric($ch)) {
                $cohort = $DB->get_record('cohort', ['id' => (int) $ch]);
            } else {
                $cohort = $DB->get_record('cohort', ['idnumber' => $ch]);
                if (!$cohort) {
                    $cohort = $DB->get_record('cohort', ['name' => $ch]);
                }
            }
            if ($cohort) {
                $cohortids[] = (int) $cohort->id;
            } else {
                $warnings[] = "Warning: Cohort '{$ch}' not found. Skipping.";
            }
        }

        if (empty($courseids)) {
            return [
                'exitcode' => 1,
                'fatal' => 'Error: No valid courses resolved.',
                'warnings' => $warnings,
                'logs' => $logs,
                'messages' => $messages,
            ];
        }

        if (empty($cohortids)) {
            return [
                'exitcode' => 1,
                'fatal' => 'Error: No valid cohorts resolved.',
                'warnings' => $warnings,
                'logs' => $logs,
                'messages' => $messages,
            ];
        }

        $logs = helper::sync_cohorts_to_courses($courseids, $cohortids, (int) $role->id, false);
        $haserrors = false;
        foreach ($logs as $res) {
            if ($res['type'] === 'error') {
                $haserrors = true;
            }
            $messages[] = ucfirst($res['type']) . ': ' . $res['message'];
        }
        $messages[] = 'Bulk sync completed.';

        return [
            'exitcode' => $haserrors ? 1 : 0,
            'fatal' => null,
            'warnings' => $warnings,
            'logs' => $logs,
            'messages' => $messages,
        ];
    }
}
