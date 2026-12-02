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

/**
 * Preset manager class
 */
class datalynx_preset_manager {
    /** @var string Preset course area */
    const PRESET_COURSEAREA = 'course_presets';

    /** @var string Preset site area */
    const PRESET_SITEAREA = 'site_presets';

    /** @var int Preset site context */
    const PRESET_SITECONTEXT = SYSCONTEXTID;

    /** @var object Datalynx object */
    protected $dlx;

    /**
     * constructor
     *
     * @param \mod_datalynx\datalynx $dlx Datalynx instance.
     */
    public function __construct($dlx) {
        $this->dlx = $dlx;
    }

    /**
     * Returns an array of the shared presets (in moodledata) the user is allowed to access
     *
     * @param in $presetarea PRESET_COURSEAREA/PRESET_SITEAREA
     * @return array
     */
    public function get_user_presets($presetarea): array {
        global $USER;

        $presets = [];
        $coursecontext = context_course::instance($this->dlx->course->id);

        $fs = get_file_storage();
        if ($presetarea == self::PRESET_COURSEAREA) {
            $files = $fs->get_area_files($coursecontext->id, 'mod_datalynx', $presetarea);
        } else {
            if ($presetarea == self::PRESET_SITEAREA) {
                $files = $fs->get_area_files(self::PRESET_SITECONTEXT, 'mod_datalynx', $presetarea);
            }
        }
        $canviewall = has_capability('mod/datalynx:presetsviewall', $this->dlx->context);
        if (!empty($files)) {
            foreach ($files as $file) {
                if ($file->is_directory() || ($file->get_userid() != $USER->id && !$canviewall)) {
                    continue;
                }
                $preset = new stdClass();
                $preset->contextid = $file->get_contextid();
                $preset->path = $file->get_filepath();
                $preset->name = $file->get_filename();
                $preset->shortname = pathinfo($preset->name, PATHINFO_FILENAME);
                $preset->userid = $file->get_userid();
                $preset->itemid = $file->get_itemid();
                $preset->id = $file->get_id();
                $preset->area = $presetarea;
                $presets[] = $preset;
            }
        }

        return $presets;
    }

