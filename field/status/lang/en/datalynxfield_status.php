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
 * @package datalynxfield_status
 * @subpackage _status
 * @copyright 2013 Ivan Šakić
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['fieldformatdisplay'] = 'Display in forms';
$string['fieldformatdisplay_help'] = 'How ##status:<format name>## works in a form.

* **Switch**: the draft / final submission switch, as ##status##.
* **Hidden: save as draft**: nothing is shown; saving the form saves the entry as draft. Put it into the first form of a new entry, so the entry is a draft from its first save and others see it only after the final submission.
* **Hidden: save as final submission**: nothing is shown; saving the form submits the entry finally.

A final submission is never turned back into a draft by a form. Outside forms, the hidden formats show nothing. The formats named *draft* and *final* are hidden ones and work without being created first.';
$string['fieldformatdisplaydraft'] = 'Hidden: save as draft';
$string['fieldformatdisplayfinal'] = 'Hidden: save as final submission';
$string['fieldformatdisplayswitch'] = 'Switch (draft / final submission)';
$string['pluginname'] = 'Datalynx Status Field';
$string['privacy:metadata'] = 'The status field stores no data of its own. The status is part of the entry, which mod_datalynx exports and deletes.';
