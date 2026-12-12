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
 * CLI script to bulk sync cohorts to courses.
 *
 * @package    tool_bulkcohortsync
 * @subpackage cli
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');

$longparams = [
    'help' => false,
    'courses' => '',
    'cohorts' => '',
    'role' => 'student',
    'user' => '',
];

$shortparams = [
    'h' => 'help',
];

list($options, $unrecognized) = cli_get_params($longparams, $shortparams);

if ($unrecognized) {
    $unrecognized = implode("\n  ", $unrecognized);
    cli_error(get_string('cliunknowoption', 'admin', $unrecognized));
}

if ($options['help'] || empty($options['courses']) || empty($options['cohorts'])) {
    $help = "Bulk Cohort Sync CLI Tool

Options:
-h, --help            Print out this help.
--courses=C1,C2...    Comma-separated list of course shortnames or course IDs.
--cohorts=CO1,CO2...  Comma-separated list of cohort idnumbers, names, or IDs.
--role=student        Role shortname to assign (default: student).
--user=USERNAME       Optional username to execute capability checks as (default: primary site admin).

Example:
php admin/tool/bulkcohortsync/cli/sync.php --courses=CS_2026,CS_AI_101 --cohorts=32-27,32-28
";
    cli_writeln($help);
    exit(0);
}

// Establish an authenticated CLI user context before capability and cohort availability checks.
if (!empty($options['user'])) {
    $cliuser = $DB->get_record('user', [
        'username' => trim($options['user']),
        'deleted' => 0,
        'suspended' => 0,
    ]);
    if (!$cliuser) {
        cli_error("Error: Active user '{$options['user']}' not found.");
    }
} else {
    $cliuser = get_admin();
    if (!$cliuser) {
        cli_error('Error: Could not locate a site administrator account.');
    }
}

\core\session\manager::init_empty_session();
\core\session\manager::set_user($cliuser);

// Resolve role.
$roleshortname = $options['role'];
$role = $DB->get_record('role', ['shortname' => $roleshortname]);
if (!$role) {
    cli_error("Error: Role '$roleshortname' not found.");
}

// Resolve courses.
$coursesinput = explode(',', $options['courses']);
$courseids = [];
foreach ($coursesinput as $ci) {
    $ci = trim($ci);
    if (empty($ci)) {
        continue;
    }
    $c = is_numeric($ci) ? $DB->get_record('course', ['id' => (int) $ci]) : $DB->get_record('course', ['shortname' => $ci]);
    if ($c) {
        $courseids[] = (int) $c->id;
    } else {
        cli_writeln("Warning: Course '$ci' not found. Skipping.");
    }
}

// Resolve cohorts.
$cohortsinput = explode(',', $options['cohorts']);
$cohortids = [];
foreach ($cohortsinput as $ch) {
    $ch = trim($ch);
    if (empty($ch)) {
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
        cli_writeln("Warning: Cohort '$ch' not found. Skipping.");
    }
}

if (empty($courseids)) {
    cli_error('Error: No valid courses resolved.');
}
if (empty($cohortids)) {
    cli_error('Error: No valid cohorts resolved.');
}

$logs = \tool_bulkcohortsync\helper::sync_cohorts_to_courses($courseids, $cohortids, (int) $role->id, false);
$haserrors = false;
foreach ($logs as $res) {
    if ($res['type'] === 'error') {
        $haserrors = true;
    }
    cli_writeln(ucfirst($res['type']) . ': ' . $res['message']);
}

cli_writeln('Bulk sync completed.');
exit($haserrors ? 1 : 0);
