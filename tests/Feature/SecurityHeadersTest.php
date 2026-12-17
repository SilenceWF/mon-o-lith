<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_carry_the_security_headers(): void
    {
        $this->installDemo();

        $this->get('/')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'same-origin')
            ->assertHeader('Permissions-Policy')
            ->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_hsts_is_sent_over_https_only(): void
    {
        $this->installDemo();

        $this->get('https://localhost/')->assertHeader('Strict-Transport-Security');
    }

    public function test_the_session_cookie_is_not_readable_by_scripts(): void
    {
        $this->installDemo();

        $cookie = collect($this->get('/')->headers->getCookies())->first(fn ($c) => str_contains($c->getName(), 'session'));
        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isHttpOnly());
    }

    public function test_the_open_pages_are_throttled_per_visitor(): void
    {
        $this->installDemo();

        foreach (range(1, 120) as $i) {
            $this->get('/rooms')->assertOk();
        }
        $this->get('/rooms')->assertStatus(429);
    }
}