    /**
     * Print presets list
     *
     * @param array $localpresets
     * @param array $sharedpresets
     */
    public function print_presets_list($localpresets, $sharedpresets): void {
        global $CFG, $OUTPUT;

        $targetpage = '/mod/datalynx/preset/index.php';
        if ($localpresets || $sharedpresets) {
            $linkparams = ['d' => $this->dlx->id(), 'sesskey' => sesskey()];
            $actionurl = htmlspecialchars_decode(new moodle_url($targetpage, $linkparams));

            // Prepare to make file links.
            require_once("$CFG->libdir/filelib.php");

            // Table headings.
            $strname = get_string('name');
            $strdescription = get_string('description');
            $strscreenshot = get_string('screenshot');
            $strapply = get_string('presetapply', 'datalynx');
            $strdownload = get_string('download', 'datalynx');
            $strdelete = get_string('delete');
            $strshare = get_string('presetshare', 'datalynx');

            $selectallnone = html_writer::checkbox(
                null,
                null,
                false,
                null,
                ['data-datalynx-selectall' => 'preset']
            );

            $multidownload = html_writer::tag(
                'button',
                $OUTPUT->pix_icon('t/download', get_string('multidownload', 'datalynx')),
                ['name' => 'multidownload',
                            'data-datalynx-bulkgroup' => 'preset',
                            'data-datalynx-bulkaction' => 'download',
                            'data-datalynx-bulkurl' => $actionurl,
                ]
            );

            $multidelete = html_writer::tag(
                'button',
                $OUTPUT->pix_icon('t/delete', get_string('multidelete', 'datalynx')),
                ['name' => 'multidelete',
                            'data-datalynx-bulkgroup' => 'preset',
                            'data-datalynx-bulkaction' => 'delete',
                            'data-datalynx-bulkurl' => $actionurl,
                ]
            );

            $multishare = html_writer::tag(
                'button',
                $OUTPUT->pix_icon('i/group', get_string('multishare', 'datalynx')),
                ['name' => 'multishare',
                            'data-datalynx-bulkgroup' => 'preset',
                            'data-datalynx-bulkaction' => 'share',
                            'data-datalynx-bulkurl' => $actionurl,
                ]
            );

            $table = new html_table();
            $table->head = [$strname, $strdescription, $strscreenshot, $strapply,
                    $multidownload, $multishare, $multidelete, $selectallnone];
            $table->align = ['left', 'left', 'center', 'center', 'center', 'center', 'center', 'center'];
            $table->wrap = [false, false, false, false, false, false, false, false];
            $table->attributes['align'] = 'center';

            // Print local presets.
            if ($localpresets) {
                // Headingg.
                $lpheadingcell = new html_table_cell();
                $lpheadingcell->text = html_writer::tag(
                    'h4',
                    get_string('presetavailableincourse', 'datalynx')
                );
                $lpheadingcell->colspan = 9;

                $lpheadingrow = new html_table_row();
                $lpheadingrow->cells[] = $lpheadingcell;

                $table->data[] = $lpheadingrow;

                foreach ($localpresets as $preset) {
                    $presetname = $preset->shortname;
                    $presetdescription = '';
                    $presetscreenshot = '';
                    $presetapply = html_writer::link(
                        new moodle_url($targetpage, $linkparams + ['apply' => $preset->id]),
                        $OUTPUT->pix_icon('t/switch_whole', $strapply)
                    );
                    $presetdownload = html_writer::link(
                        moodle_url::make_file_url(
                            "/pluginfile.php",
                            "/$preset->contextid/mod_datalynx/course_presets/$preset->itemid/$preset->name"
                        ),
                        $OUTPUT->pix_icon('t/download', $strdownload)
                    );
                    $presetshare = '';
                    if (has_capability('mod/datalynx:presetsviewall', $this->dlx->context)) {
                        $presetshare = html_writer::link(
                            new moodle_url(
                                $targetpage,
                                $linkparams + ['share' => $preset->id]
                            ),
                            $OUTPUT->pix_icon('i/group', $strshare)
                        );
                    }
                    $presetdelete = html_writer::link(
                        new moodle_url($targetpage, $linkparams + ['delete' => $preset->id]),
                        $OUTPUT->pix_icon('t/delete', $strdelete)
                    );
                    $presetselector = html_writer::checkbox("presetselector", $preset->id, false);

                    $table->data[] = [$presetname, $presetdescription, $presetscreenshot,
                            $presetapply, $presetdownload, $presetshare, $presetdelete, $presetselector];
                }
            }

            // Print shared presets.
            if ($sharedpresets) {
                // Heading.
                $lpheadingcell = new html_table_cell();
                $lpheadingcell->text = html_writer::tag(
                    'h4',
                    get_string('presetavailableinsite', 'datalynx')
                );
                $lpheadingcell->colspan = 9;

                $lpheadingrow = new html_table_row();
                $lpheadingrow->cells[] = $lpheadingcell;

                $table->data[] = $lpheadingrow;

                $linkparams['area'] = self::PRESET_SITEAREA;

                foreach ($sharedpresets as $preset) {
                    $presetname = $preset->shortname;
                    $presetdescription = '';
                    $presetscreenshot = '';
                    $presetapply = html_writer::link(
                        new moodle_url($targetpage, $linkparams + ['apply' => $preset->id]),
                        $OUTPUT->pix_icon('t/switch_whole', $strapply)
                    );
                    $presetdownload = html_writer::link(
                        moodle_url::make_file_url(
                            "/pluginfile.php",
                            "/$preset->contextid/mod_datalynx/site_presets/$preset->itemid/$preset->name"
                        ),
                        $OUTPUT->pix_icon('t/download', $strdownload)
                    );
                    $presetshare = '';
                    $presetdelete = '';
                    if (has_capability('mod/datalynx:managepresets', $this->dlx->context)) {
                        $presetdelete = html_writer::link(
                            new moodle_url(
                                $targetpage,
                                $linkparams + ['delete' => $preset->id]
                            ),
                            $OUTPUT->pix_icon('t/delete', $strdelete)
                        );
                    }
                    $presetselector = html_writer::checkbox("presetselector", $preset->id, false);

                    $table->data[] = [$presetname, $presetdescription, $presetscreenshot,
                            $presetapply, $presetdownload, $presetshare, $presetdelete, $presetselector,
                    ];
                }
            }

            echo html_writer::table($table);
            echo html_writer::empty_tag('br');
        }
    }

    /**
     * Print preset form
     */
    public function print_preset_form(): void {
        echo html_writer::start_tag('div', ['style' => 'width:80%;margin:auto;']);
        $mform = new mod_datalynx_preset_form(
            new moodle_url(
                '/mod/datalynx/preset/index.php',
                ['d' => $this->dlx->id(), 'sesskey' => sesskey(), 'add' => 1]
            )
        );
        $mform->set_data(null);
        $mform->display();
        echo html_writer::end_tag('div');
    }

