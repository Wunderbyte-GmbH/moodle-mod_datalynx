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
 * @subpackage mod_datalynx
 * @copyright 2013 onwards Ivan Sakic, David Bogner, Michael Pollak and others
 * @copyright based on the work by 2012 Itamar Tzadok
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 *
 */

/**
 * MOD FUNCTIONS WHICH ARE CALLED FROM OUTSIDE THE MODULE
 */

use datalynxfield_comment\field as datalynxfield_comment;
use mod_datalynx\datalynx_file_info_container;

/**
 * Indicates API features that the datalynx supports.
 *
 * @param string $feature
 * @return mixed true if yes (some features may use other values)
 */
function datalynx_supports($feature) {
    switch ($feature) {
        case FEATURE_GROUPS:
            return true;
        case FEATURE_GROUPINGS:
            return true;
        case FEATURE_MOD_INTRO:
            return true;
        case FEATURE_COMPLETION_TRACKS_VIEWS:
            return true;
        case FEATURE_COMPLETION_HAS_RULES:
            return true;
        case FEATURE_GRADE_HAS_GRADE:
            return true;
        case FEATURE_GRADE_OUTCOMES:
            return true;
        case FEATURE_RATE:
            return true;
        case FEATURE_BACKUP_MOODLE2:
            return true;
        case FEATURE_SHOW_DESCRIPTION:
            return true;

        default:
            return null;
    }
}

/**
 * The maximum number of entries of an instance, within the limit the site sets.
 *
 * The site setting datalynx_maxentries is the admin's upper limit: -1 for no limit, 0 for no
 * entries at all, otherwise the most entries an instance may allow. The instance keeps its own
 * value (-1 for unlimited) as long as it stays within that limit.
 *
 * @param int|string|null $maxentries the instance's setting, null or '' if not given
 * @return int
 */
function datalynx_limit_maxentries($maxentries): int {
    global $CFG;

    $sitemax = isset($CFG->datalynx_maxentries) ? (int) $CFG->datalynx_maxentries : -1;
    $maxentries = ($maxentries === null || $maxentries === '') ? -1 : (int) $maxentries;
    if ($sitemax < 0) {
        return $maxentries;
    }
    if ($sitemax === 0) {
        return 0;
    }

    return ($maxentries < 0 || $maxentries > $sitemax) ? $sitemax : $maxentries;
}

/**
 * Adds an instance of a datalynx
 *
 * @param object $data
 * @return $int
 */
function datalynx_add_instance($data) {
    global $DB;

    $data->timemodified = time();

    if (empty($data->grade)) {
        $data->grade = 0;
        $data->grademethod = 0;
    }

    if (!empty($data->assessed)) {
        $data->grademethod = $data->assessed;
    } else {
        $data->rating = 0;
    }

    if (empty($data->ratingtime) || empty($data->assessed)) {
        $data->assesstimestart  = 0;
        $data->assesstimefinish = 0;
    }

    if (!empty($data->scale)) {
        $data->rating = $data->scale;
    } else {
        $data->rating = 0;
    }

    $data->maxentries = datalynx_limit_maxentries($data->maxentries ?? null);
    $data->id = $DB->insert_record('datalynx', $data);
    if (!$data->id) {
        return false;
    }

    datalynx_grade_item_update($data);
    return $data->id;
}

/**
 * updates an instance of a data
 *
 * @param object $data
 * @return bool
 */
function datalynx_update_instance($data) {
    global $CFG, $DB;

    $data->id = $data->instance;

    $data->timemodified = time();

    if (empty($data->grade)) {
        $data->grade = 0;
        $data->grademethod = 0;
    }

    if (!empty($data->assessed)) {
        $data->grademethod = $data->assessed;
    } else {
        $data->rating = 0;
    }

    if (empty($data->ratingtime) || empty($data->assessed)) {
        $data->assesstimestart  = 0;
        $data->assesstimefinish = 0;
    }

    if (!empty($data->scale)) {
        $data->rating = $data->scale;
    } else {
        $data->rating = 0;
    }

    // The form leaves the setting out when the site allows no entries.
    if (isset($data->maxentries) || (int) ($CFG->datalynx_maxentries ?? -1) === 0) {
        $data->maxentries = datalynx_limit_maxentries($data->maxentries ?? null);
    }

    if (!$DB->update_record('datalynx', $data)) {
        return false;
    }

    datalynx_update_grades($data);

    return true;
}

/**
 * deletes an instance of a data
 *
 * @param int $id
 * @return bool
 */
function datalynx_delete_instance($id) {
    global $DB;
    $data = $DB->get_record('datalynx', ['id' => $id]);
    if (!$data) {
        return false;
    }

    $cm = get_coursemodule_from_instance('datalynx', $data->id);
    $context = context_module::instance($cm->id);

    // Files.
    $fs = get_file_storage();
    $fs->delete_area_files($context->id, 'mod_datalynx');

    // Get all the content in this datalynx.
    $sql = "SELECT e.id FROM {datalynx_entries} e WHERE e.dataid = ?";
    $DB->delete_records_select('datalynx_contents', "entryid IN ($sql)", [$id]);

    // The derived waypoint index and the ledger of announced entry pairs are keyed by entry, so
    // they have to go before the entries themselves do.
    $DB->delete_records_select('datalynx_waypoints', "entryid IN ($sql)", [$id]);
    $DB->delete_records('datalynx_rule_matches', ['dataid' => $id]);

    // Delete fields views filters entries.
    $DB->delete_records('datalynx_fields', ['dataid' => $id]);
    $DB->delete_records('datalynx_views', ['dataid' => $id]);
    $DB->delete_records('datalynx_filters', ['dataid' => $id]);
    $DB->delete_records('datalynx_entries', ['dataid' => $id]);
    $DB->delete_records('datalynx_rules', ['dataid' => $id]);
    \mod_datalynx\local\definition_cache::invalidate((int) $id);

    // Delete the instance itself.
    $result = $DB->delete_records('datalynx', ['id' => $id]);

    // Cleanup gradebook.
    datalynx_grade_item_delete($data);

    return $result;
}

/**
 * Return a list of page types
 *
 * @param string $pagetype current page type
 * @param stdClass $parentcontext Block's parent context
 * @param stdClass $currentcontext Current context of block
 * @return array
 */
function datalynx_page_type_list($pagetype, $parentcontext, $currentcontext) {
    $modulepagetype = ['mod-datalynx-*' => get_string('page-mod-datalynx-x', 'datalynx')];
    return $modulepagetype;
}

// RESET.

/**
 * prints the form elements that control
 * whether the course reset functionality affects the data.
 *
 * @param MoodleQuickForm $mform form passed by reference
 */
