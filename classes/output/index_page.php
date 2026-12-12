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
 * Renderable and templatable output for the index page.
 *
 * @package    tool_bulkcohortsync
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_bulkcohortsync\output;

defined('MOODLE_INTERNAL') || die();

use core_text;
use moodle_url;
use renderable;
use renderer_base;
use templatable;
use tool_bulkcohortsync\helper;

/**
 * Renderable and templatable class representing the index page.
 *
 * @package    tool_bulkcohortsync
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class index_page implements renderable, templatable {

    /** @var array Execution logs from form processing. */
    protected $logs;

    /**
     * Constructor.
     *
     * @param array $logs Execution logs.
     */
    public function __construct(array $logs = []) {
        $this->logs = $logs;
    }

    /**
     * Export data for Mustache template.
     *
     * @param renderer_base $output The renderer.
     * @return array Exported data.
     */
    public function export_for_template(renderer_base $output): array {
        global $DB;

        // Categories tree.
        $tree = helper::get_category_tree();
        $categoriestemplate = helper::export_category_tree_for_template($tree);

        // Cohorts.
        $cohorts = $DB->get_records('cohort', null, 'name ASC', 'id, name, idnumber');
        $cohortsdata = [];
        foreach ($cohorts as $coh) {
            $cohortname = format_string($coh->name);
            $cohortsdata[] = [
                'id' => $coh->id,
                'name' => $cohortname,
                'idnumber' => $coh->idnumber,
                'searchname' => core_text::strtolower($cohortname . ' ' . $coh->idnumber),
            ];
        }

        // Assignable course roles using core role checks and localized role names.
        $rolesdata = helper::get_available_course_roles();

        // Logs.
        $logsdata = [];
        foreach ($this->logs as $log) {
            $logsdata[] = [
                'type' => $log['type'],
                'badge' => core_text::strtoupper($log['type']),
                'message' => $log['message'],
            ];
        }

        return [
            'sesskey' => sesskey(),
            'cohortsyncurl' => (new moodle_url('/admin/tool/bulkcohortsync/index.php'))->out(false),
            'resourcesurl' => (new moodle_url('/admin/tool/bulkcohortsync/bulk_resources.php'))->out(false),
            'iscohortsyncactive' => true,
            'isresourcesactive' => false,
            'haslogs' => !empty($logsdata),
            'logs' => $logsdata,
            'categories' => $categoriestemplate,
            'hascategories' => !empty($categoriestemplate),
            'cohorts' => $cohortsdata,
            'hascohorts' => !empty($cohortsdata),
            'roles' => $rolesdata,
        ];
    }
}
