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
 * Live character counter below a textarea with a character limit (GOV.UK "Character count").
 *
 * Counts like the server (datalynxfield_textarea\renderer::count_characters()): every Unicode
 * character once, a line break once, without leading and trailing white space. The visible
 * counter updates at once; screen readers hear the state in a polite live region after a pause
 * in typing. Text may go beyond the limit: nothing is cut off, the server refuses to save it.
 *
 * @module     mod_datalynx/textarea_charcount
 * @copyright  2026 Wunderbyte GmbH
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/** @var {number} Milliseconds without typing before screen readers hear the state. */
const ANNOUNCE_DELAY = 1000;

/** @var {string[]} What PHP's trim() strips: space, tab, line feed, carriage return, NUL, vertical tab. */
const TRIMMED = [' ', '\t', '\n', '\r', String.fromCharCode(0), String.fromCharCode(11)];

/**
 * The number of characters as the server counts them.
 *
 * @param {string} text
 * @returns {number}
 */
export const countCharacters = (text) => {
    // Count code points, not UTF-16 units: an emoji is one character.
    const chars = Array.from(String(text).replace(/\r\n?/g, '\n'));
    let start = 0;
    let end = chars.length;
    while (start < end && TRIMMED.includes(chars[start])) {
        start++;
    }
    while (end > start && TRIMMED.includes(chars[end - 1])) {
        end--;
    }
    return end - start;
};

/**
 * A count with the thousands separator of the language.
 *
 * @param {number} count
 * @param {string} separator
 * @returns {string}
 */
const formatCount = (count, separator) => String(count).replace(/\B(?=(\d{3})+(?!\d))/g, separator);

/**
 * What the counter shows (see renderer::char_counter_state()).
 *
 * @param {number} count
 * @param {number} min
 * @param {number} max
 * @returns {{template: string, count: number, remaining: number, over: number, invalid: boolean}}
 */
const counterState = (count, min, max) => {
    const over = max ? Math.max(0, count - max) : 0;
    let template = max ? 'remaining' : 'count';
    if (over === 1) {
        template = 'toomanyone';
    } else if (over > 1) {
        template = 'toomany';
    }
    return {
        template,
        count,
        remaining: max ? Math.max(0, max - count) : 0,
        over,
        invalid: over > 0 || (min > 0 && count > 0 && count < min),
    };
};

/**
 * Start the counter of one textarea.
 *
 * @param {Object} config
 * @param {string} config.id id of the textarea
 * @param {Object} config.templates remaining, toomany, toomanyone, count with {remaining}, {over}, {count}
 * @param {string} config.thousandssep
 */
export const init = (config) => {
    const textarea = document.getElementById(config.id);
    const name = textarea ? textarea.name : '';
    const counter = document.getElementById(`${name}_charcount`);
    const status = document.getElementById(`${name}_charstatus`);
    if (!textarea || !counter || !status || textarea.dataset.charcountReady) {
        return;
    }
    textarea.dataset.charcountReady = '1';
    const max = parseInt(textarea.dataset.charcountMax || '0', 10);
    const min = parseInt(textarea.dataset.charcountMin || '0', 10);
    let timer = null;

    const message = () => {
        const state = counterState(countCharacters(textarea.value), min, max);
        const text = config.templates[state.template]
            .replace('{remaining}', formatCount(state.remaining, config.thousandssep))
            .replace('{over}', formatCount(state.over, config.thousandssep))
            .replace('{count}', formatCount(state.count, config.thousandssep));
        return {text, invalid: state.invalid};
    };

    const update = () => {
        const {text, invalid} = message();
        counter.textContent = text;
        counter.classList.toggle('text-danger', invalid);
        if (invalid) {
            textarea.setAttribute('aria-invalid', 'true');
        } else {
            textarea.removeAttribute('aria-invalid');
        }
        clearTimeout(timer);
        timer = setTimeout(() => {
            status.textContent = message().text;
        }, ANNOUNCE_DELAY);
    };

    textarea.addEventListener('input', update);
    update();
    // The first state is part of the description; it is not announced on page load.
    clearTimeout(timer);
};
