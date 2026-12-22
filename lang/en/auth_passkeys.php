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
 * English strings for auth_passkeys.
 *
 * @package    auth_passkeys
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['add'] = 'Add a passkey';
$string['added'] = 'Passkey "{$a}" added. Next time, choose Passkey on the login page.';
$string['addhelp'] = 'Your browser or phone asks you to confirm with your fingerprint, face, screen lock or security key PIN. The passkey is then saved there.';
$string['auth_passkeysdescription'] = 'People log in with a passkey (fingerprint, face, screen lock or security key) instead of their password. Their password keeps working.';
$string['authmethods'] = 'Accounts that can use passkeys';
$string['authmethods_desc'] = 'Only accounts with these authentication methods can add passkeys and log in with them. Keep this to methods where Moodle holds the password. If you tick a method such as LDAP or OAuth 2, a passkey lets people in without asking that system, even after their account there is disabled.';
$string['back'] = 'Back to the login page';
$string['cannotaddhere'] = 'You cannot add passkeys to this account.';
$string['confirmremove'] = 'Remove the passkey "{$a}"? It will no longer log in to this site. Remove it from the device too, in its passkey or password settings.';
$string['confirmremoveother'] = 'Remove the passkey "{$a->name}" of {$a->user}? It will no longer log in to this site.';
$string['created'] = 'Added';
$string['defaultname'] = 'Passkey added {$a}';
$string['error:alreadyadded'] = 'This passkey is already added to an account on this site.';
$string['error:cannotadd'] = 'You cannot add passkeys to this account.';
$string['error:cannotuse'] = 'This account cannot log in with a passkey. Log in with your username and password.';
$string['error:expired'] = 'The request timed out or was already used. Try again.';
$string['error:locked'] = 'This account is locked after too many failed logins. Check your email for how to unlock it, or contact your administrator.';
$string['error:notregistered'] = 'This passkey is not added to any account on this site. Log in with your username and password, then add it under Preferences > Passkeys.';
$string['error:notverified'] = 'The passkey could not be checked. Try again, and confirm with your fingerprint, face, screen lock or PIN when asked.';
$string['error:unsupported'] = 'This browser cannot use passkeys. Use a current version of Chrome, Edge, Firefox or Safari, or log in with your username and password.';
$string['event:passkeyadded'] = 'Passkey added';
$string['event:passkeyremoved'] = 'Passkey removed';
$string['idpname'] = 'Passkey';
$string['lastused'] = 'Last used';
$string['manageintro'] = 'A passkey lets you log in without typing your password. It stays on your phone, computer or security key, and works only on this site.';
$string['manageintroother'] = 'Passkeys of {$a}. You can remove them, for example after a device is lost. Only the account owner can add passkeys.';
$string['name'] = 'Name';
$string['namehelp'] = 'A name to recognise it later, such as "Work laptop" or "Phone".';
$string['needshttps'] = 'Passkeys only work on sites served over https. This site address starts with http, so the login button and the Passkeys page stay hidden.';
$string['neverused'] = 'Not used yet';
$string['nopasskeys'] = 'No passkeys yet.';
$string['nopasskeysother'] = '{$a} has no passkeys.';
$string['passkeys'] = 'Passkeys';
$string['passkeys:use'] = 'Add passkeys and log in with them';
$string['pluginname'] = 'Passkeys';
$string['privacy:metadata:cred'] = 'Passkeys a person added to sign in.';
$string['privacy:metadata:cred:name'] = 'The name given to the passkey.';
$string['privacy:metadata:cred:publickey'] = 'The public key of the passkey, used to check logins. The private key never leaves the device.';
$string['privacy:metadata:cred:timecreated'] = 'When the passkey was added.';
$string['privacy:metadata:cred:timelastused'] = 'When the passkey was last used to log in.';
$string['privacy:metadata:cred:userid'] = 'The account the passkey logs in to.';
$string['remove'] = 'Remove';
$string['removeaccessible'] = 'Remove {$a}';
$string['removed'] = 'Passkey "{$a}" removed.';
$string['settingsintro'] = 'Turn this method on in Manage authentication. A Passkey button then shows on the login page, and people add passkeys under Preferences > Passkeys. Passwords keep working, and multi-factor authentication still applies after a passkey login.';
$string['signin'] = 'Log in with a passkey';
$string['signinhelp'] = 'Your browser shows the passkeys saved for this site. Choose yours and confirm with your fingerprint, face, screen lock or security key PIN.';
$string['signinwaiting'] = 'Waiting for your passkey...';
$string['turnedoff'] = 'Passkeys are turned off on this site. An administrator can turn them on in Site administration > Plugins > Authentication > Manage authentication.';
$string['usepasskey'] = 'Use your passkey';
