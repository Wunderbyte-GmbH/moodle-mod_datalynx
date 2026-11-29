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

namespace mod_datalynx\local\filter;

use mod_datalynx\local\date_input;
use mod_datalynx\local\serialized;
use mod_datalynx\local\view\base;
use stdClass;

/**
 * The controls of a custom filter and the values they send: one contract for every client.
 *
 * The custom filter form of the web (datalynx_customfilter_frontend_form) and the one of the
 * Moodle App (templates/mobile/view_page) are both built from describe() and both send their
 * inputs under the same names; values() reads them for customfilter_search::criteria()
 * (mod_datalynx#270). The two forms differ only in how the controls look.
 *
 * Inputs, all prefixed with PREFIX in a form:
 * - search: the full-text search; userid: author user ids
 * - {key}: the value of a text, select, multiselect, approve, status or presence control
 * - {key}_from, {key}_to: the bounds of a range or daterange control
 * - {key}_mode: 'any' or 'all' options of a multiselect control
 * - {key}_from, {key}_to, {key}_radius: the addresses and the radius of a route control
 * - {key}_date, {key}_minute, {key}_tolerance: the day, time of day and tolerance of a schedule
 *   control
 *
 * A route or schedule control (composite searches) stands for the field's own search elements
 * on the web, where they stay; the app sends the inputs above, which the field turns into its
 * search value (datalynxfield_base::customfilter_value()).
 * - sort, sortdir: the sort field and 0 ascending / 1 descending
 *
 * A list may arrive as an array or as "a,b"; a day as a timestamp of its start or as YYYY-MM-DD.
 * {key} is the field id, for an internal field its name (approve, status, timecreated,
 * timemodified).
 *
 * @package    mod_datalynx
 * @copyright  2026 Wunderbyte GmbH
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class customfilter_controls {
    /** @var string The prefix of the inputs in a form. */
    const PREFIX = 'cf_';

    /** @var string[] The controls of composite searches, which the field describes and reads itself. */
    const COMPOSITE = ['route', 'schedule'];

    /**
     * @var string[] The controls the view's filter fixes when it has a criterion on their field: a
     * choice, which the filter has already made. Other controls (a text, a range, a date, a route or
     * a schedule) stay open and narrow the filter's criterion on the same field further.
     */
    const LOCKABLE = ['select', 'multiselect', 'approve', 'status'];

    /**
     * The controls the view's filter fixes (mod_datalynx#345): key => the fixed value, as text.
     *
     * A custom filter only narrows the filter of the view (base::set_filter()). Where that filter
     * already chooses for a field the custom filter offers as a choice, the custom filter shows the
     * choice as fixed and ignores what is sent for it (customfilter_search::criteria()). The same
     * holds for the full-text search, when the view's filter has a search text, and for the author
     * search, when it has a criterion on the author.
     *
     * @param customfilter_search $search
     * @param base|null $view null: the whole instance
     * @param datalynx_filter|null $base the filter the view shows without the custom filter
     * @return array key => text
     */
    public static function locked(customfilter_search $search, ?base $view, ?datalynx_filter $base): array {
        if (!$base) {
            return [];
        }
        $customfilter = $search->get_customfilter();
        $criteria = serialized::to_array($base->customsearch);
        $locked = [];

        if (!empty($customfilter->fulltextsearch) && trim((string) $base->search) !== '') {
            $locked['search'] = '"' . trim((string) $base->search) . '"';
        }
        if (!empty($customfilter->authorsearch) && !empty($criteria['userid'])) {
            $authors = $search->get_authors();
            $locked['userid'] = self::describe_criteria($criteria['userid'], null, $authors);
        }
        foreach ($search->get_fields($view) as $fieldid => $field) {
            $key = (string) $fieldid;
            $renderer = $field->renderer();
            if (empty($criteria[$key]) || !in_array($renderer->get_customfilter_control(), self::LOCKABLE, true)) {
                continue;
            }
            $options = array_map(
                fn($label) => format_string((string) $label, true, ['context' => $search->get_context()]),
                $renderer->get_customfilter_options()
            );
            $locked[$key] = self::describe_criteria($criteria[$key], $field, $options);
        }

        return $locked;
    }

    /**
     * The criteria of one field as text: the labels of the chosen values, AND criteria joined
     * with "and", OR criteria with "or".
     *
     * @param array $searchfield ['AND' => criteria, 'OR' => criteria]
     * @param object|null $field the field, to describe a criterion that names no choice
     * @param array $labels value => label
     * @return string
     */
    private static function describe_criteria(array $searchfield, ?object $field, array $labels): string {
        global $USER;

        $parts = [];
        $joiners = ['AND' => get_string('customfilterfixedand', 'datalynx'), 'OR' => get_string('customfilterfixedor', 'datalynx')];
        foreach ($joiners as $andor => $joiner) {
            $texts = [];
            foreach ((array) ($searchfield[$andor] ?? []) as $criterion) {
                if (!is_array($criterion) || count($criterion) < 3) {
                    continue;
                }
                [$not, $operator, $value] = array_values($criterion);
                if ($operator === 'ME') {
                    $text = fullname($USER);
                } else {
                    $names = [];
                    foreach ((array) $value as $item) {
                        $names[] = is_scalar($item) && array_key_exists((string) $item, $labels)
                            ? $labels[(string) $item] : null;
                    }
                    if ($names && !in_array(null, $names, true)) {
                        $text = implode(', ', $names);
                    } else {
                        $text = trim((string) ($field ? $field->format_search_value($criterion) : ''));
                    }
                }
                if ($text === '') {
                    continue;
                }
                $texts[] = $not ? get_string('customfilternot', 'datalynx', $text) : $text;
            }
            if ($texts) {
                $parts[] = implode(' ' . $joiner . ' ', $texts);
            }
        }

        return implode(' ' . get_string('customfilterfixedand', 'datalynx') . ' ', $parts);
    }

    /**
     * The controls of the filter in a view, with the values entered so far.
     *
     * A field whose search no control can express (control 'unsupported', e.g. the route search
     * of an itinerary) is listed with that control; the web shows its own search elements for it,
     * the app sends the user to the web.
     *
     * @param customfilter_search $search
     * @param base|null $view null: the whole instance
     * A control the view's filter fixes (locked()) is described with locked => true and its fixed
     * value as text (fixed); its inputs are not read.
     *
     * @param array $inputs input name without the prefix => value
     * @param array $locked key => fixed value, see locked()
     * @return array ['controls' => [...], 'unsupported' => field names, 'sortfields' => [...], 'sort' => …,
     *               'sortdir' => …]
     */
    public static function describe(customfilter_search $search, ?base $view, array $inputs, array $locked = []): array {
        $customfilter = $search->get_customfilter();
        $context = $search->get_context();
        $controls = [];
        $unsupported = [];

        if (!empty($customfilter->fulltextsearch)) {
            $controls[] = self::control('search', 'text', get_string('search'), [], $inputs);
        }
        if (!empty($customfilter->authorsearch)) {
            $label = get_string('authorsearch', 'datalynx');
            $controls[] = self::control('userid', 'select', $label, $search->get_authors(), $inputs);
        }
        foreach ($search->get_fields($view) as $fieldid => $field) {
            $renderer = $field->renderer();
            $control = $renderer->get_customfilter_control();
            $name = format_string($field->name(), true, ['context' => $context]);
            if ($control === 'unsupported') {
                $unsupported[] = $name;
            }
            $described = self::control((string) $fieldid, $control, $name, $renderer->get_customfilter_options(), $inputs);
            if (in_array($control, self::COMPOSITE, true)) {
                $described += $field->customfilter_describe($inputs, (string) $fieldid);
            }
            $controls[] = $described;
        }

        $sortfields = [];
        foreach ($search->get_sort_fields($view) as $fieldid => $name) {
            $sortfields[] = ['value' => (string) $fieldid, 'label' => format_string($name, true, ['context' => $context])];
        }

        foreach ($controls as &$control) {
            $control['locked'] = array_key_exists($control['key'], $locked);
            $control['fixed'] = $control['locked'] ? (string) $locked[$control['key']] : '';
        }
        unset($control);
        // A fixed field needs no other way to search it.
        $unsupported = array_values(array_filter($unsupported, function (string $name) use ($controls): bool {
            foreach ($controls as $control) {
                if ($control['name'] === $name && $control['locked']) {
                    return false;
                }
            }
            return true;
        }));

        return [
            'controls' => $controls,
            'unsupported' => $unsupported,
            'sortfields' => $sortfields,
            'sort' => self::scalar($inputs['sort'] ?? ''),
            'sortdir' => self::scalar($inputs['sortdir'] ?? '') === '1' ? '1' : '0',
        ];
    }

    /**
     * The values the inputs stand for, in the shape customfilter_search::criteria() takes.
     *
     * @param customfilter_search $search
     * @param base|null $view null: the whole instance
     * @param array $inputs input name without the prefix => value
     * @param stdClass|null $formdata the submitted web form, for the search elements of a field
     *                                no control can express (read by the field's parse_search())
     * @return array
     */
    public static function values(customfilter_search $search, ?base $view, array $inputs, ?stdClass $formdata = null): array {
        $customfilter = $search->get_customfilter();
        $values = [];
        if (!empty($customfilter->fulltextsearch)) {
            $values['search'] = self::scalar($inputs['search'] ?? '');
        }
        if (!empty($customfilter->authorsearch)) {
            $values['userid'] = self::split($inputs['userid'] ?? '');
        }
        foreach ($search->get_fields($view) as $fieldid => $field) {
            $key = (string) $fieldid;
            $value = match ($field->renderer()->get_customfilter_control()) {
                'text', 'presence', 'approve', 'status' => self::scalar($inputs[$key] ?? ''),
                'range' => ['from' => self::scalar($inputs["{$key}_from"] ?? ''), 'to' => self::scalar($inputs["{$key}_to"] ?? '')],
                'daterange' => [
                    'from' => date_input::to_day($inputs["{$key}_from"] ?? ''),
                    'to' => date_input::to_day($inputs["{$key}_to"] ?? '', true),
                ],
                'select' => self::split($inputs[$key] ?? ''),
                'multiselect' => [
                    'ids' => self::split($inputs[$key] ?? ''),
                    'mode' => self::scalar($inputs["{$key}_mode"] ?? '') === 'all' ? 'all' : 'any',
                ],
                // The web posts the field's own elements, the app the control's inputs.
                'route', 'schedule' => $formdata
                    ? self::composite_value($field, $key, $formdata)
                    : $field->customfilter_value($inputs, $key),
                default => $formdata ? self::composite_value($field, $key, $formdata) : null,
            };
            if ($value !== null) {
                $values[$key] = $value;
            }
        }
        $values['sort'] = [
            'field' => self::scalar($inputs['sort'] ?? ''),
            'dir' => self::scalar($inputs['sortdir'] ?? '') === '1' ? 1 : 0,
        ];

        return $values;
    }

    /**
     * The inputs of a submitted form: its PREFIX values, without the prefix.
     *
     * @param array|stdClass $data
     * @return array
     */
    public static function inputs_from($data): array {
        $inputs = [];
        foreach ((array) $data as $name => $value) {
            if (is_string($name) && str_starts_with($name, self::PREFIX)) {
                $inputs[substr($name, strlen(self::PREFIX))] = $value;
            }
        }

        return $inputs;
    }

    /**
     * The value of a field that keeps its own search elements, f_{i}_{fieldid}..., on the web.
     *
     * @param object $field
     * @param string $key
     * @param stdClass $formdata
     * @return mixed null when the form holds none
     */
    private static function composite_value(object $field, string $key, stdClass $formdata) {
        if (!$field->has_composite_search()) {
            return null;
        }
        $pattern = '/^f_(\d+)_' . preg_quote($key, '/') . '(?:$|_)/';
        foreach (array_keys(get_object_vars($formdata)) as $name) {
            if (preg_match($pattern, $name, $matches)) {
                return $field->parse_search($formdata, (int) $matches[1]) ?: null;
            }
        }

        return null;
    }

    /**
     * One control.
     *
     * @param string $key
     * @param string $control
     * @param string $name
     * @param array $options value => label
     * @param array $inputs
     * @return array
     */
    private static function control(string $key, string $control, string $name, array $options, array $inputs): array {
        $selected = self::split($inputs[$key] ?? '');
        $choices = [];
        foreach ($options as $value => $label) {
            $choices[] = [
                'value' => (string) $value,
                'label' => (string) $label,
                'selected' => in_array((string) $value, $selected, true),
            ];
        }

        return [
            'key' => $key,
            'control' => $control,
            'name' => $name,
            'options' => $choices,
            'selected' => $selected,
            'value' => self::scalar($inputs[$key] ?? ''),
            'from' => self::day_or_text($inputs["{$key}_from"] ?? '', $control),
            'to' => self::day_or_text($inputs["{$key}_to"] ?? '', $control),
            'mode' => self::scalar($inputs["{$key}_mode"] ?? '') === 'all' ? 'all' : 'any',
        ];
    }

    /**
     * A single value as text; lists are no single value.
     *
     * @param mixed $value
     * @return string
     */
    private static function scalar($value): string {
        return is_scalar($value) ? trim((string) $value) : '';
    }

    /**
     * A list, sent as an array or as "a,b,c".
     *
     * @param mixed $value
     * @return string[]
     */
    private static function split($value): array {
        $items = is_array($value) ? $value : (is_scalar($value) ? explode(',', (string) $value) : []);
        $items = array_map(fn($item) => is_scalar($item) ? trim((string) $item) : '', $items);

        return array_values(array_filter($items, fn(string $item) => $item !== ''));
    }

    /**
     * A bound as a form shows it again: a day as YYYY-MM-DD, other bounds as entered.
     *
     * @param mixed $value
     * @param string $control
     * @return string
     */
    private static function day_or_text($value, string $control): string {
        if ($control !== 'daterange') {
            return self::scalar($value);
        }
        return date_input::to_string(date_input::to_day($value));
    }
}
