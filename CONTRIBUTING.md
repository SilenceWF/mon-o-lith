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
