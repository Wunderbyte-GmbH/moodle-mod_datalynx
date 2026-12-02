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

namespace mod_datalynx;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/datalynx/tests/fixtures/mobile_test_trait.php');
require_once($CFG->dirroot . '/mod/datalynx/preset/preset_manager.php');

use advanced_testcase;
use datalynx_preset_manager;

/**
 * Presets are applied and shared only from the preset areas, never any other file of the site.
 *
 * @package    mod_datalynx
 * @copyright  2026 Wunderbyte GmbH
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \datalynx_preset_manager
 */
final class preset_file_access_test extends advanced_testcase {
    use mobile_test_trait;

    /**
     * Create a file.
     *
     * @param int $contextid
     * @param string $component
     * @param string $area
     * @param string $name
     * @param int $userid
     * @return \stored_file
     */
    private function file(int $contextid, string $component, string $area, string $name, int $userid): \stored_file {
        return get_file_storage()->create_file_from_string([
            'contextid' => $contextid, 'component' => $component, 'filearea' => $area, 'itemid' => 0,
            'filepath' => '/', 'filename' => $name, 'userid' => $userid,
        ], 'content of ' . $name);
    }

    /**
     * Only files in the preset areas the user may see are preset files; sharing copies nothing else.
     */
    public function test_only_preset_files_are_used(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $dlx] = $this->create_mobile_instance();
        [$othercourse] = $this->create_mobile_instance();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $victim = $this->getDataGenerator()->create_user();
        $coursectx = \context_course::instance($course->id)->id;

        $own = $this->file($coursectx, 'mod_datalynx', datalynx_preset_manager::PRESET_COURSEAREA, 'mine.mbz', $teacher->id);
        $site = $this->file(SYSCONTEXTID, 'mod_datalynx', datalynx_preset_manager::PRESET_SITEAREA, 'site.mbz', $teacher->id);
        $other = $this->file(
            \context_course::instance($othercourse->id)->id,
            'mod_datalynx',
            datalynx_preset_manager::PRESET_COURSEAREA,
            'other.mbz',
            $victim->id
        );
        $private = $this->file(\context_user::instance($victim->id)->id, 'user', 'private', 'secret.pdf', $victim->id);

        $this->setUser($teacher);
        $pm = new datalynx_preset_manager($dlx);
        $both = [datalynx_preset_manager::PRESET_COURSEAREA, datalynx_preset_manager::PRESET_SITEAREA];
        $this->assertEquals($own->get_id(), $pm->get_preset_file((int) $own->get_id(), $both)->get_id());
        $this->assertEquals($site->get_id(), $pm->get_preset_file((int) $site->get_id(), $both)->get_id());
        $this->assertNull($pm->get_preset_file((int) $site->get_id(), [datalynx_preset_manager::PRESET_COURSEAREA]));
        $this->assertNull($pm->get_preset_file((int) $other->get_id(), $both));
        $this->assertNull($pm->get_preset_file((int) $private->get_id(), $both));
        $this->assertNull($pm->get_preset_file(0, $both));

        // Sharing a foreign file copies nothing into the site presets; the own preset is shared.
        $pm->share_presets($private->get_id() . ',' . $other->get_id() . ',' . $own->get_id());
        $shared = $DB->get_fieldset_select(
            'files',
            'filename',
            "contextid = ? AND component = 'mod_datalynx' AND filearea = ? AND filename <> '.'",
            [SYSCONTEXTID, datalynx_preset_manager::PRESET_SITEAREA]
        );
        sort($shared);
        $this->assertSame(['mine.mbz', 'site.mbz'], $shared);

        // Applying a file that is not a preset fails before anything is restored.
        $this->expectException(\moodle_exception::class);
        $pm->apply_preset($private->get_id());
    }
}