function datalynx_reset_course_form_definition(&$mform) {
    $mform->addElement('header', 'datalynxheader', get_string('modulenameplural', 'datalynx'));
    $mform->addElement('checkbox', 'reset_datalynx_data', get_string(
        'entriesdeleteall',
        'datalynx'
    ));

    $mform->addElement(
        'checkbox',
        'reset_datalynx_notenrolled',
        get_string('deletenotenrolled', 'datalynx')
    );
    $mform->disabledIf('reset_datalynx_notenrolled', 'reset_datalynx_data', 'checked');

    $mform->addElement('checkbox', 'reset_datalynx_ratings', get_string('deleteallratings'));
    $mform->disabledIf('reset_datalynx_ratings', 'reset_datalynx_data', 'checked');

    $mform->addElement('checkbox', 'reset_datalynx_comments', get_string('deleteallcomments'));
    $mform->disabledIf('reset_datalynx_comments', 'reset_datalynx_data', 'checked');
}

/**
 * Course reset form defaults.
 *
 * @param stdClass $course The course object.
 * @return array
 */
function datalynx_reset_course_form_defaults($course) {
    return ['reset_datalynx_data' => 0, 'reset_datalynx_ratings' => 1,
            'reset_datalynx_comments' => 1, 'reset_datalynx_notenrolled' => 0,
    ];
}

/**
 * Removes all grades from gradebook
 *
 * @param int $courseid
 * @param string $type optional type
 */
function datalynx_reset_gradebook($courseid, $type = '') {
    global $DB;

    $sql = "SELECT d.*, cm.idnumber as cmidnumber, d.course as courseid
              FROM {datalynx} d, {course_modules} cm, {modules} m
             WHERE m.name='datalynx' AND m.id=cm.module AND cm.instance=d.id AND d.course=?";

    if ($datalynxs = $DB->get_records_sql($sql, [$courseid])) {
        foreach ($datalynxs as $dlx) {
            datalynx_grade_item_update($dlx, 'reset');
        }
    }
}

/**
 * Actual implementation of the rest coures functionality, delete all the
 * data responses for course $data->courseid.
 *
 * @param object $data the data submitted from the reset course.
 * @return array status array
 */
function datalynx_reset_userdata($data) {
    global $CFG, $DB;

    require_once($CFG->libdir . '/filelib.php');
    require_once($CFG->dirroot . '/rating/lib.php');

    $componentstr = get_string('modulenameplural', 'datalynx');
    $status = [];

    $allrecordssql = "SELECT e.id
                        FROM {datalynx_entries} e
                             INNER JOIN {datalynx} d ON e.dataid = d.id
                       WHERE d.course = ?";

    $alldatassql = "SELECT d.id
                      FROM {datalynx} d
                     WHERE d.course=?";

    $rm = new rating_manager();
    $ratingdeloptions = new stdClass();
    $ratingdeloptions->component = 'mod_datalynx';
    $ratingdeloptions->ratingarea = 'entry';

    // Delete entries if requested.
    if (!empty($data->reset_datalynx_data)) {
        $DB->delete_records_select(
            'comments',
            "itemid IN ($allrecordssql) AND commentarea='entry'",
            [$data->courseid]
        );
        // Tag instances are keyed by content id, so they have to go before the contents do.
        $DB->delete_records_select(
            'tag_instance',
            "component = ? AND itemtype = ? AND itemid IN (
                SELECT c.id FROM {datalynx_contents} c WHERE c.entryid IN ($allrecordssql))",
            ['mod_datalynx', 'datalynx_contents', $data->courseid]
        );
        $DB->delete_records_select(
            'datalynx_contents',
            "entryid IN ($allrecordssql)",
            [$data->courseid]
        );
        $DB->delete_records_select(
            'datalynx_entries',
            "dataid IN ($alldatassql)",
            [$data->courseid]
        );

        if ($datas = $DB->get_records_sql($alldatassql, [$data->courseid])) {
            foreach ($datas as $dataid => $unused) {
                fulldelete("$CFG->dataroot/$data->courseid/moddata/datalynx/$dataid");
                $cm = get_coursemodule_from_instance('datalynx', $dataid);
                if (!$cm) {
                    continue;
                }
                $datacontext = context_module::instance($cm->id);

                $ratingdeloptions->contextid = $datacontext->id;
                $rm->delete_ratings($ratingdeloptions);
            }
        }

        if (empty($data->reset_gradebook_grades)) {
            // Remove all grades from gradebook.
            datalynx_reset_gradebook($data->courseid);
        }
        $status[] = ['component' => $componentstr,
                'item' => get_string('entriesdeleteall', 'datalynx'), 'error' => false];
    }

    // Remove entries by users not enrolled into course.
    if (!empty($data->reset_datalynx_notenrolled)) {
        $recordssql = "SELECT e.id, e.userid, e.dataid, u.id AS userexists, u.deleted AS userdeleted
                         FROM {datalynx_entries} e
                              INNER JOIN {datalynx} d ON e.dataid = d.id
                              LEFT OUTER JOIN {user} u ON e.userid = u.id
                        WHERE d.course = ? AND e.userid > 0";

        $coursecontext = context_course::instance($data->courseid);
        $notenrolled = [];
        $fields = [];
        $rs = $DB->get_recordset_sql($recordssql, [$data->courseid]);
        foreach ($rs as $record) {
            if (
                array_key_exists($record->userid, $notenrolled) || !$record->userexists ||
                    $record->userdeleted || !is_enrolled($coursecontext, $record->userid)
            ) {
                // Delete ratings.
                $cm = get_coursemodule_from_instance('datalynx', $record->dataid);
                if (!$cm) {
                    continue;
                }
                $datacontext = context_module::instance($cm->id);
                $ratingdeloptions->contextid = $datacontext->id;
                $ratingdeloptions->itemid = $record->id;
                $rm->delete_ratings($ratingdeloptions);

                $DB->delete_records('comments', ['itemid' => $record->id, 'commentarea' => 'entry']);
                // Tag instances are keyed by content id, so they have to go before the contents do.
                $DB->delete_records_select(
                    'tag_instance',
                    "component = ? AND itemtype = ? AND itemid IN (
                        SELECT c.id FROM {datalynx_contents} c WHERE c.entryid = ?)",
                    ['mod_datalynx', 'datalynx_contents', $record->id]
                );
                $DB->delete_records('datalynx_contents', ['entryid' => $record->id]);
                $DB->delete_records('datalynx_entries', ['id' => $record->id]);
                // HACK: this is ugly - the entryid should be before the fieldid!
                if (!array_key_exists($record->dataid, $fields)) {
                    if ($fs = $DB->get_records('datalynx_fields', ['dataid' => $record->dataid])) {
                        $fields[$record->dataid] = array_keys($fs);
                    } else {
                        $fields[$record->dataid] = [];
                    }
                }
                foreach ($fields[$record->dataid] as $fieldid) {
                    fulldelete(
                        "$CFG->dataroot/$data->courseid/moddata/datalynx/$record->dataid/$fieldid/$record->id"
                    );
                }
                $notenrolled[$record->userid] = true;
            }
            rs_close($rs);
            $status[] = ['component' => $componentstr,
                    'item' => get_string('deletenotenrolled', 'datalynx'), 'error' => false];
        }
    }

    // Remove all ratings.
    if (!empty($data->reset_datalynx_ratings)) {
        if ($datas = $DB->get_records_sql($alldatassql, [$data->courseid])) {
            foreach ($datas as $dataid => $unused) {
                $cm = get_coursemodule_from_instance('datalynx', $dataid);
                if (!$cm) {
                    continue;
                }
                $datacontext = context_module::instance($cm->id);

                $ratingdeloptions->contextid = $datacontext->id;
                $rm->delete_ratings($ratingdeloptions);
            }
        }

        if (empty($data->reset_gradebook_grades)) {
            // Remove all grades from gradebook.
            datalynx_reset_gradebook($data->courseid);
        }

        $status[] = ['component' => $componentstr, 'item' => get_string('deleteallratings'),
                'error' => false];
    }

    // Remove all comments.
    if (!empty($data->reset_datalynx_comments)) {
        $DB->delete_records_select(
            'comments',
            "itemid IN ($allrecordssql) AND commentarea='entry'",
            [$data->courseid]
        );
        $status[] = ['component' => $componentstr, 'item' => get_string('deleteallcomments'),
                'error' => false];
    }

    // Updating dates - shift may be negative too.
    if ($data->timeshift) {
        shift_course_mod_dates('datalynx', ['timeavailable', 'timedue'], $data->timeshift, $data->courseid);
        $status[] = ['component' => $componentstr, 'item' => get_string('datechanged'),
                'error' => false];
    }

    return $status;
}

