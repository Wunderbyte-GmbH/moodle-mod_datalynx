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
 * Tests for the character limits of the textarea field.
 *
 * @package    mod_datalynx
 * @copyright  2026 Wunderbyte GmbH
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_datalynx;

use advanced_testcase;
use datalynxfield_textarea\renderer as textarea_renderer;

/**
 * Minimum (param10) and maximum (param9) characters of a textarea: counted like the live counter,
 * enforced on save, and the counter is only added to fields with a character limit (#351).
 *
 * @covers \datalynxfield_textarea\renderer
 */
final class textarea_char_count_test extends advanced_testcase {
    /**
     * Create a textarea field with the given limits.
     *
     * @param int $maxchars param9, 0 for none
     * @param int $minchars param10, 0 for none
     * @param int $maxwords param7, 0 for none
     * @return \mod_datalynx\local\field\datalynxfield_base
     */
    private function make_field(int $maxchars, int $minchars = 0, int $maxwords = 0) {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->create_module('datalynx', ['course' => $course->id]);
        $dlx = new datalynx($instance->id);
        $fieldid = (int) $DB->insert_record('datalynx_fields', (object) [
            'dataid' => $dlx->id(), 'type' => 'textarea', 'name' => 'outline', 'description' => '',
            'param1' => '', 'param2' => '', 'param3' => '', 'param4' => '', 'param5' => '', 'param6' => '',
            'param7' => $maxwords ? (string) $maxwords : '', 'param8' => '',
            'param9' => $maxchars ? (string) $maxchars : '', 'param10' => $minchars ? (string) $minchars : '',
        ]);
        \mod_datalynx\local\definition_cache::purge();
        return $dlx->get_field_from_id($fieldid, true);
    }

    /**
     * Every character counts once: spaces, umlauts, an emoji, a line break as \r\n or \n; leading
     * and trailing white space does not.
     */
    public function test_count_characters(): void {
        $this->assertSame(0, textarea_renderer::count_characters(''));
        $this->assertSame(0, textarea_renderer::count_characters(" \r\n\t "));
        $this->assertSame(3, textarea_renderer::count_characters('äöü'));
        $this->assertSame(3, textarea_renderer::count_characters("a\r\nb"));
        $this->assertSame(3, textarea_renderer::count_characters("a\nb"));
        $this->assertSame(3, textarea_renderer::count_characters("a\rb"));
        $this->assertSame(2, textarea_renderer::count_characters("\u{1F600}a"));
        $this->assertSame(5, textarea_renderer::count_characters("  a b c \r\n"));
        // Non-breaking space is a character like any other (PHP's trim() keeps it).
        $this->assertSame(2, textarea_renderer::count_characters("\u{00A0}a"));
    }

    /**
     * Texts at the maximum pass, one more character is refused with the counts in the message.
     */
    public function test_maximum(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $renderer = $this->make_field(5)->renderer();

        $this->assertNull($renderer->validate_char_count('abcde'));
        $this->assertNull($renderer->validate_char_count("ab\r\nä\u{1F600}"));
        $this->assertSame(
            get_string('charcountmaxerror', 'datalynxfield_textarea', (object) ['max' => 5, 'count' => 6, 'min' => 0]),
            $renderer->validate_char_count('abcdef')
        );
        // An empty text is left to the required check.
        $this->assertNull($renderer->validate_char_count('   '));
    }

    /**
     * Texts below the minimum are refused; limits of thousands show the thousands separator.
     */
    public function test_minimum_and_thousands(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $renderer = $this->make_field(2000, 3)->renderer();

        $this->assertNotNull($renderer->validate_char_count('ab'));
        $this->assertNull($renderer->validate_char_count('abc'));
        $this->assertNull($renderer->validate_char_count(str_repeat('x', 2000)));
        $sep = get_string('thousandssep', 'langconfig');
        $this->assertSame(
            get_string('charcountmaxerror', 'datalynxfield_textarea', (object) ['max' => "2{$sep}000", 'count' => "2{$sep}037",
                'min' => '3']),
            $renderer->validate_char_count(str_repeat('x', 2037))
        );
    }

