<?php

namespace Modules\Roadmap\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Modules\Roadmap\Actions\ToggleVote;
use Modules\Roadmap\Enums\RoadmapStatus;
use Modules\Roadmap\Events\ItemVoted;
use Modules\Roadmap\Models\RoadmapItem;
use Modules\Roadmap\Models\RoadmapVote;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RoadmapVoteTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_vote_and_is_redirected(): void
    {
        $item = RoadmapItem::factory()->planned()->create();

        $this->post(route('roadmap.vote', $item))->assertRedirect(route('login'));

        $this->assertDatabaseCount('roadmap_votes', 0);
    }

    public function test_voting_adds_an_upvote_and_voting_again_removes_it(): void
    {
        $user = User::factory()->create();
        $item = RoadmapItem::factory()->planned()->create();

        $this->actingAs($user)->post(route('roadmap.vote', $item))->assertRedirect();
        $this->assertDatabaseHas('roadmap_votes', ['roadmap_item_id' => $item->id, 'user_id' => $user->id]);

        $this->actingAs($user)->post(route('roadmap.vote', $item));
        $this->assertDatabaseCount('roadmap_votes', 0);
    }

    public function test_removing_a_vote_keeps_other_users_votes(): void
    {
        $item = RoadmapItem::factory()->planned()->create();
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        $this->actingAs($userA)->post(route('roadmap.vote', $item));
        $this->actingAs($userB)->post(route('roadmap.vote', $item));
        $this->actingAs($userA)->post(route('roadmap.vote', $item));

        $this->assertDatabaseCount('roadmap_votes', 1);
        $this->assertDatabaseHas('roadmap_votes', ['user_id' => $userB->id]);
    }

    #[DataProvider('hiddenStatuses')]
    public function test_cannot_vote_on_items_that_are_not_public(RoadmapStatus $status): void
    {
        $item = RoadmapItem::factory()->create(['status' => $status]);

        $this->actingAs(User::factory()->create())
            ->post(route('roadmap.vote', $item))
            ->assertNotFound();

        $this->assertDatabaseCount('roadmap_votes', 0);
    }

    /** @return array<string, array{RoadmapStatus}> */
    public static function hiddenStatuses(): array
    {
        return [
            'under review' => [RoadmapStatus::UnderReview],
            'closed' => [RoadmapStatus::Closed],
        ];
    }

    public function test_a_vote_and_taking_it_back_are_both_announced(): void
    {
        Event::fake([ItemVoted::class]);
        $user = User::factory()->create();
        $item = RoadmapItem::factory()->planned()->create();

        $this->actingAs($user)->post(route('roadmap.vote', $item));
        $this->actingAs($user)->post(route('roadmap.vote', $item));

        $events = Event::dispatched(ItemVoted::class)->flatten();
        $this->assertSame([true, false], $events->pluck('voted')->all());
        $this->assertTrue($events->every(fn (ItemVoted $event): bool => $event->item->is($item) && $event->user->is($user)));
    }

    /** A double click: the other request saves the vote between this one's check and its insert. */
    public function test_a_vote_that_was_already_saved_is_not_announced_again(): void
    {
        Event::fake([ItemVoted::class]);
        $user = User::factory()->create();
        $item = RoadmapItem::factory()->planned()->create();
        RoadmapVote::creating(fn (RoadmapVote $vote) => RoadmapVote::withoutEvents(fn () => $vote->replicate()->save()));

        $this->assertTrue(app(ToggleVote::class)->handle($item, $user));

        $this->assertDatabaseCount('roadmap_votes', 1);
        Event::assertNotDispatched(ItemVoted::class);
    }
}
