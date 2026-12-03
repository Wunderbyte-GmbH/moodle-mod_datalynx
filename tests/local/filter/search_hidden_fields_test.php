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

namespace mod_datalynx\local\filter;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/datalynx/tests/fixtures/mobile_test_trait.php');

use advanced_testcase;
use mod_datalynx\datalynx;
use mod_datalynx\external\browse_request;
use mod_datalynx\local\view\manager\grid_view_manager;
use mod_datalynx\mobile_test_trait;

/**
 * Search and sort of a request do not reveal fields the view hides, nor usernames.
 *
 * @package    mod_datalynx
 * @copyright  2026 Wunderbyte GmbH
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_datalynx\local\view\base::get_client_criteria_field_ids
 * @covers     \mod_datalynx\local\filter\datalynx_filter::get_search_sql
 */
final class search_hidden_fields_test extends advanced_testcase {
    use mobile_test_trait;

    /** @var datalynx */
    private datalynx $dlx;

    /** @var int */
    private int $viewid;

    /** @var int[] field ids by name */
    private array $ids = [];

    /** @var int[] entry ids by title */
    private array $entries = [];

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        [$course, $dlx] = $this->create_mobile_instance();
        $this->ids['Title'] = $this->add_mobile_field($dlx, 'text', 'Title');
        $this->ids['Secret'] = $this->add_mobile_field($dlx, 'text', 'Secret');
        $this->ids['Note'] = $this->add_mobile_field($dlx, 'text', 'Note');
        $this->add_mobile_behavior($dlx, 'teachersonly', [
            'visibletopermission' => [datalynx::PERMISSION_MANAGER, datalynx::PERMISSION_TEACHER],
        ]);
        // With "allow all filters" the view does not force its filter, so request criteria apply.
        $this->viewid = $this->add_mobile_view($dlx, 'grid', 'List', '[[Title]] [[Secret|teachersonly]]', ['param5' => 1]);
        // Another view hides the note; the list does not show it at all.
        $this->add_mobile_view($dlx, 'grid', 'Staff', '[[Note|teachersonly]]');
        $this->dlx = $this->set_mobile_default_view($dlx, $this->viewid);

        $author = $this->getDataGenerator()->create_and_enrol($course, 'student', [
            'username' => 'hiddenlogin', 'firstname' => 'Anna', 'lastname' => 'Author',
        ]);
        $this->entries['Apple'] = $this->add_mobile_entry($dlx, $author->id, [
            $this->ids['Title'] => 'Apple', $this->ids['Secret'] => 'xyzzy', $this->ids['Note'] => 'confidential',
        ]);
        $this->entries['Pear'] = $this->add_mobile_entry($dlx, $author->id, [
            $this->ids['Title'] => 'Pear', $this->ids['Secret'] => 'plain',
        ]);
        $this->setUser($this->create_mobile_student($course));
    }

    /**
     * The titles the grid browse service lists for these request parameters.
     *
     * @param array $params
     * @return string[]
     */
    private function titles(array $params): array {
        $manager = new grid_view_manager();
        $view = $manager->open_view($this->dlx, $this->viewid, browse_request::filter_options($params, $this->dlx));
        $ids = array_keys($manager->load_entries($view)->entries() ?: []);
        $titles = array_keys(array_intersect($this->entries, $ids));
        sort($titles);
        return $titles;
    }

    /**
     * The search text matches visible fields and author names, not hidden fields or usernames.
     */
    public function test_search_text(): void {
        $this->assertSame(['Apple'], $this->titles(['search' => 'Appl']));
        $this->assertSame(['Apple', 'Pear'], $this->titles(['search' => 'Anna']));
        $this->assertSame([], $this->titles(['search' => 'xyzzy']));
        $this->assertSame([], $this->titles(['search' => 'hiddenlogin']));
    }

    /**
     * Criteria and sort on hidden fields are dropped; LIKE wildcards are literal.
     */
    public function test_criteria_and_sort(): void {
        $secret = json_encode([$this->ids['Secret'] => ['AND' => [['', 'LIKE', 'xyz']]]]);
        $this->assertSame(['Apple', 'Pear'], $this->titles(['customsearch' => $secret]));

        $note = json_encode([$this->ids['Note'] => ['AND' => [['', 'LIKE', 'confid']]]]);
        $this->assertSame(['Apple', 'Pear'], $this->titles(['customsearch' => $note]), 'hidden in another view');

        $title = json_encode([$this->ids['Title'] => ['AND' => [['', 'LIKE', 'App']]]]);
        $this->assertSame(['Apple'], $this->titles(['customsearch' => $title]));

        $wildcard = json_encode([$this->ids['Title'] => ['AND' => [['', 'LIKE', '_ppl']]]]);
        $this->assertSame([], $this->titles(['customsearch' => $wildcard]));

        $view = (new grid_view_manager())->open_view(
            $this->dlx,
            $this->viewid,
            browse_request::filter_options(['customsort' => json_encode([$this->ids['Secret'] => 1])], $this->dlx)
        );
        $sort = \mod_datalynx\local\serialized::to_array($view->get_filter()->customsort);
        $this->assertArrayNotHasKey($this->ids['Secret'], $sort);
    }
}
