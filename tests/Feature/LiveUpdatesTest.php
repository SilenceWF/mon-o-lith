<?php

namespace Tests\Feature;

use App\Events\BookingChanged;
use App\Services\Rooms\Bookings;
use Illuminate\Contracts\Broadcasting\Broadcaster;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class LiveUpdatesTest extends TestCase
{
    use RefreshDatabase, RoomsFixtures;

    private function pushed(): void
    {
        config([
            'portal.live.mode' => 'reverb', 'broadcasting.default' => 'reverb', 'reverb.apps.apps.0.key' => 'abc123',
            'portal.live.client' => ['host' => null, 'port' => '8080', 'scheme' => null],
        ]);
    }

    public function test_pages_poll_by_default_and_nothing_is_broadcast(): void
    {
        $this->assertFalse(live_pushed());
        $this->assertNull(live_client());
        $this->assertSame(20, live_poll());
        $this->assertFalse((new BookingChanged(1, 'created'))->broadcastWhen());

        $this->installDemo();
        $this->get('/')->assertOk()->assertDontSee('hub-live', false);
    }

    public function test_reverb_mode_needs_the_broadcaster_and_a_key(): void
    {
        config(['portal.live.mode' => 'reverb']);
        $this->assertFalse(live_pushed(), 'HUB_LIVE alone is not enough');
        $this->pushed();
        $this->assertTrue(live_pushed());
        config(['reverb.apps.apps.0.key' => null]);
        $this->assertFalse(live_pushed());
    }

    public function test_pushed_mode_tells_the_browser_where_to_listen_and_slows_the_poll(): void
    {
        $this->pushed();
        $this->installDemo();

        $this->assertSame(120, live_poll());
        $this->assertSame(['key' => 'abc123', 'port' => '8080'], live_client());
        $this->get('/')->assertOk()->assertSee('name="hub-live"', false)->assertSee('abc123', false)->assertDontSee(config('reverb.apps.apps.0.secret') ?: 'no-secret-configured-x', false);
    }

    public function test_the_pushed_event_carries_no_titles_or_names(): void
    {
        $event = new BookingChanged(7, 'created', '2026-12-15T08:00:00+00:00', '2026-12-15T09:00:00+00:00');

        $this->assertSame('booking.changed', $event->broadcastAs());
        $this->assertSame(['room', 'action', 'from', 'to'], array_keys($event->broadcastWith()));
        $this->assertSame(['rooms'], array_map(fn ($c) => $c->name, $event->broadcastOn()));
    }

    public function test_a_booking_is_saved_even_when_the_push_server_is_down(): void
    {
        $this->pushed();
        $this->setUpRooms();
        $down = new class implements Broadcaster
        {
            public function auth($request) {}

            public function validAuthenticationResponse($request, $result) {}

            public function broadcast(array $channels, $event, array $payload = []): void
            {
                throw new \RuntimeException('Reverb is down');
            }
        };
        Broadcast::swap(new class($down)
        {
            public function __construct(private $d) {}

            public function connection($name = null)
            {
                return $this->d;
            }

            public function __call($m, $a)
            {
                return $this->d->$m(...$a);
            }
        });
        $this->app->make('Illuminate\Contracts\Broadcasting\Factory');
        $this->app->instance('Illuminate\Contracts\Broadcasting\Factory', Broadcast::getFacadeRoot());

        $made = app(Bookings::class)->create($this->makeUser(), $this->input());

        $this->assertCount(1, $made);
        $this->assertDatabaseHas('bookings', ['id' => $made->first()->id]);
    }

    public function test_the_event_is_dispatched_for_every_change(): void
    {
        $this->setUpRooms();
        Event::fake([BookingChanged::class]);

        app(Bookings::class)->create($this->makeUser(), $this->input());

        Event::assertDispatched(BookingChanged::class, fn ($e) => $e->action === 'created');
    }
}