    /**
     * validate() checks the characters; without character limits only the words count, as before.
     */
    public function test_validate(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $field = $this->make_field(5);
        $name = "field_{$field->id()}_7";
        $this->assertSame([], $field->renderer()->validate(7, [], (object) [$name => 'abcde']));
        $this->assertArrayHasKey($name, $field->renderer()->validate(7, [], (object) [$name => 'abcdef']));

        $words = $this->make_field(0, 0, 2);
        $name = "field_{$words->id()}_7";
        $this->assertSame([], $words->renderer()->validate(7, [], (object) [$name => str_repeat('x', 5000)]));
        $this->assertArrayHasKey($name, $words->renderer()->validate(7, [], (object) [$name => 'one two three']));
        $this->assertNull($words->renderer()->validate_char_count(str_repeat('x', 5000)));
    }

    /**
     * The counter states: remaining, exactly at the limit, one and more over, minimum only.
     */
    public function test_counter_state(): void {
        $this->assertSame(
            ['template' => 'remaining', 'count' => 847, 'remaining' => 1153, 'over' => 0, 'invalid' => false],
            textarea_renderer::char_counter_state(847, 0, 2000)
        );
        $this->assertSame('remaining', textarea_renderer::char_counter_state(2000, 0, 2000)['template']);
        $this->assertSame(0, textarea_renderer::char_counter_state(2000, 0, 2000)['remaining']);
        $this->assertSame('toomanyone', textarea_renderer::char_counter_state(2001, 0, 2000)['template']);
        $state = textarea_renderer::char_counter_state(2037, 0, 2000);
        $this->assertSame(['toomany', 37, true], [$state['template'], $state['over'], $state['invalid']]);
        $this->assertSame('count', textarea_renderer::char_counter_state(5, 10, 0)['template']);
        $this->assertTrue(textarea_renderer::char_counter_state(5, 10, 0)['invalid']);
        $this->assertFalse(textarea_renderer::char_counter_state(0, 10, 0)['invalid'], 'empty is left to required');
    }

    /**
     * The form gets the counter and the description only with a character limit, and never a maxlength.
     */
    public function test_counter_in_form(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $entry = (object) ['id' => 7];

        $field = $this->make_field(2000);
        $fieldid = $field->id();
        $entry->{"c{$fieldid}_content"} = str_repeat('x', 847);
        $form = new \MoodleQuickForm('test', 'post', '');
        $field->renderer()->render_edit_mode($form, $entry, []);
        $textarea = $form->getElement("field_{$fieldid}_7");
        $this->assertSame("field_{$fieldid}_7_charinfo field_{$fieldid}_7_charcount", $textarea->getAttribute('aria-describedby'));
        $this->assertNull($textarea->getAttribute('maxlength'));
        $this->assertSame('2000', (string) $textarea->getAttribute('data-charcount-max'));
        $html = '';
        foreach ($form->_elements as $element) {
            if ($element->getType() === 'html') {
                $html .= $element->toHtml();
            }
        }
        $sep = get_string('thousandssep', 'langconfig');
        $this->assertStringContainsString("id=\"field_{$fieldid}_7_charinfo\"", $html);
        $info = get_string('charcountinfomax', 'datalynxfield_textarea', (object) ['max' => "2{$sep}000"]);
        $this->assertStringContainsString($info, $html);
        $this->assertStringContainsString(s(get_string(
            'charcountremaining',
            'datalynxfield_textarea',
            (object) ['remaining' => "1{$sep}153", 'max' => "2{$sep}000"]
        )), $html);
        $this->assertStringContainsString('aria-live="polite"', $html);

        // A textarea without a character limit stays as it was.
        $plain = $this->make_field(0, 0, 300);
        $form = new \MoodleQuickForm('test', 'post', '');
        $plain->renderer()->render_edit_mode($form, (object) ['id' => 7], []);
        $this->assertNull($form->getElement("field_{$plain->id()}_7")->getAttribute('aria-describedby'));
        $this->assertCount(1, $form->_elements);
    }
}
