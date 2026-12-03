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
 * Reading the stored settings of a PDF view.
 *
 * @package    mod_datalynx
 * @copyright  2026 Wunderbyte GmbH
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \datalynxview_pdf\view
 */
final class pdf_view_settings_test extends advanced_testcase {
    use mobile_test_trait;

    /**
     * Stored settings: base64 (current), plain serialized (older versions) and plain serialized
     * whose string lengths a charset conversion broke.
     *
     * @return array
     */
    public static function stored_settings_provider(): array {
        $template = '<p>Größe: ä</p>';
        $serialized = serialize((object) ['docname' => 'Portfolio', 'toc' => (object) ['template' => $template]]);
        $declared = 's:' . strlen($template) . ':"' . $template;
        $wronglength = str_replace($declared, 's:' . (strlen($template) + 6) . ':"' . $template, $serialized);
        return [
            'base64' => [base64_encode($serialized)],
            'plain' => [$serialized],
            'wrong string lengths' => [$wronglength],
        ];
    }

    /**
     * The settings are read, repaired where only their string lengths are wrong.
     *
     * @dataProvider stored_settings_provider
     * @param string $param1
     */
    public function test_stored_settings_are_read(string $param1): void {
        $view = $this->create_pdf_view($param1);

        $settings = $view->get_pdf_settings();

        $this->assertSame('Portfolio', $settings->docname);
        $this->assertSame('<p>Größe: ä</p>', $settings->toc->template);
    }

    /**
     * Truncated settings fall back to the defaults with a debugging message instead of failing
     * the page.
     */
    public function test_unreadable_settings_fall_back_to_defaults(): void {
        $view = $this->create_pdf_view(substr(serialize((object) ['docname' => 'Portfolio']), 0, -5));

        $this->assertDebuggingCalled();
        $settings = $view->get_pdf_settings();
        $this->assertSame('', $settings->docname);
        $this->assertSame('mm', $settings->unit);
    }

    /**
     * Objects other than stdClass in the stored settings are not instantiated.
     */
    public function test_settings_do_not_instantiate_classes(): void {
        $view = $this->create_pdf_view(base64_encode(serialize((object) ['docname' => new \moodle_url('/x.php')])));

        $this->assertInstanceOf(\__PHP_Incomplete_Class::class, $view->get_pdf_settings()->docname);
    }

    /**
     * The export only shows or downloads the PDF: destinations that write a file on the server are
     * never used, also not when older settings hold them.
     */
    public function test_output_destination_is_inline_or_download(): void {
        $this->assertSame('D', \datalynxview_pdf\view::output_destination('D'));
        foreach (['I', 'F', 'FI', 'FD', 'S', 'E', 'f', '', null] as $setting) {
            $this->assertSame('I', \datalynxview_pdf\view::output_destination($setting));
        }
    }

    /**
     * The file name comes from the view settings; a name or destination in the request is ignored.
     */
    public function test_request_cannot_set_document_name(): void {
        global $USER;
        $this->resetAfterTest();
        $this->setAdminUser();
        [, $dlx] = $this->create_mobile_instance();
        $titleid = $this->add_mobile_field($dlx, 'text', 'Title');
        $viewid = $this->add_mobile_view($dlx, 'pdf', 'PDF', '<p>[[Title]]</p>', [
            'param1' => base64_encode(serialize((object) ['docname' => 'Antrag', 'destination' => 'D'])),
        ]);
        $view = $dlx->get_view('pdf', $viewid, false);
        $entryid = $this->add_mobile_entry($dlx, (int) $USER->id, [$titleid => 'My application']);

        $_GET['docname'] = '../../../config.php';
        $_GET['dest'] = 'F';
        try {
            [$filename, $content] = $view->get_entry_pdf($entryid);
        } finally {
            unset($_GET['docname'], $_GET['dest']);
        }

        $this->assertSame('Antrag.pdf', $filename);
        $this->assertStringStartsWith('%PDF', $content);
    }

