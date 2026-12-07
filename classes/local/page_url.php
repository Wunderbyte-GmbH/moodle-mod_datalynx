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

namespace mod_datalynx\local;

use moodle_url;

/**
 * The URL of a datalynx page as Moodle knows it ($PAGE->url).
 *
 * Moodle links to this URL from the language menu, after a login, from the edit mode switch, from
 * block actions and from ratings and comments without JavaScript. On a view it therefore carries
 * what the view shows (the open entries, the page, the search), so that these links come back to
 * the same entries (#349). It never carries an action (delete, approve, save, ...): following such
 * a link must not repeat it.
 *
 * @package    mod_datalynx
 * @copyright  2026 Wunderbyte GmbH
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class page_url {
    /** @var string[] Pages that show a view. */
    private const VIEW_PAGES = ['view', 'embed'];

    /**
     * @var array Request parameters that select what a view shows, with their types: the entries
     * open for editing, the entries shown, the page and the options of the user's search.
     */
    private const VIEW_STATE = [
        'editentries' => PARAM_SEQUENCE,
        'new' => PARAM_INT,
        'eids' => PARAM_SEQUENCE,
        'page' => PARAM_INT,
        'uperpage' => PARAM_INT,
        'cfilter' => PARAM_INT,
        'usort' => PARAM_RAW,
        'usearch' => PARAM_RAW,
        'uselection' => PARAM_INT,
        'ugroupby' => PARAM_INT,
        'users' => PARAM_SEQUENCE,
        'groups' => PARAM_SEQUENCE,
        'usersearch' => PARAM_RAW,
        'sourceview' => PARAM_INT,
    ];

    /** @var string[] Parameters that open entries in the edit form. */
    private const OPEN_ENTRIES = ['editentries', 'new'];

    /**
     * The URL of a datalynx page.
     *
     * @param string $page the page file without .php, e.g. view or field/index
     * @param array $params the parameters of the page (d, view, filter, ...)
     * @param int $edit the block editing switch of the request, -1 if it has none
     * @return moodle_url
     */
    public static function build(string $page, array $params, int $edit = -1): moodle_url {
        if (in_array($page, self::VIEW_PAGES, true)) {
            $params += self::view_state();
        }
        if ($edit !== -1) {
            $params['edit'] = $edit;
        }
        return new moodle_url("/mod/datalynx/{$page}.php", $params);
    }

    /**
     * What the request asks the view to show, without empty values.
     *
     * @return array parameter => value
     */
    public static function view_state(): array {
        $state = [];
        foreach (self::VIEW_STATE as $name => $type) {
            $value = optional_param($name, '', $type);
            if ($value !== '' && $value !== 0 && $value !== '0') {
                $state[$name] = $value;
            }
        }
        return $state;
    }

    /**
     * The URL without the entries open in the edit form, e.g. to run an action on entries from it.
     *
     * @param moodle_url $url
     * @return moodle_url a copy
     */
    public static function without_open_entries(moodle_url $url): moodle_url {
        $copy = new moodle_url($url);
        $copy->remove_params(...self::OPEN_ENTRIES);
        return $copy;
    }
}