/**
 * Returns all other caps used in module
 *
 * @return array
 */
function datalynx_get_extra_capabilities() {
    return ['moodle/site:accessallgroups', 'moodle/site:viewfullnames', 'moodle/rating:view',
            'moodle/rating:viewany', 'moodle/rating:viewall', 'moodle/rating:rate',
            'moodle/comment:view', 'moodle/comment:post', 'moodle/comment:delete',
    ];
}

/**
 * Lists all browsable file areas
 *
 * @param object $course
 * @param object $cm
 * @param object $context
 * @return array
 */
function datalynx_get_file_areas($course, $cm, $context) {
    $areas = ['viewsection' => 'View template files', 'viewparam2' => 'Entry template files',
            'content' => 'Entry content files',
    ];

    return $areas;
}

/**
 * File browsing support for datalynx module.
 *
 * @param file_browser $browser
 * @param array $areas
 * @param stdClass $course
 * @param cm_info $cm
 * @param context $context
 * @param string $filearea
 * @param int $itemid
 * @param string $filepath
 * @param string $filename
 * @return file_info_stored file_info_stored instance or null if not found
 */
function datalynx_get_file_info(
    $browser,
    $areas,
    $course,
    $cm,
    $context,
    $filearea,
    $itemid,
    $filepath,
    $filename
) {
    global $CFG, $DB;

    if ($context->contextlevel != CONTEXT_MODULE) {
        return null;
    }

    if (!isset($areas[$filearea])) {
        return null;
    }

    if (is_null($itemid)) {
        return new datalynx_file_info_container($browser, $course, $cm, $context, $areas, $filearea);
    }
    $view = $DB->get_record('datalynx_views', ['id' => $itemid]);
    if (!$view) {
        return null;
    }

    $fs = get_file_storage();
    $filepath = is_null($filepath) ? '/' : $filepath;
    $filename = is_null($filename) ? '.' : $filename;
    $storedfile = $fs->get_file($context->id, 'mod_datalynx', $filearea, $itemid, $filepath, $filename);
    if (!$storedfile) {
        return null;
    }

    $urlbase = $CFG->wwwroot . '/pluginfile.php';

    return new file_info_stored(
        $browser,
        $context,
        $storedfile,
        $urlbase,
        s($view->name),
        true,
        true,
        false,
        false
    );
}

/**
 * Whether a file of an entry (file and picture fields) must be sent as a download.
 *
 * Students upload these files. A file shown in the browser runs on the site's origin, so only
 * types the browser cannot run as a page are shown inline: images except SVG, PDF, audio and
 * video. HTML, SVG, XML, text and everything else are downloaded.
 *
 * @param stored_file $file
 * @return bool true to force the download
 */
function datalynx_content_file_forcedownload(stored_file $file): bool {
    $mimetype = $file->get_mimetype() ?: '';
    if (file_is_svg_image_from_mimetype($mimetype)) {
        return true;
    }
    if ($mimetype === 'application/pdf') {
        return false;
    }
    foreach (['image/', 'audio/', 'video/'] as $prefix) {
        if (strpos($mimetype, $prefix) === 0) {
            return false;
        }
    }
    return true;
}

/**
 * Serves the datalynx attachments.
 * Implements needed access control ;-)
 *
 * @param object $course
 * @param object $cm
 * @param object $context
 * @param string $filearea
 * @param array $args
 * @param bool $forcedownload
 * @return bool false if file not found, does not return if found - justsend the file
 */
