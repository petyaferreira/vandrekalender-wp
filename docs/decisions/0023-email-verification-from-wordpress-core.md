# 0023: Email verification comes from WordPress core and Google; we build none of our own

Decided 7 December 2026 with Petya ([#40](https://github.com/petyaferreira/vandrekalender-wp/issues/40)).

## Decision

There is no verification code of our own: no pending account state, no confirmation token, no `/registrer` page. Every user who can log in has already proved they own their email address:

- **Google OAuth:** Google verifies the address.
- **Email and password:** native WordPress registration asks only for a username and an email address, then emails a single-use, expiring link to set a password. Nobody can log in before opening it.
- **Changing the email later:** WordPress confirms it at the new address before switching.

So a "Jeg kommer" join, which completes on `wp_login`, proves control of the address, not only of the account ([authentication.md → Email verification](../authentication.md#email-verification--required-for-all-users)).

## Why

#40 proposed a custom pending state and confirmation token, copied from the claim flow. WordPress already gives the same guarantee for free, so the custom flow would add code, a second token store and a second email with nothing more to protect.

## Do not propose

A custom confirmation token, a pending user state or a hand-built registration page to verify email addresses, while registration is native WordPress and Google.

## Revisit when

Anything lets a user choose a password at registration or log in before confirming the address: a custom `/registrer` page, a Fluent Forms user-registration form, a membership plugin. That change must add its own verification step and complete a pending join only after it.
