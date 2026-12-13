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
 * Tests for the content creation functions.
 *
 * @package    webservice_mcpserver
 * @copyright  2026 Victor Teodoro
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(create_course::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(create_section::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(create_page::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(create_url::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(create_label::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(create_file::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(create_assignment::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(set_visibility::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(get_course_structure::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\webservice_mcpserver\local\helper::class)]
final class create_test extends \advanced_testcase {
    /**
     * Builds a course from scratch: course, section, every kind of content, then publishes it.
     */
    public function test_build_and_publish_course(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $category = $this->getDataGenerator()->create_category();

        $course = external_api::clean_returnvalue(
            create_course::execute_returns(),
            create_course::execute($category->id, 'Course from MCP', 'mcp1', '<p>Summary</p>')
        );
        $courseid = $course['courseid'];
        $record = $DB->get_record('course', ['id' => $courseid]);
        $this->assertEquals(0, $record->visible);
        $this->assertEquals(1, $record->enablecompletion);

        $section = external_api::clean_returnvalue(
            create_section::execute_returns(),
            create_section::execute($courseid, 'Unit 1')
        );
        $sectionnum = $section['section'];

        $page = create_page::execute($courseid, $sectionnum, 'Lesson text', '<p>Hello</p>');
        $url = create_url::execute($courseid, $sectionnum, 'Reference', 'https://moodle.org');
        $label = create_label::execute($courseid, $sectionnum, '<h3>Before class</h3>');
        $file = create_file::execute($courseid, $sectionnum, 'Handout', 'handout.txt', base64_encode('Hello file'));
        $assign = create_assignment::execute($courseid, $sectionnum, 'Essay', '<p>Write</p>', time() + WEEKSECS, 10);

        $this->assertEquals('<p>Hello</p>', $DB->get_field('page', 'content', ['id' => $page['instanceid']]));
        $this->assertEquals('https://moodle.org', $DB->get_field('url', 'externalurl', ['id' => $url['instanceid']]));
        $this->assertEquals(10, $DB->get_field('assign', 'grade', ['id' => $assign['instanceid']]));
        $files = get_file_storage()->get_area_files(
            \context_module::instance($file['cmid'])->id,
            'mod_resource',
            'content',
            0,
            'id',
            false
        );
        $this->assertSame('Hello file', reset($files)->get_content());

        // Everything starts hidden; completion is on where the module supports it.
        foreach ([$page, $url, $label, $file, $assign] as $created) {
            $this->assertEquals(0, $DB->get_field('course_modules', 'visible', ['id' => $created['cmid']]));
        }
        $this->assertEquals(COMPLETION_TRACKING_AUTOMATIC, $DB->get_field('course_modules', 'completion', ['id' => $page['cmid']]));
        $this->assertEquals(COMPLETION_TRACKING_NONE, $DB->get_field('course_modules', 'completion', ['id' => $label['cmid']]));

        $structure = external_api::clean_returnvalue(
            get_course_structure::execute_returns(),
            get_course_structure::execute($courseid)
        );
        $unit = array_column($structure['sections'], null, 'section')[$sectionnum];
        $this->assertSame('Unit 1', $unit['name']);
        $this->assertFalse($unit['visible']);
        $this->assertCount(5, $unit['modules']);

        // Publish the section with its contents, then the course.
        $result = set_visibility::execute('section', $section['sectionid'], true, true);
        $this->assertSame(6, $result['changed']);
        set_visibility::execute('course', $courseid, true);
        $this->assertEquals(1, $DB->get_field('course', 'visible', ['id' => $courseid]));
        foreach ([$page, $url, $label, $file, $assign] as $created) {
            $this->assertEquals(1, $DB->get_field('course_modules', 'visible', ['id' => $created['cmid']]));
        }
        set_visibility::execute('module', $page['cmid'], false);
        $this->assertEquals(0, $DB->get_field('course_modules', 'visible', ['id' => $page['cmid']]));
    }

    /**
     * Wrong input is refused with a reason the model can act on.
     */
    public function test_invalid_input(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['numsections' => 1]);

        try {
            create_page::execute($course->id, 42, 'Page', 'Text');
            $this->fail('Expected an exception');
        } catch (\invalid_parameter_exception $e) {
            $this->assertStringContainsString('Section 42 does not exist', $e->debuginfo);
        }

        $this->expectException(\invalid_parameter_exception::class);
        create_url::execute($course->id, 1, 'Link', 'ftp://example.org/file');
    }

    /**
     * A teacher creates content in their own course only, and cannot create courses.
     */
    public function test_teacher_permissions(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $own = $generator->create_course(['numsections' => 1]);
        $other = $generator->create_course(['numsections' => 1]);
        $teacher = $generator->create_and_enrol($own, 'editingteacher');
        $this->setUser($teacher);

        $page = create_page::execute($own->id, 1, 'Mine', 'Text');
        $this->assertNotEmpty($page['cmid']);

        try {
            create_page::execute($other->id, 1, 'Not mine', 'Text');
            $this->fail('Expected an exception');
        } catch (\require_login_exception $e) {
            $this->assertSame('requireloginerror', $e->errorcode);
        }

        $this->expectException(\required_capability_exception::class);
        create_course::execute($generator->create_category()->id, 'Teacher course', 'tc1');
    }

    /**
     * A student cannot add content.
     */
    public function test_student_cannot_create(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['numsections' => 1]);
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'student'));

        $this->expectException(\required_capability_exception::class);
        create_page::execute($course->id, 1, 'Page', 'Text');
    }
}
