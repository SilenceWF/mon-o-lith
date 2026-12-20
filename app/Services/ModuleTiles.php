<?php

namespace App\Services;

use App\Models\HubApp;
use App\Modules\ModuleRegistry;
use App\Support\Settings;

/**
 * Gives every native module its launcher tile without anybody having to reinstall a pack.
 *
 * A module's tile is offered once per Hub: when it is missing and has never been offered, it is created, and the module is
 * remembered. After that an administrator is in charge: disabling, reordering or deleting the tile sticks. A pack that
 * lists the module's tile itself wins (the pack's version is installed over this one).
 */
class ModuleTiles
{
    public function __construct(private ModuleRegistry $modules, private Settings $settings) {}

    /** @return int how many tiles were created */
    public function offer(): int
    {
        $offered = (array) $this->settings->get('tiles_offered', []);
        $created = 0;
        foreach ($this->modules->all() as $key => $module) {
            $tile = $module->tile();
            if ($tile === null || in_array($key, $offered, true)) {
                continue;
            }
            $offered[] = $key;
            if (HubApp::where('key', $key)->exists()) {
                continue;
            }
            HubApp::create([
                'key' => $key, 'kind' => 'native', 'name' => $this->translate($tile['name']), 'description' => $this->translate($tile['description']),
                'icon' => $tile['icon'], 'visibility' => $tile['visibility'], 'permission' => $tile['permission'] ?? null, 'open_in' => 'blank',
                'sort_order' => (int) HubApp::max('sort_order') + 1, 'is_enabled' => true,
            ]);
            $created++;
        }
        $this->settings->set('tiles_offered', array_values(array_unique($offered)));

        return $created;
    }

    /** @return array<string, string> the text in every language of the Hub */
    private function translate(string $key): array
    {
        return collect(ui_locales())->mapWithKeys(fn ($locale) => [$locale => __($key, [], $locale)])->all();
    }
}
