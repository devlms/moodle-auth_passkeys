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
 * Passkeys authentication plugin.
 *
 * @package    auth_passkeys
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/authlib.php');

/**
 * Lets people with Moodle accounts sign in with a passkey instead of their password.
 *
 * No account uses this method: accounts keep their own (manual, email signup) and their password still works.
 * The plugin adds the "Sign in with a passkey" button to the login page and a Passkeys page to the preferences.
 */
class auth_plugin_passkeys extends auth_plugin_base {
    /**
     * Constructor.
     */
    public function __construct() {
        $this->authtype = 'passkeys';
        $this->config = get_config('auth_passkeys');
    }

    /**
     * Never signs in with a password.
     *
     * @param string $username
     * @param string $password
     * @return bool
     */
    public function user_login($username, $password) {
        return false;
    }

    /**
     * No passwords to change here.
     *
     * @return bool
     */
    public function can_change_password() {
        return false;
    }

    /**
     * Not an internal method: it keeps no passwords.
     *
     * @return bool
     */
    public function is_internal() {
        return false;
    }

    /**
     * Accounts are never set to this method.
     *
     * @return bool
     */
    public function can_be_manually_set() {
        return false;
    }

    /**
     * The "Sign in with a passkey" button on the login page.
     *
     * @param string $wantsurl Where the person was going.
     * @return array
     */
    public function loginpage_idp_list($wantsurl) {
        if (!\auth_passkeys\local\passkeys::secure_origin()) {
            return [];
        }
        return [[
            'url' => new moodle_url('/auth/passkeys/login.php'),
            'iconurl' => new moodle_url('/auth/passkeys/pix/passkey.svg'),
            'name' => get_string('idpname', 'auth_passkeys'),
        ]];
    }
}
