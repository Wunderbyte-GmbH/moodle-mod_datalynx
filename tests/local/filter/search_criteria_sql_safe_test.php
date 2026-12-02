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

namespace mod_datalynx\local\filter;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/datalynx/tests/fixtures/mobile_test_trait.php');

use advanced_testcase;
use mod_datalynx\mobile_test_trait;

/**
 * Saved search criteria cannot put SQL into the entries query through the negation or the operator.
 *
 * @package    mod_datalynx
 * @copyright  2026 Wunderbyte GmbH
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_datalynx\local\filter\search_criteria::sql_safe
 * @covers     \mod_datalynx\local\filter\datalynx_filter
 * @covers     \datalynxfield_entrytime\field
 */
final class search_criteria_sql_safe_test extends advanced_testcase {
    use mobile_test_trait;

    /**
     * Negations and operators that are accepted or refused.
     */
    public function test_sql_safe(): void {
        $this->assertSame(['', '=', 'x'], search_criteria::sql_safe(['', '=', 'x']));
        $this->assertSame(['NOT', 'ANY_OF', [1]], search_criteria::sql_safe(['not', 'ANY_OF', [1]]));
        $this->assertSame(['', '', ''], search_criteria::sql_safe([null, null, null]));
        $this->assertSame(['', '>=', 5], search_criteria::sql_safe([0, '>=', 5]));
        $this->assertNull(search_criteria::sql_safe(['NOT 1=1 OR', '=', 'x']));
        $this->assertNull(search_criteria::sql_safe(['', '> 0 OR 1=1 OR e.id >', 'x']));
        $this->assertNull(search_criteria::sql_safe(['', '=(SELECT', 'x']));
        $this->assertNull(search_criteria::sql_safe(['', ['='], 'x']));
        $this->assertNull(search_criteria::sql_safe('x'));
    }

    /**
     * A saved filter, as a restored backup or preset brings it, with SQL in the operator and the
     * negation: the criteria are refused and the query keeps only the safe one.
     */
    public function test_saved_filter_cannot_inject_sql(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [, $dlx] = $this->create_mobile_instance();
        $titleid = $this->add_mobile_field($dlx, 'text', 'Title');
        $this->add_mobile_entry($dlx, 2, [$titleid => 'one'], 1000);
        $this->add_mobile_entry($dlx, 2, [$titleid => 'two'], 3000);

        $payload = "> 0 AND (SELECT COUNT(1) FROM {user}) > 0 AND e.timecreated >";
        $filter = new datalynx_filter((object) [
            'dataid' => $dlx->id(),
            'customsearch' => serialize([
                'timecreated' => ['AND' => [
                    ['', $payload, [0]],
                    ['NOT (1=1) OR', '>', [0]],
                    ['', '>', [2000]],
                ]],
                'status' => ['AND' => [['NOT 1=1 OR', '', 0]]],
            ]),
        ]);
        $filter->init_filter_sql();
        [, $where, $params] = $filter->get_search_sql($dlx->get_fields());
        $this->assertDebuggingCalledCount(3);

        $this->assertStringNotContainsString('SELECT', $where);
        $this->assertStringNotContainsString('1=1', $where);
        $this->assertStringContainsString('>', $where);
        $ids = $DB->get_fieldset_sql("SELECT e.id FROM {datalynx_entries} e WHERE e.dataid = :dlxid $where", $params + [
            'dlxid' => $dlx->id(),
        ]);
        $this->assertCount(1, $ids);
    }

    /**
     * The time field compares only with the operators it offers.
     */
    public function test_entrytime_operator_whitelist(): void {
        $this->resetAfterTest();
        [, $dlx] = $this->create_mobile_instance();
        $field = $dlx->get_field_from_id('timecreated');
        [$sql] = $field->get_search_sql(['', 'OR 1=1 OR', [5]]);
        $this->assertStringNotContainsString('1=1', $sql);
        $this->assertStringContainsString(' = :', $sql);
        [$sql] = $field->get_search_sql(['NOT; DROP', '<', [5]]);
        $this->assertStringNotContainsString('DROP', $sql);
        $this->assertStringContainsString('NOT', $sql);
    }
}
