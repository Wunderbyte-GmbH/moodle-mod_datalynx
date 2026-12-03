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
 * @package datalynxview_pdf
 * @subpackage pdf
 * @copyright 2013 onwards edulabs.org and associated programmers
 * @copyright based on the work by 2012 Itamar Tzadok
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace datalynxview_pdf;

use html_table;
use html_table_cell;
use html_table_row;
use html_writer;
use mod_datalynx\local\datalynx_tcpdf;
use mod_datalynx\local\serialized;
use mod_datalynx\local\view\base;
use moodle_url;
use stdClass;

/**
 * PDF view class
 *
 * @package datalynxview_pdf
 */
class view extends base {
    /**
     * Export all entries
     */
    const EXPORT_ALL = 'all';

    /**
     * Export current page
     */
    const EXPORT_PAGE = 'page';

    /**
     * Export single entry
     */
    const EXPORT_ENTRY = 'entry';

    /**
     * Page break html
     */
    const PAGE_BREAK = '<div class="pdfpagebreak"></div>';

    /**
     * @var string View type
     */
    protected string $type = 'pdf';

    /**
     * @var array List of editors
     */
    protected array $editors = ['section', 'param2', 'param3', 'param4',
    ];

    /**
     * @var array List of view editors
     */
    protected array $vieweditors = ['section', 'param3', 'param4',
    ];

    /**
     * @var ?stdClass PDF settings
     */
    protected $settings = null;

    /**
     * @var ?array Temporary files
     */
    protected $tmpfiles = null;

    /**
     * Get permission options for PDF
     *
     * @return array
     */
    public static function get_permission_options(): array {
        return ['print' => get_string('permprint', 'datalynxview_pdf'),
                'modify' => get_string('permmodify', 'datalynxview_pdf'),
                'copy' => get_string('permcopy', 'datalynxview_pdf'),
                'fill-forms' => get_string('permfill-forms', 'datalynxview_pdf'),
                'extract' => get_string('permextract', 'datalynxview_pdf'),
                'assemble' => get_string('permassemble', 'datalynxview_pdf'),
                'print-high' => get_string('permprint-high', 'datalynxview_pdf')];
    }

    /**
     * The stored PDF settings (param1), base64 encoded or, from older versions, plain serialized.
     *
     * Settings whose string lengths no longer match their content (a charset conversion of the
     * plain serialized form) are repaired. Settings that cannot be read fall back to the defaults
     * with a debugging message; saving the view settings form stores them anew.
     *
     * @param string $param1
     * @return stdClass
     */
    protected function decode_settings(string $param1): stdClass {
        $serialized = base64_decode($param1, true);
        if ($serialized === false) {
            $serialized = $param1;
        }
        $settings = serialized::decode($serialized);
        if (!is_object($settings)) {
            $settings = serialized::decode(self::repair_string_lengths($serialized));
        }
        if (!is_object($settings)) {
            $url = new moodle_url('/mod/datalynx/view/view_edit.php', ['d' => $this->dlx->id(), 'vedit' => $this->id()]);
            debugging("The settings of the PDF view '{$this->name()}' cannot be read; the defaults apply. " .
                "Save the view settings again: $url", DEBUG_DEVELOPER);
            return new stdClass();
        }
        return $settings;
    }

    /**
     * Recount the declared lengths of the strings in a serialized value.
     *
     * A string ends where its closing quote is followed by the next serialized token, so content
     * that itself holds such a sequence cannot be repaired this way.
     *
     * @param string $serialized
     * @return string
     */
    protected static function repair_string_lengths(string $serialized): string {
        $nexttoken = '(?=s:\d+:"|i:-?\d+;|b:[01];|d:[-0-9.E+INFAN]+;|N;|O:\d+:"|a:\d+:\{|\})';
        return preg_replace_callback(
            '/s:\d+:"(.*?)";' . $nexttoken . '/s',
            fn(array $match): string => 's:' . strlen($match[1]) . ':"' . $match[1] . '";',
            $serialized
        ) ?? $serialized;
    }

