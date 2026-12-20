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
 * Passkey prompts for the sign-in page and the Passkeys page.
 *
 * The server sends the WebAuthn options with binary values as base64url. This module turns them into the
 * buffers the browser wants, asks for the passkey, and sends the answer back in a normal form post.
 *
 * @module     auth_passkeys/passkeys
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getString} from 'core/str';

/**
 * Base64url to an ArrayBuffer.
 *
 * @param {string} text
 * @returns {ArrayBuffer}
 */
const toBuffer = (text) => {
    const base64 = text.replace(/-/g, '+').replace(/_/g, '/');
    const binary = window.atob(base64 + '='.repeat((4 - base64.length % 4) % 4));
    return Uint8Array.from(binary, (c) => c.charCodeAt(0)).buffer;
};

/**
 * An ArrayBuffer to base64url.
 *
 * @param {ArrayBuffer|null} buffer
 * @returns {string}
 */
const toText = (buffer) => {
    if (!buffer) {
        return '';
    }
    const binary = String.fromCharCode(...new Uint8Array(buffer));
    return window.btoa(binary).replace(/\+/g, '-').replace(/\//g, '_').replace(/[=]+$/, '');
};

/**
 * Turn credential descriptors' ids into buffers.
 *
 * @param {Array|undefined} list
 * @returns {Array|undefined}
 */
const descriptors = (list) => list ? list.map((item) => ({...item, id: toBuffer(item.id)})) : list;

/**
 * Show an error in the form's error box.
 *
 * @param {HTMLElement} form
 * @param {string} message
 */
const showError = (form, message) => {
    const box = form.closest('div').querySelector('[data-region="auth_passkeys-error"]');
    box.textContent = message;
    box.classList.remove('d-none');
};

/**
 * The message for a browser error. A cancelled or timed out prompt needs no alarm, just another try.
 *
 * @param {Error} error
 * @param {string} fallback String key for every error without a message of its own.
 * @returns {Promise<string>}
 */
const messageFor = (error, fallback) => {
    if (error && error.name === 'InvalidStateError') {
        return getString('error:alreadyadded', 'auth_passkeys');
    }
    return getString(fallback, 'auth_passkeys');
};

/**
 * Whether this browser can use passkeys; if not, say so and keep the button off.
 *
 * @param {HTMLElement} form
 * @returns {Promise<boolean>}
 */
const supported = async(form) => {
    if (window.PublicKeyCredential && navigator.credentials && window.isSecureContext) {
        return true;
    }
    showError(form, await getString('error:unsupported', 'auth_passkeys'));
    return false;
};

/**
 * Sign-in page: ask for any passkey of this site, then post the answer.
 *
 * @param {Object} options publicKey request options from the server.
 */
export const signIn = async(options) => {
    const form = document.querySelector('[data-region="auth_passkeys-form"]');
    const button = form.querySelector('[data-action="auth_passkeys-signin"]');
    const status = form.closest('div').querySelector('[data-region="auth_passkeys-status"]');
    if (!await supported(form)) {
        return;
    }
    const publicKey = {
        ...options.publicKey,
        challenge: toBuffer(options.publicKey.challenge),
        allowCredentials: descriptors(options.publicKey.allowCredentials),
    };
    button.disabled = false;
    button.addEventListener('click', async() => {
        button.disabled = true;
        status.classList.remove('d-none');
        try {
            const credential = await navigator.credentials.get({publicKey});
            form.elements.id.value = toText(credential.rawId);
            form.elements.clientdata.value = toText(credential.response.clientDataJSON);
            form.elements.authdata.value = toText(credential.response.authenticatorData);
            form.elements.signature.value = toText(credential.response.signature);
            form.elements.userhandle.value = toText(credential.response.userHandle);
            form.submit();
        } catch (error) {
            status.classList.add('d-none');
            button.disabled = false;
            showError(form, await messageFor(error, 'error:notused'));
        }
    });
};

/**
 * Passkeys page: make a passkey for this account, then post it.
 *
 * @param {Object} options publicKey creation options from the server.
 */
export const register = async(options) => {
    const form = document.querySelector('[data-region="auth_passkeys-form"]');
    const button = form.querySelector('[data-action="auth_passkeys-add"]');
    if (!await supported(form)) {
        return;
    }
    const publicKey = {
        ...options.publicKey,
        challenge: toBuffer(options.publicKey.challenge),
        user: {...options.publicKey.user, id: toBuffer(options.publicKey.user.id)},
        excludeCredentials: descriptors(options.publicKey.excludeCredentials),
    };
    button.disabled = false;
    // Enter in the name field adds the passkey instead of posting an empty form.
    form.addEventListener('submit', (e) => {
        e.preventDefault();
        button.click();
    });
    button.addEventListener('click', async() => {
        button.disabled = true;
        try {
            const credential = await navigator.credentials.create({publicKey});
            form.elements.clientdata.value = toText(credential.response.clientDataJSON);
            form.elements.attestation.value = toText(credential.response.attestationObject);
            HTMLFormElement.prototype.submit.call(form);
        } catch (error) {
            button.disabled = false;
            showError(form, await messageFor(error, 'error:notverified'));
        }
    });
};