function mod_datalynx_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload) {
    global $DB, $USER;

    // Check permissions, if anonymous access is allowed login user.
    require_course_login($course, true, $cm);

    // The PDF of one entry, made by a PDF view the user can see: /{viewid}/{entryid}/{name}.pdf. The
    // Moodle App downloads it this way, with its token (mod_datalynx#334).
    if ($filearea === 'pdfexport' && $context->contextlevel == CONTEXT_MODULE) {
        require_capability('mod/datalynx:viewentry', $context);
        $viewid = (int) array_shift($args);
        $entryid = (int) array_shift($args);
        $dlx = new \mod_datalynx\datalynx($cm->instance);
        $record = $dlx->get_view_records()[$viewid] ?? null;
        if (!$record || $record->type !== 'pdf' || $entryid <= 0) {
            return false;
        }
        $pdf = $dlx->get_view($record->type, $record)->get_entry_pdf($entryid);
        if ($pdf === null) {
            return false;
        }
        [$filename, $content] = $pdf;
        send_file($content, $filename, 0, 0, true, true, 'application/pdf');
    }

    // FIELD CONTENT files.
    if (
        ($filearea === 'content' || $filearea === 'thumb') &&
            $context->contextlevel == CONTEXT_MODULE
    ) {
        $contentid = (int) array_shift($args);
        $content = $DB->get_record('datalynx_contents', ['id' => $contentid]);
        if (!$content) {
            return false;
        }
        $field = \mod_datalynx\local\definition_cache::get_record((int) $cm->instance, 'fields', (int) $content->fieldid);
        if (!$field) {
            return false;
        }
        $entry = $DB->get_record('datalynx_entries', ['id' => $content->entryid]);
        if (!$entry) {
            return false;
        }
        $dlx = $DB->get_record('datalynx', ['id' => $field->dataid]);
        if (!$dlx) {
            return false;
        }

        if ($dlx->id != $cm->instance) {
            // Hacker attempt - context does not match the contentid.
            return false;
        }

        // Check if approved.
        if (
            $dlx->approval && !has_capability('mod/datalynx:approve', $context) &&
                !$entry->approved && $USER->id != $entry->userid
        ) {
            return false;
        }

        // Group access.
        if ($entry->groupid) {
            $groupmode = groups_get_activity_groupmode($cm, $course);
            if (
                $groupmode == SEPARATEGROUPS &&
                    !has_capability('moodle/site:accessallgroups', $context)
            ) {
                if (!groups_is_member($entry->groupid)) {
                    return false;
                }
            }
        }

        // Separate participants.
        $groupmode = isset($groupmode) ? $groupmode : groups_get_activity_groupmode($cm, $course);
        if ($groupmode == -1) {
            if (empty($USER->id)) {
                return false;
            }
            if (
                $USER->id != $entry->userid &&
                    !has_capability('mod/datalynx:manageentries', $context)
            ) {
                return false;
            }
        }

        $relativepath = implode('/', $args);
        $fullpath = "/$context->id/mod_datalynx/$filearea/$contentid/$relativepath";
        $oldpath = "/$context->id/mod_dataform/$filearea/$contentid/$relativepath";

        $fs = get_file_storage();
        $file = $fs->get_file_by_hash(sha1($fullpath));
        if (!$file || $file->is_directory()) {
            $file = $fs->get_file_by_hash(sha1($oldpath));
            if (!$file || $file->is_directory()) {
                return false;
            }
        }
        // Finally send the file. Only images, PDF, audio and video are shown in the browser:
        // anything else, HTML above all, would run in the viewer's session on this site.
        send_stored_file($file, 0, 0, datalynx_content_file_forcedownload($file));
    }

    // VIEW TEMPLATE files.
    if (strpos($filearea, 'view') !== false && $context->contextlevel == CONTEXT_MODULE) {
        require_course_login($course, true, $cm);

        $relativepath = implode('/', $args);
        $fullpath = "/$context->id/mod_datalynx/$filearea/$relativepath";
        $oldpath = "/$context->id/mod_dataform/$filearea/$relativepath";

        $fs = get_file_storage();
        $file = $fs->get_file_by_hash(sha1($fullpath));
        if (!$file || $file->is_directory()) {
            $file = $fs->get_file_by_hash(sha1($oldpath));
            if (!$file || $file->is_directory()) {
                return false;
            }
        }

        // Finally send the file.
        send_stored_file($file, 0, 0, true); // Download MUST be forced - security!
    }

    // PDF VIEW files.
    $viewpdfareas = ['view_pdfframe', 'view_pdfwmark', 'view_pdfcert'];
    if (in_array($filearea, $viewpdfareas) && $context->contextlevel == CONTEXT_MODULE) {
        require_course_login($course, true, $cm);

        $relativepath = implode('/', $args);
        $fullpath = "/$context->id/mod_datalynx/$filearea/$relativepath";
        $oldpath = "/$context->id/mod_dataform/$filearea/$relativepath";

        $fs = get_file_storage();
        $file = $fs->get_file_by_hash(sha1($fullpath));
        if (!$file || $file->is_directory()) {
            $file = $fs->get_file_by_hash(sha1($oldpath));
            if (!$file || $file->is_directory()) {
                return false;
            }
        }

        // Finally send the file.
        send_stored_file($file, 0, 0, true); // Download MUST be forced - security!
    }

    // PRESET files.
    if (($filearea === 'course_presets' || $filearea === 'site_presets')) {
        require_course_login($course, true, $cm);

        $relativepath = implode('/', $args);
        $fullpath = "/$context->id/mod_datalynx/$filearea/$relativepath";
        $oldpath = "/$context->id/mod_dataform/$filearea/$relativepath";

        $fs = get_file_storage();
        $file = $fs->get_file_by_hash(sha1($fullpath));
        if (!$file || $file->is_directory()) {
            $file = $fs->get_file_by_hash(sha1($oldpath));
            if (!$file || $file->is_directory()) {
                return false;
            }
        }

        // Finally send the file.
        send_stored_file($file, 0, 0, true); // Download MUST be forced - security!
    }

    if (($filearea === 'js' || $filearea === 'css')) {
        require_course_login($course, true, $cm);

        $relativepath = implode('/', $args);
        $fullpath = "/$context->id/mod_datalynx/$filearea/$relativepath";
        $oldpath = "/$context->id/mod_dataform/$filearea/$relativepath";

        $fs = get_file_storage();
        $file = $fs->get_file_by_hash(sha1($fullpath));
        if (!$file || $file->is_directory()) {
            $file = $fs->get_file_by_hash(sha1($oldpath));
            if (!$file || $file->is_directory()) {
                return false;
            }
        }

        // Finally send the file.
        send_stored_file($file, 0, 0, true); // Download MUST be forced - security!
    }

    if (strpos($filearea, 'actor-') === 0 && $context->contextlevel == CONTEXT_MODULE) {
        require_course_login($course, true, $cm);

        $itemid = (int) array_shift($args);

        $relativepath = implode('/', $args);
        $fullpath = "/$context->id/mod_datalynx/$filearea/$itemid/$relativepath";
        $oldpath = "/$context->id/mod_dataform/$filearea/$itemid/$relativepath";

        $fs = get_file_storage();
        $file = $fs->get_file_by_hash(sha1($fullpath));
        if (!$file || $file->is_directory()) {
            $file = $fs->get_file_by_hash(sha1($oldpath));
            if (!$file || $file->is_directory()) {
                return false;
            }
        }

        // Finally send the file.
        send_stored_file($file, 0, 0, true); // Download MUST be forced - security!
    }

    return false;
}

/**
 * Extend navigation.
 *
 * @param navigation_node $navigation The navigation node to extend
 * @param stdClass $course The course object
 * @param stdClass $module The module object
 * @param stdClass $cm The course module object
 */
function datalynx_extend_navigation($navigation, $course, $module, $cm) {
}

/**
 * Adds module specific settings to the settings block
 *
 * @param settings_navigation $settings The settings navigation object
 * @param navigation_node $dfnode The node to add module settings to
 */
