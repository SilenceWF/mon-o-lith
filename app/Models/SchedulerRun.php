<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The last run of one scheduled job. See App\Services\Health\SchedulerHealth. */
class SchedulerRun extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'finished_at' => 'datetime', 'succeeded_at' => 'datetime', 'duration_ms' => 'integer', 'runs' => 'integer'];
    }
}
