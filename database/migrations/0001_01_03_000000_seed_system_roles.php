<?php

use App\Services\Roles;
use Illuminate\Database\Migrations\Migration;

/** The built-in roles (administrator, manager, auditor, employee) exist from the first migration on. */
return new class extends Migration
{
    public function up(): void
    {
        app(Roles::class)->syncDefaults();
    }

    public function down(): void
    {
        // Roles are data; dropping the tables (earlier migration) removes them.
    }
};
