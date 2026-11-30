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
 * Language strings for the fieldgroup field type.
 *
 * @package    datalynxfield_fieldgroup
 * @subpackage fieldgroup
 * @copyright  2018 michael pollak <moodle@michaelpollak.org>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['addbuttontext'] = 'Text of the add button';
$string['addbuttontext_help'] = 'Text of the button that adds a row in the entry form, for example "Add receipt". Leave empty to use "Add row".';
$string['addrow'] = 'Add row';
$string['fieldformataggavg'] = 'Average';
$string['fieldformataggcount'] = 'Count';
$string['fieldformataggmax'] = 'Maximum';
$string['fieldformataggmin'] = 'Minimum';
$string['fieldformataggregation'] = 'Aggregation';
$string['fieldformataggregation_help'] = 'How the values of each number subfield are combined across all lines of the fieldgroup. "Sum" adds the values, "Average" takes the mean, "Minimum"/"Maximum" take the smallest/largest value, and "Count" reports how many lines have a value.';
$string['fieldformataggsum'] = 'Sum';
$string['fieldformatdecimals'] = 'Decimal places';
$string['fieldformatdecimals_help'] = 'Number of decimal places to display for the aggregated value. Leave empty to use each number subfield\'s own decimal setting.';
$string['fieldformatlabel'] = 'Totals label';
$string['fieldformatlabel_help'] = 'Text shown next to the totals row. Leave empty to use the default "Total".';
$string['fieldformattotal'] = 'Total';
$string['pluginname'] = 'Fieldgroup';
$string['privacy:metadata'] = 'Fieldgroups do not store personal data.';
$string['rowadded'] = '{$a} added';
$string['rowcleared'] = '{$a} cleared';
$string['rowdeleted'] = '{$a} deleted';
$string['rowlabel'] = '{$a->group}, row {$a->line}';
$string['teamoptionsignored'] = 'These team member fields of the field group have team options set that have no effect inside a field group (edit rights and visibility for members, self subscription, team field, notifications): {$a}. Inside a field group a team member field is a plain list of people.';