function datalynx_extend_settings_navigation(settings_navigation $settings, navigation_node $dfnode) {
    global $USER;

    $page = $settings->get_page();
    $templatesmanager = has_capability('mod/datalynx:managetemplates', $page->cm->context);
    $entriesmanager = has_capability('mod/datalynx:manageentries', $page->cm->context);

    // Delete.
    if ($templatesmanager) {
        $dfnode->add(
            get_string('delete'),
            new moodle_url(
                '/course/mod.php',
                ['delete' => $page->cm->id, 'sesskey' => sesskey(),
                    ]
            )
        );
    }

    // Index.
    if (has_capability('mod/datalynx:viewindex', $page->cm->context)) {
        $dfnode->add(
            get_string('index', 'datalynx'),
            new moodle_url('/mod/datalynx/index.php', ['id' => $page->course->id])
        );
    }

    // Notifications.
    if (isloggedin() && !isguestuser()) {
        $dfnode->add(
            get_string('messages', 'message'),
            new moodle_url(
                '/message/edit.php',
                ['id' => $USER->id, 'course' => $page->course->id,
                'context' => $page->context->id]
            )
        );
    }

    // Manage.
    if ($templatesmanager || $entriesmanager) {
        $manage = $dfnode->add(get_string('manage', 'datalynx'));
        if ($templatesmanager) {
            $manage->add(
                get_string('views', 'datalynx'),
                new moodle_url('/mod/datalynx/view/index.php', ['id' => $page->cm->id])
            );
            $fields = $manage->add(
                get_string('fields', 'datalynx'),
                new moodle_url('/mod/datalynx/field/index.php', ['id' => $page->cm->id])
            );
            $manage->add(
                get_string('filters', 'datalynx'),
                new moodle_url('/mod/datalynx/filter/index.php', ['id' => $page->cm->id])
            );
            $manage->add(
                get_string('customfilters', 'datalynx'),
                new moodle_url('/mod/datalynx/customfilter/index.php', ['id' => $page->cm->id])
            );
            $manage->add(
                get_string('rules', 'datalynx'),
                new moodle_url('/mod/datalynx/rule/index.php', ['id' => $page->cm->id])
            );
            $manage->add(
                get_string('tools', 'datalynx'),
                new moodle_url('/mod/datalynx/tool/index.php', ['id' => $page->cm->id])
            );
            $manage->add(
                get_string('jsinclude', 'datalynx'),
                new moodle_url(
                    '/mod/datalynx/js.php',
                    ['id' => $page->cm->id, 'jsedit' => 1]
                )
            );
            $manage->add(
                get_string('cssinclude', 'datalynx'),
                new moodle_url(
                    '/mod/datalynx/css.php',
                    ['id' => $page->cm->id, 'cssedit' => 1]
                )
            );
            $manage->add(
                get_string('presets', 'datalynx'),
                new moodle_url('/mod/datalynx/preset/index.php', ['id' => $page->cm->id])
            );
            $manage->add(
                get_string('statistics', 'datalynx'),
                new moodle_url(
                    '/mod/datalynx/statistics/index.php',
                    ['id' => $page->cm->id]
                )
            );
            $fields->add(
                get_string('behaviors', 'datalynx'),
                new moodle_url('/mod/datalynx/fieldbehavior/index.php', ['id' => $page->cm->id])
            );
            $fields->add(
                get_string('layouts', 'datalynx'),
                new moodle_url('/mod/datalynx/fieldlayout/index.php', ['id' => $page->cm->id])
            );
        }
        $manage->add(
            get_string('import', 'datalynx'),
            new moodle_url('/mod/datalynx/import.php', ['id' => $page->cm->id])
        );
    }
}

// Info.

/**
 * returns a summary of datalynx activity of this user
 *
 * @param stdClass $course Course object.
 * @param stdClass $user User object.
 * @param stdClass $mod Course module object.
 * @param stdClass $data Datalynx instance object.
 * @return ?stdClass
 */
function datalynx_user_outline($course, $user, $mod, $data) {
    global $DB, $CFG;
    require_once("$CFG->libdir/gradelib.php");

    $grades = grade_get_grades($course->id, 'mod', 'datalynx', $data->id, $user->id);
    if (empty($grades->items[0]->grades)) {
        $grade = false;
    } else {
        $grade = reset($grades->items[0]->grades);
    }

    $sqlparams = ['dataid' => $data->id, 'userid' => $user->id,
    ];
    if ($countrecords = $DB->count_records('datalynx_entries', $sqlparams)) {
        $result = new stdClass();
        $result->info = get_string('entriescount', 'datalynx', $countrecords);
        $lastrecordset = $DB->get_records(
            'datalynx_entries',
            $sqlparams,
            'timemodified DESC',
            'id,timemodified',
            0,
            1
        );
        $lastrecord = reset($lastrecordset);
        $result->time = $lastrecord->timemodified;
        if ($grade) {
            $result->info .= ', ' . get_string('grade') . ': ' . $grade->str_long_grade;
        }
        return $result;
    } else {
        if ($grade) {
            $result = new stdClass();
            $result->info = get_string('grade') . ': ' . $grade->str_long_grade;
            $result->time = $grade->dategraded;
            return $result;
        }
    }
    return null;
}

/**
 * TODO Prints all the records uploaded by this user
 *
 * @param stdClass $course Course object.
 * @param stdClass $user User object.
 * @param stdClass $mod Course module object.
 * @param stdClass $data Datalynx instance object.
 */
function datalynx_user_complete($course, $user, $mod, $data) {
    global $CFG;
    require_once("$CFG->libdir/gradelib.php");

    $grades = grade_get_grades($course->id, 'mod', 'datalynx', $data->id, $user->id);
    if (!empty($grades->items[0]->grades)) {
        $grade = reset($grades->items[0]->grades);
        echo '<p>' . get_string('grade') . ': ' . $grade->str_long_grade . '</p>';
        if ($grade->str_feedback) {
            echo '<p>' . get_string('feedback') . ': ' . $grade->str_feedback . '</p>';
        }
    }
}

// Participantion Reports.

/**
 * Get view actions
 *
 * @return array
 */
function datalynx_get_view_actions() {
    return ['view'];
}

/**
 * Get post actions
 *
 * @return array
 */
function datalynx_get_post_actions() {
    return ['add', 'update', 'record delete'];
}

// COMMENTS.

/**
 * Running addtional permission check on plugin, for example, plugins
 * may have switch to turn on/off comments option, this callback will
 * affect UI display, not like pluginname_comment_validate only throw
 * exceptions.
 * Capability check has been done in comment->check_permissions(), we
 * don't need to do it again here.
 *
 * @param stdClass $commentparam {
 *        context => context the context object
 *        courseid => int course id
 *        cm => stdClass course module object
 *        commentarea => string comment area
 *        itemid => int itemid
 *        }
 * @return array
 */
function datalynx_comment_permissions($commentparam) {
    $comment = new datalynxfield_comment($commentparam->cm->instance);
    return $comment->permissions($commentparam);
}

/**
 * Validate comment parameter before perform other comments actions
 *
 * @param stdClass $commentparam {
 *        context => context the context object
 *        courseid => int course id
 *        cm => stdClass course module object
 *        commentarea => string comment area
 *        itemid => int itemid
 *        }
 * @return boolean
 */
function datalynx_comment_validate($commentparam) {
    $comment = new datalynxfield_comment($commentparam->cm->instance);
    return $comment->validation($commentparam);
}

/**
 * Add a comment
 *
 * @param stdClass $newcomment
 * @param stdClass $commentparam
 */
function datalynx_comment_add($newcomment, $commentparam) {
}

