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

namespace mod_datalynx;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/datalynx/tests/fixtures/mobile_test_trait.php');
require_once($CFG->libdir . '/gradelib.php');

use advanced_testcase;
use core_user;
use mod_datalynx\local\user_identity;
use stdClass;

/**
 * Email addresses, grades and notification contents follow the visibility rules of Moodle and
 * of the field behaviours.
 *
 * @package    mod_datalynx
 * @copyright  2026 Wunderbyte GmbH
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \mod_datalynx\local\user_identity
 * @covers \datalynxfield_entryauthor\renderer
 * @covers \datalynxfield_gradeitem\renderer::render_display_mode
 * @covers \datalynxrule_eventnotification\rule
 */
final class personal_data_visibility_test extends advanced_testcase {
    use mobile_test_trait;

    /** @var stdClass */
    private stdClass $course;

    /** @var datalynx */
    private datalynx $dlx;

    /** @var stdClass */
    private stdClass $author;

    /** @var stdClass */
    private stdClass $student;

    /** @var stdClass */
    private stdClass $teacher;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        [$this->course, $this->dlx] = $this->create_mobile_instance();
        $gen = $this->getDataGenerator();
        $this->author = $gen->create_and_enrol($this->course, 'student', ['maildisplay' => core_user::MAILDISPLAY_HIDE]);
        $this->student = $gen->create_and_enrol($this->course, 'student');
        $this->teacher = $gen->create_and_enrol($this->course, 'editingteacher');
    }

    /**
     * The email address follows the "Email display" setting; the username needs the identity setting.
     */
    public function test_identity_fields(): void {
        global $DB;
        $context = $this->dlx->context;

        $this->setUser($this->student);
        $this->assertFalse(user_identity::can_see('email', $this->author, $context));
        $this->assertFalse(user_identity::can_see('username', $this->author, $context));
        $this->assertTrue(user_identity::can_see('email', $this->student, $context), 'own address');

        $DB->set_field('user', 'maildisplay', core_user::MAILDISPLAY_COURSE_MEMBERS_ONLY, ['id' => $this->author->id]);
        $this->assertTrue(user_identity::can_see('email', (object) ['id' => $this->author->id], $context));

        $DB->set_field('user', 'maildisplay', core_user::MAILDISPLAY_HIDE, ['id' => $this->author->id]);
        $this->setUser($this->teacher);
        $this->assertTrue(user_identity::can_see('email', (object) ['id' => $this->author->id], $context));

        // The email tag of an entry author.
        $entryid = $this->add_mobile_entry($this->dlx, $this->author->id, []);
        $entry = $DB->get_record('datalynx_entries', ['id' => $entryid]);
        $entry->email = $this->author->email;
        $this->setUser($this->student);
        $dlx = new datalynx($this->dlx->id());
        foreach ($dlx->get_fields(null, false, true) as $field) {
            if ($field->type === 'entryauthor' && $field->get('internalname') !== 'profileeditor') {
                $replacements = $field->renderer()->replacements(['##author:email##'], $entry);
                $this->assertSame('', $replacements['##author:email##'][1]);
                break;
            }
        }
    }

    /**
     * A grade field shows the own grade or, with moodle/grade:viewall, others'; hidden grades only
     * with moodle/grade:viewhidden.
     */
    public function test_grades(): void {
        $item = $this->getDataGenerator()->create_grade_item(['courseid' => $this->course->id]);
        $gradeitem = \grade_item::fetch(['id' => $item->id]);
        $gradeitem->update_final_grade($this->author->id, 80);
        $fieldid = $this->add_mobile_field($this->dlx, 'gradeitem', 'Grade', ['param1' => $item->id]);
        $entry = (object) ['id' => 1, 'userid' => $this->author->id, "c{$fieldid}_content" => '80'];

        $shown = function (stdClass $user) use ($fieldid, $entry): string {
            $this->setUser($user);
            $renderer = (new datalynx($this->dlx->id()))->get_field_from_id($fieldid)->renderer();
            return trim($renderer->render_display_mode($entry, []));
        };

        $this->assertSame('80.00', $shown($this->author));
        $this->assertSame('', $shown($this->student), 'grade of another student');
        $this->assertSame('80.00', $shown($this->teacher));

        $grade = \grade_grade::fetch(['itemid' => $item->id, 'userid' => $this->author->id]);
        $grade->set_hidden(1);
        $this->assertSame('', $shown($this->author), 'hidden grade');
        $this->assertSame('80.00', $shown($this->teacher));
    }

    /**
     * Notification contents leave out fields the recipient cannot see.
     */
    public function test_notification_content_follows_the_recipient(): void {
        $publicid = $this->add_mobile_field($this->dlx, 'text', 'Public');
        $secretid = $this->add_mobile_field($this->dlx, 'text', 'Secret');
        $this->add_mobile_behavior($this->dlx, 'teachersonly', [
            'visibletopermission' => [datalynx::PERMISSION_MANAGER, datalynx::PERMISSION_TEACHER],
        ]);
        $this->add_mobile_view($this->dlx, 'grid', 'List', '[[Public]] [[Secret|teachersonly]]');
        $entryid = $this->add_mobile_entry($this->dlx, $this->author->id, [$publicid => 'Open text', $secretid => 'Hidden note']);

        $record = ['id' => 1, 'dataid' => $this->dlx->id(), 'type' => 'eventnotification', 'name' => 'Note', 'enabled' => 1];
        for ($i = 1; $i <= 10; $i++) {
            $record["param$i"] = '';
        }
        $rule = new \datalynxrule_eventnotification\rule(new datalynx($this->dlx->id()), (object) $record);
        $method = new \ReflectionMethod($rule, 'message_content');

        $this->setAdminUser();
        $forstudent = $method->invoke($rule, $entryid, [$publicid, $secretid], $this->student);
        $this->assertStringContainsString('Open text', $forstudent);
        $this->assertStringNotContainsString('Hidden note', $forstudent);

        $forteacher = $method->invoke($rule, $entryid, [$publicid, $secretid], $this->teacher);
        $this->assertStringContainsString('Hidden note', $forteacher);
    }
}
