<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Another app of the company that may show a person a notice here. See App\Services\Alerts\Alerts. */
class ConnectedApp extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['secret'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'last_synced_at' => 'datetime', 'last_result' => 'array'];
    }

    public function alerts(): HasMany
    {
        return $this->hasMany(AppAlert::class, 'app_id');
    }
}
