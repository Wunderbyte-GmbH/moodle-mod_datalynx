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
 * @copyright based on the work by 2012 Itamar Tzadok
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace datalynxfield_comment;

use mod_datalynx\local\field\datalynxfield_no_content;
use stdClass;

/**
 * Comment field class for datalynx.
 *
 * @package mod_datalynx
 */
class field extends datalynxfield_no_content {
    /**
     * No input: nothing to enter.
     *
     * @param array $options
     * @return array
     */
    public function get_input_contract(array $options = []): array {
        return [];
    }

    /** @var string Field type. */
    public $type = 'comment';

    /** @var string Comment constant. */
    const _COMMENT = 'comment';

    /**
     * Check if internal.
     *
     * @return bool
     */
    public static function is_internal(): bool {
        return true;
    }

    /**
     * Get field objects.
     *
     * @param int $dataid
     * @return array
     */
    public static function get_field_objects($dataid): array {
        $fieldobjects = [];

        $fieldobjects[self::_COMMENT] = (object) ['id' => self::_COMMENT, 'dataid' => $dataid,
                'type' => 'comment', 'name' => get_string('comments', 'datalynx'), 'description' => '',
                'internalname' => 'comments'];

        return $fieldobjects;
    }

    /**
     * TODO: use join?
     */
    public function get_sort_sql(): string {
        return '';
    }

    /**
     * Get permissions for comments.
     *
     * @param stdClass $params
     * @return array
     */
    public function permissions($params): array {
        global $USER;

        $context = $this->dlx->context;
        if (has_capability('mod/datalynx:managecomments', $context)) {
            return ['post' => true, 'view' => true];
        }
        if (
            ($params->commentarea == 'activity' && $params->itemid == $USER->id) ||
                ($params->commentarea == 'entry')
        ) {
            // Posting needs the comment capability; which entries are reachable is checked in validation().
            return ['post' => has_capability('mod/datalynx:comment', $context), 'view' => true];
        }
        return ['post' => false, 'view' => false];
    }

    /**
     * Validate comment parameters.
     *
     * @param stdClass $params
     */
    public function validation($params): bool {
        global $DB, $USER;

        // Validate context.
        if (empty($params->context) || $params->context->id != $this->dlx->context->id) {
            throw new \comment_exception('invalidcontext');
        }

        // Validate course.
        if ($params->courseid != $this->dlx->course->id) {
            throw new \comment_exception('invalidcourseid');
        }

        // Validate cm.
        if ($params->cm->id != $this->dlx->cm->id) {
            throw new \comment_exception('invalidcoursemodule');
        }

        // Validate comment area.
        if ($params->commentarea != 'entry' && $params->commentarea != 'activity') {
            throw new \comment_exception('invalidcommentarea');
        }

        // Entry comments belong to an entry of this instance.
        if ($params->commentarea == 'entry') {
            $entrydataid = $DB->get_field('datalynx_entries', 'dataid', ['id' => $params->itemid]);
            if (!$entrydataid || (int) $entrydataid !== (int) $this->dlx->id()) {
                throw new \comment_exception('invalidcommentitemid');
            }
        }

        // Validation for non-comment-managers.
        if (!has_capability('mod/datalynx:managecomments', $this->dlx->context)) {
            // Non-comment-managers can add/view comments on their own entries.
            // But require df->data->comments for add/view on other entries (excluding grading entries).

            // Comments in the activity level are associated (itemid) with participants.
            if ($params->commentarea == 'activity') {
                if ($params->itemid != $USER->id) {
                    throw new \comment_exception('invalidcommentitemid');
                }
            }

            if ($params->commentarea == 'entry') {
                // Validate entry.
                if (!$entry = $DB->get_record('datalynx_entries', ['id' => $params->itemid])) {
                    throw new \comment_exception('invalidcommentitemid');
                }

                // Group access.
                if ($entry->groupid) {
                    $groupmode = groups_get_activity_groupmode($this->dlx->cm, $this->dlx->course);
                    if (
                        $groupmode == SEPARATEGROUPS &&
                            !has_capability('moodle/site:accessallgroups', $this->dlx->context)
                    ) {
                        if (!groups_is_member($entry->groupid)) {
                            throw new \comment_exception('notmemberofgroup');
                        }
                    }
                }

                // The entry must be one the user can see (drafts, approval, own entries only).
                if (!\mod_datalynx\local\datalynx_entries::is_entry_visible($this->dlx, (int) $entry->id)) {
                    throw new \comment_exception('invalidcommentitemid');
                }
            }
        }

        // Validation for comment deletion.
        if (!empty($params->commentid)) {
            if (
                $comment = $DB->get_record('comments', ['id' => $params->commentid,
                ])
            ) {
                if ($comment->commentarea != 'entry' && $comment->commentarea != 'activity') {
                    throw new \comment_exception('invalidcommentarea');
                }
                if ($comment->contextid != $params->context->id) {
                    throw new \comment_exception('invalidcontext');
                }
                if ($comment->itemid != $params->itemid) {
                    throw new \comment_exception('invalidcommentitemid');
                }
            } else {
                throw new \comment_exception('invalidcommentid');
            }
        }

        return true;
    }
}