    /**
     * Constructor
     *
     * @param int $dlx Datalynx instance id
     * @param int $view View id
     * @param bool $filteroptions
     */
    public function __construct($dlx = 0, $view = 0, $filteroptions = true) {
        parent::__construct($dlx, $view, $filteroptions);

        $settings = !empty($this->view->param1) ? $this->decode_settings($this->view->param1) : new stdClass();

        $this->settings = (object) [
                'docname' => !empty($settings->docname) ? $settings->docname : '',
                'orientation' => !empty($settings->orientation) ? $settings->orientation : '',
                'unit' => !empty($settings->unit) ? $settings->unit : 'mm',
                'format' => !empty($settings->format) ? $settings->format : 'LETTER',
                'destination' => !empty($settings->destination) ? $settings->destination : 'I',
                'pdfframefirstpageonly' => !empty($settings->pdfframefirstpageonly) ?
                        $settings->pdfframefirstpageonly : 0,
                'transparency' => !empty($settings->transparency) ? $settings->transparency : 0.5,
                'pagebreak' => !empty($settings->pagebreak) ? $settings->pagebreak : 'auto',
                'toc' => (object) [
                        'page' => !empty($settings->toc->page) ? $settings->toc->page : '',
                        'name' => !empty($settings->toc->name) ? $settings->toc->name : '',
                        'title' => !empty($settings->toc->title) ? $settings->toc->title : '',
                        'template' => !empty($settings->toc->template) ? preg_replace(
                            '/[\r\n]+/',
                            '',
                            $settings->toc->template
                        ) : '',
                ],
                'header' => (object) [
                        'enabled' => !empty($settings->header->enabled) ? $settings->header->enabled : false,
                        'margintop' => !empty($settings->header->margintop) ? $settings->header->margintop : 0,
                        'marginleft' => !empty($settings->header->marginleft) ? $settings->header->marginleft : 10,
                ],
                'footer' => (object) [
                        'text' => !empty($this->view->eparam4) ? $this->view->eparam4 : '',
                        'enabled' => !empty($settings->footer->enabled) ? $settings->footer->enabled : false,
                        'margin' => !empty($settings->footer->margin) ? $settings->footer->margin : 10,
                ],
                'margins' => (object) [
                        'left' => !empty($settings->margins->left) ? $settings->margins->left : 15,
                        'top' => !empty($settings->margins->top) ? $settings->margins->top : 27,
                        'right' => !empty($settings->margins->right) ? $settings->margins->right : -1,
                        'keep' => !empty($settings->margins->keep) ? $settings->margins->keep : false,
                ],
                'protection' => (object) [
                        'permissions' => !empty($settings->protection->permissions) ?
                                $settings->protection->permissions : [],
                        'user_pass' => !empty($settings->protection->user_pass) ?
                                $settings->protection->user_pass : '',
                        'owner_pass' => !empty($settings->protection->owner_pass) ?
                                $settings->protection->owner_pass : null,
                        'mode' => !empty($settings->protection->mode) ? $settings->protection->mode : null,
                ],
                'signature' => (object) [
                        'password' => !empty($settings->signature->password) ? $settings->signature->password : '',
                        'type' => !empty($settings->signature->type) ? $settings->signature->type : 1,
                        'info' => [
                         'Name' => !empty($settings->signature->info->Name) ? $settings->signature->info->Name : '',
                         'Location' => !empty($settings->signature->info->Location) ?
                                 $settings->signature->info->Location : '',
                         'Reason' => !empty($settings->signature->info->Reason) ? $settings->signature->info->Reason : '',
                     'ContactInfo' => !empty($settings->signature->info->ContactInfo) ?
                             $settings->signature->info->ContactInfo : '',
                        ],
                ]];
    }

    /**
     * process any view specific actions
     */
    public function process_data(): void {
        // Process pdf export request.
        if (optional_param('pdfexportall', 0, PARAM_INT)) {
            $this->process_export(self::EXPORT_ALL);
        } else {
            if (optional_param('pdfexportpage', 0, PARAM_INT)) {
                $this->process_export(self::EXPORT_PAGE);
            } else {
                if ($exportentry = optional_param('pdfexportentry', 0, PARAM_INT)) {
                    $this->process_export($exportentry);
                }
            }
        }

        // Do standard view processing.
        parent::process_data();
    }

    /**
     * Process PDF export: send the PDF as the view's settings say (shown or downloaded).
     *
     * @param string|int $export Export type or entry ID
     */
    public function process_export($export = self::EXPORT_PAGE): void {
        $built = $this->build_pdf($export);
        if ($built === null) {
            return;
        }
        [$documentname, $pdf] = $built;
        $pdf->Output($documentname, self::output_destination($this->settings->destination ?? null));
        $this->remove_tmpfiles();

        exit();
    }

    /**
     * The TCPDF destination of an export: shown in the browser or downloaded.
     *
     * The export only ever sends the PDF to the browser. Destinations that save a file on the
     * server (F, FI, FD) or return the content (S, E) are never used, also not when older
     * settings hold them.
     *
     * @param string|null $setting the destination stored in the view settings
     * @return string 'D' (download) or 'I' (inline)
     */
    public static function output_destination(?string $setting): string {
        return $setting === 'D' ? 'D' : 'I';
    }

    /**
     * The PDF of one entry the view holds, as a file: for the Moodle App, which downloads it
     * through pluginfile.php (mod_datalynx#334).
     *
     * @param int $entryid
     * @return array|null [file name, PDF content], null when the view does not hold the entry
     */
    public function get_entry_pdf(int $entryid): ?array {
        $built = $this->build_pdf($entryid);
        if ($built === null) {
            return null;
        }
        [$documentname, $pdf] = $built;
        $content = $pdf->Output($documentname, 'S');
        $this->remove_tmpfiles();

        return [$documentname, $content];
    }

