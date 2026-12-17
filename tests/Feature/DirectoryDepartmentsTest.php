<?php

namespace Tests\Feature;

use App\Livewire\Admin\Departments;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\EntraMapping;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DirectoryDepartmentsTest extends TestCase
{
    use RefreshDatabase;

    private function admin()
    {
        return $this->makeUser(['admin']);
    }

    public function test_only_people_who_manage_departments_get_in_and_every_action_checks_it(): void
    {
        $dept = $this->department('logistics');
        Livewire::actingAs($this->makeUser(['employee']))->test(Departments::class)->assertForbidden();
        Livewire::actingAs($this->makeUser(['auditor']))->test(Departments::class)->assertForbidden();

        // Actions are callable on their own: mount the page as an administrator, then call as someone without the permission.
        $outsider = $this->makeUser(['auditor']);
        foreach ([['create'], ['edit', $dept->id], ['reorder', $dept->id, 0], ['move', $dept->id, 'up'], ['delete'], ['toggleLead', 1], ['addMember']] as $call) {
            $page = Livewire::actingAs($this->admin())->test(Departments::class);
            $this->actingAs($outsider);
            $page->call(...$call)->assertForbidden();
        }
        $this->assertSame(1, Department::count());
    }

    public function test_a_department_is_created_with_a_key_made_from_its_name(): void
    {
        Livewire::actingAs($this->admin())->test(Departments::class)->call('create')
            ->set('names.en', 'Quality Control')->set('names.el', 'Έλεγχος Ποιότητας')->set('color', '#16a34a')->set('notifyEmail', 'Quality@Example.test')
            ->call('save')->assertHasNoErrors()->assertSet('editing', false);

        $department = Department::where('key', 'quality-control')->first();
        $this->assertNotNull($department);
        $this->assertSame(['el' => 'Έλεγχος Ποιότητας', 'en' => 'Quality Control'], $department->name);
        $this->assertSame('#16A34A', $department->color);
        $this->assertSame('quality@example.test', $department->notify_email);
        $this->assertTrue(AuditLog::where('action', 'department.created')->exists());
    }

    public function test_a_greek_only_name_still_gets_a_latin_key_and_keys_stay_unique(): void
    {
        $page = Livewire::actingAs($this->admin())->test(Departments::class);
        $page->call('create')->set('names.el', 'Ποιότητα')->call('save')->assertHasNoErrors();
        $page->call('create')->set('names.el', 'Ποιότητα')->call('save')->assertHasNoErrors();

        $keys = Department::orderBy('id')->pluck('key')->all();
        $this->assertCount(2, array_unique($keys));
        foreach ($keys as $key) {
            $this->assertMatchesRegularExpression('/^[a-z0-9_-]+$/', $key);
        }
    }

    public function test_a_name_in_some_language_and_a_valid_colour_and_email_are_required(): void
    {
        $page = Livewire::actingAs($this->admin())->test(Departments::class)->call('create');

        $page->call('save')->assertHasErrors('names');
        $page->set('names.en', 'Ops')->set('color', 'green')->call('save')->assertHasErrors('color');
        $page->set('color', '#112233')->set('notifyEmail', 'nope')->call('save')->assertHasErrors('notifyEmail');
        $this->assertSame(0, Department::count());
    }

    public function test_editing_keeps_the_key_and_records_the_change(): void
    {
        $dept = Department::create(['key' => 'ops', 'name' => ['en' => 'Ops'], 'color' => '#111111']);

        Livewire::actingAs($this->admin())->test(Departments::class)->call('edit', $dept->id)
            ->set('key', 'hacked')->set('names.en', 'Operations')->call('save')->assertHasNoErrors();

        $this->assertSame('ops', $dept->fresh()->key);
        $this->assertSame('Operations', $dept->fresh()->name['en']);
        $this->assertSame(['en' => 'Ops'], AuditLog::where('action', 'department.updated')->first()->metadata['before']['name']);
    }

    public function test_the_order_can_be_changed_by_dragging_or_with_the_buttons(): void
    {
        $a = Department::create(['key' => 'a', 'name' => ['en' => 'A'], 'sort_order' => 1]);
        $b = Department::create(['key' => 'b', 'name' => ['en' => 'B'], 'sort_order' => 2]);
        $c = Department::create(['key' => 'c', 'name' => ['en' => 'C'], 'sort_order' => 3]);
        $page = Livewire::actingAs($this->admin())->test(Departments::class);

        $page->call('reorder', $c->id, 0);
        $this->assertSame(['c', 'a', 'b'], Department::orderBy('sort_order')->pluck('key')->all());
        $page->call('move', $c->id, 'down');
        $this->assertSame(['a', 'c', 'b'], Department::orderBy('sort_order')->pluck('key')->all());
        $page->call('move', $a->id, 'up'); // already first
        $this->assertSame(['a', 'c', 'b'], Department::orderBy('sort_order')->pluck('key')->all());
        $this->assertTrue(AuditLog::where('action', 'department.reordered')->exists());
        $this->assertNotNull($b);
    }

    public function test_members_can_be_added_made_lead_and_removed(): void
    {
        $dept = $this->department('logistics');
        $person = $this->makeUser(['employee']);
        $page = Livewire::actingAs($this->admin())->test(Departments::class)->call('edit', $dept->id);

        $page->set('memberToAdd', (string) $person->id)->call('addMember');
        $this->assertSame([$person->id], $dept->users()->pluck('users.id')->all());

        $page->call('toggleLead', $person->id);
        $this->assertTrue((bool) $dept->users()->first()->pivot->is_lead);
        $page->call('toggleLead', $person->id);
        $this->assertFalse((bool) $dept->users()->first()->pivot->is_lead);

        $page->call('removeMember', $person->id);
        $this->assertSame(0, $dept->users()->count());
        foreach (['member_added', 'lead_changed', 'member_removed'] as $action) {
            $this->assertTrue(AuditLog::where('action', 'department.'.$action)->exists(), $action);
        }
    }

    public function test_a_department_that_something_depends_on_cannot_be_deleted(): void
    {
        $page = fn (Department $d) => Livewire::actingAs($this->admin())->test(Departments::class)->call('edit', $d->id);

        $withPerson = $this->department('a');
        $withPerson->users()->attach($this->makeUser(['employee'])->id);
        $page($withPerson)->call('delete')->assertHasErrors('delete');

        $withRole = $this->department('b');
        $this->makeUser([['manager', 'b']]);
        $page($withRole)->call('delete')->assertHasErrors('delete');

        $withMapping = $this->department('c');
        EntraMapping::create(['source' => 'department', 'match' => 'Sales', 'department_id' => $withMapping->id, 'role_id' => Role::first()->id]);
        $page($withMapping)->call('delete')->assertHasErrors('delete');

        $this->assertSame(3, Department::count());
    }

    public function test_the_reasons_a_department_cannot_be_deleted_are_readable_sentences(): void
    {
        app()->setLocale('en');
        $dept = $this->department('busy');
        $dept->users()->attach([$this->makeUser(['employee'])->id, $this->makeUser(['employee'])->id]);

        $page = Livewire::actingAs($this->admin())->test(Departments::class)->call('edit', $dept->id);

        $page->assertSee('2 people are still in it.')->assertDontSee('|');
    }

    public function test_an_empty_department_can_be_deleted(): void
    {
        $dept = $this->department('empty');

        Livewire::actingAs($this->admin())->test(Departments::class)->call('edit', $dept->id)->call('delete')->assertHasNoErrors();

        $this->assertNull(Department::find($dept->id));
        $this->assertTrue(AuditLog::where('action', 'department.deleted')->exists());
    }
}
