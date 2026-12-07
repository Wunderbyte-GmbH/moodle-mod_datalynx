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
require_once($CFG->libdir . '/formslib.php');

use advanced_testcase;
use datalynxfield_time\field as time_field;
use mod_datalynx\local\entry\entry_submission_service;
use mod_datalynx\local\view\base;
use MoodleQuickForm;
use stdClass;

/**
 * The input style "Browser date field" of the time field (#347): an input that starts empty,
 * posts YYYY-MM-DD (or YYYY-MM-DDTHH:MM) and is stored as a timestamp like the selectors.
 *
 * @package    mod_datalynx
 * @copyright  2026 Wunderbyte GmbH
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \datalynxfield_time\field
 * @covers     \datalynxfield_time\renderer
 */
final class time_browser_input_test extends advanced_testcase {
    use mobile_test_trait;

    /** @var datalynx */
    private datalynx $dlx;

    /** @var int the date field */
    private int $dateid;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->setTimezone('Europe/Vienna');
        \mod_datalynx\local\field\datalynxfield_behavior::reset_condition_cache();
        [, $this->dlx] = $this->create_mobile_instance();
        $this->dateid = $this->add_mobile_field($this->dlx, 'time', 'Date', [
            'param1' => 1, 'param2' => 2010, 'param3' => 2040, 'param5' => time_field::INPUT_BROWSER,
        ]);
        $this->add_mobile_behavior($this->dlx, 'Required', ['required' => 1]);
    }

    /**
     * A view whose entries can be added and edited.
     *
     * @param string $entrytemplate
     * @return base
     */
    private function view(string $entrytemplate): base {
        global $DB;
        $viewid = $this->add_mobile_view($this->dlx, 'grid', 'Edit', $entrytemplate . ' ##edit##', [
            'section' => '##addnewentry## ##entries##',
        ]);
        $this->dlx = new datalynx($this->dlx->id());
        return $this->dlx->get_view('grid', $DB->get_record('datalynx_views', ['id' => $viewid]));
    }

    /**
     * The form elements of a tag in edit mode.
     *
     * @param int $fieldid
     * @param stdClass $entry
     * @param string $tag
     * @return MoodleQuickForm
     */
    private function edit_form(int $fieldid, stdClass $entry, string $tag): MoodleQuickForm {
        $field = (new datalynx($this->dlx->id()))->get_field_from_id($fieldid);
        $replacements = $field->renderer()->replacements([$tag], $entry, ['edit' => true, 'manage' => true]);
        [$callback, $args] = $replacements[$tag][1];
        $mform = new MoodleQuickForm('mod_datalynx_form_test', 'post', '');
        call_user_func_array($callback, array_merge([&$mform], $args));
        return $mform;
    }

    /**
     * Dates and dates with time are read in the user's timezone; anything else is no date.
     */
    public function test_parse_and_format(): void {
        $this->assertSame(make_timestamp(2026, 3, 15), time_field::parse_input_value('2026-03-15'));
        $this->assertSame(make_timestamp(2026, 3, 15, 9, 30), time_field::parse_input_value('2026-03-15T09:30'));
        $this->assertSame(make_timestamp(2026, 3, 15, 9, 30), time_field::parse_input_value(' 2026-03-15T09:30:00 '));
        foreach (['', '2026-02-31', '2026-13-01', '15.03.2026', '2026-03-15T24:00', 'abc'] as $invalid) {
            $this->assertNull(time_field::parse_input_value($invalid), $invalid);
        }

        $this->assertSame('2026-03-15', time_field::format_input_value(make_timestamp(2026, 3, 15), false));
        $this->assertSame('2026-03-15T09:30', time_field::format_input_value(make_timestamp(2026, 3, 15, 9, 30), true));
        $this->assertSame('', time_field::format_input_value(0, false));
        $this->assertSame('', time_field::format_input_value(null, false));
    }

    /**
     * The input starts empty, shows a stored date, and carries the range and the required rule.
     */
    public function test_edit_form(): void {
        $name = "field_{$this->dateid}_-1";
        $mform = $this->edit_form($this->dateid, (object) ['id' => -1], '[[Date|Required]]');
        $element = $mform->getElement($name);
        $this->assertSame('text', $element->getType());
        $this->assertSame('date', $element->getAttribute('data-datalynx-dateinput'));
        $this->assertSame('2010-01-01', $element->getAttribute('min'));
        $this->assertSame('2040-12-31', $element->getAttribute('max'));
        $this->assertSame('', (string) $mform->exportValue($name));
        $this->assertTrue($mform->isElementRequired($name));
        $this->assertSame(PARAM_RAW_TRIMMED, $mform->_types[$name]);

        $entry = (object) ['id' => 5, "c{$this->dateid}_content" => make_timestamp(2026, 3, 15)];
        $mform = $this->edit_form($this->dateid, $entry, '[[Date]]');
        $this->assertSame('2026-03-15', $mform->exportValue("field_{$this->dateid}_5"));
        $this->assertFalse($mform->isElementRequired("field_{$this->dateid}_5"));
    }

    /**
     * With the time of day the input is a date and time field.
     */
    public function test_edit_form_with_time(): void {
        $fieldid = $this->add_mobile_field($this->dlx, 'time', 'Meeting', ['param5' => time_field::INPUT_BROWSER]);
        $entry = (object) ['id' => 5, "c{$fieldid}_content" => make_timestamp(2026, 3, 15, 9, 30)];
        $mform = $this->edit_form($fieldid, $entry, '[[Meeting]]');
        $element = $mform->getElement("field_{$fieldid}_5");
        $this->assertSame('datetime-local', $element->getAttribute('data-datalynx-dateinput'));
        $this->assertNull($element->getAttribute('min'));
        $this->assertSame('2026-03-15T09:30', $mform->exportValue("field_{$fieldid}_5"));
    }

    /**
     * "Date only" is read as a boolean: NULL, '' and '0' mean date and time (#348).
     *
     * @return array
     */
    public static function dateonly_provider(): array {
        return [
            'null, selector' => [null, 0, 'date_time_selector'],
            'empty, selector' => ['', 0, 'date_time_selector'],
            'zero, selector' => ['0', 0, 'date_time_selector'],
            'one, selector' => ['1', 0, 'date_selector'],
            'null, browser' => [null, time_field::INPUT_BROWSER, 'datetime-local'],
            'empty, browser' => ['', time_field::INPUT_BROWSER, 'datetime-local'],
            'zero, browser' => ['0', time_field::INPUT_BROWSER, 'datetime-local'],
            'one, browser' => ['1', time_field::INPUT_BROWSER, 'date'],
        ];
    }

    /**
     * The edit form offers the time of day unless the field is date only.
     *
     * @dataProvider dateonly_provider
     * @param string|null $dateonly param1 as stored
     * @param int $inputstyle param5
     * @param string $expected element type, or the browser input type
     */
    public function test_dateonly_setting(?string $dateonly, int $inputstyle, string $expected): void {
        global $DB;
        $fieldid = $this->add_mobile_field($this->dlx, 'time', 'When', ['param5' => $inputstyle]);
        $DB->set_field('datalynx_fields', 'param1', $dateonly, ['id' => $fieldid]);
        \mod_datalynx\local\definition_cache::invalidate($this->dlx->id());

        $element = $this->edit_form($fieldid, (object) ['id' => -1], '[[When]]')->getElement("field_{$fieldid}_-1");
        $actual = $inputstyle === time_field::INPUT_BROWSER
            ? $element->getAttribute('data-datalynx-dateinput')
            : $element->getType();
        $this->assertSame($expected, $actual);
    }

    /**
     * The other input styles stay as they are: the selector by default, the menus for the former "Masked".
     */
    public function test_other_input_styles_unchanged(): void {
        $selector = $this->add_mobile_field($this->dlx, 'time', 'Selector', ['param1' => 1]);
        $menus = $this->add_mobile_field($this->dlx, 'time', 'Menus', ['param1' => 1, 'param5' => 1]);
        $dlx = new datalynx($this->dlx->id());

        $this->assertFalse($dlx->get_field_from_id($selector)->masked);
        $this->assertFalse($dlx->get_field_from_id($selector)->browserinput);
        $this->assertSame('date_selector', $this->edit_form($selector, (object) ['id' => -1], '[[Selector]]')
            ->getElement("field_{$selector}_-1")->getType());
        $this->assertTrue($dlx->get_field_from_id($menus)->masked);
        $this->assertFalse($dlx->get_field_from_id($menus)->browserinput);
        $this->assertTrue($this->edit_form($menus, (object) ['id' => -1], '[[Menus]]')->elementExists("grpfield_{$menus}_-1"));
    }

    /**
     * Required, invalid and out-of-range dates are refused with a message at the field; a valid
     * date is stored as the timestamp of that day.
     */
    public function test_submission(): void {
        global $DB;
        $service = new entry_submission_service($this->view('[[Date|Required]]'));
        $name = "field_{$this->dateid}_-1";

        $errors = $service->validate([-1], [$name => '']);
        $this->assertSame([$name => get_string('fieldrequired', 'datalynx')], $errors);
        $this->assertSame(
            [$name => get_string('browserinputinvalid', 'datalynxfield_time')],
            $service->validate([-1], [$name => '2026-02-31'])
        );
        $this->assertSame(
            [$name => get_string('browserinputrange', 'datalynxfield_time', (object) ['from' => 2010, 'to' => 2040])],
            $service->validate([-1], [$name => '2009-12-31'])
        );

        $result = $service->save([-1], (object) [$name => '2026-03-15']);
        $this->assertSame([], $result['errors']);
        $entryid = (int) reset($result['entryids']);
        $this->assertSame(
            (string) make_timestamp(2026, 3, 15),
            $DB->get_field('datalynx_contents', 'content', ['fieldid' => $this->dateid, 'entryid' => $entryid])
        );
    }

    /**
     * An optional date left empty stores no value; a stored date can be removed.
     */
    public function test_optional_date_left_empty(): void {
        global $DB;
        $view = $this->view('[[Date]]');
        $result = (new entry_submission_service($view))->save([-1], (object) ["field_{$this->dateid}_-1" => '2026-03-15']);
        $entryid = (int) reset($result['entryids']);

        $service = new entry_submission_service($this->dlx->get_view('grid', $view->id(), false));
        $this->assertSame([], $service->save([$entryid], (object) ["field_{$this->dateid}_{$entryid}" => ''])['errors']);
        $content = $DB->get_field('datalynx_contents', 'content', ['fieldid' => $this->dateid, 'entryid' => $entryid]);
        $field = $this->dlx->get_field_from_id($this->dateid);
        $this->assertTrue($content === false || $field->is_stored_content_empty($content));
    }

    /**
     * In a fieldgroup every line has its own date.
     */
    public function test_fieldgroup_lines(): void {
        global $DB;
        $title = $this->add_mobile_field($this->dlx, 'text', 'Title');
        $group = $this->add_mobile_field($this->dlx, 'fieldgroup', 'Group', [
            'param1' => json_encode([(string) $title, (string) $this->dateid]), 'param2' => '3', 'param3' => '2', 'param4' => '0',
        ]);
        $service = new entry_submission_service($this->view('[[Group]]'));
        $name = fn(int $fieldid, int $line): string => "field_{$fieldid}_-1_fieldgroup_{$group}_{$line}";

        $errors = $service->validate([-1], [$name($title, 0) => 'Receipt', $name($this->dateid, 0) => '2026-02-30']);
        $this->assertSame([$name($this->dateid, 0)], array_keys($errors));

        $result = $service->save([-1], (object) [
            $name($title, 0) => 'First', $name($this->dateid, 0) => '2026-03-15',
            $name($title, 1) => 'Second', $name($this->dateid, 1) => '2026-04-01',
        ]);
        $this->assertSame([], $result['errors']);
        $entryid = (int) reset($result['entryids']);
        $rows = array_values($DB->get_fieldset_select(
            'datalynx_contents',
            'content',
            'fieldid = ? AND entryid = ? ORDER BY id',
            [$this->dateid, $entryid]
        ));
        $this->assertSame([(string) make_timestamp(2026, 3, 15), (string) make_timestamp(2026, 4, 1)], $rows);
    }
}
