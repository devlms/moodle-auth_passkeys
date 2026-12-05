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
 * Sign in with a passkey.
 *
 * @package    auth_passkeys
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use auth_passkeys\local\login_failed;
use auth_passkeys\local\passkeys;

require(__DIR__ . '/../../config.php'); // phpcs:ignore moodle.Files.RequireLogin.Missing -- the login page.
require_once($CFG->dirroot . '/login/lib.php');

$PAGE->set_url(new moodle_url('/auth/passkeys/login.php'));
$PAGE->set_context(context_system::instance());
$PAGE->set_pagelayout('login');
$PAGE->set_title(get_string('signin', 'auth_passkeys'));

if (isloggedin() && !isguestuser()) {
    redirect(core_login_get_return_url());
}
if (!passkeys::enabled()) {
    redirect(get_login_url());
}

$error = '';
if (data_submitted() && confirm_sesskey()) {
    $response = [];
    foreach (['id', 'clientdata', 'authdata', 'signature', 'userhandle'] as $field) {
        $response[$field] = optional_param($field, '', PARAM_ALPHANUMEXT);
    }
    try {
        $user = passkeys::verify_login($response);
        // The same steps as the login page after a password.
        complete_user_login($user);
        \core\session\manager::apply_concurrent_login_limit($user->id, session_id());
        if (empty($CFG->nolastloggedin)) {
            set_moodle_cookie(empty($CFG->rememberusername) ? '' : $USER->username);
        }
        redirect(core_login_get_return_url());
    } catch (login_failed $e) {
        $error = $e->getMessage();
    }
}

$options = passkeys::login_options();
$PAGE->requires->js_call_amd('auth_passkeys/passkeys', 'signIn', [$options]);

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('auth_passkeys/login', [
    'sitename' => format_string($SITE->fullname),
    'error' => $error,
    'actionurl' => $PAGE->url->out(false),
    'sesskey' => sesskey(),
    'loginurl' => get_login_url(),
]);
echo $OUTPUT->footer();
