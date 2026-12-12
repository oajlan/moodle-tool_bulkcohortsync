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
 * Renderable and templatable output for the bulk course resources page.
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
use tool_bulkcohortsync\form\bulk_resources_form;

/**
 * Renderable and templatable class representing the bulk resources upload page.
 *
 * @package    tool_bulkcohortsync
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class bulk_resources_page implements renderable, templatable {

    /** @var int Selected category ID. */
    protected $catid;

    /** @var array List of course categories. */
    protected $categories;

    /** @var array Execution logs. */
    protected $logs;

    /** @var bulk_resources_form|null Rendered Moodle form instance. */
    protected $mform;

    /** @var bool Whether courses exist inside the selected category. */
    protected $hascourses;

    /**
     * Constructor.
     *
     * @param int $catid Selected category ID.
     * @param array $categories Category records.
     * @param array $logs Execution logs.
     * @param bulk_resources_form|null $mform Moodle form object.
     * @param bool $hascourses Whether any courses were found in the selected category.
     */
    public function __construct(
        int $catid,
        array $categories,
        array $logs = [],
        ?bulk_resources_form $mform = null,
        bool $hascourses = false
    ) {
        $this->catid = $catid;
        $this->categories = $categories;
        $this->logs = $logs;
        $this->mform = $mform;
        $this->hascourses = $hascourses;
    }

    /**
     * Export data for Mustache template.
     *
     * @param renderer_base $output The renderer.
     * @return array Exported data.
     */
    public function export_for_template(renderer_base $output): array {
        $categoriesdata = [];
        foreach ($this->categories as $cat) {
            $depth = max(0, (int) $cat->depth - 1);
            $indent = str_repeat('— ', $depth);
            $categoriesdata[] = [
                'id' => (int) $cat->id,
                'label' => $indent . format_string($cat->name),
                'selected' => ($this->catid === (int) $cat->id),
            ];
        }

        $logsdata = [];
        foreach ($this->logs as $log) {
            $logsdata[] = [
                'type' => $log['type'],
                'badge' => core_text::strtoupper($log['type']),
                'message' => $log['message'],
            ];
        }

        $formhtml = '';
        if ($this->mform !== null && $this->hascourses) {
            $formhtml = $this->mform->render();
        }

        return [
            'cohortsyncurl' => (new moodle_url('/admin/tool/bulkcohortsync/index.php'))->out(false),
            'resourcesurl' => (new moodle_url('/admin/tool/bulkcohortsync/bulk_resources.php'))->out(false),
            'iscohortsyncactive' => false,
            'isresourcesactive' => true,
            'haslogs' => !empty($logsdata),
            'logs' => $logsdata,
            'categories' => $categoriesdata,
            'hasselectedcategory' => ($this->catid > 0),
            'hascourses' => $this->hascourses,
            'nocourses' => ($this->catid > 0 && !$this->hascourses),
            'formhtml' => $formhtml,
        ];
    }
}
