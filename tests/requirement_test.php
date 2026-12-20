<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace auth_passkeys;

use auth_passkeys\local\passkeys;
use auth_passkeys\local\requirement;

/**
 * Tests for asking people in selected roles to add a passkey.
 *
 * @package    auth_passkeys
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \auth_passkeys\local\requirement
 * @covers     ::auth_passkeys_after_require_login
 */
final class requirement_test extends \advanced_testcase {
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest();
        $CFG->auth = 'email,passkeys';
        $CFG->sitepolicyhandler = '';
    }

    /**
     * A person with a role in a category only, while that role needs a passkey.
     *
     * @return \stdClass The user.
     */
    private function reviewer(): \stdClass {
        $generator = $this->getDataGenerator();
        $role = $generator->create_role(['shortname' => 'reviewer']);
        $user = $generator->create_user();
        $category = $generator->create_category();
        role_assign($role, $user->id, \context_coursecat::instance($category->id));
        set_config('requiredroles', "admin,$role", 'auth_passkeys');
        return $user;
    }

    /**
     * Add a passkey for a user.
     *
     * @param \stdClass $user
     * @return \stdClass The passkey.
     */
    private function add_passkey(\stdClass $user): \stdClass {
        return $this->getDataGenerator()->get_plugin_generator('auth_passkeys')
            ->create_passkey(['userid' => $user->id, 'name' => 'Laptop']);
    }

    /**
     * Open a page as the current user.
     *
     * @return bool Whether it led to the Passkeys page.
     */
    private function page_redirects(): bool {
        try {
            requirement::check(false);
        } catch (\moodle_exception $e) {
            $this->assertSame('redirecterrordetected', $e->errorcode);
            return true;
        }
        return false;
    }

    public function test_nobody_needs_a_passkey_by_default(): void {
        $this->assertFalse(requirement::applies_to(get_admin()));
        $this->assertFalse(requirement::applies_to($this->getDataGenerator()->create_user()));
        $this->assertNull(get_user_preferences(requirement::PREFERENCE, null, get_admin()));
    }

    public function test_who_needs_a_passkey(): void {
        $reviewer = $this->reviewer();
        $this->assertTrue(requirement::applies_to($reviewer));
        $this->assertTrue(requirement::applies_to(get_admin()));
        $this->assertFalse(requirement::applies_to($this->getDataGenerator()->create_user()));

        // Accounts that cannot use passkeys are never asked for one.
        set_config('authmethods', 'email', 'auth_passkeys');
        $this->assertFalse(requirement::applies_to($reviewer));
    }

    public function test_grace_period_starts_when_first_asked(): void {
        $user = $this->reviewer();
        $this->assertSame(requirement::REMIND, requirement::state($user));
        $this->assertEqualsWithDelta(time() + requirement::DEFAULT_GRACE, requirement::deadline($user->id), 5);

        set_user_preference(requirement::PREFERENCE, time() - requirement::DEFAULT_GRACE - 1, $user);
        $this->assertSame(requirement::ENFORCE, requirement::state($user));

        $this->add_passkey($user);
        $this->assertSame(requirement::NONE, requirement::state($user));
        $this->assertSame('', requirement::message($user));
    }

    public function test_no_grace_period(): void {
        $user = $this->reviewer();
        set_config('requiredgrace', 0, 'auth_passkeys');
        $this->assertSame(requirement::ENFORCE, requirement::state($user));
    }

    public function test_one_reminder_per_session(): void {
        $this->setUser($this->reviewer());
        $this->assertFalse($this->page_redirects());
        $this->assertFalse($this->page_redirects());
        $notifications = \core\notification::fetch();
        $this->assertCount(1, $notifications);
        $this->assertStringContainsString('/auth/passkeys/manage.php', $notifications[0]->get_message());
    }

    public function test_pages_lead_to_the_passkeys_page_until_one_is_added(): void {
        $user = $this->reviewer();
        set_config('requiredgrace', 0, 'auth_passkeys');
        $this->setUser($user);
        $this->assertTrue($this->page_redirects());

        $passkey = $this->add_passkey($user);
        $this->assertFalse($this->page_redirects());

        // Removing the only passkey asks again, in the same session.
        passkeys::remove($user->id, $passkey->id);
        $this->assertTrue($this->page_redirects());
    }

    public function test_pages_that_stay_open(): void {
        global $SCRIPT;
        $this->setUser($this->reviewer());
        set_config('requiredgrace', 0, 'auth_passkeys');
        requirement::check(true);

        $before = $SCRIPT;
        $SCRIPT = '/auth/passkeys/manage.php';
        $this->assertFalse($this->page_redirects());
        $SCRIPT = $before;
        $this->assertTrue($this->page_redirects());
    }

    public function test_other_steps_come_first(): void {
        $user = $this->reviewer();
        set_config('requiredgrace', 0, 'auth_passkeys');

        $this->setUser($user);
        set_user_preference('auth_forcepasswordchange', 1);
        $this->assertFalse($this->page_redirects());
        unset_user_preference('auth_forcepasswordchange');
        $this->assertTrue($this->page_redirects());

        // Multi-factor authentication that is still open.
        set_config('enabled', 1, 'tool_mfa');
        set_config('enabled', 1, 'factor_email');
        $this->assertFalse($this->page_redirects());
        set_config('enabled', 0, 'tool_mfa');

        // An admin logged in as this person.
        $this->setAdminUser();
        \core\session\manager::loginas($user->id, \context_system::instance());
        $this->assertFalse($this->page_redirects());
    }
}
