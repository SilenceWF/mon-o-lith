<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * A wall display (digital signage): a TV or tablet that turns through slides by itself and needs no sign-in. It is reached
 * through a signed link that also carries the screen's secret, so a link that was handed out can be revoked.
 */
class Screen extends Model
{
    /** What a screen can show, in the order they are offered. */
    public const SLIDES = ['rooms_now', 'rooms_today', 'announcements', 'equipment', 'visitors'];

    public const MIN_SECONDS = 5;

    public const MAX_SECONDS = 120;

    protected $guarded = ['id'];

    protected $hidden = ['secret'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'show_titles' => 'boolean', 'slides' => 'array', 'seconds' => 'integer'];
    }

    protected static function booted(): void
    {
        static::creating(function (Screen $screen) {
            $screen->secret ??= Str::random(32);
        });
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(RoomArea::class, 'area_id');
    }

    /** The slides this screen turns through, in the order they are shown (unknown names are ignored). @return string[] */
    public function slideKeys(): array
    {
        return array_values(array_intersect((array) $this->slides, self::SLIDES));
    }

    public function regenerateSecret(): void
    {
        $this->forceFill(['secret' => Str::random(32)])->save();
    }

    public function displayUrl(): string
    {
        return URL::signedRoute('screens.show', ['screen' => $this->id, 'k' => $this->secret]);
    }
}
