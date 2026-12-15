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
 * @package datalynxfield_textarea
 * @subpackage textarea
 * @copyright 2014 Ivan Šakić
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace datalynxfield_textarea;

use mod_datalynx\form\datalynxfield_form;

/**
 * Textarea field form class.
 */
class form extends datalynxfield_form {
    /**
     * Define the field attributes.
     */
    public function field_definition(): void {
        $mform = &$this->_form;

        $mform->addElement('header', 'fieldattributeshdr', get_string('fieldattributes', 'datalynx'));

        // Field width (cols).
        $mform->addElement(
            'text',
            'param2',
            get_string('cols', 'datalynxfield_textarea'),
            ['size' => '8']
        );
        $mform->setType('param2', PARAM_INT);
        $mform->addRule('param2', null, 'numeric', null, 'client');

        // Field height (rows).
        $mform->addElement(
            'text',
            'param3',
            get_string('rows', 'datalynxfield_textarea'),
            ['size' => '8']
        );
        $mform->setType('param3', PARAM_INT);
        $mform->addRule('param3', null, 'numeric', null, 'client');

        // Word limits, checked when an entry is saved. Empty or 0 means no limit.
        $mform->addElement('text', 'param8', get_string('wordcountmin', 'datalynxfield_textarea'), ['size' => '8']);
        $mform->setType('param8', PARAM_INT);
        $mform->addRule('param8', null, 'numeric', null, 'client');
        $mform->addHelpButton('param8', 'wordcountmin', 'datalynxfield_textarea');

        $mform->addElement('text', 'param7', get_string('wordcountmax', 'datalynxfield_textarea'), ['size' => '8']);
        $mform->setType('param7', PARAM_INT);
        $mform->addRule('param7', null, 'numeric', null, 'client');
        $mform->addHelpButton('param7', 'wordcountmax', 'datalynxfield_textarea');

        // Character limits, checked when an entry is saved and counted live while typing.
        // Empty or 0 means no limit.
        $mform->addElement('text', 'param10', get_string('charcountmin', 'datalynxfield_textarea'), ['size' => '8']);
        $mform->setType('param10', PARAM_INT);
        $mform->addRule('param10', null, 'numeric', null, 'client');
        $mform->addHelpButton('param10', 'charcountmin', 'datalynxfield_textarea');

        $mform->addElement('text', 'param9', get_string('charcountmax', 'datalynxfield_textarea'), ['size' => '8']);
        $mform->setType('param9', PARAM_INT);
        $mform->addRule('param9', null, 'numeric', null, 'client');
        $mform->addHelpButton('param9', 'charcountmax', 'datalynxfield_textarea');
    }
}
