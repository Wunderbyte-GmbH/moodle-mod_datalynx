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

use advanced_testcase;
use mod_datalynx\local\datalynx_entries;
use mod_datalynx\local\filter\datalynx_filter;

/**
 * Users and groups of a filter only narrow the entries a user may see.
 *
 * @package    mod_datalynx
 * @copyright  2026 Wunderbyte GmbH
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_datalynx\local\datalynx_entries::get_entries
 */
final class entry_list_restrictions_test extends advanced_testcase {
    use mobile_test_trait;

    /**
     * The entry ids a filter with these users or groups lists.
     *
     * @param datalynx $dlx
     * @param array $filterdata users and/or groups
     * @param bool $trusted as the datalynxview field passes it
     * @return int[]
     */
    private function listed(datalynx $dlx, array $filterdata, bool $trusted = false): array {
        $filter = new datalynx_filter((object) (['dataid' => $dlx->id()] + $filterdata));
        $options = ['filter' => $filter];
        if ($trusted) {
            $options['trustedfilter'] = true;
        }
        $ids = array_keys((new datalynx_entries($dlx, $filter))->get_entries($options)->entries ?? []);
        sort($ids);
        return $ids;
    }

    /**
     * In "separate participants" a users filter does not reveal entries of others, except where
     * the datalynxview field passes it.
     */
    public function test_users_filter_cannot_widen_separate_participants(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $dlx] = $this->create_mobile_instance();
        $DB->set_field('course_modules', 'groupmode', -1, ['id' => $dlx->cm->id]);
        rebuild_course_cache($course->id, true);
        $victim = $this->create_mobile_student($course);
        $student = $this->create_mobile_student($course);
        $victimentry = $this->add_mobile_entry($dlx, $victim->id, []);
        $ownentry = $this->add_mobile_entry($dlx, $student->id, []);

        $this->setUser($student);
        $dlx = new datalynx($dlx->id());
        $this->assertSame([$ownentry], $this->listed($dlx, []));
        $this->assertSame([], $this->listed($dlx, ['users' => [$victim->id]]));
        $this->assertSame([$victimentry], $this->listed($dlx, ['users' => [$victim->id]], true));
    }

    /**
     * Separate groups: a groups filter does not reach other groups, and a user in no group sees
     * entries of no group and the own ones only.
     */
    public function test_separate_groups(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $dlx] = $this->create_mobile_instance();
        $DB->set_field('course_modules', 'groupmode', SEPARATEGROUPS, ['id' => $dlx->cm->id]);
        rebuild_course_cache($course->id, true);
        $gen = $this->getDataGenerator();
        $group1 = $gen->create_group(['courseid' => $course->id]);
        $group2 = $gen->create_group(['courseid' => $course->id]);
        $member1 = $this->create_mobile_student($course);
        $member2 = $this->create_mobile_student($course);
        $nogroup = $this->create_mobile_student($course);
        $gen->create_group_member(['groupid' => $group1->id, 'userid' => $member1->id]);
        $gen->create_group_member(['groupid' => $group2->id, 'userid' => $member2->id]);

        $entry1 = $this->add_mobile_entry($dlx, $member1->id, []);
        $DB->set_field('datalynx_entries', 'groupid', $group1->id, ['id' => $entry1]);
        $entry2 = $this->add_mobile_entry($dlx, $member2->id, []);
        $DB->set_field('datalynx_entries', 'groupid', $group2->id, ['id' => $entry2]);
        $ungrouped = $this->add_mobile_entry($dlx, $member1->id, []);
        $ownungrouped = $this->add_mobile_entry($dlx, $nogroup->id, []);

        $this->setUser($member2);
        $dlx = new datalynx($dlx->id());
        $this->assertSame([$entry2], $this->listed($dlx, []));
        $this->assertSame([$entry2], $this->listed($dlx, ['groups' => [$group1->id]]));

        $this->setUser($nogroup);
        $dlx = new datalynx($dlx->id());
        $this->assertSame(0, (int) $dlx->currentgroup);
        $expected = [$ungrouped, $ownungrouped];
        sort($expected);
        $this->assertSame($expected, $this->listed($dlx, []));
        $this->assertSame([], $this->listed($dlx, ['groups' => [$group1->id]]));

        // Teachers with "access all groups" still see everything.
        $this->setAdminUser();
        $dlx = new datalynx($dlx->id());
        $this->assertCount(4, $this->listed($dlx, []));
    }
}
