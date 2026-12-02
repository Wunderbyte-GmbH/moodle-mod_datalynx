<?php
// This file is part of mod_datalynx for Moodle - http://moodle.org/
//
// It is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// It is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace mod_datalynx\external;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/datalynx/tests/fixtures/mobile_test_trait.php');

use advanced_testcase;
use core_external\external_api;
use mod_datalynx\datalynx;
use mod_datalynx\local\mobile\entries_payload_builder;
use mod_datalynx\mobile_test_trait;

/**
 * The browse services return a field only where the view's behaviors show it to the user.
 *
 * @package    mod_datalynx
 * @copyright  2026 Wunderbyte GmbH
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_datalynx\local\view\manager\view_manager::field_tag
 * @covers     \mod_datalynx\local\view\manager\tabular_view_manager
 * @covers     \mod_datalynx\local\mobile\entries_payload_builder
 */
final class browse_hidden_fields_test extends advanced_testcase {
    use mobile_test_trait;

    /** @var datalynx */
    private datalynx $dlx;

    /** @var \stdClass */
    private \stdClass $student;

    /** @var \stdClass */
    private \stdClass $teacher;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        [$course, $this->dlx] = $this->create_mobile_instance();
        $titleid = $this->add_mobile_field($this->dlx, 'text', 'Title');
        $gradeid = $this->add_mobile_field($this->dlx, 'text', 'Grade');
        $this->add_mobile_behavior($this->dlx, 'teachersonly', [
            'visibletopermission' => [datalynx::PERMISSION_MANAGER, datalynx::PERMISSION_TEACHER],
        ]);
        $this->student = $this->create_mobile_student($course);
        $this->teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->add_mobile_entry($this->dlx, $this->student->id, [$titleid => 'My title', $gradeid => 'Secret grade']);
    }

    /**
     * The tabular service: the teacher-only field stays empty for the student.
     */
    public function test_tabular(): void {
        $viewid = $this->add_mobile_view($this->dlx, 'tabular', 'Table', '<table><tr><td>[[Title]]</td>'
            . '<td>[[Grade|teachersonly]]</td></tr></table>');

        $cells = function (\stdClass $user) use ($viewid): string {
            $this->setUser($user);
            $result = external_api::clean_returnvalue(
                get_tabular_view_data::execute_returns(),
                get_tabular_view_data::execute($this->dlx->id(), $viewid)
            );
            return implode(' ', array_column($result['groups'][0]['rows'][0]['cells'], 'valuehtml'));
        };

        $this->assertStringContainsString('My title', $cells($this->student));
        $this->assertStringNotContainsString('Secret grade', $cells($this->student));
        $this->assertStringContainsString('Secret grade', $cells($this->teacher));
    }

    /**
     * The app service: the teacher-only field is not in the student's field list, also when the
     * view's template does not name it but another view hides it.
     */
    public function test_app(): void {
        $withgrade = $this->add_mobile_view($this->dlx, 'grid', 'List', '[[Title]] [[Grade|teachersonly]]');
        $withoutgrade = $this->add_mobile_view($this->dlx, 'grid', 'Plain', '');

        $fields = function (\stdClass $user, int $viewid): string {
            $this->setUser($user);
            $payload = (new entries_payload_builder(new datalynx($this->dlx->id())))->build(['viewid' => $viewid]);
            return implode(' ', array_column($payload['entries'][0]['fields'], 'valuetext'));
        };

        foreach ([$withgrade, $withoutgrade] as $viewid) {
            $this->assertStringContainsString('My title', $fields($this->student, $viewid));
            $this->assertStringNotContainsString('Secret grade', $fields($this->student, $viewid));
            $this->assertStringContainsString('Secret grade', $fields($this->teacher, $viewid));
        }
    }
}
