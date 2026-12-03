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

use advanced_testcase;
use dml_missing_record_exception;
use mod_datalynx\local\field\datalynxfield_behavior;
use mod_datalynx\local\field\datalynxfield_layout;
use mod_datalynx\local\field_format\manager as format_manager;
use mod_datalynx\local\filter\datalynx_customfilter_manager;
use mod_datalynx\local\filter\datalynx_filter_manager;

/**
 * The configuration of one instance cannot be changed through the management code of another.
 *
 * @package    mod_datalynx
 * @copyright  2026 Wunderbyte GmbH
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \mod_datalynx\local\field\datalynxfield_behavior::update_behavior
 * @covers \mod_datalynx\local\field\datalynxfield_layout::update_renderer
 * @covers \mod_datalynx\local\field_format\manager
 * @covers \mod_datalynx\local\filter\datalynx_filter_manager::get_instance_records
 * @covers \mod_datalynx\local\filter\datalynx_customfilter_manager::process_filters
 */
final class cross_instance_config_test extends advanced_testcase {
    /** @var datalynx The instance whose teacher acts. */
    private datalynx $own;

    /** @var datalynx An instance in another course. */
    private datalynx $other;

    /**
     * Two instances in two courses, acting as admin in the first.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $own = $gen->create_module('datalynx', ['course' => $gen->create_course()->id]);
        $other = $gen->create_module('datalynx', ['course' => $gen->create_course()->id]);
        $this->own = new datalynx($own->id);
        $this->other = new datalynx($other->id);
    }

    /**
     * Insert a field layout.
     *
     * @param string $table datalynx_renderers
     * @param int $dataid The instance id.
     * @param string $name The name.
     * @return int
     */
    private function insert_definition(string $table, int $dataid, string $name): int {
        global $DB;
        $record = (object) ['dataid' => $dataid, 'name' => $name, 'description' => '', 'type' => ''];
        $id = (int) $DB->insert_record($table, $record);
        \mod_datalynx\local\definition_cache::invalidate($dataid);
        return $id;
    }

    /**
     * Insert a complete behaviour through the behaviour API.
     *
     * @param datalynx $dlx The instance.
     * @param string $name The name.
     * @return int
     */
    private function insert_behavior(datalynx $dlx, string $name): int {
        $formdata = datalynxfield_behavior::get_default_form_data($dlx);
        $formdata->d = $dlx->id();
        $formdata->name = $name;
        return (int) datalynxfield_behavior::insert_behavior($formdata);
    }

    /**
     * A behaviour of another instance cannot be saved through this instance.
     */
    public function test_foreign_behavior_cannot_be_updated(): void {
        global $DB;
        $id = $this->insert_behavior($this->other, 'Foreign');
        $formdata = datalynxfield_behavior::get_behavior($id);
        $formdata->d = $this->own->id();
        $formdata->name = 'Changed';

        try {
            datalynxfield_behavior::update_behavior($formdata);
            $this->fail('A foreign behaviour was updated.');
        } catch (dml_missing_record_exception $e) {
            $this->assertSame('Foreign', $DB->get_field('datalynx_behaviors', 'name', ['id' => $id]));
            $this->assertEquals($this->other->id(), $DB->get_field('datalynx_behaviors', 'dataid', ['id' => $id]));
        }

        // Its own behaviour still saves.
        $ownid = $this->insert_behavior($this->own, 'Own');
        $formdata = datalynxfield_behavior::get_behavior($ownid);
        $formdata->name = 'Own renamed';
        datalynxfield_behavior::update_behavior($formdata);
        $this->assertSame('Own renamed', $DB->get_field('datalynx_behaviors', 'name', ['id' => $ownid]));
    }

    /**
     * A field layout of another instance cannot be saved through this instance.
     */
    public function test_foreign_layout_cannot_be_updated(): void {
        global $DB;
        $id = $this->insert_definition('datalynx_renderers', $this->other->id(), 'Foreign');
        $formdata = datalynxfield_layout::get_renderer($id);
        $formdata->d = $this->own->id();
        $formdata->name = 'Changed';

        $this->expectException(dml_missing_record_exception::class);
        try {
            datalynxfield_layout::update_renderer($formdata);
        } finally {
            $this->assertSame('Foreign', $DB->get_field('datalynx_renderers', 'name', ['id' => $id]));
        }
    }

    /**
     * Field formats of another instance are neither loaded, saved nor deleted.
     */
    public function test_foreign_field_format_is_out_of_reach(): void {
        global $DB;
        $id = (int) $DB->insert_record('datalynx_field_formats', (object) [
            'dataid' => $this->other->id(),
            'name' => 'foreign',
            'fieldtype' => 'checkbox',
            'settings' => '{}',
        ]);
        format_manager::reset_static_caches();

        $this->assertNull(format_manager::get_format_by_id($id, $this->own->id()));
        $this->assertNotNull(format_manager::get_format_by_id($id, $this->other->id()));

        $this->assertFalse(format_manager::delete_format($id, $this->own->id()));
        $this->assertTrue($DB->record_exists('datalynx_field_formats', ['id' => $id]));

        try {
            format_manager::save_format((object) [
                'id' => $id,
                'dataid' => $this->own->id(),
                'name' => 'changed',
                'fieldtype' => 'checkbox',
                'settings' => '{}',
            ]);
            $this->fail('A foreign field format was saved.');
        } catch (dml_missing_record_exception $e) {
            $record = $DB->get_record('datalynx_field_formats', ['id' => $id]);
            $this->assertSame('foreign', $record->name);
            $this->assertEquals($this->other->id(), $record->dataid);
        }
    }

    /**
     * Filter and custom filter actions skip ids of other instances.
     */
    public function test_foreign_filters_are_not_processed(): void {
        global $DB;
        $foreignfilter = (int) $DB->insert_record('datalynx_filters', (object) [
            'dataid' => $this->other->id(), 'name' => 'Foreign filter', 'description' => '',
        ]);
        $ownfilter = (int) $DB->insert_record('datalynx_filters', (object) [
            'dataid' => $this->own->id(), 'name' => 'Own filter', 'description' => '',
        ]);
        $foreigncustom = (int) $DB->insert_record('datalynx_customfilters', (object) [
            'dataid' => $this->other->id(), 'name' => 'Foreign custom filter', 'description' => '',
        ]);

        $this->assertSame(
            [$ownfilter],
            array_keys(datalynx_filter_manager::get_instance_records(
                'datalynx_filters',
                $this->own->id(),
                "$foreignfilter,$ownfilter"
            ))
        );

        $fm = new datalynx_filter_manager($this->own);
        $this->assertFalse($fm->process_filters('delete', (string) $foreignfilter, true));
        $this->assertTrue($DB->record_exists('datalynx_filters', ['id' => $foreignfilter]));

        $cfm = new datalynx_customfilter_manager($this->own);
        $this->assertFalse($cfm->process_filters('delete', (string) $foreigncustom, true));
        $this->assertTrue($DB->record_exists('datalynx_customfilters', ['id' => $foreigncustom]));

        // The own filter is still deleted.
        $fm->process_filters('delete', (string) $ownfilter, true);
        $this->assertFalse($DB->record_exists('datalynx_filters', ['id' => $ownfilter]));
    }
}