    /**
     * Images are embedded only from this activity (and user pictures); other image sources and
     * stylesheet links are removed before TCPDF could read or fetch them.
     */
    public function test_only_images_of_this_activity_are_embedded(): void {
        global $CFG;
        $view = $this->create_pdf_view('');
        $dlx = $view->get_dlx();
        $ctx = (int) $dlx->context->id;
        $this->assertTrue(\datalynxview_pdf\view::is_embeddable_image_path("/$ctx/mod_datalynx/content/5/a.png", $ctx));
        $this->assertTrue(\datalynxview_pdf\view::is_embeddable_image_path('/12/user/icon/boost/f1', $ctx));
        $othercontext = '/' . ($ctx + 1) . '/mod_datalynx/content/5/a.png';
        $this->assertFalse(\datalynxview_pdf\view::is_embeddable_image_path($othercontext, $ctx));
        $othercomponent = "/$ctx/assignsubmission_file/submission_files/5/a.png";
        $this->assertFalse(\datalynxview_pdf\view::is_embeddable_image_path($othercomponent, $ctx));

        $fs = get_file_storage();
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR4nGNgYGD4DwABBAEAwS2OUAAAAABJRU5ErkJggg==');
        $own = $fs->create_file_from_string([
            'contextid' => $ctx, 'component' => 'mod_datalynx', 'filearea' => 'content',
            'itemid' => 5, 'filepath' => '/', 'filename' => 'own.png',
        ], $png);
        $other = $this->getDataGenerator()->create_user();
        $private = $fs->create_file_from_string([
            'contextid' => \context_user::instance($other->id)->id, 'component' => 'user', 'filearea' => 'private',
            'itemid' => 0, 'filepath' => '/', 'filename' => 'private.png',
        ], $png);
        $url = fn(\stored_file $f) => "$CFG->wwwroot/pluginfile.php/{$f->get_contextid()}/{$f->get_component()}/"
            . "{$f->get_filearea()}/{$f->get_itemid()}/{$f->get_filename()}";
        $html = '<p><img src="' . $url($own) . '"><img src="' . $url($private) . '">'
            . '<img src="http://169.254.169.254/latest.png"><img src=\'/etc/hosts\'>'
            . '<link rel="stylesheet" href="http://example.com/x.css"></p>';

        $method = new \ReflectionMethod($view, 'process_content_images');
        $result = $method->invoke($view, $html);

        $this->assertSame(1, substr_count($result, '<img'));
        $this->assertStringContainsString('own.png', $result);
        $this->assertStringNotContainsString('pluginfile.php', $result);
        $this->assertStringNotContainsString('private.png', $result);
        $this->assertStringNotContainsString('169.254', $result);
        $this->assertStringNotContainsString('/etc/hosts', $result);
        $this->assertStringNotContainsString('<link', $result);
    }

    /**
     * PDF attachments are merged only where the view shows the file field to the user.
     */
    public function test_hidden_attachments_are_not_merged(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $dlx] = $this->create_mobile_instance();
        $docid = $this->add_mobile_field($dlx, 'file', 'Doc');
        $this->add_mobile_behavior($dlx, 'teachersonly', [
            'visibletopermission' => [\mod_datalynx\datalynx::PERMISSION_MANAGER, \mod_datalynx\datalynx::PERMISSION_TEACHER],
        ]);
        $hidden = $this->add_mobile_view($dlx, 'pdf', 'Hidden', '[[Doc|teachersonly]]');
        $shown = $this->add_mobile_view($dlx, 'pdf', 'Shown', '[[Doc]]');
        $author = $this->create_mobile_student($course);
        $this->setUser($this->create_mobile_student($course));
        $entry = (object) ['id' => $this->add_mobile_entry($dlx, $author->id, [$docid => '1']), 'userid' => $author->id];

        $dlx = new \mod_datalynx\datalynx($dlx->id());
        $field = $dlx->get_field_from_id($docid);
        foreach ([$hidden => false, $shown => true] as $viewid => $expected) {
            $view = $dlx->get_view('pdf', $viewid, false);
            $method = new \ReflectionMethod($view, 'field_shown_for_entry');
            $tags = (array) ($view->get__patterns('field')[$docid] ?? []);
            $this->assertSame($expected, $method->invoke($view, $field, $tags, $entry));
        }
    }

    /**
     * Create a PDF view with the given stored settings.
     *
     * @param string $param1
     * @return \datalynxview_pdf\view
     */
    private function create_pdf_view(string $param1): \datalynxview_pdf\view {
        $this->resetAfterTest();
        $this->setAdminUser();
        [, $dlx] = $this->create_mobile_instance();
        $viewid = $this->add_mobile_view($dlx, 'pdf', 'PDF', '', ['param1' => $param1]);

        return $dlx->get_view('pdf', $viewid, false);
    }
}
