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

use advanced_testcase;

/**
 * Importing entries from a CSV file in a CSV view needs mod/datalynx:manageentries.
 *
 * @package    mod_datalynx
 * @copyright  2026 Wunderbyte GmbH
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \datalynxview_csv\view
 * @covers     \datalynxview_csv\view_patterns
 */
final class csv_import_access_test extends advanced_testcase {
    use mobile_test_trait;

    /**
     * A student can neither see the import link nor import; a teacher can.
     */
    public function test_import_needs_manageentries(): void {
        $this->resetAfterTest();
        [$course, $dlx] = $this->create_mobile_instance();
        $this->add_mobile_field($dlx, 'text', 'Grade');
        $viewid = $this->add_mobile_view($dlx, 'csv', 'CSV', '', ['section' => '##import## ##entries##']);
        $student = $this->create_mobile_student($course);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');

        $this->setUser($student);
        $view = $dlx->get_view('csv', $viewid, false);
        $this->assertFalse(\datalynxview_csv\view::can_import($dlx));
        $this->assertSame('', $view->patternclass()->get_replacements(['##import##'])['##import##']);

        // A request with importcsv does not reach the import.
        $_GET['importcsv'] = 1;
        try {
            $view->process_data();
            $this->assertFalse((new \ReflectionProperty($view, 'showimportform'))->getValue($view));
        } finally {
            unset($_GET['importcsv']);
        }
        try {
            $view->process_import();
            $this->fail('A student must not import.');
        } catch (\required_capability_exception $e) {
            $this->assertSame('nopermissions', $e->errorcode);
        }

        $this->setUser($teacher);
        $view = $dlx->get_view('csv', $viewid, false);
        $this->assertTrue(\datalynxview_csv\view::can_import($dlx));
        $this->assertStringContainsString('importcsv=1', $view->patternclass()->get_replacements(['##import##'])['##import##']);
    }
}