    /**
     * Remove the temporary files the PDF was built with.
     */
    protected function remove_tmpfiles(): void {
        foreach ($this->tmpfiles ?: [] as $filepath) {
            if (is_file($filepath)) {
                unlink($filepath);
            }
        }
        $this->tmpfiles = [];
    }

    /**
     * Build the PDF of the view's entries.
     *
     * @param string|int $export Export type or entry ID
     * @return array|null [document name, the PDF], null without entries
     */
    protected function build_pdf($export = self::EXPORT_PAGE): ?array {
        $settings = $this->settings;
        $this->tmpfiles = [];

        // Generate the pdf.
        $pdf = new datalynx_tcpdf($settings);

        // Set margins.
        $pdf->SetMargins(
            $settings->margins->left,
            $settings->margins->top,
            $settings->margins->right
        );

        // Set header.
        if (!empty($settings->header->enabled)) {
            $pdf->setHeaderMargin($settings->header->margintop);
            $this->set_header($pdf);
        } else {
            $pdf->setPrintHeader(false);
        }
        // Set footer.
        if (!empty($settings->footer->enabled)) {
            $pdf->setFooterMargin($settings->footer->margin);
        } else {
            $pdf->setPrintFooter(false);
        }

        // Protection.
        $protection = $settings->protection;
        $pdf->SetProtection(
            $protection->permissions,
            $protection->user_pass,
            $protection->owner_pass,
            $protection->mode
        );

        // Paging.
        if ($settings->pagebreak == 'none') {
            $pdf->SetAutoPageBreak(false, 0);
        }

        // Set the content.
        if ($export == self::EXPORT_ALL) {
            $this->filter->perpage = 0;
        } else {
            if ($export != self::EXPORT_PAGE) {
                if ($export) {
                    // Specific entry requested.
                    $this->filter->eids = $export;
                }
            }
        }

        $this->set_content();

        // Exit if no entries.
        if (!$this->entries->entries()) {
            return null;
        }

        if ($settings->pagebreak == 'entry') {
            $content = [];
            $totalcontent = $this->display(
                ['export' => true, 'tohtml' => true, 'controls' => false, 'entryactions' => false]
            );
            $totalcontent = preg_replace(
                '/\<\/div\>\<div class\=\"entry\"\>/',
                '<></div><div class="entry">',
                $totalcontent
            );
            $newcontent = explode('<>', $totalcontent);
            foreach ($newcontent as $page) {
                if ($page) {
                    $content[] = $page;
                }
            }
        } else {
            $content = explode(
                self::PAGE_BREAK,
                $this->display(
                    ['export' => true, 'tohtml' => true, 'controls' => false, 'entryactions' => false]
                )
            );
        }

        $pagecount = 0;
        foreach ($content as $pagecontent) {
            $docroot = $_SERVER['DOCUMENT_ROOT'];
            unset($_SERVER['DOCUMENT_ROOT']);
            $pdf->AddPage();
            $_SERVER['DOCUMENT_ROOT'] = $docroot;

            // Set page bookmarks.
            $pagecontent = $this->set_page_bookmarks($pdf, $pagecontent);

            // Set frame.
            if ($pagecount < 1 && $this->settings->pdfframefirstpageonly) {
                $this->set_frame($pdf);
            }
            if (!$this->settings->pdfframefirstpageonly) {
                $this->set_frame($pdf);
            }

            // Set watermark.
            $this->set_watermark($pdf);

            $pagecontent = $this->process_content_images($pagecontent);
            $this->write_html($pdf, $pagecontent);
            $pagecount++;
        }

        // Merge attached pdfs.
        $pagecount = $this->mergepdfs($pdf, $pagecount);

        // Set TOC.
        if (!empty($settings->toc->page)) {
            $pdf->addTOCPage();
            if (!empty($settings->toc->title)) {
                $pdf->writeHTML($settings->toc->title);
            }

            if (empty($settings->toc->template)) {
                $pdf->addTOC($settings->toc->page, '', '.', $settings->toc->name);
            } else {
                $templates = explode("\n", $settings->toc->template);
                $total = count($templates);
                for ($i = 0; $i < $total; $i++) {
                    $templates["F$i"] = $templates[$i];
                }
                $pdf->addHTMLTOC($settings->toc->page, $settings->toc->name, $templates);
            }
            $pdf->endTOCPage();
        }

        // Set document signature.
        $this->set_signature($pdf);

        // The name comes from the view settings only, never from the request.
        $documentname = $this->get_documentname($settings->docname);

        return [$documentname, $pdf];
    }

    /**
     * Get PDF settings
     *
     * @return stdClass
     */
    public function get_pdf_settings(): stdClass {
        return $this->settings;
    }

