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

namespace mod_datalynx;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/datalynx/tests/fixtures/mobile_test_trait.php');

use advanced_testcase;
use core_search\manager;

/**
 * Global search shows an entry only to who may see it, and indexes only fields shown to everyone.
 *
 * @package    mod_datalynx
 * @copyright  2026 Wunderbyte GmbH
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_datalynx\search\entry
 */
final class search_area_access_test extends advanced_testcase {
    use mobile_test_trait;

    /**
     * Drafts of others are denied; hidden and unused fields are not indexed.
     */
    public function test_access_and_indexed_fields(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $dlx] = $this->create_mobile_instance();
        $titleid = $this->add_mobile_field($dlx, 'text', 'Title');
        $noteid = $this->add_mobile_field($dlx, 'text', 'Note');
        $unusedid = $this->add_mobile_field($dlx, 'text', 'Unused');
        $this->add_mobile_behavior($dlx, 'teachersonly', [
            'visibletopermission' => [datalynx::PERMISSION_MANAGER, datalynx::PERMISSION_TEACHER],
        ]);
        $this->add_mobile_view($dlx, 'grid', 'List', '[[Title]] [[Note|teachersonly]]');
        $author = $this->create_mobile_student($course);
        $other = $this->create_mobile_student($course);
        $contents = [$titleid => 'Public title', $noteid => 'Secret note', $unusedid => 'Unused text'];
        $openid = $this->add_mobile_entry($dlx, $author->id, $contents);
        $draftid = $this->add_mobile_entry($dlx, $author->id, $contents);
        $DB->set_field('datalynx_entries', 'status', 1, ['id' => $draftid]);

        $area = new search\entry();
        $this->setUser($other);
        $this->assertSame(manager::ACCESS_GRANTED, $area->check_access($openid));
        $this->assertSame(manager::ACCESS_DENIED, $area->check_access($draftid));
        $this->setUser($author);
        $this->assertSame(manager::ACCESS_GRANTED, $area->check_access($draftid));

        $this->setAdminUser();
        $record = $DB->get_record('datalynx_entries', ['id' => $openid]);
        $record->course = $course->id;
        $doc = $area->get_document($record);
        $indexed = $doc->get('title') . ' ' . $doc->get('content');
        $this->assertStringContainsString('Public title', $indexed);
        $this->assertStringNotContainsString('Secret note', $indexed);
        $this->assertStringNotContainsString('Unused text', $indexed);
    }
}
