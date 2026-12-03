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
use mod_datalynx\datalynx;
use mod_datalynx\local\mobile\app_links;
use mod_datalynx\local\mobile\entries_payload_builder;
use mod_datalynx\local\serialized;
use mod_datalynx\mobile_test_trait;
use mod_datalynx\output\mobile;
use stdClass;

/**
 * A custom filter only narrows the filter of its view (mod_datalynx#345).
 *
 * The view "Find" forces its filter "Only A" (kind A). Its custom filter offers the kind, the title
 * and the count: the kind is fixed to A, the title and the count narrow the list of A entries.
 *
 * @package    mod_datalynx
 * @category   test
 * @copyright  2026 Wunderbyte GmbH
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_datalynx\local\view\base::set_filter
 * @covers     \mod_datalynx\local\filter\customfilter_controls::locked
 * @covers     \mod_datalynx\local\filter\customfilter_search::criteria
 * @covers     \mod_datalynx\local\filter\datalynx_filter::narrow_search_options
 * @covers     \mod_datalynx\local\mobile\entries_payload_builder
 * @covers     \mod_datalynx\local\filter\datalynx_filter_manager::get_search_url_query
 * @covers     \mod_datalynx\local\view\manager\view_manager::open_view
 */
final class customfilter_narrowing_test extends advanced_testcase {
    use mobile_test_trait;

    /** @var datalynx */
    private datalynx $dlx;

    /** @var stdClass */
    private stdClass $course;

    /** @var int[] field ids by name */
    private array $ids = [];

    /** @var int the view "Find" */
    private int $viewid;

    /** @var int the filter "Only A" */
    private int $onlya;

    /** @var stdClass the custom filter "Find" */
    private stdClass $customfilter;

    /** @var int[] entry ids by name */
    private array $entries = [];

    #[\Override]
    protected function setUp(): void {
        global $DB, $USER;
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();

        [$this->course, $dlx] = $this->create_mobile_instance();
        $this->ids['Kind'] = $this->add_mobile_field($dlx, 'select', 'Kind', ['param1' => "A\nB"]);
        $this->ids['Title'] = $this->add_mobile_field($dlx, 'text', 'Title');
        $this->ids['Count'] = $this->add_mobile_field($dlx, 'number', 'Count');
        $this->ids['Note'] = $this->add_mobile_field($dlx, 'text', 'Note');
        $this->onlya = $this->add_mobile_filter($dlx, 'Only A', [
            'customsearch' => serialize([$this->ids['Kind'] => ['AND' => [['', 'ANY_OF', ['1']]]]]),
        ]);
        // The view forces its filter: "allow all filters" is off and there is no whitelist.
        $this->viewid = $this->add_mobile_view($dlx, 'grid', 'Find', '[[Kind]] [[Title]] [[Count]] [[Note]]', [
            'section' => '<h2>Find</h2> ##customfilter:Find## ##entries##', 'filter' => $this->onlya, 'param5' => 0,
        ]);
        $this->dlx = $this->set_mobile_default_view($dlx, $this->viewid);

        $listed = fn(string $name, int $sortable = 0) => ['name' => $name, 'sortable' => $sortable];
        $id = (int) $DB->insert_record('datalynx_customfilters', (object) [
            'dataid' => $dlx->id(), 'name' => 'Find', 'description' => '', 'visible' => 1,
            'fulltextsearch' => 0, 'authorsearch' => 0, 'approve' => 0, 'status' => 0,
            'timecreated' => 0, 'timecreatedsortable' => 0, 'timemodified' => 0, 'timemodifiedsortable' => 0,
            'fieldlist' => json_encode([
                $this->ids['Kind'] => $listed('Kind'),
                $this->ids['Title'] => $listed('Title'),
                $this->ids['Count'] => $listed('Count', 1),
            ]),
        ]);
        \mod_datalynx\local\definition_cache::invalidate($dlx->id());
        $this->customfilter = $DB->get_record('datalynx_customfilters', ['id' => $id]);

        $entry = fn(string $kind, string $title, int $count, string $note = '') => $this->add_mobile_entry($dlx, $USER->id, [
            $this->ids['Kind'] => $kind, $this->ids['Title'] => $title, $this->ids['Count'] => $count,
            $this->ids['Note'] => $note,
        ]);
        $this->entries = [
            'apple a' => $entry('1', 'apple', 1, 'red'),
            'banana a' => $entry('1', 'banana', 5, 'yellow'),
            'apple b' => $entry('2', 'apple', 3, 'red'),
        ];
        $this->dlx = new datalynx($dlx->id());
    }

