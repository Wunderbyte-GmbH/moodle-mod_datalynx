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
 * @covers     \datalynxfield_status\renderer::validate
 * @covers     \mod_datalynx\local\view\datalynxview_entries_form::get_page_errors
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

    /**
     * Add the edit element of a status tag to a fresh form, as the entry form does.
     *
     * @param string $tag
     * @param stdClass $entry
     * @return \MoodleQuickForm
     */
    private function edit_form(string $tag, stdClass $entry): \MoodleQuickForm {
        $renderer = $this->status_field()->renderer();
        $replacement = $renderer->replacements([$tag], $entry, ['edit' => true])[$tag];
        $this->assertSame([$renderer, 'display_edit'], $replacement[1][0], "$tag edit");
        $form = new \MoodleQuickForm('test', 'post', '');
        [$callentry, $options] = $replacement[1][1];
        $renderer->display_edit($form, $callentry, $options);
        return $form;
    }

    /**
     * The checkbox display (#350): a plain checkbox with the configured, fixed label and no
     * text below it, posting the same values as the switch. The switch stays as it was.
     */
    public function test_checkbox_display_renders(): void {
        format_manager::save_format((object) ['dataid' => $this->dlx->id(), 'name' => 'abgabe', 'fieldtype' => 'status',
            'settings' => json_encode(['display' => status_format::DISPLAY_CHECKBOX,
                'checkboxlabel' => 'I am submitting my application bindingly.'])]);
        format_manager::save_format((object) ['dataid' => $this->dlx->id(), 'name' => 'plain', 'fieldtype' => 'status',
            'settings' => json_encode(['display' => status_format::DISPLAY_CHECKBOX])]);
        format_manager::save_format((object) ['dataid' => $this->dlx->id(), 'name' => 'schalter', 'fieldtype' => 'status',
            'settings' => json_encode(['display' => status_format::DISPLAY_SWITCH])]);
        $this->dlx = new datalynx($this->dlx->id());
        $this->setUser($this->author);
        $draft = (object) ['id' => 5, 'userid' => $this->author->id, 'status' => status::STATUS_DRAFT];

        $form = $this->edit_form('##status:abgabe##', $draft);
        $element = $form->getElement('field_status_5');
        $this->assertSame('advcheckbox', $element->getType());
        $this->assertSame('I am submitting my application bindingly.', $element->getText());
        $values = (new \ReflectionProperty($element, '_values'))->getValue($element);
        $this->assertSame([(string) status::STATUS_DRAFT, (string) status::STATUS_FINAL_SUBMISSION], array_map('strval', $values));
        $this->assertStringContainsString('datalynxfield_status-checkbox', $element->getAttribute('class'));
        $this->assertStringNotContainsString('datalynxfield_status-switch', $element->getAttribute('class'));
        $this->assertNull($element->getAttribute('data-status-toggle'), 'the label does not change');
        $this->assertSame(get_string('statuslabelon', 'datalynx'), $element->getAttribute('data-label-on'));
        $this->assertSame(get_string('statuslabeloff', 'datalynx'), $element->getAttribute('data-label-off'));
        $this->assertFalse($form->elementExists('field_status_5_desc'), 'no text below the checkbox');
        $this->assertEquals(status::STATUS_DRAFT, $form->_defaultValues['field_status_5']);

        // Checked for a final submission (a user who may still change it); the label stays the same.
        $this->setAdminUser();
        $final = (object) ['id' => 6, 'userid' => $this->author->id, 'status' => status::STATUS_FINAL_SUBMISSION];
        $form = $this->edit_form('##status:abgabe##', $final);
        $this->assertEquals(status::STATUS_FINAL_SUBMISSION, $form->_defaultValues['field_status_6']);
        $this->assertSame('I am submitting my application bindingly.', $form->getElement('field_status_6')->getText());

        // Without a label: the plugin text.
        $this->setUser($this->author);
        $form = $this->edit_form('##status:plain##', $draft);
        $this->assertSame(s(get_string('statuslabelon', 'datalynx')), $form->getElement('field_status_5')->getText());

        // The plain tag and a switch format are unchanged: switch with changing label and the text below.
        foreach (['##status##', '##status:schalter##'] as $tag) {
            $form = $this->edit_form($tag, $draft);
            $element = $form->getElement('field_status_5');
            $this->assertStringContainsString('datalynxfield_status-switch', $element->getAttribute('class'), $tag);
            $this->assertSame('1', $element->getAttribute('data-status-toggle'), $tag);
            $this->assertTrue($form->elementExists('field_status_5_desc'), $tag);
        }

        // After the final submission the student sees the locked status, as with the switch.
        $display = $this->status_field()->renderer()->replacements(['##status:abgabe##'], $final, ['edit' => true]);
        $this->assertSame('html', $display['##status:abgabe##'][0]);
        $this->assertStringContainsString(get_string('statuslockeddesc', 'datalynx'), $display['##status:abgabe##'][1]);
    }

    /**
     * The checkbox display submits like the switch: unchecked saves a draft, checked submits finally,
     * and the required checkboxes are checked the same way (#346).
     */
    public function test_checkbox_display_submits(): void {
        global $DB;
        $confirmid = $this->confirmation_field();
        $this->requiring_format('abgabe', status_format::DISPLAY_CHECKBOX, [$confirmid], 'Please save step 3 first.');
        $entryid = $this->entry_with_status(status::STATUS_DRAFT);
        $this->setUser($this->author);

        $this->assertSame([], $this->submit('[[Title]] ##status:abgabe##', $entryid, ['status' => '1'])['errors']);
        $this->assertSame(status::STATUS_DRAFT, $this->status_of($entryid));

        $result = $this->submit('[[Title]] ##status:abgabe##', $entryid, ['status' => '2']);
        $this->assertSame(["field_status_{$entryid}" => 'Please save step 3 first.'], $result['errors']);
        $this->assertSame(status::STATUS_DRAFT, $this->status_of($entryid));

        $DB->insert_record('datalynx_contents', (object) ['fieldid' => $confirmid, 'entryid' => $entryid, 'content' => '#1#']);
        $this->assertSame([], $this->submit('[[Title]] ##status:abgabe##', $entryid, ['status' => '2'])['errors']);
        $this->assertSame(status::STATUS_FINAL_SUBMISSION, $this->status_of($entryid));
    }

    /**
     * The format form has the label setting; it is used only by the checkbox display.
     */
    public function test_checkbox_label_setting(): void {
        $form = new \datalynxfield_status\form\field_format_form(null, ['dataid' => $this->dlx->id()]);
        $mform = (new \ReflectionProperty($form, '_form'))->getValue($form);
        $this->assertTrue($mform->elementExists('checkboxlabel'));
        $this->assertArrayHasKey(status_format::DISPLAY_CHECKBOX, status_format::display_options());

        $format = new status_format((object) ['fieldtype' => 'status', 'name' => 'x',
            'settings' => json_encode(['display' => 'checkbox', 'checkboxlabel' => '  <b>Yes</b> & go  '])]);
        $this->assertSame(status_format::DISPLAY_CHECKBOX, $format->get_display());
        $this->assertNull($format->get_saved_status(), 'the user chooses the status');
        $this->assertSame('Yes &amp; go', $format->get_checkbox_label($this->dlx->context));
    }

    /**
     * A checkbox field with one option, as a confirmation in an earlier step.
     *
     * @return int field id
     */
    private function confirmation_field(): int {
        return $this->add_mobile_field($this->dlx, 'checkbox', 'confirm', ['param1' => 'I confirm the details']);
    }

    /**
     * A status format that requires the given checkboxes before the final submission.
     *
     * @param string $name
     * @param string $display
     * @param int[] $fieldids
     * @param string $message
     */
    private function requiring_format(string $name, string $display, array $fieldids, string $message = ''): void {
        format_manager::save_format((object) ['dataid' => $this->dlx->id(), 'name' => $name, 'fieldtype' => 'status',
            'settings' => json_encode(['display' => $display, 'requirechecked' => array_map('strval', $fieldids),
                'requiremessage' => $message])]);
    }

    /**
     * Submit an entry through a view as the form does; the result of the submission service.
     *
     * @param string $entrytemplate
     * @param int $entryid
     * @param array $post element name suffix => value, e.g. 'status' => '2'
     * @return array
     */
    private function submit(string $entrytemplate, int $entryid, array $post): array {
        $data = (object) ["field_{$this->titleid}_{$entryid}" => 'My application'];
        foreach ($post as $field => $value) {
            $data->{"field_{$field}_{$entryid}"} = $value;
        }
        return (new entry_submission_service($this->view($entrytemplate)))->save([$entryid], $data);
    }

    /**
     * Without the stored tick the final submission is refused, nothing changes; a draft saves (#346).
     */
    public function test_final_submission_requires_stored_checkbox(): void {
        global $DB;
        $confirmid = $this->confirmation_field();
        $this->requiring_format('submission', status_format::DISPLAY_SWITCH, [$confirmid]);
        $entryid = $this->entry_with_status(status::STATUS_DRAFT);
        $this->setUser($this->author);

        $result = $this->submit('[[Title]] ##status:submission##', $entryid, ['status' => '2']);
        $message = get_string('finalsubmissionblocked', 'datalynxfield_status', 'I confirm the details');
        $this->assertSame(["field_status_{$entryid}" => $message], $result['errors']);
        $this->assertSame(status::STATUS_DRAFT, $this->status_of($entryid));
        $this->assertEmpty($DB->get_field('datalynx_entries', 'timesubmitted', ['id' => $entryid]));

        // Saving as draft is always possible.
        $this->assertSame([], $this->submit('[[Title]] ##status:submission##', $entryid, ['status' => '1'])['errors']);

        // A new entry has nothing stored and cannot be submitted finally right away.
        $result = $this->submit('[[Title]] ##status:submission##', -1, ['status' => '2']);
        $this->assertArrayHasKey('field_status_-1', $result['errors']);
        $this->assertSame(0, $DB->count_records('datalynx_entries', ['dataid' => $this->dlx->id(), 'status' => 2]));

        // With the tick saved in another view, the final submission works.
        $DB->insert_record('datalynx_contents', (object) ['fieldid' => $confirmid, 'entryid' => $entryid, 'content' => '#1#']);
        $this->assertSame([], $this->submit('[[Title]] ##status:submission##', $entryid, ['status' => '2'])['errors']);
        $this->assertSame(status::STATUS_FINAL_SUBMISSION, $this->status_of($entryid));
        $this->assertNotEmpty($DB->get_field('datalynx_entries', 'timesubmitted', ['id' => $entryid]));
    }

    /**
     * A tick sent with the submission does not count, whether the checkbox is editable in the view or not.
     */
    public function test_posted_tick_does_not_count(): void {
        $confirmid = $this->confirmation_field();
        $this->requiring_format('submission', status_format::DISPLAY_SWITCH, [$confirmid], 'Please save step 3 first.');
        $entryid = $this->entry_with_status(status::STATUS_DRAFT);
        $this->setUser($this->author);

        // Not in the view: the service drops the value.
        $result = $this->submit('[[Title]] ##status:submission##', $entryid, ['status' => '2', $confirmid => [1]]);
        $this->assertSame(["field_status_{$entryid}" => 'Please save step 3 first.'], $result['errors']);

        // Editable in the same view: still only the stored value counts.
        $result = $this->submit('[[Title]] [[confirm]] ##status:submission##', $entryid, ['status' => '2', $confirmid => [1]]);
        $this->assertSame(["field_status_{$entryid}" => 'Please save step 3 first.'], $result['errors']);
        $this->assertSame(status::STATUS_DRAFT, $this->status_of($entryid));
    }

    /**
     * A hidden final format checks too; final entries and the built-in tags are not checked.
     */
    public function test_hidden_final_format_and_unchecked_cases(): void {
        global $DB;
        $confirmid = $this->confirmation_field();
        $this->requiring_format('submit', status_format::DISPLAY_FINAL, [$confirmid]);
        // A hidden draft format never submits, so it requires nothing even if configured.
        $this->requiring_format('start', status_format::DISPLAY_DRAFT, [$confirmid]);
        $this->setUser($this->author);

        $draftid = $this->entry_with_status(status::STATUS_DRAFT);
        $result = $this->submit('[[Title]] ##status:submit##', $draftid, ['status' => '1']);
        $this->assertArrayHasKey("field_status_{$draftid}", $result['errors']);
        $this->assertSame(status::STATUS_DRAFT, $this->status_of($draftid));
        $this->assertSame([], $this->submit('[[Title]] ##status:start##', $draftid, ['status' => '1'])['errors']);

        // The built-in tags check nothing.
        $this->assertSame([], $this->submit('[[Title]] ##status:final##', $draftid, ['status' => '2'])['errors']);
        $this->assertSame(status::STATUS_FINAL_SUBMISSION, $this->status_of($draftid));
        $otherid = $this->entry_with_status(status::STATUS_DRAFT);
        $this->assertSame([], $this->submit('[[Title]] ##status##', $otherid, ['status' => '2'])['errors']);

        // An entry that is final already is not checked again, e.g. when an admin saves it.
        $this->setAdminUser();
        $finalid = $this->entry_with_status(status::STATUS_FINAL_SUBMISSION);
        $this->assertSame([], $this->submit('[[Title]] ##status:submit##', $finalid, ['status' => '2'])['errors']);

        // A checkbox field that was deleted is ignored.
        $DB->delete_records('datalynx_fields', ['id' => $confirmid]);
        \mod_datalynx\local\definition_cache::invalidate($this->dlx->id());
        $this->setUser($this->author);
        $lateid = $this->entry_with_status(status::STATUS_DRAFT);
        $this->assertSame([], $this->submit('[[Title]] ##status:submit##', $lateid, ['status' => '1'])['errors']);
    }

    /**
     * The format form offers the checkbox fields of the instance; the setting reads back as ids.
     */
    public function test_format_form_offers_checkboxes(): void {
        $confirmid = $this->confirmation_field();
        $this->add_mobile_field($this->dlx, 'text', 'Other');
        $this->assertSame([$confirmid => 'confirm'], status_format::checkbox_fields($this->dlx->id()));

        $form = new \datalynxfield_status\form\field_format_form(null, ['dataid' => $this->dlx->id()]);
        $mform = (new \ReflectionProperty($form, '_form'))->getValue($form);
        $this->assertTrue($mform->elementExists('requirechecked'));
        $this->assertTrue($mform->elementExists('requiremessage'));

        $format = new status_format((object) ['fieldtype' => 'status', 'name' => 'x',
            'settings' => json_encode(['display' => 'switch', 'requirechecked' => ["$confirmid", '0', "$confirmid"]])]);
        $this->assertSame([$confirmid], $format->get_required_checkboxes());
    }

    /**
     * An error at a hidden element, as of ##status:submit##, is shown on the page.
     */
    public function test_error_of_hidden_status_is_a_page_error(): void {
        $view = $this->view('[[Title]] ##status:final##');
        $entryid = $this->entry_with_status(status::STATUS_DRAFT);
        $this->setUser($this->author);
        $form = new \mod_datalynx\local\view\datalynxview_entries_form(null, [
            'view' => $view, 'update' => (string) $entryid,
        ]);
        $mform = (new \ReflectionProperty($form, '_form'))->getValue($form);
        $mform->addElement('hidden', "field_status_{$entryid}", 2);
        $mform->setType("field_status_{$entryid}", PARAM_INT);
        $mform->addElement('text', "field_{$this->titleid}_{$entryid}", 'Title');
        $mform->setType("field_{$this->titleid}_{$entryid}", PARAM_TEXT);
        $errors = $form->get_page_errors([
            "field_status_{$entryid}" => 'Not yet.',
            "field_{$this->titleid}_{$entryid}" => 'Shown at the field.',
        ]);
        $this->assertCount(1, $errors);
        $this->assertStringEndsWith('Not yet.', $errors[0]);
    }
}
