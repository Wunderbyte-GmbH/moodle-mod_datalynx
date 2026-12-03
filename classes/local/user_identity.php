<?php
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

namespace mod_datalynx\local;

use context;
use core_user;
use stdClass;

/**
 * Which identity fields of another user (email, username, ID number) the current user may see.
 *
 * The rules of Moodle's participant pages: the own data, the identity fields of the site setting
 * "Show user identity" for users with moodle/site:viewuseridentity, and the email address where
 * the user's "Email display" setting or moodle/course:useremail allows it.
 *
 * @package    mod_datalynx
 * @copyright  2026 Wunderbyte GmbH
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class user_identity {
    /**
     * Whether the current user may see an identity field of a user.
     *
     * @param string $name email, username or idnumber
     * @param stdClass $user the user, with id (and maildisplay for email, else it is read)
     * @param context $context the context the value is shown in (the activity)
     * @return bool
     */
    public static function can_see(string $name, stdClass $user, context $context): bool {
        global $DB, $USER;

        if (empty($user->id)) {
            return false;
        }
        if ((int) $user->id === (int) $USER->id) {
            return true;
        }
        if (in_array($name, \core_user\fields::get_identity_fields($context, false), true)) {
            return true;
        }
        if ($name !== 'email') {
            return false;
        }
        if (has_capability('moodle/course:useremail', $context)) {
            return true;
        }
        $maildisplay = $user->maildisplay ?? $DB->get_field('user', 'maildisplay', ['id' => $user->id]);
        if ((int) $maildisplay === core_user::MAILDISPLAY_EVERYONE) {
            return true;
        }
        if ((int) $maildisplay === core_user::MAILDISPLAY_COURSE_MEMBERS_ONLY) {
            // Shown in a course: the viewer is a member of it when enrolled or able to view it.
            $coursecontext = $context->get_course_context(false);
            return $coursecontext && (is_enrolled($coursecontext) || is_viewing($coursecontext));
        }
        return false;
    }
}
