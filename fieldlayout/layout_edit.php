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
 * @copyright 2014 Ivan Šakić
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_datalynx\datalynx;
use mod_datalynx\form\datalynxfield_layout_form;
use mod_datalynx\local\field\datalynxfield_layout;
use mod_datalynx\local\layout_presets;

require_once('../../../config.php');

$urlparams = new stdClass();
$urlparams->d = required_param('d', PARAM_INT);
$urlparams->id = required_param('id', PARAM_INT);
$urlparams->action = optional_param('action', 'edit', PARAM_ALPHA);
$urlparams->confirmed = optional_param('confirmed', false, PARAM_BOOL);

$dlx = new datalynx($urlparams->d);

require_login($dlx->data->course, false, $dlx->cm);

$dlx->set_page('renderer/renderer_edit', ['urlparams' => $urlparams]);

require_sesskey();
require_capability('mod/datalynx:managetemplates', $dlx->context);

// The field layout must belong to this instance.
if ($urlparams->id && !$DB->record_exists('datalynx_renderers', ['id' => $urlparams->id, 'dataid' => $dlx->id()])) {
    throw new moodle_exception('invalidrecord', 'error', '', 'datalynx_renderers');
}

$returnurl = new moodle_url('/mod/datalynx/fieldlayout/index.php', ['d' => $dlx->id()]);

switch ($urlparams->action) {
    case "edit":
        $mform = new datalynxfield_layout_form($dlx);

        if ($mform->is_cancelled()) {
            redirect($returnurl);
        } else {
            if ($data = $mform->get_data()) {
                if (!$data->id) {
                    $id = datalynxfield_layout::insert_renderer($data);
                } else {
                    datalynxfield_layout::update_renderer($data);
                }
                redirect(
                    $returnurl,
                    get_string('layoutsaved', 'datalynx'),
                    null,
                    \core\output\notification::NOTIFY_SUCCESS
                );
            }
        }

        $dlx->print_header(
            ['tab' => 'renderers', 'nonotifications' => true, 'urlparams' => $urlparams]
        );

        if ($urlparams->id) {
            $data = datalynxfield_layout::get_record($urlparams->id);
            $mform->set_data($data);
            echo html_writer::tag(
                'h2',
                get_string('editinglayout', 'datalynx', $data->name),
                ['class' => 'mdl-align']
            );
        } else {
            echo html_writer::tag(
                'h2',
                get_string('newlayout', 'datalynx'),
                ['class' => 'mdl-align']
            );
        }

        // Hand the preset catalogue to the editor JS as a JSON blob (avoids the js_call_amd argument
        // size limit, mirroring the patterndialogue options pattern in view/view_edit.php).
        echo html_writer::tag('script', json_encode(layout_presets::all()), [
            'type' => 'application/json',
            'id' => 'mod_datalynx-layouteditor-presets',
        ]);
        $PAGE->requires->js_call_amd('mod_datalynx/layouteditor', 'init');

        $mform->display();
        $dlx->print_footer();

        break;

    case "duplicate":
        if ($urlparams->confirmed) {
            datalynxfield_layout::duplicate_renderer($urlparams->id);
            redirect(
                $returnurl,
                get_string('layoutduplicated', 'datalynx'),
                null,
                \core\output\notification::NOTIFY_SUCCESS
            );
        } else {
            $data = datalynxfield_layout::get_renderer_by_id($urlparams->id);
            $urlparams->confirmed = true;
            $dlx->print_header(
                ['tab' => 'renderers', 'nonotifications' => true,
                'urlparams' => $urlparams]
            );
            echo html_writer::tag(
                'h2',
                get_string('duplicatinglayout', 'datalynx', $data->get_name()),
                ['class' => 'mdl-align']
            );
            echo $OUTPUT->confirm(
                get_string('confirmlayoutduplicate', 'datalynx'),
                new moodle_url('layout_edit.php', (array) $urlparams),
                $returnurl
            );
            $dlx->print_footer();
        }
        break;

    case "delete":
        if ($urlparams->confirmed) {
            datalynxfield_layout::delete_renderer($urlparams->id);
            redirect(
                $returnurl,
                get_string('layoutdeleted', 'datalynx'),
                null,
                \core\output\notification::NOTIFY_SUCCESS
            );
        } else {
            $data = datalynxfield_layout::get_renderer_by_id($urlparams->id);
            $urlparams->confirmed = true;
            $dlx->print_header(
                ['tab' => 'renderers', 'nonotifications' => true,
                'urlparams' => $urlparams]
            );
            echo html_writer::tag(
                'h2',
                get_string('deletinglayout', 'datalynx', $data->get_name()),
                ['class' => 'mdl-align']
            );
            echo $OUTPUT->confirm(
                get_string('confirmlayoutdelete', 'datalynx'),
                new moodle_url('layout_edit.php', (array) $urlparams),
                $returnurl
            );
            $dlx->print_footer();
        }
        break;

    default:
        redirect($returnurl);
        break;
}
