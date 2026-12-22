# Two-way and one-way doors

Some changes can be undone with one more PR (two-way). Others cannot be undone once they reach production, or only at a high price (one-way). Review time goes to the second kind, and Petya says yes before we do one. Every PR description says which kind it is.

## Example

Events moved from `/event/{slug}/` to `/begivenhed/{slug}/`. Google had hundreds of the old URLs indexed and they returned 404, so the old URL base can never really be dropped. `class-legacy-event-urls.php` exists only to pay for that:

```php
 * Permanently redirects the old /event/{slug}/ URL base to the current
 * /begivenhed/{slug}/ one.
 * ...
 * Google still has hundreds of the old URLs indexed, and they 404 today.
```

## Which door is it

- **One-way:** URL slugs and permalink structure, the shape of stored meta (for example the `event_routes` JSON), deleting or drafting events on production (#37), user and attendee data, anything a search engine or another site already links to.
- **Two-way:** CSS, copy, templates, docs, `./validate.sh` checks, CI steps.

## Related

- [Decisions](../decisions/index.md): record a "no" there when the next agent would otherwise propose it again
- [Clean up after every change](cleanup.md): a one-way door still needs the old way cleaned up, carefully
