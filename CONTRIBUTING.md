# Contributing

Thanks for helping! Issues and pull requests are welcome.

## Ground rules

- **Nothing company-specific in the engine.** Names, colours, backgrounds, departments, roles, people, app tiles and rooms belong in a *company pack* (see [docs/PACK_GUIDE.md](docs/PACK_GUIDE.md)). If you need a new kind of setting, add it to the pack format.
- **Every user-facing string goes through `lang/`.** Add it to both `lang/el` and `lang/en`.
- **No external CDNs, fonts or images.** The app must work on an isolated network; bundle assets with Vite.
- **Permissions are checked on the server.** Hiding a button is not access control. Every Livewire action calls `$this->authorize()` (or checks `can()`); public component properties can be changed by the browser, so ids are `#[Locked]`.
- **Guests see the least possible.** Anything reachable without signing in returns only what the pack marks public (for rooms: busy or free, never titles or names).
- **Evidence is append-only.** Never update or delete audit logs; record important actions with `Audit::log()`.
- **Modules plug in, they do not patch the core.** See [docs/MODULE_GUIDE.md](docs/MODULE_GUIDE.md).
- **Personal data is minimal and has an end.** Anything new that stores personal data needs a retention rule (see `app/Support/Privacy.php`), a line in `app/Support/PrivacyInventory.php`, and must not put names or emails into `Audit::log()` metadata (a test checks this). See [docs/PRIVACY.md](docs/PRIVACY.md).
- **Demo data only** in tests, docs, screenshots and issues: the fictional Helios Foods pack, or invented people. Never a real company's.

## Ways to help

- **Try it for your company** with [docs/QUICKSTART.md](docs/QUICKSTART.md) and tell us where you got stuck: that is the most useful report there is.
- **Translate** the interface into your language: [docs/TRANSLATING.md](docs/TRANSLATING.md).
- **Improve the docs**, especially the places where a guide assumed something you did not know.
- **Fix a bug or build a module.** For anything bigger than a bug fix, open an issue first so we can agree on the shape before you spend a weekend on it.
- **Share a pack idea**: a department or role structure that worked for a kind of company (never a real company's data).

## Development

```bash
composer install && npm install
cp .env.example .env && php artisan key:generate
touch database/database.sqlite && php artisan migrate
php artisan pack:install packs/demo
npm run build && php artisan serve
```

Before opening a pull request:

```bash
vendor/bin/pint
php artisan test
```

The pull request template has a short checklist. Add a line to [CHANGELOG.md](CHANGELOG.md) for anything people will notice. By contributing you agree your work is released under the Apache-2.0 licence of this project; please follow the [code of conduct](CODE_OF_CONDUCT.md).
