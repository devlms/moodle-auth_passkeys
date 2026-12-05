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
 * Test data generator for auth_passkeys.
 *
 * @package    auth_passkeys
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class auth_passkeys_generator extends component_generator_base {
    /**
     * A stored passkey with a random key, for pages that list and remove passkeys. It cannot log in.
     *
     * @param array $record userid and name; optional timecreated, timelastused.
     * @return stdClass
     */
    public function create_passkey(array $record): stdClass {
        global $DB;
        $rawid = random_bytes(32);
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $record = (object) array_merge([
            'credhash' => hash('sha256', $rawid),
            'credentialid' => \auth_passkeys\local\passkeys::b64e($rawid),
            'publickey' => openssl_pkey_get_details($key)['key'],
            'signcount' => 0,
            'aaguid' => null,
            'timecreated' => time(),
            'timelastused' => null,
        ], $record);
        $record->id = $DB->insert_record('auth_passkeys_cred', $record);
        return $record;
    }
}
