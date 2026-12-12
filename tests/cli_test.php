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

use core\session\manager;

/**
 * End-to-end tests for the CLI runner backing cli/sync.php.
 *
 * @package    tool_bulkcohortsync
 * @category   test
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_bulkcohortsync\cli_runner
 */
final class cli_test extends \advanced_testcase {
    /**
     * Setup before each test.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest(true);
    }

    /**
     * Test that CLI sync succeeds when starting without a logged-in user and enrols cohort members.
     */
    public function test_cli_sync_from_empty_session_enrols_members(): void {
        global $DB, $USER;

        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['shortname' => 'CLI_CS101', 'fullname' => 'CLI Course 101']);
        $student = $generator->create_user(['username' => 'clistudent1']);
        $cohort = $generator->create_cohort(['name' => 'CLI Cohort', 'idnumber' => 'CLI-COH-1']);
        cohort_add_member($cohort->id, $student->id);

        // Simulate raw CLI state with no active user ($USER->id === 0).
        manager::init_empty_session();
        $this->assertEquals(0, (int) $USER->id);

        $result = cli_runner::run([
            'courses' => 'CLI_CS101',
            'cohorts' => 'CLI-COH-1',
            'role' => 'student',
            'user' => '',
        ]);

        $this->assertNull($result['fatal']);
        $this->assertSame(0, $result['exitcode']);
        $this->assertCount(0, $result['warnings']);
        $this->assertCount(1, $result['logs']);
        $this->assertSame('success', $result['logs'][0]['type']);
        $this->assertContains('Bulk sync completed.', $result['messages']);

        // Verify the default admin user context was established and real DB enrolment exists.
        $admin = get_admin();
        $this->assertEquals((int) $admin->id, (int) $USER->id);

        $enrol = $DB->get_record('enrol', [
            'enrol' => 'cohort',
            'courseid' => $course->id,
            'customint1' => $cohort->id,
        ], '*', MUST_EXIST);
        $this->assertTrue($DB->record_exists('user_enrolments', [
            'enrolid' => $enrol->id,
            'userid' => $student->id,
        ]));
    }

    /**
     * Test that specifying an unprivileged --user enforces capability checks and skips enrolment.
     */
    public function test_cli_sync_with_unprivileged_user_fails_capability_checks(): void {
        global $DB;

        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['shortname' => 'CLI_SEC101']);
        $generator->create_user(['username' => 'nopermuser']);
        $cohort = $generator->create_cohort(['name' => 'Restricted Cohort', 'idnumber' => 'CLI-COH-2']);

        manager::init_empty_session();
        $result = cli_runner::run([
            'courses' => (string) $course->id,
            'cohorts' => $cohort->name,
            'role' => 'student',
            'user' => 'nopermuser',
        ]);

        $this->assertNull($result['fatal']);
        $this->assertSame(1, $result['exitcode']);
        $this->assertSame('error', $result['logs'][0]['type']);
        $this->assertFalse($DB->record_exists('enrol', [
            'enrol' => 'cohort',
            'courseid' => $course->id,
            'customint1' => $cohort->id,
        ]));
    }

    /**
     * Test CLI runner error handling for unknown users, roles, courses, and cohorts.
     */
    public function test_cli_sync_validation_errors(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['shortname' => 'CLI_VALID']);

        manager::init_empty_session();

        $missinguser = cli_runner::run([
            'courses' => 'CLI_VALID',
            'cohorts' => 'NONE',
            'user' => 'doesnotexist',
        ]);
        $this->assertSame(1, $missinguser['exitcode']);
        $this->assertStringContainsString('not found', $missinguser['fatal']);

        $missingrole = cli_runner::run([
            'courses' => 'CLI_VALID',
            'cohorts' => 'NONE',
            'role' => 'nonexistent_role',
        ]);
        $this->assertSame(1, $missingrole['exitcode']);
        $this->assertStringContainsString('Role', $missingrole['fatal']);

        $nocourses = cli_runner::run([
            'courses' => 'UNKNOWN_COURSE',
            'cohorts' => 'UNKNOWN_COHORT',
            'role' => 'student',
        ]);
        $this->assertSame(1, $nocourses['exitcode']);
        $this->assertSame('Error: No valid courses resolved.', $nocourses['fatal']);
        $this->assertCount(2, $nocourses['warnings']);
        $this->assertStringContainsString('UNKNOWN_COURSE', $nocourses['warnings'][0]);
        $this->assertStringContainsString('UNKNOWN_COHORT', $nocourses['warnings'][1]);

        $nocohorts = cli_runner::run([
            'courses' => $course->shortname,
            'cohorts' => 'UNKNOWN_COHORT',
            'role' => 'student',
        ]);
        $this->assertSame(1, $nocohorts['exitcode']);
        $this->assertSame('Error: No valid cohorts resolved.', $nocohorts['fatal']);
        $this->assertCount(1, $nocohorts['warnings']);
    }
}
