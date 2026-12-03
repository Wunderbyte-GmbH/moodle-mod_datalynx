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
 * @copyright based on the work by 2011 Itamar Tzadok
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_datalynx\local\view;

use cache;
use calc_formula;
use coding_exception;
use datalynxfield_rating\field as datalynxfield_rating;
use datalynxfield_status\field as datalynxfield_status;
use mod_datalynx\local\entry\entry_submission_service;
use mod_datalynx\local\field\datalynxfield_behavior;
use HTML_QuickForm;
use html_writer;
use mod_datalynx\datalynx;
use mod_datalynx\local\datalynx_entries;
use mod_datalynx\local\definition_cache;
use mod_datalynx\local\filter\customfilter_controls;
use mod_datalynx\local\filter\customfilter_search;
use mod_datalynx\local\filter\datalynx_filter;
use mod_datalynx\local\filter\datalynx_filter_manager;
use mod_datalynx\local\filter\search_criteria;
use mod_datalynx\local\serialized;
use moodle_exception;
use moodle_url;
use moodleform;
use stdClass;

defined('MOODLE_INTERNAL') || die();

require_once("$CFG->libdir/formslib.php");

/**
 * A base class for datalynx views
 * (see view/<view type>/base.php)
 */
abstract class base {
    /**
     * Constant value used to request adding a new entry.
     */
    const ADD_NEW_ENTRY = -1;

    /** @var string Open delimiter for field tags. */
    const FIELD_TAG_OPEN = '[[';

    /** @var string Close delimiter for field tags. */
    const FIELD_TAG_CLOSE = ']]';

    /** @var string Regex pattern matching a generic field tag: [[field|behavior|renderer]]. */
    const FIELD_TAG_REGEX = '/\[\[([^\|\]]+)(?:\|([^\|\]]*))?(?:\|([^\|\]]*))?\]\]/';

    /** @var string Regex pattern matching all datalynx tag delimiters: [[...]] (not followed by @), ##...##, and %%...%%. */
    const ALL_TAGS_REGEX = '/(?:(\[\[[^\]]+\]\])(?!@)|(##[^#]+##)|(%%[^%]+%%))/';

    /** @var string Regex pattern matching viewlink / viewsesslink tags: ##viewlink:viewname;linktext;urlquery;class##. */
    const VIEW_LINK_REGEX = '/##(viewlink|viewsesslink):([^;#]+);([^;]*);([^;]*);([^#]*)##/';

    /**
     * Get specific regex matching a field tag by name.
     *
     * @param string $fieldname
     * @param bool $escaped
     * @return string
     */
    public static function get_specific_field_tag_regex(string $fieldname, bool $escaped = true): string {
        $name = $escaped ? preg_quote($fieldname, '/') : $fieldname;
        return "/\[\[" . $name . "(?:\|(?:[^\]]+))?\]\](?:@)?/";
    }

    /**
     * Get pattern variations for view search/replace.
     *
     * @param string $fieldname
     * @return string[]
     */
    public static function get_field_tag_patterns(string $fieldname): array {
        return [
            self::FIELD_TAG_OPEN . $fieldname . self::FIELD_TAG_CLOSE,
            self::FIELD_TAG_OPEN . $fieldname . '#id' . self::FIELD_TAG_CLOSE,
        ];
    }


    /**
     *
     * @var string view type Subclasses must override the type with their name
     */
    protected string $type = 'unknown';

    /**
     *
     * @var ?stdClass get_record object of datalynx_views
     */
    public ?stdClass $view = null;

    /**
     *
     * @var ?datalynx object that this view belongs to
     */
    protected ?datalynx $dlx = null;

    /**
     *
     * @var ?datalynx_filter
     */
    protected ?datalynx_filter $filter = null;

    /**
     * @var ?datalynx_filter The filter the view shows without a custom filter search: the one a custom
     *                       filter narrows (mod_datalynx#345).
     */
    protected ?datalynx_filter $basefilter = null;

    /**
     * @var ?array The search criteria a custom filter added to the base filter, carried in the
     *             navigation URL; null when no custom filter searched.
     */
    protected ?array $customcriteria = null;

    /**
     * @var array The sort criteria a custom filter put before the base filter's, carried with
     *            $customcriteria.
     */
    protected array $customsortcriteria = [];

    /**
     * @var int The custom filter of this view that searched (web), 0 for none. The entries the
     *          page loads by AJAX are asked for with it, so that they are narrowed the same way.
     */
    protected int $customfilterid = 0;

    /** @var array|null Field ids a request may search and sort on, see get_client_criteria_field_ids(). */
    protected ?array $clientcriteriafields = null;

    /**
     * @var ?datalynxview_patterns
     */
    protected ?datalynxview_patterns $patternclass = null;

    /**
     * View section editors.
     *
     * @var array
     */
    protected array $editors = ['section', 'param2'];

    /**
     * Editors used in view form processing.
     *
     * @var array
     */
    protected array $vieweditors = ['section'];

    /**
     * Cache for {@see get_prepared_entry_template()}: [raw source, language, prepared result].
     *
     * Keyed on the raw text rather than a "done" flag, because datalynx::get_view() shares one
     * view record between every view object it builds and each constructor re-derives the e*
     * properties from the source columns — so another view object can reset our template at any
     * time. Comparing the source detects that. The language is part of the key because filtered
     * output depends on it: a notification run renders the same email view for recipients with
     * different languages inside one request.
     *
     * @var ?array
     */
    private ?array $preparedtemplate = null;

    /**
     * Cached entries handler.
     *
     * @var ?datalynx_entries
     */
    protected ?datalynx_entries $entries = null;

    /**
     * Cached pattern tags.
     *
     * @var array
     */
    protected array $tags = [];

    /**
     * Map of opaque placeholder token => original datalynx tag, populated by
     * {@see mask_tags()} and consumed by {@see unmask_tags()}.
     *
     * @var array
     */
    protected array $maskedtags = [];

    /**
     * Base URL for the current view.
     *
     * @var moodle_url
     */
    protected moodle_url $baseurl;

    /**
     * Navigation URL for the current view — baseurl plus active filter/search/paging state.
     * Used for paging bars, search forms, and within-view action links.
     *
     * @var moodle_url
     */
    protected moodle_url $navigationurl;

    /**
     * Notifications grouped by type.
     *
     * @var array
     */
    protected array $notifications = ['good' => [], 'bad' => []];

    /**
     * Empty array: Not editing entries.
     * One element: Editing one entry
     * More elements with positive numbers: Editing entries with these ids.
     * One element  with -1: New entry
     * Not sure: One element with -3: Three new entries?
     * TODO: MDL-00000 Array of strings should be converted to array of int.
     * @var array
     */
    protected array $editentries = [];

    /**
     * Grouped entries prepared for rendering.
     *
     * @var array
     */
    protected array $displaydefinition = [];

    /**
     * Indicates whether to return to entries form after processing.
     *
     * @var bool
     */
    protected bool $returntoentriesform = false;

    /**
     * Set to true when the user tries to edit entries via this view but the view's entry template
     * does not contain an edit action tag (e.g. ##edit##, ##submit## or ##multiedit##). In that case
     * the edit form must not be shown; instead the user is informed and redirected to the default view.
     *
     * @var bool
     */
    protected bool $editnotallowed = false;

    /**
     * View id used for post-action redirect.
     *
     * @var int
     */
    protected int $redirect = 0;

    /**
     * Stores info if entries just have been processed. In order to have a different behavior after submitting data than
     * when just displaying the view.
     * @var bool
     */
    public bool $entriesprocessedsuccessfully = false;

    /**
     * Whether this view is only meant for internal/template use and must stay out of browse UX.
     *
     * @return bool
     */
    public function is_internal_view(): bool {
        return false;
    }

    /**
     * Constructor
     * View or datalynx or both, each can be id or object
     *
     * @param int|datalynx $dlx Datalynx id or object.
     * @param int|stdClass $view View id or object.
     * @param bool $filteroptions Whether to apply filter options.
     */
    public function __construct($dlx = 0, $view = 0, $filteroptions = true) {
        global $DB;

        if (empty($dlx)) {
            throw new coding_exception('Datalynx id or object must be passed to field constructor.');
            // Datalynx object.
        } else {
            if ($dlx instanceof datalynx) {
                $this->dlx = $dlx;
                // Datalynx id.
            } else {
                $this->dlx = new datalynx($dlx);
            }
        }

        // Set existing view.
        if (!empty($view)) {
            if (is_object($view)) {
                $this->view = $view; // Programmer knows what they are doing, we hope.
            } else {
                $this->view = definition_cache::get_record($this->dlx->id(), 'views', (int) $view)
                    ?? $DB->get_record('datalynx_views', ['id' => $view]);
                if (!$this->view) {
                    throw new moodle_exception('invalidview', 'datalynx', null, null, $view);
                }
            }
            // Set defaults for new view.
        } else {
            $this->view = new stdClass();
            $this->view->id = 0;
            $this->view->patterns = null;
            $this->view->type = $this->type;
            $this->view->dataid = $this->dlx->id();
            $this->view->name = get_string('pluginname', "datalynxview_{$this->type}");
            $this->view->description = '';
            $this->view->visible = 7;
            $this->view->filter = 0;
            $this->view->permittedfilters = null;
            $this->view->perpage = 0;
            $this->view->groupby = '';
            $this->view->param10 = 0;
            $this->view->param5 = 0; // Overridefilter.
            $this->view->param9 = 0;
        }

        if (!isset($this->view->permittedfilters)) {
            $this->view->permittedfilters = null;
        }

        if (!isset($this->view->param9)) {
            $this->view->param9 = 0;
        }

        if (!isset($this->view->param10)) {
            $this->view->param10 = 0;
        }

        $this->redirect = $this->view->param10;

        // Set editors and patterns.
        $this->set__editors();
        $this->set__patterns();

        // Minimal context URL — only params that identify the view, no filter/search/paging state.
        $baseurlparams = ['d' => $this->dlx->id(), 'view' => $this->id()];
        if ($this->dlx->currentgroup) {
            $baseurlparams['currentgroup'] = $this->dlx->currentgroup;
        }
        $this->baseurl = new moodle_url("/mod/datalynx/{$this->dlx->pagefile_for_urls()}.php", $baseurlparams);
        $this->navigationurl = new moodle_url($this->baseurl);

        $this->set_filter($filteroptions, $this->is_forcing_filter()); // If filter is forced ignore URL parameters.

        // Navigation URL — baseurl plus active browsing state (filter, search, paging).
        // Used by paging bars, search forms, and within-view action links so that browsing
        // context is preserved. Cross-view redirects use the clean $this->baseurl instead.
        $this->navigationurl = new moodle_url($this->baseurl);
        $usersearch = optional_param('usersearch', '', PARAM_TEXT);
        $uperpage = optional_param('uperpage', '', PARAM_INT);
        if (!empty($usersearch)) {
            $this->navigationurl->param('usersearch', $usersearch);
        }
        if (!empty($uperpage)) {
            $this->navigationurl->param('uperpage', $uperpage);
        }
        $this->navigationurl->param('filter', $this->filter->id);
        if ($this->filter->page) {
            $this->navigationurl->param('page', $this->filter->page);
        }
        $cfilter = optional_param('cfilter', 0, PARAM_INT);
        if ($cfilter) {
            $this->navigationurl->param('cfilter', $cfilter);
        }
        // After a custom filter search only what it added: the base filter comes back by itself,
        // and a URL cannot carry all of its criteria (get_search_url_query()).
        $searchfields = $this->customcriteria ?? serialized::to_array($this->filter->customsearch);
        if (!empty($searchfields)) {
            $usearch = datalynx_filter_manager::get_search_url_query($searchfields);
            if ($usearch !== null) {
                // Decode get_search_url_query urlencoded string because it is encoded again with ->param().
                $this->navigationurl->param('usearch', urldecode($usearch));
            }
        }
        $this->set_groupby_per_page();

        $this->entries = new datalynx_entries($this->dlx, $this->filter);
    }

    /**
     * Updates the view with data submitted from from after editing the view settings
     *
     * @param stdClass $data form data
     */
    protected function set_view($data): void {
        $this->view->name = $data->name;
        $this->view->description = !empty($data->description) ? $data->description : '';
        $this->view->patterns = !empty($data->patterns) ? $data->patterns : null;
        $this->view->visible = !empty($data->visible) ? $data->visible : 0;
        $this->view->perpage = !empty($data->perpage) ? $data->perpage : 0;
        $this->view->groupby = !empty($data->groupby) ? $data->groupby : '';
        $this->view->filter = !empty($data->filter) ? $data->filter : 0;
        $this->view->permittedfilters = !empty($data->permittedfilters)
                ? json_encode(array_values(array_map('intval', (array) $data->permittedfilters))) : null;

        for ($i = 1; $i <= 10; $i++) {
            if (isset($data->{"param$i"})) {
                $this->view->{"param$i"} = $data->{"param$i"};
            }
        }

        $this->set__editors($data);
        $this->set__patterns($data);
    }

    /**
     * Return default settings for a newly created view.
     *
     * @return stdClass
     */
    public function get_default_view_settings(): stdClass {
        return (object) ['description' => '', 'visible' => 7, 'perpage' => 3, 'groupby' => '', 'filter' => 0];
    }

    /**
     * Synchronize editor values between form payload and view record.
     *
     * @param ?stdClass $data Submitted form data.
     */
    protected function set__editors($data = null): void {
        $text = '';
        foreach ($this->editors as $editor) {
            // New view or from DB so add editor fields.
            if (is_null($data)) {
                if (!empty($this->view->$editor)) {
                    $editordata = $this->view->$editor;
                    if (strpos($editordata, 'ft:') === 0) {
                        // Legacy support.
                        $text = substr($editordata, 11);
                    } else {
                        $text = $editordata;
                    }
                }
                $text = $this->restore_editor_tag_delimiters($text);
                $this->view->{"e{$editor}"} = $text;
                // Also normalize the source property so the immediately-following
                // set__patterns() scan (which reads $this->view->$editor) sees clean tags.
                $this->view->$editor = $text;
            } else {
                // View from form or editor areas updated.
                $this->view->$editor = null;
                if (isset($data->{"e{$editor}"})) {
                    $text = isset($data->{"e{$editor}"}) ? $data->{"e{$editor}"} : '';
                } else {
                    if ($currenteditor = $data->{"e{$editor}_editor"}) {
                        $text = !empty($currenteditor['text']) ? $currenteditor['text'] : '';
                    }
                }
                $text = $this->restore_editor_tag_delimiters($text);
                $this->view->$editor = $text;
            }
        }
    }

