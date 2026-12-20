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

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

use Behat\Mink\Exception\ExpectationException;

/**
 * Steps for auth_passkeys.
 *
 * @package    auth_passkeys
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_auth_passkeys extends behat_base {
    /**
     * Turn the plugin on. Browsers allow passkeys on https and localhost only, so other test sites skip.
     *
     * @Given /^passkeys can be used on this site$/
     */
    public function passkeys_can_be_used_on_this_site(): void {
        if (!\auth_passkeys\local\passkeys::secure_origin()) {
            if (defined('TEST_AUTH_PASSKEYS_REQUIRED') && TEST_AUTH_PASSKEYS_REQUIRED) {
                throw new ExpectationException('The Behat site must be on https or localhost for passkeys.', $this->getSession());
            }
            throw new \Moodle\BehatExtension\Exception\SkippedException('Passkeys need an https or localhost Behat site.');
        }
        \core\plugininfo\auth::enable_plugin('passkeys', 1);
    }

    /**
     * Give the browser a passkey device (WebDriver's WebAuthn virtual authenticator) that confirms every prompt.
     *
     * @Given /^the browser has a passkey device$/
     */
    public function the_browser_has_a_passkey_device(): void {
        $this->require_javascript();
        $this->getSession()->getDriver()->getWebDriver()->executeCustomCommand(
            '/session/:sessionId/webauthn/authenticator',
            'POST',
            [
                'protocol' => 'ctap2',
                'transport' => 'internal',
                'hasResidentKey' => true,
                'hasUserVerification' => true,
                'isUserVerified' => true,
                'isUserConsenting' => true,
            ]
        );
    }

    /**
     * Require passkeys of managers.
     *
     * @Given /^managers need a passkey within "(?P<days>\d+)" days$/
     * @param string $days
     */
    public function managers_need_a_passkey_within_days(string $days): void {
        global $DB;
        set_config('requiredroles', $DB->get_field('role', 'id', ['shortname' => 'manager'], MUST_EXIST), 'auth_passkeys');
        set_config('requiredgrace', $days * DAYSECS, 'auth_passkeys');
    }

    /**
     * Open someone's Passkeys page.
     *
     * @Given /^I am on the passkeys page of "(?P<username>(?:[^"]|\\")*)"$/
     * @param string $username
     */
    public function i_am_on_the_passkeys_page_of(string $username): void {
        $userid = $this->get_user_id_by_identifier($username);
        $url = new moodle_url('/auth/passkeys/manage.php', ['userid' => $userid]);
        $this->execute('behat_general::i_visit', [$url->out_as_local_url(false)]);
    }
}
