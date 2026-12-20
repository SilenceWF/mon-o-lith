<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Audit
{
    /**
     * Append an entry to the audit trail. The subject is what the action was about: a person
     * (stored as target_user_id) or any other record (a booking, a room…). The actor defaults
     * to the signed-in user.
     */
    public static function log(string $action, Model|int|null $subject = null, array $metadata = [], User|int|null $actor = null): AuditLog
    {
        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();

        $target = $subject instanceof User ? $subject->id : (is_int($subject) ? $subject : null);
        $subjectType = $subject instanceof Model && ! $subject instanceof User ? $subject->getMorphClass() : null;
        $subjectId = $subjectType ? $subject->getKey() : null;

        return DB::transaction(function () use ($action, $target, $subjectType, $subjectId, $metadata, $actor, $request) {
            $prev = AuditLog::query()->lockForUpdate()->latest('id')->value('hash');

            $row = [
                'actor_user_id' => $actor instanceof User ? $actor->id : ($actor ?? auth()->id()),
                'target_user_id' => $target,
                'subject_type' => $subjectType,
                'subject_id' => $subjectId,
                'action' => $action,
                'metadata' => $metadata ?: null,
                'ip_address' => self::ip($request?->ip()),
                'user_agent' => $request ? substr((string) $request->userAgent(), 0, 1000) : 'console',
                'created_at' => now()->utc()->format('Y-m-d H:i:s'),
            ];

            return AuditLog::create($row + ['prev_hash' => $prev, 'hash' => AuditLog::computeHash($prev, $row)]);
        });
    }

    /**
     * What is written down about an address that must not be kept in the clear: the same address always gives the same short
     * code (so repeated attempts can be seen), but the code cannot be turned back into the address.
     */
    public static function pseudonym(string $value): string
    {
        return substr(hash_hmac('sha256', mb_strtolower(trim($value)), (string) config('app.key')), 0, 16);
    }

    /**
     * The IP address as it is stored. The trail cannot be edited afterwards, so data minimisation happens when writing: by
     * default the last part is dropped (203.0.113.0, 2001:db8:abcd::), which is enough to see where from but not who.
     * AUDIT_IP=full keeps the whole address (for those with a legal need), AUDIT_IP=none keeps nothing.
     */
    public static function ip(?string $ip): ?string
    {
        $mode = (string) config('portal.audit.ip', 'shorten');
        if ($ip === null || $mode === 'none') {
            return null;
        }
        if ($mode === 'full' || ! filter_var($ip, FILTER_VALIDATE_IP)) {
            return $ip;
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return preg_replace('/\.\d+$/', '.0', $ip);
        }
        $packed = inet_pton($ip);

        return $packed === false ? null : inet_ntop(substr($packed, 0, 6).str_repeat("\0", 10));
    }

    /** Verify the hash chain. Returns the id of the first broken row, or null if intact. */
    public static function firstBrokenLink(): ?int
    {
        $prev = null;
        foreach (AuditLog::query()->orderBy('id')->cursor() as $log) {
            $expected = AuditLog::computeHash($prev, [
                'actor_user_id' => $log->actor_user_id,
                'target_user_id' => $log->target_user_id,
                'subject_type' => $log->subject_type,
                'subject_id' => $log->subject_id,
                'action' => $log->action,
                'metadata' => $log->metadata,
                'ip_address' => $log->ip_address,
                'user_agent' => $log->user_agent,
                'created_at' => $log->created_at->format('Y-m-d H:i:s'),
            ]);
            if ($log->prev_hash !== $prev || $log->hash !== $expected) {
                return $log->id;
            }
            $prev = $log->hash;
        }

        return null;
    }
}
