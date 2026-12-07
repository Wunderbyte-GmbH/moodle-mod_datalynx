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
 * @package datalynxfield_time
 * @subpackage time
 * @copyright 2013 onwards edulabs.org and associated programmers
 * @copyright based on the work  by 2011 Itamar Tzadok
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace datalynxfield_time;

use mod_datalynx\local\field\datalynxfield_base;
use mod_datalynx\local\rule\match_compiler;
use stdClass;
use IntlDateFormatter;

/**
 * Time field class.
 */
class field extends datalynxfield_base {
    /** @var int Input style: Moodle's date selector with "Enable" (param5 empty or 0). */
    public const INPUT_SELECTOR = 0;

    /** @var int Input style: day, month and year menus that start empty (param5 = 1, formerly "Masked"). */
    public const INPUT_DROPDOWNS = 1;

    /** @var int Input style: the browser's date field, empty until a date is entered (param5 = 2). */
    public const INPUT_BROWSER = 2;

    /**
     * The date of the entry.
     *
     * @param int $entryid
     * @return int|null
     */
    public function get_moment(int $entryid): ?int {
        global $DB;
        $content = $DB->get_field(
            'datalynx_contents',
            'content',
            ['fieldid' => $this->field->id, 'entryid' => $entryid],
            IGNORE_MULTIPLE
        );
        return is_numeric($content) && (int) $content > 0 ? (int) $content : null;
    }

    /**
     * A timestamp; the masked selectors post their parts instead, the browser date field a date
     * (YYYY-MM-DD) or a date and time (YYYY-MM-DDTHH:MM).
     *
     * @param array $options
     * @return array
     */
    public function get_input_contract(array $options = []): array {
        if ($this->browserinput) {
            return ['' => PARAM_RAW_TRIMMED];
        }
        if ($this->masked) {
            $parts = array_fill_keys(['day', 'month', 'year', 'hour', 'minute', 'enabled'], PARAM_INT);
            return ['' => ['fields' => $parts]];
        }
        return ['' => PARAM_INT];
    }

    /**
     * The date selectors post a timestamp, 0 for none; the masked selectors post their parts, 0 for
     * a part not chosen; the browser date field posts a date, '' for none.
     *
     * @param string $name
     * @param stdClass $data
     * @return bool
     */
    public function is_submitted_value_empty(string $name, stdClass $data): bool {
        $value = $data->$name ?? null;
        if (is_array($value)) {
            return empty($value['day']) && empty($value['month']) && empty($value['year']);
        }
        if (is_string($value) && !is_numeric($value)) {
            // The browser date field; a value that is no date is reported by the renderer's validation.
            return trim($value) === '';
        }
        return (int) $value === 0;
    }

    /**
     * No date: earlier versions stored 0 for a date left empty.
     *
     * @return string[]
     */
    public static function get_empty_contents(): array {
        return ['', '0'];
    }

    /** @var string Field type */
    public $type = 'time';

    /** @var bool Date only */
    public $dateonly;

    /** @var bool Masked: day, month and year menus ({@see self::INPUT_DROPDOWNS}) */
    public $masked;

    /** @var bool The browser's date field ({@see self::INPUT_BROWSER}) */
    public $browserinput;

    /** @var int Start year */
    public $startyear;

    /** @var int Stop year */
    public $stopyear;

    /** @var string Display format */
    public $displayformat;

    /**
     * Can this field be used in fieldgroups?
     * @var bool
     */
    protected $forfieldgroup = true;

    /**
     * Constructor.
     *
     * @param int|object $dlx Datalynx ID or object
     * @param int|object $field Field ID or object
     */
    public function __construct($dlx = 0, $field = 0) {
        parent::__construct($dlx, $field);
        $this->dateonly = $this->field->param1;
        $this->masked = (int) $this->field->param5 === self::INPUT_DROPDOWNS;
        $this->browserinput = (int) $this->field->param5 === self::INPUT_BROWSER;
        $this->startyear = $this->field->param2;
        $this->stopyear = $this->field->param3;
        $this->displayformat = $this->field->param4;
    }

    /**
     * Get the content names of the field.
     *
     * @return array
     */
    protected function content_names(): array {
        return ['', 'year', 'month', 'day', 'hour', 'minute', 'enabled'];
    }

