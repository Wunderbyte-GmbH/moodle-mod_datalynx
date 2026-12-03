<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace mod_datalynx\local\filter;

use html_table;
use html_writer;
use mod_datalynx\form\datalynx_customfilter_frontend_form;
use mod_datalynx\form\datalynx_filter_form;
use mod_datalynx\local\serialized;
use moodle_url;
use stdClass;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Filter manager class
 * @package mod_datalynx
 * @copyright 2013 onwards edulabs.org and associated programmers
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class datalynx_filter_manager {
    /** @var int Sentinel value for a blank (unsaved) filter. */
    const BLANK_FILTER = -1;

    /** @var int Sentinel value routing a customfilter form submission. */
    const USER_FILTER_SET = -2;

    /** @var \mod_datalynx\datalynx The datalynx instance. */
    protected $dlx;

    /** @var array Cached filter objects keyed by filter id. */
    protected $filters;

    /**
     * constructor
     *
     * @param \mod_datalynx\datalynx $dlx The datalynx instance.
     */
    public function __construct($dlx) {
        $this->dlx = $dlx;
        $this->filters = [];
    }

    /**
     * Returns a filter object for the given filter id, or creates a blank/user filter.
     *
     * @param int $filterid
     * @param ?array $options
     * @return datalynx_filter|stdClass
     */
    public function get_filter_from_id($filterid = 0, ?array $options = null): datalynx_filter|stdClass {

        $dlx = $this->dlx;

        // Blank filter.
        if ($filterid == self::BLANK_FILTER) {
            $filter = new stdClass();
            $filter->dataid = $dlx->id();
            $filter->name = get_string('filternew', 'datalynx');
            $filter->perpage = 0;

            return new datalynx_filter($filter);
        }

        // A negative id is no saved filter: user filters are no longer persisted, and a custom
        // filter search (USER_FILTER_SET) narrows the view's filter (base::set_filter()).
        if ($filterid < 0) {
            $filterid = 0;
        }

        // Datalynx default filter.
        if ($filterid == 0) {
            // If no default return empty.
            if (!$dlx->data->defaultfilter) {
                $filter = new stdClass();
                $filter->dataid = $dlx->id();

                return new datalynx_filter($filter);

                // Otherwise assign to filterid for the Existing filter check.
            } else {
                $filterid = $dlx->data->defaultfilter;
            }
        }

        // Existing filter.
        if ($this->get_filters() && isset($this->filters[$filterid])) {
            return clone($this->filters[$filterid]);
        } else {
            $filter = new stdClass();
            $filter->dataid = $dlx->id();

            return new datalynx_filter($filter);
        }
    }

    /**
     * Parses filter settings from URL parameters and returns a filter object.
     *
     * @param moodle_url $url
     * @param bool $raw Return raw stdClass instead of datalynx_filter.
     * @return datalynx_filter|stdClass|null
     */
    public function get_filter_from_url($url, $raw = false): datalynx_filter|stdClass|null {

        $dlx = $this->dlx;
        $dfid = $dlx->id();

        if ($options = self::get_filter_options_from_url($url)) {
            $options['dataid'] = $dfid;
            $filter = new datalynx_filter((object) $options);

            if ($raw) {
                return $filter->get_filter_obj();
            } else {
                return $filter;
            }
        }
        return null;
    }

    /**
     * Returns all filters for the current datalynx instance, optionally as a menu array.
     *
     * @param ?array $exclude Filter ids to exclude.
     * @param bool $menu Return as id => name array.
     * @param bool $forceget Bypass cache and re-fetch from DB.
     * @return array|false
     */
    public function get_filters($exclude = null, $menu = false, $forceget = false): array|false {
        if (!$this->filters || $forceget) {
            $this->filters = [];
            $filters = \mod_datalynx\local\definition_cache::get_records($this->dlx->id(), 'filters');
            \core_collator::asort_objects_by_property($filters, 'name');
            if ($filters) {
                foreach ($filters as $filterid => $filterdata) {
                    $this->filters[$filterid] = new datalynx_filter($filterdata);
                }
            }
        }

        if ($this->filters) {
            if (empty($exclude) && !$menu) {
                return $this->filters;
            } else {
                $filters = [];
                foreach ($this->filters as $filterid => $filter) {
                    if (!empty($exclude) && in_array($filterid, $exclude)) {
                        continue;
                    }
                    if ($menu) {
                        if (
                                $filter->visible || has_capability('mod/datalynx:managetemplates', $this->dlx->context)
                        ) {
                            $filters[$filterid] = $filter->name;
                        }
                    } else {
                        $filters[$filterid] = $filter;
                    }
                }
                return $filters;
            }
        } else {
            return false;
        }
    }

    /**
     * Load the records with the given ids that belong to one datalynx instance.
     *
     * Ids of other instances are left out, so a management page of one instance
     * cannot change or delete the configuration of another.
     *
     * @param string $table datalynx_filters or datalynx_customfilters
     * @param int $dataid The datalynx instance id.
     * @param string|int|array $ids Comma-separated ids, one id or an array of ids.
     * @return array Records keyed by id.
     */
    public static function get_instance_records(string $table, int $dataid, $ids): array {
        global $DB;
        if (!is_array($ids)) {
            $ids = explode(',', (string) $ids);
        }
        $ids = array_filter(array_map('intval', $ids));
        if (!$ids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
        $params['dataid'] = $dataid;
        return $DB->get_records_select($table, "dataid = :dataid AND id $insql", $params);
    }

    /**
     * Processes a filter management action (add, update, delete, duplicate) on the given filter ids.
     *
     * @param string $action
     * @param string $fids Comma-separated filter ids.
     * @param bool $confirmed Whether the action has been confirmed.
     * @return array|false
     */
    public function process_filters($action, $fids, $confirmed = false): array|false {
        global $DB, $OUTPUT;

        $dlx = $this->dlx;

        $filters = [];
        // Only users with managetemplates capability can process filters.
        if (has_capability('mod/datalynx:managetemplates', $dlx->context)) {
            // Don't need record from database for filter form submission.
            if ($fids) {
                // Some filters are specified for action.
                // Only filters of this instance.
                $filters = self::get_instance_records('datalynx_filters', $dlx->id(), $fids);
            } else {
                if ($action == 'update') {
                    $filters[] = $this->get_filter_from_id(self::BLANK_FILTER);
                }
            }
        }
        $processedfids = [];
        $strnotify = '';

        // Updating requires the user to have appropriate capability.
        if (empty($filters)) {
            $dlx->notifications['bad'][] = get_string("filternoneforaction", 'datalynx');
            return false;
        } else {
            if (!$confirmed) {
                // Print header.
                $dlx->print_header(['tab' => 'filters']);

                // Print a confirmation page.
                echo $OUTPUT->confirm(
                    get_string("filtersconfirm$action", 'datalynx', count($filters)),
                    new moodle_url(
                        '/mod/datalynx/filter/index.php',
                        ['d' => $dlx->id(),
                                        $action => implode(',', array_keys($filters)),
                                        'sesskey' => sesskey(),
                                        'confirmed' => 1]
                    ),
                    new moodle_url('/mod/datalynx/filter/index.php', ['d' => $dlx->id()])
                );

                echo $OUTPUT->footer();
                exit();
            } else {
                // Go ahead and perform the requested action.
                switch ($action) {
                    case 'update': // Add new or update existing.
                        $filter = reset($filters);
                        $mform = $this->get_filter_form($filter);

                        if ($mform->is_cancelled()) {
                            break;
                        }

                        // Regenerate form and filter to obtain custom search data.
                        $formdata = $mform->get_submitted_data();
                        $filter = $this->get_filter_from_form($filter, $formdata);
                        $filterform = $this->get_filter_form($filter);

                        // Return to form (on reload button press).
                        if ($filterform->no_submit_button_pressed()) {
                            $this->display_filter_form($filterform, $filter);

                            // Process validated.
                        } else {
                            if ($formdata = $filterform->get_data()) {
                                // Get clean filter from formdata.
                                $filter = $this->get_filter_from_form($filter, $formdata, true);
                                $strnotify = $filter->id ? 'filtersupdated' : 'filtersadded';
                                $filter = $this->save_filter($filter);
                                $processedfids[] = $filter->id;
                            } else {
                                // Form validation failed so return to form.
                                $this->display_filter_form($filterform, $filter);
                            }
                        }

                        break;

                    case 'duplicate':
                        if (!empty($filters)) {
                            foreach ($filters as $filter) {
                                // Check limit and set new name for the duplicate.
                                while ($dlx->name_exists('filters', $filter->name)) {
                                    $filter->name = 'Copy of ' . $filter->name;
                                }
                                $filterid = $DB->insert_record('datalynx_filters', $filter);
                                \mod_datalynx\local\definition_cache::invalidate($this->dlx->id());

                                $processedfids[] = $filterid;

                                $other = ['dataid' => $this->dlx->id()];
                                $event = \mod_datalynx\event\field_created::create(
                                    ['context' => $this->dlx->context,
                                                'objectid' => $filterid, 'other' => $other,
                                        ]
                                );
                                $event->trigger();
                            }
                        }
                        $strnotify = 'filtersadded';
                        break;

                    case 'visible':
                        $updatefilter = new stdClass();
                        foreach ($filters as $filter) {
                            $updatefilter->id = $filter->id;
                            $updatefilter->visible = (int) !$filter->visible;
                            $DB->update_record('datalynx_filters', $updatefilter);
                            \mod_datalynx\local\definition_cache::invalidate($this->dlx->id());
                            // Update cached filters.
                            $filter->visible = $updatefilter->visible;

                            $processedfids[] = $filter->id;

                            $other = ['dataid' => $this->dlx->id()];
                            $event = \mod_datalynx\event\field_updated::create(
                                ['context' => $this->dlx->context,
                                            'objectid' => $filter->id, 'other' => $other,
                                    ]
                            );
                            $event->trigger();
                        }

                        $strnotify = '';
                        break;

                    case 'delete':
                        foreach ($filters as $filter) {
                            $DB->delete_records('datalynx_filters', ['id' => $filter->id]);
                            \mod_datalynx\local\definition_cache::invalidate($this->dlx->id());

                            // Reset default filter if needed.
                            if ($filter->id == $dlx->data->defaultfilter) {
                                $dlx->set_default_filter();
                            }

                            $processedfids[] = $filter->id;

                            $other = ['dataid' => $this->dlx->id()];
                            $event = \mod_datalynx\event\field_deleted::create(
                                ['context' => $this->dlx->context,
                                            'objectid' => $filter->id, 'other' => $other,
                                    ]
                            );
                            $event->trigger();
                        }
                        $strnotify = 'filtersdeleted';
                        break;

                    default:
                        break;
                }

                if (!empty($strnotify)) {
                    $filtersprocessed = $processedfids ? count($processedfids) : 'No';
                    $dlx->notifications['good'][] = get_string(
                        $strnotify,
                        'datalynx',
                        $filtersprocessed
                    );
                }
                return $processedfids;
            }
        }
    }

    /**
     * Builds and returns the moodleform for editing a filter.
     *
     * @param \stdClass $filter
     * @return datalynx_filter_form
     */
    public function get_filter_form($filter): datalynx_filter_form {
        $formurl = new moodle_url(
            '/mod/datalynx/filter/index.php',
            ['d' => $this->dlx->id(), 'fid' => $filter->id, 'update' => 1]
        );
        $mform = new datalynx_filter_form($this->dlx, $filter, $formurl);
        return $mform;
    }

    /**
     * Displays the filter edit form within the datalynx page layout and exits.
     *
     * @param datalynx_filter_form $mform
     * @param \stdClass $filter
     * @param ?array $urlparams
     */
    public function display_filter_form($mform, $filter, $urlparams = null): void {
        $streditinga = $filter->id ? get_string('filteredit', 'datalynx', $filter->name) : get_string(
            'filternew',
            'datalynx'
        );
        $heading = html_writer::tag(
            'h2',
            format_string($streditinga),
            ['class' => 'mdl-align']
        );

        $this->dlx->print_header(['tab' => 'filters', 'urlparams' => $urlparams]);
        echo $heading;
        $mform->display();
        $this->dlx->print_footer();

        exit();
    }

    /**
     * Persists a (finalised) filter to the database, fires the matching event and updates the cache.
     *
     * Shared by the legacy full-page form flow ({@see self::process_filters()}) and the AJAX
     * dynamic form ({@see \mod_datalynx\form\datalynx_filter_dynamic_form::process_dynamic_submission()})
     * so that both write byte-identical records.
     *
     * @param datalynx_filter|\stdClass $filter A filter object whose customsort/customsearch are already finalised.
     * @return datalynx_filter|stdClass The saved filter (with its id populated for new filters).
     */
    public function save_filter($filter): datalynx_filter|stdClass {
        global $DB;

        // Saved criteria have one form, whichever form or service wrote them.
        stored_criteria::normalise_filter_record($filter, stored_criteria::field_types((int) $this->dlx->id()));

        if ($filter->id) {
            $DB->update_record('datalynx_filters', $filter);
            \mod_datalynx\local\definition_cache::invalidate($this->dlx->id());
            $eventclass = '\mod_datalynx\event\field_updated';
        } else {
            $filter->id = $DB->insert_record('datalynx_filters', $filter, true);
            \mod_datalynx\local\definition_cache::invalidate($this->dlx->id());
            $eventclass = '\mod_datalynx\event\field_created';
        }

        $event = $eventclass::create([
            'context' => $this->dlx->context,
            'objectid' => $filter->id,
            'other' => ['dataid' => $this->dlx->id()],
        ]);
        $event->trigger();

        // Update cached filters.
        $this->filters[$filter->id] = $filter;

        return $filter;
    }

    /**
     * Populates a filter object from submitted filter form data.
     *
     * @param datalynx_filter $filter
     * @param \stdClass $formdata
     * @param bool $finalize Whether to finalise search values.
     * @return datalynx_filter|stdClass
     */
    public function get_filter_from_form($filter, $formdata, $finalize = false): datalynx_filter|stdClass {
        $filter->name = $formdata->name;
        $filter->description = !empty($formdata->description) ? $formdata->description : '';
        $filter->selection = !empty($formdata->selection) ? $formdata->selection : 0;
        $filter->groupby = !empty($formdata->groupby) ? $formdata->groupby : 0;
        $filter->search = isset($formdata->search) ? $formdata->search : '';
        $filter->customsort = $this->get_sort_options_from_form($formdata);
        $filter->customsearch = $this->get_search_options_from_form($formdata, $finalize);

        // Userpreferences for perpage overwrites filterpreferences.
        $filter->perpage = 0;
        if (isset($formdata->perpage)) {
            $filter->perpage = $formdata->perpage;
        }
        if (isset($formdata->uperpage)) {
            $filter->perpage = $formdata->uperpage;
        }

        if ($filter->customsearch) {
            $filter->search = '';
        }

        return $filter;
    }

    /**
     * Build the filter a submitted custom filter form asks for.
     *
     * The form's inputs are read by {@see customfilter_controls::values()} and searched by
     * {@see customfilter_search::criteria()}, as the Moodle App's are.
     *
     * @param datalynx_filter $filter
     * @param stdClass $formdata the submitted custom filter form
     * @param stdClass $customfilter the datalynx_customfilters record
     * @param \mod_datalynx\local\view\base|null $view the view the form was shown in; null: all fields
     * @param array $locked the choices the view's filter fixes (customfilter_controls::locked())
     * @return datalynx_filter
     */
    public function get_filter_from_customfilterform(
        $filter,
        $formdata,
        $customfilter,
        ?\mod_datalynx\local\view\base $view = null,
        array $locked = []
    ): datalynx_filter {
        $search = new customfilter_search($this->dlx, $customfilter);
        $formdata = (object) $formdata;
        // The same inputs and the same reading as the Moodle App (customfilter_controls).
        $values = customfilter_controls::values($search, $view, customfilter_controls::inputs_from($formdata), $formdata);

        $criteria = $search->criteria($view, $values, $locked);
        if ($criteria['search'] !== '') {
            $filter->search = $criteria['search'];
        }
        if (!empty($values['userid'])) {
            $filter->authorsearch = $values['userid'];
        }
        if ($criteria['customsearch']) {
            $filter->customsearch = serialize($criteria['customsearch']);
        }
        // The custom filter is not stored, so the sort chosen in it travels with the filter.
        if ($criteria['customsort']) {
            $filter->customsort = serialize($criteria['customsort']);
        }

        return $filter;
    }

    /**
     * Extracts serialised sort options from submitted form data.
     *
     * @param \stdClass $formdata
     * @return string Serialised sort options, or empty string.
     */
    public function get_sort_options_from_form($formdata): string {
        $sortfields = [];
        $i = 0;
        while (isset($formdata->{"sortfield$i"})) {
            if ($sortfieldid = $formdata->{"sortfield$i"}) {
                $sortfields[$sortfieldid] = $formdata->{"sortdir$i"};
            }
            $i++;
        }
        if ($sortfields) {
            return serialize($sortfields);
        } else {
            return '';
        }
    }

    /**
     * Extracts serialised search options from submitted form data.
     *
     * @param \stdClass $formdata
     * @param bool $finalize Whether to finalise search values.
     * @return string Serialised search options.
     */
    public function get_search_options_from_form($formdata, $finalize = false): string {
        $searchfields = $this->build_search_options_array($formdata, $finalize);
        if ($searchfields) {
            return serialize($searchfields);
        } else {
            return '';
        }
    }

    /**
     * Builds the search options array from submitted form data.
     *
     * Identical extraction logic to {@see get_search_options_from_form()} but returns the
     * raw array (not PHP-serialized), so callers that persist the criteria as JSON
     * (e.g. eventnotification rule conditions) can {@see json_encode()} it instead.
     *
     * @param object $formdata
     * @param bool $finalize Whether to finalise (aggregate by field/andor and drop empty criteria).
     * @return array
     */
    public function build_search_options_array($formdata, $finalize = false): array {
        $searchfields = [];
        if ($fields = $this->dlx->get_fields()) {
            foreach (array_keys((array) $formdata) as $var) {
                if (strpos($var, 'searchandor') !== 0) {
                    continue;
                }

                $i = (int) str_replace('searchandor', '', $var);
                // Check if trying to define a search criterion.
                if ($searchandor = $formdata->{"searchandor$i"}) {
                    if ($searchfieldid = $formdata->{"searchfield$i"}) {
                        $not = !empty($formdata->{"searchnot$i"}) ? $formdata->{"searchnot$i"} : '';
                        $operator = isset($formdata->{"searchoperator$i"}) ? $formdata->{"searchoperator$i"} : '';
                        $parsedvalue = $fields[$searchfieldid]->parse_search($formdata, $i);
                        // Don't add empty criteria on cleanup (unless operator
                        // doesn't need an argument/search value (e.g. the "Empty" operator)).
                        if (
                            $finalize
                                && ($fields[$searchfieldid]->get_argument_count($operator) > 0)
                                && ($parsedvalue === false || $parsedvalue === null || $parsedvalue === '')
                        ) {
                            continue;
                        }

                        // If finalizing, aggregate by fieldid and searchandor,.
                        // Otherwise just make a flat array (of arrays).
                        if ($finalize) {
                            if (!isset($searchfields[$searchfieldid])) {
                                $searchfields[$searchfieldid] = [];
                            }
                            if (!isset($searchfields[$searchfieldid][$searchandor])) {
                                $searchfields[$searchfieldid][$searchandor] = [];
                            }
                            $searchfields[$searchfieldid][$searchandor][] = [$not, $operator, $parsedvalue];
                        } else {
                            $searchfields[] = [$searchfieldid, $searchandor, $not, $operator, $parsedvalue];
                        }
                    }
                }
            }
        }
        return $searchfields;
    }

    /**
     * TODO: Returns the search options transmitted by a customfilter form
     *
     * @param object $formdata Submitted form data.
     * @param bool $finalize Whether to finalize (clean up empty criteria).
     * @return string Serialized search fields, or empty string.
     */
    protected function get_customfilter_search_options_from_form($formdata, $finalize = false): string {
        if ($fields = $this->dlx->get_fields()) {
            $searchfields = [];
            foreach (array_keys((array) $formdata) as $var) {
                if (strpos($var, 'searchandor') !== 0) {
                    continue;
                }

                $i = (int) str_replace('searchandor', '', $var);
                // Check if trying to define a search criterion.
                if ($searchandor = $formdata->{"searchandor$i"}) {
                    if ($searchfieldid = $formdata->{"searchfield$i"}) {
                        $not = !empty($formdata->{"searchnot$i"}) ? $formdata->{"searchnot$i"} : '';
                        $operator = isset($formdata->{"searchoperator$i"}) ? $formdata->{"searchoperator$i"} : '';
                        $parsedvalue = $fields[$searchfieldid]->parse_search($formdata, $i);
                        // Don't add empty criteria on cleanup (unless operator is Empty and thus
                        // doesn't need search value).
                        if ($finalize && $operator && !$parsedvalue) {
                            continue;
                        }

                        // If finalizing, aggregate by fieldid and searchandor,
                        // otherwise just make a flat array (of arrays).
                        if ($finalize) {
                            if (!isset($searchfields[$searchfieldid])) {
                                $searchfields[$searchfieldid] = [];
                            }
                            if (!isset($searchfields[$searchfieldid][$searchandor])) {
                                $searchfields[$searchfieldid][$searchandor] = [];
                            }
                            $searchfields[$searchfieldid][$searchandor][] = [$not, $operator, $parsedvalue];
                        } else {
                            $searchfields[] = [$searchfieldid, $searchandor, $not, $operator, $parsedvalue];
                        }
                    }
                }
            }
        }

        if ($searchfields) {
            return serialize($searchfields);
        } else {
            return '';
        }
    }

    /**
     * Renders the filter management list table and outputs it.
     */
    public function print_filter_list(): void {
        global $OUTPUT;

        $dlx = $this->dlx;

        $filterbaseurl = '/mod/datalynx/filter/index.php';
        $linkparams = ['d' => $dlx->id(), 'sesskey' => sesskey()];

        // Table headings.
        $strfilters = get_string('name');
        $strdescription = get_string('description');
        $strperpage = get_string('filterperpage', 'datalynx');
        $strcustomsort = get_string('filtercustomsort', 'datalynx');
        $strcustomsearch = get_string('filtercustomsearch', 'datalynx');
        $strurlquery = get_string('filterurlquery', 'datalynx');
        $strvisible = get_string('visible');
        $strhide = get_string('hide');
        $strshow = get_string('show');
        $stredit = get_string('edit');
        $strdelete = get_string('delete');
        $strduplicate = get_string('duplicate');
        $strdefault = get_string('default');
        $strchoose = get_string('choose');

        $selectallnone = html_writer::checkbox(
            null,
            null,
            false,
            null,
            ['data-datalynx-selectall' => 'filter']
        );
        $multidelete = html_writer::tag(
            'button',
            $OUTPUT->pix_icon('t/delete', get_string('multidelete', 'datalynx')),
            ['name' => 'multidelete',
                        'data-datalynx-bulkgroup' => 'filter',
                        'data-datalynx-bulkaction' => 'delete',
                        'data-datalynx-bulkurl' => htmlspecialchars_decode(new moodle_url($filterbaseurl, $linkparams))]
        );

        $table = new html_table();
        $table->head = [$strfilters, $strdescription, $strperpage, $strcustomsort,
                $strcustomsearch, $strurlquery, $strvisible, $strdefault, $stredit, $strduplicate,
                $multidelete, $selectallnone];
        $table->align = ['left', 'left', 'center', 'left', 'left', 'left', 'center', 'center',
                'center', 'center', 'center'];
        $table->wrap = [false, false, false, false, false, false, false, false, false, false,
                false];
        $table->attributes['align'] = 'center';

        foreach ($this->filters as $filterid => $filter) {
            $editlinkattributes = $this->filter_edit_link_attributes($filterid);
            $filtername = html_writer::link(
                new moodle_url(
                    $filterbaseurl,
                    $linkparams + ['fedit' => $filterid, 'fid' => $filterid]
                ),
                $filter->name,
                $editlinkattributes
            );
            $filterdescription = shorten_text($filter->description, 30);
            $filteredit = html_writer::link(
                new moodle_url(
                    $filterbaseurl,
                    $linkparams + ['fedit' => $filterid, 'fid' => $filterid]
                ),
                $OUTPUT->pix_icon('t/edit', $stredit),
                $editlinkattributes
            );
            $filterduplicate = html_writer::link(
                new moodle_url($filterbaseurl, $linkparams + ['duplicate' => $filterid]),
                $OUTPUT->pix_icon('t/copy', $strduplicate)
            );
            $filterdelete = html_writer::link(
                new moodle_url($filterbaseurl, $linkparams + ['delete' => $filterid]),
                $OUTPUT->pix_icon('t/delete', $strdelete)
            );
            $filterselector = html_writer::checkbox("filterselector", $filterid, false);

            // Visible.
            if ($filter->visible) {
                $visibleicon = $OUTPUT->pix_icon('t/hide', $strhide);
            } else {
                $visibleicon = $OUTPUT->pix_icon('t/show', $strshow);
            }
            $visible = html_writer::link(
                new moodle_url($filterbaseurl, $linkparams + ['visible' => $filterid]),
                $visibleicon
            );

            // Default filter.
            if ($filterid == $dlx->data->defaultfilter) {
                $defaultfilter = html_writer::link(
                    new moodle_url($filterbaseurl, $linkparams + ['default' => -1]),
                    $OUTPUT->pix_icon('t/clear', '')
                );
            } else {
                $defaultfilter = html_writer::link(
                    new moodle_url($filterbaseurl, $linkparams + ['default' => $filterid]),
                    $OUTPUT->pix_icon('t/switch_whole', $strchoose)
                );
            }
            // Parse custom settings.
            $sortoptions = '';
            $sorturlquery = '';
            $searchoptions = '';
            $searchurlquery = '';

            if ($filter->customsort || $filter->customsearch) {
                // Get field objects.
                $fields = $dlx->get_fields();

                // CUSTOM SORT.
                $sortfields = [];
                if ($filter->customsort) {
                    $sortfields = serialized::to_array($filter->customsort);
                }

                if ($sortfields) {
                    $sortarr = [];
                    $sorturlarr = [];
                    foreach ($sortfields as $fieldid => $sortdir) {
                        if (empty($fields[$fieldid])) {
                            unset($sortfields[$fieldid]);
                            continue;
                        }

                        // Sort url query.
                        $sorturlarr[] = "$fieldid $sortdir";

                        // Verbose sort criteria.
                        // Check if field participates in default sort.
                        $strsortdir = $sortdir ? 'Descending' : 'Ascending';
                        $sortarr[] = $OUTPUT->pix_icon(
                            't/' . ($sortdir ? 'down' : 'up'),
                            $strsortdir
                        ) . ' ' . $fields[$fieldid]->field->name;
                    }
                    if ($sortfields) {
                        $sortoptions = implode('<br />', $sortarr);
                        $sorturlquery = '&usort=' . urlencode(implode(',', $sorturlarr));
                    }
                }
                $sortoptions = !empty($sortoptions) ? $sortoptions : '---';

                // CUSTOM SEARCH.
                $searchfields = [];
                if ($filter->customsearch) {
                    $searchfields = serialized::to_array($filter->customsearch);
                }

                // Verbose search criteria.
                if ($searchfields) {
                    $searcharr = [];
                    foreach ($searchfields as $fieldid => $searchfield) {
                        if (empty($fields[$fieldid])) {
                            continue;
                        }
                        $fieldoptions = [];
                        if (!empty($searchfield['AND'])) {
                            $options = [];
                            foreach ($searchfield['AND'] as $option) {
                                if ($option) {
                                    $options[] = $fields[$fieldid]->format_search_value($option);
                                }
                            }
                            $fieldoptions[] = '<b>' . $fields[$fieldid]->field->name . '</b>:' .
                                    implode(' <b>and</b> ', $options);
                        }
                        if (!empty($searchfield['OR'])) {
                            $options = [];
                            foreach ($searchfield['OR'] as $option) {
                                if ($option) {
                                    $options[] = $fields[$fieldid]->format_search_value($option);
                                }
                            }
                            $fieldoptions[] = '<b>' . $fields[$fieldid]->field->name . '</b> ' .
                                    implode(' <b>or</b> ', $options);
                        }
                        if ($fieldoptions) {
                            $searcharr[] = implode('<br />', $fieldoptions);
                        }
                    }
                    if ($searcharr) {
                        $searchoptions = implode('<br />', $searcharr);
                    }
                } else {
                    $searchoptions = $filter->search ? $filter->search : '---';
                }
            }
            if (!empty($searchoptions)) {
                $searchurlquery = '&usearch=' . self::get_search_url_query($searchfields);
            }

            // Per page.
            $perpage = empty($filter->perpage) ? '---' : $filter->perpage;

            $table->data[] = [$filtername, $filterdescription, $perpage, $sortoptions,
                    $searchoptions, $sorturlquery . $searchurlquery, $visible, $defaultfilter,
                    $filteredit, $filterduplicate, $filterdelete, $filterselector];
        }

        echo html_writer::table($table);
    }

    /**
     * Renders the "Add filter" link and outputs it.
     */
    public function print_add_filter(): void {
        global $PAGE;

        // Enhance the add/edit links to open the filter editor in an AJAX modal.
        $PAGE->requires->js_call_amd('mod_datalynx/filterform', 'init');

        echo html_writer::empty_tag('br');
        echo html_writer::start_tag('div', ['class' => 'fieldadd mdl-align']);
        echo html_writer::link(
            new moodle_url(
                '/mod/datalynx/filter/index.php',
                ['d' => $this->dlx->id(), 'sesskey' => sesskey(), 'new' => 1]
            ),
            get_string('filteradd', 'datalynx'),
            $this->filter_edit_link_attributes(0)
        );
        echo html_writer::end_tag('div');
        echo html_writer::empty_tag('br');
    }

    /**
     * Data attributes that let the AMD module open the filter editor modal for a given filter.
     *
     * @param int $filterid 0 for a new filter.
     * @return array
     */
    protected function filter_edit_link_attributes(int $filterid): array {
        return [
            'data-action' => 'datalynx-editfilter',
            'data-d' => $this->dlx->id(),
            'data-cmid' => $this->dlx->cm->id,
            'data-fid' => $filterid,
        ];
    }

    // CUSTOM FILTER.

    /**
     * Builds and returns the customfilter frontend moodleform for the given view.
     *
     * @param \stdClass $filter
     * @param \mod_datalynx\local\view\base $view
     * @param bool $customfilter
     * @return datalynx_customfilter_frontend_form
     */
    public function get_customfilter_frontend_form(
        $filter,
        \mod_datalynx\local\view\base $view,
        $customfilter = false
    ): datalynx_customfilter_frontend_form {
        $cfilter = isset($customfilter->id) ? $customfilter->id : "1";
        $formurl = new moodle_url($view->get_navigationurl(), ['filter' => self::USER_FILTER_SET, 'cfilter' => $cfilter]);
        $mform = new datalynx_customfilter_frontend_form(
            $this->dlx,
            $filter,
            $formurl,
            ['view' => $view],
            'post',
            '',
            null,
            true,
            $customfilter
        );
        return $mform;
    }

    /**
     * The search of a submitted custom filter form of a view, or null when the form was not
     * submitted (mod_datalynx#345).
     *
     * @param \mod_datalynx\local\view\base $view
     * @param stdClass $customfilter the datalynx_customfilters record
     * @param array $locked the choices the view's filter fixes (customfilter_controls::locked()):
     *                      what is posted for them is ignored
     * @return array|null see customfilter_search::criteria()
     */
    public function get_customfilter_criteria(\mod_datalynx\local\view\base $view, stdClass $customfilter, array $locked): ?array {
        $form = $this->get_customfilter_frontend_form($view->get_filter(), $view, $customfilter);
        if ($form->no_submit_button_pressed() || !($formdata = $form->get_data())) {
            return null;
        }
        $search = new customfilter_search($this->dlx, $customfilter);
        $formdata = (object) $formdata;
        $values = customfilter_controls::values($search, $view, customfilter_controls::inputs_from($formdata), $formdata);

        return $search->criteria($view, $values, $locked);
    }

    // HELPERS.

    /**
     * Builds a URL query string representing the current filter settings.
     *
     * @param datalynx_filter $filter
     * @return string
     */
    public static function get_filter_url_query($filter): string {
        $urlquery = [];

        if ($filter->customsort) {
            $urlquery[] = 'usort=' . self::get_sort_url_query(serialized::to_array($filter->customsort));
        }
        if ($filter->customsearch) {
            $urlquery[] = 'usearch=' . self::get_search_url_query(serialized::to_array($filter->customsearch));
        }

        if ($urlquery) {
            return implode('&', $urlquery);
        }
        return '';
    }

    /**
     * Encodes sort options as a URL query parameter string.
     *
     * @param array $sorties
     * @return string
     */
    public static function get_sort_url_query(array $sorties): string {
        if ($sorties) {
            $usort = [];
            foreach ($sorties as $fieldid => $dir) {
                $usort[] = "$fieldid $dir";
            }
            return urlencode(implode(',', $usort));
        }
        return '';
    }

    /**
     * Decodes a sort URL query parameter back to an options array.
     *
     * The query is the plain "fieldid dir" list produced by {@see get_sort_url_query()}
     * (comma separated). It is parsed with strict typing — never unserialized — so a crafted
     * value in the usort request parameter cannot trigger PHP object injection.
     *
     * @param string $query
     * @return array [fieldid => direction] where direction is 0 (ascending) or 1 (descending)
     */
    public static function get_sort_options_from_query($query): array {
        $sortoptions = [];
        foreach (explode(',', urldecode((string) $query)) as $sortpair) {
            $sortpair = trim($sortpair);
            if ($sortpair === '') {
                continue;
            }
            $parts = explode(' ', $sortpair);
            if (count($parts) !== 2) {
                continue;
            }
            [$fieldid, $dir] = $parts;
            // A field id is a number, or the name of an internal field (timecreated, status, ...);
            // the filter skips ids the instance does not have.
            if (preg_match('/^-?\d+$/', $fieldid)) {
                $fieldid = (int) $fieldid;
            } else if (!preg_match('/^[a-z][a-z0-9_]*$/', $fieldid)) {
                continue;
            }
            $sortoptions[$fieldid] = ((int) $dir === 1) ? 1 : 0;
        }
        return $sortoptions;
    }

    /**
     * Encodes search options as a URL query parameter string.
     *
     * The criteria are written as JSON (search_criteria::encode()), so that every criterion of a
     * field and values made of several parts, such as a route with its addresses or a day with a
     * time and a tolerance, come back as they were. The former format "fieldid:AND:not,op,value"
     * joined by "@" kept one criterion per field and split values at "|" and ",".
     *
     * @param array $searchies
     * @return ?string urlencoded, null for no criteria
     */
    public static function get_search_url_query(array $searchies): ?string {
        $searchies = array_filter($searchies);
        if (!$searchies) {
            return null;
        }
        return urlencode(search_criteria::encode($searchies));
    }

    /**
     * Decodes a search URL query parameter back to an options array.
     *
     * Reads the JSON of get_search_url_query() and the former format, which links and bookmarks
     * may still carry. The criteria are not checked here; view\base::set_filter() keeps those the
     * fields accept (search_criteria::accepted_search()).
     *
     * @param string $query
     * @return array
     */
    public static function get_search_options_from_query($query): array {
        $soptions = [];
        if ($query) {
            foreach ([(string) $query, urldecode((string) $query)] as $json) {
                if (str_starts_with(ltrim($json), '{')) {
                    $decoded = json_decode($json, true, search_criteria::MAX_DEPTH);
                    return is_array($decoded) ? $decoded : [];
                }
            }
            $usearch = urldecode($query);
            $searchies = explode('@', $usearch);
            foreach ($searchies as $searchy) {
                [$fieldid, $andor, $options] = array_pad(explode(':', $searchy, 3), 3, '');
                $soptions[$fieldid] = [
                        $andor => array_map(function ($a) {
                            return explode(',', $a);
                        }, explode('#', $options)),
                ];
            }
        }
        return $soptions;
    }

    /**
     * Extracts filter options from URL parameters or the provided moodle_url object.
     *
     * @param ?moodle_url $url
     * @return array
     */
    public static function get_filter_options_from_url($url = null): array {
        $filteroptions = [      // Left: filteroption-names, right: urlparameter-names.
                'filterid' => ['filter', 0, PARAM_INT],
                'perpage' => ['uperpage', 0, PARAM_INT],
                'selection' => ['uselection', 0, PARAM_INT],
                'groupby' => ['ugroupby', 0, PARAM_INT],
                'customsort' => ['usort', '', PARAM_RAW],
                'customsearch' => ['usearch', '', PARAM_RAW],
                'page' => ['page', 0, PARAM_INT],
                'eids' => ['eids', 0, PARAM_SEQUENCE],
                'users' => ['users', '', PARAM_SEQUENCE],
                'groups' => ['groups', '', PARAM_SEQUENCE],
                'cfilter' => ['cfilter', 0, PARAM_INT],
                'usersearch' => ['usersearch', 0, PARAM_RAW]];

        $options = [];

        // Url provided.
        if ($url) {
            if ($url instanceof moodle_url) {
                foreach ($filteroptions as $option => $args) {
                    [$name, , ] = $args;
                    if ($val = $url->get_param($name)) {
                        if ($option == 'customsort') {
                            $options[$option] = self::get_sort_options_from_query($val);
                        } else {
                            if ($option == 'customsearch') {
                                $searchoptions = self::get_search_options_from_query($val);
                                if (is_array($searchoptions)) {
                                    $options['customsearch'] = $searchoptions;
                                } else {
                                    $options['search'] = $searchoptions;
                                }
                            } else {
                                $options[$option] = $val;
                            }
                        }
                    }
                }
            }
            return $options;
        }

        // Optional params.
        foreach ($filteroptions as $option => $args) {
            [$name, $default, $type] = $args;
            if ($val = optional_param($name, $default, $type)) {
                if ($option == 'customsort') {
                    $options[$option] = self::get_sort_options_from_query($val);
                } else {
                    if ($option == 'customsearch') {
                        $searchoptions = self::get_search_options_from_query($val);
                        if (is_array($searchoptions)) {
                            $options['customsearch'] = $searchoptions;
                        } else {
                            $options['search'] = $searchoptions;
                        }
                    } else {
                        $options[$option] = $val;
                    }
                }
            }
        }

        return $options;
    }
}
