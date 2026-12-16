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
 * @copyright 2013 onwards edulabs.org and associated programmers
 * @copyright based on the work by 2012 Itamar Tzadok
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_datalynx\local;

use coding_exception;
use completion_info;
use core_user\fields;
use datalynx;
use datalynxfield_approve\field as datalynxfield_approve;
use datalynxfield_entry\field as datalynxfield_entry;
use datalynxfield_entryauthor\field as datalynxfield_entryauthor;
use datalynxfield_entrygroup\field as datalynxfield_entrygroup;
use datalynxfield_entrytime\field as datalynxfield_entrytime;
use datalynxfield_fieldgroup\field as fieldgroup_field;
use datalynxfield_status\field as datalynxfield_status;
use dml_exception;
use mod_datalynx;
use mod_datalynx\local\filter\datalynx_filter;
use moodle_exception;
use moodle_url;
use stdClass;

/**
 * Class to manage entries
 *
 * @package mod_datalynx
 */
class datalynx_entries {
    /**
     * Select first page
     */
    const SELECT_FIRST_PAGE = 0;

    /**
     * Select last page
     */
    const SELECT_LAST_PAGE = -1;

    /**
     * Select next page
     */
    const SELECT_NEXT_PAGE = -2;

    /**
     * Select random page
     */
    const SELECT_RANDOM_PAGE = -3;

    /**
     *
     * @var datalynx
     */
    protected $dlx = null;
    // Datalynx object.
    /**
     *
     * @var ?datalynx_filter
     */
    protected $filter = null;

    /**
     * @var ?array Entries
     */
    protected $entries = null;

    /**
     * @var int Total count of entries
     */
    protected $entriestotalcount = 0;

    /**
     * @var int Filtered count of entries
     */
    protected $entriesfiltercount = 0;

    /**
     * Whether process_entries() may ask for confirmation by printing a page.
     *
     * A web service has no page to print and must not exit: it sets this to false, and an
     * unconfirmed action then returns a notification instead of a confirmation page.
     *
     * @var bool
     */
    public bool $interactive = true;

    /** @var array<string, bool> Visibility results of this request, keyed by user, instance and entry. */
    protected static array $visibleentries = [];

    /**
     * Constructor
     * View or datalynx or both, each can be id or object
     *
     * @param datalynx $dlx
     * @param ?datalynx_filter $filter
     * @throws coding_exception
     */
    public function __construct(mod_datalynx\datalynx $dlx, ?datalynx_filter $filter = null) {
        if (empty($dlx)) {
            throw new coding_exception(
                'Datalynx id or object must be passed to entries constructor.'
            );
        }

        $this->dlx = $dlx;
        $this->filter = $filter;
    }

    /**
     * Whether the current user may see one entry of the instance.
     *
     * The same restrictions apply as in every list of entries: drafts, approval, groups and
     * "own entries only".
     *
     * @param mod_datalynx\datalynx $dlx The instance.
     * @param int $entryid The entry id.
     * @return bool
     */
    public static function is_entry_visible(mod_datalynx\datalynx $dlx, int $entryid): bool {
        global $USER;
        if ($entryid <= 0) {
            return false;
        }
        $key = $USER->id . ':' . $dlx->id() . ':' . $entryid;
        if (!isset(self::$visibleentries[$key])) {
            $filter = new datalynx_filter((object) ['dataid' => $dlx->id(), 'eids' => (string) $entryid]);
            $entries = (new self($dlx, $filter))->get_entries(['filter' => $filter])->entries;
            self::$visibleentries[$key] = !empty($entries[$entryid]);
        }
        return self::$visibleentries[$key];
    }

    /**
     * Remember that the current user sees an entry, so is_entry_visible() needs no query for it.
     *
     * Called for entries a view has just loaded for the user, e.g. before each comment widget is
     * rendered (the comment API validates the entry on every output).
     *
     * @param mod_datalynx\datalynx $dlx The instance.
     * @param int $entryid The entry id.
     */
    public static function remember_visible_entry(mod_datalynx\datalynx $dlx, int $entryid): void {
        global $USER;
        self::$visibleentries[$USER->id . ':' . $dlx->id() . ':' . $entryid] = true;
    }

    /**
     * Forget the visibility results of this request (tests, or after entries changed).
     */
    public static function reset_visible_entries(): void {
        self::$visibleentries = [];
    }

    /**
     * Return the current timestamp using Moodle's clock service.
     *
     * @return int
     */
    protected function current_time(): int {
        return \core\di::get(\core\clock::class)->time();
    }

    /**
     * Populate the entries with content of the content table datalynx_contents. Gets the raw content
     * for each field for the entry and sets the content in $this->entries
     * Performs entries count in order to display number of entries.
     *
     * @param array $options
     * @throws coding_exception
     * @throws dml_exception
     */
    public function set_content(array $options = []): void {
        if (isset($options['entriesset'])) {
            $entriesset = $options['entriesset'];
        } else {
            if (!empty($options['user'])) {
                $entriesset = $this->get_entries(['search' => ['userid' => $options['user']]]);
            } else {
                if (!optional_param('new', 0, PARAM_INT)) {
                    $entriesset = $this->get_entries($options);
                }
            }
        }

        $this->entries = !empty($entriesset->entries) ? $entriesset->entries : [];
        $this->entriestotalcount = !empty($entriesset->max) ? $entriesset->max : count(
            $this->entries
        );
        $this->entriesfiltercount = !empty($entriesset->found) ? $entriesset->found : count(
            $this->entries
        );
    }

    /**
     * retrieve all entries depending on the options passed and
     * the permissions of the user viewing the view and other conditions
     *
     * @param array $options array of strings
     * @return \stdClass retrieved entries
     * @throws coding_exception
     * @throws dml_exception
     */
    public function get_entries($options = null): stdClass {
        global $DB, $USER;

        $dlx = &$this->dlx;
        $fields = $dlx->get_fields();

        // Get the filter.
        if (empty($options['filter'])) {
            $filter = $this->filter;
        } else {
            if ($filter = $options['filter']) {
                // Only a datalynxview field names the author or group of its entry, and that
                // replaces the user's own restrictions. Users and groups of any other filter (e.g.
                // from the URL) only narrow what the user may see anyway.
                if (!empty($options['trustedfilter'])) {
                    if (is_array($filter->users)) {
                        $optionsfilterusers = $filter->users[0];
                    }
                    if (is_array($filter->groups)) {
                        $optionsfiltergroups = $filter->groups[0];
                    }
                }
                $optionseids = $filter->eids;
            }
        }

        // Filter sql.
        [$filtertables, $wheresearch, $sortorder, $whatcontent, $filterparams, $datalynxcontent] = $filter->get_sql($fields);

        // Named params array for the sql.
        $params = [];

        // USER filtering.
        $whereuser = '';
        if (isset($optionsfilterusers)) {
            // Datalynxview_field goes first.
            $whereuser = " AND e.userid = :{$this->sqlparams($params, 'userid', $optionsfilterusers)} ";
        } else {
            // Specific users requested: they narrow what the user may see.
            if (!empty($filter->users)) {
                [$inusers, $userparams] = $DB->get_in_or_equal(
                    $filter->users,
                    SQL_PARAMS_NAMED,
                    'users'
                );
                $whereuser .= " AND e.userid $inusers ";
                $params = array_merge($params, ['users' => $userparams]);
            }
            if (!$dlx->user_can_view_all_entries()) {
                // Include only the user's entries.
                $whereuser .= " AND e.userid = :{$this->sqlparams($params, 'userid', $USER->id)} ";
            } else {
                // Exclude guest/anonymous.
                if (!has_capability('mod/datalynx:viewanonymousentry', $dlx->context)) {
                    $whereuser .= " AND e.userid <> :{$this->sqlparams($params, 'guestid', 1)} ";
                }
            }
        }

        // GROUP filtering.
        $wheregroup = '';

        if (isset($optionsfiltergroups)) {
            // Datalynxview_field goes first.
            $wheregroup = " AND e.groupid = :{$this->sqlparams($params, 'groupid', $optionsfiltergroups)} ";
        } else {
            if ($dlx->currentgroup) {
                $wheregroup = " AND e.groupid = :{$this->sqlparams($params, 'groupid', $dlx->currentgroup)} ";
            } else if (
                $dlx->groupmode == SEPARATEGROUPS
                && !has_capability('moodle/site:accessallgroups', $dlx->context)
            ) {
                // Separate groups and the user is in no group: entries of no group and the own ones.
                $wheregroup = " AND (e.groupid = :{$this->sqlparams($params, 'nogroupid', 0)}
                                     OR e.userid = :{$this->sqlparams($params, 'groupuserid', $USER->id)}) ";
            }
            if (!$dlx->currentgroup) {
                // Specific groups requested: they narrow what the user may see.
                if (!empty($filter->groups)) {
                    [$ingroups, $groupparams] = $DB->get_in_or_equal(
                        $filter->groups,
                        SQL_PARAMS_NAMED,
                        'groups'
                    );
                    $wheregroup .= " AND e.groupid $ingroups ";
                    $params = array_merge($params, ['groups' => $groupparams]);
                }
            }
        }

