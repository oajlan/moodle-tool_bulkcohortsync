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
 * Bulk course resources upload page for tool_bulkcohortsync plugin.
 *
 * @package    tool_bulkcohortsync
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$catid = optional_param('catid', 0, PARAM_INT);

admin_externalpage_setup(
    'tool_bulkcohortsync',
    '',
    $catid > 0 ? ['catid' => $catid] : null,
    new moodle_url('/admin/tool/bulkcohortsync/bulk_resources.php')
);

// Fetch all categories for the dropdown.
$categories = $DB->get_records('course_categories', null, 'sortorder ASC', 'id, name, parent, depth');

// Fetch courses for the selected category if selected.
$coursesincat = [];
if ($catid > 0) {
    $coursesincat = $DB->get_records_select(
        'course',
        "category = :catid AND format <> 'site'",
        ['catid' => $catid],
        'fullname ASC',
        'id, fullname, shortname'
    );
}

$logs = [];
$mform = null;

if ($catid > 0 && !empty($coursesincat)) {
    $formurl = new moodle_url('/admin/tool/bulkcohortsync/bulk_resources.php', ['catid' => $catid]);
    $mform = new \tool_bulkcohortsync\form\bulk_resources_form($formurl, [
        'courses' => $coursesincat,
        'catid' => $catid,
    ]);

    if ($mform->is_cancelled()) {
        redirect(new moodle_url('/admin/tool/bulkcohortsync/bulk_resources.php'));
    } else if ($data = $mform->get_data()) {
        foreach ($coursesincat as $c) {
            $cid = $c->id;
            $title = trim($data->{"title_{$cid}"} ?? '');
            $url = trim($data->{"url_{$cid}"} ?? '');
            $draftitemid = (int) ($data->{"file_{$cid}"} ?? 0);

            $courselogs = \tool_bulkcohortsync\helper::add_course_material($c, $title, $draftitemid, $url);
            if (!empty($courselogs)) {
                $logs = array_merge($logs, $courselogs);
            }
        }
    }
}

// Initialize AMD JS for category selector auto-submit.
$PAGE->requires->js_call_amd('tool_bulkcohortsync/main', 'initResources');

$page = new \tool_bulkcohortsync\output\bulk_resources_page(
    $catid,
    $categories,
    $logs,
    $mform,
    !empty($coursesincat)
);
$renderer = $PAGE->get_renderer('tool_bulkcohortsync');

echo $OUTPUT->header();
echo $renderer->render($page);
echo $OUTPUT->footer();
