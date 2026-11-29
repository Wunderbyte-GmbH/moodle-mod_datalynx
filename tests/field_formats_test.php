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

/**
 * Tests for mod_datalynx Field Formats.
 *
 * @package    mod_datalynx
 * @copyright  2026 David Bogner
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_datalynx;

use advanced_testcase;
use stdClass;

/**
 * Tests for Field Formats manager, subplugins, and migration scanning.
 *
 * @covers \mod_datalynx\local\field_format\manager
 * @covers \mod_datalynx\local\field_format\base
 */
final class field_formats_test extends advanced_testcase {
    /**
     * Set up the fixture.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
    }

    /**
     * Create a datalynx instance for testing.
     *
     * @return datalynx
     */
    private function create_test_datalynx(): datalynx {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $instance = $generator->create_module('datalynx', ['course' => $course->id]);

        return new datalynx($instance->id);
    }

    /**
     * Test saving, retrieving, and updating field formats.
     */
    public function test_format_crud(): void {
        $dlx = $this->create_test_datalynx();

        // Create a new format.
        $record = new stdClass();
        $record->dataid = $dlx->id();
        $record->name = 'buttonformat';
        $record->fieldtype = 'submit';
        $record->settings = json_encode(['buttontext' => 'Custom Submit', 'showarrow' => 1]);

        $formatid = \mod_datalynx\local\field_format\manager::save_format($record);
        $this->assertGreaterThan(0, $formatid);

        // Retrieve by ID.
        $format = \mod_datalynx\local\field_format\manager::get_format_by_id($formatid);
        $this->assertNotNull($format);
        $this->assertEquals('buttonformat', $format->get_name());
        $this->assertEquals('submit', $format->get_fieldtype());
        $this->assertEquals('Custom Submit', $format->get_setting('buttontext'));

        // Retrieve by name.
        $formatbyname = \mod_datalynx\local\field_format\manager::get_format_by_name($dlx->id(), 'buttonformat');
        $this->assertNotNull($formatbyname);
        $this->assertEquals($formatid, $formatbyname->get_record()->id);

        // Retrieve all for instance.
        $formats = \mod_datalynx\local\field_format\manager::get_formats_for_instance($dlx->id());
        $this->assertCount(1, $formats);
        $this->assertArrayHasKey($formatid, $formats);

        // Update the format.
        $record->id = $formatid;
        $record->settings = json_encode(['buttontext' => 'Updated Text', 'showarrow' => 0]);
        \mod_datalynx\local\field_format\manager::save_format($record);

        $format = \mod_datalynx\local\field_format\manager::get_format_by_id($formatid);
        $this->assertEquals('Updated Text', $format->get_setting('buttontext'));
        $this->assertEquals(0, $format->get_setting('showarrow'));

        // Delete the format.
        $deleted = \mod_datalynx\local\field_format\manager::delete_format($formatid);
        $this->assertTrue($deleted);

        $this->assertNull(\mod_datalynx\local\field_format\manager::get_format_by_id($formatid));
    }

    /**
     * Test deletion checks when a format is used in view templates.
     */
    public function test_delete_blocked_when_used(): void {
        global $DB;
        $dlx = $this->create_test_datalynx();

        // Create a format.
        $record = new stdClass();
        $record->dataid = $dlx->id();
        $record->name = 'customdate';
        $record->fieldtype = 'time';
        $record->settings = json_encode(['dateformat' => 'Y-m-d']);
        $formatid = \mod_datalynx\local\field_format\manager::save_format($record);

        // Create a view referencing the format.
        $view = new stdClass();
        $view->dataid = $dlx->id();
        $view->name = 'Test View';
        $view->type = 'grid';
        $view->description = '';
        $view->section = '##mytime:customdate##';
        $DB->insert_record('datalynx_views', $view);
        \mod_datalynx\local\definition_cache::purge();

        // Attempt deletion, expecting exception.
        $this->expectException(\moodle_exception::class);
        \mod_datalynx\local\field_format\manager::delete_format($formatid);
    }