    /**
     * Process presets
     *
     * @param object $params
     */
    public function process_presets($params): void {
        $mform = new mod_datalynx_preset_form(
            new moodle_url(
                'mod/datalynx/preset/index.php',
                ['d' => $this->dlx->id(), 'sesskey' => sesskey(), 'add' => 1]
            )
        );
        // Add presets.
        if ($data = $mform->get_data()) {
            // Preset this datalynx.
            if ($data->preset_source == 'current') {
                $this->create_preset_from_backup($data->preset_data);

                // Upload presets.
            } else {
                if ($data->preset_source == 'file') {
                    $this->create_preset_from_upload($data->uploadfile);
                }
            }
            // Apply a preset.
        } else {
            if ($params->apply && confirm_sesskey()) {
                $this->apply_preset($params->apply, $params->torestorer);
                // Rebuild course cache to show new datalynx name on the course page.
                rebuild_course_cache($this->dlx->course->id);

                // Download (bulk in zip).
            } else {
                if ($params->download && confirm_sesskey()) {
                    $this->download_presets($params->download);

                    // Share presets.
                } else {
                    if ($params->share && confirm_sesskey()) {
                        $this->share_presets($params->share);

                        // Delete presets.
                    } else {
                        if ($params->delete && confirm_sesskey()) {
                            $this->delete_presets($params->delete);
                        }
                    }
                }
            }
        }
    }

    /**
     * Create preset from backup
     *
     * @param string $userdata
     * @return bool
     */
    public function create_preset_from_backup($userdata): bool {
        global $CFG, $USER, $SESSION;

        require_once("$CFG->dirroot/backup/util/includes/backup_includes.php");

        $users = 0;
        $anon = 0;
        switch ($userdata) {
            case 'dataanon':
                $anon = 1;
                // Fall through.
            case 'data':
                $users = 1;
        }

        // Store preset settings in $SESSION.
        $SESSION->{"datalynx_{$this->dlx->cm->id}_preset"} = "$users $anon";

        $bc = new backup_controller(
            backup::TYPE_1ACTIVITY,
            $this->dlx->cm->id,
            backup::FORMAT_MOODLE,
            backup::INTERACTIVE_NO,
            backup::MODE_GENERAL,
            $USER->id
        );

        // Clear preset settings from $SESSION.
        unset($SESSION->{"datalynx_{$this->dlx->cm->id}_preset"});

        // Set users and anon in plan.
        $bc->get_plan()->get_setting('users')->set_value($users);
        $bc->get_plan()->get_setting('anonymize')->set_value($anon);
        $bc->set_status(backup::STATUS_AWAITING);

        $bc->execute_plan();
        $bc->destroy();

        $fs = get_file_storage();
        if ($users && !$anon) {
            $contextid = $this->dlx->context->id;
            $files = $fs->get_area_files($contextid, 'backup', 'activity', 0, 'timemodified', false);
        } else {
            $usercontext = context_user::instance($USER->id);
            $contextid = $usercontext->id;
            $files = $fs->get_area_files($contextid, 'user', 'backup', 0, 'timemodified', false);
        }
        if (!empty($files)) {
            $coursecontext = context_course::instance($this->dlx->course->id);
            foreach ($files as $file) {
                if ($file->get_contextid() != $contextid) {
                    continue;
                }
                $preset = new stdClass();
                $preset->contextid = $coursecontext->id;
                $preset->component = 'mod_datalynx';
                $preset->filearea = self::PRESET_COURSEAREA;
                $preset->filepath = '/';
                $preset->filename = clean_filename(
                    str_replace(' ', '_', $this->dlx->data->name) . '-datalynx-preset-' .
                        gmdate("Ymd_Hi") . '-' .
                        str_replace(' ', '-', get_string("preset$userdata", 'datalynx')) .
                    '.mbz'
                );

                $fs->create_file_from_storedfile($preset, $file);
                $file->delete();
                return true;
            }
        }
        return false;
    }

