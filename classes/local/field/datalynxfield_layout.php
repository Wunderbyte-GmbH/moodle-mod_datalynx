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
 *
 * @package mod_datalynx
 * @copyright 2014 Ivan Šakić
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_datalynx\local\field;

use mod_datalynx;
use mod_datalynx\datalynx;
use mod_datalynx\local\definition_cache;
use stdClass;

/**
 * Field renderer class
 *
 * @package mod_datalynx
 */
class datalynxfield_layout {
    /*
     * Make this more readable:
     * shownothing = '___0___'
     * asdisplay = '___1___'
     * custom = '___2___'
     * disabled = '___3___'
     * none = '___4___'
     * If *template is a signifier we assume it is an option.
     */

    // TODO: MDL-66151 Name consts sth. sane and integrate these in renderer form.
    /** @var string Not visible show nothing */
    const NOT_VISIBLE_SHOW_NOTHING = '___0___';

    /** @var string Not visible show custom */
    const NOT_VISIBLE_SHOW_CUSTOM = '___2___';

    /** @var string Display mode template none */
    const DISPLAY_MODE_TEMPLATE_NONE = '___0___';

    /** @var string Display mode template custom */
    const DISPLAY_MODE_TEMPLATE_CUSTOM = '___2___';

    /** @var string No value show nothing */
    const NO_VALUE_SHOW_NOTHING = '___0___';

    /** @var string No value show display mode template */
    const NO_VALUE_SHOW_DISPLAY_MODE_TEMPLATE = '___1___';

    /** @var string No value show custom */
    const NO_VALUE_SHOW_CUSTOM = '___2___';

    /** @var string Edit mode template none */
    const EDIT_MODE_TEMPLATE_NONE = '___0___';

    /** @var string Edit mode template as display mode */
    const EDIT_MODE_TEMPLATE_AS_DISPLAY_MODE = '___1___';

    /** @var string Edit mode template custom */
    const EDIT_MODE_TEMPLATE_CUSTOM = '___2___';

    /** @var string Not editable show nothing */
    const NOT_EDITABLE_SHOW_NOTHING = '___0___';

    /** @var string Not editable show as display mode */
    const NOT_EDITABLE_SHOW_AS_DISPLAY_MODE = '___1___';

    /** @var string Not editable show disabled */
    const NOT_EDITABLE_SHOW_DISABLED = '___3___';

    /** @var string Not editable show as display if value, otherwise nothing */
    const NOT_EDITABLE_SHOW_DEPENDENT = '___5___';

    /** @var string Not editable show custom */
    const NOT_EDITABLE_SHOW_CUSTOM = '___2___';

    /** @var string Tag field value */
    const TAG_FIELD_VALUE = "#value";

    /** @var string Tag field name */
    const TAG_FIELD_NAME = "#name";

    /** @var int Renderer ID */
    private $id;

    /** @var string Renderer name */
    private $name;

    /** @var string Renderer description */
    private $description;

    /** @var int Datalynx ID */
    private $dataid;

    /** @var string Not visible template */
    private $notvisibletemplate;

    /** @var string Display template */
    private $displaytemplate;

    /** @var string No value template */
    private $novaluetemplate;

    /** @var string Edit template */
    private $edittemplate;

    /** @var string Not editable template */
    private $noteditabletemplate;

    /**
     *
     * @var datalynx related datalynx instance object
     */
    private $dlx;

    /**
     *
     * @var stdClass related datalynx renderer DB record
     */
    private $record;

    /**
     * Constructor: Create the datalynx_field_renderer object given the db record
     *
     * @param stdClass $record
     */
    private function __construct($record) {
        $this->id = $record->id;
        $this->name = $record->name;
        $this->description = $record->description;
        $this->dataid = $record->dataid;

        if (isset($record->dlx)) {
            $this->dlx = $record->dlx;
        } else {
            $this->dlx = new mod_datalynx\datalynx($record->dataid);
        }

        $this->notvisibletemplate = $record->notvisibletemplate;
        $this->displaytemplate = $record->displaytemplate;
        $this->novaluetemplate = $record->novaluetemplate;
        $this->edittemplate = $record->edittemplate;
        $this->noteditabletemplate = $record->noteditabletemplate;

        $this->record = $record;
    }