    /**
     * Overridden to process pdf specific area files
     *
     * @param stdClass $data Form data to process.
     * @return stdClass
     */
    public function from_form($data): stdClass {
        $data = parent::from_form($data);

        // Save pdf specific template files.
        $contextid = $this->dlx->context->id;
        $imageoptions = ['subdirs' => 0, 'maxbytes' => -1, 'maxfiles' => 1,
                'accepted_types' => ['image']];
        $certoptions = ['subdirs' => 0, 'maxbytes' => -1, 'maxfiles' => 1,
                'accepted_types' => ['.crt']];

        // Pdf frame.
        if (isset($data->pdfframe)) {
            file_save_draft_area_files(
                $data->pdfframe,
                $contextid,
                'mod_datalynx',
                'view_pdfframe',
                $this->id(),
                $imageoptions
            );
        }

        // Pdf watermark.
        if (isset($data->pdfwmark)) {
            file_save_draft_area_files(
                $data->pdfwmark,
                $contextid,
                'mod_datalynx',
                'view_pdfwmark',
                $this->id(),
                $imageoptions
            );
        }

        // Pdf cert.
        if (isset($data->pdfcert)) {
            file_save_draft_area_files(
                $data->pdfcert,
                $contextid,
                'mod_datalynx',
                'view_pdfcert',
                $this->id(),
                $certoptions
            );
        }

        return $data;
    }

    /**
     * Overridden to process pdf specific area files
     *
     * @param ?stdClass $data Optional existing data object.
     * @return stdClass
     */
    public function to_form($data = null): stdClass {
        $data = parent::to_form($data);

        // Save pdf specific template files.
        $contextid = $this->dlx->context->id;
        $imageoptions = ['subdirs' => 0, 'maxbytes' => -1, 'maxfiles' => 1,
                'accepted_types' => ['image']];
        $certoptions = ['subdirs' => 0, 'maxbytes' => -1, 'maxfiles' => 1,
                'accepted_types' => ['.crt']];

        // Pdf frame.
        $draftitemid = file_get_submitted_draft_itemid('pdfframe');
        file_prepare_draft_area(
            $draftitemid,
            $contextid,
            'mod_datalynx',
            'view_pdfframe',
            $this->id(),
            $imageoptions
        );
        $data->pdfframe = $draftitemid;

        // Pdf watermark.
        $draftitemid = file_get_submitted_draft_itemid('pdfwmark');
        file_prepare_draft_area(
            $draftitemid,
            $contextid,
            'mod_datalynx',
            'view_pdfwmark',
            $this->id(),
            $imageoptions
        );
        $data->pdfwmark = $draftitemid;

        // Pdf certification.
        $draftitemid = file_get_submitted_draft_itemid('pdfcert');
        file_prepare_draft_area(
            $draftitemid,
            $contextid,
            'mod_datalynx',
            'view_cert',
            $this->id(),
            $certoptions
        );
        $data->pdfcert = $draftitemid;

        return $data;
    }

    /**
     * Override parent to remove pdf bookmark tags
     *
     * @param array $options Display options.
     * @return string
     */
    public function display(array $options = []): string {
        // For export just return the parent.
        if (!empty($options['export'])) {
            return parent::display($options);
        }

        $tohtml = $options['tohtml'] ?? false;
        $inlinefieldview = !empty($options['fieldview']);
        $browsemode = !$inlinefieldview && !$this->user_is_editing() && !optional_param('new', 0, PARAM_INT) &&
            !$this->entriesprocessedsuccessfully;
        $output = parent::display(array_merge($options, [
            'tohtml' => true,
            'entriesplaceholder' => $browsemode
                ? $this->render_view_browser_region('mod-datalynx-pdf-entries', 'pdf-view-browser')
                : null,
        ]));
        $output = $this->cleanup_bookmark_patterns_for_browser($output);

        if ($browsemode) {
            $this->initialise_view_browser('pdf-view-browser', 'mod_datalynx_get_pdf_view_data', 'mod_datalynx/pdf_view_browser');
        }

        if ($tohtml) {
            return $output;
        }

        echo $output;

        return '';
    }

    /**
     * Render one browse entry using the current PDF entry template.
     *
     * @param stdClass $entry
     * @param bool $manage
     * @return string
     */
    public function render_browse_entry_html(stdClass $entry, bool $manage): string {
        $elements = $this->entry_definition($this->get_entry_tag_replacements($entry, [
            'edit' => false,
            'manage' => $manage,
        ]));
        $html = $this->render_browse_elements_to_html($elements);
        $html = $this->process_calculations($html);

        return $this->cleanup_bookmark_patterns_for_browser($html);
    }

    /**
     * Remove bookmark markers from browse HTML output.
     *
     * @param string $html
     * @return string
     */
    public function cleanup_bookmark_patterns_for_browser(string $html): string {
        return preg_replace("%#@PDF-G?BM:\d+:[^@#]*@?#%", '', $html);
    }

