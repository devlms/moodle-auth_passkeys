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

use auth_passkeys\local\login_failed;
use auth_passkeys\local\passkeys;
use auth_passkeys\tests\software_authenticator;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/fixtures/software_authenticator.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\auth_passkeys\local\passkeys::class)]
/**
 * Tests for registering passkeys and signing in with them, against the real WebAuthn library.
 *
 * @package    auth_passkeys
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \auth_passkeys\local\passkeys
 */
final class passkeys_test extends \advanced_testcase {
    /** @var string The origin PHPUnit's wwwroot gives (https://www.example.com/moodle). */
    private const ORIGIN = 'https://www.example.com';

    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest();
        $CFG->auth = 'email,passkeys';
        \core\session\manager::init_empty_session();
    }

    /**
     * Options as the browser gets them: JSON, decoded.
     *
     * @param \stdClass $options
     * @return \stdClass
     */
    private static function as_browser(\stdClass $options): \stdClass {
        return json_decode(json_encode($options));
    }

    /**
     * Register a new software passkey for a user.
     *
     * @param \stdClass $user
     * @param int $counter Starting counter.
     * @return software_authenticator
     */
    private function register(\stdClass $user, int $counter = 0): software_authenticator {
        $authenticator = new software_authenticator($counter);
        $this->setUser($user);
        $response = $authenticator->create(self::as_browser(passkeys::registration_options($user)), self::ORIGIN);
        passkeys::register($user, $response, 'Laptop');
        $this->setUser(null);
        return $authenticator;
    }

    /**
     * Sign in with a passkey and return the refusal reason, or null when it worked.
     *
     * @param software_authenticator $authenticator
     * @param array $flags Overrides for the authenticator.
     * @param string $origin Origin the browser reports.
     * @return string|null
     */
    private function refusal(software_authenticator $authenticator, array $flags = [], string $origin = self::ORIGIN): ?string {
        $response = $authenticator->get(self::as_browser(passkeys::login_options()), $origin, $flags);
        try {
            passkeys::verify_login($response);
            return null;
        } catch (login_failed $e) {
            return $e->why;
        }
    }

    public function test_register_then_sign_in(): void {
        global $DB;
        $user = $this->getDataGenerator()->create_user();
        $authenticator = $this->register($user);

        $saved = passkeys::list_for_user($user->id);
        $this->assertCount(1, $saved);
        $this->assertSame('Laptop', reset($saved)->name);
        $this->assertNull(reset($saved)->timelastused);

        $response = $authenticator->get(self::as_browser(passkeys::login_options()), self::ORIGIN);
        $signedin = passkeys::verify_login($response);
        $this->assertEquals($user->id, $signedin->id);
        $this->assertNotEmpty($DB->get_field('auth_passkeys_cred', 'timelastused', ['userid' => $user->id]));
    }

    public function test_login_options_ask_for_any_passkey_with_user_verification(): void {
        $options = self::as_browser(passkeys::login_options());
        $this->assertSame('www.example.com', $options->publicKey->rpId);
        $this->assertSame('required', $options->publicKey->userVerification);
        $this->assertTrue(empty($options->publicKey->allowCredentials));
    }

    public function test_registration_options_ask_for_a_discoverable_verified_passkey(): void {
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $options = self::as_browser(passkeys::registration_options($user));
        $this->assertSame('required', $options->publicKey->authenticatorSelection->residentKey);
        $this->assertSame('required', $options->publicKey->authenticatorSelection->userVerification);
        // The user handle is not the user id and stays the same for the same user.
        $this->assertNotSame((string) $user->id, software_authenticator::b64d($options->publicKey->user->id));
        $again = self::as_browser(passkeys::registration_options($user));
        $this->assertSame($options->publicKey->user->id, $again->publicKey->user->id);
    }

    public function test_a_challenge_works_once(): void {
        $user = $this->getDataGenerator()->create_user();
        $authenticator = $this->register($user);
        $response = $authenticator->get(self::as_browser(passkeys::login_options()), self::ORIGIN);
        passkeys::verify_login($response);

        $this->expectException(login_failed::class);
        passkeys::verify_login($response);
    }

    public function test_an_expired_challenge_is_refused(): void {
        global $SESSION;
        $user = $this->getDataGenerator()->create_user();
        $authenticator = $this->register($user);
        $response = $authenticator->get(self::as_browser(passkeys::login_options()), self::ORIGIN);
        $SESSION->auth_passkeys_challenge['time'] -= passkeys::TIMEOUT + 1;
        try {
            passkeys::verify_login($response);
            $this->fail('An old challenge was accepted');
        } catch (login_failed $e) {
            $this->assertSame('expired', $e->why);
        }
    }

    public function test_a_registration_challenge_cannot_sign_in(): void {
        $user = $this->getDataGenerator()->create_user();
        $authenticator = $this->register($user);
        $this->setUser($user);
        $options = self::as_browser(passkeys::registration_options($user));
        $this->setUser(null);
        $options->publicKey->rpId = $options->publicKey->rp->id;
        $response = $authenticator->get($options, self::ORIGIN);
        try {
            passkeys::verify_login($response);
            $this->fail('A registration challenge signed someone in');
        } catch (login_failed $e) {
            $this->assertSame('expired', $e->why);
        }
    }

    public function test_another_origin_is_refused(): void {
        $user = $this->getDataGenerator()->create_user();
        $authenticator = $this->register($user);
        $this->assertSame('notverified', $this->refusal($authenticator, [], 'https://evil.example.org'));
        // The library only checks that the host ends with the RP id; the site's origin must match exactly.
        $this->assertSame('notverified', $this->refusal($authenticator, [], 'https://evilwww.example.com'));
        $this->assertSame('notverified', $this->refusal($authenticator, [], 'http://www.example.com'));
        $this->assertNull($this->refusal($authenticator));
    }

    public function test_another_rp_id_is_refused(): void {
        $user = $this->getDataGenerator()->create_user();
        $authenticator = $this->register($user);
        $this->assertSame('notverified', $this->refusal($authenticator, ['rpid' => 'evil.example.org']));
    }

    public function test_user_verification_is_required(): void {
        $user = $this->getDataGenerator()->create_user();
        $authenticator = $this->register($user);
        $this->assertSame('notverified', $this->refusal($authenticator, ['uv' => false]));

        $other = new software_authenticator();
        $this->setUser($user);
        $response = $other->create(self::as_browser(passkeys::registration_options($user)), self::ORIGIN, ['uv' => false]);
        try {
            passkeys::register($user, $response, 'Key without PIN');
            $this->fail('A passkey without user verification was registered');
        } catch (login_failed $e) {
            $this->assertSame('notverified', $e->why);
        }
        $this->assertCount(1, passkeys::list_for_user($user->id));
    }

    public function test_a_wrong_signature_counts_as_a_failed_login(): void {
        $user = $this->getDataGenerator()->create_user();
        $authenticator = $this->register($user, 5);
        set_config('lockoutthreshold', 5);
        $this->assertNull($this->refusal($authenticator));
        // A cloned key replays an old counter.
        $this->assertSame('notverified', $this->refusal($authenticator, ['counter' => 6]));
        $this->assertEquals(1, get_user_preferences('login_failed_count', 0, $user->id));
    }

    public function test_synced_passkeys_keep_a_zero_counter(): void {
        $user = $this->getDataGenerator()->create_user();
        $authenticator = $this->register($user, 0);
        $this->assertNull($this->refusal($authenticator));
        $this->assertNull($this->refusal($authenticator));
    }

    public function test_an_unknown_passkey_is_refused(): void {
        $this->assertSame('notregistered', $this->refusal(new software_authenticator()));
    }

    public function test_a_user_handle_of_someone_else_is_refused(): void {
        $user = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $authenticator = $this->register($user);
        $otherkey = $this->register($other);
        $this->assertSame('notregistered', $this->refusal($authenticator, ['userhandle' => $otherkey->userhandle]));
    }

    public function test_accounts_that_cannot_use_passkeys_are_refused(): void {
        global $DB;
        $user = $this->getDataGenerator()->create_user();
        $authenticator = $this->register($user);

        $DB->set_field('user', 'suspended', 1, ['id' => $user->id]);
        $this->assertSame('cannotuse', $this->refusal($authenticator));
        $DB->set_field('user', 'suspended', 0, ['id' => $user->id]);

        $DB->set_field('user', 'auth', 'nologin', ['id' => $user->id]);
        $this->assertSame('cannotuse', $this->refusal($authenticator));
        // Even if the setting lists it, "No login" means no login.
        set_config('authmethods', 'manual,email,nologin', 'auth_passkeys');
        $this->assertSame('cannotuse', $this->refusal($authenticator));
        unset_config('authmethods', 'auth_passkeys');

        // Email signup is allowed by default but not enabled on this site.
        $DB->set_field('user', 'auth', 'email', ['id' => $user->id]);
        set_config('auth', 'passkeys');
        $this->assertSame('cannotuse', $this->refusal($authenticator));
        set_config('auth', 'email,passkeys');
        $this->assertNull($this->refusal($authenticator));

        // The admin narrows the methods to manual accounts only.
        set_config('authmethods', 'manual', 'auth_passkeys');
        $this->assertSame('cannotuse', $this->refusal($authenticator));
        $DB->set_field('user', 'auth', 'manual', ['id' => $user->id]);
        $this->assertNull($this->refusal($authenticator));

        $DB->set_field('user', 'confirmed', 0, ['id' => $user->id]);
        $this->assertSame('cannotuse', $this->refusal($authenticator));
        $DB->set_field('user', 'confirmed', 1, ['id' => $user->id]);

        $role = $DB->get_field('role', 'id', ['shortname' => 'user']);
        assign_capability('auth/passkeys:use', CAP_PROHIBIT, $role, \context_system::instance()->id, true);
        $this->assertSame('cannotuse', $this->refusal($authenticator));
    }

    public function test_the_plugin_must_be_enabled(): void {
        $user = $this->getDataGenerator()->create_user();
        $authenticator = $this->register($user);
        set_config('auth', 'email');
        $this->assertSame('cannotuse', $this->refusal($authenticator));
    }

    public function test_a_locked_account_is_refused(): void {
        $user = $this->getDataGenerator()->create_user();
        $authenticator = $this->register($user);
        set_config('lockoutthreshold', 3);
        login_lock_account($user);
        $this->assertSame('locked', $this->refusal($authenticator));
    }

    public function test_a_failed_sign_in_is_logged(): void {
        $user = $this->getDataGenerator()->create_user();
        $authenticator = $this->register($user);
        $sink = $this->redirectEvents();
        $this->refusal($authenticator, ['uv' => false]);
        $events = array_filter($sink->get_events(), fn($e) => $e instanceof \core\event\user_login_failed);
        $this->assertCount(1, $events);
        $this->assertEquals($user->id, reset($events)->userid);
    }

    public function test_no_registration_while_logged_in_as_someone(): void {
        $admin = get_admin();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($admin);
        \core\session\manager::loginas($user->id, \context_system::instance());
        $this->expectException(login_failed::class);
        passkeys::registration_options($user);
    }

    public function test_no_registration_for_someone_else(): void {
        $user = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $this->setUser($other);
        $this->expectException(login_failed::class);
        passkeys::registration_options($user);
    }

    public function test_no_registration_for_accounts_from_elsewhere(): void {
        $user = $this->getDataGenerator()->create_user(['auth' => 'nologin']);
        $this->setUser($user);
        $this->assertFalse(passkeys::user_can_use($user));
        $this->expectException(login_failed::class);
        passkeys::registration_options($user);
    }

    public function test_registration_needs_the_matching_challenge(): void {
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $authenticator = new software_authenticator();
        $options = self::as_browser(passkeys::registration_options($user));
        $response = $authenticator->create($options, self::ORIGIN);
        passkeys::login_options();
        try {
            passkeys::register($user, $response, 'Laptop');
            $this->fail('Registered with a sign-in challenge');
        } catch (login_failed $e) {
            $this->assertSame('expired', $e->why);
        }
    }

    public function test_existing_passkeys_are_excluded_and_cannot_be_added_twice(): void {
        $user = $this->getDataGenerator()->create_user();
        $authenticator = $this->register($user);
        $this->setUser($user);
        $options = self::as_browser(passkeys::registration_options($user));
        $this->assertSame(
            software_authenticator::b64e($authenticator->credentialid),
            $options->publicKey->excludeCredentials[0]->id
        );

        $response = $authenticator->create($options, self::ORIGIN);
        $this->expectException(login_failed::class);
        passkeys::register($user, $response, 'Again');
    }

    public function test_names_are_cleaned_and_required(): void {
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $authenticator = new software_authenticator();
        $response = $authenticator->create(self::as_browser(passkeys::registration_options($user)), self::ORIGIN);
        $record = passkeys::register($user, $response, "  <b>Phone</b>\n ");
        $this->assertSame('Phone', $record->name);

        $second = new software_authenticator();
        $response = $second->create(self::as_browser(passkeys::registration_options($user)), self::ORIGIN);
        $record = passkeys::register($user, $response, '   ');
        $this->assertNotEmpty($record->name);
    }

    public function test_remove_only_your_own(): void {
        $user = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $this->register($user);
        $this->register($other);
        $mine = array_values(passkeys::list_for_user($user->id))[0];
        $theirs = array_values(passkeys::list_for_user($other->id))[0];

        $sink = $this->redirectEvents();
        passkeys::remove($user->id, $mine->id);
        $this->assertCount(0, passkeys::list_for_user($user->id));
        $events = $sink->get_events();
        $this->assertInstanceOf(\auth_passkeys\event\passkey_removed::class, reset($events));
        $this->assertEquals($user->id, reset($events)->relateduserid);

        $this->expectException(\dml_missing_record_exception::class);
        passkeys::remove($user->id, $theirs->id);
    }

    public function test_registering_triggers_an_event(): void {
        $user = $this->getDataGenerator()->create_user();
        $sink = $this->redirectEvents();
        $this->register($user);
        $events = array_values(array_filter(
            $sink->get_events(),
            fn($e) => $e instanceof \auth_passkeys\event\passkey_added
        ));
        $this->assertCount(1, $events);
        $this->assertEquals($user->id, $events[0]->relateduserid);
    }

    public function test_deleting_a_user_deletes_their_passkeys(): void {
        global $DB;
        $user = $this->getDataGenerator()->create_user();
        $this->register($user);
        delete_user($user);
        $this->assertFalse($DB->record_exists('auth_passkeys_cred', ['userid' => $user->id]));
    }

    public function test_only_secure_sites_offer_passkeys(): void {
        global $CFG;
        $this->assertTrue(passkeys::secure_origin());
        $CFG->wwwroot = 'http://moodle.example.com';
        $this->assertFalse(passkeys::secure_origin());
        $CFG->wwwroot = 'http://localhost:8000';
        $this->assertTrue(passkeys::secure_origin());
    }

    public function test_login_page_button(): void {
        global $CFG;
        $auth = get_auth_plugin('passkeys');
        $buttons = $auth->loginpage_idp_list('/course/view.php?id=2');
        $this->assertCount(1, $buttons);
        $this->assertStringContainsString('/auth/passkeys/login.php', $buttons[0]['url']->out(false));

        $CFG->wwwroot = 'http://moodle.example.com';
        $this->assertSame([], $auth->loginpage_idp_list('/'));
    }

    public function test_the_plugin_never_accepts_a_password(): void {
        $user = $this->getDataGenerator()->create_user(['password' => 'Secret-123']);
        $this->assertFalse(get_auth_plugin('passkeys')->user_login($user->username, 'Secret-123'));
    }
}
