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
 * Output renderer for tool_bulkcohortsync.
 *
 * @package    tool_bulkcohortsync
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_bulkcohortsync\output;

defined('MOODLE_INTERNAL') || die();

use plugin_renderer_base;

/**
 * Main renderer class for tool_bulkcohortsync.
 *
 * @package    tool_bulkcohortsync
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class renderer extends plugin_renderer_base {

    /**
     * Render the index page.
     *
     * @param index_page $page The index page renderable object.
     * @return string HTML output.
     */
    public function render_index_page(index_page $page): string {
        return $this->render_from_template('tool_bulkcohortsync/index', $page->export_for_template($this));
    }

    /**
     * Render the bulk resources page.
     *
     * @param bulk_resources_page $page The bulk resources page renderable object.
     * @return string HTML output.
     */
    public function render_bulk_resources_page(bulk_resources_page $page): string {
        return $this->render_from_template('tool_bulkcohortsync/bulk_resources', $page->export_for_template($this));
    }
}
