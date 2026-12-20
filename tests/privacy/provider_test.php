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

namespace auth_passkeys\privacy;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;

/**
 * Privacy tests for auth_passkeys.
 *
 * @package    auth_passkeys
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \auth_passkeys\privacy\provider
 */
final class provider_test extends provider_testcase {
    /**
     * Two users with passkeys.
     *
     * @return array [$user, $other]
     */
    private function setup_passkeys(): array {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('auth_passkeys');
        $user = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $generator->create_passkey(['userid' => $user->id, 'name' => 'Work laptop', 'timelastused' => time()]);
        $generator->create_passkey(['userid' => $user->id, 'name' => 'Phone']);
        $generator->create_passkey(['userid' => $other->id, 'name' => 'Tablet']);
        return [$user, $other];
    }

    public function test_contexts_and_users(): void {
        [$user] = $this->setup_passkeys();
        $context = \context_user::instance($user->id);
        $this->assertEquals([$context->id], provider::get_contexts_for_userid($user->id)->get_contextids());

        $userlist = new userlist($context, 'auth_passkeys');
        provider::get_users_in_context($userlist);
        $this->assertEquals([$user->id], $userlist->get_userids());
    }

    public function test_export_gives_names_and_dates_not_keys(): void {
        [$user] = $this->setup_passkeys();
        $context = \context_user::instance($user->id);
        $this->export_context_data_for_user($user->id, $context, 'auth_passkeys');
        $data = writer::with_context($context)->get_data([get_string('passkeys', 'auth_passkeys')]);
        $this->assertCount(2, $data->passkeys);
        $this->assertEqualsCanonicalizing(['Work laptop', 'Phone'], array_column($data->passkeys, 'name'));
        $this->assertStringNotContainsString('PUBLIC KEY', json_encode($data));
    }

    public function test_export_gives_when_a_passkey_was_first_required(): void {
        [$user, $other] = $this->setup_passkeys();
        set_user_preference(\auth_passkeys\local\requirement::PREFERENCE, 1796000000, $user);
        provider::export_user_preferences($user->id);
        provider::export_user_preferences($other->id);
        $exported = writer::with_context(\context_system::instance())->get_user_preferences('auth_passkeys');
        $this->assertSame(
            \core_privacy\local\request\transform::datetime(1796000000),
            $exported->{\auth_passkeys\local\requirement::PREFERENCE}->value
        );
    }

    public function test_delete_for_user_keeps_others(): void {
        global $DB;
        [$user, $other] = $this->setup_passkeys();
        $context = \context_user::instance($user->id);
        provider::delete_data_for_user(new approved_contextlist($user, 'auth_passkeys', [$context->id]));
        $this->assertEquals(0, $DB->count_records('auth_passkeys_cred', ['userid' => $user->id]));
        $this->assertEquals(1, $DB->count_records('auth_passkeys_cred', ['userid' => $other->id]));
    }

    public function test_delete_for_users_and_context(): void {
        global $DB;
        [$user, $other] = $this->setup_passkeys();
        $context = \context_user::instance($user->id);
        provider::delete_data_for_users(new approved_userlist($context, 'auth_passkeys', [$user->id]));
        $this->assertEquals(0, $DB->count_records('auth_passkeys_cred', ['userid' => $user->id]));

        provider::delete_data_for_all_users_in_context(\context_user::instance($other->id));
        $this->assertEquals(0, $DB->count_records('auth_passkeys_cred'));
    }
}
