<?php

namespace Tests\Feature;

use App\Livewire\Admin\UserImport;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Tests\TestCase;

class DirectoryImportTest extends TestCase
{
    use RefreshDatabase;

    private function csv(string $body, string $name = 'people.csv'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "name,email,roles,departments,job_title\n".$body);
    }

    private function hr(): User
    {
        $role = Role::create(['key' => 'hr', 'name' => ['en' => 'HR']]);
        $role->setPermissions(['users.view', 'users.manage']);

        return $this->makeUser(['hr']);
    }

    public function test_only_people_managers_can_open_the_import(): void
    {
        Livewire::actingAs($this->makeUser(['employee']))->test(UserImport::class)->assertForbidden();
        Livewire::actingAs($this->makeUser(['auditor']))->test(UserImport::class)->assertForbidden();
        Livewire::actingAs($this->makeUser(['admin']))->test(UserImport::class)->assertOk();
    }

    public function test_uploading_shows_what_will_change_before_anything_is_written(): void
    {
        $this->department('quality');
        $this->makeUser(['employee'], ['email' => 'old@example.test']);

        Livewire::actingAs($this->makeUser(['admin']))->test(UserImport::class)
            ->set('file', $this->csv("New One,new@example.test,employee,quality*,Lead\nOld One,old@example.test,auditor,,\n"))
            ->assertSet('review.rows', 2)
            ->assertSet('review.new', ['New One'])
            ->assertSet('review.update', ['Old One'])
            ->assertSet('review.errors', []);

        $this->assertSame(0, User::where('email', 'new@example.test')->count());
    }

    public function test_applying_creates_and_updates_people_and_adds_roles_never_removes(): void
    {
        $quality = $this->department('quality');
        $old = $this->makeUser(['employee'], ['email' => 'old@example.test']);
        $admin = $this->makeUser(['admin']);

        Livewire::actingAs($admin)->test(UserImport::class)
            ->set('file', $this->csv("New One,new@example.test,employee;manager@quality,quality*,Lead\nOld One,old@example.test,auditor,,\n"))
            ->call('apply')->assertRedirect(route('admin.users'));

        $new = User::where('email', 'new@example.test')->first();
        $this->assertTrue($new->can('users.view', $quality));
        $this->assertTrue($old->fresh()->hasRole('employee', 'auditor'), 'roles are added, never removed');
        $log = AuditLog::where('action', 'roster.imported')->first();
        $this->assertSame(1, $log->metadata['created']);
        $this->assertSame(1, $log->metadata['updated']);
        $this->assertSame($admin->id, $log->actor_user_id);
    }

    public function test_a_file_with_problems_cannot_be_applied(): void
    {
        Livewire::actingAs($this->makeUser(['admin']))->test(UserImport::class)
            ->set('file', $this->csv("Bad,not-an-email,ghost,nowhere,\n"))
            ->assertSet('review.errors', fn ($errors) => count($errors) >= 3)
            ->call('apply')->assertNoRedirect();

        $this->assertSame(0, AuditLog::where('action', 'roster.imported')->count());
    }

    public function test_a_wrong_file_type_is_refused(): void
    {
        Livewire::actingAs($this->makeUser(['admin']))->test(UserImport::class)
            ->set('file', UploadedFile::fake()->create('virus.exe', 10))
            ->assertHasErrors('file');
    }

    public function test_people_managers_cannot_use_the_import_to_make_administrators_or_change_them(): void
    {
        $boss = $this->makeUser(['admin'], ['email' => 'boss@example.test']);
        $page = Livewire::actingAs($this->hr())->test(UserImport::class);

        $page->set('file', $this->csv("Sneaky,sneaky@example.test,admin,,\n"))
            ->assertSet('review.errors', fn ($errors) => $errors !== []);
        $page->set('file', $this->csv("Boss,boss@example.test,employee,,,\n"))
            ->assertSet('review.errors', fn ($errors) => str_contains(implode(' ', $errors), 'boss@example.test'));
        $page->call('apply')->assertNoRedirect();

        $this->assertSame(0, User::where('email', 'sneaky@example.test')->count());
        $this->assertTrue($boss->fresh()->isAdmin());
    }

    public function test_people_managers_can_import_ordinary_people(): void
    {
        Livewire::actingAs($this->hr())->test(UserImport::class)
            ->set('file', $this->csv("Fine,fine@example.test,employee,,\n"))
            ->assertSet('review.errors', [])->call('apply')->assertRedirect(route('admin.users'));

        $this->assertTrue(User::where('email', 'fine@example.test')->exists());
    }

    public function test_the_template_and_the_export_are_downloads_with_the_right_permissions(): void
    {
        $this->markInstalled();
        $admin = $this->makeUser(['admin']);
        $this->makeUser(['employee'], ['name' => 'Ελένη Παπά', 'email' => 'eleni@example.test']);

        $template = $this->actingAs($admin)->get(route('admin.users.import.template'));
        $template->assertOk()->assertHeader('Content-Disposition', 'attachment; filename="people-template.csv"');
        $this->assertStringContainsString('name,email,roles,departments,job_title', $template->getContent());

        $this->actingAs($admin)->get(route('admin.users.export'))->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertTrue(AuditLog::where('action', 'users.exported')->exists());

        $this->actingAs($this->makeUser(['auditor']))->get(route('admin.users.export'))->assertOk();
        $this->actingAs($this->makeUser(['auditor']))->get(route('admin.users.import.template'))->assertForbidden();
        $this->actingAs($this->makeUser(['employee']))->get(route('admin.users.export'))->assertForbidden();
    }
}