    /**
     * Test migration scanning of legacy formats (e.g. ##myfield:formatname##) inside view templates.
     */
    public function test_auto_create_formats_from_templates(): void {
        global $DB;
        $dlx = $this->create_test_datalynx();

        // Add a field of type 'time' named 'mytime'.
        $field = new stdClass();
        $field->dataid = $dlx->id();
        $field->name = 'mytime';
        $field->type = 'time';
        $field->description = '';
        $DB->insert_record('datalynx_fields', $field);
        \mod_datalynx\local\definition_cache::purge();

        // Create a view with legacy patterns.
        $view = new stdClass();
        $view->dataid = $dlx->id();
        $view->name = 'Legacy View';
        $view->type = 'grid';
        $view->description = '';
        $view->section = 'Date field display: ##mytime:legacyformat##';
        $view->param1 = 'Details: [[mytime:anotherlegacy]]';
        $view->param2 = 'Author info: ##author:idnumber##';
        $DB->insert_record('datalynx_views', $view);
        \mod_datalynx\local\definition_cache::purge();

        // Verify formats do not exist yet.
        $this->assertNull(\mod_datalynx\local\field_format\manager::get_format_by_name($dlx->id(), 'legacyformat'));
        $this->assertNull(\mod_datalynx\local\field_format\manager::get_format_by_name($dlx->id(), 'anotherlegacy'));
        $this->assertNull(\mod_datalynx\local\field_format\manager::get_format_by_name($dlx->id(), 'idnumber'));

        // Run the auto-creation scanner.
        \mod_datalynx\local\field_format\manager::auto_create_formats_from_templates($dlx->id());

        // Verify formats were created automatically with the correct fieldtype.
        $format1 = \mod_datalynx\local\field_format\manager::get_format_by_name($dlx->id(), 'legacyformat');
        $this->assertNotNull($format1);
        $this->assertEquals('time', $format1->get_fieldtype());

        $format2 = \mod_datalynx\local\field_format\manager::get_format_by_name($dlx->id(), 'anotherlegacy');
        $this->assertNotNull($format2);
        $this->assertEquals('time', $format2->get_fieldtype());

        $format3 = \mod_datalynx\local\field_format\manager::get_format_by_name($dlx->id(), 'idnumber');
        $this->assertNotNull($format3);
        $this->assertEquals('entryauthor', $format3->get_fieldtype());
        $this->assertEquals('idnumber', $format3->get_setting('option'));
    }

    /**
     * Test list of supported field types.
     */
    public function test_get_supported_field_types(): void {
        $types = \mod_datalynx\local\field_format\manager::get_supported_field_types();
        $this->assertArrayHasKey('time', $types);
        $this->assertArrayHasKey('submit', $types);
        $this->assertArrayHasKey('cancel', $types);
        $this->assertArrayHasKey('teammemberselect', $types);
        $this->assertArrayHasKey('file', $types);
        $this->assertArrayHasKey('picture', $types);
        $this->assertArrayHasKey('duration', $types);
        $this->assertArrayHasKey('editor', $types);
        $this->assertArrayHasKey('coursegroup', $types);

        // Assert new option-supporting fields are present.
        $this->assertArrayHasKey('number', $types);
        $this->assertArrayHasKey('url', $types);
        $this->assertArrayHasKey('multiselect', $types);
        $this->assertArrayHasKey('checkbox', $types);
        $this->assertArrayHasKey('select', $types);
        $this->assertArrayHasKey('radiobutton', $types);
        $this->assertArrayHasKey('textarea', $types);
        $this->assertArrayHasKey('youtube', $types);
        $this->assertArrayHasKey('gradeitem', $types);

        // The fieldgroup totals format carries options, so it is offered too.
        $this->assertArrayHasKey('fieldgroup', $types);

        // Tag now exposes a "linked" option (replacing the legacy [[tag:nolink]] suffix), so it is
        // offered as a format type too.
        $this->assertArrayHasKey('tag', $types);

        // Status has the "Display in forms" option (##status:draft##, ##status:final##, #344).
        $this->assertArrayHasKey('status', $types);

        // Assert empty fields are not present.
        $this->assertArrayNotHasKey('approve', $types);
        $this->assertArrayNotHasKey('text', $types);
        $this->assertArrayNotHasKey('comment', $types);
        $this->assertArrayNotHasKey('datalynxview', $types);
        $this->assertArrayNotHasKey('entry', $types);
        $this->assertArrayNotHasKey('entrygroup', $types);
        $this->assertArrayNotHasKey('entryteammemberprofilefield', $types);
        $this->assertArrayNotHasKey('identifier', $types);
    }

