# Passkeys (auth_passkeys)

People log in to Moodle with a passkey (fingerprint, face, screen lock or a security key) instead of typing their password. Their password keeps working.

Moodle has had passkeys since 4.3, but only as a second factor in multi-factor authentication ([WebAuthn factor](https://docs.moodle.org/en/MFA)). Logging in with a passkey alone is an open request in Moodle's tracker since 2022, [MDL-76125](https://moodle.atlassian.net/browse/MDL-76125) (25 votes, 39 watchers when we checked in December 2026). We found one earlier attempt, [VanThe812/auth_passkey](https://github.com/VanThe812/auth_passkey), an alpha for 4.5 without tests. [Moodle Marketplace](https://marketplace.moodle.com/), which replaced the plugins directory, lists no authentication plugin for "passkey" or "webauthn".

Supports Moodle 4.5 LTS to 5.3.

## What it does

- **A Passkey button on the login page.** The browser shows the passkeys saved for the site; the person picks one and confirms with their fingerprint, face, screen lock or PIN. No username to type.
- **A Passkeys page under Preferences** to add passkeys (with a name such as "Work laptop"), see when each was added and last used, and remove them.
- **Admins can remove someone's passkeys**, for example after a phone is lost, from the same page (`/auth/passkeys/manage.php?userid=ID`, needs `moodle/user:update`). They cannot add passkeys for anyone.
- **Passkeys can be required** for selected roles, also when somebody holds them only in a category or a course, and for site administrators. People get a reminder once per session for as long as the settings allow (14 days by default); after that, every page that needs a login leads to their Passkeys page until they have added one. Editing the own profile stays possible, because Moodle does not check the login there in the usual way. Other ways to log in keep working, so a lost device locks nobody out. Off by default.
- **The same account checks as the password login:** deleted, suspended, unconfirmed or locked accounts are refused, failed passkey logins count towards the lockout threshold, and are logged as failed logins.
- Uses the WebAuthn library Moodle already ships for its MFA factor. Nothing extra to install.

## Security choices

- **Only accounts with Moodle passwords by default** (manual accounts and email signup). A passkey on an LDAP, SAML or OAuth 2 account would let people in without asking that system, even after it disabled them. Admins can widen the list in the settings, knowing that.
- **User verification is required** (fingerprint, face, screen lock or PIN), at registration and at every login, since the passkey replaces the password.
- **Each request works once and for five minutes**, and a registration request cannot be used to log in.
- **The site's exact address must match.** The library alone accepts any host that ends with the site's name.
- **The passkey must belong to the account it claims.** The browser's user handle is checked against the passkey's owner. Handles are derived from a site secret, so they do not reveal user ids.
- **No passkeys can be added while an admin is "logged in as" someone.**
- **Copied security keys are refused**: if a key's signature counter goes backwards, the login fails. Synced passkeys (Apple, Google, password managers) keep their counter at 0, which is allowed.

## What it does not do

- **It does not replace multi-factor authentication.** If MFA is on, it still asks for its factors after a passkey login.
- **No passkey suggestions in the username field** (browser autofill). People use the Passkey button.
- **No passkey-only accounts.** Every account keeps its password; the plugin never changes it.
- **Needs https.** Browsers allow passkeys only on https sites (and on localhost for testing). On an http site, the button and the page stay hidden and the settings say why.
- Changing the site's address (wwwroot host) makes existing passkeys stop working: they are tied to the host name.

## Requirements

- Moodle 4.5 to 5.3, served over https.
- A current browser: Chrome, Edge, Firefox or Safari.

## Set up

1. Install the plugin.
2. Site administration > Plugins > Authentication > Manage authentication: enable Passkeys.
3. Optional, in its settings: which account types can use passkeys (default: Manual accounts and Email-based self-registration).
4. Optional, in its settings: the roles that need a passkey, and how long people have to add one.
5. People add a passkey under their Preferences > Passkeys, then use the Passkey button on the login page.

## Privacy

The plugin stores, per passkey: the account, the name given to it, its public key and credential id, and when it was added and last used. For people who need a passkey it also stores when they were first asked. The private key never leaves the person's device. Passkeys are exported and deleted with privacy requests, and deleted with the account.

## Tests

- **PHPUnit:** 33 tests on Moodle 4.5 and 5.3. A software authenticator in the tests makes real P-256 keys and signs real WebAuthn responses, so the checks run in the real library, not a mock. They cover registration, login, a reused or expired challenge, another origin or RP id, missing user verification, a counter going back, an unknown passkey, someone else's user handle, suspended, unconfirmed, locked and "No login" accounts, disallowed auth methods, "log in as", privacy and account deletion. We broke each security check on purpose to confirm a test fails.
- **Behat:** 4 scenarios on Moodle 4.5 and 5.3. One runs the whole thing in Chrome with WebDriver's virtual authenticator: a student adds a passkey, logs out, logs back in with it, with accessibility checks on both pages. Others cover the login button, an admin removing a lost phone's passkey, and an account type that is not allowed.

## Licence

GPL v3 or later. Made by [DevLMS](https://devlms.com). The key icon is from [Tabler Icons](https://github.com/tabler/tabler-icons) (MIT).
