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

namespace auth_passkeys\local;

use lbuchs\WebAuthn\Binary\ByteBuffer;
use lbuchs\WebAuthn\WebAuthn;
use lbuchs\WebAuthn\WebAuthnException;

/**
 * Registering passkeys and signing in with them.
 *
 * The WebAuthn checks (challenge, origin, RP id, signature, user presence and verification, counter) are done by the
 * lbuchs/webauthn library that Moodle ships for its WebAuthn MFA factor. This class adds what the library leaves to
 * the site: a single-use challenge per purpose, the exact origin, which accounts may use passkeys, lockout, and
 * matching the passkey to its owner.
 *
 * @package    auth_passkeys
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class passkeys {
    /** @var int Seconds a challenge stays valid, and the browser's time limit. */
    public const TIMEOUT = 300;

    /** @var string Auth methods allowed when the admin has not chosen: accounts with Moodle passwords. */
    public const DEFAULT_AUTHMETHODS = 'manual,email';

    /** @var string Session key of the pending challenge. */
    private const SESSIONKEY = 'auth_passkeys_challenge';

    /**
     * Whether this site's address can use passkeys: browsers allow them on https and on localhost only.
     *
     * @return bool
     */
    public static function secure_origin(): bool {
        global $CFG;
        $scheme = parse_url($CFG->wwwroot, PHP_URL_SCHEME);
        return $scheme === 'https' || self::rp_id() === 'localhost';
    }

    /**
     * Whether the plugin is turned on in Manage authentication and the site can use passkeys.
     *
     * @return bool
     */
    public static function enabled(): bool {
        return is_enabled_auth('passkeys') && self::secure_origin();
    }

    /**
     * The relying party id: the site's host name.
     *
     * @return string
     */
    public static function rp_id(): string {
        global $CFG;
        return strtolower((string) parse_url($CFG->wwwroot, PHP_URL_HOST));
    }

    /**
     * The site's origin, scheme://host[:port], which browsers report in client data.
     *
     * @return string
     */
    public static function origin(): string {
        global $CFG;
        $parts = parse_url($CFG->wwwroot);
        return strtolower($parts['scheme'] . '://' . $parts['host']) . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }

    /**
     * Auth methods whose accounts may use passkeys.
     *
     * @return string[]
     */
    public static function allowed_auth_methods(): array {
        $value = get_config('auth_passkeys', 'authmethods');
        if ($value === false) {
            $value = self::DEFAULT_AUTHMETHODS;
        }
        return array_values(array_filter(explode(',', $value)));
    }

    /**
     * Whether this account may add passkeys and sign in with them.
     *
     * The account must sign in with an allowed, enabled method (by default ones with Moodle passwords, so a passkey
     * never goes around LDAP, SAML or OAuth 2 and the account controls there), and be active, confirmed and local.
     *
     * @param \stdClass $user A user record.
     * @return bool
     */
    public static function user_can_use(\stdClass $user): bool {
        global $CFG;
        if (!self::enabled() || empty($user->id) || isguestuser($user) || !empty($user->deleted) || !empty($user->suspended)) {
            return false;
        }
        if (empty($user->confirmed) || $user->mnethostid != $CFG->mnet_localhost_id) {
            return false;
        }
        $auth = empty($user->auth) ? 'manual' : $user->auth;
        if ($auth === 'nologin' || $auth === 'passkeys' || !is_enabled_auth($auth)) {
            return false;
        }
        if (!in_array($auth, self::allowed_auth_methods(), true)) {
            return false;
        }
        return has_capability('auth/passkeys:use', \context_system::instance(), $user->id);
    }

    /**
     * Options for navigator.credentials.create(), for the signed in person adding a passkey to their own account.
     *
     * @param \stdClass $user The account, which must be the signed in user's.
     * @return \stdClass JSON-ready options (binary values as base64url).
     * @throws login_failed When this person may not add a passkey here.
     */
    public static function registration_options(\stdClass $user): \stdClass {
        global $USER;
        // An admin logged in as someone must not plant a passkey on their account.
        if ($user->id != $USER->id || \core\session\manager::is_loggedinas() || !self::user_can_use($user)) {
            throw new login_failed('cannotadd');
        }
        $exclude = [];
        foreach (self::list_for_user($user->id) as $record) {
            $exclude[] = self::b64d($record->credentialid);
        }
        $webauthn = self::webauthn();
        $options = $webauthn->getCreateArgs(
            self::user_handle($user->id),
            $user->username,
            fullname($user),
            self::TIMEOUT,
            true,
            true,
            null,
            $exclude
        );
        self::remember_challenge('register', $webauthn->getChallenge(), $user->id);
        return $options;
    }

    /**
     * Check the browser's answer to create() and save the passkey.
     *
     * @param \stdClass $user The account, which must be the signed in user's.
     * @param array $response clientdata and attestation, base64url.
     * @param string $name The name the person gave the passkey.
     * @return \stdClass The saved record.
     * @throws login_failed When it cannot be saved.
     */
    public static function register(\stdClass $user, array $response, string $name): \stdClass {
        global $DB, $USER;
        $challenge = self::take_challenge('register', $user->id);
        if ($user->id != $USER->id || \core\session\manager::is_loggedinas() || !self::user_can_use($user)) {
            throw new login_failed('cannotadd');
        }
        try {
            $data = self::webauthn()->processCreate(
                self::b64d($response['clientdata'] ?? ''),
                self::b64d($response['attestation'] ?? ''),
                $challenge,
                true,
                true,
                false
            );
            self::check_origin(self::b64d($response['clientdata'] ?? ''));
        } catch (WebAuthnException $e) {
            throw new login_failed('notverified', $e->getMessage());
        }
        $credhash = hash('sha256', $data->credentialId);
        if ($DB->record_exists('auth_passkeys_cred', ['credhash' => $credhash])) {
            throw new login_failed('alreadyadded');
        }
        $name = \core_text::substr(trim(preg_replace('/\s+/u', ' ', clean_param($name, PARAM_TEXT))), 0, 100);
        if ($name === '') {
            $name = get_string('defaultname', 'auth_passkeys', userdate(time(), get_string('strftimedatefullshort', 'langconfig')));
        }
        $record = (object) [
            'userid' => $user->id,
            'credhash' => $credhash,
            'credentialid' => self::b64e($data->credentialId),
            'publickey' => $data->credentialPublicKey,
            'signcount' => (int) $data->signatureCounter,
            'name' => $name,
            'aaguid' => self::aaguid($data->AAGUID ?? ''),
            'timecreated' => time(),
            'timelastused' => null,
        ];
        $record->id = $DB->insert_record('auth_passkeys_cred', $record);
        \auth_passkeys\event\passkey_added::create([
            'objectid' => $record->id,
            'relateduserid' => $user->id,
            'context' => \context_user::instance($user->id),
            'other' => ['name' => $record->name],
        ])->trigger();
        return $record;
    }

    /**
     * Options for navigator.credentials.get(): any passkey of this site, user verification required.
     *
     * @return \stdClass JSON-ready options.
     */
    public static function login_options(): \stdClass {
        $webauthn = self::webauthn();
        $options = $webauthn->getGetArgs([], self::TIMEOUT, true, true, true, true, true, true);
        self::remember_challenge('login', $webauthn->getChallenge(), 0);
        return $options;
    }

    /**
     * Check the browser's answer to get() and find who signs in. Does not start the session.
     *
     * @param array $response id, clientdata, authdata, signature, userhandle, base64url.
     * @return \stdClass The user record to complete the login for.
     * @throws login_failed With the reason, after logging the failed attempt.
     */
    public static function verify_login(array $response): \stdClass {
        global $CFG, $DB;
        // Lockout functions live there, and the sign-in page does not load it otherwise.
        require_once($CFG->libdir . '/authlib.php');
        $challenge = self::take_challenge('login', 0);

        $rawid = self::b64d($response['id'] ?? '');
        $record = $rawid === '' ? false : $DB->get_record('auth_passkeys_cred', ['credhash' => hash('sha256', $rawid)]);
        $user = $record ? $DB->get_record('user', ['id' => $record->userid]) : false;
        if (!$record || !$user) {
            self::log_failure(null, AUTH_LOGIN_NOUSER);
            throw new login_failed('notregistered');
        }
        // The browser returns the user handle the passkey was made with; it must be its owner's.
        if (!hash_equals(self::user_handle($user->id), self::b64d($response['userhandle'] ?? ''))) {
            self::log_failure($user, AUTH_LOGIN_NOUSER);
            throw new login_failed('notregistered');
        }
        if (!self::user_can_use($user)) {
            self::log_failure($user, AUTH_LOGIN_SUSPENDED);
            throw new login_failed('cannotuse');
        }
        if (login_is_lockedout($user)) {
            self::log_failure($user, AUTH_LOGIN_LOCKOUT);
            throw new login_failed('locked');
        }

        $clientdata = self::b64d($response['clientdata'] ?? '');
        $webauthn = self::webauthn();
        try {
            self::check_origin($clientdata);
            $webauthn->processGet(
                $clientdata,
                self::b64d($response['authdata'] ?? ''),
                self::b64d($response['signature'] ?? ''),
                $record->publickey,
                $challenge,
                (int) $record->signcount,
                true,
                true
            );
        } catch (WebAuthnException $e) {
            login_attempt_failed($user);
            self::log_failure($user, AUTH_LOGIN_FAILED);
            throw new login_failed('notverified', $e->getMessage());
        }

        login_attempt_valid($user);
        $DB->update_record('auth_passkeys_cred', (object) [
            'id' => $record->id,
            'signcount' => max((int) $record->signcount, (int) $webauthn->getSignatureCounter()),
            'timelastused' => time(),
        ]);
        return $user;
    }

    /**
     * The passkeys of a user, newest first.
     *
     * @param int $userid
     * @return \stdClass[]
     */
    public static function list_for_user(int $userid): array {
        global $DB;
        return $DB->get_records('auth_passkeys_cred', ['userid' => $userid], 'timecreated DESC, id DESC');
    }

    /**
     * Remove one passkey of a user.
     *
     * @param int $userid Owner.
     * @param int $id Passkey record id.
     * @throws \dml_missing_record_exception When the passkey is not that user's.
     */
    public static function remove(int $userid, int $id): void {
        global $DB, $SESSION;
        $record = $DB->get_record('auth_passkeys_cred', ['id' => $id, 'userid' => $userid], '*', MUST_EXIST);
        $DB->delete_records('auth_passkeys_cred', ['id' => $record->id]);
        unset($SESSION->auth_passkeys_notrequired);
        \auth_passkeys\event\passkey_removed::create([
            'objectid' => $record->id,
            'relateduserid' => $userid,
            'context' => \context_user::instance($userid),
            'other' => ['name' => $record->name],
        ])->trigger();
    }

    /**
     * The WebAuthn user handle of a user: stable, opaque, and not the user id.
     *
     * @param int $userid
     * @return string 32 raw bytes.
     */
    public static function user_handle(int $userid): string {
        $secret = get_config('auth_passkeys', 'handlesecret');
        if (empty($secret)) {
            $secret = random_string(64);
            set_config('handlesecret', $secret, 'auth_passkeys');
        }
        return hash_hmac('sha256', 'user:' . $userid, $secret, true);
    }

    /**
     * The library, set up for this site.
     *
     * @return WebAuthn
     */
    private static function webauthn(): WebAuthn {
        global $SITE;
        self::load_library();
        return new WebAuthn(format_string($SITE->fullname), self::rp_id(), ['none', 'packed', 'fido-u2f', 'apple',
            'android-key', 'android-safetynet', 'tpm'], true);
    }

    /**
     * Load the WebAuthn library: Moodle 4.5 to 5.1 keep it in lib/webauthn, 5.2 and later autoload it with Composer.
     * Call before using any of its classes, ByteBuffer included.
     */
    private static function load_library(): void {
        global $CFG;
        if (!class_exists(WebAuthn::class)) {
            require_once($CFG->libdir . '/webauthn/src/WebAuthn.php');
        }
    }

    /**
     * Keep a new challenge in the session, replacing any older one.
     *
     * @param string $purpose login or register.
     * @param ByteBuffer $challenge
     * @param int $userid The registering user, or 0.
     */
    private static function remember_challenge(string $purpose, ByteBuffer $challenge, int $userid): void {
        global $SESSION;
        $SESSION->{self::SESSIONKEY} = [
            'purpose' => $purpose,
            'challenge' => $challenge->getBinaryString(),
            'userid' => $userid,
            'time' => time(),
        ];
    }

    /**
     * Take the pending challenge out of the session; it can be used once.
     *
     * @param string $purpose login or register.
     * @param int $userid The registering user, or 0.
     * @return ByteBuffer
     * @throws login_failed When there is none, it is for something else, or it is too old.
     */
    private static function take_challenge(string $purpose, int $userid): ByteBuffer {
        global $SESSION;
        $pending = $SESSION->{self::SESSIONKEY} ?? null;
        unset($SESSION->{self::SESSIONKEY});
        if (
            !is_array($pending) || $pending['purpose'] !== $purpose || (int) $pending['userid'] !== $userid
                || $pending['time'] + self::TIMEOUT < time()
        ) {
            throw new login_failed('expired');
        }
        self::load_library();
        return new ByteBuffer($pending['challenge']);
    }

    /**
     * The library accepts any host that ends with the RP id; require this site's exact origin.
     *
     * @param string $clientdata Client data JSON.
     * @throws WebAuthnException When the origin is another one.
     */
    private static function check_origin(string $clientdata): void {
        $data = json_decode($clientdata);
        if (!is_object($data) || !isset($data->origin) || strtolower($data->origin) !== self::origin()) {
            throw new WebAuthnException('invalid origin', WebAuthnException::INVALID_ORIGIN);
        }
    }

    /**
     * Log a failed passkey sign-in the way core logs failed logins.
     *
     * @param \stdClass|null $user The account, when known.
     * @param int $reason One of the AUTH_LOGIN_* constants.
     */
    private static function log_failure(?\stdClass $user, int $reason): void {
        $data = [
            'other' => ['username' => $user->username ?? 'unknown', 'reason' => $reason, 'method' => 'passkey'],
        ];
        if ($user) {
            $data['userid'] = $user->id;
        }
        \core\event\user_login_failed::create($data)->trigger();
    }

    /**
     * Format a raw AAGUID as a UUID, or null when the authenticator gave none.
     *
     * @param string $raw 16 bytes.
     * @return string|null
     */
    private static function aaguid($raw): ?string {
        $raw = $raw instanceof ByteBuffer ? $raw->getBinaryString() : (string) $raw;
        if (strlen($raw) !== 16 || trim($raw, "\0") === '') {
            return null;
        }
        $hex = bin2hex($raw);
        return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' .
            substr($hex, 20);
    }

    /**
     * Base64url encode.
     *
     * @param string $raw
     * @return string
     */
    public static function b64e(string $raw): string {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    /**
     * Base64url decode; an invalid string gives an empty one.
     *
     * @param string $text
     * @return string
     */
    public static function b64d(string $text): string {
        $raw = base64_decode(strtr($text, '-_', '+/'), true);
        return $raw === false ? '' : $raw;
    }
}