    /**
     * Test that an entryauthor profile-editor format displays the entry author's custom profile field.
     */
    public function test_entryauthor_profile_editor_display(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $dlx = new datalynx($this->getDataGenerator()->create_module('datalynx', ['course' => $course->id])->id);

        // Custom user profile field targeted by the format.
        $proffield = $this->getDataGenerator()->create_custom_profile_field([
            'datatype' => 'text', 'shortname' => 'zweitname', 'name' => 'Zweitname',
        ]);

        // Entryauthor profile-editor format named 'custominfo' -> ##author:custominfo##.
        \mod_datalynx\local\field_format\manager::save_format((object) [
            'dataid' => $dlx->id(),
            'name' => 'custominfo',
            'fieldtype' => 'entryauthor',
            'settings' => json_encode(['option' => 'zweitname', 'editable' => 1, 'mandatory' => 0]),
        ]);

        // Author with a value in the profile field.
        $user = $this->getDataGenerator()->create_user();
        $DB->insert_record('user_info_data', [
            'userid' => $user->id, 'fieldid' => $proffield->id, 'data' => 'Hubert',
        ]);

        $entryid = (int) $DB->insert_record('datalynx_entries', (object) [
            'dataid' => $dlx->id(), 'userid' => $user->id,
            'timecreated' => time(), 'timemodified' => time(),
        ]);
        $entry = $DB->get_record('datalynx_entries', ['id' => $entryid]);

        // Resolve the dedicated profile-editor pseudo-field and render in (non-edit) display mode.
        $fields = $dlx->get_fields();
        $this->assertArrayHasKey('custominfo', $fields);
        $renderer = $fields['custominfo']->renderer();

        $replacements = $renderer->replacements(['##author:custominfo##'], $entry);
        $this->assertArrayHasKey('##author:custominfo##', $replacements);
        $this->assertSame('html', $replacements['##author:custominfo##'][0]);
        $this->assertStringContainsString('Hubert', (string) $replacements['##author:custominfo##'][1]);
    }

    /**
     * Test that editing an entryauthor profile-editor format saves to the author's user profile field.
     */
    public function test_entryauthor_profile_editor_saves_profile_after_saving(): void {
        global $DB;

        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $dlx = new datalynx($this->getDataGenerator()->create_module('datalynx', ['course' => $course->id])->id);

        $proffield = $this->getDataGenerator()->create_custom_profile_field([
            'datatype' => 'text', 'shortname' => 'birthday', 'name' => 'Birthday',
        ]);

        \mod_datalynx\local\field_format\manager::save_format((object) [
            'dataid' => $dlx->id(),
            'name' => 'mybirthday',
            'fieldtype' => 'entryauthor',
            'settings' => json_encode(['option' => 'birthday', 'editable' => 1, 'mandatory' => 1]),
        ]);

        $user = $this->getDataGenerator()->create_user();
        $DB->insert_record('user_info_data', [
            'userid' => $user->id, 'fieldid' => $proffield->id, 'data' => '1990-01-01',
        ]);
        $entryid = (int) $DB->insert_record('datalynx_entries', (object) [
            'dataid' => $dlx->id(), 'userid' => $user->id,
            'timecreated' => time(), 'timemodified' => time(),
        ]);

        $fields = $dlx->get_fields();
        $this->assertArrayHasKey('mybirthday', $fields);
        $renderer = $fields['mybirthday']->renderer();

        // The inline edit element is named field_{formatname}_{entryid}.
        $formfieldname = "field_mybirthday_{$entryid}";
        $formdata = (object) [$formfieldname => '1995-05-05'];

        $errors = $renderer->validate($entryid, ['##author:mybirthday##'], $formdata);
        $this->assertEmpty($errors);
        $profilevalue = fn() => $DB->get_field('user_info_data', 'data', ['userid' => $user->id, 'fieldid' => $proffield->id]);
        // Validating writes nothing: a submission failing on another field must not change the profile.
        $this->assertEquals('1990-01-01', $profilevalue());

        // Once the entry is saved the value goes to the user profile field, never to datalynx content.
        $fields['mybirthday']->after_entry_saved($entryid, $formdata);
        $this->assertEquals('1995-05-05', $profilevalue());
    }