    /**
     * Flatten rendered browse elements to HTML.
     *
     * @param array $elements
     * @return string
     */
    protected function render_browse_elements_to_html(array $elements): string {
        $html = '';

        foreach ($elements as $element) {
            if (is_array($element) && ($element[0] ?? null) === 'html') {
                $html .= $element[1] ?? '';
            }
        }

        return $html;
    }

    /**
     * Returns a fieldset of view options
     */
    public function generate_default_view(): void {
        // Get all the fields.
        $fields = $this->dlx->get_fields();
        if (!$fields) {
            return; // You shouldn't get that far if there are no user fields.
        }

        // Remove fields that are used in fieldgroup.
        $fields = parent::remove_duplicates($fields);

        // Set views and filters menus and quick search.
        $this->view->esection = $this->get_default_esection_html('pdf', '##addnewentry##     ##export:all##');

        // Set content.
        $table = new html_table();
        $table->attributes['cellpadding'] = '2';

        // Fields.
        foreach ($fields as $field) {
            if (is_numeric($field->field->id) && $field->field->id > 0) {
                $name = new html_table_cell($field->name() . ':');
                $name->style = 'text-align:right;';
                $content = new html_table_cell("[[{$field->name()}]]");
                $row = new html_table_row();
                $row->cells = [$name, $content];
                $table->data[] = $row;
            }
        }
        // Actions.
        $row = new html_table_row();
        $actions = new html_table_cell('##edit##  ##delete##');
        $actions->colspan = 2;
        $row->cells = [$actions];
        $table->data[] = $row;
        // Construct the table.
        $entrydefault = html_writer::table($table);
        $this->view->eparam2 = html_writer::tag('div', $entrydefault, ['class' => 'entry']);
    }

    /**
     * Apply entry group layout
     *
     * @param array $entriesset
     * @param string $name
     * @return array
     */
    protected function apply_entry_group_layout($entriesset, $name = ''): array {
        global $OUTPUT;

        $elements = [];

        // Flatten the set to a list of elements.
        foreach ($entriesset as $entrydefinitions) {
            $elements = array_merge($elements, $entrydefinitions);
        }

        // Add group heading.
        $name = ($name == 'newentry') ? get_string('entrynew', 'datalynx') : $name;
        if ($name) {
            array_unshift($elements, ['html', $OUTPUT->heading($name, 3, 'main')]);
        }

        // Wrap with entriesview.
        array_unshift($elements, ['html', html_writer::start_tag('div', ['class' => 'entriesview'])]);
        array_push($elements, ['html', html_writer::end_tag('div')]);

        return $elements;
    }

    /**
     * New entry definition
     *
     * @param int $entryid
     * @return array
     */
    protected function new_entry_definition($entryid = -1): array {
        $elements = [];

        // Get patterns definitions.
        $fields = $this->dlx->get_fields();
        $tags = [];
        $patterndefinitions = [];
        $entry = new stdClass();
        foreach ($this->tags['field'] as $fieldid => $patterns) {
            $field = $fields[$fieldid];
            $entry->id = $entryid;
            $options = ['edit' => true, 'manage' => true];
            if ($fielddefinitions = $field->get_definitions($patterns, $entry, $options)) {
                $patterndefinitions = array_merge($patterndefinitions, $fielddefinitions);
            }
            $tags = array_merge($tags, $patterns);
        }

        // Split the entry template to tags and html.
        $parts = $this->split_template_by_tags($tags, $this->get_prepared_entry_template());

        foreach ($parts as $part) {
            if (in_array($part, $tags)) {
                if (isset($patterndefinitions[$part]) && $def = $patterndefinitions[$part]) {
                    $elements[] = $def;
                }
            } else {
                $elements[] = ['html', $part];
            }
        }

        return $elements;
    }

    /**
     * Set page bookmarks
     *
     * @param datalynx_tcpdf $pdf
     * @param string $pagecontent
     * @return string
     */
    protected function set_page_bookmarks($pdf, $pagecontent): string {
        $settings = $this->settings;
        static $bookmarkgroup = '';

        // Find all patterns ##PDFBM:d:any text##.
        if (preg_match_all("%#@PDF-[G]*BM:\d+:[^@#]*@?#%", $pagecontent, $matches)) {
            if (!empty($settings->toc->page)) {
                // Get the array of templates.
                $templates = explode("\n", $settings->toc->template);

                // Add a bookmark for each pattern.
                foreach ($matches[0] as $bookmark) {
                    $bookmark = trim($bookmark, '#@');
                    [$bmtype, $bmlevel, $bmtext] = explode(':', $bookmark, 3);

                    // Must have a template for the TOC level.
                    if (empty($templates[$bmlevel])) {
                        continue;
                    }

                    // Add a group bookmark only if new.
                    if ($bmtype == 'PDF-GBM') {
                        if ($bmtext != $bookmarkgroup) {
                            $pdf->Bookmark($bmtext, $bmlevel);
                            $bookmarkgroup = $bmtext;
                        }
                    } else {
                        $pdf->Bookmark($bmtext, $bmlevel);
                    }
                }
            }
            // Remove patterns from page content.
            $pagecontent = str_replace($matches[0], '', $pagecontent);
        }
        return $pagecontent;
    }

