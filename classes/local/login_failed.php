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
 * A passkey sign-in or registration that was refused.
 *
 * @package    auth_passkeys
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class login_failed extends \moodle_exception {
    /** @var string Why, as a string key of auth_passkeys (notregistered, expired, notverified, cannotuse, locked). */
    public string $why;

    /**
     * Constructor.
     *
     * @param string $why String key of auth_passkeys that tells the person what happened.
     * @param string $debuginfo What went wrong, for developers.
     */
    public function __construct(string $why, string $debuginfo = '') {
        $this->why = $why;
        parent::__construct('error:' . $why, 'auth_passkeys', '', null, $debuginfo);
    }
}
