<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Schema;

class Department extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['name' => 'array'];

    /** Keys of existing departments; empty when the database is not set up yet (e.g. validating a pack). */
    public static function existingKeys(): array
    {
        try {
            return Schema::hasTable('departments') ? static::query()->pluck('key')->all() : [];
        } catch (\Throwable) {
            return [];
        }
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('is_lead')->withTimestamps()->orderBy('name');
    }

    public function leads(): BelongsToMany
    {
        return $this->users()->wherePivot('is_lead', true);
    }

    public function label(): string
    {
        return loc($this->name);
    }

    /** Black or white, whichever reads better on this department's colour. */
    public function textColor(): string
    {
        return contrast_color($this->color);
    }

    /** Addresses for a team-wide notification: the group mailbox, else every active member. */
    public function notifyAddresses(): array
    {
        if ($this->notify_email) {
            return [$this->notify_email];
        }

        return $this->users()->where('is_active', true)->whereNotNull('email')->pluck('email')->all();
    }
}
