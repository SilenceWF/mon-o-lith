<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** "What a new starter in Sales needs": a list of steps for one department, or for everybody (no department). */
class OnboardingTemplate extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['name' => 'array'];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function steps(): HasMany
    {
        return $this->hasMany(OnboardingStep::class, 'template_id')->orderBy('sort')->orderBy('id');
    }

    public function label(): string
    {
        return loc($this->name);
    }
}
