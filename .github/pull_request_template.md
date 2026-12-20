## What and why

<!-- One or two sentences: what changes for a person using the Hub, and why. Link the issue if there is one. -->

## Checklist

- [ ] Nothing company-specific in the engine (names, colours, people belong in a pack)
- [ ] Every new text is in `lang/en` **and** `lang/el` (or the language you are adding), placeholders kept
- [ ] Permissions are checked on the server; ids in Livewire components are `#[Locked]`
- [ ] Personal data: no emails or names in `Audit::log()` metadata; anything new that stores personal data has a retention rule and is listed in `app/Support/PrivacyInventory.php`
- [ ] Tests added or updated; `vendor/bin/pint` and `php artisan test` pass
- [ ] Docs updated (`docs/`, README if a feature) and `CHANGELOG.md`

<!-- Screenshots of the change (demo pack data only, please) help a lot for anything visual. -->
