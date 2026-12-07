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
 * Turns the inputs of time fields with the input style "Browser date field" into the browser's
 * date field (type date or datetime-local).
 *
 * The server renders them as text inputs, so the form works without this script too (the date is
 * then typed as YYYY-MM-DD). The values have the same format in both cases.
 *
 * @module     mod_datalynx/dateinput
 * @copyright  2026 Wunderbyte GmbH
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Switch every date input on the page that is not switched yet. Safe to call more than once.
 */
export const init = () => {
    document.querySelectorAll('input[data-datalynx-dateinput]').forEach((input) => {
        const type = input.dataset.datalynxDateinput;
        if (type !== 'date' && type !== 'datetime-local') {
            return;
        }
        if (input.type === type) {
            return;
        }
        input.type = type;
        // A browser without such a field keeps the text input and its YYYY-MM-DD hint.
        if (input.type === type) {
            input.removeAttribute('placeholder');
        }
    });
};
