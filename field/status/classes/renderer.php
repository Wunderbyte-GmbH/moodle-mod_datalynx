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
 * @package datalynxfield_status
 * @subpackage _status
 * @copyright 2013 Ivan Šakić
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace datalynxfield_status;

use html_writer;
use mod_datalynx\local\field\datalynxfield_renderer;
use mod_datalynx\local\field_format\manager as format_manager;
use moodleform;
use MoodleQuickForm;
use stdClass;

/**
 * Implementation of internal field for setting entry submission statuses.
 */
class renderer extends datalynxfield_renderer {
    /**
     * The status tag a template uses: ##status## or ##status:<format>##, with the format it names.
     *
     * The formats named draft and final work without being created first (see
     * field_format::get_default_settings_for_name()).
     *
     * @param string $tag
     * @return array|null [field_format|null $format], null if the tag is no status tag
     */
    private function parse_tag(string $tag): ?array {
        $tag = trim($tag, '@');
        if ($tag === '##status##') {
            return [null];
        }
        if (!preg_match('/^##status:([a-zA-Z0-9_]+)##$/', $tag, $matches)) {
            return null;
        }
        $name = $matches[1];
        foreach (format_manager::get_formats_for_instance($this->field->dlx()->id(), 'status') as $format) {
            if ($format->get_name() === $name) {
                return [$format];
            }
        }
        $default = new field_format((object) ['fieldtype' => 'status', 'name' => $name, 'settings' => '']);
        $settings = $default->get_default_settings_for_name($name);
        if (!$settings) {
            return null;
        }
        return [new field_format((object) ['fieldtype' => 'status', 'name' => $name, 'settings' => json_encode($settings)])];
    }

    /**
     * The status a tag saves without a switch, null for ##status## and switch formats.
     *
     * @param string $tag
     * @return int|null
     */
    private function saved_status(string $tag): ?int {
        $format = $this->parse_tag($tag)[0] ?? null;
        return $format ? $format->get_saved_status() : null;
    }

    /**
     * The status takes input unless the entry is final and the user may not change that.
     *
     * A tag that saves the status hidden never changes a final submission, whatever the user may do.
     *
     * @param string $tag
     * @param stdClass $entry
     * @return bool
     */
    public function accepts_input(string $tag, stdClass $entry): bool {
        if ($this->parse_tag($tag) === null) {
            return false;
        }
        $final = !empty($entry->id) && $entry->id > 0 && isset($entry->status)
            && (int) $entry->status === field::STATUS_FINAL_SUBMISSION;
        if ($this->saved_status($tag) !== null) {
            return !$final;
        }

        return !$final || has_capability('mod/datalynx:editfinalsubmission', $this->field->dlx()->context);
    }

    /**
     * Refuses a final submission while checkboxes its format requires are not checked (#346).
     *
     * The check runs only when the entry becomes final: the submission sets the status to final
     * and the stored status is not final yet. Only the stored value of a checkbox counts, i.e. a
     * tick saved in another view; a value posted with the submission is ignored, so a request
     * cannot fake it. Saving as draft is always possible.
     *
     * @param int $entryid
     * @param array $tags the status tags the view edits the entry under
     * @param stdClass|array $data the submission, cleaned by the entry submission service
     * @return array element name => message
     */
    public function validate($entryid, $tags, $data): array {
        global $DB;
        $data = (object) $data;
        $name = "field_{$this->field->id()}_{$entryid}";
        if (!isset($data->$name) || field::to_status($data->$name) !== field::STATUS_FINAL_SUBMISSION) {
            return [];
        }
        $entryid = (int) $entryid;
        $stored = $entryid > 0 ? (int) $DB->get_field('datalynx_entries', 'status', ['id' => $entryid]) : null;
        if ($stored === field::STATUS_FINAL_SUBMISSION) {
            return [];
        }

        foreach ((array) $tags as $tag) {
            $format = $this->parse_tag($tag)[0] ?? null;
            if (!$format instanceof field_format || !($fieldids = $format->get_required_checkboxes())) {
                continue;
            }
            $unchecked = $this->unchecked_checkboxes($entryid, $fieldids);
            if ($unchecked) {
                return [$name => $format->get_required_message($unchecked, $this->field->dlx()->context)];
            }
        }
        return [];
    }

