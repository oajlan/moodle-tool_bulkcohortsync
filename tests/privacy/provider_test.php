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

namespace tool_bulkcohortsync\privacy;

use core_privacy\local\metadata\null_provider;

/**
 * Privacy provider tests for tool_bulkcohortsync.
 *
 * @package    tool_bulkcohortsync
 * @category   test
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_bulkcohortsync\privacy\provider
 */
final class provider_test extends \core_privacy\tests\provider_testcase {

    /**
     * Test that the plugin implements null_provider and returns its privacy metadata reason.
     */
    public function test_get_reason(): void {
        $this->assertInstanceOf(null_provider::class, new provider());
        $this->assertEquals('privacy:metadata', provider::get_reason());
    }
}