    /**
     * Set frame
     *
     * @param datalynx_tcpdf $pdf
     */
    protected function set_frame($pdf): void {
        // Add to pdf frame image if any.
        $fs = get_file_storage();
        if (
            $frame = $fs->get_area_files(
                $this->dlx->context->id,
                'mod_datalynx',
                'view_pdfframe',
                $this->id(),
                '',
                false
            )
        ) {
            $frame = reset($frame);

            $tmpdir = make_temp_directory('');
            $filename = $frame->get_filename();
            $filepath = $tmpdir . "files/$filename";
            if ($frame->copy_content_to($filepath)) {
                $pdf->Image(
                    $filepath,
                    '', // Variable $x = ''.
                    '', // Variable $y = ''.
                    0, // Variable $w = 0.
                    0, // Variable $h = 0.
                    '', // Variable $type = ''.
                    '', // Variable $link = ''.
                    '', // Variable $align = ''.
                    false, // Variable $resize = false.
                    300, // Variable $dpi = 300.
                    '', // Variable $palign = ''.
                    false, // Variable $ismask = false.
                    false, // Variable $imgmask = false.
                    0, // Variable $border = 0.
                    false, // Variable $fitbox = false.
                    false, // Variable $hidden = false.
                    true
                );
            }
            unlink($filepath);
        }
    }

    /**
     * Set watermark
     *
     * @param datalynx_tcpdf $pdf
     */
    protected function set_watermark($pdf): void {
        // Add to pdf watermark image if any.
        $fs = get_file_storage();
        if (
            $wmark = $fs->get_area_files(
                $this->dlx->context->id,
                'mod_datalynx',
                'view_pdfwmark',
                $this->id(),
                '',
                false
            )
        ) {
            $wmark = reset($wmark);

            $tmpdir = make_temp_directory('');
            $filename = $wmark->get_filename();
            $filepath = $tmpdir . "files/$filename";
            if ($wmark->copy_content_to($filepath)) {
                [$wmarkwidth, $wmarkheight, ] = array_values($wmark->get_imageinfo());
                // TODO MDL-000000 25.4 in Inch (assuming unit in mm) and 72 dpi by default when image dims not. Specified.
                $wmarkwidthmm = $wmarkwidth * 25.4 / 72;
                $wmarkheightmm = $wmarkheight * 25.4 / 72;
                $pagedim = $pdf->getPageDimensions();
                $centerx = ($pagedim['wk'] - $wmarkwidthmm) / 2;
                $centery = ($pagedim['hk'] - $wmarkheightmm) / 2;

                $pdf->SetAlpha($this->settings->transparency);
                $pdf->Image(
                    $filepath,
                    $centerx, // Horizontal center position.
                    $centery
                );
                $pdf->SetAlpha(1);
            }
            unlink($filepath);
        }
    }

    /**
     * Set signature
     *
     * @param datalynx_tcpdf $pdf
     */
    protected function set_signature($pdf): void {
        $fs = get_file_storage();
        if (
            $cert = $fs->get_area_files(
                $this->dlx->context->id,
                'mod_datalynx',
                'view_pdfcert',
                $this->id(),
                '',
                false
            )
        ) {
            $cert = reset($cert);

            $tmpdir = make_temp_directory('');
            $filename = $cert->get_filename();
            $filepath = $tmpdir . "files/$filename";
            if ($cert->copy_content_to($filepath)) {
                $signsettings = $this->settings->signature;
                if ($signsettings->password != '') {
                    $pdf->setSignature(
                        "file://$filepath",
                        "file://$filepath",
                        $signsettings->password,
                        '',
                        $signsettings->type,
                        $signsettings->info
                    );
                }
            }
            $this->tmpfiles[] = $filepath;
        }
    }

    /**
     * Set header
     *
     * @param datalynx_tcpdf $pdf
     */
    protected function set_header($pdf): void {
        if (empty($this->view->eparam3)) {
            return;
        }

        // Rewrite plugin file urls.
        $content = file_rewrite_pluginfile_urls(
            $this->view->eparam3,
            'pluginfile.php',
            $this->dlx->context->id,
            'mod_datalynx',
            "viewparam3",
            $this->id()
        );

        $content = $this->process_content_images($content);
        // Add the Datalynx css to content.
        if ($this->dlx->data->css) {
            $style = html_writer::tag('style', $this->dlx->data->css, ['type' => 'text/css']);
            $content = $style . $content;
        }

        $pdf->SetHeaderData('', 0, '', $content);
    }