    /**
     * The labels of the checkbox fields that have no checked option stored for an entry.
     *
     * Fields that no longer exist or are no checkboxes are skipped.
     *
     * @param int $entryid negative for a new entry, which has nothing stored
     * @param int[] $fieldids
     * @return string[] labels of the unchecked checkboxes
     */
    private function unchecked_checkboxes(int $entryid, array $fieldids): array {
        global $DB;
        $dlx = $this->field->dlx();
        $stored = [];
        if ($entryid > 0) {
            [$insql, $params] = $DB->get_in_or_equal($fieldids, SQL_PARAMS_NAMED);
            $params['entryid'] = $entryid;
            $stored = $DB->get_records_select_menu(
                'datalynx_contents',
                "entryid = :entryid AND fieldid $insql",
                $params,
                '',
                'fieldid, content'
            );
        }
        $unchecked = [];
        foreach ($fieldids as $fieldid) {
            $checkbox = $dlx->get_field_from_id($fieldid);
            if (!$checkbox || $checkbox->type !== 'checkbox') {
                continue;
            }
            if (trim((string) ($stored[$fieldid] ?? ''), "# \n\r\t0") !== '') {
                continue;
            }
            // The description, else the text of a single checkbox, else the field name.
            $options = array_values(array_filter(array_map('trim', explode("\n", (string) ($checkbox->field->param1 ?? '')))));
            $label = trim(strip_tags((string) ($checkbox->field->description ?? '')));
            if ($label === '') {
                $label = count($options) === 1 ? $options[0] : $checkbox->field->name;
            }
            $unchecked[] = format_string($label, true, ['context' => $dlx->context, 'escape' => false]);
        }
        return $unchecked;
    }

    /**
     * The render options of a status tag, with the format it names.
     *
     * The submission service passes them to field::clean_submitted_value(), which stores the status
     * of a hidden format instead of the posted value.
     *
     * @param string $tag
     * @param stdClass|null $entry
     * @param array|null $options
     * @return array
     */
    public function resolve_render_options(string $tag, ?stdClass $entry, ?array $options = null): array {
        $resolved = parent::resolve_render_options($tag, $entry, $options);
        $format = $this->parse_tag($tag)[0] ?? null;
        if ($format) {
            $resolved[0]['field_format'] = $format;
        }
        return $resolved;
    }

    /**
     * Performs replacements of supported patterns depending on the given parameters
     *
     * @param ?array $tags unused
     * @param object $entry an entry object
     * @param ?array $options array of viewing options. Supported: 'edit'
     * @return array an array of replacements (either HTML for browse mode or callback info for the
     *         edit mode)
     */
    public function replacements(?array $tags = null, $entry = null, ?array $options = null): array {
        $edit = !empty($options['edit']) ? $options['edit'] : false;

        $replacements = [];

        // Once an entry is finally submitted, only users with editfinalsubmission may change its status
        // (the entry processor ignores the posted status for everyone else). Show the status as read-only
        // text then instead of a switch that has no effect.
        $statuslocked = $entry && !empty($entry->id) && $entry->id > 0 && isset($entry->status)
            && (int) $entry->status === field::STATUS_FINAL_SUBMISSION
            && !has_capability('mod/datalynx:editfinalsubmission', $this->field->dlx()->context);

        foreach ($tags as $tag) {
            if ($this->parse_tag($tag) === null) {
                continue;
            }
            $saved = $this->saved_status($tag);
            if ($saved !== null) {
                // A hidden format shows nothing; in a form it saves its status unless the entry is final.
                if (($edit || !$entry) && $this->accepts_input($tag, $entry ?? new stdClass())) {
                    $replacements[$tag] = ['', [[$this, 'display_hidden'], [$entry, ['status' => $saved]]]];
                } else {
                    $replacements[$tag] = ['html', ''];
                }
            } else if ($edit && $statuslocked) {
                $replacements[$tag] = ['html', $this->display_locked($entry)];
            } else if (!$entry || $edit) {
                $format = $this->parse_tag($tag)[0];
                $replacements[$tag] = ['', [[$this, 'display_edit'], [$entry, ['format' => $format]]]];
            } else {
                $replacements[$tag] = ['html', $this->display_browse($entry)];
            }
        }
        return $replacements;
    }

