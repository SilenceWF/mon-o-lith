<?php

namespace App\Modules\Assets;

use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\Department;
use App\Packs\PackSection;
use App\Support\Icons;

/**
 * assets.yaml: categories (laptops, company cars…) and the items in them. Matched by key and updated; nothing is
 * ever deleted (items may have a history).
 */
class AssetsPackSection implements PackSection
{
    public function file(): string
    {
        return 'assets.yaml';
    }

    public function validate(array $data, array $context = []): array
    {
        $e = [];
        $at = 'assets.yaml';
        $categoryKeys = [];
        foreach (array_values((array) ($data['categories'] ?? [])) as $i => $c) {
            $where = "$at categories item ".($i + 1);
            if (! preg_match('/^[a-z0-9_-]+$/', (string) ($c['key'] ?? ''))) {
                $e[] = "$where: 'key' is required (lowercase letters, digits, '-' and '_').";
            } elseif (in_array($c['key'], $categoryKeys, true)) {
                $e[] = "$where: duplicate key '{$c['key']}'.";
            }
            $categoryKeys[] = $c['key'] ?? null;
            if (blank($c['name'] ?? null)) {
                $e[] = "$where: 'name' is required.";
            }
            if (isset($c['kind']) && ! in_array($c['kind'], AssetCategory::KINDS, true)) {
                $e[] = "$where: kind must be one of: ".implode(', ', AssetCategory::KINDS).'.';
            }
            if (isset($c['icon']) && ! Icons::exists((string) $c['icon'])) {
                $e[] = "$where: icon '{$c['icon']}' is not a Boxicons icon (names like bx-laptop, see boxicons.com).";
            }
        }
        $knownCategories = array_merge($categoryKeys, AssetCategory::query()->pluck('key')->all());

        $keys = [];
        $tags = [];
        foreach (array_values((array) ($data['items'] ?? [])) as $i => $a) {
            $where = "$at items item ".($i + 1);
            if (! preg_match('/^[a-z0-9_-]+$/', (string) ($a['key'] ?? ''))) {
                $e[] = "$where: 'key' is required (lowercase letters, digits, '-' and '_').";
            } elseif (in_array($a['key'], $keys, true)) {
                $e[] = "$where: duplicate key '{$a['key']}'.";
            }
            $keys[] = $a['key'] ?? null;
            if (! is_string($a['name'] ?? null) || trim($a['name']) === '' || mb_strlen($a['name']) > 120) {
                $e[] = "$where: 'name' is required (plain text, up to 120 characters).";
            }
            if (! in_array($a['category'] ?? null, $knownCategories, true)) {
                $e[] = "$where: unknown category '".($a['category'] ?? '')."'.";
            }
            if (isset($a['department']) && ! in_array($a['department'], (array) ($context['departments'] ?? []), true)) {
                $e[] = "$where: unknown department '{$a['department']}'.";
            }
            if (isset($a['tag'])) {
                $tag = (string) $a['tag'];
                if ($tag === '' || mb_strlen($tag) > 40) {
                    $e[] = "$where: tag must be 1 to 40 characters.";
                } elseif (in_array($tag, $tags, true)) {
                    $e[] = "$where: tag '$tag' appears twice.";
                } elseif (Asset::where('tag', $tag)->where(fn ($q) => $q->whereNull('key')->orWhere('key', '!=', $a['key'] ?? ''))->exists()) {
                    $e[] = "$where: tag '$tag' is already used by another item.";
                }
                $tags[] = $tag;
            }
        }
        if (! isset($data['categories']) && ! isset($data['items'])) {
            $e[] = "$at: needs 'categories' and/or 'items'.";
        }

        return $e;
    }

    public function install(array $data): array
    {
        $categories = $items = 0;
        foreach (array_values((array) ($data['categories'] ?? [])) as $i => $c) {
            AssetCategory::updateOrCreate(['key' => $c['key']], [
                'name' => $this->tr($c['name']), 'icon' => Icons::canonical($c['icon'] ?? null) ?? 'bx-laptop',
                'kind' => $c['kind'] ?? 'equipment', 'sort_order' => $i + 1,
            ]);
            $categories++;
        }
        $categoryIds = AssetCategory::pluck('id', 'key');
        foreach (array_values((array) ($data['items'] ?? [])) as $i => $a) {
            Asset::updateOrCreate(['key' => $a['key']], [
                'category_id' => $categoryIds[$a['category']], 'name' => trim($a['name']), 'tag' => $a['tag'] ?? null,
                'notes' => $a['notes'] ?? null, 'is_active' => (bool) ($a['active'] ?? true), 'sort_order' => $i + 1,
                'department_id' => isset($a['department']) ? Department::where('key', $a['department'])->value('id') : null,
            ]);
            $items++;
        }

        return ['asset_categories' => $categories, 'assets' => $items];
    }

    private function tr(mixed $value): array
    {
        return is_array($value) ? $value : [setting('default_locale', 'el') => (string) $value];
    }
}
