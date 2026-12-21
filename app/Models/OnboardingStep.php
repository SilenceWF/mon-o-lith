<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One step of a template. */
class OnboardingStep extends Model
{
    public const OWNERS = ['starter', 'manager', 'role'];

    public const KINDS = ['task', 'equipment', 'room'];

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['title' => 'array', 'detail' => 'array', 'day_offset' => 'integer'];
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(OnboardingTemplate::class, 'template_id');
    }
}
