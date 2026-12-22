<?php

namespace App\Support;

use App\Services\Alerts\Alerts;

/**
 * What personal data the Hub keeps, why, how long and where it is dealt with. Shown to administrators (Privacy and data) and, in
 * plain words, to everybody (the privacy notice). The legal basis is a suggestion: the organisation is the controller and decides.
 */
class PrivacyInventory
{
    /**
     * @return array<int, array{key: string, about: string, retention: string, basis: string}>
     */
    public static function all(): array
    {
        $p = app(Privacy::class);
        $days = fn (string $k) => trans_choice('privacy.units.days', $p->value($k), ['count' => $p->value($k)]);
        $leavers = $p->value('leavers');

        return [
            ['key' => 'account', 'basis' => 'contract', 'retention' => $leavers === 0 ? __('privacy.inventory.account.keep') : __('privacy.inventory.account.until', ['months' => $leavers])],
            ['key' => 'bookings', 'basis' => 'legitimate', 'retention' => __('privacy.inventory.bookings.keep')],
            ['key' => 'planner', 'basis' => 'contract', 'retention' => __('privacy.inventory.planner.keep')],
            ['key' => 'equipment', 'basis' => 'legitimate', 'retention' => __('privacy.inventory.equipment.keep')],
            ['key' => 'boards', 'basis' => 'legitimate', 'retention' => __('privacy.inventory.boards.keep')],
            ['key' => 'visitors', 'basis' => 'legitimate', 'retention' => $days('visitors').'. '.__('privacy.inventory.visitors.email_keep')],
            ['key' => 'onboarding', 'basis' => 'contract', 'retention' => __('privacy.inventory.onboarding.keep', ['days' => $p->value('onboarding')])],
            ['key' => 'presence', 'basis' => 'consent', 'retention' => __('privacy.inventory.presence.keep')],
            ['key' => 'alerts', 'basis' => 'legitimate', 'retention' => __('privacy.inventory.alerts.keep', ['days' => Alerts::TTL_DAYS])],
            ['key' => 'notifications', 'basis' => 'legitimate', 'retention' => $days('notifications')],
            ['key' => 'devices', 'basis' => 'consent', 'retention' => __('privacy.inventory.devices.keep', ['count' => $p->value('devices')])],
            ['key' => 'audit', 'basis' => 'security', 'retention' => __('privacy.inventory.audit.keep')],
            ['key' => 'cookies', 'basis' => 'necessary', 'retention' => __('privacy.inventory.cookies.keep')],
        ];
    }

    /** The rows with their texts. @return array<int, array{key: string, what: string, why: string, retention: string, basis: string, basis_key: string}> */
    public static function rows(): array
    {
        return array_map(fn (array $r) => [
            'key' => $r['key'], 'what' => __('privacy.inventory.'.$r['key'].'.what'), 'why' => __('privacy.inventory.'.$r['key'].'.why'),
            'retention' => $r['retention'], 'basis' => __('privacy.basis.'.$r['basis']), 'basis_key' => $r['basis'],
        ], self::all());
    }
}
