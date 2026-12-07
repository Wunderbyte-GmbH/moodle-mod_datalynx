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
 * @package datalynxfield_time
 * @subpackage time
 * @copyright 2013 onwards edulabs.org and associated programmers
 * @copyright based on the work by 2012 Itamar Tzadok
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['browserinputfrom'] = 'Please enter a date from {$a->from} on.';
$string['browserinputinvalid'] = 'Please enter a valid date.';
$string['browserinputplaceholder'] = 'YYYY-MM-DD';
$string['browserinputplaceholdertime'] = 'YYYY-MM-DD hh:mm';
$string['browserinputrange'] = 'Please enter a date between {$a->from} and {$a->to}.';
$string['browserinputto'] = 'Please enter a date up to {$a->to}.';
$string['dateformat'] = 'Date format';
$string['dateformat_help'] = 'PHP date format string (e.g. %%d %%B %%Y) or "timestamp".';
$string['dateonly'] = 'Date only';
$string['dateonly_help'] = 'Select this option to display only the date portion of the field value and a date only selector when the field is edited.';
$string['day'] = 'Day';
$string['displayformat'] = 'Display format';
$string['displayformat_help'] = 'You can set a custom display format for the field value. Format options can be found at
 <a href="https://php.net/manual/en/function.strftime.php">PHP strftime format</a>.';
$string['fromtimestamp'] = 'From timestamp: ';
$string['hour'] = 'Hour';
$string['inputstyle'] = 'Input style';
$string['inputstyle_browser'] = 'Browser date field';
$string['inputstyle_dropdowns'] = 'Day, month and year menus';
$string['inputstyle_help'] = 'How the date is entered.

* Moodle date selector: menus for day, month and year with an "Enable" checkbox. Once enabled they show today\'s date.
* Day, month and year menus: three menus that start empty.
* Browser date field: one field that starts empty; the date is typed or picked from a calendar, phones show their own date picker. The browser shows the date in its own language format. A required field shows a message as long as no date is entered, so no default date can be saved by accident.';
$string['inputstyle_selector'] = 'Moodle date selector';
$string['minute'] = 'Minute';
$string['month'] = 'Month';
$string['pluginname'] = 'Time';
$string['privacy:metadata'] = 'Timestamps do not store personal data.';
$string['startyear'] = 'Start year';
$string['startyear_help'] = 'Year value (YYYY). This value determines the min year value in the date/time selector in editing mode. Leave 0 or empty to use Moodle default.';
$string['stopyear'] = 'Stop year';
$string['stopyear_help'] = 'Year value (YYYY). This value determines the max year value in the date/time selector in editing mode. Leave 0 or empty to use Moodle default.';
$string['year'] = 'Year';
