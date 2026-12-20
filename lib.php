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

/**
 * Callbacks for auth_passkeys.
 *
 * @package    auth_passkeys
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Add "Passkeys" to the User account section of the preferences page.
 *
 * @param navigation_node $navigation
 * @param stdClass $user
 * @param context_user $usercontext
 * @param stdClass $course
 * @param context_course $coursecontext
 */
function auth_passkeys_extend_navigation_user_settings(
    navigation_node $navigation,
    stdClass $user,
    $usercontext,
    stdClass $course,
    $coursecontext
) {
    global $PAGE, $USER;
    if (!$PAGE->url->compare(new moodle_url('/user/preferences.php'), URL_MATCH_BASE)) {
        return;
    }
    if (!\auth_passkeys\local\passkeys::enabled()) {
        return;
    }
    $own = $user->id == $USER->id && !\core\session\manager::is_loggedinas();
    if (
        $own ? !\auth_passkeys\local\passkeys::user_can_use($user)
            : !has_capability('moodle/user:update', context_system::instance())
    ) {
        return;
    }
    $usernode = $navigation->find('useraccount', navigation_node::TYPE_CONTAINER);
    if ($usernode) {
        $usernode->add(
            get_string('passkeys', 'auth_passkeys'),
            new moodle_url('/auth/passkeys/manage.php', ['userid' => $user->id]),
            navigation_node::TYPE_SETTING,
            null,
            'auth_passkeys'
        );
    }
}

/**
 * Ask people who need a passkey to add one.
 *
 * @param mixed $courseorid
 * @param bool|null $autologinguest
 * @param mixed $cm
 * @param bool|null $setwantsurltome
 * @param bool|null $preventredirect
 */
function auth_passkeys_after_require_login(
    $courseorid = null,
    $autologinguest = null,
    $cm = null,
    $setwantsurltome = null,
    $preventredirect = null
): void {
    \auth_passkeys\local\requirement::check((bool) $preventredirect);
}