    /**
     * Set footer
     *
     * @param datalynx_tcpdf $pdf
     */
    protected function set_footer($pdf): void {
        if (empty($this->view->eparam4)) {
            return;
        }

        // Rewrite plugin file urls.
        $content = file_rewrite_pluginfile_urls(
            $this->view->eparam4,
            'pluginfile.php',
            $this->dlx->context->id,
            'mod_datalynx',
            "viewparam4",
            $this->id()
        );

        $content = $this->process_content_images($content);
        $pdf->SetFooterData('', 0, '', $content);
    }

    /**
     * Process content images
     *
     * @param string $content
     * @return string
     */
    protected function process_content_images($content): string {
        global $CFG;

        $replacements = [];
        $tmpdir = make_temp_directory('files');

        // Does not support theme images (until we find a way to process them).

        // Process pluginfile images.
        $imagetypes = get_string('imagetypes', 'datalynxview_pdf');
        // One URL per match: the path stops at a quote, space, tag end, query or fragment.
        $pattern = '%' . preg_quote($CFG->wwwroot, '%') . '/pluginfile\.php(/[^"\'\s<>?#]+\.(?:' . $imagetypes . '))%i';
        if (preg_match_all($pattern, $content, $matches)) {
            $replacements = [];

            $fs = get_file_storage();
            foreach ($matches[1] as $imagepath) {
                // Only images of this activity and user pictures; a link to any other stored file
                // (another course, a private file) must not end up in the PDF.
                if (!self::is_embeddable_image_path(urldecode($imagepath), (int) $this->dlx->context->id)) {
                    continue;
                }
                // Moodle does not replace spaces prior to creating a hashvalue for the file.
                if (!$file = $fs->get_file_by_hash(sha1(urldecode($imagepath)))) {
                    continue;
                }
                $filename = $file->get_filename();
                $filepath = "$tmpdir/$filename";
                if ($file->copy_content_to($filepath)) {
                    $replacements["$CFG->wwwroot/pluginfile.php$imagepath"] = $filepath;
                    $this->tmpfiles[] = $filepath;
                }
            }
        }
        // Replace content.
        if ($replacements) {
            $content = str_replace(array_keys($replacements), $replacements, $content);
        }
        return self::strip_external_resources($content, array_values($replacements));
    }

    /**
     * Whether a pluginfile path (/contextid/component/filearea/...) may be embedded into the PDF.
     *
     * @param string $path the path after pluginfile.php, URL-decoded
     * @param int $contextid the context of the activity
     * @return bool
     */
    public static function is_embeddable_image_path(string $path, int $contextid): bool {
        $parts = explode('/', ltrim($path, '/'));
        if (count($parts) < 3 || !ctype_digit($parts[0])) {
            return false;
        }
        if ((int) $parts[0] === $contextid && $parts[1] === 'mod_datalynx') {
            return true;
        }
        // User pictures, as on every page that shows the author.
        return $parts[1] === 'user' && $parts[2] === 'icon';
    }

