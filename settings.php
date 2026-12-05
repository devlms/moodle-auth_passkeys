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
 * Settings for auth_passkeys.
 *
 * @package    auth_passkeys
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($ADMIN->fulltree) {
    $intro = get_string('settingsintro', 'auth_passkeys');
    if (!\auth_passkeys\local\passkeys::secure_origin()) {
        $intro .= $OUTPUT->notification(get_string('needshttps', 'auth_passkeys'), 'warning', false);
    }
    $settings->add(new admin_setting_heading('auth_passkeys/intro', '', $intro));

    $choices = [];
    foreach (core_component::get_plugin_list('auth') as $name => $unused) {
        if (in_array($name, ['passkeys', 'nologin', 'webservice'], true)) {
            continue;
        }
        $choices[$name] = get_string('pluginname', 'auth_' . $name);
    }
    core_collator::asort($choices);
    $settings->add(new admin_setting_configmulticheckbox(
        'auth_passkeys/authmethods',
        get_string('authmethods', 'auth_passkeys'),
        get_string('authmethods_desc', 'auth_passkeys'),
        ['manual' => 1, 'email' => 1],
        $choices
    ));
}