    /**
     * Restore tag delimiters that the HTML editor URL-encoded inside href/src attributes.
     *
     * TinyMCE treats an attribute value such as href="##notificationentryurl##" as a URL and
     * percent-encodes the hash characters, producing #%23notificationentryurl%23%23 (or
     * %23%23notificationentryurl%23%23). The tag scanner and replacer only recognise the literal
     * ##tag## form, so the encoded version is never substituted and leaks into the sent email.
     * This rewrites any run of two leading and two trailing #/%23 delimiters around a plain-word
     * tag body back to ##body##. Restricting the body to word characters leaves genuine URLs
     * (which contain "/", ".", "?", etc.) and already-clean tags untouched.
     *
     * @param string $text Editor text possibly containing URL-encoded tag delimiters.
     * @return string Text with tag delimiters restored.
     */
    protected function restore_editor_tag_delimiters(string $text): string {
        if ($text === '') {
            return $text;
        }
        return preg_replace(
            '/(?:#|%23){2}([A-Za-z0-9_]+)(?:#|%23){2}/',
            '##$1##',
            $text
        );
    }

    /**
     * Find the view and field tags used in the view templates and set them in $this->tags.
     *
     * Parsing needs every field object of the instance, so the result is kept in the patterns
     * cache per view. The cache entry is only used while its signature matches the templates,
     * the view settings and the instance definitions (see datalynx::get_pattern_signature()),
     * so edits are picked up immediately. Building a view never writes to the database.
     */
    protected function set__patterns(): void {
        $text = '';
        foreach ($this->editors as $editor) {
            $text .= isset($this->view->$editor) ? $this->view->$editor : '';
        }

        if (!trim($text)) {
            // Empty templates have no tags; the shape stays what readers of the tags expect.
            $this->tags = ['view' => [], 'field' => []];
            return;
        }

        $cache = null;
        $signature = '';
        if (!empty($this->view->id)) {
            $cache = cache::make('mod_datalynx', 'patterns');
            $signature = $this->get_pattern_cache_signature($text);
            $cached = $cache->get((int) $this->view->id);
            if (is_array($cached) && ($cached['signature'] ?? '') === $signature) {
                $this->tags = $cached['tags'];
                return;
            }
        }

        // This view patterns.
        $patternarray = ['view' => $this->patternclass()->search($text, false)];

        // Field patterns.
        if ($fields = $this->dlx->get_fields(null, false, true)) {
            foreach ($fields as $fieldid => $field) {
                $patternarray['field'][$fieldid] = $field->renderer()->search($text);
            }
        }

        if ($cache) {
            $cache->set((int) $this->view->id, ['signature' => $signature, 'tags' => $patternarray]);
        }
        $this->tags = $patternarray;
    }

    /**
     * Signature of the inputs of set__patterns() for this view.
     *
     * @param string $text The concatenated view templates.
     * @return string
     */
    protected function get_pattern_cache_signature(string $text): string {
        $settings = [];
        $columns = ['type', 'name', 'section', 'param1', 'param2', 'param3', 'param4', 'param5',
            'param6', 'param7', 'param8', 'param9', 'param10'];
        foreach ($columns as $column) {
            $settings[$column] = isset($this->view->$column) ? (string) $this->view->$column : null;
        }
        return sha1(serialize([static::class, $this->dlx->get_pattern_signature(), $settings, $text]));
    }

    /**
     * Sets up filter options based on parameters from URL, filter assigned to this particular view,
     * and default settings.
     *
     * The base filter is the saved filter chosen in the filter menu (where the view lets the user
     * switch), else the view's filter, else the instance's default filter. A custom filter search
     * only narrows it (mod_datalynx#345): its criteria are added to the base filter's, the choices
     * the base filter makes are fixed in the custom filter (customfilter_controls::locked()), and it
     * works also when the view forces its filter, since it cannot widen it. A custom filter search
     * comes from the custom filter form of the web (cfilter, filter = USER_FILTER_SET), from the URL
     * that carries it to the next page (cfilter with usearch and usort), or from the Moodle App
     * (customfilterapplied, with the criteria the server built from the app's custom filter).
     *
     * @param bool|array $filteroptions
     * @param bool $ignoreurl true, if URL filter options should be ignored
     */
    public function set_filter($filteroptions = true, $ignoreurl = false): void {
        $fm = $this->dlx->get_filter_manager($this);
        $urlparams = $fm::get_filter_options_from_url();
        $urloptions = [];

        // Keep page to allow for pagination.
        if (isset($urlparams['page'])) {
            $urloptions['page'] = $urlparams['page'];
        }

        // The eids parameter is a direct entry selection (e.g. editing or linking to specific
        // entries), not a regular filter setting. Honor it from the URL even when the view forces
        // a filter and otherwise ignores URL filter options. It is applied as an additional
        // constraint in datalynx_entries::get_entries(), so entries that do not match the (forced)
        // filter are still excluded.
        if (isset($urlparams['eids'])) {
            $urloptions['eids'] = $urlparams['eids'];
        }

        // A custom filter of this view searches also where the view forces its filter: it can
        // only narrow it. What the URL carries for it is read below, limited to its own fields.
        // The entries the page loads by AJAX name it in their options (get_view_browser_arguments()).
        $offered = $this->get_offered_customfilters();
        $optioncfilter = is_array($filteroptions) ? (int) ($filteroptions['cfilter'] ?? 0) : 0;
        $customfilter = $offered[$optioncfilter ?: (int) ($urlparams['cfilter'] ?? 0)] ?? null;

        // Add all url parameters.
        if (!$ignoreurl && $filteroptions) {
            $urloptions = $urlparams;
        } else if ($customfilter && $filteroptions) {
            $urloptions += array_intersect_key($urlparams, array_flip(['customsearch', 'customsort']));
        }

        if (is_array($filteroptions)) {
            $urloptions = array_merge($urloptions, $filteroptions);
        }

        $fid = !empty($urloptions['filterid']) ? (int) $urloptions['filterid'] : 0;
        $eids = !empty($urloptions['eids']) ? $urloptions['eids'] : null;
        $users = !empty($urloptions['users']) ? $urloptions['users'] : null;
        $groups = !empty($urloptions['groups']) ? $urloptions['groups'] : null;
        $page = !empty($urloptions['page']) ? $urloptions['page'] : 0;

        $perpage = !empty($urloptions['perpage']) ? $urloptions['perpage'] : 0;
        $groupby = !empty($urloptions['groupby']) ? $urloptions['groupby'] : 0;

        $csort = !empty($urloptions['customsort']) ? $urloptions['customsort'] : null;
        $csearch = !empty($urloptions['customsearch']) ? $urloptions['customsearch'] : null;
        $csort = is_string($csort) ? serialized::to_array($csort) : $csort;
        $csearch = is_string($csearch) ? serialized::to_array($csearch) : $csearch;
        // Criteria from the URL take any shape; only what the fields accept is searched for.
        $csearch = $csearch ? (search_criteria::accepted_search((array) $csearch, $this->dlx) ?: null) : null;

        $search = (string) ($urloptions['search'] ?? '');
        $usersearch = (string) ($urloptions['usersearch'] ?? '');
        // The Moodle App sends the search of its custom filter as criteria built by the server
        // (entries_payload_builder::apply_customfilter()), with the fixed choices left out.
        $customfilterapplied = !empty($urloptions['customfilterapplied']);

        // A filter id below zero stood for a custom filter search; it is no base filter.
        $fid = max(0, $fid);
        // Permitted-filters whitelist (strict). When a whitelist is configured and "allow all
        // filters" (param5) is off, only the default and whitelisted filters may be selected as the
        // base filter: a non-permitted filter id falls back to the default. Narrowing-on-top options
        // (eids, search, a custom filter, ...) are deliberately left untouched.
        if ($this->is_filter_whitelist_active() && $fid && !in_array($fid, $this->get_permitted_filter_ids(), true)) {
            $fid = 0;
        }

        $filterid = $fid ? $fid : ($this->view->filter ? (int) $this->view->filter : 0);
        $this->filter = $fm->get_filter_from_id($filterid, ['view' => $this]);
        $this->basefilter = clone $this->filter;
        $this->customcriteria = null;
        $this->customsortcriteria = [];
        $this->customfilterid = 0;

        // A custom filter search of the web: a submitted form replaces what the URL carried. The
        // entries loaded by AJAX bring the criteria of that search in their options instead.
        $customtext = '';
        if ($customfilter) {
            $this->customfilterid = (int) $customfilter->id;
            $cfsearch = new customfilter_search($this->dlx, $customfilter);
            $locked = customfilter_controls::locked($cfsearch, $this, $this->basefilter);
            $submitted = $optioncfilter ? null : $fm->get_customfilter_criteria($this, $customfilter, $locked);
            if ($submitted !== null) {
                [$csearch, $csort, $customtext] = [$submitted['customsearch'], $submitted['customsort'], $submitted['search']];
            } else {
                // Carried to this page in the URL: only the custom filter's own, open fields.
                $open = array_keys($cfsearch->get_fields($this));
                if (!empty($customfilter->authorsearch)) {
                    $open[] = 'userid';
                }
                $open = array_diff(array_map('strval', $open), array_map('strval', array_keys($locked)));
                $csearch = array_intersect_key((array) $csearch, array_flip($open));
                $csort = array_intersect_key((array) $csort, $cfsearch->get_sort_fields($this));
            }
        }
        $custom = $customfilter || $customfilterapplied;
        // With a custom filter, a search text in the options is its search text (from the app, or
        // carried to the AJAX requests of the page): it never replaces the base filter's.
        if ($custom && $search !== '') {
            $customtext = $customtext !== '' ? $customtext : $search;
            $search = '';
        }

        // Set specific entry id.
        $this->filter->eids = $eids;
        // Set specific user id.
        if ($users) {
            $this->filter->users = is_array($users) ? $users : explode(',', $users);
        }
        // Set specific entry id, if requested.
        if ($groups) {
            $this->filter->groups = is_array($groups) ? $groups : explode(',', $groups);
        }

        $this->filter->perpage = $perpage ? $perpage : ($this->filter->perpage ? $this->filter->perpage : 50);

        $this->filter->groupby = $groupby ? $groupby : $this->filter->groupby;

        $this->filter->search = $search !== '' ? $search : ($usersearch !== '' ? $usersearch : $this->filter->search);
        // The search text of a custom filter, where the base filter has none (else it is fixed).
        if ($custom && $customtext !== '' && trim((string) $this->filter->search) === '') {
            $this->filter->search = $customtext;
        }
        // A search text of the user matches only what the view shows the user, and usernames only
        // for users who may see them.
        if ($search !== '' || $usersearch !== '' || ($custom && $customtext !== '')) {
            $this->filter->simplesearchfields = $this->get_client_criteria_field_ids();
            $this->filter->searchusernames = has_capability('moodle/site:viewuseridentity', $this->dlx->context);
        }

        // Add page.
        $this->filter->page = $page ? $page : 0;
        // Content fields.
        $this->filter->contentfields = array_keys($this->get__patterns('field'));

        if ($custom) {
            // The custom filter's sort decides first, the base filter's breaks ties; its search
            // narrows the base filter's.
            if ($csort) {
                $this->filter->prepend_sort_options($csort);
            }
            if ($csearch) {
                $this->filter->narrow_search_options($csearch);
            }
            $this->customcriteria = $csearch ?: [];
            $this->customsortcriteria = (array) ($csort ?: []);
        } else {
            // Criteria of the request only search and sort fields the view shows the user.
            if ($csort || $csearch) {
                $allowed = array_flip(array_map('strval', $this->get_client_criteria_field_ids()));
                $csort = $csort ? array_intersect_key((array) $csort, $allowed) : $csort;
                $csearch = $csearch ? array_intersect_key((array) $csearch, $allowed) : $csearch;
            }
            // Append custom sort options.
            if ($csort) {
                $this->filter->append_sort_options($csort);
            }
            // Append custom search options.
            if ($csearch) {
                $this->filter->append_search_options($csearch);
            }
        }
    }

    /**
     * The fields a request may search and sort on in this view, so that searching or sorting
     * reveals no value the user cannot see:
     * - a field with tags in this view needs one whose behaviour shows it to the user on entries
     *   of other authors, without availability conditions;
     * - a field without tags in this view is refused where any view of the instance hides it
     *   (behaviour or conditions) - the same rule as the browse services (view_manager::field_tag());
     * - username, ID number and email of authors need moodle/site:viewuseridentity.
     *
     * @return array field ids
     */
    public function get_client_criteria_field_ids(): array {
        if ($this->clientcriteriafields !== null) {
            return $this->clientcriteriafields;
        }
        $fields = $this->dlx->get_fields();
        $viewtags = $this->get__patterns('field') ?? [];
        $instancetags = [];
        // All views of the instance, hidden ones included.
        foreach (definition_cache::get_records($this->dlx->id(), 'views') as $record) {
            $view = (int) $record->id === (int) $this->id() ? $this : $this->dlx->get_view($record->type, $record, false);
            foreach ($view->get__patterns('field') ?? [] as $fieldid => $tags) {
                $instancetags[$fieldid] = array_merge($instancetags[$fieldid] ?? [], array_values((array) $tags));
            }
        }
        $identity = [
            \datalynxfield_entryauthor\field::_USERUSERNAME,
            \datalynxfield_entryauthor\field::_USERIDNUMBER,
            \datalynxfield_entryauthor\field::_USEREMAIL,
        ];
        $canseeidentity = has_capability('moodle/site:viewuseridentity', $this->dlx->context);

        $allowed = [];
        foreach ($fields as $fieldid => $field) {
            if (in_array((string) $fieldid, $identity, true) && !$canseeidentity) {
                continue;
            }
            if (!empty($viewtags[$fieldid])) {
                if ($this->some_tag_shows($field, (array) $viewtags[$fieldid])) {
                    $allowed[] = $fieldid;
                }
            } else if ($this->every_tag_shows($field, $instancetags[$fieldid] ?? [])) {
                $allowed[] = $fieldid;
            }
        }
        $this->clientcriteriafields = $allowed;
        return $allowed;
    }

