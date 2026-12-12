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
 * Helper class for tool_bulkcohortsync.
 *
 * @package    tool_bulkcohortsync
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_bulkcohortsync;

use context_course;
use context_user;
use core_text;
use stdClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/cohort/lib.php');
require_once($CFG->dirroot . '/enrol/cohort/lib.php');

/**
 * Helper utilities for tool_bulkcohortsync.
 *
 * @package    tool_bulkcohortsync
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class helper {

    /** @var int Threshold of course-cohort pairs above which web requests queue an ad hoc task. */
    public const ASYNC_SYNC_THRESHOLD = 50;

    /**
     * Build the category tree with courses assigned to each node.
     *
     * @return array Array of root category tree nodes.
     */
    public static function get_category_tree(): array {
        global $DB;

        $allcategories = $DB->get_records('course_categories', null, 'sortorder ASC', 'id, name, parent, depth, path');
        $allcourses = $DB->get_records_select(
            'course',
            "format <> 'site'",
            null,
            'fullname ASC',
            'id, fullname, shortname, category'
        );

        $catnodes = [];
        foreach ($allcategories as $cat) {
            $catnodes[$cat->id] = (object) [
                'id' => $cat->id,
                'name' => format_string($cat->name),
                'parent' => $cat->parent,
                'depth' => $cat->depth,
                'children' => [],
                'courses' => [],
            ];
        }

        $uncatname = get_string('defaultcategoryname');
        foreach ($allcourses as $c) {
            if (isset($catnodes[$c->category])) {
                $catnodes[$c->category]->courses[] = $c;
            } else {
                if (!isset($catnodes[0])) {
                    $catnodes[0] = (object) [
                        'id' => 0,
                        'name' => $uncatname,
                        'parent' => 0,
                        'depth' => 1,
                        'children' => [],
                        'courses' => [],
                    ];
                }
                $catnodes[0]->courses[] = $c;
            }
        }

        $tree = [];
        foreach ($catnodes as $node) {
            if ($node->parent != 0 && isset($catnodes[$node->parent])) {
                $catnodes[$node->parent]->children[] = $node;
            } else {
                $tree[] = $node;
            }
        }

        return $tree;
    }

    /**
     * Calculate total course count for a category node and all its children.
     *
     * @param object $node Category node.
     * @return int Total course count.
     */
    public static function get_subtree_course_count(object $node): int {
        $count = count($node->courses);
        foreach ($node->children as $child) {
            $count += self::get_subtree_course_count($child);
        }
        return $count;
    }

    /**
     * Export category tree nodes into an array suitable for Mustache templates.
     *
     * @param array $nodes Category nodes.
     * @return array Exported nodes.
     */
    public static function export_category_tree_for_template(array $nodes): array {
        $result = [];

        foreach ($nodes as $node) {
            $totalcourses = self::get_subtree_course_count($node);
            if ($totalcourses === 0) {
                continue;
            }

            $coursesdata = [];
            foreach ($node->courses as $c) {
                $fullname = format_string($c->fullname);
                $coursesdata[] = [
                    'id' => $c->id,
                    'catid' => $node->id,
                    'fullname' => $fullname,
                    'shortname' => $c->shortname,
                    'searchname' => core_text::strtolower($fullname . ' ' . $c->shortname),
                ];
            }

            $childrendata = !empty($node->children) ? self::export_category_tree_for_template($node->children) : [];

            $result[] = [
                'id' => $node->id,
                'name' => $node->name,
                'depth' => $node->depth,
                'totalcourses' => $totalcourses,
                'hascourses' => !empty($coursesdata),
                'courses' => $coursesdata,
                'haschildren' => !empty($childrendata),
                'children' => $childrendata,
            ];
        }

        return $result;
    }

    /**
     * Get assignable roles in course context for the role selector.
     *
     * @return array List of role arrays for template rendering.
     */
    public static function get_available_course_roles(): array {
        global $DB;

        $courses = $DB->get_records_select('course', "format <> 'site'", null, 'id ASC', 'id', 0, 50);
        $assignableroles = [];

        if (!empty($courses)) {
            if (is_siteadmin()) {
                $firstcourse = reset($courses);
                $assignableroles = get_assignable_roles(context_course::instance($firstcourse->id), ROLENAME_BOTH);
            } else {
                foreach ($courses as $course) {
                    $courseroles = get_assignable_roles(context_course::instance($course->id), ROLENAME_BOTH);
                    foreach ($courseroles as $roleid => $rolename) {
                        $assignableroles[$roleid] = $rolename;
                    }
                }
            }
        } else {
            $roleids = get_roles_for_contextlevels(CONTEXT_COURSE);
            if (!empty($roleids)) {
                list($insql, $params) = $DB->get_in_or_equal($roleids);
                $rolerecords = $DB->get_records_select('role', "id $insql", $params, 'sortorder ASC');
                $assignableroles = role_fix_names($rolerecords, null, ROLENAME_BOTH, true);
            }
        }

        if (empty($assignableroles)) {
            return [];
        }

        $defaultroleid = (int) get_config('enrol_cohort', 'roleid');
        $studentroleid = (int) $DB->get_field('role', 'id', ['shortname' => 'student']);

        $preferreddefault = 0;
        if ($studentroleid && array_key_exists($studentroleid, $assignableroles)) {
            $preferreddefault = $studentroleid;
        } else if ($defaultroleid && array_key_exists($defaultroleid, $assignableroles)) {
            $preferreddefault = $defaultroleid;
        } else {
            $preferreddefault = (int) array_key_first($assignableroles);
        }

        $rolesdata = [];
        foreach ($assignableroles as $roleid => $rolename) {
            $rolesdata[] = [
                'id' => (int) $roleid,
                'name' => $rolename,
                'selected' => ((int) $roleid === $preferreddefault),
            ];
        }

        return $rolesdata;
    }

    /**
     * Apply the cohort enrolment checks that the core form applies.
     *
     * @param object $course The course record.
     * @param object $cohort The cohort record.
     * @param int $roleid The role ID to assign.
     * @return array Array with keys: 'valid' (bool), 'error' (string, empty if valid).
     */
    public static function validate_cohort_enrolment(object $course, object $cohort, int $roleid): array {
        global $DB;

        $enrolplugin = enrol_get_plugin('cohort');
        if (!$enrolplugin || !enrol_is_enabled('cohort')) {
            return [
                'valid' => false,
                'error' => get_string('error_noplugin', 'tool_bulkcohortsync'),
            ];
        }

        $coursecontext = context_course::instance($course->id);

        // Permission checks applied by core cohort enrolment form.
        if (!$enrolplugin->can_add_instance($course->id)) {
            return [
                'valid' => false,
                'error' => get_string('error_nopermission_course', 'tool_bulkcohortsync', (object) [
                    'course' => format_string($course->fullname),
                ]),
            ];
        }

        // Check if cohort is available to this course's context.
        $availablecohorts = cohort_get_available_cohorts($coursecontext, 0, 0, 0);
        $availablecohortids = array_map(function($c) {
            return (int) $c->id;
        }, $availablecohorts);

        if (!in_array((int) $cohort->id, $availablecohortids, true)) {
            return [
                'valid' => false,
                'error' => get_string('error_cohortnotavailable', 'tool_bulkcohortsync', (object) [
                    'cohort' => format_string($cohort->name),
                    'course' => format_string($course->fullname),
                ]),
            ];
        }

        // Check role assignability in course context.
        $assignableroles = get_assignable_roles($coursecontext, ROLENAME_BOTH);
        if ($roleid != 0 && !array_key_exists($roleid, $assignableroles)) {
            return [
                'valid' => false,
                'error' => get_string('error_invalidrole', 'tool_bulkcohortsync', (object) [
                    'course' => format_string($course->fullname),
                ]),
            ];
        }

        // Check if instance already exists.
        $params = [
            'enrol' => 'cohort',
            'courseid' => $course->id,
            'customint1' => $cohort->id,
        ];
        if ($DB->record_exists('enrol', $params)) {
            return [
                'valid' => false,
                'alreadysynced' => true,
                'error' => get_string('info_alreadysynced', 'tool_bulkcohortsync', (object) [
                    'cohort' => format_string($cohort->name),
                    'course' => format_string($course->fullname),
                ]),
            ];
        }

        return ['valid' => true, 'error' => ''];
    }

    /**
     * Add a cohort enrolment instance to a course with full core validation checks.
     *
     * @param object $course The course record.
     * @param object $cohort The cohort record.
     * @param int $roleid The role ID.
     * @return array Result array with status ('success', 'info', 'error') and message.
     */
    public static function add_cohort_sync_instance(object $course, object $cohort, int $roleid): array {
        $validation = self::validate_cohort_enrolment($course, $cohort, $roleid);
        if (!$validation['valid']) {
            if (!empty($validation['alreadysynced'])) {
                return ['type' => 'info', 'message' => $validation['error']];
            }
            return ['type' => 'error', 'message' => $validation['error']];
        }

        $enrolplugin = enrol_get_plugin('cohort');
        $fields = [
            'customint1' => $cohort->id,
            'roleid' => $roleid,
            'status' => ENROL_INSTANCE_ENABLED,
        ];

        $instanceid = $enrolplugin->add_instance($course, $fields);
        if ($instanceid) {
            return [
                'type' => 'success',
                'message' => get_string('success_synced', 'tool_bulkcohortsync', (object) [
                    'cohort' => format_string($cohort->name),
                    'idnumber' => $cohort->idnumber,
                    'course' => format_string($course->fullname),
                ]),
            ];
        }

        return [
            'type' => 'error',
            'message' => get_string('error_failed', 'tool_bulkcohortsync', (object) [
                'cohort' => format_string($cohort->name),
                'course' => format_string($course->fullname),
            ]),
        ];
    }

    /**
     * Synchronise multiple cohorts to multiple courses, queuing an ad hoc task for large batches.
     *
     * @param array $courseids List of course IDs.
     * @param array $cohortids List of cohort IDs.
     * @param int $roleid Role ID to assign.
     * @param bool $allowasync Whether to queue an ad hoc task when exceeding ASYNC_SYNC_THRESHOLD.
     * @return array Array of log entries with 'type' and 'message'.
     */
    public static function sync_cohorts_to_courses(
        array $courseids,
        array $cohortids,
        int $roleid,
        bool $allowasync = true
    ): array {
        global $DB, $USER;

        $courseids = array_values(array_unique(array_filter(array_map('intval', $courseids))));
        $cohortids = array_values(array_unique(array_filter(array_map('intval', $cohortids))));

        if (empty($courseids) || empty($cohortids)) {
            return [[
                'type' => 'error',
                'message' => get_string('error_selectboth', 'tool_bulkcohortsync'),
            ]];
        }

        $totalpairs = count($courseids) * count($cohortids);
        if ($allowasync && $totalpairs > self::ASYNC_SYNC_THRESHOLD) {
            $task = new \tool_bulkcohortsync\task\bulk_sync_task();
            $task->set_custom_data([
                'courseids' => $courseids,
                'cohortids' => $cohortids,
                'roleid' => $roleid,
            ]);
            if (!empty($USER->id)) {
                $task->set_userid((int) $USER->id);
            }
            \core\task\manager::queue_adhoc_task($task);

            return [[
                'type' => 'info',
                'message' => get_string('info_taskqueued', 'tool_bulkcohortsync', $totalpairs),
            ]];
        }

        $enrolplugin = enrol_get_plugin('cohort');
        if (!$enrolplugin || !enrol_is_enabled('cohort')) {
            return [[
                'type' => 'error',
                'message' => get_string('error_noplugin', 'tool_bulkcohortsync'),
            ]];
        }

        $logs = [];
        $cohorts = $DB->get_records_list('cohort', 'id', $cohortids);

        foreach ($courseids as $cid) {
            $course = $DB->get_record('course', ['id' => $cid]);
            if (!$course) {
                continue;
            }

            $validcohorts = [];
            foreach ($cohortids as $cohid) {
                if (!isset($cohorts[$cohid])) {
                    continue;
                }
                $cohort = $cohorts[$cohid];
                $validation = self::validate_cohort_enrolment($course, $cohort, $roleid);
                if (!$validation['valid']) {
                    $logs[] = [
                        'type' => !empty($validation['alreadysynced']) ? 'info' : 'error',
                        'message' => $validation['error'],
                    ];
                    continue;
                }
                $validcohorts[$cohid] = $cohort;
            }

            if (empty($validcohorts)) {
                continue;
            }

            // Passing an array of cohort IDs runs enrol_cohort_sync() once per course.
            $fields = [
                'customint1' => array_keys($validcohorts),
                'roleid' => $roleid,
                'status' => ENROL_INSTANCE_ENABLED,
            ];
            $instanceid = $enrolplugin->add_instance($course, $fields);

            foreach ($validcohorts as $cohort) {
                if ($instanceid) {
                    $logs[] = [
                        'type' => 'success',
                        'message' => get_string('success_synced', 'tool_bulkcohortsync', (object) [
                            'cohort' => format_string($cohort->name),
                            'idnumber' => $cohort->idnumber,
                            'course' => format_string($course->fullname),
                        ]),
                    ];
                } else {
                    $logs[] = [
                        'type' => 'error',
                        'message' => get_string('error_failed', 'tool_bulkcohortsync', (object) [
                            'cohort' => format_string($cohort->name),
                            'course' => format_string($course->fullname),
                        ]),
                    ];
                }
            }
        }

        return $logs;
    }

    /**
     * Add file resource and/or URL module to a course section 0.
     *
     * @param stdClass $course Course record.
     * @param string $title Material title.
     * @param int $draftitemid Draft area item ID from filepicker.
     * @param string $url External URL link.
     * @return array Log entries generated for this course.
     */
    public static function add_course_material(stdClass $course, string $title, int $draftitemid, string $url): array {
        global $CFG, $DB, $USER;

        require_once($CFG->libdir . '/resourcelib.php');
        require_once($CFG->dirroot . '/course/modlib.php');
        require_once($CFG->dirroot . '/course/lib.php');

        $logs = [];
        $coursecontext = context_course::instance($course->id);

        if (!has_capability('moodle/course:manageactivities', $coursecontext)) {
            return [[
                'type' => 'error',
                'message' => get_string('error_nopermission_course', 'tool_bulkcohortsync', (object) [
                    'course' => format_string($course->fullname),
                ]),
            ]];
        }

        $fs = get_file_storage();
        $usercontext = context_user::instance($USER->id);

        $hasfile = false;
        if (!empty($draftitemid)) {
            $draftfiles = $fs->get_area_files($usercontext->id, 'user', 'draft', $draftitemid, 'id DESC', false);
            $hasfile = !empty($draftfiles);
        }

        $url = trim($url);
        if (!$hasfile && empty($url)) {
            return [];
        }

        // Ensure section 0 exists for the course.
        if (!$DB->record_exists('course_sections', ['course' => $course->id, 'section' => 0])) {
            course_create_sections_if_missing($course->id, 0);
        }

        $modresource = $DB->get_record('modules', ['name' => 'resource']);
        $modurl = $DB->get_record('modules', ['name' => 'url']);

        // Process File Upload (mod_resource).
        if ($hasfile && $modresource) {
            try {
                $moduleinfo = new stdClass();
                $moduleinfo->modulename = 'resource';
                $moduleinfo->module = $modresource->id;
                $moduleinfo->course = $course->id;
                $moduleinfo->section = 0;
                $moduleinfo->visible = 1;
                $moduleinfo->visibleoncoursepage = 1;
                $moduleinfo->showdescription = 0;
                $moduleinfo->name = $title;
                $moduleinfo->display = RESOURCELIB_DISPLAY_AUTO;
                $moduleinfo->files = $draftitemid;
                $moduleinfo->introeditor = [
                    'text' => '',
                    'format' => FORMAT_HTML,
                    'itemid' => file_get_unused_draft_itemid(),
                ];

                create_module($moduleinfo);

                $logs[] = [
                    'type' => 'success',
                    'message' => get_string('success_resource_added', 'tool_bulkcohortsync', (object) [
                        'title' => $title,
                        'course' => format_string($course->fullname),
                    ]),
                ];
            } catch (\Exception $ex) {
                $logs[] = [
                    'type' => 'error',
                    'message' => get_string('error_generic', 'tool_bulkcohortsync', (object) [
                        'course' => format_string($course->fullname),
                        'error' => $ex->getMessage(),
                    ]),
                ];
            }
        }

        // Process URL Link (mod_url).
        if (!empty($url) && $modurl) {
            try {
                $moduleinfo = new stdClass();
                $moduleinfo->modulename = 'url';
                $moduleinfo->module = $modurl->id;
                $moduleinfo->course = $course->id;
                $moduleinfo->section = 0;
                $moduleinfo->visible = 1;
                $moduleinfo->visibleoncoursepage = 1;
                $moduleinfo->showdescription = 0;
                $moduleinfo->name = $title . ($hasfile ? ' (' . get_string('link', 'tool_bulkcohortsync') . ')' : '');
                $moduleinfo->externalurl = $url;
                $moduleinfo->display = RESOURCELIB_DISPLAY_AUTO;
                $moduleinfo->introeditor = [
                    'text' => '',
                    'format' => FORMAT_HTML,
                    'itemid' => file_get_unused_draft_itemid(),
                ];

                create_module($moduleinfo);

                $logs[] = [
                    'type' => 'success',
                    'message' => get_string('success_url_added', 'tool_bulkcohortsync', (object) [
                        'title' => $moduleinfo->name,
                        'course' => format_string($course->fullname),
                    ]),
                ];
            } catch (\Exception $ex) {
                $logs[] = [
                    'type' => 'error',
                    'message' => get_string('error_generic', 'tool_bulkcohortsync', (object) [
                        'course' => format_string($course->fullname),
                        'error' => $ex->getMessage(),
                    ]),
                ];
            }
        }

        return $logs;
    }
}
