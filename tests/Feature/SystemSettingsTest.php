<?php

namespace Tests\Feature;

use App\Livewire\Admin\Settings;
use App\Mail\TestMail;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Role;
use App\Models\User;
use App\Support\Favicon;
use App\Support\Logo;
use App\Support\LogoDark;
use App\Support\Settings as Store;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

class SystemSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const SAFE_SVG = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><rect width="10" height="10" fill="#0F766E"/></svg>';

    protected function setUp(): void
    {
        parent::setUp();
        $this->installDemo();
        File::deleteDirectory(Logo::dir());
        File::ensureDirectoryExists(Logo::dir());
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(Logo::dir());
        parent::tearDown();
    }

    private function admin(): User
    {
        return User::where('email', 'admin@helios-foods.example')->firstOrFail();
    }

    private function settingsManager(): User
    {
        $role = Role::firstOrCreate(['key' => 'settings_team'], ['name' => ['en' => 'Settings team']]);
        $role->setPermissions(['settings.manage']);
        $user = $this->makeUser(['employee']);
        $user->assignRole($role);

        return $user;
    }

    private function page(?User $as = null)
    {
        return Livewire::actingAs($as ?? $this->admin())->test(Settings::class);
    }

    // ── Access ───────────────────────────────────────────────────────────────────

    public function test_only_people_with_the_settings_permission_open_the_page(): void
    {
        $this->get(route('admin.settings'))->assertRedirect(route('login'));
        $this->actingAs($this->makeUser(['employee']))->get(route('admin.settings'))->assertForbidden();
        $this->actingAs($this->makeUser(['auditor']))->get(route('admin.settings'))->assertForbidden();
        $this->actingAs($this->admin())->get(route('admin.settings'))->assertOk()
            ->assertSee('id="company"', false)->assertSee('id="branding"', false)->assertSee('id="email"', false)
            ->assertSee('id="system"', false)->assertSee('id="pack"', false);
    }

    public function test_actions_are_forbidden_to_people_without_the_permission(): void
    {
        $component = $this->page();
        // The session user changes after mounting (e.g. their role was removed): every action re-checks.
        $this->actingAs($this->makeUser(['employee']));

        $component->call('saveCompany')->assertForbidden();
    }

    // ── Company ──────────────────────────────────────────────────────────────────

    public function test_the_form_starts_from_the_installed_company(): void
    {
        $this->page()
            ->assertSet('companyName', 'Helios Foods')
            ->assertSet('legalName', 'Helios Foods S.A.')
            ->assertSet('contactEmail', 'it@helios-foods.example')
            ->assertSet('hubName.el', 'Helios Hub')
            ->assertSet('hubName.en', 'Helios Hub')
            ->assertSet('frameworks.en', 'Audit trail per ISO/IEC 27001:2022');
    }

    public function test_company_details_are_saved_and_audited_with_before_and_after(): void
    {
        $this->page()
            ->set('companyName', 'Helios Group')
            ->set('hubName.el', 'Κέντρο Helios')
            ->set('hubName.en', '')
            ->set('contactEmail', 'hello@helios-foods.example')
            ->call('saveCompany')->assertHasNoErrors();

        app(Store::class)->flush();
        $this->assertSame('Helios Group', setting('company.name'));
        $this->assertSame(['el' => 'Κέντρο Helios'], setting('company.hub_name'));
        $this->assertSame('hello@helios-foods.example', setting('company.contact_email'));
        $this->assertSame('Helios Foods S.A.', setting('company.legal_name'), 'untouched fields stay');

        $log = AuditLog::where('action', 'settings.company_changed')->firstOrFail();
        $this->assertSame('Helios Foods', $log->metadata['before']['name']);
        $this->assertSame('Helios Group', $log->metadata['after']['name']);
    }

    public function test_emptying_optional_fields_removes_them(): void
    {
        $this->page()
            ->set('legalName', '')->set('contactEmail', '')->set('hubName', ['el' => '', 'en' => ''])->set('frameworks', ['el' => '', 'en' => ''])
            ->call('saveCompany')->assertHasNoErrors();

        app(Store::class)->flush();
        $company = (array) setting('company');
        $this->assertSame(['name' => 'Helios Foods'], array_intersect_key($company, array_flip(['name', 'legal_name', 'contact_email', 'hub_name', 'frameworks'])));
    }

    public function test_company_details_are_validated(): void
    {
        $this->page()->set('companyName', '')->set('contactEmail', 'not-an-email')->call('saveCompany')
            ->assertHasErrors(['companyName', 'contactEmail']);

        app(Store::class)->flush();
        $this->assertSame('Helios Foods', setting('company.name'));
        $this->assertFalse(AuditLog::where('action', 'settings.company_changed')->exists());
    }

    public function test_saving_without_changes_writes_no_audit_entry(): void
    {
        $this->page()->call('saveCompany')->assertHasNoErrors();

        $this->assertFalse(AuditLog::where('action', 'settings.company_changed')->exists());
    }

    // ── Branding ─────────────────────────────────────────────────────────────────

    public function test_a_logo_can_be_uploaded_and_wins_over_the_pack(): void
    {
        $this->page()
            ->set('logoFile', UploadedFile::fake()->createWithContent('logo.svg', self::SAFE_SVG))
            ->call('upload', 'logo')->assertHasNoErrors()->assertSet('logoFile', null);

        app(Store::class)->flush();
        $this->assertSame('admin', setting('branding.logo_source'));
        $this->assertFileExists(app(Logo::class)->path());
        $this->assertTrue(AuditLog::where('action', 'branding.logo_changed')->exists());

        // Installing the pack again keeps the uploaded logo.
        $this->installDemo();
        $this->assertSame('admin', setting('branding.logo_source'));
        $this->assertStringContainsString('fill="#0F766E"', file_get_contents(app(Logo::class)->path()));
    }

    public function test_a_logo_for_the_dark_theme_and_a_favicon_can_be_uploaded(): void
    {
        $this->page()
            ->set('logoDarkFile', UploadedFile::fake()->image('dark.png', 40, 40))
            ->call('upload', 'logo_dark')->assertHasNoErrors()
            ->set('faviconFile', UploadedFile::fake()->image('icon.png', 32, 32))
            ->call('upload', 'favicon')->assertHasNoErrors();

        app(Store::class)->flush();
        $this->assertNotNull(app(LogoDark::class)->url());
        $this->assertNotNull(app(Favicon::class)->url());
        $this->assertTrue(AuditLog::where('action', 'branding.logo_dark_changed')->exists());
        $this->assertTrue(AuditLog::where('action', 'branding.favicon_changed')->exists());
    }

    public function test_an_svg_with_scripts_or_external_links_is_refused(): void
    {
        $before = setting('branding.logo');
        $page = $this->page();

        foreach ([
            '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>',
            '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><rect/></svg>',
            '<svg xmlns="http://www.w3.org/2000/svg"><image href="https://evil.example/x.png"/></svg>',
        ] as $i => $svg) {
            $page->set('logoFile', UploadedFile::fake()->createWithContent("bad$i.svg", $svg))
                ->call('upload', 'logo')
                ->assertHasErrors(['logoFile'])
                ->assertSet('logoFile', null);
        }

        app(Store::class)->flush();
        $this->assertSame($before, setting('branding.logo'));
        $this->assertFalse(AuditLog::where('action', 'branding.logo_changed')->exists());
    }

    public function test_files_that_are_not_images_are_refused(): void
    {
        $this->page()
            ->set('logoFile', UploadedFile::fake()->createWithContent('logo.png', 'this is not a picture'))
            ->call('upload', 'logo')->assertHasErrors(['logoFile'])
            ->set('faviconFile', UploadedFile::fake()->createWithContent('icon.ico', 'nope'))
            ->call('upload', 'favicon')->assertHasErrors(['faviconFile'])
            ->set('logoFile', UploadedFile::fake()->createWithContent('logo.exe', 'MZ'))
            ->call('upload', 'logo')->assertHasErrors(['logoFile']);
    }

    public function test_uploads_check_the_kind_and_the_size(): void
    {
        $this->page()->call('upload', 'something-else')->assertNotFound();
        $this->page()->set('logoFile', UploadedFile::fake()->create('big.png', Logo::MAX_KB + 10))->call('upload', 'logo')->assertHasErrors(['logoFile']);
    }

    public function test_logos_can_be_removed(): void
    {
        $page = $this->page()
            ->set('logoDarkFile', UploadedFile::fake()->image('dark.png', 40, 40))->call('upload', 'logo_dark');
        app(Store::class)->flush();
        $this->assertNotNull(app(LogoDark::class)->url());

        $page->call('remove', 'logo_dark')->call('remove', 'logo')->call('remove', 'favicon');

        app(Store::class)->flush();
        $this->assertNull(app(LogoDark::class)->url());
        $this->assertNull(app(Logo::class)->url());
        $this->assertTrue(AuditLog::where('action', 'branding.logo_dark_removed')->exists());
        $this->assertTrue(AuditLog::where('action', 'branding.logo_removed')->exists());
    }

    // ── Email ────────────────────────────────────────────────────────────────────

    private function configureMail(): void
    {
        config(['mail.default' => 'smtp', 'mail.from.address' => 'hub@helios-foods.example']);
    }

    public function test_a_test_email_goes_to_the_person_asking(): void
    {
        $this->configureMail();
        Mail::fake();

        $this->page()->call('sendTestMail')->assertHasNoErrors();

        Mail::assertSent(TestMail::class, fn (TestMail $m) => $m->hasTo('admin@helios-foods.example'));
        $this->assertTrue(AuditLog::where('action', 'mail.test_sent')->exists());
    }

    public function test_the_test_email_renders_with_the_company_branding(): void
    {
        $this->configureMail();
        $mail = new TestMail($this->admin(), 'hub@helios-foods.example');

        $mail->assertSeeInHtml('Helios Foods')->assertSeeInText('hub@helios-foods.example');
        $this->assertSame(__('admin.mail.test_subject'), $mail->envelope()->subject);
    }

    public function test_a_test_email_without_a_configured_mailer_explains_what_is_missing(): void
    {
        Mail::fake();

        $this->page()->call('sendTestMail')->assertHasErrors(['mail']);

        Mail::assertNothingSent();
    }

    public function test_a_failing_mailer_is_reported_not_thrown(): void
    {
        $this->configureMail();
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('connection refused'));

        $this->page()->call('sendTestMail')->assertHasErrors(['mail']);

        $this->assertTrue(AuditLog::where('action', 'mail.test_failed')->exists());
    }

    public function test_sending_can_be_turned_on_and_off_and_is_audited(): void
    {
        $this->configureMail();
        $page = $this->page()->call('toggleMail')->assertHasNoErrors();

        app(Store::class)->flush();
        $this->assertTrue(setting('mail.sending_enabled'));
        $this->assertTrue(AuditLog::where('action', 'mail.sending_enabled')->exists());

        $page->call('toggleMail');
        app(Store::class)->flush();
        $this->assertFalse(setting('mail.sending_enabled'));
        $this->assertTrue(AuditLog::where('action', 'mail.sending_disabled')->exists());
    }

    public function test_sending_cannot_be_turned_on_while_not_configured(): void
    {
        $this->page()->call('toggleMail')->assertHasErrors(['mail']);

        app(Store::class)->flush();
        $this->assertFalse((bool) setting('mail.sending_enabled'));
    }

    // ── System check ─────────────────────────────────────────────────────────────

    public function test_the_system_check_is_listed(): void
    {
        $this->page()->assertSee('PHP '.PHP_VERSION)->assertSee('PHP: zip')->assertSee(__('admin.system.storage'));
    }

    // ── Company pack ─────────────────────────────────────────────────────────────

    /** @param  array<string, string>  $files */
    private function zip(array $files): UploadedFile
    {
        $path = sys_get_temp_dir().'/pack-'.bin2hex(random_bytes(4)).'.zip';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE);
        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();

        return UploadedFile::fake()->createWithContent('pack.zip', file_get_contents($path));
    }

    public function test_a_valid_pack_is_installed_and_summarised(): void
    {
        $zip = $this->zip([
            'acme/pack.yaml' => "slug: acme\nversion: '2'\ncompany: { name: Acme Ltd }\nlocales: [en]\ndefault_locale: en\n",
            'acme/departments.yaml' => "- { key: ops, name: Operations }\n",
        ]);

        $this->page()
            ->set('packFile', $zip)->call('installPack')
            ->assertHasNoErrors()->assertSet('packErrors', [])
            ->assertSet('companyName', 'Acme Ltd')
            ->assertSee(__('pack.installed', ['departments' => 1, 'roles' => 0, 'apps' => 0, 'people_created' => 0, 'people_updated' => 0]));

        app(Store::class)->flush();
        $this->assertSame('acme', setting('pack.slug'));
        $this->assertNotNull(Department::where('key', 'ops')->first());
        $this->assertTrue(AuditLog::where('action', 'pack.installed')->exists());
    }

    public function test_a_broken_pack_lists_every_problem_and_installs_nothing(): void
    {
        $zip = $this->zip([
            'pack.yaml' => "slug: 'Bad Slug'\ncompany: { name: T }\nlocales: [en]\n",
            'departments.yaml' => "- { key: a, name: A }\n- { key: a, name: B }\n",
        ]);

        $page = $this->page()->set('packFile', $zip)->call('installPack');

        $page->assertSee(__('admin.settings.pack_problems'))->assertSee("duplicate key 'a'")->assertSee('slug');
        app(Store::class)->flush();
        $this->assertSame('demo', setting('pack.slug'));
    }

    public function test_a_zip_without_a_manifest_and_a_file_that_is_not_a_zip_are_refused(): void
    {
        $this->page()->set('packFile', $this->zip(['readme.txt' => 'hello']))->call('installPack')
            ->assertSee(__('pack.errors.no_manifest'));

        $this->page()->set('packFile', UploadedFile::fake()->createWithContent('pack.txt', 'hello'))->call('installPack')
            ->assertHasErrors(['packFile']);
    }

    public function test_installing_a_pack_is_for_administrators_only(): void
    {
        $zip = $this->zip(['pack.yaml' => "slug: acme\ncompany: { name: Acme }\nlocales: [en]\n"]);
        $manager = $this->settingsManager();

        Livewire::actingAs($manager)->test(Settings::class)
            ->assertDontSee('id="pack"', false)
            ->set('packFile', $zip)->call('installPack')->assertForbidden();

        app(Store::class)->flush();
        $this->assertSame('demo', setting('pack.slug'));
    }

    public function test_people_with_only_the_settings_permission_can_still_edit_company_details(): void
    {
        $manager = $this->settingsManager();

        Livewire::actingAs($manager)->test(Settings::class)
            ->set('companyName', 'Helios Renamed')->call('saveCompany')->assertHasNoErrors();

        app(Store::class)->flush();
        $this->assertSame('Helios Renamed', setting('company.name'));
    }
}