    /**
     * Format the field content.
     *
     * @param stdClass $entry
     * @param ?array $values
     * @return array
     */
    protected function format_content(stdClass $entry, ?array $values = null): array {
        $fieldid = $this->field->id;
        $oldcontents = [];
        $contents = [];
        // Old contents.
        if (isset($entry->{"c{$fieldid}_content"})) {
            $oldcontents[] = $entry->{"c{$fieldid}_content"};
        }

        // New contents.
        $timestamp = null;
        if (!empty($values)) {
            if (count($values) === 1) {
                $values = reset($values);
            }

            if (is_string($values) && !is_numeric($values)) {
                // The browser date field: a date or date and time, '' for none.
                $timestamp = self::parse_input_value($values);
            } else if (!is_array($values)) {
                // Assuming timestamp is passed (e.g. in import).
                $timestamp = $values;
            } else {
                // Assuming any of year, month, day, hour, minute is passed.
                $enabled = $year = $month = $day = $hour = $minute = 0;
                foreach ($values as $name => $val) {
                    if (!empty($name)) {
                        // The time unit.
                        ${$name} = $val;
                    }
                }
                if ($enabled) {
                    if ($year || $month || $day || $hour || $minute) {
                        $timestamp = make_timestamp($year, $month, $day, $hour, $minute, 0);
                    }
                }
            }
        }

        // We consider 0 a valid input to be stored.
        $contents[] = $timestamp;

        return [$contents, $oldcontents];
    }

