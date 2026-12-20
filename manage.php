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
 * A person's passkeys: list, add, remove. Admins can list and remove someone else's.
 *
 * @package    auth_passkeys
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use auth_passkeys\local\login_failed;
use auth_passkeys\local\passkeys;
use auth_passkeys\local\requirement;

require(__DIR__ . '/../../config.php');

$userid = optional_param('userid', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

require_login(null, false);
if (isguestuser()) {
    throw new require_login_exception('Guests cannot have passkeys');
}
$userid = $userid ?: $USER->id;
$user = core_user::get_user($userid, '*', MUST_EXIST);
$own = $user->id == $USER->id && !\core\session\manager::is_loggedinas();
if (!$own) {
    require_capability('moodle/user:update', context_system::instance());
}
if (!passkeys::enabled()) {
    throw new moodle_exception('needshttps', 'auth_passkeys');
}

$url = new moodle_url('/auth/passkeys/manage.php', ['userid' => $user->id]);
$PAGE->set_url($url);
$PAGE->set_context(context_user::instance($user->id));
$PAGE->set_pagelayout('admin');
$PAGE->set_title(get_string('passkeys', 'auth_passkeys'));
$PAGE->set_heading(fullname($user));
$PAGE->navbar->add(get_string('preferences'), new moodle_url('/user/preferences.php', ['userid' => $user->id]));
$PAGE->navbar->add(get_string('passkeys', 'auth_passkeys'), $url);

$canadd = $own && passkeys::user_can_use($user);

if ($action === 'add' && $canadd && confirm_sesskey()) {
    $response = [
        'clientdata' => optional_param('clientdata', '', PARAM_ALPHANUMEXT),
        'attestation' => optional_param('attestation', '', PARAM_ALPHANUMEXT),
    ];
    try {
        $record = passkeys::register($user, $response, optional_param('name', '', PARAM_TEXT));
        redirect($url, get_string('added', 'auth_passkeys', $record->name), null, \core\output\notification::NOTIFY_SUCCESS);
    } catch (login_failed $e) {
        redirect($url, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
}

if ($action === 'remove' || $action === 'doremove') {
    $id = required_param('id', PARAM_INT);
    $record = $DB->get_record('auth_passkeys_cred', ['id' => $id, 'userid' => $user->id], '*', MUST_EXIST);
    if ($action === 'doremove' && confirm_sesskey()) {
        passkeys::remove($user->id, $record->id);
        redirect(
            $url,
            get_string('removed', 'auth_passkeys', format_string($record->name)),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
    $question = $own ? get_string('confirmremove', 'auth_passkeys', format_string($record->name))
        : get_string('confirmremoveother', 'auth_passkeys', ['name' => format_string($record->name), 'user' => fullname($user)]);
    echo $OUTPUT->header();
    echo $OUTPUT->confirm(
        $question,
        new single_button(
            new moodle_url($url, ['action' => 'doremove', 'id' => $record->id, 'sesskey' => sesskey()]),
            get_string('remove', 'auth_passkeys'),
            'post',
            single_button::BUTTON_DANGER
        ),
        $url
    );
    echo $OUTPUT->footer();
    die;
}

$format = get_string('strftimedatetimeshort', 'langconfig');
$rows = [];
foreach (passkeys::list_for_user($user->id) as $record) {
    $name = format_string($record->name);
    $rows[] = [
        'name' => $name,
        'created' => userdate($record->timecreated, $format),
        'lastused' => $record->timelastused ? userdate($record->timelastused, $format) : '',
        'removeurl' => (new moodle_url($url, ['action' => 'remove', 'id' => $record->id]))->out(false),
        'removelabel' => get_string('removeaccessible', 'auth_passkeys', $name),
    ];
}

if ($canadd) {
    $PAGE->requires->js_call_amd('auth_passkeys/passkeys', 'register', [passkeys::registration_options($user)]);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('passkeys', 'auth_passkeys'));
echo $OUTPUT->render_from_template('auth_passkeys/manage', [
    'own' => $own,
    'intro' => $own ? get_string('manageintro', 'auth_passkeys')
        : get_string('manageintroother', 'auth_passkeys', fullname($user)),
    'empty' => $own ? get_string('nopasskeys', 'auth_passkeys')
        : get_string('nopasskeysother', 'auth_passkeys', fullname($user)),
    'haspasskeys' => !empty($rows),
    'passkeys' => $rows,
    'required' => $own ? requirement::message($user) : '',
    'canadd' => $canadd,
    'cannotadd' => $own && !$canadd,
    'actionurl' => $url->out(false),
    'sesskey' => sesskey(),
]);
echo $OUTPUT->footer();
