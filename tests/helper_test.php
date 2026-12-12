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

namespace tool_bulkcohortsync;

/**
 * Unit tests for \tool_bulkcohortsync\helper.
 *
 * @package    tool_bulkcohortsync
 * @category   test
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_bulkcohortsync\helper
 */
final class helper_test extends \advanced_testcase {
    /**
     * Setup before each test.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest(true);
    }

    /**
     * Test category tree building and Mustache template export including core_text::strtolower.
     */
    public function test_category_tree_builder_and_template_export(): void {
        $this->setAdminUser();
        $generator = $this->getDataGenerator();

        $parentcat = $generator->create_category(['name' => 'Faculty of Science']);
        $childcat = $generator->create_category(['name' => 'Computer Science', 'parent' => $parentcat->id]);
        $emptycat = $generator->create_category(['name' => 'Empty Department']);

        $course1 = $generator->create_course([
            'fullname' => 'Intro to Algorithms',
            'shortname' => 'CS101',
            'category' => $childcat->id,
        ]);
        $course2 = $generator->create_course([
            'fullname' => 'General Physics',
            'shortname' => 'PHYS100',
            'category' => $parentcat->id,
        ]);

        $tree = helper::get_category_tree();
        $this->assertNotEmpty($tree);

        // Locate parentcat node in root tree.
        $parentnode = null;
        $emptynode = null;
        foreach ($tree as $node) {
            if ((int) $node->id === (int) $parentcat->id) {
                $parentnode = $node;
            }
            if ((int) $node->id === (int) $emptycat->id) {
                $emptynode = $node;
            }
        }

        $this->assertNotNull($parentnode);
        $this->assertNotNull($emptynode);
        $this->assertEquals(2, helper::get_subtree_course_count($parentnode));
        $this->assertEquals(0, helper::get_subtree_course_count($emptynode));

        // Export for template: must skip empty categories and lowercase searchname via core_text.
        $exported = helper::export_category_tree_for_template($tree);
        $exportedids = array_column($exported, 'id');
        $this->assertContains((int) $parentcat->id, array_map('intval', $exportedids));
        $this->assertNotContains((int) $emptycat->id, array_map('intval', $exportedids));

        $exportedparent = null;
        foreach ($exported as $item) {
            if ((int) $item['id'] === (int) $parentcat->id) {
                $exportedparent = $item;
                break;
            }
        }

        $this->assertNotNull($exportedparent);
        $this->assertTrue($exportedparent['hascourses']);
        $this->assertTrue($exportedparent['haschildren']);
        $this->assertEquals(2, $exportedparent['totalcourses']);
        $this->assertEquals('general physics phys100', $exportedparent['courses'][0]['searchname']);
        $this->assertEquals((int) $course2->id, (int) $exportedparent['courses'][0]['id']);

        $exportedchild = $exportedparent['children'][0];
        $this->assertEquals((int) $childcat->id, (int) $exportedchild['id']);
        $this->assertEquals('intro to algorithms cs101', $exportedchild['courses'][0]['searchname']);
        $this->assertEquals((int) $course1->id, (int) $exportedchild['courses'][0]['id']);
    }

    /**
     * Test cohort enrolment validation and instance creation checks.
     */
    public function test_cohort_enrolment_validation_and_sync(): void {
        global $DB;

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $cohort = $generator->create_cohort(['name' => 'Batch 2026', 'idnumber' => 'B2026']);
        $studentrole = $DB->get_record('role', ['shortname' => 'student'], '*', MUST_EXIST);

        // Unprivileged user fails capability checks.
        $user = $generator->create_user();
        $this->setUser($user);
        $invalidresult = helper::validate_cohort_enrolment($course, $cohort, (int) $studentrole->id);
        $this->assertFalse($invalidresult['valid']);

        // Admin user succeeds.
        $this->setAdminUser();
        $validresult = helper::validate_cohort_enrolment($course, $cohort, (int) $studentrole->id);
        $this->assertTrue($validresult['valid']);

        // Invalid role ID fails assignability check.
        $badrole = helper::validate_cohort_enrolment($course, $cohort, 999999);
        $this->assertFalse($badrole['valid']);

        // Add cohort sync instance.
        $syncres = helper::add_cohort_sync_instance($course, $cohort, (int) $studentrole->id);
        $this->assertEquals('success', $syncres['type']);
        $this->assertTrue($DB->record_exists('enrol', [
            'enrol' => 'cohort',
            'courseid' => $course->id,
            'customint1' => $cohort->id,
        ]));

        // Duplicate sync returns info status and does not duplicate record.
        $dupres = helper::add_cohort_sync_instance($course, $cohort, (int) $studentrole->id);
        $this->assertEquals('info', $dupres['type']);
        $this->assertEquals(1, $DB->count_records('enrol', [
            'enrol' => 'cohort',
            'courseid' => $course->id,
            'customint1' => $cohort->id,
        ]));
    }

    /**
     * Test batch synchronisation and ad hoc task queueing threshold.
     */
    public function test_sync_cohorts_to_courses_and_adhoc_queue(): void {
        global $DB;

        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course1 = $generator->create_course();
        $course2 = $generator->create_course();
        $cohort = $generator->create_cohort();
        $studentrole = $DB->get_record('role', ['shortname' => 'student'], '*', MUST_EXIST);

        $logs = helper::sync_cohorts_to_courses(
            [$course1->id, $course2->id],
            [$cohort->id],
            (int) $studentrole->id,
            false
        );

        $this->assertCount(2, $logs);
        $this->assertEquals('success', $logs[0]['type']);
        $this->assertEquals('success', $logs[1]['type']);

        // Verify large batch queues an ad hoc task when allowasync is enabled.
        $courseids = range(1, helper::ASYNC_SYNC_THRESHOLD + 1);
        $cohortids = [$cohort->id];
        $queuedlogs = helper::sync_cohorts_to_courses($courseids, $cohortids, (int) $studentrole->id, true);
        $this->assertCount(1, $queuedlogs);
        $this->assertEquals('info', $queuedlogs[0]['type']);
        $tasks = \core\task\manager::get_adhoc_tasks(\tool_bulkcohortsync\task\bulk_sync_task::class);
        $this->assertCount(1, $tasks);
    }

    /**
     * Test adding course material (file resource and URL link) via helper.
     */
    public function test_add_course_material(): void {
        global $DB, $USER;

        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();

        $usercontext = \context_user::instance($USER->id);
        $draftitemid = file_get_unused_draft_itemid();
        $fs = get_file_storage();
        $fs->create_file_from_string([
            'contextid' => $usercontext->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $draftitemid,
            'filepath' => '/',
            'filename' => 'syllabus.pdf',
        ], 'Dummy PDF content');

        $logs = helper::add_course_material($course, 'Week 1 Material', $draftitemid, 'https://example.com/slides');
        $this->assertCount(2, $logs);
        $this->assertEquals('success', $logs[0]['type']);
        $this->assertEquals('success', $logs[1]['type']);

        $this->assertTrue($DB->record_exists('resource', ['course' => $course->id, 'name' => 'Week 1 Material']));
        $urlrecord = $DB->get_record('url', ['course' => $course->id], '*', MUST_EXIST);
        $this->assertEquals('https://example.com/slides', $urlrecord->externalurl);
        $this->assertEquals('Week 1 Material (Link)', $urlrecord->name);
    }
}
