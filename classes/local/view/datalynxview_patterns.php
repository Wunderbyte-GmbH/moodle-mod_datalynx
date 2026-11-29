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
 * @copyright 2013 onwards edulabs.org and associated programmers
 * @copyright based on the work by 2012 Itamar Tzadok
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_datalynx\local\view;

use core_filters\filter_manager;
use html_writer;
use moodle_url;
use paging_bar;
use single_select;
use stdClass;

/**
 * Base class for view patterns
 */
class datalynxview_patterns {
    /** @var int Pattern show in menu constant */
    const PATTERN_SHOW_IN_MENU = 0;

    /** @var int Pattern category constant */
    const PATTERN_CATEGORY = 1;

    /** @var string Optional 5th segment of a view link: show the link only if the target view has editable fields. */
    const VIEW_LINK_FLAG_IFEDITABLE = 'ifeditable';

    /**
     *
     * @var ?base
     */
    protected ?base $view = null;

    /**
     * Cached view records indexed by the current Datalynx object.
     *
     * @var array<string, array<int, \stdClass>>
     */
    protected static array $allviewrecordcache = [];

    /**
     * Cached visible view records keyed by view name, indexed by the current Datalynx object and user.
     *
     * @var array<string, array<string, \stdClass>>
     */
    protected static array $namedviewcache = [];

    /**
     * View objects built for view links, indexed by the current Datalynx object and user, then by view name.
     *
     * @var array<string, array<string, base>>
     */
    protected static array $namedviewobjectcache = [];

    /**
     * Cached visible view names indexed by the current Datalynx object and user.
     *
     * @var array<string, array<int, string>>
     */
    protected static array $visibleviewnamecache = [];

    /**
     * Cached all view names indexed by the current Datalynx object.
     *
     * @var array<string, array<int, string>>
     */
    protected static array $allviewnamecache = [];

    /**
     * Cached fields indexed by the current Datalynx object.
     *
     * @var array<string, array>
     */
    protected static array $fieldcache = [];

    /**
     * Constructor
     *
     * @param base $view View instance.
     */
    public function __construct(&$view) {
        $this->view = $view;
    }

    /**
     * Reset static caches used by pattern lookups.
     *
     * @return void
     */
    public static function reset_static_caches(): void {
        self::$allviewrecordcache = [];
        self::$namedviewcache = [];
        self::$namedviewobjectcache = [];
        self::$visibleviewnamecache = [];
        self::$allviewnamecache = [];
        self::$fieldcache = [];
    }

    /**
     * Search for patterns in text
     *
     * @param string $text Text to search in.
     * @param bool $checkvisibility Whether to check pattern visibility.
     * @return array
     */
    public function search($text, $checkvisibility = true): array {
        $found = [];
        // Fixed patterns.
        $patterns = array_keys($this->patterns($checkvisibility));
        foreach ($patterns as $pattern) {
            if (strpos($text, $pattern) !== false) {
                $found[] = $pattern;
            }
        }

        // Regexp patterns.
        if ($patterns = array_keys($this->regexp_patterns($checkvisibility))) {
            foreach ($patterns as $pattern) {
                if (preg_match_all("/$pattern/", $text, $matches)) {
                    foreach ($matches[0] as $match) {
                        $found[$match] = $match;
                    }
                }
            }
        }
        return $found;
    }

    /**
     * Returns tags menu to be rendered as dropdown
     *
     * @param bool $showall
     * @param bool $checkvisibility if true only views visible to user are considered
     * @param bool $forentrytemplate if true, excludes tags that are only meaningful in the
     *        view-level template (info, user preferences, general actions, paging)
     * @return array
     */
    final public function get_menu($showall = false, $checkvisibility = true, $forentrytemplate = false): array {
        $patternsmenu = [];
        $excludedtags = $forentrytemplate ? array_merge(
            array_keys($this->info_patterns()),
            array_keys($this->userpref_patterns()),
            array_keys($this->action_patterns()),
            array_keys($this->paging_patterns())
        ) : [];
        foreach ($this->patterns($checkvisibility) as $tag => $pattern) {
            if ($forentrytemplate && in_array($tag, $excludedtags)) {
                continue;
            }
            if ($showall || $pattern[self::PATTERN_SHOW_IN_MENU]) {
                // Which category.
                if (!empty($pattern[self::PATTERN_CATEGORY])) {
                    $cat = $pattern[self::PATTERN_CATEGORY];
                } else {
                    $cat = get_string('views', 'datalynx');
                }
                // Prepare array.
                if (!isset($patternsmenu[$cat])) {
                    $patternsmenu[$cat] = [$cat => []];
                }
                // Add tag.
                $patternsmenu[$cat][$cat][$tag] = $tag;
            }
        }
        return $patternsmenu;
    }