/**
 * Replace the markup of a single rendered comment.
 *
 * Core builds a default per-comment template in comment::__construct() and then offers it to the
 * owning plugin through plugin_callback(..., 'comment', 'template', ...). Returning our own
 * string here is the only supported way to restructure a comment without forking core: the
 * layout below turns the flat "avatar name - time" meta line into an avatar column next to an
 * author/time header and a message body, which is what mod/datalynx/styles.css styles.
 *
 * Four placeholders are substituted at runtime, in PHP by comment::print_comment() and in
 * JavaScript by M.core_comment.render() (comment/comment.js). The JS path uses
 * String.prototype.replace() with a *string* pattern, which only ever replaces the first
 * occurrence, so each placeholder must appear exactly once. datalynx_comment_template_test
 * covers that.
 *
 * Two further constraints come from core and are easy to break by accident:
 * - The delete control is appended to ___content___ by the JS before substitution, so it is
 *   rendered inside the message body rather than as a sibling. The stylesheet positions it
 *   against the surrounding <li>, which core marks up.
 * - The template is emitted into #cmt-tmpl once per page (comment::output() guards on a static),
 *   so every datalynx comment widget on a page shares this markup. Nothing here may therefore
 *   depend on a particular entry or comment area.
 *
 * The core class names (comment-message, user, time, text) are kept alongside the datalynx ones
 * so that the widget still degrades to a sane layout if this callback ever stops being invoked.
 *
 * @param stdClass $commentparam Comment parameters, as passed to the other comment callbacks.
 * @return string The template, containing the ___picture___, ___name___, ___time___ and
 *                ___content___ placeholders exactly once each.
 */
function datalynx_comment_template($commentparam) {
    $meta = html_writer::tag('span', '___name___', ['class' => 'user datalynx-comment-author']) .
            html_writer::tag('span', '___time___', ['class' => 'time datalynx-comment-time']);

    $body = html_writer::tag('div', $meta, ['class' => 'comment-message-meta datalynx-comment-meta']) .
            html_writer::tag('div', '___content___', ['class' => 'text datalynx-comment-text']);

    return html_writer::tag(
        'div',
        html_writer::tag('div', '___picture___', ['class' => 'picture datalynx-comment-avatar']) .
                html_writer::tag('div', $body, ['class' => 'datalynx-comment-body']),
        ['class' => 'comment-message datalynx-comment']
    );
}

// Grading.

/**
 * Return rating related permissions
 *
 * @param string $contextid the context id
 * @param string $component the component to get rating permissions for
 * @param string $ratingarea the rating area to get permissions for
 * @return array An associative array of the user's rating permissions
 */
function datalynx_rating_permissions($contextid, $component, $ratingarea) {
    $context = context::instance_by_id($contextid, MUST_EXIST);
    if ($component == 'mod_datalynx' && ($ratingarea == 'entry' || $ratingarea == 'activity')) {
        return ['view' => has_capability('mod/datalynx:ratingsview', $context),
                'viewany' => has_capability('mod/datalynx:ratingsviewany', $context),
                'viewall' => has_capability('mod/datalynx:ratingsviewall', $context),
                'rate' => has_capability('mod/datalynx:rate', $context)];
    }
    return null;
}

/**
 *
 * @param array $params
 * @return bool
 * @throws coding_exception
 * @throws rating_exception
 */
function datalynx_rating_validate($params) {
    global $DB, $USER;

    require_once(dirname(__FILE__) . "/classes/datalynx.php");

    $dlx = new mod_datalynx\datalynx(0, $params['context']->instanceid);

    // Check the component is mod_datalynx.
    if ($params['component'] != 'mod_datalynx') {
        throw new rating_exception('invalidcomponent');
    }

    $canmanageratings = has_capability('mod/datalynx:manageratings', $params['context']);

    // You can't rate your own entries unless you can manage ratings.
    if (!$canmanageratings && $params['rateduserid'] == $USER->id) {
        throw new rating_exception('nopermissiontorate');
    }

    // If the supplied context doesnt match the item's context.
    if ($params['context']->id != $dlx->context->id) {
        throw new rating_exception('invalidcontext');
    }

    // Check the ratingarea is entry or activity.
    if ($params['ratingarea'] != 'entry' && $params['ratingarea'] != 'activity') {
        throw new rating_exception('invalidratingarea');
    }

    $data = $dlx->data;

    // Vaildate activity scale and rating range.
    if ($params['ratingarea'] == 'activity') {
        if ($params['scaleid'] != $data->grade) {
            throw new rating_exception('invalidscaleid');
        }

        // Upper limit.
        if ($data->grade < 0) {
            // Its a custom scale.
            $scalerecord = $DB->get_record('scale', ['id' => -$data->grade,
            ]);
            if ($scalerecord) {
                $scalearray = explode(',', $scalerecord->scale);
                if ($params['rating'] > count($scalearray)) {
                    throw new rating_exception('invalidnum');
                }
            } else {
                throw new rating_exception('invalidscaleid');
            }
        } else {
            if ($params['rating'] > $data->grade) {
                // If its numeric and submitted rating is above maximum.
                throw new rating_exception('invalidnum');
            }
        }
    }

    // Vaildate entry scale and rating range.
    if ($params['ratingarea'] == 'entry') {
        if ($params['scaleid'] != $data->rating) {
            throw new rating_exception('invalidscaleid');
        }

        // Upper limit.
        if ($data->rating < 0) {
            // Its a custom scale.
            $scalerecord = $DB->get_record('scale', ['id' => -$data->rating]);
            if ($scalerecord) {
                $scalearray = explode(',', $scalerecord->scale);
                if ($params['rating'] > count($scalearray)) {
                    throw new rating_exception('invalidnum');
                }
            } else {
                throw new rating_exception('invalidscaleid');
            }
        } else {
            if ($params['rating'] > $data->rating) {
                // If its numeric and submitted rating is above maximum.
                throw new rating_exception('invalidnum');
            }
        }
    }

    // Lower limit.
    if ($params['rating'] < 0 && $params['rating'] != RATING_UNSET_RATING) {
        throw new rating_exception('invalidnum');
    }

    $entry = $DB->get_record('datalynx_entries', ['id' => $params['itemid']], '*', MUST_EXIST);

    if ($params['ratingarea'] == 'entry') {
        // The entry belongs to this instance and to the rated user; the rated user id comes from the client.
        if ((int) $entry->dataid !== (int) $dlx->id()) {
            throw new rating_exception('invaliditemid');
        }
        if ((int) $entry->userid !== (int) $params['rateduserid']) {
            throw new rating_exception('invaliduserid');
        }
        if (!$canmanageratings && (int) $entry->userid === (int) $USER->id) {
            throw new rating_exception('nopermissiontorate');
        }
        // The rater must be able to see the entry (drafts, approval, groups, own entries only).
        if (!\mod_datalynx\local\datalynx_entries::is_entry_visible($dlx, (int) $entry->id)) {
            throw new rating_exception('nopermissiontorate');
        }
    }

    // Check the item we are rating was created in the assessable time window.
    if (!empty($data->assesstimestart) && !empty($data->assesstimefinish)) {
        if (
            $entry->timecreated < $data->assesstimestart ||
                 $entry->timecreated > $data->assesstimefinish
        ) {
            throw new rating_exception('notavailable');
        }
    }

    // Make sure groups allow this user to see the item they're rating: the group of the entry.
    $groupid = $params['ratingarea'] == 'entry' ? (int) $entry->groupid : $dlx->currentgroup;
    if ($groupid > 0 && groups_get_activity_groupmode($dlx->cm, $dlx->course)) {
        // Groups are being used.
        if (!groups_group_exists($groupid)) {
            // Can't find group.
            throw new rating_exception('cannotfindgroup'); // Something is wrong.
        }

        if (
            !groups_is_member($groupid) &&
                !has_capability('moodle/site:accessallgroups', $dlx->context)
        ) {
            // Do not allow rating of posts from other groups when in SEPARATEGROUPS or.
            // VISIBLEGROUPS.
            throw new rating_exception('notmemberofgroup');
        }
    }

    return true;
}