    #[\Override]
    protected function tearDown(): void {
        $_GET = [];
        parent::tearDown();
    }

    /**
     * The kind the view's filter chooses is fixed in the custom filter, with its label; the title
     * and the count stay open. A negated choice reads "not …".
     */
    public function test_choices_of_the_view_filter_are_locked(): void {
        $view = $this->dlx->get_view('grid', $this->viewid, false);
        $search = new customfilter_search($this->dlx, $this->customfilter);

        $locked = customfilter_controls::locked($search, $view, $view->get_base_filter());
        $this->assertSame([(string) $this->ids['Kind'] => 'A'], $locked);

        $described = customfilter_controls::describe($search, $view, [], $locked);
        $controls = array_column($described['controls'], null, 'key');
        $this->assertTrue($controls[(string) $this->ids['Kind']]['locked']);
        $this->assertSame('A', $controls[(string) $this->ids['Kind']]['fixed']);
        $this->assertFalse($controls[(string) $this->ids['Title']]['locked']);

        $not = new datalynx_filter((object) ['id' => 0, 'dataid' => $this->dlx->id(),
            'customsearch' => serialize([$this->ids['Kind'] => ['AND' => [['NOT', 'ANY_OF', ['2']]]]])]);
        $this->assertSame(
            [(string) $this->ids['Kind'] => get_string('customfilternot', 'datalynx', 'B')],
            customfilter_controls::locked($search, $view, $not)
        );

        // What is sent for a fixed choice is not searched.
        $values = [(string) $this->ids['Kind'] => ['2'], (string) $this->ids['Title'] => 'apple'];
        $criteria = $search->criteria($view, $values, $locked);
        $this->assertSame([$this->ids['Title']], array_keys($criteria['customsearch']));
    }

    /**
     * In the app the view forcing its filter offers its custom filter, open from the start; a search
     * narrows the filter, a kind sent for the fixed choice changes nothing.
     */
    public function test_app_search_narrows_a_forced_view_filter(): void {
        $state = $this->page([]);
        $this->assertSame((int) $this->customfilter->id, $state['customfilter']['id']);
        $this->assertTrue($state['customfilterplaced']);
        $this->assertSame(['apple a', 'banana a'], $this->names($state));

        $title = 'cf_' . $this->ids['Title'];
        $state = $this->page(['customfilterid' => $this->customfilter->id, 'cfapply' => 1, $title => 'apple']);
        $this->assertSame(['apple a'], $this->names($state));

        $kind = 'cf_' . $this->ids['Kind'];
        $state = $this->page(['customfilterid' => $this->customfilter->id, 'cfapply' => 1, $title => 'apple', $kind => '2']);
        $this->assertSame(['apple a'], $this->names($state));
    }

    /**
     * Criteria a client sends itself are no search of the custom filter: a forced view ignores them.
     */
    public function test_app_criteria_of_the_client_are_ignored_on_a_forced_view(): void {
        $criteria = json_encode([$this->ids['Kind'] => ['AND' => [['', 'ANY_OF', ['2']]]]]);
        $payload = (new entries_payload_builder($this->dlx))->build(['viewid' => $this->viewid, 'criteria' => $criteria]);
        $this->assertSame(['apple a', 'banana a'], $this->names($payload));
    }

    /**
     * The sort of the custom filter decides first, the view filter's breaks ties.
     */
    public function test_sort_of_the_custom_filter_comes_first(): void {
        $state = $this->page(['customfilterid' => $this->customfilter->id, 'cfapply' => 1,
            'cf_sort' => (string) $this->ids['Count'], 'cf_sortdir' => '1']);
        $this->assertSame(['banana a', 'apple a'], $this->names($state, false));

        $filter = new datalynx_filter((object) ['id' => 0, 'dataid' => $this->dlx->id(), 'customsort' => serialize([7 => 0])]);
        $filter->prepend_sort_options([9 => 1]);
        $this->assertSame([9 => 1, 7 => 0], serialized::to_array($filter->customsort));
    }

