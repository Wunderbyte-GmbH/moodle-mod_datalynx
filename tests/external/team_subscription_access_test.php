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
use mod_datalynx\datalynx;
use mod_datalynx\mobile_test_trait;

/**
 * Joining a team needs a view the user can see that offers it, and an entry the user can see.
 *
 * @package    mod_datalynx
 * @copyright  2026 Wunderbyte GmbH
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_datalynx\external\team_subscription
 */
final class team_subscription_access_test extends advanced_testcase {
    use mobile_test_trait;

    /** @var datalynx */
    private datalynx $dlx;

    /** @var int */
    private int $teamid;

    /** @var \stdClass */
    private \stdClass $author;

    /** @var \stdClass */
    private \stdClass $student;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        [$course, $this->dlx] = $this->create_mobile_instance();
        $this->teamid = $this->add_mobile_field($this->dlx, 'teammemberselect', 'Team', [
            'param1' => 5,
            'param2' => json_encode([datalynx::PERMISSION_STUDENT]),
            'param8' => 1,
            // Team members may edit the entry: joining a team must not be a way to edit others' entries.
            'param9' => 1,
        ]);
        $this->author = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->dlx = new datalynx($this->dlx->id());
    }

    /**
     * Join the team of an entry as the student.
     *
     * @param int $entryid
     * @return void
     */
    private function join(int $entryid): void {
        $this->setUser($this->student);
        team_subscription::execute($this->dlx->id(), $entryid, $this->teamid, $this->student->id, 'subscribe');
    }

    /**
     * Without a view that offers joining, nobody joins.
     */
    public function test_no_view_offers_joining(): void {
        $this->add_mobile_view($this->dlx, 'grid', 'List', '[[Team]]');
        $entryid = $this->add_mobile_entry($this->dlx, $this->author->id, []);

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('nopermissions', 'error', get_string('subscribe', 'datalynx')));
        $this->join($entryid);
    }

    /**
     * Another user's draft cannot be joined, a visible entry can.
     */
    public function test_entry_must_be_visible(): void {
        global $DB;
        $this->add_mobile_view($this->dlx, 'grid', 'Board', '[[Team:subscribe]]');
        $draftid = $this->add_mobile_entry($this->dlx, $this->author->id, []);
        $DB->set_field('datalynx_entries', 'status', 1, ['id' => $draftid]);
        $openid = $this->add_mobile_entry($this->dlx, $this->author->id, []);

        $this->join($openid);
        $this->assertSame('member', $this->dlx->get_field_from_id($this->teamid)->membership($openid)->status($this->student->id));

        $this->expectException(\moodle_exception::class);
        $this->join($draftid);
    }

    /**
     * The subscribe option of a field the user cannot see does not count.
     */
    public function test_field_must_be_visible(): void {
        $this->add_mobile_behavior($this->dlx, 'teachersonly', [
            'visibletopermission' => [datalynx::PERMISSION_MANAGER, datalynx::PERMISSION_TEACHER],
        ]);
        $viewid = $this->add_mobile_view($this->dlx, 'grid', 'Board', '[[Team:subscribe|teachersonly]]');
        $entryid = $this->add_mobile_entry($this->dlx, $this->author->id, []);

        try {
            $this->join($entryid);
            $this->fail('The field is hidden from students.');
        } catch (\moodle_exception $e) {
            $this->assertSame('nopermissions', $e->errorcode);
        }

        // The same tag with a behavior students see offers joining.
        global $DB;
        $this->add_mobile_behavior($this->dlx, 'everyone');
        $DB->set_field('datalynx_views', 'param2', '[[Team:subscribe|everyone]]', ['id' => $viewid]);
        \mod_datalynx\local\definition_cache::invalidate($this->dlx->id());
        $this->dlx = new datalynx($this->dlx->id());
        $this->join($entryid);
        $this->assertSame('member', $this->dlx->get_field_from_id($this->teamid)->membership($entryid)->status($this->student->id));
    }
}
