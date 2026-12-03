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
 * @package datalynxfield_textarea
 * @subpackage textarea
 * @copyright 2014 Ivan Šakić
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace datalynxfield_textarea;

use mod_datalynx\local\field\datalynxfield_renderer;
use MoodleQuickForm;
use stdClass;

/**
 * Class datalynxfield_textarea_renderer Renderer for textarea field type
 */
class renderer extends datalynxfield_renderer {
    /**
     * Render the field in edit mode.
     *
     * @param MoodleQuickForm $mform
     * @param stdClass $entry
     * @param array $options
     */
    public function render_edit_mode(MoodleQuickForm &$mform, stdClass $entry, array $options): void {
        $field = $this->field;
        $fieldid = $field->id();
        $entryid = $entry->id;
        $fieldname = "field_{$fieldid}_{$entryid}";

        $attr = [];
        $attr['cols'] = !$field->get('param2') ? 40 : $field->get('param2');
        $attr['rows'] = !$field->get('param3') ? 20 : $field->get('param3');

        $data = new stdClass();
        $data->$fieldname = isset($entry->{"c{$fieldid}_content"}) ? $entry->{"c{$fieldid}_content"} : '';
        $required = !empty($options['required']);

        $mform->addElement('textarea', $fieldname, null, $attr);
        $mform->setDefault($fieldname, $data->$fieldname);
        if ($required) {
            $mform->addRule($fieldname, null, 'required', null, 'client');
        }
    }

    /**
     * Render the field in display mode.
     *
     * @param stdClass $entry
     * @param array $options
     * @return string
     */
    public function render_display_mode(stdClass $entry, array $options): string {
        $field = $this->field;
        $fieldid = $field->id();

        if (isset($entry->{"c{$fieldid}_content"})) {
            $text = $entry->{"c{$fieldid}_content"};
            $text = str_replace("\r", "", $text); // Remove carriage returns, bug#887.
            $format = isset($entry->{"c{$fieldid}_content1"}) ? $entry->{"c{$fieldid}_content1"} : FORMAT_PLAIN;

            $textoptions = new stdClass();
            $textoptions->para = false;
            $str = format_text($text, $format, $textoptions);

            $fieldformat = $options['field_format'] ?? null;
            if ($fieldformat) {
                $maxlength = $fieldformat->get_setting('maxlength');
                if (!empty($maxlength) && \core_text::strlen(strip_tags($str)) > $maxlength) {
                    // Cut the text, not the markup: a cut inside a tag would open an attribute.
                    $str = shorten_text($str, (int) $maxlength, true, '...');
                }
            }

            return $str;
        } else {
            return '';
        }
    }

    /**
     * Render the field in search mode.
     *
     * @param MoodleQuickForm $mform
     * @param int $i
     * @param string $value
     * @return array
     */
    public function render_search_mode(MoodleQuickForm &$mform, int $i = 0, string $value = ''): array {
        $fieldid = $this->field->id();
        $fieldname = "f_{$i}_$fieldid";

        $arr = [];
        $arr[] = &$mform->createElement('text', $fieldname, null, ['size' => '32']);
        $mform->setType($fieldname, PARAM_NOTAGS);
        $mform->setDefault($fieldname, $value);
        $mform->disabledIf($fieldname, "searchoperator$i", 'eq', '');

        return [$arr, null];
    }

    /**
     * Validate the field input.
     *
     * @param int $entryid
     * @param array $tags
     * @param stdClass $formdata
     * @return array
     */
    public function validate($entryid, $tags, $formdata): array {
        $fieldid = $this->field->id();

        $formfieldname = "field_{$fieldid}_{$entryid}";

        $errors = [];
        // Whether a value is required is checked by the entry submission service.
        if (isset($formdata->$formfieldname) && trim((string) $formdata->$formfieldname) !== '') {
            $error = $this->validate_word_count((string) $formdata->$formfieldname);
            if ($error !== null) {
                $errors[$formfieldname] = $error;
            }
        }

        return $errors;
    }

    /**
     * Check the configured minimum (param8) and maximum (param7) number of words.
     *
     * An empty text is left to the required check, so an optional field may stay empty
     * even when a minimum is set.
     *
     * @param string $text The submitted text.
     * @return string|null Error message, or null when the text is within the limits.
     */
    public function validate_word_count(string $text): ?string {
        $max = (int) $this->field->get('param7');
        $min = (int) $this->field->get('param8');
        if ((!$max && !$min) || trim($text) === '') {
            return null;
        }

        $count = count_words($text, FORMAT_PLAIN);
        $a = (object) ['count' => $count, 'max' => $max, 'min' => $min];
        if ($max && $count > $max) {
            return get_string('wordcountmaxerror', 'datalynxfield_textarea', $a);
        }
        if ($min && $count < $min) {
            return get_string('wordcountminerror', 'datalynxfield_textarea', $a);
        }
        return null;
    }

    /**
     * Several lines of text.
     *
     * @param stdClass $entry
     * @param array $options
     * @return array|null
     */
    public function get_edit_control(stdClass $entry, array $options): ?array {
        return $this->edit_control('textarea', ['' => $entry->{"c{$this->field->id()}_content"} ?? ''], $options);
    }
}
