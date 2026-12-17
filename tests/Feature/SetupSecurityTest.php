<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\SetupToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class SetupSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['portal.setup_token' => 'letmein-123']);
    }

    public function test_setup_needs_the_code_that_only_the_server_operator_can_read(): void
    {
        $this->post('/setup', ['demo' => 1])->assertSessionHasErrors('token');
        $this->post('/setup', ['demo' => 1, 'token' => 'guess'])->assertSessionHasErrors('token');

        $this->assertSame(0, User::count(), 'nothing was installed');
    }

    public function test_the_right_code_installs_and_is_then_forgotten(): void
    {
        config(['portal.setup_token' => null]);
        $token = app(SetupToken::class);
        $code = $token->value();
        $this->assertFileExists($token->path());

        $this->post('/setup', ['demo' => 1, 'token' => $code])->assertRedirect('/login');

        $this->assertSame(5, User::count());
        $this->assertFileDoesNotExist($token->path());
    }

    public function test_the_demo_is_never_installed_by_accident(): void
    {
        $this->post('/setup', ['token' => 'letmein-123'])->assertSessionHasErrors('pack');

        $this->assertSame(0, User::count());
    }

    public function test_setup_is_refused_once_anyone_exists_even_without_settings(): void
    {
        User::create(['name' => 'Someone', 'email' => 'someone@example.test', 'is_active' => true]);

        $this->post('/setup', ['demo' => 1, 'token' => 'letmein-123'])->assertForbidden();
    }

    public function test_a_pack_that_creates_an_administrator_cannot_be_uploaded_without_the_code(): void
    {
        $zipPath = sys_get_temp_dir().'/setup-'.bin2hex(random_bytes(3)).'.zip';
        $zip = new \ZipArchive;
        $zip->open($zipPath, \ZipArchive::CREATE);
        $zip->addFromString('pack.yaml', "slug: x\ncompany: { name: X }\nlocales: [en]\n");
        $zip->addFromString('people.csv', "name,email,roles,departments,job_title,password\nMallory,mallory@example.test,admin,,,hunter22hunter22\n");
        $zip->close();

        $this->post('/setup', ['pack' => new UploadedFile($zipPath, 'p.zip', 'application/zip', null, true)])->assertSessionHasErrors('token');

        $this->assertSame(0, User::count());
    }

    public function test_guessing_the_code_is_throttled(): void
    {
        foreach (range(1, 10) as $i) {
            $this->post('/setup', ['demo' => 1, 'token' => "wrong$i"]);
        }

        $this->post('/setup', ['demo' => 1, 'token' => 'letmein-123'])->assertSessionHasErrors('token');
        $this->assertSame(0, User::count());
    }

    public function test_the_setup_page_asks_for_the_code(): void
    {
        $this->get('/setup')->assertOk()->assertSee('name="token"', false);
    }
}
