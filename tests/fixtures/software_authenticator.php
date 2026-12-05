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

namespace auth_passkeys\tests;

/**
 * A passkey in software, for tests: a real P-256 key that answers create() and get() the way a browser would.
 *
 * Responses are signed for real, so the WebAuthn library checks real signatures. Each call can be bent
 * (another origin, no user verification, an old counter) to test that the server refuses it.
 *
 * @package    auth_passkeys
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class software_authenticator {
    /** @var \OpenSSLAsymmetricKey The private key. */
    private $key;

    /** @var string Raw credential id. */
    public string $credentialid;

    /** @var string Raw user handle given at registration. */
    public string $userhandle = '';

    /** @var int Signature counter; synced passkeys keep it at 0. */
    public int $counter;

    /**
     * Make a new passkey.
     *
     * @param int $counter Starting signature counter (0 like synced passkeys, or a number like security keys).
     */
    public function __construct(int $counter = 0) {
        $this->key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $this->credentialid = random_bytes(32);
        $this->counter = $counter;
    }

    /**
     * Answer navigator.credentials.create().
     *
     * @param \stdClass $options The publicKey options the server sent (base64url strings, as JSON decoded).
     * @param string $origin Origin the browser reports.
     * @param array $flags Override: up, uv (bools).
     * @return array clientDataJSON and attestationObject, base64url, plus the credential id.
     */
    public function create(\stdClass $options, string $origin, array $flags = []): array {
        $this->userhandle = self::b64d($options->publicKey->user->id);
        $client = json_encode([
            'type' => 'webauthn.create',
            'challenge' => $options->publicKey->challenge,
            'origin' => $origin,
            'crossOrigin' => false,
        ]);
        $details = openssl_pkey_get_details($this->key);
        $cose = self::cbor_map([
            [1, 2],
            [3, -7],
            [-1, 1],
            [-2, self::bytes(str_pad($details['ec']['x'], 32, "\0", STR_PAD_LEFT))],
            [-3, self::bytes(str_pad($details['ec']['y'], 32, "\0", STR_PAD_LEFT))],
        ]);
        $authdata = hash('sha256', $options->publicKey->rp->id, true)
            . chr(self::flags($flags) | 0x40)
            . pack('N', $this->counter)
            . str_repeat("\0", 16)
            . pack('n', strlen($this->credentialid)) . $this->credentialid
            . $cose;
        $attestation = self::cbor_map([
            ['fmt', 'none'],
            ['attStmt', self::cbor_map([])],
            ['authData', self::bytes($authdata)],
        ]);
        return [
            'id' => self::b64e($this->credentialid),
            'clientdata' => self::b64e($client),
            'attestation' => self::b64e($attestation),
        ];
    }

    /**
     * Answer navigator.credentials.get().
     *
     * @param \stdClass $options The publicKey options the server sent.
     * @param string $origin Origin the browser reports.
     * @param array $flags Override: up, uv (bools), counter (int), rpid (string), userhandle (raw string).
     * @return array id, clientdata, authdata, signature, userhandle, base64url.
     */
    public function get(\stdClass $options, string $origin, array $flags = []): array {
        if (array_key_exists('counter', $flags)) {
            $this->counter = $flags['counter'];
        } else if ($this->counter > 0) {
            $this->counter++;
        }
        $client = json_encode([
            'type' => 'webauthn.get',
            'challenge' => $options->publicKey->challenge,
            'origin' => $origin,
            'crossOrigin' => false,
        ]);
        $authdata = hash('sha256', $flags['rpid'] ?? $options->publicKey->rpId, true)
            . chr(self::flags($flags))
            . pack('N', $this->counter);
        openssl_sign($authdata . hash('sha256', $client, true), $signature, $this->key, OPENSSL_ALGO_SHA256);
        return [
            'id' => self::b64e($this->credentialid),
            'clientdata' => self::b64e($client),
            'authdata' => self::b64e($authdata),
            'signature' => self::b64e($signature),
            'userhandle' => self::b64e($flags['userhandle'] ?? $this->userhandle),
        ];
    }

    /**
     * Authenticator data flags.
     *
     * @param array $flags up and uv overrides.
     * @return int
     */
    private static function flags(array $flags): int {
        return (($flags['up'] ?? true) ? 0x01 : 0) | (($flags['uv'] ?? true) ? 0x04 : 0);
    }

    /**
     * Base64url encode.
     *
     * @param string $raw
     * @return string
     */
    public static function b64e(string $raw): string {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    /**
     * Base64url decode.
     *
     * @param string $text
     * @return string
     */
    public static function b64d(string $text): string {
        return base64_decode(strtr($text, '-_', '+/'));
    }

    /**
     * Mark a string as a CBOR byte string.
     *
     * @param string $raw
     * @return \stdClass
     */
    private static function bytes(string $raw): \stdClass {
        return (object) ['bytes' => $raw];
    }

    /**
     * Encode a CBOR map from key/value pairs (kept in order).
     *
     * @param array $pairs List of [key, value].
     * @return string
     */
    private static function cbor_map(array $pairs): string {
        $out = self::cbor_head(5, count($pairs));
        foreach ($pairs as [$k, $v]) {
            $out .= self::cbor($k) . self::cbor($v);
        }
        return $out;
    }

    /**
     * Encode one CBOR value: int, text, byte string object, or an already encoded map.
     *
     * @param mixed $value
     * @return string
     */
    private static function cbor($value): string {
        if (is_int($value)) {
            return $value >= 0 ? self::cbor_head(0, $value) : self::cbor_head(1, -1 - $value);
        }
        if ($value instanceof \stdClass) {
            return self::cbor_head(2, strlen($value->bytes)) . $value->bytes;
        }
        if (is_string($value) && $value !== '' && (ord($value[0]) >> 5) === 5) {
            return $value;
        }
        return self::cbor_head(3, strlen($value)) . $value;
    }

    /**
     * CBOR item head.
     *
     * @param int $major Major type.
     * @param int $length Length or value.
     * @return string
     */
    private static function cbor_head(int $major, int $length): string {
        if ($length < 24) {
            return chr(($major << 5) | $length);
        }
        if ($length < 256) {
            return chr(($major << 5) | 24) . chr($length);
        }
        return chr(($major << 5) | 25) . pack('n', $length);
    }
}