    /**
     * Static constructor method for datalynx_field_renderer:
     * Return the renderer object using the name of the renderer and the dataid (datalynx id)
     *
     * Rendering code should use datalynx::get_layout_by_name(), which loads them once per instance.
     *
     * @param string $name
     * @param int $dataid
     * @param datalynx|null $dlx The instance object, if at hand, so no new one is built.
     * @return datalynxfield_layout
     */
    public static function get_renderer_by_name($name, $dataid, ?mod_datalynx\datalynx $dlx = null): datalynxfield_layout {
        global $DB;
        $record = $DB->get_record(
            'datalynx_renderers',
            ['name' => $name, 'dataid' => $dataid],
            '*',
            MUST_EXIST
        );
        return $dlx ? self::from_record($record, $dlx) : new datalynxfield_layout($record);
    }

    /**
     * Build the layout object from its database record and the instance it belongs to.
     *
     * @param stdClass $record The renderer database record.
     * @param datalynx $dlx The datalynx instance of the record.
     * @return datalynxfield_layout
     */
    public static function from_record(stdClass $record, mod_datalynx\datalynx $dlx): datalynxfield_layout {
        $record = clone $record;
        $record->dlx = $dlx;
        return new datalynxfield_layout($record);
    }

    /**
     * Static constructor method for datalynx_field_renderer:
     * Return the renderer object from db providing the renderer id
     *
     * @param int $id
     * @return datalynxfield_layout
     */
    public static function get_renderer_by_id($id): datalynxfield_layout {
        global $DB;
        $record = $DB->get_record('datalynx_renderers', ['id' => $id], '*', MUST_EXIST);
        return new datalynxfield_layout($record);
    }

    /** @var array Default renderer values */
    private static $default = ['id' => 0, 'name' => '', 'description' => '',
            'notvisibletemplate' => self::NOT_VISIBLE_SHOW_NOTHING,
            'displaytemplate' => self::DISPLAY_MODE_TEMPLATE_NONE,
            'novaluetemplate' => self::NO_VALUE_SHOW_NOTHING,
            'edittemplate' => self::EDIT_MODE_TEMPLATE_NONE,
            // Match the layout form default (datalynxfield_layout_form) so that a field which is
            // visible but not editable shows its value (as read-only display text) in edit mode,
            // rather than vanishing. Previously this was NOT_EDITABLE_SHOW_NOTHING.
            'noteditabletemplate' => self::NOT_EDITABLE_SHOW_AS_DISPLAY_MODE,
    ];

    /**
     * Static constructor method for default datalynx_field_renderer
     *
     * @param datalynx $dlx
     * @return datalynxfield_layout
     */
    public static function get_default_renderer(mod_datalynx\datalynx $dlx): datalynxfield_layout {
        $record = (object) self::$default;
        $record->dlx = $dlx;
        $record->dataid = $dlx->id();
        return new datalynxfield_layout($record);
    }

    /**
     * Get renderer by ID
     *
     * @param int $rendererid
     * @return stdClass
     */
    public static function get_renderer($rendererid): stdClass {
        global $DB;
        $record = $DB->get_record('datalynx_renderers', ['id' => $rendererid]);
        return self::db_to_form($record);
    }

    /**
     * Convert DB record to form data
     *
     * @param stdClass $record
     * @return stdClass
     */
    public static function db_to_form($record): stdClass {
        $formdata = new stdClass();
        $formdata->id = isset($record->id) ? $record->id : 0;
        $formdata->d = $record->dataid;
        $formdata->name = $record->name;
        $formdata->description = $record->description;
        $formdata->notvisibletemplate = $record->notvisibletemplate;
        $formdata->displaytemplate = $record->displaytemplate;
        $formdata->novaluetemplate = $record->novaluetemplate;
        $formdata->edittemplate = $record->edittemplate;
        $formdata->noteditabletemplate = $record->noteditabletemplate;

        return $formdata;
    }

    /**
     * Convert form data to DB record
     *
     * @param stdClass $formdata
     * @return stdClass
     */
    public static function form_to_db($formdata): stdClass {
        $record = new stdClass();
        $record->id = isset($formdata->id) ? $formdata->id : 0;
        $record->dataid = $formdata->d;
        $record->name = $formdata->name;
        $record->description = $formdata->description;
        $record->notvisibletemplate = $formdata->notvisibletemplate;
        $record->displaytemplate = $formdata->displaytemplate;
        $record->novaluetemplate = $formdata->novaluetemplate;
        $record->edittemplate = $formdata->edittemplate;
        $record->noteditabletemplate = $formdata->noteditabletemplate;

        return $record;
    }