    /**
     * The timestamp of a value of the browser date field, in the user's timezone.
     *
     * @param string $value YYYY-MM-DD or YYYY-MM-DDTHH:MM (seconds are ignored)
     * @return int|null null for an empty value or one that is no valid date
     */
    public static function parse_input_value(string $value): ?int {
        $value = trim($value);
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[T ](\d{2}):(\d{2})(?::\d{2}(?:\.\d+)?)?)?$/', $value, $m)) {
            return null;
        }
        [$year, $month, $day] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        $hour = isset($m[4]) ? (int) $m[4] : 0;
        $minute = isset($m[5]) ? (int) $m[5] : 0;
        if (!checkdate($month, $day, $year) || $hour > 23 || $minute > 59) {
            return null;
        }
        return make_timestamp($year, $month, $day, $hour, $minute, 0);
    }

    /**
     * A stored timestamp as the value of the browser date field, in the user's timezone.
     *
     * @param mixed $timestamp
     * @param bool $includetime with the time of day (YYYY-MM-DDTHH:MM) or not (YYYY-MM-DD)
     * @return string '' for no value
     */
    public static function format_input_value($timestamp, bool $includetime): string {
        if (!is_numeric($timestamp) || (int) $timestamp <= 0) {
            return '';
        }
        return userdate((int) $timestamp, $includetime ? '%Y-%m-%dT%H:%M' : '%Y-%m-%d', 99, false, false);
    }

    /**
     * Load the script that turns the text inputs of the browser date field into date fields. It is
     * idempotent, so a form with several date fields may load it more than once.
     */
    public function require_browser_input_script(): void {
        global $PAGE;
        $PAGE->requires->js_call_amd('mod_datalynx/dateinput', 'init');
    }

    /**
     * Parse the search parameters.
     *
     * @param stdClass $formdata
     * @param int $i
     * @return array|bool
     */
    public function parse_search($formdata, $i) {
        $time = [];

        if (!empty($formdata->{'f_' . $i . '_' . $this->field->id . '_from'})) {
            $time[0] = $formdata->{'f_' . $i . '_' . $this->field->id . '_from'};
        }

        if (!empty($formdata->{'f_' . $i . '_' . $this->field->id . '_to'})) {
            $time[1] = $formdata->{'f_' . $i . '_' . $this->field->id . '_to'};
        }

        if (!empty($time)) {
            return $time;
        } else {
            return false;
        }
    }

    /**
     * Check if group by is supported.
     *
     * @return bool
     */
    public function supports_group_by(): bool {
        return true;
    }

    /**
     * A time can also be matched within a tolerance of another entry's time.
     *
     * @return string[]
     */
    public function supported_relative_criteria(): array {
        return [match_compiler::OP_SAME, match_compiler::OP_DIFFERENT, match_compiler::OP_WITHIN];
    }

    /**
     * {@inheritDoc}
     *
     * Times are stored as unix timestamps, and the search values of this field type are arrays of
     * [from, to] - get_search_sql() reads $value[0] and $value[1]. A tolerance is therefore
     * expressed as an ordinary range around the other entry's timestamp.
     *
     * @param string $relation
     * @param string $storedvalue
     * @param array $options ['tolerance' => float] in seconds
     * @return array|null
     * @see datalynxfield_base::compile_relative_criterion()
     */
    public function compile_relative_criterion(string $relation, string $storedvalue, array $options = []): ?array {
        if (!in_array($relation, $this->supported_relative_criteria(), true) || !is_numeric(trim($storedvalue))) {
            return null;
        }
        $value = (float) trim($storedvalue);
        if ($value <= 0) {
            // A time field stores nothing (or 0) when the value is disabled; there is nothing to
            // compare against.
            return null;
        }

        if ($relation === match_compiler::OP_WITHIN) {
            $tolerance = (float) ($options['tolerance'] ?? 0);
            if ($tolerance <= 0) {
                return null;
            }
            return ['', 'BETWEEN', $this->tolerance_bounds($value, $tolerance)];
        }

        return [$relation === match_compiler::OP_DIFFERENT ? 'NOT' : '', '=', [$value, 0]];
    }

    /**
     * Returns the sql for selecting entries which match the given criterion for this field
     * Possible criterions: BETWEEN, equal(=), after(>), before(<), IS EMPTY, IS NOT EMPTY
     * {@inheritDoc}
     * @see datalynxfield_base::get_search_sql()
     * @param array $search Search criteria array.
     * @return array SQL fragment, params, and join flag.
     */
    public function get_search_sql(array $search): array {
        global $DB;

        [$not, $operator, $value] = $search;

        if (is_array($value)) {
            // One bound for the operators > and <, two for BETWEEN.
            $from = $value[0] ?? 0;
            $to = $value[1] ?? 0;
        } else {
            $from = 0;
            $to = 0;
        }

        static $i = 0;
        $i++;
        $fieldid = $this->field->id;
        $namefrom = "df_{$fieldid}_{$i}_from";
        $nameto = "df_{$fieldid}_{$i}_to";

        // For all NOT criteria except NOT Empty, look up the entries meeting the positive
        // criterion and exclude those, rather than negating the condition on the joined content
        // table: an entry with no content record for this field cannot satisfy such a condition
        // and would be dropped from a NOT search although it belongs in the result. Same contract
        // as datalynxfield_base::get_search_sql().
        $excludeentries = (($not && $operator !== '') || (!$not && $operator === ''));

        // The exclusion lookup queries datalynx_contents directly, where the column is not aliased.
        $varcharcontent = $excludeentries ? $DB->sql_compare_text('content') : $this->get_sql_compare_text();

        $params = [];
        switch ($operator) {
            case '':
                // Empty: state it positively as "holds a value" and let the exclusion above
                // turn it into "holds none", which also covers entries with no content record.
                [$sql, $params] = $this->get_has_value_sql(!$excludeentries, "df_{$fieldid}_");
                break;
            case '=':
                if ($this->dateonly) {
                    $fromdate = date("Y-m-d", $from);
                    $from = strtotime($fromdate);
                }
                // Fall through.
            case '<':
            case '>':
                $params[$namefrom] = $from;
                $sql = " $varcharcontent $operator :$namefrom ";
                break;
            default:
                $params[$namefrom] = $from;
                $params[$nameto] = $to;
                // Parenthesised as one unit so that an enclosing NOT applies to the whole range.
                $sql = " ($varcharcontent >= :$namefrom AND $varcharcontent < :$nameto) ";
                break;
        } // End switch.

        if (!$excludeentries) {
            return [$sql, $params, true];
        }

        if (!$eids = $this->get_entry_ids_for_content($sql, $params)) {
            // No entry meets the positive criterion, so the NOT criterion matches every entry:
            // contribute no condition and let all entries through.
            return ['', [], false];
        }
        [$notinids, $params] = $DB->get_in_or_equal($eids, SQL_PARAMS_NAMED, "df_{$fieldid}_", false);

        return [" e.id $notinids ", $params, false];
    }

    /**
     * Returns the entry-IDs of all the entries where the content field is empty or there is no content dataset at all
     *
     * @return array
     */
    protected function get_entry_ids_for_empty_content(): array {
        global $DB;

        $params = [];
        $sql = "SELECT id FROM {datalynx_entries} e
                WHERE e.dataid = :dataid AND NOT EXISTS
                  (SELECT id FROM {datalynx_contents} c WHERE fieldid = :fieldid AND c.entryid =  e.id) ";
        $params['dataid'] = $this->field->dataid;
        $params['fieldid'] = $this->id();
        $eids = $DB->get_fieldset_sql($sql, $params);
        $sql = "SELECT entryid FROM {datalynx_contents}
                WHERE fieldid = :fieldid AND content =  '' ";
        $eids = array_merge($eids, $DB->get_fieldset_sql($sql, $params));
        return $eids;
    }

    /**
     *
     * {@inheritDoc}
     * @see datalynxfield_base::prepare_import_content()
     * @param mixed $data Data object to populate.
     * @param array $importsettings Import settings.
     * @param ?array $csvrecord CSV record data.
     * @param ?int $entryid Entry ID.
     * @return bool True on success.
     */
    public function prepare_import_content(&$data, $importsettings, ?array $csvrecord = null, ?int $entryid = null): bool {
        // Import only from csv.
        if ($csvrecord) {
            $fieldid = $this->field->id;
            $fieldname = $this->name();
            $csvname = $importsettings[$fieldname]['name'];
            $timestr = !empty($csvrecord[$csvname]) ? $csvrecord[$csvname] : null;

            if ($timestr) {
                $timestr = html_entity_decode($timestr);
                // Temp fix: German month names.
                $germanmonths = [
                        'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni',
                        'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember',
                ];

                // English month names.
                $englishmonths = [
                        'January', 'February', 'March', 'April', 'May', 'June',
                        'July', 'August', 'September', 'October', 'November', 'December',
                ];
                // It's a timestamp.
                if (
                    ((string) (int) $timestr === $timestr) && ($timestr <= PHP_INT_MAX) &&
                        ($timestr >= ~PHP_INT_MAX)
                ) {
                    $data->{"field_{$fieldid}_{$entryid}"} = $timestr;
                    // It's a valid time string.
                } else {
                    $timestr = str_replace($germanmonths, $englishmonths, $timestr);
                    if ($unixtimestamp = strtotime($timestr)) {
                        $data->{"field_{$fieldid}_{$entryid}"} = $unixtimestamp;
                    } else {
                        $fmt = new IntlDateFormatter(
                            'de_DE',
                            IntlDateFormatter::FULL,
                            IntlDateFormatter::FULL,
                            null,
                            IntlDateFormatter::GREGORIAN
                        );
                        $fmt->setLenient(true);
                        $unixtimestamp = $fmt->parse($timestr);
                        if ($unixtimestamp) {
                            $data->{"field_{$fieldid}_{$entryid}"} = $unixtimestamp;
                        }
                    }
                }
            }
        }
        return true;
    }

    /**
     * Format the search value.
     *
     * @param array $searchparams
     * @return string
     */
    public function format_search_value($searchparams): string {
        [$not, $operator, $value] = $searchparams;
        if (is_array($value)) {
            if (count($value) > 1) {
                $value = '(' . implode(',', $value) . ')';
            } else {
                $value = $value[0];
            }
        }
        return $not . ' ' . $operator . ' ' . $value;
    }

    /**
     *
     * {@inheritDoc}
     * @see datalynxfield_base::get_sql_compare_text()
     * @param string $column Column name.
     * @return string SQL comparison expression.
     */
    public function get_sql_compare_text(string $column = 'content'): string {
        global $DB;
        return $DB->sql_cast_char2int("c{$this->field->id}.$column", true);
    }

    /**
     *
     * {@inheritDoc}
     * @see datalynxfield_base::get_supported_search_operators()
     */
    public function get_supported_search_operators(): array {
        return ['' => get_string('empty', 'datalynx'), '=' => get_string('equal', 'datalynx'),
                '>' => get_string('after', 'datalynx'), '<' => get_string('before', 'datalynx'),
                'BETWEEN' => get_string('between', 'datalynx')];
    }

    /**
     * Also ANY_OF, which the custom filter writes and get_search_sql() reads as a range.
     *
     * @return string[]
     */
    public function get_accepted_search_operators(): array {
        return array_merge(parent::get_accepted_search_operators(), ['ANY_OF']);
    }

    /**
     * Is $value a valid content or do we see an empty input?
     * @param mixed $value Field value to check.
     * @return bool
     */
    public static function is_fieldvalue_empty($value): bool {
        if ($value == 0) {
            return true;
        }
        return false;
    }

    /**
     * Are fields of this field type suitable for use in customfilters?
     * @return bool
     */
    public static function is_customfilterfield(): bool {
        return true;
    }

    /**
     * A custom filter value is a range of timestamps ['from' => int, 'to' => int]; either may be
     * empty (0), both are inclusive. Nothing set, no condition.
     *
     * @param mixed $value
     * @return array
     */
    public function get_customfilter_criteria($value): array {
        $from = is_array($value) ? (int) ($value['from'] ?? 0) : 0;
        $to = is_array($value) ? (int) ($value['to'] ?? 0) : 0;
        if ($from > 0 && $to > 0) {
            // The search takes the range as from <= time < to.
            return [['', 'BETWEEN', [$from, $to + 1]]];
        } else if ($from > 0) {
            return [['', '>', [$from - 1]]];
        } else if ($to > 0) {
            return [['', '<', [$to + 1]]];
        }

        return [];
    }
}
