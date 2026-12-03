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
 * @package datalynxfield_comment
 * @subpackage _comment
 * @copyright 2013 onwards edulabs.org and associated programmers
 * @copyright based on the work  by 2011 Itamar Tzadok
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace datalynxfield_comment;

use comment;
use html_writer;
use mod_datalynx\local\field\datalynxfield_renderer;
use stdClass;
use moodle_url;

/**
 * Renderer for the internal comment field patterns.
 *
 * @package mod_datalynx
 * @subpackage _comment
 * @copyright 2013 onwards edulabs.org and associated programmers
 * @copyright based on the work  by 2011 Itamar Tzadok
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class renderer extends datalynxfield_renderer {
    /**
     * Returns tag replacement pairs for the comment field patterns.
     *
     * @param ?array  $tags    The list of tag patterns to replace.
     * @param ?object $entry   The current entry object.
     * @param ?array  $options Rendering options.
     * @return array
     */
    public function replacements(?array $tags = null, $entry = null, ?array $options = null): array {
        global $CFG;

        $replacements = array_fill_keys($tags, '');
        $dlxid = $this->field->dlx()->id();

        if ($entry->id > 0 && !empty($CFG->usecomments)) {
            // A client without the web page (the Moodle App, render option pagecontrols => false)
            // cannot run the comment widget; it shows the number of comments instead.
            $webpage = $options['pagecontrols'] ?? true;
            foreach ($tags as $tag) {
                $stripped = trim($tag, '@');

                if (!$webpage && ($stripped === '##comments##' || strpos($stripped, '##comments:') === 0)) {
                    $count = $this->display_browse($entry, ['count' => true]);
                    $replacements[$tag] = ['html', \html_writer::span(
                        get_string('commentscount', 'moodle', $count),
                        'datalynx-comments-count'
                    )];
                    continue;
                }

                if ($stripped === '##comments##') {
                    $str = $this->display_browse($entry);
                    $replacements[$tag] = ['html', $str];
                    continue;
                }

                if (strpos($stripped, '##comments:') === 0) {
                    $suffix = substr($stripped, strlen('##comments:'), -2);
                } else {
                    continue;
                }

                // Check if format exists.
                $format = \mod_datalynx\local\field_format\manager::get_format_by_name($dlxid, $suffix);
                if ($format && $format->get_fieldtype() === 'comment') {
                    $displayfield = $format->get_name();
                } else {
                    $displayfield = $suffix;
                }

                switch ($displayfield) {
                    case 'count':
                        $str = $this->display_browse($entry, ['count' => true]);
                        break;
                    case 'inline':
                        $str = $this->display_browse($entry, ['notoggle' => true, 'autostart' => true]);
                        break;
                    case 'add':
                        $str = $this->display_browse($entry);
                        break;
                    default:
                        $str = '';
                }
                $replacements[$tag] = ['html', $str];
            }
        }

        return $replacements;
    }

    // phpcs:disable moodle.PHP.ForbiddenGlobalUse.BadGlobal
    /**
     * Renders the comment widget HTML for browse mode.
     *
     * @param object $entry   The current entry.
     * @param array  $options Optional display options (e.g. count, notoggle, autostart).
     * @return int|string
     */
    public function display_browse($entry, $options = []): int|string {
        global $CFG, $PAGE;

        $dlx = $this->field->dlx();
        $str = '';

        require_once("$CFG->dirroot/comment/lib.php");
        // The view loaded this entry for the user; the comment API validates it again on output.
        if (!empty($entry->id) && $entry->id > 0) {
            \mod_datalynx\local\datalynx_entries::remember_visible_entry($dlx, (int) $entry->id);
        }
        $cmt = new stdClass();
        $cmt->context = $dlx->context;
        $cmt->courseid = $dlx->course->id;
        $cmt->cm = $dlx->cm;
        $cmt->itemid = $entry->id;
        $cmt->component = 'mod_datalynx';
        $cmt->area = !empty($options['area']) ? $options['area'] : 'entry';
        $cmt->showcount = isset($options['showcount']) ? $options['showcount'] : true;
        if (!$PAGE->has_set_url()) {
            $PAGE->set_url(new moodle_url('/mod/datalynx/view.php', ['id' => $dlx->cm->id]));
        }

        if (!empty($options['count'])) {
            $comment = new comment($cmt);
            $str = $comment->count();
        } else {
            foreach ($options as $key => $val) {
                $cmt->$key = $val;
            }
            $comment = new comment($cmt);
            $str = $comment->output(true);
            global $PAGE; // phpcs:ignore moodle.PHP.ForbiddenGlobalUse.BadGlobal
            // phpcs:ignore moodle.PHP.ForbiddenGlobalUse.BadGlobal
            $PAGE->requires->js_call_amd('mod_datalynx/comments', 'init');
            $str = $this->wrap_comment_widget($comment, $cmt, $str);
        }

        return $str;
    }
    // phpcs:enable moodle.PHP.ForbiddenGlobalUse.BadGlobal

    /**
     * Wrap the rendered comment widget with the metadata needed for AJAX re-initialisation.
     *
     * @param comment $comment Comment helper instance.
     * @param stdClass $options Comment options used to build the widget.
     * @param string $content Rendered widget HTML.
     * @return string
     */
    protected function wrap_comment_widget(comment $comment, stdClass $options, string $content): string {
        return html_writer::tag('div', $content, [
            'class' => 'datalynx-comment-widget',
            'data-comment-client-id' => $comment->get_cid(),
            'data-comment-area' => $options->area,
            'data-comment-itemid' => $options->itemid,
            'data-comment-courseid' => $options->courseid,
            'data-comment-contextid' => $options->context->id,
            'data-comment-component' => $options->component,
            'data-comment-notoggle' => !empty($options->notoggle) ? '1' : '0',
            'data-comment-autostart' => !empty($options->autostart) ? '1' : '0',
        ]);
    }

    /**
     * Array of patterns this field supports
     *
     * @return array
     */
    protected function patterns(): array {
        $cat = get_string('comments', 'datalynx');
        $patterns = [];

        $formats = \mod_datalynx\local\field_format\manager::get_formats_for_instance(
            $this->field->dlx()->id(),
            'comment'
        );
        if (empty($formats)) {
            $patterns['##comments##'] = [true, $cat];
            $patterns['##comments:count##'] = [true, $cat];
            $patterns['##comments:inline##'] = [true, $cat];
            $patterns['##comments:add##'] = [false];
            return $patterns;
        }

        $patterns['##comments##'] = [true, $cat];
        foreach ($formats as $format) {
            $patterns["##comments:{$format->get_name()}##"] = [true, $cat];
        }

        return $patterns;
    }
}