    /**
     * Test migration of rating double-colon tags (avg:bar, avg:star) to single-colon tags (avgbar, avgstar).
     */
    public function test_rating_format_upgrade_and_conversion(): void {
        global $DB;

        $dlx = $this->create_test_datalynx();

        // 1. Create a field of type rating.
        $field = new stdClass();
        $field->dataid = $dlx->id();
        $field->name = 'ratings';
        $field->type = 'rating';
        $field->description = '';
        $DB->insert_record('datalynx_fields', $field);
        \mod_datalynx\local\definition_cache::purge();

        // 2. Create a view template containing legacy double-colon tags.
        $view = new stdClass();
        $view->dataid = $dlx->id();
        $view->name = 'Legacy View';
        $view->type = 'grid';
        $view->description = '';
        $view->section = 'Rating displays: ##ratings:avg:bar## and [[ratings:avg:star]]';
        $viewid = $DB->insert_record('datalynx_views', $view);
        \mod_datalynx\local\definition_cache::purge();

        // 3. Create a legacy format record with a double-colon name.
        $formatrec = new stdClass();
        $formatrec->dataid = $dlx->id();
        $formatrec->name = 'avg:bar';
        $formatrec->fieldtype = 'rating';
        $formatrec->settings = json_encode([]);
        $DB->insert_record('datalynx_field_formats', $formatrec);
        \mod_datalynx\local\definition_cache::purge();

        // 4. Run the replacement and upgrade migration logic (simulating what upgrade.php does).
        // A. View templates replacement
        $textfields = [
            'patterns', 'section', 'param1', 'param2', 'param3',
            'param4', 'param5', 'param6', 'param7', 'param8',
            'param9', 'param10',
        ];
        $views = $DB->get_records('datalynx_views', ['id' => $viewid]);
        foreach ($views as $view) {
            foreach ($textfields as $textfield) {
                if (!empty($view->$textfield)) {
                    $view->$textfield = str_replace(
                        ['##ratings:avg:bar##', '##ratings:avg:star##', '[[ratings:avg:bar]]', '[[ratings:avg:star]]'],
                        ['##ratings:avgbar##', '##ratings:avgstar##', '[[ratings:avgbar]]', '[[ratings:avgstar]]'],
                        $view->$textfield
                    );
                }
            }
            $DB->update_record('datalynx_views', $view);
            \mod_datalynx\local\definition_cache::purge();
        }

        // B. Formats table migration.
        $formats = $DB->get_records('datalynx_field_formats', ['fieldtype' => 'rating']);
        foreach ($formats as $format) {
            $name = $format->name;
            if ($name === 'avg:bar' || $name === 'avg:star') {
                $newname = str_replace(':', '', $name);
                if (
                    !$DB->record_exists(
                        'datalynx_field_formats',
                        ['dataid' => $format->dataid, 'fieldtype' => 'rating', 'name' => $newname]
                    )
                ) {
                    $format->name = $newname;
                    $format->settings = json_encode(['option' => $newname]);
                    $DB->update_record('datalynx_field_formats', $format);
                    \mod_datalynx\local\definition_cache::purge();
                } else {
                    $DB->delete_records('datalynx_field_formats', ['id' => $format->id]);
                    \mod_datalynx\local\definition_cache::purge();
                }
            }
        }

        // C. Run the scanner.
        \mod_datalynx\local\field_format\manager::auto_create_formats_from_all_instances();

        // 5. Verify view templates were successfully modified.
        $updatedview = $DB->get_record('datalynx_views', ['id' => $viewid]);
        $this->assertEquals('Rating displays: ##ratings:avgbar## and [[ratings:avgstar]]', $updatedview->section);

        // 6. Verify formats are correctly migrated and created.
        $formatavgbar = \mod_datalynx\local\field_format\manager::get_format_by_name($dlx->id(), 'avgbar');
        $this->assertNotNull($formatavgbar);
        $this->assertEquals('rating', $formatavgbar->get_fieldtype());
        $this->assertEquals('avgbar', $formatavgbar->get_setting('option'));

        $formatavgstar = \mod_datalynx\local\field_format\manager::get_format_by_name($dlx->id(), 'avgstar');
        $this->assertNotNull($formatavgstar);
        $this->assertEquals('rating', $formatavgstar->get_fieldtype());
        $this->assertEquals('avgstar', $formatavgstar->get_setting('option'));
    }

