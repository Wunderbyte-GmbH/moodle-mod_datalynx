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
 * @copyright 2013 onwards edulabs.org and associated programmers
 * @copyright based on the work  by 2011 Itamar Tzadok
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['charcountcount'] = '{$a->count} characters, at least {$a->min}.';
$string['charcountinfoboth'] = 'Between {$a->min} and {$a->max} characters (including spaces).';
$string['charcountinfomax'] = 'Maximum {$a->max} characters (including spaces).';
$string['charcountinfomin'] = 'Minimum {$a->min} characters (including spaces).';
$string['charcountmax'] = 'Maximum characters';
$string['charcountmax_help'] = 'Entries with more characters than this cannot be saved. Every character counts, spaces too; a line break counts as one character, leading and trailing spaces do not count. While typing, a counter below the field shows how many characters are left. Text can still be typed or pasted beyond the limit, so nothing is cut off. Leave empty or 0 for no limit.';
$string['charcountmaxerror'] = 'Please use at most {$a->max} characters (currently {$a->count}).';
$string['charcountmin'] = 'Minimum characters';
$string['charcountmin_help'] = 'Entries with fewer characters than this cannot be saved. Counted like the maximum. An empty field is only rejected if the field is required. Leave empty or 0 for no minimum.';
$string['charcountminerror'] = 'Please use at least {$a->min} characters (currently {$a->count}).';
$string['charcountremaining'] = '{$a->remaining} of {$a->max} characters remaining.';
$string['charcounttoomany'] = '{$a->over} characters too many. Maximum {$a->max} characters.';
$string['charcounttoomanyone'] = '1 character too many. Maximum {$a->max} characters.';
$string['cols'] = 'Columns';
$string['fieldformatmaxlength'] = 'Excerpt length (characters)';
$string['fieldformatmaxlength_help'] = 'Creates an excerpt by showing only the first N characters of the text in views, followed by an ellipsis (…). This only affects how the value is displayed — the full text is always stored and available for editing. Leave empty or 0 to display the full text.';
$string['pluginname'] = 'Text area';
$string['privacy:metadata'] = 'Textareas do not store personal data.';
$string['rows'] = 'Rows';
$string['wordcountmax'] = 'Maximum words';
$string['wordcountmax_help'] = 'Entries with more words than this cannot be saved. Leave empty or 0 for no limit.';
$string['wordcountmaxerror'] = 'Please use at most {$a->max} words (currently {$a->count}).';
$string['wordcountmin'] = 'Minimum words';
$string['wordcountmin_help'] = 'Entries with fewer words than this cannot be saved. An empty field is only rejected if the field is required. Leave empty or 0 for no minimum.';
$string['wordcountminerror'] = 'Please use at least {$a->min} words (currently {$a->count}).';
$string['wordcountshow'] = 'Show wordcount bar';
