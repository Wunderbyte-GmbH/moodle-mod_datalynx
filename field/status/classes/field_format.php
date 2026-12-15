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

namespace datalynxfield_status;

/**
 * Field format implementation for status fields.
 *
 * A status format decides how ##status:<format>## works in a form: as the draft/final switch, or as
 * a hidden element that saves the entry as draft or as final submission. A format that can submit
 * finally may require checkboxes, saved in other views, to be checked before the final submission.
 *
 * @package    datalynxfield_status
 * @copyright  2026 David Bogner
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class field_format extends \mod_datalynx\local\field_format\base {
    /** @var string The draft/final switch, as ##status##. */
    const DISPLAY_SWITCH = 'switch';

    /** @var string A plain checkbox with a fixed label: unchecked saves as draft, checked submits finally. */
    const DISPLAY_CHECKBOX = 'checkbox';

    /** @var string Hidden element, the entry is saved as draft. */
    const DISPLAY_DRAFT = 'draft';

    /** @var string Hidden element, the entry is saved as final submission. */
    const DISPLAY_FINAL = 'final';

    /**
     * The display options.
     *
     * @return array display => label
     */
    public static function display_options(): array {
        return [
            self::DISPLAY_SWITCH => get_string('fieldformatdisplayswitch', 'datalynxfield_status'),
            self::DISPLAY_CHECKBOX => get_string('fieldformatdisplaycheckbox', 'datalynxfield_status'),
            self::DISPLAY_DRAFT => get_string('fieldformatdisplaydraft', 'datalynxfield_status'),
            self::DISPLAY_FINAL => get_string('fieldformatdisplayfinal', 'datalynxfield_status'),
        ];
    }

    /**
     * Defines configuration elements on the form.
     *
     * @param \MoodleQuickForm $mform
     */
    public function config_form(\MoodleQuickForm &$mform): void {
        self::define_elements($mform, (int) ($this->record->dataid ?? 0));
    }

    /**
     * Adds the configuration elements of this format to a form.
     *
     * Shared by {@see self::config_form()} and
     * {@see \datalynxfield_status\form\field_format_form::format_definition()}.
     *
     * @param \MoodleQuickForm $mform
     * @param int $dataid the datalynx instance, whose checkbox fields are offered
     * @return void
     */
    public static function define_elements(\MoodleQuickForm &$mform, int $dataid): void {
        $component = 'datalynxfield_status';
        $mform->addElement('select', 'display', get_string('fieldformatdisplay', $component), self::display_options());
        $mform->addHelpButton('display', 'fieldformatdisplay', $component);
        $mform->setDefault('display', self::DISPLAY_SWITCH);

        $mform->addElement('text', 'checkboxlabel', get_string('fieldformatcheckboxlabel', $component), ['size' => 60]);
        $mform->setType('checkboxlabel', PARAM_TEXT);
        $mform->addHelpButton('checkboxlabel', 'fieldformatcheckboxlabel', $component);
        $mform->hideIf('checkboxlabel', 'display', 'neq', self::DISPLAY_CHECKBOX);

        $mform->addElement(
            'autocomplete',
            'requirechecked',
            get_string('fieldformatrequirechecked', $component),
            self::checkbox_fields($dataid),
            ['multiple' => true, 'noselectionstring' => get_string('none')]
        );
        $mform->addHelpButton('requirechecked', 'fieldformatrequirechecked', $component);
        $mform->hideIf('requirechecked', 'display', 'eq', self::DISPLAY_DRAFT);

        $mform->addElement('textarea', 'requiremessage', get_string('fieldformatrequiremessage', $component), [
            'rows' => 3, 'cols' => 60,
        ]);
        $mform->setType('requiremessage', PARAM_TEXT);
        $mform->addHelpButton('requiremessage', 'fieldformatrequiremessage', $component);
        $mform->hideIf('requiremessage', 'display', 'eq', self::DISPLAY_DRAFT);
    }

    /**
     * The checkbox fields of an instance.
     *
     * @param int $dataid
     * @return array field id => name
     */
    public static function checkbox_fields(int $dataid): array {
        global $DB;
        if (!$dataid) {
            return [];
        }
        $fields = $DB->get_records_menu('datalynx_fields', ['dataid' => $dataid, 'type' => 'checkbox'], 'name', 'id, name');
        return array_map(fn($name) => format_string($name, true, ['escape' => false]), $fields);
    }

    /**
     * The formats named draft and final save the status hidden, so ##status:draft## and
     * ##status:final## work without configuring them first.
     *
     * @param string $name
     * @return array
     */
    public function get_default_settings_for_name(string $name): array {
        if ($name === self::DISPLAY_DRAFT || $name === self::DISPLAY_FINAL) {
            return ['display' => $name];
        }
        return [];
    }

    /**
     * How the status shows in a form.
     *
     * @return string one of the DISPLAY_* constants
     */
    public function get_display(): string {
        $display = (string) $this->get_setting('display', self::DISPLAY_SWITCH);
        return array_key_exists($display, self::display_options()) ? $display : self::DISPLAY_SWITCH;
    }

    /**
     * The label of the checkbox display: the configured text (multilang) or "Submit application bindingly".
     *
     * @param \context $context for the configured label
     * @return string HTML-safe text
     */
    public function get_checkbox_label(\context $context): string {
        $label = trim((string) $this->get_setting('checkboxlabel', ''));
        if ($label === '') {
            return s(get_string('statuslabelon', 'datalynx'));
        }
        return format_string($label, true, ['context' => $context]);
    }

    /**
     * The status a form with this format saves, or null when the user chooses it (switch or checkbox).
     *
     * @return int|null
     */
    public function get_saved_status(): ?int {
        return match ($this->get_display()) {
            self::DISPLAY_DRAFT => field::STATUS_DRAFT,
            self::DISPLAY_FINAL => field::STATUS_FINAL_SUBMISSION,
            default => null,
        };
    }

    /**
     * The checkbox fields that must be checked before this format submits an entry finally.
     *
     * Hidden draft formats never submit, so they require nothing.
     *
     * @return int[] field ids
     */
    public function get_required_checkboxes(): array {
        if ($this->get_display() === self::DISPLAY_DRAFT) {
            return [];
        }
        $ids = $this->get_setting('requirechecked', []);
        $ids = is_array($ids) ? $ids : [$ids];
        return array_values(array_unique(array_filter(array_map('intval', $ids))));
    }

    /**
     * The message shown when the final submission is refused because checkboxes are unchecked.
     *
     * @param string[] $labels the labels of the unchecked checkboxes
     * @param \context $context for the configured message (multilang)
     * @return string
     */
    public function get_required_message(array $labels, \context $context): string {
        $message = trim((string) $this->get_setting('requiremessage', ''));
        if ($message !== '') {
            return format_string($message, true, ['context' => $context]);
        }
        return get_string('finalsubmissionblocked', 'datalynxfield_status', implode('; ', $labels));
    }
}
