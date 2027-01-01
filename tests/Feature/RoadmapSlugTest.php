<?php

namespace Modules\Roadmap\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Roadmap\Enums\RoadmapStatus;
use Modules\Roadmap\Enums\RoadmapType;
use Modules\Roadmap\Models\RoadmapItem;
use Tests\TestCase;

/** A title of only symbols or emoji leaves nothing to make an address from. */
class RoadmapSlugTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_symbol_only_title_still_gets_a_usable_slug(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);

        foreach (['???', '!!!'] as $title) {
            $this->actingAs($user)
                ->post(route('roadmap.store'), ['title' => $title, 'type' => 'feature'])
                ->assertRedirect();
        }

        $this->assertSame(['item', 'item-2'], RoadmapItem::orderBy('id')->pluck('slug')->all());
    }

    /** "@" is written out as "at", so an address can be longer than its title. The column holds 255. */
    public function test_a_title_that_grows_as_an_address_still_fits(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);

        foreach ([1, 2] as $time) {
            $this->actingAs($user)
                ->post(route('roadmap.store'), ['title' => str_repeat('@', 255), 'type' => 'feature'])
                ->assertRedirect();
        }

        $slugs = RoadmapItem::orderBy('id')->pluck('slug');
        $this->assertCount(2, $slugs->unique());
        $slugs->each(fn (string $slug) => $this->assertLessThanOrEqual(255, strlen($slug)));
    }

    public function test_the_board_survives_an_approved_symbol_only_title(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);

        $this->actingAs($user)->post(route('roadmap.store'), ['title' => '???', 'type' => 'feature']);
        $this->actingAs($user)->get(route('roadmap.index', ['mine' => 1]))->assertOk();

        $item = RoadmapItem::firstOrFail();
        $item->update(['status' => RoadmapStatus::Planned]);
        auth()->logout();

        $this->get(route('roadmap.index'))->assertOk();
        $this->get($item->url())->assertOk();
    }

    public function test_an_item_stored_with_an_empty_slug_gets_one_on_upgrade(): void
    {
        RoadmapItem::factory()->planned()->create(['title' => 'Item']);
        $id = DB::table('roadmap_items')->insertGetId([
            'title' => '???',
            'slug' => '',
            'status' => RoadmapStatus::Planned->value,
            'type' => RoadmapType::Feature->value,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $migration = require module_path('roadmap', 'database/migrations/1000_00_00_000004_fill_empty_roadmap_item_slugs.php');
        $migration->up();
        $migration->up();

        $this->assertSame('item-2', RoadmapItem::findOrFail($id)->slug);
        $this->get(route('roadmap.index'))->assertOk();
    }
}
