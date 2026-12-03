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
require_once($CFG->dirroot . '/mod/datalynx/lib.php');
require_once($CFG->dirroot . '/comment/lib.php');
require_once($CFG->dirroot . '/rating/lib.php');

use advanced_testcase;
use comment_exception;
use mod_datalynx\local\datalynx_entries;
use rating_exception;
use stdClass;

/**
 * Comments and ratings only reach entries of the instance the user can see.
 *
 * @package    mod_datalynx
 * @copyright  2026 Wunderbyte GmbH
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers ::datalynx_comment_permissions
 * @covers ::datalynx_comment_validate
 * @covers ::datalynx_rating_validate
 * @covers \mod_datalynx\local\datalynx_entries::is_entry_visible
 */
final class comment_rating_access_test extends advanced_testcase {
    use mobile_test_trait;

    /** @var stdClass */
    private stdClass $course;

    /** @var datalynx Instance with approval and numeric rating out of 10. */
    private datalynx $dlx;

    /** @var stdClass Author of the entries. */
    private stdClass $author;

    /** @var stdClass Another student. */
    private stdClass $other;

    /**
     * Instance with approval; the author has one approved and one unapproved entry.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        global $DB;
        [$this->course, $dlx] = $this->create_mobile_instance(['approval' => 1]);
        $DB->set_field('datalynx', 'rating', 10, ['id' => $dlx->id()]);
        $this->dlx = new datalynx($dlx->id());
        $this->author = $this->create_mobile_student($this->course);
        $this->other = $this->create_mobile_student($this->course);
        datalynx_entries::reset_visible_entries();
    }

    /**
     * Comment parameters as the comment API passes them.
     *
     * @param int $entryid
     * @return stdClass
     */
    private function comment_params(int $entryid): stdClass {
        return (object) [
            'context' => $this->dlx->context,
            'courseid' => $this->course->id,
            'cm' => $this->dlx->cm,
            'commentarea' => 'entry',
            'itemid' => $entryid,
        ];
    }

    /**
     * Rating parameters as the rating API passes them.
     *
     * @param int $entryid
     * @param int $rateduserid
     * @return array
     */
    private function rating_params(int $entryid, int $rateduserid): array {
        return [
            'context' => $this->dlx->context,
            'component' => 'mod_datalynx',
            'ratingarea' => 'entry',
            'itemid' => $entryid,
            'scaleid' => 10,
            'rating' => 5,
            'rateduserid' => $rateduserid,
            'aggregation' => RATING_AGGREGATE_AVERAGE,
        ];
    }

    /**
     * Posting a comment needs mod/datalynx:comment.
     */
    public function test_posting_needs_comment_capability(): void {
        global $DB;
        $this->setUser($this->other);
        $this->assertTrue(datalynx_comment_permissions($this->comment_params(1))['post']);

        $studentrole = (int) $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('mod/datalynx:comment', CAP_PROHIBIT, $studentrole, $this->dlx->context->id, true);

        $permissions = datalynx_comment_permissions($this->comment_params(1));
        $this->assertFalse($permissions['post']);
        $this->assertTrue($permissions['view']);
    }

    /**
     * Comments reach only visible entries of this instance.
     */
    public function test_comment_validation_checks_the_entry(): void {
        global $DB;
        $unapproved = $this->add_mobile_entry($this->dlx, $this->author->id, []);
        $DB->set_field('datalynx_entries', 'approved', 0, ['id' => $unapproved]);
        $approved = $this->add_mobile_entry($this->dlx, $this->author->id, []);

        $this->setUser($this->other);
        $this->assertTrue(datalynx_comment_validate($this->comment_params($approved)));
        try {
            datalynx_comment_validate($this->comment_params($unapproved));
            $this->fail('A comment on an unapproved entry of another user was accepted.');
        } catch (comment_exception $e) {
            $this->assertSame('invalidcommentitemid', $e->errorcode);
        }

        // The author still comments on the own unapproved entry.
        $this->setUser($this->author);
        $this->assertTrue(datalynx_comment_validate($this->comment_params($unapproved)));

        // An entry of another instance is refused, also for comment managers.
        [, $foreign] = $this->create_mobile_instance();
        $foreignentry = $this->add_mobile_entry($foreign, $this->author->id, []);
        $this->setAdminUser();
        $this->expectException(comment_exception::class);
        datalynx_comment_validate($this->comment_params($foreignentry));
    }

    /**
     * Ratings use the entry's author and need a visible entry of this instance.
     */
    public function test_rating_validation_checks_the_entry(): void {
        global $DB;
        $rater = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('mod/datalynx:rate', CAP_ALLOW, $roleid, $this->dlx->context->id, true);

        $unapproved = $this->add_mobile_entry($this->dlx, $this->author->id, []);
        $DB->set_field('datalynx_entries', 'approved', 0, ['id' => $unapproved]);
        $approved = $this->add_mobile_entry($this->dlx, $this->author->id, []);
        $ownentry = $this->add_mobile_entry($this->dlx, $rater->id, []);

        $this->setUser($rater);
        $this->assertTrue(datalynx_rating_validate($this->rating_params($approved, $this->author->id)));

        $refused = [
            'unapproved entry of another user' => [$unapproved, $this->author->id, 'nopermissiontorate'],
            'rated user is not the author' => [$approved, $this->other->id, 'invaliduserid'],
            'own entry under another user id' => [$ownentry, $rater->id, 'nopermissiontorate'],
        ];
        foreach ($refused as $case => [$entryid, $rateduserid, $errorcode]) {
            try {
                datalynx_rating_validate($this->rating_params($entryid, $rateduserid));
                $this->fail("Rating accepted: $case.");
            } catch (rating_exception $e) {
                $this->assertSame($errorcode, $e->errorcode, $case);
            }
        }

        // Claiming another author for the own entry does not get around the own-entry rule.
        try {
            datalynx_rating_validate($this->rating_params($ownentry, $this->author->id));
            $this->fail('Rating of the own entry accepted.');
        } catch (rating_exception $e) {
            $this->assertSame('invaliduserid', $e->errorcode);
        }

        // An entry of another instance is refused.
        [, $foreign] = $this->create_mobile_instance();
        $foreignentry = $this->add_mobile_entry($foreign, $this->author->id, []);
        try {
            datalynx_rating_validate($this->rating_params($foreignentry, $this->author->id));
            $this->fail('Rating of an entry of another instance accepted.');
        } catch (rating_exception $e) {
            $this->assertSame('invaliditemid', $e->errorcode);
        }
    }
}