    /**
     * Get an array with the tags and the values to replace.
     *
     * @param array $tags array of tags with tagname as value and tagname or number as key
     * @param null $entry
     * @param array $options options like pluginfileurl, entriescount, entriesfiltercount, hidenewentry, baseurl;
     *        linkrenderer (callable) renders the links to views (see render_view_link()), and
     *        pagecontrols => false leaves out the controls that only work on the web page
     * @return array of strings key: tagname, value:the string that replaces the tag
     */
    public function get_replacements($tags = null, $entry = null, array $options = []): array {
        $view = $this->view;

        // Existing tag types.
        $info = array_keys($this->info_patterns()); // Number of entries.
        $ref = array_keys($this->ref_patterns()); // Viewrelated tags like ##viewurl## and ##filtersmenu##.
        $userpref = array_keys($this->userpref_patterns()); // Custom filter tags.
        $actions = array_keys($this->action_patterns()); // Action tags like ##addnewentry## and ##multiedit##.
        $paging = array_keys($this->paging_patterns()); // Paging tags.

        $options['filter'] = $view->get_filter();
        $options['baseurl'] = new moodle_url($view->get_navigationurl(), ['sesskey' => sesskey()]);

        // A client that shows the view outside its web page (the Moodle App) has its own controls
        // for these; on that page they would be forms and links that only work on the web.
        $pagecontrols = $options['pagecontrols'] ?? true;
        $webonly = $pagecontrols ? [] : array_merge(
            ['##viewsmenu##', '##filtersmenu##'],
            $userpref,
            array_diff($actions, ['##addnewentry##', '##addnewentries##']),
            $paging
        );

        $replacements = [];
        foreach ($tags as $tag) {
            if ($tag == '##entries##') {
                $replacements[$tag] = '##entries##';
            } else if (!$pagecontrols && strpos($tag, '##customfilter:') === 0) {
                // The client shows its own form for the custom filter at this place (app_links::parts()).
                $replacements[$tag] = $tag;
            } else if (in_array($tag, $webonly)) {
                $replacements[$tag] = '';
            } else {
                if (in_array($tag, $info)) {
                    $replacements[$tag] = $this->get_info_replacements($tag, $entry, $options);
                } else {
                    if (in_array($tag, $ref)) {
                        $replacements[$tag] = $this->get_ref_replacements($tag, $entry, $options);
                    } else {
                        if (in_array($tag, $userpref)) {
                            $replacements[$tag] = $this->get_userpref_replacements($tag, $options);
                        } else {
                            if (in_array($tag, $actions)) {
                                $replacements[$tag] = $this->get_action_replacements($tag, $entry, $options);
                            } else {
                                if (in_array($tag, $paging)) {
                                    $replacements[$tag] = $this->get_paging_replacements($options);
                                } else {
                                    if ($this->is_regexp_pattern($tag)) {
                                        $replacements[$tag] = $this->get_regexp_replacements($tag, $entry, $options);
                                    } else {
                                        $replacements[$tag] = '';
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }

        return $replacements;
    }

    /**
     * Get the values for tags that contain a viewname or a fieldname
     *
     * @param string $tag
     * @param mixed $entry
     * @param ?array $options
     * @return string
     */
    protected function get_regexp_replacements($tag, $entry = null, ?array $options = null): string {
        if (strpos($tag, '##pdfdownload:') === 0) {
            return $this->get_pdf_download($tag, $entry, $options ?? []);
        }
        $link = $this->get_view_link($tag, $entry, $options ?? []);
        if ($link !== null) {
            return $link ? $this->render_view_link($link, $options ?? []) : '';
        }

        $fields = $this->get_cached_fields();

        foreach ($fields as $id => $fieldname) {
            if (strpos($tag, "%%{$fieldname}:bulkedit%%") === 0) {
                return html_writer::checkbox("field_{$id}_bulkedit", 1, false, '');
            }
        }

        return '';
    }

    /**
     * Resolve ##pdfdownload:<view>[;<label>;<class>]##: a link that downloads the entry as the PDF
     * of a PDF view (mod_datalynx#332). Only for a PDF view the user can see; the PDF view applies its
     * own filter, so an entry it may not show yields no PDF. In the Moodle App (render option app)
     * the link is a pluginfile.php address, which the app downloads with its token (#334).
     *
     * @param string $tag
     * @param mixed $entry
     * @param array $options render options
     * @return string
     */
    protected function get_pdf_download(string $tag, $entry, array $options = []): string {
        if (empty($entry->id) || (int) $entry->id <= 0) {
            return '';
        }
        [$viewname, $label, $class] = array_pad(explode(';', substr($tag, strlen('##pdfdownload:'), -2)), 3, '');
        $viewid = array_search($viewname, $this->get_cached_visible_view_names(), true);
        if ($viewid === false || ($this->get_cached_all_view_records()[$viewid]->type ?? '') !== 'pdf') {
            return '';
        }
        // Only an entry the PDF view holds (its filter, e.g. submitted ones): otherwise the PDF is empty.
        $pdfview = $this->get_cached_named_view($viewname);
        if (!$pdfview || !$pdfview->get_filter()) {
            return '';
        }
        $filter = clone $pdfview->get_filter();
        $filter->eids = (int) $entry->id;
        $held = (new \mod_datalynx\local\datalynx_entries($this->view->get_dlx(), $filter))->get_entries();
        if (empty($held->entries)) {
            return '';
        }
        if (!empty($options['app'])) {
            // The app downloads files through pluginfile.php with its token (mod_datalynx#334).
            $url = moodle_url::make_pluginfile_url(
                $this->view->get_dlx()->context->id,
                'mod_datalynx',
                'pdfexport',
                $viewid,
                '/' . (int) $entry->id . '/',
                clean_filename($viewname) . '_' . (int) $entry->id . '.pdf'
            );
        } else {
            $url = new moodle_url('/mod/datalynx/view.php', ['d' => $this->view->get_dlx()->id(), 'view' => $viewid,
                'pdfexportentry' => (int) $entry->id, 'sesskey' => sesskey()]);
        }
        $label = $label !== '' ? format_string($label) : get_string('download');
        return html_writer::link($url, $label, ['class' => $class !== '' ? $class : 'btn btn-outline-secondary btn-sm']);
    }

    /**
     * Resolve a ##viewlink:...## or ##viewsesslink:...## tag.
     *
     * Every rule of a view link lives here, so the web and the Moodle App offer the same links:
     * which views the user can see, the ifeditable flag, adding only for users who may add, no
     * edit link to the view the entry is already edited in, and the entry tags in the query.
     *
     * @param string $tag
     * @param stdClass|null $entry the entry whose template holds the tag, if any
     * @param array $options render options, see get_replacements()
     * @return array|null null when the tag is no link to a view the user can see; an empty array
     *                    when the link is not offered here; else the link: viewid (the target
     *                    view), label (HTML), cssclass, query (parameters of the tag's URL query)
     *                    and url
     */
    public function get_view_link(string $tag, $entry = null, array $options = []): ?array {
        global $OUTPUT;

        $dlx = $this->view->get_dlx();
        foreach (array_keys($this->get_cached_named_views()) as $viewname) {
            $viewname = (string) $viewname;
            $viewlink = strpos($tag, "##viewlink:$viewname;");
            $sesslink = strpos($tag, "##viewsesslink:$viewname;");
            if ($viewlink !== 0 && $sesslink !== 0) {
                continue;
            }
            // Only the view the link points to is built.
            $view = $this->get_cached_named_view($viewname);
            // Already editing the entry in this view so do not show link for editing entry in the same view.
            $currentview = $dlx->get_current_view();
            if (
                $sesslink === 0 && $currentview && $currentview->user_is_editing() &&
                $viewname === $currentview->name() &&
                strpos($tag, 'editentries') !== false
            ) {
                return [];
            }
            // Strip leading and trailing ## delimiters.
            $tagdefinition = substr($tag, 2, -2);
            [, $linktext, $urlquery, $class, $flags] = array_pad(explode(';', $tagdefinition, 5), 5, '');
            // Opt-in: an edit link is only useful while the target view has something the user can still
            // change in this entry (e.g. no longer after final submission, unless fields stay editable).
            if (
                in_array(self::VIEW_LINK_FLAG_IFEDITABLE, array_map('trim', explode(',', $flags)), true)
                && !empty($entry->id) && $entry->id > 0
                && !$view->entry_has_editable_fields($entry)
            ) {
                return [];
            }
            // Pix icon for text.
            if (strpos($linktext, '_pixicon:') === 0) {
                [, $icon, $titletext] = explode(':', $linktext);
                $linktext = $OUTPUT->pix_icon($icon, $titletext);
            } else {
                // Apply content filters (e.g. multilang2) so filter tags such as
                // {mlang ...} can be used in the link text. The datalynx tag itself
                // was shielded from filtering while masked in set_view_tags(), so the
                // label reaches here unresolved and is localised at build time.
                $linktext = filter_manager::instance()->filter_text($linktext, $dlx->context);
            }
            // Replace pipes in urlquery with &.
            $urlquery = str_replace('|', '&', $urlquery);
            $urlquery = $this->resolve_nested_entry_tags($urlquery, $entry, $options);
            if ($sesslink === 0 && strpos($urlquery, 'new=1') !== false && !$dlx->user_can_add_new_entry()) {
                return [];
            }
            // Build a clean link to the target view. Only carry the identifying
            // parameters; the current page's filter/search/paging state must NOT
            // leak into the link. Any filter or extra parameters are supplied
            // explicitly through the tag's URL query when desired.
            $baseurl = $view->get_baseurl();
            $linkparams = ['d' => $baseurl->get_param('d'), 'view' => $baseurl->get_param('view')];
            if ($baseurl->get_param('currentgroup') !== null) {
                $linkparams['currentgroup'] = $baseurl->get_param('currentgroup');
            }
            // If it is a link with session (viewsesslink).
            if ($sesslink === 0) {
                $linkparams['sesskey'] = sesskey();
            }
            $linkurl = (new moodle_url($baseurl->out_omit_querystring(), $linkparams))->out(false);
            if ($urlquery !== '') {
                $linkurl .= "&$urlquery";
            }
            parse_str($urlquery, $query);

            return [
                'viewid' => (int) $view->id(),
                'label' => $linktext,
                'cssclass' => $class,
                'query' => $query,
                'url' => $linkurl,
            ];
        }

        return null;
    }

    /**
     * Render a resolved link to a view: an anchor, unless the render options name a link renderer
     * of their own (option linkrenderer, a callable taking the link and returning its HTML).
     *
     * @param array $link see get_view_link()
     * @param array $options render options
     * @return string
     */
    protected function render_view_link(array $link, array $options): string {
        if (isset($options['linkrenderer']) && is_callable($options['linkrenderer'])) {
            return (string) $options['linkrenderer']($link);
        }

        return html_writer::link($link['url'], $link['label'], ['class' => $link['cssclass']]);
    }

    /**
     * Resolve nested entry field tags inside a view-link URL query string.
     *
     * @param string $text
     * @param mixed $entry
     * @param array $options
     * @return string
     */
    protected function resolve_nested_entry_tags(string $text, $entry = null, array $options = []): string {
        if (!$entry || strpos($text, '##') === false) {
            return $text;
        }

        preg_match_all('/##[^#]+##/', $text, $matches);
        $tags = array_unique($matches[0] ?? []);
        if (!$tags) {
            return $text;
        }

        $replacements = [];
        foreach ($this->view->get_dlx()->get_fields() as $field) {
            $fieldtags = $field->renderer()->search($text);
            if (!$fieldtags) {
                continue;
            }

            $definitions = $field->get_definitions($fieldtags, $entry, $options);
            foreach ($definitions as $tag => $definition) {
                if (is_array($definition) && array_key_exists(1, $definition)) {
                    $replacements[$tag] = (string) $definition[1];
                } else if (is_scalar($definition)) {
                    $replacements[$tag] = (string) $definition;
                }
            }
        }

        if (!$replacements) {
            return $text;
        }

        return str_replace(array_keys($replacements), array_values($replacements), $text);
    }

    /**
     * Returns the values for number of total entries and number of entries displayed
     *
     * @param string $tag
     * @param mixed $entry
     * @param ?array $options
     * @return int|string
     */
    protected function get_info_replacements($tag, $entry = null, ?array $options = null): int|string {
        $replacement = '';

        switch ($tag) {
            case '##numentriestotal##':
                $replacement = empty($options['entriesfiltercount']) ? 0 : $options['entriesfiltercount'];
                break;
            case '##numentriesdisplayed##':
                $replacement = empty($options['entriescount']) ? 0 : $options['entriescount'];
                break;
        }
        return $replacement;
    }

    /**
     * Return the value of a tag that references a view (viewurl, etc.)
     *
     * @param string $tag
     * @param mixed $entry
     * @param ?array $options
     * @return string
     */
    protected function get_ref_replacements($tag, $entry = null, ?array $options = null): string {
        if ($tag == '##viewsmenu##') {
            return $this->print_views_menu($options, true);
        }

        if ($tag == '##filtersmenu##') {
            return $this->print_filters_menu($options, true);
        }

        // View url.
        if ($tag == '##viewurl##') {
            return $this->get_viewurl_replacement();
        }

        if (strpos($tag, '##viewurl:') === 0) {
            [, $viewname] = explode(':', trim($tag, '#'));
            return $this->get_viewurl_replacement($viewname);
        }

        // View content.
        if (strpos($tag, '##viewcontent:') === 0) {
            [, $viewname] = explode(':', trim($tag, '#'));
            return $this->get_viewcontent_replacement($viewname);
        }

        return '';
    }

    /**
     * Get the HTML code that replaces the user preferences tags like
     * ##quickperpage##
     *
     * @param string $tag
     * @param ?array $options
     * @return string
     */
    protected function get_userpref_replacements($tag, ?array $options = null): string {
        $view = $this->view;
        $filter = $view->get_filter();
        // Do not display quickperpage and similar tags in edit view.
        if ($view->user_is_editing()) {
            return '';
        }
        // A custom filter only narrows the view's filter, so it is offered also where the view
        // forces its filter (mod_datalynx#345). After an entry was updated only a continue button
        // is shown, so there is no form.
        if (strpos($tag, '##customfilter') === 0) {
            return $this->view->entriesprocessedsuccessfully ? '' : $this->print_custom_filter($tag, true);
        }
        if (!$view->is_forcing_filter() && (!$filter->id || $filter->customsearch || !empty($options['entriescount']))) {
            switch ($tag) {
                case '##quickperpage##':
                    return $this->print_quick_perpage(true);
            }
        }
        if ($tag == '##quicksearch##') {
            return $this->print_quick_search($filter, true);
        }
        return '';
    }

    /**
     * Get the HTML code that replaces action tags like ##edit##
     *
     * @param string $tag
     * @param mixed $entry
     * @param ?array $options
     * @return string
     */
    protected function get_action_replacements($tag, $entry = null, ?array $options = null): string {
        global $CFG, $OUTPUT;
        $replacement = '';

        $view = $this->view;
        $dlx = $view->get_dlx();
        $baseurl = new moodle_url($view->get_navigationurl());
        $baseurl->param('sesskey', sesskey());
        // When user is editing then do not render these tags.
        if ($view->user_is_editing()) {
            return $replacement;
        }

        $showentryactions = (!empty($options['showentryactions']) ||
                has_capability('mod/datalynx:manageentries', $dlx->context));
        // TODO MDL-000000: move to a view attribute so as to call only once.
        // Can this user add entries?
        switch ($tag) {
            case '##addnewentry##':
            case '##addnewentries##':
                if (!empty($options['hidenewentry']) || !($dlx->user_can_add_new_entry())) {
                    break;
                }

                // Remember the view the entry is added from so the cancel button can return here.
                $baseurl->param('sourceview', $view->id());

                // A client with a link renderer of its own adds one entry at a time.
                if ($tag == '##addnewentry##' || isset($options['linkrenderer'])) {
                    $targetviewid = (int) ($dlx->data->singleedit ?: $view->id());
                    $baseurl->param('view', $targetviewid);
                    $baseurl->param('new', 1);
                    $replacement = $this->render_view_link([
                        'viewid' => $targetviewid,
                        'label' => html_writer::tag('span', get_string('entryaddnew', 'datalynx')),
                        'cssclass' => 'addnewentry',
                        'query' => ['new' => 1, 'sourceview' => (int) $view->id()],
                        'url' => $baseurl->out(false),
                    ], $options ?? []);
                } else {
                    $range = range(1, 20);
                    $options = array_combine($range, $range);
                    $select = new single_select(
                        new moodle_url($baseurl),
                        'new',
                        $options,
                        null,
                        [0 => get_string('dots', 'datalynx')],
                        'newentries_jump'
                    );
                    $select->set_label(get_string('entryaddmultinew', 'datalynx') . '&nbsp;');
                    $replacement = $OUTPUT->render($select);
                }
                break;

            case '##multiduplicate##':
                $replacement = html_writer::empty_tag(
                    'input',
                    ['type' => 'button', 'name' => 'multiduplicate',
                                'value' => get_string('multiduplicate', 'datalynx'),
                                'data-datalynx-bulkgroup' => 'entry',
                                'data-datalynx-bulkaction' => 'duplicate',
                                'data-datalynx-bulkurl' => $baseurl->out(false),
                        ]
                );
                break;

            case '##multiduplicate:icon##':
                if ($showentryactions) {
                    $replacement = html_writer::tag(
                        'button',
                        $OUTPUT->pix_icon('t/copy', get_string('multiduplicate', 'datalynx')),
                        ['type' => 'button', 'name' => 'multiduplicate',
                                    'data-datalynx-bulkgroup' => 'entry',
                                    'data-datalynx-bulkaction' => 'duplicate',
                                    'data-datalynx-bulkurl' => $baseurl->out(false),
                            ]
                    );
                }
                break;

            case '##multiedit##':
                if ($showentryactions) {
                    // Remember the view the entries are edited from so the cancel button can return here.
                    $baseurl->param('sourceview', $view->id());
                    $replacement = html_writer::empty_tag(
                        'input',
                        ['type' => 'button', 'name' => 'multiedit',
                                    'value' => get_string('multiedit', 'datalynx'),
                                    'data-datalynx-bulkgroup' => 'entry',
                                    'data-datalynx-bulkaction' => 'editentries',
                                    'data-datalynx-bulkurl' => $baseurl->out(false),
                            ]
                    );
                }
                break;

            case '##multiedit:icon##':
                if ($showentryactions) {
                    // Remember the view the entries are edited from so the cancel button can return here.
                    $baseurl->param('sourceview', $view->id());
                    $replacement = html_writer::tag(
                        'button',
                        $OUTPUT->pix_icon('t/edit', get_string('multiedit', 'datalynx')),
                        ['type' => 'button', 'name' => 'multiedit',
                                    'data-datalynx-bulkgroup' => 'entry',
                                    'data-datalynx-bulkaction' => 'editentries',
                                    'data-datalynx-bulkurl' => $baseurl->out(false),
                            ]
                    );
                }
                break;

            case '##multidelete##':
                if ($showentryactions) {
                    $replacement = html_writer::empty_tag(
                        'input',
                        ['type' => 'button', 'name' => 'multidelete',
                                    'value' => get_string('multidelete', 'datalynx'),
                                    'data-datalynx-bulkgroup' => 'entry',
                                    'data-datalynx-bulkaction' => 'delete',
                                    'data-datalynx-bulkurl' => $baseurl->out(false),
                            ]
                    );
                }
                break;

            case '##multidelete:icon##':
                if ($showentryactions) {
                    $replacement = html_writer::tag(
                        'button',
                        $OUTPUT->pix_icon('t/delete', get_string('multidelete', 'datalynx')),
                        ['type' => 'button', 'name' => 'multidelete',
                                    'data-datalynx-bulkgroup' => 'entry',
                                    'data-datalynx-bulkaction' => 'delete',
                                    'data-datalynx-bulkurl' => $baseurl->out(false),
                            ]
                    );
                }
                break;

            case '##multiapprove##':
            case '##multiapprove:icon##':
                if ($dlx->user_can_approve_entries()) {
                    if ($tag == '##multiapprove##') {
                        $replacement = html_writer::empty_tag(
                            'input',
                            ['type' => 'button', 'name' => 'multiapprove',
                                        'value' => get_string('multiapprove', 'datalynx'),
                                        'data-datalynx-bulkgroup' => 'entry',
                                        'data-datalynx-bulkaction' => 'approve',
                                        'data-datalynx-bulkurl' => $baseurl->out(false),
                                ]
                        );
                    } else {
                        $replacement = html_writer::tag(
                            'button',
                            $OUTPUT->pix_icon(
                                'i/grade_correct',
                                get_string('multiapprove', 'datalynx')
                            ),
                            ['type' => 'button', 'name' => 'multiapprove',
                                        'title' => trim(get_string('multiapprove', 'datalynx')),
                                        'data-datalynx-bulkgroup' => 'entry',
                                        'data-datalynx-bulkaction' => 'approve',
                                        'data-datalynx-bulkurl' => $baseurl->out(false),
                                ]
                        );
                    }
                }
                break;

            case '##multiexport##':
                $buttonval = get_string('multiexport', 'datalynx');
                // Fall through.
            case '##multiexport:icon##':
                $buttonval = !isset($buttonval) ? $OUTPUT->pix_icon(
                    't/portfolioadd',
                    get_string('multiexport', 'datalynx')
                ) : $buttonval;

                if (!empty($CFG->enableportfolios)) {
                    if (!empty($format)) {
                        $baseurl->param('format', $format);
                    }
                    $replacement = html_writer::tag(
                        'button',
                        $buttonval,
                        ['type' => 'button', 'name' => 'multiexport',
                                    'data-datalynx-bulkgroup' => 'entry',
                                    'data-datalynx-bulkaction' => 'export',
                                    'data-datalynx-bulkurl' => $baseurl->out(false),
                            ]
                    );
                }
                break;

            case '##selectallnone##':
                $replacement = html_writer::checkbox(
                    null,
                    null,
                    false,
                    null,
                    ['data-datalynx-selectall' => 'entry',
                                'title' => get_string('multiselect', 'datalynx'),
                                'id' => 'datalynx-selectallnone',
                        ]
                );

                break;
        }

        return $replacement;
    }

    /**
     * Get HTML that replaces the tag ##pagingbar##
     *
     * @param ?array $options
     * @return string rendered paging bar
     */
    protected function get_paging_replacements(?array $options = null): string {
        global $OUTPUT;

        $view = $this->view;
        $filter = $view->get_filter();
        $baseurl = $view->get_navigationurl();

        $pagingbar = null;

        // Typical entry 'more' request. If not single view (1 per page) show nothing instead of paging bar.
        if (!empty($filter->eids) || $view->user_is_editing()) {
            return '';
            // Typical groupby, one group per page case. show paging bar as per number of groups.
        } else {
            if (isset($filter->pagenum)) {
                $pagingbar = new paging_bar(
                    $filter->pagenum,
                    $filter->page,
                    1,
                    $baseurl . '&amp;',
                    'page',
                    '',
                    true
                );
                // Standard paging bar case.
            } else {
                if (
                        !empty($filter->perpage) && !empty($options['entriescount']) &&
                        !empty($options['entriesfiltercount']) &&
                        $options['entriescount'] != $options['entriesfiltercount']
                ) {
                    $pagingbar = new paging_bar(
                        $options['entriesfiltercount'],
                        $filter->page,
                        $filter->perpage,
                        $baseurl,
                        'page'
                    );
                } else {
                    // No paging bar case at all:.
                    return '';
                }
            }
        }

        if ($pagingbar) {
            $replacement = $OUTPUT->render($pagingbar);
        } else {
            $replacement = "";
        }
        return $replacement;
    }

    /**
     * Convert array content fields to string
     *
     * @param array $contentfields
     * @return string
     */
    protected function contentfield_convert_array_to_string($contentfields): string {

        $contentfieldstr = "";
        foreach ($contentfields as $key => $val) {
            if (!is_array($val)) {
                $contentfieldstr .= "&contentfields[" . $key . "]=" . $val;
            }
        }
        return $contentfieldstr;
    }

    /**
     * If viewname is not specified, return the URL of the current view
     * else return the URL of the $viewname
     *
     * @param ?string $viewname
     * @return string base URL of the view, empty string if view does not exist
     */
    protected function get_viewurl_replacement(?string $viewname = null): string {
        $view = $this->view;

        // Return this view's url.
        if ($viewname === null) {
            return $view->get_baseurl()->out(false);
        }

        $targetview = $this->get_cached_named_view($viewname);
        if ($targetview) {
            return $targetview->get_baseurl()->out(false);
        }
        return '';
    }

    /**
     * return HTML of the content of a given view $viewname
     *
     * @param ?string $viewname
     * @return string
     */
    protected function get_viewcontent_replacement(?string $viewname = null): string {
        $targetview = $viewname === null ? null : $this->get_cached_named_view($viewname);

        if ($targetview) {
            // Cannot display current view or else infinite loop.
            if ($targetview->id() == $this->view->id()) {
                return '';
            }

            $targetview->set_content();
            return $targetview->display(['tohtml' => true]);
        }
        return '';
    }

    /**
     * Get all tags in a single array
     *
     * @param boolean $checkvisibility if true only views visible to user are considered
     * @return array of tags/patterns
     */
    protected function patterns($checkvisibility = true): array {
        $patterns = array_merge(
            $this->info_patterns(),
            $this->ref_patterns($checkvisibility),
            $this->userpref_patterns(),
            $this->action_patterns(),
            $this->paging_patterns(),
            $this->viewlink_patterns($checkvisibility),
            $this->bulkedit_patterns()
        );
        return $patterns;
    }

    /**
     * Get tags for total number of entries and entries per page
     * and the localised "entries" string
     *
     * @return array of arrays
     */
    protected function info_patterns(): array {
        $cat = get_string('entries', 'datalynx');
        $patterns = ['##numentriestotal##' => [true, $cat],
                '##numentriesdisplayed##' => [true, $cat]];
        return $patterns;
    }

    /**
     * Get view references with localised string
     * Only views visible to current user are used
     *
     * @param boolean $checkvisibility true if only views visible to the user should be considered
     * @return array associative array sith pattern string as value and key
     */
    protected function ref_patterns($checkvisibility = true): array {
        $cat = get_string('reference', 'datalynx');
        $patterns = ['##viewurl##' => [true, $cat],
                '##viewsmenu##' => [true, $cat],
                '##filtersmenu##' => [true, $cat]];

        $views = $checkvisibility ? $this->get_cached_visible_view_names() : $this->get_cached_all_view_names();

        if ($views) {
            foreach ($views as $viewname) {
                $patterns["##viewurl:$viewname##"] = [false];
                $patterns["##viewcontent:$viewname##"] = [false];
            }
        }
        return $patterns;
    }

    /**
     * Get filter and search tags with localised string
     *
     * @return array multidimensional
     */
    protected function userpref_patterns(): array {
        $cat = get_string('userpref', 'datalynx');
        $patterns = ['##quicksearch##' => [true, $cat],
                '##quickperpage##' => [true, $cat]];
        $dataid = $this->view->view->dataid;
        $rs = array_filter(
            \mod_datalynx\local\definition_cache::get_records((int) $dataid, 'customfilters'),
            fn($customfilter) => (int) $customfilter->visible === 1
        );
        \core_collator::asort_objects_by_property($rs, 'name');
        foreach ($rs as $customfilter) {
            $patterns['##customfilter:' . $customfilter->name . '##'] = [true, $cat];
        }
        return $patterns;
    }

    /**
     * Get actions tags with localised string
     *
     * @return array multidimensional
     */
    protected function action_patterns(): array {
        $cat = get_string('generalactions', 'datalynx');
        $patterns = ['##addnewentry##' => [true, $cat], '##addnewentries##' => [true, $cat],
                '##selectallnone##' => [true, $cat], '##multiduplicate##' => [true, $cat],
                '##multiduplicate:icon##' => [true, $cat], '##multiedit##' => [true, $cat],
                '##multiedit:icon##' => [true, $cat], '##multidelete##' => [true, $cat],
                '##multidelete:icon##' => [true, $cat], '##multiapprove##' => [true, $cat],
                '##multiapprove:icon##' => [true, $cat], '##multiexport##' => [true, $cat],
                '##multiexport:icon##' => [true, $cat], '##multiimport##' => [true, $cat],
                '##multiimporty:icon##' => [true, $cat]];
        return $patterns;
    }

    /**
     * Get pagingbar tag
     *
     * @return array multidimensional
     */
    protected function paging_patterns(): array {
        $cat = get_string('pagingbar', 'datalynx');
        $patterns = ['##pagingbar##' => [true, $cat]];
        return $patterns;
    }

    /**
     * Get viewlink and viewsesslink stub menu patterns for each visible view.
     *
     * Each pattern is a concrete (non-regex) stub that can be selected from the dropdown
     * and inserted into the view template. The JS patterndialogue then handles them
     * as view-link tags (matched by VIEW_LINK_TAG_RE).
     *
     * @param bool $checkvisibility true if only views visible to the user should be considered
     * @return array multidimensional with pattern as key and array with showinmenu and category as value
     */
    protected function viewlink_patterns($checkvisibility = true): array {
        $dlx = $this->view->get_dlx();

        $views = [];
        $patterns = [];
        if ($checkvisibility) {
            $views = $dlx->get_views_menu();
        } else {
            $viewobjects = $dlx->get_all_views();
            if (!empty($viewobjects)) {
                foreach ($viewobjects as $viewid => $view) {
                    if ($dlx->is_internal_view_type($view->type)) {
                        continue;
                    }
                    $views[$viewid] = $view->name;
                }
            }
        }

        if ($views) {
            $cat = get_string('reference', 'datalynx');
            foreach ($views as $viewname) {
                $patterns["##viewlink:$viewname;;;##"] = [true, $cat];
                $patterns["##viewsesslink:$viewname;;;##"] = [true, $cat];
            }
        }

        return $patterns;
    }

    /**
     * viewlink and viewsesslink tags with localised string
     *
     * @param boolean $checkvisibility true if only views visible to the user should be considered
     * @return array multidimensional with pattern as key and array with showinmenu and category as value
     */
    protected function regexp_patterns($checkvisibility = true): array {
        $views = $checkvisibility ? $this->get_cached_visible_view_names() : $this->get_cached_all_view_names();
        $patterns = [];
        // Get list of views.
        if ($views) {
            // View link.
            $cat = get_string('reference', 'datalynx');
            foreach ($views as $viewname) {
                $viewname = preg_quote($viewname, '/');
                $patterns["##viewlink:$viewname;[^;]*;[^;]*;[a-z\d\-_\s]*(?:;[a-z,]*)?##"] = [true, $cat];
                $patterns["##viewsesslink:$viewname;[^;]*;[^;]*;[a-z\d\-_\s]*(?:;[a-z,]*)?##"] = [true, $cat];
                // Download one entry as the PDF of a PDF view (mod_datalynx#332).
                $patterns["##pdfdownload:$viewname(?:;[^;#]*;[^;#]*)?##"] = [true, $cat];
            }
        }

        return $patterns;
    }

    /**
     * Get bulkedit fieldname specific bulkedit tags with localised string
     *
     * @return array multitype:multitype:boolean string
     */
    protected function bulkedit_patterns(): array {
        $dlx = $this->view->get_dlx();

        $patterns = [];

        $fieldnames = $dlx->get_fieldnames();
        $cat = get_string('reference', 'datalynx');
        foreach ($fieldnames as $fieldname) {
            $fieldname = preg_quote($fieldname, '/');
            $patterns["%%{$fieldname}:bulkedit%%"] = [true, $cat];
        }
        return $patterns;
    }



    /**
     * Find out if pattern contains a viewname or fieldname
     *
     * @param string $pattern
     * @return boolean true if $pattern is a viewname or fieldame
     */
    public function is_regexp_pattern($pattern): bool {
        $views = $this->get_cached_visible_view_names();

        if ($views) {
            foreach ($views as $viewname) {
                if (strpos($pattern, "##viewlink:$viewname;") === 0) {
                    return true;
                }
                if (strpos($pattern, "##viewsesslink:$viewname;") === 0) {
                    return true;
                }
                if (strpos($pattern, "##pdfdownload:$viewname") === 0) {
                    return true;
                }
            }
        }

        $fields = $this->get_cached_fields();

        foreach ($fields as $fieldname) {
            if (strpos($pattern, "%%{$fieldname}:bulkedit%%") === 0) {
                return true;
            }
        }
        return false;
    }

    /**
     * Cache key for data shared within the current Datalynx object.
     *
     * @return string
     */
    protected function get_cache_context_key(): string {
        $dlx = $this->view->get_dlx();

        return spl_object_id($dlx) . ':' . $dlx->id();
    }

    /**
     * Cache key for data that depends on the current user.
     *
     * @return string
     */
    protected function get_user_cache_context_key(): string {
        global $USER;

        return $this->get_cache_context_key() . ':' . ($USER->id ?? 0);
    }

    /**
     * Get cached view records for the current Datalynx object.
     *
     * @return array<int, \stdClass>
     */
    protected function get_cached_all_view_records(): array {
        $cachekey = $this->get_cache_context_key();
        if (!array_key_exists($cachekey, self::$allviewrecordcache)) {
            self::$allviewrecordcache[$cachekey] = $this->view->get_dlx()->get_all_views();
        }

        return self::$allviewrecordcache[$cachekey];
    }

    /**
     * Get the records of the views visible to the user keyed by view name.
     *
     * Only records: building a view object is expensive, so view links build just the view they
     * point to, see get_cached_named_view().
     *
     * @return array<string, \stdClass>
     */
    protected function get_cached_named_views(): array {
        $cachekey = $this->get_user_cache_context_key();
        if (!array_key_exists($cachekey, self::$namedviewcache)) {
            self::$namedviewcache[$cachekey] = [];
            foreach ($this->view->get_dlx()->get_view_records() as $view) {
                self::$namedviewcache[$cachekey][$view->name] = $view;
            }
        }

        return self::$namedviewcache[$cachekey];
    }

    /**
     * Get the object of a view visible to the user by its name, built on first use.
     *
     * @param string $viewname
     * @return base|null null if the user cannot see a view of that name
     */
    protected function get_cached_named_view(string $viewname): ?base {
        $records = $this->get_cached_named_views();
        if (!isset($records[$viewname])) {
            return null;
        }
        $cachekey = $this->get_user_cache_context_key();
        if (!isset(self::$namedviewobjectcache[$cachekey][$viewname])) {
            $record = $records[$viewname];
            self::$namedviewobjectcache[$cachekey][$viewname] = $this->view->get_dlx()->get_view($record->type, $record);
        }
        return self::$namedviewobjectcache[$cachekey][$viewname];
    }

    /**
     * Get cached visible view names.
     *
     * @return array<int, string>
     */
    protected function get_cached_visible_view_names(): array {
        $cachekey = $this->get_user_cache_context_key();
        if (!array_key_exists($cachekey, self::$visibleviewnamecache)) {
            self::$visibleviewnamecache[$cachekey] = $this->view->get_dlx()->get_views_menu();
        }

        return self::$visibleviewnamecache[$cachekey];
    }

    /**
     * Get cached view names without visibility filtering.
     *
     * @return array<int, string>
     */
    protected function get_cached_all_view_names(): array {
        $cachekey = $this->get_cache_context_key();
        if (!array_key_exists($cachekey, self::$allviewnamecache)) {
            self::$allviewnamecache[$cachekey] = [];
            foreach ($this->get_cached_all_view_records() as $viewid => $view) {
                self::$allviewnamecache[$cachekey][$viewid] = $view->name;
            }
        }

        return self::$allviewnamecache[$cachekey];
    }

    /**
     * Get cached Datalynx fields for nested tag resolution and bulk-edit patterns.
     *
     * @return array
     */
    protected function get_cached_fields(): array {
        $cachekey = $this->get_cache_context_key();
        if (!array_key_exists($cachekey, self::$fieldcache)) {
            self::$fieldcache[$cachekey] = $this->view->get_dlx()->get_fields(null, true);
        }

        return self::$fieldcache[$cachekey];
    }

    /**
     * Echo or return views menu HTML (Dropdown of available views for the user)
     *
     * @param ?array $options
     * @param bool $return
     * @return string|null
     */
    protected function print_views_menu(?array $options = null, $return = false): ?string {
        global $OUTPUT;
        $view = $this->view;
        $dlx = $view->get_dlx();
        $baseurl = $view->get_baseurl();
        $viewjump = '';
        $menuviews = $dlx->get_views_menu();

        if (!empty($menuviews) && (count($menuviews) > 1)) {
            // Display the view form jump list.
            $baseurl = $baseurl->out_omit_querystring();
            $baseurlparams = ['d' => $dlx->id(), 'sesskey' => sesskey()];
            $viewselect = new single_select(
                new moodle_url($baseurl, $baseurlparams),
                'view',
                $menuviews,
                $view->id(),
                ['' => 'choosedots'],
                'viewbrowse_jump'
            );
            $viewselect->set_label(get_string('viewcurrent', 'datalynx') . '&nbsp;');
            $viewjump = $OUTPUT->render($viewselect);
        }

        if ($return) {
            return $viewjump;
        } else {
            echo $viewjump;
            return null;
        }
    }

    /**
     * Echo or return filter menu HTML (Dropdown of available filters for the user)
     *
     * @param ?array $options
     * @param bool $return
     * @return string|null
     */
    protected function print_filters_menu(?array $options = null, $return = false): ?string {
        global $OUTPUT;

        $view = $this->view;

        // If in edit view filters should never be displayed.
        if ($view->user_is_editing()) {
            return '';
        }

        $dlx = $view->get_dlx();
        $filter = $view->get_filter();
        $baseurl = $view->get_baseurl();

        $filterjump = '';

        if (!$view->is_forcing_filter() && ($filter->id || !empty($options['entriescount']))) {
            $menufilters = $view->get_filter_menu();

            $baseurl = $baseurl->out_omit_querystring();
            $baseurlparams = ['d' => $dlx->id(), 'sesskey' => sesskey(), 'view' => $view->id()];

            // Display the filter form jump list.
            $filterselect = new single_select(
                new moodle_url($baseurl, $baseurlparams),
                'filter',
                $menufilters,
                $filter->id,
                ['' => 'choosedots'],
                'filterbrowse_jump'
            );
            $filterselect->set_label(get_string('filtercurrent', 'datalynx') . '&nbsp;');
            $filterjump = $OUTPUT->render($filterselect);
        }

        if ($return) {
            return $filterjump;
        } else {
            echo $filterjump;
            return null;
        }
    }

    /**
     * Echo or return quicksearch HTML (input field for text to search for)
     *
     * @param ?mixed $options
     * @param bool $return
     * @return string|null
     */
    protected function print_quick_search($options, $return = false): ?string {
        $view = $this->view;
        $dlx = $view->get_dlx();
        $filter = $view->get_filter();
        $baseurl = $view->get_baseurl();

        $baseurl = $baseurl->out_omit_querystring();
        $baseurlparams = ['d' => $dlx->id(), 'sesskey' => sesskey(), 'view' => $view->id(),
                'filter' => $filter->id];
        $searchvalue = $filter->search;
        // Display the quick search form.
        $label = html_writer::label(get_string('search'), "usersearch");
        $inputfield = html_writer::empty_tag(
            'input',
            ['type' => 'text', 'name' => 'usersearch', 'id' => 'usersearch', 'value' => $searchvalue, 'size' => 20]
        );

        $button = '';

        $formparams = '';
        foreach ($baseurlparams as $var => $val) {
            $formparams .= html_writer::empty_tag(
                'input',
                ['type' => 'hidden', 'name' => $var, 'value' => $val]
            );
        }

        $attributes = ['method' => 'post', 'action' => new moodle_url($baseurl)];

        $qsform = html_writer::tag('form', "$formparams&nbsp;$label&nbsp;$inputfield&nbsp;$button", $attributes);

        // And finally one more wrapper with class.
        $quicksearchjump = html_writer::tag('div', $qsform, ['class' => 'singleselect']);

        if ($return) {
            return $quicksearchjump;
        } else {
            echo $quicksearchjump;
            return null;
        }
    }

    /**
     * Echo or return the HTML for entries per page dropdown menu
     *
     * @param bool $return
     * @return string|null
     */
    protected function print_quick_perpage($return = false): ?string {
        global $OUTPUT;

        $view = $this->view;
        $dlx = $view->get_dlx();
        $filter = $view->get_filter();
        $baseurl = $view->get_baseurl();

        $baseurl = $baseurl->out_omit_querystring();
        $baseurlparams = ['d' => $dlx->id(), 'sesskey' => sesskey(), 'view' => $view->id(),
                'filter' => ($filter->id > 0 ? $filter->id : 0)];

        $perpagevalue = $filter->perpage ?: 0;

        $perpage = [1 => 1, 2 => 2, 3 => 3, 4 => 4, 5 => 5, 6 => 6, 7 => 7, 8 => 8, 9 => 9,
                10 => 10, 15 => 15, 20 => 20, 30 => 30, 40 => 40, 50 => 50, 100 => 100, 200 => 200,
                300 => 300, 400 => 400, 500 => 500, 1000 => 1000];

        // Display the view form jump list.
        $select = new single_select(
            new moodle_url($baseurl, $baseurlparams),
            'uperpage',
            $perpage,
            $perpagevalue,
            ['' => 'choosedots'],
            'perpage_jump'
        );
        $select->set_label(get_string('filterperpage', 'datalynx') . '&nbsp;');
        $perpagejump = $OUTPUT->render($select);

        if ($return) {
            return $perpagejump;
        } else {
            echo $perpagejump;
            return null;
        }
    }

    /**
     * Get custom filter and print it
     *
     * @param string $tag Custom filter tag string.
     * @param bool $return Whether to return HTML instead of printing.
     * @return string|null
     */
    protected function print_custom_filter($tag, $return = false): ?string {
        global $DB, $OUTPUT;

        $view = $this->view;
        $filter = $view->get_filter();
        $dlx = $view->get_dlx();
        $customfiltername = str_replace('##', '', str_replace('##customfilter:', '', $tag));
        $where = ['name' => $customfiltername, 'dataid' => $dlx->id()];
        $customfilter = \mod_datalynx\local\definition_cache::get_record_by_name($dlx->id(), 'customfilters', $customfiltername)
            ?? $DB->get_record('datalynx_customfilters', $where);
        $fm = $dlx->get_filter_manager();
        $filterform = $fm->get_customfilter_frontend_form($filter, $view, $customfilter);

        $templateform = $filterform->export_for_template();
        $html = $OUTPUT->render_from_template('mod_datalynx/customfilter', $templateform);

        if ($return) {
            return $html;
        } else {
            echo $html;
            return null;
        }
    }
}
