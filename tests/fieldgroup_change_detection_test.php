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

use advanced_testcase;
use datalynxfield_status\field as datalynxfield_status;
use mod_datalynx\local\datalynx_entries;
use mod_datalynx\local\filter\datalynx_filter;

/**
 * Saving fieldgroups reports only the subfields whose stored values changed. Empty lines, which the
 * form always posts and which are not stored, are no change. Rules that only trigger when a field
 * changes rely on this (mod_datalynx#353).
 *
 * @package    mod_datalynx
 * @copyright  2026 Wunderbyte GmbH
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_datalynx\local\datalynx_entries::process_entries
 */
final class fieldgroup_change_detection_test extends advanced_testcase {
    /** @var datalynx */
    private $dlx;

    /** @var int[] Field ids by name. */
    private $f = [];

    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->create_module('datalynx', ['course' => $course->id]);
        $this->dlx = new datalynx($instance->id);

        $this->f['service'] = $this->create_field('text', 'Service');
        $this->f['amount'] = $this->create_field('number', 'Amount', ['param1' => '2']);
        $this->f['receipt'] = $this->create_field('file', 'Receipt', ['param2' => '1']);
        $this->f['costs'] = $this->create_field('fieldgroup', 'Costs', [
            'param1' => json_encode(["{$this->f['service']}:||", "{$this->f['amount']}:||", "{$this->f['receipt']}:||"]),
            'param2' => '10', 'param3' => '1', 'param4' => '1',
        ]);
        // A second group that stays empty, like optional guest data.
        $this->f['guest'] = $this->create_field('text', 'Guest');
        $this->f['guestfile'] = $this->create_field('file', 'Guest file', ['param2' => '1']);
        $this->f['guests'] = $this->create_field('fieldgroup', 'Guests', [
            'param1' => json_encode(["{$this->f['guest']}:||", "{$this->f['guestfile']}:||"]),
            'param2' => '5', 'param3' => '1', 'param4' => '0',
        ]);
    }

    /**
     * Saving the same values again, with the empty lines the form posts, is no change.
     */
    public function test_unchanged_save_is_no_change(): void {
        $entryid = $this->create_entry();
        $changed = $this->save($entryid, $this->posted($entryid, [['Rent', '350']]));
        $this->assertEqualsCanonicalizing([$this->f['service'], $this->f['amount']], $changed, 'first save');

        $this->assertSame([], $this->save($entryid, $this->posted($entryid, [['Rent', '350']])), 'same values again');
    }

    /**
     * A changed, added or removed line is a change of the subfields concerned, and only of those.
     */
    public function test_changed_added_and_removed_lines(): void {
        $entryid = $this->create_entry();
        $this->save($entryid, $this->posted($entryid, [['Rent', '350']]));

        $this->assertSame(
            [$this->f['amount']],
            $this->save($entryid, $this->posted($entryid, [['Rent', '400']])),
            'changed amount'
        );
        $this->assertEqualsCanonicalizing(
            [$this->f['service'], $this->f['amount']],
            $this->save($entryid, $this->posted($entryid, [['Rent', '400'], ['Train', '20']])),
            'added line'
        );
        $this->assertSame(
            [],
            $this->save($entryid, $this->posted($entryid, [['Rent', '400'], ['Train', '20']])),
            'both lines again'
        );
        $this->assertEqualsCanonicalizing(
            [$this->f['service'], $this->f['amount']],
            $this->save($entryid, $this->posted($entryid, [['Rent', '400']])),
            'removed line'
        );
    }

    /**
     * A file uploaded into a new line is a change of the file subfield; saving it again is not.
     */
    public function test_file_in_new_line(): void {
        global $DB;
        $entryid = $this->create_entry();
        $this->save($entryid, $this->posted($entryid, [['Rent', '350']]));

        $data = $this->posted($entryid, [['Rent', '350'], ['Train', '20']]);
        $data["field_{$this->f['receipt']}_{$entryid}_fieldgroup_{$this->f['costs']}_1_filemanager"] = $this->upload('ticket');
        $this->assertEqualsCanonicalizing(
            [$this->f['service'], $this->f['amount'], $this->f['receipt']],
            $this->save($entryid, $data),
            'line with a file added'
        );

        // The edit form prepares the draft areas with the stored files.
        $contentids = $DB->get_fieldset_select(
            'datalynx_contents',
            'id',
            'fieldid = ? AND entryid = ? ORDER BY id',
            [$this->f['receipt'], $entryid]
        );
        // Line 0 keeps an empty row of the file subfield, line 1 holds the file.
        $this->assertCount(2, $contentids);
        $data = $this->posted($entryid, [['Rent', '350'], ['Train', '20']]);
        $draftid = 0;
        file_prepare_draft_area($draftid, $this->dlx->context->id, 'mod_datalynx', 'content', (int) end($contentids));
        $data["field_{$this->f['receipt']}_{$entryid}_fieldgroup_{$this->f['costs']}_1_filemanager"] = $draftid;
        $this->assertSame([], $this->save($entryid, $data), 'same file again');
    }

    /**
     * Form data as the browser posts it: the given lines filled, then empty lines up to the number of
     * lines rendered (3 in the costs group, 2 in the guests group). File subfields post an empty draft area.
     *
     * @param int $entryid
     * @param array $lines [service, amount] per filled line
     * @return array
     */
    private function posted(int $entryid, array $lines): array {
        $costs = "fieldgroup_{$this->f['costs']}";
        $guests = "fieldgroup_{$this->f['guests']}";
        $data = [$costs => $this->f['costs'], $guests => $this->f['guests']];
        for ($i = 0; $i < 3; $i++) {
            $data["field_{$this->f['service']}_{$entryid}_{$costs}_{$i}"] = $lines[$i][0] ?? '';
            $data["field_{$this->f['amount']}_{$entryid}_{$costs}_{$i}"] = $lines[$i][1] ?? '';
            $data["field_{$this->f['receipt']}_{$entryid}_{$costs}_{$i}_filemanager"] = file_get_unused_draft_itemid();
        }
        for ($i = 0; $i < 2; $i++) {
            $data["field_{$this->f['guest']}_{$entryid}_{$guests}_{$i}"] = '';
            $data["field_{$this->f['guestfile']}_{$entryid}_{$guests}_{$i}_filemanager"] = file_get_unused_draft_itemid();
        }
        return $data;
    }

    /**
     * A draft area with one file.
     *
     * @param string $content
     * @return int draft item id
     */
    private function upload(string $content): int {
        global $USER;
        $draftid = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string(['contextid' => \context_user::instance($USER->id)->id,
            'component' => 'user', 'filearea' => 'draft', 'itemid' => $draftid, 'filepath' => '/',
            'filename' => 'receipt.pdf'], $content);
        return $draftid;
    }

    /**
     * Run an update through the entries processor and return the changed field ids of the event.
     *
     * @param int $entryid
     * @param array $data
     * @return int[]
     */
    private function save(int $entryid, array $data): array {
        $filter = new datalynx_filter((object) ['dataid' => $this->dlx->id(), 'eids' => (string) $entryid]);
        $filter->contentfields = array_values(array_filter(array_keys($this->dlx->get_fields()), 'is_numeric'));
        $entries = new datalynx_entries($this->dlx, $filter);
        $entries->set_content();
        $sink = $this->redirectEvents();
        $this->assertNotEmpty($entries->process_entries('update', (string) $entryid, (object) $data, true));
        $changed = [];
        foreach ($sink->get_events() as $event) {
            if ($event instanceof event\entry_updated) {
                $changed = array_merge($changed, $event->other['changed_field_ids'] ?? []);
            }
        }
        $sink->close();
        return array_values(array_unique(array_map('intval', $changed)));
    }

    /**
     * Create a draft entry.
     *
     * @return int
     */
    private function create_entry(): int {
        global $DB;
        return (int) $DB->insert_record('datalynx_entries', (object) [
            'dataid' => $this->dlx->id(), 'userid' => get_admin()->id, 'groupid' => 0, 'approved' => 1,
            'status' => datalynxfield_status::STATUS_DRAFT, 'timecreated' => time(), 'timemodified' => time(),
        ]);
    }

    /**
     * Create a field and return its id.
     *
     * @param string $type
     * @param string $name
     * @param array $params
     * @return int
     */
    private function create_field(string $type, string $name, array $params = []): int {
        global $DB;
        $record = (object) ['dataid' => $this->dlx->id(), 'type' => $type, 'name' => $name, 'description' => ''];
        for ($i = 1; $i <= 10; $i++) {
            $record->{"param$i"} = $params["param$i"] ?? '';
        }
        $id = (int) $DB->insert_record('datalynx_fields', $record);
        \mod_datalynx\local\definition_cache::purge();
        $this->dlx->get_fields(null, false, true);
        return $id;
    }
}