    /**
     * Test formatting options and legacy upgrades/defaults for the 10 fields.
     */
    public function test_new_field_format_options(): void {
        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->create_module('datalynx', ['course' => $course->id]);

        // Test multiselect/checkbox default settings and formatting.
        $multiselectformat = \mod_datalynx\local\field_format\manager::get_format_instance((object)[
            'fieldtype' => 'multiselect',
            'name' => 'list',
            'settings' => json_encode([]),
        ]);
        $defaults = $multiselectformat->get_default_settings_for_name('list');
        $this->assertEquals('list', $defaults['option']);

        // Test number format default settings.
        $numberformat = \mod_datalynx\local\field_format\manager::get_format_instance((object)[
            'fieldtype' => 'number',
            'name' => '2',
            'settings' => json_encode([]),
        ]);
        $defaults = $numberformat->get_default_settings_for_name('2');
        $this->assertEquals(2, $defaults['decimals']);

        // Test url format default settings.
        $urlformat = \mod_datalynx\local\field_format\manager::get_format_instance((object)[
            'fieldtype' => 'url',
            'name' => 'imageflex',
            'settings' => json_encode([]),
        ]);
        $defaults = $urlformat->get_default_settings_for_name('imageflex');
        $this->assertEquals('imageflex', $defaults['option']);

        // Test gradeitem format default settings.
        $gradeformat = \mod_datalynx\local\field_format\manager::get_format_instance((object)[
            'fieldtype' => 'gradeitem',
            'name' => '3',
            'settings' => json_encode([]),
        ]);
        $defaults = $gradeformat->get_default_settings_for_name('3');
        $this->assertEquals(3, $defaults['decimals']);
    }

    /**
     * Legacy ##field:suffix## tags must map to the setting keys the renderers read, so formats
     * auto-created during upgrade/restore reproduce the legacy rendering instead of empty settings.
     *
     * @dataProvider legacy_suffix_defaults_provider
     * @param string $fieldtype The field type.
     * @param string $name The legacy suffix / format name.
     * @param array $expected The expected default settings.
     */
    public function test_legacy_suffix_default_settings(string $fieldtype, string $name, array $expected): void {
        $format = \mod_datalynx\local\field_format\manager::get_format_instance((object)[
            'fieldtype' => $fieldtype,
            'name' => $name,
            'settings' => json_encode([]),
        ]);
        $this->assertNotNull($format);
        $this->assertSame($expected, $format->get_default_settings_for_name($name));
    }

