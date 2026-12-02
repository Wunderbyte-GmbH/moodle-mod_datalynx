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

/**
 * Search area for mod_datalynx activities.
 *
 * @package    mod_datalynx
 * @copyright  2019 Michael Pollak <moodle@michaelpollak.org>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * This is heavily based on mod_book and mod_data, thank you.
 */

namespace mod_datalynx\search;

use context;
use context_module;
use core_search\base_mod;
use core_search\document;
use core_search\document_factory;
use core_search\manager;
use dml_exception;
use dml_missing_record_exception;
use moodle_recordset;
use mod_datalynx\datalynx;
use mod_datalynx\local\datalynx_entries;
use mod_datalynx\local\field\datalynxfield_behavior;
use mod_datalynx\local\filter\datalynx_filter;
use moodle_url;
use stdClass;

/**
 * Search area for mod_datalynx activity entries.
 *
 * @package    mod_datalynx
 * @copyright  2019 Michael Pollak <moodle@michaelpollak.org>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class entry extends base_mod {
    /**
     * @var array Cache of datalynx entries.
     */
    protected array $entriesdata = [];

    /**
     * @var array Cache of the indexable field ids per datalynx id.
     */
    protected array $indexablefields = [];

    /**
     * Returns a recordset with all required entry information.
     *
     * @param int $modifiedfrom timestamp
     * @param ?context $context Optional context to restrict scope of returned results
     * @return ?moodle_recordset Recordset (or null if no results)
     */
    public function get_document_recordset($modifiedfrom = 0, ?context $context = null) {
        global $DB;

         [$contextjoin, $contextparams] = $this->get_context_restriction_sql(
             $context,
             'datalynx',
             'dl',
             SQL_PARAMS_NAMED
         );
        if ($contextjoin === null) {
            return null;
        }

        $sql = "SELECT de.*, dl.course
                FROM {datalynx_entries} de
                JOIN {datalynx} dl ON dl.id = de.dataid $contextjoin
                WHERE de.timemodified >= :timemodified ORDER BY de.timemodified ASC";

        return $DB->get_recordset_sql($sql, array_merge($contextparams, ['timemodified' => $modifiedfrom]));
    }

    /**
     * Returns the documents associated with this entry id.
     *
     * @param stdClass $entry
     * @param array    $options
     * @return document
     */
    public function get_document($entry, $options = []) {
        try {
            $cm = $this->get_cm('datalynx', $entry->dataid, $entry->course);
            $context = context_module::instance($cm->id);
        } catch (dml_missing_record_exception $ex) {
            // Notify it as we run here as admin, we should see everything.
            debugging('Error retrieving mod_data ' . $entry->id . ' document, not all required data is available: ' .
                $ex->getMessage(), DEBUG_DEVELOPER);
        } catch (dml_exception $ex) {
            // Notify it as we run here as admin, we should see everything.
            debugging('Error retrieving mod_datalynx' . $entry->id . ' document: ' . $ex->getMessage(), DEBUG_DEVELOPER);
        }

        // Prepare associative array with data from DB.
        $doc = document_factory::instance($entry->id, $this->componentname, $this->areaname);
        $doc->set('contextid', $context->id);
        $doc->set('courseid', $entry->course);
        $doc->set('userid', $entry->userid);
        if ($entry->groupid > 0) {
            $doc->set('groupid', $entry->groupid);
        }
        $doc->set('owneruserid', manager::NO_OWNER_ID);
        $doc->set('modified', $entry->timemodified);

        $indexfields = $this->get_fields_for_entries($entry);

        if (count($indexfields) < 1) {
            return false;
        }

        $doc->set('title', $indexfields[0]);
        $doc->set('content', ''); // Content needs to be defined even if we only see a single field.

        if (isset($indexfields[1])) {
            $doc->set('content', $indexfields[1]);
        }

        if (isset($indexfields[2])) {
            $doc->set('description1', $indexfields[2]);
        }

        if (isset($indexfields[3])) {
            $doc->set('description2', $indexfields[3]);
        }

        return $doc;
    }

    /**
     * Check if the current user has access.
     *
     * @throws dml_missing_record_exception
     * @throws dml_exception
     * @param int $id
     * @return bool
     */
    public function check_access($id) {
        global $DB;

        if (isguestuser()) {
            return manager::ACCESS_DENIED;
        }

        $sql = "SELECT de.*, dl.*
                FROM {datalynx_entries} de
                JOIN {datalynx} dl ON dl.id = de.dataid
                WHERE de.id = ?";

        $entry = $DB->get_record_sql($sql, [$id], IGNORE_MISSING);

        if (!$entry) {
            return manager::ACCESS_DELETED;
        }

        $cm = $this->get_cm('datalynx', $entry->dataid, $entry->course);
        $context = context_module::instance($cm->id);

        if (!has_capability('mod/datalynx:viewentry', $context)) {
            return manager::ACCESS_DENIED;
        }

        // The entry as the user may see it: drafts, approval, groups and "own entries only" apply as
        // in every list of entries.
        $dlx = new datalynx((int) $entry->dataid);
        $filter = new datalynx_filter((object) ['dataid' => $dlx->id(), 'eids' => (string) (int) $id]);
        $visible = (new datalynx_entries($dlx, $filter))->get_entries(['filter' => $filter])->entries;
        if (empty($visible[(int) $id])) {
            return manager::ACCESS_DENIED;
        }

        return manager::ACCESS_GRANTED;
    }

    /**
     * The fields whose content may be indexed: fields that every view shows to all students.
     *
     * Search results show the indexed text to everyone who may see the entry. A field that a view
     * hides from students with a behavior (or shows only under conditions), and a field that no
     * view shows, is not indexed.
     *
     * @param int $dataid
     * @return int[] field ids
     */
    protected function indexable_fieldids(int $dataid): array {
        global $DB;

        if (isset($this->indexablefields[$dataid])) {
            return $this->indexablefields[$dataid];
        }
        $dlx = new datalynx($dataid);
        $shown = [];
        $hidden = [];
        foreach ($DB->get_records('datalynx_views', ['dataid' => $dataid]) as $record) {
            $view = $dlx->get_view($record->type, $record, false);
            foreach ($view->get__patterns('field') ?? [] as $fieldid => $tags) {
                if (!is_numeric($fieldid)) {
                    continue;
                }
                foreach ($tags as $tag) {
                    $behaviorname = preg_match('/^\[\[[^|\]]+\|([^|\]]+)/', $tag, $m) ? $m[1] : '';
                    $behavior = $behaviorname !== ''
                        ? $dlx->get_behavior_by_name($behaviorname)
                        : datalynxfield_behavior::get_default_behavior($dlx);
                    if ($behavior && $behavior->is_visible_to_all_with(datalynx::PERMISSION_STUDENT)) {
                        $shown[(int) $fieldid] = (int) $fieldid;
                    } else {
                        $hidden[(int) $fieldid] = (int) $fieldid;
                    }
                }
            }
        }
        return $this->indexablefields[$dataid] = array_values(array_diff_key($shown, $hidden));
    }

    // Important for moodle 3.3 support.
    /**
     * Returns a recordset of documents modified since the given timestamp.
     *
     * @param int $modifiedfrom timestamp
     * @return moodle_recordset
     */
    public function get_recordset_by_timestamp($modifiedfrom = 0) {
        return $this->get_document_recordset($modifiedfrom);
    }

    /**
     * Returns the URL for a search document.
     *
     * @param document $doc
     * @return moodle_url
     */
    public function get_doc_url(document $doc) {
        $entry = $this->get_entry($doc->get('itemid'));
        return new moodle_url('/mod/datalynx/view.php', ['d' => $entry->dataid, 'eids' => $entry->id]);
    }

    /**
     * Returns the context URL for a search document.
     *
     * @param document $doc
     * @return moodle_url
     */
    public function get_context_url(document $doc) {
        $entry = $this->get_entry($doc->get('itemid'));
        return new moodle_url('/mod/datalynx/view.php', ['d' => $entry->dataid]);
    }

    /**
     * Get database entry data.
     *
     * @throws dml_exception
     * @param int $entryid
     * @return stdClass
     */
    protected function get_entry($entryid): stdClass {
        global $DB;

        if (empty($this->entriesdata[$entryid])) {
            $this->entriesdata[$entryid] = $DB->get_record('datalynx_entries', ['id' => $entryid], '*', MUST_EXIST);
        }

        return $this->entriesdata[$entryid];
    }


    /**
     * Make all the field content that is attachted to an entry searchable.
     *
     * @param StdClass $entry
     * @return array
     */
    protected function get_fields_for_entries($entry): array {
        global $DB;

        $indexfields = [];
        $validfieldtypes = ['text', 'textarea', 'url', 'number', 'editor', 'file'];

        $sql = "SELECT dc.*, df.name AS fieldname, df.type AS fieldtype
                FROM {datalynx_contents} dc, {datalynx_fields} df
                WHERE dc.fieldid = df.id
                AND dc.entryid = :entryid";

        $contents = $DB->get_records_sql($sql, ['entryid' => $entry->id]);
        $filteredcontents = [];
        $indexable = $this->indexable_fieldids((int) $entry->dataid);

        // Filter invalid fieldtypes and fields not shown to everyone who sees the entry.
        foreach ($contents as $content) {
            if (in_array($content->fieldtype, $validfieldtypes) && in_array((int) $content->fieldid, $indexable, true)) {
                $filteredcontents[] = $content;
            }
        }

        foreach ($filteredcontents as $content) {
            $indexfields[] = $content->fieldname . ": " . $content->content;
        }

        // Limited to 4 fields as a document only has 4 content fields.
        if (count($indexfields) > 4) {
            $indexfields[3] = implode('; ', array_slice($indexfields, 3));
        }

        return $indexfields;
    }

    /**
     * Returns true if this area uses file indexing.
     *
     * @return bool
     */
    public function uses_file_indexing() {
        return true;
    }

    /**
     * Return the context info required to index files for
     * this search area.
     *
     * @return array
     */
    public function get_search_fileareas() {
        return ['content'];
    }

    /**
     * Add the database entries attachments.
     *
     * @param document $doc
     * @return void
     */
    public function attach_files($doc) {
        $entryid = $doc->get('itemid');

        try {
            $entry = $this->get_entry($entryid);
        } catch (dml_missing_record_exception $e) {
            debugging('Could not get record to attach files to ' . $doc->get('id'), DEBUG_DEVELOPER);
            return;
        }

        $cm = $this->get_cm('datalynx', $entry->dataid, $doc->get('courseid'));
        $context = context_module::instance($cm->id);

        // Get the files and attach them.
        $fs = get_file_storage();

        // The files of the entry's file fields that may be indexed: their item id is the content id.
        global $DB;
        $indexable = $this->indexable_fieldids((int) $entry->dataid);
        if (!$indexable) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($indexable, SQL_PARAMS_NAMED, 'fid');
        $contentids = $DB->get_fieldset_select(
            'datalynx_contents',
            'id',
            "entryid = :entryid AND fieldid $insql",
            ['entryid' => $entryid] + $params
        );
        foreach ($contentids as $contentid) {
            foreach ($fs->get_area_files($context->id, 'mod_datalynx', 'content', $contentid, 'filename', false) as $file) {
                $doc->add_stored_file($file);
            }
        }
    }
}
