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
require_once($CFG->dirroot . '/mod/datalynx/lib.php');
require_once($CFG->libdir . '/filelib.php');

use advanced_testcase;

/**
 * Files of entries are shown in the browser only when the browser cannot run them as a page.
 *
 * @package    mod_datalynx
 * @copyright  2026 Wunderbyte GmbH
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     ::datalynx_content_file_forcedownload
 */
final class content_file_download_test extends advanced_testcase {
    /**
     * File names and whether their download is forced.
     *
     * @return array
     */
    public static function file_provider(): array {
        return [
            'html' => ['x.html', true],
            'htm' => ['x.htm', true],
            'xhtml' => ['x.xhtml', true],
            'svg' => ['x.svg', true],
            'xml' => ['x.xml', true],
            'javascript' => ['x.js', true],
            'text' => ['x.txt', true],
            'word' => ['x.docx', true],
            'no extension' => ['x', true],
            'pdf' => ['x.pdf', false],
            'png' => ['x.png', false],
            'jpeg' => ['x.jpg', false],
            'mp3' => ['x.mp3', false],
            'mp4' => ['x.mp4', false],
        ];
    }

    /**
     * Only images (not SVG), PDF, audio and video are shown inline.
     *
     * @dataProvider file_provider
     * @param string $filename
     * @param bool $forced
     */
    public function test_forcedownload(string $filename, bool $forced): void {
        $this->resetAfterTest();
        $file = get_file_storage()->create_file_from_string([
            'contextid' => \context_system::instance()->id,
            'component' => 'mod_datalynx',
            'filearea' => 'content',
            'itemid' => 1,
            'filepath' => '/',
            'filename' => $filename,
        ], '<script>alert(1)</script>');

        $this->assertSame($forced, datalynx_content_file_forcedownload($file));
    }
}
