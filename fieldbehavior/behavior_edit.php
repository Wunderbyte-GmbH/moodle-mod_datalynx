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

use mod_datalynx\form\datalynxfield_behavior_form;
use mod_datalynx\local\field\datalynxfield_behavior;

require_once('../../../config.php');

$urlparams = new stdClass();
$urlparams->d = required_param('d', PARAM_INT);
$urlparams->id = required_param('id', PARAM_INT);
$urlparams->action = optional_param('action', 'edit', PARAM_ALPHA);
$urlparams->confirmed = optional_param('confirmed', false, PARAM_BOOL);

$dlx = new mod_datalynx\datalynx($urlparams->d);

require_login($dlx->data->course, false, $dlx->cm);

$dlx->set_page('behavior/behavior_edit', ['urlparams' => $urlparams]);

require_sesskey();
require_capability('mod/datalynx:managetemplates', $dlx->context);

// The behaviour must belong to this instance.
if ($urlparams->id && !$DB->record_exists('datalynx_behaviors', ['id' => $urlparams->id, 'dataid' => $dlx->id()])) {
    throw new moodle_exception('invalidrecord', 'error', '', 'datalynx_behaviors');
}

$returnurl = new moodle_url('/mod/datalynx/fieldbehavior/index.php', ['d' => $dlx->id()]);

switch ($urlparams->action) {
    case "edit":
        $mform = new datalynxfield_behavior_form($dlx);

        if ($mform->is_cancelled()) {
            redirect($returnurl);
        } else {
            if ($data = $mform->get_data()) {
                if (!$data->id) {
                    $id = datalynxfield_behavior::insert_behavior($data);
                } else {
                    datalynxfield_behavior::update_behavior($data);
                }
                redirect($returnurl);
            }
        }

        $dlx->print_header(['tab' => 'behaviors', 'nonotifications' => true, 'urlparams' => $urlparams]);

        if ($urlparams->id) {
            $data = datalynxfield_behavior::get_behavior($urlparams->id);
            $mform->set_data($data);
            echo html_writer::tag(
                'h2',
                get_string('editingbehavior', 'datalynx', $data->name),
                ['class' => 'mdl-align']
            );
        } else {
            $defaultdata = datalynxfield_behavior::get_default_form_data($dlx);
            $mform->set_data($defaultdata);
            echo html_writer::tag(
                'h2',
                get_string('newbehavior', 'datalynx'),
                ['class' => 'mdl-align']
            );
        }

        $mform->display();
        $dlx->print_footer();

        break;

    case "duplicate":
        if ($urlparams->confirmed) {
            datalynxfield_behavior::duplicate_behavior($urlparams->id);
            redirect($returnurl);
        } else {
            $data = datalynxfield_behavior::get_behavior($urlparams->id);
            $urlparams->confirmed = true;
            $dlx->print_header(['tab' => 'behaviors', 'nonotifications' => true, 'urlparams' => $urlparams]);
            echo html_writer::tag(
                'h2',
                get_string('duplicatingbehavior', 'datalynx', $data->name),
                ['class' => 'mdl-align']
            );
            echo $OUTPUT->confirm(
                get_string('confirmbehaviorduplicate', 'datalynx'),
                new moodle_url('behavior_edit.php', (array) $urlparams),
                $returnurl
            );
            $dlx->print_footer();
        }
        break;

    case "delete":
        if ($urlparams->confirmed) {
            datalynxfield_behavior::delete_behavior($urlparams->id);
            redirect($returnurl);
        } else {
            $data = datalynxfield_behavior::get_behavior($urlparams->id);
            $urlparams->confirmed = true;
            $dlx->print_header(
                ['tab' => 'behaviors', 'nonotifications' => true,
                'urlparams' => $urlparams]
            );
            echo html_writer::tag(
                'h2',
                get_string('deletingbehavior', 'datalynx', $data->name),
                ['class' => 'mdl-align']
            );
            echo $OUTPUT->confirm(
                get_string('confirmbehaviordelete', 'datalynx'),
                new moodle_url('behavior_edit.php', (array) $urlparams),
                $returnurl
            );
            $dlx->print_footer();
        }
        break;

    default:
        redirect($returnurl);
        break;
}
