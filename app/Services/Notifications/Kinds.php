<?php

namespace App\Services\Notifications;

use App\Models\User;

/**
 * Everything the Hub can tell a person, one entry per kind, with the ways it can reach them and what each starts as.
 *
 *  bell  the list behind the bell icon (silent, always there when they open the Hub)
 *  push  a message on their phone or computer, even when the Hub is closed (only on devices they switched on)
 *  mail  an email (only where there is one worth sending)
 *
 * "essential" kinds always reach the bell: they are about something the person must not miss because it costs somebody something
 * (a booking that was given away, equipment that is overdue, a reminder they set themselves).
 * "needs" is the permission that makes a kind relevant; people who cannot get it never see it on their page.
 */
final class Kinds
{
    public const BELL = 'bell';

    public const PUSH = 'push';

    public const MAIL = 'mail';

    public const CHANNELS = [self::BELL, self::PUSH, self::MAIL];

    /**
     * @return array<string, array{group: string, bell: bool, push: bool, mail: ?bool, essential: bool, needs: ?string}>
     *                                                                                                                   mail: null = this kind has no email; bool = its default
     */
    public static function all(): array
    {
        return [
            'reminder' => ['group' => 'me', 'bell' => true, 'push' => true, 'mail' => null, 'essential' => true, 'needs' => 'planner.use'],
            'booking_update' => ['group' => 'rooms', 'bell' => true, 'push' => true, 'mail' => true, 'essential' => false, 'needs' => 'rooms.book'],
            'checkin_reminder' => ['group' => 'rooms', 'bell' => true, 'push' => true, 'mail' => null, 'essential' => false, 'needs' => 'rooms.book'],
            'booking_released' => ['group' => 'rooms', 'bell' => true, 'push' => true, 'mail' => null, 'essential' => true, 'needs' => 'rooms.book'],
            'onboarding_task' => ['group' => 'me', 'bell' => true, 'push' => true, 'mail' => null, 'essential' => false, 'needs' => 'onboarding.use'],
            'visitor_arrived' => ['group' => 'visitors', 'bell' => true, 'push' => true, 'mail' => null, 'essential' => false, 'needs' => 'visitors.use'],
            'asset_overdue' => ['group' => 'equipment', 'bell' => true, 'push' => true, 'mail' => null, 'essential' => true, 'needs' => 'assets.use'],
            'asset_deadline' => ['group' => 'equipment', 'bell' => true, 'push' => true, 'mail' => null, 'essential' => true, 'needs' => 'assets.manage'],
            'board_comment' => ['group' => 'boards', 'bell' => true, 'push' => false, 'mail' => null, 'essential' => false, 'needs' => 'boards.view'],
            'app_alert' => ['group' => 'company', 'bell' => true, 'push' => true, 'mail' => null, 'essential' => false, 'needs' => null],
            'announcement' => ['group' => 'company', 'bell' => true, 'push' => true, 'mail' => null, 'essential' => false, 'needs' => null],
        ];
    }

    public static function has(string $kind): bool
    {
        return array_key_exists($kind, self::all());
    }

    /** @return array{group: string, bell: bool, push: bool, mail: ?bool, essential: bool, needs: ?string} */
    public static function get(string $kind): array
    {
        return self::all()[$kind] ?? ['group' => 'company', 'bell' => true, 'push' => true, 'mail' => null, 'essential' => false, 'needs' => null];
    }

    /** Can this kind reach people by this channel at all? */
    public static function offers(string $kind, string $channel): bool
    {
        return match ($channel) {
            self::BELL, self::PUSH => true,
            self::MAIL => self::get($kind)['mail'] !== null,
            default => false,
        };
    }

    /**
     * What this person's page lists, in groups, in this order.
     *
     * @return array<string, string[]> group => kinds
     */
    public static function for(User $user): array
    {
        $groups = [];
        foreach (self::all() as $kind => $def) {
            if ($def['needs'] === null || $user->can($def['needs'])) {
                $groups[$def['group']][] = $kind;
            }
        }

        return $groups;
    }
}
