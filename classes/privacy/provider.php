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

use auth_passkeys\local\requirement;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy provider: the passkeys a person added, in their user context.
 *
 * @package    auth_passkeys
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider,
    \core_privacy\local\request\user_preference_provider {
    /**
     * What is stored.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('auth_passkeys_cred', [
            'userid' => 'privacy:metadata:cred:userid',
            'name' => 'privacy:metadata:cred:name',
            'publickey' => 'privacy:metadata:cred:publickey',
            'timecreated' => 'privacy:metadata:cred:timecreated',
            'timelastused' => 'privacy:metadata:cred:timelastused',
        ], 'privacy:metadata:cred');
        $collection->add_user_preference(requirement::PREFERENCE, 'privacy:metadata:preference:requiredsince');
        return $collection;
    }

    /**
     * Export when a person was first asked to add a passkey.
     *
     * @param int $userid
     */
    public static function export_user_preferences(int $userid) {
        $since = get_user_preferences(requirement::PREFERENCE, null, $userid);
        if ($since !== null) {
            writer::export_user_preference(
                'auth_passkeys',
                requirement::PREFERENCE,
                transform::datetime($since),
                get_string('privacy:metadata:preference:requiredsince', 'auth_passkeys')
            );
        }
    }

    /**
     * The user context, when the person has passkeys.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        $contextlist->add_from_sql(
            "SELECT ctx.id
                                      FROM {context} ctx
                                      JOIN {auth_passkeys_cred} c ON c.userid = ctx.instanceid
                                     WHERE ctx.contextlevel = :level AND c.userid = :userid",
            ['level' => CONTEXT_USER, 'userid' => $userid]
        );
        return $contextlist;
    }

    /**
     * Users with passkeys in a user context.
     *
     * @param userlist $userlist
     */
    public static function get_users_in_context(userlist $userlist) {
        $context = $userlist->get_context();
        if ($context instanceof \context_user) {
            $userlist->add_from_sql(
                'userid',
                'SELECT userid FROM {auth_passkeys_cred} WHERE userid = :userid',
                ['userid' => $context->instanceid]
            );
        }
    }

    /**
     * Export a person's passkeys (names and dates; the public key is not useful to them).
     *
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof \context_user || $context->instanceid != $userid) {
                continue;
            }
            $data = [];
            foreach ($DB->get_records('auth_passkeys_cred', ['userid' => $userid], 'timecreated') as $record) {
                $data[] = (object) [
                    'name' => $record->name,
                    'timecreated' => transform::datetime($record->timecreated),
                    'timelastused' => $record->timelastused ? transform::datetime($record->timelastused) : null,
                ];
            }
            if ($data) {
                writer::with_context($context)->export_data(
                    [get_string('passkeys', 'auth_passkeys')],
                    (object) ['passkeys' => $data]
                );
            }
        }
    }

    /**
     * Delete everyone's passkeys in a user context.
     *
     * @param \context $context
     */
    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;
        if ($context instanceof \context_user) {
            $DB->delete_records('auth_passkeys_cred', ['userid' => $context->instanceid]);
        }
    }

    /**
     * Delete a person's passkeys.
     *
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        global $DB;
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof \context_user && $context->instanceid == $userid) {
                $DB->delete_records('auth_passkeys_cred', ['userid' => $userid]);
            }
        }
    }

    /**
     * Delete the passkeys of the listed users in a user context.
     *
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        global $DB;
        $context = $userlist->get_context();
        if ($context instanceof \context_user && in_array($context->instanceid, $userlist->get_userids())) {
            $DB->delete_records('auth_passkeys_cred', ['userid' => $context->instanceid]);
        }
    }
}