    /**
     * Create preset from upload
     *
     * @param int $draftid
     * @return bool
     */
    public function create_preset_from_upload($draftid): bool {
        global $USER;

        $usercontext = context_user::instance($USER->id);
        $fs = get_file_storage();
        if (
            $files = $fs->get_area_files(
                $usercontext->id,
                'user',
                'draft',
                $draftid,
                'sortorder',
                false
            )
        ) {
            $file = reset($files);
            $coursecontext = context_course::instance($this->dlx->course->id);
            $preset = new stdClass();
            $preset->contextid = $coursecontext->id;
            $preset->component = 'mod_datalynx';
            $preset->filearea = self::PRESET_COURSEAREA;
            $preset->filepath = '/';

            $ext = pathinfo($file->get_filename(), PATHINFO_EXTENSION);
            if ($ext == 'mbz') {
                $preset->filename = $file->get_filename();
                $fs->create_file_from_storedfile($preset, $file);
            } else {
                if ($ext == 'zip') {
                    // Extract files to the draft area.
                    $zipper = get_file_packer('application/zip');
                    $file->extract_to_storage($zipper, $usercontext->id, 'user', 'draft', $draftid, '/');
                    $file->delete();

                    if (
                        $files = $fs->get_area_files(
                            $usercontext->id,
                            'user',
                            'draft',
                            $draftid,
                            'sortorder',
                            false
                        )
                    ) {
                        foreach ($files as $file) {
                            $ext = pathinfo($file->get_filename(), PATHINFO_EXTENSION);
                            if ($ext == 'mbz') {
                                $preset->filename = $file->get_filename();
                                $fs->create_file_from_storedfile($preset, $file);
                            }
                        }
                    }
                }
            }
            $fs->delete_area_files($usercontext->id, 'user', 'draft', $draftid);
            return true;
        }
        return false;
    }

    /**
     * Apply preset
     *
     * @param int $userpreset
     * @param bool $torestorer
     */
    public function apply_preset($userpreset, $torestorer = true): void {
        global $DB, $CFG, $USER;

        // Extract the backup file to the temp folder.
        $folder = 'tmp-' . $this->dlx->context->id . '-' . time();
        $backuptempdir = make_temp_directory("backup/$folder");
        $zipper = get_file_packer('application/x-gzip');
        $file = $this->get_preset_file((int) $userpreset, [self::PRESET_COURSEAREA, self::PRESET_SITEAREA]);
        if (!$file) {
            throw new moodle_exception('invalidrecord', 'error', '', 'files');
        }
        $file->extract_to_pathname($zipper, $backuptempdir);

        require_once("$CFG->dirroot/backup/util/includes/restore_includes.php");

        // Anonymous users cleanup.
        $DB->delete_records_select(
            'user',
            $DB->sql_like('firstname', '?'),
            ['%anonfirstname%']
        );

        $transaction = $DB->start_delegated_transaction();
        $rc = new restore_controller(
            $folder,
            $this->dlx->course->id,
            backup::INTERACTIVE_NO,
            backup::MODE_GENERAL,
            $USER->id,
            backup::TARGET_CURRENT_ADDING
        );

        $rc->execute_precheck();

        // Get the datalynx restore activity task.
        $tasks = $rc->get_plan()->get_tasks();
        $datalynxtask = null;
        foreach ($tasks as &$task) {
            if ($task instanceof restore_datalynx_activity_task) {
                $datalynxtask = &$task;
                break;
            }
        }

        if ($datalynxtask) {
            $datalynxtask->set_activityid($this->dlx->id());
            $datalynxtask->set_moduleid($this->dlx->cm->id);
            $datalynxtask->set_contextid($this->dlx->context->id);
            if ($torestorer) {
                $datalynxtask->set_ownerid($USER->id);
            }

            $rc->set_status(backup::STATUS_AWAITING);
            $rc->execute_plan();

            $transaction->allow_commit();
            \mod_datalynx\local\definition_cache::invalidate($this->dlx->id());
            // Rc cleanup.
            $rc->destroy();
            // Anonymous users cleanup.
            $DB->delete_records_select(
                'user',
                $DB->sql_like('firstname', '?'),
                ['%anonfirstname%']
            );

            redirect(new moodle_url('/mod/datalynx/view.php', ['d' => $this->dlx->id()]));
        } else {
            $rc->destroy();
        }
    }

    /**
     * Download presets
     *
     * @param string $presetids
     */
    public function download_presets($presetids): bool {
        if (headers_sent()) {
            throw new moodle_exception('headerssent');
        }

        if (!$pids = explode(',', $presetids)) {
            return false;
        }

        $presets = [];
        $fs = get_file_storage();

        // Try first course area.
        $coursecontext = context_course::instance($this->dlx->course->id);
        $contextid = $coursecontext->id;

        if ($files = $fs->get_area_files($contextid, 'mod_datalynx', self::PRESET_COURSEAREA)) {
            foreach ($files as $file) {
                if (empty($pids)) {
                    break;
                }

                if (!$file->is_directory()) {
                    $key = array_search($file->get_id(), $pids);
                    if ($key !== false) {
                        $presets[$file->get_filename()] = $file;
                        unset($pids[$key]);
                    }
                }
            }
        }

        // Try site area.
        if (!empty($pids)) {
            if (
                $files = $fs->get_area_files(
                    self::PRESET_SITECONTEXT,
                    'mod_datalynx',
                    self::PRESET_SITEAREA
                )
            ) {
                foreach ($files as $file) {
                    if (empty($pids)) {
                        break;
                    }

                    if (!$file->is_directory()) {
                        $key = array_search($file->get_id(), $pids);
                        if ($key !== false) {
                            $presets[$file->get_filename()] = $file;
                            unset($pids[$key]);
                        }
                    }
                }
            }
        }

        $downloaddir = make_temp_directory('download');
        $filename = 'presets.zip';
        $downloadfile = "$downloaddir/$filename";

        $zipper = get_file_packer('application/x-gzip');
        $zipper->archive_to_pathname($presets, $downloadfile);

        header("Content-Type: application/download\n");
        header("Content-Disposition: attachment; filename=\"$filename\"");
        header('Expires: 0');
        header('Cache-Control: must-revalidate,post-check=0,pre-check=0');
        header('Pragma: public');
        $downloadhandler = fopen($downloadfile, 'rb');
        print fread($downloadhandler, filesize($downloadfile));
        fclose($downloadhandler);
        unlink($downloadfile);
        exit(0);
    }