    /**
     * Data provider for {@see test_legacy_suffix_default_settings}.
     *
     * @return array
     */
    public static function legacy_suffix_defaults_provider(): array {
        return [
            'time:timestamp' => ['time', 'timestamp', ['dateformat' => 'timestamp']],
            'time:date' => ['time', 'date', ['dateformat' => get_string('strftimedate')]],
            'time:year' => ['time', 'year', ['dateformat' => '%Y']],
            'time:unknown' => ['time', 'whatever', []],
            'picture:thumb' => ['picture', 'thumb', ['mode' => 'thumb']],
            'picture:tn' => ['picture', 'tn', ['mode' => 'thumb']],
            'picture:lightbox' => ['picture', 'lightbox', ['mode' => 'lightbox']],
            'file:url' => ['file', 'url', ['mode' => 'url']],
            'file:download' => ['file', 'download', ['mode' => 'download']],
            'coursegroup:course' => ['coursegroup', 'course', ['mode' => 'course']],
            'coursegroup:groupid' => ['coursegroup', 'groupid', ['mode' => 'groupid']],
            'duration:unit' => ['duration', 'unit', ['mode' => 'unit']],
            'duration:interval' => ['duration', 'interval', ['mode' => 'interval']],
            'editor:excerpt' => ['editor', 'excerpt', ['excerpt' => 1]],
            'teammemberselect:subscribe' => ['teammemberselect', 'subscribe', ['subscribe' => 1]],
        ];
    }

    /**
     * The auto-creation scanner must not create format records for field types whose formats carry
     * no settings (has_options() === false, e.g. entrygroup); doing so would only shadow the legacy
     * ##field:suffix## option (such as ##group:id##) at render time without reproducing it.
     */
    public function test_auto_create_skips_optionless_field_types(): void {
        global $DB;
        $dlx = $this->create_test_datalynx();

        $DB->insert_record('datalynx_fields', (object)[
            'dataid' => $dlx->id(), 'name' => 'mytime', 'type' => 'time', 'description' => '',
        ]);
        \mod_datalynx\local\definition_cache::purge();

        // The ##group:id## resolves to the entrygroup field type (has_options() === false); the time
        // suffix resolves to an option-bearing type.
        $DB->insert_record('datalynx_views', (object)[
            'dataid' => $dlx->id(), 'name' => 'View', 'type' => 'grid', 'description' => '',
            'section' => 'Group: ##group:id## Time: ##mytime:datey##',
        ]);
        \mod_datalynx\local\definition_cache::purge();

        \mod_datalynx\local\field_format\manager::auto_create_formats_from_templates($dlx->id());

        // The option-less entrygroup format must NOT be created, so the legacy $options['id'] path survives.
        $this->assertNull(\mod_datalynx\local\field_format\manager::get_format_by_name($dlx->id(), 'id'));
        // The option-bearing time format is still created as before.
        $this->assertNotNull(\mod_datalynx\local\field_format\manager::get_format_by_name($dlx->id(), 'datey'));
    }

    /**
     * Test the radiobutton stepper format.
     */
    public function test_radiobutton_stepper_format(): void {
        global $DB;
        $dlx = $this->create_test_datalynx();

        // 1. Create a radiobutton field with options
        $fieldrecord = (object)[
            'dataid' => $dlx->id(),
            'name' => 'Status',
            'type' => 'radiobutton',
            'description' => '',
            'param1' => "Confirmed\nProcessing\nDelivered",
        ];
        $fieldid = $DB->insert_record('datalynx_fields', $fieldrecord);
        \mod_datalynx\local\definition_cache::purge();

        // 2. Save the stepper format
        $formatid = \mod_datalynx\local\field_format\manager::save_format((object)[
            'dataid' => $dlx->id(),
            'name' => 'trackprogress',
            'fieldtype' => 'radiobutton',
            'settings' => json_encode([
                'option' => 'stepper',
                'stepper_icons' => 'shopping-cart, cogs, home',
            ]),
        ]);

        $field = $dlx->get_field_from_id($fieldid, true);
        $format = \mod_datalynx\local\field_format\manager::get_format_by_id($formatid);

        // Create an entry where the second option ("Processing", key 2) is selected.
        // Note: options menu generates keys 1, 2, 3...
        $entry = (object)[
            'id' => 123,
            "c{$fieldid}_content" => 2, // Processing.
        ];

        $html = $field->renderer()->render_display_mode($entry, ['field_format' => $format]);

        // Assert that the generated HTML has the stepper structure and is correct.
        $this->assertStringContainsString('datalynx-stepper', $html);
        $this->assertStringContainsString('step completed', $html); // First two steps are completed.
        $this->assertStringContainsString('fa fa-shopping-cart', $html);
        $this->assertStringContainsString('fa fa-cogs', $html);
        $this->assertStringContainsString('fa fa-home', $html);
        $this->assertStringContainsString('Confirmed', $html);
        $this->assertStringContainsString('Processing', $html);
        $this->assertStringContainsString('Delivered', $html);

        // Steps are list items; the reached step is the current one, the third is not reached.
        $this->assertStringContainsString('<ol class="datalynx-stepper', $html);
        $this->assertStringContainsString('aria-label="' . get_string('stepperlabel', 'datalynxfield_radiobutton') . '"', $html);
        $this->assertStringContainsString('<li class="step completed">', $html);
        $this->assertStringContainsString('<li class="step completed" aria-current="step">', $html);
        $this->assertStringContainsString('<li class="step">', $html);
        $this->assertSame(1, substr_count($html, 'aria-current'));
        foreach (['stepcompleted', 'stepcurrent', 'stepnotreached'] as $status) {
            $text = ', ' . get_string($status, 'datalynxfield_radiobutton') . '</span>';
            $this->assertSame(1, substr_count($html, $text), $status);
        }
        $this->assertStringNotContainsString('<h5', $html);
    }

