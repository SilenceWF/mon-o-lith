<?php

namespace App\Packs;

use App\Auth\Permissions;
use App\Models\Department;
use App\Models\HubApp;
use App\Models\Role;
use App\Models\User;
use App\Modules\ModuleRegistry;
use App\Services\Audit;
use App\Services\ModuleTiles;
use App\Services\Notifications\Kinds;
use App\Services\Roles;
use App\Services\Roster;
use App\Support\Icons;
use App\Support\Logo;
use App\Support\Settings;
use App\Support\Styles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;
use ZipArchive;

/**
 * Reads a company pack (a folder or a .zip of one), validates it and loads it into the
 * database. Installing is idempotent: records are matched on stable keys (department key, role key,
 * app key, person email, module keys) and updated; nothing that holds history is ever deleted.
 *
 * See docs/PACK_GUIDE.md for the format.
 */
class PackLoader
{
    public const FONTS = ['commissioner', 'manrope'];

    private const COLOR_KEYS = ['primary', 'primary_dark', 'on_primary', 'header', 'canvas', 'surface'];

    /** Limits when unpacking a .zip pack. */
    private const MAX_ZIP_FILES = 500;

    private const MAX_ZIP_BYTES = 52428800;

    private const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'svg'];

    private array $errors = [];

    public function __construct(
        private Settings $settings,
        private Roster $roster,
        private ModuleRegistry $modules,
        private Roles $roles,
    ) {}

    /**
     * A file named in the pack, as a real path inside the pack folder, or null. Rejects absolute paths, `..`,
     * Windows drive letters, NUL bytes and symlinks that lead out of the folder: a pack is often someone
     * else's file and must never be able to name (and so publish) anything outside itself.
     */
    private function packFile(string $dir, mixed $relative): ?string
    {
        $relative = (string) $relative;
        if ($relative === '' || str_contains($relative, "\0") || str_starts_with($relative, '/') || str_starts_with($relative, '\\')
            || preg_match('~^[A-Za-z]:~', $relative) || preg_match('~(^|[\\\\/])\.\.([\\\\/]|$)~', $relative)) {
            return null;
        }
        $root = realpath($dir);
        $path = realpath($dir.'/'.$relative);
        if ($root === false || $path === false || ! is_file($path)) {
            return null;
        }

        return str_starts_with($path, rtrim($root, '/\\').DIRECTORY_SEPARATOR) ? $path : null;
    }

    /** Problems with a pack logo/favicon/background: wrong place, wrong type, unsafe SVG, not an image. */
    private function imageProblem(string $dir, mixed $relative, array $extensions): ?string
    {
        $path = $this->packFile($dir, $relative);
        if ($path === null) {
            return "'$relative' was not found inside the pack (paths must stay within the pack folder).";
        }
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if (! in_array($extension, $extensions, true)) {
            return "'$relative' must be one of: ".implode(', ', $extensions).'.';
        }
        try {
            if ($extension === 'svg') {
                Logo::assertSafeSvg((string) file_get_contents($path));
            } elseif ($extension !== 'ico' && ! @getimagesize($path)) {
                return "'$relative' is not a valid image.";
            }
        } catch (InvalidArgumentException $e) {
            return "'$relative': ".$e->getMessage();
        }

        return null;
    }

    /** Resolve a folder or zip to a pack folder (the one containing pack.yaml). */
    public function resolve(string $path): string
    {
        if (is_file($path)) {
            $target = storage_path('app/pack-uploads/'.Str::random(12));
            File::ensureDirectoryExists($target);
            $zip = new ZipArchive;
            if ($zip->open($path) !== true) {
                throw new PackException([__('pack.errors.bad_zip')]);
            }
            // A pack is a few small text files and pictures: refuse anything that would unpack to a huge size.
            $total = 0;
            if ($zip->numFiles > self::MAX_ZIP_FILES) {
                throw new PackException([__('pack.errors.too_big')]);
            }
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $total += (int) ($zip->statIndex($i)['size'] ?? 0);
                if ($total > self::MAX_ZIP_BYTES) {
                    throw new PackException([__('pack.errors.too_big')]);
                }
                $name = (string) $zip->getNameIndex($i);
                if (str_contains($name, '..') || str_starts_with($name, '/') || str_contains($name, '\\')) {
                    throw new PackException([__('pack.errors.bad_zip')]);
                }
            }
            $zip->extractTo($target);
            $zip->close();
            $path = $target;
        }

        if (! is_dir($path)) {
            throw new PackException([__('pack.errors.not_found', ['path' => $path])]);
        }
        if (is_file($path.'/pack.yaml')) {
            return $path;
        }
        // Zips usually wrap the pack in one top-level folder.
        foreach (File::directories($path) as $dir) {
            if (is_file($dir.'/pack.yaml')) {
                return $dir;
            }
        }

        throw new PackException([__('pack.errors.no_manifest')]);
    }

    /** Parse and validate. Returns the parsed pack; throws PackException listing every problem. */
    public function read(string $path): array
    {
        $dir = $this->resolve($path);
        $this->errors = [];

        $pack = [
            'dir' => $dir,
            'manifest' => $this->yaml($dir, 'pack.yaml') ?? [],
            'departments' => $this->yaml($dir, 'departments.yaml', optional: true) ?? [],
            'roles' => $this->yaml($dir, 'roles.yaml', optional: true) ?? [],
            'apps' => $this->yaml($dir, 'apps.yaml', optional: true) ?? [],
            'people' => is_file($dir.'/people.csv') ? $this->roster->read($dir.'/people.csv', 'csv') : [],
            'sections' => [],
        ];
        foreach ($this->modules->packSections() as $section) {
            $data = $this->yaml($dir, $section->file(), optional: true);
            if ($data !== null) {
                $pack['sections'][$section->file()] = ['section' => $section, 'data' => $data];
            }
        }

        $this->validate($pack);

        if ($this->errors) {
            throw new PackException($this->errors);
        }

        return $pack;
    }

    /** Install a pack. Returns counts of what was loaded. */
    public function install(string $path): array
    {
        $pack = $this->read($path);
        $m = $pack['manifest'];

        $summary = DB::transaction(function () use ($pack) {
            $this->storeSettings($pack);
            $this->roles->ensureSystemRoles();

            foreach (array_values($pack['departments']) as $i => $d) {
                Department::updateOrCreate(['key' => $d['key']], [
                    'name' => $this->tr($d['name']),
                    'color' => strtoupper($d['color'] ?? '#64748B'),
                    'notify_email' => isset($d['notify_email']) ? strtolower((string) $d['notify_email']) : null,
                    'sort_order' => $i + 1,
                ]);
            }

            $rolesAdded = $this->installRoles($pack['roles']);
            $appsCount = $this->installApps($pack['apps']);
            app(ModuleTiles::class)->offer(); // native modules the pack does not list still get their tile

            [$created, $updated] = $this->roster->apply($pack['people']);

            $summary = [
                'departments' => count($pack['departments']),
                'roles' => count($pack['roles']),
                'roles_added' => $rolesAdded,
                'apps' => $appsCount,
                'people_created' => $created,
                'people_updated' => $updated,
            ];
            foreach ($pack['sections'] as $file => ['section' => $section, 'data' => $data]) {
                $summary += $section->install($data);
            }

            return $summary;
        });

        $this->roles->syncDefaults();
        Audit::log('pack.installed', null, ['slug' => $m['slug'], 'version' => $m['version'] ?? null] + $summary);

        return $summary;
    }

    /** Roles are created with their permissions; an existing role only gets its name, description and colour updated. */
    private function installRoles(array $roles): int
    {
        $added = 0;
        foreach (array_values($roles) as $i => $r) {
            $role = Role::firstOrNew(['key' => $r['key']]);
            $isNew = ! $role->exists;
            $role->fill([
                'name' => $this->tr($r['name']),
                'description' => isset($r['description']) ? $this->tr($r['description']) : $role->description,
                'color' => strtoupper($r['color'] ?? $role->color ?? '#64748B'),
            ]);
            if ($isNew) {
                $role->is_system = false;
                $role->sort_order = 100 + $i;
            }
            $role->save();
            if ($isNew) {
                $role->setPermissions((array) ($r['permissions'] ?? []));
                $added++;
            }
        }

        return $added;
    }

    private function installApps(array $apps): int
    {
        foreach (array_values($apps) as $i => $a) {
            HubApp::updateOrCreate(['key' => $a['key']], [
                'kind' => $a['kind'] ?? 'link',
                'name' => $this->tr($a['name']),
                'description' => isset($a['description']) ? $this->tr($a['description']) : null,
                'icon' => Icons::canonical($a['icon'] ?? null) ?? Icons::DEFAULT_TILE,
                'color' => isset($a['color']) ? strtoupper($a['color']) : null,
                'url' => $a['url'] ?? null,
                'open_in' => $a['open_in'] ?? 'blank',
                'visibility' => $a['visibility'] ?? 'auth',
                'permission' => $a['permission'] ?? null,
                'sort_order' => $i + 1,
                'is_enabled' => (bool) ($a['enabled'] ?? true),
            ]);
        }

        return count($apps);
    }

    private function storeSettings(array $pack): void
    {
        $m = $pack['manifest'];
        $dir = $pack['dir'];

        // A logo or favicon uploaded in Admin → Settings wins over the pack's.
        $current = (array) $this->settings->get('branding', []);
        $files = [];
        foreach (['logo', 'logo_dark', 'favicon'] as $kind) {
            $keepAdmin = ($current[$kind.'_source'] ?? null) === 'admin';
            $files[$kind] = $keepAdmin ? ($current[$kind] ?? null) : null;
            $files[$kind.'_source'] = $keepAdmin ? 'admin' : null;
            $source = $this->packFile($dir, $m['branding'][$kind] ?? null);
            if (! $keepAdmin && $source) {
                $files[$kind] = $kind.'.'.strtolower(pathinfo($source, PATHINFO_EXTENSION));
                File::ensureDirectoryExists(storage_path('app/pack/branding'));
                File::copy($source, storage_path('app/pack/branding/'.$files[$kind]));
            }
        }

        $this->settings->set('pack', ['slug' => $m['slug'], 'version' => (string) ($m['version'] ?? '1'), 'installed_at' => now()->toIso8601String()]);
        $this->settings->set('company', $m['company']);
        $this->settings->set('locales', array_values($m['locales'] ?? ['el', 'en']));
        $this->settings->set('default_locale', $m['default_locale'] ?? ($m['locales'][0] ?? 'el'));
        $this->settings->set('timezone', $m['timezone'] ?? 'Europe/Athens');
        $this->settings->set('notifications', ['defaults' => (array) ($m['notifications']['defaults'] ?? [])]);
        $this->settings->set('location', isset($m['location']['latitude'], $m['location']['longitude']) ? ['latitude' => (float) $m['location']['latitude'], 'longitude' => (float) $m['location']['longitude']] : null);
        $this->settings->set('branding', array_filter($files + [
            'font' => $m['branding']['font'] ?? 'commissioner',
            'colors' => self::normaliseColors((array) ($m['branding']['colors'] ?? [])),
            'glass' => (array) ($m['branding']['glass'] ?? []),
            'style' => $m['branding']['style'] ?? null,
            'backgrounds' => $this->storeBackgrounds((array) ($m['branding']['backgrounds'] ?? []), $dir),
        ], fn ($v) => $v !== null && $v !== []));
    }

    /** Copies the pack's background images next to the branding and returns what the app needs to show them. */
    private function storeBackgrounds(array $b, string $dir): array
    {
        $images = [];
        File::ensureDirectoryExists(storage_path('app/pack/backgrounds'));
        foreach ((array) ($b['images'] ?? []) as $image) {
            $file = $image['key'].'.'.strtolower(pathinfo((string) $image['file'], PATHINFO_EXTENSION));
            File::copy((string) $this->packFile($dir, $image['file']), storage_path('app/pack/backgrounds/'.$file));
            $images[] = ['key' => $image['key'], 'name' => $this->tr($image['name'] ?? $image['key']), 'file' => $file];
        }
        $gradients = [];
        foreach ((array) ($b['gradients'] ?? []) as $g) {
            $gradients[] = ['key' => $g['key'], 'name' => $this->tr($g['name'] ?? $g['key']), 'colors' => array_values($g['colors'])];
        }

        return array_filter(['default' => $b['default'] ?? null, 'gradients' => $gradients, 'images' => $images], fn ($v) => $v !== null && $v !== []);
    }

    /**
     * Colours are given per theme (colors.light / colors.dark). A flat list is read as the
     * light theme; the dark theme then falls back to the built-in dark palette.
     */
    public static function normaliseColors(array $colors): array
    {
        if (! isset($colors['light']) && ! isset($colors['dark'])) {
            $colors = ['light' => $colors];
        }

        return [
            'light' => array_change_key_case((array) ($colors['light'] ?? [])),
            'dark' => array_change_key_case((array) ($colors['dark'] ?? [])),
        ];
    }

    private function validate(array &$pack): void
    {
        $m = $pack['manifest'];
        foreach (['slug', 'company.name', 'locales'] as $key) {
            if (blank(data_get($m, $key))) {
                $this->errors[] = "pack.yaml: '$key' is required.";
            }
        }
        if (isset($m['slug']) && ! preg_match('/^[a-z0-9][a-z0-9_-]*$/', (string) $m['slug'])) {
            $this->errors[] = "pack.yaml: 'slug' may contain only lowercase letters, digits, '-' and '_'.";
        }
        if (isset($m['location'])) {
            $place = (array) $m['location'];
            foreach (['latitude' => 90, 'longitude' => 180] as $axis => $limit) {
                if (! isset($place[$axis]) || ! is_numeric($place[$axis]) || abs((float) $place[$axis]) > $limit) {
                    $this->errors[] = "pack.yaml: location.$axis must be a number from -$limit to $limit (the illustrated home header follows the sun there).";
                }
            }
        }
        foreach (self::normaliseColors((array) data_get($m, 'branding.colors', [])) as $theme => $colors) {
            foreach ($colors as $name => $hex) {
                if (! in_array($name, self::COLOR_KEYS, true)) {
                    $this->errors[] = "pack.yaml: branding.colors.$theme.$name is not a known colour (".implode(', ', self::COLOR_KEYS).').';
                } elseif (! preg_match('/^#[0-9a-fA-F]{6}$/', (string) $hex)) {
                    $this->errors[] = "pack.yaml: branding.colors.$theme.$name must be a 6-digit hex colour like #F08A24.";
                }
            }
        }
        if (isset($m['branding']['font']) && ! in_array($m['branding']['font'], self::FONTS, true)) {
            $this->errors[] = 'pack.yaml: branding.font must be one of: '.implode(', ', self::FONTS).'.';
        }
        foreach (['logo' => Logo::TYPES, 'logo_dark' => Logo::TYPES, 'favicon' => ['ico', 'png', 'svg']] as $kind => $extensions) {
            if (($file = $m['branding'][$kind] ?? null) && ($problem = $this->imageProblem($pack['dir'], $file, $extensions))) {
                $this->errors[] = "pack.yaml: branding.$kind $problem";
            }
        }
        if (isset($m['branding']['style']) && ! in_array($m['branding']['style'], Styles::KEYS, true)) {
            $this->errors[] = 'pack.yaml: branding.style must be one of: '.implode(', ', Styles::KEYS).'.';
        }
        $this->validateGlass((array) ($m['branding']['glass'] ?? []));
        $this->validateNotifications($m['notifications'] ?? []);
        $this->validateBackgrounds((array) ($m['branding']['backgrounds'] ?? []), $pack['dir']);

        $departmentKeys = $this->validateDepartments($pack['departments']);
        $roleKeys = $this->validateRoles($pack['roles']);
        $this->validateApps($pack['apps']);

        array_push($this->errors, ...$this->roster->validate(
            $pack['people'], 'people.csv', $departmentKeys, array_merge(array_keys(Roles::SYSTEM), $roleKeys),
        ));

        $this->requireAnAdministrator($pack['people']);

        foreach ($pack['sections'] as $file => ['section' => $section, 'data' => $data]) {
            foreach ($section->validate($data, ['departments' => array_merge($departmentKeys, Department::existingKeys())]) as $problem) {
                $this->errors[] = $problem;
            }
        }
    }

    /**
     * Somebody must be able to run the Hub. Without an administrator, nobody could sign in to fix anything, and the
     * first-run screen is already closed after the install.
     */
    private function requireAnAdministrator(array $people): void
    {
        $inPack = collect($people)->contains(fn ($p) => collect($p['roles'])->contains(fn ($r) => $r['role'] === 'admin' && $r['department'] === null));
        if ($inPack || User::where('is_active', true)->get()->contains(fn (User $u) => $u->isAdmin())) {
            return;
        }
        $this->errors[] = "people.csv: no administrator. Add at least one person with the role 'admin' (for example: Jane Doe,jane@company.com,admin,,IT Manager,); without one nobody could sign in.";
    }

    /** `notifications.defaults.<kind>.<bell|push|mail>: true|false`: where the company starts people off (they can change it on their own page). */
    private function validateNotifications(mixed $notifications): void
    {
        if (! is_array($notifications)) {
            $this->errors[] = 'pack.yaml: notifications must be a map with a "defaults" entry.';

            return;
        }
        foreach (array_diff(array_keys($notifications), ['defaults']) as $unknown) {
            $this->errors[] = "pack.yaml: notifications.$unknown is not known (only 'defaults').";
        }
        $defaults = $notifications['defaults'] ?? [];
        if (! is_array($defaults)) {
            $this->errors[] = 'pack.yaml: notifications.defaults must be a map of kinds.';

            return;
        }
        foreach ($defaults as $kind => $channels) {
            if (! Kinds::has((string) $kind)) {
                $this->errors[] = "pack.yaml: notifications.defaults.$kind is not a kind of notification (".implode(', ', array_keys(Kinds::all())).').';

                continue;
            }
            foreach ((array) $channels as $channel => $on) {
                if (! in_array($channel, Kinds::CHANNELS, true) || ! Kinds::offers((string) $kind, (string) $channel)) {
                    $this->errors[] = "pack.yaml: notifications.defaults.$kind.$channel: '$kind' cannot be sent by '$channel' (it offers: ".implode(', ', array_filter(Kinds::CHANNELS, fn ($c) => Kinds::offers((string) $kind, $c))).').';
                } elseif (! is_bool($on)) {
                    $this->errors[] = "pack.yaml: notifications.defaults.$kind.$channel must be true or false.";
                } elseif ($channel === Kinds::BELL && ! $on && Kinds::get((string) $kind)['essential']) {
                    $this->errors[] = "pack.yaml: notifications.defaults.$kind.bell cannot be false: '$kind' is essential and always reaches the bell.";
                }
            }
        }
    }

    private function validateGlass(array $glass): void
    {
        foreach (['blur' => [0, 60], 'opacity' => [20, 95]] as $key => [$min, $max]) {
            if (isset($glass[$key]) && (! is_numeric($glass[$key]) || $glass[$key] < $min || $glass[$key] > $max)) {
                $this->errors[] = "pack.yaml: branding.glass.$key must be a number from $min to $max.";
            }
        }
    }

    private function validateBackgrounds(array $b, string $dir): void
    {
        $keys = [];
        foreach ((array) ($b['gradients'] ?? []) as $i => $g) {
            $where = 'pack.yaml: branding.backgrounds.gradients item '.($i + 1);
            if (! preg_match('/^[a-z0-9_-]+$/', (string) ($g['key'] ?? ''))) {
                $this->errors[] = "$where: 'key' is required (lowercase letters, digits, '-' and '_').";
            }
            $colors = (array) ($g['colors'] ?? []);
            if (count($colors) < 2 || count($colors) > 5) {
                $this->errors[] = "$where: 'colors' needs 2 to 5 hex colours.";
            }
            foreach ($colors as $hex) {
                if (! preg_match('/^#[0-9a-fA-F]{6}$/', (string) $hex)) {
                    $this->errors[] = "$where: '$hex' is not a 6-digit hex colour.";
                }
            }
            $keys[] = $g['key'] ?? null;
        }
        foreach ((array) ($b['images'] ?? []) as $i => $image) {
            $where = 'pack.yaml: branding.backgrounds.images item '.($i + 1);
            if (! preg_match('/^[a-z0-9_-]+$/', (string) ($image['key'] ?? ''))) {
                $this->errors[] = "$where: 'key' is required (lowercase letters, digits, '-' and '_').";
            }
            if ($problem = $this->imageProblem($dir, $image['file'] ?? '', self::IMAGE_EXTENSIONS)) {
                $this->errors[] = "$where: $problem";
            }
            $keys[] = $image['key'] ?? null;
        }
        if (count($keys) !== count(array_unique($keys))) {
            $this->errors[] = 'pack.yaml: branding.backgrounds has two entries with the same key.';
        }
    }

    /** @return string[] the department keys the pack defines */
    private function validateDepartments(array $departments): array
    {
        $keys = [];
        foreach (array_values($departments) as $i => $d) {
            $where = 'departments.yaml item '.($i + 1);
            if (blank($d['key'] ?? null) || blank($d['name'] ?? null)) {
                $this->errors[] = "$where: 'key' and 'name' are required.";

                continue;
            }
            if (! preg_match('/^[a-z0-9_-]+$/', (string) $d['key'])) {
                $this->errors[] = "$where: key '{$d['key']}' may contain only lowercase letters, digits, '-' and '_'.";
            }
            if (in_array($d['key'], $keys, true)) {
                $this->errors[] = "$where: duplicate key '{$d['key']}'.";
            }
            $keys[] = $d['key'];
            if (isset($d['color']) && ! preg_match('/^#[0-9a-fA-F]{6}$/', (string) $d['color'])) {
                $this->errors[] = "$where: color must be a 6-digit hex colour.";
            }
            if (isset($d['notify_email']) && ! filter_var($d['notify_email'], FILTER_VALIDATE_EMAIL)) {
                $this->errors[] = "$where: notify_email is not a valid address.";
            }
        }

        return $keys;
    }

    /** @return string[] the role keys the pack defines */
    private function validateRoles(array $roles): array
    {
        // Permissions of every module, so a role file can be checked without a database.
        $known = Permissions::all();
        $keys = [];
        foreach (array_values($roles) as $i => $r) {
            $where = 'roles.yaml item '.($i + 1);
            if (blank($r['key'] ?? null) || blank($r['name'] ?? null)) {
                $this->errors[] = "$where: 'key' and 'name' are required.";

                continue;
            }
            if (! preg_match('/^[a-z0-9_-]+$/', (string) $r['key'])) {
                $this->errors[] = "$where: key '{$r['key']}' may contain only lowercase letters, digits, '-' and '_'.";
            }
            if ($r['key'] === Role::ADMIN) {
                $this->errors[] = "$where: the 'admin' role is built in and cannot be redefined.";
            }
            if (in_array($r['key'], $keys, true)) {
                $this->errors[] = "$where: duplicate key '{$r['key']}'.";
            }
            $keys[] = $r['key'];
            if (isset($r['color']) && ! preg_match('/^#[0-9a-fA-F]{6}$/', (string) $r['color'])) {
                $this->errors[] = "$where: color must be a 6-digit hex colour.";
            }
            foreach ((array) ($r['permissions'] ?? []) as $permission) {
                if (! in_array($permission, $known, true)) {
                    $this->errors[] = "$where: unknown permission '$permission'.";
                }
            }
        }

        return $keys;
    }

    private function validateApps(array $apps): void
    {
        $keys = [];
        foreach (array_values($apps) as $i => $a) {
            $where = 'apps.yaml item '.($i + 1);
            if (! preg_match('/^[a-z0-9_-]+$/', (string) ($a['key'] ?? ''))) {
                $this->errors[] = "$where: 'key' is required (lowercase letters, digits, '-' and '_').";

                continue;
            }
            if (in_array($a['key'], $keys, true)) {
                $this->errors[] = "$where: duplicate key '{$a['key']}'.";
            }
            $keys[] = $a['key'];
            if (blank($a['name'] ?? null)) {
                $this->errors[] = "$where: 'name' is required.";
            }
            $kind = $a['kind'] ?? 'link';
            if (! in_array($kind, HubApp::KINDS, true)) {
                $this->errors[] = "$where: kind must be one of: ".implode(', ', HubApp::KINDS).'.';
            }
            if ($kind === 'link' && ! preg_match('~^(https?://|/)~i', (string) ($a['url'] ?? ''))) {
                $this->errors[] = "$where: a link needs a 'url' starting with http://, https:// or /.";
            }
            if (! empty($a['icon']) && ! Icons::exists((string) $a['icon'])) {
                $this->errors[] = "$where: icon '{$a['icon']}' is not a Boxicons icon (names like bx-calendar or bxs-truck, see boxicons.com).";
            }
            if ($kind === 'native' && ! $this->modules->find($a['key'])) {
                $this->errors[] = "$where: there is no module '{$a['key']}' for this native tile.";
            }
            $visibility = $a['visibility'] ?? 'auth';
            if (! in_array($visibility, HubApp::VISIBILITY, true)) {
                $this->errors[] = "$where: visibility must be one of: ".implode(', ', HubApp::VISIBILITY).'.';
            }
            if ($visibility === 'permission' && ! in_array($a['permission'] ?? null, Permissions::all(), true)) {
                $this->errors[] = "$where: visibility 'permission' needs a known 'permission'.";
            }
            if (isset($a['color']) && ! preg_match('/^#[0-9a-fA-F]{6}$/', (string) $a['color'])) {
                $this->errors[] = "$where: color must be a 6-digit hex colour.";
            }
            if (isset($a['open_in']) && ! in_array($a['open_in'], ['blank', 'self'], true)) {
                $this->errors[] = "$where: open_in must be 'blank' or 'self'.";
            }
        }
    }

    private function yaml(string $dir, string $file, bool $optional = false): ?array
    {
        $path = $dir.'/'.$file;
        if (! is_file($path)) {
            if (! $optional) {
                $this->errors[] = "$file: file is missing.";
            }

            return null;
        }
        try {
            $data = Yaml::parseFile($path);
        } catch (ParseException $e) {
            $this->errors[] = "$file: ".$e->getMessage();

            return null;
        }

        return is_array($data) ? $data : [];
    }

    /** Normalise a translatable value to a locale map. */
    private function tr(mixed $value): array
    {
        return is_array($value) ? $value : [$this->settings->get('default_locale', 'el') => (string) $value];
    }
}
