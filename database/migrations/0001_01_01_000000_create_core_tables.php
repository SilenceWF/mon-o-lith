<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->json('value')->nullable();
            $table->timestamps();
        });

        // Teams of people (Logistics, Quality, IT…). Department-scoped roles and room ownership use them.
        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->json('name');
            $table->string('color', 7)->default('#64748B');
            // A Microsoft 365 group mailbox, used only for notifications to the whole team.
            $table->string('notify_email')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('microsoft_id')->nullable()->unique();
            $table->string('name');
            $table->string('email')->nullable()->unique();
            $table->string('job_title')->nullable();
            $table->string('password')->nullable();
            $table->string('locale', 5)->nullable();
            $table->string('theme', 10)->nullable();
            // Personal choices that follow the person: background, density…
            $table->json('preferences')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_login_at')->nullable();
            $table->timestamp('deactivated_by_sync_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('department_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('department_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->boolean('is_lead')->default(false);
            $table->timestamps();
            $table->unique(['department_id', 'user_id']);
        });

        // ── Roles and permissions ────────────────────────────────────────────────────
        // The permission catalogue lives in code (App\Auth\Permissions); roles only store which of
        // its strings they grant. 'admin' holds the wildcard '*'.
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->json('name');
            $table->json('description')->nullable();
            $table->string('color', 7)->default('#64748B');
            $table->boolean('is_system')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('role_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->string('permission', 100);
            $table->unique(['role_id', 'permission']);
        });

        // A person's role, optionally limited to one department ("manager of Logistics").
        Schema::create('role_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->index(['user_id', 'role_id']);
        });

        // ── Launcher tiles ───────────────────────────────────────────────────────────
        Schema::create('apps', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('kind', 10)->default('link');          // native | link | soon
            $table->json('name');
            $table->json('description')->nullable();
            $table->string('icon', 60)->default('layout-grid');
            $table->string('color', 7)->nullable();
            $table->string('url')->nullable();
            $table->string('open_in', 10)->default('blank');       // blank | self
            $table->string('visibility', 12)->default('auth');     // public | auth | permission
            $table->string('permission', 100)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_enabled')->default(true);
            $table->timestamps();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });

        // Microsoft 365 accounts found by the directory sync that are not on the platform yet.
        Schema::create('entra_candidates', function (Blueprint $table) {
            $table->id();
            $table->string('microsoft_id')->unique();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('upn')->nullable();
            $table->string('job_title')->nullable();
            $table->string('department_hint')->nullable();
            $table->string('status')->default('pending')->index();
            $table->timestamp('first_seen_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->foreignId('decided_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });

        // Defaults applied when a Microsoft 365 person is approved: their Microsoft 365 department
        // (or a security group) leads to a role and/or a department here.
        Schema::create('entra_mappings', function (Blueprint $table) {
            $table->id();
            $table->string('source', 12)->default('department');  // department | group
            $table->string('match');                               // department text or group name/id
            $table->foreignId('role_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->index(['source', 'match']);
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        // Append-only, hash-chained evidence trail (see 0001_01_02_000000_protect_audit_logs).
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_user_id')->nullable()->index();
            $table->foreignId('target_user_id')->nullable()->index();
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('action')->index();
            $table->json('metadata')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->string('prev_hash', 64)->nullable();
            $table->string('hash', 64);
            $table->timestamp('created_at');
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        foreach (['audit_logs', 'notifications', 'entra_mappings', 'entra_candidates', 'sessions', 'apps', 'role_user', 'role_permissions', 'roles', 'department_user', 'users', 'departments', 'settings'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