    /**
     * Whether a tag shows the field to the user on entries of other authors, without conditions.
     *
     * @param object $field
     * @param string $tag
     * @return bool
     */
    private function tag_shows(object $field, string $tag): bool {
        try {
            [$options, $behavior] = $field->renderer()->resolve_render_options($tag, (object) ['id' => 0, 'userid' => 0]);
        } catch (\Throwable $e) {
            // E.g. a tag naming a behaviour that no longer exists: it shows nothing.
            return false;
        }
        return !empty($options['visible']) && $behavior && !$behavior->has_conditions();
    }

    /**
     * Whether one of the tags shows the field (see tag_shows()).
     *
     * @param object $field
     * @param array $tags
     * @return bool
     */
    private function some_tag_shows(object $field, array $tags): bool {
        foreach ($tags as $tag) {
            if ($this->tag_shows($field, (string) $tag)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Whether every one of the tags shows the field (see tag_shows()); true without tags.
     *
     * @param object $field
     * @param array $tags
     * @return bool
     */
    private function every_tag_shows(object $field, array $tags): bool {
        foreach ($tags as $tag) {
            if (!$this->tag_shows($field, (string) $tag)) {
                return false;
            }
        }
        return true;
    }

    /**
     * The filter the view shows without a custom filter search, which a custom filter narrows.
     *
     * @return datalynx_filter|null null before the filter is set
     */
    public function get_base_filter(): ?datalynx_filter {
        return $this->basefilter;
    }

    /**
     * The base filter for a saved filter the Moodle App asks for: that filter where the view lets
     * the user choose it (its filter menu), else the view's filter.
     *
     * @param int $filterid 0 for the view's filter
     * @return datalynx_filter
     */
    public function get_base_filter_for(int $filterid): datalynx_filter {
        if (!$filterid || !array_key_exists($filterid, $this->get_filter_menu())) {
            $filterid = $this->view->filter ? (int) $this->view->filter : 0;
        }
        return $this->dlx->get_filter_manager($this)->get_filter_from_id($filterid, ['view' => $this]);
    }

    // VIEW TYPE.

    /**
     * Insert a new view into the database
     * $this->view is assumed set
     *
     * @param stdClass $data View data.
     * @return int|false New view id or false on failure.
     */
    public function add($data): int|false {
        global $DB, $OUTPUT;

        $this->set_view($data);

        if (!$this->view->id = $DB->insert_record('datalynx_views', $this->view)) {
            echo $OUTPUT->notification('Insertion of new view failed!');
            return false;
        }
        definition_cache::invalidate($this->dlx->id());

        return $this->view->id;
    }

    /**
     * Update a view in the database
     * $this->view is assumed set
     *
     * @param ?stdClass $data View data.
     * @return bool True on success, false on failure.
     */
    public function update($data = null): bool {
        global $DB, $OUTPUT;
        // Invalidate patterns in the view.
        $DB->set_field('datalynx_views', 'patterns', null, ['id' => $this->view->id]);
        if ($data) {
            $data = $this->from_form($data);
            $this->set_view($data);
        }

        if (!$DB->update_record('datalynx_views', $this->view)) {
            echo $OUTPUT->notification('updating view failed!');
            return false;
        }
        definition_cache::invalidate($this->dlx->id());

        return true;
    }

    /**
     * Delete a view from the database
     *
     * @return bool
     */
    public function delete(): bool {
        global $DB;

        if (!empty($this->view->id)) {
            $fs = get_file_storage();
            foreach ($this->editors as $key => $editorname) {
                $fs->delete_area_files(
                    $this->dlx->context->id,
                    'mod_datalynx',
                    "view$editorname",
                    $this->id() . $key
                );
            }
            $deleted = $DB->delete_records('datalynx_views', ['id' => $this->view->id]);
            definition_cache::invalidate($this->dlx->id());
            return $deleted;
        }
        return true;
    }

    /**
     * Get the form object of the specific view type (grid, etc)
     *
     * @return moodleform instance of the form for editing the view settings
     */
    public function get_form(): moodleform {
        global $CFG;

        $formclass = 'datalynxview_' . $this->type . '\\form';
        $formparams = ['d' => $this->dlx->id(), 'vedit' => $this->id(), 'type' => $this->type];
        $actionurl = new moodle_url('/mod/datalynx/view/view_edit.php', $formparams);

        require_once($CFG->dirroot . '/mod/datalynx/view/' . $this->type . '/classes/form.php');
        return new $formclass($this, $actionurl);
    }

    /**
     * prepare view data for form
     *
     * @param ?stdClass $data View data object.
     * @return stdClass
     */
    public function to_form($data = null): stdClass {
        $data = $data ?: $this->view;
        $data = $this->prepare_view_editors($data);
        // Decode the permitted filters whitelist so the multiselect form element can preselect it.
        $data->permittedfilters = !empty($data->permittedfilters)
                ? (array) json_decode($data->permittedfilters) : [];
        return $data;
    }

    /**
     * prepare view data for form
     *
     * @param stdClass $data Form data.
     * @return stdClass
     */
    public function from_form($data): stdClass {
        $data = $this->update_view_editors($data);
        return $data;
    }

    /**
     * Prepare view editors for form
     *
     * @param stdClass $data View data.
     * @return stdClass
     */
    public function prepare_view_editors($data): stdClass {
        $editors = $this->editors();

        foreach ($data as $key => $value) {
            if (is_string($value)) {
                $data->{$key} = str_replace('##moreurl##', '$$moreurl$$', $value);
            }
        }
        foreach ($editors as $editorname => $options) {
            $data->{"e{$editorname}format"} = FORMAT_HTML;
            $data->{"e{$editorname}trust"} = 1;
            $data = file_prepare_standard_editor(
                $data,
                "e$editorname",
                $options,
                $this->dlx->context,
                'mod_datalynx',
                "view$editorname",
                $this->view->id
            );
        }

        foreach ($data as $key => $value) {
            if (is_string($value)) {
                $data->{$key} = str_replace('$$moreurl$$', '##moreurl##', $value);
            } else {
                if (is_array($value)) {
                    foreach ($value as $subkey => $subvalue) {
                        if (is_string($subvalue)) {
                            $data->{$key}[$subkey] = str_replace('$$moreurl$$', '##moreurl##', $subvalue);
                        }
                    }
                }
            }
        }
        return $data;
    }

    /**
     * Update view editors from form
     *
     * @param stdClass $data Form data.
     * @return stdClass
     */
    public function update_view_editors($data): stdClass {
        $format = FORMAT_HTML;
        $trust = 1;
        $editors = $this->editors();
        if ($editors && $this->view->id) {
            foreach ($editors as $editorname => $options) {
                if (
                    !(isset($data->{"e{$editorname}_editor"}) &&
                        is_array($data->{"e{$editorname}_editor"}))
                ) {
                    $text = isset($data->{"e{$editorname}"}) ? $data->{"e{$editorname}"} : '';
                    $data->{"e{$editorname}_editor"} = ['format' => $format, 'trust' => $trust,
                            'text' => $text,
                    ];
                }

                $data = file_postupdate_standard_editor(
                    $data,
                    "e$editorname",
                    $options,
                    $this->dlx->context,
                    'mod_datalynx',
                    "view$editorname",
                    $this->view->id
                );
            }
        }
        return $data;
    }

    /**
     * Replace occurrences of a field tag in a given text/template.
     *
     * @param string $text The text/template to search in.
     * @param string $oldname The old field name.
     * @param string $newname The new field name (empty string if deleting).
     * @return string The updated text.
     */
    public static function replace_field_tag(string $text, string $oldname, string $newname): string {
        if ($oldname === '') {
            return $text;
        }

        $escapedoldname = preg_quote($oldname, '/');

        if ($newname === '') {
            // Field deletion: match the entire tag (e.g. [[fieldname]], [[fieldname:format]],
            // [[fieldname|behavior]], etc.) and remove it.
            $pattern = '/\[\[' . $escapedoldname . '(?:[:|#\]][^\]]*)?\]\](?:@)?/i';
            return (string) preg_replace($pattern, '', $text);
        } else {
            // Field renaming: replace only the field name prefix inside the tag.
            // Match [[oldname if it's followed by :, |, #, or ]].
            $pattern = '/\[\[' . $escapedoldname . '(?=[:|#\]])/i';
            $replacement = '[[' . $newname;
            return (string) preg_replace($pattern, $replacement, $text);
        }
    }

    /**
     * A unified replacement helper to apply regex-based search-and-replace callbacks
     * on all view template text columns and editors.
     *
     * @param callable $replacer Callback that takes a string and returns the modified string.
     * @return void
     */
    public function replace_pattern_in_view(callable $replacer): void {
        $textcolumns = [
            'description', 'section',
            'param1', 'param2', 'param3', 'param4', 'param5',
            'param6', 'param7', 'param8', 'param9', 'param10',
            'patterns',
        ];

        foreach ($textcolumns as $col) {
            if (!empty($this->view->$col)) {
                $this->view->$col = $replacer((string) $this->view->$col);
            }
        }

        foreach ($this->editors as $editor) {
            if (isset($this->view->{"e$editor"})) {
                $this->view->{"e$editor"} = $replacer((string) $this->view->{"e$editor"});
            }
        }

        $this->update($this->view);
    }

    /**
     * Subclass may need to override
     *
     * @param string $searchfieldname Field name to search for.
     * @param string $newfieldname New field name.
     * @return void
     */
    public function replace_field_in_view($searchfieldname, $newfieldname): void {
        $this->replace_pattern_in_view(function ($text) use ($searchfieldname, $newfieldname) {
            return self::replace_field_tag($text, $searchfieldname, $newfieldname);
        });
    }

    /**
     * Replace a field format name in the view templates.
     *
     * @param string $searchformatname The format name to search for.
     * @param string $newformatname The new format name.
     * @return void
     */
    public function replace_format_in_view(string $searchformatname, string $newformatname): void {
        $this->replace_pattern_in_view(function ($text) use ($searchformatname, $newformatname) {
            return self::replace_format_tag($text, $searchformatname, $newformatname);
        });
    }

    /**
     * Replace a behavior name in the view templates.
     *
     * @param string $searchbehaviorname The behavior name to search for.
     * @param string $newbehaviorname The new behavior name.
     * @return void
     */
    public function replace_behavior_in_view(string $searchbehaviorname, string $newbehaviorname): void {
        $this->replace_pattern_in_view(function ($text) use ($searchbehaviorname, $newbehaviorname) {
            return self::replace_behavior_tag($text, $searchbehaviorname, $newbehaviorname);
        });
    }

    /**
     * Replace a layout/renderer name in the view templates.
     *
     * @param string $searchlayoutname The layout name to search for.
     * @param string $newlayoutname The new layout name.
     * @return void
     */
    public function replace_layout_in_view(string $searchlayoutname, string $newlayoutname): void {
        $this->replace_pattern_in_view(function ($text) use ($searchlayoutname, $newlayoutname) {
            return self::replace_layout_tag($text, $searchlayoutname, $newlayoutname);
        });
    }


    /**
     * Replace a format tag in view templates.
     *
     * @param string $text The text/template to search in.
     * @param string $oldname The old format name.
     * @param string $newname The new format name (empty string if deleting).
     * @return string The updated text.
     */
    public static function replace_format_tag(string $text, string $oldname, string $newname): string {
        if ($oldname === '') {
            return $text;
        }

        $escapedoldname = preg_quote($oldname, '/');

        if ($newname === '') {
            $pattern1 = '/:' . $escapedoldname . '(?=[|\]])/i';
            $pattern2 = '/:' . $escapedoldname . '(?=##)/i';
            $text = (string) preg_replace($pattern1, '', $text);
            return (string) preg_replace($pattern2, '', $text);
        } else {
            $pattern1 = '/\[\[[^:|\]]+:\K' . $escapedoldname . '(?=[|\]])/i';
            $pattern2 = '/##[^:#]+:\K' . $escapedoldname . '(?=##)/i';
            $text = (string) preg_replace($pattern1, $newname, $text);
            return (string) preg_replace($pattern2, $newname, $text);
        }
    }

    /**
     * Replace a behavior tag in view templates.
     *
     * @param string $text The text/template to search in.
     * @param string $oldname The old behavior name.
     * @param string $newname The new behavior name (empty string if deleting).
     * @return string The updated text.
     */
    public static function replace_behavior_tag(string $text, string $oldname, string $newname): string {
        if ($oldname === '') {
            return $text;
        }

        $escapedoldname = preg_quote($oldname, '/');

        if ($newname === '') {
            $pattern2 = '/\|' . $escapedoldname . '(?=\])/i';
            $pattern1 = '/\[\[[^|\]]+\|\K' . $escapedoldname . '(?=\||\])/i';
            $text = (string) preg_replace($pattern2, '', $text);
            return (string) preg_replace($pattern1, '', $text);
        } else {
            $pattern = '/\[\[[^|\]]+\|\K' . $escapedoldname . '(?=[|\]])/i';
            return (string) preg_replace($pattern, $newname, $text);
        }
    }


    /**
     * Replace a layout tag in view templates.
     *
     * @param string $text The text/template to search in.
     * @param string $oldname The old layout name.
     * @param string $newname The new layout name (empty string if deleting).
     * @return string The updated text.
     */
    public static function replace_layout_tag(string $text, string $oldname, string $newname): string {
        if ($oldname === '') {
            return $text;
        }

        $escapedoldname = preg_quote($oldname, '/');

        if ($newname === '') {
            $pattern1 = '/\[\[[^|\]]+\|[^|\]]+\K\|' . $escapedoldname . '(?=\])/i';
            $pattern2 = '/\[\[[^|\]]+\K\|\|' . $escapedoldname . '(?=\])/i';
            $text = (string) preg_replace($pattern1, '', $text);
            return (string) preg_replace($pattern2, '', $text);
        } else {
            $pattern = '/\[\[[^|\]]+\|[^|\]]*\|\K' . $escapedoldname . '(?=\])/i';
            return (string) preg_replace($pattern, $newname, $text);
        }
    }




    /**
     * Returns the name/type of the view
     *
     * @param string $name View name.
     * @param int $viewid View id.
     * @return bool
     */
    public function name_exists($name, $viewid): bool {
        return $this->dlx->name_exists('views', $name, $viewid);
    }

    /**
     * Where the user goes after an entry was saved in this view.
     *
     * The view's "Redirect on submit" (param10) names the next view; "continue editing" (param9)
     * opens the saved entry there in edit mode, or in this view when there is no other one. The
     * web redirect, the submit_entry service and the Moodle App all follow this one rule.
     *
     * @return array ['viewid' => the next view, 0 to stay, 'continueediting' => bool]
     */
    public function get_next_step(): array {
        $continue = !empty($this->view->param9);
        $redirectid = (int) ($this->redirect ?: 0);
        if ($redirectid && $redirectid !== (int) $this->id()) {
            return ['viewid' => $redirectid, 'continueediting' => $continue];
        }

        return ['viewid' => $continue ? (int) $this->id() : 0, 'continueediting' => $continue];
    }

    /**
     * Process submitted data.
     *
     * @return void
     */
    public function process_data(): void {

        // Process entries data.
        $processed = $this->process_entries_data();
        if (is_array($processed)) {
            // Opening the form for new entries returns [-n]: nothing was processed yet.
            if (count($processed) === 1 && (int) reset($processed) < 0) {
                return;
            }
            [$strnotify, $processedeids] = $processed;
        } else {
            [$strnotify, $processedeids] = ['', []];
        }

        if (!empty($processedeids)) {
            $this->entriesprocessedsuccessfully = true;
            $this->notifications['good']['entries'] = $strnotify;

            // After a reset, return the user to exactly the URL they triggered it from (the edit form
            // when resetting while editing, or the current view listing otherwise) so the action
            // params (reset/sesskey/confirmed) drop off and a refresh does not re-run the reset.
            if (optional_param('reset', '', PARAM_SEQUENCE)) {
                if (!empty($strnotify)) {
                    \core\notification::success($strnotify);
                }
                $returnurl = optional_param('returnurl', '', PARAM_LOCALURL);
                $url = $returnurl ? new moodle_url($returnurl) : new moodle_url($this->baseurl);
                redirect($url);
            }

            $next = $this->get_next_step();
            if ($next['viewid']) {
                if (!empty($strnotify)) {
                    \core\notification::success($strnotify);
                }
                $params = ['view' => $next['viewid']];
                if ($next['continueediting']) {
                    $entryid = reset($processedeids);
                    $params['editentries'] = $entryid;
                    $params['eids'] = $entryid;
                }
                redirect(new moodle_url($this->baseurl, $params));
            }
        } else {
            if (!empty($strnotify)) {
                $this->notifications['bad']['entries'] = $strnotify;
            }
        }

        // TODO: MDL-00000 Revise this. Does not seem to make sense. Old description: With one entry per page show the saved entry.
        if ($processedeids && $this->user_is_editing() && !$this->returntoentriesform) {
            if ($this->filter->perpage == 1) {
                $this->filter->eids = implode(',', $this->editentries);
            }
            $this->editentries = [];
        }
    }

    /**
     * Retrieve the content for the fields which is saved in the table datalynx_contents
     *
     * @param array $options
     * @return void
     */
    public function set_content(array $options = []): void {
        // Options: added for datalynxview_field calling external view.
        // Possible options values: filter, users, groups, eids.
        if ($this->returntoentriesform) {
            return;
        }
        if ($this->user_is_editing() && $this->editentries[0] >= 0 || $this->view->perpage != 1) {
            $this->entries->set_content($options);
        }
    }

    /**
     * Display or echo the content of a datalynx view
     *
     * @param array $options (tohtml = true means output is returned instead of echoed)
     * @return string (empty string of tohtml = false, html when tohtml is true)
     */
    public function display(array $options = []): string {
        global $OUTPUT, $PAGE;

        // The user requested to edit entries through a view whose entry template does not allow
        // editing. Inform the user with a modal and redirect to the default view once acknowledged.
        // The view itself is still rendered (read only) behind the modal.
        if ($this->editnotallowed) {
            $defaultviewid = $this->dlx->get_default_view_id() ?: ($this->redirect ?: $this->id());
            $redirecturl = new moodle_url('/mod/datalynx/' . $this->dlx->pagefile_for_urls() . '.php', [
                'd' => $this->dlx->id(),
                'view' => $defaultviewid,
            ]);
            $PAGE->requires->js_call_amd('mod_datalynx/editnotallowed', 'init', [
                $redirecturl->out(false),
                get_string('vieweditnotallowedtitle', 'datalynx'),
                get_string('vieweditnotallowed', 'datalynx'),
            ]);
        }

        // Set display options.
        $new = optional_param('new', 0, PARAM_INT);
        $displaycontrols = $options['controls'] ?? true;
        $showentryactions = $options['entryactions'] ?? true;
        $notify = $options['notify'] ?? true;
        $tohtml = $options['tohtml'] ?? false;
        $pluginfileurl = $options['pluginfileurl'] ?? null;
        $entriesplaceholder = $options['entriesplaceholder'] ?? null;

        // Build entries display definition.
        $needsmanage = $this->set_display_definition($options);

        // Set view specific tags.
        $viewoptions = array_merge($options, ['pluginfileurl' => $pluginfileurl,
                'entriescount' => $this->entries->get_count(),
                'entriesfiltercount' => $this->entries->get_count(true),
                'hidenewentry' => ($this->user_is_editing() || $new) ? 1 : 0,
                'showentryactions' => $needsmanage && $showentryactions,
        ]);

        $this->set_view_tags($viewoptions);

        $notifications = $notify ? $this->print_notifications() : '';

        if ($this->returntoentriesform === false) {
            if ($displaycontrols) {
                $output = $notifications . $this->process_calculations($this->view->esection);
            } else {
                $output = '##entries##';
            }
            if ($new || $this->user_is_editing()) {
                $renderedentries = $this->display_entries($options);
                $output = str_replace('##entries##', $renderedentries, $output);
            } else if ($entriesplaceholder !== null && !$this->entriesprocessedsuccessfully) {
                $output = str_replace('##entries##', $entriesplaceholder, $output);
            } else if ($this->entries->get_count()) {
                // Entries have been updated or added. This is an intermediate page displaying the success of the operation.
                // It would be nice to replace that in the future with a modal or similar.
                if ($this->entriesprocessedsuccessfully) {
                    $redirectid = $this->redirect ?: $this->id();
                    $url = new moodle_url($this->baseurl, ['view' => $redirectid]);
                    $output = $notifications . $OUTPUT->continue_button($url);
                } else {
                    $renderedentries = $this->display_entries($options);
                    $output = str_replace('##entries##', $renderedentries, $output);
                }
            } else {
                $output = str_replace('##entries##', $this->display_no_entries(), $output);
            }
        } else {
            $entriesform = $this->get_entries_form();
            $output = $notifications . $entriesform->html();
        }

        $viewname = 'datalynxview-' . preg_replace('/[^A-Za-z0-9\-]/', '', str_replace(' ', '-', $this->name()));
        $output = html_writer::tag('div', $output, ['class' => $viewname, 'data-viewname' => $this->name(),
                'data-id' => $this->dlx->id(), 'data-viewid' => $this->view->id]);

        if ($tohtml) {
            return $output;
        } else {
            echo $output;
        }
        return '';
    }

    /**
     * Build the placeholder region that will be populated by the AJAX browser.
     *
     * @param string $regionclass
     * @param string $region
     * @return string
     */
    protected function render_view_browser_region(string $regionclass, string $region): string {
        global $OUTPUT;

        $loadingcontent = $OUTPUT->pix_icon('i/loading', get_string('loading', 'moodle'), 'moodle', ['class' => 'loadingicon']) .
            html_writer::span(get_string('ajaxviewloading', 'datalynx'), 'mod-datalynx-view-browser-state__label');
        $loadingstate = html_writer::tag('div', $loadingcontent, [
            'class' => 'mod-datalynx-view-browser-state mod-datalynx-view-browser-state-loading alert alert-secondary',
            'data-region' => 'view-browser-loading',
        ]);

        return html_writer::tag('div', $loadingstate, [
            'class' => $regionclass,
            'data-region' => $region,
        ]);
    }

    /**
     * Build the shared filter-aware arguments for AJAX browser requests.
     *
     * @return array
     */
    protected function get_view_browser_arguments(): array {
        $args = [
            'd' => (int) $this->dlx->id(),
            'view' => (int) $this->id(),
            'filterid' => (int) ($this->filter->id ?? 0),
            'page' => (int) ($this->filter->page ?? 0),
        ];
        if (!empty($this->filter->perpage)) {
            $args['perpage'] = (int) $this->filter->perpage;
        }
        if (!empty($this->filter->eids)) {
            $args['eids'] = is_array($this->filter->eids) ? implode(',', $this->filter->eids) : (string) $this->filter->eids;
        }
        // After a custom filter search, that filter and only what it added: the service narrows the
        // view's filter with it as set_filter() does here, also where the view forces its filter
        // and would otherwise drop the criteria of the request (view_manager::open_view()).
        $custom = $this->customfilterid && $this->customcriteria !== null;
        if ($custom) {
            $args['cfilter'] = $this->customfilterid;
        }
        $customsort = $custom ? $this->customsortcriteria : serialized::to_array($this->filter->customsort);
        if ($customsort && ($customsort = search_criteria::accepted_sort($customsort, $this->dlx))) {
            $args['customsort'] = search_criteria::encode($customsort);
        }
        $customsearch = $custom ? $this->customcriteria : serialized::to_array($this->filter->customsearch);
        if ($customsearch && ($customsearch = search_criteria::accepted_search($customsearch, $this->dlx))) {
            $args['customsearch'] = search_criteria::encode($customsearch);
        }
        if (!empty($this->filter->search)) {
            $args['search'] = (string) $this->filter->search;
        }
        if (!empty($this->filter->selection)) {
            $args['selection'] = (int) $this->filter->selection;
        }
        if (!empty($this->filter->groupby)) {
            $args['groupby'] = (string) $this->filter->groupby;
        }
        if (!empty($this->filter->users)) {
            $args['users'] = is_array($this->filter->users)
                ? implode(',', $this->filter->users)
                : (string) $this->filter->users;
        }
        if (!empty($this->filter->groups)) {
            $args['groups'] = is_array($this->filter->groups)
                ? implode(',', $this->filter->groups)
                : (string) $this->filter->groups;
        }

        return $args;
    }

    /**
     * Return the selector for one AJAX browser region.
     *
     * @param string $region
     * @return string
     */
    protected function get_view_browser_selector(string $region): string {
        return '[data-id="' . $this->dlx->id() . '"][data-viewid="' . $this->id() . '"] [data-region="' . $region . '"]';
    }

    /**
     * Register the AMD bootstrap for one AJAX browser region.
     *
     * @param string $region
     * @param string $methodname
     * @param string $template
     * @return void
     */
    protected function initialise_view_browser(string $region, string $methodname, string $template): void {
        global $PAGE;

        $PAGE->requires->js_call_amd('mod_datalynx/viewbrowser', 'init', [$this->get_view_browser_selector($region), [
            'methodname' => $methodname,
            'template' => $template,
            'args' => $this->get_view_browser_arguments(),
            'errormessage' => get_string('ajaxviewloaderror', 'datalynx'),
        ]]);
    }

    /**
     * Get notifications
     *
     * @return string notifications
     */
    protected function print_notifications(): string {
        global $OUTPUT;
        $notifications = '';
        foreach ($this->notifications['good'] as $notification) {
            $notifications .= $OUTPUT->notification($notification, 'notifysuccess');
        }
        foreach ($this->notifications['bad'] as $notification) {
            $notifications .= $OUTPUT->notification($notification);
        }
        return $notifications;
    }

    /**
     * Get message why no entries are shown in this view
     *
     * @return string message why no entries are shown in this view
     */
    protected function display_no_entries(): string {
        global $OUTPUT, $DB;

        if ($this->view->filter > 0) {
            // This view has a forced filter set.
            $output = $OUTPUT->notification(get_string('noentries', 'datalynx'));
        } else {
            if ($this->filter->id || $this->filter->search) {
                // This view has a user filter set.
                $output = $OUTPUT->notification(get_string('nomatchingentries', 'datalynx'));
                $url = new moodle_url($this->baseurl, ['filter' => 0, 'usersearch' => 0]);
                $output .= str_replace(
                    get_string('continue'),
                    get_string('resetsettings', 'datalynx'),
                    $OUTPUT->continue_button($url)
                );
            } else {
                if ($this->filter->eids) {
                    // This view displays only entries with chosen ids.
                    [$insql, $params] = $DB->get_in_or_equal($this->filter->eids, SQL_PARAMS_NAMED);
                    if (!$DB->record_exists_select('datalynx_entries', "id $insql", $params)) {
                        $output = $OUTPUT->notification(get_string('nosuchentries', 'datalynx')) .
                            $OUTPUT->continue_button($this->dlx->get_baseurl());
                    } else {
                        $output = $OUTPUT->notification(get_string('nopermission', 'datalynx')) .
                            $OUTPUT->continue_button($this->dlx->get_baseurl());
                    }
                } else {
                    // There are no entries in this datalynx.
                    $output = $OUTPUT->notification(get_string('noentries', 'datalynx'));
                }
            }
        }
        return $output;
    }

    /**
     * Replace the tags in the view template section of a view with the appropriate values
     *
     * @param array $options
     */
    public function set_view_tags(array $options): void {
        // Rewrite plugin urls.
        $pluginfileurl = !empty($options['pluginfileurl']) ? $options['pluginfileurl'] : null;
        foreach ($this->editors as $editorname) {
            $editor = "e$editorname";
            $this->view->$editor = $this->rewrite_editor_urls($editorname, $this->view->$editor, $pluginfileurl);
        }

        $tags = $this->tags['view'];
        $replacements = $this->patternclass()->get_replacements($tags, null, $options);
        foreach ($this->vieweditors as $editor) {
            // Catch potential data mismatch.
            if (!isset($this->view->{"e$editor"})) {
                $this->view->{"e$editor"} = null;
                continue;
            }
            $this->view->{"e$editor"} = $this->replace_view_tags($this->view->{"e$editor"}, $tags, $replacements);
        }
        // Remove customfilter tags after we have displayed them.
        foreach ($tags as $key => $value) {
            if (strpos($value, '##customfilter') !== false) {
                unset($this->tags['view'][$key]);
            }
        }
    }

    /**
     * The view template (section) as display() shows it around the entries, with its view tags
     * replaced and ##entries## left in place. Unlike set_view_tags() the view is not changed.
     *
     * @param array $options render options, see datalynxview_patterns::get_replacements()
     * @return string HTML
     */
    public function get_section_html(array $options = []): string {
        $section = $this->rewrite_editor_urls('section', (string) ($this->view->esection ?? ''), null);
        if (trim($section) === '') {
            return '';
        }
        $tags = $this->tags['view'] ?? [];
        $replacements = $this->patternclass()->get_replacements($tags, null, $options);

        return $this->process_calculations($this->replace_view_tags($section, $tags, $replacements));
    }

    /**
     * Point the file links of one view editor at pluginfile.php, or at the export's file path.
     *
     * @param string $editorname e.g. section or param2
     * @param string|null $text
     * @param string|null $pluginfileurl the file path of an export, null for pluginfile.php
     * @return string|null
     */
    protected function rewrite_editor_urls(string $editorname, ?string $text, ?string $pluginfileurl): ?string {
        if ($text === null) {
            return null;
        }
        if ($pluginfileurl) {
            return str_replace('@@PLUGINFILE@@/', $pluginfileurl, $text);
        }

        return file_rewrite_pluginfile_urls(
            $text,
            'pluginfile.php',
            $this->dlx->context->id,
            'mod_datalynx',
            "view$editorname",
            $this->id()
        );
    }

    /**
     * Filter a view template and replace its view tags. The tags are masked while the text
     * filters run, so a filter cannot change them (see mask_tags()).
     *
     * @param string $text
     * @param array $tags
     * @param array $replacements tag => HTML
     * @return string
     */
    protected function replace_view_tags(string $text, array $tags, array $replacements): string {
        $text = $this->mask_tags($text);
        $text = format_text($text, FORMAT_HTML, ['trusted' => 1, 'filter' => true]);
        $text = $this->unmask_tags($text);

        $find = [];
        $replace = [];
        foreach ($tags as $tag) {
            $find[] = $tag;
            $replace[] = $replacements[$tag];
        }

        return str_replace($find, $replace, $text);
    }

    /**
     * Masks view and field tags with opaque placeholder tokens so that the text
     * filters applied by format_text() (multilang2, auto-link, emoticons, ...)
     * cannot rewrite the tag internals. The original tags are restored verbatim
     * by {@see unmask_tags()} before they are substituted with their content.
     *
     * Using an opaque token (rather than merely wrapping the tag in a nolink
     * span) is what allows filter tags such as {mlang ...} to be used inside a
     * datalynx tag's arguments, e.g. the link text of a ##viewsesslink:...## tag:
     * the tag reaches unmask_tags() byte-identical, so it still matches the key
     * used for the subsequent content substitution.
     *
     * @param string $text a string with tags to mask
     * @return string|null HTML with masked tags
     */
    public function mask_tags($text): ?string {
        $matches = [];
        $find = [];
        $replace = [];
        $this->maskedtags = [];
        // Regex to mask all known tag patterns. Patterns followed by @ are not masked.
        // The ##[^#]+## clause already covers ##viewlink:...## and ##viewsesslink:...## tags.
        preg_match_all(
            self::ALL_TAGS_REGEX,
            $text,
            $matches,
            PREG_PATTERN_ORDER
        );
        $map = array_unique($matches[0]);
        foreach ($map as $index => $match) {
            if ($match != '##entries##') {
                // The @@...@@ token cannot be matched by ALL_TAGS_REGEX ([[..]], ##..##, %%..%%)
                // and contains nothing for any enabled filter to rewrite, so it survives
                // format_text() untouched.
                $token = '@@DATALYNXTAG' . $index . '@@';
                $find[$index] = "/" . preg_quote($match, '/') . "(?!@)/";
                $replace[$index] = $token;
                $this->maskedtags[$token] = $match;
            }
        }
        $text = preg_replace($find, $replace, $text);
        return $text;
    }

    /**
     * Unmasks view and field tags previously replaced by {@see mask_tags()},
     * restoring the original tag strings verbatim.
     *
     * @param string $text a string with masked tags
     * @return string HTML with unmasked tags
     */
    public function unmask_tags($text): string {
        if (!empty($this->maskedtags)) {
            $text = str_replace(array_keys($this->maskedtags), array_values($this->maskedtags), $text);
        }
        return $text;
    }

    // HELPERS.
    /**
     * Get fields of a view as an array
     *
     * @return array of field ids
     */
    public function get_view_fields(): array {
        $viewfields = [];

        if (!empty($this->tags['field'])) {
            $fields = $this->dlx->get_fields();
            foreach (array_keys($this->tags['field']) as $fieldid) {
                if (array_key_exists($fieldid, $fields)) {
                    $viewfields[$fieldid] = $fields[$fieldid];
                }
            }
        }
        return $viewfields;
    }

    /**
     * Get the field patterns that are actually rendered in the entry form template.
     *
     * @return array
     */
    public function get_entry_form_patterns(): array {
        if (empty($this->tags['field']) || empty($this->view->param2)) {
            return [];
        }

        $allpatterns = [];
        foreach ($this->tags['field'] as $patterns) {
            $allpatterns = array_merge($allpatterns, $patterns);
        }

        if (empty($allpatterns)) {
            return [];
        }

        $usedtags = array_values(array_intersect(
            $this->split_template_by_tags($allpatterns, $this->view->param2),
            $allpatterns
        ));
        if (empty($usedtags)) {
            return [];
        }

        $entrypatterns = [];
        foreach ($this->tags['field'] as $fieldid => $patterns) {
            $matchedpatterns = array_values(array_intersect($patterns, $usedtags));
            if (!empty($matchedpatterns)) {
                $entrypatterns[$fieldid] = $matchedpatterns;
            }
        }

        return $entrypatterns;
    }

    /**
     * Get the fields that are actually rendered in the entry form template.
     *
     * @return array
     */
    public function get_entry_form_fields(): array {
        $fields = $this->dlx->get_fields();
        $formfields = [];

        foreach (array_keys($this->get_entry_form_patterns()) as $fieldid) {
            if (array_key_exists($fieldid, $fields)) {
                $formfields[$fieldid] = $fields[$fieldid];
            }
        }

        return $formfields;
    }

    /**
     * Renders fields as patterns
     *
     * @return array of strings (field pattern used in the view)
     */
    public function field_tags(): array {
        $patterns = [];
        if ($fields = $this->dlx->get_fields()) {
            foreach ($fields as $field) {
                if ($fieldpatterns = $field->renderer()->get_menu()) {
                    foreach ($fieldpatterns as $cat => $sub) {
                        if (!isset($patterns[$cat])) {
                            $patterns[$cat] = [];
                        }
                        foreach ($sub as $subcat => $tags) {
                            if (!isset($patterns[$cat][$subcat])) {
                                $patterns[$cat][$subcat] = [];
                            }
                            foreach ($tags as $tag => $label) {
                                $patterns[$cat][$subcat][$tag] = $label;
                            }
                        }
                    }
                }
            }
        }
        return $patterns;
    }

    /**
     * Return predefined character replacement tags.
     *
     * @return array[]
     */
    public function character_tags(): array {
        $patterns = ['---' => ['---' => []]];
        $patterns['9'] = 'tab';
        $patterns['10'] = 'new line';

        return $patterns;
    }

    /**
     * Get the modern default control bar HTML for the view template (esection).
     *
     * @param string $viewtype The view type (e.g. 'grid', 'tabular', 'report', 'csv', 'pdf')
     * @param string $actionshtml The action tags html (e.g. '##addnewentry##' or '##export:all##')
     * @param string $entriesclass Additional CSS class for the entries container
     * @return string
     */
    protected function get_default_esection_html(string $viewtype, string $actionshtml = '', string $entriesclass = ''): string {
        global $OUTPUT;

        $context = [
            'viewtype' => $viewtype,
            'hasviewsmenu' => true,
            'hasfiltersmenu' => true,
            'hasquicksearch' => true,
            'hasquickperpage' => true,
            'hasactions' => !empty($actionshtml),
            'actionshtml' => $actionshtml,
            'entriesclass' => $entriesclass ?: "mod-datalynx-{$viewtype}-entries",
            'haspagingbar' => true,
        ];

        return $OUTPUT->render_from_template('mod_datalynx/default_control_bar', $context);
    }

    /**
     * Generate a default template definition for this view type.
     */
    abstract public function generate_default_view(): void;

    /**
     * Return editor configuration options.
     *
     * @return array
     */
    public function editors(): array {
        $editors = [];

        $options = ['trusttext' => true, 'noclean' => true, 'subdirs' => false,
                'changeformat' => true, 'collapsed' => true, 'rows' => 20, 'style' => 'width:100%',
                'maxfiles' => EDITOR_UNLIMITED_FILES, 'maxbytes' => $this->dlx->course->maxbytes,
                'context' => $this->dlx->context];

        foreach ($this->editors as $editor) {
            $editors[$editor] = $options;
        }

        return $editors;
    }

    /**
     * Return the fully-qualified class name of the patterns class for this view type.
     * By convention, namespaced view subplugins may provide a sibling view_patterns
     * class in the same namespace. If none exists, fall back to the shared base
     * patterns implementation.
     *
     * @return string
     */
    protected function patternclassname(): string {
        $namespace = (new \ReflectionClass($this))->getNamespaceName();
        if ($namespace) {
            $viewpatternsclass = $namespace . '\\view_patterns';
            if (class_exists($viewpatternsclass)) {
                return $viewpatternsclass;
            }
        }

        return datalynxview_patterns::class;
    }

    /**
     * Get the class for view patterns (tag processing)
     *
     * @return datalynxview_patterns
     */
    public function patternclass(): datalynxview_patterns {
        if (!$this->patternclass) {
            $class = $this->patternclassname();
            $this->patternclass = new $class($this);
        }
        return $this->patternclass;
    }

    /**
     * Get either all tags ($set = null) or field tags ($set = field) as an array.
     *
     * @param ?string $set Current: field or view.
     * @return array|null
     */
    public function get__patterns($set = null): ?array {
        if (is_null($set)) {
            return $this->tags;
        }

        if (empty($this->tags)) {
            return [];
        }

        if ($set == 'view' || $set == 'field') {
            return $this->tags[$set];
        }

        return [];
    }

    /**
     * Resolve the field id associated with a pattern.
     *
     * @param string $pattern Pattern token.
     * @return int|string|null
     */
    public function get_pattern_fieldid($pattern): int|string|null {
        if (!empty($this->tags['field'])) {
            foreach ($this->tags['field'] as $fieldid => $patterns) {
                if (in_array($pattern, $patterns)) {
                    return $fieldid;
                }
            }
        }
        return null;
    }

    /**
     * Whether this view would show at least one editable field for the entry to the current user.
     *
     * Uses the same editability decision as the edit form (behavior, conditions, final submission,
     * lock after save), see {@see \mod_datalynx\local\field\datalynxfield_renderer::is_tag_editable()}. View links with the
     * ifeditable flag are only shown when this returns true for their target view.
     *
     * @param stdClass $entry The entry (needs id, userid and status).
     * @return bool
     */
    public function entry_has_editable_fields(stdClass $entry): bool {
        if (empty($entry->id) || empty($this->tags['field'])) {
            return false;
        }
        $fields = $this->dlx->get_fields();
        foreach ($this->tags['field'] as $fieldid => $tags) {
            if (empty($tags) || empty($fields[$fieldid])) {
                continue;
            }
            $renderer = $fields[$fieldid]->renderer();
            foreach ($tags as $tag) {
                if ($renderer->is_tag_editable($tag, $entry)) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Collect embedded files used by this view and optionally by fields.
     *
     * @param ?string $set Restrict to view or field set.
     * @return array
     */
    public function get_embedded_files($set = null): array {
        $files = [];
        $fs = get_file_storage();

        // View files.
        if (empty($set) || $set == 'view') {
            foreach (array_keys($this->editors) as $key) {
                // Build editor item id from the editor position key.
                $files = array_merge(
                    $files,
                    $fs->get_area_files(
                        $this->dlx->context->id,
                        'mod_datalynx',
                        'view',
                        $this->id() . $key,
                        'sortorder, itemid, filepath, filename',
                        false
                    )
                );
            }
        }

        // Field files.
        if (empty($set) || $set == 'field') {
            // Find which fields actually display files/images in the view.
            $fids = [];
            if (!empty($this->tags['field'])) {
                $fields = $this->dlx->get_fields();
                foreach ($this->tags['field'] as $fieldid => $tags) {
                    if (array_intersect($tags, $fields[$fieldid]->renderer()->pluginfile_patterns())) {
                        $fids[] = $fieldid;
                    }
                }
            }
            // Get the files from the entries.
            if ($this->entries && !empty($fids)) {
                // Set_content must have been called.
                $files = array_merge($files, $this->entries->get_embedded_files($fids));
            }
        }

        return $files;
    }

    /**
     * Apply view-specific layout to a grouped set of entry definitions.
     *
     * @param array $entriesset Entry definition groups.
     * @param string $name Group name.
     * @return array
     */
    abstract protected function apply_entry_group_layout($entriesset, $name = ''): array;

    /**
     * Build a definition for a newly created entry row.
     *
     * @param int $entryid Temporary entry id.
     * @return array
     */
    abstract protected function new_entry_definition($entryid = -1): array;

    /**
     *
     * @param array $fielddefinitions Field definition map.
     * @return array
     */
    protected function entry_definition($fielddefinitions): array {
        $elements = [];

        // Split the entry template to tags and html.
        $tags = array_keys($fielddefinitions);
        $parts = $this->split_template_by_tags($tags, $this->get_prepared_entry_template());

        foreach ($parts as $part) {
            if (in_array($part, $tags)) {
                if (isset($fielddefinitions[$part]) && $def = $fielddefinitions[$part]) {
                    $elements[] = $def;
                }
            } else {
                $elements[] = ['html', $part];
            }
        }

        return $elements;
    }

    /**
     * The entry template, ready for output: file urls rewritten and text filters applied.
     *
     * This is the single place the entry template is prepared. Every way of rendering an entry —
     * the classic definition_to_html()/definition_to_form() path and the AJAX view managers via
     * render_entry_html() — goes through entry_definition(), so both get identical text. The
     * template is deliberately not part of $vieweditors: set_view_tags() prepares the view section
     * for the page shell, this prepares the entry template for the entries.
     *
     * Datalynx tags are masked before filtering so no filter can rewrite a tag's internals, and
     * restored verbatim afterwards for the per-entry substitution in entry_definition().
     *
     * @return string
     */
    protected function get_prepared_entry_template(): string {
        $raw = (string) ($this->view->eparam2 ?? '');
        $lang = current_language();

        if (
            $this->preparedtemplate !== null && $this->preparedtemplate[0] === $raw &&
                $this->preparedtemplate[1] === $lang
        ) {
            return $this->preparedtemplate[2];
        }

        // No-op once an export has already resolved @@PLUGINFILE@@ through its own path.
        $text = file_rewrite_pluginfile_urls(
            $raw,
            'pluginfile.php',
            $this->dlx->context->id,
            'mod_datalynx',
            'viewparam2',
            $this->id()
        );
        $text = $this->mask_tags($text);
        // The context is passed explicitly: the AJAX browse path runs inside a web service call
        // where $PAGE->context cannot be relied upon to be the module context.
        $text = format_text($text, FORMAT_HTML, [
            'trusted' => 1,
            'filter' => true,
            'context' => $this->dlx->context,
        ]);
        $text = $this->unmask_tags($text);

        $this->preparedtemplate = [$raw, $lang, $text];

        return $text;
    }

    /**
     *
     * @param array $patterns Array of pattern strings.
     * @param string $subject Template string to split.
     * @return array|false
     */
    protected function split_template_by_tags($patterns, $subject): array|false {
        foreach ($patterns as $id => $pattern) {
            $patterns[$id] = preg_quote($pattern, '/');
        }
        $delims = implode('|', $patterns);
        $elements = preg_split("/($delims)/", $subject, 0, PREG_SPLIT_DELIM_CAPTURE);

        return $elements;
    }

    /**
     * FIXME: there was an error here at get_definitions call!
     *
     * @param stdClass $entry Entry record.
     * @return string
     */
    protected function get_groupby_value($entry) {
        $fields = $this->dlx->get_fields();
        $fieldid = $this->filter->groupby;
        $groupbyvalue = '';

        if (array_key_exists($fieldid, $this->tags['field'])) {
            // First pattern.
            $pattern = reset($this->tags['field'][$fieldid]);
            if ($pattern !== false) {
                $field = $fields[$fieldid];

                if (
                    $definition = $field->get_definitions([$pattern,
                    ], $entry, [])
                ) {
                    $groupbyvalue = $definition[$pattern][1];
                }
            }
        }

        return $groupbyvalue;
    }

    /**
     * TODO: MDL-00000 this needs to be moved to the filter itself!!!
     * Set sort and search criteria for grouping by
     */
    protected function set_groupby_per_page(): void {

        // Get the group by fieldid.
        if (empty($this->filter->groupby)) {
            return;
        }

        $fieldid = $this->filter->groupby;
        // Set sorting to begin with this field.
        // TODO: MDL-00000 asc order is arbitrary here and should be determined differently.
        $sortdir = 0;
        $sortfields = [];
        if ($this->filter->customsort) {
            $sortfields = serialized::to_array($this->filter->customsort);
            if (in_array($fieldid, array_keys($sortfields))) {
                $sortdir = $sortfields[$fieldid];
                unset($sortfields[$fieldid]);
            }
        }
        $sortfields = [$fieldid => $sortdir] + $sortfields;
        $this->filter->customsort = serialize($sortfields);

        // Get the distinct content for the group by field.
        $field = $this->dlx->get_field_from_id($fieldid);
        if (!$groupbyvalues = $field->get_distinct_content($sortdir)) {
            return;
        }

        // Get the displayed subset according to page.
        $numvals = count($groupbyvalues);
        // Calc number of pages.
        if ($this->filter->perpage && $this->filter->perpage < $numvals) {
            $this->filter->pagenum = ceil($numvals / $this->filter->perpage);
            $this->filter->page = $this->filter->page % $this->filter->pagenum;
        } else {
            $this->filter->perpage = 0;
            $this->filter->pagenum = 0;
            $this->filter->page = 0;
        }

        $searchfields = [];
        if ($this->filter->customsearch) {
            $searchfields = serialized::to_array($this->filter->customsearch);
        }

        $this->filter->customsearch = serialize($searchfields);
    }

    /**
     * Build rating options when rating patterns are present.
     *
     * @return ?stdClass
     */
    protected function is_rating(): ?stdClass {
        global $USER;
        if (
            !$this->dlx->data->rating || empty(
                $this->tags['field'][datalynxfield_rating::_RATING]
            )
        ) {
            return null;
        }

        $ratingfield = $this->dlx->get_field_from_id(datalynxfield_rating::_RATING);
        $ratingoptions = new stdClass();
        $ratingoptions->context = $this->dlx->context;
        $ratingoptions->component = 'mod_datalynx';
        $ratingoptions->ratingarea = 'entry';
        $ratingoptions->aggregate = $ratingfield->renderer()->get_aggregations(
            $this->tags['field'][datalynxfield_rating::_RATING]
        );
        $ratingoptions->scaleid = $this->get_scaleid('entry');
        $ratingoptions->userid = $USER->id;

        return $ratingoptions;
    }

    /**
     * Return configured scale id for a grading area.
     *
     * @param string $area Either entry or activity.
     * @return int|string
     */
    public function get_scaleid($area): int|string {
        if ($area == 'entry' && $this->dlx->data->rating) {
            return $this->dlx->data->rating;
        } else {
            if ($area == 'activity' && $this->dlx->data->grade) {
                return $this->dlx->data->grade;
            }
        }
        return 0;
    }

    /**
     * Check whether grading is enabled for the current view.
     *
     * @return bool
     */
    protected function is_grading(): bool {
        if (!$this->dlx->data->grade) {
            // Grading is disabled in this datalynx.
            return false;
        }

        if (empty($this->view->param1)) {
            // Grading is not activated in this view.
            return false;
        }

        return true;
    }

    /**
     * Build grading options for the activity grade area.
     *
     * @return ?stdClass
     */
    protected function get_grading_options(): ?stdClass {
        global $USER;

        if (!$this->dlx->data->grade) {
            return null;
        }

        $gradingoptions = new stdClass();
        $gradingoptions->context = $this->dlx->context;
        $gradingoptions->component = 'mod_datalynx';
        $gradingoptions->ratingarea = 'activity';
        $gradingoptions->aggregate = [RATING_AGGREGATE_MAXIMUM];
        $gradingoptions->scaleid = $this->dlx->data->grade;
        $gradingoptions->userid = $USER->id;

        return $gradingoptions;
    }

    /**
     * Render entries of the datalynx view.
     * @param ?array $options
     * @return string
     */
    public function display_entries(?array $options = null): string {
        global $DB, $OUTPUT;

        if (!$this->user_is_editing()) {
            $html = $this->definition_to_html();
            if (isset($options['pluginfileurl'])) {
                $html = $this->replace_pluginfile_urls($html, $options['pluginfileurl']);
            }
        } else {
            $editallowed = false;
            // TODO: MDL-00000 is this compatible for editing multiple entries? Check change needed? Check if isset is necessary.
            if ($editallowed = $this->get_dlx()->user_can_manage_entry()) {
                if (isset($this->editentries[0]) && count($this->editentries) == 1) {
                    $entrystatus = $DB->get_field(
                        'datalynx_entries',
                        'status',
                        ['id' => $this->editentries[0]]
                    );
                    if (
                        !has_capability('mod/datalynx:editfinalsubmission', $this->dlx->context) &&
                             $entrystatus == datalynxfield_status::STATUS_FINAL_SUBMISSION
                    ) {
                        // The whole entry is locked once final, unless this view carries fields that are
                        // explicitly flagged "editable after final submission": then the form is still
                        // rendered so those fields (only) can be edited (see datalynxfield_renderer).
                        $editallowed = !empty($this->get_editable_after_final_fieldids());
                    }
                }
            }
            if ($editallowed) {
                // Prepare options for form.
                $entriesform = $this->get_entries_form();
                $html = $entriesform->html();
            } else {
                // Show message that editing is not allowed.
                $redirectid = $this->redirect ? $this->redirect : $this->id();
                $url = new moodle_url($this->baseurl, ['view' => $redirectid]);
                $html = $OUTPUT->notification(get_string('notallowedtoeditentry', 'datalynx')) .
                    $OUTPUT->continue_button($url);
            }
        }
        // Process calculations if any.
        return $this->process_calculations($html);
    }

    /**
     * Field ids in this view's template whose behavior keeps them editable after final submission.
     *
     * Only content fields rendered with an explicitly named behavior carrying the "editable after
     * final" flag qualify. Internal fields (such as the status field) are never included, so a final
     * entry cannot be reverted to draft to bypass the lock. Used by both the render gate and the
     * server-side save gate so they agree on which fields the final-submission lock excepts.
     *
     * @return int[] Field ids.
     */
    public function get_editable_after_final_fieldids(): array {
        $allowed = [];
        $fieldtags = $this->tags['field'] ?? [];
        $pattern = self::FIELD_TAG_REGEX;
        foreach ($fieldtags as $fieldid => $patterns) {
            if (!is_numeric($fieldid)) {
                continue; // Internal fields (status, …) are never excepted from the lock.
            }
            foreach ((array) $patterns as $tag) {
                if (preg_match($pattern, $tag, $matches) && !empty($matches[2])) {
                    $behavior = $this->dlx->get_behavior_by_name($matches[2]);
                    if ($behavior && $behavior->is_editable_after_final()) {
                        $allowed[(int) $fieldid] = (int) $fieldid;
                        // A fieldgroup's rows are stored as contents of its subfields, which never
                        // appear as tags of their own (mod_datalynx#283).
                        foreach ($this->get_editable_after_final_subfieldids((int) $fieldid) as $subfieldid) {
                            $allowed[$subfieldid] = $subfieldid;
                        }
                        break;
                    }
                }
            }
        }
        return array_values($allowed);
    }

    /**
     * Subfields of a fieldgroup that may be saved when the fieldgroup itself is editable after final
     * submission. A subfield is excluded only if its own behavior in the fieldgroup definition
     * (param1 entries "fieldid:format|behavior|layout") explicitly is not editable after final.
     *
     * @param int $fieldid Id of the field whose tag is editable after final submission.
     * @return int[] Subfield ids; empty if the field is not a fieldgroup.
     */
    protected function get_editable_after_final_subfieldids(int $fieldid): array {
        $field = $this->dlx->get_field_from_id($fieldid);
        if (!$field || $field->type !== 'fieldgroup') {
            return [];
        }
        $definitions = json_decode((string) $field->field->param1, true);
        if (!is_array($definitions)) {
            return [];
        }
        $ids = [];
        foreach ($definitions as $definition) {
            [$subfieldid, $rest] = array_pad(explode(':', (string) $definition, 2), 2, '');
            if (!is_numeric($subfieldid)) {
                continue;
            }
            $behaviorname = explode('|', $rest)[1] ?? '';
            if ($behaviorname !== '') {
                $subbehavior = $this->dlx->get_behavior_by_name($behaviorname);
                if ($subbehavior && !$subbehavior->is_editable_after_final()) {
                    continue;
                }
            }
            $ids[] = (int) $subfieldid;
        }
        return $ids;
    }

    /**
     * Assemble the replaced tags and field values to valid html
     *
     * @return string html
     */
    public function definition_to_html(): string {
        $html = '';
        $elements = $this->get_entries_definition();
        foreach ($elements as $element) {
            [, $content] = $element;
            $html .= $content;
        }

        return $html;
    }

    /**
     * Build and append all entry form elements to a Moodle form instance.
     *
     * @param HTML_QuickForm $mform Target form.
     * @return void
     */
    public function definition_to_form(HTML_QuickForm &$mform): void {
        $elements = $this->get_entries_definition();

        foreach ($elements as $element) {
            if (!empty($element)) {
                [$type, $content] = $element;
                if ($type === 'html') {
                    $mform->addElement('html', $content);
                } else {
                    $params = [];
                    $func = $content[0];
                    $entry = $content[1][0];
                    if (isset($content[1][1])) {
                        $params = $content[1][1];
                    }
                    call_user_func_array($func, [&$mform, $entry, $params]);
                }
            }
        }
    }

    /**
     * Get view specific form for data input via Moodle form.
     *
     * @return datalynxview_entries_form
     */
    protected function get_entries_form(): ?datalynxview_entries_form {
        static $entriesform = null;

        if ($entriesform == null) {
            // Prepare params for for content management.
            $actionparams = [
                'd' => $this->dlx->id(),
                'view' => $this->id(),
                'page' => $this->filter->page,
                'eids' => $this->filter->eids,
                'update' => implode(',', $this->editentries),
            ];
            // Carry the originating view (set on the edit/add links) through the form submission so
            // the cancel button can return the user to where they came from.
            if ($sourceview = optional_param('sourceview', 0, PARAM_INT)) {
                $actionparams['sourceview'] = $sourceview;
            }
            $actionurl = new moodle_url("/mod/datalynx/{$this->dlx->pagefile_for_urls()}.php", $actionparams);
            $customdata = ['view' => $this, 'update' => implode(',', $this->editentries)];

            $formclass = 'mod_datalynx\local\view\datalynxview_entries_form';
            $entriesform = new $formclass($actionurl, $customdata);
        }

        return $entriesform;
    }

    /**
     * Build the full entries definition for display or editing.
     * TODO: MDL-00000 THIS IS CRITICAL!!!
     *
     * @return array
     */
    public function get_entries_definition(): array {
        $displaydefinition = $this->displaydefinition;
        $groupedelements = [];
        foreach ($displaydefinition as $name => $entriesset) {
            $definitions = [];
            if ($name == 'newentry') {
                foreach (array_keys($entriesset) as $entryid) {
                    $definitions[$entryid] = $this->new_entry_definition($entryid);
                }
            } else {
                foreach ($entriesset as $entryid => $entryparams) {
                    [$entry, $editthisone, $managethisone] = $entryparams;
                    $options = ['edit' => $editthisone, 'manage' => $managethisone];
                    $fielddefinitions = $this->get_entry_tag_replacements($entry, $options);
                    $definitions[$entryid] = $this->entry_definition($fielddefinitions);
                }
            }
            $groupedelements[$name] = $this->apply_entry_group_layout($definitions, $name);
        }
        // Flatten the elements.
        $elements = [];
        foreach ($groupedelements as $group) {
            $elements = array_merge($elements, $group);
        }

        return $elements;
    }

    /**
     * Render a single entry using the configured entry template.
     *
     * @param stdClass $entry Entry record.
     * @param array $options Rendering options.
     * @param array $fieldhtml field id => HTML that takes the place of every tag of that field
     *        (the Moodle App puts a marker there and shows its own input at the marker)
     * @return string
     */
    public function render_entry_html(stdClass $entry, array $options = [], array $fieldhtml = []): string {
        $fielddefinitions = $this->get_entry_tag_replacements($entry, $options);
        foreach ($fieldhtml as $fieldid => $html) {
            foreach ($this->tags['field'][$fieldid] ?? [] as $tag) {
                $fielddefinitions[$tag] = ['html', $html];
            }
        }
        $elements = $this->entry_definition($fielddefinitions);
        $html = '';

        foreach ($elements as $element) {
            if (isset($element[1]) && is_string($element[1])) {
                $html .= $element[1];
            }
        }

        return $html;
    }

    /**
     * Build field and view tag replacements for a single entry.
     *
     * @param stdClass $entry Entry record.
     * @param array $options Rendering options.
     * @return array
     */
    protected function get_entry_tag_replacements($entry, $options): array {
        $fields = $this->dlx->get_fields();
        $entry->baseurl = $this->navigationurl;
        if (empty($options['viewid'])) {
            $options['viewid'] = $this->id();
        }

        $definitions = [];
        foreach ($this->tags['field'] ?? [] as $fieldid => $patterns) {
            if (isset($fields[$fieldid])) {
                $field = $fields[$fieldid];
                if ($fielddefinitions = $field->get_definitions($patterns, $entry, $options)) {
                    $definitions = array_merge($definitions, $fielddefinitions);
                }
            }
        }
        $fielddefinitions = $definitions;

        // Enables view tag replacement within the entry template. The entry is passed so that
        // nested entry field tags (e.g. ##entryid## inside ##viewsesslink:...;editentries=##entryid##;...##)
        // are resolved for this specific entry.
        if ($patterns = $this->patternclass()->get_replacements($this->tags['view'] ?? [], $entry, $options)) {
            $viewdefinitions = [];
            foreach ($patterns as $tag => $pattern) {
                if (
                    (strpos($tag, '##viewlink:') !== 0 && strpos($tag, '##viewsesslink:') !== 0) &&
                        (!array_key_exists('edit', $options) || !$options['edit'])
                ) {
                    foreach (array_keys($fielddefinitions) as $fieldtag) {
                        $pattern = str_replace(
                            $fieldtag,
                            isset($definitions[$fieldtag][1]) ? $definitions[$fieldtag][1] : '',
                            $pattern
                        );
                    }
                }
                $viewdefinitions[$tag] = ['html', $pattern];
            }
            $definitions = array_merge($definitions, $viewdefinitions);
        }

        return $definitions;
    }

    /**
     * Set display definition
     *
     * @param ?array $options
     * @return bool
     * @throws coding_exception
     */
    public function set_display_definition(?array $options = null): bool {
        $this->displaydefinition = [];
        // Indicate if there are managable entries in the display for the current user.
        // In which case edit/delete action.
        $needsmanage = false;

        $editentries = [];
        // Display a new entry to add in its own group.
        if (count($this->editentries) == 1 && $this->editentries[0] < 0) {
            if ($this->dlx->user_can_manage_entry()) {
                $this->displaydefinition['newentry'] = [];
                for ($i = -1; $i >= $this->editentries[0]; $i--) {
                    $this->displaydefinition['newentry'][$i] = null;
                }
            }
        } else {
            $editentries = $this->editentries;
        }

        // Compile entries if any.
        if ($entries = $this->entries->entries()) {
            $groupname = '';
            $groupdefinition = [];

            // If action buttons should be hidden entries should be unmanageable.
            $displayactions = isset($options['entryactions']) ? $options['entryactions'] : true;
            foreach ($entries as $entryid => $entry) {
                // Is this entry edited.
                $editthisone = $editentries ? in_array($entryid, $editentries) : false;
                // Set a flag if we are editing any entries.
                $needsmanage = $editthisone ? true : $needsmanage;
                // Calculate manageability for this entry only if action buttons can be displayed.
                // And we're not already editing it.
                $manageable = false;
                if ($displayactions && !$editthisone) {
                    $manageable = $this->dlx->user_can_manage_entry($entry);
                }

                // Are we grouping?
                if ($this->filter->groupby) {
                    // Assuming here that the groupbyed field returns only one pattern.
                    $groupbyvalue = $this->get_groupby_value($entry);
                    if ((string) $groupbyvalue !== (string) $groupname) {
                        // Compile current group definitions.
                        if ((string) $groupname !== '') {
                            // Add the group entries definitions.
                            $this->displaydefinition[$groupname] = $groupdefinition;
                            $groupdefinition = [];
                        }
                        // Reset group name.
                        $groupname = $groupbyvalue;
                    }
                }

                // Add to the current entries group.
                $groupdefinition[$entryid] = [$entry, $editthisone, $manageable];
            }
            // Collect remaining definitions (all of it if no groupby).
            $this->displaydefinition[$groupname] = $groupdefinition;
        }
        return $needsmanage;
    }

    /**
     * Evaluate inline formula patterns in rendered text.
     *
     * @param string $text
     * @return string
     */
    protected function process_calculations(string $text): string {
        global $CFG;

        if (preg_match_all("/%%F\d*:=[^%]+%%/", $text, $matches)) {
            require_once("$CFG->libdir/mathslib.php");
            sort($matches[0]);
            $replacements = [];
            $formulas = [];
            foreach ($matches[0] as $pattern) {
                $cleanpattern = trim($pattern, '%');
                [$fid, $formula] = explode(':=', $cleanpattern, 2);
                // Process group formulas (e.g. _F1_).
                if (preg_match_all("/_F\d*_/", $formula, $frefs)) {
                    foreach ($frefs[0] as $fref) {
                        $fref = trim($fref, '_');
                        if (isset($formulas[$fref])) {
                            $formula = str_replace(
                                "_{$fref}_",
                                implode(',', $formulas[$fref]),
                                $formula
                            );
                        }
                    }
                }
                isset($formulas[$fid]) || $formulas[$fid] = [];
                // Enclose formula in brackets to preserve precedence.
                $formulas[$fid][] = "($formula)";
                $replacements[$pattern] = $formula;
            }

            foreach ($replacements as $pattern => $formula) {
                // Number of decimals can be set as ;n at the end of the formula.
                $decimals = null;
                if (strpos($formula, ';')) {
                    [$formula, $decimals] = explode(';', $formula);
                }

                $calc = new calc_formula("=$formula");
                $result = $calc->evaluate();
                // False as result indicates some problem.
                if ($result === false) {
                    // Add more error hints.
                    $replacements[$pattern] = html_writer::tag(
                        'span',
                        $formula,
                        ['style' => 'color:red;',
                        ]
                    );
                } else {
                    // Set decimals.
                    if (is_numeric($decimals)) {
                        $result = sprintf("%4.{$decimals}f", $result);
                    }
                    $replacements[$pattern] = $result;
                }
            }
            $text = str_replace(array_keys($replacements), $replacements, $text);
        }
        return $text;
    }

    // GETTERS.

    /**
     * Returns the type of the view
     *
     * @return int|string
     */
    public function id(): int|string {
        return $this->view->id;
    }

    /**
     * Returns the type of the view
     *
     * @return string
     */
    public function type(): string {
        return $this->type;
    }

    /**
     * Returns the type name of the view
     *
     * @return string
     */
    public function typename(): string {
        return get_string('pluginname', "datalynxview_{$this->type}");
    }

    /**
     * Returns the name/type of the view
     *
     * @return string
     */
    public function name(): string {
        return $this->view->name;
    }

    /**
     * Returns the parent datalynx
     *
     * @return ?datalynx
     */
    public function get_dlx(): ?datalynx {
        return $this->dlx;
    }

    /**
     * Return current filter instance.
     *
     * @return ?datalynx_filter
     */
    public function get_filter(): ?datalynx_filter {
        return $this->filter;
    }

    /**
     * Return the entries manager of this view, for acting on its entries outside a page request.
     *
     * A view built without filter options has none yet; one is then created for the current filter.
     *
     * @return datalynx_entries
     */
    public function get_entries_manager(): datalynx_entries {
        if ($this->entries === null) {
            $this->entries = new datalynx_entries($this->dlx, $this->filter);
        }

        return $this->entries;
    }

    /**
     * Return base URL for this view (minimal: d, view, currentgroup only).
     * Use for cross-view redirects, cancel buttons, and view-switcher links.
     *
     * @return moodle_url
     */
    public function get_baseurl(): moodle_url {
        return $this->baseurl;
    }

    /**
     * Return the navigation URL for this view — baseurl plus active filter/search/paging state.
     * Use for paging bars, search forms, and within-view action links.
     *
     * @return moodle_url
     */
    public function get_navigationurl(): moodle_url {
        if (!isset($this->navigationurl)) {
            $baseurl = isset($this->baseurl) ? $this->baseurl : new moodle_url('/');
            return new moodle_url($baseurl);
        }
        return $this->navigationurl;
    }

    /**
     * Check whether this view is currently selected in the request.
     *
     * @return bool
     */
    public function is_active(): bool {
        return (optional_param('view', 0, PARAM_INT) == $this->id());
    }

    /**
     * Indicate whether this view supports caching.
     *
     * @return bool
     */
    public function is_caching(): bool {
        return false;
    }

    /**
     * Return the configured "additional permitted filters" whitelist (decoded).
     *
     * These are the extra filter ids — beside the default filter — a user may switch to in view
     * mode. An empty array means the whitelist feature is not in use for this view.
     *
     * @return int[]
     */
    public function get_permitted_filters_setting(): array {
        if (empty($this->view->permittedfilters)) {
            return [];
        }
        // Normally a JSON string from the DB, but may already be a decoded array after to_form().
        $ids = is_array($this->view->permittedfilters)
                ? $this->view->permittedfilters : json_decode($this->view->permittedfilters);
        return is_array($ids) ? array_values(array_filter(array_map('intval', $ids))) : [];
    }

    /**
     * Return the full set of filter ids a user may switch to: the default filter plus the whitelist.
     *
     * Used both to gate the URL filter parameter and to build the user-facing filter dropdown.
     *
     * @return int[]
     */
    public function get_permitted_filter_ids(): array {
        $ids = $this->get_permitted_filters_setting();
        if (!empty($this->view->filter)) {
            array_unshift($ids, (int) $this->view->filter);
        }
        return array_values(array_unique(array_filter($ids)));
    }

    /**
     * Whether the permitted-filters whitelist is the active restriction for this view.
     *
     * True when a whitelist is configured and "allow all filters" (param5) is off. While active,
     * only the default and whitelisted filters may be selected and personal/ad-hoc filters are blocked.
     *
     * @return bool
     */
    public function is_filter_whitelist_active(): bool {
        return empty($this->view->param5) && !empty($this->get_permitted_filters_setting());
    }

    /**
     * Indicate whether this view forces a predefined filter.
     *
     * @return int|string|false
     */
    public function is_forcing_filter(): int|string|false {

        // If "allow all filters" (override) is selected we don't force filters.
        if ($this->view->param5) {
            return false;
        }
        // A whitelist that offers a real choice (more than just the default) allows gated switching
        // via the URL filter parameter; a single-entry whitelist stays locked, exactly as before.
        if (count($this->get_permitted_filter_ids()) > 1) {
            return false;
        }
        return $this->view->filter;
    }

    /**
     * When the array is empty then user is not editing.
     * @return bool true when edit mode false when display mode
     */
    public function user_is_editing(): bool {
        if (!empty($this->editentries)) {
            return true;
        } else {
            return false;
        }
    }

    /**
     * Process the submitted data of entries
     *
     * @return array|false
     */
    public function process_entries_data(): array|false {
        $illegalaction = false;

        // Check first if returning from form.
        $update = optional_param('update', '', PARAM_RAW);
        // Direct url params; not from form.
        $new = optional_param('new', 0, PARAM_INT); // Open new entry form.
        // Edit entries(all) or by record ids (comma delimited eids).
        $editentries = optional_param('editentries', [], PARAM_SEQUENCE);
        if (!is_array($editentries)) {
            $editentries = explode(',', $editentries);
        }
        // Duplicate entries (all) or by record ids (comma delimited eids).
        $duplicate = optional_param('duplicate', '', PARAM_SEQUENCE);
        // Delete entries (all) or by record Ids (comma delimited eids).
        $delete = optional_param('delete', '', PARAM_SEQUENCE);
        // Reset entries (wipe all field data, keep the record) by record ids (comma delimited eids).
        $reset = optional_param('reset', '', PARAM_SEQUENCE);
        // Approve entries (all) or by record ids (comma delimited eids).
        $approve = optional_param('approve', '', PARAM_SEQUENCE);
        // Disapprove entries (all)or by record ids (comma delimited eids).
        $disapprove = optional_param('disapprove', '', PARAM_SEQUENCE);
        // Confirm submission of data.
        $confirmed = optional_param('confirmed', 0, PARAM_BOOL);

        if ($update) {
            // New entries are one negative number: -1 for one, -3 for three (##addnewentries##).
            $updateids = explode(',', (string) $update);
            $isnew = count($updateids) === 1 && (int) $updateids[0] < 0;
            $allowed = $isnew
                ? $this->confirm_view_action('addnewentry') || $this->confirm_view_action('addnewentries')
                : $this->confirm_view_action('edit');
            $action = $isnew ? 'addnewentry' : 'edit';
            if (confirm_sesskey() && $allowed) {
                // Get entries only if updating existing entries.
                if (!$isnew) {
                    // Fetch entries.
                    $this->entries->set_content();
                }

                // Set the display definition for the form. Cast $update to string because PHP has a problem exploding -1 integer.
                $this->editentries = explode(',', (string) $update);
                $this->set_display_definition();

                $entriesform = $this->get_entries_form();

                // Process the form if not cancelled.
                if (!$entriesform->is_cancelled()) {
                    if ($data = $entriesform->get_data()) {
                        // The form validated the submission through the same service.
                        $saved = (new entry_submission_service($this))->save($this->editentries, $data, true);
                        $processed = [$saved['message'], $saved['entryids']];

                        if (!$processed) {
                            $this->returntoentriesform = true;
                            return false;
                        }
                        // So that we can show the new entries if we so wish.
                        if (isset($this->editentries[0]) && $this->editentries[0] < 0) {
                            $this->editentries = is_array($processed[1]) ? $processed[1] : [$processed[1]];
                        } else {
                            $this->editentries = [];
                        }
                        // TODO: MDL-00000 Replace with more standard way to tell datalynx there is no new entry anymore to edit.
                        $_POST['new'] = 0;
                        $this->entries->set_content();
                        return $processed;
                    } else {
                        // Form validation failed so return to form.
                        $this->returntoentriesform = true;
                        $formdata = (array) $entriesform->get_submitted_data();
                        // The errors are shown at their elements; the page names only the others.
                        $errors = $entriesform->get_page_errors($entriesform->validation($formdata, []));
                        return [implode('<br>', $errors), []];
                    }
                } else {
                    redirect($this->get_cancel_redirect_url());
                }
            } else if ($action === 'edit') {
                // An edit was submitted (e.g. a stale or forged request) for a view that does not
                // allow editing. Show the modal informing the user instead of silently redirecting
                // and losing the submitted data without feedback.
                $this->editnotallowed = true;
                $this->editentries = [];
                return false;
            } else {
                $illegalaction = true;
            }
        }

        // TODO: MDL-00000 Check if this is the right place to assign the var.
        $this->editentries = $editentries;

        // Editing existing entries was requested via URL (e.g. ?editentries=1&eids=1) without a form
        // submission. Make sure the view's entry template actually allows editing (contains an edit
        // action tag such as ##edit##, ##submit## or ##multiedit##). Without this check the edit form
        // would be shown for views that cannot be edited, and saving would silently fail.
        if (!empty($this->editentries) && !$new) {
            $editsexisting = false;
            foreach ($this->editentries as $eid) {
                if ((int) $eid >= 0) {
                    $editsexisting = true;
                    break;
                }
            }
            if ($editsexisting && !$this->confirm_view_action('edit')) {
                $this->editnotallowed = true;
                $this->editentries = [];
                return false;
            }
        }

        if ($new) {
            if (confirm_sesskey() && $this->offers_adding()) {
                return $this->editentries = [-$new];
            } else {
                $illegalaction = true;
            }
        } else {
            if ($duplicate) {
                if (confirm_sesskey() && $this->confirm_view_action("duplicate")) {
                    return $this->entries->process_entries('duplicate', $duplicate, null, $confirmed);
                } else {
                    $illegalaction = true;
                }
            } else {
                if ($delete) {
                    if (confirm_sesskey() && $this->confirm_view_action("delete")) {
                        return $this->entries->process_entries('delete', $delete, null, $confirmed);
                    } else {
                        $illegalaction = true;
                    }
                } else if ($reset) {
                    if (confirm_sesskey() && $this->confirm_view_action("reset")) {
                        return $this->entries->process_entries('reset', $reset, null, $confirmed);
                    } else {
                        $illegalaction = true;
                    }
                } else {
                    if ($approve) {
                        if (confirm_sesskey() && $this->confirm_view_action("approve")) {
                            return $this->entries->process_entries('approve', $approve, null, true);
                        } else {
                            $illegalaction = true;
                        }
                    } else {
                        if ($disapprove) {
                            if (confirm_sesskey() && $this->confirm_view_action("approve")) {
                                return $this->entries->process_entries('disapprove', $disapprove, null, true);
                            } else {
                                $illegalaction = true;
                            }
                        }
                    }
                }
            }
        }

        if ($illegalaction) {
            $url = new moodle_url('view.php', ['d' => $this->dlx->id(), 'view' => $this->id()]);
            redirect($url, get_string('actionnotallowed', 'datalynx'), null, \core\output\notification::NOTIFY_ERROR);
        }

        return false;
    }

    /**
     * Verifies if the given action is available to the user in the view.
     * The TARGET view must belong to this datalynx, be visible to the user
     * AND contain the necessary action tag in the entry template in order for the action to be
     * allowed. This function
     * prevents users to circumvent action restrictions via URL queries.
     *
     * It is the only place that enforces an author's decision to leave an action tag such as
     * ##delete## out of a view: process_entries() does not check it. A web service acting on
     * entries must therefore call it with the view the request names.
     *
     * @param string $action String of the action
     * @param int $targetviewid the view the action is requested from; 0 reads the 'view' request
     *                          parameter, falling back to this view
     * @return bool true, if the action is allowed; false otherwise.
     */
    public function confirm_view_action(string $action, int $targetviewid = 0): bool {
        // Fall back to the current view when no explicit target view is given in the request, e.g.
        // when editing on the default view without a 'view' URL parameter.
        $targetview = $targetviewid ?: (optional_param('view', 0, PARAM_INT) ?: $this->id());
        $view = definition_cache::get_record($this->dlx->id(), 'views', (int) $targetview);
        if (!$view) {
            return false;
        }
        if (!$this->dlx->is_visible_to_user($view)) {
            return false;
        }
        if (
            (strpos($view->param2 ?? '', "##$action##") !== false) ||
                (strpos($view->section ?? '', "##$action##") !== false)
        ) {
            return true;
        }
        if ($action === 'edit' || $action === 'addnewentry') {
            // The ##submit## field and the ##multiedit## action both let the user edit existing
            // entries, so a view containing either of them must be treated as editable.
            foreach (['##submit', '##multiedit'] as $edittag) {
                if (
                    (strpos($view->param2 ?? '', $edittag) !== false) ||
                        (strpos($view->section ?? '', $edittag) !== false)
                ) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Whether this view offers adding entries: it has ##addnewentry##, ##addnewentries## or a
     * ##submit## button.
     *
     * @return bool
     */
    public function offers_adding(): bool {
        $viewid = (int) $this->id();

        return $this->confirm_view_action('addnewentry', $viewid) || $this->confirm_view_action('addnewentries', $viewid);
    }

    /**
     * Whether the current user may add an entry through this view: the activity lets them add
     * one (rights, entry limit) and the view offers adding.
     *
     * @return bool
     */
    public function user_can_add_entry(): bool {
        return $this->dlx->user_can_add_new_entry() && $this->offers_adding();
    }

    /**
     * Whether the current user may edit or delete an entry through this view: they may manage the
     * entry, and the view offers the action (##edit## / ##delete##). The web services and the
     * Moodle App use this one check.
     *
     * @param string $action 'edit' or 'delete'
     * @param stdClass $entry
     * @return bool
     */
    public function user_can_act_on_entry(string $action, stdClass $entry): bool {
        $allowed = $action === 'delete' ? $this->dlx->user_can_delete_entry($entry) : $this->dlx->user_can_manage_entry($entry);
        return $allowed && $this->confirm_view_action($action, (int) $this->id());
    }

    /**
     * Whether the current user may approve or disapprove entries through this view: they may
     * approve in this activity, and the view shows ##approve##.
     *
     * @return bool
     */
    public function user_can_approve_through_view(): bool {
        return $this->dlx->user_can_approve_entries() && $this->confirm_view_action('approve', (int) $this->id());
    }

    /**
     * The custom filters this view offers: those whose ##customfilter:NAME## tag is in its view
     * or entry template and that are visible, as the web replaces only the tags of visible ones.
     * The first custom filter of a name counts.
     *
     * @return stdClass[] custom filter records by id, in the order of their tags
     */
    public function get_offered_customfilters(): array {
        $text = ($this->view->section ?? '') . ' ' . ($this->view->param2 ?? '');
        if (!preg_match_all('/##customfilter:(.+?)##/', $text, $matches)) {
            return [];
        }
        $byname = [];
        foreach (definition_cache::get_records($this->dlx->id(), 'customfilters') as $record) {
            if ((int) $record->visible === 1) {
                $byname[$record->name] ??= $record;
            }
        }
        $offered = [];
        foreach (array_unique($matches[1]) as $name) {
            if (isset($byname[$name])) {
                $offered[(int) $byname[$name]->id] = $byname[$name];
            }
        }

        return $offered;
    }

    /**
     * The saved filters a user may switch to in this view: none when the view forces its
     * filter, else the visible filters, narrowed to the permitted ones when a whitelist is active.
     *
     * @return array filter id => name
     */
    public function get_filter_menu(): array {
        if ($this->is_forcing_filter()) {
            return [];
        }
        $menu = $this->dlx->get_filter_manager()->get_filters(null, true) ?: [];
        if ($this->is_filter_whitelist_active()) {
            $menu = array_intersect_key($menu, array_flip($this->get_permitted_filter_ids()));
        }

        return $menu;
    }

    /**
     * Determine where to send the user after they cancel an entry edit/add form.
     *
     * Default behaviour: return to the originating view (the 'sourceview' param set on the
     * ##edit##/##addnewentry##/##multiedit## links), otherwise the datalynx default view. For
     * inline editing the originating view is the current view, so the user stays put; for edits
     * reached via a ##viewsesslink## (which carries no 'sourceview') the user lands on the default
     * view.
     *
     * When the ##cancel## field format opts in via the 'cancelreturnorigin' flag, a validated HTTP
     * referer is used as an additional fallback so "go back" also works for ##viewsesslink## arrivals.
     *
     * @return moodle_url
     */
    protected function get_cancel_redirect_url(): moodle_url {
        global $CFG;

        $defaultviewid = $this->dlx->get_default_view_id() ?: $this->id();
        $returntoorigin = optional_param('cancelreturnorigin', 0, PARAM_INT);

        // Prefer the originating view when it is a valid, visible view of this datalynx instance.
        $sourceview = optional_param('sourceview', 0, PARAM_INT);
        if ($sourceview && $this->is_valid_redirect_view($sourceview)) {
            return new moodle_url($this->baseurl, ['view' => $sourceview]);
        }

        // Opt-in: fall back to the page the user came from when it is a local datalynx URL.
        if ($returntoorigin && !empty($_SERVER['HTTP_REFERER'])) {
            $referer = $_SERVER['HTTP_REFERER'];
            $datalynxroot = $CFG->wwwroot . '/mod/datalynx/';
            if (strpos($referer, $datalynxroot) === 0) {
                return new moodle_url($referer);
            }
        }

        return new moodle_url($this->baseurl, ['view' => $defaultviewid]);
    }

    /**
     * Whether a view id is a safe target for a cancel redirect: it must belong to this datalynx
     * instance and be visible to the current user.
     *
     * @param int $viewid
     * @return bool
     */
    private function is_valid_redirect_view(int $viewid): bool {
        $view = definition_cache::get_record($this->dlx->id(), 'views', $viewid);
        if (!$view) {
            return false;
        }
        return $this->dlx->is_visible_to_user($view);
    }

    /**
     * Replace entry content pluginfile URLs with an export target URL.
     *
     * @param string $html Rendered HTML.
     * @param string $pluginfileurl Replacement URL.
     * @return string|null
     */
    private function replace_pluginfile_urls($html, $pluginfileurl): ?string {
        $pluginfilepath = moodle_url::make_file_url(
            "/pluginfile.php",
            "/{$this->dlx->context->id}/mod_datalynx/content"
        );
        $pattern = str_replace('/', '\/', $pluginfilepath);
        $pattern = "/$pattern\/\d+\//";
        return preg_replace($pattern, $pluginfileurl, $html);
    }

    /**
     * Find all fields that occur within a fieldgroup and remove duplicates.
     *
     * @param array $fields Array of field objects.
     * @return array
     */
    public function remove_duplicates($fields): array {
        foreach ($fields as $field) {
            if ($field->type == 'fieldgroup') {
                foreach ($field->get_subfield_ids() as $fieldwithin) {
                    unset($fields[$fieldwithin]);
                }
            }
        }
        return $fields;
    }

    /**
     * Set the entries to be edited.
     *
     * @param array $editentries
     */
    public function set_editentries(array $editentries): void {
        $this->editentries = $editentries;
    }

    /**
     * Get the entries to be edited.
     *
     * @return array
     */
    public function get_editentries(): array {
        return $this->editentries;
    }
}