    /**
     * Remove what TCPDF would load from elsewhere: images whose source is not one of the files
     * copied for the PDF (TCPDF reads local paths and fetches URLs on the server) and stylesheet
     * links.
     *
     * @param string $content HTML
     * @param string[] $allowed image sources copied for this PDF
     * @return string
     */
    public static function strip_external_resources(string $content, array $allowed): string {
        $content = preg_replace('/<link\b[^>]*>/i', '', $content);
        return preg_replace_callback('/<img\b[^>]*>/i', function (array $m) use ($allowed): string {
            if (!preg_match('/\ssrc\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $m[0], $src)) {
                return '';
            }
            $value = html_entity_decode($src[1] . ($src[2] ?? '') . ($src[3] ?? ''), ENT_QUOTES);
            return in_array($value, $allowed, true) ? $m[0] : '';
        }, $content);
    }

    /**
     * Write HTML content
     *
     * @param datalynx_tcpdf $pdf
     * @param string $content
     */
    protected function write_html($pdf, $content): void {

        // Add the Datalynx css to content.
        if ($this->dlx->data->css) {
            $style = html_writer::tag('style', $this->dlx->data->css, ['type' => 'text/css']);
            $content = $style . $content;
        }
        $root = $_SERVER['DOCUMENT_ROOT'];
        unset($_SERVER['DOCUMENT_ROOT']);
        $pdf->writeHTML($content);
        $_SERVER['DOCUMENT_ROOT'] = $root;
    }

    /**
     * Get document name
     *
     * @param string $namepattern
     * @return string
     */
    protected function get_documentname($namepattern): string {
        $namepattern = !empty($namepattern) ? $namepattern : '';
        $foundtags = [];
        $replacements = [];
        if (count($this->entries->entries()) == 1 && $fields = $this->dlx->get_fields()) {
            $entries = $this->entries->entries();
            $entry = reset($entries);
            foreach ($fields as $field) {
                $addtags = $field->renderer()->search($namepattern);
                // The definitions of this field's tags (the tags found so far would leave every name unresolved).
                $additional = $addtags ? $field->get_definitions($addtags, $entry, []) : [];
                if ($addtags && $additional) {
                    $foundtags = array_merge($foundtags, $addtags);
                    $replacements += $additional;
                }
            }
        }
        $foundtags = array_merge($foundtags, $this->patternclass()->search($namepattern));
        $replacements += $this->patternclass()->get_replacements($foundtags);
        foreach ($foundtags as $foundtag) {
            $namepattern = str_replace($foundtag, $replacements[$foundtag][1], $namepattern);
        }
        $namepattern = clean_param($namepattern, PARAM_FILE);
        return "$namepattern.pdf";
    }

    /**
     * Whether one of the field's tags in this view shows the field to the user for an entry.
     *
     * @param object|null $field
     * @param array $tags
     * @param stdClass $entry
     * @return bool
     */
    protected function field_shown_for_entry(?object $field, array $tags, stdClass $entry): bool {
        if (!$field) {
            return false;
        }
        foreach ($tags as $tag) {
            try {
                [$options] = $field->renderer()->resolve_render_options((string) $tag, $entry);
            } catch (\Throwable $e) {
                continue;
            }
            if (!empty($options['visible'])) {
                return true;
            }
        }
        return false;
    }

    /**
     * Merges all pdfs that were uploaded by users in the field class file.
     * Current code assumes we want to attach all files linked to this context.
     *
     * @param datalynx_tcpdf $pdf The PDF object to merge into.
     * @param int $pagecount Current page count.
     * @return int Updated page count.
     */
    protected function mergepdfs($pdf, $pagecount): int {
        global $CFG;

        // Check what fields are file class.
        $filefieldids = [];
        foreach ($this->get_view_fields() as $fieldid => $fieldinview) {
            if ($fieldinview->type == 'file') {
                $filefieldids[] = $fieldid;
            }
        }
        // Stop here if no file fields in this view.
        if (!$filefieldids) {
            return $pagecount;
        }

        // Create a list of files we need to merge to the export pdf.
        $filestomerge = [];
        $fields = $this->dlx->get_fields();
        $viewtags = $this->get__patterns('field');
        foreach ($this->entries->get_entries()->entries as $entry) {
            foreach ($filefieldids as $fieldid) {
                if (!isset($entry->{'c' . $fieldid . '_content'})) {
                    continue;
                }
                // Only attachments the view shows the user for this entry.
                if (!$this->field_shown_for_entry($fields[$fieldid] ?? null, (array) ($viewtags[$fieldid] ?? []), $entry)) {
                    continue;
                }
                if ($entry->{'c' . $fieldid . '_content'} != 1) {
                    continue;
                }
                // If content == 1 and id is set add to merging files.
                $filestomerge[] = $entry->{'c' . $fieldid . '_id'};
            }
        }
        // Stop here if nothing to merge.
        if (!$filestomerge) {
            return $pagecount;
        }

        $contextid = $this->dlx->context->id;
        $fs = get_file_storage();
        $files = $fs->get_area_files($contextid, 'mod_datalynx', 'content');
        foreach ($files as $file) {
            if ($file->is_directory()) {
                continue;
            }
            if ($file->get_mimetype() != 'application/pdf') {
                continue;
            }
            if (!in_array($file->get_itemid(), $filestomerge)) {
                continue;
            }

            // We have to copy every file to the temp moodle fs to use it.
            $tmpdir = make_temp_directory('files');
            $filename = $file->get_filename();
            $filepath = "$tmpdir/$filename";
            if ($file->copy_content_to($filepath)) {
                $this->tmpfiles[] = $filepath;

                // Try if this pdf files version is <= 1.4 to work with pdftk.
                try {
                    $importpagecount = $pdf->setSourceFile($filepath);
                } catch (\Exception $e) {
                    // PDF was not valid - try running it through ghostscript to clean it up.
                    $gsexec = \escapeshellarg($CFG->pathtogs);
                    $shellfilepath = \escapeshellarg($filepath);
                    $arguments = " -sDEVICE=pdfwrite -dCompatibilityLevel=1.4 -dBATCH -dNOPAUSE -q";
                    putenv("LD_LIBRARY_PATH"); // Set env variable for ghostscript.
                    shell_exec("$gsexec $arguments -sOutputFile=$shellfilepath.14 $shellfilepath");
                    shell_exec("mv $filepath.14 $filepath");

                    // Try once more, if not just skip this file.
                    try {
                        $importpagecount = $pdf->setSourceFile($filepath);
                    } catch (\Exception $e) {
                        continue;
                    }
                }

                for ($pagenumber = 1; $pagenumber <= $importpagecount; $pagenumber++) {
                    $importtemplate = $pdf->ImportPage($pagenumber);
                    $pdf->AddPage();
                    $pdf->useTemplate($importtemplate);
                }
                $pagecount = $pagecount + $importpagecount;
            }
        }
        return $pagecount;
    }
}
