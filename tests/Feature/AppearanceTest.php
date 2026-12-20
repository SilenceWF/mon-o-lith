<?php

namespace Tests\Feature;

use App\Livewire\Appearance;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\Backgrounds;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\TestCase;

class AppearanceTest extends TestCase
{
    use RefreshDatabase;

    private string $uploads;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uploads = sys_get_temp_dir().'/hub-bg-'.bin2hex(random_bytes(4));
        config(['portal.backgrounds.dir' => $this->uploads]);
        Storage::fake('local'); // Livewire's temporary uploads
        app()->setLocale('en');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->uploads);
        parent::tearDown();
    }

    private function bg(): Backgrounds
    {
        return app(Backgrounds::class);
    }

    /** @return string[] every #rrggbb written in a CSS value */
    private function hexes(string $css): array
    {
        preg_match_all('/#[0-9a-f]{6}/i', $css, $m);

        return $m[0];
    }

    // ── Choosing and falling back ───────────────────────────────────────────────────────────────

    public function test_nothing_chosen_means_the_pack_default(): void
    {
        $this->installDemo();

        $r = $this->bg()->resolve(null);

        $this->assertSame('gradient', $r['type']);
        $this->assertSame('helios-dawn', $r['key']);
        $this->assertTrue($r['drift'], 'meshes move by default');
    }

    public function test_without_a_pack_default_the_company_colours_are_used(): void
    {
        $this->markInstalled();

        $r = $this->bg()->resolve(null);

        $this->assertSame('brand', $r['type']);
        $this->assertStringContainsString('radial-gradient', $r['vars']['--stage-img']);
    }

    public function test_a_stored_choice_that_no_longer_exists_falls_back_but_keeps_the_adjustments(): void
    {
        $this->installDemo();
        $user = $this->makeUser();
        $user->setPref('background', ['type' => 'gradient', 'key' => 'removed-long-ago', 'dim' => 30, 'blur' => 4]);

        $r = $this->bg()->resolve($user);

        $this->assertSame('helios-dawn', $r['key']);
        $this->assertSame([30, 4], [$r['dim'], $r['blur']]);
    }

    public function test_a_stored_upload_without_a_file_falls_back(): void
    {
        $this->installDemo();
        $user = $this->makeUser();
        $user->setPref('background', ['type' => 'upload', 'v' => 1]);

        $this->assertSame('helios-dawn', $this->bg()->resolve($user)['key']);
    }

    public function test_visitors_keep_their_choice_in_the_session_people_on_their_account(): void
    {
        $this->installDemo();
        $user = $this->makeUser();

        $this->assertTrue($this->bg()->select(null, 'gradient', 'aurora'));
        $this->assertSame('aurora', session('background.key'));
        $this->assertSame('aurora', $this->bg()->resolve(null)['key']);

        $this->assertTrue($this->bg()->select($user, 'gradient', 'ocean'));
        $this->assertSame('ocean', $user->fresh()->pref('background.key'));
        $this->assertSame('ocean', $this->bg()->resolve($user->fresh())['key']);
        $this->assertSame('aurora', session('background.key'), 'the visitor session is untouched');
    }

    public function test_unavailable_choices_are_refused(): void
    {
        $this->installDemo();
        $user = $this->makeUser();

        $this->assertFalse($this->bg()->select(null, 'gradient', 'nope'));
        $this->assertFalse($this->bg()->select(null, 'image', 'aurora'), 'a gradient is not an image');
        $this->assertFalse($this->bg()->select(null, 'solid', null, 'red'));
        $this->assertFalse($this->bg()->select(null, 'solid', null, '#12345'));
        $this->assertFalse($this->bg()->select(null, 'upload'), 'visitors cannot have a picture');
        $this->assertFalse($this->bg()->select($user, 'upload'), 'no picture uploaded yet');
        $this->assertFalse($this->bg()->select($user, 'weird'));
    }

    public function test_adjustments_are_clamped_and_survive_a_new_choice(): void
    {
        $this->installDemo();
        $user = $this->makeUser();

        $this->bg()->adjust($user, dim: 999, blur: -5, drift: false);
        $this->assertSame([70, 0, false], [$user->fresh()->pref('background.dim'), $user->fresh()->pref('background.blur'), $user->fresh()->pref('background.drift')]);

        $this->bg()->select($user->fresh(), 'gradient', 'olive');
        $r = $this->bg()->resolve($user->fresh());
        $this->assertSame(70, $r['dim'], 'a new picture keeps the person\'s softening');
        $this->assertTrue($r['drift'], 'but meshes start moving again');
    }

    // ── The glass blur ──────────────────────────────────────────────────────────────────────────

    public function test_the_glass_blur_starts_at_the_companys_value(): void
    {
        $this->installDemo(); // the demo pack sets branding.glass.blur: 26

        $r = $this->bg()->resolve($this->makeUser());

        $this->assertNull($r['glass'], 'no personal choice');
        $this->assertSame(26, $r['glass_effective']);
        $this->assertSame(26, $this->bg()->companyGlassBlur());
    }

    public function test_a_person_can_set_their_own_glass_blur_within_limits(): void
    {
        $this->installDemo();
        $user = $this->makeUser();

        $this->bg()->adjust($user, glass: 8);
        $this->assertSame([8, 8], [$this->bg()->resolve($user->fresh())['glass'], $this->bg()->resolve($user->fresh())['glass_effective']]);

        $this->bg()->adjust($user->fresh(), glass: 999);
        $this->assertSame(Backgrounds::MAX_GLASS, $this->bg()->resolve($user->fresh())['glass_effective']);

        $this->bg()->adjust($user->fresh(), glass: -4);
        $this->assertSame(0, $this->bg()->resolve($user->fresh())['glass_effective'], '0 is allowed: see right through');
    }

    public function test_choosing_the_companys_own_value_means_following_the_company(): void
    {
        $this->installDemo();
        $user = $this->makeUser();
        $this->bg()->adjust($user, glass: 10);

        $this->bg()->adjust($user->fresh(), glass: 26);

        $this->assertNull($this->bg()->resolve($user->fresh())['glass']);
        $this->assertNull($user->fresh()->pref('background.glass'));
    }

    public function test_the_glass_blur_survives_a_new_background_and_goes_with_a_reset(): void
    {
        $this->installDemo();
        $user = $this->makeUser();
        $this->bg()->adjust($user, glass: 12);

        $this->bg()->select($user->fresh(), 'gradient', 'olive');
        $this->assertSame(12, $this->bg()->resolve($user->fresh())['glass']);

        $this->bg()->reset($user->fresh());
        $this->assertSame(26, $this->bg()->resolve($user->fresh())['glass_effective']);
    }

    public function test_visitors_keep_their_glass_blur_in_the_session(): void
    {
        $this->installDemo();

        $this->bg()->adjust(null, glass: 5);

        $this->assertSame(5, $this->bg()->resolve(null)['glass_effective']);
    }

    public function test_the_panel_has_a_glass_blur_slider_that_is_saved_and_applied_to_the_open_page(): void
    {
        $this->installDemo();
        $user = $this->makeUser();

        $page = Livewire::actingAs($user)->test(Appearance::class)->assertSet('glass', 26)->assertSee('Glass blur')->assertSee('Background blur');
        $page->set('glass', 14)->call('saveAdjustments')->assertDispatched('stage-changed', glass: 14);

        $this->assertSame(14, $user->fresh()->pref('background.glass'));
        $page->set('glass', 500)->call('saveAdjustments')->assertSet('glass', Backgrounds::MAX_GLASS);
        $page->call('resetAll')->assertSet('glass', 26)->assertDispatched('stage-changed', glass: 26);
    }

    public function test_the_page_carries_the_persons_glass_blur_in_light_and_dark(): void
    {
        $this->installDemo();
        $user = $this->makeUser();

        $default = $this->actingAs($user)->get('/')->getContent();
        $this->assertStringContainsString('--glass-blur:26px', $default);

        $this->bg()->adjust($user->fresh(), glass: 9);
        $html = $this->actingAs($user->fresh())->get('/')->getContent();

        $this->assertSame(2, substr_count($html, '--glass-blur:9px'), 'once for the light theme, once for the dark one');
        $this->assertStringNotContainsString('--glass-blur:26px', $html);
    }

    public function test_the_company_default_can_be_changed_to_something_that_exists(): void
    {
        $this->installDemo();

        $this->assertTrue($this->bg()->setCompanyDefault('aurora'));
        $this->assertFalse($this->bg()->setCompanyDefault('nope'));
        app(Settings::class)->flush();

        $this->assertSame('aurora', $this->bg()->resolve(null)['key']);
        $this->assertSame('Helios Foods', setting('company.name'), 'other branding is kept');
        $this->assertSame('helios-harvest', collect(setting('branding.backgrounds.gradients'))->pluck('key')[1]);
    }

    public function test_reset_goes_back_to_the_default_and_removes_the_picture(): void
    {
        $this->installDemo();
        $user = $this->makeUser();
        $this->bg()->storeUpload($user, UploadedFile::fake()->image('a.jpg', 400, 300));
        $this->bg()->select($user, 'upload');

        $this->bg()->reset($user);

        $this->assertFileDoesNotExist(Backgrounds::uploadPath($user->id));
        $this->assertNull($user->fresh()->pref('background'));
        $this->assertSame('helios-dawn', $this->bg()->resolve($user->fresh())['key']);
    }

    // ── Readability ────────────────────────────────────────────────────────────────────────────

    public function test_every_mesh_stays_inside_the_luminance_bounds_of_each_theme(): void
    {
        $this->markInstalled();
        $palettes = array_map(fn ($p) => $p['colors'], Backgrounds::BUILTIN) + [
            'black-white' => ['#000000', '#ffffff'],
            'neon' => ['#00ff00', '#ff00ff', '#ffff00', '#00ffff'],
            'navy' => ['#0b1f3a', '#0a1a30'],
        ];
        app(Settings::class)->set('branding', ['backgrounds' => ['gradients' => collect($palettes)->map(fn ($c, $k) => ['key' => 'p-'.$k, 'name' => $k, 'colors' => $c])->values()->all()]]);
        app(Settings::class)->flush();

        foreach (array_keys($palettes) as $key) {
            $this->assertTrue($this->bg()->select(null, 'gradient', 'p-'.$key), $key);
            $vars = $this->bg()->resolve(null)['vars'];
            foreach ([$vars['--stage-bg'], ...$this->hexes($vars['--stage-img'])] as $hex) {
                $this->assertGreaterThanOrEqual(Backgrounds::LIGHT_MIN_LUM - 0.01, Backgrounds::luminance($hex), "$key light $hex");
            }
            foreach ([$vars['--stage-bg-dark'], ...$this->hexes($vars['--stage-img-dark'])] as $hex) {
                $this->assertLessThanOrEqual(Backgrounds::DARK_MAX_LUM + 0.01, Backgrounds::luminance($hex), "$key dark $hex");
            }
        }
    }

    public function test_the_brand_mesh_follows_the_pack_colours_of_each_theme_and_stays_safe(): void
    {
        $this->installDemo();
        $this->bg()->select(null, 'brand');

        $vars = $this->bg()->resolve(null)['vars'];

        $this->assertNotSame($vars['--stage-img'], $vars['--stage-img-dark']);
        foreach ($this->hexes($vars['--stage-img']) as $hex) {
            $this->assertGreaterThanOrEqual(Backgrounds::LIGHT_MIN_LUM - 0.01, Backgrounds::luminance($hex));
        }
    }

    public function test_pack_gradients_with_unusable_colours_are_made_safe(): void
    {
        $this->markInstalled();
        app(Settings::class)->set('branding', ['backgrounds' => ['gradients' => [['key' => 'bad', 'name' => 'Bad', 'colors' => ['red', 'url(javascript:alert(1))']]]]]);
        app(Settings::class)->flush();
        $this->bg()->select(null, 'gradient', 'bad');

        $css = $this->bg()->resolve(null)['style'];

        $this->assertStringNotContainsString('javascript', $css);
        $this->assertStringNotContainsString('red', $css);
        $this->assertStringContainsString('radial-gradient', $css);
    }

    public function test_the_fade_formulas(): void
    {
        $this->assertSame(0.0, Backgrounds::fadeBase(0.5, false), 'bright enough for dark ink');
        $this->assertEqualsWithDelta(0.245, Backgrounds::fadeBase(0.02, false), 0.001);
        $this->assertSame(0.0, Backgrounds::fadeBase(0.1, true), 'dark enough for light ink');
        $this->assertEqualsWithDelta(0.825, Backgrounds::fadeBase(0.8, true), 0.001);
        $this->assertEqualsWithDelta(0.6, Backgrounds::fade(0.2, 50), 0.001);
        $this->assertSame(0.2, Backgrounds::fade(0.2, 0));
    }

    public function test_a_very_dark_solid_colour_gets_a_light_fade_and_a_very_bright_one_a_dark_fade(): void
    {
        $this->markInstalled();

        $this->bg()->select(null, 'solid', null, '#000000');
        $black = $this->bg()->resolve(null);
        $this->assertGreaterThan(0.2, (float) $black['vars']['--stage-fade-light']);

        $this->bg()->select(null, 'solid', null, '#ffffff');
        $white = $this->bg()->resolve(null);
        $this->assertSame('0', $white['vars']['--stage-fade-light']);
        $this->assertGreaterThan(0.8, (float) $white['vars']['--stage-fade-dark']);
    }

    public function test_the_stage_and_the_glass_variables_are_in_the_page(): void
    {
        $this->installDemo();

        $this->get('/')->assertOk()
            ->assertSee('id="stage"', false)
            ->assertSee('--stage-img:radial-gradient', false)
            ->assertSee('--glass-blur:26px', false);
    }

    public function test_pack_glass_opacity_never_goes_below_the_floor(): void
    {
        $this->markInstalled();
        app(Settings::class)->set('branding', ['glass' => ['blur' => 12, 'opacity' => 20]]);

        $this->get('/')->assertSee('--glass-opacity:'.Backgrounds::MIN_GLASS_OPACITY.'%', false)->assertDontSee('--glass-opacity:20%', false);
    }

    // ── Pictures ───────────────────────────────────────────────────────────────────────────────

    public function test_an_upload_is_resized_and_re_encoded_as_webp(): void
    {
        $user = $this->makeUser();

        $this->bg()->storeUpload($user, UploadedFile::fake()->image('big.jpg', 3000, 2000));

        $info = getimagesize(Backgrounds::uploadPath($user->id));
        $this->assertSame('image/webp', $info['mime']);
        $this->assertSame([1920, 1280], [$info[0], $info[1]]);
    }

    public function test_a_small_picture_is_not_enlarged(): void
    {
        $user = $this->makeUser();

        $this->bg()->storeUpload($user, UploadedFile::fake()->image('small.png', 640, 400));

        $this->assertSame([640, 400], array_slice(getimagesize(Backgrounds::uploadPath($user->id)), 0, 2));
    }

    public function test_uploading_again_replaces_the_one_file(): void
    {
        $user = $this->makeUser();
        $this->bg()->storeUpload($user, UploadedFile::fake()->image('a.jpg', 800, 600));
        $this->bg()->storeUpload($user, UploadedFile::fake()->image('b.jpg', 500, 500));

        $this->assertCount(1, glob($this->uploads.'/*'));
        $this->assertSame(500, getimagesize(Backgrounds::uploadPath($user->id))[0]);
    }

    public function test_files_that_are_not_pictures_are_refused_whatever_they_are_called(): void
    {
        $user = $this->makeUser();
        $gif = sys_get_temp_dir().'/t-'.bin2hex(random_bytes(3)).'.gif';
        $im = imagecreatetruecolor(20, 20);
        imagegif($im, $gif);

        $attempts = [
            'php' => UploadedFile::fake()->createWithContent('shell.jpg', '<?php system($_GET["c"]); ?>'),
            'html' => UploadedFile::fake()->createWithContent('page.png', '<html><script>alert(1)</script></html>'),
            'svg' => UploadedFile::fake()->createWithContent('image.png', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
            'gif' => new UploadedFile($gif, 'anim.jpg', 'image/jpeg', null, true),
            'empty' => UploadedFile::fake()->createWithContent('empty.jpg', ''),
        ];
        foreach ($attempts as $name => $file) {
            try {
                $this->bg()->storeUpload($user, $file);
                $this->fail("$name was accepted");
            } catch (InvalidArgumentException) {
                $this->assertFileDoesNotExist(Backgrounds::uploadPath($user->id), $name);
            }
        }
        @unlink($gif);
    }

    public function test_code_hidden_behind_a_real_picture_does_not_survive(): void
    {
        $user = $this->makeUser();
        $png = sys_get_temp_dir().'/poly-'.bin2hex(random_bytes(3)).'.png';
        $im = imagecreatetruecolor(40, 40);
        imagepng($im, $png);
        file_put_contents($png, '<?php system($_GET["c"]); ?>', FILE_APPEND);

        $this->bg()->storeUpload($user, new UploadedFile($png, 'poly.png', 'image/png', null, true));

        $stored = (string) file_get_contents(Backgrounds::uploadPath($user->id));
        $this->assertStringNotContainsString('<?php', $stored);
        $this->assertStringNotContainsString('system(', $stored);
        @unlink($png);
    }

    public function test_pictures_over_the_size_limit_are_refused(): void
    {
        config(['portal.backgrounds.max_kb' => 1]);

        $this->expectException(InvalidArgumentException::class);
        $this->bg()->storeUpload($this->makeUser(), UploadedFile::fake()->image('big.jpg', 1500, 1500)->size(50));
    }

    public function test_a_picture_that_declares_absurd_dimensions_is_refused_before_decoding(): void
    {
        $png = sys_get_temp_dir().'/bomb-'.bin2hex(random_bytes(3)).'.png';
        $ihdr = pack('NN', 10000, 10000)."\x08\x02\x00\x00\x00";
        file_put_contents($png, "\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR'.$ihdr.pack('N', crc32('IHDR'.$ihdr)).pack('N', 0).'IEND'.pack('N', crc32('IEND')));

        try {
            $this->bg()->storeUpload($this->makeUser(), new UploadedFile($png, 'bomb.png', 'image/png', null, true));
            $this->fail('accepted');
        } catch (InvalidArgumentException $e) {
            $this->assertSame(__('appearance.errors.dimensions'), $e->getMessage());
        }
        @unlink($png);
    }

    public function test_an_upload_is_rendered_with_its_own_address_and_a_measured_fade(): void
    {
        $user = $this->makeUser();
        $this->bg()->storeUpload($user, UploadedFile::fake()->image('a.jpg', 400, 300));
        $this->bg()->select($user, 'upload');

        $this->actingAs($user);
        $r = $this->bg()->resolve($user->fresh());

        $this->assertSame('upload', $r['type']);
        $this->assertStringContainsString('/bg/me?v=', $r['vars']['--stage-img']);
        $this->assertFalse($r['drift'], 'pictures start still');
        $this->assertArrayHasKey('light', $r['base']);
    }

    // ── Serving pictures ───────────────────────────────────────────────────────────────────────

    public function test_company_pictures_are_served_only_from_the_pack_list(): void
    {
        $this->installDemo();

        $this->get('/bg/pack/helios-field.svg')->assertOk()
            ->assertHeader('Content-Type', 'image/svg+xml')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; img-src data:");
        $cache = $this->get('/bg/pack/helios-field.svg')->headers->get('Cache-Control');
        $this->assertStringContainsString('public', $cache);
        $this->assertStringContainsString('immutable', $cache);

        // The pack's logo sits in the same storage folder tree but is not a background; nothing else is reachable.
        $this->get('/bg/pack/logo.svg')->assertNotFound();
        $this->get('/bg/pack/unknown.jpg')->assertNotFound();
        $this->get('/bg/pack/..%2F..%2F.env')->assertNotFound();
        $this->get('/bg/pack/helios-field.php')->assertNotFound();
    }

    public function test_a_company_picture_answers_conditional_requests(): void
    {
        $this->installDemo();
        $etag = $this->get('/bg/pack/helios-field.svg')->headers->get('ETag');

        $this->assertNotEmpty($etag);
        $this->get('/bg/pack/helios-field.svg', ['If-None-Match' => $etag])->assertStatus(304);
    }

    public function test_company_pictures_are_in_the_catalogue_and_can_be_chosen(): void
    {
        $this->installDemo();

        $this->assertTrue($this->bg()->select(null, 'image', 'helios-field'));
        $r = $this->bg()->resolve(null);

        $this->assertSame('image', $r['type']);
        $this->assertStringContainsString('/bg/pack/helios-field.svg?v=', $r['vars']['--stage-img']);
        $this->assertFalse($r['drift']);
        // The SVG's own colours decide the fade (it has dark hills, so the light theme needs none, the dark theme some).
        $this->assertGreaterThan(0.12, (float) $r['vars']['--stage-fade-dark']);
        $this->assertContains('image:helios-field', collect($this->bg()->catalog(null)['company'])->pluck('id')->all());
    }

    public function test_a_persons_own_picture_is_private(): void
    {
        $this->markInstalled();
        $owner = $this->makeUser();
        $other = $this->makeUser();
        $this->bg()->storeUpload($owner, UploadedFile::fake()->image('a.jpg', 300, 200));

        $this->get('/bg/me')->assertRedirect(route('login'));
        $this->actingAs($owner)->get('/bg/me')->assertOk()->assertHeader('Content-Type', 'image/webp');
        $cache = $this->actingAs($owner)->get('/bg/me')->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $cache);
        $this->assertStringNotContainsString('public', $cache, 'a shared cache must never keep a personal picture');
        $this->actingAs($other)->get('/bg/me')->assertNotFound();
    }

    // ── The panel ──────────────────────────────────────────────────────────────────────────────

    public function test_the_panel_lists_built_in_and_company_backgrounds(): void
    {
        $this->installDemo();

        Livewire::test(Appearance::class)
            ->assertSee('Apricot')->assertSee('Aurora')->assertSee('Dawn')->assertSee('Harvest')->assertSee('Field')
            ->assertSee(__('appearance.guest_hint'))
            ->assertDontSee(__('appearance.upload_hint', ['mb' => 2]));
    }

    public function test_choosing_in_the_panel_is_kept_and_applied_to_the_open_page(): void
    {
        $this->installDemo();
        $user = $this->makeUser();

        Livewire::actingAs($user)->test(Appearance::class)
            ->call('choose', 'gradient', 'ocean')
            ->assertDispatched('stage-changed', fn ($event, $params) => str_contains($params['vars']['--stage-img'], 'radial-gradient') && $params['drift'] === true);

        $this->assertSame('ocean', $user->fresh()->pref('background.key'));
    }

    public function test_a_visitors_choice_in_the_panel_goes_to_the_session(): void
    {
        $this->installDemo();

        Livewire::test(Appearance::class)->call('choose', 'gradient', 'dusk')->assertDispatched('stage-changed');

        $this->assertSame('dusk', session('background.key'));
        $this->assertSame(0, User::count() - 6, 'no account was touched');
    }

    public function test_the_panel_ignores_choices_that_are_not_offered(): void
    {
        $this->installDemo();

        Livewire::test(Appearance::class)->call('choose', 'gradient', 'nope')->call('choose', 'upload', '')->assertNotDispatched('stage-changed');

        $this->assertNull(session('background'));
    }

    public function test_visitors_cannot_upload_and_are_asked_to_sign_in(): void
    {
        $this->installDemo();

        Livewire::test(Appearance::class)
            ->set('upload', UploadedFile::fake()->image('a.jpg', 400, 300))
            ->assertDispatched('hub:signin');

        $this->assertDirectoryDoesNotExist($this->uploads);
    }

    public function test_a_signed_in_person_can_upload_use_and_remove_a_picture(): void
    {
        $this->installDemo();
        $user = $this->makeUser();

        $component = Livewire::actingAs($user)->test(Appearance::class)
            ->set('upload', UploadedFile::fake()->image('a.jpg', 2400, 1600))
            ->assertHasNoErrors()
            ->assertDispatched('stage-changed')
            ->assertSee(__('appearance.my_picture'));

        $this->assertFileExists(Backgrounds::uploadPath($user->id));
        $this->assertSame('upload', $user->fresh()->pref('background.type'));
        $this->assertTrue(AuditLog::where('action', 'appearance.upload')->where('target_user_id', $user->id)->exists());

        $component->call('removeUpload');

        $this->assertFileDoesNotExist(Backgrounds::uploadPath($user->id));
        $this->assertSame('helios-dawn', $this->bg()->resolve($user->fresh())['key']);
        $this->assertTrue(AuditLog::where('action', 'appearance.upload_removed')->exists());
    }

    public function test_a_bad_upload_shows_an_error_and_changes_nothing(): void
    {
        $this->installDemo();
        $user = $this->makeUser();

        Livewire::actingAs($user)->test(Appearance::class)
            ->set('upload', UploadedFile::fake()->createWithContent('shell.jpg', '<?php echo 1; ?>'))
            ->assertHasErrors('upload');

        $this->assertFileDoesNotExist(Backgrounds::uploadPath($user->id));
        $this->assertNull($user->fresh()->pref('background'));
    }

    public function test_uploads_are_rate_limited(): void
    {
        $this->installDemo();
        $user = $this->makeUser();
        $component = Livewire::actingAs($user)->test(Appearance::class);

        foreach (range(1, 10) as $i) {
            $component->set('upload', UploadedFile::fake()->image("a$i.jpg", 100, 100));
        }
        $component->set('upload', UploadedFile::fake()->image('eleventh.jpg', 100, 100))->assertHasErrors('upload');
    }

    public function test_the_colour_must_be_a_hex_colour(): void
    {
        $this->installDemo();
        $user = $this->makeUser();

        Livewire::actingAs($user)->test(Appearance::class)
            ->set('color', 'red')->call('useColor')->assertHasErrors('color')
            ->set('color', 'url(x)')->call('useColor')->assertHasErrors('color')
            ->set('color', '#336699')->call('useColor')->assertHasNoErrors()->assertDispatched('stage-changed');

        $this->assertSame(['solid', '#336699'], [$user->fresh()->pref('background.type'), $user->fresh()->pref('background.color')]);
    }

    public function test_the_sliders_are_clamped_by_the_server(): void
    {
        $this->installDemo();
        $user = $this->makeUser();

        Livewire::actingAs($user)->test(Appearance::class)
            ->set('dim', 500)->set('blur', 99)->call('saveAdjustments')
            ->assertSet('dim', Backgrounds::MAX_DIM)->assertSet('blur', Backgrounds::MAX_BLUR);

        $this->assertSame([70, 20], [$user->fresh()->pref('background.dim'), $user->fresh()->pref('background.blur')]);
    }

    public function test_switching_motion_off_is_kept(): void
    {
        $this->installDemo();
        $user = $this->makeUser();

        Livewire::actingAs($user)->test(Appearance::class)->set('drift', false)
            ->assertDispatched('stage-changed', fn ($e, $params) => $params['drift'] === false);

        $this->assertFalse($user->fresh()->pref('background.drift'));
        $this->assertFalse($this->bg()->resolve($user->fresh())['drift']);
    }

    public function test_reset_in_the_panel_returns_to_the_default(): void
    {
        $this->installDemo();
        $user = $this->makeUser();
        $this->bg()->select($user, 'gradient', 'olive');

        Livewire::actingAs($user->fresh())->test(Appearance::class)->call('resetAll')->assertDispatched('stage-changed');

        $this->assertNull($user->fresh()->pref('background'));
    }
}
