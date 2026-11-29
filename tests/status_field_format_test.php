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
use datalynxfield_status\field as status;
use datalynxfield_status\field_format as status_format;
use mod_datalynx\local\entry\entry_submission_service;
use mod_datalynx\local\field_format\manager as format_manager;
use mod_datalynx\local\datalynx_entries;
use mod_datalynx\local\filter\datalynx_filter;
use stdClass;

/**
 * Status field formats: ##status:draft## and ##status:final## save the status hidden in a form (#344).
 *
 * @package    mod_datalynx
 * @copyright  2026 David Bogner
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \datalynxfield_status\field_format
 * @covers     \datalynxfield_status\renderer
 * @covers     \datalynxfield_status\field::clean_submitted_value
 * @covers     \mod_datalynx\local\field_format\manager::auto_create_formats_from_templates
 */
final class status_field_format_test extends advanced_testcase {
    use mobile_test_trait;

    /** @var stdClass */
    private stdClass $course;

    /** @var datalynx */
    private datalynx $dlx;

    /** @var int */
    private int $titleid;

    /** @var stdClass The author of the entries. */
    private stdClass $author;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        format_manager::reset_static_caches();
        [$this->course, $this->dlx] = $this->create_mobile_instance();
        $this->titleid = $this->add_mobile_field($this->dlx, 'text', 'Title');
        $this->author = $this->create_mobile_student($this->course);
    }

    /**
     * A view to add and edit entries with the given entry template.
     *
     * @param string $entrytemplate
     * @return \mod_datalynx\local\view\base
     */
    private function view(string $entrytemplate) {
        global $DB;
        $viewid = $this->add_mobile_view($this->dlx, 'grid', 'Form ' . random_string(4), $entrytemplate . ' ##edit##', [
            'section' => '##addnewentry## ##entries##',
        ]);
        format_manager::reset_static_caches();
        $this->dlx = new datalynx($this->dlx->id());
        return $this->dlx->get_view('grid', $DB->get_record('datalynx_views', ['id' => $viewid]));
    }

    /**
     * Save an entry through a view as the form does, posting the given status value.
     *
     * @param string $entrytemplate
     * @param int $entryid negative for a new entry
     * @param string|null $poststatus the value the form posts for the status, null for none
     * @return int the saved entry id
     */
    private function save(string $entrytemplate, int $entryid, ?string $poststatus): int {
        $data = (object) ["field_{$this->titleid}_{$entryid}" => 'My application'];
        if ($poststatus !== null) {
            $data->{"field_status_{$entryid}"} = $poststatus;
        }
        $result = (new entry_submission_service($this->view($entrytemplate)))->save([$entryid], $data);
        $this->assertSame([], $result['errors']);
        return $entryid > 0 ? $entryid : (int) reset($result['entryids']);
    }

    /**
     * The stored status of an entry.
     *
     * @param int $entryid
     * @return int
     */
    private function status_of(int $entryid): int {
        global $DB;
        return (int) $DB->get_field('datalynx_entries', 'status', ['id' => $entryid]);
    }

    /**
     * An entry of the author with the given status.
     *
     * @param int $status
     * @return int
     */
    private function entry_with_status(int $status): int {
        global $DB;
        $entryid = $this->add_mobile_entry($this->dlx, $this->author->id, [$this->titleid => 'My application']);
        $DB->set_field('datalynx_entries', 'status', $status, ['id' => $entryid]);
        if ($status === status::STATUS_FINAL_SUBMISSION) {
            $DB->set_field('datalynx_entries', 'timesubmitted', time(), ['id' => $entryid]);
        }
        return $entryid;
    }

    /**
     * The status field of the instance.
     *
     * @return \datalynxfield_status\field
     */
    private function status_field() {
        return $this->dlx->get_field_from_id(status::_STATUS);
    }

    /**
     * draft and final work by name, are offered as patterns and created from templates with their settings.
     */
    public function test_named_formats_are_offered_and_created_from_templates(): void {
        global $DB;
        // Views find a field's tags in a template with search().
        $found = $this->status_field()->renderer()->search('<div>##status## ##status:draft## ##status:final## ##status:x##</div>');
        $this->assertEqualsCanonicalizing(['##status##', '##status:draft##', '##status:final##'], array_unique($found));

        $this->view('[[Title]] ##status:draft##');
        $this->view('[[Title]] ##status:final##');
        format_manager::auto_create_formats_from_templates($this->dlx->id());
        foreach (['draft' => status_format::DISPLAY_DRAFT, 'final' => status_format::DISPLAY_FINAL] as $name => $display) {
            $record = $DB->get_record('datalynx_field_formats', [
                'dataid' => $this->dlx->id(), 'name' => $name, 'fieldtype' => 'status',
            ]);
            $this->assertNotFalse($record, $name);
            $this->assertSame(['display' => $display], json_decode($record->settings, true));
        }
    }

    /**
     * A new entry saved in a form with ##status:draft## is a draft, whatever the form posts; others do not see it.
     */
    public function test_draft_format_saves_new_entry_as_draft(): void {
        $this->setUser($this->author);
        $entryid = $this->save('[[Title]] ##status:draft##', -1, '1');
        $this->assertSame(status::STATUS_DRAFT, $this->status_of($entryid));

        // A manipulated hidden value does not change what the format saves.
        $other = $this->save('[[Title]] ##status:draft##', -1, '2');
        $this->assertSame(status::STATUS_DRAFT, $this->status_of($other));

        // Drafts stay hidden from other students (existing visibility logic); final submissions show.
        $finalid = $this->entry_with_status(status::STATUS_FINAL_SUBMISSION);
        $this->setUser($this->create_mobile_student($this->course));
        $filter = new datalynx_filter((object) ['dataid' => $this->dlx->id()]);
        $visible = (new datalynx_entries($this->dlx, $filter))->get_entries(['filter' => $filter])->entries ?? [];
        $this->assertArrayNotHasKey($entryid, (array) $visible);
        $this->assertArrayHasKey($finalid, (array) $visible);
    }

    /**
     * ##status:final## submits the entry finally and stamps the submission time.
     */
    public function test_final_format_submits_entry(): void {
        global $DB;
        $entryid = $this->entry_with_status(status::STATUS_DRAFT);
        $this->setUser($this->author);
        $this->save('[[Title]] ##status:final##', $entryid, '1');
        $this->assertSame(status::STATUS_FINAL_SUBMISSION, $this->status_of($entryid));
        $this->assertNotEmpty($DB->get_field('datalynx_entries', 'timesubmitted', ['id' => $entryid]));
    }

    /**
     * ##status:draft## never turns a final submission back into a draft, not even with editfinalsubmission.
     */
    public function test_draft_format_keeps_final_submission(): void {
        $entryid = $this->entry_with_status(status::STATUS_FINAL_SUBMISSION);
        $this->setAdminUser();
        $this->save('[[Title]] ##status:draft##', $entryid, '1');
        $this->assertSame(status::STATUS_FINAL_SUBMISSION, $this->status_of($entryid));
    }

    /**
     * The hidden formats show nothing outside forms; in a form they add a hidden element only while they can save.
     */
    public function test_hidden_formats_render(): void {
        $renderer = $this->status_field()->renderer();
        $draft = (object) ['id' => 5, 'userid' => $this->author->id, 'status' => status::STATUS_DRAFT];
        $final = (object) ['id' => 6, 'userid' => $this->author->id, 'status' => status::STATUS_FINAL_SUBMISSION];
        foreach (['##status:draft##', '##status:final##'] as $tag) {
            $this->assertSame(['html', ''], $renderer->replacements([$tag], $draft, [])[$tag], "$tag display");
            $edit = $renderer->replacements([$tag], $draft, ['edit' => true])[$tag];
            $this->assertSame([$renderer, 'display_hidden'], $edit[1][0], "$tag edit");
            $this->assertSame(['html', ''], $renderer->replacements([$tag], $final, ['edit' => true])[$tag], "$tag final");
        }

        $form = new \MoodleQuickForm('test', 'post', '');
        $renderer->display_hidden($form, $draft, ['status' => status::STATUS_DRAFT]);
        $element = $form->getElement('field_status_5');
        $this->assertSame('hidden', $element->getType());
        $this->assertEquals(status::STATUS_DRAFT, $element->getValue());
    }

    /**
     * ##status## and a format with the switch display work as before; a custom hidden format saves its status.
     */
    public function test_switch_and_custom_formats(): void {
        $this->setUser($this->author);
        $entryid = $this->save('[[Title]] ##status##', -1, '2');
        $this->assertSame(status::STATUS_FINAL_SUBMISSION, $this->status_of($entryid));

        // Without a status tag nothing changes: the entry has no status.
        $this->assertSame(status::STATUS_NOT_SET, $this->status_of($this->save('[[Title]]', -1, null)));

        format_manager::save_format((object) ['dataid' => $this->dlx->id(), 'name' => 'schalter', 'fieldtype' => 'status',
            'settings' => json_encode(['display' => status_format::DISPLAY_SWITCH])]);
        format_manager::save_format((object) ['dataid' => $this->dlx->id(), 'name' => 'entwurf', 'fieldtype' => 'status',
            'settings' => json_encode(['display' => status_format::DISPLAY_DRAFT])]);
        $this->assertSame(status::STATUS_FINAL_SUBMISSION, $this->status_of($this->save('[[Title]] ##status:schalter##', -1, '2')));
        $this->assertSame(status::STATUS_DRAFT, $this->status_of($this->save('[[Title]] ##status:entwurf##', -1, '2')));

        $draft = (object) ['id' => 5, 'userid' => $this->author->id, 'status' => status::STATUS_DRAFT];
        $display = $this->status_field()->renderer()->replacements(['##status:schalter##'], $draft, [])['##status:schalter##'];
        $this->assertSame(['html', get_string('statusdraft', 'datalynx')], $display);
    }
}
