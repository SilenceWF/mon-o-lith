<?php

namespace Tests\Feature;

use App\Livewire\Assets\Labels;
use App\Livewire\Assets\Overview;
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\User;
use App\Services\Assets\Equipment;
use App\Services\Assets\Qr;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** QR stickers on equipment and vehicles: every item has a stable code, scanning it opens that item, and the label sheet prints them. */
class AssetsQrTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->installDemo();
    }

    private function person(array $roles = ['employee']): User
    {
        return $this->makeUser($roles, ['locale' => 'en']);
    }

    private function laptop(): Asset
    {
        return Asset::where('key', 'lt-001')->firstOrFail();
    }

    public function test_every_item_has_its_own_short_code_that_never_clashes(): void
    {
        $codes = Asset::pluck('code');
        $this->assertCount(Asset::count(), $codes->filter());
        $this->assertSame($codes->count(), $codes->unique()->count());
        $this->assertMatchesRegularExpression('/^[a-hj-km-np-z2-9]{8}$/', $codes->first());

        $new = Asset::create(['category_id' => AssetCategory::first()->id, 'name' => 'Spare charger']);
        $this->assertMatchesRegularExpression('/^[a-hj-km-np-z2-9]{8}$/', $new->code);
        $this->assertSame(url('/equipment/i/'.$new->code), $new->scanUrl());
    }

    public function test_the_qr_is_inline_svg_that_carries_the_address(): void
    {
        $svg = app(Qr::class)->svg($this->laptop()->scanUrl());

        $this->assertStringStartsWith('<svg class="qr"', $svg);
        $this->assertStringNotContainsString('<?xml', $svg);
        $this->assertStringContainsString('<path', $svg);
    }

    public function test_scanning_a_sticker_of_a_free_item_opens_its_take_sheet(): void
    {
        $me = $this->person();
        $asset = $this->laptop();

        $this->actingAs($me)->get('/equipment/i/'.$asset->code)->assertRedirect(route('assets.index', ['item' => $asset->code]));

        Livewire::actingAs($me)->withQueryParams(['item' => $asset->code])->test(Overview::class)
            ->assertSet('takeId', $asset->id)->assertSet('item', '')->assertSet('scanNote', null);
    }

    public function test_scanning_what_i_hold_opens_the_return_sheet_and_what_others_hold_says_who(): void
    {
        $me = $this->person();
        $other = $this->person();
        $asset = $this->laptop();
        $loan = app(Equipment::class)->take($me, $asset, []);

        Livewire::actingAs($me)->withQueryParams(['item' => $asset->code])->test(Overview::class)->assertSet('returnLoanId', $loan->id)->assertSet('takeId', null);

        $page = Livewire::actingAs($other)->withQueryParams(['item' => $asset->code])->test(Overview::class)->assertSet('returnLoanId', null)->assertSet('takeId', null);
        $this->assertStringContainsString($me->name, (string) $page->get('scanNote'));
    }

    public function test_an_unknown_or_retired_code_and_an_item_out_of_service_do_not_open_a_sheet(): void
    {
        $me = $this->person();
        $asset = $this->laptop();

        Livewire::actingAs($me)->withQueryParams(['item' => 'zzzzzzzz'])->test(Overview::class)->assertSet('takeId', null)->assertSee(__('assets.scan.unknown'));

        $asset->update(['is_active' => false]);
        Livewire::actingAs($me)->withQueryParams(['item' => $asset->code])->test(Overview::class)->assertSet('takeId', null)->assertSee(__('assets.scan.unknown'));

        $asset->update(['is_active' => true, 'out_of_service_at' => now(), 'out_of_service_note' => 'Cracked screen']);
        Livewire::actingAs($me)->withQueryParams(['item' => $asset->code])->test(Overview::class)->assertSet('takeId', null)->assertSee(__('assets.scan.out', ['name' => $asset->name]));
    }

    public function test_people_who_may_not_see_equipment_get_nothing_from_a_sticker(): void
    {
        $asset = $this->laptop();
        $nobody = User::create(['name' => 'Nobody', 'email' => 'nobody@example.test', 'is_active' => true]);

        $this->actingAs($nobody)->get('/equipment/i/'.$asset->code)->assertForbidden();
    }

    public function test_a_visitor_who_scans_a_sticker_is_asked_to_sign_in_first(): void
    {
        $this->get('/equipment/i/'.$this->laptop()->code)->assertRedirect();
    }

    public function test_the_label_sheet_is_for_people_who_manage_the_catalogue_and_lists_every_active_item(): void
    {
        $this->actingAs($this->person())->get(route('assets.labels'))->assertForbidden();

        $admin = $this->person(['admin']);
        $page = Livewire::actingAs($admin)->test(Labels::class);
        foreach (Asset::active()->get() as $asset) {
            $page->assertSee($asset->name)->assertSeeHtml($asset->scanUrl() === '' ? '' : 'class="qr"');
        }
        $this->assertSame(Asset::active()->count(), substr_count($page->html(), '<figure class="sticker"'));

        // switching one off, and a category filter
        $first = Asset::active()->first();
        $page->call('toggle', $first->id);
        $this->assertSame(Asset::active()->count() - 1, substr_count($page->html(), '<figure class="sticker"'));
        $page->set('category', 'cars');
        $this->assertSame(Asset::active()->whereHas('category', fn ($c) => $c->where('key', 'cars'))->count(), substr_count($page->html(), '<figure class="sticker"'));
    }
}
