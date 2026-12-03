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

namespace mod_datalynx;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/datalynx/tests/fixtures/mobile_test_trait.php');

use advanced_testcase;

/**
 * Values of users reach the page as text: file contents, excerpts, author fields, layouts.
 *
 * @package    mod_datalynx
 * @copyright  2026 Wunderbyte GmbH
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \datalynxfield_file\renderer
 * @covers \datalynxfield_editor\renderer::render_display_mode
 * @covers \datalynxfield_entryauthor\renderer::replacements
 * @covers \mod_datalynx\local\field\datalynxfield_renderer
 */
final class output_escaping_test extends advanced_testcase {
    use mobile_test_trait;

    /** @var datalynx */
    private datalynx $dlx;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        [, $this->dlx] = $this->create_mobile_instance();
    }

    /**
     * [[file:content]] shows the text of the file, not its markup.
     */
    public function test_file_content_is_text(): void {
        $fieldid = $this->add_mobile_field($this->dlx, 'file', 'Doc');
        $dlx = new datalynx($this->dlx->id());
        $renderer = $dlx->get_field_from_id($fieldid)->renderer();
        $file = get_file_storage()->create_file_from_string([
            'contextid' => $dlx->context->id, 'component' => 'mod_datalynx', 'filearea' => 'content',
            'itemid' => 1, 'filepath' => '/', 'filename' => 'page.html',
        ], "<script>alert(1)</script>\nsecond line");

        $method = new \ReflectionMethod($renderer, 'display_file');
        $html = $method->invoke($renderer, $file, 1, '/' . $dlx->context->id . '/mod_datalynx/content/1', '', ['content' => 1]);

        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    /**
     * An excerpt never ends inside a tag, where it would open an attribute for what follows.
     */
    public function test_editor_excerpt_keeps_markup_whole(): void {
        global $USER;
        $fieldid = $this->add_mobile_field($this->dlx, 'editor', 'Text');
        $dlx = new datalynx($this->dlx->id());
        $renderer = $dlx->get_field_from_id($fieldid)->renderer();
        $entry = (object) [
            'id' => 1, 'userid' => $USER->id,
            "c{$fieldid}_content" => '<p>' . str_repeat('word ', 90) . '</p><p title="' . str_repeat('A', 400) . '">x</p>',
            "c{$fieldid}_content1" => FORMAT_HTML,
            "c{$fieldid}_id" => 1,
        ];

        $html = $renderer->render_display_mode($entry, ['excerpt' => true]);

        $this->assertDoesNotMatchRegularExpression('/<[^>]*$/', $html, 'no tag is left open');
    }

    /**
     * Plain author fields are escaped.
     */
    public function test_author_fields_are_escaped(): void {
        global $DB;
        // As synchronised from SAML or LDAP, without Moodle's cleaning.
        $author = $this->getDataGenerator()->create_user();
        $author->firstname = '<img src=x onerror=alert(1)>';
        $DB->set_field('user', 'firstname', $author->firstname, ['id' => $author->id]);
        $entryid = $this->add_mobile_entry($this->dlx, $author->id, []);
        $entry = $DB->get_record('datalynx_entries', ['id' => $entryid]);
        $entry->firstname = $author->firstname;

        $dlx = new datalynx($this->dlx->id());
        $renderer = null;
        foreach ($dlx->get_fields(null, false, true) as $field) {
            if ($field->type === 'entryauthor' && $field->get('internalname') !== 'profileeditor') {
                $renderer = $field->renderer();
                break;
            }
        }
        $this->assertNotNull($renderer);
        $replacements = $renderer->replacements(['##author:firstname##', '##author:name##'], $entry);

        foreach ($replacements as $tag => [, $html]) {
            $this->assertStringNotContainsString('<img src=x', $html, $tag);
            $this->assertStringContainsString('&lt;img', $html, $tag);
        }
    }

    /**
     * The #value of a field layout is replaced as text: "$0" in a value is no backreference.
     */
    public function test_layout_value_is_replaced_literally(): void {
        $fieldid = $this->add_mobile_field($this->dlx, 'text', 'Title');
        $renderer = (new datalynx($this->dlx->id()))->get_field_from_id($fieldid)->renderer();
        $method = new \ReflectionMethod(\mod_datalynx\local\field\datalynxfield_renderer::class, 'replace_renderer_template_tags');

        $this->assertSame('<b>$0 \1</b>', $method->invoke($renderer, '<b>#value</b>', '$0 \1'));
    }
}