    /**
     * Adds the element for the status field to the entry form
     *
     * As the draft/final switch, or, for a format with the checkbox display, as a plain checkbox with
     * a fixed label. Both post the same values (draft / final submission).
     *
     * @param moodleform $mform entry form
     * @param datalynx_entry $entry an entry
     * @param array $options ['format' => field_format|null, the format of the tag]
     */
    public function display_edit(&$mform, $entry, array $options = []): void {
        global $PAGE; // phpcs:ignore moodle.PHP.ForbiddenGlobalUse.BadGlobal
        $field = $this->field;
        $fieldid = $field->id();
        $entryid = $entry->id;
        $status = isset($entry->status) ? $entry->status : field::STATUS_NOT_SET;

        $fieldname = "field_{$fieldid}_{$entryid}";
        $mform->addElement('html', '<div class="datalynx-no-fitem-wrapper">');
        $format = $options['format'] ?? null;
        if ($format instanceof field_format && $format->get_display() === field_format::DISPLAY_CHECKBOX) {
            $this->display_checkbox($mform, $fieldname, $status, $format);
            $mform->addElement('html', '</div>');
            return;
        }
        // Render as an on/off switch (Draft = off, Final submission = on), styled like ##approve##.
        // The advcheckbox keeps the real status constants as its off/on values, so the submitted value
        // is still a valid status and the value parsing in datalynx_entries stays unchanged.
        $labelon  = get_string('statuslabelon', 'datalynx');
        $labeloff = get_string('statuslabeloff', 'datalynx');
        $ison = ((int) $status === field::STATUS_FINAL_SUBMISSION);
        $caption = $ison ? $labelon : $labeloff;
        $mform->addElement(
            'advcheckbox',
            $fieldname,
            '',
            $caption,
            [
                'class'            => 'datalynxfield_status-switch mr-2',
                'data-label-on'    => $labelon,
                'data-label-off'   => $labeloff,
                'data-status-toggle' => '1',
            ],
            [field::STATUS_DRAFT, field::STATUS_FINAL_SUBMISSION]
        );
        $mform->setDefault(
            $fieldname,
            $ison ? field::STATUS_FINAL_SUBMISSION : field::STATUS_DRAFT
        );
        // Description shown below the toggle.
        $desc = get_string('statustoggledesc', 'datalynx');
        $mform->addElement('static', $fieldname . '_desc', '', '<small class="text-muted">' . $desc . '</small>');
        $PAGE->requires->js_call_amd('mod_datalynx/status_toggle', 'init'); // phpcs:ignore moodle.PHP.ForbiddenGlobalUse.BadGlobal
        $mform->addElement('html', '</div>');
    }

    /**
     * Adds the status as a plain checkbox: unchecked = draft, checked = final submission.
     *
     * The label stays the same whatever the state, and there is no text below it. The texts of
     * the switch stay available as data-label-on / data-label-off, e.g. for a submit button whose
     * text a view sets from the checkbox.
     *
     * @param MoodleQuickForm $mform entry form
     * @param string $fieldname
     * @param int $status the stored status
     * @param field_format $format
     */
    private function display_checkbox(&$mform, string $fieldname, $status, field_format $format): void {
        $ison = ((int) $status === field::STATUS_FINAL_SUBMISSION);
        $mform->addElement(
            'advcheckbox',
            $fieldname,
            '',
            $format->get_checkbox_label($this->field->dlx()->context),
            [
                'class' => 'datalynxfield_status-checkbox',
                'data-label-on' => get_string('statuslabelon', 'datalynx'),
                'data-label-off' => get_string('statuslabeloff', 'datalynx'),
            ],
            [field::STATUS_DRAFT, field::STATUS_FINAL_SUBMISSION]
        );
        $mform->setDefault($fieldname, $ison ? field::STATUS_FINAL_SUBMISSION : field::STATUS_DRAFT);
    }

    /**
     * Adds the status of a hidden format as a hidden element to the entry form.
     *
     * The value is only what the form posts; the stored status comes from the format
     * (see field::clean_submitted_value()).
     *
     * @param MoodleQuickForm $mform entry form
     * @param stdClass|null $entry the entry
     * @param array $options ['status' => the status the format saves]
     */
    public function display_hidden(&$mform, $entry, array $options = []): void {
        $fieldname = "field_{$this->field->id()}_" . ($entry->id ?? 0);
        $mform->addElement('hidden', $fieldname, (int) ($options['status'] ?? field::STATUS_DRAFT));
        $mform->setType($fieldname, PARAM_INT);
    }

    /**
     * Read-only status shown in the edit form when the status can no longer be changed.
     *
     * @param stdClass $entry The entry.
     * @return string
     */
    protected function display_locked($entry): string {
        global $OUTPUT; // phpcs:ignore moodle.PHP.ForbiddenGlobalUse.BadGlobal
        $status = html_writer::span(
            $OUTPUT->pix_icon('i/lock', '') . // phpcs:ignore moodle.PHP.ForbiddenGlobalUse.BadGlobal
            s($this->display_browse($entry)),
            'datalynxfield_status-locked badge bg-success text-white p-2'
        );
        $desc = html_writer::tag('small', get_string('statuslockeddesc', 'datalynx'), ['class' => 'd-block text-muted mt-1']);
        return html_writer::div($status . $desc, 'datalynxfield_status-readonly');
    }

