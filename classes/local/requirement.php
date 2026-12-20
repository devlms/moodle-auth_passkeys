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

/**
 * Asking people in selected roles to add a passkey.
 *
 * Until the grace period ends they get a reminder once per session; after that every page that needs a login leads to the
 * Passkeys page until they have added one. It asks for a passkey to exist, other ways to log in keep working.
 *
 * @package    auth_passkeys
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class requirement {
    /** @var string The person needs no passkey or has one. */
    public const NONE = 'none';

    /** @var string The person needs a passkey and the grace period is running. */
    public const REMIND = 'remind';

    /** @var string The person needs a passkey and the grace period is over. */
    public const ENFORCE = 'enforce';

    /** @var string Choice of the setting that stands for site administrators, who hold no role for it. */
    public const ADMINS = 'admin';

    /** @var string User preference with the time the person was first asked for a passkey. */
    public const PREFERENCE = 'auth_passkeys_requiredsince';

    /** @var int Default grace period in seconds. */
    public const DEFAULT_GRACE = 14 * DAYSECS;

    /** @var string[] Scripts that still work without the required passkey: the Passkeys page and the files it shows. */
    private const OPEN_SCRIPTS = ['/auth/passkeys/manage.php', '/pluginfile.php', '/tokenpluginfile.php'];

    /**
     * Whether this person needs a passkey: can use one and holds a selected role anywhere, also only in a category or course.
     *
     * @param \stdClass $user A user record.
     * @return bool
     */
    public static function applies_to(\stdClass $user): bool {
        $selected = array_filter(explode(',', (string) get_config('auth_passkeys', 'requiredroles')));
        if (!$selected || !passkeys::user_can_use($user)) {
            return false;
        }
        foreach ($selected as $role) {
            if ($role === self::ADMINS ? is_siteadmin($user) : user_has_role_assignment($user->id, (int) $role)) {
                return true;
            }
        }
        return false;
    }

    /**
     * What this person has to do now. The first call for somebody who needs a passkey starts their grace period.
     *
     * @param \stdClass $user A user record.
     * @return string One of NONE, REMIND and ENFORCE.
     */
    public static function state(\stdClass $user): string {
        if (!self::applies_to($user) || passkeys::list_for_user($user->id)) {
            return self::NONE;
        }
        return self::deadline($user->id) > time() ? self::REMIND : self::ENFORCE;
    }

    /**
     * When the grace period of a person who needs a passkey ends.
     *
     * @param int $userid
     * @return int Timestamp.
     */
    public static function deadline(int $userid): int {
        $since = (int) get_user_preferences(self::PREFERENCE, 0, $userid);
        if (!$since) {
            $since = time();
            set_user_preference(self::PREFERENCE, $since, $userid);
        }
        $grace = get_config('auth_passkeys', 'requiredgrace');
        return $since + ($grace === false ? self::DEFAULT_GRACE : (int) $grace);
    }

    /**
     * The text that asks for a passkey on the Passkeys page.
     *
     * @param \stdClass $user A user record.
     * @return string Empty when nothing is asked.
     */
    public static function message(\stdClass $user): string {
        return match (self::state($user)) {
            self::REMIND => get_string('requireduntil', 'auth_passkeys', userdate(self::deadline($user->id))),
            self::ENFORCE => get_string('requirednow', 'auth_passkeys'),
            default => '',
        };
    }

    /**
     * Remind the logged in person or send them to the Passkeys page.
     *
     * @param bool $preventredirect Whether the page must not redirect.
     */
    public static function check(bool $preventredirect): void {
        global $SCRIPT, $SESSION, $USER;
        if (
            !get_config('auth_passkeys', 'requiredroles') || !empty($SESSION->auth_passkeys_notrequired)
                || $preventredirect || AJAX_SCRIPT || WS_SERVER || (CLI_SCRIPT && !PHPUNIT_TEST)
                || in_array($SCRIPT, self::OPEN_SCRIPTS, true) || self::other_steps_first()
        ) {
            return;
        }
        $state = self::state($USER);
        if ($state === self::NONE) {
            $SESSION->auth_passkeys_notrequired = true;
            return;
        }
        $url = new \moodle_url('/auth/passkeys/manage.php');
        if ($state === self::ENFORCE) {
            redirect($url);
        }
        if (empty($SESSION->auth_passkeys_reminded)) {
            $SESSION->auth_passkeys_reminded = true;
            \core\notification::info(get_string('requiredreminder', 'auth_passkeys', [
                'date' => userdate(self::deadline($USER->id)),
                'link' => \html_writer::link($url, get_string('add', 'auth_passkeys')),
            ]));
        }
    }

    /**
     * Whether something else comes first: logged in as somebody else, an open upgrade, the profile, a new password, the site
     * policies or multi-factor authentication. Each of them redirects as well.
     *
     * @return bool
     */
    private static function other_steps_first(): bool {
        global $SESSION, $USER;
        if (
            isguestuser() || \core\session\manager::is_loggedinas() || user_not_fully_set_up($USER)
                || get_user_preferences('auth_forcepasswordchange')
        ) {
            return true;
        }
        if (is_siteadmin()) {
            if (moodle_needs_upgrading()) {
                return true;
            }
        } else if (empty($USER->policyagreed) && (new \core_privacy\local\sitepolicy\manager())->is_defined()) {
            return true;
        }
        return empty($SESSION->tool_mfa_authenticated) && class_exists(\tool_mfa\manager::class)
            && \tool_mfa\manager::is_ready();
    }
}