    /**
     * On the web, the search a custom filter carries in the URL to the next page narrows the
     * forced filter, but only for its own open fields: a fixed choice or another field in the URL
     * changes nothing.
     */
    public function test_web_url_search_narrows_only_by_open_fields(): void {
        $search = fn(array $criteria): string => urldecode(datalynx_filter_manager::get_search_url_query($criteria));
        $title = [$this->ids['Title'] => ['AND' => [['', 'LIKE', 'apple']]]];

        $_GET = ['cfilter' => (string) $this->customfilter->id, 'usearch' => $search($title)];
        $this->assertSame(['apple a'], $this->web_names());

        $_GET['usearch'] = $search([$this->ids['Kind'] => ['AND' => [['', 'ANY_OF', ['2']]]]]);
        $this->assertSame(['apple a', 'banana a'], $this->web_names(), 'the kind is fixed');

        $_GET['usearch'] = $search([$this->ids['Note'] => ['AND' => [['', 'LIKE', 'yellow']]]]);
        $this->assertSame(['apple a', 'banana a'], $this->web_names(), 'the note is no field of the custom filter');

        $_GET = ['usearch' => $search($title)];
        $this->assertSame(['apple a', 'banana a'], $this->web_names(), 'without the custom filter the view ignores the URL');
    }

    /**
     * The search in the URL comes back as it was: every criterion of a field and values of several
     * parts, such as the addresses of a route and a day with its tolerance. The former format of
     * links still reads.
     */
    public function test_url_search_keeps_its_criteria(): void {
        $criteria = [
            22 => ['AND' => [['', 'UPCOMING', ''], ['', '', ['date' => '1795993200', 'minute' => '', 'tolerance' => '1440']]]],
            20 => ['AND' => [['', '', ['fromaddress' => 'Wien, Österreich', 'fromlat' => '48.208354', 'radius' => '5']]]],
            19 => ['AND' => [['', 'ANY_OF', ['1', '2']]]],
        ];
        $query = urldecode(datalynx_filter_manager::get_search_url_query($criteria));
        $this->assertSame($criteria, datalynx_filter_manager::get_search_options_from_query($query));
        $this->assertNull(datalynx_filter_manager::get_search_url_query([]));

        $this->assertSame(
            [7 => ['AND' => [['', 'LIKE', 'apple']]]],
            datalynx_filter_manager::get_search_options_from_query('7:AND:,LIKE,apple')
        );
    }

    /**
     * After a custom filter search on the web, the entries the page loads by AJAX are narrowed the
     * same way, also where the view forces its filter: the request names the custom filter and
     * carries what it added. Without it, the forced view drops the criteria of the request.
     */
    public function test_web_entries_loaded_by_ajax_keep_the_custom_filter_search(): void {
        $title = [$this->ids['Title'] => ['AND' => [['', 'LIKE', 'apple']]]];
        $_GET = ['cfilter' => (string) $this->customfilter->id,
            'usearch' => urldecode(datalynx_filter_manager::get_search_url_query($title))];
        $view = (new datalynx($this->dlx->id()))->get_view('grid', $this->viewid);
        $args = (new \ReflectionMethod($view, 'get_view_browser_arguments'))->invoke($view);
        $_GET = [];

        $this->assertSame((int) $this->customfilter->id, $args['cfilter']);
        $this->assertSame($title, json_decode($args['customsearch'], true), 'only what the custom filter added');
        $this->assertSame(['apple a'], $this->ajax_names($args));

        unset($args['cfilter']);
        $this->assertSame(['apple a', 'banana a'], $this->ajax_names($args), 'a forced view ignores criteria alone');

        // Neither does the custom filter of the request widen the forced filter.
        $args['cfilter'] = $this->customfilter->id;
        $args['customsearch'] = json_encode([$this->ids['Kind'] => ['AND' => [['', 'ANY_OF', ['2']]]]]);
        $this->assertSame(['apple a', 'banana a'], $this->ajax_names($args), 'the kind is fixed');
    }

    /**
     * A custom filter id the view does not offer is no custom filter search: the forced view
     * drops the request's search, criteria and sort with it.
     */
    public function test_unknown_custom_filter_id_does_not_open_a_forced_view(): void {
        $args = [
            'cfilter' => 999999,
            'search' => 'apple',
            'customsearch' => json_encode([$this->ids['Note'] => ['OR' => [['', 'LIKE', 'red']]]]),
        ];
        $this->assertSame(['apple a', 'banana a'], $this->ajax_names($args));
    }

    /**
     * The web form of the custom filter shows the fixed choice as text, and the view's template
     * shows the form although the view forces its filter.
     */
    public function test_web_form_shows_the_fixed_choice(): void {
        $view = $this->dlx->get_view('grid', $this->viewid, false);
        $form = $this->dlx->get_filter_manager()->get_customfilter_frontend_form($view->get_filter(), $view, $this->customfilter);
        $html = implode('', array_column($form->export_for_template()->searchfields, 'html'));

        $this->assertStringContainsString('datalynx-customfilter-fixed', $html);
        $this->assertStringNotContainsString('cf_' . $this->ids['Kind'] . '"', $html);
        $this->assertStringContainsString('cf_' . $this->ids['Title'], $html);

        $section = $view->get_section_html([]);
        $this->assertStringContainsString('datalynx-customfilter-fixed', $section);
    }