/**
 * Return grade for given user or all users.
 *
 * @param stdClass $data
 * @param int $userid
 * @return array array of grades, false if none
 * @throws coding_exception
 */
function datalynx_get_user_grades($data, $userid = 0) {
    global $CFG;

    require_once("$CFG->dirroot/rating/lib.php");

    $options = new stdClass();
    $options->component = 'mod_datalynx';
    $options->ratingarea = 'entry';

    // This is ripped off directly from the datalynx activity.
    $options->modulename = 'datalynx';
    $options->moduleid = $data->id;
    $options->userid = $userid;
    $options->aggregationmethod = $data->assessed;
    $options->scaleid = $data->rating;
    $options->itemtable = 'datalynx_entries';
    $options->itemtableusercolumn = 'userid';

    $rm = new rating_manager();
    return $rm->get_user_grades($options);
}

/**
 * Update grades by firing grade_updated event
 *
 * @param object $data null means all databases
 * @param int $userid specific user only, 0 mean all
 * @param bool $nullifnone
 */
function datalynx_update_grades($data = null, $userid = 0, $nullifnone = true) {
    global $CFG;
    require_once("$CFG->libdir/gradelib.php");

    if (!$data->assessed) {
        datalynx_grade_item_update($data);
    } else {
        if ($grades = datalynx_get_user_grades($data, $userid)) {
            datalynx_grade_item_update($data, $grades);
        } else {
            if ($userid && $nullifnone) {
                $grade = new stdClass();
                $grade->userid = $userid;
                $grade->rawgrade = null;
                datalynx_grade_item_update($data, $grade);
            } else {
                datalynx_grade_item_update($data);
            }
        }
    }
}

/**
 * Update all grades in gradebook.
 *
 */
function datalynx_upgrade_grades() {
    global $DB;

    $sql = "SELECT COUNT('x')
              FROM {datalynx} d, {course_modules} cm, {modules} m
             WHERE m.name='datalynx' AND m.id=cm.module AND cm.instance=d.id";
    $count = $DB->count_records_sql($sql);

    $sql = "SELECT d.*, cm.idnumber AS cmidnumber, d.course AS courseid
              FROM {datalynx} d, {course_modules} cm, {modules} m
             WHERE m.name='datalynx' AND m.id=cm.module AND cm.instance=d.id";
    $rs = $DB->get_recordset_sql($sql);
    if ($rs->valid()) {
        $pbar = new progress_bar('dataupgradegrades', 500, true);
        $i = 0;
        foreach ($rs as $data) {
            $i++;
            upgrade_set_timeout(60 * 5); // Set up timeout, may also abort execution.
            datalynx_update_grades($data, 0, false);
            $pbar->update($i, $count, "Updating Datalynx grades ($i/$count).");
        }
    }
    $rs->close();
}

/**
 * Update/create grade item for given datalynx
 *
 * @param object $data object with extra cmidnumber
 * @param mixed $grades optional array/object of grade(s); 'reset' means reset grades in gradebook
 * @return object grade_item
 */
function datalynx_grade_item_update($data, $grades = null) {
    global $CFG;
    if (!function_exists('grade_update')) {
        // Workaround for buggy PHP versions.
        require_once($CFG->libdir . '/gradelib.php');
    }

    $params = ['itemname' => $data->name, 'idnumber' => $data->cmidnumber];

    if (!$data->rating) {
        $params['gradetype'] = GRADE_TYPE_NONE;
    } else {
        if ($data->rating > 0) {
            $params['gradetype'] = GRADE_TYPE_VALUE;
            $params['grademax'] = $data->rating;
            $params['grademin'] = 0;
        } else {
            if ($data->rating < 0) {
                $params['gradetype'] = GRADE_TYPE_SCALE;
                $params['scaleid'] = -$data->grade;
            }
        }
    }

    if ($grades === 'reset') {
        $params['reset'] = true;
        $grades = null;
    }

    return grade_update(
        'mod/datalynx',
        $data->course,
        'mod',
        'datalynx',
        $data->id,
        0,
        $grades,
        $params
    );
}

/**
 * Delete grade item for given data
 *
 * @param object $data object
 * @return object grade_item
 */
function datalynx_grade_item_delete($data) {
    global $CFG;
    require_once("$CFG->libdir/gradelib.php");

    return grade_update(
        'mod/datalynx',
        $data->course,
        'mod',
        'datalynx',
        $data->id,
        0,
        null,
        ['deleted' => 1]
    );
}

/**
 * Add custom completion rule data to the course-module information.
 *
 * Populates {@see \mod_datalynx\completion\custom_completion} with the required-entries
 * threshold so the "completionentries" rule is evaluated on Moodle 4.5+. Replaces the
 * legacy datalynx_get_completion_state() callback, which core no longer calls.
 *
 * @param stdClass $coursemodule
 * @return cached_cm_info|false
 */
function datalynx_get_coursemodule_info($coursemodule) {
    global $DB;

    $fields = 'id, name, intro, introformat, completionentries';
    if (!$dlx = $DB->get_record('datalynx', ['id' => $coursemodule->instance], $fields)) {
        return false;
    }

    $result = new cached_cm_info();
    $result->name = $dlx->name;

    if ($coursemodule->showdescription) {
        // Convert intro to html. Do not filter cached version, filters run at display time.
        $result->content = format_module_intro('datalynx', $dlx, $coursemodule->id, false);
    }

    // Populate the custom completion rule as a key => value pair, but only for automatic completion.
    if ($coursemodule->completion == COMPLETION_TRACKING_AUTOMATIC) {
        $result->customdata['customcompletionrules']['completionentries'] = $dlx->completionentries;
    }

    return $result;
}

/**
 * This function returns if a scale is being used by one datalyxx
 *
 * @param int $dataid
 * @param int $scaleid negative number
 * @return bool
 */
function datalynx_scale_used($dataid, $scaleid) {
    global $DB;
    $return = false;

    $rec = $DB->get_record('datalynx', ['id' => "$dataid", 'rating' => "-$scaleid"]);

    if (!empty($rec) && !empty($scaleid)) {
        $return = true;
    }

    return $return;
}

