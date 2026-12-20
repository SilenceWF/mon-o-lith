<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A date by which something about an item must be renewed or done: insurance, the KTEO inspection, a service, a warranty. */
class AssetDeadline extends Model
{
    public const KINDS = ['inspection', 'insurance', 'service', 'road_tax', 'warranty', 'calibration', 'other'];

    /** How long a renewal usually lasts, in months (what "Renewed" suggests as the next date). */
    public const RENEWAL_MONTHS = ['inspection' => 12, 'insurance' => 12, 'service' => 12, 'road_tax' => 12, 'warranty' => 12, 'calibration' => 12, 'other' => 12];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['due_on' => 'date:Y-m-d', 'notified_at' => 'datetime', 'notified_stage' => 'integer'];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function label(): string
    {
        return $this->kind === 'other' && $this->title ? $this->title : __('assets.deadlines.kinds.'.$this->kind);
    }

    /** Whole days from the local date $today to the due date; negative once it has passed. */
    public function daysLeft(string $today): int
    {
        return (int) CarbonImmutable::createFromFormat('Y-m-d', $today, 'UTC')->startOfDay()
            ->diffInDays(CarbonImmutable::createFromFormat('Y-m-d', $this->due_on->format('Y-m-d'), 'UTC')->startOfDay(), false);
    }

    /** 'overdue', 'soon' (within a month) or 'ok'. */
    public function state(string $today): string
    {
        $left = $this->daysLeft($today);

        return $left < 0 ? 'overdue' : ($left <= 30 ? 'soon' : 'ok');
    }
}
