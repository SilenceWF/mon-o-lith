<?php

namespace App\Modules\Onboarding;

use App\Models\AssetCategory;
use App\Models\Department;
use App\Models\OnboardingStep;
use App\Models\OnboardingTemplate;
use App\Models\Room;
use App\Packs\PackSection;

/**
 * onboarding.yaml: what new starters need, per department or for everybody. Templates are matched by key and replaced
 * as a whole; templates made on the administration page (no key) are never touched. Equipment categories and rooms are named by
 * their key (from assets.yaml and rooms.yaml); one that does not exist (yet) leaves a plain step.
 */
class OnboardingPackSection implements PackSection
{
    public function file(): string
    {
        return 'onboarding.yaml';
    }

    public function validate(array $data, array $context = []): array
    {
        $e = [];
        $at = 'onboarding.yaml';
        $keys = [];
        foreach (array_values((array) ($data['templates'] ?? [])) as $i => $t) {
            $where = "$at templates item ".($i + 1);
            if (! preg_match('/^[a-z0-9_-]{1,60}$/', (string) ($t['key'] ?? ''))) {
                $e[] = "$where: 'key' is required (lowercase letters, digits, '-' and '_', up to 60).";
            } elseif (in_array($t['key'], $keys, true)) {
                $e[] = "$where: duplicate key '{$t['key']}'.";
            }
            $keys[] = $t['key'] ?? null;
            if (blank($t['name'] ?? null)) {
                $e[] = "$where: 'name' is required.";
            }
            if (isset($t['department']) && ! in_array($t['department'], (array) ($context['departments'] ?? []), true)) {
                $e[] = "$where: unknown department '{$t['department']}' (leave it out for a template for everybody).";
            }
            $steps = array_values((array) ($t['steps'] ?? []));
            if ($steps === []) {
                $e[] = "$where: needs at least one step.";
            }
            foreach ($steps as $s => $step) {
                $sw = "$where step ".($s + 1);
                if (blank($step['title'] ?? null) || (is_string($step['title']) && mb_strlen($step['title']) > 160)) {
                    $e[] = "$sw: 'title' is required (up to 160 characters).";
                }
                $owner = (string) ($step['owner'] ?? 'starter');
                if (! preg_match('/^(starter|manager|role:[a-z0-9_-]{1,60})$/', $owner)) {
                    $e[] = "$sw: 'owner' must be starter, manager or role:<role key>.";
                }
                if (isset($step['day']) && (! is_int($step['day']) || abs($step['day']) > 365)) {
                    $e[] = "$sw: 'day' must be a whole number of days from the start date (negative: before), at most 365.";
                }
                if (isset($step['equipment']) && ! preg_match('/^[a-z0-9_-]+$/', (string) $step['equipment'])) {
                    $e[] = "$sw: 'equipment' is the key of an equipment category.";
                }
                if (isset($step['room']) && ! preg_match('/^[a-z0-9_-]+$/', (string) $step['room'])) {
                    $e[] = "$sw: 'room' is the key of a room.";
                }
                if (isset($step['equipment'], $step['room'])) {
                    $e[] = "$sw: a step is about equipment or a room, not both.";
                }
                if (isset($step['time']) && ! preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) $step['time'])) {
                    $e[] = "$sw: 'time' must look like 10:00.";
                }
                if (isset($step['minutes']) && (! is_int($step['minutes']) || $step['minutes'] < 15 || $step['minutes'] > 480)) {
                    $e[] = "$sw: 'minutes' must be a whole number from 15 to 480.";
                }
                if (isset($step['url']) && ! preg_match('~^https://[^\s]{3,290}$~', (string) $step['url'])) {
                    $e[] = "$sw: 'url' must be an https link.";
                }
            }
        }
        if (! isset($data['templates'])) {
            $e[] = "$at: needs 'templates'.";
        }

        return $e;
    }

    public function install(array $data): array
    {
        $templates = $steps = 0;
        $categories = AssetCategory::pluck('id', 'key');
        $rooms = Room::pluck('id', 'key');
        foreach (array_values((array) ($data['templates'] ?? [])) as $t) {
            $template = OnboardingTemplate::updateOrCreate(['key' => $t['key']], [
                'name' => $this->tr($t['name']), 'department_id' => isset($t['department']) ? Department::where('key', $t['department'])->value('id') : null,
            ]);
            $template->steps()->delete();
            foreach (array_values((array) ($t['steps'] ?? [])) as $n => $s) {
                $owner = (string) ($s['owner'] ?? 'starter');
                $category = isset($s['equipment']) ? ($categories[$s['equipment']] ?? null) : null;
                $room = isset($s['room']) ? ($rooms[$s['room']] ?? null) : null;
                OnboardingStep::create([
                    'template_id' => $template->id, 'sort' => $n + 1, 'title' => $this->tr($s['title']), 'detail' => isset($s['detail']) ? $this->tr($s['detail']) : null,
                    'owner' => str_starts_with($owner, 'role:') ? 'role' : $owner, 'owner_role' => str_starts_with($owner, 'role:') ? substr($owner, 5) : null,
                    'kind' => $category ? 'equipment' : ($room ? 'room' : 'task'), 'asset_category_id' => $category, 'room_id' => $room,
                    'room_time' => $room ? ($s['time'] ?? '10:00') : null, 'room_minutes' => $room ? ($s['minutes'] ?? 60) : null,
                    'day_offset' => (int) ($s['day'] ?? 0), 'url' => $s['url'] ?? null,
                ]);
                $steps++;
            }
            $templates++;
        }

        return ['onboarding_templates' => $templates, 'onboarding_steps' => $steps];
    }

    private function tr(mixed $value): array
    {
        return is_array($value) ? $value : [setting('default_locale', 'el') => (string) $value];
    }
}