        // APPROVE filtering.
        $whereapprove = '';
        if (
                $dlx->data->approval &&
                !has_capability('mod/datalynx:manageentries', $dlx->context)
        ) {
            if (isloggedin()) {
                $whereapprove = " AND (e.approved = :{$this->sqlparams($params, 'approved', 1)}
                                        OR e.userid = :{$this->sqlparams($params, 'userid', $USER->id)}) ";
            } else {
                $whereapprove = " AND e.approved = :{$this->sqlparams($params, 'approved', 1)} ";
            }
        }

        // STATUS filtering (visibility).
        $wherestatus = '';
        if (!has_capability('mod/datalynx:viewdrafts', $dlx->context)) {
            $wherestatus = " AND (e.status <> :{$this->sqlparams($params, 'status', datalynxfield_status::STATUS_DRAFT)}
                              OR  e.userid = :{$this->sqlparams($params, 'userid', $USER->id)}) ";
        }

        // Sql for fetching the entries.
        $userfields = fields::for_name()->including('idnumber', 'username', 'institution', 'department', 'email');
        $selectfields = $userfields->get_sql('u', false, '', 'uid')->selects;

        $what = ' DISTINCT ' .
                // Entry.
                ' e.id, e.approved, e.timecreated, e.timemodified, e.timesubmitted, e.userid, e.groupid, e.status ' .
                // User.
                $selectfields . ', ' .
                // Group (TODO g.description AS groupdesc need to be varchar for MSSQL).
                'g.name AS groupname, g.picture AS grouppic ' .
                // Content (including ratings and comments if required).
                $whatcontent;
        $count = ' COUNT(e.id) ';
        // The search joins content rows: one per matching field, and one per fieldgroup line.
        // Count each entry once, like the SELECT DISTINCT of the entries themselves (#293).
        $searchcountsql = ' COUNT(DISTINCT e.id) ';
        $tables = ' {datalynx_entries} e
                    JOIN {user} u ON u.id = e.userid
                    LEFT JOIN {groups} g ON g.id = e.groupid ';
        $wheredfid = " e.dataid = :{$this->sqlparams($params, 'dataid', $dlx->id())} ";
        $whereoptions = '';
        if (!empty($options['search'])) {
            foreach ($options['search'] as $key => $val) {
                $whereoptions .= " e.$key = :{$this->sqlparams($params, $key, $val)} ";
            }
        }

        if (isset($optionseids)) {
            // Datalynxview_field's entry-ids as an additional filter.
            // (= all entries which match the searched value).
            $eids = explode(",", $optionseids);
            [$ineids, $eidparams] = $DB->get_in_or_equal($eids, SQL_PARAMS_NAMED, 'eid');
            $whereoptions = " AND e.id $ineids ";
            $params = array_merge($params, ['eid' => $eidparams]);
        }

        $fromsql = " $tables $filtertables ";
        $wheresql = " $wheredfid $whereoptions $whereuser $wheregroup $whereapprove $wherestatus $wheresearch";
        $sqlselect = "SELECT $what FROM $fromsql WHERE $wheresql $sortorder";

        // Total number of entries the user is authorized to view (without additional filtering).
        $sqlmax = "SELECT $count FROM $tables WHERE $wheredfid $whereoptions $whereuser $wheregroup $whereapprove $wherestatus";
        // Number of entries in this particular view call (with filtering).
        $sqlcount = "SELECT $searchcountsql FROM $fromsql WHERE $wheresql";
        // Base params + search params.
        $baseparams = [];
        foreach ($params as $paramset) {
            $baseparams = array_merge($paramset, $baseparams);
        }
        $allparams = array_merge($baseparams, $filterparams);

        // Count prospective entries.
        if (empty($wheresearch)) {
            $maxcount = $searchcount = $DB->count_records_sql($sqlmax, $baseparams);
        } else {
            if ($maxcount = $DB->count_records_sql($sqlmax, $baseparams)) {
                $searchcount = $DB->count_records_sql($sqlcount, $allparams);
            } else {
                $searchcount = 0;
            }
        }

        // Initialize returned object.
        $entries = new stdClass();
        $entries->max = $maxcount;
        $entries->found = $searchcount;
        $entries->entries = null;

        if ($searchcount) {
            // If specific entries requested (eids).
            if (!empty($filter->eids) && !isset($optionseids)) {
                $eids = explode(",", $filter->eids);
                [$ineids, $eidparams] = $DB->get_in_or_equal($eids, SQL_PARAMS_NAMED, 'eid');
                $andwhereeid = " AND e.id $ineids ";

                $sqlselect = "SELECT $what $whatcontent
                              FROM $fromsql
                              WHERE $wheresql $andwhereeid $sortorder";

                if ($entries->entries = $DB->get_records_sql($sqlselect, $allparams + $eidparams)) {
                    // If one entry was requested get its position.
                    if (!is_array($filter->eids) || count($filter->eids) == 1) {
                        $sqlselect = "$sqlcount AND e.id $ineids";
                        $eidposition = $DB->get_records_sql($sqlselect, $allparams + $eidparams);

                        $filter->page = key($eidposition) - 1;
                    }
                }

                // Get perpage subset.
            } else {
                $perpage = $filter->perpage;
                if (!$filter->groupby && $perpage) {
                    // A random set (filter->selection == 1).
                    if (!empty($filter->selection)) {
                        // Get ids of found entries.
                        $sqlselect = "SELECT DISTINCT e.id FROM $fromsql WHERE $wheresql";
                        $entryids = $DB->get_records_sql($sqlselect, $allparams);
                        // Get a random subset of ids.
                        $randids = array_rand($entryids, min($perpage, count($entryids)));
                        // Get the entries.
                        [$insql, $paramids] = $DB->get_in_or_equal(
                            $randids,
                            SQL_PARAMS_NAMED,
                            'rand'
                        );
                        $andwhereids = " AND e.id $insql ";
                        $sqlselect = "SELECT $what FROM $fromsql WHERE $wheresql $andwhereids";
                        $entries->entries = $DB->get_records_sql($sqlselect, $allparams + $paramids);

                        // By page.
                    } else {
                        $page = isset($filter->page) ? $filter->page : 0;
                        $numpages = $searchcount > $perpage ? ceil($searchcount / $perpage) : 1;

                        if (isset($filter->onpage)) {
                            // First page.
                            if ($filter->onpage == self::SELECT_FIRST_PAGE) {
                                $page = 0;

                                // Last page.
                            } else {
                                if ($filter->onpage == self::SELECT_LAST_PAGE) {
                                    $page = $numpages - 1;

                                    // Next page.
                                } else {
                                    if ($filter->onpage == self::SELECT_NEXT_PAGE) {
                                        $page = $filter->page = ($page % $numpages);

                                        // Random page.
                                    } else {
                                        if ($filter->onpage == self::SELECT_RANDOM_PAGE) {
                                            $page = $numpages > 1 ? rand(0, ($numpages - 1)) : 0;
                                        }
                                    }
                                }
                            }
                        }
                        $entries->entries = $DB->get_records_sql($sqlselect, $allparams, $page * $perpage, $perpage);
                    }
                    // Get everything.
                } else {
                    $entries->entries = $DB->get_records_sql($sqlselect, $allparams);
                }
            }
            // Now get the contents if required and add it to the entry objects.
            if ($datalynxcontent && $entries->entries) {
                // Get the node content of the requested entries.
                [$fids, $fparams] = $DB->get_in_or_equal($datalynxcontent, SQL_PARAMS_NAMED);
                [$eids, $eparams] = $DB->get_in_or_equal(
                    array_keys($entries->entries),
                    SQL_PARAMS_NAMED
                );
                $params = array_merge($eparams, $fparams);
                // Fieldgroup lines are numbered in the order of their contents, so the order must be
                // stable: PostgreSQL returns updated rows last when no order is given (#353).
                $contents = $DB->get_records_select(
                    'datalynx_contents',
                    "entryid {$eids} AND fieldid {$fids}",
                    $params,
                    'id ASC'
                );
                // If we see multiple contents to one entry and field, build array with postfix _fieldgroup.
                foreach ($contents as $contentid => $content) {
                    $entry = $entries->entries[$content->entryid];

                    // Create the contentid part.
                    $fieldid = $content->fieldid;
                    $varcontentid = "c{$fieldid}_id";

                    // If this has multiples we see a fieldgroup. Set as array and append.
                    if (isset($entry->{$varcontentid})) {
                        $varcontentids = "c{$fieldid}_id_fieldgroup";
                        if (!isset($entry->{$varcontentids})) {
                            $entry->{$varcontentids} = [$entry->{$varcontentid}];
                        }
                        $entry->{$varcontentids}[] = $contentid;
                    } else {
                        $entry->{$varcontentid} = $contentid; // Normal case, only one content item.
                    }

                    // Create the content part(s) as one field can have multiple content values.
                    foreach ($fields[$fieldid]->get_content_parts() as $part) {
                        $varpart = "c{$fieldid}_$part";

                        // If this already exists we see a fieldgroup. Set as array and append.
                        if (isset($entry->{$varpart})) {
                            $varparts = "c{$fieldid}_{$part}_fieldgroup";
                            if (!isset($entry->{$varparts})) {
                                $entry->{$varparts} = [$entry->{$varpart}];
                            }
                            $entry->{$varparts}[] = $content->{$part};
                        } else {
                            $entry->{$varpart} = $content->{$part}; // Normal case, only one content item.
                        }
                    }
                    $entries->entries[$content->entryid] = $entry;
                }
            }
        }

        return $entries;
    }

    /**
     * get all entries created by the user with $userid
     *
     * @param integer $userid the user id of the user who created the entry (or was assigned as author of the entry)
     * @return stdClass
     * @throws coding_exception
     * @throws dml_exception
     */
    public function get_user_entries($userid = null): stdClass {
        global $USER;

        if (empty($userid)) {
            $userid = $USER->id;
        }
        return $this->get_entries(['search' => ['userid' => $userid]]);
    }

    /**
     * count number of entries
     *
     * @param boolean $filtered true for filtered only, false for total number of entries
     * @return int
     */
    public function get_count($filtered = false): int {
        if ($filtered) {
            return $this->entriesfiltercount;
        } else {
            return (!empty($this->entries) ? count($this->entries) : 0);
        }
    }

    /**
     * return entries
     *
     * @return array|null
     */
    public function entries(): ?array {
        return $this->entries;
    }

    /**
     * Retrieves stored files which are embedded in the current content
     * set_content must have been called
     *
     * @param array $fids
     * @return array of stored files
     * @throws coding_exception
     */
    public function get_embedded_files(array $fids): array {
        $files = [];

        if (!empty($fids) && !empty($this->entries)) {
            $fs = get_file_storage();
            foreach ($this->entries as $entry) {
                foreach ($fids as $fieldid) {
                    // Get the content id of the requested field.
                    $contentid = isset($entry->{"c{$fieldid}_id"}) ? $entry->{"c{$fieldid}_id"} : null;
                    // The field may not hold any content.
                    if ($contentid) {
                        // Retrieve the files (no dirs) from file area.
                        // TODO: MDL-66151 for Picture fields this does not distinguish between the images and their thumbs.
                        // But the view may not necessarily display both.
                        $files = array_merge(
                            $files,
                            $fs->get_area_files(
                                $this->dlx->context->id,
                                'mod_datalynx',
                                'content',
                                $contentid,
                                'sortorder, itemid, filepath, filename',
                                false
                            )
                        );
                    }
                }
            }
        }

        return $files;
    }

    /**
     * Returns an array of objects indexed by contentid.
     * entryid, fieldid, userid, firstname, lastname.
     *
     *
     * @param array $fids
     * @return array int[]
     */
    public function get_contentinfo(array $fids): array {
        $contentinfo = [];

        if (!empty($fids) && !empty($this->entries)) {
            foreach ($this->entries as $entry) {
                foreach ($fids as $fieldid) {
                    $contentid = isset($entry->{"c{$fieldid}_id"}) ? $entry->{"c{$fieldid}_id"} : null;
                    if ($contentid) {
                        $contentobject = new stdClass();
                        $contentobject->entryid = $entry->id;
                        $contentobject->fid = $fieldid;
                        $contentobject->userid = $entry->uid;
                        $contentobject->lastname = $entry->lastname;
                        $contentobject->firstname = $entry->firstname;
                        $contentinfo[$contentid] = $contentobject;
                    }
                }
            }
        }
        return $contentinfo;
    }

    /**
     * Print the page that asks the user to confirm an action on entries.
     *
     * @param string $action
     * @param array $entries the entries the action applies to, keyed by id
     */
    protected function print_action_confirmation(string $action, array $entries): void {
        global $OUTPUT, $PAGE;

        echo $OUTPUT->header();
        $continueparams = [$action => implode(',', array_keys($entries)),
                'sesskey' => sesskey(), 'confirmed' => true];
        // Preserve the post-action return URL (set by the reset action) across the
        // confirmation step so the redirect after processing lands on the right URL.
        // Cancel goes back there too (e.g. the edit form the reset was started from), not to the
        // listing of the view.
        $cancelurl = new moodle_url($PAGE->url);
        if ($returnurl = optional_param('returnurl', '', PARAM_LOCALURL)) {
            $continueparams['returnurl'] = $returnurl;
            $cancelurl = new moodle_url($returnurl);
        }
        // The action runs on the entries listed here, not in an edit form that was open.
        echo $OUTPUT->confirm(
            get_string("entriesconfirm$action", 'datalynx', count($entries)),
            new moodle_url(page_url::without_open_entries($PAGE->url), $continueparams),
            $cancelurl
        );
        echo $OUTPUT->footer();
    }

    /**
     * Whether a stored line of a fieldgroup held a value of the subfield before the update, so that
     * removing the line is a change of that subfield.
     *
     * @param datalynxfield_base|null $field the subfield
     * @param stdClass $entry the entry with the stored contents of the line as c{fieldid}_content…
     * @param int|string|null $line the line, or null for the single stored row
     * @return bool
     */
    private function line_held_value($field, stdClass $entry, $line): bool {
        if (!$field) {
            return false;
        }
        $row = new stdClass();
        foreach (['', '1', '2', '3', '4'] as $j) {
            $key = "c{$field->id()}_content{$j}";
            $value = $line === null ? ($entry->$key ?? null) : ($entry->{"{$key}_fieldgroup"}[$line] ?? null);
            $row->{"content{$j}"} = $value === null ? null : (string) $value;
        }
        return $field->row_holds_value($row);
    }

    /**
     * Whether update_content() inserted a new content row that holds no value of the field.
     *
     * @param datalynxfield_base $field
     * @param mixed $result what update_content() returned: true when unchanged, else the new row id or false
     * @return bool
     */
    private function is_new_empty_row($field, $result): bool {
        global $DB;
        if (!is_numeric($result) || is_bool($result)) {
            return false;
        }
        $row = $DB->get_record('datalynx_contents', ['id' => (int) $result]);
        return !$row || !$field->row_holds_value($row);
    }

    /**
     * Process entries when after editing content for saving into db
     *
     * An unconfirmed action prints a confirmation page and exits, unless $interactive is false.
     *
     * @param string $action
     * @param string|array $eids comma separated entry ids, or negative for new entries on update
     * @param null $data
     * @param bool $confirmed
     * @return array notificationstrings, list of processed ids
     */
    public function process_entries(string $action, $eids, $data = null, bool $confirmed = false): array {
        global $CFG, $DB, $USER;
        // The completion constants; a web page has them already, a CLI script or a task does not.
        require_once($CFG->libdir . '/completionlib.php');
        $dlx = $this->dlx;
        $errorstring = '';

        // Whether this submission edits fields flagged editable-after-final (whitelist set by the view).
        // Lets the owner of a final entry through the ownership gate; per-field filtering happens below.
        $allowfinaledit = ($action === 'update' && is_object($data) && !empty($data->editablefinalfieldids));

        $entries = [];
        // Some entries may be specified for action.
        if ($eids) {
            $importentryids = [];
            // Adding or updating entries.
            if ($action == 'update') {
                if (!is_array($eids)) {
                    // Adding new entries.
                    if ((int) $eids < 0) {
                        $eids = array_reverse(range($eids, -1));
                        // Editing existing entries.
                    } else {
                        $eids = explode(',', $eids);
                    }
                }

                // TODO: MDL-66151 Prepare counters for adding new entries.
                $addcount = 0;
                $addmax = $dlx->new_entries_left();

                // Prepare the entries to process.
                foreach ($eids as $eid) {
                    $entry = new stdClass();

                    // Existing entry from view.
                    if ($eid > 0 && isset($this->entries[$eid])) {
                        $entries[$eid] = $this->entries[$eid];

                        // TODO: MDL-66151 existing entry *not* from view (import).
                    } else {
                        if ($eid > 0) {
                            $importentryids[] = $eid;

                            // New entries $eid is the number of new entries.
                        } else {
                            if ($eid < 0) {
                                $addcount++;
                                if ($addmax == -1 || $addmax >= $addcount) {
                                    $entry->id = 0;
                                    $entry->groupid = $dlx->currentgroup;
                                    $entry->userid = $USER->id;
                                    $entries[$eid] = $entry;
                                }
                            }
                        }
                    }
                }

                // All other types of processing must refer to specific entry ids.
            } else {
                // The ids come from the request. Only tokens that are whole positive numbers reach
                // the query; anything else is dropped rather than coerced, so "5) OR (1=1" is no id.
                $ids = is_array($eids) ? $eids : explode(',', (string) $eids);
                $ids = array_filter(array_map(fn($id) => trim((string) $id), $ids), fn($id) => ctype_digit($id));
                $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
                if ($ids) {
                    [$insql, $inparams] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'eid');
                    $entries = $DB->get_records_select(
                        'datalynx_entries',
                        "dataid = :dataid AND id $insql",
                        ['dataid' => $dlx->id()] + $inparams
                    );
                }
            }

            if (!empty($importentryids)) {
                // The filter takes the ids as a comma separated string (see get_entries()).
                $filterdata = ['dataid' => $dlx->id(), 'eids' => implode(',', $importentryids)];
                $filter = new datalynx_filter((object) $filterdata);
                // With their stored contents, so saving updates the rows instead of adding new ones.
                $filter->contentfields = array_keys(array_filter($dlx->get_fields(), fn($field) => !$field::is_internal()));
                $entries += $this->get_entries(['filter' => $filter])->entries;
            }

            if ($entries) {
                foreach ($entries as $eid => $entry) {
                    // Reset must never be available once an entry reached final submission, regardless
                    // of role. This mirrors the hidden reset link and blocks crafted reset URLs.
                    if (
                            $action == 'reset' && isset($entry->status) &&
                            $entry->status == datalynxfield_status::STATUS_FINAL_SUBMISSION
                    ) {
                        unset($entries[$eid]);
                        $errorstring .= get_string('affectedid', 'mod_datalynx', $eid) . '<br>';
                        continue;
                    }
                    // Filter approvable entries.
                    if (
                            ($action == 'approve' || $action == 'disapprove') &&
                            !has_capability('mod/datalynx:approve', $dlx->context)
                    ) {
                        unset($entries[$eid]);
                        $capname = get_string('datalynx:approve', 'mod_datalynx');
                        $errorstring .= get_string('missingrequiredcapability', 'webservice', $capname);
                        $errorstring .= get_string('affectedid', 'mod_datalynx', $eid) . '<br>';
                        // Filter managable entries.
                    } else {
                        $allowed = $action === 'delete' ? $dlx->user_can_delete_entry($entry)
                            : $dlx->user_can_manage_entry($entry, $allowfinaledit);
                        if (!$allowed) {
                            unset($entries[$eid]);
                            $capname = get_string('updateentry', 'mod_datalynx');
                            $errorstring .= get_string('missingrequiredcapability', 'webservice', $capname);
                            $errorstring .= get_string('affectedid', 'mod_datalynx', $eid) . '<br>';
                        }
                    }
                }
            }
        }

        if (empty($entries)) {
            return [get_string("entrynoneforaction", 'datalynx') . '<br>' . $errorstring, ''];
        } else {
            if (!$confirmed) {
                if (!$this->interactive) {
                    return [get_string('confirmationrequired', 'datalynx'), ''];
                }
                $this->print_action_confirmation($action, $entries);
                exit(0);
            } else {
                $processed = [];
                $completiontype = COMPLETION_UNKNOWN;
                $strnotify = '';

                switch ($action) {
                    case 'update':
                        $completiontype = COMPLETION_UNKNOWN;
                        $strnotify = 'entriesupdated';

                        if (!is_null($data)) {
                            $fields = $dlx->get_fields();

                            // First parse the data to collate content in an array for each recognized field.
                            $contents = array_fill_keys(
                                array_keys($entries),
                                ['info' => [], 'fields' => [],
                                    ]
                            );
                            $entryinfo = [datalynxfield_entry::_ENTRY,
                                    datalynxfield_entrytime::_TIMECREATED,
                                    datalynxfield_entrytime::_TIMEMODIFIED,
                                    datalynxfield_approve::_APPROVED,
                                    datalynxfield_entryauthor::_USERID,
                                    datalynxfield_entryauthor::_USERNAME,
                                    datalynxfield_entrygroup::_GROUP,
                                    datalynxfield_status::_STATUS,
                            ];

                            $skipnotification = [];

                            // Iterate the data and extract entry and fields content.
                            foreach ($data as $name => $value) {
                                // Field values are named field_{fieldid}_{entryid}[...]; a key that only
                                // contains "field_" somewhere is not one.
                                if (strpos((string) $name, 'field_') === 0) {
                                    // If we don't see the iterator we are backwards compatible and fill with null.
                                    [, $fieldid, $entryid, $iterator] = array_pad(explode('_', $name, 4), 4, null);

                                    // Important, url appends _url, so only iterator if number.
                                    // TODO: MDL-66151 This should be fixed in url, use an array to store _url
                                    // and _alt, normalise that.
                                    if (!is_numeric($iterator)) {
                                        $iterator = null;
                                    } else {
                                        $iterator = intval($iterator);
                                    }

                                    if (array_key_exists($fieldid, $fields)) {
                                        $field = $fields[$fieldid];
                                    } else {
                                        continue;
                                    }
                                    // Entry info.
                                    if (in_array($fieldid, $entryinfo, true)) {
                                        // TODO: MDL-66151.
                                        if (
                                                $fieldid == datalynxfield_entryauthor::_USERID ||
                                                $fieldid == datalynxfield_entryauthor::_USERNAME
                                        ) {
                                            $entryvar = 'userid';
                                        } else {
                                            $entryvar = $field->get_internalname();
                                        }
                                        if (
                                                $fieldid == datalynxfield_status::_STATUS &&
                                                $value == datalynxfield_status::STATUS_DRAFT
                                        ) {
                                            $skipnotification[] = $entryid;
                                        }

                                        $contents[$entryid]['info'][$entryvar] = $value;

                                        // Entry content.
                                    } else {
                                        if (
                                                !array_key_exists(
                                                    $fieldid,
                                                    $contents[$entryid]['fields']
                                                )
                                        ) {
                                            $contents[$entryid]['fields'][$fieldid] = $field->get_content_from_data(
                                                $entryid,
                                                $data
                                            );
                                        }
                                    }
                                }
                            }

                            $firstentryid = min(array_keys($contents));
                            $bulkeditfields = [];
                            foreach ($contents[$firstentryid]['fields'] as $fieldid => $value) {
                                if (optional_param("field_{$fieldid}_bulkedit", 0, PARAM_BOOL)) {
                                    $bulkeditfields[] = $fieldid;
                                }
                            }
                            $newcontents = [];

                            foreach ($contents as $entryid => $oldcontent) {
                                $newcontents[$entryid] = [];
                                if ($entryid != $firstentryid) {
                                    $newcontents[$entryid]['info'] = $oldcontent['info'];
                                    $newfields = [];
                                    foreach ($contents[$entryid]['fields'] as $fieldid => $value) {
                                        if (array_search($fieldid, $bulkeditfields) !== false) {
                                            $newfields[$fieldid] = $contents[$firstentryid]['fields'][$fieldid];
                                        } else {
                                            if (array_key_exists($fieldid, $oldcontent['fields'])) {
                                                // If no values are updated just copy old values.
                                                $newfields[$fieldid] = $oldcontent['fields'][$fieldid];
                                            }
                                        }
                                    }
                                    $newcontents[$entryid]['fields'] = $newfields;
                                } else {
                                    $newcontents[$entryid] = $oldcontent;
                                }
                            }
                            $contents = $newcontents;

                            // Now update entry and contents TODO: MDL-66151 TEAM_CHANGED - check this!
                            $addorupdate = '';
                            foreach ($entries as $eid => $entry) {
                                if ($eid > 0) {
                                    // Find current state of entry in db.
                                    $entrystatus = $DB->get_field(
                                        'datalynx_entries',
                                        'status',
                                        ['id' => $eid],
                                        'MUST_EXIST'
                                    );
                                    if (
                                            $entrystatus == datalynxfield_status::STATUS_FINAL_SUBMISSION
                                            && !has_capability('mod/datalynx:editfinalsubmission', $this->dlx->context)
                                    ) {
                                        // Final-submission lock. Never change the status, and persist only the
                                        // fields explicitly flagged "editable after final submission" by the
                                        // submitting view. This is the authoritative server-side guard and does
                                        // not trust the posted form. With no whitelist the entry stays fully
                                        // locked, preserving the historical behaviour.
                                        unset($contents[$eid]['info']['status']);
                                        $allowedfields = isset($data->editablefinalfieldids)
                                                ? array_map('intval', (array) $data->editablefinalfieldids) : [];
                                        if (empty($allowedfields)) {
                                            continue; // Nothing may be edited while final.
                                        }
                                        if (!empty($contents[$eid]['fields'])) {
                                            foreach (array_keys($contents[$eid]['fields']) as $fid) {
                                                if (!in_array((int) $fid, $allowedfields, true)) {
                                                    unset($contents[$eid]['fields'][$fid]);
                                                }
                                            }
                                        }
                                    }
                                }

                                // Capture the stored internal values before update_entry() overwrites them, so we
                                // can detect changes to internal fields (status, approved). These fields live in
                                // ['info'], not ['fields'], so the content loop below never sees them; without this
                                // a pure status change would leave changed_field_ids empty and any "only trigger when
                                // this field changes" notification rule keyed on the status field would never fire.
                                $oldstatus = isset($entry->status) ? (int) $entry->status : null;
                                $oldapproved = isset($entry->approved) ? (int) $entry->approved : null;

                                if ($entry->id = $this->update_entry($entry, $contents[$eid]['info'], true, $allowfinaledit)) {
                                    // Lines of fieldgroups as posted: fieldgroup => line => content ids and
                                    // whether any subfield of the line has a value.
                                    $fglines = [];
                                    $changedfields = []; // Track field IDs whose content changed.

                                    // Record changes to internal fields under their field id so they appear in
                                    // changed_field_ids alongside ordinary content fields. The ['info'] array is keyed
                                    // by the field's internalname ('status', 'approved'); map back to the field id used
                                    // by rules (datalynxfield_status::_STATUS = 'status', _APPROVED = 'approve').
                                    // Compared with what update_entry() saved, not with what was posted:
                                    // only managers' approval values are taken, and an update can reset
                                    // the approval (APPROVAL_ON_UPDATE) without any posted value.
                                    if ($oldstatus !== null && (int) ($entry->status ?? 0) !== $oldstatus) {
                                        $changedfields[datalynxfield_status::_STATUS] = true;
                                    }
                                    if ($oldapproved !== null && (int) ($entry->approved ?? 0) !== $oldapproved) {
                                        $changedfields[datalynxfield_approve::_APPROVED] = true;
                                    }

                                    // Variable $eid should be different from $entryid only in new entries.
                                    // Iterate through all the fields part of an entry and a fieldgroup. Field by field.
                                    foreach ($contents[$eid]['fields'] as $fieldid => $content) {
                                        // If we see a fieldgroup we split and reset the content.
                                        // The marker 'fieldgroup_{id}' => true; strict, any other value is no marker.
                                        $fieldgroup = array_search(true, $content, true);
                                        if (is_string($fieldgroup) && strpos($fieldgroup, "fieldgroup") === 0) {
                                            // TODO: MDL-66151 Rewrite this for fieldgroup_id instead of fieldgroup.
                                            // Use $fieldgroup.
                                            // How many lines were visible to the user, store only those.

                                            $fieldname = "field_{$fieldid}_{$eid}";
                                            // Split $content and generate temporary content.
                                            // Look for all content_names like _url or _alt.
                                            $tempcontent = [];

                                            foreach ($content as $key => $value) {
                                                // Only add keys that start with our expected pattern to tempcontent.
                                                // Pattern of submitted field content.
                                                if (strpos($key, 'fieldgroup_') === 0) {
                                                    continue;
                                                }

                                                // Skip _alt from url, this does corrupt updating.
                                                if (!substr_compare($key, "_alt", -4, 4)) {
                                                    continue;
                                                }

                                                $getlinenumber = explode("_", $key);
                                                // Line number is the 6th element of the array.
                                                if (!isset($getlinenumber[5])) {
                                                    // Skip keys that don't match the fieldgroup key format.
                                                    continue;
                                                }
                                                $i = $getlinenumber[5];

                                                $fieldcontentpattern = "{$fieldname}_{$fieldgroup}_{$i}";
                                                if (0 !== strpos($key, $fieldcontentpattern)) {
                                                    continue;
                                                }

                                                // If we found sth. relevant, split it up and rebuild key.
                                                // Either it has content_name after the iterator or not.
                                                $contentname = explode("{$fieldcontentpattern}_", $key);
                                                if (isset($contentname[1])) {
                                                    $tempcontent[$contentname[1]] = $value; // No need for fieldname.
                                                } else {
                                                    $tempcontent[$fieldname] = $value;
                                                }

                                                // We know this is a fieldgroup but there is only one line set.
                                                if (
                                                        !isset($entry->{"c{$fieldid}_id_fieldgroup"})
                                                        && isset($entry->{"c{$fieldid}_id"})
                                                ) {
                                                    $entry->{"c{$fieldid}_id_fieldgroup"}[0] = $entry->{"c{$fieldid}_id"};
                                                    // Keep the stored values of that line too, so an unchanged line is
                                                    // compared with them and not with nothing.
                                                    foreach (['', '1', '2', '3', '4'] as $j) {
                                                        if (isset($entry->{"c{$fieldid}_content{$j}"})) {
                                                            $entry->{"c{$fieldid}_content{$j}_fieldgroup"}[0] =
                                                                    $entry->{"c{$fieldid}_content{$j}"};
                                                        }
                                                    }
                                                }

                                                // Split $entry and overwrite entry content.
                                                $entry->{"c{$fieldid}_id"} = $entry->{"c{$fieldid}_content"} = null;
                                                if (isset($entry->{"c{$fieldid}_id_fieldgroup"}[$i])) {
                                                    $entry->{"c{$fieldid}_id"} = $entry->{"c{$fieldid}_id_fieldgroup"}[$i];
                                                }
                                                if (isset($entry->{"c{$fieldid}_content_fieldgroup"}[$i])) {
                                                    $entry->{"c{$fieldid}_content"} =
                                                            $entry->{"c{$fieldid}_content_fieldgroup"}[$i];
                                                }

                                                /* Loop all fields like _content1 and _content2.
                                                   TODO: MDL-66151 Test this. And rewrite in order to avoid loops.
                                                   Define what content is used in the field class. */
                                                for ($j = 1; $j <= 4; $j++) {
                                                    if (isset($entry->{"c{$fieldid}_content{$j}_fieldgroup"}[$i])) {
                                                        $entry->{"c{$fieldid}_content{$j}"} =
                                                                $entry->{"c{$fieldid}_content{$j}_fieldgroup"}[$i];
                                                    }
                                                }
                                                // Pass tempstuff to updatecontent.
                                                // TODO: MDL-66151 This relies on the correctness of the field classes
                                                // update content.
                                                $newcontentid = $fields[$fieldid]->update_content($entry, $tempcontent);
                                                // Whether this is a change is decided per line below: a line without
                                                // any value is removed again, and is a change only if it held values.
                                                // A new row without a value (an empty subfield of a filled line) is no change.
                                                if (
                                                    $newcontentid !== true
                                                    && !$this->is_new_empty_row($fields[$fieldid], $newcontentid)
                                                ) {
                                                    $fglines[$fieldgroup][$i]['changed'][$fieldid] = true;
                                                }

                                                // Remember the line's content ids and whether it has a value, so
                                                // lines without any value can be removed below.
                                                if (!isset($fglines[$fieldgroup][$i]['hasvalue'])) {
                                                    $group = $fields[(int) substr($fieldgroup, strlen('fieldgroup_'))];
                                                    $fglines[$fieldgroup][$i]['hasvalue'] =
                                                        $group->line_has_value($eid, (int) $i, $data);
                                                }
                                                if (isset($entry->{"c{$fieldid}_id_fieldgroup"}[$i])) {
                                                    $fglines[$fieldgroup][$i]['contentids'][] =
                                                            $entry->{"c{$fieldid}_id_fieldgroup"}[$i];
                                                }
                                                if (is_numeric($newcontentid) && !is_bool($newcontentid)) {
                                                    $fglines[$fieldgroup][$i]['contentids'][] = $newcontentid;
                                                }
                                            }
                                        } else {
                                            // Keep behaviour if no fieldgroup is detected.
                                            $field = $fields[$fieldid];
                                            $hadvalue = !empty($entry->{"c{$fieldid}_id"})
                                                && !$field->is_stored_content_empty($entry->{"c{$fieldid}_content"} ?? null);
                                            $updateresult = $field->update_content($entry, $content);
                                            // A missing row means no value: a row that holds only the
                                            // field's empty content goes, and is a change only if
                                            // there was a value before.
                                            if (!$field::is_internal() && $field->drop_empty_content((int) $entry->id)) {
                                                if ($hadvalue) {
                                                    $changedfields[$fieldid] = true;
                                                }
                                            } else if ($updateresult !== true) {
                                                $changedfields[$fieldid] = true;
                                            }
                                        }
                                    }

                                    // Remove the lines of a fieldgroup in which no subfield has a value. The whole
                                    // line goes, including subfields that posted nothing (e.g. a disabled date),
                                    // so the subfields' lines stay aligned.
                                    $deletedcontentids = [];
                                    foreach ($fglines as $fieldgroup => $lines) {
                                        $groupid = (int) substr($fieldgroup, strlen('fieldgroup_'));
                                        $subfieldids = [];
                                        if (isset($fields[$groupid]) && $fields[$groupid] instanceof fieldgroup_field) {
                                            $subfieldids = $fields[$groupid]->get_subfield_ids();
                                        }
                                        foreach ($lines as $i => $line) {
                                            if (!empty($line['hasvalue'])) {
                                                $changedfields += $line['changed'] ?? [];
                                                continue;
                                            }
                                            $contentids = $line['contentids'] ?? [];
                                            foreach ($subfieldids as $subfieldid) {
                                                if (isset($entry->{"c{$subfieldid}_id_fieldgroup"}[$i])) {
                                                    $contentids[] = $entry->{"c{$subfieldid}_id_fieldgroup"}[$i];
                                                    // Removing a line that held a value of the subfield is a change.
                                                    if ($this->line_held_value($fields[$subfieldid] ?? null, $entry, $i)) {
                                                        $changedfields[$subfieldid] = true;
                                                    }
                                                } else if (
                                                        $i == 0 && !empty($entry->{"c{$subfieldid}_id"})
                                                        && !isset($contents[$eid]['fields'][$subfieldid])
                                                ) {
                                                    // A subfield that posted nothing still holds its single row.
                                                    $contentids[] = $entry->{"c{$subfieldid}_id"};
                                                    if ($this->line_held_value($fields[$subfieldid] ?? null, $entry, null)) {
                                                        $changedfields[$subfieldid] = true;
                                                    }
                                                }
                                            }
                                            $deletedcontentids = array_merge($deletedcontentids, $contentids);
                                        }
                                    }
                                    $deletedcontentids = array_unique(array_filter(array_map('intval', $deletedcontentids)));
                                    if ($deletedcontentids) {
                                        [$insql, $inparams] = $DB->get_in_or_equal($deletedcontentids);
                                        $DB->delete_records_select('datalynx_contents', "id $insql", $inparams);
                                    }
                                    $entry->changed_field_ids = array_keys($changedfields);
                                    $processed[$entry->id] = $entry;

                                    if (!$addorupdate) {
                                        $addorupdate = $eid < 0 ? 'added' : 'updated';
                                    }
                                }
                            }
                            if ($processed) {
                                $eventdata = (object) ['items' => $processed];
                                $dlx->events_trigger("entry$addorupdate", $eventdata);
                            }
                        }
                        break;

                    case 'duplicate':
                        $completiontype = COMPLETION_COMPLETE;
                        foreach ($entries as $entry) {
                            // Can user add anymore entries?
                            if (!$dlx->user_can_manage_entry()) {
                                // TODO: MDL-66151 notify something.
                                break;
                            }

                            // Get content of entry to duplicate.
                            $contents = $DB->get_records('datalynx_contents', ['entryid' => $entry->id]);

                            // Add a duplicated entry and content.
                            $newentry = $entry;
                            $newentry->userid = $USER->id;
                            $newentry->dataid = $dlx->id();
                            $newentry->groupid = $dlx->currentgroup;
                            $newentry->timecreated = $newentry->timemodified = $this->current_time();

                            if (
                                    $dlx->data->approval &&
                                    !has_capability('mod/datalynx:approve', $dlx->context)
                            ) {
                                $newentry->approved = 0;
                            }
                            $newentry->id = $DB->insert_record('datalynx_entries', $newentry);

                            foreach ($contents as $content) {
                                $newcontent = $content;
                                $newcontent->entryid = $newentry->id;
                                if (!$DB->insert_record('datalynx_contents', $newcontent)) {
                                    throw new moodle_exception(
                                        'cannotinsertrecord',
                                        null,
                                        null,
                                        $newentry->id
                                    );
                                }
                            }
                            $processed[$newentry->id] = $newentry;
                        }

                        if ($processed) {
                            $eventdata = (object) ['items' => $processed];
                            $dlx->events_trigger("entryadded", $eventdata);
                        }

                        $strnotify = 'entriesduplicated';
                        break;

                    case 'approve':
                        $completiontype = COMPLETION_COMPLETE;
                        // Approvable entries should be filtered above.
                        $entryids = array_keys($entries);
                        $ids = implode(',', $entryids);
                        $DB->set_field_select(
                            'datalynx_entries',
                            'approved',
                            1,
                            " dataid = ? AND id IN ($ids) ",
                            [$dlx->id()]
                        );
                        $processed = $entries;

                        $processed += $this->create_approved_entries_for_team($entryids);

                        if ($processed) {
                            $eventdata = (object) ['items' => $processed];
                            $dlx->events_trigger("entryapproved", $eventdata);
                        }

                        $strnotify = 'entriesapproved';
                        break;

                    case 'disapprove':
                        // An entry that is no longer approved may no longer count towards completion.
                        $completiontype = COMPLETION_INCOMPLETE;
                        // Disapprovable entries should be filtered above.
                        $entryids = array_keys($entries);
                        $ids = implode(',', $entryids);
                        $DB->set_field_select(
                            'datalynx_entries',
                            'approved',
                            0,
                            " dataid = ? AND id IN ($ids) ",
                            [$dlx->id()]
                        );
                        $processed = $entries;
                        if ($processed) {
                            $eventdata = (object) ['items' => $processed];
                            $dlx->events_trigger("entrydisapproved", $eventdata);
                        }

                        $strnotify = 'entriesdisapproved';
                        break;

                    case 'delete':
                        $completiontype = COMPLETION_INCOMPLETE;
                        // Deletable entries should be filtered above.
                        $ledger = new \mod_datalynx\local\rule\match_ledger($dlx->id(), '');
                        foreach ($entries as $entry) {
                            $fields = $dlx->get_fields();
                            foreach ($fields as $field) {
                                $field->delete_content($entry->id);
                            }

                            // Entry ids are reused, so a pair naming a deleted entry has to go
                            // here rather than only when a rule happens to listen for deletions.
                            $ledger->forget_entry((int) $entry->id);

                            $DB->delete_records('datalynx_entries', ['id' => $entry->id]);
                            $processed[$entry->id] = $entry;
                        }
                        if ($processed) {
                            $eventdata = (object) ['items' => $processed];
                            $dlx->events_trigger("entrydeleted", $eventdata);
                        }

                        $strnotify = 'entriesdeleted';
                        break;

                    case 'reset':
                        $completiontype = COMPLETION_INCOMPLETE;
                        // Wipe all saved field data but keep the entry record, returning it to a clean
                        // draft state. This lets a user safely change a locked single-choice value.
                        foreach ($entries as $entry) {
                            foreach ($dlx->get_fields() as $field) {
                                $field->delete_content($entry->id);
                            }
                            $DB->update_record('datalynx_entries', (object) [
                                'id' => $entry->id,
                                'status' => datalynxfield_status::STATUS_DRAFT,
                                'approved' => 0,
                                'timesubmitted' => null,
                                'timemodified' => time(),
                            ]);
                            // Back to the state of a new entry: the rules that set initial values
                            // on creation (e.g. a workflow status) set them again.
                            (new \mod_datalynx\local\rule\manager($dlx))->reapply_creation_rules((int) $entry->id);
                            $processed[$entry->id] = $entry;
                        }
                        if ($processed) {
                            $eventdata = (object) ['items' => $processed];
                            $dlx->events_trigger("entryupdated", $eventdata);
                        }

                        $strnotify = 'entriesreset';
                        break;

                    default:
                        break;
                }

                if ($processed) {
                    // Update completion state.
                    $completion = new completion_info($dlx->course);
                    if (
                            $completion->is_enabled($dlx->cm) &&
                            $dlx->cm->completion == COMPLETION_TRACKING_AUTOMATIC &&
                            $dlx->data->completionentries
                    ) {
                        foreach ($processed as $entry) {
                            $completion->update_state($dlx->cm, $completiontype, $entry->userid);
                        }
                    }
                    $strnotify = get_string($strnotify, 'datalynx', count($processed));
                } else {
                    $strnotify = get_string($strnotify, 'datalynx', get_string('no'));
                }

                return [$strnotify . $errorstring, array_keys($processed)];
            }
        }
    }

    /**
     * Creates copies of approved entries for each selected team member that doesn't have one.
     * If an entry exists the contents will be copied into it in order to maintain consistency.
     *
     * @param array $entryids An array containing IDs of entries to create approved entries from
     * @return array An array of processed and/or added entries (id => entry)
     */
    public function create_approved_entries_for_team(array $entryids): array {
        global $DB;
        $dlx = $this->dlx;

        $fields = $dlx->get_fields();
        $teamfield = false;
        foreach ($fields as $field) {
            if ($field->type == 'teammemberselect' && $field->referencefieldid && !$field->is_fieldgroup_subfield()) {
                $teamfield = $field;
                break;
            }
        }

        $processed = [];

        if ($teamfield) {
            foreach ($entryids as $entryid) {
                $oldcontents = $contents = $DB->get_records(
                    'datalynx_contents',
                    ['entryid' => $entryid]
                );

                $teammemberids = json_decode(
                    $DB->get_field(
                        'datalynx_contents',
                        'content',
                        ['entryid' => $entryid, 'fieldid' => $teamfield->id()]
                    ),
                    true
                );

                if ($teamfield->referencefieldid != -1) {
                    $sqllike = $DB->sql_like('dc.content', ':content', false);
                    $likecontent = '';
                    foreach ($contents as $content) {
                        if ($content->fieldid == $teamfield->referencefieldid) {
                            $likecontent = $content->content;
                            break;
                        }
                    }
                } else {
                    $sqllike = '1';
                    $likecontent = '';
                }

                $entry = $DB->get_record('datalynx_entries', ['id' => $entryid]);
                $userid = $entry->userid;

                foreach ($teammemberids as $teammemberid) {
                    if (!$teammemberid) {
                        continue;
                    }

                    $newteammemberids = array_diff($teammemberids, [$teammemberid]);
                    $newteammemberids[] = $userid;
                    // Keep the canonical integer form (see field::format_content()).
                    $newteammemberids = array_values(array_map('intval', $newteammemberids));

                    if ($teamfield->referencefieldid != -1) {
                        $query = "SELECT DISTINCT de.id
                                FROM {datalynx_entries} de
                          INNER JOIN {datalynx_contents} dc ON de.id = dc.entryid
                               WHERE de.dataid = :dataid
                                 AND de.userid = :userid
                                 AND dc.fieldid = :fieldid
                                 AND $sqllike";
                        $existingentryid = $DB->get_field_sql(
                            $query,
                            ['dataid' => $dlx->id(), 'userid' => $teammemberid,
                                        'fieldid' => $teamfield->referencefieldid,
                                        'content' => $likecontent,
                                ]
                        );
                    } else {
                        $existingentryid = false;
                    }

                    if ($existingentryid) {
                        $existingentry = $DB->get_record(
                            'datalynx_entries',
                            ['id' => $existingentryid]
                        );
                        $existingentry->approved = 1;
                        foreach ($contents as $content) {
                            $newcontent = clone $content;
                            if ($content->fieldid == $teamfield->id()) {
                                $newcontent->content = json_encode($newteammemberids);
                            }
                            $DB->set_field(
                                'datalynx_contents',
                                'content',
                                $newcontent->content,
                                ['entryid' => $existingentry->id,
                                            'fieldid' => $newcontent->fieldid,
                                    ]
                            );
                        }
                        $DB->update_record('datalynx_entries', $existingentry);
                        $processed[$existingentry->id] = $existingentry;
                    } else {
                        $newentry = clone $entry;
                        $newentry->userid = $teammemberid;
                        $newentry->dataid = $dlx->id();
                        $newentry->groupid = $dlx->currentgroup;
                        $newentry->timecreated = $newentry->timemodified = $this->current_time();
                        $newentry->approved = 1;
                        $newentry->id = $DB->insert_record('datalynx_entries', $newentry);

                        foreach ($contents as $content) {
                            $newcontent = clone $content;
                            if ($content->fieldid == $teamfield->id()) {
                                $newcontent->content = json_encode($newteammemberids);
                            }

                            $newcontent->entryid = $newentry->id;
                            $DB->insert_record('datalynx_contents', $newcontent);
                        }

                        $processed[$newentry->id] = $newentry;
                    }
                }

                $DB->update_record('datalynx_entries', $entry);

                foreach ($oldcontents as $content) {
                    $content->entryid = $entry->id;
                    $DB->update_record('datalynx_contents', $content);
                }
            }
        }

        return $processed;
    }

    /**
     * Update an entry.
     *
     * @param object $entry
     * @param array $data
     * @param boolean $updatetime
     * @param boolean $allowfinalfieldedit
     * @return int|string|false <boolean, number>
     */
    public function update_entry($entry, $data = null, $updatetime = true, $allowfinalfieldedit = false): int|string|false {
        global $CFG, $DB, $USER;

        $dlx = $this->dlx;

        // The status is decided once below, from the submitted value only if it is a status.
        $previousstatus = $entry->status ?? null;
        if ($data && has_capability('mod/datalynx:manageentries', $dlx->context)) {
            foreach ($data as $key => $value) {
                if ($key === 'status') {
                    continue;
                }
                if ($key == 'name') {
                    $entry->userid = $value;
                } else {
                    $entry->{$key} = $value;
                }
                if ($key == 'timemodified') {
                    $updatetime = false;
                }
            }
        }

        // Update existing entry (only authenticated users).
        if ($entry->id > 0) {
            if ($dlx->user_can_manage_entry($entry, $allowfinalfieldedit)) {
                // Just in case two forms are open.
                if (
                        !has_capability('mod/datalynx:approve', $dlx->context)
                        && ($dlx->data->approval == mod_datalynx\datalynx::APPROVAL_ON_UPDATE)
                ) {
                    $entry->approved = 0;
                }

                $oldapproved = $DB->get_field(
                    'datalynx_entries',
                    'approved',
                    ['id' => $entry->id]
                );
                $newapproved = isset($entry->approved) ? $entry->approved : 0;

                if ($updatetime) {
                    $entry->timemodified = $this->current_time();
                }

                $entry->status = datalynxfield_status::to_status($data['status'] ?? null) ?? $previousstatus;

                // Stamp the final-submission date exactly once and never overwrite it afterwards.
                $oldsubmitted = $DB->get_field('datalynx_entries', 'timesubmitted', ['id' => $entry->id]);
                if (
                    empty($oldsubmitted)
                        && (int) $entry->status === datalynxfield_status::STATUS_FINAL_SUBMISSION
                ) {
                    $entry->timesubmitted = $this->current_time();
                } else {
                    // Preserve the stored value; never let a later save change it.
                    $entry->timesubmitted = !empty($oldsubmitted) ? $oldsubmitted : null;
                }

                if ($DB->update_record('datalynx_entries', $entry)) {
                    if (!$oldapproved && $newapproved) {
                        $this->create_approved_entries_for_team([$entry->id]);
                    }
                    return $entry->id;
                } else {
                    return false;
                }
            }

            // Add new entry (authenticated or anonymous (if enabled)).
        } else {
            if ($dlx->user_can_manage_entry(null)) {
                // Identify non-logged-in users (in anonymous entries) as guests.
                $userid = empty($USER->id) ? $CFG->siteguest : $USER->id;
                $entry->dataid = $dlx->id();
                $entry->userid = !empty($entry->userid) ? $entry->userid : $userid;
                if (!isset($entry->groupid)) {
                    $entry->groupid = $dlx->currentgroup;
                }
                if (!isset($entry->timecreated)) {
                    $entry->timecreated = $this->current_time();
                }
                if (!isset($entry->timemodified)) {
                    $entry->timemodified = $this->current_time();
                }
                $entry->status = datalynxfield_status::to_status($data['status'] ?? null)
                    ?? datalynxfield_status::to_status($previousstatus)
                    ?? datalynxfield_status::STATUS_NOT_SET;
                // Stamp the final-submission date if the entry is created directly as final.
                if ((int) $entry->status === datalynxfield_status::STATUS_FINAL_SUBMISSION) {
                    $entry->timesubmitted = $this->current_time();
                } else {
                    $entry->timesubmitted = null;
                }
                $entryid = $DB->insert_record('datalynx_entries', $entry);
                if (isset($entry->approved) && $entry->approved) {
                    $this->create_approved_entries_for_team([$entryid]);
                }
                return $entryid;
            }
        }

        return false;
    }

    /**
     * Get sql params.
     *
     * @param array $params
     * @param string $param
     * @param string $value
     * @return string
     */
    private function sqlparams(&$params, $param, $value): string {
        if (!array_key_exists($param, $params)) {
            $params[$param] = [];
        }

        $p = count($params[$param]);
        $params[$param][$param . $p] = $value;
        return $param . $p;
    }
}
