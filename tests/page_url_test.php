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
use mod_datalynx\local\page_url;
use moodle_url;

/**
 * The page URL of a view keeps what the view shows and never an action (#349): Moodle's language
 * menu, the return after a login and block links are built from it.
 *
 * @package    mod_datalynx
 * @copyright  2026 Wunderbyte GmbH
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_datalynx\local\page_url
 * @covers     \mod_datalynx\datalynx::set_page
 * @covers     \mod_datalynx\local\datalynx_entries
 */
final class page_url_test extends advanced_testcase {
    use mobile_test_trait;

    /** @var array the request parameters of a step form with an open entry, plus actions */
    private const REQUEST = [
        'editentries' => '77', 'eids' => '77', 'page' => '2', 'cfilter' => '5', 'usearch' => 'abc',
        'delete' => '77', 'approve' => '77', 'confirmed' => '1', 'sesskey' => 'x', 'update' => '77',
        'returnurl' => '/mod/datalynx/view.php?d=1',
    ];

    #[\Override]
    protected function tearDown(): void {
        $_GET = [];
        $_POST = [];
        parent::tearDown();
    }

    /**
     * The parameters of a URL.
     *
     * @param moodle_url $url
     * @return array
     */
    private static function params(moodle_url $url): array {
        $params = $url->params();
        ksort($params);
        return $params;
    }

    /**
     * A view keeps the entries, page and search of the request; actions and empty values are left out.
     */
    public function test_view_keeps_what_it_shows(): void {
        $_GET = self::REQUEST + ['new' => '0', 'users' => ''];

        $url = page_url::build('view', ['d' => 6, 'view' => 55]);

        $this->assertStringEndsWith('/mod/datalynx/view.php', $url->get_path(false));
        $this->assertSame(
            [
                'cfilter' => '5', 'd' => '6', 'editentries' => '77', 'eids' => '77', 'page' => '2',
                'usearch' => 'abc', 'view' => '55',
            ],
            self::params($url)
        );
    }

    /**
     * The block editing switch is kept only when the request has it.
     */
    public function test_edit_only_when_given(): void {
        $this->assertArrayNotHasKey('edit', page_url::build('view', ['d' => 6])->params());
        $this->assertSame('1', page_url::build('view', ['d' => 6], 1)->get_param('edit'));
        $this->assertSame('0', page_url::build('view', ['d' => 6], 0)->get_param('edit'));
    }

    /**
     * Management pages show no entries and keep only their own parameters.
     */
    public function test_management_page_has_no_view_state(): void {
        $_GET = self::REQUEST;
        $url = page_url::build('field/index', ['d' => 6]);
        $this->assertStringEndsWith('/mod/datalynx/field/index.php', $url->get_path(false));
        $this->assertSame(['d' => '6'], self::params($url));
    }

    /**
     * set_page() gives Moodle that URL: the language menu links back to the open entry.
     */
    public function test_set_page_sets_the_page_url(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        [, $dlx] = $this->create_mobile_instance();
        $_GET = self::REQUEST;

        $dlx->set_page('view', ['urlparams' => (object) ['d' => $dlx->id(), 'view' => 55]], true);

        $params = $PAGE->url->params();
        $this->assertSame('77', $params['editentries'] ?? null);
        $this->assertSame('77', $params['eids'] ?? null);
        foreach (['edit', 'delete', 'approve', 'confirmed', 'sesskey', 'update', 'returnurl'] as $name) {
            $this->assertArrayNotHasKey($name, $params, $name);
        }
    }

    /**
     * An action on entries confirmed from a page with an open edit form runs without that form.
     */
    public function test_action_confirmation_leaves_the_edit_form(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        [, $dlx] = $this->create_mobile_instance();
        $_GET = ['editentries' => '77', 'eids' => '77', 'page' => '2'];
        $dlx->set_page('view', ['urlparams' => (object) ['d' => $dlx->id()]], true);

        $continue = page_url::without_open_entries($PAGE->url);
        $this->assertNull($continue->get_param('editentries'));
        $this->assertSame('77', $continue->get_param('eids'));
        $this->assertSame('77', $PAGE->url->get_param('editentries'), 'the page URL itself is unchanged');

        $entries = new local\datalynx_entries($dlx);
        $method = new \ReflectionMethod($entries, 'print_action_confirmation');
        ob_start();
        $method->invoke($entries, 'delete', [77 => (object) ['id' => 77]]);
        $html = ob_get_clean();
        // Continue is the form with the action; Cancel returns to what was shown, edit form included.
        $this->assertGreaterThanOrEqual(2, preg_match_all('~<form\b.*?</form>~s', $html, $forms));
        $continue = array_values(array_filter($forms[0], fn($form) => str_contains($form, 'name="delete"')));
        $cancel = array_values(array_filter($forms[0], fn($form) => !str_contains($form, 'name="delete"')));
        $this->assertCount(1, $continue);
        $this->assertStringContainsString('name="delete" value="77"', $continue[0]);
        $this->assertStringNotContainsString('name="editentries"', $continue[0]);
        $this->assertStringContainsString('name="editentries" value="77"', $cancel[0]);
    }
}