/**
 * Checks if scale is being used by any instance of datalyxx
 *
 * This is used to find out if scale used anywhere
 *
 * @param int $scaleid int
 * @return boolean True if the scale is used by any datalynx
 */
function datalynx_scale_used_anywhere($scaleid) {
    global $DB;
    return ($scaleid && $DB->record_exists('datalynx', ['rating' => "-$scaleid"]));
}

/**
 * Returns datalynx pages tagged with a specified tag.
 *
 * This is a callback used by the tag area mod_datalynx/datalynx_contents to search for datalynx entries
 * tagged with a specific tag.
 *
 * @param core_tag_tag $tag
 * @param bool $exclusivemode if set to true it means that no other entities tagged with this tag
 *             are displayed on the page and the per-page limit may be bigger
 * @param int $fromctx context id where the link was displayed, may be used by callbacks
 *            to display items in the same context first
 * @param int $ctx context id where to search for records
 * @param bool $rec search in subcontexts as well
 * @param int $page 0-based number of page being displayed
 * @return \core_tag\output\tagindex
 */
function mod_datalynx_get_tagged_entries($tag, $exclusivemode = false, $fromctx = 0, $ctx = 0, $rec = 1, $page = 0) {
    global $OUTPUT, $USER;
    $perpage = $exclusivemode ? 20 : 5;
    // Build the SQL query.
    $ctxselect = context_helper::get_preload_record_columns_sql('ctx');
    $query = "SELECT dc.entryid  AS eid, de.dataid, de.userid, de.groupid, de.approved,
                    cm.id AS cmid, c.id AS courseid, c.shortname, c.fullname, $ctxselect
                FROM {datalynx_contents} dc
                JOIN {datalynx_entries} de ON de.id = dc.entryid
                JOIN {datalynx} d ON d.id = de.dataid
                JOIN {modules} m ON m.name='datalynx'
                JOIN {course_modules} cm ON cm.module = m.id AND cm.instance = d.id
                JOIN {tag_instance} tt ON dc.id = tt.itemid
                JOIN {course} c ON cm.course = c.id
                JOIN {context} ctx ON ctx.instanceid = cm.id AND ctx.contextlevel = :coursemodulecontextlevel
               WHERE tt.itemtype = :itemtype AND tt.tagid = :tagid AND tt.component = :component
                 AND de.id %ITEMFILTER% AND c.id %COURSEFILTER%";

    $params = ['itemtype' => 'datalynx_contents', 'tagid' => $tag->id, 'component' => 'mod_datalynx',
            'coursemodulecontextlevel' => CONTEXT_MODULE];

    if ($ctx) {
        $context = $ctx ? context::instance_by_id($ctx) : context_system::instance();
        $query .= $rec ? ' AND (ctx.id = :contextid OR ctx.path LIKE :path)' : ' AND ctx.id = :contextid';
        $params['contextid'] = $context->id;
        $params['path'] = $context->path . '/%';
    }

    $query .= " ORDER BY ";
    if ($fromctx) {
        // In order-clause specify that modules from inside "fromctx" context should be returned first.
        $fromcontext = context::instance_by_id($fromctx);
        $query .= ' (CASE WHEN ctx.id = :fromcontextid OR ctx.path LIKE :frompath THEN 0 ELSE 1 END),';
        $params['fromcontextid'] = $fromcontext->id;
        $params['frompath'] = $fromcontext->path . '/%';
    }
    $query .= ' c.sortorder, cm.id, eid';

    $totalpages = $page + 1;

    // Use core_tag_index_builder to build and filter the list of items.
    $builder = new core_tag_index_builder('mod_datalynx', 'datalynx_contents', $query, $params, $page * $perpage, $perpage + 1);
    while ($item = $builder->has_item_that_needs_access_check()) {
        context_helper::preload_from_record($item);
        $courseid = $item->courseid;
        if (!$builder->can_access_course($courseid)) {
            $builder->set_accessible($item, false);
            continue;
        }
        $modinfo = get_fast_modinfo($builder->get_course($courseid));
        // Set accessibility of this item and all other items in the same course.
        // FIXME: Check not testet and probably not working for all of the options.
        // Solution is to use datalynx instance to check accessibility.
        // But not a problem if no information is displayed. Only link to datalynx entry is shown.
        $builder->walk(
            function ($taggeditem) use ($courseid, $modinfo, $builder, $USER) {
                if ($taggeditem->courseid == $courseid) {
                    $accessible = false;
                    if (($cm = $modinfo->get_cm($taggeditem->cmid)) && $cm->uservisible) {
                        // The query selects the instance as dataid.
                        $dlx = new mod_datalynx\datalynx($taggeditem->dataid);
                        if (!$dlx->user_can_view_all_entries()) {
                            if ((int) $taggeditem->userid === (int) $USER->id) {
                                $accessible = true;
                            }
                            if (
                                $dlx->data->approval &&
                                    !has_capability('mod/datalynx:manageentries', $dlx->context)
                            ) {
                                if (isloggedin() && $taggeditem->approved == 1) {
                                    $accessible = true;
                                }
                            }
                        } else {
                            $accessible = true;
                        }
                    }
                    $builder->set_accessible($taggeditem, $accessible);
                }
            }
        );
    }

    $items = $builder->get_items();
    if (count($items) > $perpage) {
        $totalpages = $page + 2; // We don't need exact page count, just indicate that the next page exists.
        array_pop($items);
    }

    // Build the display contents.
    if ($items) {
        $tagfeed = new core_tag\output\tagfeed();
        foreach ($items as $item) {
            context_helper::preload_from_record($item);
            $modinfo = get_fast_modinfo($item->courseid);
            $cm = $modinfo->get_cm($item->cmid);
            $pageurl = new moodle_url('/mod/datalynx/view.php', ['id' => $item->cmid, 'eids' => $item->eid]);
            $pagename = format_string(
                get_string('linktoentry', 'mod_datalynx'),
                true,
                ['context' => context_module::instance($item->cmid)]
            );
            $pagename = html_writer::link($pageurl, $pagename);
            $courseurl = course_get_url($item->courseid, $cm->sectionnum);
            $cmname = html_writer::link($cm->url, $cm->get_formatted_name());
            $coursename = format_string($item->fullname, true, ['context' => context_course::instance($item->courseid)]);
            $coursename = html_writer::link($courseurl, $coursename);
            $icon = html_writer::link($pageurl, html_writer::empty_tag('img', ['src' => $cm->get_icon_url()]));
            $tagfeed->add($icon, $pagename, $cmname . '<br>' . $coursename);
        }

        $content = $OUTPUT->render_from_template(
            'core_tag/tagfeed',
            $tagfeed->export_for_template($OUTPUT)
        );

        return new core_tag\output\tagindex(
            $tag,
            'mod_datalynx',
            'datalynx_contents',
            $content,
            $exclusivemode,
            $fromctx,
            $ctx,
            $rec,
            $page,
            $totalpages
        );
    }
}