    /**
     * Special states of the stepper are not steps of their own and mark the step they belong to.
     *
     * @covers \datalynxfield_radiobutton\renderer::render_display_mode
     * @covers \datalynxfield_radiobutton\field_format::parse_special_states
     */
    public function test_radiobutton_stepper_special_states(): void {
        global $DB;
        $dlx = $this->create_test_datalynx();
        $fieldid = $DB->insert_record('datalynx_fields', (object) [
            'dataid' => $dlx->id(), 'name' => 'Status', 'type' => 'radiobutton', 'description' => '',
            'param1' => "Draft\nReview\nApproved\nRejected\nInformation needed",
        ]);
        \mod_datalynx\local\definition_cache::purge();
        $formatid = \mod_datalynx\local\field_format\manager::save_format((object) [
            'dataid' => $dlx->id(), 'name' => 'progress', 'fieldtype' => 'radiobutton',
            'settings' => json_encode(['option' => 'stepper', 'stepper_special' => "4::danger\n5:1"]),
        ]);
        $field = $dlx->get_field_from_id($fieldid, true);
        $format = \mod_datalynx\local\field_format\manager::get_format_by_id($formatid);
        $render = fn(int $value) => $field->renderer()->render_display_mode(
            (object) ['id' => 1, "c{$fieldid}_content" => $value],
            ['field_format' => $format]
        );

        // A regular step: only the three real steps are shown, the reached ones completed.
        $html = $render(2);
        $this->assertSame(3, preg_match_all('/class="step[ "]/', $html), 'special states are no steps');
        $this->assertStringNotContainsString('Rejected', $html);
        $this->assertSame(2, substr_count($html, 'step completed'));
        $this->assertStringNotContainsString('special', $html);

        // The state "Information needed" marks step 1 (warning is the default style) and completes nothing.
        $html = $render(5);
        $this->assertStringNotContainsString('step completed', $html);
        $this->assertStringContainsString('step special special-warning" aria-current="step"', $html);
        $this->assertStringContainsString('Information needed', $html);
        $this->assertStringNotContainsString('datalynx-stepper-notice', $html);

        // The state "Rejected" reaches no step: nothing is completed and the state is a notice.
        $html = $render(4);
        $this->assertStringNotContainsString('step completed', $html);
        $this->assertStringNotContainsString('step special', $html);
        $this->assertStringContainsString('datalynx-stepper-notice alert alert-danger', $html);
        $this->assertStringContainsString('Rejected', $html);
        $this->assertStringNotContainsString('aria-current', $html);

        // Invalid lines are reported, valid ones parsed.
        $invalid = [];
        $states = \datalynxfield_radiobutton\field_format::parse_special_states("7::danger\nx:1\n8:1:pink\n9:4", $invalid);
        $this->assertSame([7 => ['step' => 0, 'style' => 'danger'], 9 => ['step' => 4, 'style' => 'warning']], $states);
        $this->assertCount(2, $invalid);
    }
}