    /**
     * Share presets
     *
     * @param string $presetids
     * @return bool
     */
    public function share_presets($presetids): bool {
        if (!has_capability('mod/datalynx:presetsviewall', $this->dlx->context)) {
            return false;
        }

        $fs = get_file_storage();
        $filerecord = new stdClass();
        $filerecord->contextid = self::PRESET_SITECONTEXT;
        $filerecord->component = 'mod_datalynx';
        $filerecord->filearea = self::PRESET_SITEAREA;
        $filerecord->filepath = '/';

        // Only presets of this course can be shared, never another file of the site.
        foreach (explode(',', $presetids) as $pid) {
            if ($file = $this->get_preset_file((int) $pid, [self::PRESET_COURSEAREA])) {
                $fs->create_file_from_storedfile($filerecord, $file);
            }
        }
        return true;
    }

    /**
     * A preset file the user may use: a file in the presets of this course or in the site presets
     * that the presets list offers to the user (their own, or all with mod/datalynx:presetsviewall).
     *
     * @param int $fileid
     * @param string[] $areas the preset areas to accept (PRESET_COURSEAREA, PRESET_SITEAREA)
     * @return stored_file|null
     */
    public function get_preset_file(int $fileid, array $areas): ?stored_file {
        global $USER;

        if ($fileid <= 0) {
            return null;
        }
        $file = get_file_storage()->get_file_by_id($fileid);
        if (!$file || $file->is_directory() || $file->get_component() !== 'mod_datalynx') {
            return null;
        }
        $contexts = [
            self::PRESET_COURSEAREA => (int) context_course::instance($this->dlx->course->id)->id,
            self::PRESET_SITEAREA => (int) self::PRESET_SITECONTEXT,
        ];
        $area = $file->get_filearea();
        if (!in_array($area, $areas, true) || !isset($contexts[$area]) || (int) $file->get_contextid() !== $contexts[$area]) {
            return null;
        }
        if ($file->get_userid() != $USER->id && !has_capability('mod/datalynx:presetsviewall', $this->dlx->context)) {
            return null;
        }
        return $file;
    }

    /**
     * Delete presets
     *
     * @param string $presetids
     * @return bool
     */
    public function delete_presets($presetids): bool {
        if (!$pids = explode(',', $presetids)) {
            return false;
        }

        if (!has_capability('mod/datalynx:managepresets', $this->dlx->context)) {
            return false;
        }

        $fs = get_file_storage();

        // Try first course area.
        $coursecontext = context_course::instance($this->dlx->course->id);
        $contextid = $coursecontext->id;

        if ($files = $fs->get_area_files($contextid, 'mod_datalynx', self::PRESET_COURSEAREA)) {
            foreach ($files as $file) {
                if (empty($pids)) {
                    break;
                }

                if (!$file->is_directory()) {
                    $key = array_search($file->get_id(), $pids);
                    if ($key !== false) {
                        $file->delete();
                        unset($pids[$key]);
                    }
                }
            }
        }

        // Try site area.
        if (!empty($pids)) {
            if (
                $files = $fs->get_area_files(
                    self::PRESET_SITECONTEXT,
                    'mod_datalynx',
                    self::PRESET_SITEAREA
                )
            ) {
                foreach ($files as $file) {
                    if (empty($pids)) {
                        break;
                    }

                    if (!$file->is_directory()) {
                        $key = array_search($file->get_id(), $pids);
                        if ($key !== false) {
                            $file->delete();
                            unset($pids[$key]);
                        }
                    }
                }
            }
        }
        return true;
    }
}
