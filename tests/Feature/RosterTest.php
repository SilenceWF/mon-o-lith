<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\User;
use App\Services\Roster;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RosterTest extends TestCase
{
    use RefreshDatabase;

    private function csv(string $body): string
    {
        $path = sys_get_temp_dir().'/roster-'.bin2hex(random_bytes(3)).'.csv';
        file_put_contents($path, "name,email,roles,departments,job_title,password\n".$body);

        return $path;
    }

    public function test_roles_and_scoped_roles_are_read(): void
    {
        $rows = app(Roster::class)->read($this->csv("Ann,ANN@Example.test,employee;manager@logistics,logistics*;quality,Lead,\n"));

        $this->assertSame('ann@example.test', $rows[0]['email']);
        $this->assertSame([['role' => 'employee', 'department' => null], ['role' => 'manager', 'department' => 'logistics']], $rows[0]['roles']);
        $this->assertSame(['logistics' => true, 'quality' => false], $rows[0]['departments']);
    }

    public function test_the_old_single_role_column_still_works(): void
    {
        $path = sys_get_temp_dir().'/old-'.bin2hex(random_bytes(3)).'.csv';
        file_put_contents($path, "name,email,role\nAnn,ann@example.test,auditor\n");

        $this->assertSame('auditor', app(Roster::class)->read($path)[0]['roles'][0]['role']);
    }

    public function test_unknown_roles_and_departments_are_reported(): void
    {
        $this->department('logistics');
        $rows = app(Roster::class)->read($this->csv("Ann,ann@example.test,ghost;manager@nowhere,zzz,,\nBob,not-an-email,employee,,,\n"));

        $text = implode("\n", app(Roster::class)->validate($rows));

        $this->assertStringContainsString("unknown role 'ghost'", $text);
        $this->assertStringContainsString("unknown department 'nowhere'", $text);
        $this->assertStringContainsString("unknown department 'zzz'", $text);
        $this->assertStringContainsString('not a valid email', $text);
    }

    public function test_applying_adds_roles_and_departments_but_never_removes(): void
    {
        $logistics = $this->department('logistics');
        $this->department('quality');
        $roster = app(Roster::class);

        $roster->apply($roster->read($this->csv("Ann,ann@example.test,manager@logistics,logistics*,,\n")));
        $roster->apply($roster->read($this->csv("Ann Updated,ann@example.test,auditor,quality,,\n")));

        $ann = User::where('email', 'ann@example.test')->first();
        $this->assertSame('Ann Updated', $ann->name);
        $this->assertTrue($ann->hasRole('manager', 'auditor'));
        $this->assertTrue($ann->can('users.view', $logistics));
        $this->assertSame(['logistics', 'quality'], $ann->departments->pluck('key')->sort()->values()->all());
        $this->assertFalse($ann->hasRole('employee'), 'a person who was given roles is not also made an employee');
    }

    public function test_a_person_without_roles_becomes_an_employee(): void
    {
        $roster = app(Roster::class);
        $roster->apply($roster->read($this->csv("Ann,ann@example.test,,,,\n")));

        $this->assertTrue(User::where('email', 'ann@example.test')->first()->hasRole('employee'));
    }

    public function test_passwords_are_only_set_for_people_who_have_none(): void
    {
        $roster = app(Roster::class);
        $roster->apply($roster->read($this->csv("Ann,ann@example.test,,,,first-pass\n")));
        $hash = User::first()->password;
        $roster->apply($roster->read($this->csv("Ann,ann@example.test,,,,second-pass\n")));

        $this->assertSame($hash, User::first()->password);
        $this->assertInstanceOf(Department::class, $this->department('x'));
    }
}
