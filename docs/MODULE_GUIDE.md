# Module guide

A **module** is a part of the Hub that has its own pages, permissions and (optionally) pack file: Meeting
Rooms is one. The next ones (for example expense requests) plug in the same way, without patching the core.

What a module can contribute:

| Contribution | Where |
| --- | --- |
| Permissions (and which built-in roles get them by default) | `permissions()`, `defaultGrants()` |
| Entries in the rail on the left and the phone tab bar, in a group (`workspace`, `company`, or your own) | `navigation()` (`NavItem::$group`) |
| A launcher tile (`kind: native`) | `tile()`: added once, automatically, when the module is new (a pack's `apps.yaml` can still define or replace it) |
| Widgets on the home page | `homeWidgets()` |
| A pack file (e.g. `rooms.yaml`) | `packSections()` |
| Routes, Livewire pages, migrations, language files | ordinary Laravel/Livewire |

## 1. The module class

Implement `App\Modules\Module` (see `App\Modules\Core\CoreModule` and `App\Modules\Rooms\RoomsModule`):

```php
namespace App\Modules\Expenses;

use App\Modules\Module;
use App\Modules\NavItem;

class ExpensesModule implements Module
{
    public function key(): string { return 'expenses'; }

    public function permissions(): array
    {
        return ['expenses' => ['expenses.submit', 'expenses.approve']];   // group => permissions
    }

    public function defaultGrants(): array
    {
        return ['employee' => ['expenses.submit']];                       // role key => permissions
    }

    public function packSections(): array { return []; }
    public function homeRoute(): ?string { return 'expenses.index'; }
    public function homeWidgets(): array { return []; }

    public function tile(): ?array
    {
        // The launcher tile; `name` and `description` are language keys. null: no tile.
        return ['name' => 'expenses.nav', 'description' => 'expenses.tile', 'icon' => 'bx-receipt', 'visibility' => 'permission', 'permission' => 'expenses.submit'];
    }

    public function navigation(): array
    {
        // Shown to every signed-in person who may submit; visitors do not see it. `group` puts it under a heading in the rail.
        return [new NavItem('expenses.index', 'expenses.nav', 'bx-receipt', ['expenses.*'], anyOf: ['expenses.submit'], order: 40, group: 'company')];
    }

    public function boot(): void {}
}
```

Register it in `config/portal.php`:

```php
'modules' => [
    App\Modules\Core\CoreModule::class,
    App\Modules\Rooms\RoomsModule::class,
    App\Modules\Expenses\ExpensesModule::class,
],
```

Registering a module adds its permissions to the catalogue, so they appear in **Admin → Roles** and in the
pack validation. Add their labels to `lang/en/permissions.php` and `lang/el/permissions.php`
(`'expenses' => ['submit' => '…']`).

### Default grants are offered once

When an update introduces a new permission, `php artisan hub:sync-roles` (run automatically by the Docker
entrypoint and by `pack:install`) gives the *default grants* once. If an administrator later removes it from a
role, it stays removed.

## 2. Pages

Pages are Livewire 4 class components (`app/Livewire/...`, views in `resources/views/livewire/...`) routed with
`Route::livewire()`, so navigation happens without a page reload (`wire:navigate`). The layout, the background
and the dock stay on screen while the page changes.

```php
Route::livewire('/expenses', Index::class)->name('expenses.index')->middleware('auth');
```

Rules every page and action follows:

1. **Authorize on the server, in every action.** Livewire actions can be called by anyone who can reach the
   component, whatever the page shows. Use `$this->authorize()` / `abort_unless(auth()->user()?->can(...), 403)`.
2. **Use the permission catalogue.** `can('expenses.approve')` means "for the whole company". For records that
   belong to a department pass the record (it implements `App\Auth\DepartmentScoped`) or the department:
   `can('expenses.approve', $claim)`, so a department-scoped role applies.
3. **Lock ids.** Public component properties can be changed from the browser: mark identifiers `#[Locked]` and
   re-load and re-check records inside actions.
4. **Visitors get the least possible.** Anything reachable without signing in returns only what is meant to be
   public. When a visitor tries to act, dispatch the sign-in sheet: `$this->dispatch('hub:signin')`.
5. **Everything through `lang/`**, in Greek and English. **No external requests**, fonts or images.
6. **Audit what matters** with `App\Services\Audit::log('expenses.approved', $claim, [...])` (append-only,
   hash-chained). Register the model in the morph map (`Relation::morphMap`) so the audit subject has a short, stable name.

## 3. Live updates

Pages that other people change while you look at them use `wire:poll.visible.{{ config('portal.live.poll_seconds') }}s`
(refreshes only while the tab is visible). With `HUB_LIVE=reverb` the same pages are also pushed
([docs/LIVE_UPDATES.md](LIVE_UPDATES.md)). To take part, use `live_poll()` for the interval (it becomes a slow safety
net when pushing), put a `data-live` attribute on the component's root element, and dispatch an event such as
`BookingChanged` (a `ShouldBroadcastNow` event on a public channel that carries no personal data) after you save.
The page then refreshes through the normal component render, so permissions apply as usual. Keep polled queries
cheap and bounded.

### Look and feel: one glass, four thicknesses

Build screens from the shared classes and never set your own blur, fill or border on a panel, so every module looks
like the Hub and follows the person's Appearance settings, the pack's glass tuning and the accessibility media queries
(reduced transparency, increased contrast):

| Class | Use it for |
| --- | --- |
| `glass` (and `card`, `tile`) | Panels and cards: regular glass, frost behind a calm fill, with a soft painted rim. |
| `glass-strong` | Menus, sheets and other floating panels that hold text over whatever is behind them. Thicker, and the edge is refracted. |
| `glass-clear` | Floating chrome (top bar, rail, tab bar, tools): Apple's "clear" Liquid Glass. Mostly see-through, thin blur, strong lens at the edge. |
| `glass-thin` (`btn`, `chip`, `field`) | Controls on a panel: same rim and fill tokens, no blur of their own. |

Two rules keep the glass blurring: never put `backdrop-filter`, `opacity`, `filter` or `mix-blend-mode` on an element
that *contains* glass (a menu inside a panel would then only see the panel's insides, and the page behind it stays
sharp), and fade or slide panels with `transform` only. The pane itself is a layer inside the element, so nested glass
works; `tests/Feature/GlassCssTest.php` guards this. The lit edge and the lens are drawn by `resources/js/glass.js`
(built on [TrueGlass](https://github.com/kicode01/trueglass), MIT): an SVG displacement filter on Chromium, a shared
WebGL2 stage on Safari, Firefox and phones, and plain CSS frost where neither is available or when the device asks for
less transparency. How blurred glass is (and how much of the background shows through) is
the company's setting (`branding.glass`) and, per person, **Appearance → Glass blur**.

Icons are Boxicons: `icon_svg('bx-calendar', 'size-5')` (outline) or `bxs-…` (solid). Keep text on glass at 4.5:1; the
accessibility check in the browser (axe) is part of how the Hub is verified.

## 4. A pack file

Implement `App\Packs\PackSection`:

```php
public function file(): string { return 'expenses.yaml'; }
public function validate(array $data, array $context = []): array { /* plain-language problems */ }
public function install(array $data): array { /* idempotent; matched by keys; never deletes history */ return ['categories' => 3]; }
```

Return it from `packSections()`. `php artisan pack:install <pack> --validate-only` then reports its problems
together with the rest. `$context['departments']` lists the department keys the pack (or the database) knows.

## 5. Migrations and tests

Put migrations in `database/migrations` with a date prefix after the core ones (`0001_09_01_…`). Tests live in
`tests/Feature`; `tests/TestCase.php` has `installDemo()`, `makeUser(['employee'])`,
`makeUser([['manager', 'logistics']])` (department-scoped role) and `department('quality')`.

At minimum test: what a visitor sees, each role's permissions, direct action calls without permission
(`Livewire::test(...)->call(...)->assertForbidden()`), and the pack section.