    /**
     * A saved filter whitelist does not block the custom filter: it narrows the chosen filter.
     */
    public function test_custom_filter_works_with_a_permitted_filters_list(): void {
        global $DB;
        $onlyb = $this->add_mobile_filter($this->dlx, 'Only B', [
            'customsearch' => serialize([$this->ids['Kind'] => ['AND' => [['', 'ANY_OF', ['2']]]]]),
        ]);
        $DB->set_field('datalynx_views', 'permittedfilters', json_encode([$onlyb]), ['id' => $this->viewid]);
        \mod_datalynx\local\definition_cache::invalidate($this->dlx->id());
        $this->dlx = new datalynx($this->dlx->id());

        $title = 'cf_' . $this->ids['Title'];
        $state = $this->page([
            'filterid' => $onlyb, 'customfilterid' => $this->customfilter->id, 'cfapply' => 1, $title => 'apple',
        ]);
        $this->assertSame(['apple b'], $this->names($state));
        $kind = array_column($state['customfilter']['controls'], null, 'key')[(string) $this->ids['Kind']];
        $this->assertSame('B', $kind['fixed']);
    }

    /**
     * The app gets the place of the custom filter in the view template as a part of its own.
     */
    public function test_app_parts_mark_the_custom_filter(): void {
        $html = '<p>a</p>##customfilter:Find##<p>b</p>##customfilter:Other##';
        $parts = (new app_links($this->dlx))->parts($html, true, ['Find' => 7]);

        $this->assertSame([7], array_values(array_filter(array_column($parts, 'customfilter'))));
        $this->assertCount(3, $parts);
    }

    /**
     * Narrowing keeps the filter's criteria on the same field and adds a criterion only once.
     */
    public function test_narrow_search_options(): void {
        $filter = new datalynx_filter((object) ['id' => 0, 'dataid' => 1, 'customsearch' => serialize([
            5 => ['AND' => [['', 'ANY_OF', ['1']]], 'OR' => [['', '=', 2]]],
        ])]);
        $filter->narrow_search_options([
            5 => ['AND' => [['', 'ANY_OF', [1]], ['', 'LIKE', 'x']]],
            6 => ['AND' => [['', 'LIKE', 'y']]],
        ]);

        $this->assertSame([
            5 => ['AND' => [['', 'ANY_OF', ['1']], ['', 'LIKE', 'x']], 'OR' => [['', '=', 2]]],
            6 => ['AND' => [['', 'LIKE', 'y']]],
        ], serialized::to_array($filter->customsearch));
    }

    /**
     * The page state of the app for arguments of the view "Find".
     *
     * @param array $args
     * @return array
     */
    private function page(array $args): array {
        $result = mobile::mobile_course_view(array_map('strval', $args + [
            'cmid' => $this->dlx->cm->id, 'courseid' => $this->course->id, 'viewid' => $this->viewid,
        ]));

        return json_decode($result['otherdata']['state'], true);
    }

    /**
     * The entries the web view lists with the request parameters in $_GET.
     *
     * @return string[]
     */
    private function web_names(): array {
        $view = (new datalynx($this->dlx->id()))->get_view('grid', $this->viewid);
        $entries = new \mod_datalynx\local\datalynx_entries($view->get_dlx(), $view->get_filter());
        $entries->set_content();

        return $this->names(['entries' => array_map(fn($id) => ['id' => $id], array_keys($entries->entries() ?: []))]);
    }

    /**
     * The entries the grid browse service lists for the arguments of a page.
     *
     * @param array $args
     * @return string[]
     */
    private function ajax_names(array $args): array {
        $params = array_map(fn($value) => is_int($value) ? $value : (string) $value, $args);
        $manager = new \mod_datalynx\local\view\manager\grid_view_manager();
        $options = \mod_datalynx\external\browse_request::filter_options($params, $this->dlx);
        $view = $manager->open_view($this->dlx, $this->viewid, $options);
        $entries = $manager->load_entries($view);

        return $this->names(['entries' => array_map(fn($id) => ['id' => $id], array_keys($entries->entries() ?: []))]);
    }

    /**
     * The entry names of a page state, sorted by name unless the order is asked for.
     *
     * @param array $state
     * @param bool $sort
     * @return string[]
     */
    private function names(array $state, bool $sort = true): array {
        $names = array_flip($this->entries);
        $listed = array_map(fn($entry) => $names[(int) $entry['id']], $state['entries']);
        if ($sort) {
            sort($listed);
        }

        return $listed;
    }
}
