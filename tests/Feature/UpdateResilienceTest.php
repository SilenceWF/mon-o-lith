<?php

namespace Tests\Feature;

use App\Livewire\Assets\Labels;
use App\Services\Assets\Qr;
use App\Services\Push\Push;
use App\Services\Push\Vapid;
use App\Support\PwaIcon;
use App\Support\Settings;
use App\Support\SystemCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * A Hub updated without `composer install` (or on a server without GD) must still open every page: the features that
 * need the missing piece sit out and the system check says why. This was a 500 on every signed-in page once.
 */
class UpdateResilienceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->installDemo();
    }

    private function person()
    {
        return $this->makeUser(['employee', 'admin'], ['locale' => 'en']);
    }

    public function test_pages_open_when_the_push_library_is_missing(): void
    {
        $this->partialMock(Push::class, fn ($m) => $m->shouldReceive('libraryInstalled')->andReturn(false));
        $user = $this->person();

        $this->actingAs($user)->get('/')->assertOk()->assertDontSee('name="hub-push"', false);
        $this->get('/rooms')->assertOk();
        $this->postJson('/push/subscribe', ['endpoint' => 'https://fcm.googleapis.com/x', 'keys' => ['p256dh' => 'a', 'auth' => 'b']])->assertNotFound();
    }

    public function test_pages_open_when_the_push_keys_cannot_be_made(): void
    {
        $this->app->instance(Vapid::class, new class(app(Settings::class)) extends Vapid
        {
            public function keys(): array
            {
                throw new \RuntimeException('no openssl, say');
            }
        });
        $this->app->forgetInstance(Push::class);

        $this->actingAs($this->person())->get('/')->assertOk()->assertDontSee('name="hub-push"', false);
        $this->assertNull(app(Push::class)->browserKey());
    }

    public function test_the_label_page_says_what_is_missing_instead_of_failing(): void
    {
        $this->partialMock(Qr::class, fn ($m) => $m->shouldReceive('available')->andReturn(false));

        Livewire::actingAs($this->person())->test(Labels::class)->assertOk()->assertSee('QR code library is not installed')->assertDontSee('class="qr"', false);
    }

    public function test_without_gd_the_icons_are_left_out_and_nothing_else_breaks(): void
    {
        $this->partialMock(PwaIcon::class, fn ($m) => $m->shouldReceive('available')->andReturn(false));

        $this->get('/manifest.webmanifest')->assertOk()->assertJsonPath('icons', []);
        $this->get('/pwa/icon-192.png')->assertNotFound();
        $this->get('/offline')->assertOk();
        $this->actingAs($this->person())->get('/')->assertOk();
    }

    public function test_the_system_check_names_each_missing_piece(): void
    {
        $this->partialMock(Push::class, fn ($m) => $m->shouldReceive('libraryInstalled')->andReturn(false));
        $this->partialMock(Qr::class, fn ($m) => $m->shouldReceive('available')->andReturn(false));
        app()->setLocale('en');

        $rows = collect(app(SystemCheck::class)->report())->keyBy('key');

        $this->assertFalse($rows['push']['ok']);
        $this->assertStringContainsString('composer install', $rows['push']['detail']);
        $this->assertFalse($rows['qr']['ok']);
        $this->assertTrue($rows['push']['optional'] && $rows['qr']['optional'], 'amber, not red: the Hub still runs');
    }

    public function test_the_page_header_does_not_read_the_company_icon_on_every_visit(): void
    {
        // version() is part of every page: it may look at the file but must not decode it
        $reflection = new \ReflectionMethod(PwaIcon::class, 'version');
        $body = implode('', array_slice(file(base_path('app/Support/PwaIcon.php')), $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));
        $this->assertStringNotContainsString('imagecreatefrom', $body);
        $ownIcon = new \ReflectionMethod(PwaIcon::class, 'ownIcon');
        $own = implode('', array_slice(file(base_path('app/Support/PwaIcon.php')), $ownIcon->getStartLine() - 1, $ownIcon->getEndLine() - $ownIcon->getStartLine() + 1));
        $this->assertStringNotContainsString('imagecreatefrom', $own);
    }
}
