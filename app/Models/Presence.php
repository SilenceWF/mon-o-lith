<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One person's own word about where they work on one day. See App\Services\Presence\Presence. */
class Presence extends Model
{
    public const OFFICE = 'office';

    public const REMOTE = 'remote';

    public const AWAY = 'away';

    public const STATUSES = [self::OFFICE, self::REMOTE, self::AWAY];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['on' => 'date:Y-m-d'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