    /**
     * Creates menu items for submission status
     *
     * @param bool $shownotset if STATUS_NOT_SET should be included in the menu (default
     *        false)
     * @return array (int) statusid => (string) label
     */
    private function menu_status($shownotset = false): array {
        if ($shownotset) {
            return [
                    field::STATUS_NOT_SET => get_string('statusnotcreated', 'datalynx'),
                    field::STATUS_DRAFT => get_string('statusdraft', 'datalynx'),
                    field::STATUS_FINAL_SUBMISSION => get_string(
                        'statusfinalsubmission',
                        'datalynx'
                    ),
            ];
        } else {
            return [field::STATUS_NOT_SET => get_string('choosedots'),
                    field::STATUS_DRAFT => get_string('statusdraft', 'datalynx'),
                    field::STATUS_FINAL_SUBMISSION => get_string(
                        'statusfinalsubmission',
                        'datalynx'
                    ),
            ];
        }
    }

    /**
     * Returns an HTML representation of the value of the internal status field of an entry
     *
     * @param datalynx_entry $entry an entry
     * @param array $params unused
     * @return string|null HTML representation
     */
    protected function display_browse($entry, $params = []): ?string {
        $menu = $this->menu_status(true);
        if (isset($entry) && isset($entry->status)) {
            // A value that is not a status (none is set by datalynx) shows as nothing, not as a warning.
            return $menu[(int) $entry->status] ?? '';
        } else {
            return $menu[field::STATUS_NOT_SET];
        }
    }

    /**
     *
     * @param MoodleQuickForm $mform
     * @param int $i
     * @param string $value
     * @return array
     */
    public function render_search_mode(MoodleQuickForm &$mform, int $i = 0, string $value = ''): array {
        $fieldid = $this->field->id();
        $fieldname = "f_{$i}_$fieldid";

        $statusmenu = ['' => get_string('choosedots'),
                -1 => get_string('statusnotcreated', 'datalynx'),
                field::STATUS_DRAFT => get_string('statusdraft', 'datalynx'),
                field::STATUS_FINAL_SUBMISSION => get_string(
                    'statusfinalsubmission',
                    'datalynx'
                )];

        $select = &$mform->createElement('select', $fieldname, null, $statusmenu, '');
        $select->setValue(($value === '' || $value === null) ? '' : $value);

        $mform->disabledIf($fieldname, "searchoperator$i", 'eq', '');
        return [[$select,
        ], null,
        ];
    }

    /**
     * Returns information about supported field patterns
     *
     * @return array (string) pattern => array((boolean) supported, (string) pattern category)
     */
    protected function patterns(): array {
        $cat = get_string('actions', 'datalynx');

        $patterns = [];
        $patterns["##status##"] = [true, $cat];
        $patterns["##status:draft##"] = [true, $cat];
        $patterns["##status:final##"] = [true, $cat];
        foreach (format_manager::get_formats_for_instance($this->field->dlx()->id(), 'status') as $format) {
            $patterns["##status:{$format->get_name()}##"] = [true, $cat];
        }

        return $patterns;
    }

    /**
     * The status is searched by one status.
     *
     * @return string
     */
    public function get_customfilter_control(): string {
        return 'status';
    }

    /**
     * The statuses, as the search form offers them.
     *
     * @return array
     */
    public function get_customfilter_options(): array {
        return [
            -1 => get_string('statusnotcreated', 'datalynx'),
            field::STATUS_DRAFT => get_string('statusdraft', 'datalynx'),
            field::STATUS_FINAL_SUBMISSION => get_string('statusfinalsubmission', 'datalynx'),
        ];
    }

    /**
     * Draft or final submission, as the switch of the entry form.
     *
     * @param stdClass $entry
     * @param array $options
     * @return array|null
     */
    public function get_edit_control(stdClass $entry, array $options): ?array {
        $final = (int) ($entry->status ?? field::STATUS_NOT_SET) === field::STATUS_FINAL_SUBMISSION;

        return $this->edit_control('toggle', ['' => $final ? field::STATUS_FINAL_SUBMISSION : field::STATUS_DRAFT], $options, [
            'choices' => self::edit_choices([
                field::STATUS_DRAFT => get_string('statuslabeloff', 'datalynx'),
                field::STATUS_FINAL_SUBMISSION => get_string('statuslabelon', 'datalynx'),
            ]),
            'description' => get_string('statustoggledesc', 'datalynx'),
        ]);
    }
}
