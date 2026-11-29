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

namespace datalynxfield_status;

/**
 * Field format implementation for status fields.
 *
 * A status format decides how ##status:<format>## works in a form: as the draft/final switch, or as
 * a hidden element that saves the entry as draft or as final submission.
 *
 * @package    datalynxfield_status
 * @copyright  2026 David Bogner
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class field_format extends \mod_datalynx\local\field_format\base {
    /** @var string The draft/final switch, as ##status##. */
    const DISPLAY_SWITCH = 'switch';

    /** @var string Hidden element, the entry is saved as draft. */
    const DISPLAY_DRAFT = 'draft';

    /** @var string Hidden element, the entry is saved as final submission. */
    const DISPLAY_FINAL = 'final';

    /**
     * The display options.
     *
     * @return array display => label
     */
    public static function display_options(): array {
        return [
            self::DISPLAY_SWITCH => get_string('fieldformatdisplayswitch', 'datalynxfield_status'),
            self::DISPLAY_DRAFT => get_string('fieldformatdisplaydraft', 'datalynxfield_status'),
            self::DISPLAY_FINAL => get_string('fieldformatdisplayfinal', 'datalynxfield_status'),
        ];
    }

    /**
     * Defines configuration elements on the form.
     *
     * @param \MoodleQuickForm $mform
     */
    public function config_form(\MoodleQuickForm &$mform): void {
        $mform->addElement('select', 'display', get_string('fieldformatdisplay', 'datalynxfield_status'), self::display_options());
        $mform->addHelpButton('display', 'fieldformatdisplay', 'datalynxfield_status');
        $mform->setDefault('display', self::DISPLAY_SWITCH);
    }

    /**
     * The formats named draft and final save the status hidden, so ##status:draft## and
     * ##status:final## work without configuring them first.
     *
     * @param string $name
     * @return array
     */
    public function get_default_settings_for_name(string $name): array {
        if ($name === self::DISPLAY_DRAFT || $name === self::DISPLAY_FINAL) {
            return ['display' => $name];
        }
        return [];
    }

    /**
     * How the status shows in a form.
     *
     * @return string one of the DISPLAY_* constants
     */
    public function get_display(): string {
        $display = (string) $this->get_setting('display', self::DISPLAY_SWITCH);
        return array_key_exists($display, self::display_options()) ? $display : self::DISPLAY_SWITCH;
    }

    /**
     * The status a form with this format saves, or null when the user chooses it with the switch.
     *
     * @return int|null
     */
    public function get_saved_status(): ?int {
        return match ($this->get_display()) {
            self::DISPLAY_DRAFT => field::STATUS_DRAFT,
            self::DISPLAY_FINAL => field::STATUS_FINAL_SUBMISSION,
            default => null,
        };
    }
}
