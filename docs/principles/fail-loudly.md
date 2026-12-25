# Fail loudly at the right layer

Stop where the problem is first known, with a message that names what is missing and how to fix it. A silent fallback moves the problem to a place where nobody can see the cause.

- **Fix the cause, not the symptom.** A longer timeout, a retry or a default value is only a temporary step, with an issue for the real fix.
- **A `catch` that continues logs the error** and says what the visitor or editor is missing because of it.

## Example

The geocoder cannot find a municipality code in `data/municipalities.json`. The event is still saved, but the problem is recorded in the Scraper Log with the fix, instead of the event silently getting no region (`class-geocoder.php`):

```php
__( 'Municipality code "%s" is not in data/municipalities.json, so the event gets no region. Add it to the file.', 'vandrekalender-events' ),
```

One layer down, `class-municipalities.php` writes to the server log when the file itself is missing or invalid.

The review bot is the same rule applied to CI. The review action can skip without reviewing and still exit green (it does so when a PR changes its own workflow file). So the last step of `claude-review.yml` ignores the action's status and checks for the outcome it promised, a summary comment from `claude[bot]` during this run, and fails with the cause when there is none (#61). Check the outcome with a source the checked thing does not control.

`./validate.sh` follows the same rule: a missing `vendor/` or `node_modules/` is a failed check with the install command, never a skipped one.

## Related

- [Normalized source of truth](normalized-source-of-truth.md)
