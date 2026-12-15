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

        $max = (int) $field->get('param9');
        $min = (int) $field->get('param10');
        $counter = $max > 0 || $min > 0;
        if ($counter) {
            $attr['aria-describedby'] = "{$fieldname}_charinfo {$fieldname}_charcount";
            $attr['data-charcount-max'] = max(0, $max);
            $attr['data-charcount-min'] = max(0, $min);
        }

        $mform->addElement('textarea', $fieldname, null, $attr);
        $mform->setDefault($fieldname, $data->$fieldname);
        if ($required) {
            $mform->addRule($fieldname, null, 'required', null, 'client');
        }
        if ($counter) {
            $this->add_char_counter($mform, $fieldname, max(0, $min), max(0, $max), (string) $data->$fieldname);
        }
    }

    /**
     * Adds the character counter below the textarea (GOV.UK "Character count" pattern).
     *
     * The limit is announced with the field (screen-reader-only text, aria-describedby). The visible
     * counter updates while typing; screen readers hear the state in a polite live region after a
     * pause in typing. Text may go beyond the limit (no maxlength), so pasted text is never cut off;
     * the limit is enforced on save ({@see self::validate_char_count()}).
     *
     * @param MoodleQuickForm $mform
     * @param string $fieldname
     * @param int $min minimum characters, 0 for none
     * @param int $max maximum characters, 0 for none
     * @param string $text the current text, for the counter without JavaScript
     */
    private function add_char_counter(MoodleQuickForm &$mform, string $fieldname, int $min, int $max, string $text): void {
        global $PAGE; // phpcs:ignore moodle.PHP.ForbiddenGlobalUse.BadGlobal
        $component = 'datalynxfield_textarea';
        $a = (object) ['min' => self::format_count($min), 'max' => self::format_count($max)];
        if ($max && $min) {
            $info = get_string('charcountinfoboth', $component, $a);
        } else if ($max) {
            $info = get_string('charcountinfomax', $component, $a);
        } else {
            $info = get_string('charcountinfomin', $component, $a);
        }
        // Templates for the counter; the module fills in {remaining}, {over} and {count}.
        $templates = [
            'remaining' => get_string('charcountremaining', $component, (object) ['remaining' => '{remaining}', 'max' => $a->max]),
            'toomany' => get_string('charcounttoomany', $component, (object) ['over' => '{over}', 'max' => $a->max]),
            'toomanyone' => get_string('charcounttoomanyone', $component, (object) ['max' => $a->max]),
            'count' => get_string('charcountcount', $component, (object) ['count' => '{count}', 'min' => $a->min]),
        ];
        $state = self::char_counter_state(self::count_characters($text), $min, $max);
        $message = str_replace(['{remaining}', '{over}', '{count}'], array_map([self::class, 'format_count'], [
            $state['remaining'], $state['over'], $state['count'],
        ]), $templates[$state['template']]);

        $hidden = 'sr-only visually-hidden';
        $countclass = 'form-text datalynxfield_textarea-charcount' . ($state['invalid'] ? ' text-danger' : '');
        $html = \html_writer::span($info, $hidden, ['id' => "{$fieldname}_charinfo"])
            . \html_writer::div(s($message), $countclass, ['id' => "{$fieldname}_charcount", 'aria-hidden' => 'true'])
            . \html_writer::div('', $hidden, ['id' => "{$fieldname}_charstatus", 'aria-live' => 'polite']);
        $mform->addElement('html', $html);
        $config = [
            'id' => "id_{$fieldname}",
            'templates' => $templates,
            'thousandssep' => get_string('thousandssep', 'langconfig'),
        ];
        // phpcs:ignore moodle.PHP.ForbiddenGlobalUse.BadGlobal
        $PAGE->requires->js_call_amd('mod_datalynx/textarea_charcount', 'init', [$config]);
    }

    /**
     * What the counter shows for a number of characters.
     *
     * @param int $count
     * @param int $min
     * @param int $max
     * @return array template (remaining|toomany|toomanyone|count), count, remaining, over, invalid
     */
    public static function char_counter_state(int $count, int $min, int $max): array {
        $over = $max ? max(0, $count - $max) : 0;
        if ($over === 1) {
            $template = 'toomanyone';
        } else if ($over > 1) {
            $template = 'toomany';
        } else {
            $template = $max ? 'remaining' : 'count';
        }
        return [
            'template' => $template,
            'count' => $count,
            'remaining' => $max ? max(0, $max - $count) : 0,
            'over' => $over,
            'invalid' => $over > 0 || ($min && $count > 0 && $count < $min),
        ];
    }

    /**
     * A count with the thousands separator of the current language, e.g. 2.000 or 2,000.
     *
     * @param int $count
     * @return string
     */
    public static function format_count(int $count): string {
        return number_format($count, 0, '', get_string('thousandssep', 'langconfig'));
    }

    /**
     * The number of characters of a text, as the counter in the browser counts them.
     *
     * Every Unicode character counts once, spaces too; a line break counts once, whether it is
     * posted as \r\n or \n; leading and trailing white space (as PHP's trim()) does not count.
     *
     * @param string $text
     * @return int
     */
    public static function count_characters(string $text): int {
        $text = trim(str_replace(["\r\n", "\r"], "\n", $text));
        return \core_text::strlen($text);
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
            $error = $this->validate_word_count((string) $formdata->$formfieldname)
                ?? $this->validate_char_count((string) $formdata->$formfieldname);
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
     * Check the configured minimum (param10) and maximum (param9) number of characters.
     *
     * Counted as {@see self::count_characters()}. An empty text is left to the required check.
     *
     * @param string $text The submitted text.
     * @return string|null Error message, or null when the text is within the limits.
     */
    public function validate_char_count(string $text): ?string {
        $max = (int) $this->field->get('param9');
        $min = (int) $this->field->get('param10');
        if (($max <= 0 && $min <= 0) || trim($text) === '') {
            return null;
        }

        $count = self::count_characters($text);
        $a = (object) ['count' => self::format_count($count), 'max' => self::format_count(max(0, $max)),
            'min' => self::format_count(max(0, $min))];
        if ($max > 0 && $count > $max) {
            return get_string('charcountmaxerror', 'datalynxfield_textarea', $a);
        }
        if ($min > 0 && $count < $min) {
            return get_string('charcountminerror', 'datalynxfield_textarea', $a);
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
