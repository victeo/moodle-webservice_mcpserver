<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace webservice_mcpserver\external;

use core_external\external_api;

/**
 * Tests for the course reports.
 *
 * @package    webservice_mcpserver
 * @copyright  2026 Victor Teodoro
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(report_inactive_students::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(report_activity_completion::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(report_student_progress::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(report_course_completion::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(report_pending_submissions::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(report_course_summary::class)]
final class reports_test extends \advanced_testcase {
    /** @var \stdClass Course. */
    protected \stdClass $course;
    /** @var \stdClass[] Students keyed by name. */
    protected array $students = [];
    /** @var \stdClass Teacher. */
    protected \stdClass $teacher;
    /** @var \cm_info Page that completes on view. */
    protected \cm_info $page;
    /** @var \stdClass Assignment record. */
    protected \stdClass $assign;

    /**
     * Course with three students: ana active and done with the page and the assignment, bruno inactive, carla never seen.
     */
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();

        $this->course = $generator->create_course(['enablecompletion' => 1]);
        $this->teacher = $generator->create_and_enrol($this->course, 'editingteacher');
        foreach (['ana', 'bruno', 'carla'] as $name) {
            $this->students[$name] = $generator->create_and_enrol($this->course, 'student', ['firstname' => ucfirst($name)]);
        }
        $page = $generator->create_module(
            'page',
            ['course' => $this->course->id],
            ['completion' => COMPLETION_TRACKING_AUTOMATIC, 'completionview' => 1]
        );
        $this->assign = $generator->create_module('assign', ['course' => $this->course->id,
            'assignsubmission_onlinetext_enabled' => 1, 'submissiondrafts' => 0], ['completion' => COMPLETION_TRACKING_MANUAL]);
        $this->page = get_fast_modinfo($this->course)->get_cm($page->cmid);

        $DB->insert_record('user_lastaccess', (object) ['userid' => $this->students['ana']->id,
            'courseid' => $this->course->id, 'timeaccess' => time()]);
        $DB->insert_record('user_lastaccess', (object) ['userid' => $this->students['bruno']->id,
            'courseid' => $this->course->id, 'timeaccess' => time() - 20 * DAYSECS]);

        $completion = new \completion_info($this->course);
        $completion->set_module_viewed($this->page, $this->students['ana']->id);
        $assigncm = get_fast_modinfo($this->course)->get_cm($this->assign->cmid);
        $completion->update_state($assigncm, COMPLETION_COMPLETE, $this->students['ana']->id);

        /** @var \mod_assign_generator $assigngenerator */
        $assigngenerator = $generator->get_plugin_generator('mod_assign');
        $assigngenerator->create_submission(['userid' => $this->students['ana']->id, 'cmid' => $this->assign->cmid,
            'onlinetext' => 'My answer']);
    }

    /**
     * Inactivity counts, with names only on request.
     */
    public function test_inactive_students(): void {
        $this->setUser($this->teacher);

        $report = external_api::clean_returnvalue(
            report_inactive_students::execute_returns(),
            report_inactive_students::execute($this->course->id, 7)
        );
        $this->assertSame(3, $report['totalstudents']);
        $this->assertSame(1, $report['activestudents']);
        $this->assertSame(2, $report['inactivestudents']);
        $this->assertSame(1, $report['neveraccessed']);
        $this->assertSame([], $report['students']);

        $report = report_inactive_students::execute($this->course->id, 30, true);
        $this->assertSame(1, $report['inactivestudents']);
        $this->assertSame((int) $this->students['carla']->id, $report['students'][0]['userid']);
    }

    /**
     * Completion per activity and per student.
     */
    public function test_completion_reports(): void {
        $this->setUser($this->teacher);

        $byactivity = external_api::clean_returnvalue(
            report_activity_completion::execute_returns(),
            report_activity_completion::execute($this->course->id)
        );
        $activities = array_column($byactivity['activities'], null, 'cmid');
        $this->assertSame(1, $activities[$this->page->id]['completed']);
        $this->assertSame(2, $activities[$this->page->id]['notcompleted']);
        $this->assertSame(1, $activities[$this->assign->cmid]['completed']);

        $progress = external_api::clean_returnvalue(
            report_student_progress::execute_returns(),
            report_student_progress::execute($this->course->id, true)
        );
        $this->assertSame(2, $progress['totalactivities']);
        $this->assertSame(2, $progress['nonecompleted']);
        $this->assertSame(1, $progress['allcompleted']);
        $this->assertEquals(33.3, $progress['averagepercent']);
        $rows = array_column($progress['students'], null, 'userid');
        $this->assertSame(2, $rows[$this->students['ana']->id]['completed']);

        $course = report_course_completion::execute($this->course->id);
        $this->assertSame(3, $course['totalstudents']);
        $this->assertFalse($course['criteriaset']);
        $this->assertSame(0, $course['completed']);
    }

    /**
     * Submissions per assignment, and the summary that puts everything together.
     */
    public function test_pending_and_summary(): void {
        $this->setUser($this->teacher);

        $pending = external_api::clean_returnvalue(
            report_pending_submissions::execute_returns(),
            report_pending_submissions::execute($this->course->id)
        );
        $this->assertSame(1, $pending['assignments'][0]['submitted']);
        $this->assertSame(2, $pending['assignments'][0]['notsubmitted']);
        $this->assertSame(1, $pending['assignments'][0]['needsgrading']);

        $summary = external_api::clean_returnvalue(
            report_course_summary::execute_returns(),
            report_course_summary::execute($this->course->id)
        );
        $this->assertSame(3, $summary['totalstudents']);
        $this->assertSame(2, $summary['inactivestudents']);
        $this->assertSame(1, $summary['submissionsneedinggrading']);
    }

    /**
     * Students cannot read reports; names need the participants capability.
     */
    public function test_permissions(): void {
        global $DB;

        $this->setUser($this->students['ana']);
        try {
            report_course_summary::execute($this->course->id);
            $this->fail('Expected an exception');
        } catch (\required_capability_exception $e) {
            $this->assertStringContainsString(get_string('mcpserver:viewreports', 'webservice_mcpserver'), $e->getMessage());
        }

        $role = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability(
            'moodle/course:viewparticipants',
            CAP_PROHIBIT,
            $role,
            \context_course::instance($this->course->id)->id
        );
        $this->setUser($this->teacher);
        $this->assertSame(3, report_inactive_students::execute($this->course->id)['totalstudents']);
        $this->expectException(\required_capability_exception::class);
        report_inactive_students::execute($this->course->id, 7, true);
    }
}
