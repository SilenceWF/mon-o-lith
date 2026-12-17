<?php

namespace App\Auth;

/** A record owned by a department (e.g. a room), so department-scoped roles can apply to it. */
interface DepartmentScoped
{
    public function scopeDepartmentId(): ?int;
}
