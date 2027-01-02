<?php

namespace Modules\Roadmap\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Roadmap\Enums\RoadmapStatus;
use Modules\Roadmap\Enums\RoadmapType;
use Modules\Roadmap\Models\RoadmapItem;
use Modules\Roadmap\Settings\RoadmapSettings;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class RoadmapControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_can_see_the_roadmap(): void
    {
        $item = RoadmapItem::factory()->planned()->create();

        $this->get(route('roadmap.index'))->assertOk()->assertInertia(fn ($page) => $page
            ->where('authenticated', false)
            ->where('items.0.id', $item->id)
            ->where('items.0.has_voted', false)
        );
    }

    public function test_index_only_returns_public_items(): void
    {
        $user = User::factory()->create();
        $planned = RoadmapItem::factory()->planned()->create(['title' => 'Planned feature']);
        RoadmapItem::factory()->create(['status' => RoadmapStatus::UnderReview, 'title' => 'Item under review']);
        RoadmapItem::factory()->create(['status' => RoadmapStatus::Closed, 'title' => 'Closed item']);

        $response = $this->actingAs($user)->get(route('roadmap.index'));

        $response->assertInertia(fn ($page) => $page
            ->has('items', 1)
            ->where('items.0.id', $planned->id)
        );
    }

    /** "My feedback" lists a person's own items whatever their status, and each one links to its page. */
    public function test_an_author_can_open_their_own_item_that_is_not_public(): void
    {
        $author = User::factory()->create();
        $item = RoadmapItem::factory()->create(['status' => RoadmapStatus::UnderReview, 'user_id' => $author->id]);

        $this->actingAs($author)
            ->get(route('roadmap.show', $item))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('item.id', $item->id)
                // Voting and commenting stay closed until the item is public.
                ->where('item.votable', false)
                ->where('item.comments_enabled', false)
            );
    }

    public function test_an_item_that_is_not_public_stays_hidden_from_everyone_else(): void
    {
        $item = RoadmapItem::factory()->for(User::factory())->create(['status' => RoadmapStatus::UnderReview]);

        $this->get(route('roadmap.show', $item))->assertNotFound();
        $this->actingAs(User::factory()->create())->get(route('roadmap.show', $item))->assertNotFound();
    }

    /** Whoever moderates the roadmap reads every item, and an admin passes every check. */
    public function test_roadmap_staff_can_open_an_item_that_is_not_public(): void
    {
        $item = RoadmapItem::factory()->for(User::factory())->create(['status' => RoadmapStatus::UnderReview]);

        Permission::findOrCreate('manage roadmap');
        $staff = User::factory()->create()->givePermissionTo('manage roadmap');

        $this->actingAs($staff)->get(route('roadmap.show', $item))->assertOk();
    }

    public function test_a_public_item_can_be_voted_on(): void
    {
        $item = RoadmapItem::factory()->planned()->create();

        $this->get(route('roadmap.show', $item))
            ->assertInertia(fn ($page) => $page->where('item.votable', true));
    }

    public function test_items_show_whether_the_user_has_voted(): void
    {
        $user = User::factory()->create();
        $voted = RoadmapItem::factory()->planned()->create();
        RoadmapItem::factory()->planned()->create();
        $voted->votes()->create(['user_id' => $user->id]);
        $voted->votes()->create(['user_id' => User::factory()->create()->id]);

        $response = $this->actingAs($user)->get(route('roadmap.index'));

        $response->assertInertia(fn ($page) => $page
            ->where('items.0.id', $voted->id)
            ->where('items.0.has_voted', true)
            ->where('items.0.votes_count', 2)
            ->where('items.1.has_voted', false)
            ->where('items.1.votes_count', 0)
        );
    }

    public function test_items_include_expected_fields(): void
    {
        $user = User::factory()->create();
        RoadmapItem::factory()->planned()->create();

        $response = $this->actingAs($user)->get(route('roadmap.index'));

        $response->assertInertia(fn ($page) => $page
            ->has('items.0', fn ($item) => $item
                ->has('id')
                ->has('title')
                ->has('description')
                ->has('status')
                ->has('status_label')
                ->has('type')
                ->has('type_label')
                ->has('slug')
                ->has('url')
                ->has('votes_count')
                ->has('comments_count')
                ->has('has_voted')
                ->has('votable')
                ->has('created_at')
            )
        );
    }

    public function test_sort_defaults_to_trending(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('roadmap.index'));

        $response->assertInertia(fn ($page) => $page->where('sort', 'trending'));
    }

    public function test_invalid_sort_falls_back_to_trending(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('roadmap.index', ['sort' => 'invalid']));

        $response->assertInertia(fn ($page) => $page->where('sort', 'trending'));
    }

    public function test_items_are_sorted_by_votes_by_default(): void
    {
        $user = User::factory()->create();
        $less = RoadmapItem::factory()->planned()->create();
        $popular = RoadmapItem::factory()->planned()->create();

        $popular->votes()->create(['user_id' => User::factory()->create()->id]);
        $popular->votes()->create(['user_id' => User::factory()->create()->id]);
        $less->votes()->create(['user_id' => User::factory()->create()->id]);

        $response = $this->actingAs($user)->get(route('roadmap.index'));

        $response->assertInertia(fn ($page) => $page
            ->where('items.0.id', $popular->id)
            ->where('items.1.id', $less->id)
        );
    }

    public function test_items_can_be_sorted_by_newest(): void
    {
        $user = User::factory()->create();
        $old = RoadmapItem::factory()->planned()->create(['created_at' => now()->subDays(5)]);
        $new = RoadmapItem::factory()->planned()->create(['created_at' => now()]);

        $response = $this->actingAs($user)->get(route('roadmap.index', ['sort' => 'new']));

        $response->assertInertia(fn ($page) => $page
            ->where('items.0.id', $new->id)
            ->where('items.1.id', $old->id)
        );
    }

    public function test_items_can_be_sorted_by_oldest(): void
    {
        $user = User::factory()->create();
        $old = RoadmapItem::factory()->planned()->create(['created_at' => now()->subDays(5)]);
        $new = RoadmapItem::factory()->planned()->create(['created_at' => now()]);

        $response = $this->actingAs($user)->get(route('roadmap.index', ['sort' => 'old']));

        $response->assertInertia(fn ($page) => $page
            ->where('items.0.id', $old->id)
            ->where('items.1.id', $new->id)
        );
    }

    /** Created out of date order, so insertion order cannot pass for date order. */
    public function test_oldest_sorts_by_date_not_by_insertion(): void
    {
        $new = RoadmapItem::factory()->planned()->create(['created_at' => now()]);
        $old = RoadmapItem::factory()->planned()->create(['created_at' => now()->subDays(5)]);

        $this->get(route('roadmap.index', ['sort' => 'old']))->assertInertia(fn ($page) => $page
            ->where('items.0.id', $old->id)
            ->where('items.1.id', $new->id)
        );
    }

    public function test_the_board_receives_its_settings_columns_and_types(): void
    {
        $settings = app(RoadmapSettings::class);
        $settings->comments_enabled = false;
        $settings->save();

        $this->get(route('roadmap.index'))->assertInertia(fn ($page) => $page
            ->where('comments_enabled', false)
            ->where('columns', collect(RoadmapStatus::boardStatuses())->map(fn (RoadmapStatus $s) => ['value' => $s->value, 'label' => $s->getLabel()])->all())
            ->where('types.0.value', RoadmapType::cases()[0]->value)
            ->where('types.0.label', RoadmapType::cases()[0]->getLabel())
            ->where('types.0.color', RoadmapType::cases()[0]->getColor())
        );
    }

    public function test_a_suggestion_needs_a_title_and_a_type(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('roadmap.store'), [])
            ->assertInvalid(['title', 'type']);
    }

    public function test_a_suggestion_can_leave_the_description_empty(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('roadmap.store'), ['title' => 'Dark mode', 'description' => '', 'type' => RoadmapType::cases()[0]->value])
            ->assertValid();

        $this->assertDatabaseHas('roadmap_items', ['title' => 'Dark mode', 'description' => null]);
    }

    public function test_a_submitted_suggestion_says_it_is_under_review(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('roadmap.store'), ['title' => 'Dark mode', 'type' => RoadmapType::cases()[0]->value])
            ->assertRedirect(route('roadmap.index'))
            ->assertSessionHas('toast', [
                'type' => 'success',
                'message' => __('Suggestion submitted!'),
                'description' => __('Your idea is under review. We\'ll publish it once it is approved.'),
            ]);
    }

    public function test_my_feedback_only_lists_items_i_submitted(): void
    {
        $user = User::factory()->create();
        $mine = RoadmapItem::factory()->planned()->create(['user_id' => $user->id]);
        RoadmapItem::factory()->planned()->create();

        $this->actingAs($user)
            ->get(route('roadmap.index', ['mine' => true]))
            ->assertInertia(fn ($page) => $page
                ->where('mine', true)
                ->has('items', 1)
                ->where('items.0.id', $mine->id)
            );
    }

    public function test_my_feedback_includes_my_items_that_are_not_public_yet(): void
    {
        $user = User::factory()->create();
        $underReview = RoadmapItem::factory()->create([
            'user_id' => $user->id,
            'status' => RoadmapStatus::UnderReview,
        ]);

        $this->actingAs($user)
            ->get(route('roadmap.index', ['mine' => true]))
            ->assertInertia(fn ($page) => $page
                ->has('items', 1)
                ->where('items.0.id', $underReview->id)
                ->where('items.0.status', RoadmapStatus::UnderReview->value)
            );
    }

    public function test_guests_cannot_filter_by_their_own_feedback(): void
    {
        RoadmapItem::factory()->planned()->create();

        $this->get(route('roadmap.index', ['mine' => true]))
            ->assertInertia(fn ($page) => $page->where('mine', false)->has('items', 1));
    }

    public function test_only_100_items_per_status_are_returned(): void
    {
        $user = User::factory()->create();
        RoadmapItem::factory()->planned()->count(110)->create();

        $response = $this->actingAs($user)->get(route('roadmap.index'));

        $response->assertInertia(fn ($page) => $page->has('items', 100));
    }

    public function test_a_full_status_does_not_crowd_the_others_off_the_board(): void
    {
        $voters = User::factory()->count(2)->create();

        RoadmapItem::factory()->shipped()->count(101)->create()
            ->each(fn (RoadmapItem $item) => $item->voters()->attach($voters));

        $active = [
            RoadmapItem::factory()->inProgress()->create(),
            RoadmapItem::factory()->planned()->create(),
            RoadmapItem::factory()->create(['status' => RoadmapStatus::Backlog]),
        ];

        foreach (['trending', 'new', 'old'] as $sort) {
            $items = collect($this->get(route('roadmap.index', ['sort' => $sort]))->viewData('page')['props']['items']);

            $this->assertCount(103, $items, $sort);

            foreach ($active as $item) {
                $this->assertContains($item->id, $items->pluck('id'), "{$sort}: the {$item->status->value} item is not on the board.");
            }
        }
    }

    public function test_items_with_the_same_votes_keep_one_order(): void
    {
        $items = RoadmapItem::factory()->planned()->count(5)->create(['created_at' => now()]);

        foreach (['trending' => $items->pluck('id'), 'old' => $items->pluck('id'), 'new' => $items->pluck('id')->reverse()->values()] as $sort => $expected) {
            $this->get(route('roadmap.index', ['sort' => $sort]))
                ->assertInertia(fn ($page) => $page->where('items', fn ($listed) => $listed->pluck('id')->all() === $expected->all()));
        }
    }
}
