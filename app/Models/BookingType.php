<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** "Internal" / "External" (or whatever the company uses): colours the calendar and can be blocked per room. */
class BookingType extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['name' => 'array', 'is_external' => 'boolean'];
    }

    public function label(): string
    {
        return loc($this->name);
    }

    /** Black or white, whichever reads better on the type's colour. */
    public function textColor(): string
    {
        return contrast_color($this->color);
    }
}
