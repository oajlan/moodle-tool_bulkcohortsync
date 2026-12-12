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

[$options, $unrecognized] = cli_get_params($longparams, $shortparams);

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

$result = \tool_bulkcohortsync\cli_runner::run($options);

foreach ($result['warnings'] as $warning) {
    cli_writeln($warning);
}

if ($result['fatal'] !== null) {
    cli_error($result['fatal']);
}

foreach ($result['messages'] as $message) {
    cli_writeln($message);
}

exit($result['exitcode']);