    /**
     * Save renderer to db
     *
     * @param mixed $formdata Form data to save.
     * @return int new id
     */
    public static function insert_renderer($formdata): int {
        global $DB;
        $record = self::form_to_db($formdata);
        $id = $DB->insert_record('datalynx_renderers', $record);
        definition_cache::invalidate((int) $record->dataid);
        return $id;
    }

    /**
     * Get DB record of a field renderer
     *
     * @param integer $rendererid
     * @return stdClass|false
     */
    public static function get_record($rendererid): stdClass|false {
        global $DB;
        return $DB->get_record('datalynx_renderers', ['id' => $rendererid]);
    }

    /**
     * Create a copy of a renderer
     *
     * @param integer $rendererid
     * @return int
     */
    public static function duplicate_renderer($rendererid): int {
        global $DB;
        $object = self::get_renderer($rendererid);
        $i = 0;
        do {
            $i++;
            $newname = get_string('copyof', 'datalynx', $object->name) . ' ' . $i;
        } while ($DB->record_exists('datalynx_renderers', ['name' => $newname]));
        $object->name = $newname;
        return self::insert_renderer($object);
    }

    /**
     * Update renderer with submitted form data
     *
     * @param object $formdata
     * @return int|string id
     */
    public static function update_renderer($formdata): int|string {
        global $DB;
        $formdata->dataid = $formdata->d;
        // The record must already belong to the instance the form was submitted for.
        $oldname = $DB->get_field('datalynx_renderers', 'name', ['id' => $formdata->id, 'dataid' => $formdata->dataid], MUST_EXIST);
        // When name is altered we have to replace patterns.
        if ((string) $oldname !== (string) $formdata->name) {
            self::update_render_pattern($formdata->id, $formdata->name);
        }
        $DB->update_record('datalynx_renderers', $formdata);
        definition_cache::invalidate((int) $formdata->dataid);
        return $formdata->id;
    }

    /**
     * Delete renderer.
     *
     * @param integer $rendererid
     * @return bool
     */
    public static function delete_renderer($rendererid): bool {
        global $DB;
        self::update_render_pattern($rendererid);
        definition_cache::invalidate_for_record('renderers', (int) $rendererid);
        return $DB->delete_records('datalynx_renderers', ['id' => $rendererid]);
    }

    /**
     * Delete renderer when $renderername is empty otherwise update view patterns.
     *
     * @param int $rendererid The renderer database ID.
     * @param string $renderername The new renderer name (empty if deleting).
     * @return void
     */
    public static function update_render_pattern($rendererid, $renderername = ''): void {
        global $DB;
        $rendererinfo = $DB->get_record(
            'datalynx_renderers',
            ['id' => $rendererid],
            'dataid, name',
            IGNORE_MISSING
        );
        if ($rendererinfo) {
            $dlx = new datalynx($rendererinfo->dataid);
            $dlx->replace_layout_in_views($rendererinfo->name, $renderername);
        }
    }



    /**
     * Process renderer pattern
     */
    public function process_renderer_pattern(): void {
    }

    /**
     *
     * @return int|string
     */
    public function get_id(): int|string {
        return $this->id;
    }

    /**
     *
     * @return string
     */
    public function get_name(): string {
        return $this->name;
    }

    /**
     *
     * @return string|null
     */
    public function get_description(): ?string {
        return $this->description;
    }

    /**
     *
     * @return int|string|null
     */
    public function get_no_value_template(): int|string|null {
        if (is_numeric($this->novaluetemplate)) {
            return intval($this->novaluetemplate);
        } else {
            return $this->novaluetemplate;
        }
    }

    /**
     *
     * @return int|string|null
     */
    public function get_not_visible_template(): int|string|null {
        if (is_numeric($this->notvisibletemplate)) {
            return intval($this->notvisibletemplate);
        } else {
            return $this->notvisibletemplate;
        }
    }

    /**
     *
     * @return int|string|null
     */
    public function get_not_editable_template(): int|string|null {
        if (is_numeric($this->noteditabletemplate)) {
            return intval($this->noteditabletemplate);
        } else {
            return $this->noteditabletemplate;
        }
    }

    /**
     *
     * @return int|string|null
     */
    public function get_display_template(): int|string|null {
        if (is_numeric($this->displaytemplate)) {
            return intval($this->displaytemplate);
        } else {
            return $this->displaytemplate;
        }
    }

    /**
     *
     * @return int|string|null
     */
    public function get_edit_template(): int|string|null {
        if (is_numeric($this->edittemplate)) {
            return intval($this->edittemplate);
        } else {
            return $this->edittemplate;
        }
    }
}
